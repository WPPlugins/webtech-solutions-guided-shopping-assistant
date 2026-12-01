<?php
/**
 * Aisle — the setup screen (S-14).
 *
 * Shows the opening question Aisle derived from the store's own
 * categories, and lets a merchant rename, reorder, or drop options.
 *
 * **It is a confirmation screen, not a prerequisite.** Nothing here has
 * to be visited for the assistant to work — `aisle_need_options()`
 * falls back to the generated set whenever nothing is stored. That is
 * deliberate: WooCommerce requires products to function without
 * extensive configuration, and a setup screen you must complete before
 * anything happens is the same failure as a hardcoded map, with extra
 * steps.
 *
 * So this screen exists to let a merchant *disagree* with the defaults,
 * not to collect the defaults from them.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the setup screen.
 *
 * @return void
 */
function aisle_page_setup() {

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$notice = '';

	if ( isset( $_POST['aisle_save_questions'] ) && check_admin_referer( 'aisle_questions' ) ) {

		$order = isset( $_POST['order'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['order'] ) ) : array();

		/* Labels are the merchant's own words, so they are sanitised
			rather than validated. Sanitised HERE rather than deeper in,
			where aisle_questions_from_input() also does it: this is one
			of the four sniffs that reject a plugin from WordPress.org,
			and a suppression on a security sniff makes `lint:security`
			worth less than it costs.

			The slugs beside them are a different matter — those are
			checked against the catalogue, which is what stops a
			hand-edited form pointing the assistant at a term the store
			does not have. */
		$labels = isset( $_POST['label'] )
			? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['label'] ) )
			: array();

		aisle_save_questions( aisle_questions_from_input( $labels, $order ) );

		$notice = __( 'Opening question saved.', 'webtech-solutions-guided-shopping-assistant' );
	}

	/*
	 * Custom orders: one switch, and an address it cannot be switched on
	 * without (#5, #6).
	 *
	 * Validated rather than sanitised into silence. An address that
	 * `is_email()` rejects turns the feature **off** and says so, because
	 * the alternative is a shop that believes it is collecting requests
	 * and is not — and the customer has already been told theirs was
	 * sent.
	 */

	if ( isset( $_POST['aisle_reset_questions'] ) && check_admin_referer( 'aisle_questions' ) ) {
		aisle_save_questions( array() );
		$notice = __( 'Reverted to the categories found in your catalogue.', 'webtech-solutions-guided-shopping-assistant' );
	}

	if ( isset( $_POST['aisle_save_packs'] ) && check_admin_referer( 'aisle_questions' ) ) {
		$chosen = isset( $_POST['packs'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['packs'] ) ) : array();
		aisle_save_packs( $chosen );
		$notice = __( 'Vocabulary packs saved.', 'webtech-solutions-guided-shopping-assistant' );
	}

	if ( isset( $_POST['aisle_build'] ) && check_admin_referer( 'aisle_questions' ) ) {
		$indexed = (int) aisle_build_index();
		/* translators: %d is the number of products added to the search index. */
		$notice = sprintf( _n( '%d product indexed.', '%d products indexed.', $indexed, 'webtech-solutions-guided-shopping-assistant' ), $indexed );
	}

	$questions = aisle_need_options();

	/* The whole catalogue, not the shortlist Aisle proposes. A merchant
		who wants a category Aisle did not suggest could not previously
		pick it — the list and the validation both came from the
		proposal (#7). `aisle_generate_questions()` still decides what
		is ticked by default. */
	$generated    = aisle_available_questions();
	$suggested    = aisle_generate_questions();
	$is_custom    = null !== aisle_stored_questions();
	$indexed      = aisle_index_count();
	$active_packs = aisle_active_packs();
	$progress     = aisle_index_progress();

	/* Seen once, so the Plugins-screen notice that points here can stop
		pointing (D6, 1.0.15). */
	if ( ! get_option( 'aisle_setup_seen' ) ) {
		update_option( 'aisle_setup_seen', 1, false );
	}

	/*
	 * Offered first, everything else after (M1, 1.0.15).
	 *
	 * Every category in the store used to get a row in catalogue order —
	 * about ninety on the test store, 8,559px of page — and the eight
	 * actually offered were scattered through it. The offered rows now
	 * come first, in the order shoppers see them, and the rest follow
	 * behind "Show all". Saving reads the ticked boxes in page order, so
	 * this order is also what keeps the merchant's order when they save
	 * and puts a newly ticked category at the end rather than somewhere
	 * in the middle.
	 */
	$offered = array();
	$others  = array();

	foreach ( $generated as $slug => $option ) {
		$live = $is_custom ? isset( $questions[ $slug ] ) : isset( $suggested[ $slug ] );

		if ( ! $live ) {
			$others[ $slug ] = $option;
		}
	}

	foreach ( array_keys( $questions ) as $slug ) {
		if ( isset( $generated[ $slug ] ) && ! isset( $others[ $slug ] ) ) {
			$offered[ $slug ] = $generated[ $slug ];
		}
	}

	foreach ( $generated as $slug => $option ) {
		if ( ! isset( $offered[ $slug ] ) && ! isset( $others[ $slug ] ) ) {
			$offered[ $slug ] = $option;
		}
	}

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Shopping Assistant setup', 'webtech-solutions-guided-shopping-assistant' ); ?></h1>

		<?php if ( $notice ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<?php
		/*
		 * The index first (M1, M3 — 1.0.15).
		 *
		 * Nothing works until it exists, and until 1.0.15 the only place
		 * that said so was a warning here, while the button that fixed
		 * it was the last thing on the page and the status itself lived
		 * on Search Test.
		 */
		if ( 'running' === $progress['state'] ) {
			$aisle_index_text = sprintf(
				/* translators: 1: products read so far, 2: products in the catalogue. */
				__( 'Reading your catalogue in the background: %1$s of %2$s products. The assistant appears on your store when it finishes — reload this page to see how far it has got.', 'webtech-solutions-guided-shopping-assistant' ),
				number_format_i18n( (int) $progress['done'] ),
				number_format_i18n( (int) $progress['total'] )
			);
			$aisle_index_edge = '#dba617';
		} elseif ( ! $indexed ) {
			$aisle_index_text = __( 'Not built yet. Shoppers do not see the assistant until it has read your catalogue once.', 'webtech-solutions-guided-shopping-assistant' );
			$aisle_index_edge = '#d63638';
		} else {
			$aisle_built      = aisle_index_built_at();
			$aisle_index_text = sprintf(
				/* translators: 1: a number of products, 2: a date and time. */
				__( '%1$s products indexed, last built %2$s. The assistant is live on your store, and the index is rebuilt every night.', 'webtech-solutions-guided-shopping-assistant' ),
				number_format_i18n( (int) $indexed ),
				$aisle_built ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $aisle_built ) : __( 'never', 'webtech-solutions-guided-shopping-assistant' )
			);
			$aisle_index_edge = '#00a32a';
		}
		?>

		<div class="aisle-index-box" style="max-width:46em;margin:16px 0 18px;padding:12px 18px;border:1px solid #c3c4c7;border-left:4px solid <?php echo esc_attr( $aisle_index_edge ); ?>;background:#fff">
			<h2 style="margin:4px 0 6px"><?php esc_html_e( 'Search index', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>
			<p style="margin:0 0 10px"><?php echo esc_html( $aisle_index_text ); ?></p>
			<form method="post" style="margin:0 0 4px">
				<?php wp_nonce_field( 'aisle_questions' ); ?>
				<button type="submit" name="aisle_build" value="1" class="button<?php echo $indexed ? '' : ' button-primary'; ?>">
					<?php
					echo $indexed
						? esc_html__( 'Rebuild the index now', 'webtech-solutions-guided-shopping-assistant' )
						: esc_html__( 'Build the index now', 'webtech-solutions-guided-shopping-assistant' );
					?>
				</button>
				<span class="description" style="display:block;margin-top:6px"><?php esc_html_e( 'A few seconds per hundred products. Rebuild after a large import rather than waiting for the night.', 'webtech-solutions-guided-shopping-assistant' ); ?></span>
			</form>
		</div>

		<?php
		/*
		 * What was left out, and why (S-26).
		 *
		 * Products Aisle cannot handle used to be dropped in silence. On
		 * a store selling subscriptions or bookings that is most of the
		 * catalogue, and the merchant was left with an assistant that
		 * found nothing and no way to find out why.
		 */
		$aisle_skipped = aisle_skip_summary();
		?>

		<?php if ( $aisle_skipped['total'] > 0 ) : ?>
			<div class="notice notice-info">
				<p>
					<strong>
						<?php
						printf(
							/* translators: %s is a number of products. */
							esc_html( _n( '%s product was not added to the index.', '%s products were not added to the index.', $aisle_skipped['total'], 'webtech-solutions-guided-shopping-assistant' ) ),
							esc_html( number_format_i18n( $aisle_skipped['total'] ) )
						);
						?>
					</strong>
				</p>
				<ul style="margin:0 0 8px 18px;list-style:disc">
					<?php foreach ( aisle_skip_reason_labels() as $aisle_key => $aisle_label ) : ?>
						<?php if ( empty( $aisle_skipped['reasons'][ $aisle_key ] ) ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<li>
							<?php
							printf(
								/* translators: 1: a number of products, 2: the reason they were skipped. */
								esc_html__( '%1$s — %2$s', 'webtech-solutions-guided-shopping-assistant' ),
								'<strong>' . esc_html( number_format_i18n( $aisle_skipped['reasons'][ $aisle_key ] ) ) . '</strong>',
								esc_html( $aisle_label )
							);
							?>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php if ( ! empty( $aisle_skipped['types'] ) ) : ?>
					<p class="description">
						<?php esc_html_e( 'The assistant adds simple and variable products to a cart. Other types need information it never asked the customer for — a date, a subscription term, a set of choices — so it leaves them alone rather than adding something that would be wrong. Skipped by type:', 'webtech-solutions-guided-shopping-assistant' ); ?>
						<?php
						$aisle_parts = array();

						foreach ( $aisle_skipped['types'] as $aisle_type => $aisle_count ) {
							$aisle_parts[] = '<code>' . esc_html( $aisle_type ) . '</code> &times; ' . esc_html( number_format_i18n( $aisle_count ) );
						}

						echo wp_kses_post( implode( ', ', $aisle_parts ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'What the assistant offers', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

		<p class="description" style="max-width:46em">
			<?php
			esc_html_e(
				'The assistant asks customers what they are looking for. These are the choices it offers, taken from your product categories and ordered by how much of your catalogue sits behind each one. You can rename them, reorder them, or remove any you would rather not offer.',
				'webtech-solutions-guided-shopping-assistant'
			);
			?>
		</p>

		<form method="post">
			<?php wp_nonce_field( 'aisle_questions' ); ?>

			<div class="aisle-setup-cats">

				<?php
				/*
				 * Two one-click ways to fill the column.
				 *
				 * A store with a hundred categories is a hundred clicks to
				 * offer them all, and the merchant most likely to want that
				 * is the one with the biggest catalogue. **Suggested** is
				 * the more useful of the two: it puts the table back to what
				 * Aisle worked out from the catalogue without discarding the
				 * labels the merchant has typed, which "Use what Aisle
				 * found" does discard.
				 *
				 * Both are plain checkboxes rather than buttons because they
				 * are not form submissions — nothing is saved until Save is
				 * pressed, and a button that only ticks boxes reads as
				 * though it did more than that.
				 */
				?>
				<p style="max-width:46em;margin-bottom:6px">
					<label style="margin-right:18px">
						<input type="checkbox" id="aisle-offer-all">
						<?php esc_html_e( 'Offer every category', 'webtech-solutions-guided-shopping-assistant' ); ?>
					</label>
					<label>
						<input type="checkbox" id="aisle-offer-suggested">
						<?php
						printf(
							/* translators: %d is how many categories are suggested. */
							esc_html__( 'Offer just the %d suggested', 'webtech-solutions-guided-shopping-assistant' ),
							count( $suggested )
						);
						?>
					</label>
					<span class="description" style="display:block;margin-top:4px">
						<?php esc_html_e( 'Neither saves anything on its own — they only tick the boxes below. Press Save when the column looks right.', 'webtech-solutions-guided-shopping-assistant' ); ?>
					</span>
				</p>

				<?php
				/* Shown by the script that makes them work, so a page
					without it is a plain, complete table rather than one
					with controls that do nothing. */
				?>
				<p class="aisle-cat-tools" style="max-width:46em;margin:10px 0 8px" hidden>
					<label for="aisle-cat-filter" class="screen-reader-text"><?php esc_html_e( 'Find a category', 'webtech-solutions-guided-shopping-assistant' ); ?></label>
					<input type="search" id="aisle-cat-filter" class="regular-text" placeholder="<?php esc_attr_e( 'Find a category…', 'webtech-solutions-guided-shopping-assistant' ); ?>">
					<?php if ( $others ) : ?>
						<button
							type="button"
							class="button-link"
							id="aisle-show-all"
							aria-expanded="false"
							style="margin-left:12px"
							data-more="<?php echo esc_attr( sprintf( /* translators: %d is a number of categories. */ _n( 'Show the other %d category', 'Show the other %d categories', count( $others ), 'webtech-solutions-guided-shopping-assistant' ), count( $others ) ) ); ?>"
							data-less="<?php esc_attr_e( 'Show only the ones offered', 'webtech-solutions-guided-shopping-assistant' ); ?>"
						>
							<?php
							printf(
								/* translators: %d is a number of categories. */
								esc_html( _n( 'Show the other %d category', 'Show the other %d categories', count( $others ), 'webtech-solutions-guided-shopping-assistant' ) ),
								count( $others )
							);
							?>
						</button>
					<?php endif; ?>
				</p>

				<table class="widefat striped" style="max-width:46em">
					<thead>
						<tr>
							<th style="width:6em"><?php esc_html_e( 'Offer it', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
							<th><?php esc_html_e( 'What the customer sees', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
							<th style="width:10em"><?php esc_html_e( 'Products', 'webtech-solutions-guided-shopping-assistant' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( array( $offered, $others ) as $aisle_group => $aisle_rows ) : ?>
						<?php foreach ( $aisle_rows as $slug => $option ) : ?>
							<?php
							/* Ticked if the merchant chose it, or — before they
								have chosen anything — if Aisle proposes it. */
							$live  = 0 === $aisle_group;
							$label = isset( $questions[ $slug ] ) ? $questions[ $slug ]['label'] : $option['label'];

							/* Indented only among the rest, which keep the
								catalogue's own order; the offered rows are in
								the shopper's order, where a tree means nothing. */
							$depth = 1 === $aisle_group && isset( $option['depth'] ) ? (int) $option['depth'] : 0;
							?>
							<tr class="aisle-cat-row<?php echo 1 === $aisle_group ? ' aisle-row-more' : ''; ?>" data-find="<?php echo esc_attr( strtolower( $label . ' ' . $option['label'] . ' ' . $slug ) ); ?>">
								<td>
									<input
										type="checkbox"
										class="aisle-offer"
										name="order[]"
										value="<?php echo esc_attr( $slug ); ?>"
										data-suggested="<?php echo isset( $suggested[ $slug ] ) ? '1' : '0'; ?>"
										aria-label="<?php echo esc_attr( sprintf( /* translators: %s is a category name. */ __( 'Offer %s', 'webtech-solutions-guided-shopping-assistant' ), $label ) ); ?>"
										<?php checked( $live ); ?>
									>
								</td>
								<td>
									<input
										type="text"
										class="regular-text"
										name="label[<?php echo esc_attr( $slug ); ?>]"
										value="<?php echo esc_attr( $label ); ?>"
										aria-label="<?php echo esc_attr( sprintf( /* translators: %s is a category slug. */ __( 'What the customer sees for %s', 'webtech-solutions-guided-shopping-assistant' ), $slug ) ); ?>"
										style="margin-left:<?php echo (int) ( $depth * 18 ); ?>px"
									>
									<p class="description" style="margin-left:<?php echo (int) ( $depth * 18 ); ?>px">
										<code><?php echo esc_html( $slug ); ?></code>
										<?php if ( isset( $suggested[ $slug ] ) ) : ?>
											— <?php esc_html_e( 'suggested', 'webtech-solutions-guided-shopping-assistant' ); ?>
										<?php endif; ?>
									</p>
								</td>
								<td><?php echo esc_html( number_format_i18n( $option['count'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endforeach; ?>
					<?php if ( ! $generated ) : ?>
						<tr>
							<td colspan="3">
								<?php esc_html_e( 'No product categories with products in them were found. Add some categories to your products and reload this page.', 'webtech-solutions-guided-shopping-assistant' ); ?>
							</td>
						</tr>
					<?php endif; ?>
					</tbody>
				</table>

				<?php
				/*
				 * Directly under the table it saves (M2, 1.0.15), and held
				 * on screen while the table scrolls past (M1).
				 *
				 * In the Pro build this button used to come after Custom
				 * orders and that section's own button, so the main Save of
				 * the page read as part of Custom orders. Sticky inside the
				 * categories block only: it stays in view while the rows do,
				 * and scrolls away with them.
				 */
				?>
				<div class="aisle-savebar" style="position:sticky;bottom:0;z-index:10;max-width:46em;margin-top:0;padding:12px 0;border-top:1px solid #dcdcde;background:#f0f0f1">
					<button type="submit" name="aisle_save_questions" class="button button-primary">
						<?php esc_html_e( 'Save', 'webtech-solutions-guided-shopping-assistant' ); ?>
					</button>

					<?php if ( $is_custom ) : ?>
						<button type="submit" name="aisle_reset_questions" class="button">
							<?php esc_html_e( 'Use what was found', 'webtech-solutions-guided-shopping-assistant' ); ?>
						</button>
					<?php endif; ?>

					<span class="description" style="display:inline-block;max-width:30em;margin-left:8px;vertical-align:middle">
						<?php if ( $is_custom ) : ?>
							<?php esc_html_e( 'You have edited this list. The assistant keeps your version, even as your catalogue changes.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Not changed yet, so the assistant keeps this list up to date with your catalogue on its own.', 'webtech-solutions-guided-shopping-assistant' ); ?>
						<?php endif; ?>
					</span>
				</div>
			</div>


			<h2><?php esc_html_e( 'What your catalogue taught the assistant', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

			<?php
			$aisle_learned    = aisle_vocabulary_map();
			$aisle_learned_at = (string) get_option( 'aisle_vocabulary_built_at', '' );
			?>

			<p class="description" style="max-width:46em">
				<?php
				esc_html_e(
					'Every time the index is built, the assistant reads your products and works out which words belong to which part of your shop. Nothing to set up — this is what it found.',
					'webtech-solutions-guided-shopping-assistant'
				);
				?>
			</p>

			<?php if ( $aisle_learned ) : ?>
				<p>
					<strong>
						<?php
						printf(
							/* translators: %s is a number of learned words. */
							esc_html( _n( '%s word learned from your products', '%s words learned from your products', count( $aisle_learned ), 'webtech-solutions-guided-shopping-assistant' ) ),
							esc_html( number_format_i18n( count( $aisle_learned ) ) )
						);
						?>
					</strong>
					<?php if ( '' !== $aisle_learned_at ) : ?>
						<span class="description">
							—
							<?php
							printf(
								/* translators: %s is a date and time. */
								esc_html__( 'last read %s', 'webtech-solutions-guided-shopping-assistant' ),
								esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $aisle_learned_at ) )
							);
							?>
						</span>
					<?php endif; ?>
				</p>

				<p style="max-width:46em">
					<?php
					$aisle_preview = array();

					foreach ( array_slice( $aisle_learned, 0, 24, true ) as $aisle_word => $aisle_entry ) {
						$aisle_preview[] = '<code>' . esc_html( $aisle_word ) . '</code>';
					}

					echo wp_kses_post( implode( ' ', $aisle_preview ) );
					?>
				</p>
			<?php else : ?>
				<p><em><?php esc_html_e( 'Nothing yet — build the search index and the assistant will read your catalogue.', 'webtech-solutions-guided-shopping-assistant' ); ?></em></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Vocabulary packs', 'webtech-solutions-guided-shopping-assistant' ); ?></h2>

			<p class="description" style="max-width:46em">
				<?php
				esc_html_e(
					'On top of what it learned above, the assistant ships three vocabularies of trade language — the words customers use that never appear in a product title. It picks these from your categories; change them if it guessed wrong.',
					'webtech-solutions-guided-shopping-assistant'
				);
				?>
			</p>

			<table class="widefat striped" style="max-width:46em">
				<tbody>
				<?php foreach ( aisle_available_packs() as $pack_key => $pack ) : ?>
					<tr>
						<td style="width:6em">
							<input
								type="checkbox"
								name="packs[]"
								value="<?php echo esc_attr( $pack_key ); ?>"
								<?php checked( in_array( $pack_key, $active_packs, true ) ); ?>
							>
						</td>
						<td>
							<strong><?php echo esc_html( $pack['label'] ); ?></strong>
							<p class="description">
								<?php
								printf(
									/* translators: %d is a number of vocabulary entries. */
									esc_html( _n( '%d phrase', '%d phrases', count( $pack['entries'] ), 'webtech-solutions-guided-shopping-assistant' ) ),
									count( $pack['entries'] )
								);
								?>
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<p>
				<button type="submit" name="aisle_save_packs" class="button">
					<?php esc_html_e( 'Save packs', 'webtech-solutions-guided-shopping-assistant' ); ?>
				</button>
			</p>

		</form>
	</div>
	<?php
}

add_action( 'admin_enqueue_scripts', 'aisle_setup_assets' );

/**
 * The two "offer every / offer suggested" checkboxes on the Setup screen.
 *
 * A dozen lines of jQuery, inline, on one screen. jQuery is already in
 * `wp-admin` and nothing is fetched from anywhere, which is the only
 * kind of dependency this plugin is allowed.
 *
 * ## The hook name is computed, never written down
 *
 * WordPress builds an admin page hook from `sanitize_title()` of the
 * **menu title**, and S-32 lets a merchant rename that. Comparing
 * against a literal `aisle_page_aisle-setup` is what broke the colour
 * pickers on every white-labelled install (Crew Store C3) — two
 * Marketplace features, each breaking the other. `get_plugin_page_hookname()` is
 * the same fix, applied before the bug rather than after it.
 *
 * @param string $hook Current admin page hook.
 * @return void
 */
function aisle_setup_assets( $hook ) {

	/* Setup IS the parent menu — `add_menu_page()` registers the slug
		and `add_submenu_page()` reuses it so the first entry is not a
		duplicate. Its hook is therefore the top-level one rather than
		a child's, which is why this passes an empty parent where
		`aisle_settings_assets()` passes `aisle_menu_parent()`.
		**Probed in the container, not reasoned about** — see the work
		log; the same guess made about the Settings hook was wrong and
		cost a Marketplace feature. */
	if ( get_plugin_page_hookname( aisle_menu_parent(), '' ) !== $hook ) {
		return;
	}

	wp_add_inline_script(
		'jquery-core',
		'jQuery(function($){' .
			'var boxes=$(".aisle-offer");' .
			'if(!boxes.length){return;}' .
			'var all=$("#aisle-offer-all"),sug=$("#aisle-offer-suggested");' .
			/* Neither header box is a state the form stores, so both are
				cleared whenever a row is touched by hand. Left ticked they
				would claim the column still matches them when it does not. */
			'var sync=function(){' .
				'all.prop("checked",boxes.length===boxes.filter(":checked").length);' .
				'sug.prop("checked",boxes.filter(":checked").length===boxes.filter("[data-suggested=\'1\']").length' .
					'&&boxes.filter(":checked").not("[data-suggested=\'1\']").length===0' .
					'&&boxes.filter("[data-suggested=\'1\']").length>0);' .
			'};' .
			'all.on("change",function(){boxes.prop("checked",$(this).is(":checked"));sync();});' .
			/* Unticking "suggested" is not an instruction to clear the
				table — it only means the column no longer matches. */
			'sug.on("change",function(){' .
				'if(!$(this).is(":checked")){sync();return;}' .
				'boxes.each(function(){$(this).prop("checked",$(this).attr("data-suggested")==="1");});' .
				'sync();' .
			'});' .
			'boxes.on("change",sync);' .
			'sync();' .
			/* Offered first, the rest behind "Show all", and a box that
				finds a category by name (M1, 1.0.15). A ticked box hidden
				behind the toggle is still submitted, so hiding it never
				changes what Save does. */
			'var tools=$(".aisle-cat-tools"),rows=$(".aisle-cat-row"),more=$("#aisle-show-all"),find=$("#aisle-cat-filter"),open=false;' .
			'if(!rows.length){return;}' .
			'tools.prop("hidden",false);' .
			'var apply=function(){' .
				'var q=$.trim(find.val()||"").toLowerCase();' .
				'rows.each(function(){' .
					'var row=$(this),hit=!q||(row.attr("data-find")||"").indexOf(q)>-1;' .
					'row.toggle(hit&&(open||!!q||!row.hasClass("aisle-row-more")));' .
				'});' .
			'};' .
			'more.on("click",function(){' .
				'open=!open;' .
				'more.text(open?more.attr("data-less"):more.attr("data-more")).attr("aria-expanded",open?"true":"false");' .
				'apply();' .
			'});' .
			'find.on("input",apply);' .
			'apply();' .
		'});',
		'after'
	);
}
