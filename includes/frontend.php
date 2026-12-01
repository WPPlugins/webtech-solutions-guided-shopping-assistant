<?php
/**
 * Aisle — front end.
 *
 * The bubble renders on page load without any network request.
 * State is fetched the first time the panel is opened, so an
 * assistant nobody opens costs nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One condition, used by both the enqueue and the markup, so the
 * two can never disagree about whether to load.
 */
function aisle_should_load() {

	if ( is_admin() ) {
		return false;
	}

	if ( ! function_exists( 'WC' ) ) {
		return false;
	}

	/* Out of the way during checkout — the customer is filling in
		their details and a chat panel over the form helps nobody. */
	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return false;
	}

	/*
	 * Not before it can search (D6, 1.0.15).
	 *
	 * The bubble used to appear the moment the plugin was activated,
	 * while the index it searches was built only when the merchant
	 * pressed a button or when the nightly job first ran, two hours
	 * after the first page load. Every shopper who opened it in between
	 * was told it was "still being set up". The build now starts on
	 * activation (aisle_maybe_build_index()), and the storefront shows
	 * nothing until it has finished.
	 */
	if ( ! aisle_storefront_ready() ) {
		return false;
	}

	return true;
}

/**
 * Whether the search index has finished building at least once.
 *
 * Read from the count the last finished build stored rather than by
 * counting rows, because this runs on every storefront page view. An
 * install whose index predates the stored count is counted once, and
 * the answer stored.
 *
 * @return bool
 */
function aisle_storefront_ready() {

	$stored = get_option( 'aisle_index_products', null );

	if ( null === $stored || false === $stored ) {
		$stored = aisle_index_count();
		update_option( 'aisle_index_products', (int) $stored, false );
	}

	return (int) $stored > 0;
}

/**
 * Whether the floating bubble belongs on this page (M8, 1.0.15).
 *
 * The merchant can keep it to WooCommerce's own pages — the shop, the
 * product and category pages, and the cart. The block is not bound by
 * this: a merchant who placed it on a page asked for it there.
 *
 * @return bool
 */
function aisle_bubble_here() {

	if ( ! aisle_should_load() ) {
		return false;
	}

	if ( 'shop' !== aisle_behaviour()['where'] ) {
		return true;
	}

	return ( function_exists( 'is_woocommerce' ) && is_woocommerce() )
		|| ( function_exists( 'is_cart' ) && is_cart() );
}

/**
 * Whether the current page's own content carries the block.
 *
 * Only the content is read; a block in a template part is caught when
 * it renders, by aisle_render_block(), which loads the assets itself.
 *
 * @return bool
 */
function aisle_page_has_block() {
	return is_singular() && has_block( 'aisle/assistant', get_queried_object_id() );
}

add_action( 'wp_enqueue_scripts', 'aisle_assets' );

/**
 * Load the assistant where it will appear, and nowhere else.
 *
 * @return void
 */
function aisle_assets() {

	if ( ! aisle_bubble_here() && ! aisle_page_has_block() ) {
		return;
	}

	aisle_enqueue_assistant();
}

/**
 * The assistant's stylesheet, script and settings, once per page.
 *
 * Callable late — from the block's render callback — for a block placed
 * in a template part on a page where the bubble does not appear.
 *
 * @return void
 */
function aisle_enqueue_assistant() {

	if ( ! aisle_should_load() || wp_script_is( 'aisle', 'enqueued' ) ) {
		return;
	}

	wp_enqueue_style(
		'aisle',
		AISLE_URL . 'assets/assistant.css',
		array(),
		AISLE_VERSION
	);

	/*
	 * The palette, printed inline rather than served as a second file
	 * (S-18).
	 *
	 * wp_add_inline_style() appends to the stylesheet's own tag, so the
	 * resolved values land after the fallback block in assets/assistant.css
	 * and win on document order at identical specificity. That ordering is
	 * the whole mechanism: a merchant changes colours by redefining the
	 * custom properties, never by outranking a declaration — which is why
	 * the !important flags in the stylesheet, which exist to hold off the
	 * active theme, do not stand in a merchant's way.
	 *
	 * If this line never runs, the assistant still renders in the neutral
	 * default palette rather than unpainted.
	 */
	wp_add_inline_style( 'aisle', aisle_theme_inline_css() . aisle_block_inline_css() );

	wp_enqueue_script(
		'aisle',
		AISLE_URL . 'assets/assistant.js',
		array( 'jquery' ),
		AISLE_VERSION,
		true
	);

	/*
	 * No nonce here, deliberately (S-23).
	 *
	 * A nonce printed into the markup is valid for about 24 hours, and
	 * a page cache serves the same HTML for far longer. Every guest
	 * arriving on a cached page then got "Session expired. Please
	 * reload." — and reloading served the same cached page, so the
	 * advice was wrong as well as useless.
	 *
	 * Most commercial stores run WP Rocket, LiteSpeed or Cloudflare
	 * APO, so this was broken for most of the market the plugin is
	 * sold into.
	 *
	 * The script fetches a nonce from aisle/v1/token when the panel
	 * opens instead. Nothing cacheable carries one, so there is
	 * nothing to go stale.
	 */
	$theme = aisle_theme_settings();

	wp_localize_script(
		'aisle',
		'AISLE',
		array(
			'root'     => esc_url_raw( rest_url( 'aisle/v1/' ) ),
			'title'    => aisle_theme_title(),
			'intro'    => aisle_theme_intro(),
			/* Slugs, not markup. The script holds the icon paths and the
				side classes itself, so nothing that reaches innerHTML ever
				originates in an option. An unrecognised slug falls back
				there rather than rendering an empty button. */
			'icon'     => $theme['icon'],
			'position' => $theme['position'],

			/* Whether this page may have a floating bubble at all (M8).
				The script builds its own container when the footer did not
				print one; on a page the merchant kept the bubble off, that
				fallback must not put it back. */
			'bubble'   => aisle_bubble_here(),
			'phones'   => (bool) aisle_behaviour()['phones'],
			'i18n'     => aisle_script_strings(),
		)
	);
}

/**
 * Every string the front-end script renders.
 *
 * Translated here rather than in JavaScript on purpose. The
 * alternative — wp_set_script_translations() with wp.i18n — needs a
 * build step to extract strings into JSON files and adds a script
 * dependency, which is a lot of machinery for one flat list. Passing
 * them through the object the script already reads keeps translation
 * in one place: the .pot file, with everything else.
 *
 * Keys are camelCase because they are read from JavaScript.
 *
 * @return array<string,string>
 */
function aisle_script_strings() {

	return array(
		'openAssistant'     => __( 'Open the shopping assistant', 'webtech-solutions-guided-shopping-assistant' ),
		'startOver'         => __( 'Start over', 'webtech-solutions-guided-shopping-assistant' ),
		'close'             => __( 'Close', 'webtech-solutions-guided-shopping-assistant' ),
		'send'              => __( 'Send', 'webtech-solutions-guided-shopping-assistant' ),
		'typeMessage'       => __( 'Type a message…', 'webtech-solutions-guided-shopping-assistant' ),
		'yourList'          => __( 'Your list', 'webtech-solutions-guided-shopping-assistant' ),
		'oneFewer'          => __( 'One fewer', 'webtech-solutions-guided-shopping-assistant' ),
		'oneMore'           => __( 'One more', 'webtech-solutions-guided-shopping-assistant' ),
		'inCart'            => __( 'In cart', 'webtech-solutions-guided-shopping-assistant' ),
		/* The label on a variation picker — "Option: Blue — $19.00".
			Deliberately not "Variation", which is WooCommerce's word
			for it rather than a shopper's. Used as the fallback where a
			product's attributes have no names of their own; a product
			with real attributes is labelled "Colour" and "Size". */
		'chooseOption'      => __( 'Option', 'webtech-solutions-guided-shopping-assistant' ),
		/* Above the opening question's categories, which take more than
			one answer. Kept as an instruction rather than a heading —
			"Choose a category" was the old single-answer wording and
			read as though only one were allowed. */
		'pickCategories'    => __( 'Choose one or more', 'webtech-solutions-guided-shopping-assistant' ),
		/* Sends the chosen set. Carries the count beside it, so it is
			never the only thing telling the customer how many they
			picked. */
		'continueWith'      => __( 'Continue', 'webtech-solutions-guided-shopping-assistant' ),
		'add'               => __( 'Add', 'webtech-solutions-guided-shopping-assistant' ),
		'remove'            => __( 'Remove', 'webtech-solutions-guided-shopping-assistant' ),
		'listTotal'         => __( 'List total', 'webtech-solutions-guided-shopping-assistant' ),
		'overBudgetBy'      => __( 'Over budget by', 'webtech-solutions-guided-shopping-assistant' ),
		'leftInBudget'      => __( 'Left in budget', 'webtech-solutions-guided-shopping-assistant' ),
		'stillToAdd'        => __( 'Still to add', 'webtech-solutions-guided-shopping-assistant' ),
		'addAllToCart'      => __( 'Add all to cart', 'webtech-solutions-guided-shopping-assistant' ),
		'goToCheckout'      => __( 'Go to checkout', 'webtech-solutions-guided-shopping-assistant' ),
		'wentWrong'         => __( 'Something went wrong.', 'webtech-solutions-guided-shopping-assistant' ),

		/* 1.0.15 — the list says what it is doing and what happened. */
		'quantity'          => __( 'Quantity', 'webtech-solutions-guided-shopping-assistant' ),
		'adding'            => __( 'Adding…', 'webtech-solutions-guided-shopping-assistant' ),
		'addingToCart'      => __( 'Adding to cart…', 'webtech-solutions-guided-shopping-assistant' ),
		'inYourCart'        => __( 'In your cart', 'webtech-solutions-guided-shopping-assistant' ),
		'allInCart'         => __( 'Everything on your list is in your cart.', 'webtech-solutions-guided-shopping-assistant' ),
		'addedToCart'       => __( 'Added to your cart.', 'webtech-solutions-guided-shopping-assistant' ),
		'qtyFailed'         => __( 'That change did not go through. Try again.', 'webtech-solutions-guided-shopping-assistant' ),
		'removeFailed'      => __( 'That did not come off your list. Try again.', 'webtech-solutions-guided-shopping-assistant' ),
		'listFailed'        => __( 'Your list did not change. Try again.', 'webtech-solutions-guided-shopping-assistant' ),
		'cartFailed'        => __( 'Nothing was added — the shop did not answer. Check your connection and try again.', 'webtech-solutions-guided-shopping-assistant' ),
		'keepList'          => __( 'Keep my list', 'webtech-solutions-guided-shopping-assistant' ),
		'clearList'         => __( 'Clear the list', 'webtech-solutions-guided-shopping-assistant' ),
		'clearListQuestion' => __( 'Clear your list? Anything already in your cart stays there.', 'webtech-solutions-guided-shopping-assistant' ),
		'alsoWorthALook'    => __( 'Also worth a look', 'webtech-solutions-guided-shopping-assistant' ),
		'addToList'         => __( 'Add to list', 'webtech-solutions-guided-shopping-assistant' ),
	);
}

/**
 * Priority 5 matters.
 *
 * wp_print_footer_scripts runs on wp_footer at priority 20, so
 * anything printed after that lands in the document below the
 * script that looks for it. The container has to exist first.
 */
add_action( 'wp_footer', 'aisle_bubble', 5 );
function aisle_bubble() {

	if ( ! aisle_bubble_here() ) {
		return;
	}

	/*
	 * Stand down where the block already put one (S-24).
	 *
	 * A page carrying the block would otherwise get both: an inline
	 * assistant in the content and a floating bubble in the corner,
	 * sharing one server-side conversation and overwriting each other's
	 * turns. The merchant asked for the assistant *here*.
	 *
	 * This runs on wp_footer at priority 5, and block rendering has
	 * finished by then — including blocks inside a template part, which
	 * `has_block()` on post content would not have seen.
	 */
	if ( aisle_block_rendered() ) {
		return;
	}

	$theme = aisle_theme_settings();

	/* The side class is printed here rather than added by the script,
		so a left-hand bubble never renders on the right for the moment
		before JavaScript runs. */
	$class = 'left' === $theme['position'] ? 'aisle-root aisle-root--left' : 'aisle-root';

	/* Hidden on phones by the stylesheet when the merchant asked (M8). */
	if ( ! aisle_behaviour()['phones'] ) {
		$class .= ' aisle-root--no-phone';
	}

	/*
	 * No aria-live on the container (S-25).
	 *
	 * It used to carry aria-live="polite", and .aisle-messages inside
	 * it carries one too. Nesting them makes the OUTER region the one
	 * that announces, so every turn re-read the entire panel — the
	 * product list, the running total, and every reply chip — to say
	 * one new sentence. The announcement is scoped to the messages
	 * alone, which is the only part that is genuinely new.
	 */
	printf(
		'<div id="aisle-root" class="%s"></div>',
		esc_attr( $class )
	);
}
