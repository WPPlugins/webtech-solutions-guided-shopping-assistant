<?php
/**
 * Aisle — the two products, and what tells them apart (S-32).
 *
 * Two products come out of one source tree, and `tools/build-zip.mjs`
 * packages each one. The directory build is complete in itself: every
 * feature in it works, nothing in it is limited, and it carries one
 * dismissible notice naming what the separate Marketplace product adds.
 * The Marketplace build carries the merchant tooling that product
 * sells — the reporting, the lead capture, the basket upsell, the
 * agency rename.
 *
 * **Nothing here is a licence check, and nothing here calls anywhere.**
 * Aisle makes no external HTTP requests in either product — that is
 * the whole commercial position, and it is the reason there is no
 * licence server to be unreachable. Woo licenses the Marketplace build
 * at the point of sale, so it needs no client at all.
 *
 * ## The rule this slice follows
 *
 * **Sell what a merchant buys. Never touch what a shopper feels.**
 *
 * An assistant that answers badly earns one-star reviews, and reviews
 * are permanent. So everything that decides how good the guided flow
 * *is* — the BM25 index, the needs map in full, the store-derived map,
 * the vertical packs, the full question sequence, the theming, the
 * block, the accessibility work — is in both products. A shopper
 * cannot tell which one they are talking to.
 *
 * ## Absent, not teased
 *
 * What the Marketplace product adds does not appear greyed out with a
 * padlock on it in the directory build. The menu item is not there,
 * the reply button is not offered, the code is not in the zip. The
 * one notice naming those features is fenced `aisle:free-only`, so it
 * is not merely inert in the Marketplace build either — it is not in
 * the file.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}




/**
 * What the notice reads out: the four things the Marketplace product
 * adds, each with a label and one sentence saying what it does.
 *
 * Translated copy, so it is built only when a screen asks for it.
 *
 * @return array<string,array{label:string,blurb:string}>
 */
function aisle_pro_features() {

	return array(
		'analytics'     => array(
			'label' => __( 'Sales analytics', 'webtech-solutions-guided-shopping-assistant' ),
			'blurb' => __( 'What the assistant actually sold, its conversion rate, and the paths customers take through it.', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'custom_orders' => array(
			'label' => __( 'Custom order requests', 'webtech-solutions-guided-shopping-assistant' ),
			'blurb' => __( 'Customers can ask for something you do not stock, and it reaches you as a lead with their budget and contact details.', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'upsell'        => array(
			'label' => __( 'Basket upsells', 'webtech-solutions-guided-shopping-assistant' ),
			'blurb' => __( 'One matching suggestion alongside a finished basket, offered only when the budget has room for it.', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'white_label'   => array(
			'label' => __( 'White labelling', 'webtech-solutions-guided-shopping-assistant' ),
			'blurb' => __( 'Rename the admin menu, so a store you built for a client carries your name rather than ours.', 'webtech-solutions-guided-shopping-assistant' ),
		),
	);
}




/* ============================================================
	WHITE LABEL
	============================================================ */


/**
 * The name the admin menu goes by.
 *
 * The default, unless the merchant has renamed it — the rename is part
 * of the Marketplace product, and where it is not present the default
 * is the whole answer.
 *
 * @return string
 */
function aisle_menu_label() {

	$label = '';


	return '' !== $label ? $label : 'Shopping Assistant';
}


/* ============================================================
	THE ONE NOTICE
	============================================================ */

/* aisle:free-only:start
 *
 * Everything from here to the closing marker is stripped from the
 * Marketplace build by tools/build-zip.mjs. A Marketplace listing may
 * not carry links that sell outside the Marketplace, and a reviewer
 * finding one is a rejection — so the safe version of "hidden in the
 * Marketplace build" is "not in the Marketplace build".
 *
 * Nothing outside this fence calls anything inside it.
 *
 * The marker opens the block comment rather than sitting on a `//`
 * line above it, for two reasons. A line comment naming the marker is
 * an inline comment that does not end in a full stop, which the
 * ruleset rejects — and if the `/*` were on its own line the strip
 * would delete the marker and leave the comment unterminated, which is
 * a parse error in the shipped build rather than a lint finding in
 * this one. This is the first fence in the codebase, so it sets the
 * form.
 */

add_action( 'admin_notices', 'aisle_upgrade_notice' );

/**
 * One honest notice, on Aisle's own screens, dismissible for good.
 *
 * The constraints, in the order they mattered:
 *
 * - **Aisle's screens only.** A plugin that nags across the whole of
 *   wp-admin is the single most reliable way to earn a one-star review
 *   from somebody who never even disliked the product.
 * - **Once.** Dismissal is stored site-wide rather than per user
 *   because the audience is whoever administers this store, and being
 *   told the same thing again after saying no is the nag.
 * - **It names the features.** A notice that says "go Pro" and lists
 *   nothing is an advertisement. One that says what the money buys is
 *   information, and a merchant can decide they do not need any of it.
 *
 * @return void
 */
function aisle_upgrade_notice() {

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	if ( get_option( 'aisle_upgrade_notice_dismissed' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || false === strpos( (string) $screen->id, 'aisle' ) ) {
		return;
	}

	$names = array();

	foreach ( aisle_pro_features() as $feature ) {
		$names[] = $feature['label'];
	}

	echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'This is the free version of Webtech Solutions Guided Shopping Assistant.', 'webtech-solutions-guided-shopping-assistant' ) . '</strong> ';

	echo esc_html(
		sprintf(
			/* translators: %s is a comma-separated list of the features the Marketplace product adds. */
			__( 'The guided assistant, the search index and the vocabulary packs are all here and are not limited. The Pro version adds %s.', 'webtech-solutions-guided-shopping-assistant' ),
			implode( ', ', $names )
		)
	);

	echo ' <a href="https://webtechdigitalsolutions.com/" target="_blank" rel="noopener">' . esc_html__( 'What Pro adds', 'webtech-solutions-guided-shopping-assistant' ) . '</a>';

	echo ' &middot; <a href="' . esc_url( wp_nonce_url( add_query_arg( 'aisle_dismiss_upgrade', 1 ), 'aisle_dismiss_upgrade' ) ) . '">' . esc_html__( 'Do not show this again', 'webtech-solutions-guided-shopping-assistant' ) . '</a>';

	echo '</p></div>';
}

add_action( 'admin_init', 'aisle_dismiss_upgrade_notice' );

/**
 * Remember that the notice was dismissed.
 *
 * @return void
 */
function aisle_dismiss_upgrade_notice() {

	if ( ! isset( $_GET['aisle_dismiss_upgrade'] ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	check_admin_referer( 'aisle_dismiss_upgrade' );

	update_option( 'aisle_upgrade_notice_dismissed', 1, false );

	/*
	 * Redirect the arguments back off the URL.
	 *
	 * Without this the merchant is left on an address carrying
	 * `aisle_dismiss_upgrade=1` and a nonce. Refreshing it a day later —
	 * or opening it from browser history, which is where a page you
	 * visited once ends up — hands `check_admin_referer()` an expired
	 * nonce, and it answers by killing the request with "Are you sure
	 * you want to do this?" on a screen the merchant only wanted to
	 * reload.
	 */
	wp_safe_redirect( remove_query_arg( array( 'aisle_dismiss_upgrade', '_wpnonce' ) ) );
	exit;
}
/* aisle:free-only:end */
