<?php
/**
 * Aisle — catalogue introspection (S-13).
 *
 * Answers one question for the rest of Track C: what is actually in
 * this store? The setup wizard (S-14) proposes its opening questions
 * from this, the needs map (S-15) generates store-specific entries
 * from it, and the question sequence (S-17) derives its budget
 * brackets from its price percentiles.
 *
 * Built once, read everywhere. Two rules shape the implementation:
 *
 * 1. **Aggregate in SQL, never in PHP.** The catalogue may hold
 *    20,000 products. `wc_get_products( 'limit' => -1 )` is the call
 *    that S-21 exists to delete, and measuring it during S-11 showed
 *    what it costs. Nothing here loads a product object.
 *
 * 2. **Bounded output.** The profile is a summary, so it stays a few
 *    kilobytes whatever the catalogue size, and is safe in a
 *    transient. S-27 is removing the unbounded one; this must not add
 *    another.
 *
 * Nothing here calls out to anything.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Two sniffs are disabled for this file, because the reason is the same
 * for every query in it and repeating it ten times would bury the ones
 * that need reading. Written as single-line comments deliberately: a
 * phpcs directive inside a multi-line block comment does nothing, and
 * looks applied while the sniff still fires.
 *
 * Sniffs needing a *specific* justification — anything interpolated
 * into SQL — are disabled at the query instead, never here.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Every query here is a bounded aggregate over core tables. The WordPress API alternative is wc_get_products( 'limit' => -1 ), which is the exact call S-21 exists to delete.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- The entire profile is cached as one transient by aisle_catalog_profile(); caching each query underneath it would cache the same work twice.

/* Bumping this invalidates every cached profile in the field, which is
	what you want whenever the shape of the array below changes. */
/* 2 — #4/#7 added `categories.offer`, the level of the tree worth
	offering a customer. A stored profile from version 1 has no such key,
	so the version has to move or every install keeps the old shape until
	something else invalidates it. */
define( 'AISLE_CATALOG_PROFILE_VERSION', 2 );

/* Titles scanned for bigrams. The top pairs stabilise long before
	this, so the cap protects the two-second budget on a large
	catalogue without changing the answer. */
define( 'AISLE_CATALOG_TITLE_SAMPLE', 20000 );


/* ============================================================
	THE PROFILE
	============================================================ */

/**
 * The cached catalogue profile, building it if needed.
 *
 * @param bool $force Rebuild even if a cached profile exists.
 * @return array
 */
function aisle_catalog_profile( $force = false ) {

	$cached = get_transient( 'aisle_catalog_profile' );

	if ( ! $force
		&& is_array( $cached )
		&& isset( $cached['profile_version'] )
		&& AISLE_CATALOG_PROFILE_VERSION === $cached['profile_version'] ) {
		return $cached;
	}

	$profile = aisle_catalog_build_profile();

	set_transient( 'aisle_catalog_profile', $profile, 12 * HOUR_IN_SECONDS );

	return $profile;
}

/**
 * Build the profile from scratch.
 *
 * @return array
 */
function aisle_catalog_build_profile() {

	$started = microtime( true );

	$categories = aisle_catalog_categories();
	$prices     = aisle_catalog_price_points();
	$brands     = aisle_catalog_brand_terms();
	$bigrams    = aisle_catalog_title_bigrams();
	$types      = aisle_catalog_types();

	$profile = array(
		'profile_version' => AISLE_CATALOG_PROFILE_VERSION,
		'generated_at'    => time(),
		'products'        => $types['published'],
		'categories'      => $categories,
		'prices'          => $prices,
		'brands'          => $brands,
		'bigrams'         => $bigrams,
		'types'           => $types,
	);

	/* Recorded rather than asserted. The S-13 gate is two seconds on
		an unfamiliar catalogue, and a profile that carries its own
		build time makes that checkable on a merchant's store instead
		of only on ours. */
	$profile['duration_ms'] = (int) round( ( microtime( true ) - $started ) * 1000 );

	return $profile;
}

/**
 * Drop the cached profile.
 *
 * Hooked to the same events as the valid-id cache. Editing one product
 * rarely changes the shape of a catalogue, but a category rename or a
 * bulk import does, and a stale profile drives the wizard.
 */
function aisle_catalog_flush() {
	delete_transient( 'aisle_catalog_profile' );
}

add_action( 'save_post_product', 'aisle_catalog_flush' );
add_action( 'woocommerce_update_product', 'aisle_catalog_flush' );
add_action( 'deleted_post', 'aisle_catalog_flush' );
add_action( 'created_product_cat', 'aisle_catalog_flush' );
add_action( 'edited_product_cat', 'aisle_catalog_flush' );
add_action( 'delete_product_cat', 'aisle_catalog_flush' );


/* ============================================================
	CATEGORIES
	============================================================ */

/**
 * The product_cat tree, with counts and a depth for every term.
 *
 * One query. Two counts per term, and the difference between them is
 * the whole point:
 *
 * - `count` is `tt.count` — products assigned *directly* to that term.
 * - `total` adds every descendant.
 *
 * **A parent category's `tt.count` is usually 0**, because most stores
 * file products on leaf terms. WooCommerce papers over this in the
 * admin by filtering `get_terms` and substituting a descendant-aware
 * number from term meta, so the raw column and the number a merchant
 * sees disagree — and raw SQL sees the raw column.
 *
 * Found by running this against the small fixture, which reported
 * "Supplements 0" for a category holding all 300 products. S-14 ranks
 * its opening question by this number, so every top-level option would
 * have looked empty on a normally-organised store.
 *
 * Rolled up here rather than read from WooCommerce's term meta, which
 * is a cache that can be absent or stale on a store mid-import.
 *
 * @return array
 */
function aisle_catalog_categories() {

	global $wpdb;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregate over core taxonomy tables; no user input; the whole profile is cached by the caller.
	$rows = $wpdb->get_results(
		"SELECT t.term_id, t.name, t.slug, tt.parent, tt.count
		 FROM {$wpdb->terms} t
		 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
		 WHERE tt.taxonomy = 'product_cat'",
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( ! $rows ) {
		return array(
			'total'     => 0,
			'max_depth' => 0,
			'top'       => array(),
			'all'       => array(),
		);
	}

	$by_id = array();

	foreach ( $rows as $row ) {
		$by_id[ (int) $row['term_id'] ] = array(
			'term_id' => (int) $row['term_id'],
			'name'    => $row['name'],
			'slug'    => $row['slug'],
			'parent'  => (int) $row['parent'],
			'count'   => (int) $row['count'],
			'total'   => (int) $row['count'],
		);
	}

	$max_depth = 0;

	/* One ancestor walk per term does both jobs: it measures depth, and
		it adds that term's own products to every ancestor's total. */
	foreach ( $by_id as $id => $term ) {

		$depth  = 0;
		$parent = $term['parent'];
		$seen   = array( $id => true );

		/* $seen guards against a parent cycle. WordPress should never
			produce one, but a botched import can, and an infinite loop
			here would hang the wizard rather than report a bad tree. */
		while ( $parent && isset( $by_id[ $parent ] ) && ! isset( $seen[ $parent ] ) ) {
			$seen[ $parent ] = true;
			++$depth;
			$by_id[ $parent ]['total'] += $term['count'];

			$parent = $by_id[ $parent ]['parent'];
		}

		$by_id[ $id ]['depth'] = $depth;

		$max_depth = max( $max_depth, $depth );
	}

	/* Top-level terms ranked by how much of the catalogue sits beneath
		them. This exact list is what S-14 proposes as the opening
		question, so the order matters: the biggest part of the
		catalogue should be the first thing a customer is offered. */
	$top = array_filter(
		$by_id,
		static function ( $term ) {
			return 0 === $term['parent'];
		}
	);

	usort(
		$top,
		static function ( $a, $b ) {
			return $b['total'] <=> $a['total'];
		}
	);

	$all = array_values( $by_id );

	return array(
		'total'     => count( $by_id ),
		'max_depth' => $max_depth,
		'top'       => array_values( $top ),
		'offer'     => aisle_catalog_offer_level( $all ),
		'all'       => $all,
	);
}

/**
 * The level of the category tree worth offering a customer.
 *
 * ## Why this is not just the top level
 *
 * It was, and on the first real store the top level was a single term
 * called **"All Categories"** with the entire catalogue nested beneath
 * it. So the opening question offered one button, the Setup screen
 * offered one thing to choose from, and a merchant reasonably reported
 * that the wizard *"does not give me much to work with"*.
 *
 * A single option is not a question. There was already a fallback for a
 * store with **no** usable top-level categories — a flat shop — but a
 * store with exactly one sails past it, and one is the worse case: it
 * looks like it worked.
 *
 * So the rule is about discrimination rather than depth: take the
 * shallowest level that offers a customer a real choice, which means at
 * least two categories with products in them. A conventional store
 * stays on its top level and nothing changes; a store with one wrapper
 * term drops through it to the level that means something.
 *
 * Crew Store finding #7.
 *
 * @param array $all Every category term, with parent, total and depth.
 * @return array Terms at the chosen level, busiest first.
 */
function aisle_catalog_offer_level( $all ) {

	$by_parent = array();

	foreach ( $all as $term ) {
		$by_parent[ (int) $term['parent'] ][] = $term;
	}

	$level = isset( $by_parent[0] ) ? $by_parent[0] : array();

	$stocked = static function ( $terms ) {
		return array_values(
			array_filter(
				$terms,
				static function ( $term ) {
					return (int) $term['total'] > 0;
				}
			)
		);
	};

	/* Bounded rather than `while ( true )`. A botched import can
		produce a deeper tree than anyone intends, and a wizard that
		hangs is worse than one that offers a shallow answer. */
	for ( $depth = 0; $depth < 6; $depth++ ) {

		$usable = $stocked( $level );

		if ( count( $usable ) >= 2 ) {
			break;
		}

		$next = array();

		foreach ( $level as $term ) {
			if ( isset( $by_parent[ (int) $term['term_id'] ] ) ) {
				$next = array_merge( $next, $by_parent[ (int) $term['term_id'] ] );
			}
		}

		/* Nowhere left to descend — one category is what this store
			has, and saying so is better than inventing a second. */
		if ( ! $next ) {
			break;
		}

		$level = $next;
	}

	$usable = $stocked( $level );

	usort(
		$usable,
		static function ( $a, $b ) {
			return $b['total'] <=> $a['total'];
		}
	);

	return $usable;
}


/* ============================================================
	PRICES
	============================================================ */

/**
 * Which table to read prices from.
 *
 * WooCommerce keeps an indexed lookup table, which is enormously
 * faster than an unindexed `_price` meta scan. It should always exist
 * on a modern install, but a half-finished import or a skipped
 * migration can leave it empty, so the postmeta path stays as a
 * fallback rather than as an assumption.
 *
 * @return string Either 'lookup' or 'postmeta'.
 */
function aisle_catalog_price_source() {

	global $wpdb;

	$table = $wpdb->prefix . 'wc_product_meta_lookup';

	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

	if ( ! $exists ) {
		return 'postmeta';
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name built from $wpdb->prefix; no user input.
	$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE min_price IS NOT NULL" );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return $rows > 0 ? 'lookup' : 'postmeta';
}

/**
 * Price percentiles across the purchasable catalogue.
 *
 * Percentiles rather than an average, because retail prices are
 * heavily skewed — one $2,000 item drags a mean somewhere no customer
 * recognises. S-17 derives its budget brackets from these instead of
 * the hardcoded $20/$50/$100.
 *
 * @return array
 */
function aisle_catalog_price_points() {

	global $wpdb;

	$source = aisle_catalog_price_source();

	/*
	 * `post_type = 'product'` is doing real work here. Both the lookup
	 * table and postmeta carry a row per *variation* as well as per
	 * product, and a parent variable product already contributes its
	 * own row holding the lowest variation price. Counting both would
	 * let one shirt with twenty sizes weigh twenty times as much as one
	 * jacket, and drag every percentile toward whatever the catalogue
	 * happens to vary most.
	 *
	 * One product, one price — the price a customer sees on the
	 * listing.
	 */
	if ( 'lookup' === $source ) {
		$table = $wpdb->prefix . 'wc_product_meta_lookup';
		$from  = "FROM {$table} l
			INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
			WHERE p.post_type = 'product' AND p.post_status = 'publish'
				AND l.min_price IS NOT NULL AND l.min_price > 0";
		$col   = 'l.min_price';
	} else {
		$from = "FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key = '_price' AND p.post_type = 'product' AND p.post_status = 'publish'
				AND m.meta_value != '' AND m.meta_value + 0 > 0";
		$col  = 'm.meta_value + 0';
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fragments assembled from $wpdb properties above; no user input.
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( $total < 1 ) {
		return array(
			'source' => $source,
			'count'  => 0,
			'min'    => null,
			'p25'    => null,
			'p50'    => null,
			'p75'    => null,
			'max'    => null,
		);
	}

	/* One indexed row per percentile beats sorting the whole
		catalogue into PHP, and stays flat as the catalogue grows. */
	$at = static function ( $fraction ) use ( $wpdb, $from, $col, $total ) {

		$offset = (int) floor( ( $total - 1 ) * $fraction );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Offset is prepared; the rest is assembled from $wpdb properties.
		$value = $wpdb->get_var(
			$wpdb->prepare( "SELECT {$col} {$from} ORDER BY {$col} ASC LIMIT 1 OFFSET %d", $offset )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return null === $value ? null : round( (float) $value, 2 );
	};

	return array(
		'source' => $source,
		'count'  => $total,
		'min'    => $at( 0 ),
		'p25'    => $at( 0.25 ),
		'p50'    => $at( 0.50 ),
		'p75'    => $at( 0.75 ),
		'max'    => $at( 1 ),
	);
}


/* ============================================================
	BRANDS
	============================================================ */

/**
 * Brand terms, from whichever taxonomy this store actually uses.
 *
 * WooCommerce ships `product_brand`, but stores arrive with Perfect
 * Brands, YITH, Berocket or a `pa_brand` attribute instead. Detecting
 * the taxonomy rather than assuming one is the difference between
 * working on a stranger's store and working on ours.
 *
 * @return array
 */
function aisle_catalog_brand_terms() {

	global $wpdb;

	$known = array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'berocket_brand', 'pa_brand' );

	$candidates = array();

	foreach ( get_object_taxonomies( 'product' ) as $taxonomy ) {
		if ( in_array( $taxonomy, $known, true ) || preg_match( '/brand/i', $taxonomy ) ) {
			$candidates[] = $taxonomy;
		}
	}

	if ( ! $candidates ) {
		return array(
			'taxonomy' => null,
			'total'    => 0,
			'top'      => array(),
		);
	}

	$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Taxonomy names are placeholders; only their count is interpolated.
	// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The %s placeholders are inside $placeholders, built above as one per taxonomy, so the sniff cannot see them. $candidates supplies exactly that many values.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT tt.taxonomy, t.name, t.slug, tt.count
			 FROM {$wpdb->terms} t
			 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
			 WHERE tt.taxonomy IN ({$placeholders}) AND tt.count > 0
			 ORDER BY tt.count DESC
			 LIMIT 50",
			$candidates
		),
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

	if ( ! $rows ) {
		/* The taxonomy is registered but nobody has used it. Reported
			as a real answer, not as an absence — "this store has no
			brands" is information S-15 needs. */
		return array(
			'taxonomy' => $candidates[0],
			'total'    => 0,
			'top'      => array(),
		);
	}

	$top = array();

	foreach ( $rows as $row ) {
		$top[] = array(
			'name'  => $row['name'],
			'slug'  => $row['slug'],
			'count' => (int) $row['count'],
		);
	}

	return array(
		'taxonomy' => $rows[0]['taxonomy'],
		'total'    => count( $top ),
		'top'      => $top,
	);
}


/* ============================================================
	TITLE BIGRAMS
	============================================================ */

/**
 * Normalise a title into a word sequence.
 *
 * Deliberately not `aisle_tokenise()`. That one injects a singular
 * beside every plural, which is right for matching and wrong here —
 * it would invent adjacent pairs that never appeared in any title.
 * The normalisation rules are otherwise identical.
 *
 * @param string $text Raw title.
 * @return array
 */
function aisle_catalog_words( $text ) {

	$text = wp_strip_all_tags( (string) $text );
	$text = remove_accents( $text );
	$text = strtolower( $text );
	$text = preg_replace( '/[^a-z0-9\s]+/', ' ', $text );
	$text = preg_replace( '/\s+/', ' ', $text );

	return array_values( array_filter( explode( ' ', trim( $text ) ) ) );
}

/**
 * The most frequent adjacent word pairs in product titles.
 *
 * "whey protein", "vitamin c", "trail runners" — the phrases a
 * customer would actually type. S-15 turns the top of this list into
 * needs-map entries for a catalogue nobody has seen.
 *
 * @return array
 */
function aisle_catalog_title_bigrams() {

	global $wpdb;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Titles only, bounded by a prepared LIMIT; no user input.
	$titles = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_title FROM {$wpdb->posts}
			 WHERE post_type = 'product' AND post_status = 'publish' AND post_title != ''
			 LIMIT %d",
			AISLE_CATALOG_TITLE_SAMPLE
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( ! $titles ) {
		return array();
	}

	$stop   = aisle_stopwords();
	$counts = array();

	foreach ( $titles as $title ) {

		$words = aisle_catalog_words( $title );
		$last  = count( $words ) - 1;

		for ( $i = 0; $i < $last; $i++ ) {

			$a = $words[ $i ];
			$b = $words[ $i + 1 ];

			/* Pairs are built from the full sequence so adjacency
				stays truthful, then dropped if either half is noise.
				Filtering the words first would manufacture "gift
				wife" out of "gift for my wife". */
			if ( isset( $stop[ $a ] ) || isset( $stop[ $b ] ) ) {
				continue;
			}

			if ( strlen( $a ) < 2 || strlen( $b ) < 2 ) {
				continue;
			}

			$pair = $a . ' ' . $b;

			$counts[ $pair ] = isset( $counts[ $pair ] ) ? $counts[ $pair ] + 1 : 1;
		}
	}

	arsort( $counts );

	$out = array();

	foreach ( array_slice( $counts, 0, 30, true ) as $pair => $count ) {
		/* A pair seen once is a product name, not a pattern. */
		if ( $count < 2 ) {
			break;
		}
		$out[] = array(
			'pair'  => $pair,
			'count' => $count,
		);
	}

	return $out;
}


/* ============================================================
	PRODUCT TYPES
	============================================================ */

/**
 * Which product types this store actually uses.
 *
 * "In use" means products of that type exist, which is the question
 * that matters — an active extension with no products attached
 * changes nothing about how the assistant should behave. S-19 guards
 * variable, grouped and external; S-26 has to decline subscriptions,
 * bookings and bundles gracefully.
 *
 * @return array
 */
function aisle_catalog_types() {

	global $wpdb;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregate over core taxonomy tables; no user input.
	$rows = $wpdb->get_results(
		"SELECT t.slug, tt.count
		 FROM {$wpdb->terms} t
		 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
		 WHERE tt.taxonomy = 'product_type'",
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$by_type = array();

	foreach ( (array) $rows as $row ) {
		$by_type[ $row['slug'] ] = (int) $row['count'];
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Count over core posts table; no user input.
	$variations = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts}
		 WHERE post_type = 'product_variation' AND post_status = 'publish'"
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Count over core posts table; no user input.
	$published = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts}
		 WHERE post_type = 'product' AND post_status = 'publish'"
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$count = static function ( $slug ) use ( $by_type ) {
		return isset( $by_type[ $slug ] ) ? $by_type[ $slug ] : 0;
	};

	return array(
		'published'         => $published,
		'variations'        => $variations,
		'by_type'           => $by_type,

		/* Named flags rather than making every caller remember which
			slug a given extension registers. */
		'has_variable'      => $count( 'variable' ) > 0 || $variations > 0,
		'has_grouped'       => $count( 'grouped' ) > 0,
		'has_external'      => $count( 'external' ) > 0,
		'has_subscriptions' => $count( 'subscription' ) > 0 || $count( 'variable-subscription' ) > 0,
		'has_bundles'       => $count( 'bundle' ) > 0,
		'has_bookings'      => $count( 'booking' ) > 0,
		'has_composites'    => $count( 'composite' ) > 0,
	);
}
