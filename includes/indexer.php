<?php
/**
 * Aisle — batched index builder (S-21).
 *
 * The old builder called `wc_get_products( 'limit' => -1 )`, loaded
 * every product object, and held the term frequencies of the entire
 * catalogue in PHP memory until the last one was read. That is fine at
 * 400 products and fatal at 20,000.
 *
 * ## Why this is not simply "the old loop, in chunks"
 *
 * BM25 is not computable one document at a time. A term's weight
 * depends on three whole-corpus figures:
 *
 * - **df** — how many documents contain that term,
 * - **avg** — the average document length,
 * - **n** — the number of documents.
 *
 * None of them is known until every product has been read. Chunking the
 * old loop and writing weights per chunk would produce scores computed
 * against a partial corpus — quietly wrong, and wrong in a way no test
 * that only checks "did it finish" would catch.
 *
 * So the build is split:
 *
 * 1. **Accumulate**, in chunks — write raw term frequencies and
 *    document lengths into staging tables. Memory is bounded by the
 *    chunk, not the catalogue.
 * 2. **Derive**, once — compute every weight in a single SQL statement
 *    from the now-complete `df`, `avg` and `n`.
 * 3. **Swap** — rename staging into place.
 *
 * Step 3 is why staging tables exist at all: a batched build takes
 * minutes on a large catalogue, and accumulating in the live tables
 * would serve half-built scores to customers for the whole of it.
 *
 * Nothing here calls out to anything.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Products per chunk. Small enough that one chunk fits comfortably in
	a default PHP memory limit and finishes well inside any request
	timeout; large enough that a 20,000-product catalogue is 100 chunks
	rather than 2,000. */
define( 'AISLE_INDEX_CHUNK', 200 );

/* The Action Scheduler hook and group. */
define( 'AISLE_INDEX_HOOK', 'aisle_index_chunk' );
define( 'AISLE_INDEX_GROUP', 'aisle' );

/**
 * BM25 tuning, in one place because PHP writes the term frequencies
 * and SQL derives the weights — the two must agree exactly.
 *
 * @return array
 */
function aisle_bm25_params() {
	return array(
		'k1' => 1.2,
		'b'  => 0.75,
	);
}

/**
 * Staging and live table names.
 *
 * @return array
 */
function aisle_index_tables() {

	global $wpdb;

	return array(
		'index'        => $wpdb->prefix . 'aisle_index',
		'products'     => $wpdb->prefix . 'aisle_products',
		'index_new'    => $wpdb->prefix . 'aisle_index_new',
		'products_new' => $wpdb->prefix . 'aisle_products_new',
	);
}


/* ============================================================
	PROGRESS
	============================================================ */

/**
 * The current build's state.
 *
 * Stored rather than derived so the admin screen can show progress
 * without counting rows, and so a build that dies mid-way is visible
 * as "running and stalled" instead of looking like it never started.
 *
 * @return array
 */
function aisle_index_progress() {

	$default = array(
		'state'       => 'idle',
		'total'       => 0,
		'done'        => 0,
		'skipped'     => 0,
		'last_id'     => 0,
		'started_at'  => 0,
		'finished_at' => 0,
	);

	$stored = get_option( 'aisle_index_progress', array() );

	return is_array( $stored ) ? array_merge( $default, $stored ) : $default;
}

/**
 * Write progress back.
 *
 * @param array $changes Keys to merge over the current state.
 * @return array The new state.
 */
function aisle_index_set_progress( $changes ) {

	$progress = array_merge( aisle_index_progress(), (array) $changes );

	update_option( 'aisle_index_progress', $progress, false );

	return $progress;
}

/**
 * How many products a build will consider.
 *
 * Counted in SQL rather than by fetching ids — the whole point of this
 * slice is never to hold the catalogue in memory, and that includes
 * counting it.
 *
 * @return int
 */
function aisle_index_countable() {

	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count over core posts; caching a number that changes with the catalogue would be worse than reading it.
	return (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts}
		 WHERE post_type = 'product' AND post_status = 'publish'"
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}


/* ============================================================
	PHASE 1 — ACCUMULATE
	============================================================ */

/**
 * Empty the staging tables and record the start of a build.
 *
 * @return array Progress state.
 */
function aisle_index_start() {

	global $wpdb;

	$tables = aisle_index_tables();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb->prefix; TRUNCATE takes no parameters.
	$wpdb->query( "TRUNCATE TABLE {$tables['index_new']}" );
	$wpdb->query( "TRUNCATE TABLE {$tables['products_new']}" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return aisle_index_set_progress(
		array(
			'state'       => 'running',
			'total'       => aisle_index_countable(),
			'done'        => 0,
			'skipped'     => 0,
			'last_id'     => 0,
			'started_at'  => time(),
			'finished_at' => 0,
		)
	);
}

/**
 * Index one chunk of products into staging.
 *
 * Keyset pagination on the primary key, not `LIMIT ... OFFSET`. Deep
 * offsets get linearly slower, so the last chunk of a 20,000-product
 * catalogue would cost a hundred times the first; and an offset walk
 * silently skips or repeats rows if the catalogue changes mid-build.
 *
 * @param int $after_id Process products with an id greater than this.
 * @param int $limit    How many to take.
 * @return array processed, skipped, last_id, exhausted.
 */
function aisle_index_chunk( $after_id = 0, $limit = 0 ) {

	global $wpdb;

	$limit  = $limit ? (int) $limit : AISLE_INDEX_CHUNK;
	$tables = aisle_index_tables();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Keyset page over core posts; both values are prepared.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d
			 ORDER BY ID ASC
			 LIMIT %d",
			(int) $after_id,
			$limit
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( ! $ids ) {
		return array(
			'processed' => 0,
			'skipped'   => 0,
			'last_id'   => (int) $after_id,
			'exhausted' => true,
		);
	}

	$weights   = aisle_field_weights();
	$term_rows = array();
	$fact_rows = array();
	$skipped   = 0;
	$last_id   = (int) $after_id;

	/*
	 * Why each product was skipped, not just how many (S-26).
	 *
	 * A single counter reported "1,200 skipped" and a merchant learned
	 * nothing from it — three quite different causes were being summed.
	 * The one that matters most is an unsupported product type: on a
	 * store selling subscriptions or bookings that number IS the
	 * catalogue, and the merchant needs to be told so rather than left
	 * to conclude the plugin is broken.
	 */
	$reasons = array(
		'hidden'    => 0,
		'type'      => 0,
		'unbuyable' => 0,
		'no_text'   => 0,
	);

	$types = array();

	foreach ( $ids as $id ) {

		$id      = (int) $id;
		$last_id = $id;

		$product = wc_get_product( $id );

		if ( ! $product ) {
			continue;
		}

		/* Replaces the old `visibility => 'catalog'` query argument.
			Asking the product is equivalent and costs nothing extra,
			and it keeps the page query above a plain indexed scan. */
		if ( ! in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) ) {
			++$skipped;
			++$reasons['hidden'];
			continue;
		}

		/* S-26: the type check is asked separately from the rest, so an
			unsupported product type can be reported as itself rather
			than disappearing into a general "not purchasable" bucket.
			These are the two most different causes with the most
			similar symptom. */
		if ( ! aisle_can_auto_add( $product ) ) {

			++$skipped;
			++$reasons['type'];

			$type           = $product->get_type();
			$types[ $type ] = isset( $types[ $type ] ) ? $types[ $type ] + 1 : 1;

			continue;
		}

		/* S-19/S-20: is there something concrete to sell here at all?
			**Stock is not asked** — it is a live filter now, not an
			index-time one, so a product that sells out and comes back
			needs no rebuild. See aisle_indexable_target() (#4). */
		$target = aisle_indexable_target( $product );

		if ( ! $target ) {
			++$skipped;
			++$reasons['unbuyable'];
			continue;
		}

		$indexable = aisle_index_fields( $product );

		$tf  = array();
		$len = 0.0;

		foreach ( $indexable['fields'] as $field => $value ) {

			if ( '' === trim( (string) $value ) ) {
				continue;
			}

			foreach ( aisle_tokenise( $value ) as $token ) {
				$w            = $weights[ $field ];
				$tf[ $token ] = isset( $tf[ $token ] ) ? $tf[ $token ] + $w : $w;
				$len         += $w;
			}
		}

		if ( empty( $tf ) ) {
			++$skipped;
			++$reasons['no_text'];
			continue;
		}

		foreach ( $tf as $token => $freq ) {
			$term_rows[] = $wpdb->prepare( '(%d,%s,%f)', $id, substr( $token, 0, 64 ), $freq );
		}

		$fact_rows[] = $wpdb->prepare(
			'(%d,%d,%f,%f,%s)',
			$id,
			(int) $target['variation_id'],
			(float) $target['price'],
			$len,
			$indexable['slugs']
		);
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Every value tuple was individually run through $wpdb->prepare() above, so the implode joins strings that are ALREADY escaped; a product title cannot inject here. Table names come from $wpdb->prefix. Bulk insert rather than one query per row is the difference between one round trip and five hundred.
	foreach ( array_chunk( $term_rows, 500 ) as $rows ) {
		$wpdb->query( "INSERT INTO {$tables['index_new']} (product_id, term, tf) VALUES " . implode( ',', $rows ) );
	}

	foreach ( array_chunk( $fact_rows, 500 ) as $rows ) {
		$wpdb->query( "INSERT INTO {$tables['products_new']} (product_id, variation_id, price, len, cats) VALUES " . implode( ',', $rows ) );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	/* The object cache grows with every product loaded. Left alone it
		reaches the memory limit long before a large catalogue is
		finished, which was one of the two ways the old builder died. */
	wp_cache_flush();

	return array(
		'processed' => count( $ids ),
		'skipped'   => $skipped,
		'reasons'   => $reasons,
		'types'     => $types,
		'last_id'   => $last_id,
		'exhausted' => count( $ids ) < $limit,
	);
}

/**
 * The indexable text of one product, plus its category slugs.
 *
 * Extracted so the chunk loop stays about batching and this stays about
 * what a product contributes.
 *
 * @param WC_Product $product Product.
 * @return array
 */
function aisle_index_fields( $product ) {

	$id = $product->get_id();

	$cat_terms   = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'all' ) );
	$brand_terms = wp_get_post_terms( $id, 'product_brand', array( 'fields' => 'names' ) );

	$cat_names = array();
	$cat_slugs = array();

	if ( ! is_wp_error( $cat_terms ) ) {
		foreach ( $cat_terms as $term ) {

			$cat_names[] = $term->name;
			$cat_slugs[] = $term->slug;

			/* Store the whole ancestor chain. Without this a product
				filed only under "Sun Care" would not be found when
				filtering by "Personal Care". */
			foreach ( get_ancestors( $term->term_id, 'product_cat' ) as $ancestor_id ) {
				$ancestor = get_term( $ancestor_id, 'product_cat' );
				if ( $ancestor && ! is_wp_error( $ancestor ) ) {
					$cat_slugs[] = $ancestor->slug;
					$cat_names[] = $ancestor->name;
				}
			}
		}
	}

	/*
	 * `fields` and `slugs` are returned separately, and deliberately.
	 *
	 * Flattening them into one array put `cat_slugs` in the same list
	 * as the indexable text, so the tokeniser walked it too, looked up
	 * a field weight that does not exist, and wrote slug tokens at
	 * weight null. Those rows were dropped by the final cleanup — but
	 * only *after* the document-frequency pass had counted them, which
	 * quietly distorted the idf of every term that appears in both a
	 * slug and a description.
	 *
	 * A warning is what surfaced it. The scoring damage was silent.
	 */
	return array(
		'fields' => array(
			'name'  => $product->get_name(),
			'cats'  => implode( ' ', array_unique( $cat_names ) ),
			'brand' => is_wp_error( $brand_terms ) ? '' : implode( ' ', (array) $brand_terms ),
			'short' => $product->get_short_description(),
			'long'  => $product->get_description(),
		),
		'slugs'  => ',' . implode( ',', array_unique( $cat_slugs ) ) . ',',
	);
}


/* ============================================================
	PHASE 2 — DERIVE, THEN SWAP
	============================================================ */

/**
 * Words this catalogue puts on almost every product.
 *
 * ## What this is for, and what it is not
 *
 * On the 20,008-product fixture, six words — `built`, `last`, `use`,
 * `everyday`, `made`, `tested` — appear on 20,000 products each, from a
 * line of boilerplate in the product descriptions. That is
 * **120,000 index rows, 45% of the whole index**, and BM25 scores them
 * at 0.00019 against a top weight of 8.33. They are four orders of
 * magnitude from being able to change an ordering.
 *
 * They are not free, though. A query containing one of them takes
 * **143–222 ms** where an ordinary query takes 17–27 ms, because the
 * scoring join has to touch twenty thousand rows to add a number that
 * rounds to nothing. Real catalogues have the same shape: a shipping
 * promise, a brand tagline, a care instruction repeated on every item.
 *
 * ## Why they are recorded rather than deleted
 *
 * Deleting them at build time is the obvious move and it is wrong. A
 * shop that sells nothing but candles has `candle` on 100% of its
 * products — zero IDF, by the same arithmetic — and a customer
 * searching for "candle" would get **nothing at all**. The word carries
 * no information about *which* product, and all of the information
 * about *whether there is one*.
 *
 * So the rows stay, and `aisle_search()` skips these terms only when
 * the query has something else to go on. A query made entirely of them
 * still runs normally. Recall is unchanged by construction; only the
 * cost moves.
 *
 * @param string $index_table Table to read.
 * @param int    $n           Documents in the corpus.
 * @return void
 */
function aisle_record_common_terms( $index_table, $n ) {

	global $wpdb;

	/* Too small a corpus for "on almost everything" to mean anything.
		With forty products, a word on thirty-six is probably just what
		the shop sells. */
	if ( $n < 200 ) {
		update_option( 'aisle_common_terms', array(), false );
		return;
	}

	$floor = (int) ceil( $n * 0.9 );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; the bound is prepared. Runs once per index build.
	$terms = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT term FROM {$index_table}
			 GROUP BY term
			 HAVING COUNT(*) >= %d
			 LIMIT 200",
			$floor
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	update_option( 'aisle_common_terms', array_values( (array) $terms ), false );
}

/**
 * The words recorded by the last build as being on almost everything.
 *
 * @return string[]
 */
function aisle_common_terms() {

	$stored = get_option( 'aisle_common_terms', array() );

	return is_array( $stored ) ? $stored : array();
}

/**
 * Turn accumulated term frequencies into BM25 weights.
 *
 * **One formula, one place.** S-22 added a second caller — the
 * incremental reindex of a single product — and the obvious way to
 * write that would have been a PHP reimplementation of the same
 * arithmetic. Two copies of a scoring formula drift, and when they do
 * the symptom is that recently-edited products rank differently from
 * everything else, which nobody would think to look for.
 *
 * So the incremental path runs this same statement, narrowed by
 * `$product_id`.
 *
 *   weight = ( tf / ( tf + k1 * ( 1 - b + b * len / avg ) ) )
 *            * log( 1 + ( n - df + 0.5 ) / ( df + 0.5 ) )
 *
 * @param string $index_table    Table holding tf rows.
 * @param string $products_table Table holding len.
 * @param int    $n              Documents in the corpus.
 * @param float  $avg            Average document length.
 * @param int    $product_id     Limit to one product, or 0 for all.
 * @param array  $terms          That product's terms, to keep the df
 *                               aggregate off a full table scan.
 * @return void
 */
function aisle_index_apply_weights( $index_table, $products_table, $n, $avg, $product_id = 0, $terms = array() ) {

	global $wpdb;

	if ( $n < 1 || $avg <= 0 ) {
		return;
	}

	$params = aisle_bm25_params();
	$args   = array();

	/*
	 * Restricting the df aggregate to the terms actually involved is
	 * what makes a single-product reindex cheap. Unrestricted it is a
	 * GROUP BY over every row in the index — fine once per nightly
	 * build, ruinous once per product during a bulk import.
	 */
	$df_where = '';

	if ( $terms ) {
		$df_where = ' WHERE term IN ( ' . implode( ',', array_fill( 0, count( $terms ), '%s' ) ) . ' ) ';
		$args     = array_merge( $args, $terms );
	}

	$args[] = $params['k1'];
	$args[] = $params['b'];
	$args[] = $params['b'];
	$args[] = $avg;
	$args[] = $n;

	$scope = '';

	if ( $product_id ) {
		$scope  = ' WHERE i.product_id = %d';
		$args[] = (int) $product_id;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table names come from $wpdb->prefix; the only interpolated fragments are placeholder lists built from counts above. $args is passed as an ARRAY, which $wpdb->prepare() accepts and the sniff cannot count through — the number of placeholders and the number of values are built together above and cannot diverge.
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$index_table} i
			 INNER JOIN ( SELECT term, COUNT(*) AS df FROM {$index_table}{$df_where} GROUP BY term ) d
			     ON d.term = i.term
			 INNER JOIN {$products_table} p
			     ON p.product_id = i.product_id
			 SET i.weight =
			     ( i.tf / ( i.tf + ( %f * ( 1 - %f + ( %f * ( p.len / %f ) ) ) ) ) )
			     * LOG( 1 + ( ( %d - d.df + 0.5 ) / ( d.df + 0.5 ) ) )
			 {$scope}",
			$args
		)
	);

	/* The old builder never wrote these rows at all. Dropping them keeps
		the index the size it used to be, so a query still reads only
		rows that can affect a score. */
	if ( $product_id ) {
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$index_table} WHERE weight <= 0.0001 AND product_id = %d", $product_id )
		);
	} else {
		$wpdb->query( "DELETE FROM {$index_table} WHERE weight <= 0.0001" );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
}

/**
 * Turn accumulated term frequencies into BM25 weights, then go live.
 *
 * The whole corpus is now in staging, so `df`, `avg` and `n` are
 * finally knowable — and the arithmetic is set-based, which means one
 * statement instead of a loop over several hundred thousand rows.
 *
 * @return int Products indexed.
 */
function aisle_index_finalise() {

	global $wpdb;

	$tables = aisle_index_tables();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregates over our own staging tables; table names from $wpdb->prefix.
	$n   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['products_new']}" );
	$avg = (float) $wpdb->get_var( "SELECT AVG(len) FROM {$tables['products_new']}" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( $n < 1 || $avg <= 0 ) {
		/* Nothing usable was accumulated. Leave the live index alone —
			an empty index turns the assistant off, and doing that
			because a build produced nothing would be the worst possible
			response to it. */
		aisle_index_set_progress(
			array(
				'state'       => 'idle',
				'finished_at' => time(),
			)
		);
		return 0;
	}

	aisle_index_apply_weights( $tables['index_new'], $tables['products_new'], $n, $avg );

	/* Which words this catalogue says about everything (see below). */
	aisle_record_common_terms( $tables['index_new'], $n );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb->prefix.

	/*
	 * One atomic multi-table rename. Readers see the old index right up
	 * to the statement and the new one immediately after; there is no
	 * moment where a customer can search an empty table.
	 */
	$wpdb->query(
		"RENAME TABLE
		 {$tables['index']} TO {$tables['index']}_swap,
		 {$tables['index_new']} TO {$tables['index']},
		 {$tables['index']}_swap TO {$tables['index_new']},
		 {$tables['products']} TO {$tables['products']}_swap,
		 {$tables['products_new']} TO {$tables['products']},
		 {$tables['products']}_swap TO {$tables['products_new']}"
	);

	/* Staging now holds the previous build. Freeing it immediately
		keeps two catalogues' worth of index rows from sitting in the
		database until the next run. */
	$wpdb->query( "TRUNCATE TABLE {$tables['index_new']}" );
	$wpdb->query( "TRUNCATE TABLE {$tables['products_new']}" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	delete_transient( 'aisle_gender_map' );
	delete_transient( 'aisle_wrong_gender_men' );
	delete_transient( 'aisle_wrong_gender_women' );

	$progress = aisle_index_progress();

	update_option( 'aisle_index_built_at', current_time( 'mysql' ), false );
	update_option( 'aisle_index_products', $n, false );

	/*
	 * Learn this store's own vocabulary from the index that was just
	 * swapped in (#8).
	 *
	 * Here, and only here, because this is the one moment the whole
	 * catalogue's tokenised vocabulary exists in front of us — and
	 * because it is what a merchant asked for: no setup beyond building
	 * the index. It reads the live tables, after the swap, so it learns
	 * from what customers will actually be searching.
	 */
	$learned = aisle_vocabulary_rebuild();

	update_option( 'aisle_vocabulary_count', (int) $learned, false );
	update_option( 'aisle_index_skipped', (int) $progress['skipped'], false );

	/*
	 * The breakdown outlives the progress record (S-26).
	 *
	 * Progress is reset when the next build starts, so a merchant
	 * looking at Setup a week later would otherwise see a skipped count
	 * with no way to find out what it was made of.
	 */
	update_option(
		'aisle_index_skip_reasons',
		array(
			'reasons' => isset( $progress['reasons'] ) && is_array( $progress['reasons'] ) ? $progress['reasons'] : array(),
			'types'   => isset( $progress['types'] ) && is_array( $progress['types'] ) ? $progress['types'] : array(),
		),
		false
	);

	aisle_index_set_progress(
		array(
			'state'       => 'done',
			'done'        => $n,
			'finished_at' => time(),
		)
	);

	return $n;
}


/* ============================================================
	RUNNING IT
	============================================================ */

/**
 * Build the whole index now, in this process.
 *
 * Chunked exactly like the scheduled path, so memory stays bounded —
 * the difference is only who drives the loop. This is what WP-CLI and a
 * small store's admin button use, where waiting is fine and a queue is
 * ceremony.
 *
 * @return int Products indexed.
 */
function aisle_build_index() {

	aisle_index_start();

	$after = 0;

	do {
		if ( function_exists( 'set_time_limit' ) ) {
			/* Per chunk, not per build. The old builder asked for 300
				seconds once and hoped the catalogue fit inside it. */
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled in safe mode and on some hosts; a warning here would be noise, not information.
		}

		$result = aisle_index_chunk( $after );
		$after  = $result['last_id'];

		$progress = aisle_index_progress();

		aisle_index_set_progress(
			array_merge(
				array(
					'done'    => (int) $progress['done'] + $result['processed'],
					'skipped' => (int) $progress['skipped'] + $result['skipped'],
					'last_id' => $after,
				),
				aisle_merge_skip_reasons( $progress, $result )
			)
		);

	} while ( ! $result['exhausted'] );

	return aisle_index_finalise();
}

/**
 * Merge one batch's skip reasons into the running progress.
 *
 * Both index paths — the synchronous walk and the Action Scheduler
 * queue — accumulate identically, so a merchant sees the same breakdown
 * whichever one built their index (S-26).
 *
 * @param array $progress Current progress.
 * @param array $result   One batch result.
 * @return array The reasons and per-type tallies, merged.
 */
function aisle_merge_skip_reasons( $progress, $result ) {

	$reasons = isset( $progress['reasons'] ) && is_array( $progress['reasons'] ) ? $progress['reasons'] : array();
	$types   = isset( $progress['types'] ) && is_array( $progress['types'] ) ? $progress['types'] : array();

	foreach ( (array) ( isset( $result['reasons'] ) ? $result['reasons'] : array() ) as $key => $count ) {
		$reasons[ $key ] = ( isset( $reasons[ $key ] ) ? (int) $reasons[ $key ] : 0 ) + (int) $count;
	}

	foreach ( (array) ( isset( $result['types'] ) ? $result['types'] : array() ) as $type => $count ) {
		$types[ $type ] = ( isset( $types[ $type ] ) ? (int) $types[ $type ] : 0 ) + (int) $count;
	}

	return array(
		'reasons' => $reasons,
		'types'   => $types,
	);
}

/**
 * Whether Action Scheduler is available.
 *
 * It ships with WooCommerce, which Aisle requires — but a broken or
 * partially-loaded install should degrade to the synchronous build
 * rather than silently never indexing.
 *
 * @return bool
 */
function aisle_has_scheduler() {
	return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_unschedule_all_actions' );
}

/**
 * Start a background build.
 *
 * @return array Progress state.
 */
function aisle_index_start_async() {

	if ( ! aisle_has_scheduler() ) {
		aisle_build_index();
		return aisle_index_progress();
	}

	as_unschedule_all_actions( AISLE_INDEX_HOOK, array(), AISLE_INDEX_GROUP );

	$progress = aisle_index_start();

	as_enqueue_async_action( AISLE_INDEX_HOOK, array( 'after_id' => 0 ), AISLE_INDEX_GROUP );

	return $progress;
}

/**
 * Run one scheduled chunk, then queue the next.
 *
 * Each chunk is its own action, so a failure retries that chunk rather
 * than restarting the catalogue, and the build survives a request
 * timeout, a deploy, or a restart.
 *
 * @param int $after_id Keyset cursor.
 * @return void
 */
function aisle_index_run_chunk( $after_id = 0 ) {

	$progress = aisle_index_progress();

	/* A cancelled or superseded build must not resurrect itself from a
		queued action. */
	if ( 'running' !== $progress['state'] ) {
		return;
	}

	$result = aisle_index_chunk( (int) $after_id );

	aisle_index_set_progress(
		array_merge(
			array(
				'done'    => (int) $progress['done'] + $result['processed'],
				'skipped' => (int) $progress['skipped'] + $result['skipped'],
				'last_id' => $result['last_id'],
			),
			aisle_merge_skip_reasons( $progress, $result )
		)
	);

	if ( $result['exhausted'] ) {
		aisle_index_finalise();
		return;
	}

	as_enqueue_async_action(
		AISLE_INDEX_HOOK,
		array( 'after_id' => $result['last_id'] ),
		AISLE_INDEX_GROUP
	);
}

add_action( AISLE_INDEX_HOOK, 'aisle_index_run_chunk' );

/* ============================================================
	INCREMENTAL REINDEX (S-22)
	============================================================ */

/**
 * Re-index a single product in the live tables.
 *
 * The nightly rebuild is correct but slow to arrive: a merchant who
 * fixes a product title at 10am should not have to wait until 2am for
 * the assistant to notice. This updates one product in place, using the
 * corpus statistics as they currently stand.
 *
 * Those statistics drift very slightly between rebuilds — one product's
 * terms nudge `df`, and its length nudges the average. That is the
 * accepted trade: a slightly stale `idf` on one product is invisible in
 * ranking, whereas recomputing the whole corpus per edit is the problem
 * S-21 just removed.
 *
 * @param int $product_id Product to refresh.
 * @return bool Whether the product is in the index afterwards.
 */
function aisle_index_product( $product_id ) {

	global $wpdb;

	$product_id = (int) $product_id;
	$tables     = aisle_index_tables();

	if ( ! $product_id ) {
		return false;
	}

	/* Remove first, unconditionally. If the product has become
		unbuyable, been hidden, or been deleted, the correct end state
		is simply "absent" — and doing the delete up front means every
		one of those paths reaches it without a special case. */
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb->prefix; the id is prepared.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['index']} WHERE product_id = %d", $product_id ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['products']} WHERE product_id = %d", $product_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$product = wc_get_product( $product_id );

	if ( ! $product || 'publish' !== $product->get_status() ) {
		return false;
	}

	if ( ! in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) ) {
		return false;
	}

	/* Stock-blind, exactly as the batch build is (#4). */
	$target = aisle_indexable_target( $product );

	if ( ! $target ) {
		return false;
	}

	$indexable = aisle_index_fields( $product );
	$weights   = aisle_field_weights();

	$tf  = array();
	$len = 0.0;

	foreach ( $indexable['fields'] as $field => $value ) {

		if ( '' === trim( (string) $value ) ) {
			continue;
		}

		foreach ( aisle_tokenise( $value ) as $token ) {
			$w            = $weights[ $field ];
			$tf[ $token ] = isset( $tf[ $token ] ) ? $tf[ $token ] + $w : $w;
			$len         += $w;
		}
	}

	if ( empty( $tf ) ) {
		return false;
	}

	$term_rows = array();

	foreach ( $tf as $token => $freq ) {
		$term_rows[] = $wpdb->prepare( '(%d,%s,%f)', $product_id, substr( $token, 0, 64 ), $freq );
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Every tuple was individually prepared above; the implode joins already-escaped strings.
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$tables['products']} (product_id, variation_id, price, len, cats) VALUES (%d,%d,%f,%f,%s)",
			$product_id,
			(int) $target['variation_id'],
			(float) $target['price'],
			$len,
			$indexable['slugs']
		)
	);

	foreach ( array_chunk( $term_rows, 500 ) as $rows ) {
		$wpdb->query( "INSERT INTO {$tables['index']} (product_id, term, tf) VALUES " . implode( ',', $rows ) );
	}

	$n   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['products']}" );
	$avg = (float) $wpdb->get_var( "SELECT AVG(len) FROM {$tables['products']}" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	aisle_index_apply_weights(
		$tables['index'],
		$tables['products'],
		$n,
		$avg,
		$product_id,
		array_map(
			static function ( $token ) {
				return substr( $token, 0, 64 );
			},
			array_keys( $tf )
		)
	);

	return true;
}

add_action( 'aisle_index_product', 'aisle_index_product' );

/**
 * Queue a product for reindexing, once.
 *
 * Debounced rather than immediate. A bulk import, a price-update
 * plugin, or a `wp_update_post()` inside a loop will fire this hundreds
 * of times in one request; reindexing inline would make every one of
 * those saves pay for a database write it did not ask for, and a CSV
 * import would slow to a crawl for reasons the merchant could not see.
 *
 * Deduplicated on the product id, so a hundred saves of the same
 * product collapse into one reindex.
 *
 * @param int $product_id Product that changed.
 * @return void
 */
function aisle_queue_product_reindex( $product_id ) {

	$product_id = (int) $product_id;

	if ( ! $product_id || wp_is_post_revision( $product_id ) || wp_is_post_autosave( $product_id ) ) {
		return;
	}

	/* A full rebuild is already going to cover everything. Queuing
		single products alongside it would write into the live tables
		while the swap is pending, and then be overwritten by it. */
	$progress = aisle_index_progress();

	if ( 'running' === $progress['state'] ) {
		return;
	}

	if ( ! aisle_has_scheduler() ) {
		aisle_index_product( $product_id );
		return;
	}

	$args = array( 'product_id' => $product_id );

	if ( as_next_scheduled_action( 'aisle_index_product', $args, AISLE_INDEX_GROUP ) ) {
		return;
	}

	as_enqueue_async_action( 'aisle_index_product', $args, AISLE_INDEX_GROUP );
}

add_action( 'save_post_product', 'aisle_queue_product_reindex' );
add_action( 'woocommerce_update_product', 'aisle_queue_product_reindex' );

/**
 * Drop a deleted product from the index immediately.
 *
 * Not queued. A deleted product that lingers in the index is proposed
 * to customers and 404s when they click it, and unlike an edit there is
 * nothing to recompute — so there is no reason to wait for a queue.
 *
 * @param int          $post_id Post being removed.
 * @param WP_Post|null $post    The post, passed by `deleted_post` because
 *                              by then the row is gone and the type
 *                              cannot be looked up. Absent on
 *                              `wp_trash_post`, where it still can.
 * @return void
 */
function aisle_index_forget_product( $post_id, $post = null ) {

	global $wpdb;

	$post_id = (int) $post_id;

	if ( ! $post_id ) {
		return;
	}

	/*
	 * Products only.
	 *
	 * `deleted_post` and `wp_trash_post` fire for every post type there
	 * is, so this was running two DELETEs against the index tables every
	 * time anybody removed a blog post, a page, a revision or a menu
	 * item. They matched nothing and cost two queries each, on a site
	 * where Aisle had no business being involved at all.
	 *
	 * `deleted_post` passes the post object because by the time it fires
	 * the row is gone and `get_post_type()` cannot answer.
	 */
	$type = ( $post instanceof WP_Post ) ? $post->post_type : get_post_type( $post_id );

	if ( 'product' !== $type ) {
		return;
	}

	$tables = aisle_index_tables();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb->prefix; the id is prepared.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['index']} WHERE product_id = %d", $post_id ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['products']} WHERE product_id = %d", $post_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

add_action( 'deleted_post', 'aisle_index_forget_product', 10, 2 );
add_action( 'wp_trash_post', 'aisle_index_forget_product' );


/**
 * Abandon a running build.
 *
 * The live index is untouched — a half-finished build lives entirely in
 * staging, which is the point of building there.
 *
 * @return void
 */
function aisle_index_cancel() {

	if ( aisle_has_scheduler() ) {
		as_unschedule_all_actions( AISLE_INDEX_HOOK, array(), AISLE_INDEX_GROUP );
	}

	aisle_index_set_progress(
		array(
			'state'       => 'idle',
			'finished_at' => time(),
		)
	);
}
