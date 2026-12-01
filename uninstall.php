<?php
/**
 * Aisle — uninstall.
 *
 * Runs only when the plugin is DELETED from the Plugins screen, not on
 * deactivation.
 *
 * **Since 1.0.15 it keeps the store's data unless the merchant asked
 * otherwise** (Settings → Your data → "Delete all of the assistant's
 * data when the plugin is deleted", off by default). Until then Delete
 * always dropped every table and option, with no undo — which is why
 * every runbook for this plugin carried a warning never to press it,
 * and the most expensive mistake a store could make with it was one
 * click on the Plugins screen. Reinstalling to fix a problem, or
 * swapping one build for the other, now keeps every setting,
 * conversation and Needs Map entry.
 *
 * Kept or not, the scheduled jobs and the cached transients always go:
 * a scheduled hook whose plugin is gone fires into nothing for ever,
 * and a cache is not data.
 *
 * With the setting on, this removes every table, option, transient and
 * scheduled hook the plugin ever creates, as it always did.
 *
 * Keep this file in step with what the plugin actually creates. The
 * lists below are the complete inventory as of the current version; if
 * a slice adds a table or an option, it adds it here in the same
 * commit. A stale uninstall file is worse than none, because it looks
 * like the cleanup is handled.
 *
 * @package Aisle
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Everything Aisle creates, in one place.
 *
 * @return array{tables:string[],options:string[],transient_prefixes:string[],cron:string[]}
 */
function aisle_uninstall_inventory() {

	return array(

		/* Custom tables, without the site prefix. */
		'tables'             => array(
			'aisle_conversations',
			'aisle_messages',
			'aisle_custom_orders',
			'aisle_attribution',
			'aisle_index',
			'aisle_products',
			/* Staging twins the batched build accumulates into (S-21). */
			'aisle_index_new',
			'aisle_products_new',
		),

		/* Named options. */
		'options'            => array(
			'aisle_db_version',
			'aisle_custom_order_counter',
			'aisle_needs_extra',
			'aisle_unmatched',
			'aisle_index_built_at',
			'aisle_index_products',
			'aisle_index_skipped',
			'aisle_index_skip_reasons',
			'aisle_backorders_available',

			/* Crew Store #5/#6 — the merchant's own switch for custom
				orders, and the address they cannot be switched on
				without. */
			'aisle_custom_orders',
			'aisle_custom_order_email',

			/* Crew Store #8 — the vocabulary the catalogue taught the
				assistant, rebuilt with the index. */
			'aisle_vocabulary',
			'aisle_vocabulary_built_at',
			'aisle_vocabulary_count',

			/* Words this catalogue puts on almost every product, recorded
				by the index build so a query can skip scanning for them. */
			'aisle_common_terms',

			/* S-18 — colours, position, icon, and the two pieces of
				customer-facing copy. */
			'aisle_theme',
			/* The merchant's edited opening question set (S-14). */
			'aisle_questions',
			/* Which questions the assistant asks (S-17). */
			'aisle_question_steps',
			/* The merchant's own budget brackets. Absent means "derive
				them from the catalogue", which is why the code reads
				this with a null default — see aisle_stored_budget_brackets(). */
			'aisle_budget_brackets',
			/* Vertical starter packs in use (S-16). */
			'aisle_packs',
			/* Batched build state (S-21). */
			'aisle_index_progress',

			/* The merchant's own name for the admin menu (S-32). Only
				the Marketplace build can write it, but both builds must
				be able to remove it — a store that moves to it, sets one
				and later comes back to the directory build would
				otherwise leave it behind for ever. */
			'aisle_white_label',
			/* Set when the directory build's notice is dismissed
				(S-32). Never written by the Marketplace build, which
				does not contain the notice at all — listed here for
				the same reason as above. */
			'aisle_upgrade_notice_dismissed',

			/* 1.0.15 — the first index build, asked for on activation;
				the merchant's behaviour settings (M8); and the switch
				that decides whether this file deletes anything (M9). */
			'aisle_index_wanted',
			'aisle_setup_seen',
			'aisle_behaviour',
			'aisle_delete_data',
		),

		/* Transients are matched by prefix — the rate limiter creates one
			per IP per hour, so they cannot be listed by name. */
		'transient_prefixes' => array(
			/* No longer written — S-27 replaced the whole-catalogue
				lookup with a bounded query, so nothing creates this any
				more. It stays listed because every install that ran an
				earlier version still has one sitting in wp_options, and
				uninstall is the only thing that will ever remove it. */
			'aisle_valid_ids',
			'aisle_gender_map',
			'aisle_wrong_gender_',
			'aisle_ip_',
			'aisle_catalog_profile',
			/* 1.0.15 — what each set of categories usually costs (S2). */
			'aisle_catprice_',
		),

		/* Scheduled hooks. */
		'cron'               => array(
			'aisle_purge_transcripts',
			'aisle_rebuild_index',
		),
	);
}

/**
 * Whether the merchant asked for everything to go (M9, 1.0.15) — and no
 * other copy of the plugin is left to need it (1.0.16).
 *
 * Read per site: on a network each shop decides for itself.
 *
 * @return bool
 */
function aisle_uninstall_deletes_data() {

	if ( aisle_uninstall_other_copy() ) {
		return false;
	}

	return (bool) get_option( 'aisle_delete_data' );
}

/**
 * Whether another copy of this plugin is still installed (1.0.16).
 *
 * The free build (from WordPress.org) and Pro (from the Woo Marketplace)
 * live in different folders and share every table and setting. A store
 * that has moved to Pro deletes the free copy next, and that copy's
 * uninstall must not take Pro's data with it, whatever the setting says —
 * the data belongs to the copy that stays. Any other installed plugin
 * whose main file is `aisle-guided-shopping.php` counts, so an older copy
 * in a third folder is covered as well. The jobs and caches above are
 * still cleared; the copy that stays schedules its jobs again on its next
 * request and rebuilds its caches.
 *
 * @return bool
 */
function aisle_uninstall_other_copy() {

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$self = defined( 'WP_UNINSTALL_PLUGIN' ) ? (string) WP_UNINSTALL_PLUGIN : '';

	foreach ( array_keys( get_plugins() ) as $basename ) {
		if ( $basename !== $self && 'aisle-guided-shopping.php' === basename( $basename ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Clean up one site — jobs and caches always, data only when asked.
 */
function aisle_uninstall_site() {

	global $wpdb;

	$inv = aisle_uninstall_inventory();

	foreach ( $inv['cron'] as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	/* Transients live in the options table as _transient_<name> and
		_transient_timeout_<name>. With a persistent object cache they may
		not be in the database at all, so delete_transient() is called for
		the known-name ones and the prefix sweep catches the rest. */
	foreach ( $inv['transient_prefixes'] as $prefix ) {

		delete_transient( $prefix );

		$like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
		);

		$like = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
		);
	}

	/* The store's data stays unless the merchant ticked the box. */
	if ( ! aisle_uninstall_deletes_data() ) {
		return;
	}

	foreach ( $inv['options'] as $option ) {
		delete_option( $option );
	}

	/* Tables last — options and cron reference nothing in them, but
		dropping first would leave orphaned rows if anything above failed. */
	foreach ( $inv['tables'] as $table ) {
		$name = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $name is $wpdb->prefix plus a table name from this file's own hardcoded inventory; nothing here comes from input. A table name cannot be a placeholder.
		$wpdb->query( "DROP TABLE IF EXISTS `{$name}`" );
	}
}

/*
 * Multisite: uninstall runs once for the network, so each site has to be
 * visited in turn. Sites are processed in batches because get_sites()
 * with no limit loads every row on a large network.
 *
 * S-27 makes install and activation multisite-correct as well; this is
 * the cleanup half, written now so a network delete does not strand
 * tables on every subsite.
 */
if ( is_multisite() ) {
	/*
	 * Every variable here is prefixed, and `$paged` in particular was
	 * renamed because it is one of WordPress's own globals — assigning
	 * to it inside a file that core includes is the kind of thing that
	 * works until the day it does not. Both the project ruleset and
	 * WordPress.org's Plugin Check flag it, and uninstall is a file the
	 * Plugins Team reads closely.
	 */
	$aisle_page  = 1;
	$aisle_batch = 100;

	do {
		$aisle_sites = get_sites(
			array(
				'number'        => $aisle_batch,
				'paged'         => $aisle_page,
				'fields'        => 'ids',
				'no_found_rows' => false,
			)
		);

		$aisle_found = count( $aisle_sites );

		foreach ( $aisle_sites as $aisle_site_id ) {
			switch_to_blog( (int) $aisle_site_id );
			aisle_uninstall_site();
			restore_current_blog();
		}

		++$aisle_page;

	} while ( $aisle_found === $aisle_batch );

} else {
	aisle_uninstall_site();
}
