<?php
/**
 * Aisle — personal data export and erasure (S-27).
 *
 * Aisle stores what customers typed. Conversations hold the answers
 * they gave and the list that was built for them; messages hold their
 * own words verbatim; custom orders hold a name, an email address and
 * whatever they wrote in the details box. Until this slice there was no
 * way to export or erase any of it, which is a stated WordPress.org
 * requirement and, more to the point, the thing a merchant is legally
 * obliged to be able to do when a customer asks.
 *
 * ## What can and cannot be found by email
 *
 * The privacy API identifies a person by email address, and Aisle
 * mostly does not have one. A conversation belongs to a `session_key`
 * — a random cookie value — and for a logged-in customer also to a
 * `user_id`. There is no column anywhere that maps a session to an
 * email.
 *
 * So three cases, and the difference matters enough to be stated in the
 * export itself rather than buried here:
 *
 * 1. **Logged in.** The email resolves to a user id, and every
 *    conversation, message and custom order of theirs is found.
 * 2. **A guest who submitted a custom order.** They gave an email
 *    address on that form, and the order carries a `conversation_id` —
 *    so the order is the bridge back to a conversation that has no user
 *    id on it at all. This is the case that would have been missed by
 *    an implementation that only looked up a user.
 * 3. **A guest who only chatted.** Nothing links their session to an
 *    email, by anyone. Their data cannot be produced on request because
 *    it cannot be identified — and the honest answer to a data request
 *    is that there is nothing findable, not silence.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many rows one page of an export or erasure handles.
 *
 * The privacy API calls these repeatedly with an increasing page number
 * until `done` comes back true, precisely so a customer with a thousand
 * messages does not have to be loaded in one request.
 */
const AISLE_PRIVACY_PAGE = 100;

/**
 * Register the exporter.
 *
 * @param array $exporters Registered exporters.
 * @return array
 */
add_filter( 'wp_privacy_personal_data_exporters', 'aisle_register_exporter' );

/**
 * Add Aisle to the personal-data exporters.
 *
 * @param array $exporters Registered exporters.
 * @return array
 */
function aisle_register_exporter( $exporters ) {

	$exporters['aisle'] = array(
		'exporter_friendly_name' => __( 'Webtech Solutions Guided Shopping Assistant', 'webtech-solutions-guided-shopping-assistant' ),
		'callback'               => 'aisle_export_personal_data',
	);

	return $exporters;
}

add_filter( 'wp_privacy_personal_data_erasers', 'aisle_register_eraser' );

/**
 * Add Aisle to the personal-data erasers.
 *
 * @param array $erasers Registered erasers.
 * @return array
 */
function aisle_register_eraser( $erasers ) {

	$erasers['aisle'] = array(
		'eraser_friendly_name' => __( 'Webtech Solutions Guided Shopping Assistant', 'webtech-solutions-guided-shopping-assistant' ),
		'callback'             => 'aisle_erase_personal_data',
	);

	return $erasers;
}

/**
 * Every conversation id belonging to an email address.
 *
 * Two routes in, and both are needed. The user id catches a logged-in
 * customer's whole history; the custom order's own email column catches
 * a guest, whose conversation carries no identity of its own but whose
 * order points straight at it.
 *
 * @param string $email Email address.
 * @return int[] Conversation ids.
 */
function aisle_conversations_for_email( $email ) {

	global $wpdb;

	$conversations = $wpdb->prefix . 'aisle_conversations';
	$orders        = $wpdb->prefix . 'aisle_custom_orders';

	$user = get_user_by( 'email', $email );
	$ids  = array();

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are built from $wpdb->prefix, never from input. Every value is bound. Owned by S-28.
	if ( $user ) {
		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$conversations} WHERE user_id = %d", (int) $user->ID )
		);
	}

	/* The guest bridge. A custom order carries the email the customer
		typed and the conversation it came from, so it identifies a
		conversation that has no user id on it. */
	$via_orders = $wpdb->get_col(
		$wpdb->prepare( "SELECT conversation_id FROM {$orders} WHERE customer_email = %s AND conversation_id > 0", $email )
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return array_values(
		array_unique(
			array_map( 'absint', array_merge( (array) $ids, (array) $via_orders ) )
		)
	);
}

/**
 * Export everything Aisle holds about an email address.
 *
 * @param string $email Email address.
 * @param int    $page  1-based page number.
 * @return array{data:array,done:bool}
 */
function aisle_export_personal_data( $email, $page = 1 ) {

	global $wpdb;

	$page   = max( 1, (int) $page );
	$export = array();

	$ids = aisle_conversations_for_email( $email );

	if ( ! $ids ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$conversations = $wpdb->prefix . 'aisle_conversations';
	$messages      = $wpdb->prefix . 'aisle_messages';
	$orders        = $wpdb->prefix . 'aisle_custom_orders';

	$slots  = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
	$offset = ( $page - 1 ) * AISLE_PRIVACY_PAGE;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table names and the placeholder list are built here, never from input, and every value is bound. $slots holds one %d per id, so the sniff cannot count them and cannot see that array_merge() supplies exactly that many values plus the two for LIMIT/OFFSET. Same reasoning as includes/indexer.php.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, state, slots, budget, status, message_count, created_at
			 FROM {$conversations}
			 WHERE id IN ( {$slots} )
			 ORDER BY id ASC
			 LIMIT %d OFFSET %d",
			array_merge( $ids, array( AISLE_PRIVACY_PAGE, $offset ) )
		),
		ARRAY_A
	);

	foreach ( (array) $rows as $row ) {

		$items = array(
			array(
				'name'  => __( 'Started', 'webtech-solutions-guided-shopping-assistant' ),
				'value' => $row['created_at'],
			),
			array(
				'name'  => __( 'Messages sent', 'webtech-solutions-guided-shopping-assistant' ),
				'value' => $row['message_count'],
			),
			array(
				'name'  => __( 'Status', 'webtech-solutions-guided-shopping-assistant' ),
				'value' => $row['status'],
			),
		);

		/* The answers they gave, in their own words where they typed
			rather than tapped. Stored as JSON, exported readably —
			handing somebody their own data as a serialised blob is
			technically an export and practically a refusal. */
		$answers = json_decode( (string) $row['slots'], true );

		if ( is_array( $answers ) ) {
			foreach ( $answers as $key => $value ) {
				$items[] = array(
					'name'  => sprintf(
						/* translators: %s is the name of a question the assistant asked. */
						__( 'Answer: %s', 'webtech-solutions-guided-shopping-assistant' ),
						$key
					),
					'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
				);
			}
		}

		$export[] = array(
			'group_id'          => 'aisle-conversations',
			'group_label'       => __( 'Shopping assistant conversations', 'webtech-solutions-guided-shopping-assistant' ),
			'group_description' => __( 'Conversations you had with the shopping assistant on this store.', 'webtech-solutions-guided-shopping-assistant' ),
			'item_id'           => 'aisle-conversation-' . (int) $row['id'],
			'data'              => $items,
		);

		/* The messages themselves, as their own group. A transcript is
			the most personal thing here — it is what the customer
			actually said. */
		$said = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT role, content, created_at FROM {$messages} WHERE conversation_id = %d ORDER BY id ASC",
				(int) $row['id']
			),
			ARRAY_A
		);

		foreach ( (array) $said as $index => $line ) {

			$export[] = array(
				'group_id'          => 'aisle-messages',
				'group_label'       => __( 'Shopping assistant messages', 'webtech-solutions-guided-shopping-assistant' ),
				'group_description' => __( 'The messages exchanged in those conversations.', 'webtech-solutions-guided-shopping-assistant' ),
				'item_id'           => 'aisle-message-' . (int) $row['id'] . '-' . (int) $index,
				'data'              => array(
					array(
						'name'  => __( 'Sent', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $line['created_at'],
					),
					array(
						'name'  => __( 'From', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => 'user' === $line['role'] ? __( 'You', 'webtech-solutions-guided-shopping-assistant' ) : __( 'The assistant', 'webtech-solutions-guided-shopping-assistant' ),
					),
					array(
						'name'  => __( 'Message', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $line['content'],
					),
				),
			);
		}
	}

	/* Custom orders are found by their own email column, so they are
		exported whether or not the customer ever had an account. */
	if ( 1 === $page ) {

		$enquiries = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT order_number, customer_name, customer_email, contact, budget, details, status, created_at
				 FROM {$orders} WHERE customer_email = %s ORDER BY id ASC",
				$email
			),
			ARRAY_A
		);

		foreach ( (array) $enquiries as $enquiry ) {
			$export[] = array(
				'group_id'          => 'aisle-custom-orders',
				'group_label'       => __( 'Shopping assistant requests', 'webtech-solutions-guided-shopping-assistant' ),
				'group_description' => __( 'Requests you sent the store for something it did not stock.', 'webtech-solutions-guided-shopping-assistant' ),
				'item_id'           => 'aisle-custom-order-' . sanitize_key( $enquiry['order_number'] ),
				'data'              => array(
					array(
						'name'  => __( 'Reference', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['order_number'],
					),
					array(
						'name'  => __( 'Sent', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['created_at'],
					),
					array(
						'name'  => __( 'Name', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['customer_name'],
					),
					array(
						'name'  => __( 'Email', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['customer_email'],
					),
					array(
						'name'  => __( 'Contact', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['contact'],
					),
					array(
						'name'  => __( 'Budget', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['budget'],
					),
					array(
						'name'  => __( 'What they asked for', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['details'],
					),
					array(
						'name'  => __( 'Status', 'webtech-solutions-guided-shopping-assistant' ),
						'value' => $enquiry['status'],
					),
				),
			);
		}
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return array(
		'data' => $export,
		'done' => count( (array) $rows ) < AISLE_PRIVACY_PAGE,
	);
}

/**
 * Erase everything Aisle holds about an email address.
 *
 * Conversations and their messages are **deleted**: they are a record
 * of a shopping conversation and the store has no reason to keep one
 * after being asked not to.
 *
 * Custom orders are **anonymised rather than deleted**, and that is a
 * deliberate difference. An enquiry may be open — a merchant may be
 * mid-way through sourcing something — and destroying the row would
 * leave them with a commitment and no record it exists. Everything
 * identifying is cleared; the reference, the status and the fact of it
 * remain.
 *
 * @param string $email Email address.
 * @param int    $page  1-based page number.
 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
 */
function aisle_erase_personal_data( $email, $page = 1 ) {

	global $wpdb;

	$page     = max( 1, (int) $page );
	$removed  = false;
	$retained = false;
	$notes    = array();

	$conversations = $wpdb->prefix . 'aisle_conversations';
	$messages      = $wpdb->prefix . 'aisle_messages';
	$orders        = $wpdb->prefix . 'aisle_custom_orders';

	$ids = aisle_conversations_for_email( $email );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table names and the placeholder list are built here, never from input, and every value is bound. $slots holds one %d per conversation id, built from the same array that is passed as the replacements, so the two cannot diverge — and because the placeholders live inside $slots the sniff sees a prepare() with no literal placeholder at all. Same reasoning as includes/indexer.php.
	if ( $ids ) {

		$batch = array_slice( $ids, 0, AISLE_PRIVACY_PAGE );
		$slots = implode( ', ', array_fill( 0, count( $batch ), '%d' ) );

		/* Messages first. Deleting the conversations first would orphan
			every message rather than remove it, because nothing in this
			schema cascades. */
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$messages} WHERE conversation_id IN ( {$slots} )", $batch )
		);

		$gone = $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$conversations} WHERE id IN ( {$slots} )", $batch )
		);

		if ( $gone ) {
			$removed = true;
		}
	}

	if ( 1 === $page ) {

		$anonymised = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$orders}
				 SET customer_name = %s, customer_email = %s, contact = %s, details = %s
				 WHERE customer_email = %s",
				'',
				'',
				'',
				'',
				$email
			)
		);

		if ( $anonymised ) {
			$removed  = true;
			$retained = true;
			$notes[]  = __( 'Requests you sent the store have been stripped of your name, email address and message. The reference and status were kept so the store can close any request still open.', 'webtech-solutions-guided-shopping-assistant' );
		}
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	/*
	 * Said plainly rather than left as silence.
	 *
	 * A guest who only ever chatted is identified by a cookie value and
	 * nothing else — no column anywhere maps a session to an email
	 * address, so their transcript cannot be found by this request. A
	 * privacy tool that reports "done" without mentioning that is
	 * telling the person something untrue about what was erased.
	 */
	if ( ! $removed ) {
		$notes[] = __( 'Nothing was found for this email address. Conversations from customers who were not signed in are identified only by a browser cookie, so they cannot be looked up by email.', 'webtech-solutions-guided-shopping-assistant' );
	}

	return array(
		'items_removed'  => $removed,
		'items_retained' => $retained,
		'messages'       => $notes,
		'done'           => true,
	);
}

add_action( 'admin_init', 'aisle_privacy_policy_content' );

/**
 * Offer suggested privacy-policy text.
 *
 * WordPress collects this from plugins so a site owner can assemble an
 * accurate policy instead of guessing what each of their plugins does.
 * Aisle's answer is unusually short, and that is the product's whole
 * position: nothing leaves the server.
 *
 * @return void
 */
function aisle_privacy_policy_content() {

	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	$content = '<p>' . __( 'The shopping assistant stores the conversations customers have with it: the answers they give, the list it builds for them, and the messages they type. If a customer asks the store for something it does not stock, their name, email address and request are stored too.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>'
		. '<p>' . __( 'None of this is sent anywhere. The assistant makes no external requests, uses no third-party service, and no data leaves this server.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>'
		. '<p>' . __( 'Conversations from customers who are signed in can be exported and erased through the site\'s existing personal-data tools. Conversations from customers who were not signed in are identified only by a browser cookie and cannot be looked up by email address.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>';

	wp_add_privacy_policy_content( 'Webtech Solutions Guided Shopping Assistant', wp_kses_post( $content ) );
}
