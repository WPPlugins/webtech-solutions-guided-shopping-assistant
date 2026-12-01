<?php
/**
 * Aisle — product-type resolution (S-19).
 *
 * One question, answered in one place: **given a product, what exactly
 * would we put in the cart, and can we?**
 *
 * This exists because `WC()->cart->add_to_cart( $parent_id )` on a
 * variable product **returns false and adds nothing**. The customer
 * clicks Add and the line simply does not move. It is not an error they
 * can report and it is not visible in any log — the highest-probability
 * support ticket in the product, on the store types most likely to buy
 * it, since apparel and supplements are majority-variable.
 *
 * The rule everything here serves: **never propose something that
 * cannot be added.** Either resolve a concrete purchasable target, or
 * decline the product before a customer ever sees it.
 *
 * Nothing here calls out to anything.
 *
 * @package Aisle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The product types Aisle will add to a cart for a customer.
 *
 * **An allowlist, and that is the whole of S-26.**
 *
 * This was a denylist until 2026-08-19 — `grouped` and `external` were
 * excluded and everything else was assumed safe. That is exactly
 * backwards for a plugin that will be installed next to extensions
 * nobody here has ever seen. WooCommerce lets any extension register a
 * product type through the `product_type` taxonomy and the
 * `woocommerce_product_class` filter, so `subscription`,
 * `variable-subscription`, `booking` and `bundle` all sailed straight
 * through and were treated as ordinary products: added to a cart at a
 * price that means nothing, with no booking date, no subscription term
 * and no bundle configuration.
 *
 * Woo names incompatibility with those three specifically as a
 * rejection cause, and this is the failure they mean.
 *
 * Inverted, the property becomes structural: Aisle handles the two
 * types it genuinely understands and declines everything else,
 * **including types that do not exist yet**. No amount of testing
 * against today's extensions can buy that; only the direction of the
 * list can.
 *
 * ## Why these two
 *
 * - **simple** — one product, one price, one thing in the cart.
 * - **variable** — resolved to a concrete variation by
 *   `aisle_resolve_variation()` (S-19), so what reaches the cart is
 *   again one thing at one price.
 *
 * Everything else either has no price of its own (`grouped`), checks
 * out somewhere else (`external`), or needs information the assistant
 * never asked the customer for — a date, a term, a set of choices.
 *
 * ## Opting a type back in
 *
 * The filter exists for the case this design cannot anticipate: an
 * extension whose product type behaves exactly like a simple product,
 * or a merchant who knows their own catalogue better than this does.
 *
 *     add_filter( 'aisle_auto_add_types', function ( $types ) {
 *         $types[] = 'my-simple-like-type';
 *         return $types;
 *     } );
 *
 * @return string[] Product type slugs.
 */
function aisle_auto_add_types() {

	return (array) apply_filters( 'aisle_auto_add_types', array( 'simple', 'variable' ) );
}

/**
 * Whether the assistant may auto-add this product.
 *
 * Checked at index time so an unsupported type never reaches a
 * proposal, and again at render time because defence in depth costs one
 * comparison and the catalogue can change between the two.
 *
 * @param WC_Product|null $product Product object.
 * @return bool
 */
function aisle_can_auto_add( $product ) {

	if ( ! $product ) {
		return false;
	}

	return in_array( $product->get_type(), aisle_auto_add_types(), true );
}

/**
 * What the last index build skipped, and why.
 *
 * Exists so silent exclusion becomes visible (S-26). A store selling
 * subscriptions or bookings would otherwise index almost nothing and
 * show its merchant a working assistant that finds no products, with a
 * bare "skipped" count and no explanation. That reads as a broken
 * plugin, and the merchant would be right to think so.
 *
 * @return array{total:int,reasons:array<string,int>,types:array<string,int>}
 */
function aisle_skip_summary() {

	$stored = get_option( 'aisle_index_skip_reasons', array() );

	$reasons = isset( $stored['reasons'] ) && is_array( $stored['reasons'] ) ? $stored['reasons'] : array();
	$types   = isset( $stored['types'] ) && is_array( $stored['types'] ) ? $stored['types'] : array();

	arsort( $types );

	return array(
		'total'   => (int) get_option( 'aisle_index_skipped', 0 ),
		'reasons' => array_map( 'absint', $reasons ),
		'types'   => array_map( 'absint', $types ),
	);
}

/**
 * A human sentence for each skip reason.
 *
 * @return array<string,string>
 */
function aisle_skip_reason_labels() {

	return array(
		'type'      => __( 'a product type the assistant does not add to a cart', 'webtech-solutions-guided-shopping-assistant' ),
		/* No longer "out of stock, or with no price". Stock stopped
			being an index-time question in #4, so a merchant reading
			this count would have been told the wrong reason. */
		'unbuyable' => __( 'no price, or nothing concrete to add to a cart', 'webtech-solutions-guided-shopping-assistant' ),
		'hidden'    => __( 'hidden from your catalogue', 'webtech-solutions-guided-shopping-assistant' ),
		'no_text'   => __( 'no words to search on', 'webtech-solutions-guided-shopping-assistant' ),
	);
}

/**
 * Whether a backorderable product counts as available (S-20).
 *
 * **Default: yes.** A merchant who turned backorders on for a product
 * did so in order to keep selling it, and WooCommerce's own
 * `is_in_stock()` agrees — it is true for `onbackorder`. Defaulting to
 * "no" would quietly hide inventory a store deliberately chose to
 * offer.
 *
 * A store that treats backorders as a fulfilment problem rather than a
 * sale can turn it off, and then the assistant proposes only what is
 * physically on the shelf.
 *
 * Overridable from `wp-config.php` for the same reason as everything in
 * `aisle_config()` — a staging site should be able to differ from
 * production without a database edit.
 *
 * @return bool
 */
function aisle_backorders_available() {

	if ( defined( 'AISLE_BACKORDERS_AVAILABLE' ) ) {
		return (bool) AISLE_BACKORDERS_AVAILABLE;
	}

	return (bool) get_option( 'aisle_backorders_available', 1 );
}

/**
 * Whether this product's stock allows the assistant to propose it.
 *
 * The distinction WooCommerce draws, and the one that matters here:
 *
 * - `outofstock`   — never proposable.
 * - `onbackorder`  — `is_in_stock()` returns **true**, so this is the
 *                    case the setting exists for.
 * - `instock`      — proposable.
 *
 * @param WC_Product|null $product Product or variation.
 * @return bool
 */
function aisle_stock_allows( $product ) {

	if ( ! $product || ! $product->is_in_stock() ) {
		return false;
	}

	if ( aisle_backorders_available() ) {
		return true;
	}

	return 'onbackorder' !== $product->get_stock_status();
}

/* The most of any one line the list will ever hold — the same 99 the
	list itself has always clamped a quantity to (`aisle_merge_list()`,
	the qty operation). Named so the quantity passes and the cart agree
	on it rather than each carrying its own copy. */
define( 'AISLE_LINE_QTY_HARD', 99 );

/**
 * The most of one product the cart will actually accept for this line.
 *
 * ## Why this exists
 *
 * Nothing asked it before 1.0.12. The quantity passes raise a line to
 * six — and since 1.0.12 further, when the budget calls for it — and
 * `WC_Cart::add_to_cart()` refuses a quantity larger than the stock
 * **outright**: it adds nothing, raises a notice the panel never shows,
 * and returns false. So a product with four left, proposed at six, was a
 * line whose Add button silently did nothing — the 1.0.9 symptom,
 * reached by a different road, on any store that manages stock.
 *
 * Asked of the concrete thing that goes in the cart: the variation, not
 * its parent, because a variation can carry its own stock. WooCommerce's
 * own `get_max_purchase_quantity()` already folds in "sold individually"
 * (one), backorders and unmanaged stock (no limit), and a variation whose
 * stock is managed at the parent — so this reuses the shop's answer rather
 * than writing a second one.
 *
 * @param int $product_id   Parent or simple product id.
 * @param int $variation_id Variation id, or 0.
 * @return int At most `AISLE_LINE_QTY_HARD`; 0 when nothing can be added.
 */
function aisle_line_ceiling( $product_id, $variation_id = 0 ) {

	$product = wc_get_product( $variation_id ? (int) $variation_id : (int) $product_id );

	if ( ! $product ) {
		return 0;
	}

	$max = (int) $product->get_max_purchase_quantity();

	/* -1 is WooCommerce for "no limit". */
	if ( $max < 0 ) {
		return AISLE_LINE_QTY_HARD;
	}

	return max( 0, min( AISLE_LINE_QTY_HARD, $max ) );
}

/**
 * Resolve what would actually go in the cart for a product.
 *
 * Returns `false` when nothing can be — which is the useful answer, and
 * the one that keeps unbuyable things out of proposals.
 *
 * For a variable product this picks **the cheapest variation a customer
 * could actually buy**, not the cheapest variation. Those differ
 * whenever the cheapest size is out of stock, and picking the wrong one
 * shows a price nobody can pay and then fails on Add — the exact silent
 * failure this slice exists to remove.
 *
 * @param WC_Product|null $product       Product object.
 * @param int             $preferred     Variation the customer chose, or 0.
 * @param bool            $require_stock Whether stock has to allow it. False only for the index.
 * @return array|false Shape: variation_id, price, label.
 */
function aisle_purchasable_target( $product, $preferred = 0, $require_stock = true ) {

	if ( ! $product ) {
		return false;
	}

	if ( ! aisle_can_auto_add( $product ) ) {
		return false;
	}

	if ( $product->is_type( 'variable' ) ) {
		return aisle_resolve_variation( $product, $preferred, $require_stock );
	}

	/*
	 * Simple and any other addable type.
	 *
	 * `is_purchasable()` alone was the whole check before **S-20**, and
	 * it says nothing about stock: the assistant would confidently
	 * build a list of things nobody could buy, then fail on Add with no
	 * explanation the customer could see.
	 */
	if ( ! $product->is_purchasable() ) {
		return false;
	}

	if ( $require_stock && ! aisle_stock_allows( $product ) ) {
		return false;
	}

	return array(
		'variation_id' => 0,
		'price'        => (float) wc_get_price_to_display( $product ),
		'label'        => '',
	);
}

/**
 * What to store in the index for a product — **ignoring stock**.
 *
 * ## Why the index does not know about stock
 *
 * It used to. `aisle_index_run_chunk()` called
 * `aisle_purchasable_target()`, which checks stock, so an out-of-stock
 * product was never indexed at all. Selling out was handled correctly —
 * search re-checks stock on every result, so the product disappears
 * immediately — but **restocking was not**: the product had no index
 * row to come back to, and stayed invisible until somebody rebuilt the
 * whole index.
 *
 * Worse, nothing would have rebuilt it. The incremental reindex hooks
 * on `save_post_product` and `woocommerce_update_product`, and stock
 * moved by an order, a refund or a cancellation goes through
 * WooCommerce's stock functions without a CRUD save — so those hooks do
 * not fire. A shop whose stock moves would drift further from its index
 * the longer it traded.
 *
 * So stock is now purely a **live** filter, asked at search
 * (`includes/search.php`) and again at add time, where it was already
 * being asked. The index answers the slower question — is this a
 * published, visible product of a type Aisle can add, with a price —
 * and inventory movement never requires a rebuild in either direction.
 *
 * Crew Store finding #4, and it is what Juan asked for: *"doing this on
 * the indexing is not ideal because inventory moves a lot"*.
 *
 * **The trade:** the stored price may be a variation that is currently
 * out of stock, so a budget filter can let a product through that
 * renders dearer once the buyable variation is resolved. The index
 * price has always been an aid to filtering rather than the truth —
 * every render re-resolves it — and a slightly generous filter is the
 * right error next to a product that cannot be found at all.
 *
 * @param WC_Product|null $product Product object.
 * @return array|false
 */
function aisle_indexable_target( $product ) {
	return aisle_purchasable_target( $product, 0, false );
}

/**
 * Whether one variation is something Aisle may add on a customer's behalf.
 *
 * Extracted from `aisle_resolve_variation()` so that the default pick,
 * the options offered to the customer, and the validation of what they
 * chose all ask the same question. Three copies of this rule would be
 * three chances for the list to offer something the cart refuses.
 *
 * @param WC_Product|null $variation     Variation product.
 * @param bool            $require_stock Whether stock has to allow it.
 * @return bool
 */
function aisle_variation_is_buyable( $variation, $require_stock = true ) {

	if ( ! $variation || ! $variation->is_purchasable() ) {
		return false;
	}

	/* Variations checked stock from S-19 onward, because choosing an
		out-of-stock one fails on Add. S-20 routes that through the
		same rule so the backorder setting applies here too, rather
		than variations quietly following a different policy from
		simple products.

		`$require_stock` is false for one caller only — the index
		build, which is deliberately stock-blind. See
		`aisle_indexable_target()`. */
	if ( $require_stock && ! aisle_stock_allows( $variation ) ) {
		return false;
	}

	/*
	 * A variation may leave an attribute unset, which WooCommerce
	 * renders as "Any Colour" and treats as **the customer must
	 * choose**. `add_to_cart()` then rejects it with "Please choose
	 * product options", exactly like passing no variation at all.
	 *
	 * So a partially-specified variation is not something we can
	 * add on someone's behalf, however in stock it is. Skipping it
	 * here is what keeps the promise that anything proposed can
	 * actually be bought.
	 *
	 * Found by the S-19 gate: the realistic fixture declares Size
	 * and Colour but sets only Size, and all six of its proposed
	 * variable products failed to add.
	 */
	return ! in_array( '', aisle_variation_attributes( $variation->get_id() ), true );
}

/**
 * Every buyable variation of a variable product, cheapest first.
 *
 * ## Why a customer is now offered these
 *
 * Aisle used to pick the cheapest buyable variation and say so, and
 * that was the whole interaction. On the first real store a merchant
 * asked for a shirt in one of two colours and got Red added silently,
 * because Red was a penny cheaper. Nothing was broken — the assistant
 * did exactly what it was built to do — but a customer who cannot say
 * which colour they want is not being guided, they are being decided
 * for. Crew Store finding #12.
 *
 * @param WC_Product|null $product Product.
 * @return array List of variation_id, label, price.
 */
function aisle_variation_options( $product ) {

	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		return array();
	}

	$options = array();

	foreach ( $product->get_children() as $child_id ) {

		$variation = wc_get_product( $child_id );

		if ( ! aisle_variation_is_buyable( $variation ) ) {
			continue;
		}

		$options[] = array(
			'variation_id' => (int) $child_id,
			'price'        => (float) wc_get_price_to_display( $variation ),
			'label'        => aisle_variation_label( $variation ),
		);
	}

	usort(
		$options,
		static function ( $a, $b ) {
			return $a['price'] <=> $b['price'];
		}
	);

	return $options;
}

/* A pack larger than this is a wholesale case, not a thing a shopper
	puts in a basket, and a number that big in a product name is far more
	likely to be a tablet count, a gram weight or a model number. */
define( 'AISLE_MAX_PACK', 48 );

/**
 * How many individual units one item of this product contains.
 *
 * ## Why this is read out of the name
 *
 * WooCommerce has no idea that "Balboa Lager 12 Pack" is twelve beers
 * and "Balboa Lager Can 355ml" is one. There is no core field for it,
 * most stores do not use an attribute for it, and **a category cannot
 * answer it** — the pack and the single sit in the same category, which
 * is the whole problem. The name is where the merchant actually wrote
 * it down.
 *
 * Only **explicit pack notation** counts. "120 tablets" is a container
 * of one person's supply, not a pack of 120 servings, and reading it as
 * a pack would propose a single bottle to a hundred and twenty people.
 * So `N tablets`, `N mg`, `N g` and `N ml` are deliberately not
 * patterns here; `N pack`, `pack of N`, `N x <something>` and `N ct`
 * are.
 *
 * Portable by construction: these are numbers and a short list of words
 * in two languages, not a category and not a store's own vocabulary.
 *
 * @param string $name Product name.
 * @return int Units per item, at least 1.
 */
function aisle_pack_size( $name ) {

	$raw = remove_accents( strtolower( (string) $name ) );

	if ( '' === $raw ) {
		return 1;
	}

	/*
	 * A count followed by a pack word, in the four shapes merchants
	 * write it: a number then pack or pk; the words pack of, paquete de
	 * or caja de then a number; a number then x then another number, as
	 * in a case of cans; and a number then ct, count, units, unidades or
	 * piezas.
	 *
	 * In the multiplication shape the count is the FIRST number, which
	 * is why a volume followed by a case size does not match it.
	 */
	$patterns = array(
		'/(?<![a-z0-9])(\d{1,3})\s*-?\s*(?:pack|packs|pk)(?![a-z0-9])/',
		'/(?:pack\s+of|paquete\s+de|caja\s+de)\s*(\d{1,3})(?![a-z0-9])/',
		'/(?<![a-z0-9])(\d{1,3})\s*x\s*\d/',
		'/(?<![a-z0-9])(\d{1,3})\s*(?:ct|count|units|unidades|piezas)(?![a-z0-9])/',
	);

	foreach ( $patterns as $pattern ) {

		if ( preg_match( $pattern, $raw, $m ) ) {

			$size = (int) $m[1];

			if ( $size > 1 && $size <= AISLE_MAX_PACK ) {
				return $size;
			}
		}
	}

	return 1;
}

/**
 * Words for things a person gets through more than one of.
 *
 * **Terms, not categories.** The most expensive lesson in this codebase
 * is that a category slug belongs to one store and a word belongs to
 * the language, and this is the same shape as `aisle_ambiguous_terms()`
 * — English and Spanish together, because the first real store is in
 * Panama and its catalogue is both.
 *
 * Deliberately short, and deliberately only drinks. Juan's complaint
 * was specific: *"if the purchase is for 6 people how come they will
 * drink 2 beers only?"* Nobody has reported the same about shampoo, and
 * a list that guessed at every category would propose eight bottles of
 * mouthwash to a group who will share one. **Anything not named here
 * keeps the old behaviour of one.**
 *
 * @return array Rate => space-separated terms.
 */
function aisle_serving_terms() {

	/**
	 * Filters how many of a thing one person is assumed to get through.
	 *
	 * Keyed by rate. A store selling something else by the armful can
	 * add to this without touching the plugin.
	 *
	 * @param array $rates Rate => space-separated single words.
	 */
	return apply_filters(
		'aisle_serving_terms',
		array(

			/*
			 * Three each. A six-pack between six people is one beer
			 * each, which is not what anybody means by buying beer for
			 * six people.
			 *
			 * ## Every word here is unambiguously a drink
			 *
			 * A second tier was written and deleted before it shipped:
			 * `wine vino juice jugo water agua sparkling`, at two each.
			 * The probe answered it immediately — **Rose Water Facial
			 * Toner 200ml, quantity 12** — because `water` is a word
			 * that turns up all over a personal-care aisle. `juice` and
			 * `wine` are the same risk one step quieter.
			 *
			 * The cost of a false positive here is a customer being
			 * offered a dozen of something they wanted one of, which is
			 * worse than the miss it avoids: bottled water still gets
			 * quantity one, exactly as it does today. A merchant who
			 * sells it by the case can add the word through the filter.
			 */
			3 => 'beer beers lager lagers ale ales pilsner pilsener stout porter cider'
				. ' cerveza cervezas soda sodas cola colas seltzer tonic'
				. ' refresco refrescos gaseosa gaseosas',
		)
	);
}

/**
 * How many of this one person is assumed to get through.
 *
 * @param string $name Product name.
 * @return int At least 1.
 */
function aisle_serving_rate( $name ) {

	$raw = remove_accents( strtolower( (string) $name ) );

	if ( '' === $raw ) {
		return 1;
	}

	$best = 1;

	foreach ( aisle_serving_terms() as $rate => $terms ) {

		foreach ( preg_split( '/\s+/', (string) $terms, -1, PREG_SPLIT_NO_EMPTY ) as $term ) {

			/* Word boundaries, not `strpos`. The handover records
				`supplementware` inheriting the supplements category
				because a substring match was used for a single word,
				and "waterproof case" is the same mistake waiting. */
			if ( aisle_phrase_in( $raw, $term ) && (int) $rate > $best ) {
				$best = (int) $rate;
			}
		}
	}

	return $best;
}

/**
 * How many of this product to put on the list.
 *
 * The old answer was **always one**, and for a single shopper buying a
 * toothbrush that is right. For six people and a 355ml can of lager it
 * is the defect Juan reported: a list of two beers, and half the budget
 * unspent.
 *
 * `units wanted = people x rate`, then divided by what one item already
 * contains — so a 12-pack and a single can both arrive at roughly the
 * same amount of beer, which is the point. A product with no serving
 * rate stays at one however many people there are, because sharing is
 * the normal case for everything else on a shopping list.
 *
 * @param string $name    Product name.
 * @param int    $people  How many people the basket is for.
 * @param int    $ceiling Most units to propose, 0 for the default cap.
 * @return int At least 1.
 */
function aisle_line_quantity( $name, $people, $ceiling = 0 ) {

	$rate = aisle_serving_rate( $name );

	/* Not a per-person product: one, exactly as before. */
	if ( $rate < 2 ) {
		return 1;
	}

	$people = max( 1, (int) $people );
	$pack   = aisle_pack_size( $name );

	$wanted = (int) ceil( ( $people * $rate ) / $pack );

	$cap = $ceiling > 0 ? (int) $ceiling : 12;

	return max( 1, min( $wanted, $cap ) );
}

/**
 * A variable product's attributes, as axes a customer can move along.
 *
 * ## Why a flat list of variations was not enough
 *
 * S-19 showed which variation had been chosen; Crew Store #12 made it
 * changeable, with one dropdown holding every buyable variation. That
 * works for a product with three colours and stops working at the size
 * a real shop actually sells: four colours and five sizes is a single
 * dropdown of twenty entries reading "Colour: Navy, Size: Medium", and
 * a customer who only wants a bigger size has to read all twenty to
 * find the one that differs in the way they meant. Juan's words: *"I
 * need the variable products to have the option to change it in the
 * list with a dropdown for each attribute type it has."*
 *
 * One control per attribute is how WooCommerce's own product page asks,
 * and it is how the question is actually shaped — *which colour* and
 * *which size* are two questions, not twenty answers.
 *
 * ## Built from what is buyable, never from what is declared
 *
 * The axes come from the variations that survive
 * `aisle_variation_is_buyable()`, not from the parent's declared
 * attribute options. A parent declares every colour it has ever sold;
 * offering one whose variation is out of stock, unpurchasable or
 * half-specified would put the customer on a combination that then
 * fails at Add — which is the failure this whole file exists to
 * prevent. The parent is consulted for **order and wording only**, so
 * sizes read S, M, L rather than alphabetically.
 *
 * @param WC_Product|null $product Product.
 * @return array Empty unless there is a real choice. Otherwise:
 *               'axes' — key, label and values, in the merchant's order;
 *               'map'  — variation id => axis key => value.
 */
function aisle_variation_axes( $product ) {

	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		return array();
	}

	$map = array();

	foreach ( $product->get_children() as $child_id ) {

		$variation = wc_get_product( $child_id );

		if ( ! aisle_variation_is_buyable( $variation ) ) {
			continue;
		}

		$attributes = aisle_variation_attributes( $child_id );

		if ( ! $attributes ) {
			continue;
		}

		$map[ (int) $child_id ] = array_map( 'strval', $attributes );
	}

	/* One buyable variation is not a choice, and nothing to choose
		between is not an axis. */
	if ( count( $map ) < 2 ) {
		return array();
	}

	/*
	 * Only the keys every buyable variation carries.
	 *
	 * `aisle_variation_is_buyable()` already refuses a variation with
	 * any attribute left as "Any", so in practice the rows agree. The
	 * intersection is here because an axis missing from one row cannot
	 * be resolved from a dropdown — the combination the customer builds
	 * would match nothing — and quietly dropping that axis is better
	 * than offering a control that cannot land.
	 */
	$keys = null;

	foreach ( $map as $attributes ) {
		$keys = ( null === $keys )
			? array_keys( $attributes )
			: array_intersect( $keys, array_keys( $attributes ) );
	}

	if ( ! $keys ) {
		return array();
	}

	/* The merchant's own order and wording, taken from the parent. */
	$declared = $product->get_variation_attributes();
	$order    = array();

	foreach ( (array) $declared as $name => $values ) {
		$order[ 'attribute_' . sanitize_title( $name ) ] = array(
			'name'   => $name,
			'values' => (array) $values,
		);
	}

	$axes = array();

	/* Walked in the parent's order, then anything the parent did not
		declare, so an attribute added directly to the variations still
		appears rather than vanishing. */
	$ordered = array_merge(
		array_values( array_intersect( array_keys( $order ), $keys ) ),
		array_values( array_diff( $keys, array_keys( $order ) ) )
	);

	foreach ( $ordered as $key ) {

		$name = isset( $order[ $key ] ) ? $order[ $key ]['name'] : substr( $key, strlen( 'attribute_' ) );

		/* What this axis is actually offered in, ordered the way the
			merchant declared it and filtered to the buyable. */
		$present = array();

		foreach ( $map as $attributes ) {
			$present[ $attributes[ $key ] ] = true;
		}

		$values = array();

		$candidates = isset( $order[ $key ] ) ? $order[ $key ]['values'] : array();

		foreach ( (array) $candidates as $value ) {
			$value = (string) $value;
			if ( isset( $present[ $value ] ) ) {
				$values[] = $value;
				unset( $present[ $value ] );
			}
		}

		/* Anything buyable the parent did not declare keeps its place
			at the end rather than being dropped. */
		foreach ( array_keys( $present ) as $value ) {
			$values[] = (string) $value;
		}

		/* An axis with one value is not a question. A shirt that only
			comes in black should show a Size dropdown and no Colour
			one — the label beside the name already says it is black. */
		if ( count( $values ) < 2 ) {
			continue;
		}

		$axes[] = array(
			'key'    => $key,
			'label'  => aisle_attribute_label( $name, $product ),
			'values' => array_map(
				static function ( $value ) use ( $name ) {
					return array(
						'value' => $value,
						'label' => aisle_attribute_value_label( $name, $value ),
					);
				},
				$values
			),
		);
	}

	if ( ! $axes ) {
		return array();
	}

	return array(
		'axes' => $axes,
		'map'  => $map,
	);
}

/**
 * What to call an attribute in front of a customer.
 *
 * @param string          $name    Attribute name, e.g. `pa_color` or `Size`.
 * @param WC_Product|null $product Product it belongs to.
 * @return string
 */
function aisle_attribute_label( $name, $product = null ) {

	if ( function_exists( 'wc_attribute_label' ) ) {

		$label = wc_attribute_label( $name, $product );

		if ( '' !== (string) $label ) {
			return (string) $label;
		}
	}

	return ucfirst( str_replace( array( 'pa_', '-', '_' ), array( '', ' ', ' ' ), (string) $name ) );
}

/**
 * What to call one of an attribute's values.
 *
 * A taxonomy attribute stores a term **slug** on the variation, so
 * `color-navy-blue` is what is in the database and "Navy Blue" is what
 * the merchant typed. A custom attribute stores the merchant's text
 * directly and needs no lookup.
 *
 * @param string $name  Attribute name.
 * @param string $value Stored value.
 * @return string
 */
function aisle_attribute_value_label( $name, $value ) {

	$value = (string) $value;

	if ( taxonomy_exists( $name ) ) {

		$term = get_term_by( 'slug', $value, $name );

		if ( $term && ! is_wp_error( $term ) ) {
			return $term->name;
		}
	}

	return $value;
}

/**
 * Pick a buyable variation of a variable product.
 *
 * The cheapest, unless the customer has chosen one — in which case
 * theirs, **after it has been checked against this product**.
 *
 * `$preferred` reaches here from stored conversation state and from
 * REST, so it is never trusted. A variation id belonging to another
 * product, or to an unbuyable variation of this one, falls back to the
 * cheapest rather than being honoured: the original comment on
 * `aisle_merge_list()` is right that an attacker-supplied variation
 * would otherwise be a way to buy something at another variation's
 * price. Checking membership of `get_children()` is what makes
 * honouring a choice safe.
 *
 * @param WC_Product $product       Variable product.
 * @param int        $preferred     Variation the customer picked, or 0.
 * @param bool       $require_stock Whether stock has to allow it.
 * @return array|false
 */
function aisle_resolve_variation( $product, $preferred = 0, $require_stock = true ) {

	$best      = false;
	$preferred = (int) $preferred;

	foreach ( $product->get_children() as $child_id ) {

		$variation = wc_get_product( $child_id );

		if ( ! aisle_variation_is_buyable( $variation, $require_stock ) ) {
			continue;
		}

		$price = (float) wc_get_price_to_display( $variation );

		$candidate = array(
			'variation_id' => (int) $child_id,
			'price'        => $price,
			'label'        => aisle_variation_label( $variation ),
		);

		/* Theirs, and it is buyable — nothing else to consider. */
		if ( $preferred && $preferred === (int) $child_id ) {
			return $candidate;
		}

		if ( false !== $best && $price >= $best['price'] ) {
			continue;
		}

		$best = $candidate;
	}

	/* A variable product with no buyable variation is not a product the
		customer can have. Excluded rather than shown at the parent's
		"from" price, which would be a price for something out of
		stock. */
	return $best;
}

/**
 * A short human label for a variation, e.g. "Size: Medium".
 *
 * Shown next to the product name so the customer knows which one was
 * chosen for them — without it, "Merino Crew Neck Tee" in the basket is
 * silently a specific size they never picked.
 *
 * @param WC_Product_Variation $variation Variation.
 * @return string
 */
function aisle_variation_label( $variation ) {

	if ( ! function_exists( 'wc_get_formatted_variation' ) ) {
		return '';
	}

	return wp_strip_all_tags( (string) wc_get_formatted_variation( $variation, true, false ) );
}

/**
 * The attribute array `add_to_cart()` needs for a variation.
 *
 * WooCommerce can often infer these, but passing them explicitly is
 * what makes the cart item carry the right attributes rather than
 * whatever the parent's defaults happen to be.
 *
 * @param int $variation_id Variation post id.
 * @return array
 */
function aisle_variation_attributes( $variation_id ) {

	if ( ! $variation_id || ! function_exists( 'wc_get_product_variation_attributes' ) ) {
		return array();
	}

	$attributes = wc_get_product_variation_attributes( $variation_id );

	return is_array( $attributes ) ? $attributes : array();
}

/**
 * Whether a cart line belongs to the product we are looking at.
 *
 * A cart line for a variation records **the parent** in `product_id`
 * and the variation in `variation_id`. The codebase previously
 * collapsed that to `variation_id ?: product_id` and compared the
 * result against a parent id — which can never match for a variation,
 * so removing a line or changing its quantity silently did nothing on
 * exactly the products S-19 is about.
 *
 * Pass `$variation_id` when a specific variation is meant. Pass 0 to
 * mean "this product, whichever variation" — the right question when
 * removing a line, since the resolved variation may have changed since
 * it was added.
 *
 * @param array $item         A `WC()->cart->get_cart()` entry.
 * @param int   $product_id   Parent or simple product id.
 * @param int   $variation_id Variation id, or 0 for any.
 * @return bool
 */
function aisle_cart_item_matches( $item, $product_id, $variation_id = 0 ) {

	$item_parent    = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
	$item_variation = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;

	if ( $variation_id ) {
		return $item_variation === (int) $variation_id;
	}

	if ( $item_parent === (int) $product_id ) {
		return true;
	}

	/* Tolerate the old shape, where a purchasable id was compared
		directly, so a cart built before this change still reconciles
		instead of stranding a line the customer can see. */
	return $item_variation === (int) $product_id;
}
