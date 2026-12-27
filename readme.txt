=== ART LMS ===
Contributors: artbashlykov
Tags: lms, elearning, payments, digital products, checkout
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.20.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A lightweight LMS for selling digital products with automated access delivery and payment processing.

== Description ==

ART LMS helps you sell digital learning materials and automatically grant access after successful payment.

Main features:

* Payment buttons and a customizable checkout page
* Automatic material delivery after payment
* Course builder: blocks and lessons inside a material
* Customer account area
* Multiple payment gateway support
* Sales and order statistics in the admin area
* Automatic players for standalone VK and Rutube video links on the site

== External services ==

This plugin can connect to third-party payment providers to process orders. You choose which gateway to enable in the plugin settings; no payment data is sent until you configure a live gateway.

When a customer pays, the plugin may send order-related data to the selected provider, including:

* Customer email address
* Customer name (if collected on the checkout form)
* Order amount and currency
* Order reference / payment label used to match the payment with the order

Supported payment gateways:

* **YooKassa** — payments are processed on YooKassa servers. See [YooKassa privacy policy](https://yookassa.ru/legal).
* **YooMoney** — payments are processed on YooMoney servers. See [YooMoney terms](https://yoomoney.ru/page?id=525652).
* **Prodamus** — payments are processed on Prodamus servers. See [Prodamus website](https://prodamus.ru/).

The plugin also includes a **Test** gateway for development; it does not contact external payment services.

Payment providers may send payment status notifications (webhooks) back to your WordPress site so the plugin can mark orders as paid and grant access to purchased materials.

When a published page contains a standalone VK video link, the site asks VK for the player address of that video. The request contains only the video URL. The visitor's browser then loads the player from VK. A Rutube player address is built from the link, and the visitor's browser loads the player from Rutube. See [VK terms](https://vk.com/terms) and [Rutube](https://rutube.ru/).

== Installation ==

1. Upload the `art-lms` folder to `/wp-content/plugins/` or install the plugin through the WordPress admin.
2. Activate the plugin on the Plugins screen.
3. Open the ART LMS section in the admin and configure pages, payments, and materials.

== Frequently Asked Questions ==

= Do I need third-party services? =

To accept live payments, configure one of the supported payment gateways in the plugin settings. The built-in test gateway works without external services and is intended for development and testing only.

= What data does the plugin store? =

ART LMS stores order and access data in custom database tables on your WordPress site. This typically includes order status, amount, currency, customer email, name, phone (if enabled on the checkout form), payment gateway name, and timestamps. Access records link WordPress user accounts to purchased materials.

= How does access delivery work? =

After a successful payment, ART LMS creates or links a WordPress user account and grants access to the purchased materials. Buyers open materials from the customer account page or from links in the purchase email. Access is tied to the WordPress user account, not to a standalone guest session.

= Are files in the Media Library protected? =

Files embedded in LMS materials are served through a protected download route and blocked on attachment pages when possible. Direct static requests to `/wp-content/uploads/` may still be served by your web server without running PHP on some hosts. Re-save materials after updating if you need to register older attachments for protection.

= How are refunds handled? =

Payment provider refunds and chargebacks are not processed automatically. If an order must be revoked, change the order status in the ART LMS admin area to refunded or cancelled; access will be removed accordingly.

= Does the plugin send email? =

Yes. Order and access notifications are sent using the WordPress `wp_mail()` function and your site's mail configuration (SMTP plugin, hosting mail service, etc.). Email content is defined in the plugin settings.

= What user data is shared with payment gateways? =

When a customer completes checkout with a live payment gateway enabled, the plugin sends the data required to create a payment (such as email, name, order amount, and an order reference) to the provider you configured. Each gateway processes the payment on its own servers. See the **External services** section above for details.

= Does the plugin remove its data when uninstalled? =

By default, no. If you enable **Delete all plugin data when uninstalling ART LMS** in the general plugin settings and then delete the plugin from the Plugins screen, the plugin removes its custom database tables, settings, materials, payment buttons, order/access records, plugin-specific user meta, and the `art_lms_customer` role. WordPress pages you selected in the settings are not deleted.

== Changelog ==

= 2.20.0 =
* MAX: checkout accepts the client id from the URL as user_id or mart_id. If both are present, mart_id is used.
* MAX: the ready payment-button link for the bot now uses user_id={user_id}. Older mart_id={user_id} links still work.
* MAX: the client id is still stored on the order as mart_id. The WordPress buyer id is unchanged.

= 2.19.0 =
* Course builder: a material can be split into blocks and lessons, each with its own page.
* Course: free or linear lesson order. In linear mode the next lesson opens after the previous published lesson is opened.
* Course: students see only published blocks and lessons. Drafts stay visible to administrators.
* Media: files used in materials are stored in a private folder and served only to buyers.
* Security: guests cannot read payment button data through REST.
* Performance: course pages load a lighter outline and write progress only when it changes.

= 2.18.28 =
* Content: a standalone VK or Rutube video link becomes an embedded player on site pages while ART LMS is active.

= 2.18.27 =
* Mobile: checkout, payment status, YooMoney redirect and login screens adapted for phones (16px fields, full-width buttons, correct keyboards).
* Materials: HTTP Range support for protected video and audio (fixes playback on iOS), lazy lesson embeds, embed aspect ratios, larger tap targets.
* Admin: mobile layout for orders (collapsible filters, sorting, select all, cards), order edit, statistics (tap-to-view day totals, day list), checkout and login settings (card tables, collapsible previews), gateways and payment buttons.
* Admin: reliable copy buttons with a manual-copy fallback, sticky save bar, native date pickers on touch devices.

= 2.18.26 =
* Admin inputs: keep prices and order amounts as plain digits (no grouping spaces).
* Display: keep thousands grouping with a regular space (e.g. 5 000 ₽).
* Orders: parse grouped amounts safely so 5 000 is saved as 5000, not 5.

= 2.18.25 =
* Payments: make mark_paid idempotent for duplicate webhooks and auto-cancelled sibling orders (no more "Unable to mark paid" 500).
* Admin: grey pill style for cancelled order status.

= 2.18.24 =
* Payments: remove Plisio crypto gateway (service unavailable); existing Plisio orders keep a readable label in admin.

= 2.18.23 =
* Checkout: hide access-period line when payment button uses per-material access terms.

= 2.18.22 =
* Payment buttons: merge access scope into «Срок доступа» (option «Свой срок у каждого материала»).

= 2.18.21 =
* Payment buttons: show «дн.» next to custom per-material access duration input.

= 2.18.20 =
* Admin: format all numbers with non-breaking thousands spaces (1 000) and keep them on one line.

= 2.18.19 =
* Payment buttons: optional per-material access duration (shared term vs own term for each material).

= 2.18.18 =
* SEO: correct document title and Open Graph for checkout, login, password, and materials (Telegram/social previews no longer show ART Starter «Блог»).
* Compatibility: Tested up to WordPress 7.2.
* Materials: remove «Урок N из M» line above the lesson title.

= 2.18.17 =
* UI & Emails: remove kopecks everywhere (statistics, email templates, order edit form, payment button price inputs); payment gateway API payloads unchanged.

= 2.18.16 =
* Orders: after payment, auto-cancel other pending orders for the same buyer and product.

= 2.18.15 =
* Emails: {товар} uses the payment button «Продукт» field, not the admin post title.

= 2.18.14 =
* Access: renewals stack onto the material's current end date (not payment date); existing rows unchanged.

= 2.18.13 =
* Orders: amount column without kopecks, ₽ on one line, wider for values like 100 000 ₽.

= 2.18.12 =
* Payment buttons: price column shows whole rubles with ₽ on the same line.

= 2.18.11 =
* Payment buttons: hide checkout/Max Bot links until the button is published.

= 2.18.10 =
* Admin: right-align mobile gateway reorder controls with the Edit button column.

= 2.18.9 =
* Admin: equal-width cells for mobile gateway reorder up/down buttons.

= 2.18.8 =
* Admin: rewrite mobile gateway reorder controls with CSS chevrons (no dashicons/WP button clash).

= 2.18.7 =
* Admin: center arrow icons inside mobile payment gateway reorder buttons.

= 2.18.6 =
* Payment buttons: copyable Max Bot checkout URL with mart_id={user_id} when ART MAX BOT is active.

= 2.18.5 =
* Admin: mobile gateway reorder controls — horizontal ↑↓ group next to title.

= 2.18.4 =
* Admin: mobile payment gateways — up/down buttons to reorder (touch-friendly).

= 2.18.3 =
* Admin: mobile payment gateways list — title, full-width description, status left / Edit right.

= 2.18.2 =
* Admin: cleaner mobile order view — no nested table border, padded field stack.

= 2.18.1 =
* Admin: mobile layout for order view/edit, statistics filters/tables, settings forms, payment button meta boxes.

= 2.18.0 =
* Orders trash: soft-delete with 30-day auto-purge, restore, payment webhook restores from trash; stats exclude trashed.

= 2.17.80 =
* Admin: mobile Orders — in-page select lists (native popup no longer overflows viewport).

= 2.17.79 =
* Admin: mobile order cards — center checkbox in header rail (override WP check-column).

= 2.17.78 =
* Admin: mobile Orders — fix clipped filter fields (WP 1px input margins + overflow).

= 2.17.77 =
* Admin: mobile Orders filters/selects capped to viewport width (no horizontal scroll).

= 2.17.76 =
* Admin: mobile Orders header — «Добавить» aligned to the right.

= 2.17.75 =
* Admin: mobile order cards — aligned checkbox rail, stacked buyer links (profile + Max chat).

= 2.17.74 =
* Admin: denser mobile order cards (header with date/status/amount, compact meta).

= 2.17.73 =
* Admin: mobile-friendly Orders list (stacked filters, card rows, bulk/pagination).

= 2.17.72 =
* Plugin Check: Tested up to 7.1; PHPCS cleanup (SQL IN prepare, password/mart nonce+sanitize ignores).

= 2.17.71 =
* User switching: warn if account already switched into; session audit meta; admin notice; Switch Back on wp_die.

= 2.17.70 =
* Security: destroy switched-to WP session on switch-back (align with User Switching plugin).

= 2.17.69 =
* Security: harden user switching — manage_options only, session+signed cookie+HMAC option, no cross-session escalate.

= 2.17.68 =
* Security: bind switch-back to the admin's WP session token so the real user cannot escalate.

= 2.17.67 =
* Fix: switch-back bar uses server-side option state (no longer depends on fragile cookie/transient).

= 2.17.66 =
* Fix: user switch-back/to handler registered on plugins_loaded so it actually runs (was a no-op on init).

= 2.17.65 =
* Security: harden user switching (server token, bind cookie to target user, POST switch-back, no remember-me).

= 2.17.64 =
* Fix: switch-back works for buyers (was blocked by wp-admin redirect); handle via frontend URL.

= 2.17.63 =
* Admin: switch to any editable user (Users list + profile) and switch back; signed cookie, edit_users capability.

= 2.17.62 =
* Account: administrators (manage_options) see all published materials on the frontend without purchase grants; buyers unchanged.

= 2.17.61 =
* Admin: capability `art_lms_view_orders` — Max Bot operators can open ART LMS → Orders read-only (no add/edit/delete/status change); admins unchanged.

= 2.17.60 =
* Admin: orders list — `art_lms_orders_buyer_actions` hook under buyer actions (used by ART MAX BOT for “Open Max chat”).

= 2.17.59 =
* Admin: fix order/access datetime display when PHP timezone differs from the WordPress site timezone.

= 2.17.58 =
* Admin: more spacing above the mart_id hint in payment-button «Вставка».

= 2.17.57 =
* Payment button «Вставка»: hint to append &mart_id={user_id} for MAX Bot funnels.

= 2.17.56 =
* Checkout: do not append mart_id to admin «Вставка» / copy links (avoids pasting the operator's MAX id). Front-end attribution unchanged.

= 2.17.55 =
* Checkout: optional mart_id (MAX user) via query/cookie/hidden field → form_data; art_lms_order_marked_paid + art_lms_order_status_changed hooks. Payment gateways unchanged.

= 2.17.54 =
* Materials: stop previous lesson video/audio when switching mini-course screens.
* Materials: separate top/bottom lesson nav with horizontal rules.

= 2.17.53 =
* Checkout: generate buyer passwords without spaces.
* Users admin: sortable Registration date column while ART LMS is active.

= 2.17.52 =
* Payment buttons: archive from list (row + bulk); archiving disables new checkout while buyer account access stays.

= 2.17.51 =
* Materials: show content placed before the first Lesson block above the mini-course table of contents.

= 2.17.50 =
* Materials: 20px gap between top lesson nav and lesson number.

= 2.17.49 =
* Payment buttons: archive keeps checkout/shortcodes working; buttons stay usable while hidden from the main list.

= 2.17.48 =
* Materials: center mini-course nav button labels vertically and horizontally.

= 2.17.47 =
* Materials: stretch mini-course and material content to the full content column width.

= 2.17.46 =
* Materials: keep course nav buttons on one row; fix Vimeo/embed display in lessons.

= 2.17.45 =
* Materials: fix mini-course TOC layout against theme list styles; simplify back link.

= 2.17.44 =
* Materials: tighten mini-course TOC and back-to-account button layout.

= 2.17.43 =
* Materials: mini-course screens via Gutenberg "Lesson" block markers.
* Materials: table of contents start screen and Back / Navigation / Forward controls.

= 2.17.42 =
* Admin orders list: add Product column (payment button title).
* Admin orders list: toggle columns in Screen Options.
* Admin orders list: use icons for View / Edit / Delete actions.

= 2.17.41 =
* Admin order edit: match Amount and Status field width to Name / Phone / Payment button.

= 2.17.40 =
* Admin order view: match Amount and Status field width to Name / Phone / Email.

= 2.17.39 =
* Payments: defer purchase/admin emails after paid webhook so gateways (e.g. Prodamus) get a fast HTTP 200; mark_paid and access grant stay synchronous.

= 2.17.38 =
* Access: daily cron marks expired material access as expired.
* Access: keep access when another non-expired grant for the same material still exists.

= 2.17.37 =
* Frontend: hide the WordPress admin bar for all users except administrators.

= 2.17.36 =
* Admin orders: filter by access expiry status and expiration date range.
* Payment buttons: fix admin search so it only matches buttons (title/product name), not unrelated posts.

= 2.17.35 =
* Admin orders: add “Access expires” column (dash, date, or red EXPIRED).
* Payment buttons and checkout: format prices with thousands separators (e.g. 5 000 ₽).

= 2.17.34 =
* Admin orders: payment button dropdown and order views show the button title (not the product name).

= 2.17.33 =
* Prodamus: always acknowledge missing orders with HTTP 200 (stops merchant error emails from direct/Tilda links); LMS paid flow unchanged when the order is found.

= 2.17.32 =
* Prodamus: ignore foreign payment notifications (no ART LMS `ord_…` label) with HTTP 200 so Prodamus does not email errors; real LMS checkouts still mark paid and grant access as before.

= 2.17.31 =
* Emails: open all HTML links in a new tab (target=_blank).
* Purchase email: blank line between “Личный кабинет” and login/password block.

= 2.17.30 =
* Password-reset email: send the ART LMS template to all users (not only art_lms_customer).
* Account: fix “Change password” link for logged-in users (open the custom new-password form).

= 2.17.29 =
* Purchase email: keep the generated password until the paid-order email is sent (fixes `{установить_пароль}` sending a set-password link when the user was created before payment).

= 2.17.28 =
* Password page: email-only copy (no “login”); redirect logged-in users away from request/confirmation screens.

= 2.17.27 =
* Fix: infinite recursion (memory exhausted) when loading login/password page settings after adding the custom password page.

= 2.17.26 =
* Password-reset email: remove the "Login: {login}" line from the default template (email-only sites).

= 2.17.25 =
* Custom password page (request reset + set new password), enabled with the custom login page; design inherited from login; reset links from email and {установить_пароль} go to the custom page.

= 2.17.24 =
* Emails: custom password-reset template (HTML + plugin sender) for all users, configurable under Form settings → Emails.

= 2.17.23 =
* Purchase email: `{установить_пароль}` sends the generated password for brand-new accounts, and a set-password link for existing users.

= 2.17.22 =
* Orders: bulk select and delete orders from the admin list.

= 2.17.21 =
* Payment buttons: fix false red validation on production (notices hidden until save attempt; live updates before meta box init; MutationObserver for late Gutenberg mount).

= 2.17.20 =
* Payment buttons: fix materials validation still showing after a material is added (jQuery data-attr quirk; detect list rows + hidden inputs).
* Payment buttons / orders: price fields are plain text inputs (no number spinners).

= 2.17.19 =
* Payment buttons: fix stuck title/materials validation (read title from DOM/iframe, detect materials via data-material-id, force-hide notices with inline display).

= 2.17.18 =
* Payment buttons: fix required-field notices not clearing (read fields by name, not duplicate #id; stop pushing empty meta during validation; material picker event delegation).

= 2.17.17 =
* Payment buttons: clear required-field highlights reliably when typing (duplicate meta-box copies + stronger notice hide CSS).

= 2.17.16 =
* Protected media: fix /art-lms-media/{id}/ 404 when rewrite rules are missing or stale (parse_request fallback, register on activation, flush on version bump).

= 2.17.15 =
* Materials: show "Edit material" in the WordPress admin bar on the frontend when viewing a material (administrators).

= 2.17.14 =
* Orders: fix buyer lookup when creating a new order (REST route registered outside admin-only init).
* Orders: improve user search by login, email, and display name (including Cyrillic logins).

= 2.17.13 =
* Prodamus: fix test mode checkbox not saving as disabled (hidden field + sanitize).
* YooKassa: fix 54-FZ receipts checkbox not saving as disabled (same pattern).

= 2.17.12 =
* Payment buttons: block save and publish until title, product name, price, and at least one material are filled in.
* Payment button editor: red inline validation notices and snackbar when required fields are missing.
* Server-side REST validation for required payment button fields on save.

= 2.17.11 =
* Settings: fix yes/no checkboxes flipping to "on" after save across login, general, email, checkout confirmation, and gateway options (WordPress double sanitize + !empty("no")).
* Checkout form: fix phone and other field toggles saving incorrectly (same root cause).

= 2.17.10 =
* Payment gateways: fix all gateways turning on when saving a single gateway page (double sanitize treated stored "no" as enabled).

= 2.17.9 =
* Payment gateways: enable/disable only when saving the gateways list (removed instant AJAX toggle).
* Payment gateways: fix status saving and preserve enabled/disabled state on the single gateway settings page.
* Custom login: enqueue login styles via wp_enqueue_style for Plugin Check compliance.

= 2.17.8 =
* Checkout form settings: unchecking "Show field" clears and disables "Required".
* Checkout form settings: fix save when preview was open (nested form broke the settings form).
* Checkout form settings: explicit checkbox values so field toggles save correctly on first submit.
* General settings: fix "Delete plugin data on uninstall" saving on the first submit.

= 2.17.7 =
* Payment gateways: disable config fields when a gateway is off so the browser does not block saving (all gateways).
* Payment gateways: document that URL fields must use input type text, not url.

= 2.17.6 =
* Admin: payment gateways moved to a separate menu item «Платежные шлюзы»; menu order updated.
* Payment gateways: auto-save when enabling or disabling a gateway.
* Payment gateways: default gateway list shows only enabled gateways.
* Payment gateways: fix gateway activation on first save from the list page.
* Payment gateways: allow disabling Prodamus without filling the payment form URL.

= 2.17.5 =
* Custom login: guests opening the account page redirect straight to the custom login URL on the first visit (no intermediate wp-login.php).
* Custom login: login URL filter and wp-login.php redirect register earlier on plugins_loaded.
* Custom login: disable full-page cache for wp-login.php when custom login is enabled.

= 2.17.4 =
* Payment gateways: default order is Test, YooMoney, Prodamus, YooKassa, Plisio (one-time migration for existing sites).
* Checkout: product prices moved to a separate line below the product name.

= 2.17.3 =
* Database: create orders/access tables automatically on plugin load when missing (no re-activation required after install or update).
* Database: repair schema migrations when columns are missing despite a stored schema version.
* Database: backfill unique payment_label values for legacy orders stored as an empty string.
* Checkout: retry order insert after ensuring tables/schema when the first insert fails.

= 2.17.2 =
* Checkout field settings: added «Preview on site» button to the form preview panel.
* Checkout: fixed order creation when payment_label collided in the database.
* Checkout: auto-select the only enabled payment gateway when no default is configured.
* Checkout rate limit: email cooldown reduced to 5 seconds; attempts count only after a successful order; disabled for administrators.

= 2.17.1 =
* Payment status block stretches to the full width of the page content area.

= 2.17.0 =
* Quick create: account and payment-check pages contain only the LMS block, without a duplicate H1 heading.
* Quick create: default success page title is «Проверка оплаты».
* Admin menu: section separators use a consistent color in all states (no hover-only visibility).
* Removed unused legacy migration and backfill code unrelated to payments.

= 2.16.9 =
* General settings: «Перейти» page link appears immediately after quick create or when selecting a page in the dropdown.
* Quick create ignores plugin template pages that were moved to trash and creates a fresh page instead.

= 2.16.8 =
* Default page slugs for quick create: cabinet (account) and payment-check (success).
* Account block: materials section title hidden by default to avoid duplicating the page heading.
* Checkout: phone field disabled by default; form card shadow on the frontend.
* Payment button block: hide compare price enabled by default when price is hidden.
* Admin: checkout consent settings table scrolls on narrow screens; ART LMS menu separators visible in all admin color schemes.
* Release build script always writes art-lms.zip to the system temp directory.

= 2.16.7 =
* Custom login page: «Back to site» link below the form (links to the site home page).
* Plugin description updated in the main plugin header.

= 2.16.6 =
* Account block: vertical padding resets when the container border is hidden.
* Account material titles keep the same link color on hover, focus, and visited states.

= 2.16.5 =
* Custom login page: styles load correctly on the standalone template; fixed blank screen after login when redirect_to is empty.
* Material page: title and «Back to account» link above content; theme page title hidden on material pages.
* Account area: mobile padding fixes and list alignment override for art-theme entry-content styles.

= 2.16.4 =
* GitHub update checker (Plugin Update Checker) with GitHub API User-Agent and release asset art-lms.zip.

= 2.16.3 =
* Removed embedded Plugin Update Checker to comply with WordPress.org guidelines. Use ART Master Install or the WordPress.org plugin directory for updates.

= 2.16.2 =
* GitHub update checker: check for updates and install new versions from the Plugins screen.
* LMS materials are excluded from the WordPress core sitemap.

= 2.16.1 =
* Protected downloads for files embedded in LMS materials.
* Email verification checkout now keeps the selected payment gateway and re-validates the payment button.
* Readme FAQ updated with access, file protection, refunds, and Plisio notes.

= 2.16.0 =
* Custom login page with configurable URL, form texts, button styling, and form design (colors, dimensions, field styles).
* Login settings tab with live preview; collapsible design sections in the admin.
* Redirect logged-in visitors away from the custom login page; Plugin Check fixes for login routing.

= 2.15.0 =
* Delete orders from the admin orders list and order view.
* Checkout form title setting and typography controls in form design settings.
* Documentation panel and partner signup links for payment gateways (Prodamus, YooKassa, YooMoney, Plisio).
* Checkout page style isolation from theme CSS; layout and control fixes on the public checkout form.
* Removed legacy Capitalist gateway cleanup code.

= 2.14.4 =
* Plugin Check fixes: readme, statistics SQL, performance tweaks, and security hardening.
* Optional complete data removal on uninstall (settings checkbox + uninstall.php).
