<?php
/**
 * Aisle — vocabulary learned from the catalogue (Crew Store #8).
 *
 * ## What this is for
 *
 * The needs map has had three sources: a base map of about 223 generic
 * phrases, three vertical **packs** of trade language, and a
 * store-derived layer built from category names and frequent title
 * bigrams.
 *
 * The packs are a fixed set of three. On the first real store all three
 * matched, and a merchant reasonably pointed out that three
 * vocabularies do not describe a catalogue: *"I need it to learn the
 * vocabulary of what the website sells, automatically, without any
 * setup more than building the index with one click."*
 *
 * So this learns instead of choosing. It reads the index that was just
 * built and asks one question of every word in it:
 *
 *   **when a customer types this word, is there one part of the shop
 *   they almost certainly mean?**
 *
 * A word that concentrates in a single category becomes a map entry
 * pointing at that category. A word spread evenly across the catalogue
 * is left alone — BM25 already ranks it, and pinning it to whichever
 * category happened to hold slightly more of it would be worse than
 * doing nothing. That is the same reasoning that keeps title bigrams
 * category-free in `aisle_needs_map_generated()`.
 *
 * ## Why it runs against the index rather than the products
 *
 * The index is already tokenised, stopworded and de-duplicated by the
 * same code the search uses, so a word learned here is a word a query
 * can actually match. Learning from raw titles would produce entries
 * keyed on text no tokeniser would ever emit — the classic vocabulary
 * that looks right in a table and never fires.
 *
 * It also means this costs nothing extra to keep current: it runs when
 * the index is built, which is the one moment the catalogue's whole
 * vocabulary is already in front of us.
 *
 * ## Bounded on purpose
 *
 * Every query here is capped, and the whole pass is bounded by the
 * number of categories rather than by the size of the catalogue. A
 * 20,000-product store has the same shape of work as a 200-product one,
 * because the expensive dimension — terms — is only ever touched
 * through a `LIMIT`.
 *
 * Nothing here calls out to anything.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How much of a word's use must sit in one category to call it that
 * category's word.
 *
 * Two thirds, not a bare majority. At 51% a word that is merely a bit
 * more common in one aisle would start filtering customers into it, and
 * a wrong category filter returns nothing — the failure mode that made
 * finding #2 so expensive. The cost of being cautious here is a word
 * left to BM25, which is what would have happened anyway.
 */
define( 'AISLE_VOCAB_CONCENTRATION', 0.66 );

/** A word has to appear on at least this many products to be learned. */
define( 'AISLE_VOCAB_MIN_PRODUCTS', 3 );

/** Words considered per category, most common first. */
define( 'AISLE_VOCAB_PER_CATEGORY', 40 );

/** Total entries kept. Bounded so the map stays loadable on any host. */
define( 'AISLE_VOCAB_MAX', 600 );

/**
 * Learn the store's vocabulary from the index that was just built.
 *
 * @return array Phrase => cats/terms, as the needs map wants it.
 */
function aisle_learn_vocabulary() {

	global $wpdb;

	$tables = aisle_index_tables();

	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['products']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix; this runs once per index build.

	if ( $total < 1 ) {
		return array();
	}

	$profile = aisle_catalog_profile();
	$learned = array();

	foreach ( $profile['categories']['all'] as $term ) {

		if ( (int) $term['total'] < AISLE_VOCAB_MIN_PRODUCTS ) {
			continue;
		}

		$slug = $term['slug'];

		/*
		 * The words this category's products are made of.
		 *
		 * `cats` holds the whole ancestor chain wrapped in commas, so a
		 * LIKE on ',slug,' matches a product filed anywhere beneath
		 * this term as well as directly in it — the same match the
		 * search uses, so what is learned here and what can be
		 * filtered later cannot disagree.
		 */
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix; the slug is bound. Runs once per index build.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.term AS word, COUNT(*) AS hits
				 FROM {$tables['index']} i
				 INNER JOIN {$tables['products']} p ON p.product_id = i.product_id
				 WHERE p.cats LIKE %s
				 GROUP BY i.term
				 HAVING hits >= %d
				 ORDER BY hits DESC
				 LIMIT %d",
				'%,' . $wpdb->esc_like( $slug ) . ',%',
				AISLE_VOCAB_MIN_PRODUCTS,
				AISLE_VOCAB_PER_CATEGORY
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! $rows ) {
			continue;
		}

		$words = wp_list_pluck( $rows, 'word' );
		$here  = array();

		foreach ( $rows as $row ) {
			$here[ $row['word'] ] = (int) $row['hits'];
		}

		/* How often each of those words appears in the whole
			catalogue. One query for the batch rather than one per
			word — the difference between 2 queries per category and
			41. */
		$placeholders = implode( ',', array_fill( 0, count( $words ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders are built one per word directly above; table names come from $wpdb->prefix.
		$everywhere = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term AS word, COUNT(*) AS hits
				 FROM {$tables['index']}
				 WHERE term IN ({$placeholders})
				 GROUP BY term",
				$words
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$filler = aisle_filler_words();

		foreach ( $everywhere as $row ) {

			$word = $row['word'];
			$all  = (int) $row['hits'];

			/* Common words are not the shop's words, however
				concentrated they happen to be (1.0.15). The audit found
				"not", "while", "based" and "taken" learned as belonging
				to one part of the catalogue — each of them then steering
				any customer who used it towards that category. */
			if ( isset( $filler[ $word ] ) ) {
				continue;
			}

			/* Two-letter tokens are fragments, not words — `co` from
				"& Co" was learned as an apparel word on the fixture.
				The tokeniser keeps them because they are occasionally
				real in a query; nothing is gained by teaching one. */
			if ( strlen( $word ) < 3 ) {
				continue;
			}

			if ( $all < AISLE_VOCAB_MIN_PRODUCTS || ! isset( $here[ $word ] ) ) {
				continue;
			}

			/* Spread across the shop — leave it to BM25. */
			if ( ( $here[ $word ] / $all ) < AISLE_VOCAB_CONCENTRATION ) {
				continue;
			}

			/* Already generic. The base map and the packs are written
				by hand and know more than a frequency count does, so
				they win rather than being overwritten by it. */
			if ( isset( $learned[ $word ] ) && $learned[ $word ]['share'] >= ( $here[ $word ] / $all ) ) {
				continue;
			}

			$learned[ $word ] = array(
				'cats'  => array( $slug ),
				'terms' => array( $word ),
				'share' => $here[ $word ] / $all,
				'hits'  => $here[ $word ],
			);
		}
	}

	/* Strongest first, then capped — a store with a deep tree can
		produce more of these than anybody needs, and the ones worth
		keeping are the least ambiguous. */
	uasort(
		$learned,
		static function ( $a, $b ) {
			if ( $a['share'] === $b['share'] ) {
				return $b['hits'] <=> $a['hits'];
			}
			return $b['share'] <=> $a['share'];
		}
	);

	$learned = array_slice( $learned, 0, AISLE_VOCAB_MAX, true );

	$out = array();

	foreach ( $learned as $word => $entry ) {
		$out[ $word ] = array(
			'cats'  => $entry['cats'],
			'terms' => $entry['terms'],
		);
	}

	return $out;
}

/**
 * Learn, and store what was learned.
 *
 * Called at the end of an index build. Stored rather than computed on
 * demand because the queries above are cheap **once** and would not be
 * cheap on every request — and because a merchant should be able to see
 * what their store taught the assistant.
 *
 * @return int How many entries were learned.
 */
function aisle_vocabulary_rebuild() {

	$learned = aisle_learn_vocabulary();

	update_option( 'aisle_vocabulary', $learned, false );
	update_option( 'aisle_vocabulary_built_at', current_time( 'mysql' ), false );

	return count( $learned );
}

/**
 * The learned vocabulary, as the needs map wants it.
 *
 * @return array
 */
function aisle_vocabulary_map() {

	$stored = get_option( 'aisle_vocabulary', array() );

	/* Filtered on the way out as well as on the way in, so a store
		upgrading to 1.0.15 stops being steered by a filler word learned
		under an earlier version without waiting for the next build. */
	return is_array( $stored ) ? array_diff_key( $stored, aisle_filler_words() ) : array();
}
