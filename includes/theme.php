<?php
/**
 * Aisle — theming (S-18).
 *
 * Until this slice every installation got Crew Store's palette: navy
 * `#1B3A5C` and gold `#E5A03C`, written into the stylesheet in 30
 * places out of 76 hardcoded colours. A merchant could change it only
 * by editing a file that the next update overwrites.
 *
 * The model here is deliberately small. A merchant picks **four**
 * colours — the bubble, the panel chrome, the text, and the panel
 * background — and every other token is derived. Sixteen pickers would
 * let a merchant build something unreadable; four plus arithmetic
 * cannot.
 *
 * The derivation that matters most is contrast. The old stylesheet
 * carried the comment *"Gold backgrounds always carry navy text, never
 * white"* — a WCAG rule applied by hand, correct for exactly one
 * palette. `aisle_color_ink()` now computes it, so a merchant who picks
 * a near-black accent gets white text on it without being asked and
 * without knowing why.
 *
 * **Match my theme is the default**, which is the S-14 rule again: a
 * store that never opens the settings screen should still get the right
 * answer. Auto mode reads the block theme's own palette through
 * `wp_get_global_settings()` — core, local, no request out.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two ends of the contrast scale.
 *
 * Pure black and pure white, which is less tasteful than it looks and
 * was arrived at by being wrong first. This started as `#0B1220` — a
 * near-black, on the reasoning that pure black against a mid-tone reads
 * as a hole punched in the panel. It is only 0.8% off black, and that
 * was still enough to fail: against a mid-grey panel, `#0B1220` reaches
 * 4.17:1 where black reaches 4.81:1, so the entire palette missed the
 * 4.5:1 bar for the sake of a shade nobody could see.
 *
 * These are the ends of the scale, not a palette. They are only ever
 * chosen when a merchant's own colours cannot carry text themselves, so
 * the case where they appear is exactly the case that needs every point
 * of contrast available.
 */
const AISLE_INK_DARK  = '#000000';
const AISLE_INK_LIGHT = '#FFFFFF';

/**
 * The bubble icons a merchant can choose.
 *
 * The path data lives in `assets/assistant.js`, not here. Only the slug
 * crosses the PHP/JS boundary, so nothing path-shaped from an option
 * ever reaches `innerHTML` — and a slug the script does not recognise
 * falls back to `chat` rather than rendering an empty button.
 *
 * @return array<string,string> Slug => label.
 */
function aisle_theme_icons() {

	return array(
		'chat'    => __( 'Speech bubble', 'webtech-solutions-guided-shopping-assistant' ),
		'bag'     => __( 'Shopping bag', 'webtech-solutions-guided-shopping-assistant' ),
		'cart'    => __( 'Trolley', 'webtech-solutions-guided-shopping-assistant' ),
		'sparkle' => __( 'Sparkle', 'webtech-solutions-guided-shopping-assistant' ),
		'help'    => __( 'Question mark', 'webtech-solutions-guided-shopping-assistant' ),
	);
}

/**
 * Where the bubble sits.
 *
 * @return array<string,string> Slug => label.
 */
function aisle_theme_positions() {

	return array(
		'right' => __( 'Bottom right', 'webtech-solutions-guided-shopping-assistant' ),
		'left'  => __( 'Bottom left', 'webtech-solutions-guided-shopping-assistant' ),
	);
}

/**
 * The shipped defaults.
 *
 * The palette is deliberately generic. A commercial plugin whose
 * out-of-the-box colours are one particular client's brand is the
 * defect this slice exists to remove, so replacing navy and gold with a
 * second, equally arbitrary brand would have missed the point — these
 * are chosen to read as software chrome and to sit quietly on a theme
 * they were not designed for.
 *
 * `title` and `intro` default to the empty string rather than to
 * English. Empty means *"use the translated default"*, so a German
 * store that never opens the settings screen gets German, and a store
 * that sets its own title keeps it in every locale. Storing the English
 * string would have frozen the panel in English on first save.
 *
 * @return array<string,string>
 */
function aisle_theme_defaults() {

	return array(
		'source'   => 'auto',
		'bubble'   => '#2D6CDF',
		'panel'    => '#1E2A38',
		'text'     => '#1D2433',
		'surface'  => '#FFFFFF',
		'position' => 'right',
		'icon'     => 'chat',
		'title'    => '',
		'intro'    => '',
	);
}


/* ============================================================
	COLOUR ARITHMETIC

	Everything below works in sRGB hex and returns sRGB hex, so
	the values that reach the stylesheet are always normalised
	six-digit hex built by this file — never a string an option
	handed over. That is the whole injection defence, and the
	gate asserts it directly.
	============================================================ */

/**
 * Parse a hex colour into channels.
 *
 * Strict on purpose, and hand-rolled rather than delegated to
 * `sanitize_hex_color()`: that function lives in the customiser's file
 * and is not guaranteed loaded on a front-end request, and this one
 * also normalises the three-digit form so everything downstream can
 * assume six digits.
 *
 * @param string $hex Colour, with or without a leading hash.
 * @return array{0:int,1:int,2:int}|null Channels, or null if unparseable.
 */
function aisle_color_rgb( $hex ) {

	/* An option is reachable by any other plugin, and one that stored
		an array here would otherwise raise "Array to string conversion"
		on every front-end request. */
	if ( ! is_scalar( $hex ) ) {
		return null;
	}

	$hex = strtolower( trim( (string) $hex ) );
	$hex = ltrim( $hex, '#' );

	if ( ! preg_match( '/^([0-9a-f]{3}|[0-9a-f]{6})$/', $hex ) ) {
		return null;
	}

	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}

	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

/**
 * Channels back to hex.
 *
 * @param array $rgb Three channels.
 * @return string Six-digit hex with a leading hash.
 */
function aisle_color_hex( $rgb ) {

	$out = '#';

	foreach ( array( 0, 1, 2 ) as $i ) {
		$value = (int) round( isset( $rgb[ $i ] ) ? $rgb[ $i ] : 0 );
		$value = max( 0, min( 255, $value ) );
		$out  .= str_pad( dechex( $value ), 2, '0', STR_PAD_LEFT );
	}

	return strtoupper( $out );
}

/**
 * Validate a colour, or fall back.
 *
 * @param string $hex      Candidate.
 * @param string $fallback Returned when the candidate is not a colour.
 * @return string Normalised six-digit hex.
 */
function aisle_color_clean( $hex, $fallback = AISLE_INK_DARK ) {

	$rgb = aisle_color_rgb( $hex );

	if ( null === $rgb ) {
		$rgb = aisle_color_rgb( $fallback );
	}

	return aisle_color_hex( null === $rgb ? array( 0, 0, 0 ) : $rgb );
}

/**
 * Relative luminance, per WCAG 2.1.
 *
 * @param string $hex Colour.
 * @return float 0 (black) to 1 (white).
 */
function aisle_color_luminance( $hex ) {

	$rgb = aisle_color_rgb( $hex );

	if ( null === $rgb ) {
		return 0.0;
	}

	$parts = array();

	foreach ( $rgb as $channel ) {
		$c       = $channel / 255;
		$parts[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}

	return ( 0.2126 * $parts[0] ) + ( 0.7152 * $parts[1] ) + ( 0.0722 * $parts[2] );
}

/**
 * Contrast ratio between two colours, 1.0 to 21.0.
 *
 * @param string $one   First colour.
 * @param string $other Second colour.
 * @return float
 */
function aisle_color_contrast( $one, $other ) {

	$a = aisle_color_luminance( $one );
	$b = aisle_color_luminance( $other );

	$light = max( $a, $b );
	$dark  = min( $a, $b );

	return ( $light + 0.05 ) / ( $dark + 0.05 );
}

/**
 * Blend two colours.
 *
 * @param string $one    The colour being mixed in.
 * @param string $other  The colour being mixed into.
 * @param float  $weight Share of `$one`, 0.0 to 1.0.
 * @return string Six-digit hex.
 */
function aisle_color_mix( $one, $other, $weight ) {

	$a = aisle_color_rgb( $one );
	$b = aisle_color_rgb( $other );

	if ( null === $a || null === $b ) {
		return aisle_color_clean( $one );
	}

	$weight = max( 0.0, min( 1.0, (float) $weight ) );
	$out    = array();

	foreach ( array( 0, 1, 2 ) as $i ) {
		$out[ $i ] = ( $a[ $i ] * $weight ) + ( $b[ $i ] * ( 1 - $weight ) );
	}

	return aisle_color_hex( $out );
}

/**
 * A button's hover shade and the ink that survives both states.
 *
 * Returned together because they cannot be decided apart. The old
 * stylesheet chose them separately and inconsistently — the bubble's
 * gold hover went lighter, the same gold on the "add all" button went
 * darker — which is two answers to one question.
 *
 * **The hover moves away from the ink.** That is the whole rule, and it
 * replaces "light colours darken, dark colours lighten", which was
 * wrong in a way only the gate found: on the shipped blue, lightening
 * on hover pushed the button into the band where white text drops to
 * 3.96:1, so the ink had to be chosen as black — legible, and black
 * text on a blue button. Moving away from the ink instead guarantees
 * the hover state contrasts at least as well as the rest state, so the
 * hover can never be what forces the choice.
 *
 * The exception is a colour already at one end of the scale, where
 * moving away from the ink produces no visible change at all. There the
 * shade moves toward the ink and the ink is re-decided across both
 * states, which is why the final choice still reads a pair.
 *
 * @param string $hex Base colour.
 * @return array{hover:string,ink:string}
 */
function aisle_color_states( $hex ) {

	$ink   = aisle_color_ink( $hex );
	$away  = AISLE_INK_LIGHT === $ink ? AISLE_INK_DARK : AISLE_INK_LIGHT;
	$hover = aisle_color_mix( $away, $hex, 0.12 );

	if ( aisle_color_contrast( $hover, $hex ) < 1.06 ) {
		$hover = aisle_color_mix( $ink, $hex, 0.12 );
	}

	return array(
		'hover' => $hover,
		'ink'   => aisle_color_ink( array( $hex, $hover ) ),
	);
}

/**
 * The readable ink for a set of backgrounds.
 *
 * Takes every background the text will sit on — a button's rest state
 * *and* its hover state — and returns whichever of dark or light holds
 * up worst-case. Choosing against the rest state alone is how a button
 * ends up legible until the pointer touches it.
 *
 * @param array $backgrounds One or more colours the ink sits on.
 * @return string Six-digit hex.
 */
function aisle_color_ink( $backgrounds ) {

	$backgrounds = (array) $backgrounds;
	$best        = AISLE_INK_DARK;
	$best_score  = -1.0;

	foreach ( array( AISLE_INK_DARK, AISLE_INK_LIGHT ) as $candidate ) {

		$worst = 21.0;

		foreach ( $backgrounds as $background ) {
			$worst = min( $worst, aisle_color_contrast( $candidate, $background ) );
		}

		if ( $worst > $best_score ) {
			$best_score = $worst;
			$best       = $candidate;
		}
	}

	return $best;
}

/**
 * Soften a colour against its background without losing legibility.
 *
 * Used for secondary text and for icon-only controls, which are held to
 * different bars: WCAG asks 4.5:1 of body text and 3:1 of a user
 * interface component.
 *
 * Softening is attempted and then walked back until the target is met,
 * rather than applied blindly. A fixed 30% blend is fine against the
 * default palette and produces unreadable grey against a low-contrast
 * one, which is exactly the case a merchant cannot diagnose.
 *
 * @param string $hex        Colour to soften.
 * @param string $background What it sits on.
 * @param float  $target     Minimum contrast ratio to hold.
 * @param float  $amount     Share of `$hex` to start from.
 * @return string Six-digit hex.
 */
function aisle_color_soften( $hex, $background, $target = 4.5, $amount = 0.70 ) {

	$amount = max( 0.0, min( 1.0, (float) $amount ) );

	return aisle_color_reach( aisle_color_mix( $hex, $background, $amount ), $background, $target );
}

/**
 * Push a colour until it clears a contrast ratio against its background.
 *
 * Walks toward whichever end of the scale helps, keeping as much of the
 * original hue as the target allows, and ends at that end of the scale
 * if even it is not enough.
 *
 * The old version of this ended at the *unmodified* colour instead,
 * which reads as conservative and is not: on a mid-grey panel it
 * returned a colour at 4.35:1 while a value it had already computed sat
 * at 4.81:1. Falling back to the maximum available contrast is never
 * worse than falling back to the input, because the ends of the scale
 * are by definition the highest-contrast options there are.
 *
 * @param string $hex        Colour to push.
 * @param string $background What it sits on.
 * @param float  $target     Minimum contrast ratio.
 * @return string Six-digit hex.
 */
function aisle_color_reach( $hex, $background, $target ) {

	if ( aisle_color_contrast( $hex, $background ) >= $target ) {
		return aisle_color_clean( $hex );
	}

	$ink = aisle_color_ink( $background );

	for ( $weight = 0.1; $weight < 1.0; $weight += 0.1 ) {

		$candidate = aisle_color_mix( $ink, $hex, $weight );

		if ( aisle_color_contrast( $candidate, $background ) >= $target ) {
			return $candidate;
		}
	}

	return $ink;
}

/**
 * A hairline that stays visible on its own background.
 *
 * Tinting the surface with the panel colour is what gives the default
 * palette its faintly blue borders, and it is the right answer whenever
 * the panel and the surface differ. On a dark theme, where both are
 * dark, that blend is invisible — so the fallback tints with the
 * surface's own ink instead, which works in both directions.
 *
 * @param string $panel   Panel chrome colour.
 * @param string $surface Panel background.
 * @param float  $weight  Share of the tint.
 * @return string Six-digit hex.
 */
function aisle_color_edge( $panel, $surface, $weight ) {

	$tinted = aisle_color_mix( $panel, $surface, $weight );

	if ( aisle_color_contrast( $tinted, $surface ) >= 1.06 ) {
		return $tinted;
	}

	return aisle_color_mix( aisle_color_ink( $surface ), $surface, $weight * 1.4 );
}


/* ============================================================
	SETTINGS
	============================================================ */

/**
 * Read the theme settings, sanitised.
 *
 * Sanitised on read as well as on write, deliberately. The option is
 * reachable by WP-CLI, by a migration, and by any other plugin, and the
 * values go straight into a stylesheet — so the guarantee has to hold
 * for the value that comes *out*, not only for the one that went in.
 * This is the same reasoning that makes `aisle_question_steps()` filter
 * a stored sequence against the known steps rather than trust it.
 *
 * Not statically cached: the S-17 and S-22 gates were both broken by
 * state held across cases, and a settings screen that saves and
 * re-renders in one request would read its own stale copy.
 *
 * @return array<string,string>
 */
function aisle_theme_settings() {

	$defaults = aisle_theme_defaults();
	$stored   = get_option( 'aisle_theme', array() );

	if ( ! is_array( $stored ) ) {
		$stored = array();
	}

	$out = array();

	$out['source'] = ( isset( $stored['source'] ) && 'custom' === $stored['source'] ) ? 'custom' : 'auto';

	foreach ( array( 'bubble', 'panel', 'text', 'surface' ) as $key ) {
		$out[ $key ] = aisle_color_clean(
			isset( $stored[ $key ] ) ? $stored[ $key ] : '',
			$defaults[ $key ]
		);
	}

	$out['position'] = ( isset( $stored['position'] ) && array_key_exists( $stored['position'], aisle_theme_positions() ) )
		? $stored['position']
		: $defaults['position'];

	$out['icon'] = ( isset( $stored['icon'] ) && array_key_exists( $stored['icon'], aisle_theme_icons() ) )
		? $stored['icon']
		: $defaults['icon'];

	foreach ( array( 'title', 'intro' ) as $key ) {
		$out[ $key ] = isset( $stored[ $key ] ) ? sanitize_text_field( (string) $stored[ $key ] ) : '';
	}

	return $out;
}

/**
 * Persist theme settings.
 *
 * @param array $settings Raw input.
 * @return array The sanitised settings as stored.
 */
function aisle_save_theme( $settings ) {

	$defaults = aisle_theme_defaults();
	$settings = is_array( $settings ) ? $settings : array();
	$clean    = array();

	$clean['source'] = ( isset( $settings['source'] ) && 'custom' === $settings['source'] ) ? 'custom' : 'auto';

	foreach ( array( 'bubble', 'panel', 'text', 'surface' ) as $key ) {
		$clean[ $key ] = aisle_color_clean(
			isset( $settings[ $key ] ) ? $settings[ $key ] : '',
			$defaults[ $key ]
		);
	}

	$clean['position'] = ( isset( $settings['position'] ) && array_key_exists( $settings['position'], aisle_theme_positions() ) )
		? $settings['position']
		: $defaults['position'];

	$clean['icon'] = ( isset( $settings['icon'] ) && array_key_exists( $settings['icon'], aisle_theme_icons() ) )
		? $settings['icon']
		: $defaults['icon'];

	foreach ( array( 'title', 'intro' ) as $key ) {
		$clean[ $key ] = isset( $settings[ $key ] ) ? sanitize_text_field( (string) $settings[ $key ] ) : '';
	}

	/* Autoloaded: every front-end request renders the bubble, so this
		is read on effectively every page. */
	update_option( 'aisle_theme', $clean, true );

	return $clean;
}

/**
 * The four colours, resolved — either the merchant's or the theme's.
 *
 * @return array{bubble:string,panel:string,text:string,surface:string}
 */
function aisle_theme_palette() {

	$settings = aisle_theme_settings();
	$palette  = array(
		'bubble'  => $settings['bubble'],
		'panel'   => $settings['panel'],
		'text'    => $settings['text'],
		'surface' => $settings['surface'],
	);

	if ( 'custom' === $settings['source'] ) {
		return $palette;
	}

	return array_merge( $palette, aisle_theme_from_site() );
}

/**
 * Read the active theme's own palette.
 *
 * `wp_get_global_settings()` is how a block theme publishes its colours,
 * and it is core — no request leaves the site to ask what the theme
 * looks like.
 *
 * **The `default` origin is ignored on purpose.** A classic theme with
 * no `theme.json` still returns a palette from that origin, because it
 * is WordPress's own generic set rather than anything the theme chose.
 * Matching it would make every classic theme produce an identical
 * assistant while claiming to have matched the theme — worse than
 * visibly falling back to the shipped defaults, because it looks like
 * the feature worked.
 *
 * @param array|null $palette Optional palette in `wp_get_global_settings()`
 *                            shape. Passed by the gate so the mapping can
 *                            be checked against a dozen themes' palettes
 *                            without installing a dozen themes.
 * @return array<string,string> Any of bubble, panel, text, surface that could be resolved.
 */
function aisle_theme_from_site( $palette = null ) {

	if ( null === $palette ) {

		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}

		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
	}

	if ( ! is_array( $palette ) ) {
		return array();
	}

	/* The merchant's own customiser edits beat the theme's shipped
		palette, which is the same "most specific wins" order the needs
		map uses: base -> pack -> store -> merchant. */
	$entries = array();

	foreach ( array( 'theme', 'custom' ) as $origin ) {

		if ( empty( $palette[ $origin ] ) || ! is_array( $palette[ $origin ] ) ) {
			continue;
		}

		foreach ( $palette[ $origin ] as $entry ) {

			if ( ! isset( $entry['slug'], $entry['color'] ) ) {
				continue;
			}

			$colour = aisle_color_rgb( $entry['color'] );

			/* Theme palettes carry gradients, `currentColor`, and
				`var(--wp--…)` references as well as plain hex. Anything
				this cannot parse is skipped rather than guessed at. */
			if ( null !== $colour ) {
				$entries[ $entry['slug'] ] = aisle_color_hex( $colour );
			}
		}
	}

	if ( ! $entries ) {
		return array();
	}

	$defaults = aisle_theme_defaults();
	$found    = array();

	$surface = aisle_theme_pick( $entries, array( 'base', 'background', 'base-2', 'white' ) );
	$text    = aisle_theme_pick( $entries, array( 'contrast', 'foreground', 'text', 'contrast-2' ) );
	$panel   = aisle_theme_pick( $entries, array( 'contrast', 'foreground', 'primary', 'contrast-2', 'secondary' ) );
	$bubble  = aisle_theme_pick( $entries, array( 'accent', 'accent-1', 'primary', 'secondary', 'accent-2', 'tertiary' ) );

	if ( $surface ) {
		$found['surface'] = $surface;
	}

	if ( $text ) {
		$found['text'] = $text;
	}

	if ( $panel ) {
		$found['panel'] = $panel;
	}

	/*
	 * The accent has to be visibly distinct from the panel, or the
	 * whole assistant renders as one flat block of colour.
	 *
	 * Many block themes name their darkest colour `primary`, so an
	 * accent resolved from `primary` can land on exactly the same value
	 * the panel just took. Falling back to the shipped accent is the
	 * honest outcome: the theme did not publish a second colour, so
	 * there is nothing to match.
	 */
	$against = $panel ? $panel : $defaults['panel'];

	if ( $bubble && aisle_color_contrast( $bubble, $against ) >= 1.5 ) {
		$found['bubble'] = $bubble;
	}

	return $found;
}

/**
 * First slug present in a palette, in order of preference.
 *
 * @param array $entries Slug => hex.
 * @param array $slugs   Slugs to try, most preferred first.
 * @return string Hex, or an empty string.
 */
function aisle_theme_pick( $entries, $slugs ) {

	foreach ( $slugs as $slug ) {
		if ( isset( $entries[ $slug ] ) ) {
			return $entries[ $slug ];
		}
	}

	return '';
}


/* ============================================================
	TOKENS
	============================================================ */

/**
 * Every custom property the stylesheet reads.
 *
 * The stylesheet declares its own copy of these as fallbacks, so the
 * assistant is never unstyled — a cached copy of the CSS with no inline
 * block, or a page where the inline style did not print, still renders
 * the shipped palette rather than an unpainted panel.
 *
 * @param array|null $palette Optional resolved palette, for tests.
 * @return array<string,string> Token name without the `--aisle-` prefix => value.
 */
function aisle_theme_tokens( $palette = null ) {

	$palette = is_array( $palette ) ? $palette : aisle_theme_palette();

	$bubble  = aisle_color_clean( isset( $palette['bubble'] ) ? $palette['bubble'] : '', '#2D6CDF' );
	$panel   = aisle_color_clean( isset( $palette['panel'] ) ? $palette['panel'] : '', '#1E2A38' );
	$text    = aisle_color_clean( isset( $palette['text'] ) ? $palette['text'] : '', '#1D2433' );
	$surface = aisle_color_clean( isset( $palette['surface'] ) ? $palette['surface'] : '', '#FFFFFF' );

	$bubble_states = aisle_color_states( $bubble );
	$panel_states  = aisle_color_states( $panel );

	/* The panel background can be dark, so the body tint is mixed
		toward the surface rather than toward white. */
	$canvas = aisle_color_edge( $panel, $surface, 0.04 );

	/*
	 * Text is checked against its background rather than trusted.
	 *
	 * In auto mode the text colour comes from the theme's `contrast`
	 * slug and the surface from `base`, so they are contrasting by
	 * construction. In custom mode a merchant can pick white text and a
	 * white panel, and the result is an assistant that appears to have
	 * no messages in it at all.
	 */
	$body = aisle_color_contrast( $text, $surface ) >= 4.5 ? $text : aisle_color_ink( $surface );

	return array(
		'bubble'       => $bubble,
		'bubble-hover' => $bubble_states['hover'],
		'on-bubble'    => $bubble_states['ink'],
		'panel'        => $panel,
		'panel-hover'  => $panel_states['hover'],
		'on-panel'     => $panel_states['ink'],
		'text'         => $body,
		'text-soft'    => aisle_color_soften( $body, $canvas, 4.5, 0.70 ),
		'muted'        => aisle_color_soften( $body, $surface, 3.0, 0.45 ),
		'surface'      => $surface,
		'canvas'       => $canvas,
		'line'         => aisle_color_edge( $panel, $surface, 0.08 ),
		'line-strong'  => aisle_color_edge( $panel, $surface, 0.24 ),
		'tint'         => aisle_color_edge( $bubble, $surface, 0.14 ),

		/*
		 * The keyboard focus ring (S-25).
		 *
		 * The accent, pushed until it clears 3:1 against the panel
		 * background — the WCAG bar for a non-text indicator. Using the
		 * accent unmodified would have been on-brand and invisible on
		 * any store whose brand colour is pale: a yellow ring on a
		 * white panel is not a focus indicator, it is a rumour.
		 *
		 * Controls sitting on the panel chrome use --aisle-on-panel
		 * instead, which contrasts with the panel by construction.
		 */
		'focus'        => aisle_color_reach( $bubble, $surface, 3.0 ),
		'danger'       => aisle_theme_danger( $surface ),
		'shadow'       => aisle_theme_shadow( $panel ),
	);
}

/**
 * The destructive colour, held to 3:1 against the panel background.
 *
 * A fixed red is unreadable on a dark surface, and "remove this item"
 * is the one control where being missed matters.
 *
 * @param string $surface Panel background.
 * @return string Six-digit hex.
 */
function aisle_theme_danger( $surface ) {

	/* Lightened by a fixed amount until the gate ran it against a
		mid-grey panel and got 1.60:1. A fixed step in a fixed direction
		cannot clear a bar it does not know the distance to. */
	return aisle_color_reach( '#C0392B', $surface, 3.0 );
}

/**
 * The drop shadow, as an `rgba()` string.
 *
 * Built from integers this file produced, never from an option, for the
 * same reason every other token is normalised hex.
 *
 * @param string $panel Panel chrome colour.
 * @return string An `rgba()` value.
 */
function aisle_theme_shadow( $panel ) {

	$rgb = aisle_color_rgb( $panel );

	if ( null === $rgb ) {
		$rgb = array( 15, 36, 57 );
	}

	/* Darkened before it is used: a light panel colour would otherwise
		produce a pale shadow that reads as a halo. */
	$rgb = aisle_color_rgb( aisle_color_mix( AISLE_INK_DARK, aisle_color_hex( $rgb ), 0.45 ) );

	return sprintf( 'rgba(%d, %d, %d, 0.28)', (int) $rgb[0], (int) $rgb[1], (int) $rgb[2] );
}

/**
 * The inline stylesheet that carries the resolved palette.
 *
 * Printed with `wp_add_inline_style()` rather than served as a second
 * file: it is a few hundred bytes, it changes when a setting changes,
 * and a separate request for it would be one more thing for a page
 * cache to serve stale.
 *
 * @return string CSS.
 */
function aisle_theme_inline_css() {

	$declarations = '';

	foreach ( aisle_theme_tokens() as $name => $value ) {
		$declarations .= sprintf( '--aisle-%s:%s;', $name, $value );
	}

	$settings = aisle_theme_settings();

	return '.aisle-root{' . $declarations . '}' . aisle_theme_dodge( $settings['position'] );
}

/**
 * Lift a theme's own scroll-to-top button clear of the bubble.
 *
 * Astra parks its button in the bottom-right corner, exactly where the
 * bubble goes, and one of them ends up unreachable. This used to be an
 * unconditional rule in the stylesheet; position became a setting in
 * S-18, so moving another theme's furniture when Aisle is not even in
 * that corner would be gratuitous.
 *
 * Merchants who would rather remove the button entirely can do so at
 * Appearance → Customize → Layout → Scroll To Top.
 *
 * @param string $position Either `right` or `left`.
 * @return string CSS, empty when the bubble is not in the way.
 */
function aisle_theme_dodge( $position ) {

	if ( 'right' !== $position ) {
		return '';
	}

	return '#ast-scroll-top.ast-scroll-to-top-right{right:26px !important;bottom:98px !important;}'
		. '@media (max-width:480px){#ast-scroll-top.ast-scroll-to-top-right{right:18px !important;bottom:84px !important;}}';
}

/**
 * The panel title, falling back to the translated default.
 *
 * @return string
 */
function aisle_theme_title() {

	$settings = aisle_theme_settings();

	return '' !== $settings['title'] ? $settings['title'] : __( 'Shopping assistant', 'webtech-solutions-guided-shopping-assistant' );
}

/**
 * The tooltip greeting, falling back to the translated default.
 *
 * @return string
 */
function aisle_theme_intro() {

	$settings = aisle_theme_settings();

	return '' !== $settings['intro'] ? $settings['intro'] : __( 'Need a hand?', 'webtech-solutions-guided-shopping-assistant' );
}
