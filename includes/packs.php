<?php
/**
 * Aisle — vertical starter packs (S-16).
 *
 * The base map (S-15) covers language every shopper uses: colours,
 * materials, occasions, "for my dad". A pack adds the vocabulary of one
 * trade — the words a supplements customer uses that a homeware
 * customer never would.
 *
 * ## Why packs are not just a bigger base map
 *
 * Vertical vocabulary collides. "Cut" is a garment shape in apparel and
 * a wound in first aid. "Volume" is hair product in beauty and capacity
 * in homeware. Loading every trade's words at once makes each one
 * noisier, and the noise lands on exactly the stores that were matching
 * cleanly before.
 *
 * So a pack is opt-in, and the default is whichever pack the catalogue
 * looks like — detected, not asked, for the same reason S-14's question
 * set is generated rather than demanded.
 *
 * ## Three at launch, and why these three
 *
 * - **Supplements** — the widest gap between what a customer says
 *   ("something for sleep", "build muscle") and what a product is
 *   called ("Magnesium Glycinate"). That gap is the whole reason a
 *   guided assistant beats a search box.
 * - **Apparel** — the variable-product vertical, and the one S-19
 *   largely exists for.
 * - **Home & living** — the "I don't know what I want" case, where
 *   customers genuinely cannot self-serve.
 *
 * Deliberately **not** auto parts or hardware first: both are
 * fitment-driven — *"will this fit a 2015 Civic"* — which needs
 * compatibility data this plugin does not model. A weak pack there
 * would read as the product being wrong rather than early.
 *
 * Gifting is **not** a pack. It is already in the base map, because
 * "gift for my mum" is asked of a supplements shop as often as a
 * homeware one. A gifting pack would make that language available only
 * to stores that opted into it.
 *
 * Every entry follows the S-15 rule: **terms, never categories.**
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The packs available to a store.
 *
 * @return array
 */
function aisle_available_packs() {

	return array(

		'supplements' => array(
			'label'   => __( 'Supplements & nutrition', 'webtech-solutions-guided-shopping-assistant' ),
			/* Words in a category name or product title that suggest
				this trade. Matched loosely — a store only needs to look
				like this vertical, not be filed under it. */
			'detect'  => array( 'supplement', 'vitamin', 'protein', 'nutrition', 'wellness', 'health' ),
			'entries' => array(
				'whey isolate'         => array( 'terms' => array( 'whey', 'isolate', 'protein' ) ),
				'casein'               => array( 'terms' => array( 'casein', 'protein', 'slow release' ) ),
				'mass gainer'          => array( 'terms' => array( 'gainer', 'protein', 'calorie', 'bulk' ) ),
				'bcaa'                 => array( 'terms' => array( 'bcaa', 'amino', 'recovery' ) ),
				'amino acids'          => array( 'terms' => array( 'amino', 'bcaa', 'glutamine' ) ),
				'beta alanine'         => array( 'terms' => array( 'beta-alanine', 'beta alanine', 'endurance' ) ),
				'electrolytes'         => array( 'terms' => array( 'electrolyte', 'hydration', 'salts' ) ),
				'omega 3'              => array( 'terms' => array( 'omega', 'fish oil', 'epa', 'dha' ) ),
				'fish oil'             => array( 'terms' => array( 'omega', 'fish oil' ) ),
				'probiotics'           => array( 'terms' => array( 'probiotic', 'gut', 'flora', 'digestive' ) ),
				'prebiotic'            => array( 'terms' => array( 'prebiotic', 'fibre', 'gut' ) ),
				'melatonin'            => array( 'terms' => array( 'melatonin', 'sleep', 'night' ) ),
				'ashwagandha'          => array( 'terms' => array( 'ashwagandha', 'adaptogen', 'stress' ) ),
				'l theanine'           => array( 'terms' => array( 'theanine', 'calm', 'focus' ) ),
				'magnesium glycinate'  => array( 'terms' => array( 'magnesium', 'glycinate', 'sleep' ) ),
				'zinc'                 => array( 'terms' => array( 'zinc', 'immune' ) ),
				'iron'                 => array( 'terms' => array( 'iron', 'ferrous', 'energy' ) ),
				'b complex'            => array( 'terms' => array( 'b complex', 'b12', 'energy', 'vitamin' ) ),
				'vitamin d'            => array( 'terms' => array( 'vitamin d', 'd3' ) ),
				'biotin'               => array( 'terms' => array( 'biotin', 'hair', 'nails' ) ),
				'glucosamine'          => array( 'terms' => array( 'glucosamine', 'joint', 'mobility' ) ),
				'creatine monohydrate' => array( 'terms' => array( 'creatine', 'monohydrate', 'strength' ) ),
				'capsules'             => array( 'terms' => array( 'capsule', 'tablet', 'softgel' ) ),
				'powder'               => array( 'terms' => array( 'powder', 'scoop', 'shake' ) ),
				'gummies'              => array( 'terms' => array( 'gummy', 'gummies', 'chewable' ) ),
				'time release'         => array( 'terms' => array( 'time-release', 'time release', 'slow release' ) ),
				'endurance'            => array( 'terms' => array( 'endurance', 'stamina', 'performance' ) ),
				'focus'                => array( 'terms' => array( 'focus', 'nootropic', 'theanine', 'concentration' ) ),
				'post workout'         => array( 'terms' => array( 'recovery', 'protein', 'post workout' ) ),
				'plant based'          => array( 'terms' => array( 'plant', 'vegan', 'pea protein' ) ),
			),
		),

		'apparel'     => array(
			'label'   => __( 'Clothing & footwear', 'webtech-solutions-guided-shopping-assistant' ),
			'detect'  => array( 'apparel', 'clothing', 'footwear', 'shirt', 'trouser', 'shoe', 'outerwear', 'fashion' ),
			'entries' => array(
				'crew neck'        => array( 'terms' => array( 'crew neck', 'crew', 'tee' ) ),
				'v neck'           => array( 'terms' => array( 'v-neck', 'v neck' ) ),
				'long sleeve'      => array( 'terms' => array( 'long sleeve', 'longsleeve' ) ),
				'short sleeve'     => array( 'terms' => array( 'short sleeve', 'tee' ) ),
				'polo'             => array( 'terms' => array( 'polo' ) ),
				'chinos'           => array( 'terms' => array( 'chinos', 'trousers' ) ),
				'joggers'          => array( 'terms' => array( 'joggers', 'sweatpants', 'jogging' ) ),
				'cargo'            => array( 'terms' => array( 'cargo', 'utility' ) ),
				'puffer'           => array( 'terms' => array( 'puffer', 'padded', 'down', 'insulated' ) ),
				'windbreaker'      => array( 'terms' => array( 'windbreaker', 'windproof', 'shell' ) ),
				'rain shell'       => array( 'terms' => array( 'rain', 'shell', 'waterproof' ) ),
				'gilet'            => array( 'terms' => array( 'gilet', 'vest', 'bodywarmer' ) ),
				'base layer'       => array( 'terms' => array( 'base layer', 'thermal', 'merino' ) ),
				'trail runners'    => array( 'terms' => array( 'trail', 'running', 'runners' ) ),
				'sneakers'         => array( 'terms' => array( 'sneakers', 'trainers', 'canvas' ) ),
				'walking boots'    => array( 'terms' => array( 'boots', 'walking', 'hiking', 'waterproof' ) ),
				'flip flops'       => array( 'terms' => array( 'sandals', 'flip flop' ) ),
				'breathable'       => array( 'terms' => array( 'breathable', 'ventilated', 'lightweight' ) ),
				'water resistant'  => array( 'terms' => array( 'water-resistant', 'water resistant', 'repellent' ) ),
				'machine washable' => array( 'terms' => array( 'machine washable', 'easy care' ) ),
				'smart casual'     => array( 'terms' => array( 'smart', 'tailored', 'shirt', 'chinos' ) ),
				'formal'           => array( 'terms' => array( 'formal', 'tailored', 'suit', 'dress' ) ),
				'activewear'       => array( 'terms' => array( 'active', 'performance', 'sport', 'gym' ) ),
				'loungewear'       => array( 'terms' => array( 'lounge', 'jogger', 'sweatshirt', 'relaxed' ) ),
				'for the office'   => array( 'terms' => array( 'smart', 'shirt', 'tailored', 'formal' ) ),
				'layering'         => array( 'terms' => array( 'layer', 'fleece', 'mid layer' ) ),
			),
		),

		'home'        => array(
			'label'   => __( 'Home & living', 'webtech-solutions-guided-shopping-assistant' ),
			'detect'  => array( 'home', 'homeware', 'kitchen', 'living', 'dining', 'bedroom', 'bathroom', 'furniture', 'decor' ),
			'entries' => array(
				'stock pot'           => array( 'terms' => array( 'stock pot', 'saucepan', 'cookware' ) ),
				'frying pan'          => array( 'terms' => array( 'frying', 'skillet', 'pan' ) ),
				'casserole'           => array( 'terms' => array( 'casserole', 'dutch oven', 'pot' ) ),
				'bakeware'            => array( 'terms' => array( 'bakeware', 'baking', 'tin', 'tray' ) ),
				'utensils'            => array( 'terms' => array( 'utensil', 'spatula', 'ladle', 'tongs' ) ),
				'knife block'         => array( 'terms' => array( 'knife', 'block', 'chef' ) ),
				'cutting board'       => array( 'terms' => array( 'cutting', 'chopping', 'board', 'oak' ) ),
				'dinner set'          => array( 'terms' => array( 'dinner', 'set', 'plate', 'tableware' ) ),
				'glassware'           => array( 'terms' => array( 'glass', 'tumbler', 'wine glass' ) ),
				'shelf'               => array( 'terms' => array( 'shelf', 'shelving', 'unit', 'storage' ) ),
				'sideboard'           => array( 'terms' => array( 'sideboard', 'cabinet', 'unit' ) ),
				'coffee table'        => array( 'terms' => array( 'coffee table', 'table' ) ),
				'dining table'        => array( 'terms' => array( 'dining', 'table' ) ),
				'armchair'            => array( 'terms' => array( 'armchair', 'chair', 'seating' ) ),
				'throw'               => array( 'terms' => array( 'throw', 'blanket', 'wool' ) ),
				'duvet'               => array( 'terms' => array( 'duvet', 'quilt', 'bedding' ) ),
				'pillowcase'          => array( 'terms' => array( 'pillowcase', 'bedding', 'linen' ) ),
				'bath towel'          => array( 'terms' => array( 'towel', 'bath', 'cotton' ) ),
				'scented candle'      => array( 'terms' => array( 'candle', 'scented', 'fragrance' ) ),
				'diffuser'            => array( 'terms' => array( 'diffuser', 'reed', 'fragrance' ) ),
				'planter'             => array( 'terms' => array( 'planter', 'pot', 'plant' ) ),
				'picture frame'       => array( 'terms' => array( 'frame', 'photo', 'picture' ) ),
				'solid oak'           => array( 'terms' => array( 'solid oak', 'oak', 'wood' ) ),
				'brushed steel'       => array( 'terms' => array( 'brushed', 'steel', 'stainless' ) ),
				'handmade'            => array( 'terms' => array( 'handmade', 'artisan', 'craft' ) ),
				'for the living room' => array( 'terms' => array( 'living', 'lounge', 'sofa', 'coffee table' ) ),
			),
		),
	);
}

/**
 * Which packs this catalogue looks like.
 *
 * Detected from category names, because that is the merchant's own
 * description of what they sell and it costs nothing to read. A store
 * that looks like nothing in particular gets no pack, which is the
 * correct answer — the base map already covers it.
 *
 * @return array Pack keys.
 */
function aisle_detect_packs() {

	if ( ! function_exists( 'aisle_catalog_profile' ) ) {
		return array();
	}

	$profile  = aisle_catalog_profile();
	$haystack = '';

	foreach ( $profile['categories']['all'] as $term ) {
		if ( $term['total'] > 0 ) {
			$haystack .= ' ' . strtolower( $term['name'] );
		}
	}

	$out = array();

	foreach ( aisle_available_packs() as $key => $pack ) {
		foreach ( $pack['detect'] as $word ) {
			if ( false !== strpos( $haystack, $word ) ) {
				$out[] = $key;
				break;
			}
		}
	}

	return $out;
}

/**
 * The packs in use.
 *
 * Stored if the merchant chose, detected otherwise — the S-14 rule
 * again: a store that never opens Setup still gets the right answer.
 *
 * @return array Pack keys.
 */
function aisle_active_packs() {

	$stored = get_option( 'aisle_packs', null );

	if ( ! is_array( $stored ) ) {
		return aisle_detect_packs();
	}

	return array_values( array_intersect( array_keys( aisle_available_packs() ), $stored ) );
}

/**
 * Save the chosen packs.
 *
 * @param array $packs Pack keys, or an empty array for none.
 * @return void
 */
function aisle_save_packs( $packs ) {

	$known = array_keys( aisle_available_packs() );

	update_option( 'aisle_packs', array_values( array_intersect( $known, (array) $packs ) ), false );
}

/**
 * Every entry contributed by the active packs.
 *
 * @return array
 */
function aisle_packs_map() {

	$available = aisle_available_packs();
	$out       = array();

	foreach ( aisle_active_packs() as $key ) {
		if ( isset( $available[ $key ] ) ) {
			$out = array_merge( $out, $available[ $key ]['entries'] );
		}
	}

	return $out;
}
