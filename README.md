<p align="center"><img src="assets/images/logo-mark.svg" width="80" alt="ALP Multilingual Templates for Divi logo"></p>

# ALP Multilingual Templates for Divi

**One template system. Every language.**

Build multilingual websites and WooCommerce stores with Divi 5 and Polylang, without manually assigning a translated Theme Builder template to every individual page.

ALP Multilingual Templates for Divi adds language-aware conditions directly to Divi's Theme Builder and a dedicated dashboard for managing template variants. Design once, duplicate your default-language layout, translate it in Divi, and let the plugin select the right design for the visitor's language.

[Download v1.0.3 (installable ZIP)](downloads/alp-multilingual-templates-for-divi-1.0.3.zip) · [Installation](#installation) · [How-it-works](#how-it-works) · [ALP Plugins](https://alpplugins.com)

**Version:** 1.0.3 · **WordPress:** 6.5+ (technical minimum) · **PHP:** 8.2+ (technical minimum) · **License:** GPL-2.0-or-later

## Why use it?

Divi's Theme Builder is a powerful way to design global headers, footers and content templates. On a multilingual site, however, a single global layout is not always enough. A Spanish storefront needs its own copy, while a Portuguese checkout may need a different body and footer.

This plugin bridges Divi 5 and Polylang at the template level: Polylang determines the current language; ALP helps Divi choose the matching template. Your designs stay in Divi, and translated content and URLs remain under Polylang's control.

## Features

- **Template Translation Manager.** A visual matrix presents template scopes, configured languages, existing variants, missing translations and optional unconfigured scopes.
- **Language-aware Theme Builder conditions.** Assign templates to languages, content contexts or WooCommerce contexts using Divi's native Use On and Exclude From interface.
- **Duplicate and translate.** Copy an existing default-language template into an empty target-language slot, with an explicit confirmation and direct edit links for the copied Header, Body and Footer. Existing target variants are not overwritten.
- **Language shell inheritance.** More specific templates can keep their own Body while inheriting missing or default Header/Footer areas from the matching language-wide design. Explicit custom areas retain priority.
- **WooCommerce support.** Manage language-specific Cart, Checkout, Shop and My Account templates alongside Polylang for WooCommerce.
- **Focused administration.** Configured language flags, contextual confirmations, a built-in visual guide, and a dashboard designed to isolate unrelated WordPress and third-party notices on its own screens.
- **Lightweight runtime.** Server-side template selection and composition, without frontend CSS/JavaScript from this plugin, custom database tables, telemetry or external requests by the plugin.
- **Protected editing workflow.** Manager copy operations coordinate with native Theme Builder saves to reduce the risk of stale views overwriting newly created variants.

## Screenshots

### 1. Template Translation Manager

See the source language, translated variants and missing slots at a glance. Open individual layouts or duplicate an available source directly from the matrix.

![Template Translation Manager with English, Spanish and Portuguese language flags and template status indicators](docs/screenshots/language-matrix-detail.webp)

### 2. Multilingual WooCommerce templates

Manage each store context by language. A Cart variant can have its own translated Body while inheriting the relevant language shell.

![WooCommerce templates showing separate Cart variants for English and Spanish, and duplication options for Checkout and Portuguese](docs/screenshots/woocommerce-templates-detail.webp)

[View the complete dashboard screenshot](docs/screenshots/template-translation-manager.webp). Both detail images above are crops of the same real dashboard screenshot supplied by the product owner for v1.0.3.

## Supported template scopes

| Group | Scopes |
| --- | --- |
| Global language areas | Language-wide Header, Body and Footer |
| Content templates | 404 Page, Search Results, Blog Archive, All Posts |
| Optional broad scopes | All Pages, All Products |
| WooCommerce | Cart, Checkout, Shop, My Account |

All Pages and All Products are optional, not required setup steps. All Products refers to individual product pages, not the Shop archive. Only create a template for a scope your website actually uses.

## Installation

1. Download the [installable plugin ZIP](downloads/alp-multilingual-templates-for-divi-1.0.3.zip) from this repository. Do not use GitHub's automatic source-code archive as the distribution package.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, select the ZIP, install and activate it.
3. Make sure Divi 5 and Polylang are active and your languages are configured.
4. Open **Divi → Multilingual Templates**. If Divi's menu is unavailable, the plugin also provides a Settings fallback.
5. Back up your website before upgrading or changing Theme Builder assignments.

## How it works

1. **Build your source design** in Divi Theme Builder and assign the default-language condition for the relevant scope.
2. **Find the missing language** in the Template Translation Manager, choose **Duplicate from [default language]** and review the confirmation.
3. **Translate your variant** by opening its Header, Body or Footer in Divi. Reload older Theme Builder tabs before editing or saving, so they use the current collection.
4. **Let ALP route the design** according to the current Polylang language, keeping applicable native Divi template specificity and explicit layout overrides.

For example, a shop can use *Cart — English* and *Cart — Español* as separate templates. Each may have its own Body, and missing Header/Footer areas can be inherited from the corresponding language shell.

> Duplication creates an editable starting point, not a machine translation. ALP does not create Polylang translation relationships, generate translated URLs or generate hreflang. Polylang handles these responsibilities.

## Requirements and compatibility

| Component | Requirements / scope |
| --- | --- |
| WordPress | 6.5+ technical minimum; 7.2 is the historical validated baseline |
| PHP | 8.2+ technical minimum; a supported, security-patched PHP 8.4 or 8.5 web runtime is recommended |
| Divi | Divi 5 Theme Builder; historical validated baseline: 5.20.1 |
| Polylang | Free or Pro; historical validated baselines: Free 3.9.3 / Pro 3.9.1 |
| WooCommerce | Optional; historical validated baseline: 11.3.2 |
| Polylang for WooCommerce | Used for multilingual WooCommerce; historical validated baseline: 2.2.7 |

The v1.0.2 release audit reported 116 passing checks on the prior candidate. Version 1.0.3 includes focused dashboard and duplication-title changes; historical audit results do **not** automatically certify this version. Targeted WordPress/Divi runtime revalidation and the destination hosting PHP security-patch check remain to be completed. The technical minimums do not imply that every intermediate dependency version, multisite configuration or database topology has been verified. See [readme.txt](readme.txt) for detailed scope, limitations and historical compatibility evidence.

## What's new in 1.0.3?

- Language flags appear next to language names in the manager.
- Updated locally bundled Divi and Polylang integration logos.
- Duplication feedback returns to its contextual confirmation rather than jumping past it.
- The Open Theme Builder confirmation action uses the ALP primary blue.
- Newly copied template/layout names replace the source-language suffix with the destination language instead of appending both languages.
- The scoped notice-free dashboard behavior introduced in v1.0.2 is retained.

See the full [changelog](readme.txt) in the WordPress readme.

## Privacy and performance

The plugin does not send content to an automatic translation service, collect analytics or perform external requests. Layouts remain in WordPress/Divi; the plugin uses non-autoloaded WordPress options for write coordination, revision protection and copy recovery. Divi and Polylang manage their own separate data flows. See [readme.txt](readme.txt) for further details.

## Support and feedback

Found a problem? Open an [issue](../../issues) with the plugin version, WordPress/PHP versions, Divi and Polylang versions, reproducible steps and the expected versus actual result. Do not include credentials, production database exports or private customer information.

## License and attribution

ALP Multilingual Templates for Divi is developed by [**ALP Plugins**](https://alpplugins.com) and licensed under [GPL-2.0-or-later](LICENSE). Divi, Polylang and WooCommerce are third-party products and trademarks; their logos identify integrations and do not imply affiliation, endorsement or a grant of trademark rights. See the third-party branding section in [readme.txt](readme.txt) for asset provenance.

**Installable package SHA-256 (v1.0.3):**

`86bd090141dd9ba72650310b2f109a4258e9d8dd94519bc73fd465f8c2f452ec`
