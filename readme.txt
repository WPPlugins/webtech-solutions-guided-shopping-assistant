=== Webtech Solutions Guided Shopping Assistant for WooCommerce ===
Contributors: webtechsolutionsllc
Tags: woocommerce, product search, product finder, shopping assistant, guided selling
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 11.0
WC tested up to: 11.3
Stable tag: 1.0.16
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A guided shopping assistant for WooCommerce. Asks two or three questions, then builds the customer a basket from your own catalogue.

== Description ==

Store search only helps customers who already know what to type.

Someone arrives wanting *something for dry skin under $30*, or *a gift for someone who likes coffee*, or *a protein powder that isn't chocolate*. They type that into the search box and get nothing, because none of it matches a product title. So they leave — not because you didn't stock it, but because the only tool you gave them was a field that matches words.

This assistant asks instead. Two or three questions, then a basket built from products you actually sell.

= How it works =

1. **It asks what they're after.** Categories drawn from your own catalogue, not a generic list. When a word could mean two things, it asks rather than guessing.
2. **It asks about budget, and who it's for.** Optional and configurable. The answers genuinely narrow the search rather than just collecting data.
3. **It builds the list.** Real products, inside the budget, with a running total. The customer adjusts quantities, drops what they don't want, and sends the lot to the cart in one click.

The list stays separate from the cart until the customer says so — and removing a line pulls back only what the assistant added, never something they put there themselves.

= What makes it different =

**No API key.** Nothing to sign up for, nothing to configure, no key that expires at 2am. Activate it and it works.

**No per-message cost.** There is no metered service behind it. It runs entirely on your own server, so a busy month costs nothing extra.

**It cannot recommend something you don't sell.** Recommendations come from a search index of your own product database, not from a language model, and every product it proposes is verified against your published catalogue before the customer sees it.

**Your catalogue never leaves your server.** Nothing is uploaded anywhere. The index lives in your WordPress database next to everything else.

= It configures itself around your catalogue =

There is no mapping file to fill in before it works. On activation it reads your store — categories, price distribution, the phrases that recur in your product titles — and builds its opening question and its budget brackets from what it finds. A store selling supplements and a store selling homeware get different questions without anyone writing either set.

Shoppers answer with taps — a category, a budget — rather than by typing a search, so nobody is left with an empty result because of how they phrased it.

= Works with what you already have =

* **Any theme.** Four colours in, sixteen matched to your palette out. It can also read the palette your block theme already publishes and match it without you choosing anything.
* **A floating bubble, or a block.** Place it inline on any page with the Shopping assistant block, or leave it floating in a corner. One assistant per page either way.
* **Simple, variable, grouped and external products**, and it prices the exact variation it will add to the cart rather than the parent.
* **Page caching.** The assistant loads its conversation after the page, so a cached HTML page still works for a returning customer.
* **Keyboard and screen readers.** The panel is a proper modal, focus is trapped and returned, and replies are announced.
* **Multisite**, with per-site data and clean removal.

= Privacy =

The plugin makes **no external HTTP requests**. There is no third-party service, no analytics, no telemetry, and no phone-home. Webtech Solutions LLC receives no data from your installation and has no technical means of accessing it.

Conversation data is stored in your own database and automatically deleted after a configurable retention period. Personal-data export and erasure are wired into WordPress's own privacy tools.

= This version, and the paid one =

Everything above is in this version, and none of it is limited. The full guided flow, the search index, the theming, the block and the accessibility work are the product — not a sample of it. There is no watermark, no "powered by" link on your storefront, and no ceiling on how many customers may use it.

A Pro version adds merchant-side tooling that is not part of this plugin: reporting on what the assistant sold, custom order requests when a customer asks for something you do not stock, a matching suggestion alongside a finished basket, and renaming the admin menu for client sites. Everything described above is in this version, and nothing in it is limited.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. The plugin starts reading your catalogue in the background as soon as it is activated, and the assistant appears on your storefront when it has finished — usually within a few minutes; a 20,000-product store takes longer. The Plugins screen and the Setup screen show how far it has got.
3. Open **Shopping Assistant → Setup** to review the opening question it derived from your categories. You can change it, or leave it.
4. The assistant appears as a bubble on your storefront. To place it inline instead, add the **Shopping assistant** block to any page.

== Frequently Asked Questions ==

= Does this need an OpenAI or Anthropic API key? =

No. It uses no AI service. Recommendations come from a BM25 search index built from your own products — which is also why it cannot invent a product you do not stock.

= Will it slow my site down? =

The assistant loads no network requests until a customer opens it, and the search runs against a precomputed index rather than querying products live.

= Does it work for logged-out customers? =

Yes. Guests get a first-party session cookie so their conversation survives page loads. It also works on a page served from a full-page cache.

= What data does it store? =

Conversation state and messages, and the list each shopper builds, in your own database. Nothing is transmitted anywhere.

= Can I change what it recommends? =

Yes. On the Setup screen you choose which of your categories the assistant offers and can rewrite its opening question. Under Settings you set the budget amounts it suggests, how many products a list may hold and how many of any one product. It never offers a product that is out of stock or unpublished.

= What happens to my data if I delete the plugin? =

By default it is kept, so deleting the plugin to reinstall it — or by mistake — loses nothing. To remove everything when you delete it, tick "Delete all of the assistant's data when the plugin is deleted" under Shopping Assistant → Settings first: the tables, options, transients and scheduled jobs it created all go. Deactivating never deletes anything.

= Is my catalogue sent anywhere to build the index? =

No. The index is built by WordPress on your own server and stored in your own database, in batches so a large catalogue does not time out.

== Screenshots ==

1. The assistant asking its opening question, with categories read from the store's own catalogue.
2. A completed shopping list with a running total against the customer's budget.
3. The same assistant placed inline on a page with the Shopping assistant block.
4. The Setup screen, showing the opening question derived from the catalogue.
5. Conversations: each shopper's list, what it was worth, and whether it reached the cart.
6. Appearance settings — four colours in, the whole panel themed to match.

== Changelog ==

= 1.0.16 =
* Changed: runs on PHP 7.4 and later. It needed 8.2 before; the whole test suite now runs on 7.4.
* Changed: tested with WooCommerce 11.2 and 11.3 and WordPress 7.0 and 7.1, and declares compatibility with WooCommerce's Cart and Checkout blocks.
* Changed: the paid version now installs in a folder of its own. With both installed, only one runs, and the Plugins screen says which. Deleting this copy afterwards keeps the data the other one uses.
* Fixed: a help line on the Settings screen spoke of "a crew of twenty", wording left over from the store this plugin was first built for.
* Fixed: category names whose plural ends in -ies — Accessories, Batteries, Toiletries — were not recognised when the assistant matched its questions to your categories.

= 1.0.15 =
* Changed: the list has one "Add all to cart" bar, pinned under the products with the total beside it, instead of a button repeated down the list. It says "Adding to cart…" while it works, then offers the checkout.
* Fixed: quick taps on + were lost — three taps added one. The number changes at once and the final quantity is sent when you stop. Quantities can also be typed.
* Fixed: buttons gave no sign of working, and a failed or refused add was thrown away silently. The list now says what could not be added and why, on the line itself.
* Fixed: the cart icon in block themes' headers did not update after the assistant added products. WooCommerce's Mini-Cart block is now told, as well as classic themes.
* Fixed: "Start over" cleared the list on one tap. It now asks first; products already in the cart are never touched.
* Fixed: "Change budget" could not lower a budget and only added to the list when raising one. It now rebuilds the products not yet in the cart for the new amount.
* Fixed: a new install showed "still being set up" to shoppers for up to two hours. The catalogue is read straight after activation and the assistant appears when it is ready.
* Fixed: "4 items added" read as though the products were in the cart. The assistant now says what the list holds and that it still has to be added.
* Fixed: the Needs Map suggested fragments of words ("sunblock" → "block"). It suggests the same word in another form, or nothing.
* Improved: budget choices grow with the number of categories and the size of the group, show whole amounts, and a shopper can type their own.
* Improved: each category is given a share of the budget that suits what it usually costs, best sellers are preferred at the right price, and groups get more of everyday items rather than two of the dearest.
* Improved: each line shows the price of one ("2 × $31.55 = $63.10"), the controls are larger on phones, and the list gets more of the panel.
* Improved: the Setup screen starts with the search index and the categories on offer; Settings has one Save; the Needs Map has a category picker and the list of searches that found nothing; Conversations shows each list's value and whether it reached the cart.
* New settings: where the bubble appears, whether it shows on phones, the opening message, group sizes, list size, and whether deleting the plugin deletes its data (off by default).
* Faster: one answer makes about a sixth of the database queries it did.

= 1.0.14 =
* Fixed: the author link used the www. address, which the company site has no valid certificate for. It now uses the address that does.

= 1.0.13 =
* Changed: the plugin is now called "Webtech Solutions Guided Shopping Assistant for WooCommerce", at the WordPress.org plugin team's suggestion, and its slug is webtech-solutions-guided-shopping-assistant. The admin menu is "Shopping Assistant". Settings, conversations, the search index and the block on your pages are all kept — but WordPress sees a new plugin folder, so install and activate this one, then remove the old copy's folder by FTP. Do not use the Delete button on the old copy: it would erase the data the new one is using.
* Changed: the plugin links to the Webtech Solutions home page rather than a product page.

= 1.0.12 =
* Fixed: a large budget was never used. Choosing categories built the list from the cheapest products in each one, and the list could not grow past fourteen lines of six — so $500, $1,500 and $5,000 all produced the same list of a few hundred dollars. The budget now chooses the products as well as limiting them: a bigger budget gets the shop's better products, and when the shop's products are all inexpensive the quantities grow in proportion until the list is close to the budget.
* Fixed: a list of drinks only stopped at about a fifth of the budget, because every drink after the first was refused for exceeding the per-person drinks allowance. The allowance still shapes ordinary baskets; it no longer stops a list the customer asked to be drinks.
* Fixed: quantities could be proposed above the stock. WooCommerce refuses the whole quantity in that case, so the Add button did nothing. Quantities are now held to what the shop can sell, Add puts in whatever is available, and the plus button stops at the stock. Products sold individually are proposed one at a time.
* Fixed: sold-out products used up the search before stock was checked, so a category with sold-out stock produced shorter lists than it should.
* Fixed: a variation chosen on the list was priced as its cheapest sibling when working out what was left of the budget.
* Fixed: the budget brackets field read "5,000" as two brackets, 5 and 0. Thousands separators are understood now.
* Fixed: a budget typed in a shop that writes decimals with a comma ("49,90") was read a hundred times too large.
* Changed: when a list cannot get close to the budget — not enough stock, or not enough in the categories chosen — the reply says what it comes to against the budget, instead of leaving the customer to notice.
* Changed: with the budget question switched off, lists use the shop's typical price rather than its cheapest.

= 1.0.11 =
* Fixed: the queue of unmatched searches on the Needs Map screen was empty in this version. The function that reads the log had been left with the paid product's files, so the screen recorded every search that found nothing and showed none of them. It is part of this plugin now, as it always should have been.
* Changed: removed the constant and functions that named which build this is. Nothing in this plugin read them.
* Removed: the redundant translation-loading call. WordPress loads translations itself.

= 1.0.10 =
* Fixed: Add and Add all to cart did nothing. Both buttons went to a route that called a function 1.0.9 had removed from this plugin, so the request failed before anything reached the cart and the page gave no sign of it. Every add in 1.0.9 was affected.
* Fixed: the Needs Map screen could not open, for the same reason.
* Changed: the build now refuses to produce this plugin if any code left in it calls something only the paid product defines. This is the check that would have caught both faults before release.

= 1.0.9 =
* Changed: nothing in this version is limited or locked. The paid features are no longer included and switched off — they are not in this plugin at all, which is what the WordPress.org guidelines require. Sales reporting, custom order requests, basket upsells and admin menu renaming live in a separate paid product.
* Changed: the needs map no longer has a ceiling. It held 25 of your own hand-written entries; it now holds as many as you write, on top of the 223 it ships with and everything it reads off your catalogue.

= 1.0.8 =
* Fixed: if you list a unisex product in both your men's and your women's category — the normal way to make it show up in both — the assistant removed it from both lists instead. Asking "for women" threw it out for being in a men's category, and asking "for men" threw it out for being in a women's one. A shop with its unisex range filed that way got almost nothing, or nothing at all. 1.0.7 aimed at a different arrangement and did not fix this.
* Fixed: categories were only recognised as gendered when the name began with "Men's" or "Women's". "Footwear for Women", "Ladies Sportswear" and "Ropa para Mujeres" were invisible, so the answer to "Who is it for?" did nothing at all on those departments. English and Spanish are both recognised now, wherever the word appears in the name.

= 1.0.7 =
* Fixed: answering "for women" or "for men" hid every unisex product. If a category had a "Women's ..." child, the assistant searched only that child instead of the whole department — so a shop with most of its sportswear unisex returned almost nothing, or nothing at all. Both are searched now, and products of the other gender are still left out.

= 1.0.6 =
* Changed: the "Your list" heading is centred.
* Changed: "No limit" is no longer offered as a budget answer. Every customer picks an amount, so the list is always built to a target. If you clear your own bracket list, the assistant puts the ones it works out from your prices back rather than leaving the question with nothing to answer.

= 1.0.5 =
* Changed: "Describe what I need" is switched off for now. Typing a sentence like "something to protect from the sun and beers" found the sunscreen and the beer, and also four tubes of toothpaste — "protect" means one thing on a sun cream and another on an enamel repair, and the search could not tell them apart. Choosing categories is unaffected, and "Add something else" now takes you back to them.

= 1.0.4 =
* Added: the list now buys more than one of things when there is budget for it. Ask for a $500 list and you get one near $500 — three packs of beer, six packs of cigarettes — instead of one of everything and most of the money unspent. No single line runs past six.
* Added: "Add all to cart" now appears under the list heading and after every third product, as well as at the end, so a long list does not have to be scrolled to be acted on.

= 1.0.3 =
* Added: the list is built for the number of people you said. Six people are no longer offered two beers between them — drinks are proposed in the quantity a group actually gets through, and everything else still comes as one.
* Added: where you sell something as a single and as a pack, the assistant offers the pack. It picks the largest one that suits the group, so three people are not handed a case of twenty-four.
* Added: the list now spends most of the budget instead of stopping halfway. Ask for a list under $100 and you get one near $100, not one at $53.
* Added: Setup can tick every category in the Offer it column at once, or just the ones it suggests. Neither saves until you press Save.

= 1.0.2 =
* Added: you can choose more than one category at the start. Pick as many as you like and press Continue, and the list is built with room for each of them rather than filling up with whichever one matched best.
* Added: the budget amounts a customer is offered are yours to set, under Settings > Conversation. Leave the field empty and the assistant works them out from what you charge, as before.
* Added: a product with several attributes now gets one dropdown for each of them in the list, so changing the size no longer means reading every colour and size combination to find it.
* Fixed: the shopping list was drawn above the conversation. It sits below it now, where it is acted on, and the newest reply is always the thing you are looking at.

= 1.0.1 =
* Fixed: the assistant did nothing for logged-in customers. It fetched its security token before WordPress had worked out who was asking, so every request afterwards was rejected. Guests were never affected, which is why it went unnoticed.
* Fixed: asking for several things at once. "A phone, snacks and drinks" would answer the question it asked you about drinks and then search for the phone inside drinks as well, so two of your three requests found nothing.
* Fixed: a category chosen for one search stayed switched on for the rest of the conversation, so everything asked afterwards was searched inside it.
* Fixed: on stores whose categories are not named the way ours are, answering one of the assistant's own follow-up questions filtered the search to a category that did not exist.
* Fixed: you can now choose which variation goes in the basket. It picked the cheapest one you could buy and told you which; now the choice sits next to the price, before Add to cart.
* Fixed: products that were out of stock when the index was built stayed invisible after being restocked. Stock is checked live now, so inventory moves never need a rebuild.
* Fixed: a customer searching for "shoe" could not find a product called "Shoes". Plural handling removed a letter too many from words like shoes, candles, shelves and knives.
* Fixed: an ampersand in a product title was indexed as the word "amp".
* Fixed: the menu listed one screen twice, and the top entry opened the same page as the entry below it.
* Fixed: the newest reply could be pushed out of view behind a long list, so an answer was on screen and unread.
* Fixed: renaming the admin menu (Pro) stopped the colour pickers loading on the Settings screen.
* Fixed: the basket suggestion (Pro) never appeared on stores whose categories are not named the way ours are.
* Added: the assistant now learns your shop's own vocabulary from your products every time the index is built. No setup beyond pressing the button.
* Added: Setup lists every one of your categories to choose from, not a shortlist, and reads deeper into your tree when everything sits under one top-level category.
* Added: custom orders are yours to switch on or off, with the address they are sent to required before they can run.
* Added: Analytics now shows what share of your sales the assistant had a hand in, and how long a customer takes to go from opening it to paying.
* Faster: queries containing a word your whole catalogue uses no longer scan the whole catalogue to add nothing.

= 1.0.0 =
* First public release.
* Guided conversation that asks two or three questions and builds a basket from your own catalogue.
* BM25 search index held in your own database, built in batches so a large catalogue does not time out, and swapped into place atomically so customers never search a half-built index.
* Opening question, budget brackets and vocabulary derived from your own categories, price distribution and product titles — nothing to configure before it works.
* A base map of around 223 everyday phrases customers use instead of product names, plus vertical vocabularies detected from your catalogue.
* Every proposal verified against the published catalogue and against stock at render time, including the exact variation that will be added to the cart.
* The proposed list stays separate from the cart until the customer sends it, and removing a line pulls back only what the assistant added.
* Floating bubble or an inline block, one assistant per page either way.
* Themes from four colours, or reads the palette a block theme already publishes.
* Keyboard and screen-reader support: proper modal semantics, focus trapped and returned, replies announced.
* Works for logged-out guests and on pages served from a full-page cache.
* Multisite aware, with per-site data and complete removal on delete.
* Personal-data export and erasure registered with WordPress's own privacy tools.
* Every search that found nothing is logged, and turned into a one-click fix suggested from your own catalogue.

== Upgrade Notice ==

= 1.0.16 =
Runs on PHP 7.4 and later, is tested with WooCommerce 11.3 and its block checkout, and installs safely beside the paid version.

= 1.0.15 =
One "Add all to cart" bar, quick taps that count, clear messages when something cannot be added, budgets that can be typed and changed, and deleting the plugin now keeps your data unless you ask otherwise.

= 1.0.14 =
Fixes the author link, which pointed at an address the company site has no valid certificate for.

= 1.0.13 =
New name, and WordPress sees it as a new plugin. Activate it, then remove the old copy's folder by FTP. Do not press Delete on the old copy: that erases the settings and conversations the new one uses.

= 1.0.12 =
Large budgets are now honoured: a $5,000 list used to stop under $500 because it was built from the cheapest products. Lists now pick products to suit the budget, and quantities never exceed the stock.

= 1.0.11 =
The unmatched-query queue on the Needs Map screen now works in this version. Also a new plugin name and slug, so this appears as a new plugin: install it, activate it, then remove the old folder by FTP rather than the Delete button.

= 1.0.10 =
Fixes Add and Add all to cart, which did nothing at all in 1.0.9 — every add failed silently. Also fixes the Needs Map screen. Upgrade from 1.0.9 immediately.

= 1.0.9 =
Nothing in this version is limited or locked, and the needs map no longer has a 25-entry ceiling. The paid features are not included in this plugin at all rather than shipped and disabled.

= 1.0.8 =
Fixes unisex products vanishing when they are listed in both your men and women categories, and recognises names like Footwear for Women rather than only the possessive form. If 1.0.7 did not fix your unisex stock, this is the one.

= 1.0.7 =
Fixes "for women" and "for men" hiding all your unisex stock. If you sell unisex products in a category that also has gendered sub-categories, this affected every list.

= 1.0.6 =
The budget question no longer offers "No limit", so every list is built to an amount. The list heading is centred.

= 1.0.5 =
"Describe what I need" is switched off while its search quality is improved. Everything else is unchanged, and choosing categories works as before.

= 1.0.4 =
Lists now use the budget you set instead of stopping well short of it, and "Add all to cart" is repeated down the list rather than sitting only at the bottom.

= 1.0.3 =
Baskets are now built for the size of the group and the budget you set, and multipacks are offered instead of single items where you sell both. Setup can fill its category column in one click.

= 1.0.2 =
The opening question now takes more than one category, budget amounts are yours to set, and products with several attributes get a dropdown for each. The shopping list has moved below the conversation.

= 1.0.1 =
Fixes a defect that stopped the assistant working for any logged-in customer, and several that made it find nothing when it should have found something. Rebuild your search index after updating.

= 1.0.0 =
First public release.
