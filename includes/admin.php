<?php
/**
 * Aisle — admin.
 *
 * Five screens: conversations, custom orders, the search test
 * bench, a needs-map editor so the assistant can be improved
 * without touching a file over SFTP, and settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The top-level menu slug.
 *
 * ## Why this is a screen's own slug and not `aisle`
 *
 * It was `aisle`, which is not a screen — so WordPress filled the gap.
 * `add_submenu_page()` creates a duplicate first entry, labelled with
 * the menu title, whenever the first submenu registered does not use
 * the parent slug:
 *
 *     if ( ! isset( $submenu[ $parent_slug ] ) && $menu_slug !== $parent_slug ) {
 *         $submenu[ $parent_slug ][0] = array_slice( $parent_menu, 0, 4 );
 *     }
 *
 * Setup was registered first, so every install got an "Aisle" entry
 * pointing at `page=aisle`, on top of the real screen that page
 * rendered. Dumped from the running menu, the Marketplace build was:
 *
 *     0  Aisle          -> aisle
 *     3  Custom Orders  -> aisle
 *
 * Two entries, one screen, and the first of them meaningless. The free
 * build had the same wart with different slugs: "Aisle" and
 * "Conversations" both rendering the conversations screen.
 *
 * There is no way to keep `aisle` as the parent *and* avoid this — the
 * parent slug always gets an entry, so it has to be a screen, and that
 * screen must not also be registered under a second slug. Setup is the
 * right one to be: it is the first thing a merchant needs and the only
 * screen that has to make sense before the plugin has done anything
 * (S-14), and making it the landing removes the build-dependent
 * `$landing` that existed only because Custom Orders is a Marketplace feature.
 *
 * Crew Store finding #13.
 *
 * @return string
 */
function aisle_menu_parent() {
	return 'aisle-setup';
}

/**
 * Send old `page=aisle` links to the menu that replaced them.
 *
 * `aisle` was the top-level slug for the whole of Part Two, so it is in
 * bookmarks and in the browser history of every install that has been
 * looked at — including Crew Store. Without this they land on "Sorry,
 * you are not allowed to access this page", which reads as the plugin
 * breaking rather than as a menu being tidied.
 *
 * @return void
 */
function aisle_admin_legacy_redirect() {

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which admin screen was requested, to redirect a bookmark. No state is changed.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

	if ( 'aisle' !== $page || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	wp_safe_redirect( admin_url( 'admin.php?page=' . aisle_menu_parent() ) );
	exit;
}
add_action( 'admin_init', 'aisle_admin_legacy_redirect' );

add_action( 'admin_menu', 'aisle_admin_menu' );
function aisle_admin_menu() {
	/*
	 * The menu title is the merchant's if they set one (S-32 white
	 * label). The slugs never change with it — they are in bookmarks,
	 * in the docs, and in every screen check in this file.
	 */
	$label  = aisle_menu_label();
	$parent = aisle_menu_parent();

	add_menu_page(
		$label,
		$label,
		'manage_woocommerce',
		$parent,
		'aisle_page_setup',
		'dashicons-format-chat',
		56
	);

	/*
	 * Setup, and it must be **registered first and on the parent slug**
	 * — that is the whole of the fix for #13. Register anything else
	 * first and WordPress inserts its own duplicate above it.
	 *
	 * It also sits first because it is the first thing a merchant needs
	 * and the only screen that has to make sense before the plugin has
	 * done anything (S-14), so the mechanics and the intent want the
	 * same thing here.
	 */
	add_submenu_page( $parent, __( 'Setup', 'webtech-solutions-guided-shopping-assistant' ), __( 'Setup', 'webtech-solutions-guided-shopping-assistant' ), 'manage_woocommerce', $parent, 'aisle_page_setup' );



	/* `aisle-chats` in both builds: two screens link to
		`page=aisle-chats` by name, so the slug is load-bearing. */
	add_submenu_page( $parent, __( 'Conversations', 'webtech-solutions-guided-shopping-assistant' ), __( 'Conversations', 'webtech-solutions-guided-shopping-assistant' ), 'manage_woocommerce', 'aisle-chats', 'aisle_page_chats' );
	add_submenu_page( $parent, __( 'Search Test', 'webtech-solutions-guided-shopping-assistant' ), __( 'Search Test', 'webtech-solutions-guided-shopping-assistant' ), 'manage_woocommerce', 'aisle-search', 'aisle_page_search' );
	add_submenu_page( $parent, __( 'Needs Map', 'webtech-solutions-guided-shopping-assistant' ), __( 'Needs Map', 'webtech-solutions-guided-shopping-assistant' ), 'manage_woocommerce', 'aisle-needs', 'aisle_page_needs' );

	/* Settings last, the way WordPress orders its own menus. Setup is
		what Aisle worked out from the catalogue; this is everything a
		merchant decides for themselves (S-18). */
	add_submenu_page( $parent, __( 'Settings', 'webtech-solutions-guided-shopping-assistant' ), __( 'Settings', 'webtech-solutions-guided-shopping-assistant' ), 'manage_woocommerce', 'aisle-settings', 'aisle_page_settings' );
}

function aisle_guard() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'webtech-solutions-guided-shopping-assistant' ) );
	}
}


/* ============================================================
	CUSTOM ORDERS
	============================================================ */



/* ============================================================
	CONVERSATIONS
	============================================================ */

function aisle_page_chats() {

	aisle_guard();

	global $wpdb;

	$c = $wpdb->prefix . 'aisle_conversations';
	$m = $wpdb->prefix . 'aisle_messages';
	/*
	 * No nonce because nothing is being changed. This is a read-only
	 * view, the page is already gated behind manage_woocommerce by
	 * aisle_guard(), and the value is cast to int before it reaches a
	 * prepared query. Requiring a nonce would only break bookmarking
	 * a transcript.
	 */
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view, capability-gated, value cast to int.
	$id = isset( $_GET['chat'] ) ? (int) $_GET['chat'] : 0;

	echo '<div class="wrap"><h1>' . esc_html__( 'Conversations', 'webtech-solutions-guided-shopping-assistant' ) . '</h1>';

	if ( $id ) {

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb->prefix, never from input; every value is bound. A table name cannot be a placeholder, which is the only reason these are interpolated.
		$conversation = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$c} WHERE id = %d", $id ), ARRAY_A );

		if ( ! $conversation ) {
			echo '<p>' . esc_html__( 'Not found.', 'webtech-solutions-guided-shopping-assistant' ) . '</p></div>';
			return;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb->prefix, never from input; every value is bound. A table name cannot be a placeholder, which is the only reason these are interpolated.
		$messages = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$m} WHERE conversation_id = %d ORDER BY id ASC", $id ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$user = $conversation['user_id'] ? get_userdata( $conversation['user_id'] ) : null;

		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=aisle-chats' ) ) . '">&larr; ' . esc_html__( 'All conversations', 'webtech-solutions-guided-shopping-assistant' ) . '</a></p>';
		echo '<p><strong>' . esc_html__( 'Customer:', 'webtech-solutions-guided-shopping-assistant' ) . '</strong> ' . esc_html( $user ? $user->display_name . ' (' . $user->user_email . ')' : __( 'Guest', 'webtech-solutions-guided-shopping-assistant' ) );
		echo ' &nbsp;·&nbsp; <strong>' . esc_html__( 'Started:', 'webtech-solutions-guided-shopping-assistant' ) . '</strong> ' . esc_html( $conversation['created_at'] ) . '</p>';

		echo '<div style="max-width:760px">';

		foreach ( $messages as $message ) {

			$mine = ( 'user' === $message['role'] );

			printf(
				'<div style="margin:0 0 10px;padding:11px 15px;border-radius:12px;%s"><div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;opacity:.6;margin-bottom:4px">%s · %s</div>%s</div>',
				$mine
					? 'background:#1B3A5C;color:#fff;margin-left:80px'
					: 'background:#fff;border:1px solid #EDEFF5;margin-right:80px',
				esc_html( $mine ? __( 'Customer', 'webtech-solutions-guided-shopping-assistant' ) : __( 'Assistant', 'webtech-solutions-guided-shopping-assistant' ) ),
				esc_html( mysql2date( 'j M Y H:i', $message['created_at'] ) ),
				nl2br( esc_html( $message['content'] ) )
			);
		}

		echo '</div></div>';
		return;
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb->prefix, never from input; every value is bound. A table name cannot be a placeholder, which is the only reason these are interpolated.
	$rows = $wpdb->get_results(
		"SELECT c.*, (SELECT COUNT(*) FROM {$m} WHERE conversation_id = c.id) AS turns
		 FROM {$c} c ORDER BY c.updated_at DESC LIMIT 200",
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( empty( $rows ) ) {
		echo '<p><em>' . esc_html__( 'No conversations yet.', 'webtech-solutions-guided-shopping-assistant' ) . '</em></p></div>';
		return;
	}

	$days = (int) aisle_config( 'transcript_days' );
	/* translators: %d is the number of days transcripts are kept before deletion. */
	echo '<p class="description">' . esc_html( sprintf( _n( 'Kept for %d day, then deleted automatically.', 'Kept for %d days, then deleted automatically.', $days, 'webtech-solutions-guided-shopping-assistant' ), $days ) ) . '</p>';

	/*
	 * What each conversation came to (M6, 1.0.15).
	 *
	 * The table said who, how many messages, how many products and when
	 * — and nothing about the outcome, which is the one thing a merchant
	 * opens this screen to learn. "List value" is what the list is worth
	 * at today's prices; "Added to cart" is how many of its products the
	 * shopper put in the cart from the assistant. Whether the order was
	 * then paid for is the Pro analytics' job, which matches orders.
	 *
	 * Every product the lists name is loaded in one go first, so pricing
	 * two hundred lists is a handful of queries rather than one per line.
	 */
	$lists = array();
	$ids   = array();

	foreach ( $rows as $row ) {

		$entries = json_decode( (string) $row['list'], true );

		$lists[ (int) $row['id'] ] = is_array( $entries ) ? $entries : array();

		foreach ( $lists[ (int) $row['id'] ] as $entry ) {
			$ids[] = isset( $entry['product_id'] ) ? (int) $entry['product_id'] : 0;
			$ids[] = isset( $entry['variation_id'] ) ? (int) $entry['variation_id'] : 0;
		}
	}

	$ids = array_values( array_filter( array_unique( $ids ) ) );

	if ( $ids ) {
		_prime_post_caches( $ids, false, true );
	}

	echo '<table class="widefat striped"><thead><tr>';
	echo '<th style="width:70px">' . esc_html__( 'ID', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
		. '<th style="width:200px">' . esc_html__( 'Customer', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
		. '<th style="width:90px">' . esc_html__( 'Messages', 'webtech-solutions-guided-shopping-assistant' ) . '</th>';
	echo '<th style="width:80px">' . esc_html__( 'On list', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
		. '<th style="width:120px">' . esc_html__( 'List value', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
		. '<th style="width:130px">' . esc_html__( 'Added to cart', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
		. '<th style="width:160px">' . esc_html__( 'Last active', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
		. '<th style="width:90px"></th>';
	echo '</tr></thead><tbody>';

	foreach ( $rows as $row ) {

		$user    = $row['user_id'] ? get_userdata( $row['user_id'] ) : null;
		$entries = $lists[ (int) $row['id'] ];
		$added   = 0;

		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['added'] ) ) {
				++$added;
			}
		}

		$value = $entries ? aisle_list_cost( $entries ) : 0.0;

		if ( ! $entries ) {
			$carted = '—';
		} elseif ( $added === count( $entries ) ) {
			$carted = __( 'All of it', 'webtech-solutions-guided-shopping-assistant' );
		} elseif ( 0 === $added ) {
			$carted = __( 'None yet', 'webtech-solutions-guided-shopping-assistant' );
		} else {
			$carted = sprintf(
				/* translators: 1: products added to the cart, 2: products on the list. */
				__( '%1$d of %2$d', 'webtech-solutions-guided-shopping-assistant' ),
				$added,
				count( $entries )
			);
		}

		printf(
			'<tr><td>%d</td><td>%s</td><td>%d</td><td>%d</td><td>%s</td><td>%s</td><td>%s</td><td><a class="button button-small" href="%s">%s</a></td></tr>',
			(int) $row['id'],
			esc_html( $user ? $user->display_name : __( 'Guest', 'webtech-solutions-guided-shopping-assistant' ) ),
			(int) $row['turns'],
			count( $entries ),
			esc_html( $entries ? aisle_money( $value ) : '—' ),
			esc_html( $carted ),
			esc_html( mysql2date( 'j M Y H:i', $row['updated_at'] ) ),
			esc_url( admin_url( 'admin.php?page=aisle-chats&chat=' . (int) $row['id'] ) ),
			esc_html__( 'Read', 'webtech-solutions-guided-shopping-assistant' )
		);
	}

	echo '</tbody></table></div>';
}


/* ============================================================
	SEARCH TEST
	============================================================ */

function aisle_page_search() {

	aisle_guard();

	$query  = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
	$cat    = isset( $_POST['cat'] ) ? sanitize_title( wp_unslash( $_POST['cat'] ) ) : '';
	$gender = isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( $_POST['gender'] ) ) : '';
	$max    = isset( $_POST['max'] ) ? (float) $_POST['max'] : 0;
	$search = null;

	if ( isset( $_POST['aisle_go'] ) && check_admin_referer( 'aisle_go' ) ) {
		$search = aisle_search(
			array(
				'query'     => $query,
				'cats'      => $cat ? array( $cat ) : array(),
				'gender'    => $gender,
				'max_price' => $max,
				'limit'     => 25,
			)
		);
	}

	echo '<div class="wrap"><h1>' . esc_html__( 'Search Test', 'webtech-solutions-guided-shopping-assistant' ) . '</h1>';

	/*
	 * One line of status, and where to act on it (1.0.15).
	 *
	 * The index status and the main Rebuild button used to live here,
	 * and the list of searches that found nothing was printed here as
	 * well as on Needs Map. A new merchant met neither: Setup, the first
	 * screen, had no status and its Build button was at the bottom of a
	 * page about categories. Both moved to where they are acted on —
	 * the index to the top of Setup, the log to Needs Map.
	 */
	$aisle_built = aisle_index_built_at();

	echo '<p class="description">' . esc_html(
		sprintf(
			/* translators: 1: a number of products, 2: a date and time, or "never". */
			__( 'The search index holds %1$s products, last built %2$s.', 'webtech-solutions-guided-shopping-assistant' ),
			number_format_i18n( (int) get_option( 'aisle_index_products', 0 ) ),
			$aisle_built ? mysql2date( 'j M Y H:i', $aisle_built ) : __( 'never', 'webtech-solutions-guided-shopping-assistant' )
		)
	) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . aisle_menu_parent() ) ) . '">' . esc_html__( 'Build or rebuild it on the Setup screen.', 'webtech-solutions-guided-shopping-assistant' ) . '</a></p>';

	echo '<h2>' . esc_html__( 'Try a query', 'webtech-solutions-guided-shopping-assistant' ) . '</h2>';
	echo '<p class="description">' . esc_html__( 'Type what a customer would type. Category, gender and price are the filters the assistant applies after asking its questions.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>';

	echo '<form method="post">';
	wp_nonce_field( 'aisle_go' );
	echo '<p><input type="text" name="q" value="' . esc_attr( $query ) . '" placeholder="' . esc_attr__( 'something for sunburn and a razor', 'webtech-solutions-guided-shopping-assistant' ) . '" style="width:440px"></p>';

	echo '<p><select name="cat"><option value="">' . esc_html__( 'Any category', 'webtech-solutions-guided-shopping-assistant' ) . '</option>';
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
		)
	);
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $term->slug ), selected( $cat, $term->slug, false ), esc_html( $term->name ) );
		}
	}
	echo '</select> ';

	echo '<select name="gender">';
	$genders = array(
		''      => __( 'Any gender', 'webtech-solutions-guided-shopping-assistant' ),
		'men'   => __( 'For men', 'webtech-solutions-guided-shopping-assistant' ),
		'women' => __( 'For women', 'webtech-solutions-guided-shopping-assistant' ),
	);

	foreach ( $genders as $value => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $gender, $value, false ), esc_html( $label ) );
	}
	echo '</select> ';

	echo '<input type="number" name="max" step="0.01" min="0" value="' . esc_attr( $max ? $max : '' ) . '" placeholder="' . esc_attr__( 'Max price', 'webtech-solutions-guided-shopping-assistant' ) . '" style="width:120px"> ';
	echo '<button class="button button-primary" name="aisle_go" value="1">' . esc_html__( 'Search', 'webtech-solutions-guided-shopping-assistant' ) . '</button></p></form>';

	if ( $search ) {

		if ( 'index_empty' === $search['error'] ) {

			echo '<div class="notice notice-error"><p>' . esc_html__( 'The index is empty. Build it on the Setup screen.', 'webtech-solutions-guided-shopping-assistant' ) . '</p></div>';

		} else {

			echo '<p><strong>' . esc_html__( 'Needs-map entries matched:', 'webtech-solutions-guided-shopping-assistant' ) . '</strong> ' . ( $search['matched'] ? esc_html( implode( ', ', $search['matched'] ) ) : '<em>' . esc_html__( 'none', 'webtech-solutions-guided-shopping-assistant' ) . '</em>' ) . '</p>';
			echo '<p><strong>' . esc_html__( 'Words searched:', 'webtech-solutions-guided-shopping-assistant' ) . '</strong> <code>' . esc_html( implode( ' ', $search['terms'] ) ) . '</code></p>';

			if ( empty( $search['results'] ) ) {

				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nothing matched. It has been added to the list on the Needs Map screen, where you can map it to products you stock.', 'webtech-solutions-guided-shopping-assistant' ) . '</p></div>';

			} else {

				echo '<table class="widefat striped"><thead><tr>'
					. '<th style="width:70px">' . esc_html__( 'Score', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
					. '<th>' . esc_html__( 'Product', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
					. '<th style="width:110px">' . esc_html__( 'Price', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
					. '<th style="width:70px">' . esc_html__( 'ID', 'webtech-solutions-guided-shopping-assistant' ) . '</th></tr></thead><tbody>';

				foreach ( $search['results'] as $row ) {
					printf(
						'<tr><td>%s</td><td><a href="%s" target="_blank">%s</a></td><td>%s</td><td>%d</td></tr>',
						esc_html( number_format( $row['score'], 2 ) ),
						esc_url( $row['permalink'] ),
						esc_html( $row['name'] ),
						esc_html( wp_strip_all_tags( wc_price( $row['price'] ) ) ),
						(int) $row['product_id']
					);
				}

				echo '</tbody></table>';
			}
		}
	}

	echo '</div>';
}


/* ============================================================
	NEEDS MAP EDITOR
	Additions here sit on top of the file, so the assistant can be
	improved without SFTP.
	============================================================ */

function aisle_page_needs() {

	aisle_guard();

	$notice = '';
	$extra  = get_option( 'aisle_needs_extra', array() );

	if ( ! is_array( $extra ) ) {
		$extra = array();
	}

	if ( isset( $_POST['aisle_add'] ) && check_admin_referer( 'aisle_needs' ) ) {

		/* Each field is guarded individually. The nonce proves the
			request came from this form; it does not prove every field
			arrived. A hand-built POST, or a browser that omits an
			empty input, leaves gaps — and on PHP 8 an unguarded read
			is "Warning: Undefined array key", which prints straight
			into the admin page when WP_DEBUG_DISPLAY is on. */
		$phrase = isset( $_POST['phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['phrase'] ) ) : '';
		$terms  = isset( $_POST['terms'] ) ? sanitize_text_field( wp_unslash( $_POST['terms'] ) ) : '';

		/* A picker since 1.0.15, so this is a list of slugs rather than
			text the merchant typed. Merchants know their categories by
			name; the old slug field asked them for an identifier they had
			never had reason to see. */
		$cats = isset( $_POST['cats'] ) ? array_map( 'sanitize_title', (array) wp_unslash( $_POST['cats'] ) ) : array();

		$phrase = strtolower( trim( $phrase ) );

		if ( '' === $phrase ) {

			$notice = __( 'Give it a phrase first.', 'webtech-solutions-guided-shopping-assistant' );

		} else {

			/* Through the one write path, so a hand-written entry and
				one adopted from the queue are shaped the same way. */
			$written = aisle_needs_extra_add(
				$phrase,
				explode( ',', $terms ),
				$cats
			);

			if ( is_wp_error( $written ) ) {
				$notice = $written->get_error_message();
			} else {
				$extra  = get_option( 'aisle_needs_extra', array() );
				$notice = __( 'Added. Try it on the Search Test page.', 'webtech-solutions-guided-shopping-assistant' );
			}
		}
	}

	/*
	 * The queue actions (S-31).
	 *
	 * Adopting uses the suggestion the screen showed rather than
	 * recomputing it, so what the merchant clicked is what gets saved
	 * even if the catalogue changed between the page render and the
	 * click.
	 */
	if ( isset( $_POST['aisle_adopt'] ) && check_admin_referer( 'aisle_needs' ) ) {

		$phrase = sanitize_text_field( wp_unslash( $_POST['aisle_adopt'] ) );

		$terms = isset( $_POST['suggest_terms'] )
			? array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['suggest_terms'] ) ) ) ) )
			: null;

		$cats = isset( $_POST['suggest_cats'] )
			? array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['suggest_cats'] ) ) ) ) )
			: null;

		$adopted = aisle_adopt_unmatched( $phrase, $terms, $cats );

		if ( is_wp_error( $adopted ) ) {
			$notice = $adopted->get_error_message();
		} else {
			$extra  = get_option( 'aisle_needs_extra', array() );
			$notice = sprintf(
				/* translators: 1: the phrase mapped, 2: the search words it now maps to. */
				__( '"%1$s" now maps to %2$s. The next customer who types it will find something.', 'webtech-solutions-guided-shopping-assistant' ),
				$adopted['phrase'],
				implode( ', ', $adopted['terms'] )
			);
		}
	}

	if ( isset( $_POST['aisle_dismiss'] ) && check_admin_referer( 'aisle_needs' ) ) {

		$phrase = sanitize_text_field( wp_unslash( $_POST['aisle_dismiss'] ) );

		aisle_forget_unmatched( $phrase );

		$notice = sprintf(
			/* translators: %s is the phrase removed from the queue. */
			__( '"%s" removed from the list. It will come back if customers keep asking.', 'webtech-solutions-guided-shopping-assistant' ),
			$phrase
		);
	}

	/* Moved here from Search Test in 1.0.15, with the log itself: the
		list of searches that found nothing is acted on on this screen,
		so it is shown and cleared on this screen and nowhere else. */
	if ( isset( $_POST['aisle_clear_log'] ) && check_admin_referer( 'aisle_needs' ) ) {
		update_option( 'aisle_unmatched', array(), false );
		$notice = __( 'The list of searches that found nothing has been cleared.', 'webtech-solutions-guided-shopping-assistant' );
	}

	if ( isset( $_POST['aisle_delete'] ) && check_admin_referer( 'aisle_needs' ) ) {
		$phrase = strtolower( trim( sanitize_text_field( wp_unslash( $_POST['aisle_delete'] ) ) ) );
		unset( $extra[ $phrase ] );
		update_option( 'aisle_needs_extra', $extra, false );
		$notice = __( 'Removed.', 'webtech-solutions-guided-shopping-assistant' );
	}

	echo '<div class="wrap"><h1>' . esc_html__( 'Needs Map', 'webtech-solutions-guided-shopping-assistant' ) . '</h1>';

	if ( $notice ) {
		echo '<div class="notice notice-success"><p>' . esc_html( $notice ) . '</p></div>';
	}

	echo '<p class="description" style="max-width:46em">' . esc_html__( 'Links what a customer types to what your shop stocks. The assistant already knows a set of everyday phrases; anything added here sits on top of them. The searches that found nothing are listed first — add an entry for whatever keeps coming up.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>';

	/* ---------- the queue (S-31) ---------- */

	$aisle_queue = aisle_unmatched_queue( 15 );

	echo '<h2 style="margin-top:24px">' . esc_html__( 'Customers asked for these and found nothing', 'webtech-solutions-guided-shopping-assistant' ) . '</h2>';

	if ( empty( $aisle_queue ) ) {

		echo '<p class="description">' . esc_html__( 'Nothing waiting. Every search so far has found something.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>';

	} else {

		echo '<p class="description" style="max-width:46em">' . esc_html__( 'Most-asked first. Where something in your own catalogue looks like a match, the assistant suggests it — accept it and the next customer who types that phrase finds it. Where nothing does, that is usually a product worth stocking rather than a word worth teaching.', 'webtech-solutions-guided-shopping-assistant' ) . '</p>';

		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
		echo '<th>' . esc_html__( 'They asked for', 'webtech-solutions-guided-shopping-assistant' ) . '</th>';
		echo '<th style="width:6em">' . esc_html__( 'Times', 'webtech-solutions-guided-shopping-assistant' ) . '</th>';
		echo '<th>' . esc_html__( 'Suggested mapping', 'webtech-solutions-guided-shopping-assistant' ) . '</th>';
		echo '<th style="width:16em">' . esc_html__( 'Action', 'webtech-solutions-guided-shopping-assistant' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $aisle_queue as $aisle_item ) {

			echo '<tr>';
			echo '<td><strong>' . esc_html( $aisle_item['query'] ) . '</strong><br><span class="description">' . esc_html( $aisle_item['last'] ) . '</span></td>';
			echo '<td>' . esc_html( number_format_i18n( $aisle_item['count'] ) ) . '</td>';

			echo '<td>';

			if ( $aisle_item['terms'] ) {
				echo '<code>' . esc_html( implode( ', ', $aisle_item['terms'] ) ) . '</code>';
				if ( $aisle_item['cats'] ) {

					$aisle_named = array();

					foreach ( $aisle_item['cats'] as $aisle_slug ) {
						$aisle_term    = get_term_by( 'slug', $aisle_slug, 'product_cat' );
						$aisle_named[] = $aisle_term ? $aisle_term->name : $aisle_slug;
					}

					echo '<br><span class="description">' . esc_html__( 'in', 'webtech-solutions-guided-shopping-assistant' ) . ' ' . esc_html( implode( ', ', $aisle_named ) ) . '</span>';
				}
			} else {
				echo '<span class="description">' . esc_html__( 'Nothing in your catalogue looks like this.', 'webtech-solutions-guided-shopping-assistant' ) . '</span>';
			}

			echo '</td><td>';

			echo '<form method="post" style="display:inline">';
			wp_nonce_field( 'aisle_needs' );
			echo '<input type="hidden" name="suggest_terms" value="' . esc_attr( implode( ', ', $aisle_item['terms'] ) ) . '">';
			echo '<input type="hidden" name="suggest_cats" value="' . esc_attr( implode( ', ', $aisle_item['cats'] ) ) . '">';

			if ( $aisle_item['terms'] || $aisle_item['cats'] ) {
				echo '<button class="button button-primary" name="aisle_adopt" value="' . esc_attr( $aisle_item['query'] ) . '">' . esc_html__( 'Add mapping', 'webtech-solutions-guided-shopping-assistant' ) . '</button> ';
			}

			echo '<button class="button" name="aisle_dismiss" value="' . esc_attr( $aisle_item['query'] ) . '">' . esc_html__( 'Not stocking it', 'webtech-solutions-guided-shopping-assistant' ) . '</button>';
			echo '</form>';

			echo '</td></tr>';
		}

		echo '</tbody></table>';

		echo '<form method="post" style="margin-top:12px">';
		wp_nonce_field( 'aisle_needs' );
		echo '<button class="button" name="aisle_clear_log" value="1">' . esc_html__( 'Clear this list', 'webtech-solutions-guided-shopping-assistant' ) . '</button> ';
		echo '<span class="description">' . esc_html__( 'Starts the count again. Nothing else is changed.', 'webtech-solutions-guided-shopping-assistant' ) . '</span>';
		echo '</form>';
	}

	echo '<h2 style="margin-top:28px">' . esc_html__( 'Add an entry', 'webtech-solutions-guided-shopping-assistant' ) . '</h2>';

	/*
	 * State the allowance before it is spent, not after (S-32). A
	 * merchant who fills in three fields and is then told there was no
	 * room has been wasted; one who can see the count decides whether
	 * to delete an entry first.
	 */

	echo '<form method="post">';
	wp_nonce_field( 'aisle_needs' );
	echo '<table class="form-table"><tbody>';

	/*
	 * Examples that are true of any shop (1.0.15).
	 *
	 * Until 1.0.15 the help under "Search words" said "Spanish words are
	 * worth adding — the catalogue carries them", and the placeholder
	 * suggested a Spanish word. That is true of the first store this was
	 * built for and of nowhere else, and it shipped to every store on
	 * WordPress.org.
	 */
	echo '<tr><th><label for="phrase">' . esc_html__( 'Phrase', 'webtech-solutions-guided-shopping-assistant' ) . '</label></th><td>'
		. '<input id="phrase" name="phrase" class="regular-text" placeholder="' . esc_attr__( 'mosquito bites', 'webtech-solutions-guided-shopping-assistant' ) . '">'
		. '<p class="description">' . esc_html__( 'What the customer types. Matched anywhere in their message, whatever the capitals.', 'webtech-solutions-guided-shopping-assistant' ) . '</p></td></tr>';

	echo '<tr><th><label for="terms">' . esc_html__( 'Search words', 'webtech-solutions-guided-shopping-assistant' ) . '</label></th><td>'
		. '<input id="terms" name="terms" class="large-text" placeholder="' . esc_attr__( 'insect repellent, bite cream', 'webtech-solutions-guided-shopping-assistant' ) . '">'
		. '<p class="description">' . esc_html__( 'Comma separated. Use the words your own product names and descriptions use — those are what the search can find.', 'webtech-solutions-guided-shopping-assistant' ) . '</p></td></tr>';

	$aisle_choices = aisle_category_choices();

	echo '<tr><th>' . esc_html__( 'Categories', 'webtech-solutions-guided-shopping-assistant' ) . '</th><td>';

	if ( $aisle_choices ) {

		/* A scrolling box of checkboxes rather than a multiple select:
			a multiple select needs Ctrl held down to choose a second
			category, and one careless click without it silently drops
			everything chosen so far. */
		echo '<fieldset class="aisle-catpick" style="max-width:32em;max-height:15em;overflow:auto;border:1px solid #c3c4c7;border-radius:4px;background:#fff;padding:6px 10px">';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Categories', 'webtech-solutions-guided-shopping-assistant' ) . '</legend>';

		foreach ( $aisle_choices as $aisle_slug => $aisle_choice ) {
			printf(
				/* Padding, not margin: wp-admin sets every label margin inside
					a form table with !important, which flattened the tree. */
				'<label style="display:block;padding-left:%dpx"><input type="checkbox" name="cats[]" value="%s"> %s</label>',
				(int) ( $aisle_choice['depth'] * 18 ),
				esc_attr( $aisle_slug ),
				esc_html( $aisle_choice['name'] )
			);
		}

		echo '</fieldset>';
	} else {
		echo '<p><em>' . esc_html__( 'Your shop has no product categories yet.', 'webtech-solutions-guided-shopping-assistant' ) . '</em></p>';
	}

	echo '<p class="description">' . esc_html__( 'Optional. When chosen, only products in these categories match. Choosing a category includes everything inside it.', 'webtech-solutions-guided-shopping-assistant' ) . '</p></td></tr>';

	echo '</tbody></table>';
	echo '<p><button class="button button-primary" name="aisle_add" value="1">' . esc_html__( 'Add entry', 'webtech-solutions-guided-shopping-assistant' ) . '</button></p></form>';

	echo '<h2 style="margin-top:28px">' . esc_html__( 'Your additions', 'webtech-solutions-guided-shopping-assistant' ) . '</h2>';

	if ( empty( $extra ) ) {

		$aisle_base = count( aisle_needs_map_base() );

		echo '<p><em>' . esc_html(
			sprintf(
				/* translators: %d is the number of phrases the assistant ships with. */
				_n( 'None yet. The %d phrase the assistant ships with is still active.', 'None yet. The %d phrases the assistant ships with are still active.', $aisle_base, 'webtech-solutions-guided-shopping-assistant' ),
				$aisle_base
			)
		) . '</em></p>';

	} else {

		$aisle_names = aisle_category_choices();

		echo '<table class="widefat striped" style="max-width:900px"><thead><tr>'
			. '<th style="width:200px">' . esc_html__( 'Phrase', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
			. '<th>' . esc_html__( 'Search words', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
			. '<th style="width:220px">' . esc_html__( 'Categories', 'webtech-solutions-guided-shopping-assistant' ) . '</th>'
			. '<th style="width:90px"></th></tr></thead><tbody>';

		foreach ( $extra as $phrase => $entry ) {

			/* Shown by name. A category deleted since keeps its slug, so
				the row still says what it was written against. */
			$aisle_shown = array();

			foreach ( (array) $entry['cats'] as $aisle_slug ) {
				$aisle_shown[] = isset( $aisle_names[ $aisle_slug ] ) ? $aisle_names[ $aisle_slug ]['name'] : $aisle_slug;
			}

			echo '<tr><td><strong>' . esc_html( $phrase ) . '</strong></td>';
			echo '<td>' . esc_html( implode( ', ', (array) $entry['terms'] ) ) . '</td>';
			echo '<td>' . esc_html( implode( ', ', $aisle_shown ) ) . '</td>';
			echo '<td><form method="post">';
			wp_nonce_field( 'aisle_needs' );
			echo '<button class="button button-small" name="aisle_delete" value="' . esc_attr( $phrase ) . '">' . esc_html__( 'Remove', 'webtech-solutions-guided-shopping-assistant' ) . '</button>';
			echo '</form></td></tr>';
		}

		echo '</tbody></table>';
	}

	echo '</div>';
}

/**
 * Every product category, parents before their children, for a picker.
 *
 * Empty categories are included: a merchant writing a Needs Map entry
 * may be getting ready for stock that has not arrived yet.
 *
 * @return array<string,array{name:string,depth:int}> Keyed by slug.
 */
function aisle_category_choices() {

	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);

	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}

	$children = array();

	foreach ( $terms as $term ) {
		$children[ (int) $term->parent ][] = $term;
	}

	$out  = array();
	$walk = static function ( $parent_id, $depth ) use ( &$walk, &$out, $children ) {

		if ( empty( $children[ $parent_id ] ) ) {
			return;
		}

		foreach ( $children[ $parent_id ] as $term ) {
			$out[ $term->slug ] = array(
				'name'  => $term->name,
				'depth' => $depth,
			);
			$walk( (int) $term->term_id, $depth + 1 );
		}
	};

	$walk( 0, 0 );

	/* A category whose parent is not in the list — a parent in the
		trash — still has to be choosable, so it goes at the end. */
	foreach ( $terms as $term ) {
		if ( ! isset( $out[ $term->slug ] ) ) {
			$out[ $term->slug ] = array(
				'name'  => $term->name,
				'depth' => 0,
			);
		}
	}

	return $out;
}

add_action( 'after_plugin_row_' . plugin_basename( AISLE_FILE ), 'aisle_setup_row', 10, 3 );

/**
 * One line under the plugin's own row on the Plugins screen, until the
 * assistant is live and its Setup screen has been seen (D6, 1.0.15).
 *
 * Activation lands the merchant on the Plugins screen, and nothing there
 * used to say that the assistant could not search — and, since 1.0.15,
 * stays hidden from shoppers — until its index was built. This says
 * what is happening and where to look, and stops once both are settled.
 *
 * A row under the plugin rather than an admin notice, the way WordPress
 * shows an update: it is about this plugin, so it sits beside it, and
 * the one notice this plugin allows itself (S-32's budget) stays the
 * only one.
 *
 * @param string $file   Plugin basename.
 * @param array  $data   Plugin header data.
 * @param string $status Plugins-screen filter in use.
 * @return void
 */
function aisle_setup_row( $file = '', $data = array(), $status = '' ) {

	unset( $data, $status );

	if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'aisle_storefront_ready' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability for running a shop.
		return;
	}

	$ready = aisle_storefront_ready();

	if ( $ready && get_option( 'aisle_setup_seen' ) ) {
		return;
	}

	$progress = aisle_index_progress();

	if ( ! $ready && 'running' === $progress['state'] ) {

		$class = 'notice-info';
		$text  = sprintf(
			/* translators: 1: products read so far, 2: products in the catalogue. */
			__( 'Reading your catalogue in the background — %1$s of %2$s products so far. The assistant appears on your store as soon as it finishes.', 'webtech-solutions-guided-shopping-assistant' ),
			number_format_i18n( (int) $progress['done'] ),
			number_format_i18n( (int) $progress['total'] )
		);

	} elseif ( ! $ready ) {

		$class = 'notice-warning';
		$text  = __( 'The assistant has not read your catalogue yet, so shoppers cannot see it. Build its search index on the Setup screen — it takes a few seconds per hundred products.', 'webtech-solutions-guided-shopping-assistant' );

	} else {

		$class = 'notice-success';
		$text  = __( 'The assistant is live on your store. Check the categories it offers your shoppers on its Setup screen.', 'webtech-solutions-guided-shopping-assistant' );
	}

	$columns = 4;

	if ( function_exists( '_get_list_table' ) ) {
		$table = _get_list_table( 'WP_Plugins_List_Table', array( 'screen' => get_current_screen() ) );

		if ( $table ) {
			$columns = (int) $table->get_column_count();
		}
	}

	printf(
		'<tr class="plugin-update-tr%1$s"><td colspan="%2$d" class="plugin-update colspanchange"><div class="notice inline %3$s notice-alt"><p>%4$s <a href="%5$s">%6$s</a></p></div></td></tr>',
		is_plugin_active( $file ) ? ' active' : '',
		(int) $columns,
		esc_attr( $class ),
		esc_html( $text ),
		esc_url( admin_url( 'admin.php?page=' . aisle_menu_parent() ) ),
		esc_html__( 'Open Setup', 'webtech-solutions-guided-shopping-assistant' )
	);
}
