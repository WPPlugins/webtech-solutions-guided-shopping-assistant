<?php
/**
 * Aisle — the settings screen (S-18).
 *
 * Since 1.0.15 the screen has one Save, which saves every section —
 * see the note in aisle_page_settings() — and two more sections: where
 * the bubble appears, and what happens to the data when the plugin is
 * deleted.
 *
 * Two sections, split by what a merchant is actually deciding.
 *
 * **Appearance** is how the assistant looks: four colours, which corner
 * it sits in, which icon, and the two pieces of copy a customer reads
 * before they have said anything.
 *
 * **Conversation** is how it behaves: which questions it asks after the
 * opening one, and whether a backorderable product counts as available.
 * Both of those became configurable in Track C — `aisle_question_steps`
 * in S-17, `aisle_backorders_available` in S-20 — and until this slice
 * neither had any interface at all. They were settable only by editing
 * the option directly, which for a Marketplace product means they were
 * not really settable.
 *
 * The *opening* question and the vocabulary packs stay on the Setup
 * screen, and that division is deliberate rather than historical. Setup
 * holds what Aisle worked out from the catalogue and is offering the
 * merchant a chance to disagree with. Settings holds preferences that
 * nothing in the catalogue could imply.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The colour pickers, in the order they are shown.
 *
 * Four, not sixteen. Every other colour in the stylesheet derives from
 * these — see `aisle_theme_tokens()` — because a merchant given
 * separate control of a border tint and a disabled-state background
 * will eventually produce something unreadable, and will then be
 * unable to work out which of sixteen settings did it.
 *
 * @return array<string,array{label:string,help:string}>
 */
function aisle_theme_fields() {

	return array(
		'bubble'  => array(
			'label' => __( 'Bubble and buttons', 'webtech-solutions-guided-shopping-assistant' ),
			'help'  => __( 'The floating button, the "add all to cart" bar, and every highlight. Usually your brand colour.', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'panel'   => array(
			'label' => __( 'Panel header', 'webtech-solutions-guided-shopping-assistant' ),
			'help'  => __( 'The bar across the top of the assistant, and the customer\'s own messages.', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'text'    => array(
			'label' => __( 'Text', 'webtech-solutions-guided-shopping-assistant' ),
			'help'  => __( 'Body text inside the panel.', 'webtech-solutions-guided-shopping-assistant' ),
		),
		'surface' => array(
			'label' => __( 'Panel background', 'webtech-solutions-guided-shopping-assistant' ),
			'help'  => __( 'Set this to a dark colour for a dark assistant. Everything else adjusts to suit.', 'webtech-solutions-guided-shopping-assistant' ),
		),
	);
}

/**
 * Render the settings screen.
 *
 * @return void
 */
function aisle_page_settings() {

	aisle_guard();

	$notice = '';

	/*
	 * One Save for the whole screen (M4, 1.0.15).
	 *
	 * Appearance, Conversation and White label each had their own Save
	 * button inside one form, and each saved only its own section — so
	 * a merchant who changed a colour and a budget bracket and pressed
	 * either button lost the other change without being told. Every
	 * button on the screen now saves everything on it. "Reset appearance"
	 * is the one exception in what it does to the colours, and it still
	 * saves the rest of the form rather than discarding it.
	 */
	$save  = isset( $_POST['aisle_save_settings'] );
	$reset = isset( $_POST['aisle_reset_theme'] );

	if ( ( $save || $reset ) && check_admin_referer( 'aisle_settings' ) ) {

		if ( $reset ) {

			delete_option( 'aisle_theme' );

		} else {

			/* Colours are validated rather than sanitised — anything that
				is not a hex colour falls back to the default. That check
				lives in aisle_save_theme(), and it is the reason no value
				from this form can reach the stylesheet as CSS. */
			aisle_save_theme(
				array(
					'source'   => isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'auto',
					'bubble'   => isset( $_POST['bubble'] ) ? sanitize_text_field( wp_unslash( $_POST['bubble'] ) ) : '',
					'panel'    => isset( $_POST['panel'] ) ? sanitize_text_field( wp_unslash( $_POST['panel'] ) ) : '',
					'text'     => isset( $_POST['text'] ) ? sanitize_text_field( wp_unslash( $_POST['text'] ) ) : '',
					'surface'  => isset( $_POST['surface'] ) ? sanitize_text_field( wp_unslash( $_POST['surface'] ) ) : '',
					'position' => isset( $_POST['position'] ) ? sanitize_key( wp_unslash( $_POST['position'] ) ) : '',
					'icon'     => isset( $_POST['icon'] ) ? sanitize_key( wp_unslash( $_POST['icon'] ) ) : '',
					'title'    => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
					'intro'    => isset( $_POST['intro'] ) ? sanitize_text_field( wp_unslash( $_POST['intro'] ) ) : '',
				)
			);
		}

		$steps = isset( $_POST['steps'] )
			? array_map( 'sanitize_key', (array) wp_unslash( $_POST['steps'] ) )
			: array();

		aisle_save_question_steps( $steps );

		/*
		 * Amounts, not a phrase. The field is free text because a
		 * merchant types "20, 50, 100" faster than they operate four
		 * spinners, but nothing typed here reaches a label: the list is
		 * cast to integers and the wording is generated, so the
		 * currency stays WooCommerce's and the phrasing stays the
		 * translator's. Splitting on any non-digit run also means a
		 * merchant who types "$20, $50" gets what they meant.
		 */
		$raw = isset( $_POST['budget_brackets'] )
			? sanitize_text_field( wp_unslash( $_POST['budget_brackets'] ) )
			: '';

		aisle_save_budget_brackets( aisle_parse_bracket_list( $raw ) );

		update_option( 'aisle_backorders_available', isset( $_POST['backorders'] ) ? 1 : 0, false );

		/* The merchant's say over how it behaves (M8). Clamped again on
			the way out by aisle_behaviour(), so nothing here has to be
			trusted to be in range. */
		update_option(
			'aisle_behaviour',
			array(
				'where'       => isset( $_POST['where'] ) && 'shop' === sanitize_key( wp_unslash( $_POST['where'] ) ) ? 'shop' : 'all',
				'phones'      => isset( $_POST['phones'] ) ? 1 : 0,
				'opening'     => isset( $_POST['opening'] ) ? sanitize_textarea_field( wp_unslash( $_POST['opening'] ) ) : '',
				'line_max'    => isset( $_POST['line_max'] ) ? absint( $_POST['line_max'] ) : 6,
				'list_max'    => isset( $_POST['list_max'] ) ? absint( $_POST['list_max'] ) : 14,
				'group_small' => isset( $_POST['group_small'] ) ? absint( $_POST['group_small'] ) : 3,
				'group_large' => isset( $_POST['group_large'] ) ? absint( $_POST['group_large'] ) : 8,
			),
			false
		);

		/* Off unless ticked (M9) — see uninstall.php. */
		update_option( 'aisle_delete_data', isset( $_POST['delete_data'] ) ? 1 : 0, false );

		$notice = $reset
			? __( 'Settings saved, and the appearance put back to the defaults.', 'webtech-solutions-guided-shopping-assistant' )
			: __( 'Settings saved.', 'webtech-solutions-guided-shopping-assistant' );

		/*
		 * White label (S-32). Saved only by the build that shows the
		 * field: a POST is not a form, and a hand-built request naming
		 * it in the free build gets the same answer the interface gives.
		 */
	}

	$theme     = aisle_theme_settings();
	$resolved  = aisle_theme_palette();
	$steps     = aisle_question_steps();
	$matched   = aisle_theme_from_site();
	$behaviour = aisle_behaviour();
	$own       = 'custom' === $theme['source'];

	/* Empty when the merchant has set nothing, so the field shows the
		derived brackets as a placeholder rather than presenting them as
		a choice that has been made. */
	$stored_brackets = aisle_stored_budget_brackets();
	$brackets_value  = ( null === $stored_brackets ) ? '' : implode( ', ', $stored_brackets['amounts'] );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Shopping Assistant settings', 'webtech-solutions-guided-shopping-assistant' ); ?></h1>

		<?php if ( $notice ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'aisle_settings' ); ?>

			<h2><?php esc_html_e( 'Appearance', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Colours', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<fieldset>
							<label>
								<input type="radio" name="source" value="auto" <?php checked( 'auto' === $theme['source'] ); ?>>
								<?php esc_html_e( 'Match my theme', 'webtech-solutions-guided-shopping-assistant' ); ?>
							</label>
							<p class="description">
								<?php if ( $matched ) : ?>
									<?php
									printf(
										/* translators: %s is the active theme's name. */
										esc_html__( 'The assistant is reading the palette published by %s.', 'webtech-solutions-guided-shopping-assistant' ),
										'<strong>' . esc_html( wp_get_theme()->get( 'Name' ) ) . '</strong>'
									);
									?>
								<?php else : ?>
									<?php
									printf(
										/* translators: %s is the active theme's name. */
										esc_html__( '%s does not publish a colour palette, so the assistant is using its own defaults. Choose "Set my own" to pick colours yourself.', 'webtech-solutions-guided-shopping-assistant' ),
										'<strong>' . esc_html( wp_get_theme()->get( 'Name' ) ) . '</strong>'
									);
									?>
								<?php endif; ?>
							</p>

							<label>
								<input type="radio" name="source" value="custom" <?php checked( $own ); ?>>
								<?php esc_html_e( 'Set my own', 'webtech-solutions-guided-shopping-assistant' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>

				<?php
				/*
				 * The colours shoppers actually see while the theme is in
				 * charge (M4, 1.0.15). The four pickers used to stay on
				 * screen with whatever was last saved in them — a blue
				 * swatch on a store whose shoppers see the theme's
				 * yellow. They are hidden until "Set my own" is chosen,
				 * and still submitted, so switching back loses nothing.
				 */
				?>
				<tr class="aisle-theme-colours"<?php echo $own ? ' style="display:none"' : ''; ?>>
					<th scope="row"><?php esc_html_e( 'What shoppers see', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<?php foreach ( aisle_theme_fields() as $key => $field ) : ?>
							<span style="display:inline-flex;align-items:center;gap:6px;margin:0 18px 8px 0">
								<span style="display:inline-block;width:22px;height:22px;border:1px solid #c3c4c7;border-radius:5px;background:<?php echo esc_attr( $resolved[ $key ] ); ?>"></span>
								<?php echo esc_html( $field['label'] ); ?>
								<code><?php echo esc_html( $resolved[ $key ] ); ?></code>
							</span>
						<?php endforeach; ?>
						<p class="description">
							<?php esc_html_e( 'Taken from your theme, or the assistant\'s own defaults where your theme sets none. Choose "Set my own" to change them.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<?php foreach ( aisle_theme_fields() as $key => $field ) : ?>
					<tr class="aisle-colour-row"<?php echo $own ? '' : ' style="display:none"'; ?>>
						<th scope="row">
							<label for="aisle-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="aisle-color"
								id="aisle-<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( $key ); ?>"
								value="<?php echo esc_attr( $theme[ $key ] ); ?>"
								data-default-color="<?php echo esc_attr( $theme[ $key ] ); ?>"
							>
							<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>

				<tr>
					<th scope="row"><label for="aisle-position"><?php esc_html_e( 'Position', 'webtech-solutions-guided-shopping-assistant' ); ?></label></th>
					<td>
						<select id="aisle-position" name="position">
							<?php foreach ( aisle_theme_positions() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $theme['position'], $key ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="aisle-icon"><?php esc_html_e( 'Bubble icon', 'webtech-solutions-guided-shopping-assistant' ); ?></label></th>
					<td>
						<select id="aisle-icon" name="icon">
							<?php foreach ( aisle_theme_icons() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $theme['icon'], $key ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="aisle-title"><?php esc_html_e( 'Panel title', 'webtech-solutions-guided-shopping-assistant' ); ?></label></th>
					<td>
						<input
							type="text"
							class="regular-text"
							id="aisle-title"
							name="title"
							value="<?php echo esc_attr( $theme['title'] ); ?>"
							placeholder="<?php echo esc_attr__( 'Shopping assistant', 'webtech-solutions-guided-shopping-assistant' ); ?>"
						>
						<p class="description">
							<?php esc_html_e( 'Leave this empty to use the default, which is translated into your customer\'s language.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="aisle-intro"><?php esc_html_e( 'Greeting', 'webtech-solutions-guided-shopping-assistant' ); ?></label></th>
					<td>
						<input
							type="text"
							class="regular-text"
							id="aisle-intro"
							name="intro"
							value="<?php echo esc_attr( $theme['intro'] ); ?>"
							placeholder="<?php echo esc_attr__( 'Need a hand?', 'webtech-solutions-guided-shopping-assistant' ); ?>"
						>
						<p class="description">
							<?php esc_html_e( 'The tooltip beside the bubble, before the customer opens it.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Start again', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<button type="submit" name="aisle_reset_theme" class="button">
							<?php esc_html_e( 'Reset appearance to defaults', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</button>
						<p class="description">
							<?php esc_html_e( 'Puts the colours, position, icon and wording above back to how they shipped. Everything else on this screen is saved as it stands.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>
			</table>

			<?php aisle_settings_preview(); ?>

			<h2><?php esc_html_e( 'Conversation', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="aisle-opening"><?php esc_html_e( 'Opening message', 'webtech-solutions-guided-shopping-assistant' ); ?></label></th>
					<td>
						<textarea
							id="aisle-opening"
							name="opening"
							class="large-text"
							rows="3"
							placeholder="<?php echo esc_attr( aisle_opening_default() ); ?>"
						><?php echo esc_textarea( $behaviour['opening'] ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'The first thing the assistant says when a shopper opens it. Leave it empty for the default above, which is translated into your customer\'s language; anything you write here is shown exactly as written.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Questions', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<fieldset>
							<p class="description" style="max-width:42em;margin-bottom:8px">
								<?php
								esc_html_e(
									'After a customer says what they are looking for, the assistant can ask a little more before it builds the list. Every extra question is a place to give up, so it asks as few as it can — but a store where budget or size genuinely changes the answer should say so here.',
									'webtech-solutions-guided-shopping-assistant'
								);
								?>
							</p>
							<?php foreach ( aisle_available_steps() as $key => $step ) : ?>
								<label style="display:block;margin-bottom:6px">
									<input
										type="checkbox"
										name="steps[]"
										value="<?php echo esc_attr( $key ); ?>"
										<?php checked( in_array( $key, $steps, true ) ); ?>
									>
									<?php echo esc_html( $step['question'] ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description">
								<?php
								esc_html_e(
									'Asked in the order shown. Narrowing before pricing is how a shop assistant asks; putting budget first makes the later answers feel like haggling.',
									'webtech-solutions-guided-shopping-assistant'
								);
								?>
							</p>
						</fieldset>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="aisle-brackets"><?php esc_html_e( 'Budget brackets', 'webtech-solutions-guided-shopping-assistant' ); ?></label></th>
					<td>
						<input
							type="text"
							class="regular-text"
							id="aisle-brackets"
							name="budget_brackets"
							value="<?php echo esc_attr( $brackets_value ); ?>"
							placeholder="<?php echo esc_attr( implode( ', ', aisle_derived_budget_brackets() ) ); ?>"
						>
						<p class="description" style="max-width:42em">
							<?php
							printf(
								/* translators: %s is a comma-separated list of amounts, e.g. 20, 50, 100 */
								esc_html__( 'Amounts only, separated by commas — the assistant writes the label and uses your store currency. Leave this empty and it works out %s from what you charge, and scales them up when a shopper chooses several categories.', 'webtech-solutions-guided-shopping-assistant' ),
								'<code>' . esc_html( implode( ', ', aisle_derived_budget_brackets() ) ) . '</code>'
							);
							?>
						</p>
						<p class="description" style="max-width:42em">
							<?php
							printf(
								/* translators: %d is the maximum number of brackets. */
								esc_html__( 'Up to %d, smallest first. Anything that is not a positive number is dropped. Shoppers can also type an amount of their own.', 'webtech-solutions-guided-shopping-assistant' ),
								(int) AISLE_MAX_BRACKETS
							);
							?>
						</p>
						<p class="description" style="max-width:42em">
							<strong><?php esc_html_e( 'Asked as:', 'webtech-solutions-guided-shopping-assistant' ); ?></strong>
							<?php echo esc_html( implode( ' · ', aisle_budget_options() ) ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Group sizes', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px">
							<?php
							printf(
								/* translators: %s is a number field. */
								esc_html__( '"2 to 5 of us" counts as %s people', 'webtech-solutions-guided-shopping-assistant' ),
								'<input type="number" name="group_small" min="2" max="5" step="1" style="width:5em" value="' . esc_attr( $behaviour['group_small'] ) . '">'
							);
							?>
						</label>
						<label style="display:block">
							<?php
							printf(
								/* translators: %s is a number field. */
								esc_html__( '"6 or more" counts as %s people', 'webtech-solutions-guided-shopping-assistant' ),
								'<input type="number" name="group_large" min="6" max="50" step="1" style="width:5em" value="' . esc_attr( $behaviour['group_large'] ) . '">'
							);
							?>
						</label>
						<p class="description" style="max-width:42em">
							<?php esc_html_e( 'Used only when the group-size question is switched on above. Quantities are worked out for this many people — a group of twenty is not well served by a list for eight.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'List size', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px">
							<?php
							printf(
								/* translators: %s is a number field. */
								esc_html__( 'At most %s of any one product', 'webtech-solutions-guided-shopping-assistant' ),
								'<input type="number" name="line_max" min="1" max="99" step="1" style="width:5em" value="' . esc_attr( $behaviour['line_max'] ) . '">'
							);
							?>
						</label>
						<label style="display:block">
							<?php
							printf(
								/* translators: %s is a number field. */
								esc_html__( 'At most %s products from one budget', 'webtech-solutions-guided-shopping-assistant' ),
								'<input type="number" name="list_max" min="4" max="30" step="1" style="width:5em" value="' . esc_attr( $behaviour['list_max'] ) . '">'
							);
							?>
						</label>
						<p class="description" style="max-width:42em">
							<?php esc_html_e( 'How far the assistant goes to use a shopper\'s budget. Shoppers can still change any quantity themselves, up to what you have in stock.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Stock', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<label>
							<input
								type="checkbox"
								name="backorders"
								value="1"
								<?php checked( aisle_backorders_available() ); ?>
							>
							<?php esc_html_e( 'Offer products that are on backorder', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</label>
						<p class="description">
							<?php
							esc_html_e(
								'Products out of stock are never offered. This decides whether a product you allow backorders on counts as available.',
								'webtech-solutions-guided-shopping-assistant'
							);
							?>
						</p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Where it appears', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'The bubble', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<fieldset>
							<label style="display:block;margin-bottom:6px">
								<input type="radio" name="where" value="all" <?php checked( 'all' === $behaviour['where'] ); ?>>
								<?php esc_html_e( 'On every page', 'webtech-solutions-guided-shopping-assistant' ); ?>
							</label>
							<label style="display:block">
								<input type="radio" name="where" value="shop" <?php checked( 'shop' === $behaviour['where'] ); ?>>
								<?php esc_html_e( 'Only on shop pages — the shop, products, product categories and the cart', 'webtech-solutions-guided-shopping-assistant' ); ?>
							</label>
						</fieldset>
						<p class="description" style="max-width:42em">
							<?php esc_html_e( 'Never on the checkout. A Shopping Assistant block you place on a page always shows there, whichever you choose.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Phones', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="phones" value="1" <?php checked( $behaviour['phones'] ); ?>>
							<?php esc_html_e( 'Show the bubble on phones', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</label>
						<p class="description" style="max-width:42em">
							<?php esc_html_e( 'On a small screen the open assistant covers most of the page. Untick this if your theme already has something in that corner.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Your data', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Deleting the plugin', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="delete_data" value="1" <?php checked( (bool) get_option( 'aisle_delete_data' ) ); ?>>
							<?php esc_html_e( 'Delete all of the assistant\'s data when the plugin is deleted', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</label>
						<p class="description" style="max-width:42em">
							<?php esc_html_e( 'Off unless you tick it, so deleting the plugin — to reinstall it, or by mistake — keeps your settings, conversations, Needs Map and search index for when it comes back. Tick it before deleting the plugin for good, and everything it created is removed. Deactivating never deletes anything.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</p>
					</td>
				</tr>
			</table>


			<?php
			/* Stays on screen while the page scrolls, so Save is never a
				long scroll away from the setting just changed. */
			?>
			<div class="aisle-savebar" style="position:sticky;bottom:0;z-index:10;margin-top:24px;padding:12px 0;border-top:1px solid #dcdcde;background:#f0f0f1">
				<button type="submit" name="aisle_save_settings" value="1" class="button button-primary">
					<?php esc_html_e( 'Save settings', 'webtech-solutions-guided-shopping-assistant' ); ?>
				</button>
			</div>
		</form>
	</div>
	<?php
}

/**
 * A live sample of the resolved palette.
 *
 * Worth the thirty lines: the four pickers are inputs, and the tokens
 * that actually reach a customer are derived from them. A merchant who
 * picks a pale yellow accent should be able to see that Aisle put dark
 * text on it, rather than discover it on the shop front.
 *
 * The sample is painted by the same `aisle_theme_tokens()` that paints
 * the assistant, so there is no second palette here to drift from the
 * first.
 *
 * @return void
 */
function aisle_settings_preview() {

	$tokens = aisle_theme_tokens();
	$style  = '';

	foreach ( $tokens as $name => $value ) {
		$style .= sprintf( '--aisle-%s:%s;', $name, $value );
	}

	?>
	<h3><?php esc_html_e( 'Preview', 'webtech-solutions-guided-shopping-assistant' ); ?></h3>

	<div class="aisle-preview" style="<?php echo esc_attr( $style ); ?>">
		<div class="aisle-preview__panel">
			<div class="aisle-preview__head"><?php echo esc_html( aisle_theme_title() ); ?></div>
			<div class="aisle-preview__body">
				<span class="aisle-preview__bot"><?php esc_html_e( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' ); ?></span>
				<span class="aisle-preview__me"><?php esc_html_e( 'Something for a gift', 'webtech-solutions-guided-shopping-assistant' ); ?></span>
				<span class="aisle-preview__cta"><?php esc_html_e( 'Add all to cart', 'webtech-solutions-guided-shopping-assistant' ); ?></span>
			</div>
		</div>
		<div class="aisle-preview__bubble"></div>
	</div>
	<?php
}

add_action( 'admin_enqueue_scripts', 'aisle_settings_assets' );

/**
 * Assets for the settings screen.
 *
 * `wp-color-picker` ships with WordPress — it is Automattic's own Iris,
 * already in `wp-admin`. Nothing is fetched from anywhere, which is the
 * only kind of dependency this plugin is allowed.
 *
 * Loaded only on this screen. Enqueuing a colour picker across the
 * whole admin is the kind of thing a Marketplace reviewer looks for.
 *
 * @param string $hook Current admin page hook.
 * @return void
 */
function aisle_settings_assets( $hook ) {
	/*
	 * Computed, not written down.
	 *
	 * This compared against the literal `aisle_page_aisle-settings`,
	 * and that string is not a constant: WordPress builds an admin page
	 * hook from `sanitize_title()` of the **menu title**, which S-32
	 * lets a merchant change. Probed in the container:
	 *
	 *     white label (none)     -> aisle_page_aisle-settings
	 *     white label Concierge  -> concierge_page_aisle-settings
	 *
	 * So on any white-labelled install the comparison failed and this
	 * screen loaded without `wp-color-picker` — the four colour fields
	 * became plain text boxes and the preview lost its styling. Two
	 * Marketplace features, each breaking the other, on the screen
	 * where the merchant does the one thing white label is bought for.
	 *
	 * Found while fixing the menu duplicate (#13), by asking what the
	 * hook name actually is rather than reading the string.
	 */
	if ( get_plugin_page_hookname( 'aisle-settings', aisle_menu_parent() ) !== $hook ) {
		return;
	}

	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );

	/* The pickers only while "Set my own" is chosen (M4, 1.0.15); the
		colours the theme supplies are shown in their place otherwise. */
	wp_add_inline_script(
		'wp-color-picker',
		'jQuery(function($){' .
			'$(".aisle-color").wpColorPicker();' .
			'var sync=function(){' .
				'var own="custom"===$("input[name=source]:checked").val();' .
				'$(".aisle-colour-row").toggle(own);' .
				'$(".aisle-theme-colours").toggle(!own);' .
			'};' .
			'$("input[name=source]").on("change",sync);' .
			'sync();' .
		'});',
		'after'
	);

	wp_add_inline_style( 'wp-color-picker', aisle_settings_preview_css() );
}

/**
 * Styles for the preview swatch.
 *
 * Inline rather than a file because it exists only on one admin screen
 * and is shorter than the request that would fetch it.
 *
 * @return string CSS.
 */
function aisle_settings_preview_css() {

	return '
	.aisle-preview{display:flex;align-items:flex-end;gap:18px;max-width:46em;padding:20px;
		border:1px solid #dcdcde;border-radius:10px;background:#f6f7f7}
	.aisle-preview__panel{width:270px;overflow:hidden;border-radius:12px;
		background:var(--aisle-surface);box-shadow:0 6px 18px var(--aisle-shadow)}
	.aisle-preview__head{padding:11px 14px;background:var(--aisle-panel);
		color:var(--aisle-on-panel);font-size:13px;font-weight:700}
	.aisle-preview__body{display:flex;flex-direction:column;align-items:flex-start;gap:8px;
		padding:14px;background:var(--aisle-canvas)}
	.aisle-preview__bot{padding:8px 12px;border:1px solid var(--aisle-line);border-radius:12px;
		background:var(--aisle-surface);color:var(--aisle-text);font-size:12.5px}
	.aisle-preview__me{align-self:flex-end;padding:8px 12px;border-radius:12px;
		background:var(--aisle-panel);color:var(--aisle-on-panel);font-size:12.5px}
	.aisle-preview__cta{width:100%;margin-top:4px;padding:9px 0;border-radius:18px;
		background:var(--aisle-bubble);color:var(--aisle-on-bubble);font-size:12.5px;
		font-weight:700;text-align:center}
	.aisle-preview__bubble{width:52px;height:52px;border-radius:50%;
		background:var(--aisle-bubble);box-shadow:0 6px 18px var(--aisle-shadow)}
	';
}
