<?php
/**
 * Everything the plugin does, loaded by the main file once it has decided
 * that this copy is the one to run (1.0.16).
 *
 * This was the body of aisle-guided-shopping.php until 1.0.16. It moved
 * because the free build and Pro now live in different folders and can be
 * installed side by side, and only one copy may run: the main file decides
 * that before anything is declared. PHP declares a file's top-level
 * functions when it compiles the file, before any `return` in it runs, so a
 * guard sharing a file with these functions could never have prevented a
 * second copy's "Cannot redeclare" fatal error. See ONE COPY AT A TIME in
 * the main file.
 *
 * The move rewrote nothing: the same code, in the same order.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ============================================================
	SETTINGS
	Optional overrides in wp-config.php. Nothing here is secret —
	there is no third party to authenticate with.
	============================================================ */

function aisle_config( $key ) {

	$map = array(
		'custom_order_email' => 'AISLE_CUSTOM_ORDER_EMAIL',
		'transcript_days'    => 'AISLE_TRANSCRIPT_DAYS',
		'max_per_ip_hour'    => 'AISLE_MAX_PER_IP_HOUR',
		'max_per_session'    => 'AISLE_MAX_PER_SESSION',
	);

	/*
	 * The store's own admin address, not a hardcoded one — this plugin
	 * ships to other people's stores. Override in wp-config.php with
	 * AISLE_CUSTOM_ORDER_EMAIL.
	 *
	 * The merchant's own setting comes first (#6). It used to be
	 * reachable only through the constant, so a shop wanting these
	 * notifications anywhere other than the WordPress admin address had
	 * to edit wp-config.php — which for a Marketplace product means it
	 * was not really settable, the same conclusion S-18 reached about
	 * the question sequence.
	 */
	$chosen = trim( (string) get_option( 'aisle_custom_order_email', '' ) );

	$defaults = array(
		'custom_order_email' => '' !== $chosen ? $chosen : get_option( 'admin_email' ),
		'transcript_days'    => 365,
		'max_per_ip_hour'    => 200,
		'max_per_session'    => 150,
	);

	if ( isset( $map[ $key ] ) && defined( $map[ $key ] ) ) {
		return constant( $map[ $key ] );
	}

	return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
}

/**
 * The merchant's say over how the assistant behaves (M8, 1.0.15).
 *
 * Every one of these was fixed in the code until 1.0.15, and each
 * default below is exactly the value that was fixed, so a store that
 * never opens Settings behaves as it always has:
 *
 * - `where`       'all' pages, or 'shop' — WooCommerce's own pages only.
 * - `phones`      1 to show the bubble on phones, 0 to leave them alone.
 * - `opening`     The first thing the assistant says; '' for the default.
 * - `line_max`    The most of one product the list proposes (was 6).
 * - `list_max`    The most products the budget fill adds (was 14).
 * - `group_small` How many people "2 to 5 of us" is taken to be (was 3).
 * - `group_large` How many "6 or more" is taken to be (was 8).
 *
 * Clamped here on the way out rather than trusted from the option, so a
 * value written by hand or by an older version cannot reach the list
 * builder out of range.
 *
 * @return array{where:string,phones:int,opening:string,line_max:int,list_max:int,group_small:int,group_large:int}
 */
function aisle_behaviour() {

	$defaults = array(
		'where'       => 'all',
		'phones'      => 1,
		'opening'     => '',
		'line_max'    => 6,
		'list_max'    => 14,
		'group_small' => 3,
		'group_large' => 8,
	);

	$stored = get_option( 'aisle_behaviour', array() );
	$out    = array_merge( $defaults, is_array( $stored ) ? array_intersect_key( $stored, $defaults ) : array() );

	$out['where']       = in_array( $out['where'], array( 'all', 'shop' ), true ) ? $out['where'] : 'all';
	$out['phones']      = empty( $out['phones'] ) ? 0 : 1;
	$out['opening']     = trim( sanitize_textarea_field( (string) $out['opening'] ) );
	$out['line_max']    = max( 1, min( 99, (int) $out['line_max'] ) );
	$out['list_max']    = max( 4, min( 30, (int) $out['list_max'] ) );
	$out['group_small'] = max( 2, min( 5, (int) $out['group_small'] ) );
	$out['group_large'] = max( 6, min( 50, (int) $out['group_large'] ) );

	return $out;
}

/* Ready once the search index has been built. */
function aisle_is_ready() {
	return aisle_index_count() > 0;
}

/**
 * A UTC datetime, expressed in the site's own timezone.
 *
 * ## Why this exists
 *
 * Aisle writes two kinds of timestamp and they are not the same kind.
 *
 * - `aisle_attribution.created_at` is written with
 *   `current_time( 'mysql', true )` — **UTC**.
 * - `aisle_conversations.created_at` and `updated_at`, and
 *   `aisle_messages.created_at`, are written with
 *   `current_time( 'mysql' )` — **the site's local time**.
 *
 * `aisle_month_bounds()` returns UTC, correctly and deliberately. Three
 * queries in `includes/analytics.php` were handing those UTC bounds to
 * the *conversations* table, and the retention purge was comparing a
 * `gmdate()` cutoff against a local `updated_at`.
 *
 * On a store in UTC that is harmless, which is exactly why it survived:
 * **wp-env runs at UTC+0, so `current_time( 'mysql' )` and
 * `current_time( 'mysql', true )` return the identical string and no
 * gate could ever have told them apart.** On a shop in Auckland it
 * moves thirteen hours of conversations into the wrong month — and the
 * conversion rate is a fraction whose numerator came from attribution
 * (UTC) and whose denominator came from conversations (local), so the
 * two halves were being measured over different months.
 *
 * Converting the bound is the non-destructive half of the fix: the
 * stored rows keep the meaning they were written with, and the admin
 * screens that display them keep showing local time.
 *
 * @param string $utc MySQL datetime in UTC.
 * @return string MySQL datetime in the site's timezone.
 */
function aisle_utc_to_site( $utc ) {

	try {
		$moment = new DateTimeImmutable( (string) $utc, new DateTimeZone( 'UTC' ) );
	} catch ( Exception $e ) {
		return (string) $utc;
	}

	return $moment->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
}


/* ============================================================
	INCLUDES
	============================================================ */

/* First, because everything below may ask it what this build is (S-32). */
require_once AISLE_DIR . 'includes/gating.php';

require_once AISLE_DIR . 'includes/needs-map.php';
require_once AISLE_DIR . 'includes/packs.php';
require_once AISLE_DIR . 'includes/products.php';
require_once AISLE_DIR . 'includes/search.php';
require_once AISLE_DIR . 'includes/indexer.php';
/* Learned from the catalogue at index build (#8). After the indexer,
	because that is what it reads. */
require_once AISLE_DIR . 'includes/vocabulary.php';
require_once AISLE_DIR . 'includes/catalog.php';
require_once AISLE_DIR . 'includes/questions.php';
require_once AISLE_DIR . 'includes/sequence.php';
require_once AISLE_DIR . 'includes/conversation.php';
require_once AISLE_DIR . 'includes/theme.php';
require_once AISLE_DIR . 'includes/frontend.php';
require_once AISLE_DIR . 'includes/block.php';
require_once AISLE_DIR . 'includes/privacy.php';

if ( is_admin() ) {
	require_once AISLE_DIR . 'includes/admin.php';
	require_once AISLE_DIR . 'includes/wizard.php';
	require_once AISLE_DIR . 'includes/settings.php';
}


/* ============================================================
	TRANSLATIONS

	There is no load_plugin_textdomain() call, on purpose. Since
	WordPress 4.6 core loads a plugin's translations itself, by text
	domain, from wp-content/languages/plugins — which is where
	translate.wordpress.org delivers them — and the plugin review
	asked for the redundant call to go. `languages/` still ships the
	.pot, which is what translators start from.
	============================================================ */


/* ============================================================
	WOOCOMMERCE FEATURE COMPATIBILITY

	HPOS is a Marketplace requirement, and without this declaration
	WooCommerce shows the plugin as incompatible in its Status
	screen — a red warning next to the product name.

	The declaration is honest rather than optimistic: Aisle touches
	no order APIs at all today, so there is nothing for HPOS to
	break. When S-29 adds order attribution it must use the CRUD
	layer (wc_get_order, $order->update_meta_data) and never query
	wp_posts or wp_postmeta directly, or this stops being true.

	Cart and Checkout blocks: declared in 1.0.16, once tested rather
	than assumed. The block cart and checkout are WooCommerce's default
	on a new store, and the Marketplace checklist asks for them. The
	assistant never renders inside either: it adds products through
	WooCommerce's own cart, tells the Mini-Cart block (1.0.15), and the
	Pro attribution records Store API orders through
	`woocommerce_store_api_checkout_order_processed`. The reviewer
	walkthrough in `docs/WOO-SUBMISSION.md` was run on a fresh store
	whose cart and checkout pages are the blocks — the list added,
	the order placed through the Checkout block, the line attributed.
	============================================================ */

add_action( 'before_woocommerce_init', 'aisle_declare_wc_compatibility' );
function aisle_declare_wc_compatibility() {

	if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
		'custom_order_tables',
		AISLE_FILE,
		true
	);

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
		'cart_checkout_blocks',
		AISLE_FILE,
		true
	);
}


/* ============================================================
	TABLES
	============================================================ */

register_activation_hook( AISLE_FILE, 'aisle_activate' );

/**
 * Activation, on one site or on a whole network.
 *
 * `register_activation_hook` passes `$network_wide` and it is easy to
 * ignore (S-27). Ignoring it means a network activation creates tables
 * on **whichever site happened to be current** — the main site — and on
 * no other. Every subsite then has an active plugin whose tables do not
 * exist, and the first customer to open the assistant there gets a
 * database error rather than a shopping list.
 *
 * @param bool $network_wide True when activated across a network.
 * @return void
 */
function aisle_activate( $network_wide = false ) {

	if ( is_multisite() && $network_wide ) {
		aisle_install_network();
		return;
	}

	aisle_install();
}

add_action( 'init', 'aisle_maybe_build_index', 20 );

/**
 * Start the first index build without waiting to be asked (D6, 1.0.15).
 *
 * Until 1.0.15 nothing built the index after activation except the
 * merchant pressing "Build the index" — at the bottom of a long Setup
 * page — or the nightly job, which first runs two hours after the first
 * page load. So every new install met its first shoppers unable to
 * search.
 *
 * `aisle_install()` asks for a build by setting a flag, and this starts
 * it on the next request rather than inside activation itself: on
 * `init` the scheduler WooCommerce ships is certainly running, which
 * inside an activation hook — or across a network, one site at a time —
 * is not something to bet a first impression on. The build runs in the
 * background in chunks (S-21), so this request does not wait for it.
 *
 * @return void
 */
function aisle_maybe_build_index() {

	if ( ! get_option( 'aisle_index_wanted' ) ) {
		return;
	}

	delete_option( 'aisle_index_wanted' );

	if ( ! function_exists( 'WC' ) || ! function_exists( 'aisle_index_start_async' ) ) {
		return;
	}

	$progress = aisle_index_progress();

	if ( aisle_index_count() > 0 || 'running' === $progress['state'] ) {
		return;
	}

	aisle_index_start_async();
}

/**
 * Install on every site of a network.
 *
 * Batched, for the same reason `uninstall.php` batches: `get_sites()`
 * with no limit loads every row, and a network can have thousands.
 *
 * @return void
 */
function aisle_install_network() {

	$paged = 1;

	do {
		$sites = get_sites(
			array(
				'number' => 100,
				'paged'  => $paged,
				'fields' => 'ids',
			)
		);

		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			aisle_install();
			restore_current_blog();
		}

		++$paged;

	} while ( count( $sites ) === 100 );
}

add_action( 'wp_initialize_site', 'aisle_install_new_site', 20 );

/**
 * Install on a site created after the plugin was network-activated.
 *
 * Without this, a network-activated plugin works on every site that
 * existed at activation and on none created afterwards — which is the
 * failure that shows up months later, on a site nobody was watching.
 *
 * Priority 20 so WordPress has finished creating the site's own tables
 * before this adds to them.
 *
 * @param WP_Site $site The new site.
 * @return void
 */
function aisle_install_new_site( $site ) {

	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	if ( ! is_plugin_active_for_network( plugin_basename( AISLE_FILE ) ) ) {
		return;
	}

	switch_to_blog( (int) $site->id );
	aisle_install();
	restore_current_blog();
}

add_action( 'plugins_loaded', 'aisle_maybe_install' );

/**
 * The safety net.
 *
 * `aisle_db_version` is a per-site option, so on multisite this also
 * catches any site the activation path missed — including one restored
 * from a backup taken before the plugin existed.
 *
 * @return void
 */
function aisle_maybe_install() {
	if ( (string) get_option( 'aisle_db_version' ) !== aisle_schema_marker() ) {
		aisle_install();
	}
}

/**
 * What `aisle_db_version` holds once this build's schema is in place.
 *
 * Pro installs one table the free build does not — `aisle_attribution`,
 * where Analytics reads what the assistant sold — and until 1.0.16 both
 * builds stored the same number. A store that ran the free build and then
 * moved to Pro therefore already had "6" stored, aisle_maybe_install()
 * never ran for Pro, and the table was never created: the sales Pro
 * exists to report were never recorded. Pro stores its own marker now,
 * so its first request on a store the free build set up runs the install
 * once. Going back to the free build runs it once too, which costs a
 * dbDelta that changes nothing.
 *
 * Gates compare `(int) get_option( 'aisle_db_version' )` with
 * AISLE_DB_VERSION, which both markers still satisfy.
 *
 * @return string
 */
function aisle_schema_marker() {

	$marker = (string) AISLE_DB_VERSION;


	return $marker;
}

function aisle_install() {

	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset = $wpdb->get_charset_collate();
	$p       = $wpdb->prefix;
	$sql     = array();

	/* One per shopping session. `list` is the proposal, which is
		deliberately separate from the WooCommerce cart. */
	$sql[] = "CREATE TABLE {$p}aisle_conversations (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		session_key VARCHAR(64) NOT NULL DEFAULT '',
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		state VARCHAR(32) NOT NULL DEFAULT 'start',
		slots LONGTEXT NULL,
		list LONGTEXT NULL,
		budget DECIMAL(12,2) NULL,
		status VARCHAR(20) NOT NULL DEFAULT 'open',
		message_count INT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		KEY session_key (session_key),
		KEY user_id (user_id),
		KEY updated_at (updated_at)
	) {$charset};";

	$sql[] = "CREATE TABLE {$p}aisle_messages (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL,
		role VARCHAR(20) NOT NULL,
		content LONGTEXT NULL,
		meta LONGTEXT NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		KEY conversation_id (conversation_id),
		KEY created_at (created_at)
	) {$charset};";

	$sql[] = "CREATE TABLE {$p}aisle_custom_orders (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_number BIGINT UNSIGNED NOT NULL,
		conversation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		customer_name VARCHAR(200) NOT NULL DEFAULT '',
		customer_email VARCHAR(200) NOT NULL DEFAULT '',
		contact VARCHAR(255) NOT NULL DEFAULT '',
		budget VARCHAR(100) NOT NULL DEFAULT '',
		details LONGTEXT NULL,
		status VARCHAR(20) NOT NULL DEFAULT 'new',
		created_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY order_number (order_number),
		KEY user_id (user_id)
	) {$charset};";

	/*
		Search index. Scoring runs in SQL, so a query only reads rows
		for the words actually asked about.

		`tf` holds the raw term frequency and `weight` the final BM25
		score. Both are stored because a BM25 weight cannot be computed
		from one document alone — it needs the document frequency of
		the term across the whole catalogue, the average document
		length, and the document count. S-21 writes `tf` in batches and
		derives `weight` from it in one pass at the end, which is what
		makes a 20,000-product build possible without holding the
		corpus in memory.
	*/
	$index_columns = "
		product_id BIGINT UNSIGNED NOT NULL,
		term VARCHAR(64) NOT NULL,
		tf FLOAT NOT NULL DEFAULT 0,
		weight FLOAT NOT NULL DEFAULT 0,
		PRIMARY KEY (product_id, term),
		KEY term (term)";

	/* Price and the full ancestor chain of categories, so
		filtering by a parent finds products filed under a child.

		variation_id is 0 for a simple product and the resolved buyable
		variation for a variable one (S-19). The price stored alongside
		it is *that variation's* price, not the parent's "from" price —
		budget filtering has to work on what will actually be charged.

		`len` is the document length BM25 normalises by (S-21). */
	$product_columns = "
		product_id BIGINT UNSIGNED NOT NULL,
		variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		price DECIMAL(12,2) NOT NULL DEFAULT 0,
		len FLOAT NOT NULL DEFAULT 0,
		cats TEXT NULL,
		PRIMARY KEY (product_id),
		KEY price (price)";

	$sql[] = "CREATE TABLE {$p}aisle_index ({$index_columns}) {$charset};";
	$sql[] = "CREATE TABLE {$p}aisle_products ({$product_columns}) {$charset};";

	/*
		Staging twins, identical in schema so the finished build can be
		swapped in by rename (S-21, completed by S-22).

		These are not an optimisation. A batched BM25 build has to
		accumulate the whole corpus before any weight is correct, and
		accumulating in the live tables would serve half-built scores to
		customers for the length of the build — which on 20,000 products
		is minutes rather than seconds.
	*/

	/*
	 * What the assistant sold (S-29).
	 *
	 * One row per attributed order line. This exists rather than
	 * querying order item meta because meta is not queryable at any
	 * useful speed — a revenue figure would mean loading every order in
	 * the range, which is the kind of report a merchant runs once and
	 * never again.
	 *
	 * `order_item_id` is UNIQUE so recording an order twice is
	 * harmless. It is recorded from three different hooks on purpose,
	 * so being called twice is the normal case rather than the
	 * exception.
	 */

	$sql[] = "CREATE TABLE {$p}aisle_index_new ({$index_columns}) {$charset};";
	$sql[] = "CREATE TABLE {$p}aisle_products_new ({$product_columns}) {$charset};";

	foreach ( $sql as $statement ) {
		dbDelta( $statement );
	}

	add_option( 'aisle_custom_order_counter', 0, '', false );
	update_option( 'aisle_db_version', aisle_schema_marker(), false );

	/* A first build, started on the next request — see
		aisle_maybe_build_index(). Also asked on an upgrade that finds no
		index, which is a store that never built one. */
	update_option( 'aisle_index_wanted', 1, false );
}


/* ============================================================
	SESSION AND CONVERSATION
	============================================================ */

function aisle_session_key() {

	if ( is_user_logged_in() ) {
		return 'u' . get_current_user_id();
	}

	/* This cookie is the ONLY guest identity that survives more
		than one request, so nothing may be consulted before it.

		WooCommerce mints a fresh random customer id on every request
		for a guest who has not caused a session to persist, and a
		browsing guest never does. Falling back to it meant each turn
		arrived under a different session_key, opened a new
		conversation in state 'start', and the flow could never
		advance past the opening question — guests were asked "what
		are you looking for?" forever and never saw a single
		recommendation. Logged-in users were unaffected because their
		key is the user id. */

	if ( ! empty( $_COOKIE['aisle_sid'] ) ) {
		/* sanitize_text_field() first to satisfy the sniff, then the
			regex that actually matters: the value is reduced to hex
			and rejected unless it is exactly 32 characters, which is
			stricter than any general-purpose sanitiser. */
		$raw = sanitize_text_field( wp_unslash( $_COOKIE['aisle_sid'] ) );
		$sid = preg_replace( '/[^a-f0-9]/', '', $raw );
		if ( 32 === strlen( $sid ) ) {
			return 'g' . $sid;
		}
	}

	$sid = md5( wp_generate_password( 32, false ) . microtime( true ) );

	if ( ! headers_sent() ) {
		setcookie(
			'aisle_sid',
			$sid,
			array(
				'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/* Available immediately, so the request that created it can
		use it rather than falling through to no session at all. */
	$_COOKIE['aisle_sid'] = $sid;

	return 'g' . $sid;
}

function aisle_get_conversation( $create = true ) {

	global $wpdb;

	$table   = $wpdb->prefix . 'aisle_conversations';
	$key     = aisle_session_key();
	$user_id = get_current_user_id();

	if ( '' === $key ) {
		return null;
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix, never from input; the session key is bound. Table names cannot be passed as placeholders, which is why every query in this plugin interpolates one.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE session_key = %s AND status = 'open' ORDER BY id DESC LIMIT 1",
			$key
		),
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( $row ) {
		/* A guest who signs in mid-session keeps their list */
		if ( $user_id && (int) $row['user_id'] !== $user_id ) {
			$wpdb->update( $table, array( 'user_id' => $user_id ), array( 'id' => $row['id'] ) );
			$row['user_id'] = $user_id;
		}
		return $row;
	}

	if ( ! $create ) {
		return null;
	}

	$now = current_time( 'mysql' );

	$wpdb->insert(
		$table,
		array(
			'session_key' => $key,
			'user_id'     => $user_id,
			'state'       => 'start',
			'slots'       => wp_json_encode( array() ),
			'list'        => wp_json_encode( array() ),
			'status'      => 'open',
			'created_at'  => $now,
			'updated_at'  => $now,
		)
	);

	return aisle_get_conversation( false );
}

/**
 * Read one conversation by its id.
 *
 * `aisle_get_conversation()` answers "which conversation belongs to this
 * request", from the session cookie or the signed-in user. Code that
 * already holds the id and only wants the row back after writing it
 * should not ask that question: under WP-CLI there is no session, so the
 * answer was null and every gate that drove a basket emitted PHP
 * warnings and wrote its payload from nothing (handover Q17).
 *
 * @param int $id Conversation id.
 * @return array|null
 */
function aisle_conversation_by_id( $id ) {

	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix; the id is bound. The row was just written and must be read back as stored, so it is not cached.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aisle_conversations WHERE id = %d", (int) $id ), ARRAY_A );

	return $row ? $row : null;
}

function aisle_save_conversation( $id, $fields ) {
	global $wpdb;
	$fields['updated_at'] = current_time( 'mysql' );
	$wpdb->update( $wpdb->prefix . 'aisle_conversations', $fields, array( 'id' => (int) $id ) );
}

function aisle_read_slots( $conversation ) {
	$slots = json_decode( isset( $conversation['slots'] ) ? (string) $conversation['slots'] : '[]', true );
	return is_array( $slots ) ? $slots : array();
}

function aisle_log_message( $conversation_id, $role, $content, $meta = array() ) {
	global $wpdb;
	$wpdb->insert(
		$wpdb->prefix . 'aisle_messages',
		array(
			'conversation_id' => (int) $conversation_id,
			'role'            => $role,
			'content'         => $content,
			'meta'            => $meta ? wp_json_encode( $meta ) : null,
			'created_at'      => current_time( 'mysql' ),
		)
	);
}


/* ============================================================
	VALID PRODUCTS
	Anything proposed for the list is checked against this, so a
	stale or deleted product can never be rendered.
	============================================================ */

/**
 * Which of a handful of product ids are real, published and in the
 * catalogue.
 *
 * **This used to load the entire catalogue** (S-27). It called
 * `wc_get_products( 'limit' => -1, 'return' => 'ids' )`, flipped the
 * result, and cached the whole thing in a transient — the same
 * `limit => -1` pattern S-21 removed from the indexer, still alive here
 * because it looked cheap. At 400 products it was. At 20,000 it is a
 * 20,000-element array serialised into `wp_options` on any request that
 * finds the transient cold.
 *
 * And it went cold constantly: the transient was flushed on every
 * product save, every WooCommerce product update and every post
 * deletion, so a store doing a bulk price update rebuilt it on the next
 * customer request, repeatedly.
 *
 * Every caller only ever asked *"is this handful of ids valid"*, which
 * is one indexed query. There is nothing to cache and nothing to
 * invalidate — which is why the flush hooks are gone rather than
 * rewritten.
 *
 * @param array $ids Candidate product ids.
 * @return array Map of id => true, containing only the ids that pass.
 */
function aisle_valid_products( $ids ) {

	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );

	if ( ! $ids ) {
		return array();
	}

	/*
	 * Catalogue visibility is a taxonomy term, not a column.
	 * WooCommerce marks a hidden product with `exclude-from-catalog` in
	 * `product_visibility`, which is what the old call's
	 * `'visibility' => 'catalog'` was asking for. Resolved once to a
	 * term_taxonomy_id and folded into the same query — zero means the
	 * term does not exist on this install, and NOT EXISTS is then
	 * trivially true for every row.
	 */
	$hidden = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT tt.term_taxonomy_id
			 FROM {$wpdb->term_taxonomy} tt
			 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			 WHERE tt.taxonomy = 'product_visibility' AND t.slug = %s
			 LIMIT 1",
			'exclude-from-catalog'
		)
	);

	$slots = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and the placeholder list are built here, never from input; every value is bound below. Owned by S-28.
	$found = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID
			 FROM {$wpdb->posts} p
			 WHERE p.ID IN ( {$slots} )
			   AND p.post_type IN ( 'product', 'product_variation' )
			   AND p.post_status = 'publish'
			   AND NOT EXISTS (
			       SELECT 1 FROM {$wpdb->term_relationships} tr
			       WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d
			   )",
			array_merge( $ids, array( $hidden ) )
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return array_flip( array_map( 'absint', (array) $found ) );
}


/* ============================================================
	THE LIST
	A proposal, not a mirror of the cart. Its total is its own —
	$100 of eSIMs already in the cart has no bearing on a $40
	drinks list.

	`added` records how much THIS list pushed into the cart, so
	removing a line pulls back only that, never something the
	customer put there themselves.
	============================================================ */

/**
 * wc_price() returns the currency symbol as an HTML entity —
 * "&#36;7.24". Stripping tags leaves the entity intact, and the
 * front end then escapes the ampersand and prints it literally.
 * Decode it here so what leaves the server is a plain string.
 */
function aisle_money( $amount ) {
	return html_entity_decode(
		wp_strip_all_tags( wc_price( $amount ) ),
		ENT_QUOTES,
		'UTF-8'
	);
}

function aisle_read_list( $conversation ) {
	$list = json_decode( isset( $conversation['list'] ) ? (string) $conversation['list'] : '[]', true );
	return is_array( $list ) ? $list : array();
}

function aisle_write_list( $conversation_id, $list ) {
	aisle_save_conversation( $conversation_id, array( 'list' => wp_json_encode( array_values( $list ) ) ) );
}

function aisle_merge_list( $old, $proposed ) {

	$prev = array();
	$kept = array();

	foreach ( $old as $item ) {
		$prev[ (int) $item['product_id'] ] = isset( $item['added'] ) ? (int) $item['added'] : 0;

		/* A variation the customer chose has to survive the next
			search, or picking "Blue" and then asking for one more thing
			silently puts them back on Red (S-19, Crew Store #12). */
		$kept[ (int) $item['product_id'] ] = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
	}

	/* Only the ids actually on offer are checked, rather than the whole
		catalogue being loaded to answer a question about a dozen of
		them (S-27). */
	$known = aisle_valid_products(
		array_map(
			static function ( $item ) {
				return isset( $item['product_id'] ) ? $item['product_id'] : 0;
			},
			(array) $proposed
		)
	);

	$out  = array();
	$seen = array();

	foreach ( (array) $proposed as $item ) {

		$id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;

		if ( ! $id || ! isset( $known[ $id ] ) || isset( $seen[ $id ] ) ) {
			continue;
		}

		$qty = isset( $item['qty'] ) ? (int) $item['qty'] : 1;

		/*
		 * S-19. The variation is resolved here from the product itself,
		 * and any variation_id in $item is ignored. This function also
		 * takes lists that arrived over REST, so an attacker-supplied
		 * variation_id would otherwise let someone add a variation of
		 * their choosing — including one belonging to another product —
		 * at whatever price that variation carries.
		 *
		 * Resolving server-side also drops anything unbuyable on the
		 * way through: a product that has sold out since it was
		 * proposed never survives into the list.
		 *
		 * The preference below comes from the **stored** list rather
		 * than from `$item`, so nothing a caller sends can steer it,
		 * and `aisle_resolve_variation()` checks it against this
		 * product's own children before honouring it. Both halves are
		 * needed: the first keeps REST out of the decision, the second
		 * keeps stored state honest after a variation sells out.
		 */
		$target = aisle_purchasable_target(
			wc_get_product( $id ),
			isset( $kept[ $id ] ) ? $kept[ $id ] : 0
		);

		if ( ! $target ) {
			continue;
		}

		$out[] = array(
			'product_id'   => $id,
			'variation_id' => (int) $target['variation_id'],
			'qty'          => max( 1, min( AISLE_LINE_QTY_HARD, $qty ) ),
			'added'        => isset( $prev[ $id ] ) ? $prev[ $id ] : 0,
		);

		$seen[ $id ] = true;
	}

	return $out;
}

/**
 * How many of this product the cart already holds.
 *
 * Takes the variation id as well, because a cart line for a variation
 * records the parent in `product_id` and the variation in
 * `variation_id`. Matching on the parent alone would count every size
 * of a shirt as the same line and stop the assistant adding a second
 * one; matching on the variation alone would miss simple products.
 *
 * @param int $product_id   Parent or simple product id.
 * @param int $variation_id Variation id, or 0 for a simple product.
 * @return int
 */
function aisle_cart_qty( $product_id, $variation_id = 0 ) {

	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 0;
	}

	$qty = 0;

	foreach ( WC()->cart->get_cart() as $item ) {
		if ( aisle_cart_item_matches( $item, $product_id, $variation_id ) ) {
			$qty += (int) $item['quantity'];
		}
	}

	return $qty;
}

/**
 * How much of this line's stock the cart already holds.
 *
 * Counted the way `WC_Cart::add_to_cart()` counts it before refusing:
 * by the product that **manages** the stock. A variation whose stock is
 * kept on its parent shares that stock with every sibling, so two sizes
 * of one shirt draw from one number. `aisle_cart_qty()` counts this
 * variation only, which is right for "how many of this line are in the
 * cart" and wrong for "how many more will the shop accept".
 *
 * @param int $product_id   Parent or simple product id.
 * @param int $variation_id Variation id, or 0.
 * @return int
 */
function aisle_stock_held( $product_id, $variation_id = 0 ) {

	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 0;
	}

	$product = wc_get_product( $variation_id ? (int) $variation_id : (int) $product_id );

	if ( ! $product ) {
		return 0;
	}

	$held = WC()->cart->get_cart_item_quantities();
	$by   = $product->get_stock_managed_by_id();

	return isset( $held[ $by ] ) ? (int) $held[ $by ] : 0;
}

function aisle_list_payload( $conversation ) {

	$list          = aisle_read_list( $conversation );
	$items         = array();
	$list_total    = 0.0;
	$remaining     = 0.0;
	$remaining_qty = 0;

	foreach ( $list as $entry ) {

		$product = wc_get_product( $entry['product_id'] );

		if ( ! $product || 'publish' !== $product->get_status() ) {
			continue;
		}

		/* Re-resolved every render, so a variation selling out between
			turns removes the line instead of showing a price that will
			fail on Add (S-19). The customer's own choice is offered as
			the preference and survives unless it stopped being
			buyable. */
		$target = aisle_purchasable_target(
			$product,
			isset( $entry['variation_id'] ) ? (int) $entry['variation_id'] : 0
		);

		if ( ! $target ) {
			continue;
		}

		$variation_id = (int) $target['variation_id'];
		$price        = (float) $target['price'];
		$qty          = (int) $entry['qty'];

		/*
		 * One axis per attribute where the product has them, so a shirt
		 * asks "which colour" and "which size" rather than offering
		 * twenty combined rows. Empty for a product whose variations do
		 * not divide into attributes, and the flat list below is then
		 * the whole control — see aisle_variation_axes().
		 */
		$axes  = aisle_variation_axes( $product );
		$attrs = isset( $axes['map'] ) ? $axes['map'] : array();

		$variation_options = array();

		foreach ( aisle_variation_options( $product ) as $option ) {

			$option_id = (int) $option['variation_id'];

			$variation_options[] = array(
				'variation_id' => $option_id,
				'label'        => $option['label'],
				'price_html'   => aisle_money( (float) $option['price'] ),
				'selected'     => $option_id === $variation_id,
				'price'        => (float) $option['price'],

				/* Where this variation sits on each axis. The panel
					resolves a combination against these rather than
					asking the server, so changing a size is one request
					and not two. */
				'attributes'   => isset( $attrs[ $option_id ] ) ? $attrs[ $option_id ] : array(),
			);
		}

		$cart_qty = aisle_cart_qty( $entry['product_id'], $variation_id );
		$to_add   = max( 0, $qty - $cart_qty );
		$image    = wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' );

		$list_total    += $price * $qty;
		$remaining     += $price * $to_add;
		$remaining_qty += $to_add;

		$items[] = array(
			'product_id'      => (int) $entry['product_id'],
			'variation_id'    => $variation_id,
			/* Shown next to the name, so the customer can see which
				variation was chosen for them rather than discovering it
				at checkout. */
			'variation_label' => $target['label'],

			/*
			 * What else they could have. Sent only when there is a real
			 * choice to make — one buyable variation is not a choice,
			 * and a select with a single option is furniture.
			 */
			'variations'      => count( $variation_options ) > 1 ? $variation_options : array(),

			/*
			 * The attribute axes, where there is more than one variation
			 * to choose between. Sent alongside `variations` rather than
			 * instead of it: a product whose variations do not divide
			 * into attributes still gets the flat picker, and the panel
			 * falls back to it whenever this is empty.
			 */
			'axes'            => ( count( $variation_options ) > 1 && ! empty( $axes['axes'] ) )
				? $axes['axes']
				: array(),
			'name'            => $product->get_name(),
			'permalink'       => get_permalink( $product->get_id() ),
			'image'           => $image ? $image : wc_placeholder_img_src( 'woocommerce_thumbnail' ),
			'price_html'      => aisle_money( $price ),
			'qty'             => $qty,
			'line_html'       => aisle_money( $price * $qty ),
			'cart_qty'        => $cart_qty,
			'to_add'          => $to_add,
			'in_cart'         => $cart_qty >= $qty,

			/* The most this line can hold, so the panel's + stops where
				the shop does instead of offering a number the server will
				only take back (1.0.15). At least 1: a line that can hold
				nothing has already been dropped above. */
			'max'             => max( 1, aisle_line_ceiling( (int) $entry['product_id'], $variation_id ) ),
		);
	}

	$budget = ( isset( $conversation['budget'] ) && null !== $conversation['budget'] )
		? (float) $conversation['budget']
		: null;

	$count = count( $items );

	/* What the list is, in a sentence the panel can show beside its
		total — "14 products · budget $5,000". Built here so the plural is
		the translator's and not a guess made in JavaScript. */
	$summary = sprintf(
		/* translators: %d is a number of different products. */
		_n( '%d product', '%d products', $count, 'webtech-solutions-guided-shopping-assistant' ),
		$count
	);

	if ( null !== $budget ) {
		$summary = sprintf(
			/* translators: 1: e.g. "14 products". 2: the shopper's budget, a formatted money amount. */
			__( '%1$s · budget %2$s', 'webtech-solutions-guided-shopping-assistant' ),
			$summary,
			aisle_money_whole( $budget )
		);
	}

	return array(
		'conversation_id' => (int) $conversation['id'],
		'items'           => $items,
		'count'           => $count,
		'summary'         => $summary,

		/* Asked before "Start over" clears a list (1.0.15). Until then
			one tap on a 32px icon beside the close button discarded the
			whole list, with no way back. */
		'clear_question'  => sprintf(
			/* translators: %d is the number of products on the shopper's list. */
			_n(
				'Clear your list of %d product? Anything already in your cart stays there.',
				'Clear your list of %d products? Anything already in your cart stays there.',
				$count,
				'webtech-solutions-guided-shopping-assistant'
			),
			$count
		),
		'list_total'      => round( $list_total, 2 ),
		'list_total_html' => aisle_money( $list_total ),
		'remaining_html'  => aisle_money( $remaining ),
		'remaining_qty'   => $remaining_qty,
		'budget_html'     => ( null === $budget ) ? null : aisle_money( $budget ),
		'left_html'       => ( null === $budget ) ? null : aisle_money( abs( $budget - $list_total ) ),
		'over_budget'     => ( null !== $budget && $list_total > $budget ),
		'cart_count'      => ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0,
		'cart_url'        => wc_get_cart_url(),
		'checkout_url'    => wc_get_checkout_url(),
		/* Rendered straight from these two, so a stale cached
			script cannot leave the old label or URL in place. */
		'done_url'        => wc_get_checkout_url(),
		'done_label'      => __( 'Go to checkout', 'webtech-solutions-guided-shopping-assistant' ),
	);
}


/* ============================================================
	CART
	============================================================ */

function aisle_boot_cart() {
	if ( function_exists( 'wc_load_cart' ) && ( ! function_exists( 'WC' ) || ! WC()->cart ) ) {
		wc_load_cart();
	}
}

/**
 * Add one list line to the cart.
 *
 * **This is the function S-19 exists for.** It used to call
 * `add_to_cart( $product_id, $qty )` with nothing else. On a variable
 * product WooCommerce rejects that and returns false, so `added` never
 * advanced and the customer watched the line refuse to move — no error,
 * no notice they would see, nothing in a log.
 *
 * @param int   $product_id Parent or simple product id.
 * @param array $list       The stored list.
 * @return array The list, with `added` advanced if the add succeeded.
 */
function aisle_add_line_to_cart( $product_id, $list ) {

	aisle_boot_cart();

	foreach ( $list as $i => $entry ) {

		if ( (int) $entry['product_id'] !== (int) $product_id ) {
			continue;
		}

		/* Resolved fresh rather than read from the stored entry, so a
			variation that sold out since the list was built is not
			added at a price nobody was shown — but the customer's
			choice is what gets resolved, not the cheapest. */
		$target = aisle_purchasable_target(
			wc_get_product( $product_id ),
			isset( $entry['variation_id'] ) ? (int) $entry['variation_id'] : 0
		);

		if ( ! $target ) {
			break;
		}

		$variation_id = (int) $target['variation_id'];
		$in_cart      = aisle_cart_qty( $product_id, $variation_id );
		$to_add       = max( 0, (int) $entry['qty'] - $in_cart );

		/*
		 * Never ask for more than the shop can sell.
		 *
		 * `add_to_cart()` does not add what it can and refuse the rest —
		 * it refuses the **whole** quantity when it exceeds the stock,
		 * adds nothing, and returns false. A line proposed at six with
		 * four left therefore did nothing at all when Add was pressed,
		 * with no message the panel shows. The list builder now proposes
		 * within stock, but stock moves between the proposal and the
		 * press, so this is checked again at the moment it matters and
		 * whatever can be added is.
		 */
		$to_add = min( $to_add, max( 0, aisle_line_ceiling( $product_id, $variation_id ) - aisle_stock_held( $product_id, $variation_id ) ) );

		if ( $to_add < 1 ) {
			break;
		}

		$added = $variation_id
			? WC()->cart->add_to_cart(
				(int) $product_id,
				$to_add,
				$variation_id,
				aisle_variation_attributes( $variation_id )
			)
			: WC()->cart->add_to_cart( (int) $product_id, $to_add );

		if ( $added ) {
			$list[ $i ]['added']        = (int) $entry['added'] + $to_add;
			$list[ $i ]['variation_id'] = $variation_id;
		}

		break;
	}

	return $list;
}

function aisle_remove_line( $product_id, $list ) {

	aisle_boot_cart();

	$out = array();

	foreach ( $list as $entry ) {

		if ( (int) $entry['product_id'] !== (int) $product_id ) {
			$out[] = $entry;
			continue;
		}

		$contributed = (int) $entry['added'];

		if ( $contributed > 0 && WC()->cart ) {
			/*
			 * Take back what Aisle put in, not what the customer chose
			 * (S-29).
			 *
			 * Attribution splits cart lines: a product the customer
			 * added themselves and the same product the assistant added
			 * are now two entries. This loop used to take the first
			 * match, which after that change could be the customer's
			 * own line — so removing an item from the assistant's list
			 * would have quietly reduced a quantity they had chosen by
			 * hand, on a screen that never mentioned it.
			 *
			 * Aisle's own lines first, then anything matching, so a
			 * cart built before this release still reconciles.
			 */
			$ordered = array();

			foreach ( WC()->cart->get_cart() as $key => $item ) {

				if ( ! aisle_cart_item_matches( $item, $product_id ) ) {
					continue;
				}

				if ( isset( $item[ AISLE_CART_KEY ] ) ) {
					array_unshift( $ordered, array( $key, $item ) );
				} else {
					$ordered[] = array( $key, $item );
				}
			}

			foreach ( $ordered as $candidate ) {

				list( $key, $item ) = $candidate;

				$new_qty = (int) $item['quantity'] - $contributed;

				if ( $new_qty > 0 ) {
					WC()->cart->set_quantity( $key, $new_qty, true );
				} else {
					WC()->cart->remove_cart_item( $key );
				}

				break;
			}
		}
	}

	return $out;
}


/* ============================================================
	ABUSE LIMITS
	No per-request cost any more, so these only guard the server.
	============================================================ */

function aisle_rate_check( $conversation ) {

	/* Hashed rather than stored. The rate limiter only needs to tell
		one caller from another for an hour; keeping the address itself
		would be storing personal data for no reason. */
	$remote = isset( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
		: '';
	$ip_key = 'aisle_ip_' . substr( md5( $remote ), 0, 16 ) . '_' . gmdate( 'YmdH' );
	$ip     = aisle_counter_get( $ip_key );

	if ( $ip >= (int) aisle_config( 'max_per_ip_hour' ) ) {
		return new WP_Error( 'aisle_slow_down', __( 'That is a lot of messages in a short time. Please wait a few minutes.', 'webtech-solutions-guided-shopping-assistant' ) );
	}

	if ( (int) $conversation['message_count'] >= (int) aisle_config( 'max_per_session' ) ) {
		return new WP_Error( 'aisle_session_full', __( 'This conversation has reached its limit. Start a new list to continue.', 'webtech-solutions-guided-shopping-assistant' ) );
	}

	aisle_counter_bump( $ip_key, $ip );

	return true;
}

/**
 * The rate-limit counter group.
 *
 * Its own group so a cache flush of it cannot take anything else with
 * it, and so an operator can see what it costs.
 */
const AISLE_RATE_GROUP = 'aisle_rate';

/**
 * Read a rate-limit counter.
 *
 * **Transients are a database write when there is no object cache**
 * (S-27). `set_transient()` with an expiry writes two `wp_options` rows
 * — the value and its timeout — so rate limiting cost every store an
 * options write on every single message turn, purely to count.
 *
 * Where a persistent object cache exists, this uses it: Redis or
 * Memcached is exactly the right home for a counter that expires in an
 * hour and nobody needs to survive a restart. Where one does not, it
 * falls back to a transient, because a site with no object cache has no
 * better option and rate limiting is worth one write.
 *
 * @param string $key Counter key.
 * @return int Current count.
 */
function aisle_counter_get( $key ) {

	if ( wp_using_ext_object_cache() ) {
		return (int) wp_cache_get( $key, AISLE_RATE_GROUP );
	}

	return (int) get_transient( $key );
}

/**
 * Increment a rate-limit counter.
 *
 * @param string $key     Counter key.
 * @param int    $current The value already read, so the fallback path
 *                        does not read it twice.
 * @return void
 */
function aisle_counter_bump( $key, $current = 0 ) {

	if ( wp_using_ext_object_cache() ) {

		/* incr() returns false when the key is absent rather than
			treating it as zero, which is the documented behaviour and
			the reason this is not a bare incr(). */
		if ( false === wp_cache_incr( $key, 1, AISLE_RATE_GROUP ) ) {
			wp_cache_set( $key, 1, AISLE_RATE_GROUP, HOUR_IN_SECONDS );
		}

		return;
	}

	set_transient( $key, (int) $current + 1, HOUR_IN_SECONDS );
}




/* ============================================================
	REST API
	============================================================ */

add_action( 'rest_api_init', 'aisle_routes' );
function aisle_routes() {

	$open = function () {
		return true; /* Guests allowed; the nonce is checked in aisle_verify */
	};

	$routes = array(
		'state'   => 'aisle_rest_state',
		'message' => 'aisle_rest_message',
		'list'    => 'aisle_rest_list',
		'cart'    => 'aisle_rest_cart',
		'reset'   => 'aisle_rest_reset',
	);

	foreach ( $routes as $path => $callback ) {
		register_rest_route(
			'aisle/v1',
			'/' . $path,
			array(
				'methods'             => ( 'state' === $path ) ? 'GET' : 'POST',
				'callback'            => $callback,
				'permission_callback' => $open,
			)
		);
	}

	/*
	 * S-23. The one route that does NOT take a nonce, because it is
	 * where the nonce comes from.
	 *
	 * A nonce printed into the page is valid for about 24 hours, and a
	 * full-page cache serves the same HTML for far longer than that.
	 * The result was every guest on a cached page being told "Session
	 * expired. Please reload." — and reloading returns the same cached
	 * page, so the advice was wrong as well as useless.
	 *
	 * Handing a nonce to any same-origin caller is not a weakening. A
	 * cross-origin page can issue this request but cannot read the
	 * response, so it cannot obtain the token; and for a logged-out
	 * visitor a WordPress nonce is tied to nothing an attacker does not
	 * already have.
	 *
	 * For a **logged-in** visitor the nonce this returns is a real CSRF
	 * token, so the same-origin argument is the load-bearing one rather
	 * than a formality. It holds for the same reason it holds in core:
	 * every wp-admin page prints an equivalent `wp_rest` nonce into its
	 * markup, and reading this response requires an origin the browser
	 * will not grant to an attacker. What must never happen is this
	 * response being *stored* — hence the headers on it.
	 */
	register_rest_route(
		'aisle/v1',
		'/token',
		array(
			'methods'             => 'GET',
			'callback'            => 'aisle_rest_token',
			'permission_callback' => $open,
		)
	);
}

/**
 * Mint a fresh REST nonce.
 *
 * **Minted as whoever actually holds the cookie**, which is not who
 * WordPress thinks is asking by the time this runs.
 *
 * This route deliberately sends no nonce — it is where the nonce comes
 * from. Core reacts to that in `rest_cookie_check_errors()`:
 *
 *     if ( null === $nonce ) {
 *         // No nonce at all, so act as if it's an unauthenticated request.
 *         wp_set_current_user( 0 );
 *         return true;
 *     }
 *
 * So a logged-in customer reaches this callback as user 0, and a nonce
 * is bound to the user it is minted for. The browser then sends that
 * nonce back **with the login cookie**, core verifies it as the real
 * user, and it cannot match: every logged-in customer got core's
 * "Cookie check failed" and an assistant that did nothing. Guests were
 * unaffected — user 0 both times — which is exactly why a guest-only
 * test suite ran green over it for the whole of Part Two.
 *
 * Reading the cookie directly is the only way back to the real
 * identity here, because core has already discarded it.
 *
 * @return WP_REST_Response
 */
function aisle_rest_token() {
	/*
	 * Restore core's view of the request afterwards. Zeroing the user
	 * is deliberate on core's part and governs everything else in the
	 * request; only the minting needs the true identity.
	 */
	$restore = get_current_user_id();
	$holder  = wp_validate_auth_cookie( '', 'logged_in' );

	if ( $holder && $holder !== $restore ) {
		wp_set_current_user( $holder );
	}

	$nonce = wp_create_nonce( 'wp_rest' );

	if ( get_current_user_id() !== $restore ) {
		wp_set_current_user( $restore );
	}

	$response = rest_ensure_response(
		array(
			'ok'    => true,
			'nonce' => $nonce,
		)
	);

	/*
	 * The single most important header in this file. If a page cache, a
	 * CDN, or a browser ever stores this response it hands the same
	 * stale nonce to everyone — which is the bug this route exists to
	 * remove, reintroduced one layer further out.
	 */
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
	$response->header( 'Pragma', 'no-cache' );

	return $response;
}

function aisle_verify( $request ) {

	$nonce = $request->get_header( 'X-WP-Nonce' );

	if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		return new WP_Error( 'aisle_nonce', __( 'Session expired. Please reload the page.', 'webtech-solutions-guided-shopping-assistant' ), array( 'status' => 403 ) );
	}

	aisle_boot_cart();

	$conversation = aisle_get_conversation();

	if ( ! $conversation ) {
		return new WP_Error( 'aisle_session', __( 'Could not start a session. Please reload the page.', 'webtech-solutions-guided-shopping-assistant' ), array( 'status' => 500 ) );
	}

	return $conversation;
}

function aisle_rest_state( $request ) {

	$conversation = aisle_verify( $request );
	if ( is_wp_error( $conversation ) ) {
		return $conversation;
	}

	global $wpdb;

	$messages = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT role, content, meta FROM {$wpdb->prefix}aisle_messages
			 WHERE conversation_id = %d AND role IN ('user','assistant')
			 ORDER BY id ASC LIMIT 120",
			(int) $conversation['id']
		),
		ARRAY_A
	);

	/* A brand new conversation gets its opening question here */
	if ( empty( $messages ) ) {
		$turn = aisle_start_conversation( $conversation );
		return rest_ensure_response(
			array(
				'ok'       => true,
				'fresh'    => true,
				'messages' => array(
					array(
						'role'    => 'assistant',
						'content' => $turn['reply'],
					),
				),
				'replies'  => $turn['replies'],
				'mode'     => $turn['mode'],
				'list'     => aisle_list_payload( $conversation ),
				'ready'    => aisle_is_ready(),
			)
		);
	}

	return rest_ensure_response(
		array(
			'ok'       => true,
			'fresh'    => false,
			'messages' => $messages,
			'replies'  => aisle_replies_for_state( $conversation ),
			'mode'     => aisle_mode_for_state( $conversation ),
			'list'     => aisle_list_payload( $conversation ),
			'ready'    => aisle_is_ready(),
		)
	);
}

function aisle_rest_message( $request ) {

	$conversation = aisle_verify( $request );
	if ( is_wp_error( $conversation ) ) {
		return $conversation;
	}

	$limit = aisle_rate_check( $conversation );
	if ( is_wp_error( $limit ) ) {
		return new WP_Error( $limit->get_error_code(), $limit->get_error_message(), array( 'status' => 429 ) );
	}

	$text   = trim( (string) $request->get_param( 'message' ) );
	$choice = sanitize_text_field( (string) $request->get_param( 'choice' ) );

	if ( '' === $text && '' === $choice ) {
		return new WP_Error( 'aisle_empty', __( 'Please type a message.', 'webtech-solutions-guided-shopping-assistant' ), array( 'status' => 400 ) );
	}

	if ( mb_strlen( $text ) > 500 ) {
		$text = mb_substr( $text, 0, 500 );
	}

	$shown = '' !== $text ? $text : ( (string) $request->get_param( 'label' ) ?: $choice );

	aisle_log_message( $conversation['id'], 'user', wp_strip_all_tags( $shown ) );

	aisle_save_conversation(
		$conversation['id'],
		array( 'message_count' => (int) $conversation['message_count'] + 1 )
	);

	$turn = aisle_handle_turn( $conversation, $text, $choice );

	aisle_log_message( $conversation['id'], 'assistant', $turn['reply'], $turn['meta'] );

	$conversation = aisle_get_conversation( false );

	return rest_ensure_response(
		array(
			'ok'      => true,
			'reply'   => $turn['reply'],
			'replies' => $turn['replies'],
			'mode'    => $turn['mode'],
			'upsell'  => isset( $turn['upsell'] ) ? $turn['upsell'] : null,
			'list'    => aisle_list_payload( $conversation ),
		)
	);
}

function aisle_rest_list( $request ) {

	$conversation = aisle_verify( $request );
	if ( is_wp_error( $conversation ) ) {
		return $conversation;
	}

	$op         = sanitize_key( (string) $request->get_param( 'op' ) );
	$product_id = (int) $request->get_param( 'product_id' );
	$qty        = (int) $request->get_param( 'qty' );
	$list       = aisle_read_list( $conversation );

	if ( 'remove' === $op ) {

		$list = aisle_remove_line( $product_id, $list );

	} elseif ( 'qty' === $op ) {

		$qty = max( 1, min( AISLE_LINE_QTY_HARD, $qty ) );

		foreach ( $list as $i => $entry ) {

			if ( (int) $entry['product_id'] !== $product_id ) {
				continue;
			}

			/* The plus button stops at what the shop can sell. Past that
				the line shows a quantity the Add button cannot deliver —
				see `aisle_line_ceiling()`. Zero stock leaves the quantity
				alone; the payload drops a line nothing can be bought of. */
			$ceiling = aisle_line_ceiling( $product_id, isset( $entry['variation_id'] ) ? (int) $entry['variation_id'] : 0 );

			if ( $ceiling > 0 ) {
				$qty = min( $qty, $ceiling );
			}

			$list[ $i ]['qty'] = $qty;

			/* If this list already put stock in the cart, keep the
				cart in step rather than letting the two drift. */
			if ( (int) $entry['added'] > 0 ) {
				aisle_boot_cart();
				foreach ( WC()->cart->get_cart() as $key => $item ) {
					if ( ! aisle_cart_item_matches( $item, $product_id ) ) {
						continue;
					}
					$others = max( 0, (int) $item['quantity'] - (int) $entry['added'] );
					WC()->cart->set_quantity( $key, $others + $qty, true );
					$list[ $i ]['added'] = $qty;
					break;
				}
			}

			break;
		}
	} elseif ( 'variation' === $op ) {
		/*
		 * The customer picked a different variation (Crew Store #12).
		 *
		 * The id is written to the list and nowhere else. Everything
		 * that reads it back — the payload, the cart, the next merge —
		 * goes through `aisle_purchasable_target()`, which checks it
		 * against this product's own children first. So the worst a
		 * hand-built request can do is store an id that is then ignored
		 * in favour of the cheapest buyable one.
		 *
		 * Any cart line already placed from this list is dropped, since
		 * it holds the old variation. The customer is choosing what
		 * they want; leaving the previous colour sitting in the cart
		 * would be a different answer to the one they gave.
		 */
		$variation_id = (int) $request->get_param( 'variation_id' );

		foreach ( $list as $i => $entry ) {

			if ( (int) $entry['product_id'] !== $product_id ) {
				continue;
			}

			if ( (int) $entry['added'] > 0 ) {
				aisle_boot_cart();
				foreach ( WC()->cart->get_cart() as $key => $item ) {
					if ( aisle_cart_item_matches( $item, $product_id, (int) $entry['variation_id'] ) ) {
						WC()->cart->remove_cart_item( $key );
						break;
					}
				}
				$list[ $i ]['added'] = 0;
			}

			$list[ $i ]['variation_id'] = $variation_id;

			break;
		}
	} elseif ( 'add' === $op ) {
		/*
		 * `aisle_valid_products()` answers "is this a real, published,
		 * visible product" and nothing about whether it can be bought.
		 * This branch is what the upsell's Add button calls, and it was
		 * the one path in the plugin that still trusted that answer.
		 *
		 * The failure it produced is the one S-20 exists to remove: an
		 * upsell that sold out between being offered and being accepted
		 * was written into the list, then silently dropped again by
		 * `aisle_list_payload()`, which re-resolves every line. The
		 * customer clicked Add, watched the suggestion disappear, and
		 * got nothing — with no error, because nothing had gone wrong
		 * as far as the server was concerned.
		 *
		 * Asking the same question the rest of the plugin asks fixes
		 * both halves: an unbuyable product is refused, and the refusal
		 * is visible because the list comes back unchanged.
		 */
		$target = aisle_purchasable_target( wc_get_product( $product_id ) );

		if ( $target ) {

			$found = false;

			foreach ( $list as $entry ) {
				if ( (int) $entry['product_id'] === $product_id ) {
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				$list[] = array(
					'product_id'   => $product_id,
					'variation_id' => (int) $target['variation_id'],
					'qty'          => max( 1, min( AISLE_LINE_QTY_HARD, $qty ? $qty : 1 ) ),
					'added'        => 0,
				);
			}
		}
	} else {
		return new WP_Error( 'aisle_op', __( 'Unknown operation.', 'webtech-solutions-guided-shopping-assistant' ), array( 'status' => 400 ) );
	}

	aisle_write_list( $conversation['id'], $list );

	return rest_ensure_response(
		array(
			'ok'   => true,
			'list' => aisle_list_payload( aisle_get_conversation( false ) ),
		)
	);
}

function aisle_rest_cart( $request ) {

	$conversation = aisle_verify( $request );
	if ( is_wp_error( $conversation ) ) {
		return $conversation;
	}

	$op   = sanitize_key( (string) $request->get_param( 'op' ) );
	$list = aisle_read_list( $conversation );

	/*
	 * The attribution window (S-29).
	 *
	 * `woocommerce_add_cart_item_data` fires on every add to cart
	 * anywhere on the site, so the marker is the only thing standing
	 * between an honest report and one claiming the assistant sold the
	 * whole shop. It is opened immediately around the adds and closed
	 * immediately after — deliberately not for the whole request, so
	 * nothing that runs later in the same PHP process can inherit it.
	 */
	/* Which lines this request tried, and what WooCommerce said about
		any it refused — see aisle_cart_misses(). */
	$tried    = array();
	$refusals = array();

	if ( 'add_one' === $op ) {

		$tried[] = (int) $request->get_param( 'product_id' );

		$list = aisle_add_line_tracked( (int) $request->get_param( 'product_id' ), $list, $refusals );

	} elseif ( 'add_all' === $op ) {


		foreach ( $list as $entry ) {
			$tried[] = (int) $entry['product_id'];
			$list    = aisle_add_line_tracked( (int) $entry['product_id'], $list, $refusals );
		}


	} else {
		return new WP_Error( 'aisle_op', __( 'Unknown operation.', 'webtech-solutions-guided-shopping-assistant' ), array( 'status' => 400 ) );
	}

	aisle_write_list( $conversation['id'], $list );

	$payload = aisle_list_payload( aisle_get_conversation( false ) );
	$missed  = aisle_cart_misses( $payload, $tried, $refusals );

	return rest_ensure_response(
		array(
			'ok'        => true,
			'list'      => $payload,

			/* What could not go in, and why, so the panel can say so
				instead of leaving the shopper to notice (1.0.15). Before
				this a refused line looked exactly like a slow one. */
			'not_added' => $missed,
			'summary'   => aisle_cart_miss_summary( $missed ),
		)
	);
}

/**
 * How many WooCommerce error notices the session holds now.
 *
 * @return int
 */
function aisle_cart_error_count() {

	if ( ! function_exists( 'wc_get_notices' ) || ! function_exists( 'WC' ) || ! WC()->session ) {
		return 0;
	}

	return count( (array) wc_get_notices( 'error' ) );
}

/**
 * Take the error notices WooCommerce raised since `$from` out of the
 * session, and return their text.
 *
 * `WC_Cart::add_to_cart()` reports a refusal by queueing a notice for
 * the **next page** the shopper loads. From the panel that meant the
 * reason appeared later, somewhere else, above whatever page they had
 * moved on to — and nothing at all in the panel where they pressed
 * Add. So the notice is taken back and shown where it belongs.
 *
 * @param int $from How many error notices there were before.
 * @return string[] Plain-text messages, newest last.
 */
function aisle_take_cart_errors( $from ) {

	if ( ! function_exists( 'wc_get_notices' ) || ! function_exists( 'wc_set_notices' ) || ! function_exists( 'WC' ) || ! WC()->session ) {
		return array();
	}

	$all    = (array) wc_get_notices();
	$errors = isset( $all['error'] ) ? array_values( (array) $all['error'] ) : array();

	if ( count( $errors ) <= $from ) {
		return array();
	}

	$taken        = array_slice( $errors, $from );
	$all['error'] = array_slice( $errors, 0, $from );

	if ( ! $all['error'] ) {
		unset( $all['error'] );
	}

	wc_set_notices( $all );

	$out = array();

	foreach ( $taken as $notice ) {

		$text = is_array( $notice ) && isset( $notice['notice'] ) ? $notice['notice'] : $notice;
		$text = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );

		if ( '' !== $text ) {
			$out[] = $text;
		}
	}

	return $out;
}

/**
 * Add one line to the cart, keeping anything WooCommerce said about it.
 *
 * @param int   $product_id Parent or simple product id.
 * @param array $stored     The stored list.
 * @param array $refusals   Product id => WooCommerce's reason, filled in here.
 * @return array The list, as aisle_add_line_to_cart() returns it.
 */
function aisle_add_line_tracked( $product_id, $stored, &$refusals ) {

	$before = aisle_cart_error_count();
	$stored = aisle_add_line_to_cart( $product_id, $stored );
	$said   = aisle_take_cart_errors( $before );

	if ( $said ) {
		$refusals[ (int) $product_id ] = $said[0];
	}

	return $stored;
}

/**
 * The lines an add request tried and could not put in the cart.
 *
 * Read off the list as it now stands rather than off the return values
 * of the adds: a line counts as missed exactly when it still has
 * something left to add, which is what the panel shows and what the
 * shopper would see.
 *
 * @param array $payload  aisle_list_payload() after the adds.
 * @param int[] $tried    Product ids the request tried.
 * @param array $refusals Product id => what WooCommerce said.
 * @return array<int,array{product_id:int,reason:string,message:string}>
 */
function aisle_cart_misses( $payload, $tried, $refusals ) {

	$missed = array();

	foreach ( $payload['items'] as $item ) {

		$id = (int) $item['product_id'];

		if ( ! in_array( $id, $tried, true ) || (int) $item['to_add'] < 1 ) {
			continue;
		}

		$room = aisle_line_ceiling( $id, (int) $item['variation_id'] ) - aisle_stock_held( $id, (int) $item['variation_id'] );

		if ( $room < (int) $item['to_add'] ) {

			$reason  = 'stock';
			$message = (int) $item['cart_qty'] > 0
				? sprintf(
					/* translators: %d is how many of this product are in the cart. */
					_n( 'Not enough in stock: %d is in your cart.', 'Not enough in stock: %d are in your cart.', (int) $item['cart_qty'], 'webtech-solutions-guided-shopping-assistant' ),
					(int) $item['cart_qty']
				)
				: __( 'Not enough in stock to add.', 'webtech-solutions-guided-shopping-assistant' );

		} else {

			$reason  = 'refused';
			$message = isset( $refusals[ $id ] )
				? $refusals[ $id ]
				: __( 'The shop would not add this. Try it from the product page.', 'webtech-solutions-guided-shopping-assistant' );
		}

		$missed[] = array(
			'product_id' => $id,
			'reason'     => $reason,
			'message'    => $message,
		);
	}

	return $missed;
}

/**
 * One sentence for the Add all bar when some lines could not be added.
 *
 * @param array $missed aisle_cart_misses().
 * @return string Empty when nothing was missed.
 */
function aisle_cart_miss_summary( $missed ) {

	$count = count( $missed );

	if ( ! $count ) {
		return '';
	}

	$stock = count( wp_list_filter( $missed, array( 'reason' => 'stock' ) ) );

	if ( $stock === $count ) {
		return sprintf(
			/* translators: %d is a number of products. */
			_n( '%d product could not be added: not enough in stock.', '%d products could not be added: not enough in stock.', $count, 'webtech-solutions-guided-shopping-assistant' ),
			$count
		);
	}

	return sprintf(
		/* translators: %d is a number of products. */
		_n( '%d product could not be added. The reason is under it.', '%d products could not be added. The reason is under each one.', $count, 'webtech-solutions-guided-shopping-assistant' ),
		$count
	);
}

function aisle_rest_reset( $request ) {

	$conversation = aisle_verify( $request );
	if ( is_wp_error( $conversation ) ) {
		return $conversation;
	}

	/* Closed rather than deleted — the transcript is the record
		if a customer ever disputes what was agreed. */
	aisle_save_conversation( $conversation['id'], array( 'status' => 'closed' ) );

	$fresh = aisle_get_conversation();
	$turn  = aisle_start_conversation( $fresh );

	return rest_ensure_response(
		array(
			'ok'       => true,
			'messages' => array(
				array(
					'role'    => 'assistant',
					'content' => $turn['reply'],
				),
			),
			'replies'  => $turn['replies'],
			'mode'     => $turn['mode'],
			'list'     => aisle_list_payload( $fresh ),
		)
	);
}


/* ============================================================
	TRANSCRIPT RETENTION
	============================================================ */

add_action( 'init', 'aisle_schedule' );
function aisle_schedule() {
	if ( ! wp_next_scheduled( 'aisle_purge_transcripts' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aisle_purge_transcripts' );
	}
}

add_action( 'aisle_purge_transcripts', 'aisle_purge' );
function aisle_purge() {

	global $wpdb;

	$days = (int) aisle_config( 'transcript_days' );

	if ( $days < 1 ) {
		return;
	}

	/*
	 * Local time, because that is what `updated_at` is written in —
	 * `aisle_save_conversation()` uses `current_time( 'mysql' )`. This
	 * was a `gmdate()` cutoff compared against a local column, which on
	 * a non-UTC store moved the retention boundary by the site's offset.
	 * Hours either way do not matter across a 365-day window, but a
	 * retention promise that is approximately right for the wrong reason
	 * is not one worth keeping. See `aisle_utc_to_site()`.
	 */
	$cutoff = aisle_utc_to_site( gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) ) );
	$c      = $wpdb->prefix . 'aisle_conversations';
	$m      = $wpdb->prefix . 'aisle_messages';

	/*
	 * Batched, and this is the half that was a real defect.
	 *
	 * It used to select **every** expired id and implode them into one
	 * `IN (…)` list. A store keeping the default 365 days and running
	 * any volume reaches the first purge with a year of conversations
	 * in it — hundreds of thousands of ids, and a SQL string of several
	 * megabytes. Past `max_allowed_packet` (4 MB by default) the query
	 * does not run at all: it fails inside a cron job nobody is
	 * watching, the data is never deleted, and the plugin quietly stops
	 * keeping the retention promise printed in its own privacy policy.
	 *
	 * Draining in batches costs a few more queries and cannot fail that
	 * way. The time budget stops one run monopolising a cron slot on a
	 * store with a large backlog; the rest goes tomorrow.
	 */
	$batch    = 500;
	$deadline = microtime( true ) + 20.0;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb->prefix. $in is built by array_map( 'absint', … ) so it can only ever contain integers, and the cutoff is bound. An id list cannot be a placeholder list of unknown length without building one, which is what this is.
	do {

		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$c} WHERE updated_at < %s LIMIT %d", $cutoff, $batch )
		);

		if ( empty( $ids ) ) {
			return;
		}

		$in   = implode( ',', array_map( 'absint', $ids ) );
		$seen = count( $ids );

		$wpdb->query( "DELETE FROM {$m} WHERE conversation_id IN ({$in})" );
		$wpdb->query( "DELETE FROM {$c} WHERE id IN ({$in})" );

	} while ( $seen === $batch && microtime( true ) < $deadline );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

register_deactivation_hook( AISLE_FILE, 'aisle_deactivate' );
function aisle_deactivate() {
	wp_clear_scheduled_hook( 'aisle_purge_transcripts' );
	wp_clear_scheduled_hook( 'aisle_rebuild_index' );
}
