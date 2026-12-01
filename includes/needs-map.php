<?php
/**
 * Aisle — the needs map (S-15).
 *
 * What a customer *says* is not what a catalogue *calls things*.
 * Somebody types "something for a long flight"; the store sells a
 * "Merino Travel Pillow". The needs map is what closes that gap, and it
 * is the whole of the plugin's intelligence about language.
 *
 * ## The rule this file is built on
 *
 * **Base entries carry `terms`. They never carry `cats`.**
 *
 * The previous map was 130 entries written against one Panama
 * ship-chandler, and almost every one pointed at a category slug —
 * `sun-care`, `bath-body`, `shaving`. Those slugs exist on exactly one
 * store in the world. Everywhere else the expansion added a category
 * filter matching nothing, and because the typed path has no category
 * of its own to fall back on, the filter became
 * `WHERE cats LIKE '%,sun-care,%'` and returned zero rows.
 *
 * So a hardcoded category is worse than no entry at all: it converts a
 * weak match into an empty result.
 *
 * Terms do not have that problem. They are matched against the store's
 * own product text by BM25, so "spf" finds whatever the store calls
 * sunscreen, or finds nothing and costs nothing.
 *
 * ## Where categories come from instead
 *
 * `aisle_needs_map_generated()` builds them from the store's own
 * catalogue — every category name becomes a phrase pointing at its own
 * slug, and the most frequent phrases in product titles become terms.
 * That is generated per store, so it is right by construction.
 *
 * ## What this deliberately is not
 *
 * Not a synonym engine, not a stemmer, not a model. It is a lookup
 * table, and its failures are legible: an unmatched query is logged in
 * the customer's own words, and S-31 turns that log into one-click map
 * entries. A merchant fixing their own vocabulary beats any amount of
 * guessing, and it is the mechanism that keeps improving after launch.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The generic English base map.
 *
 * Phrases a shopper uses in any vertical, mapped to the words a product
 * is likely to actually contain. Deliberately store-agnostic: nothing
 * here names a category, a brand, or a language other than English.
 *
 * @return array
 */
function aisle_needs_map_base() {

	return array(

		/* ---------- Gifting and occasions ---------- */

		'gift'             => array( 'terms' => array( 'gift', 'set', 'boxed', 'present' ) ),
		'gift for'         => array( 'terms' => array( 'gift', 'set', 'boxed' ) ),
		'present'          => array( 'terms' => array( 'gift', 'set', 'boxed' ) ),
		'birthday'         => array( 'terms' => array( 'gift', 'set', 'celebration' ) ),
		'christmas'        => array( 'terms' => array( 'gift', 'festive', 'holiday', 'set' ) ),
		'anniversary'      => array( 'terms' => array( 'gift', 'set', 'luxury' ) ),
		'wedding'          => array( 'terms' => array( 'gift', 'set', 'formal' ) ),
		'housewarming'     => array( 'terms' => array( 'gift', 'home', 'set' ) ),
		'thank you'        => array( 'terms' => array( 'gift', 'set' ) ),
		'treat'            => array( 'terms' => array( 'luxury', 'premium', 'indulgent' ) ),
		'stocking filler'  => array( 'terms' => array( 'small', 'mini', 'gift' ) ),

		/* ---------- Who it is for ---------- */

		'for him'          => array( 'terms' => array( 'men', 'mens', 'man' ) ),
		'for her'          => array( 'terms' => array( 'women', 'womens', 'woman', 'ladies' ) ),
		'for men'          => array( 'terms' => array( 'men', 'mens', 'man' ) ),
		'for women'        => array( 'terms' => array( 'women', 'womens', 'ladies' ) ),
		'for kids'         => array( 'terms' => array( 'kids', 'child', 'children', 'junior' ) ),
		'for children'     => array( 'terms' => array( 'kids', 'child', 'children', 'junior' ) ),
		'for a baby'       => array( 'terms' => array( 'baby', 'infant', 'newborn' ) ),
		'for my wife'      => array( 'terms' => array( 'women', 'womens', 'ladies', 'gift' ) ),
		'for my husband'   => array( 'terms' => array( 'men', 'mens', 'gift' ) ),
		'for my mum'       => array( 'terms' => array( 'women', 'womens', 'gift' ) ),
		'for my mom'       => array( 'terms' => array( 'women', 'womens', 'gift' ) ),
		'for my dad'       => array( 'terms' => array( 'men', 'mens', 'gift' ) ),
		'for teenagers'    => array( 'terms' => array( 'teen', 'junior', 'youth' ) ),
		'unisex'           => array( 'terms' => array( 'unisex', 'everyone' ) ),

		/* ---------- Travel and going out ---------- */

		'travel'           => array( 'terms' => array( 'travel', 'compact', 'portable', 'mini', 'carry' ) ),
		'for travel'       => array( 'terms' => array( 'travel', 'compact', 'portable', 'mini' ) ),
		'long flight'      => array( 'terms' => array( 'travel', 'pillow', 'comfort', 'compact', 'sleep' ) ),
		'flight'           => array( 'terms' => array( 'travel', 'compact', 'carry' ) ),
		'holiday'          => array( 'terms' => array( 'travel', 'beach', 'summer' ) ),
		'vacation'         => array( 'terms' => array( 'travel', 'beach', 'summer' ) ),
		'beach'            => array( 'terms' => array( 'beach', 'swim', 'summer', 'sun' ) ),
		'camping'          => array( 'terms' => array( 'outdoor', 'camp', 'portable', 'rugged' ) ),
		'hiking'           => array( 'terms' => array( 'hiking', 'trail', 'outdoor', 'walking' ) ),
		'commute'          => array( 'terms' => array( 'commuter', 'compact', 'everyday' ) ),
		'weekend away'     => array( 'terms' => array( 'travel', 'weekend', 'compact' ) ),

		/* ---------- Weather and season ---------- */

		'cold'             => array( 'terms' => array( 'warm', 'thermal', 'insulated', 'fleece', 'winter' ) ),
		'keep warm'        => array( 'terms' => array( 'warm', 'thermal', 'insulated', 'fleece' ) ),
		'winter'           => array( 'terms' => array( 'winter', 'warm', 'thermal', 'insulated' ) ),
		'summer'           => array( 'terms' => array( 'summer', 'light', 'breathable', 'cotton' ) ),
		'rain'             => array( 'terms' => array( 'waterproof', 'rain', 'shell', 'water resistant' ) ),
		'wet weather'      => array( 'terms' => array( 'waterproof', 'rain', 'shell' ) ),
		'waterproof'       => array( 'terms' => array( 'waterproof', 'water resistant', 'rain' ) ),
		'hot weather'      => array( 'terms' => array( 'light', 'breathable', 'cooling', 'summer' ) ),
		'sun'              => array( 'terms' => array( 'spf', 'sun', 'uv', 'protection' ) ),
		'sunburn'          => array( 'terms' => array( 'spf', 'sun', 'aloe', 'after sun', 'soothing' ) ),
		'sunscreen'        => array( 'terms' => array( 'spf', 'sun', 'sunblock', 'protection' ) ),

		/* ---------- Materials ---------- */

		'cotton'           => array( 'terms' => array( 'cotton' ) ),
		'organic cotton'   => array( 'terms' => array( 'organic', 'cotton' ) ),
		'wool'             => array( 'terms' => array( 'wool', 'merino', 'lambswool' ) ),
		'merino'           => array( 'terms' => array( 'merino', 'wool' ) ),
		'leather'          => array( 'terms' => array( 'leather', 'hide' ) ),
		'silk'             => array( 'terms' => array( 'silk' ) ),
		'linen'            => array( 'terms' => array( 'linen' ) ),
		'denim'            => array( 'terms' => array( 'denim', 'jean' ) ),
		'fleece'           => array( 'terms' => array( 'fleece' ) ),
		'stainless steel'  => array( 'terms' => array( 'stainless', 'steel' ) ),
		'glass'            => array( 'terms' => array( 'glass' ) ),
		'ceramic'          => array( 'terms' => array( 'ceramic', 'stoneware', 'porcelain' ) ),
		'wooden'           => array( 'terms' => array( 'wood', 'wooden', 'oak', 'timber' ) ),
		'oak'              => array( 'terms' => array( 'oak', 'wood' ) ),
		'bamboo'           => array( 'terms' => array( 'bamboo' ) ),
		'plastic free'     => array( 'terms' => array( 'plastic free', 'eco', 'sustainable' ) ),
		'recycled'         => array( 'terms' => array( 'recycled', 'sustainable', 'eco' ) ),

		/* ---------- Colours ---------- */

		'black'            => array( 'terms' => array( 'black' ) ),
		'white'            => array( 'terms' => array( 'white' ) ),
		'grey'             => array( 'terms' => array( 'grey', 'gray', 'charcoal' ) ),
		'navy'             => array( 'terms' => array( 'navy', 'blue' ) ),
		'blue'             => array( 'terms' => array( 'blue', 'navy' ) ),
		'green'            => array( 'terms' => array( 'green', 'olive', 'sage' ) ),
		'olive'            => array( 'terms' => array( 'olive', 'green' ) ),
		'red'              => array( 'terms' => array( 'red', 'burgundy' ) ),
		'pink'             => array( 'terms' => array( 'pink', 'rose' ) ),
		'beige'            => array( 'terms' => array( 'beige', 'sand', 'natural', 'cream' ) ),
		'brown'            => array( 'terms' => array( 'brown', 'tan', 'chocolate' ) ),

		/* ---------- Size and fit ---------- */

		'small'            => array( 'terms' => array( 'small', 'mini', 'compact' ) ),
		'large'            => array( 'terms' => array( 'large', 'big', 'xl' ) ),
		'extra large'      => array( 'terms' => array( 'xl', 'xxl', 'large' ) ),
		'oversized'        => array( 'terms' => array( 'oversized', 'relaxed', 'loose' ) ),
		'slim fit'         => array( 'terms' => array( 'slim', 'fitted', 'tailored' ) ),
		'lightweight'      => array( 'terms' => array( 'lightweight', 'light' ) ),
		'compact'          => array( 'terms' => array( 'compact', 'mini', 'small' ) ),
		'plus size'        => array( 'terms' => array( 'plus', 'xxl', 'large' ) ),

		/* ---------- Apparel ---------- */

		'shirt'            => array( 'terms' => array( 'shirt', 'tee', 'top' ) ),
		't shirt'          => array( 'terms' => array( 'tee', 'shirt', 'crew neck' ) ),
		'tshirt'           => array( 'terms' => array( 'tee', 'shirt', 'crew neck' ) ),
		'jumper'           => array( 'terms' => array( 'jumper', 'sweater', 'sweatshirt', 'knit' ) ),
		'sweater'          => array( 'terms' => array( 'sweater', 'jumper', 'knit' ) ),
		'hoodie'           => array( 'terms' => array( 'hoodie', 'hooded', 'sweatshirt' ) ),
		'jacket'           => array( 'terms' => array( 'jacket', 'coat', 'outerwear', 'shell' ) ),
		'coat'             => array( 'terms' => array( 'coat', 'jacket', 'outerwear' ) ),
		'trousers'         => array( 'terms' => array( 'trousers', 'pants', 'chinos' ) ),
		'pants'            => array( 'terms' => array( 'trousers', 'pants', 'chinos' ) ),
		'jeans'            => array( 'terms' => array( 'jeans', 'denim' ) ),
		'shorts'           => array( 'terms' => array( 'shorts' ) ),
		'dress'            => array( 'terms' => array( 'dress' ) ),
		'skirt'            => array( 'terms' => array( 'skirt' ) ),
		'socks'            => array( 'terms' => array( 'socks', 'sock' ) ),
		'underwear'        => array( 'terms' => array( 'underwear', 'briefs', 'boxers' ) ),
		'shoes'            => array( 'terms' => array( 'shoes', 'footwear', 'sneakers', 'trainers' ) ),
		'trainers'         => array( 'terms' => array( 'trainers', 'sneakers', 'running', 'shoes' ) ),
		'boots'            => array( 'terms' => array( 'boots', 'boot', 'footwear' ) ),
		'sandals'          => array( 'terms' => array( 'sandals', 'flip flop', 'footwear' ) ),
		'hat'              => array( 'terms' => array( 'hat', 'cap', 'beanie' ) ),
		'scarf'            => array( 'terms' => array( 'scarf', 'wrap' ) ),
		'gloves'           => array( 'terms' => array( 'gloves', 'mittens' ) ),
		'belt'             => array( 'terms' => array( 'belt' ) ),
		'bag'              => array( 'terms' => array( 'bag', 'tote', 'backpack', 'rucksack' ) ),
		'backpack'         => array( 'terms' => array( 'backpack', 'rucksack', 'bag' ) ),

		/* ---------- Health, supplements, wellbeing ---------- */

		'vitamins'         => array( 'terms' => array( 'vitamin', 'multivitamin', 'supplement' ) ),
		'multivitamin'     => array( 'terms' => array( 'multivitamin', 'vitamin', 'supplement' ) ),
		'supplement'       => array( 'terms' => array( 'supplement', 'vitamin', 'capsule', 'tablet' ) ),
		'protein'          => array( 'terms' => array( 'protein', 'whey', 'isolate', 'casein' ) ),
		'whey'             => array( 'terms' => array( 'whey', 'protein', 'isolate' ) ),
		'vegan protein'    => array( 'terms' => array( 'plant', 'protein', 'vegan' ) ),
		'muscle'           => array( 'terms' => array( 'protein', 'creatine', 'muscle', 'strength' ) ),
		'gym'              => array( 'terms' => array( 'protein', 'creatine', 'pre workout', 'performance' ) ),
		'workout'          => array( 'terms' => array( 'pre workout', 'performance', 'energy', 'protein' ) ),
		'pre workout'      => array( 'terms' => array( 'pre workout', 'energy', 'performance' ) ),
		'energy'           => array( 'terms' => array( 'energy', 'caffeine', 'b complex', 'performance' ) ),
		'tired'            => array( 'terms' => array( 'energy', 'b complex', 'iron', 'vitamin' ) ),
		'sleep'            => array( 'terms' => array( 'sleep', 'melatonin', 'magnesium', 'recovery', 'night' ) ),
		'cant sleep'       => array( 'terms' => array( 'sleep', 'melatonin', 'magnesium', 'night' ) ),
		'stress'           => array( 'terms' => array( 'ashwagandha', 'magnesium', 'calm', 'theanine' ) ),
		'anxiety'          => array( 'terms' => array( 'theanine', 'magnesium', 'calm', 'ashwagandha' ) ),
		'immune'           => array( 'terms' => array( 'vitamin c', 'zinc', 'immune', 'elderberry' ) ),
		'immunity'         => array( 'terms' => array( 'vitamin c', 'zinc', 'immune' ) ),
		'cold and flu'     => array( 'terms' => array( 'vitamin c', 'zinc', 'immune' ) ),
		'joints'           => array( 'terms' => array( 'collagen', 'glucosamine', 'joint', 'omega' ) ),
		'skin hair nails'  => array( 'terms' => array( 'collagen', 'biotin', 'vitamin' ) ),
		'digestion'        => array( 'terms' => array( 'probiotic', 'fibre', 'fiber', 'digestive', 'gut' ) ),
		'gut health'       => array( 'terms' => array( 'probiotic', 'gut', 'digestive' ) ),
		'recovery'         => array( 'terms' => array( 'recovery', 'magnesium', 'protein', 'electrolyte' ) ),
		'hydration'        => array( 'terms' => array( 'electrolyte', 'hydration', 'water' ) ),
		'vegan'            => array( 'terms' => array( 'vegan', 'plant based', 'plant' ) ),
		'gluten free'      => array( 'terms' => array( 'gluten free' ) ),
		'sugar free'       => array( 'terms' => array( 'sugar free', 'no sugar' ) ),

		/* ---------- Personal care ---------- */

		'shampoo'          => array( 'terms' => array( 'shampoo', 'hair' ) ),
		'conditioner'      => array( 'terms' => array( 'conditioner', 'hair' ) ),
		'soap'             => array( 'terms' => array( 'soap', 'wash', 'cleanser' ) ),
		'shower gel'       => array( 'terms' => array( 'shower', 'body wash', 'gel' ) ),
		'deodorant'        => array( 'terms' => array( 'deodorant', 'antiperspirant' ) ),
		'toothpaste'       => array( 'terms' => array( 'toothpaste', 'dental', 'oral' ) ),
		'moisturiser'      => array( 'terms' => array( 'moisturiser', 'moisturizer', 'lotion', 'cream' ) ),
		'moisturizer'      => array( 'terms' => array( 'moisturizer', 'moisturiser', 'lotion', 'cream' ) ),
		'dry skin'         => array( 'terms' => array( 'moisturiser', 'lotion', 'cream', 'hydrating' ) ),
		'sensitive skin'   => array( 'terms' => array( 'sensitive', 'fragrance free', 'gentle' ) ),
		'shave'            => array( 'terms' => array( 'razor', 'shaving', 'blade', 'shave' ) ),
		'razor'            => array( 'terms' => array( 'razor', 'blade', 'shaving' ) ),
		'perfume'          => array( 'terms' => array( 'perfume', 'fragrance', 'eau de' ) ),
		'aftershave'       => array( 'terms' => array( 'aftershave', 'fragrance', 'cologne' ) ),
		'makeup'           => array( 'terms' => array( 'makeup', 'cosmetic', 'lipstick', 'foundation' ) ),
		'sun cream'        => array( 'terms' => array( 'spf', 'sun', 'sunscreen', 'protection' ) ),

		/* ---------- Home and kitchen ---------- */

		'mug'              => array( 'terms' => array( 'mug', 'cup' ) ),
		'cup'              => array( 'terms' => array( 'cup', 'mug', 'glass' ) ),
		'plate'            => array( 'terms' => array( 'plate', 'dinnerware', 'tableware' ) ),
		'bowl'             => array( 'terms' => array( 'bowl', 'dinnerware' ) ),
		'cutlery'          => array( 'terms' => array( 'cutlery', 'flatware', 'knife', 'fork', 'spoon' ) ),
		'pan'              => array( 'terms' => array( 'pan', 'skillet', 'frying', 'cookware' ) ),
		'pot'              => array( 'terms' => array( 'pot', 'saucepan', 'cookware' ) ),
		'kettle'           => array( 'terms' => array( 'kettle' ) ),
		'chopping board'   => array( 'terms' => array( 'chopping', 'cutting', 'board' ) ),
		'storage'          => array( 'terms' => array( 'storage', 'container', 'organiser', 'box' ) ),
		'candle'           => array( 'terms' => array( 'candle', 'scented', 'wax' ) ),
		'cushion'          => array( 'terms' => array( 'cushion', 'pillow', 'throw' ) ),
		'blanket'          => array( 'terms' => array( 'blanket', 'throw', 'quilt' ) ),
		'towel'            => array( 'terms' => array( 'towel', 'bath' ) ),
		'bedding'          => array( 'terms' => array( 'bedding', 'duvet', 'sheet', 'pillowcase' ) ),
		'lamp'             => array( 'terms' => array( 'lamp', 'light', 'lighting' ) ),
		'vase'             => array( 'terms' => array( 'vase', 'flower' ) ),
		'mirror'           => array( 'terms' => array( 'mirror' ) ),
		'rug'              => array( 'terms' => array( 'rug', 'mat', 'carpet' ) ),
		'clock'            => array( 'terms' => array( 'clock', 'timepiece' ) ),
		'for the kitchen'  => array( 'terms' => array( 'kitchen', 'cookware', 'utensil' ) ),
		'for the bathroom' => array( 'terms' => array( 'bathroom', 'bath', 'towel' ) ),
		'for the bedroom'  => array( 'terms' => array( 'bedroom', 'bedding', 'duvet' ) ),
		'for the garden'   => array( 'terms' => array( 'garden', 'outdoor', 'planter' ) ),
		'for the office'   => array( 'terms' => array( 'office', 'desk', 'stationery' ) ),

		/* ---------- Food and drink ---------- */

		'coffee'           => array( 'terms' => array( 'coffee', 'espresso', 'beans', 'ground' ) ),
		'tea'              => array( 'terms' => array( 'tea', 'herbal', 'infusion' ) ),
		'chocolate'        => array( 'terms' => array( 'chocolate', 'cocoa' ) ),
		'snacks'           => array( 'terms' => array( 'snack', 'bar', 'crisps', 'nuts' ) ),
		'healthy snack'    => array( 'terms' => array( 'bar', 'nuts', 'protein', 'wholegrain' ) ),
		'sweets'           => array( 'terms' => array( 'sweets', 'candy', 'confectionery' ) ),
		'wine'             => array( 'terms' => array( 'wine', 'red', 'white', 'bottle' ) ),
		'beer'             => array( 'terms' => array( 'beer', 'ale', 'lager' ) ),
		'spirits'          => array( 'terms' => array( 'whisky', 'gin', 'vodka', 'rum' ) ),
		'soft drink'       => array( 'terms' => array( 'soda', 'juice', 'water', 'drink' ) ),

		/* ---------- Tech ---------- */

		'headphones'       => array( 'terms' => array( 'headphones', 'earphones', 'earbuds', 'audio' ) ),
		'speaker'          => array( 'terms' => array( 'speaker', 'audio', 'bluetooth' ) ),
		'charger'          => array( 'terms' => array( 'charger', 'charging', 'cable', 'usb' ) ),
		'power bank'       => array( 'terms' => array( 'power bank', 'battery', 'portable charger' ) ),
		'phone case'       => array( 'terms' => array( 'case', 'phone', 'cover' ) ),
		'cable'            => array( 'terms' => array( 'cable', 'cord', 'usb', 'lead' ) ),
		'watch'            => array( 'terms' => array( 'watch', 'smartwatch', 'timepiece' ) ),

		/* ---------- Pets, baby, hobbies ---------- */

		'for my dog'       => array( 'terms' => array( 'dog', 'pet', 'canine' ) ),
		'for my cat'       => array( 'terms' => array( 'cat', 'pet', 'feline' ) ),
		'pet'              => array( 'terms' => array( 'pet', 'dog', 'cat' ) ),
		'baby'             => array( 'terms' => array( 'baby', 'infant', 'newborn' ) ),
		'toy'              => array( 'terms' => array( 'toy', 'play', 'game' ) ),
		'book'             => array( 'terms' => array( 'book', 'paperback', 'hardback' ) ),
		'stationery'       => array( 'terms' => array( 'stationery', 'notebook', 'pen', 'pencil' ) ),

		/* ---------- Quality and price language ---------- */

		'cheap'            => array( 'terms' => array( 'value', 'budget', 'essential', 'basic' ) ),
		'budget'           => array( 'terms' => array( 'value', 'budget', 'essential' ) ),
		'affordable'       => array( 'terms' => array( 'value', 'essential', 'everyday' ) ),
		'premium'          => array( 'terms' => array( 'premium', 'luxury', 'deluxe', 'pro' ) ),
		'luxury'           => array( 'terms' => array( 'luxury', 'premium', 'deluxe' ) ),
		'best'             => array( 'terms' => array( 'premium', 'advanced', 'pro', 'best' ) ),
		'high strength'    => array( 'terms' => array( 'high strength', 'strong', 'advanced', 'extra' ) ),
		'strong'           => array( 'terms' => array( 'strong', 'high strength', 'advanced' ) ),
		'eco friendly'     => array( 'terms' => array( 'eco', 'sustainable', 'recycled', 'organic' ) ),
		'sustainable'      => array( 'terms' => array( 'sustainable', 'eco', 'recycled' ) ),
		'organic'          => array( 'terms' => array( 'organic', 'natural' ) ),
		'natural'          => array( 'terms' => array( 'natural', 'organic' ) ),
		'handmade'         => array( 'terms' => array( 'handmade', 'artisan', 'craft' ) ),
		'everyday'         => array( 'terms' => array( 'everyday', 'daily', 'essential' ) ),
		'daily'            => array( 'terms' => array( 'daily', 'everyday' ) ),
		'starter'          => array( 'terms' => array( 'starter', 'beginner', 'essential', 'basic' ) ),
		'professional'     => array( 'terms' => array( 'professional', 'pro', 'advanced' ) ),
		'waterproof case'  => array( 'terms' => array( 'waterproof', 'case', 'protective' ) ),
		'set'              => array( 'terms' => array( 'set', 'bundle', 'kit', 'pack' ) ),
		'kit'              => array( 'terms' => array( 'kit', 'set', 'bundle' ) ),
		'refill'           => array( 'terms' => array( 'refill', 'replacement' ) ),
	);
}

/**
 * Map entries derived from the store's own catalogue.
 *
 * This is where categories come from. Every category name becomes a
 * phrase pointing at its own slug, so a customer typing "sleep and
 * recovery" gets the category filter a merchant would have written by
 * hand — and it is right on any store, because it was read off that
 * store.
 *
 * The frequent title phrases from S-13 join in as terms. They are the
 * store's own vocabulary, which is exactly the vocabulary its customers
 * will use back at it.
 *
 * Cached with the profile, so this costs one option read per request.
 *
 * @return array
 */
function aisle_needs_map_generated() {

	if ( ! function_exists( 'aisle_catalog_profile' ) ) {
		return array();
	}

	$profile = aisle_catalog_profile();
	$out     = array();

	foreach ( $profile['categories']['all'] as $term ) {

		if ( $term['total'] < 1 ) {
			continue;
		}

		$phrase = strtolower( trim( $term['name'] ) );

		/* One-character or numeric category names would match inside
			half the queries typed at it. */
		if ( strlen( $phrase ) < 3 ) {
			continue;
		}

		$out[ $phrase ] = array(
			'cats'  => array( $term['slug'] ),
			'terms' => aisle_tokenise( $term['name'] ),
		);
	}

	/* Title bigrams carry no category, deliberately: "organic cotton"
		spans several categories on an apparel store, and pinning it to
		whichever one happened to be most frequent would be worse than
		leaving the ranking to BM25. */
	foreach ( $profile['bigrams'] as $pair ) {

		$phrase = $pair['pair'];

		if ( isset( $out[ $phrase ] ) ) {
			continue;
		}

		$out[ $phrase ] = array( 'terms' => aisle_tokenise( $phrase ) );
	}

	return $out;
}

/**
 * The map in use: generic base, store-derived entries, then whatever
 * the merchant added by hand.
 *
 * Order matters. Later entries win on key collision, so it runs from
 * least to most specific:
 *
 *   generic base -> vertical pack (S-16) -> this store -> this merchant
 *
 * A pack knows more about a trade than the base map does, the store
 * knows more than the pack, and the merchant knows more than the
 * store.
 *
 * @return array
 */
function aisle_needs_map() {

	$extra = get_option( 'aisle_needs_extra', array() );

	if ( ! is_array( $extra ) ) {
		$extra = array();
	}

	$packs = function_exists( 'aisle_packs_map' ) ? aisle_packs_map() : array();

	/*
	 * What this store's own catalogue taught the assistant (#8).
	 *
	 * It sits **after** the packs and **before** the category-derived
	 * layer, which is where its authority belongs: a learned word knows
	 * more about this shop than a generic trade vocabulary does, and
	 * less than the shop's own category names, which a merchant chose
	 * deliberately.
	 */
	$learned = function_exists( 'aisle_vocabulary_map' ) ? aisle_vocabulary_map() : array();

	return array_merge( aisle_needs_map_base(), $packs, $learned, aisle_needs_map_generated(), $extra );
}

/**
 * Words worth ignoring. Kept short on purpose — an aggressive
 * stop list throws away signal along with the noise.
 */
function aisle_stopwords() {

	return array_flip(
		array(
			/* English */
			'a',
			'an',
			'and',
			'any',
			'are',
			'as',
			'at',
			'be',
			'but',
			'buy',
			'by',
			'can',
			'do',
			'for',
			'from',
			'get',
			'got',
			'have',
			'i',
			'if',
			'in',
			'is',
			'it',
			'like',
			'look',
			'looking',
			'me',
			'my',
			'need',
			'needed',
			'of',
			'on',
			'or',
			'please',
			'some',
			'something',
			'that',
			'the',
			'their',
			'them',
			'there',
			'they',
			'this',
			'to',
			'want',
			'was',
			'we',
			'what',
			'which',
			'will',
			'with',
			'would',
			'you',
			'your',

			/* Spanish */
			'algo',
			'buscando',
			'como',
			'con',
			'de',
			'del',
			'el',
			'en',
			'es',
			'esta',
			'este',
			'la',
			'las',
			'lo',
			'los',
			'mi',
			'necesito',
			'para',
			'por',
			'que',
			'quiero',
			'se',
			'un',
			'una',
			'uno',
			'y',
		)
	);
}

/**
 * Common words that say nothing about what a shop sells (1.0.15).
 *
 * Not search stopwords. `aisle_stopwords()` is deliberately short,
 * because a word dropped from the search is dropped for every customer
 * who typed it. This list is for the two places that *teach* the
 * assistant a word — the vocabulary learned from the catalogue and the
 * mappings suggested on the Needs Map — where a filler word is worse
 * than useless: the 1.0.14 audit found "not", "while", "based" and
 * "taken" learned as words that belong to one part of the shop, and
 * "nothing" suggesting "thing".
 *
 * English and Spanish, like the stopwords, because the first store
 * this was built for is bilingual.
 *
 * @return array<string,int> Word => index, for isset().
 */
function aisle_filler_words() {

	return array_flip(
		array(
			/* English */
			'about',
			'across',
			'after',
			'again',
			'all',
			'along',
			'also',
			'although',
			'always',
			'among',
			'another',
			'around',
			'anything',
			'based',
			'because',
			'been',
			'before',
			'being',
			'best',
			'both',
			'come',
			'comes',
			'could',
			'during',
			'each',
			'easy',
			'either',
			'even',
			'ever',
			'every',
			'everything',
			'features',
			'first',
			'given',
			'great',
			'had',
			'has',
			'having',
			'here',
			'how',
			'however',
			'ideal',
			'include',
			'included',
			'includes',
			'including',
			'into',
			'its',
			'just',
			'keep',
			'keeps',
			'made',
			'make',
			'makes',
			'making',
			'many',
			'more',
			'most',
			'much',
			'must',
			'never',
			'nothing',
			'not',
			'now',
			'off',
			'once',
			'one',
			'only',
			'onto',
			'other',
			'others',
			'our',
			'out',
			'over',
			'own',
			'per',
			'perfect',
			'quite',
			'rather',
			'really',
			'same',
			'should',
			'simply',
			'since',
			'so',
			'such',
			'take',
			'taken',
			'takes',
			'than',
			'then',
			'therefore',
			'these',
			'thing',
			'things',
			'those',
			'though',
			'through',
			'together',
			'too',
			'under',
			'until',
			'upon',
			'use',
			'used',
			'uses',
			'using',
			'very',
			'via',
			'well',
			'were',
			'whatever',
			'when',
			'where',
			'whether',
			'while',
			'who',
			'whole',
			'why',
			'within',
			'without',
			'yet',

			/* Spanish */
			'ademas',
			'ante',
			'cada',
			'cual',
			'desde',
			'donde',
			'entre',
			'hasta',
			'mas',
			'muy',
			'nada',
			'otro',
			'otra',
			'otros',
			'pero',
			'sin',
			'sobre',
			'solo',
			'tambien',
			'todo',
			'todos',
		)
	);
}

/**
 * Whether two words are one word in different forms (1.0.15).
 *
 * "candle" and "candles", "bake" and "baking", "battery" and
 * "batteries". Not "sunblock" and "block", not "nothing" and "thing",
 * not "layer" and "lay": a word found inside another word is a
 * different word, and teaching it to the search makes the next
 * customer's results worse rather than better.
 *
 * Deliberately English inflections only, plus the plural endings
 * Spanish shares with them. A false "no" costs one suggestion the
 * merchant can still type by hand; a false "yes" is a wrong mapping
 * one click away.
 *
 * @param string $a One word, lowercase.
 * @param string $b Another, lowercase.
 * @return bool
 */
function aisle_same_word( $a, $b ) {

	$a = (string) $a;
	$b = (string) $b;

	if ( $a === $b ) {
		return true;
	}

	$short = strlen( $a ) <= strlen( $b ) ? $a : $b;
	$long  = $short === $a ? $b : $a;

	/* Plurals, -ed and -ing. Not -er: a charger is not a charge, a
		lighter is not a light, and a layer is not a lay. */
	$forms = array( $short . 's', $short . 'es', $short . 'ed', $short . 'ing' );

	$last = substr( $short, -1 );
	$stem = substr( $short, 0, -1 );

	if ( 'e' === $last ) {
		$forms = array_merge( $forms, array( $short . 'd', $stem . 'ing' ) );
	}

	if ( 'y' === $last ) {
		$forms = array_merge( $forms, array( $stem . 'ies', $stem . 'ied' ) );
	}

	return in_array( $long, $forms, true );
}

/**
 * A mapping suggested from the catalogue's own vocabulary (S-31).
 *
 * The unmatched log records what customers typed and did not find. The
 * merchant's job is to translate those words into words this catalogue
 * actually uses — which means the useful question is not *"what does
 * this phrase mean"* but *"what does this shop call that"*.
 *
 * So the suggestion comes from `aisle_index`, the term table built from
 * the merchant's own products. Nothing here is invented vocabulary or a
 * generic synonym list: every term offered is one that already retrieves
 * something in this store.
 *
 * The near-miss worth catching is **the same word in another form** —
 * *candle* where the shop indexes *candles*, *batteries* where it
 * indexes *battery*. Until 1.0.15 any overlap of most of a word
 * counted, in either direction, and the audit found what that teaches:
 * "base layer" suggested *based* and *lay*, "sunblock" suggested
 * *block*, and a query that matched nothing at all suggested *thing*
 * and *mat* — each one click from a mapping that makes the next
 * customer's results worse. Whole words only now, and filler words
 * never; a query with nothing real in it gets no suggestion at all.
 * See `aisle_same_word()`.
 *
 * A `LIKE '%…%'` scan cannot use an index, which is why this is an admin
 * action a merchant triggers and never anything a customer's request
 * waits on.
 *
 * @param string $query What the customer typed.
 * @param int    $limit How many terms to suggest.
 * @return array{terms:string[],cats:string[]} Suggested mapping, either list possibly empty.
 */
function aisle_suggest_mapping( $query, $limit = 6 ) {

	global $wpdb;

	$index  = $wpdb->prefix . 'aisle_index';
	$tokens = aisle_tokenise( (string) $query );
	$filler = aisle_filler_words();
	$found  = array();

	foreach ( $tokens as $token ) {
		/*
		 * Three characters is too short to be a near-miss and long
		 * enough to match half the catalogue: "bar" would suggest
		 * "barbell", "barrier" and "rhubarb" with equal confidence.
		 */
		if ( strlen( $token ) < 4 || isset( $filler[ $token ] ) ) {
			continue;
		}

		$like = '%' . $wpdb->esc_like( $token ) . '%';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery -- Table name from $wpdb->prefix; both values are bound. $like already carries its wildcards through esc_like(); the ones inside CONCAT are literal SQL asking whether an indexed term appears within what the customer typed, which is the reverse-direction match this function exists for.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term, COUNT(*) AS products
				 FROM {$index}
				 WHERE term LIKE %s OR %s LIKE CONCAT( '%%', term, '%%' )
				 GROUP BY term
				 ORDER BY products DESC
				 LIMIT %d",
				$like,
				$token,
				(int) $limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery

		foreach ( (array) $rows as $row ) {

			$term = (string) $row['term'];

			/* A term identical to what they typed is not a suggestion —
				if it retrieved anything the query would not be in the
				unmatched log in the first place. */
			if ( $term === $token ) {
				continue;
			}

			/*
			 * The same word, or nothing.
			 *
			 * The substring match above finds candidates in both
			 * directions; this keeps only the ones that are the word the
			 * customer typed in another form. It replaced a rule that
			 * the shorter word be 60% of the longer, which dropped
			 * base/basecamp but kept base/based, layer/lay and
			 * sunblock/block — fragments, every one.
			 */
			if ( strlen( $term ) < 4 || isset( $filler[ $term ] ) || ! aisle_same_word( $term, $token ) ) {
				continue;
			}

			$found[ $term ] = isset( $found[ $term ] )
				? $found[ $term ] + (int) $row['products']
				: (int) $row['products'];
		}
	}

	arsort( $found );

	$terms = array_slice( array_keys( $found ), 0, (int) $limit );

	/*
	 * Categories are suggested, never required.
	 *
	 * S-15's rule stands: a mapping that hardcodes a category slug is
	 * wrong on every other store. These come from this store's own
	 * profile and are offered for the merchant to accept or clear, not
	 * baked in.
	 */
	$cats    = array();
	$profile = function_exists( 'aisle_catalog_profile' ) ? aisle_catalog_profile() : array();
	$top     = isset( $profile['categories']['top'] ) ? (array) $profile['categories']['top'] : array();

	foreach ( $top as $category ) {

		if ( empty( $category['name'] ) || empty( $category['slug'] ) ) {
			continue;
		}

		foreach ( aisle_tokenise( (string) $category['name'] ) as $word ) {

			if ( strlen( $word ) < 4 || isset( $filler[ $word ] ) ) {
				continue;
			}

			if ( in_array( $word, $terms, true ) || in_array( $word, $tokens, true ) ) {
				$cats[] = (string) $category['slug'];
				break;
			}
		}
	}

	return array(
		'terms' => array_values( $terms ),
		'cats'  => array_values( array_unique( $cats ) ),
	);
}

/**
 * Write one entry to the merchant's own needs map.
 *
 * The single door to `aisle_needs_extra`. Two screens write to it —
 * the Needs Map form and the unmatched queue's "add mapping" button —
 * and everything that touches this option goes through here, so the
 * two cannot disagree about what a saved entry looks like.
 *
 * `aisle_needs_extra` holds only what a merchant wrote by hand. The
 * 223-phrase base map, the vertical packs, and every entry derived
 * from this store's own categories and title bigrams live elsewhere
 * and are composed with it at read time (S-15). There is no limit on
 * how many entries it holds.
 *
 * Re-saving a phrase that is already in the map is an edit, not an
 * addition: the new terms and categories replace the old ones.
 *
 * @param string $phrase What the customer types.
 * @param array  $terms  Search words it maps to.
 * @param array  $cats   Category slugs it maps to.
 * @return true|WP_Error
 */
function aisle_needs_extra_add( $phrase, $terms, $cats ) {

	$phrase = strtolower( trim( (string) $phrase ) );

	if ( '' === $phrase ) {
		return new WP_Error( 'aisle_empty_phrase', __( 'There is no phrase to map.', 'webtech-solutions-guided-shopping-assistant' ) );
	}

	$extra = get_option( 'aisle_needs_extra', array() );

	if ( ! is_array( $extra ) ) {
		$extra = array();
	}

	$extra[ $phrase ] = array(
		'terms' => array_values( array_filter( array_map( 'trim', (array) $terms ) ) ),
		'cats'  => array_values( array_filter( array_map( 'sanitize_title', (array) $cats ) ) ),
	);

	update_option( 'aisle_needs_extra', $extra, false );

	return true;
}

/**
 * Turn one unmatched query into a needs-map entry (S-31).
 *
 * This is the whole of the slice's "one click". The merchant sees a
 * phrase customers keep typing, a suggestion drawn from their own
 * catalogue, and a button — and afterwards the next customer to type it
 * finds something.
 *
 * **The query leaves the log.** That is what makes this a queue rather
 * than a report: an item that has been dealt with has to stop appearing,
 * or the list only ever grows and the merchant stops reading it. The
 * unmatched log is keyed by `md5( strtolower( $query ) )`, the same way
 * `aisle_log_unmatched()` writes it, so the entry removed here is the one
 * that was acted on.
 *
 * @param string $query What the customer typed.
 * @param array  $terms Optional override; the suggestion is used when empty.
 * @param array  $cats  Optional override.
 * @return array{phrase:string,terms:string[],cats:string[]}|WP_Error
 */
function aisle_adopt_unmatched( $query, $terms = null, $cats = null ) {

	$phrase = strtolower( trim( (string) $query ) );

	if ( '' === $phrase ) {
		return new WP_Error( 'aisle_empty_phrase', __( 'There is no phrase to map.', 'webtech-solutions-guided-shopping-assistant' ) );
	}

	if ( null === $terms || null === $cats ) {

		$suggestion = aisle_suggest_mapping( $phrase );

		$terms = null === $terms ? $suggestion['terms'] : $terms;
		$cats  = null === $cats ? $suggestion['cats'] : $cats;
	}

	$terms = array_values( array_filter( array_map( 'trim', (array) $terms ) ) );
	$cats  = array_values( array_filter( array_map( 'sanitize_title', (array) $cats ) ) );

	/*
	 * An entry with nothing in it would be worse than none: it would
	 * leave the queue looking handled while the next customer to type
	 * the phrase still finds nothing.
	 */
	if ( ! $terms && ! $cats ) {
		return new WP_Error(
			'aisle_no_mapping',
			__( 'Nothing in your catalogue looks like this phrase, so there is nothing to map it to yet. This is usually a product worth stocking rather than a word worth teaching.', 'webtech-solutions-guided-shopping-assistant' )
		);
	}

	$written = aisle_needs_extra_add( $phrase, $terms, $cats );

	/*
	 * A refused write must not clear the queue. Adopting is the one
	 * action that both writes a mapping and removes the phrase from
	 * the list, and doing the second after failing the first would
	 * lose the phrase entirely — the merchant would be told they were
	 * out of room and then find the thing they wanted to fix gone.
	 */
	if ( is_wp_error( $written ) ) {
		return $written;
	}

	aisle_forget_unmatched( $phrase );

	return array(
		'phrase' => $phrase,
		'terms'  => $terms,
		'cats'   => $cats,
	);
}

/**
 * Drop one query from the unmatched log.
 *
 * Used both when a phrase has been mapped and when a merchant decides
 * they are simply never going to stock it. Without the second, a
 * catalogue's permanent gaps sit at the top of the queue for ever and
 * the useful entries never get looked at.
 *
 * @param string $query What the customer typed.
 * @return bool Whether anything was removed.
 */
function aisle_forget_unmatched( $query ) {

	$log = get_option( 'aisle_unmatched', array() );

	if ( ! is_array( $log ) ) {
		return false;
	}

	/* The same key aisle_log_unmatched() writes. */
	$key = md5( strtolower( trim( (string) $query ) ) );

	if ( ! isset( $log[ $key ] ) ) {
		return false;
	}

	unset( $log[ $key ] );
	update_option( 'aisle_unmatched', $log, false );

	return true;
}

/**
 * The most-asked unmatched queries, sorted and trimmed.
 *
 * The one reader of the unmatched log. `aisle_log_unmatched()` writes
 * it, `aisle_forget_unmatched()` removes from it, and this is how
 * anything reads it — the Needs Map queue below, and the analytics
 * dashboard in the Marketplace build — so the two screens cannot
 * disagree about what is in it.
 *
 * @param int $limit How many to return.
 * @return array<int,array{query:string,count:int,last:string}>
 */
function aisle_top_unmatched( $limit = 8 ) {

	$log = get_option( 'aisle_unmatched', array() );

	if ( ! is_array( $log ) ) {
		return array();
	}

	uasort(
		$log,
		static function ( $a, $b ) {
			return (int) $b['count'] <=> (int) $a['count'];
		}
	);

	$out = array();

	foreach ( array_slice( $log, 0, max( 1, (int) $limit ), true ) as $entry ) {

		if ( empty( $entry['query'] ) ) {
			continue;
		}

		$out[] = array(
			'query' => (string) $entry['query'],
			'count' => isset( $entry['count'] ) ? (int) $entry['count'] : 0,
			'last'  => isset( $entry['last'] ) ? (string) $entry['last'] : '',
		);
	}

	return $out;
}

/**
 * The unmatched queue, most-asked first, with a suggestion each.
 *
 * The suggestion runs a `LIKE` scan per query, so this is deliberately
 * limited and deliberately only ever called from an admin screen.
 *
 * @param int $limit How many to return.
 * @return array<int,array{query:string,count:int,last:string,terms:string[],cats:string[]}>
 */
function aisle_unmatched_queue( $limit = 20 ) {

	$queue = array();

	foreach ( aisle_top_unmatched( $limit ) as $entry ) {

		$suggestion = aisle_suggest_mapping( $entry['query'] );

		$queue[] = array(
			'query' => $entry['query'],
			'count' => $entry['count'],
			'last'  => $entry['last'],
			'terms' => $suggestion['terms'],
			'cats'  => $suggestion['cats'],
		);
	}

	return $queue;
}
