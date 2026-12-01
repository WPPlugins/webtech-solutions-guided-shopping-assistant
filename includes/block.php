<?php
/**
 * Aisle — the block (S-24).
 *
 * Until this slice the assistant had exactly one placement: a bubble
 * injected into the footer of every page. There was no block **and no
 * shortcode** — nothing a merchant could put anywhere. Shortcode-only
 * extensions are a named Marketplace rejection cause, and having
 * neither is not better.
 *
 * The block is also the better product. A corner bubble is a good
 * default and a poor answer on a category page, where an assistant
 * sitting in the column beside the products is what a customer is
 * actually looking at.
 *
 * ## No build step
 *
 * The editor script is plain JavaScript — `wp.element.createElement`
 * rather than JSX — so this slice adds no toolchain. A conventional
 * block would bring `@wordpress/scripts`, a `src/` to `build/`
 * pipeline, compiled artefacts in the ZIP, and a compile that
 * `build:all` would then depend on. This block's editor interface is a
 * preview and one control; none of that machinery would earn its place,
 * and the plugin deliberately has no PHP, no Composer and no bundler on
 * the development machine.
 *
 * If the editor interface ever grows past what `createElement` reads
 * well for, adding the toolchain is a contained change. Adding it now
 * would be paying for it twice.
 *
 * ## One assistant per page
 *
 * A conversation is a single server-side session keyed by cookie. Two
 * panels on one page would read and write the same conversation and
 * fight over it — the second would show the first's messages, and
 * whichever rendered last would win every turn. So the block declares
 * `"multiple": false` to keep the editor from offering a second, and
 * `aisle_block_rendered()` makes the floating bubble stand down where
 * the block already is.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the block.
 *
 * `register_block_type()` reads `block.json`, which is the form Woo and
 * WordPress.org both expect to see: metadata in one declarative file
 * rather than spread across a PHP call.
 *
 * @return void
 */
add_action( 'init', 'aisle_register_block' );

/**
 * Register the assistant block from its metadata.
 *
 * @return void
 */
function aisle_register_block() {

	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}

	$block = register_block_type(
		AISLE_DIR . 'blocks/assistant',
		array(
			'render_callback' => 'aisle_render_block',
		)
	);

	if ( ! $block || empty( $block->editor_script_handles ) ) {
		return;
	}

	/* register_block_type() invents the script handle from the block
		name, so it is read back rather than guessed at. Stashed, not
		used yet: the preview data needs aisle_need_options(), which
		reads the catalogue, and `init` runs on every front-end request
		and every admin-ajax call. It is wanted in the editor and
		nowhere else. */
	aisle_block_editor_handle(
		$block->editor_script_handles[0],
		empty( $block->editor_style_handles ) ? '' : $block->editor_style_handles[0]
	);
}

/**
 * Remember the handles `register_block_type()` generated.
 *
 * Both are derived from the block name — `aisle-assistant-editor-script`
 * and `aisle-assistant-editor-style` — and both are read back rather
 * than written out here. A hardcoded handle that stops matching does not
 * error; the inline style simply never attaches, and the editor preview
 * quietly renders in the fallback palette instead of the store's.
 *
 * @param string|null $script Script handle to store, or null to read back.
 * @param string      $style  Style handle to store.
 * @return array{script:string,style:string}
 */
function aisle_block_editor_handle( $script = null, $style = '' ) {

	static $stored = array(
		'script' => '',
		'style'  => '',
	);

	if ( null !== $script ) {
		$stored['script'] = (string) $script;
		$stored['style']  = (string) $style;
	}

	return $stored;
}

/**
 * Give the editor what it needs to draw an honest preview.
 *
 * The preview shows this store's real title, real greeting and real
 * opening options, because a preview built from placeholder copy
 * answers a question the merchant is not asking. What they want to know
 * is what *their* customers will see.
 *
 * @return void
 */
function aisle_block_editor_data() {

	$handle = aisle_block_editor_handle()['script'];

	if ( '' === $handle ) {
		return;
	}

	$options = array();

	foreach ( aisle_need_options() as $option ) {

		if ( count( $options ) >= 4 ) {
			break;
		}

		if ( isset( $option['label'] ) ) {
			$options[] = $option['label'];
		}
	}

	wp_localize_script(
		$handle,
		'AISLE_BLOCK',
		array(
			'title'       => aisle_theme_title(),
			'greeting'    => __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ),
			'options'     => $options,
			'settingsUrl' => admin_url( 'admin.php?page=aisle-settings' ),
		)
	);
}

/**
 * Paint the editor preview in the store's own colours.
 *
 * The same tokens the front end uses, printed into the editor so the
 * preview cannot drift from the thing it previews. Attached to the
 * editor stylesheet rather than printed loose, so it is subject to the
 * same ordering as everything else.
 *
 * @return void
 */
add_action( 'enqueue_block_editor_assets', 'aisle_block_editor_palette' );

/**
 * Print the palette and the per-block height rule for the editor.
 *
 * @return void
 */
function aisle_block_editor_palette() {

	aisle_block_editor_data();

	$declarations = '';

	foreach ( aisle_theme_tokens() as $name => $value ) {
		$declarations .= sprintf( '--aisle-%s:%s;', $name, $value );
	}

	$style = aisle_block_editor_handle()['style'];

	if ( '' === $style ) {
		return;
	}

	wp_add_inline_style(
		$style,
		'.editor-styles-wrapper,.block-editor-block-list__layout{' . $declarations . '}'
	);
}

/**
 * Whether the block has rendered on this request.
 *
 * A function with a static rather than a global, for the reason the
 * gates all use one: a `global` is one careless scope away from being a
 * different variable that is always empty.
 *
 * @param bool $mark True to record that the block has rendered.
 * @return bool Whether it had already rendered before this call.
 */
function aisle_block_rendered( $mark = false ) {

	static $rendered = false;

	$before = $rendered;

	if ( $mark ) {
		$rendered = true;
	}

	return $before;
}

/**
 * The panel height an attribute set asks for, clamped to something sane.
 *
 * Separated from the render callback because it is a pure
 * transformation and the render callback is not — the callback marks
 * the page as having an assistant on it, so it can only be called once
 * per request and cannot be used to check a range of inputs.
 *
 * The clamp is not defensive theatre. The editor's RangeControl bounds
 * the value, but a block saved by a future version, hand-edited in the
 * code editor, or copied between sites arrives here unbounded — and a
 * panel of 0px renders as an invisible assistant that a merchant cannot
 * diagnose.
 *
 * @param array $attributes Block attributes.
 * @return int Height in pixels, 320 to 1200.
 */
function aisle_block_height( $attributes = array() ) {

	$height = isset( $attributes['height'] ) ? (int) $attributes['height'] : 560;

	return max( 320, min( 1200, $height ) );
}

/**
 * Render the block on the front end.
 *
 * Server-rendered rather than saved into post content, deliberately.
 * The markup here is a mount point that the script fills, and the
 * palette is resolved per request — so a merchant who changes their
 * colours sees the change on pages that already contain the block,
 * without re-saving any of them. A block that saved its own markup
 * would freeze the store's theme at the moment the page was written.
 *
 * @param array $attributes Block attributes.
 * @return string Markup.
 */
function aisle_render_block( $attributes = array() ) {
	/*
	 * Not ready yet, and the person looking is the one who can fix that
	 * (D6, 1.0.15). Shoppers see nothing until the index is built; the
	 * merchant sees where the assistant will appear, and why it is not
	 * there yet, rather than a gap on a page they just published.
	 */
	if ( ! is_admin() && function_exists( 'WC' ) && ! aisle_storefront_ready() && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability for running a shop.
		return sprintf(
			'<div class="aisle-block-pending" style="padding:16px 18px;border:1px dashed currentColor;border-radius:12px;opacity:.8">%s</div>',
			esc_html__( 'The shopping assistant will appear here once it has finished reading your catalogue — usually within a few minutes of activation. Shoppers see nothing until then. Only shop managers see this note.', 'webtech-solutions-guided-shopping-assistant' )
		);
	}

	/* The editor renders through the REST API, where the assistant has
		no conversation and no cart. ServerSideRender is not used for
		that reason — the editor draws its own preview. */
	if ( ! aisle_should_load() ) {
		return '';
	}

	/* Second and later instances render nothing. "multiple": false
		stops the editor offering one, but a template part, a reusable
		block, or a paste into the code editor all route around that. */
	if ( aisle_block_rendered( true ) ) {
		return '';
	}

	/* A block in a template part, on a page where the bubble is kept
		off, is found only now — so it brings its own assets. Does
		nothing when they are already on the page. */
	aisle_enqueue_assistant();

	$height = aisle_block_height( $attributes );

	/*
	 * The height goes THROUGH get_block_wrapper_attributes(), not
	 * beside it.
	 *
	 * The block supports spacing.margin, so the wrapper already emits a
	 * `style` attribute of its own whenever a merchant sets a margin. A
	 * second `style` on the same element is not merged by the browser —
	 * it is ignored — so appending one would have silently dropped
	 * either the height or the margin depending on which came first.
	 */
	$wrapper = function_exists( 'get_block_wrapper_attributes' )
		? get_block_wrapper_attributes(
			array(
				'class' => 'aisle-root aisle-root--inline',
				'style' => sprintf( '--aisle-inline-height:%dpx;', $height ),
			)
		)
		: sprintf( 'class="aisle-root aisle-root--inline" style="--aisle-inline-height:%dpx;"', $height );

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
	return sprintf( '<div id="aisle-root" %s></div>', $wrapper );
}

/**
 * The height control, as a custom property.
 *
 * Emitted as its own rule rather than folded into the palette block,
 * because it is per-placement while everything in `aisle_theme_tokens()`
 * is per-store.
 *
 * @return string CSS.
 */
function aisle_block_inline_css() {

	return '.aisle-root--inline .aisle-panel{height:var(--aisle-inline-height,560px);}';
}
