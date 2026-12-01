<?php
/**
 * Aisle — the opening question set (S-14).
 *
 * The first thing a customer is asked, and the last thing that was
 * hardcoded to one shop. `aisle_need_options()` used to return seven
 * fixed entries built around a Panama ship-chandler's catalogue —
 * "Gifts from Panama", `vitamins-multivitamins`, `panama-originals`.
 * On anybody else's store every one of those matched nothing, so the
 * assistant asked a confident question and then found no products
 * whatever the customer picked.
 *
 * ## The rule that shapes this file
 *
 * **A store that never opens the wizard must still work.** WooCommerce
 * requires products to function without extensive configuration, and a
 * setup screen that must be completed before anything happens is the
 * same failure as a hardcoded map, just with more steps.
 *
 * So the question set is *derived* from the catalogue and stored only
 * when a merchant chooses to change it. Confirmation is optional; the
 * defaults are live from activation.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Openings offered at once. More than this and the customer is reading
	a menu rather than answering a question. */
define( 'AISLE_MAX_QUESTIONS', 8 );

/**
 * Categories that are never a useful thing to ask about.
 *
 * @return array
 */
function aisle_skip_slugs() {
	return array( 'uncategorized', 'uncategorised' );
}

/**
 * Build an opening question set from the catalogue itself.
 *
 * Top-level categories, ranked by how much of the catalogue sits
 * beneath them — which is why S-13 had to compute a descendant rollup
 * before this slice could mean anything. Ranked by the raw `count`
 * these would all have read zero on a normally-organised store, because
 * products are filed on leaf terms.
 *
 * @return array Keyed by slug, in the shape aisle_need_options() returns.
 */
function aisle_generate_questions() {

	$profile = aisle_catalog_profile();
	$skip    = aisle_skip_slugs();
	$out     = array();

	/* The level worth offering, not necessarily the top one — a store
		may wrap its whole catalogue in a single term (#7). */
	foreach ( $profile['categories']['offer'] as $term ) {

		if ( count( $out ) >= AISLE_MAX_QUESTIONS ) {
			break;
		}

		if ( in_array( $term['slug'], $skip, true ) || $term['total'] < 1 ) {
			continue;
		}

		$out[ $term['slug'] ] = array(
			'label'  => $term['name'],
			'cats'   => array( $term['slug'] ),
			/* Gender is one facet among many and is not a question most
				catalogues need. S-17 makes it configurable properly;
				until then it stays off rather than being guessed at. */
			'gender' => false,
			'count'  => (int) $term['total'],
		);
	}

	/*
	 * A catalogue with no usable top-level categories is not a broken
	 * store — it is a flat one, which is common on small shops. Falling
	 * back to the busiest categories at any depth keeps the assistant
	 * useful instead of offering an empty question.
	 */
	if ( ! $out ) {

		$all = $profile['categories']['all'];

		usort(
			$all,
			static function ( $a, $b ) {
				return $b['total'] <=> $a['total'];
			}
		);

		foreach ( $all as $term ) {

			if ( count( $out ) >= AISLE_MAX_QUESTIONS ) {
				break;
			}

			if ( in_array( $term['slug'], $skip, true ) || $term['total'] < 1 ) {
				continue;
			}

			$out[ $term['slug'] ] = array(
				'label'  => $term['name'],
				'cats'   => array( $term['slug'] ),
				'gender' => false,
				'count'  => (int) $term['total'],
			);
		}
	}

	return $out;
}

/**
 * The question set the merchant confirmed, if they confirmed one.
 *
 * @return array|null
 */
function aisle_stored_questions() {

	$stored = get_option( 'aisle_questions', null );

	if ( ! is_array( $stored ) || ! $stored ) {
		return null;
	}

	return $stored;
}

/**
 * Save a question set.
 *
 * @param array $questions Question set, or an empty array to revert to
 *                         the generated one.
 * @return void
 */
function aisle_save_questions( $questions ) {

	if ( ! $questions ) {
		delete_option( 'aisle_questions' );
		return;
	}

	update_option( 'aisle_questions', $questions, false );
}

/**
 * The opening question set in use.
 *
 * Stored if a merchant has edited one, generated from the catalogue
 * otherwise. **Never hardcoded**, which is the whole point of S-14.
 *
 * @return array
 */
function aisle_need_options() {

	$stored = aisle_stored_questions();

	if ( null !== $stored ) {
		return $stored;
	}

	return aisle_generate_questions();
}

/**
 * Every category a merchant could put in the opening question.
 *
 * `aisle_generate_questions()` proposes a shortlist — the busiest
 * categories at the level worth offering. This is the whole catalogue,
 * so the Setup screen can show a merchant their own tree and let them
 * choose. Crew Store finding #7: *"I need it to show all my categories
 * mapping for me to select each one that I would like"*.
 *
 * Empty categories are left out. Offering a customer a button that
 * leads nowhere is the failure this plugin keeps being about.
 *
 * @return array Slug => label, cats, gender, count, depth.
 */
function aisle_available_questions() {

	$profile = aisle_catalog_profile();
	$skip    = aisle_skip_slugs();
	$out     = array();

	$all = $profile['categories']['all'];

	usort(
		$all,
		static function ( $a, $b ) {
			return $b['total'] <=> $a['total'];
		}
	);

	foreach ( $all as $term ) {

		if ( in_array( $term['slug'], $skip, true ) || (int) $term['total'] < 1 ) {
			continue;
		}

		$out[ $term['slug'] ] = array(
			'label'  => $term['name'],
			'cats'   => array( $term['slug'] ),
			'gender' => false,
			'count'  => (int) $term['total'],
			'depth'  => isset( $term['depth'] ) ? (int) $term['depth'] : 0,
		);
	}

	return $out;
}

/**
 * Turn posted wizard rows into a question set.
 *
 * Labels are the merchant's own words and may legitimately be anything;
 * the category slugs are not free text and are checked against the
 * catalogue, so a hand-edited form cannot point the assistant at a
 * taxonomy term that does not exist.
 *
 * @param array $labels Slug => label.
 * @param array $order  Slugs, in the order to keep.
 * @return array
 */
function aisle_questions_from_input( $labels, $order ) {

	/* Validated against **every** category the store has, not against
		the handful Aisle proposes. A merchant choosing a category the
		default set did not suggest is the whole point of the screen
		(#7); it is a hand-edited slug for a term that does not exist
		that has to be refused. */
	$available = aisle_available_questions();
	$out       = array();

	foreach ( (array) $order as $slug ) {

		$slug = sanitize_key( $slug );

		if ( ! isset( $available[ $slug ] ) ) {
			continue;
		}

		$label = isset( $labels[ $slug ] ) ? sanitize_text_field( wp_unslash( $labels[ $slug ] ) ) : '';

		$out[ $slug ] = array(
			'label'  => '' !== $label ? $label : $available[ $slug ]['label'],
			'cats'   => $available[ $slug ]['cats'],
			'gender' => false,
			'count'  => $available[ $slug ]['count'],
		);
	}

	return $out;
}
