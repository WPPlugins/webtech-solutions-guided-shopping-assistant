<?php
/**
 * Dependencies for the block editor script (S-24).
 *
 * WordPress looks for `<name>.asset.php` beside any `file:` script in
 * `block.json`. A build step would generate this; the plugin has no
 * build step, so it is written by hand — which is the whole trade, and
 * it is a short list that changes only when the editor script starts
 * using a new package.
 *
 * @package Aisle
 */

/*
 * Guarded like every other PHP file in the plugin.
 *
 * It was the one that was not, because it holds no logic — it returns
 * an array and nothing else, so a direct request to it does nothing
 * observable. WordPress.org's Plugin Check counts that as an **error**
 * rather than a warning, and it is right to: "harmless today" is not a
 * property anybody can rely on staying true, and a reviewer should not
 * have to reason about which files are exempt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-element',
		'wp-block-editor',
		'wp-components',
		'wp-i18n',
	),
	'version'      => defined( 'AISLE_VERSION' ) ? AISLE_VERSION : '1.0.0',
);
