<?php
/**
 * Plugin Name:       Webtech Solutions Guided Shopping Assistant for WooCommerce
 * Description:       A guided shopping assistant that asks a few questions and builds the customer a basket from your own catalogue. Runs entirely on your server — no external services, no API keys.
 * Version:           1.0.16
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Webtech Solutions LLC
 * Author URI:        https://webtechdigitalsolutions.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webtech-solutions-guided-shopping-assistant
 * Domain Path:       /languages
 * WC requires at least: 11.0
 * WC tested up to:   11.3
 *
 * @package Aisle
 */

/*
 * NOTE ON HEADERS — read before changing any of these.
 *
 * Plugin Name  The WordPress.org slug is permanent, and the text
 *              domain and the zip folder must both equal it. The first
 *              submission went up as "Aisle" / `aisle`; the review of
 *              5 Sep 2026 pended it, because shopping-assistant products
 *              already carry that name. The second went up as
 *              "Webtech Solutions Aisle – …" / `webtech-solutions-aisle`,
 *              and the reviewer answered that the name may not contain
 *              "Aisle" at all, and suggested this one. So the name is
 *              theirs, the slug requested in the reply is
 *              `webtech-solutions-guided-shopping-assistant` — the name
 *              without "for WooCommerce", which keeps a trademark out of
 *              a permanent URL — and nothing a person reads says Aisle.
 *              Function prefixes, tables, options and the REST namespace
 *              still do: they are identifiers, renaming them would strand
 *              every existing install's data, and no reviewer reads them
 *              as a name.
 *
 * Plugin URI   Deliberately absent. It pointed at /aisle/ until 1.0.13,
 *              which moved it to the company home page — the same value
 *              as Author URI, and the WordPress.org uploader refuses a
 *              plugin whose two URIs match: a Plugin URI is meant to be a
 *              page about this plugin. There is no such page without
 *              "aisle" in its address yet, and the header is optional, so
 *              it is left out until there is one. `build-zip.mjs` refuses
 *              to package the two being equal.
 *
 * Author URI   The bare domain, not `www.`. The site's certificate covers
 *              `webtechdigitalsolutions.com` only, so the `www.` address
 *              fails certificate validation in every client that checks —
 *              the 1.0.13 review reported it as an invalid URL. Every
 *              shipped URL is loaded by `npm run check:urls` before an
 *              upload; the build itself never goes out.
 *
 * Version      1.0.1. **Nothing shipped as 1.0.0** — it was cut for the
 *              WordPress.org submission, and the submission was held
 *              when the first real-world install found that Aisle had
 *              never worked for a logged-in customer.
 *
 *              The number still moved rather than staying at 1.0.0.
 *              Crew Store ran 1.0.0, so a build that behaves differently
 *              has to be tellable from it — and "the version nobody
 *              received" is not a thing anyone can check against a
 *              running site.
 *
 *              A new product rather than a continuation of Crew Store
 *              Assistant's 1.0.8, so it starts its own numbering. It was
 *              0.1.0 for the whole build.
 *
 *              **`Stable tag` in readme.txt must match this**, and the
 *              directory reads the readme rather than this file to
 *              decide what to serve. They are bumped together or not
 *              at all.
 *
 * Requires at least
 *              6.9. "Requires Plugins" landed in 6.5 and is the reason
 *              there is a floor at all, but the floor states what has
 *              been *tested*, and `docs/VERSION-MATRIX.md` records the
 *              matrix that was actually executed.
 *
 * Requires PHP 7.4 since 1.0.16, because the Woo Marketplace requires
 *              it ("Products must support PHP 7.4+ as a minimum") and
 *              the whole suite was then executed on 7.4 —
 *              `docs/VERSION-MATRIX.md` has the rows. WooCommerce 11.3
 *              declares 7.4 as well.
 *
 *              It was 8.2 from 1.0.1 to 1.0.15: the lowest version the
 *              suite had been run on. The history below is why a floor
 *              here is only ever moved by a test run.
 *
 *              **It was 8.3, and the reason recorded for that was
 *              wrong.** `docs/VERSION-MATRIX.md` justified the floor
 *              with "WooCommerce itself now requires PHP 8.3"; the
 *              WooCommerce 11.0.1 header actually reads
 *              `Requires PHP: 7.4`. A real store on 8.2.33 could not
 *              install Aisle over a constraint that did not exist,
 *              which is how it was found.
 *
 *              8.2 is also the right floor rather than merely a
 *              workable one: it is the oldest PHP still receiving
 *              security support. Going lower is a testing job, not an
 *              edit — and lowering an untested floor is exactly the
 *              mistake this note now exists to prevent.
 *
 * WC tested up to
 *              11.3, from `docs/VERSION-MATRIX.md`. Every combination
 *              in that file was executed rather than assumed. Re-run it
 *              before moving this. The Marketplace asks for the two
 *              latest WooCommerce releases (11.2 and 11.3 on
 *              30 Nov 2026), and QIT's Validation test warns on a stale
 *              value here.
 *
 * WC requires at least
 *              11.0: the oldest WooCommerce this release was executed
 *              against. It was 10.9, measured in August against 1.0.0.
 *
 * Plugin Name, Pro build
 *              The Marketplace build is renamed "Guided Shopping
 *              Assistant Pro" by `tools/build-zip.mjs`. Free and Pro can
 *              now sit side by side on the Plugins screen, and two rows
 *              with one name would leave a merchant guessing which to
 *              delete. Woo's trademark rules also keep "WooCommerce" out
 *              of a Marketplace product's name.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * ONE COPY AT A TIME (1.0.16)
 *
 * The free build (folder `webtech-solutions-guided-shopping-assistant`, from
 * WordPress.org) and Pro (folder `guided-shopping-assistant`, from the Woo
 * Marketplace) are one plugin: the same functions, the same tables, the
 * same settings. Until 1.0.15 they shared a folder, so moving to Pro was
 * "Replace current with uploaded". Woo lists a freemium product as two
 * submissions, the free one under its WordPress.org slug, so Pro now has a
 * folder of its own and the two can be installed together. Two copies
 * running at once is a fatal error ("Cannot redeclare aisle_config()"), so
 * exactly one runs:
 *
 * - Pro wins. Any other copy stands down while Pro is active on this site,
 *   whichever of the two WordPress loads first — a network-activated free
 *   copy loads before a site-activated Pro.
 * - A copy that finds another already loaded in this request stands down.
 * - Activating Pro while another copy runs deactivates that copy, so moving
 *   up is one click. Nothing is lost: both read the same tables and
 *   options, and Pro's own table is added on its first request by
 *   aisle_maybe_install().
 *
 * A copy that stands down says so under its row on the Plugins screen and
 * does nothing else. Everything the plugin does is in includes/bootstrap.php,
 * required at the end of this file. It has to be: PHP declares a file's
 * top-level functions when it compiles the file, before any `return` runs,
 * so a guard sharing a file with them could not prevent the fatal.
 *
 * Nothing here is named. The other copy may already have declared every
 * aisle_ function, so this block uses closures only.
 */
$aisle_stands_down = ( static function ( $file ) {

	$pro  = 'guided-shopping-assistant/aisle-guided-shopping.php';
	$self = plugin_basename( $file );

	$pro_active = false;

	if ( $self !== $pro && file_exists( WP_PLUGIN_DIR . '/' . $pro ) ) {
		$site       = (array) get_option( 'active_plugins', array() );
		$network    = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		$pro_active = in_array( $pro, $site, true ) || isset( $network[ $pro ] );
	}

	if ( $pro_active ) {
		$reason = 'pro';
	} elseif ( defined( 'AISLE_VERSION' ) ) {
		$reason = 'loaded';
	} else {
		return false;
	}

	if ( $self === $pro ) {
		/*
		 * Pro is being activated while another copy runs. That copy's
		 * functions are the ones loaded in this request, so Pro's own
		 * activation cannot run; what it can do is switch the other copy
		 * off, silently, so its deactivation hook does not clear the
		 * scheduled jobs Pro is about to share. On a network, only what
		 * this activation covers: a site activation leaves a
		 * network-active free copy running on every other site.
		 */
		register_activation_hook(
			$file,
			static function ( $network_wide = false ) use ( $self ) {

				if ( ! function_exists( 'get_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}

				$site   = (array) get_option( 'active_plugins', array() );
				$others = array();

				foreach ( array_keys( get_plugins() ) as $basename ) {

					if ( $basename === $self || 'aisle-guided-shopping.php' !== basename( $basename ) ) {
						continue;
					}

					if ( $network_wide ? is_plugin_active_for_network( $basename ) : in_array( $basename, $site, true ) ) {
						$others[] = $basename;
					}
				}

				if ( $others ) {
					deactivate_plugins( $others, true, (bool) $network_wide );
				}
			}
		);
	}

	add_action(
		'after_plugin_row_' . $self,
		static function ( $plugin_file ) use ( $reason ) {

			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			$text = 'pro' === $reason
				? __( 'Not running: Guided Shopping Assistant Pro is active on this site, and only one copy runs at a time. You can delete this copy — your settings and data are kept.', 'webtech-solutions-guided-shopping-assistant' )
				: __( 'Not running: another copy of this plugin loaded first, and only one copy runs at a time. Deactivate the other copy to use this one.', 'webtech-solutions-guided-shopping-assistant' );

			$columns = 4;

			if ( function_exists( '_get_list_table' ) ) {
				$table = _get_list_table( 'WP_Plugins_List_Table', array( 'screen' => get_current_screen() ) );

				if ( $table ) {
					$columns = (int) $table->get_column_count();
				}
			}

			printf(
				'<tr class="plugin-update-tr%1$s"><td colspan="%2$d" class="plugin-update colspanchange"><div class="notice inline notice-warning notice-alt"><p>%3$s</p></div></td></tr>',
				is_plugin_active( $plugin_file ) ? ' active' : '',
				(int) $columns,
				esc_html( $text )
			);
		}
	);

	return true;
} )( __FILE__ );

if ( $aisle_stands_down ) {
	return;
}

define( 'AISLE_VERSION', '1.0.16' );
define( 'AISLE_FILE', __FILE__ );
define( 'AISLE_DIR', plugin_dir_path( __FILE__ ) );
define( 'AISLE_URL', plugin_dir_url( __FILE__ ) );
/* 4 — S-19 added aisle_products.variation_id.
	5 — S-21 added aisle_index.tf, aisle_products.len, and the two
	staging tables the batched build accumulates into.
	6 — S-29 added aisle_attribution, one row per attributed order line.

	Bumping this is what makes dbDelta apply the change on an existing
	install; forget it and the upgrade silently keeps the old schema. */
define( 'AISLE_DB_VERSION', 6 );



/*
 * Everything else — settings, the schema, the REST routes, the cart and
 * the includes — is in includes/bootstrap.php. ONE COPY AT A TIME, above,
 * is why it cannot live in this file.
 */
require_once AISLE_DIR . 'includes/bootstrap.php';
