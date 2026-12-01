<?php
/**
 * Aisle — search index and scoring.
 *
 * A BM25 index over every product, held in two small tables.
 * Scoring runs in SQL, so a query touches only the rows for the
 * words actually asked about rather than loading the catalogue
 * into PHP.
 *
 * Nothing here calls out to anything.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* The long description gets the lowest per-word weight only
	because it is the longest field. In practice it produces most
	of the matches, which is the point of indexing it. */
function aisle_field_weights() {
	return array(
		'name'  => 5.0,
		'cats'  => 3.0,
		'brand' => 3.0,
		'short' => 2.0,
		'long'  => 1.0,
	);
}


/* ============================================================
	TOKENISING
	============================================================ */

/**
 * Remove words the catalogue says about everything — unless they are
 * all the query has.
 *
 * The last index build recorded which terms sit on 90% or more of the
 * catalogue (`aisle_record_common_terms()`). BM25 already scores them
 * at roughly nothing, so they cannot change an ordering; what they do
 * is make the scoring join touch every row in the shop. On the
 * 20,008-product fixture that is the difference between a 17 ms query
 * and a 222 ms one.
 *
 * **The guard matters more than the optimisation.** A shop that sells
 * only candles has `candle` on every product, and a customer searching
 * "candle" must not be told there is nothing. So when dropping these
 * words would leave the query with nothing to match, they stay and the
 * query runs as it always did — slower, and correct.
 *
 * @param array $terms Expanded query terms.
 * @return array
 */
function aisle_drop_common_terms( $terms ) {

	$terms = array_values( array_unique( (array) $terms ) );

	if ( count( $terms ) < 2 ) {
		return $terms;
	}

	$common = aisle_common_terms();

	if ( ! $common ) {
		return $terms;
	}

	$kept = array_values( array_diff( $terms, $common ) );

	/* Every word the customer used is one this catalogue repeats
		everywhere. Keep them: a slow honest answer beats a fast empty
		one. */
	if ( ! $kept ) {
		return $terms;
	}

	/*
	 * ## "Something else remains" is not "something else matches"
	 *
	 * The first version of this stopped here, and the S-31 gate caught
	 * what that costs. Its scenario is a customer typing a near-miss of
	 * a real word — `everydayware` — which a merchant then maps to
	 * `everyday`. The query becomes two terms, one of them junk and one
	 * of them the only thing that could match. Dropping the common one
	 * left `everydayware`, which is in no product, and the search
	 * returned **nothing** where it had just been taught the answer.
	 *
	 * So the survivors have to be checked against the index before the
	 * common words are given up. One indexed lookup, and only on
	 * queries that contain a near-universal word in the first place —
	 * which are exactly the queries where the alternative is scanning
	 * twenty thousand rows.
	 */
	global $wpdb;

	$table = $wpdb->prefix . 'aisle_index';
	$slots = implode( ',', array_fill( 0, count( $kept ), '%s' ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix; placeholders are built one per term directly above and every value is bound.
	$matchable = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE term IN ({$slots}) LIMIT 1",
			$kept
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	/* Nothing left that any product has. The common words were the
		whole query after all. */
	return $matchable ? $kept : $terms;
}

/**
 * The singular forms of a word, if it looks plural.
 *
 * ## What was wrong with stripping "es"
 *
 * The rule was: a word longer than four characters ending in `s` loses
 * its last two letters if it ends in `es`, otherwise its last one.
 * Measured against twelve ordinary retail plurals, **five never yielded
 * their singular**:
 *
 *     shoes     -> sho          (wanted shoe)
 *     candles   -> candl        (wanted candle)
 *     shelves   -> shelv        (wanted shelf)
 *     knives    -> kniv         (wanted knife)
 *     batteries -> batteri      (wanted battery)
 *
 * The `es` branch is the main fault. English only inserts an `e` before
 * the plural `s` after a sibilant — *box·es*, *watch·es*, *dress·es*.
 * Everywhere else the `e` belongs to the word: *candle·s*, *plate·s*,
 * *shoe·s*. Stripping two letters from those removes a letter of the
 * word itself, and the singular a customer types becomes unreachable.
 *
 * It also invented tokens from words that are not plural at all —
 * `canvas -> canva`, `dress -> dres`, `brass -> bras`,
 * `business -> busines` — because they merely end in `s`.
 *
 * ## The rule now
 *
 * Sibilant before the `es`, strip `es`. Otherwise strip only the `s`.
 * Words ending `ss` are not plural. `ies` becomes `y`; `ves` offers
 * both `f` and `fe`, because *shelves* and *knives* need different
 * endings and guessing wrong costs a miss.
 *
 * **Still crude on purpose.** This is not a stemmer and should not
 * become one: heavier stemming creates false matches that are harder to
 * debug than misses, which is the judgement the original comment made
 * and it was the right one. Everything here is a rule an English
 * speaker would recognise, and every form is *added* alongside the
 * original word rather than replacing it — so this can raise recall and
 * cannot lower it.
 *
 * @param string $word A lowercase token.
 * @return string[] Zero or more singular forms.
 */
function aisle_singulars( $word ) {

	$len = strlen( $word );

	if ( $len < 4 || 's' !== substr( $word, -1 ) ) {
		return array();
	}

	/* Not plurals. `ss` never marks one, and `us`/`is` endings are
		Latin singulars far more often than they are anything else. */
	if ( in_array( substr( $word, -2 ), array( 'ss', 'us', 'is' ), true ) ) {
		return array();
	}

	$out = array();

	if ( 'ies' === substr( $word, -3 ) && $len > 4 ) {

		/* batteries -> battery */
		$out[] = substr( $word, 0, -3 ) . 'y';

	} elseif ( 'ves' === substr( $word, -3 ) && $len > 4 ) {

		/* shelves -> shelf, knives -> knife. Both, because the ending
			cannot be told from the plural and a wrong guess is a miss. */
		$stem  = substr( $word, 0, -3 );
		$out[] = $stem . 'f';
		$out[] = $stem . 'fe';

	} elseif ( 'es' === substr( $word, -2 ) && aisle_sibilant_before_es( $word ) ) {

		/* boxes -> box, watches -> watch, dresses -> dress */
		$out[] = substr( $word, 0, -2 );

	} else {

		/* candles -> candle, shoes -> shoe, vitamins -> vitamin */
		$out[] = substr( $word, 0, -1 );
	}

	return array_values(
		array_filter(
			$out,
			static function ( $form ) {
				return strlen( $form ) > 2;
			}
		)
	);
}

/**
 * Does this `-es` word have a sibilant in front of the ending?
 *
 * The test for whether the `e` is part of the plural marker or part of
 * the word. `-ses`, `-xes`, `-zes`, `-ches`, `-shes` take `es`;
 * everything else took a bare `s` and already ended in `e`.
 *
 * @param string $word A lowercase token ending in `es`.
 * @return bool
 */
function aisle_sibilant_before_es( $word ) {

	$stem = substr( $word, 0, -2 );

	if ( strlen( $stem ) < 2 ) {
		return false;
	}

	if ( in_array( substr( $stem, -2 ), array( 'ch', 'sh' ), true ) ) {
		return true;
	}

	return in_array( substr( $stem, -1 ), array( 's', 'x', 'z' ), true );
}

function aisle_tokenise( $text ) {

	$text = wp_strip_all_tags( (string) $text );

	/*
	 * Decode entities, or `&amp;` is indexed as the word **amp**.
	 *
	 * `wp_strip_all_tags()` removes markup and leaves entities alone,
	 * and WordPress stores `&` in post content encoded. So every
	 * product whose title or description contained an ampersand
	 * contributed a junk token: on the 20,000-product fixture,
	 * **1,632 products carried `amp`**.
	 *
	 * Three costs, in rising order of seriousness: wasted index rows;
	 * an inflated document length on every affected product, which
	 * skews the BM25 normalisation that divides by it; and a customer
	 * searching for an amplifier matching sixteen hundred vitamins.
	 *
	 * Found by the vocabulary pass in #8, which learned `amp` as though
	 * it were a word the shop sells — the first thing to look at every
	 * token in the index and ask what it means.
	 */
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

	$text = remove_accents( $text );
	$text = strtolower( $text );
	$text = preg_replace( '/[^a-z0-9\s]+/', ' ', $text );
	$text = preg_replace( '/\s+/', ' ', $text );

	$stop = aisle_stopwords();
	$out  = array();

	foreach ( array_filter( explode( ' ', trim( $text ) ) ) as $word ) {

		if ( strlen( $word ) < 2 || isset( $stop[ $word ] ) ) {
			continue;
		}

		$out[] = $word;

		/* Light plural handling so "vitamins" finds "vitamin".
			Still deliberately crude — see aisle_singulars(). */
		foreach ( aisle_singulars( $word ) as $singular ) {
			if ( ! isset( $stop[ $singular ] ) ) {
				$out[] = $singular;
			}
		}
	}

	return $out;
}

/**
 * Expand what was typed using the needs map.
 * Longer phrases win, so "gift for wife" beats "gift" and the
 * result narrows rather than broadens.
 */
/**
 * Does this query contain that map phrase, as language rather than as
 * a run of characters?
 *
 * ## Why `strpos()` stopped being good enough
 *
 * It was, while the map held generic sentences ("something for dry
 * skin") and category names. Matching those as substrings is right —
 * they arrive inside a longer sentence and are meant to.
 *
 * #8 added 144 **single words** learned from the catalogue, and a
 * single word matched as a substring collides with everything that
 * contains its letters. On the fixture, `supplementware` picked up the
 * `supplements` category because "supplement" is inside it. So would
 * "supplementary" on a store selling both stationery and vitamins.
 *
 * That is the failure mode that made finding #2 expensive — **a wrong
 * category filter returns nothing** — so a feature meant to widen the
 * vocabulary would have narrowed the results. Found by the S-31 gate,
 * which needs a phrase that finds nothing and could no longer construct
 * one.
 *
 * A single-word phrase now has to match a whole word. A multi-word
 * phrase keeps substring matching, because that is how it is used.
 *
 * @param string $raw    The query, lowercased and accent-stripped.
 * @param string $phrase A map key.
 * @return bool
 */
function aisle_phrase_in( $raw, $phrase ) {

	if ( '' === $phrase ) {
		return false;
	}

	/* Multi-word phrases are meant to be found inside a sentence. */
	if ( false !== strpos( $phrase, ' ' ) ) {
		return false !== strpos( $raw, $phrase );
	}

	if ( false === strpos( $raw, $phrase ) ) {
		return false;
	}

	/* Cheap pre-check passed; now ask whether it is a word. Word
		characters only on either side — "sleep" matches "for sleep"
		and "sleep." but not "sleepwear". */
	return 1 === preg_match( '/(?<![a-z0-9])' . preg_quote( $phrase, '/' ) . '(?![a-z0-9])/', $raw );
}

function aisle_expand_query( $text ) {

	$raw   = remove_accents( strtolower( (string) $text ) );
	$map   = aisle_needs_map();
	$terms = aisle_tokenise( $text );
	$cats  = array();
	$hits  = array();

	uksort(
		$map,
		function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);

	foreach ( $map as $phrase => $entry ) {

		if ( ! aisle_phrase_in( $raw, $phrase ) ) {
			continue;
		}

		$hits[] = $phrase;

		if ( ! empty( $entry['terms'] ) ) {
			foreach ( (array) $entry['terms'] as $term ) {
				$terms = array_merge( $terms, aisle_tokenise( $term ) );
			}
		}

		if ( ! empty( $entry['cats'] ) ) {
			$cats = array_merge( $cats, (array) $entry['cats'] );
		}
	}

	return array(
		'terms'   => array_values( array_unique( $terms ) ),
		'cats'    => array_values( array_unique( $cats ) ),
		'matched' => $hits,
	);
}


/* ============================================================
	SPLITTING A MESSAGE INTO SEPARATE NEEDS

	"something to drink with friends and something for the sun"
	is two requests. Searching for both at once fails: the
	category filters are OR'd but the ranking is not, so whichever
	need matches more strongly takes every slot in the list.

	Each need is searched on its own and the results interleaved.
	============================================================ */

function aisle_split_needs( $query, $base_cats = array() ) {

	$query = trim( (string) $query );

	if ( '' === $query ) {
		return array(
			array(
				'query' => '',
				'cats'  => (array) $base_cats,
			),
		);
	}

	/* Split on the words people actually use to join two requests */
	$parts = preg_split(
		'/\s*(?:,|;|\band also\b|\band\b|\bplus\b|\balso\b|\bas well as\b|\btambien\b|\by\b|\bademas\b)\s*/iu',
		remove_accents( $query )
	);

	$parts = array_values( array_filter( array_map( 'trim', (array) $parts ) ) );

	if ( count( $parts ) < 2 ) {
		return array(
			array(
				'query' => $query,
				'cats'  => (array) $base_cats,
			),
		);
	}

	/* Keep only the fragments that actually point at something,
		so "with my friends" does not become a search of its own. */

	$needs = array();

	foreach ( $parts as $part ) {

		$expanded = aisle_expand_query( $part );

		if ( empty( $expanded['matched'] ) && count( $expanded['terms'] ) < 1 ) {
			continue;
		}

		$needs[] = array(
			'query' => $part,
			/* A fragment with its own category takes it; one
				without inherits whatever the customer chose. */
			'cats'  => ! empty( $expanded['cats'] ) ? array() : (array) $base_cats,
		);
	}

	/* Nothing survived the filter — treat it as one request */
	if ( empty( $needs ) ) {
		return array(
			array(
				'query' => $query,
				'cats'  => (array) $base_cats,
			),
		);
	}

	/* More than four is almost always over-splitting */
	if ( count( $needs ) > 4 ) {
		$needs = array_slice( $needs, 0, 4 );
	}

	return $needs;
}

/**
 * Split a message into needs, resolving ONE of them with a
 * disambiguation answer.
 *
 * ## What this exists to stop
 *
 * "I need a phone, snacks and drinks" asks one question — *what kind of
 * drinks?* — and the answer used to be written to `$slots['cats']`,
 * which `aisle_split_needs()` then handed to **every** fragment without
 * a category of its own. So the phone was searched for inside
 * alcoholic drinks, the snacks were too, and the customer was told
 * "Nothing came up" for two of the three things they asked for while
 * the third worked perfectly.
 *
 * A disambiguation answers the fragment it came from. Nothing else in
 * the message asked the question, so nothing else inherits the answer.
 *
 * @param string $query     The whole message, as typed.
 * @param string $word      The ambiguous word that was asked about.
 * @param array  $picked    The choice the customer made.
 * @param array  $base_cats Categories the customer chose earlier, if any.
 * @return array List of needs, each with 'query' and 'cats'.
 */
function aisle_needs_with_choice( $query, $word, $picked, $base_cats = array() ) {

	$needs = aisle_split_needs( $query, $base_cats );
	$cats  = aisle_choice_cats( $picked );
	$terms = isset( $picked['terms'] ) ? $picked['terms'] : '';

	$resolved = false;

	foreach ( $needs as $index => $need ) {

		if ( false === stripos( $need['query'], $word ) ) {
			continue;
		}

		$needs[ $index ]['query'] = trim( str_ireplace( $word, $terms, $need['query'] ) );
		$needs[ $index ]['cats']  = $cats;

		$resolved = true;
	}

	/*
	 * The fragment carrying the ambiguous word did not survive the
	 * split — it was too thin to point at anything on its own, which
	 * happens with a message like "something, and a drink".
	 *
	 * Add it as its own need rather than spreading its categories over
	 * the others. Losing the answer to a question the customer was
	 * just asked is worse than an extra search, and poisoning the
	 * other needs with it is worse than both.
	 */
	if ( ! $resolved && '' !== trim( $terms ) ) {
		$needs[] = array(
			'query' => $terms,
			'cats'  => $cats,
		);
	}

	return $needs;
}


/* ============================================================
	GENDERED CATEGORIES
	Personal Care carries Men's and Women's variants throughout —
	Shaving, Hair Care, Deodorants, Fragrances, Dental Care and
	Bath & Body. Asking about gender therefore narrows the search
	for real rather than for show.
	============================================================ */

function aisle_gendered_child( $parent_slug, $gender ) {

	if ( ! in_array( $gender, array( 'men', 'women' ), true ) ) {
		return '';
	}

	$cache = get_transient( 'aisle_gender_map' );

	if ( ! is_array( $cache ) ) {
		$cache = array();
	}

	$key = $parent_slug . '|' . $gender;

	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}

	$found  = '';
	$parent = get_term_by( 'slug', $parent_slug, 'product_cat' );

	if ( $parent && ! is_wp_error( $parent ) ) {

		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $parent->term_id,
				'hide_empty' => false,
			)
		);

		$needle = ( 'men' === $gender ) ? "men's" : "women's";

		if ( ! is_wp_error( $children ) ) {
			foreach ( $children as $child ) {
				$name = strtolower( $child->name );
				/* "Men's" must not match inside "Women's" */
				if ( 0 === strpos( $name, $needle ) ) {
					$found = $child->slug;
					break;
				}
			}
		}
	}

	$cache[ $key ] = $found;
	set_transient( 'aisle_gender_map', $cache, WEEK_IN_SECONDS );

	return $found;
}

/**
 * Categories that belong to one gender only, regardless of where
 * they sit in the tree. Asking for men's personal care must not
 * return feminine hygiene just because that category has no
 * men's counterpart to swap it for.
 */
function aisle_gender_only_cats() {
	/*
	 * **Words, not slugs.** This list used to be twenty-two category
	 * slugs lifted straight from the store Aisle was forked out of —
	 * `shavers-trimmers`, `makeup`, `womens-bath-body` and the rest —
	 * and it is the last place in the plugin where rule six was still
	 * being broken: *terms are portable, categories are generated.*
	 *
	 * Two things were wrong with it, and the second is the reason this
	 * was worth changing rather than just documenting:
	 *
	 * 1. On any store but that one the slugs matched nothing, so the
	 *    feature quietly did nothing at all.
	 * 2. On a store that happens to use one of those slugs it did
	 *    something **wrong**. `shavers-trimmers` was listed as men-only,
	 *    so a customer who answered "for women" silently stopped being
	 *    shown shavers and trimmers. Plenty of women buy both.
	 *
	 * So the men list is now empty, and deliberately. Nothing on the old
	 * one — shaving, hair care, deodorant, fragrance, dental care, bath
	 * and body — belongs to one gender; what belongs to one gender is a
	 * category a merchant has *named* for it, and
	 * `aisle_is_wrong_gender()` already detects that from the name.
	 *
	 * What is left is the small set of areas that genuinely are
	 * sex-specific whatever a shop calls them. Matched against the
	 * category's **name**, so it works on a store that files them under
	 * any slug at all.
	 *
	 * @return array<string,string[]> Lowercase name fragments.
	 */
	return array(
		'women' => array(
			'feminine hygiene',
			'feminine care',
			'menstrual',
			'sanitary protection',
			'period care',
			'tampons',
		),
		'men'   => array(),
	);
}

/**
 * The words a shop uses to mark a category for one gender.
 *
 * ## Why a prefix match was not enough
 *
 * This was `0 === strpos( $name, "women's" )` — a **prefix** match on
 * one exact spelling. A shop calling the department "Sportswear for
 * Women", "Ladies Sportswear" or "Ropa para Mujeres" got no gender
 * handling at all, silently, and the customer's answer to "Who is it
 * for?" did nothing.
 *
 * Crew Store is in Panama and its catalogue is bilingual, so the
 * Spanish is not decoration.
 *
 * **Word boundaries, not substrings.** `men` must not match inside
 * `women`, which is exactly what a `strpos()` would do and is the
 * reason the prefix form was chosen in the first place. A boundary
 * match gets both: `men` matches "Men's" and "for Men" and not "Women".
 * It also means the possessive needs no entry of its own — the
 * apostrophe is a boundary.
 *
 * @return array<string,string[]>
 */
function aisle_gender_words() {

	/**
	 * Filters the words that mark a category as one gender's.
	 *
	 * @param array $words Gender => list of single words.
	 */
	return (array) apply_filters(
		'aisle_gender_words',
		array(
			'men'   => array( 'men', 'mens', 'male', 'males', 'gents', 'gentlemen', 'boys', 'hombre', 'hombres', 'caballero', 'caballeros', 'nino', 'ninos' ),
			'women' => array( 'women', 'womens', 'female', 'females', 'ladies', 'lady', 'girls', 'mujer', 'mujeres', 'dama', 'damas', 'nina', 'ninas' ),
		)
	);
}

/**
 * Is this category named for one gender?
 *
 * @param string $name   Category name.
 * @param string $gender 'men' or 'women'.
 * @return bool
 */
function aisle_name_has_gender( $name, $gender ) {

	$name  = remove_accents( strtolower( (string) $name ) );
	$words = aisle_gender_words();

	if ( empty( $words[ $gender ] ) ) {
		return false;
	}

	foreach ( (array) $words[ $gender ] as $word ) {
		if ( aisle_phrase_in( $name, $word ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Does this category's name mark it as belonging to one sex only?
 *
 * @param string $name   Category name.
 * @param string $gender 'men' or 'women'.
 * @return bool
 */
function aisle_name_is_gender_only( $name, $gender ) {

	$name  = strtolower( (string) $name );
	$lists = aisle_gender_only_cats();

	if ( empty( $lists[ $gender ] ) ) {
		return false;
	}

	foreach ( $lists[ $gender ] as $fragment ) {
		if ( false !== strpos( $name, $fragment ) ) {
			return true;
		}
	}

	return false;
}

/**
 * True when a category belongs to the other gender and should be
 * dropped rather than searched.
 */
function aisle_is_wrong_gender( $slug, $gender ) {

	$slug  = sanitize_title( $slug );
	$other = ( 'men' === $gender ) ? 'women' : 'men';

	/* A slug the merchant named for a gender. This is a naming
		convention rather than a specific store's taxonomy, so it is
		portable. */
	$prefix = ( 'men' === $other ) ? 'mens-' : 'womens-';

	if ( 0 === strpos( $slug, $prefix ) ) {
		return true;
	}

	/* "womens-" starts with "mens-" is false, but "mens-" is a
		substring of "womens-", so check the term itself too. */
	$term = get_term_by( 'slug', $slug, 'product_cat' );

	if ( $term && ! is_wp_error( $term ) ) {

		$name  = strtolower( $term->name );
		$badge = ( 'men' === $other ) ? "men's" : "women's";

		if ( 0 === strpos( $name, $badge ) ) {
			return true;
		}

		/* And the areas that are sex-specific whatever they are
			called — matched on the name, not on a slug this plugin
			could not possibly know. */
		if ( aisle_name_is_gender_only( $name, $other ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Apply gender to a category list.
 *
 * Three things happen, in order:
 *   1. A category with a gendered child is swapped for it
 *   2. A category belonging to the other gender is dropped
 *   3. What is left is searched as-is
 *
 * Step 2 is the one that matters. Without it, asking for men's
 * personal care returned feminine hygiene, because that category
 * has no men's counterpart to swap it for and so was left alone.
 */
function aisle_apply_gender( $cats, $gender ) {

	if ( ! in_array( $gender, array( 'men', 'women' ), true ) ) {
		return $cats;
	}

	$out = array();

	foreach ( (array) $cats as $slug ) {

		if ( aisle_is_wrong_gender( $slug, $gender ) ) {
			continue;
		}

		/*
		 * ## The parent is KEPT, not swapped for the gendered child
		 *
		 * This used to read `$out[] = $child ? $child : $slug;` — find a
		 * child called "Women's Sportswear" and search that **instead**
		 * of Sportswear. Juan, from Crew Store: *"when I ask shopping
		 * assistant for women's sportwear it returns with nothing but I
		 * do have a lot of unisex sportwear."*
		 *
		 * Reproduced before it was touched, with
		 * `npm run probe:gender`: a parent holding four unisex products
		 * and a women's child holding two returned **two** for "for
		 * women". Every unisex product was filtered out by the swap, and
		 * on a store whose gendered child is thin or empty the answer is
		 * nothing at all.
		 *
		 * Narrowing was never this function's job. The other gender is
		 * already removed **at product level** by
		 * `aisle_wrong_gender_ids()`, which reads the store's own
		 * category names and excludes anything filed under the other
		 * badge — so keeping the parent cannot leak men's leggings into
		 * a women's list. That was checked rather than assumed; it is
		 * the half of this change that could have made things worse.
		 *
		 * The child is still added alongside. A product carries its
		 * whole ancestor chain in the index, so the child matches
		 * nothing the parent does not — but `cats` is a scored field,
		 * so a product filed under "Women's Sportswear" earns the match
		 * twice and sorts above the unisex stock. Which is the order a
		 * customer who said "for women" wants.
		 */
		$out[] = $slug;

		$child = aisle_gendered_child( $slug, $gender );

		if ( $child ) {
			$out[] = $child;
		}
	}

	return array_values( array_unique( $out ) );
}

/**
 * Product IDs that sit in a category belonging to the other
 * gender. Used to exclude them from results outright.
 *
 * A parent category like Personal Care legitimately contains
 * both, so filtering by category alone cannot catch this — the
 * exclusion has to happen at product level.
 */
function aisle_wrong_gender_ids( $gender ) {

	if ( ! in_array( $gender, array( 'men', 'women' ), true ) ) {
		return array();
	}

	$cached = get_transient( 'aisle_wrong_gender_v2_' . $gender );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	global $wpdb;

	$other = ( 'men' === $gender ) ? 'women' : 'men';
	$slugs = array();
	$mine  = array();

	/*
	 * Read off this store's own categories, every time. The seed list
	 * of slugs that used to start this array belonged to one shop and
	 * is gone — see `aisle_gender_only_cats()`.
	 */
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		)
	);

	if ( ! is_wp_error( $terms ) ) {

		foreach ( $terms as $term ) {

			$name = $term->name;

			if ( aisle_name_has_gender( $name, $other ) || aisle_name_is_gender_only( $name, $other ) ) {
				$slugs[] = $term->slug;
			}

			if ( aisle_name_has_gender( $name, $gender ) || aisle_name_is_gender_only( $name, $gender ) ) {
				$mine[] = $term->slug;
			}
		}
	}

	$slugs = array_values( array_unique( array_map( 'sanitize_title', $slugs ) ) );
	$mine  = array_values( array_unique( array_map( 'sanitize_title', $mine ) ) );

	if ( empty( $slugs ) ) {
		set_transient( 'aisle_wrong_gender_v2_' . $gender, array(), DAY_IN_SECONDS );
		return array();
	}

	$table   = $wpdb->prefix . 'aisle_products';
	$clauses = array();
	$params  = array();

	foreach ( $slugs as $slug ) {
		$clauses[] = 'cats LIKE %s';
		$params[]  = '%,' . $wpdb->esc_like( $slug ) . ',%';
	}

	/*
	 * ## A product filed under BOTH genders is not the wrong gender
	 *
	 * This used to be "in any of the other gender's categories" and
	 * nothing else, which is the defect Crew Store reported the second
	 * time:
	 *
	 * > *"THE UNISEX ITEMS I HAVE THEM IN CATEGORIES FOR MEN AND FOR
	 * > WOMEN! AISLE IS IGNORING COMPLETELY THE SUBCATEGORIES."*
	 *
	 * Cross-filing a unisex t-shirt under Men's Sportswear **and**
	 * Women's Sportswear is the ordinary way to make it appear wherever
	 * a shopper looks. Under the old rule it appeared in neither: asking
	 * for women excluded it for being in a men's category, and asking
	 * for men excluded it for being in a women's one. A shop that files
	 * its unisex range this way — which is most of them — lost all of it
	 * from every gendered list.
	 *
	 * Being in the other gender's category is only disqualifying when
	 * the product is **not also** in this gender's. That is the whole
	 * fix, and it is one `AND NOT` clause.
	 *
	 * The category filter is not what does this. `aisle_apply_gender()`
	 * decides which categories to search; this decides which products to
	 * throw away afterwards, and it runs whatever the filter said — which
	 * is why the previous release's change to the filter could not have
	 * helped and did not.
	 */
	$keep = array();

	foreach ( $mine as $slug ) {
		$keep[]   = 'cats LIKE %s';
		$params[] = '%,' . $wpdb->esc_like( $slug ) . ',%';
	}

	$where = '( ' . implode( ' OR ', $clauses ) . ' )';

	if ( $keep ) {
		$where .= ' AND NOT ( ' . implode( ' OR ', $keep ) . ' )';
	}

	/*
	 * $clauses is built here, one entry per slug, and every entry is the
	 * literal string 'cats LIKE %s' — never anything derived from input.
	 * $params supplies exactly one bound value per clause. The sniff
	 * cannot see through implode(), which is the whole of its objection.
	 */
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- See above; the table name comes from $wpdb->prefix and every value is bound.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT product_id FROM {$table} WHERE " . $where,
			$params
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	$ids = array_map( 'absint', (array) $ids );

	set_transient( 'aisle_wrong_gender_v2_' . $gender, $ids, DAY_IN_SECONDS );

	return $ids;
}


/* ============================================================
	BUILDING THE INDEX
	============================================================ */

function aisle_index_count() {
	global $wpdb;
	$table = $wpdb->prefix . 'aisle_products';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is $wpdb->prefix plus a literal; there are no values to bind. A table name cannot be a placeholder.
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
}

function aisle_index_built_at() {
	return get_option( 'aisle_index_built_at', '' );
}

/*
 * aisle_build_index() moved to includes/indexer.php in S-21.
 *
 * It used to live here and load the whole catalogue with
 * wc_get_products( 'limit' => -1 ), holding every product's term
 * frequencies in memory until the last one was read. Fine at 400
 * products, fatal at 20,000.
 *
 * The replacement is different enough in shape to deserve its own
 * file -- accumulate in chunks, derive the weights in one SQL pass,
 * swap staging into place -- rather than a rewrite in place here.
 *
 * This file keeps the reading half: tokenising and searching.
 */

/* Nightly. A product edited during the day shifts the maths only
	slightly, which is not worth a rebuild per save. */
add_action( 'init', 'aisle_schedule_index' );
function aisle_schedule_index() {
	if ( ! wp_next_scheduled( 'aisle_rebuild_index' ) ) {
		wp_schedule_event( time() + ( 2 * HOUR_IN_SECONDS ), 'daily', 'aisle_rebuild_index' );
	}
}

/* The nightly job queues the build rather than running it inline
	(S-21). A cron request that tries to index 20,000 products in one
	pass is the timeout this slice exists to remove — and unlike the
	admin button, nobody is watching it fail. */
add_action( 'aisle_rebuild_index', 'aisle_index_start_async' );


/* ============================================================
	SEARCHING
	Nothing here runs until the assistant has asked its questions.
	Category and price go into the SQL, so a query reads only the
	rows that could possibly match.
	============================================================ */

/**
 * Search the index.
 *
 * ## `near_price` — the budget choosing the products, not only refusing them
 *
 * A category answer carries no words, so the search browses the chosen
 * categories, and until 1.0.12 it browsed them **cheapest first**:
 * `ORDER BY p.price ASC LIMIT 25`. The budget only ever acted as a
 * ceiling. So every list, whatever it was built for, was drawn from the
 * twenty-five cheapest products in each category — and the list's own
 * caps (fourteen lines, six of each) put a hard ceiling on what those
 * could add up to. On the test catalogue that ceiling was **$415**: a
 * $500, a $1,500 and a $5,000 budget all produced the identical list,
 * in categories whose average product costs about $90. Crew Store found
 * it the honest way — $5,000 asked for, under $500 proposed.
 *
 * `near_price` is the price one line of the list should cost. Browsing
 * orders by closeness to it, so a small budget still gets inexpensive
 * things and a large one gets the shop's better products. With words to
 * match it only breaks ties — relevance is not touched.
 *
 * Closeness is `|price - p| / (price + p)`: the same ordering as the
 * distance between the logarithms (it is a monotone function of the
 * ratio), so $10 against $20 counts the same as $100 against $200, but
 * written with nothing beyond arithmetic. `LN()` would have been the
 * obvious spelling, and it does not exist in every SQL engine
 * WordPress runs on — WordPress Playground, where the plugin review
 * tests, is SQLite.
 *
 * @param array $args query, cats, gender, max_price, min_price,
 *                    near_price, limit, exclude.
 * @return array{results:array,matched:array,terms:array,error:string}
 */
function aisle_search( $args = array() ) {

	global $wpdb;

	$args = wp_parse_args(
		$args,
		array(
			'query'      => '',
			'cats'       => array(),
			'gender'     => '',
			'max_price'  => 0,
			'min_price'  => 0,
			'near_price' => 0,
			'limit'      => 20,
			'exclude'    => array(),
		)
	);

	if ( ! aisle_index_count() ) {
		return array(
			'results' => array(),
			'matched' => array(),
			'terms'   => array(),
			'error'   => 'index_empty',
		);
	}

	$expanded = aisle_expand_query( $args['query'] );
	$terms    = aisle_drop_common_terms( $expanded['terms'] );
	$cats     = array_values( array_unique( array_merge( (array) $args['cats'], $expanded['cats'] ) ) );
	$cats     = aisle_apply_gender( $cats, $args['gender'] );

	/* Drop products belonging to the other gender outright. A
		parent category legitimately holds both, so this cannot be
		done with a category filter alone. */
	if ( in_array( $args['gender'], array( 'men', 'women' ), true ) ) {
		$args['exclude'] = array_merge(
			(array) $args['exclude'],
			aisle_wrong_gender_ids( $args['gender'] )
		);
	}

	$index    = $wpdb->prefix . 'aisle_index';
	$products = $wpdb->prefix . 'aisle_products';
	$params   = array();

	if ( empty( $terms ) ) {

		/* No words to go on — browse the chosen categories. WooCommerce's
			own lookup table rides along for what shoppers bought and how
			they rated it (S2, 1.0.15) — see the ORDER BY below. */
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$sql    = "SELECT p.product_id, p.variation_id, 0 AS score FROM {$products} p LEFT JOIN {$lookup} l ON l.product_id = p.product_id WHERE 1=1";

	} else {

		$placeholders = implode( ',', array_fill( 0, count( $terms ), '%s' ) );
		$params       = array_merge( $params, $terms );

		$sql = "SELECT i.product_id, p.variation_id, SUM(i.weight) AS score
				FROM {$index} i
				INNER JOIN {$products} p ON p.product_id = i.product_id
				WHERE i.term IN ({$placeholders})";
	}

	if ( ! empty( $cats ) ) {
		$clauses = array();
		foreach ( $cats as $slug ) {
			$clauses[] = 'p.cats LIKE %s';
			$params[]  = '%,' . $wpdb->esc_like( sanitize_title( $slug ) ) . ',%';
		}
		$sql .= ' AND (' . implode( ' OR ', $clauses ) . ')';
	}

	if ( $args['max_price'] > 0 ) {
		$sql     .= ' AND p.price <= %f';
		$params[] = (float) $args['max_price'];
	}

	if ( $args['min_price'] > 0 ) {
		$sql     .= ' AND p.price >= %f';
		$params[] = (float) $args['min_price'];
	}

	if ( ! empty( $args['exclude'] ) ) {
		$sql .= ' AND p.product_id NOT IN (' . implode( ',', array_map( 'absint', (array) $args['exclude'] ) ) . ')';
	}

	/* variation_id joins the GROUP BY rather than relying on MySQL to
		infer the functional dependency from the 1:1 join. Under
		ONLY_FULL_GROUP_BY, which some managed hosts set, inference is
		not something to depend on. */
	$near = (float) $args['near_price'];

	if ( $near > 0 ) {

		/* Two placeholders for the one value: the expression names it
			twice. See the docblock for why this and not LN(). */
		$closeness = '( ABS( p.price - %f ) / ( p.price + %f ) )';

		/*
		 * Near the price, and then what shoppers actually buy (S2, 1.0.15).
		 *
		 * Browsing a category by price alone took whichever product sat
		 * nearest the target, to the cent — the 1.0.14 audit got socks
		 * at $31.55 because they were 45 cents closer than anything else,
		 * whatever the shop sells most of. Now everything within about a
		 * quarter of the target counts as the right price, and among
		 * those the best sellers come first, then the best rated, then
		 * the nearest. A shop with no sales recorded yet orders exactly
		 * as before, because the band holds the nearest products anyway.
		 */
		if ( empty( $terms ) ) {

			$sql .= " ORDER BY ( {$closeness} <= 0.12 ) DESC, COALESCE( l.total_sales, 0 ) DESC, COALESCE( l.average_rating, 0 ) DESC, {$closeness} ASC, p.price ASC LIMIT %d";

			$params[] = $near;
			$params[] = $near;

		} else {

			$sql .= " GROUP BY i.product_id, p.variation_id ORDER BY score DESC, {$closeness} ASC LIMIT %d";
		}

		$params[] = $near;
		$params[] = $near;

	} else {

		$sql .= empty( $terms )
			? ' ORDER BY p.price ASC LIMIT %d'
			: ' GROUP BY i.product_id, p.variation_id ORDER BY score DESC, p.price ASC LIMIT %d';
	}

	/*
	 * Fetch more rows than are wanted, then stop at `limit`.
	 *
	 * The index is stock-blind on purpose (Crew Store #4), so a row the
	 * SQL counts towards its LIMIT can be a product that sold out this
	 * morning — and stock is only asked below, in PHP. A LIMIT of 25
	 * over a category where twenty of the nearest products are out of
	 * stock returned five, and the list built from them stopped short
	 * for a reason nobody could see. The upsell asks for one row: when
	 * that one was out of stock it offered nothing at all, however many
	 * buyable products sat behind it.
	 *
	 * The loop below stops as soon as it has `limit` buyable rows, so
	 * the extra rows cost a slightly larger result set and nothing else
	 * when stock is healthy.
	 */
	$want     = max( 1, (int) $args['limit'] );
	$params[] = min( 400, max( $want * 4, $want + 20 ) );

	/*
	 * $sql is assembled above from literal fragments only. Every value a
	 * caller supplies enters as a %s, %f or %d placeholder with a
	 * matching entry in $params; the one interpolated fragment is an id
	 * list passed through array_map( 'absint', … ), which can only
	 * produce integers. The sniff objects to prepare() receiving a
	 * variable, which it cannot follow.
	 */
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- See above.
	$rows    = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	$rows    = array_values( (array) $rows );
	$results = array();

	/*
	 * Candidates loaded a batch at a time (P1, 1.0.15).
	 *
	 * Each row below becomes a `wc_get_product()`, and with nothing
	 * primed every one of them was its own handful of queries — post,
	 * meta, terms — so one answer cost about 300 queries for three
	 * categories and about 540 for five. Priming the next batch loads
	 * the posts, their meta and their terms in three queries. Batches
	 * rather than every row at once, because the loop usually stops
	 * long before the over-fetch above runs out, and loading meta for
	 * rows that are never read is a cost too. `npm run measure:queries`
	 * prints the numbers.
	 */
	$batch  = $want + 5;
	$primed = 0;

	foreach ( $rows as $at => $row ) {

		if ( count( $results ) >= $want ) {
			break;
		}

		if ( $at >= $primed ) {
			_prime_post_caches( array_map( 'intval', wp_list_pluck( array_slice( $rows, $at, $batch ), 'product_id' ) ), true, true );
			$primed = $at + $batch;
		}

		$product = wc_get_product( $row['product_id'] );

		if ( ! $product ) {
			continue;
		}

		/*
		 * Re-resolve rather than trusting the index row. The index is
		 * rebuilt nightly, so between builds a variation can sell out
		 * or a product can change type, and proposing from a stale row
		 * is exactly the silent failure S-19 removes. S-22's
		 * incremental reindex narrows the window; it does not close it.
		 */
		$target = aisle_purchasable_target( $product );

		if ( ! $target ) {
			continue;
		}

		/*
		 * The budget is enforced against the **resolved** price, not
		 * the indexed one.
		 *
		 * Since #4 the index is stock-blind, so `p.price` can be a
		 * variation that is currently out of stock — the cheapest size
		 * at 18.00 when the cheapest one anybody can buy is 22.00. The
		 * SQL filter above admitted that product to a 20.00 budget and
		 * the line then rendered at 22.00, over budget, which is the
		 * "shows a price nobody can pay" failure S-19 exists to
		 * prevent, arriving from a new direction.
		 *
		 * The SQL clause stays as a cheap pre-filter that keeps the
		 * result set small. This is the one that has to be right.
		 */
		if ( $args['max_price'] > 0 && (float) $target['price'] > (float) $args['max_price'] ) {
			continue;
		}

		if ( $args['min_price'] > 0 && (float) $target['price'] < (float) $args['min_price'] ) {
			continue;
		}

		$results[] = array(
			'product_id'      => (int) $row['product_id'],
			'variation_id'    => (int) $target['variation_id'],
			'variation_label' => $target['label'],
			'score'           => round( (float) $row['score'], 3 ),
			'name'            => $product->get_name(),
			'price'           => (float) $target['price'],
			'permalink'       => get_permalink( $row['product_id'] ),
		);
	}

	if ( empty( $results ) && '' !== trim( (string) $args['query'] ) ) {
		aisle_log_unmatched( $args['query'], $cats );
	}

	return array(
		'results' => $results,
		'matched' => $expanded['matched'],
		'terms'   => $terms,
		'error'   => '',
	);
}


/* ============================================================
	UNMATCHED QUERIES
	The feedback loop. Every miss is recorded in the customer's
	own words; reading this and adding map entries is the only
	thing that improves match quality over time.
	============================================================ */

function aisle_log_unmatched( $query, $cats = array() ) {

	$query = trim( mb_substr( wp_strip_all_tags( (string) $query ), 0, 200 ) );

	if ( '' === $query ) {
		return;
	}

	$log = get_option( 'aisle_unmatched', array() );

	if ( ! is_array( $log ) ) {
		$log = array();
	}

	$key = md5( strtolower( $query ) );

	if ( isset( $log[ $key ] ) ) {
		$log[ $key ]['count'] = (int) $log[ $key ]['count'] + 1;
		$log[ $key ]['last']  = current_time( 'mysql' );
	} else {
		$log[ $key ] = array(
			'query' => $query,
			'cats'  => implode( ', ', (array) $cats ),
			'count' => 1,
			'last'  => current_time( 'mysql' ),
		);
	}

	if ( count( $log ) > 300 ) {
		uasort(
			$log,
			function ( $a, $b ) {
				return strcmp( $b['last'], $a['last'] );
			}
		);
		$log = array_slice( $log, 0, 300, true );
	}

	update_option( 'aisle_unmatched', $log, false );
}
