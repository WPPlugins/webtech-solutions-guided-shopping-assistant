<?php
/**
 * Aisle — the conversation.
 *
 * A state machine. Questions come first and the database is not
 * touched until the assistant knows the category, the group size
 * and the budget — so one narrow query replaces a wide one that
 * would have to be filtered afterwards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/* ============================================================
	THE OPENING CHOICES
	Grouped by how a customer thinks, not by the category tree.

	Tobacco is deliberately not an opening button. It is still
	reachable by typing or by browsing the shop. See the setup
	notes for why, and for how to add it if the client confirms.
	============================================================ */

/*
 * aisle_need_options() moved to includes/questions.php in S-14.
 *
 * It used to return seven entries hardcoded to one Panama catalogue —
 * "Gifts from Panama", vitamins-multivitamins, panama-originals. On any
 * other store every one of them matched nothing, so the assistant asked
 * a confident opening question and then found no products whichever
 * answer the customer gave.
 *
 * It is now derived from the store's own categories, and a merchant can
 * edit it in the setup wizard without editing code.
 */

/**
 * What to suggest alongside what they have chosen.
 *
 * ## This was keyed by Crew Store's category slugs, and so was dead
 *
 * Every rule used to be keyed by a slug — `drinks`, `snacks`, `tech`,
 * `panama` — and to name its suggestions by slug too:
 * `drink-mixers-sodas`, `sun-care`, `vitamins-multivitamins`,
 * `caps-headwear`. All of them are Crew Store's.
 *
 * `aisle_find_upsell()` looked the chosen need up with
 * `isset( $rules[ $need ] )`, and `$need` is a slug generated from the
 * merchant's own catalogue (S-14). On any store that is not Crew Store
 * that lookup missed every time, so **the basket upsell — a
 * Marketplace feature — never fired at all.** Not degraded: absent.
 *
 * Found by the mechanical slug check written for the Crew Store gate,
 * which is the entire argument for having written it. Two earlier
 * passes over this file, including a full-code audit, read straight
 * past it.
 *
 * Both halves are hints now, matched against whatever the store calls
 * its categories. A rule that resolves to nothing simply does not fire.
 *
 * @return array List of rules: need hints, suggestion hints, min_left.
 */
function aisle_upsell_rules() {

	return array(
		array(
			'need'     => array( 'drink', 'beverage', 'alcohol', 'liquor', 'spirit', 'beer', 'wine' ),
			'suggest'  => array( 'mixer', 'soda', 'snack', 'ice', 'juice' ),
			'min_left' => 4,
		),
		array(
			'need'     => array( 'snack', 'confectionery', 'sweet', 'crisp', 'biscuit' ),
			'suggest'  => array( 'drink', 'soda', 'juice', 'coffee', 'tea', 'water' ),
			'min_left' => 3,
		),
		array(
			'need'     => array( 'tech', 'electronic', 'phone', 'computer', 'audio' ),
			'suggest'  => array( 'charger', 'charging', 'cable', 'battery', 'storage', 'memory', 'case' ),
			'min_left' => 10,
		),
		array(
			'need'     => array( 'personal', 'hygiene', 'toiletry', 'bath', 'grooming' ),
			'suggest'  => array( 'sun', 'sunscreen', 'tissue', 'wipe', 'deodorant', 'razor' ),
			'min_left' => 5,
		),
		array(
			'need'     => array( 'health', 'supplement', 'vitamin', 'nutrition', 'protein' ),
			'suggest'  => array( 'bar', 'vitamin', 'multivitamin', 'shaker', 'supplement' ),
			'min_left' => 5,
		),
		array(
			'need'     => array( 'clothing', 'apparel', 'wear', 'outerwear', 'footwear' ),
			'suggest'  => array( 'sock', 'cap', 'headwear', 'hat', 'belt', 'accessory' ),
			'min_left' => 8,
		),
	);
}

/**
 * The first upsell rule whose need hints match the chosen category.
 *
 * @param string $need Category slug the customer chose.
 * @return array|null
 */
function aisle_upsell_rule_for( $need ) {

	$need = strtolower( remove_accents( (string) $need ) );

	if ( '' === $need ) {
		return null;
	}

	$words = preg_split( '/[^a-z0-9]+/', $need, -1, PREG_SPLIT_NO_EMPTY );

	foreach ( aisle_upsell_rules() as $rule ) {
		foreach ( (array) $words as $word ) {
			foreach ( $rule['need'] as $hint ) {
				if ( aisle_hint_matches( $word, $hint ) ) {
					return $rule;
				}
			}
		}
	}

	return null;
}

/*
 * aisle_budget_options() moved to includes/sequence.php in S-17.
 *
 * The brackets were a fixed $20/$50/$100 with the currency symbol baked
 * into a translatable string. They are now derived from the store's own
 * price percentiles, so they divide the actual catalogue instead of one
 * shop's.
 */

/**
 * Whether the assistant accepts a free-text description of a need.
 *
 * ## Switched OFF, deliberately, and the code left standing
 *
 * "Describe what I need" takes a sentence, splits it into needs and
 * searches each one. On Crew Store, *"I need something to protect from
 * the sun and beers"* returned the sunscreen and the beer correctly —
 * and **four tubes of Sensodyne, two antiperspirants and a toothbrush
 * case**, because `protect` is a word that appears in "Repair &
 * Protect", "Complete Protection" and half a personal-care aisle.
 *
 * That is not a bug in one function. Free text asks the index to tell
 * a *purpose* ("protect me from the sun") from a *product attribute*
 * ("protects your enamel"), and BM25 over product titles cannot do it.
 * Fixing it properly is real work — the needs map, the query expansion
 * and probably a notion of intent — and it is not what stands between
 * this plugin and the directory.
 *
 * Juan's call, and the right one: *"for the moment just deactivate the
 * 'Describe what I need' feature … if we omit it we can upload it right
 * away, at least the free version."*
 *
 * So **nothing is deleted.** `aisle_handle_describe()`,
 * `aisle_split_needs()` and the ambiguity flow are all still here and
 * still tested; this closes the doors into them. One filter re-opens
 * every one at once:
 *
 *     add_filter( 'aisle_describe_enabled', '__return_true' );
 *
 * which is exactly what `tests/mu-plugins/` does, so the browser suite
 * keeps exercising the path while the shipped default stays off.
 *
 * @return bool
 */
function aisle_describe_on() {

	if ( defined( 'AISLE_DESCRIBE' ) ) {
		return (bool) AISLE_DESCRIBE;
	}

	/**
	 * Filters whether free-text description search is offered.
	 *
	 * @param bool $enabled Default false while the search quality is
	 *                      being worked on.
	 */
	return (bool) apply_filters( 'aisle_describe_enabled', false );
}

/**
 * Group-size chips.
 *
 * S-17 turns this question off by default — buying for a group is a
 * crew-supply concept, not a general retail one.
 */
function aisle_people_options() {

	/* How many people each answer stands for is the merchant's since
		1.0.15 (M8) — "6 or more" was always taken as eight, which is
		right for a crew of eight and wrong for a crew of twenty. */
	$behaviour = aisle_behaviour();
	$small     = (string) (int) $behaviour['group_small'];
	$large     = (string) (int) $behaviour['group_large'];

	return array(
		'1'    => __( 'Just me', 'webtech-solutions-guided-shopping-assistant' ),
		$small => __( '2 to 5 of us', 'webtech-solutions-guided-shopping-assistant' ),
		$large => __( '6 or more', 'webtech-solutions-guided-shopping-assistant' ),
	);
}


/* ============================================================
	STATE HELPERS
	============================================================ */

function aisle_set_state( $conversation, $state, $slots = null ) {

	$fields = array( 'state' => $state );

	if ( null !== $slots ) {
		$fields['slots'] = wp_json_encode( $slots );
	}

	aisle_save_conversation( $conversation['id'], $fields );
}

/**
 * Move the conversation to whatever it asks next, or to results.
 *
 * Every handler used to name its own successor state, which is why the
 * order could not be changed without editing all of them (S-17). They
 * all call this instead.
 *
 * @param array  $conversation Conversation row.
 * @param array  $slots        Slots so far.
 * @param string $after        Step just answered, or '' at the start.
 * @return array A turn.
 */
function aisle_advance( $conversation, $slots, $after = '' ) {

	$step = aisle_next_step( $after, $slots );

	if ( null === $step ) {
		aisle_set_state( $conversation, 'results', $slots );
		return aisle_produce_results( $conversation, $slots );
	}

	aisle_set_state( $conversation, $step['state'], $slots );

	return aisle_turn( $conversation, $step['question'], $step['state'] );
}

function aisle_replies_for_state( $conversation ) {

	$state = isset( $conversation['state'] ) ? $conversation['state'] : 'start';

	switch ( $state ) {

		case 'start':
		case 'ask_need':
			$out = array();
			foreach ( aisle_need_options() as $key => $option ) {
				$out[] = array(
					'value' => 'need:' . $key,
					'label' => $option['label'],
				);
			}
			if ( aisle_describe_on() ) {
				$out[] = array(
					'value' => 'describe',
					'label' => __( 'Describe what I need', 'webtech-solutions-guided-shopping-assistant' ),
				);
			}
			return $out;

		case 'ask_gender':
			return array(
				array(
					'value' => 'gender:men',
					'label' => __( 'For men', 'webtech-solutions-guided-shopping-assistant' ),
				),
				array(
					'value' => 'gender:women',
					'label' => __( 'For women', 'webtech-solutions-guided-shopping-assistant' ),
				),
				array(
					'value' => 'gender:any',
					'label' => __( "Doesn't matter", 'webtech-solutions-guided-shopping-assistant' ),
				),
			);

		case 'ask_ambiguous':
			$word   = '';
			$slots  = aisle_read_slots( $conversation );
			$word   = isset( $slots['ambig'] ) ? $slots['ambig'] : '';
			$config = aisle_ambiguous_terms();
			$out    = array();
			if ( isset( $config[ $word ] ) ) {
				foreach ( $config[ $word ]['choices'] as $i => $choice ) {
					$out[] = array(
						'value' => 'ambig:' . $i,
						'label' => $choice['label'],
					);
				}
			}
			return $out;

		case 'ask_people':
			$out = array();
			foreach ( aisle_people_options() as $value => $label ) {
				$out[] = array(
					'value' => 'people:' . $value,
					'label' => $label,
				);
			}
			return $out;

		case 'ask_budget':
			$out = array();
			foreach ( aisle_budget_options( aisle_read_slots( $conversation ) ) as $value => $label ) {
				$out[] = array(
					'value' => 'budget:' . $value,
					'label' => $label,
				);
			}
			return $out;

		case 'results':
			$out = array(
				array(
					'value' => 'more',
					'label' => __( 'Add something else', 'webtech-solutions-guided-shopping-assistant' ),
				),
				array(
					'value' => 'rebudget',
					'label' => __( 'Change budget', 'webtech-solutions-guided-shopping-assistant' ),
				),
			);
			$out[] = array(
				'value' => 'restart',
				'label' => __( 'Start over', 'webtech-solutions-guided-shopping-assistant' ),
			);
			return $out;


		case 'done':
			return array(
				array(
					'value' => 'restart',
					'label' => __( 'Start a new list', 'webtech-solutions-guided-shopping-assistant' ),
				),
			);
	}

	return array();
}

function aisle_mode_for_state( $conversation ) {

	$state = isset( $conversation['state'] ) ? $conversation['state'] : 'start';

	/* Free typing is only useful in these states; elsewhere the
		buttons are the whole interface. */
	$typing = array();


	/* The two states that take a free-text *search* rather than a form
		answer. With description off the field is hidden in both, because
		a text box that silently ignores what is typed into it is worse
		than no text box. */
	if ( aisle_describe_on() ) {
		$typing[] = 'describe';
		$typing[] = 'results';
	}

	/* A budget the buttons do not offer can be typed (S1, 1.0.15). The
		answer has been read in the shop's own number format since
		1.0.12; until now nothing on screen let a shopper type one. */
	$typing[] = 'ask_budget';

	$opening = in_array( $state, array( 'start', 'ask_need' ), true );

	/*
	 * Whether the opening choices are too many to lay out flat (#7).
	 *
	 * Decided here rather than in the panel because the threshold is
	 * about how many categories the *merchant* chose, and that is a
	 * fact the server has. Juan asked for the switch at more than five.
	 *
	 * It used to mean "render a dropdown". It now means "give the
	 * categories their own bounded, scrolling box" — a dropdown cannot
	 * express `multi` below, and a `<select>` is the wrong control for
	 * a question whose answer is a set. The threshold and the reason
	 * for it are unchanged: a dozen categories must not fill the panel
	 * and push the conversation off screen.
	 */
	$picker = $opening && count( aisle_need_options() ) > 5;

	return array(
		'state'   => $state,
		'typing'  => in_array( $state, $typing, true ),
		'hint'    => aisle_hint_for_state( $state ),
		'picker'  => $picker,

		/*
		 * The opening question takes more than one category.
		 *
		 * "I need the user to be able to select multiple categories in
		 * chat instead of only 1." A shopper provisioning a trip wants
		 * food *and* sun cream *and* a torch, and asking them to run
		 * the conversation three times is the assistant failing at the
		 * one thing it is for.
		 */
		'multi'   => $opening,

		/* The field takes a number here, so a phone shows its number pad. */
		'numeric' => 'ask_budget' === $state,
	);
}

function aisle_hint_for_state( $state ) {

	switch ( $state ) {
		case 'describe':
			return __( 'Tell me what you need…', 'webtech-solutions-guided-shopping-assistant' );
		case 'custom_details':
			return __( 'What do you need, and how many?', 'webtech-solutions-guided-shopping-assistant' );
		case 'custom_budget':
			return __( 'A budget, if you have one…', 'webtech-solutions-guided-shopping-assistant' );
		case 'custom_contact':
			return __( 'Phone number or email…', 'webtech-solutions-guided-shopping-assistant' );
		case 'results':
			return __( 'Ask for something else…', 'webtech-solutions-guided-shopping-assistant' );
		case 'ask_budget':
			return __( 'Or type your own amount…', 'webtech-solutions-guided-shopping-assistant' );
	}

	return __( 'Type a message…', 'webtech-solutions-guided-shopping-assistant' );
}


/* ============================================================
	OPENING TURN
	============================================================ */

/**
 * What the assistant opens with.
 *
 * Pulled out of `aisle_start_conversation()` so both branches can be
 * read without a conversation, a session and an index (S-32).
 *
 * The not-ready greeting used to offer a custom order in every build.
 * In the free build that path does not exist, so it was promising a
 * shopper something no button could deliver — the worst kind of gating,
 * where the copy and the interface disagree. Testing that meant being
 * able to ask for the not-ready copy without emptying a 19,135-row
 * table and putting it back, which is how a gate leaves a store broken.
 *
 * @param bool $ready Whether the search index has been built.
 * @return string
 */
function aisle_opening_reply( $ready ) {

	if ( $ready ) {

		/* The merchant's own words, when they have written some (M8,
			1.0.15). Not translated — they are already in the language
			the merchant chose to greet their customers in. */
		$own = aisle_behaviour()['opening'];

		return '' !== $own ? $own : aisle_opening_default();
	}


	return __( 'Hello. The assistant is still being set up and cannot search the shop yet. Please check back shortly.', 'webtech-solutions-guided-shopping-assistant' );
}

/**
 * The greeting the assistant ships with, translated.
 *
 * Separate so Settings can show it as the placeholder for the
 * merchant's own (M8, 1.0.15).
 *
 * @return string
 */
function aisle_opening_default() {
	return __( "Hello. I can put a shopping list together for you and add it straight to your cart.\n\nWhat are you looking for?", 'webtech-solutions-guided-shopping-assistant' );
}

/**
 * What the assistant says when asked to search before the index exists.
 *
 * Separate from the greeting above because a customer can reach this
 * mid-conversation, and only offering to take a request in the build
 * that can take one (S-32).
 *
 * @return string
 */
function aisle_search_off_reply() {


	return __( "The product search isn't switched on yet, so I can't look anything up for you. Please check back shortly.", 'webtech-solutions-guided-shopping-assistant' );
}

function aisle_start_conversation( $conversation ) {

	aisle_set_state( $conversation, 'ask_need', array() );

	$reply = aisle_opening_reply( aisle_is_ready() );

	aisle_log_message( $conversation['id'], 'assistant', $reply );

	$fresh = aisle_conversation_by_id( $conversation['id'] );

	return array(
		'reply'   => $reply,
		'replies' => aisle_replies_for_state( $fresh ),
		'mode'    => aisle_mode_for_state( $fresh ),
		'meta'    => array(),
	);
}


/* ============================================================
	THE TURN
	============================================================ */

function aisle_handle_turn( $conversation, $text, $choice ) {

	$slots = aisle_read_slots( $conversation );
	$state = isset( $conversation['state'] ) ? $conversation['state'] : 'start';

	/* Choices that work from anywhere */

	if ( 'restart' === $choice ) {
		aisle_save_conversation( $conversation['id'], array( 'status' => 'closed' ) );
		$fresh = aisle_get_conversation();
		return aisle_start_conversation( $fresh );
	}

	/*
	 * Checked here as well as where the button is built (S-32). The
	 * REST endpoint takes a `choice` string from the client, and a
	 * hand-built request can name one the interface never offered —
	 * so the gate that matters is the one on the branch, not the one
	 * on the button. Falling through leaves the conversation in the
	 * state it was already in, which the state machine below handles
	 * as an unrecognised answer.
	 */

	if ( 'rebudget' === $choice ) {

		/* The next budget answer rebuilds the list rather than adding
			to it (D5, 1.0.15) — see aisle_handle_budget(). */
		$slots['rebudget'] = 1;

		aisle_set_state( $conversation, 'ask_budget', $slots );
		return aisle_turn( $conversation, __( 'What would you like to spend?', 'webtech-solutions-guided-shopping-assistant' ), 'ask_budget' );
	}

	if ( 'more' === $choice ) {
		/*
		 * "Add something else" is the same free-text search wearing a
		 * different label, so with description off it goes back to the
		 * categories instead of being removed. The customer keeps the
		 * ability to extend a list; they just extend it down the path
		 * that works.
		 */
		if ( ! aisle_describe_on() ) {
			$slots['query'] = '';
			unset( $slots['needs'] );
			aisle_set_state( $conversation, 'ask_need', $slots );
			return aisle_turn( $conversation, __( 'What else are you looking for?', 'webtech-solutions-guided-shopping-assistant' ), 'ask_need' );
		}

		aisle_set_state( $conversation, 'describe', $slots );
		return aisle_turn( $conversation, __( 'What else do you need?', 'webtech-solutions-guided-shopping-assistant' ), 'describe' );
	}

	if ( 'describe' === $choice && aisle_describe_on() ) {
		aisle_set_state( $conversation, 'describe', $slots );
		return aisle_turn( $conversation, __( 'Tell me what you need — a few words is plenty.', 'webtech-solutions-guided-shopping-assistant' ), 'describe' );
	}

	/*
	 * A conversation already sitting *in* the describe state, in a build
	 * where it is switched off.
	 *
	 * Gating the entrances is not enough — the state machine is driven
	 * by whatever is stored on the row, so a conversation left open
	 * before the switch flipped, or restored from a backup, would carry
	 * straight on describing. The same defect the audit found for the
	 * custom-order states, and the same fix.
	 */
	if ( ! aisle_describe_on() && 'describe' === $state ) {
		aisle_set_state( $conversation, 'ask_need', $slots );
		return aisle_turn( $conversation, __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ), 'ask_need' );
	}

	/* State-specific handling */

	/*
	 * A conversation already *inside* the custom-order flow, in a build
	 * that no longer has it (S-32).
	 *
	 * Gating the entry is not enough. The four `custom_*` states below
	 * are driven by whatever is stored on the row, so a conversation
	 * that reached `custom_details` while the store ran the Marketplace
	 * build — or that arrived with a database restore — would run the
	 * rest of the flow to completion here, write a row to
	 * `aisle_custom_orders` and email the merchant. Found by audit, not
	 * by a customer, which is the only reason it is cheap to fix.
	 */
	$aisle_custom_live = false;


	if ( ! $aisle_custom_live && 0 === strpos( $state, 'custom_' ) ) {
		aisle_set_state( $conversation, 'ask_need', $slots );
		return aisle_turn( $conversation, __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ), 'ask_need' );
	}

	switch ( $state ) {

		case 'start':
		case 'ask_need':
			return aisle_handle_need( $conversation, $slots, $text, $choice );

		case 'ask_gender':
			return aisle_handle_gender( $conversation, $slots, $choice );

		case 'describe':
			return aisle_handle_describe( $conversation, $slots, $text );

		case 'ask_ambiguous':
			return aisle_handle_ambiguous( $conversation, $slots, $choice );

		case 'ask_people':
			return aisle_handle_people( $conversation, $slots, $choice );

		case 'ask_budget':
			return aisle_handle_budget( $conversation, $slots, $text, $choice );

		case 'results':
			if ( ! aisle_describe_on() ) {
				return aisle_turn( $conversation, __( 'Choose "Add something else" and I will show you what I have.', 'webtech-solutions-guided-shopping-assistant' ), 'results' );
			}

			return aisle_handle_describe( $conversation, $slots, $text );

	}

	/* Anything unexpected goes back to the opening question */
	aisle_set_state( $conversation, 'ask_need', $slots );
	return aisle_turn( $conversation, __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ), 'ask_need' );
}

/**
 * Build a turn from a state, so replies and mode always agree
 * with what was actually saved.
 */
function aisle_turn( $conversation, $reply, $state, $extra = array() ) {

	$fresh = aisle_conversation_by_id( $conversation['id'] );

	if ( ! $fresh ) {
		$fresh = $conversation;
	}

	$fresh['state'] = $state;

	return array_merge(
		array(
			'reply'   => $reply,
			'replies' => aisle_replies_for_state( $fresh ),
			'mode'    => aisle_mode_for_state( $fresh ),
			'meta'    => array(),
		),
		$extra
	);
}


/* ============================================================
	QUESTION HANDLERS
	============================================================ */

function aisle_handle_need( $conversation, $slots, $text, $choice ) {

	$options = aisle_need_options();

	/*
	 * One category, or several.
	 *
	 * `need:<slug>` is the single answer and still arrives from a
	 * conversation that was open when the plugin updated, and from any
	 * caller that has one category in hand. `needs:<slug>,<slug>` is
	 * the set. Both land here so there is one place that decides what
	 * a chosen category does to the slots.
	 */
	$picked = array();

	if ( 0 === strpos( $choice, 'needs:' ) ) {
		$picked = explode( ',', substr( $choice, 6 ) );
	} elseif ( 0 === strpos( $choice, 'need:' ) ) {
		$picked = array( substr( $choice, 5 ) );
	}

	/* Checked against the offered set, never trusted. The choice
		arrives over REST, and a slug that is not on the question set is
		a category the merchant did not choose to expose. */
	$keys = array();

	foreach ( $picked as $key ) {

		$key = sanitize_key( $key );

		if ( isset( $options[ $key ] ) && ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
		}
	}

	if ( $keys ) {

		/* `need` stays the *first* choice, singular, because it is what
			the upsell rules read (`aisle_upsell_rule_for()`) and a rule
			is written about one thing. Suggesting a phone charger
			because camping was third in a list of five is worse than
			not suggesting anything. */
		$slots['need']  = $keys[0];
		$slots['query'] = '';

		$cats = array();

		foreach ( $keys as $key ) {
			$cats = array_merge( $cats, (array) $options[ $key ]['cats'] );
		}

		$slots['cats'] = array_values( array_unique( $cats ) );

		/*
		 * One need per category, not one need holding every category.
		 *
		 * This is the same trap `aisle_split_needs()` was written for
		 * and it is worth restating, because the wrong version looks
		 * obviously correct: category filters are OR'd but the scoring
		 * is not, so a single need carrying five categories hands every
		 * slot in the list to whichever category happened to score
		 * highest. A customer who picked Food, Tools and Sun Care would
		 * get eight tins of food and be told that was their list.
		 *
		 * `aisle_produce_results()` already searches each need on its
		 * own and interleaves the results, so a set of categories only
		 * has to be expressed as a set of needs to get a fair share
		 * each. Left unset for a single category, so the one-category
		 * path behaves exactly as it did.
		 */
		if ( count( $keys ) > 1 ) {

			$needs = array();

			foreach ( $keys as $key ) {
				$needs[] = array(
					'query' => '',
					'cats'  => (array) $options[ $key ]['cats'],
				);
			}

			$slots['needs'] = $needs;

		} else {
			unset( $slots['needs'] );
		}

		/*
		 * Disambiguation is a question about **one** word, so it is
		 * only asked when one category was chosen. Asking "did you mean
		 * drinks or drinking glasses?" in the middle of a five-category
		 * answer interrupts a customer who has already said what they
		 * want, and the set they picked settles it anyway.
		 */
		if ( 1 === count( $keys ) && ! empty( $options[ $keys[0] ]['ask'] ) ) {

			$config = aisle_ambiguous_terms();
			$word   = $options[ $keys[0] ]['ask'];

			if ( isset( $config[ $word ] ) ) {
				$slots['ambig'] = $word;
				aisle_set_state( $conversation, 'ask_ambiguous', $slots );
				return aisle_turn( $conversation, $config[ $word ]['question'], 'ask_ambiguous' );
			}
		}

		/* The need option's own 'gender' flag no longer forces the
			question. Whether to ask it is a store-level decision now,
			because it is a facet some catalogues have and most do
			not (S-17). */
		return aisle_advance( $conversation, $slots );
	}

	/* They typed instead of tapping — treat it as a description, where
		descriptions are accepted. The field is hidden in this state
		either way, so this only catches a hand-built request. */
	if ( '' !== trim( $text ) && aisle_describe_on() ) {
		return aisle_handle_describe( $conversation, $slots, $text );
	}

	aisle_set_state( $conversation, 'ask_need', $slots );
	return aisle_turn( $conversation, __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ), 'ask_need' );
}

function aisle_handle_gender( $conversation, $slots, $choice ) {

	$gender = '';

	if ( 0 === strpos( $choice, 'gender:' ) ) {
		$value  = substr( $choice, 7 );
		$gender = in_array( $value, array( 'men', 'women' ), true ) ? $value : '';
	}

	$slots['gender'] = $gender;

	return aisle_advance( $conversation, $slots, 'gender' );
}

function aisle_handle_describe( $conversation, $slots, $text ) {

	$text = trim( wp_strip_all_tags( $text ) );

	if ( '' === $text ) {
		aisle_set_state( $conversation, 'describe', $slots );
		return aisle_turn( $conversation, __( 'Tell me what you need and I will look.', 'webtech-solutions-guided-shopping-assistant' ), 'describe' );
	}

	/* Ask before searching when a word could mean two things */
	$ambiguous = aisle_find_ambiguity( $text );

	if ( '' !== $ambiguous ) {

		$config         = aisle_ambiguous_terms();
		$slots['ambig'] = $ambiguous;
		$slots['query'] = $text;

		aisle_set_state( $conversation, 'ask_ambiguous', $slots );

		return aisle_turn( $conversation, $config[ $ambiguous ]['question'], 'ask_ambiguous' );
	}

	$slots['query'] = $text;

	/*
	 * A new description starts with a clean filter.
	 *
	 * This used to be `if ( ! isset( $slots['cats'] ) )`, which reads
	 * as a sensible default and is the second half of the worst search
	 * bug this plugin has had. `cats` was already set — by an
	 * ambiguity answer several turns earlier — so it was never
	 * re-initialised, and "Add something else" carried the old filter
	 * into every later search for the life of the conversation. A
	 * customer who answered "alcoholic" once was answered "Nothing came
	 * up" for everything they asked for afterwards, including things
	 * the store plainly stocked.
	 *
	 * The filter belongs to the description that created it. A new
	 * description is a new question.
	 */
	$slots['cats'] = array();
	unset( $slots['needs'] );

	/* Whatever the sequence still wants to know, or straight to
		results when it wants nothing (S-17). */
	return aisle_advance( $conversation, $slots );
}

function aisle_handle_ambiguous( $conversation, $slots, $choice ) {

	$word   = isset( $slots['ambig'] ) ? $slots['ambig'] : '';
	$config = aisle_ambiguous_terms();

	if ( '' === $word || ! isset( $config[ $word ] ) ) {
		unset( $slots['ambig'] );
		aisle_set_state( $conversation, 'describe', $slots );
		return aisle_turn( $conversation, __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ), 'describe' );
	}

	$index = 0;

	if ( 0 === strpos( $choice, 'ambig:' ) ) {
		$index = (int) substr( $choice, 6 );
	}

	$choices = $config[ $word ]['choices'];
	$picked  = isset( $choices[ $index ] ) ? $choices[ $index ] : $choices[0];

	$query = isset( $slots['query'] ) ? (string) $slots['query'] : '';

	if ( '' === trim( $query ) ) {

		/* The question came from a category button, so there is
			nothing to rewrite and only one need in play — the chosen
			categories are the whole answer, and applying them to the
			whole conversation is correct here. */
		$slots['cats'] = aisle_choice_cats( $picked );

	} else {
		/*
		 * Typed. The ambiguous word came from one fragment of what may
		 * be several requests, so the answer binds to that fragment and
		 * nothing else inherits it.
		 *
		 * `$slots['needs']` is what the search will actually run.
		 * `$slots['query']` stays in step with it for the transcript
		 * and for anything that reads the conversation back, but it is
		 * no longer what decides the category filter.
		 */
		$slots['needs'] = aisle_needs_with_choice(
			$query,
			$word,
			$picked,
			isset( $slots['cats'] ) ? (array) $slots['cats'] : array()
		);

		$slots['query'] = str_ireplace( $word, $picked['terms'], $query );
	}

	unset( $slots['ambig'] );

	$next = aisle_next_step( '', $slots );

	if ( null !== $next ) {
		return aisle_advance( $conversation, $slots );
	}

	aisle_set_state( $conversation, 'results', $slots );

	$conversation = aisle_conversation_by_id( $conversation['id'] );

	return aisle_produce_results( $conversation, $slots );
}

function aisle_handle_people( $conversation, $slots, $choice ) {

	$people = 1;

	if ( 0 === strpos( $choice, 'people:' ) ) {
		$people = max( 1, min( 50, (int) substr( $choice, 7 ) ) );
	}

	$slots['people'] = $people;

	return aisle_advance( $conversation, $slots, 'people' );
}

function aisle_handle_budget( $conversation, $slots, $text, $choice ) {

	$budget = null;

	if ( 0 === strpos( $choice, 'budget:' ) ) {
		$value  = (float) substr( $choice, 7 );
		$budget = $value > 0 ? $value : null;
	} elseif ( '' !== trim( $text ) ) {

		/*
		 * Read in the shop's own number format.
		 *
		 * This stripped every comma and read the rest, which is right for
		 * "5,000" and wrong by a factor of a hundred for a shop that
		 * writes "49,90" — WooCommerce lets the merchant set the decimal
		 * separator, and much of the world uses the comma. The panel
		 * offers budget buttons and no text box, so only a hand-built
		 * request reaches this today; it is fixed because a typed budget
		 * is one setting away (`aisle_describe_on()`), and the arithmetic
		 * it feeds is exactly the arithmetic this release is about.
		 */
		$plain     = (string) $text;
		$thousands = (string) wc_get_price_thousand_separator();
		$decimal   = (string) wc_get_price_decimal_separator();

		if ( '' !== $thousands && $thousands !== $decimal ) {
			$plain = str_replace( $thousands, '', $plain );
		}

		if ( '' !== $decimal && '.' !== $decimal ) {
			$plain = str_replace( $decimal, '.', $plain );
		}

		if ( preg_match( '/(\d+(?:\.\d+)?)/', $plain, $m ) ) {
			$budget = (float) $m[1];
		}

		/*
		 * Typed, and not an amount (S1, 1.0.15).
		 *
		 * Now that the field is on screen this is a real path: "about
		 * two hundred" or "cheap" used to fall through to a list built to
		 * no budget at all. Asked again instead, with the buttons still
		 * there.
		 */
		if ( null === $budget || $budget <= 0 ) {
			return aisle_turn(
				$conversation,
				sprintf(
					/* translators: %s is an example amount, e.g. $250 */
					__( 'I need that as a number — %s, for example. Or choose one of the amounts below.', 'webtech-solutions-guided-shopping-assistant' ),
					aisle_money_whole( 250 )
				),
				'ask_budget'
			);
		}
	}

	$slots['budget'] = $budget;

	/*
	 * "Change budget" rebuilds the list (D5, 1.0.15).
	 *
	 * The new amount used to be added to the list as it stood. Lowering
	 * a $4,490 list to "Under $100" answered that the list already used
	 * the whole budget, and raising it only piled more products on top.
	 * Now everything not yet in the cart is set aside and the list is
	 * built again for the new amount, from every search this
	 * conversation has made. What is already in the cart stays: it is
	 * the shopper's, and the budget counts it.
	 */
	if ( ! empty( $slots['rebudget'] ) ) {

		unset( $slots['rebudget'] );

		$kept = array();

		foreach ( aisle_read_list( $conversation ) as $entry ) {

			$added = isset( $entry['added'] ) ? (int) $entry['added'] : 0;

			if ( $added > 0 ) {
				$entry['qty'] = min( (int) $entry['qty'], $added );
				$kept[]       = $entry;
			}
		}

		aisle_write_list( $conversation['id'], $kept );

		if ( ! empty( $slots['history'] ) && is_array( $slots['history'] ) ) {
			$slots['needs'] = array_values( $slots['history'] );
			$slots['query'] = '';
		}

		$slots['rebuilt'] = 1;
	}

	aisle_save_conversation( $conversation['id'], array( 'budget' => $budget ) );
	aisle_set_state( $conversation, 'results', $slots );

	$conversation = aisle_conversation_by_id( $conversation['id'] );

	return aisle_produce_results( $conversation, $slots );
}


/* ============================================================
	AMBIGUOUS WORDS

	Some words mean two different things in this catalogue.
	"Alcohol" is either a drink or the antiseptic in Personal
	Care; guessing wrong wastes a turn and looks careless, so ask.
	============================================================ */

function aisle_ambiguous_terms() {

	/* One list, used by both "drink" and "drinks". They were two
		copies of the same array, which is two places for the next
		person to update and one of them to forget. */
	$drink_choices = array(
		array(
			'label' => __( 'Alcoholic', 'webtech-solutions-guided-shopping-assistant' ),
			'hints' => array( 'alcohol', 'liquor', 'spirit', 'beer', 'wine', 'whisky' ),
			'terms' => 'rum whisky vodka beer wine seco',
		),
		array(
			'label' => __( 'Soft drinks', 'webtech-solutions-guided-shopping-assistant' ),
			'hints' => array( 'soda', 'juice', 'mixer', 'soft', 'beverage', 'refreshment' ),
			'terms' => 'soda water juice tonic mixer',
		),
		array(
			'label' => __( 'Coffee & tea', 'webtech-solutions-guided-shopping-assistant' ),
			'hints' => array( 'coffee', 'tea', 'cafe', 'espresso' ),
			'terms' => 'coffee tea cafe',
		),
	);

	return array(

		'alcohol' => array(
			'question' => __( 'Which kind of alcohol do you mean?', 'webtech-solutions-guided-shopping-assistant' ),
			'choices'  => array(
				array(
					'label' => __( 'Alcoholic drinks', 'webtech-solutions-guided-shopping-assistant' ),
					'hints' => array( 'alcohol', 'liquor', 'spirit', 'beer', 'wine', 'whisky' ),
					'terms' => 'rum whisky vodka beer wine seco',
				),
				array(
					'label' => __( 'Antiseptic alcohol', 'webtech-solutions-guided-shopping-assistant' ),
					'hints' => array( 'antiseptic', 'pharmacy', 'medicine', 'health', 'personal', 'hygiene' ),
					'terms' => 'antiseptic isopropyl denatured',
				),
			),
		),

		/* Coffee and tea are deliberately their own choice.
			Whole beans and ground coffee are groceries — someone
			asking for "drinks" wants something ready to open, not
			a bag of beans, so lumping them into non-alcoholic put
			$22 of Geisha into a soft-drinks list. */

		'drinks'  => array(
			'question' => __( 'What kind of drinks?', 'webtech-solutions-guided-shopping-assistant' ),
			'choices'  => $drink_choices,
		),

		'drink'   => array(
			'question' => __( 'What kind of drinks?', 'webtech-solutions-guided-shopping-assistant' ),
			'choices'  => $drink_choices,
		),
	);
}

/**
 * Does one word from a category name or slug answer to a hint?
 *
 * Deliberately not `strpos()`. "bar" inside "barbecue" is the kind of
 * match that puts charcoal in a list of rum, so a hint has to be the
 * whole word or within a couple of letters of it — enough for
 * "alcohol" to find "alcoholic" and "beer" to find "beers", and not
 * enough to find "barbecue".
 *
 * @param string $word One token from a category name or slug.
 * @param string $hint The hint to test.
 * @return bool
 */
function aisle_hint_matches( $word, $hint ) {

	if ( $word === $hint ) {
		return true;
	}

	/*
	 * A plural that does not begin with its singular (1.0.16).
	 *
	 * "accessories" does not start with "accessory", so the prefix rule
	 * below never matched it — and "Accessories" is what WooCommerce's
	 * own sample store, and most clothing shops, call the category the
	 * clothing upsell suggests from. On those stores the basket upsell
	 * could not fire at all, at any budget; "batteries" and "toiletries"
	 * had the same hole. Found by the reviewer walkthrough on WooCommerce's
	 * sample data. The search's own singulars are asked, so a category
	 * name and a search term agree on what a plural is.
	 */
	if ( in_array( $hint, aisle_singulars( $word ), true ) ) {
		return true;
	}

	if ( 0 !== strpos( $word, $hint ) ) {
		return false;
	}

	return ( strlen( $word ) - strlen( $hint ) ) <= 2;
}

/**
 * The categories in THIS store that a disambiguation choice means.
 *
 * ## Why this is not a list of slugs
 *
 * It was. `aisle_ambiguous_terms()` carried `alcoholic-drinks`,
 * `drink-mixers-sodas`, `coffee-tea` and `personal-care` as literals —
 * **Crew Store's own slugs**, surviving from the fork. They work on the
 * one store they came from and nowhere else, so on any other catalogue
 * answering "what kind of drinks?" filtered the search to a category
 * that does not exist and the customer got nothing, silently, every
 * time. Found on the first install that was not Crew Store.
 *
 * That is standing rule 6 — **terms are portable, categories are
 * generated** — and the audit that removed 22 such slugs from
 * `aisle_gender_only_cats()` did not look here.
 *
 * Returning an empty array is a good answer, not a failure: the search
 * then runs on the choice's `terms`, which are words that appear in
 * product titles anywhere in the world. A wrong category filter returns
 * nothing; no category filter returns the best it can.
 *
 * @param array $picked One entry from a choices list.
 * @return array Category slugs that exist in this store.
 */
function aisle_choice_cats( $picked ) {

	return empty( $picked['hints'] ) ? array() : aisle_cats_for_hints( $picked['hints'] );
}

/**
 * Categories of this store that answer to any of these hints.
 *
 * @param array $hints Words describing what is wanted.
 * @return array Category slugs that exist here.
 */
function aisle_cats_for_hints( $hints ) {

	$hints = array_filter( (array) $hints );

	if ( ! $hints ) {
		return array();
	}

	$profile = aisle_catalog_profile();

	if ( empty( $profile['categories']['all'] ) ) {
		return array();
	}

	$found = array();

	foreach ( $profile['categories']['all'] as $term ) {

		if ( empty( $term['count'] ) && empty( $term['total'] ) ) {
			continue;
		}

		/* Slug and name both, because a merchant may have renamed
			either one of them and only the other still says what the
			category is. */
		$words = preg_split(
			'/[^a-z0-9]+/',
			strtolower( remove_accents( $term['slug'] . ' ' . $term['name'] ) ),
			-1,
			PREG_SPLIT_NO_EMPTY
		);

		foreach ( (array) $words as $word ) {
			foreach ( $hints as $hint ) {
				if ( aisle_hint_matches( $word, $hint ) ) {
					$found[ $term['slug'] ] = true;
					continue 3;
				}
			}
		}
	}

	return array_keys( $found );
}

/**
 * Returns the ambiguous word in a message, if there is one and
 * nothing else in the message settles it.
 */
function aisle_find_ambiguity( $text ) {

	$raw = ' ' . strtolower( remove_accents( trim( (string) $text ) ) ) . ' ';

	foreach ( aisle_ambiguous_terms() as $word => $config ) {

		if ( false === strpos( $raw, ' ' . $word . ' ' ) ) {
			continue;
		}

		/* If they said anything else specific, take that instead
			of asking — "alcohol and beer" is not ambiguous. */
		$settled = false;

		foreach ( $config['choices'] as $choice ) {
			foreach ( explode( ' ', $choice['terms'] ) as $hint ) {
				if ( false !== strpos( $raw, ' ' . $hint ) ) {
					$settled = true;
					break 2;
				}
			}
		}

		if ( ! $settled ) {
			return $word;
		}
	}

	return '';
}


/* ============================================================
	BUILDING THE LIST
	The one moment the catalogue is queried, with the category,
	gender and budget already known.
	============================================================ */

/* How much of the budget a list should be trying to use. Below this,
	and there is money the customer said they were willing to spend and
	a shop full of things they said they wanted. */
define( 'AISLE_BUDGET_TARGET', 0.85 );

/* No one product may take more than this share of the budget, however
	many the group would get through. Twelve beers inside a $40 budget is
	a beer list, not a shopping list. */
define( 'AISLE_LINE_SHARE', 0.35 );

/* Servings of a per-person consumable one person is allowed in a single
	basket. Three beers each is a party; thirty is a defect in the other
	direction, and the first measured run produced six each. */
define( 'AISLE_SERVINGS_EACH', 3 );

/* Most of any one product a list may propose. Juan's own examples were
	"3 product of 12 pack beer, 6 pack of cigarettes", so six is the shape
	of the request; past it a basket stops looking like shopping. */
define( 'AISLE_MAX_LINE_QTY', 6 );

/* The top-up may go past the group's item count, but not indefinitely.
	A list nobody can read is its own defect — Crew Store #3 was exactly
	that complaint from the other direction. */
define( 'AISLE_MAX_LIST', 14 );

/* Below this share of the budget the reply says so, in numbers, rather
	than leaving the customer to discover a $5,000 list costs $415. It is
	set under the target on purpose: a list at 80% is a list that ran
	out of things to add a little early, not one worth a remark. */
define( 'AISLE_SHORTFALL_NOTE', 0.7 );

/**
 * What the lines already on a list cost, as the list card shows it.
 *
 * Priced exactly the way `aisle_list_payload()` prices them — the
 * variation the customer has, re-resolved, not the parent product.
 * Until 1.0.12 the list builder priced an existing line with
 * `wc_get_product( $product_id )`, which for a variable product is the
 * **parent**, whose price is its cheapest variation. A customer who had
 * picked the large size was charged the small one in the arithmetic, so
 * "what is left of the budget" came out too high and the next search
 * could propose a list the card then showed as over budget.
 *
 * @param array $entries Stored list entries.
 * @return float
 */
function aisle_list_cost( $entries ) {

	$total = 0.0;

	foreach ( (array) $entries as $entry ) {

		$product = wc_get_product( isset( $entry['product_id'] ) ? (int) $entry['product_id'] : 0 );

		if ( ! $product || 'publish' !== $product->get_status() ) {
			continue;
		}

		$target = aisle_purchasable_target(
			$product,
			isset( $entry['variation_id'] ) ? (int) $entry['variation_id'] : 0
		);

		if ( ! $target ) {
			continue;
		}

		$total += (float) $target['price'] * (int) $entry['qty'];
	}

	return $total;
}

/**
 * Put the multipack in front of the single, where both are on the shelf.
 *
 * *"For beers always try to include the big quantity beers (12 packs, 24
 * packs) before the individuals."* A shop that sells Balboa as a can and
 * as a twelve-pack has two products whose names are nearly identical, so
 * BM25 scores them nearly identically and whichever is a penny cheaper
 * or a word shorter wins. That is how a basket for six people ends up
 * with one 355ml can and one 473ml can.
 *
 * ## This is not a ranking change
 *
 * **`search.php` is not touched.** The handover is emphatic about
 * ranking: two changes to it were argued from the code, measured, and
 * neither shipped — one did nothing and one made search worse. Relevance
 * is not what is wrong here. The *right* products are being found; the
 * wrong sizes are being put in the basket, and basket composition is
 * this function's business rather than the index's.
 *
 * So the order only moves where the search already considers the two
 * near-equal. A pack never overtakes a genuinely better match, which is
 * what stops a 24-pack of something irrelevant displacing the thing the
 * customer asked for.
 *
 * @param array $results  Ranked search rows.
 * @param int   $servings How many servings the group will get through, so a
 *                        pack larger than that is not an improvement. 0 to
 *                        ignore fit and simply prefer the largest.
 * @param float $window   How close scores must be, as a share of the better one.
 * @return array The same rows, some reordered.
 */
function aisle_prefer_packs( $results, $servings = 0, $window = 0.15 ) {

	if ( count( $results ) < 2 ) {
		return $results;
	}

	$top = (float) $results[0]['score'];

	/*
	 * ## A category-only search scores every row zero
	 *
	 * The customer taps "Drinks" and says nothing else, so there are no
	 * query terms and BM25 has nothing to weigh. Probed rather than
	 * assumed — `npm run measure:basket` prints the scores, and for the
	 * whole drinks category they are `0, 0, 0, 0, 0`.
	 *
	 * That is the **most common path through the assistant**, and an
	 * earlier version of this returned early on it: `if ( $top <= 0 )
	 * return`. The result was a pack preference that looked right,
	 * passed review, and never once ran on the journey it was written
	 * for. The basket came back with twelve single cans.
	 *
	 * With no scores there is no relevance to protect, so every row is
	 * inside the window and pack size is the only signal there is.
	 */
	$unranked = ( $top <= 0 );

	/*
	 * The rows this applies to: near the top on score, and something a
	 * person gets through more than one of.
	 *
	 * The first version of this walked adjacent pairs and swapped them,
	 * and **it never fired once**. `aisle_produce_results()` interleaves
	 * one row per need, so on a three-category basket the drinks sit at
	 * positions 0, 3, 6 — a single can and its own twelve-pack are never
	 * neighbours. Measured, not reasoned about: the basket came back
	 * with twelve separate cans and the pack untouched, which is the
	 * exact complaint the function was written for.
	 */
	$movable = array();

	foreach ( $results as $i => $row ) {

		if ( ! $unranked && ( $top - (float) $row['score'] ) / $top > $window ) {
			continue;
		}

		/* Only where the two are competing for the same job. A pack of
			something the customer did not ask for is still not what they
			asked for. */
		if ( aisle_serving_rate( $row['name'] ) < 2 ) {
			continue;
		}

		$movable[] = $i;
	}

	if ( count( $movable ) < 2 ) {
		return $results;
	}

	$rows = array();

	foreach ( $movable as $i ) {
		$rows[] = $results[ $i ];
	}

	/*
	 * The biggest pack that does not overshoot, then the smallest that
	 * does.
	 *
	 * "Biggest first" on its own was measured and was wrong in the
	 * other direction: **three people were offered a 24-pack**, eight
	 * beers each, and one person a dozen colas. Juan's complaint was
	 * that a basket for six had two beers in it; answering it with
	 * twenty-four for three is the same failure wearing a different
	 * hat.
	 *
	 * So a pack that fits inside what the group will drink beats one
	 * that does not, and among the ones that fit the largest wins —
	 * which is the actual request: *"always try to include the big
	 * quantity beers before the individuals"*. Where nothing fits, the
	 * least excessive is taken instead of the most.
	 *
	 * `usort` has been stable since PHP 8.0 and the floor here is 8.2,
	 * so rows that tie keep the order the search gave them — relevance
	 * still decides everything pack size does not.
	 */
	$need = (int) $servings;

	usort(
		$rows,
		static function ( $a, $b ) use ( $need ) {

			$pack_a = aisle_pack_size( $a['name'] );
			$pack_b = aisle_pack_size( $b['name'] );

			$fits_a = ( $need < 1 || $pack_a <= $need ) ? 0 : 1;
			$fits_b = ( $need < 1 || $pack_b <= $need ) ? 0 : 1;

			if ( $fits_a !== $fits_b ) {
				return $fits_a <=> $fits_b;
			}

			/* Both fit: bigger is better. Neither fits: smaller is less
				wrong. */
			return $fits_a ? ( $pack_a <=> $pack_b ) : ( $pack_b <=> $pack_a );
		}
	);

	/* Put them back in the same positions, so the shape of the ranking
		is untouched and only the order within those slots changes. */
	foreach ( $movable as $slot => $i ) {
		$results[ $i ] = $rows[ $slot ];
	}

	return $results;
}

/**
 * Spend the rest of the budget by buying more of what is on the list.
 *
 * ## Why this exists, having been argued against once
 *
 * The 08-31 batch deliberately did **not** do this. The note read:
 * *"adding more of what is already on the list would be the easy
 * version and the wrong one"* — the quantities are what the group is
 * judged to need, and going past that is padding rather than shopping.
 *
 * Juan's answer, from a real store: a **$500** basket came back at
 * **$166.71** across fourteen lines, and a second at **$42.11** across
 * eight. Every line but the beer said 1.
 *
 * > *"make aisle be able to provide more than 1 product of each
 * > selection (for example 3 product of 12 pack beer, 6 pack of
 * > cigarettes, etc), the purpose it to provide a list close to the
 * > budget limit always."*
 *
 * He is right and the earlier reasoning was wrong about which failure
 * costs more. A customer who says $500 and is handed $42 of shopping
 * has not been served; one handed three packs of beer instead of two
 * can press the minus button, which is right there on the row.
 *
 * ## Round robin, not greedy
 *
 * One unit per line per sweep, repeatedly, rather than filling the
 * first line to its cap and moving on. Six of the cheapest item and one
 * of everything else is not a shopping list — the point is that the
 * whole basket grows together.
 *
 * Three things bound it: `AISLE_MAX_LINE_QTY` per line, the budget
 * itself as a hard ceiling, and the drinks allowance — which is
 * **loosened here to twice the base**, because "3 product of 12 pack
 * beer" is thirty-six servings and the base allowance would refuse the
 * third pack.
 *
 * @param array $proposals     The list being built.
 * @param array $fresh         Lines added this turn: `at`, `price`, `name`.
 * @param float $budget        Total budget, or 0 for none.
 * @param float $running       What the list costs so far.
 * @param int   $people        Group size.
 * @param int   $servings_left Drinks allowance left from the base pass.
 * @return array The proposals, with quantities raised.
 */
function aisle_top_up_quantities( $proposals, $fresh, $budget, $running, $people, $servings_left ) {

	if ( ! $budget || ! $fresh ) {
		return $proposals;
	}

	$target = (float) $budget * AISLE_BUDGET_TARGET;

	if ( $running >= $target ) {
		return $proposals;
	}

	/* A second helping of the drinks allowance, and no more. */
	$drinks_left = (int) $servings_left + ( max( 1, (int) $people ) * AISLE_SERVINGS_EACH );

	$growing = true;

	while ( $growing && $running < $target ) {

		$growing = false;

		foreach ( $fresh as $line ) {

			$at = (int) $line['at'];

			if ( ! isset( $proposals[ $at ] ) ) {
				continue;
			}

			/* Six, or what the shop can actually sell of it if that is
				fewer — see `aisle_line_ceiling()`. */
			$cap = min( aisle_behaviour()['line_max'], isset( $line['max'] ) ? (int) $line['max'] : AISLE_LINE_QTY_HARD );

			if ( (int) $proposals[ $at ]['qty'] >= $cap ) {
				continue;
			}

			$price = (float) $line['price'];

			if ( $price <= 0 || ( $running + $price ) > $budget ) {
				continue;
			}

			/* Drinks answer to the allowance even here. Without this a
				$500 budget buys forty packs of lager and calls it a
				shopping list. */
			$pack = aisle_pack_size( $line['name'] );

			if ( aisle_serving_rate( $line['name'] ) >= 2 ) {

				if ( $drinks_left < $pack ) {
					continue;
				}

				$drinks_left -= $pack;
			}

			++$proposals[ $at ]['qty'];

			$running += $price;
			$growing  = true;

			if ( $running >= $target ) {
				break;
			}
		}
	}

	return $proposals;
}

/**
 * What the lines added this turn cost, at the quantities they now hold.
 *
 * @param array $proposals The list being built.
 * @param array $fresh     Lines added this turn: `at`, `price`.
 * @return float
 */
function aisle_fresh_cost( $proposals, $fresh ) {

	$total = 0.0;

	foreach ( (array) $fresh as $line ) {

		$at = (int) $line['at'];

		if ( isset( $proposals[ $at ] ) ) {
			$total += (float) $line['price'] * (int) $proposals[ $at ]['qty'];
		}
	}

	return $total;
}

/**
 * When the budget is several times what the list costs, propose several
 * times the list.
 *
 * ## Why the caps above are not the end of it
 *
 * Six of a line (`AISLE_MAX_LINE_QTY`) and fourteen lines
 * (`AISLE_MAX_LIST`) are shape rules: they keep a $100 basket from being
 * eleven bottles of mouthwash. They were never meant as a ceiling on what
 * a customer may spend, and they became one — a $5,000 budget met a list
 * whose caps could not add up to more than a few hundred dollars, and
 * the rest of the money went nowhere, silently. Juan's requirement for
 * the whole fill, in his words: *"the purpose it to provide a list close
 * to the budget limit always."*
 *
 * So after the shape passes, if the list is still short of the target,
 * every line this turn added grows **in its own proportion**: each sweep
 * adds what the line already holds, so a list of three cases of beer and
 * one bag of crisps becomes six and two, not four and four. It is the
 * same basket, bought more times — which is what a crew provisioning a
 * ship, or an office stocking a kitchen, means by a large budget.
 *
 * ## What still bounds it
 *
 * - **The shop.** `aisle_line_ceiling()` — stock, "sold individually",
 *   and the list's own 99. Proposing more than can be bought is the one
 *   thing worse than proposing too little: the Add button fails.
 * - **The budget**, as a hard ceiling. Never a cent over.
 * - **`AISLE_LINE_SHARE` of the budget per line.** When most lines have
 *   run out of stock the last one standing would otherwise absorb
 *   everything, and a $5,000 "list" of one product is not a list.
 *
 * When those stop it short of the target, the reply says so — see
 * `AISLE_SHORTFALL_NOTE`.
 *
 * Runs only when the earlier passes fell short, so nothing about a list
 * that already reaches its target changes.
 *
 * @param array $proposals The list being built.
 * @param array $fresh     Lines added this turn: `at`, `price`, `name`, `max`.
 * @param float $budget    Total budget, or 0 for none.
 * @param float $spent     What the lines already on the list cost.
 * @return array The proposals, with quantities raised.
 */
function aisle_stretch_quantities( $proposals, $fresh, $budget, $spent ) {

	if ( ! $budget || ! $fresh ) {
		return $proposals;
	}

	$target  = (float) $budget * AISLE_BUDGET_TARGET;
	$share   = (float) $budget * AISLE_LINE_SHARE;
	$running = (float) $spent + aisle_fresh_cost( $proposals, $fresh );
	$step    = array();

	foreach ( $fresh as $line ) {

		$at = (int) $line['at'];

		if ( isset( $proposals[ $at ] ) ) {
			$step[ $at ] = max( 1, (int) $proposals[ $at ]['qty'] );
		}
	}

	$growing = true;

	while ( $growing && $running < $target ) {

		$growing = false;

		foreach ( $fresh as $line ) {

			$at    = (int) $line['at'];
			$price = (float) $line['price'];

			if ( ! isset( $step[ $at ] ) || $price <= 0 ) {
				continue;
			}

			$qty = (int) $proposals[ $at ]['qty'];
			$max = isset( $line['max'] ) ? (int) $line['max'] : AISLE_LINE_QTY_HARD;

			$add = min(
				$step[ $at ],
				$max - $qty,
				(int) floor( ( $share - ( $qty * $price ) ) / $price ),
				(int) floor( ( (float) $budget - $running ) / $price )
			);

			if ( $add < 1 ) {
				continue;
			}

			$proposals[ $at ]['qty'] = $qty + $add;

			$running += $add * $price;
			$growing  = true;

			if ( $running >= $target ) {
				break;
			}
		}
	}

	return $proposals;
}

/**
 * How many of one row to propose, given the group and the money left.
 *
 * Two limits, and the tighter one wins:
 *
 * - **what the group needs** — `aisle_line_quantity()`, which is one for
 *   anything that is not a per-person consumable;
 * - **what the budget can stand** — both the money actually remaining
 *   and `AISLE_LINE_SHARE`, so a single cheap product cannot take the
 *   whole allowance simply because the group would get through a lot of
 *   it.
 *
 * Always at least one. A row that cannot be afforded at all is refused
 * by the caller before this is reached, so returning zero here would
 * silently drop a product the caller has already decided to add.
 *
 * @param array    $row           Search result row.
 * @param int      $people        Group size.
 * @param float    $budget        Total budget, or 0 for none.
 * @param float    $running       What the list already costs.
 * @param int|null $servings_left The basket's remaining drinks allowance, or
 *                                null when the caller is not keeping one.
 *                                Zero means "do not add this row at all".
 * @return int
 */
function aisle_fit_quantity( $row, $people, $budget, $running, $servings_left = null ) {

	$price = (float) $row['price'];
	$rate  = aisle_serving_rate( $row['name'] );

	/* Not a per-person consumable: one, exactly as it has always
		been, and no claim on the drinks allowance. */
	if ( $rate < 2 ) {
		return 1;
	}

	$pack = aisle_pack_size( $row['name'] );
	$want = aisle_line_quantity( $row['name'], $people );

	/*
	 * The shared allowance, if the caller is keeping one.
	 *
	 * Zero is a real answer here and means **do not add this row at
	 * all** — the group already has enough to drink, and the budget is
	 * better spent on something else they asked for. The callers treat
	 * it that way; it is the one place in this file where a quantity of
	 * nothing is not a bug.
	 */
	if ( null !== $servings_left ) {

		if ( $servings_left <= 0 ) {
			return 0;
		}

		$want = min( $want, (int) ceil( $servings_left / max( 1, $pack ) ) );
	}

	if ( $want < 1 || $price <= 0 || ! $budget ) {
		return max( 1, $want );
	}

	$room  = max( 0.0, (float) $budget - (float) $running );
	$share = (float) $budget * AISLE_LINE_SHARE;

	$affordable = (int) floor( min( $room, $share ) / $price );

	return max( 1, min( $want, $affordable ) );
}

/**
 * Take what this line drinks out of the group's allowance.
 *
 * @param array $row           Search result row.
 * @param int   $qty           How many of it were added.
 * @param int   $servings_left Allowance before this line.
 * @return int Allowance after it, never below zero.
 */
function aisle_spend_servings( $row, $qty, $servings_left ) {

	if ( aisle_serving_rate( $row['name'] ) < 2 ) {
		return $servings_left;
	}

	return max( 0, (int) $servings_left - ( (int) $qty * aisle_pack_size( $row['name'] ) ) );
}

function aisle_produce_results( $conversation, $slots ) {

	if ( ! aisle_is_ready() ) {

		aisle_set_state( $conversation, 'results', $slots );

		return aisle_turn( $conversation, aisle_search_off_reply(), 'results' );
	}

	$people = isset( $slots['people'] ) ? (int) $slots['people'] : 1;
	$budget = isset( $slots['budget'] ) ? $slots['budget'] : null;
	$query  = isset( $slots['query'] ) ? $slots['query'] : '';
	$cats   = isset( $slots['cats'] ) ? $slots['cats'] : array();
	$gender = isset( $slots['gender'] ) ? $slots['gender'] : '';

	/* Set by aisle_handle_budget() when this list replaces one (D5), and
		used once: the next "Add something else" is an addition again. */
	$rebuilt = ! empty( $slots['rebuilt'] );
	unset( $slots['rebuilt'] );

	/* What is already on the list, and what that leaves.

		The budget is a total for the shop, not a fresh allowance
		per search — so a follow-up has to search within what is
		left. Searching against the original figure and then
		rejecting everything over the remainder produced results
		the customer could not have, and a message saying the
		opposite of what had happened. */

	$current = aisle_read_list( $conversation );
	$spent   = aisle_list_cost( $current );

	$left = $budget ? max( 0, $budget - $spent ) : 0;

	/* Nothing left to spend — say so plainly rather than running
		a search that cannot return anything usable. */
	if ( $budget && $left < 1 ) {
		aisle_set_state( $conversation, 'results', $slots );
		return aisle_turn(
			$conversation,
			sprintf(
				/* translators: %s is a formatted money amount, e.g. $42.00 */
				__( "Your list is already at %s, which uses the whole budget.\n\nRaise it, or remove something first.", 'webtech-solutions-guided-shopping-assistant' ),
				aisle_money( $spent )
			),
			'results'
		);
	}

	/* More people, a longer list */
	$max_items = ( $people >= 6 ) ? 8 : ( ( $people >= 2 ) ? 6 : 4 );

	$existing = array();

	foreach ( aisle_read_list( $conversation ) as $entry ) {
		$existing[] = (int) $entry['product_id'];
	}

	/* One message often carries several needs — "something to
		drink and something for the sun" is two searches, not one.
		Running them together fails because the category filters
		are OR'd but the scoring is not: whichever need matched
		more strongly takes every slot. */

	/* A disambiguated message arrives already split, with the answer
		bound to the one fragment that asked the question. Anything
		else is split here. */
	$needs = ! empty( $slots['needs'] )
		? (array) $slots['needs']
		: aisle_split_needs( $query, $cats );

	/* Every need this conversation has searched, so "Change budget" can
		rebuild the whole list rather than only the last search (D5,
		1.0.15). Keyed by content so a repeated search is kept once, and
		capped so a long conversation cannot grow it without limit. */
	$history = ( isset( $slots['history'] ) && is_array( $slots['history'] ) ) ? $slots['history'] : array();

	foreach ( $needs as $need ) {
		$history[ md5( (string) wp_json_encode( $need ) ) ] = $need;
	}

	$slots['history'] = array_slice( $history, -12, null, true );

	/*
	 * Room for every need the customer expressed.
	 *
	 * The item count is a group-size figure: four for one person. A
	 * shopper who picks five categories and gets four products has been
	 * told, silently, that one of their answers did not count — and
	 * because the results are interleaved it is always the last one
	 * they chose. The floor is the number of needs, still capped at the
	 * eight this list was ever meant to hold.
	 */
	$max_items = max( $max_items, min( count( $needs ), 8 ) );

	/*
	 * What one line of this list should cost.
	 *
	 * **The group decides how many things; the budget decides how good
	 * they are.** The item count above has always come from the group
	 * size. What was missing was the other half: the budget only ever
	 * refused products, and never chose them, so a category answer
	 * browsed the cheapest products in the shop whatever the customer
	 * had said they would spend — see `near_price` in `aisle_search()`.
	 *
	 * So the target is shared across the lines the group is due, and the
	 * search orders each category by closeness to that share. $50 for one
	 * person over three categories asks for things around $10; $5,000
	 * asks for the shop's best, and where the shop's best is $180 the
	 * quantity passes below make up the difference.
	 *
	 * Zero when the list already sits at its target — and zero means
	 * cheapest-first, which is the right order for spending a small
	 * remainder.
	 *
	 * **No budget at all is not "cheapest".** A merchant can switch the
	 * budget question off (S-17), and the list then used to be the four
	 * cheapest products in each category — the sample sachets and the
	 * spare laces, for a customer who had said nothing about price. The
	 * neutral answer to a question nobody asked is the shop's typical
	 * price, which the catalogue profile already knows (S-13).
	 */
	$price_point = 0.0;

	if ( $budget ) {
		$price_point = max( 0.0, (float) $budget * AISLE_BUDGET_TARGET - $spent ) / max( 1, $max_items );
	} else {
		$profile     = function_exists( 'aisle_catalog_profile' ) ? aisle_catalog_profile() : array();
		$price_point = isset( $profile['prices']['p50'] ) ? (float) $profile['prices']['p50'] : 0.0;
	}

	$search  = null;
	$ordered = array();
	$matched = array();
	$seen    = array();
	$targets = aisle_need_targets( $needs, $price_point, $people );

	foreach ( $needs as $need_at => $need ) {

		$found = aisle_search(
			array(
				'query'      => $need['query'],
				'cats'       => $need['cats'],
				'gender'     => $gender,
				'max_price'  => $budget ? $left : 0,
				'near_price' => isset( $targets[ $need_at ] ) ? $targets[ $need_at ] : $price_point,
				'limit'      => 25,
				'exclude'    => $existing,
			)
		);

		if ( null === $search ) {
			$search = $found;
		}

		$matched = array_merge( $matched, $found['matched'] );

		/* Per need, BEFORE the interleave. Afterwards the drinks are
			spread one row per category and a pack is never beside its
			own single — which is why the first version of this never
			fired. */
		$ordered[] = aisle_prefer_packs( $found['results'], $people * AISLE_SERVINGS_EACH );
	}

	/* Interleave, so each need gets a fair share of the list
		rather than the first one filling it. */

	$results = array();
	$depth   = 0;
	$more    = true;

	while ( $more ) {

		$more = false;

		foreach ( $ordered as $set ) {

			if ( ! isset( $set[ $depth ] ) ) {
				continue;
			}

			$more = true;
			$id   = (int) $set[ $depth ]['product_id'];

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$results[]   = $set[ $depth ];
		}

		++$depth;

		if ( $depth > 25 ) {
			break;
		}
	}

	if ( empty( $results ) ) {

		aisle_set_state( $conversation, 'results', $slots );

		$reply = $budget
			? sprintf(
				/* translators: %s is a formatted money amount, e.g. $42.00 */
				__( "Nothing came up for that under %s, which is what is left of your budget.\n\nTry different words, raise the budget, or I can put in a request for it.", 'webtech-solutions-guided-shopping-assistant' ),
				aisle_money( $left )
			)
			: __( "Nothing came up for that.\n\nTry different words, or I can put in a request for it.", 'webtech-solutions-guided-shopping-assistant' );

		return aisle_turn( $conversation, $reply, 'results' );
	}

	/*
	 * Greedy fill: best match first, in the quantity the group needs,
	 * within the budget, stopping at the item count for the group.
	 *
	 * The quantity used to be a hardcoded 1, which is right for a
	 * toothbrush and absurd for a party. Juan, on a basket for six or
	 * more: *"how come they will drink 2 beers only?"*
	 */
	$list      = $current;
	$added     = 0;
	$proposals = $current;
	$taken     = array();

	$running = $spent;

	/* What this turn put on the list: where each line sits in
		`$proposals`, and what it costs. The quantity pass below walks
		these and never touches a line the customer already had. */
	$fresh = array();

	/*
	 * One drinks allowance for the whole basket, not one per product.
	 *
	 * `aisle_line_quantity()` answers "how much of THIS would the group
	 * get through", and asked separately about four different beers it
	 * says "enough for everybody" four times. Measured on the first
	 * run: **48 servings for 8 people**, six each, which is the
	 * opposite of Juan's complaint and just as wrong.
	 *
	 * So the group's need is counted once, in servings, and every drink
	 * line spends from it. A pack of twelve spends twelve. Once it is
	 * gone the assistant stops proposing drink, and the budget goes on
	 * the other things the customer asked for.
	 */
	$servings_left = $people * AISLE_SERVINGS_EACH;

	foreach ( $results as $index => $row ) {

		if ( $added >= $max_items ) {
			break;
		}

		if ( $budget && ( $running + $row['price'] ) > $budget ) {
			continue;
		}

		/* What the shop can actually sell of it. Zero is stock that went
			between the search and now. */
		$ceiling = aisle_line_ceiling( $row['product_id'], isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0 );

		if ( $ceiling < 1 ) {
			continue;
		}

		$qty = aisle_fit_quantity( $row, $people, $budget, $running, $servings_left );

		/* The drinks allowance is already spent — the group has enough,
			and another beer is budget that should go on something else
			they asked for. */
		if ( 0 === $qty ) {
			continue;
		}

		$qty = min( $qty, $ceiling );

		$servings_left = aisle_spend_servings( $row, $qty, $servings_left );

		/* variation_id rides along from the search row so the cart can
			add the exact variation that was priced and shown (S-19).
			Without it the cart gets a variable parent and adds
			nothing. */
		$proposals[] = array(
			'product_id'   => $row['product_id'],
			'variation_id' => isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0,
			'qty'          => $qty,
			'added'        => 0,
		);

		$fresh[] = array(
			'at'    => count( $proposals ) - 1,
			'price' => (float) $row['price'],
			'name'  => $row['name'],
			'max'   => $ceiling,
		);

		$running        += $row['price'] * $qty;
		$taken[ $index ] = true;
		++$added;
	}

	/*
	 * Then spend what is left.
	 *
	 * *"if it is 100$ limit I need to get a list close to 100$."* The
	 * old fill stopped at the item count and handed back a list using
	 * half the budget — eight items and $47.09 unspent, on a basket for
	 * six or more people who had said what they wanted.
	 *
	 * Adding more of what is already on the list would be the easy
	 * version and the wrong one: the quantities above are what the group
	 * is judged to need, and going past that is padding rather than
	 * shopping. So the top-up adds **more of the things they asked for**,
	 * from the same ranked results, and stops at a list length a person
	 * can still read.
	 *
	 * Only with a budget. Without one there is nothing to fill and the
	 * item count is the only limit there has ever been.
	 */
	if ( $budget && $added ) {

		foreach ( $results as $index => $row ) {

			if ( count( $proposals ) - count( $current ) >= aisle_behaviour()['list_max'] ) {
				break;
			}

			if ( $running >= $budget * AISLE_BUDGET_TARGET ) {
				break;
			}

			if ( isset( $taken[ $index ] ) ) {
				continue;
			}

			if ( ( $running + $row['price'] ) > $budget ) {
				continue;
			}

			$ceiling = aisle_line_ceiling( $row['product_id'], isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0 );

			if ( $ceiling < 1 ) {
				continue;
			}

			$qty = aisle_fit_quantity( $row, $people, $budget, $running, $servings_left );

			if ( 0 === $qty ) {
				continue;
			}

			$qty = min( $qty, $ceiling );

			$servings_left = aisle_spend_servings( $row, $qty, $servings_left );

			$proposals[] = array(
				'product_id'   => $row['product_id'],
				'variation_id' => isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0,
				'qty'          => $qty,
				'added'        => 0,
			);

			$fresh[] = array(
				'at'    => count( $proposals ) - 1,
				'price' => (float) $row['price'],
				'name'  => $row['name'],
				'max'   => $ceiling,
			);

			$running        += $row['price'] * $qty;
			$taken[ $index ] = true;
			++$added;
		}
	}

	$proposals = aisle_top_up_quantities( $proposals, $fresh, $budget, $running, $people, $servings_left );
	$proposals = aisle_stretch_quantities( $proposals, $fresh, $budget, $spent );

	/*
	 * Still short — so more lines, the ones the drinks allowance turned
	 * away.
	 *
	 * The allowance is three servings a head (`AISLE_SERVINGS_EACH`), and
	 * it exists so a $40 basket for a party is not all beer. It was never
	 * meant to answer a customer who chose **only** Drinks and said $500:
	 * every drink after the first was refused for exceeding the
	 * allowance, the stretch could only grow that one line to its share
	 * of the budget, and the list stopped short — the reported defect
	 * again, for anyone who asked for one category. Measured on the
	 * basket fixture, eight people, $500 of drinks: $99.80 in 1.0.11, and
	 * still $149.70 with the price point and the stretch in place but not
	 * this pass.
	 *
	 * So once every other pass has run and the list is still below its
	 * target, the remaining results are offered without the allowance,
	 * and the stretch runs once more over the wider list. A list that
	 * reached its target never gets here, so the allowance still decides
	 * every ordinary basket.
	 */
	$running = $spent + aisle_fresh_cost( $proposals, $fresh );

	if ( $budget && $added && $running < $budget * AISLE_BUDGET_TARGET ) {

		foreach ( $results as $index => $row ) {

			if ( count( $proposals ) - count( $current ) >= aisle_behaviour()['list_max'] ) {
				break;
			}

			if ( $running >= $budget * AISLE_BUDGET_TARGET ) {
				break;
			}

			if ( isset( $taken[ $index ] ) || ( $running + $row['price'] ) > $budget ) {
				continue;
			}

			$ceiling = aisle_line_ceiling( $row['product_id'], isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0 );

			if ( $ceiling < 1 ) {
				continue;
			}

			$qty = min( aisle_fit_quantity( $row, $people, $budget, $running ), $ceiling );

			$proposals[] = array(
				'product_id'   => $row['product_id'],
				'variation_id' => isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0,
				'qty'          => $qty,
				'added'        => 0,
			);

			$fresh[] = array(
				'at'    => count( $proposals ) - 1,
				'price' => (float) $row['price'],
				'name'  => $row['name'],
				'max'   => $ceiling,
			);

			$running        += $row['price'] * $qty;
			$taken[ $index ] = true;
			++$added;
		}

		$proposals = aisle_stretch_quantities( $proposals, $fresh, $budget, $spent );
	}

	if ( ! $added ) {
		aisle_set_state( $conversation, 'results', $slots );
		return aisle_turn(
			$conversation,
			sprintf(
				/* translators: %s is a formatted money amount, e.g. $42.00 */
				__( "Everything I found costs more than the %s you have left.\n\nRaise the budget, or remove something from the list first.", 'webtech-solutions-guided-shopping-assistant' ),
				aisle_money( $left )
			),
			'results'
		);
	}

	aisle_write_list( $conversation['id'], aisle_merge_list( $list, $proposals ) );

	$conversation = aisle_conversation_by_id( $conversation['id'] );
	$payload      = aisle_list_payload( $conversation );

	/*
	 * What happened, in words that cannot be read as "it is in your cart".
	 *
	 * Until 1.0.15 this said "4 items added." It meant "added to your
	 * list", and it read as "added to your cart" — a shopper could close
	 * the panel believing the order was done and buy nothing. It also
	 * counted products and called them items, so fourteen products at
	 * twenty-four units said "14 items added." Now: products and units
	 * counted separately, the total stated, and the next step named.
	 */
	$units = 0;

	foreach ( $fresh as $fresh_line ) {
		$units += (int) $proposals[ $fresh_line['at'] ]['qty'];
	}

	$what = sprintf(
		/* translators: %d is a number of different products. */
		_n( '%d product', '%d products', $added, 'webtech-solutions-guided-shopping-assistant' ),
		$added
	);

	if ( $units > $added ) {
		$what = sprintf(
			/* translators: 1: a number of products, e.g. "14 products". 2: the units across them, e.g. "24 items". */
			__( '%1$s (%2$s)', 'webtech-solutions-guided-shopping-assistant' ),
			$what,
			sprintf(
				/* translators: %d is a number of units, counting each of a quantity separately. */
				_n( '%d item', '%d items', $units, 'webtech-solutions-guided-shopping-assistant' ),
				$units
			)
		);
	}

	$reply = $rebuilt
		? sprintf(
			/* translators: 1: the new budget, e.g. "$100". 2: what the list holds, e.g. "4 products". 3: its total, a formatted money amount. */
			__( "Here's a new list for under %1\$s: %2\$s, %3\$s.\n\nAdd them to your cart below.", 'webtech-solutions-guided-shopping-assistant' ),
			aisle_money_whole( (float) $budget ),
			$what,
			aisle_money( (float) $payload['list_total'] )
		)
		: ( empty( $current )
		? sprintf(
			/* translators: 1: what the list holds, e.g. "4 products" or "14 products (24 items)". 2: its total, a formatted money amount. */
			__( "Here's your list: %1\$s, %2\$s.\n\nAdd them to your cart below.", 'webtech-solutions-guided-shopping-assistant' ),
			$what,
			aisle_money( (float) $payload['list_total'] )
		)
		: sprintf(
			/* translators: 1: what was added, e.g. "3 products". 2: the whole list's new total, a formatted money amount. */
			__( 'I added %1$s to your list, which now comes to %2$s.', 'webtech-solutions-guided-shopping-assistant' ),
			$what,
			aisle_money( (float) $payload['list_total'] )
		) );

	if ( $rebuilt && $current ) {
		$reply .= "\n\n" . sprintf(
			/* translators: %d is a number of products already in the shopper's cart. */
			_n( '%d product already in your cart stays on it.', '%d products already in your cart stay on it.', count( $current ), 'webtech-solutions-guided-shopping-assistant' ),
			count( $current )
		);
	}

	/*
	 * Except when the list falls well short of what they said.
	 *
	 * Every pass above stops for a real reason — stock, the budget, a
	 * line's fair share — and when they stop early the customer is
	 * otherwise left to notice for themselves that $5,000 became $415.
	 * That is how the defect behind this was reported: by the customer,
	 * after the fact. Said once, with both numbers, and with the one
	 * thing that can change it.
	 */
	if ( $budget && (float) $payload['list_total'] < (float) $budget * AISLE_SHORTFALL_NOTE ) {
		$reply .= "\n\n" . sprintf(
			/* translators: 1: what the list costs, 2: the customer's budget. Both are formatted money amounts. */
			__( 'Your list comes to %1$s of your %2$s budget. That is everything that fits from what you chose — choose "Add something else" to use more of it.', 'webtech-solutions-guided-shopping-assistant' ),
			aisle_money( (float) $payload['list_total'] ),
			aisle_money( (float) $budget )
		);
	}

	/*
	 * The basket upsell is part of the Marketplace product. Fenced at
	 * the call rather than inside `aisle_find_upsell()`, so the S-20
	 * gate still tests the upsell's own stock and budget rules directly
	 * whichever build it runs against.
	 *
	 * Initialised first, then set inside the fence.
	 *
	 * NOT a matching pair of free-only and pro-only blocks: the working
	 * tree carries **both** kinds of fence at once — free-only is
	 * stripped for the marketplace, pro-only for the directory — so a
	 * pair would run one after the other and null the upsell for
	 * developers and for the Marketplace build alike. Caught by
	 * reasoning about which blocks survive where, before it reached a
	 * gate.
	 */
	$upsell = null;


	aisle_set_state( $conversation, 'results', $slots );

	return aisle_turn(
		$conversation,
		$reply,
		'results',
		array(
			'upsell' => $upsell,
			'meta'   => array( 'matched' => array_values( array_unique( $matched ) ) ),
		)
	);
}


/**
 * What one line should cost, need by need (S2, 1.0.15).
 *
 * The list used to give every category the same target — the budget
 * shared equally across the lines — so under $150 a floor lamp was
 * chosen at $31.92 because socks were being chosen at $31.55. Each
 * category's target is now that equal share scaled by what the category
 * usually costs against the others asked for: the lamp's share is
 * bigger and the socks' smaller, and the average is unchanged, so the
 * budget the list aims at is the same as before.
 *
 * For a group the target is also held to the category's upper quartile.
 * A large budget for six people used to buy two of the dearest thing in
 * every category; a group is better served by more of the things most
 * people buy, and the quantity passes after the search turn the money
 * left over into more of them.
 *
 * Needs with words of their own keep the equal share — a typed search
 * names its own products, and its category says less about price.
 *
 * @param array $needs       Needs, as aisle_produce_results() searches them.
 * @param float $price_point The equal share.
 * @param int   $people      Group size.
 * @return array<int|string,float> Need key => target price.
 */
function aisle_need_targets( $needs, $price_point, $people ) {

	$targets = array();
	$stats   = array();

	foreach ( $needs as $at => $need ) {

		$targets[ $at ] = (float) $price_point;

		if ( $price_point > 0 && ! empty( $need['cats'] ) && '' === trim( (string) ( isset( $need['query'] ) ? $need['query'] : '' ) ) ) {

			$found = aisle_category_price_stats( (array) $need['cats'] );

			if ( $found && $found['p50'] > 0 ) {
				$stats[ $at ] = $found;
			}
		}
	}

	if ( ! $stats ) {
		return $targets;
	}

	$mean = array_sum( wp_list_pluck( $stats, 'p50' ) ) / count( $stats );

	foreach ( $stats as $at => $found ) {

		$target = count( $stats ) > 1 && $mean > 0
			? (float) $price_point * ( $found['p50'] / $mean )
			: (float) $price_point;

		if ( $people >= 2 && $found['p75'] > 0 ) {
			$target = min( $target, (float) $found['p75'] );
		}

		$targets[ $at ] = $target;
	}

	return $targets;
}

/**
 * What a set of categories usually costs: the median and upper quartile
 * of the indexed prices of the products filed in them (S2, 1.0.15).
 *
 * Kept for a day and keyed to the last index build, so a rebuild — the
 * only thing that changes the prices these are read from — is seen at
 * once.
 *
 * @param string[] $cats Category slugs.
 * @return array{p50:float,p75:float,count:int}|null Null when nothing is priced.
 */
function aisle_category_price_stats( $cats ) {

	global $wpdb;

	$cats = array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) $cats ) ) ) );

	if ( ! $cats ) {
		return null;
	}

	sort( $cats );

	$key = 'aisle_catprice_' . md5( implode( ',', $cats ) . '|' . aisle_index_built_at() );
	$hit = get_transient( $key );

	if ( is_array( $hit ) ) {
		return $hit ? $hit : null;
	}

	$clauses = array();
	$params  = array();

	foreach ( $cats as $slug ) {
		$clauses[] = 'cats LIKE %s';
		$params[]  = '%,' . $wpdb->esc_like( $slug ) . ',%';
	}

	$table = $wpdb->prefix . 'aisle_products';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table name is $wpdb->prefix plus a literal and the clauses are literal fragments, one placeholder each, which the sniff cannot follow through implode(); every value is bound. Cached in a transient directly above and below.
	$prices = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT price FROM {$table} WHERE price > 0 AND (" . implode( ' OR ', $clauses ) . ') ORDER BY price ASC LIMIT 20000',
			$params
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	if ( ! $prices ) {
		set_transient( $key, array(), HOUR_IN_SECONDS );
		return null;
	}

	$count = count( $prices );
	$at    = static function ( $quantile ) use ( $prices, $count ) {
		return (float) $prices[ min( $count - 1, (int) floor( $quantile * ( $count - 1 ) ) ) ];
	};

	$out = array(
		'p50'   => $at( 0.5 ),
		'p75'   => $at( 0.75 ),
		'count' => $count,
	);

	set_transient( $key, $out, DAY_IN_SECONDS );

	return $out;
}


/* ============================================================
	UPSELL
	Only ever one, and only with real room left in the budget.
	============================================================ */



