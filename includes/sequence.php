<?php
/**
 * Aisle — the question sequence (S-17).
 *
 * Which questions the assistant asks, in what order, and whether it
 * asks them at all.
 *
 * The state machine used to hardcode a crew-buying-for-a-ship flow:
 * category, then **who is it for**, then **how many people**, then
 * budget. That order was right for a ship chandler provisioning a
 * vessel and wrong for almost every other shop.
 *
 * "How many people are you buying for?" is not a retail question. Asked
 * of somebody buying a jumper it is baffling, and every extra question
 * is a place to abandon the conversation — so group size is now **off
 * by default** and only appears where a merchant turns it on.
 *
 * ## One place decides what comes next
 *
 * Seven handlers each used to name the state that followed them, which
 * is why the order could not be changed without editing all seven.
 * `aisle_next_step()` replaces every one of those decisions, so the
 * sequence is data.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every optional question, in the only order that reads naturally.
 *
 * A merchant chooses which to *include*; they do not get to reorder
 * them arbitrarily, because the sensible orders are a very short list
 * and the unsensible ones are numerous. Narrowing before pricing is how
 * a shop assistant asks, and asking budget first makes the later
 * answers feel like haggling.
 *
 * @return array
 */
function aisle_available_steps() {

	return array(
		'gender' => array(
			'state'    => 'ask_gender',
			'question' => __( 'Who is it for?', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'people' => array(
			'state'    => 'ask_people',
			'question' => __( 'How many people are you buying for?', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'budget' => array(
			'state'    => 'ask_budget',
			'question' => __( 'What would you like to spend?', 'webtech-solutions-guided-shopping-assistant' ),
		),
	);
}

/**
 * The steps this store actually asks.
 *
 * **Default: budget only.** One question after the category is enough
 * to build a useful list, and it is the question whose answer changes
 * the results most. Gender is a facet that only some catalogues have;
 * group size is a crew-supply concept.
 *
 * @return array Ordered step keys.
 */
function aisle_question_steps() {

	$stored = get_option( 'aisle_question_steps', null );

	if ( ! is_array( $stored ) ) {
		return array( 'budget' );
	}

	/* Filtered against the known steps rather than trusted, so a stale
		option from an older version cannot send the conversation to a
		state that no longer exists — which would strand every customer
		mid-flow with no way back. */
	return array_values( array_intersect( array_keys( aisle_available_steps() ), $stored ) );
}

/**
 * Save the sequence.
 *
 * @param array $steps Ordered step keys, or empty for "ask nothing".
 * @return void
 */
function aisle_save_question_steps( $steps ) {

	$known = array_keys( aisle_available_steps() );

	update_option(
		'aisle_question_steps',
		array_values( array_intersect( $known, (array) $steps ) ),
		false
	);
}

/**
 * What to ask after a given step, if anything.
 *
 * @param string $after Step just answered, or '' at the start.
 * @param array  $slots Conversation slots, so an already-answered step
 *                      is not asked twice.
 * @return array|null The step, or null when the conversation is done
 *                    asking and should show results.
 */
function aisle_next_step( $after = '', $slots = array() ) {

	$steps     = aisle_question_steps();
	$available = aisle_available_steps();

	$position = ( '' === $after ) ? -1 : array_search( $after, $steps, true );

	if ( false === $position ) {
		/* The step just answered is not in the sequence — it was turned
			off mid-conversation, or arrived from an older session.
			Continue from the beginning rather than dead-ending. */
		$position = -1;
	}

	$total = count( $steps );

	for ( $i = $position + 1; $i < $total; $i++ ) {

		$key = $steps[ $i ];

		/* 'budget' uses array_key_exists because "no limit" is stored
			as 0, and isset() would treat that as unanswered and ask
			again — an infinite loop the customer cannot escape. */
		$answered = ( 'budget' === $key )
			? array_key_exists( 'budget', $slots )
			: isset( $slots[ $key ] );

		if ( $answered ) {
			continue;
		}

		return array_merge( array( 'key' => $key ), $available[ $key ] );
	}

	return null;
}

/* A merchant's own bracket list is capped here. Past this the budget
	question is a price list, and the customer is reading a menu again —
	the same complaint the opening question already answers. */
define( 'AISLE_MAX_BRACKETS', 6 );

/**
 * The brackets the merchant set, if they set any.
 *
 * Read with a `null` default and reverted with `delete_option()`,
 * because an option's **absence is a value** here: no row means "derive
 * them from the catalogue", and an empty array means "the merchant
 * cleared every bracket". `get_option( $k, array() )` cannot tell those
 * apart, which is a trap this project has already paid for once.
 *
 * @return array|null The merchant's amounts, or null when unset.
 */
function aisle_stored_budget_brackets() {

	$stored = get_option( 'aisle_budget_brackets', null );

	if ( ! is_array( $stored ) || ! isset( $stored['amounts'] ) ) {
		return null;
	}

	/* `no_limit` is read but no longer used. A store that saved its
		brackets under 1.0.2–1.0.5 has one in the row, and dropping the
		key rather than the row means the merchant's amounts survive the
		upgrade untouched. */
	return array(
		'amounts' => aisle_clean_brackets( $stored['amounts'] ),
	);
}

/**
 * Sort, dedupe and cap a list of bracket amounts.
 *
 * Shared by the reader and the writer so a hand-edited option row is
 * held to the same shape the form produces.
 *
 * @param array $amounts Raw amounts.
 * @return array Positive integers, ascending, unique, capped.
 */
function aisle_clean_brackets( $amounts ) {

	$clean = array();

	foreach ( (array) $amounts as $amount ) {

		$amount = (int) round( (float) $amount );

		if ( $amount > 0 ) {
			$clean[] = $amount;
		}
	}

	$clean = array_values( array_unique( $clean ) );

	sort( $clean, SORT_NUMERIC );

	return array_slice( $clean, 0, AISLE_MAX_BRACKETS );
}

/**
 * Read the bracket field as a merchant would mean it.
 *
 * The field is a list, and the field shows the list separated by
 * commas — while a shop in the United States also writes "5,000" with
 * a comma. Until 1.0.12 the form split on every character that was not
 * a digit or a dot, so **"50, 100, 1,000, 5,000" saved as $1, $5, $50,
 * $100 and $500**: the thousands became list items, the zeros were
 * dropped as empty, and the two brackets the merchant meant were gone.
 * Nothing said so. The customer was simply never offered $5,000.
 *
 * The rules, in order:
 *
 * - Items are separated by whitespace or semicolons, and by commas.
 * - A comma (or the shop's own thousands separator) between groups of
 *   exactly three digits, as in `1,000` or `12,500,000`, is a thousands
 *   mark — when the merchant spaced their list out, or typed one number
 *   on its own. Unspaced, `20,50,100` is a list, because nobody groups
 *   thousands as 20 and 50.
 * - The shop's decimal separator is honoured, so `49,90` in a shop that
 *   writes decimals with a comma is one amount.
 * - Currency symbols and other text are ignored.
 *
 * Still ambiguous, and saved as one number: `50,100` typed with no space
 * at all. The field shows back what was saved, so the merchant sees it.
 *
 * @param string $raw What was typed.
 * @return float[] Amounts, in the order typed.
 */
function aisle_parse_bracket_list( $raw ) {

	$raw = (string) $raw;

	$thousands = function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',';
	$decimal   = function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.';

	if ( '' === $thousands || $thousands === $decimal || ctype_space( $thousands ) ) {
		$thousands = ',';
	}

	if ( '' === $decimal ) {
		$decimal = '.';
	}

	/* Currency symbols, letters — anything that is not part of a number
		or a separator. */
	$raw = preg_replace( '/[^0-9\s;,.' . preg_quote( $thousands . $decimal, '/' ) . ']+/u', ' ', $raw );

	$tokens = preg_split( '/[\s;]+/', trim( $raw ), -1, PREG_SPLIT_NO_EMPTY );
	$spaced = count( $tokens ) > 1;

	$grouped = '/^\d{1,3}(?:' . preg_quote( $thousands, '/' ) . '\d{3})+(?:' . preg_quote( $decimal, '/' ) . '\d+)?$/';
	$out     = array();

	foreach ( $tokens as $token ) {

		$token = trim( $token, ',;' );

		if ( '' === $token ) {
			continue;
		}

		if ( ( $spaced || 1 === count( $tokens ) ) && preg_match( $grouped, $token ) ) {
			$token = str_replace( $thousands, '', $token );
			$out[] = (float) str_replace( $decimal, '.', $token );
			continue;
		}

		/* An unspaced list, or a plain number. A comma here separates
			items — unless the shop writes its decimals with one. */
		$pieces = ( ',' === $decimal ) ? array( $token ) : explode( ',', $token );

		foreach ( $pieces as $piece ) {

			$piece = str_replace( $decimal, '.', $piece );

			if ( preg_match( '/\d+(?:\.\d+)?/', $piece, $m ) ) {
				$out[] = (float) $m[0];
			}
		}
	}

	return $out;
}

/**
 * Save the merchant's brackets.
 *
 * @param array $amounts Bracket amounts. Empty reverts to derived.
 * @return void
 */
function aisle_save_budget_brackets( $amounts ) {

	$amounts = aisle_clean_brackets( $amounts );

	/* Nothing to store is not an empty list — it is "go back to the
		catalogue's own percentiles", which is the default and is
		expressed by the row not existing. */
	if ( ! $amounts ) {
		delete_option( 'aisle_budget_brackets' );
		return;
	}

	update_option(
		'aisle_budget_brackets',
		array( 'amounts' => $amounts ),
		false
	);
}

/**
 * Budget brackets derived from what the store actually charges.
 *
 * The default, and what `aisle_budget_options()` falls back to whenever
 * the merchant has not set their own.
 *
 * @return array Amounts, ascending.
 */
function aisle_derived_budget_brackets() {

	$profile = function_exists( 'aisle_catalog_profile' ) ? aisle_catalog_profile() : array();
	$prices  = isset( $profile['prices'] ) ? $profile['prices'] : array();

	$points = array();

	foreach ( array( 'p25', 'p50', 'p75' ) as $key ) {
		if ( ! empty( $prices[ $key ] ) ) {
			$points[] = aisle_round_bracket( (float) $prices[ $key ] );
		}
	}

	$points = aisle_clean_brackets( $points );

	/* An empty or unpriced catalogue has no percentiles to divide. The
		old fixed brackets are a reasonable last resort, and this is the
		only place they still appear. */
	return $points ? $points : array( 20, 50, 100 );
}

/**
 * Budget brackets, as the customer is offered them.
 *
 * The brackets were `$20 / $50 / $100`, hardcoded, with the dollar sign
 * baked into a translatable string — so a euro store showed "Under $20"
 * while charging in euros, and a translator could not correct it
 * because the symbol was inside the phrase.
 *
 * Worse, the amounts were wrong everywhere but one shop. On a furniture
 * store every product is over $100 and all three brackets return
 * nothing; on a sweet shop they are all above the most expensive item
 * and the question is meaningless. S-13 computes the store's own price
 * percentiles, so the derived brackets are the numbers that actually
 * divide this catalogue into quarters.
 *
 * ## Why the merchant can now override them
 *
 * Percentiles describe the catalogue, not the shop's intent. A store
 * whose range is mostly cheap accessories and a few expensive machines
 * gets three brackets clustered at the bottom, and the merchant knows
 * the number that matters is the one none of them is near. Juan asked
 * for the list to be editable; the derived set stays the default, so a
 * store that never opens Settings is still asked a sensible question.
 *
 * **The label is still generated.** The merchant supplies amounts and
 * not phrases, because the currency symbol belongs to WooCommerce and
 * the wording belongs to the translator — the two mistakes this
 * function exists to have stopped making.
 *
 * ## "No limit" is gone
 *
 * It was offered alongside the brackets and stored as `0`. Juan asked
 * for it removed from the early versions — a shopper who declines to
 * name a budget gets a list built to no target at all, which is the
 * one case the whole budget-fill effort cannot improve. Every customer
 * now picks an amount.
 *
 * ## Scaled to the basket being asked about (S1, 1.0.15)
 *
 * The derived amounts are prices of single products, and until 1.0.15
 * they were offered unchanged whatever the shopper had asked for — so
 * after choosing three categories the largest choice was "Under $150",
 * the price of one middling product, for a list of three or more.
 * Given the conversation so far, the derived amounts now grow with the
 * number of categories and the size of the group. A merchant's own
 * amounts are never scaled: they are what the merchant decided to ask.
 *
 * @param array|null $slots The conversation so far, or null for the
 *                          amounts as they stand (Settings, the gates).
 * @return array Value => label.
 */
function aisle_budget_options( $slots = null ) {

	$stored = aisle_stored_budget_brackets();

	$points = ( null === $stored ) ? aisle_derived_budget_brackets() : $stored['amounts'];

	/*
	 * Never an empty question.
	 *
	 * "No limit" used to be the answer that was always available, and
	 * it was what stopped a merchant with no brackets stranding the
	 * customer at a step with nothing to press. With it gone that job
	 * falls here: an empty list falls back to the catalogue's own
	 * percentiles, and `aisle_derived_budget_brackets()` returns
	 * 20/50/100 even for a store with no prices at all.
	 *
	 * This matters more than it looks. Free-text description is off
	 * (`aisle_describe_on()`), so a customer facing a budget question
	 * with no buttons has no text box to fall back on either — the
	 * conversation would simply stop.
	 */
	if ( ! $points ) {
		$points = aisle_derived_budget_brackets();
	}

	if ( null === $stored && is_array( $slots ) ) {
		$points = aisle_scale_brackets( $points, $slots );
	}

	$out = array();

	foreach ( $points as $amount ) {
		/* translators: %s is a formatted money amount, e.g. $20 */
		$out[ (string) $amount ] = sprintf( __( 'Under %s', 'webtech-solutions-guided-shopping-assistant' ), aisle_money_whole( $amount ) );
	}

	return $out;
}

/**
 * How much bigger than one product this basket is (S1, 1.0.15).
 *
 * One per category chosen, and more for a group — the same two things
 * that decide how long the list is in `aisle_produce_results()`.
 *
 * @param array $slots The conversation so far.
 * @return float At least 1.
 */
function aisle_bracket_scale( $slots ) {

	$needs  = ( ! empty( $slots['needs'] ) && is_array( $slots['needs'] ) ) ? count( $slots['needs'] ) : 1;
	$people = isset( $slots['people'] ) ? (int) $slots['people'] : 1;
	$group  = $people >= 6 ? 2.0 : ( $people >= 2 ? 1.5 : 1.0 );

	return max( 1.0, min( 8, $needs ) * $group );
}

/**
 * The derived amounts, grown to the basket and rounded again.
 *
 * @param int[] $points Amounts, ascending.
 * @param array $slots  The conversation so far.
 * @return int[]
 */
function aisle_scale_brackets( $points, $slots ) {

	$scale = aisle_bracket_scale( $slots );

	if ( $scale <= 1.0 ) {
		return $points;
	}

	$out = array();

	foreach ( $points as $amount ) {
		$out[] = aisle_round_bracket( (float) $amount * $scale );
	}

	$out = aisle_clean_brackets( $out );

	return $out ? $out : $points;
}

/**
 * A money amount without the cents when it has none (S1, 1.0.15).
 *
 * "Under $150.00" is a computer talking, and the brackets are round
 * numbers by construction. An amount that does have cents keeps them.
 *
 * @param float $amount Amount.
 * @return string
 */
function aisle_money_whole( $amount ) {

	if ( abs( (float) $amount - round( (float) $amount ) ) > 0.004 ) {
		return aisle_money( $amount );
	}

	return html_entity_decode(
		wp_strip_all_tags( wc_price( $amount, array( 'decimals' => 0 ) ) ),
		ENT_QUOTES,
		'UTF-8'
	);
}

/**
 * Round a percentile to a number a person would say out loud.
 *
 * "Under $37.44" is a computer talking. The rounding gets coarser as
 * the amount grows, the way prices are actually discussed.
 *
 * @param float $amount Raw percentile.
 * @return int
 */
function aisle_round_bracket( $amount ) {

	if ( $amount <= 0 ) {
		return 0;
	}

	if ( $amount < 20 ) {
		return max( 5, (int) ( ceil( $amount / 5 ) * 5 ) );
	}

	if ( $amount < 100 ) {
		return (int) ( ceil( $amount / 10 ) * 10 );
	}

	if ( $amount < 500 ) {
		return (int) ( ceil( $amount / 25 ) * 25 );
	}

	return (int) ( ceil( $amount / 100 ) * 100 );
}
