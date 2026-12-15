=== ALP Multilingual Templates for Divi ===
Contributors: alex.alp
Tags: divi, divi 5, multilingual, polylang, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage language-specific Divi 5 Theme Builder templates for Polylang.

== Description ==

ALP Multilingual Templates for Divi adds language-aware routing and translation management to Divi 5 Theme Builder.

Instead of assigning translated headers, footers or body templates page by page, assign a Divi template to a language or to a language-aware content context. New content in that language matches automatically.

Features:

* Template Translation Manager with a language-by-template matrix.
* How It Works tab with visual examples for language routing, area inheritance and WooCommerce.
* Plugin-specific multilingual template logo used across the admin interface.
* Confirmed duplication from the configured default language into an empty target-language slot.
* Site-scoped write coordination for manager copies and native Theme Builder saves, with stale-view protection.
* Direct edit links for duplicated Header, Body and Footer layouts.
* Compound content conditions for 404, Search, Blog, Posts, Pages and Products by language.
* Compound WooCommerce conditions for Cart, Checkout, Shop and My Account by language.
* Divi 5 Theme Builder language conditions.
* Polylang Free and Pro support; Polylang for WooCommerce support for multilingual stores.
* Language shell composition so more-specific templates can inherit the matching language Header and Footer while keeping their own Body.
* Conditions available in both Use On and Exclude From.
* Dynamic request-language routing without storing page IDs.
* Polylang-specific provider architecture.
* No custom database tables, tracking, telemetry or external requests.

The Template Translation Manager duplicates Divi layouts as editable starting points. It does not machine-translate text, create translation relationships inside multilingual plugins, generate translated URLs, or generate hreflang. Polylang remains responsible for language URLs and hreflang.

== Compatibility and release validation ==

* WordPress 6.5 and PHP 8.2 are the existing technical minimums. The production recommendation is WordPress 7.2, Divi 5.20.1 and an actively supported, security-patched PHP 8.4 or 8.5 web runtime.
* Independent QA of the 0.5.13 baseline: WordPress 7.2, Divi 5.20.1, Polylang Free 3.9.3, Polylang Pro 3.9.1, Polylang for WooCommerce 2.2.7, WooCommerce 11.3.2, Rank Math 1.0.285, MySQL 8.0.16 and MariaDB 10.11.18. PHP 8.2.23/8.2.27/8.2.29/8.4.28/8.5.13 compatibility was tested in CLI and a local web runtime. Firefox 162.0.1 passed real admin, Theme Builder and Visual Builder checks.
* Additional historical baseline 0.5.12 coverage includes Divi 5.10.1, MySQL 8.4.0 and Chrome 159. These results do not establish support for every intermediate or future version.
* Initial recommended production configuration: Divi 5.20.1 with Polylang, MySQL 8.0 or 8.4 / MariaDB 10.11 (specific tested releases above). Older Divi releases and MySQL 5.7 are outside the initial verified production matrix. The existing runtime minimums are unchanged; no new version-based activation restrictions are introduced.
* Independent QA of version 1.0.0 reported 106/106 fresh checks passing in WordPress 7.2, including Chrome 159 and Firefox 162, with zero static analysis diagnostics. Version 1.0.2 changed dashboard notice presentation; its Release Manager audit recorded 116 fresh passing local checks, including the notice-isolation gate. Version 1.0.3 changes only admin branding, matrix flags, duplication feedback navigation and newly copied template/layout display titles. Targeted real WordPress revalidation of 1.0.3 and verification of the destination hosting PHP security patches are required before public deployment. Local compatibility checks do not establish hosting patch status.

== Installation ==

1. Upload the plugin ZIP from Plugins > Add New > Upload Plugin.
2. Activate ALP Multilingual Templates for Divi.
3. Make sure Divi 5 and Polylang are active and your languages are configured.
4. Open Divi > Multilingual Templates.
5. Build and assign the default-language template for the scope you need.
6. In Template Translation Manager, use Duplicate from [default language] for an empty target language, review the scope, source, target and count, and confirm.
7. Open the copied Header, Body or Footer from the manager and translate its content in Divi.
8. For manual assignments, use Languages, Content by language or WooCommerce by language under Theme Builder assignments.
9. Save Theme Builder changes after manual edits. Reload any older Theme Builder tabs after creating a variant. If a stale save is blocked, preserve your unsaved edits separately before refreshing.

== Frequently Asked Questions ==

= Which multilingual plugins are supported? =

Polylang Free and Polylang Pro are the supported language providers. For multilingual stores, use Polylang for WooCommerce. Existing assignments and layouts are not deleted or migrated. Conditions that do not belong to Polylang do not match requests, including exclusions; other native Divi conditions may still match. Review existing assignments in Theme Builder and back up the database before upgrading.

= What does Template Translation Manager do? =

It shows Theme Builder slots managed by ALP Multilingual Templates for every active language. A slot can represent a language-wide shell, 404 page, Search Results, Blog, Posts, Pages, Products, Cart, Checkout, Shop or My Account. Missing non-default slots can be duplicated from the default-language source without overwriting an existing target slot.

= Does Duplicate from Español automatically translate the text? =

No. It creates an independent Divi Theme Builder variant and copies the relevant Divi layouts so you can translate them manually. ALP Multilingual Templates does not send content to an AI or translation service.

= Does the plugin create or modify Polylang translation relationships? =

No. ALP Multilingual Templates manages Divi template routing only. It intentionally does not write translation relationships owned by Polylang.

= Does ALP Multilingual Templates generate hreflang? =

No. Hreflang and translated URLs remain the responsibility of Polylang. This avoids competing SEO output and duplicate hreflang implementations.

= Can I create a different 404 or Blog template for each language? =

Yes. The plugin includes compound Content by language conditions, including 404 Page, Search Results, Blog Archive, All Posts, All Pages and All Products when Products are available.

= Can WooCommerce Cart, Checkout, Shop and My Account be translated into different languages? =

Yes, but Polylang for WooCommerce handles translation of the WooCommerce page, URL and strings while ALP Multilingual Templates selects the matching Divi design for the current language. Cart, Checkout and My Account may use WooCommerce blocks or classic shortcodes; Shop is the WooCommerce product archive rather than a Shop shortcode.

With Polylang for WooCommerce, the WooCommerce setup can create or connect language-specific Shop, Cart, Checkout and My Account pages. Use WooCommerce by language in Divi Theme Builder to select the matching Cart, Checkout, Shop or My Account template.

Example for a trilingual Cart:

* Cart — Español -> WooCommerce by language -> Cart — Español
* Cart — English -> WooCommerce by language -> Cart — English
* Cart — Português -> WooCommerce by language -> Cart — Português

The language-wide Header and Footer can still be inherited automatically.

= Why do All Pages and All Products appear in Template Translation Manager? =

They are optional broad Divi Theme Builder scopes, not required templates. All Pages is useful only when you want one Body template applied to every WordPress Page. All Products is useful only when you want one Body template applied to every single WooCommerce product; it is not the Shop archive.

The manager distinguishes these states:

* Ready: all matching templates are enabled.
* Disabled: matching templates exist but are inactive.
* Partially disabled: the slot contains enabled and disabled templates. Disabled variants still block duplication into that slot.
* Not configured: the default-language source has no template for that optional scope. This is normal when you do not use it.
* Missing translation: a default-language source exists, but the target-language variant is missing.
* Not needed yet: there is no source template, so no translated copy is required.

= Can I use a different Cart or Checkout template for each language? =

Yes. Use the WooCommerce by language conditions or manage the slots from Template Translation Manager. The specific WooCommerce template can keep its Body while inheriting the Header/Footer from the matching language shell.

= What if Cart — English needs Footer English too? =

The runtime composer keeps the specific Cart Body and any explicit custom Header/Footer, then inherits missing or Default Website Template Header/Footer areas from the matching language shell.

= Can a page-specific Divi template still override the language template? =

Yes. Divi keeps its normal specificity hierarchy. Explicit page-specific Header/Footer overrides remain authoritative.

= Does the plugin add frontend assets? =

No frontend CSS or JavaScript is loaded. Template selection and area composition happen server-side.

= Why was my Theme Builder save blocked? =

A manager-created language variant may have been added after the Theme Builder view was opened, or a write may be in progress. The plugin coordinates its duplicate action with Divi's native save endpoint. Reload Theme Builder before saving; preserve unsaved edits separately before reloading. A current native view can still intentionally remove a template. Failed native builder lookups and uncertain empty results refuse writes rather than selecting or creating a replacement collection. Older clients that do not carry the view revision cannot omit a currently linked manager-created variant. This guard addresses the manager/native-save interaction; it does not replace all native Divi concurrency handling. The database must provide the standard WordPress options table with its unique option_name index and consistent primary-database reads/writes under normal WordPress autocommit. Transaction-wrapping database drop-ins and replica/proxy topologies require separate validation. The non-autoloaded alpmtd_collection_write_lock row reserves the collection across database reconnects. It is released only by its owner. If a reservation cannot be acquired, the write is refused.

= What if the write reservation stays active after a server crash? =

The reservation deliberately has no automatic expiry. Before any copy writes a layout or template, a separate non-autoloaded alpmtd_collection_copy_journal records the operation token, live builder ID, existing membership, scope and language. Newly inserted copy posts receive a unique alpmtd-copy-<token>-<random> slug at insertion. Normal completion clears the journal only after the new live IDs are protected by the saved revision. A failed copy clears it only after rollback has restored membership and no marked records remain. A PHP exit, hard kill or incomplete rollback may leave the journal; the manager and native save/autosave then refuse further writes, even if the lock was released. The guard does not cover native reset/import or unrelated database writes.

Before publishing a copy, the manager verifies persisted layout content and the original builder metadata, including custom CSS, ordered repeated values and serialized values. Failed duplication attempts remove only known operation-owned posts after direct database readback confirms no remaining Divi collection or area references. Templates are removed before their dependent layouts. Before deleting an operation-owned post, the manager reads its actual taxonomy relationships and removes them through the WordPress term API, even if Divi has not associated the taxonomy with that post type. If a relationship cannot be removed or verified, the parent is retained and the journal remains pending. No shared taxonomy terms are deleted. If an unlink, deletion, or verification fails, recovery is required; the journal is not cleared merely because the request ended. Previously damaged collections are not automatically repaired.

Recovery requires a site administrator with WP-CLI and database access. Stop all relevant PHP workers, queues and administrative writes (including reset/import), confirm none can resume, and take a database backup. Inspect the live/draft builder collections and the operation's marked posts. Never remove the journal or the write lock while a request could resume. Never delete alpmtd_collection_revision.

If a journal exists, use recover-copy.php from the matching QA Evidence Pack, extracted outside the web root. Run `wp eval-file /absolute/path/recover-copy.php inspect --url=<site-url>` to display the journal, marked posts and live additions without modifying them. Review every addition and its assignments/layouts; the helper does not certify incomplete template content. If necessary restore the backup or reconcile records manually under maintenance before proceeding. Only when the reviewed active additions are acceptable, no draft is pending and all writers are stopped, run `wp eval-file /absolute/path/recover-copy.php reconcile <exact-token> confirmed-quiescent-and-reviewed --url=<site-url>`. It protects reviewed live additions with a new revision before clearing the journal and matching lock; it never deletes a post. Keep the inspection output for any unlinked records. A marked layout is not necessarily orphaned: verify references in all templates, drafts and other consumers before considering any manual deletion. The same inspection is available without the evidence pack using `wp eval 'echo wp_json_encode( ALPMTD_Write_Guard::recovery_report(), JSON_PRETTY_PRINT );' --url=<site-url>`. After the same explicit quiescence, backup and inspection requirements, an administrator may call `wp eval 'if ( ! ALPMTD_Write_Guard::recover_copy( "<exact-token>" ) ) { WP_CLI::error( "Recovery did not complete." ); } WP_CLI::success( "Recovery complete." );' --url=<site-url>` with the exact reviewed token. If inspection or reconciliation fails, do not bypass the guard; keep writers stopped and investigate or restore a consistent backup.

If no journal exists and only an abandoned lock remains, use the existing quiescent recovery procedure: after verifying collection/revision integrity, remove only alpmtd_collection_write_lock for that site (wp option delete alpmtd_collection_write_lock --url=<site-url>). Reload all Theme Builder views before resuming normal operations. The helper is not intended for routine maintenance. The manager records rollback targets before deleting posts. If inspection lists rollback_residuals, reconciliation refuses to clear the journal. With all writers stopped and a verified backup, inspect each recorded ID and repair only confirmed operation-owned residual records using an authorized database administrator, or restore a consistent backup. Never bulk-delete unrelated orphan rows. A legacy journal from earlier versions may lack rollback IDs; inspect the database manually before reconciliation.

== Privacy ==

ALP Multilingual Templates for Divi does not collect analytics, telemetry or personal information and does not contact external services. Non-autoloaded site options store the manager generation and IDs of copied templates for stale-view protection, a temporary opaque owner token for the write reservation, and the copy journal containing that token, template IDs, scope and target language. New copied posts contain a random operation identifier in their slug. No custom table or personal data is added.

== Changelog ==

= 1.0.3 =
* Show configured Polylang flags next to language names in the Template Translation Manager matrix, with local fallbacks for bundled locales.
* Use the local blue Divi logo and Polylang parrot to identify integrations; no remote brand asset requests.
* Return to the contextual duplication result after the POST/redirect, instead of jumping past it to the matrix. Use the ALP primary blue Open Theme Builder button.
* Replace the source-language suffix in newly copied template and layout titles with the destination language. Preserve custom base titles, source and existing variants, assignment conditions, copied content and write protection.
* Retain the notice-free dashboard behavior introduced in 1.0.2.

= 1.0.2 =
* Hide external WordPress and third-party administrative notices only on the registered ALP dashboard, including standard late notices and custom markup emitted through standard notice hooks.
* Remove the notice inbox and notice relocation script. Keep ALP contextual errors, setup and recovery messages visible. Preserve notice callbacks and ordinary WordPress screens, except the known Divi welcome callback suppressed only on the ALP screen.
* External security and update notices should be reviewed on the normal WordPress administration screens. Arbitrary third-party overlays outside standard notice hooks and selectors require separate verification.

= 1.0.1 =
* Scope Divi documentation welcome suppression to the registered ALP screen only. Keep general notice hooks intact and do not change theme options.
* Keep ordinary informational and success notices in a collapsed, accessible Other WordPress notices section, outside the hero. Preserve error, warning, update and unclassified notices visibly outside the hero. Preserve contextual ALP setup and recovery messages.
* Handle standard notices inserted after page load. Unknown custom markup is not suppressed indiscriminately; review any remaining promotional callbacks individually.
* Retain all template routing, duplication, storage, write protection, recovery and provider behavior. Record WordPress 7.2 baseline evidence and require final targeted QA of this exact package.

= 1.0.0 =
* Prepare the first stable release of the Polylang-only product.
* Add the native WordPress admin notice placement marker before the hero, preserving notice visibility and normal core behavior.
* Update version metadata, production compatibility guidance and release documentation. Preserve all template routing, copy, write guard and recovery logic, stored data, public hooks and assets.
* Release gate: targeted real WordPress revalidation and hosting PHP security verification remain required.

= 0.5.13 =
* Clarify the Polylang-only scope throughout the documentation and remove obsolete integration references. No functional changes, data migration or layout changes.

= 0.5.12 =
* Scope: Polylang Free, Pro and Polylang for WooCommerce only. Restrict built-in provider registration and dashboard documentation to Polylang (QA-0511-01). Retain Polylang condition IDs, provider filter for Polylang extensions, saved templates, layouts, options and recovery guards. No automatic data migration or deletion.
* QA-0511-02: constrain grid tracks, cards, matrix scrolling and hero content on narrow screens; preserve the visual identity.
* QA candidate: repeat real Polylang, WooCommerce, responsive, upgrade and analyzer checks before release.


= 0.5.11 =
* QA-0510-01: reverse the operands of the strict integer equality in builder_id() to comply with WPCS; align the local keyboard navigation variable in admin.js. No behavior, data migration, provider, or interface changes.
* Release candidate: 0.5.10 passed the reported real integration campaign, but full WPCS, PHPStan, real provider/WooCommerce tests, remaining compatibility environments and hosting PHP security verification must be completed for release.

= 0.5.10 =
* QA-059-01: distinguish a failed native builder lookup from a verified absence, validate persisted builder identity, and reject native save, copy and recovery on unreadable state. Compare native template membership against the primary database before copy and registration verification.
* QA-059-02: explicitly remove only operation-owned term relationships through the native WordPress API and verify their absence before deleting the parent. Retain the parent and journal on uncertainty. Recheck operation markers and reservation ownership before destructive actions.
* Correct the reported PHP formatting and numeric context-key annotation. Refactor admin JavaScript callbacks into named local handlers to remove conflicting multiline indentation without changing the modal or tab behavior. Keep the two narrowly documented INSERT-column warnings separate from actual slow-query findings.
* QA candidate: real integration, static-analysis tools, upgrade and provider compatibility gates remain pending. Existing historical journals and options are preserved; no automatic repair or data migration.

= 0.5.9 =
* Persist operation-owned rollback IDs before deletion; verify parent, metadata, taxonomy relationship and direct dependent record removal, and keep the journal on residual data or failed verification.
* Reject recovery while recorded deleted posts still have metadata; expose residual IDs in read-only recovery inspection.
* Preserve stored serialized builder metadata bytes without hydrating objects; verify exact ordered readback. Ordinary strings still use native WordPress metadata APIs.
* Reject unexpected template flags/conditions and failed primary collection or revision reads. Validate active recovery layout references and preserve unknown dependent posts/comments. Verify revision readback even when the write API reports failure. QA candidate; real integration and static-analysis release gates remain pending.

= 0.5.8 =
* Prevent rollback from deleting a copied template or dependent layout while a Divi collection or area still references it. Verify deletion by independent database reads; retain the journal when rollback cannot be verified.
* Verify copied layout content and builder metadata, including custom CSS and repeated values, before registration and again before recording the revision. Reject incomplete copies and preserve originals.
* Retain all existing language routing, provider APIs, Theme Builder save guards, UI, and recovery requirements. QA candidate only; real WordPress/Divi fault injection and static-analysis release gates remain pending.

= 0.5.7 =
* Persist a copy intent before any layout or template insertion and block manager/native writes until successful revision persistence or verified rollback. Journal survives normal shutdown and hard interruption.
* Mark newly inserted copy records in their initial post slug for inspection, even if PHP stops before the insert helper returns. No automatic deletion of interrupted or historical layouts.
* Provide explicit, quiescent WP-CLI recovery instructions and preserve active additions with a new revision before clearing the journal. Keep the reconnect-safe reservation and existing routing behavior.
* Address the reported PHP and JavaScript formatting findings; full WPCS and real integration retesting remain required.

= 0.5.6 =
* Replace the connection-scoped advisory lock with an atomic, non-autoloaded reservation using the unique options-table index and an owner token. The reservation survives wpdb reconnects; release compares the token in the same SQL statement. No expiry or automatic takeover.
* Preserve the native save revision checks, WooCommerce context checks, and existing template data. Document fail-closed recovery after hard worker termination.
* Target residual PHP formatting findings. Real MySQL/MariaDB reconnect, WordPress/Divi integration and WPCS remain release gates.

= 0.5.5 =
* Serialize manager copies and the native Theme Builder save endpoint with a site-specific advisory lock; revalidate the destination and confirmed source count within that lock.
* Store a generation for verified manager copies and reject older native save views that could remove a newly registered variant; allow intentional deletion in a fresh, revision-aware native view. Untagged clients cannot omit protected live IDs. No automatic deletion or recovery of historical orphaned templates.
* Restrict WooCommerce page-ID fallback to typed page requests, preventing term/Checkout ID collisions; keep valid Shop product-archive matching and native WooCommerce predicates.
* Improve PHP documentation and formatting, and format the existing JS and CSS without redesigning the dashboard.
* QA candidate: cross-process tests use a simulated database lock and WordPress/Divi test doubles. Real MySQL/MariaDB, Divi 5.8.1/5.19.1/5.20 native-save browser integration, Plugin Check, WPCS and PHPStan must be retested for this version.


= 0.5.4 =
* Resolve the effective Divi template when the layout filter omits the template ID on non-singular requests, including 404, search and blog.
* Show Disabled and Partially disabled slot states without allowing overwrite of existing variants.
* Add a native accessible confirmation dialog with source, destination, scope and count; require confirmation before administrative writes.
* Preserve copied disabled states, and warn before copying inactive templates. Existing non-language exclusions are copied verbatim; language exclusions are removed. Additional source use-on conditions are not copied into the new language slot. Review translated page-specific exceptions manually.
* Improve PHP documentation and formatting.
* QA: isolated regression tests; real Divi 5.20 acceptance and full WPCS/Plugin Check rerun are pending. This is a QA candidate, not a certified public release.

= 0.5.3 =
* Ensure new template IDs are linked to the active Theme Builder set when the Divi store helper does not register them. Existing associations are preserved.
* Recheck the target slot before saving and retain strict readback verification and rollback.
* Distinguish membership, language-template readback and layout verification failures with actionable diagnostic references.

= 0.5.2 =
* Prevent duplication while a Theme Builder draft is pending; never discard the draft automatically.
* Verify saved variants and their area layouts before reporting success; roll back newly created copies if verification fails.
* Add Open Theme Builder to the action result and show the saved target slot after redirect.
* Increase plugin and company logo sizes, simplify the hero gradient, and replace rotating rings with floating language flag template cards.
* Use locally available integration branding and preserve text labels.

= 0.5.1 =
* Added an English visual explanation of how WooCommerce Cart, Checkout, Shop and My Account translations are divided between the multilingual provider and ALP Multilingual Templates.
* Clarified that Shop is a WooCommerce product archive, not a Shop shortcode.
* Improved Template Translation Manager states so optional All Pages and All Products scopes no longer look like errors when they are unused.
* Replaced generic Missing states with Ready, Not configured, Missing translation and Not needed yet according to actual source/target state.
* Added an in-dashboard explanation that All Pages and All Products are optional broad scopes, not required templates.
* Replaced the footer brand asset with the approved complete ALP Plugins logo.
* Standardized product references so the interface always uses the full ALP Multilingual Templates name.

= 0.5.0 =
* Added Template Translation Manager with a language-by-scope status matrix.
* Added a dedicated How It Works tab with visual examples instead of text-only documentation.
* Added a new plugin-specific SVG logo for the admin identity, hero and footer.
* Added controlled duplication from the default language into empty target-language slots.
* Added direct Divi edit links for Header, Body and Footer areas.
* Added compound 404, Search, Blog, Posts, Pages and Products conditions by language.
* Added default-language detection for Polylang without changing the public provider interface.
* Preserved language Header/Footer inheritance and specific-template Body ownership.
* Added rollback cleanup for posts created during a failed duplication attempt.
* Clarified that multilingual providers remain responsible for translated URLs and hreflang.
* Raised the release minimum to PHP 8.2 under the current ALP Plugins PHP policy.
* Removed global admin-notice hook clearing from the ALP Multilingual Templates dashboard.

= 0.4.0 =
* Added language Header/Footer inheritance for more-specific Theme Builder templates.
* Added runtime area composition through Divi's Theme Builder layout filter without rewriting stored templates.
* Preserved explicit Header/Footer overrides and explicit disabled areas on specific templates.
* Kept specific template Body layouts authoritative, including WooCommerce Cart and Checkout bodies.
* Added default-global layout detection so a copied site-wide Header/Footer can be replaced by the matching language shell.

= 0.3.0 =
* Added compound WooCommerce Cart, Checkout, Shop and My Account conditions per language.
* Added guarded WooCommerce special-page ID fallbacks for Theme Builder and preview contexts.
* Preserved the original language-only conditions for all non-WooCommerce contexts.

= 0.2.0 =
* Historical provider changes, superseded by the Polylang-only scope in 0.5.12.

= 0.1.0 =
* Initial release.
* Added Divi 5 Theme Builder language conditions.
* Added Polylang provider support.
* Added the internal language-provider interface.

== Third-party branding ==

Woo wordmark: WooCommerce official source, https://github.com/woocommerce/woocommerce/blob/b6a2c5f5f1fa0abfb31d0ad85e871c03393dc369/plugins/woocommerce/assets/images/woo-logo.svg . The WooCommerce brand is owned by its respective owner. Blue Divi logo: user-provided integration asset from https://www.perheniemi.com/wp-content/themes/Divi/images/logo.png (Elegant Themes brand). Polylang parrot: user-provided integration asset from https://polylang.pro/content/themes/polylang/assets/img/images/polylang-parrot.svg (Polylang brand). Both are stored locally, unmodified. Names and logos identify integrations and do not imply endorsement. No remote logo requests are made.
