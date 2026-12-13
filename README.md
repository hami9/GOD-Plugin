# GOD Package

**[فارسی](README.fa.md)** · English

<p align="center">
  <img src="assets/images/brand/god-seo-icon-128.png" alt="GOD SEO" width="72" />
  <img src="assets/images/brand/god-rocket-icon-128.png" alt="GOD Rocket" width="72" />
  <img src="assets/images/brand/god-coder-icon-128.png" alt="GOD Coder" width="72" />
  <img src="assets/images/brand/god-statistics-icon-128.png" alt="GOD Statistics" width="72" />
  <img src="assets/images/brand/god-security-icon-128.png" alt="GOD Security" width="72" />
</p>

<p align="center"><b>GOD SEO</b> · <b>GOD Rocket</b> (speed &amp; cache) · <b>GOD Coder</b> (code snippets) · <b>GOD Statistics</b> (analytics) · <b>GOD Security</b> (WAF, anti-corruption &amp; staff portals)</p>

**GOD Package** brings GOD SEO, GOD Rocket, GOD Coder, GOD Security and GOD Statistics into one WordPress suite. GOD Sync is upcoming. Built for WooCommerce and the Iranian web ecosystem by [hami](https://hami9.ir/).

![Version](https://img.shields.io/badge/version-2.7.10-6366f1.svg)
![License](https://img.shields.io/badge/license-GPLv2%2B-blue.svg)
![WooCommerce](https://img.shields.io/badge/WooCommerce-HPOS%20ready-96588a.svg)
![WordPress](https://img.shields.io/badge/WordPress-6.0+-21759b.svg)
![PHP](https://img.shields.io/badge/PHP-7.4+-777bb4.svg)
![Release](https://img.shields.io/github/v/release/hami9/GOD-Plugin?color=green)
![GitHub Downloads](https://img.shields.io/github/downloads/hami9/GOD-Plugin/total?color=0ea5e9)

---

## Preview

Screenshots from a local demo installation. The demo installation has no production traffic.

<table>
  <tr>
    <th>GOD SEO</th>
    <th>GOD Rocket</th>
  </tr>
  <tr>
    <td><a href="docs/previews/seo.png"><img src="docs/previews/seo.png" alt="GOD SEO workspace" width="600" /></a></td>
    <td><a href="docs/previews/rocket.png"><img src="docs/previews/rocket.png" alt="GOD Rocket workspace" width="600" /></a></td>
  </tr>
  <tr>
    <th>GOD Coder</th>
    <th>GOD Statistics</th>
  </tr>
  <tr>
    <td><a href="docs/previews/coder.png"><img src="docs/previews/coder.png" alt="GOD Coder workspace" width="600" /></a></td>
    <td><a href="docs/previews/statistics.png"><img src="docs/previews/statistics.png" alt="GOD Statistics workspace" width="600" /></a></td>
  </tr>
</table>

**Related tools**

![SEO widgets linking to related products](docs/previews/connections.png)

**Mobile navigation**

<a href="docs/previews/mobile.png"><img src="docs/previews/mobile.png" alt="GOD SEO workspace on mobile" width="280" /></a>

## Overview

**GOD Package** is an open-source suite that brings SEO, structured data, page caching/asset optimization, a firewall with 2FA, first-party analytics, code snippets and an optional AI layer into one plugin. It covers many features people use in commercial SEO and caching plugins, but it is not a drop-in replacement for them and has not been benchmarked against them.

Designed specifically for Iranian e-commerce and content publishers, it includes native integrations for **AvalAI**, **Torob**, **Emalls**, **Aparat**, **Shamsi (Jalali) dates**, plus **Generative Engine Optimization (GEO)** helpers: AI-referral traffic classification (ChatGPT, Gemini, Claude, Perplexity) and model-response probes. Probes ask a model about your brand; they do not measure live visibility inside consumer AI search products.


---

## Features

### 1. SEO & Schema Engine
- **Product workspaces**: GOD SEO, GOD Rocket, GOD Coder, GOD Security and GOD Statistics each keep their own tools together, with shared controls under GOD Plugins. Related settings remain visible together. Cross-product widgets link to the relevant tools without loading extra reports. The overview and local search (`Ctrl/Cmd+K`) retain direct access to every tool and previous page URLs remain available.
- **6-Step Interactive Setup Wizard**: Guided onboarding (`Getting Started` -> `Your Site` -> `Analytics & AI` -> `Sitemaps` -> `Optimization` -> `Ready`) with **Easy**, **Advanced**, and **Custom JSON Mode** plus automatic server compatibility verification.
- **Rank Math Exact Snippet Editor Modal («پیش نمایش اسنیپت ویرایشگر»)**:
  - Sub-tabs for **General (عمومی)** and **Social (شبکه‌های اجتماعی)**.
  - Live Google SERP preview with desktop and mobile viewports.
  - 3 individual field boxes with 5-segment colored progress meters and live character & pixel counters:
    - **Title**: `60 / len (580px / px)` meter, variable dropdown (`⌄`), and guidance.
    - **Permalink (Slug)**: `75 / len` meter, directly editing the WordPress post slug (`post_name`).
    - **Description**: `160 / len (920px / px)` meter, variable dropdown (`⌄`), and guidance.
  - Variable dropdown menu for 1-click insertion of `%title%`, `%sep%`, `%sitename%`, `%jyear%`, and `%focuskw%`.
- **Link Suggestions Side Metabox («پیشنهادات پیوند»)**: Contextual internal link suggestions to pillar content with 1-click editor insertion.

![GOD SEO Snippet Editor](assets/images/snippet-editor.png)

- **Dynamic XML Sitemaps**: Fast, responsive XML sitemaps with custom XSLT styling (`/sitemap_index.xml`), dedicated Google News sitemaps, and Aparat/YouTube video sitemaps.
- **Rich Schema Generator & Schema Templates PRO**: Automated JSON-LD schemas for 20+ schema types plus reusable global **Schema Templates** with display conditions (`all_products`, `all_posts`, `all_pages`, `entire_site`).
- **Advanced Redirections**: 301, 302, 307, 410, and 451 redirect manager with Regex support and automatic 301 redirection on slug changes.
- **404 Error Monitor**: Logs live 404 hits with the referring page and 1-click redirect creation, with scanner probes in a separate list.
- **AI Link Genius 2.0 (6-Tab Link Auditor & Auto-Linker)**:
  - **Overview & Link Status Audit**: Full-site link crawler checking live HTTP status codes (`Working 2xx`, `Broken 404`, `Redirects 3xx`, `Robots Blocked`, `Marked Safe`, `No answer`, `Unchecked`) with a visual SVG Status Distribution donut chart.
  - **Crawl, Posts, Links, Bulk Update & Keyword Maps**: Inline broken link URL editor, 1-click `Mark Safe`, bulk site-wide link replacement, orphaned page detector, and automated keyword variations auto-linking.
- **Keyword Rank Tracker**: Track target keyword positions, impressions, and CTR inside WordPress with 1-click migration from Yoast and Rank Math.

---

### 2. Generative Engine Optimization & AI Search Visibility
Optimize and audit how AI search engines (ChatGPT Search, Perplexity, Google Gemini, and Claude) discover, understand, and cite your website.


- **AI Visibility probes**: asks AI models about your brand and competitors and parses mentions, links and sentiment from the answers. These are model probes, not measurements of real AI-search rankings.
- **Optional `/llms.txt` export**: `/llms.txt` and `/llms-full.txt` summaries of public content (password-protected and non-public posts are excluded). Google Search does not use llms.txt; treat it as an optional export.
- **Native AvalAI Content Copilot**: Direct API connectivity with Iranian AI provider AvalAI (`gpt-4o-mini`, `gemini-1.5-flash`, `deepseek-chat`) for generating high-CTR SEO titles, meta descriptions, FAQ schemas, and competitor content gap analysis.

---

### 3. GOD Rocket Speed & Caching Engine
A page cache and asset optimization engine. Results depend on your theme, plugins and hosting; no specific PageSpeed score is guaranteed. Lab scores (Lighthouse) and field Core Web Vitals are different measurements.

![GOD Rocket workspace](docs/previews/rocket.png)

- **Full-Page Disk HTML Cache**: cached pages are served in `template_redirect` after core canonical redirects (WordPress still boots, theme rendering is skipped). Separate mobile cache and an optional logged-in cache kept in an access-denied directory. Pages that set cookies, send `Cache-Control: private/no-store`, or define `DONOTCACHEPAGE` are never cached.
- **Per-Post & Per-Product Optimization Metabox («تنظیمات GOD Rocket»)**:
  - Per-item cache bypass toggle (`_god_rocket_never_cache`).
  - Per-post overrides for HTML minify, Async CSS, Defer JS and Delay JS. Each one follows the global GOD Rocket setting by default and can be forced on or off for that post.
  - **Post-Specific Critical Path CSS (CPCSS)**: 1-click generation or revert of page-specific Critical Path CSS for instant rendering.

![GOD Rocket Post Settings](assets/images/god-rocket-post-settings.png)

- **Delay JavaScript Execution**: Defers non-critical JavaScript (`gtag`, `google-analytics`, chat widgets, Yektanet, Raychat, Goftino) until first user interaction (touch, mouse scroll, keydown).
- **Defer JavaScript**: Safely defers scripts while preserving core jQuery dependencies.
- **Asynchronous CSS Delivery** (off by default): loads stylesheets without blocking render while keeping their `media`, `integrity`, `crossorigin` and other attributes.
- **Automatic LCP Optimization**: Eliminates lazy loading on hero images and injects `fetchpriority="high"` directly into WooCommerce product gallery thumbnails.
- **Speculation Rules API**: Chromium prefetch/prerender of likely next pages. Cart, checkout, account (from your real WooCommerce page URLs), admin/login and URLs with a query string are excluded.
- **Database Optimization**: 1-click or opt-in scheduled maintenance (off by default). Only revisions/trash/auto-drafts older than a retention window (30 days by default) are removed, through WordPress deletion APIs. Take a backup first.

---

### 4. Persian Web & WooCommerce Optimization
- **Torob & Emalls Engine**: Automated product feed generation (`/torob-products.json`), Toman-to-Rial (`IRR`) schema price conversion, and brand/MPN/GTIN metadata injection.
- **Shamsi (Jalali) SEO Variables**: Native support for `%jyear%`, `%jmonth%`, `%jday%` in SEO title and meta description templates.
- **Zero Broken Emojis**: Complete suppression of blocked `s.w.org` external Twemoji scripts, preventing broken image icons across all Iranian ISPs.
- **WooCommerce Cart Fragments**: Automatically disables `wc-cart-fragments` AJAX overhead when the cart is empty, drastically reducing server load.

### 5. Growth Hub — Strategy, Analytics & Diagnostics (v2.3.0)
SEO reports are grouped in the **GOD SEO** workspace. Speed, snippets, security and visitor reports live in **GOD Rocket**, **GOD Coder**, **GOD Security** and **GOD Statistics**. Heavy audits load only in wp-admin/REST and are cached (security reports stay uncached and admin-only); the public site only gets a ~3.6 KB (gzipped) tracker plus optional snippet/asset rules.

- **Strategy OS — Foundation → Growth → Operation**: live checklists per stage, weighted maturity score, daily health snapshots and week-over-week alerts (organic drop, 404 spikes, LCP regressions, AI-traffic growth).
- **Lightweight first-party tracker**: classifies every visit (organic search, AI search — ChatGPT/Perplexity/Gemini/Copilot/Claude —, social, referral, paid, direct), samples real-user Core Web Vitals (LCP, INP, CLS, TTFB, FCP) and attributes WooCommerce orders to SEO. Beacons are appended to a buffer file (no DB write, no full WordPress boot) and folded into daily tables every 5 minutes. Raw IPs and user IDs are not stored (see Privacy below for what is).
- **Search Console intelligence**: CSV import (English/Persian headers) or Service-Account API sync; organic clicks, page monitoring (gainers/decliners), CTR opportunities vs. expected CTR curve with AI title suggestions, query-to-page mapping, striking-distance keywords, keyword brainstorming (Persian intent patterns or AvalAI) and URL Inspection.
- **Cannibalization**: real SERP competition from GSC data, duplicate focus keywords, near-duplicate titles — with merge/301/canonical/intent advice.
- **Technical SEO**: index coverage of important URLs (noindex, canonical, robots.txt, orphan, thin, no impressions), crawl errors (404 with suggested redirect targets, 5xx, redirect chains/loops, broken links, live crawler), click-depth architecture, taxonomy health, URL length and core technical checks.
- **One-Page SEO**: deep audit of any URL's raw HTML — basics, content/keyword, media, links, schema validation, speed signals, **JavaScript SEO**, **E-E-A-T** and **GEO/AEO** — plus an AI action plan.
- **Content & AI**: per-section content gaps (products first: description, specs, gallery, FAQ, brand, reviews), category landing copy, post refresh, AI content briefs, AI topical map + 12-week calendar.
- **E-E-A-T, Image SEO & balancing, Schema dashboard** (coverage, FAQ/HowTo/Video opportunities, live validation), **GEO/AEO dashboard** (real AI referral traffic, brand visibility trends per model, competitor share of voice, content AI-readiness).
- **E-commerce**: product structured-data errors (price, currency, GTIN/MPN, brand, ratings), faceted URLs, cart/checkout indexing, HPOS; **organic revenue & customer analysis** (revenue by channel, money landing pages, repeat-purchase rate, revenue by province).
- **Link building & Off-page**: backlink tracker with live verification (live/lost, follow/nofollow/sponsored), anchor-text profile, referring domains, cost tracking, AI outreach assistant. **Local SEO**: NAP completeness & consistency, local keyword generator.
- **Speed Doctor (CX / UX / UI)**, prioritized: mobile TTFB/LCP with bottleneck diagnosis and optional PageSpeed API → page-cache correctness (HIT test, conflicts, WooCommerce exclusions) → hero & product images → PHP/OPcache → unused JS/CSS → Redis/object cache & DB (autoload, transients, Action Scheduler) → fonts & CDN → HPOS & background jobs. One-click fixes write directly into GOD Rocket.
- **Asset Manager**: load a plugin/theme JS/CSS handle only on the page types that need it.
- **Code Snippets (WPCode-style)**: PHP/JS/CSS/HTML with locations, conditions, priorities, shortcode, PHP syntax check before save, automatic deactivation on errors/fatals (including repeated fatals inside callbacks a snippet registers), an admin-only nonce-protected safe-mode link, and a curated SEO/speed/security/WooCommerce library. PHP snippets are disabled when `DISALLOW_FILE_EDIT` is set.

**Also fixed in 2.3.0**: XML sitemaps are now paginated (`post2-sitemap.xml`, …) so large catalogs are fully listed, `product_cat-sitemap.xml` is included in the index, and simulated AI-visibility scans (no API key) are no longer stored as real results.

---

### 6. v2.4.0 — AI-optional, Taxonomy SEO, GOD Coder & GOD Statistics
- **AI is an optional layer.** Every tool has a rule-based version that works with no API key (CTR titles, keyword ideas, page action plan, content briefs, topical map + 12-week calendar, outreach templates, category copy). AI adds depth only when switched on.
- **Low AI usage by design**: one focused instruction per task ("return only what was asked"), input trimmed to a per-task budget, `max_tokens` output caps, 14-day response cache, economy/full/off modes, a daily request cap shared by all AI features and a monthly usage ledger. The request cap is not a monetary budget. Nothing runs AI automatically.
- **Taxonomy SEO (categories, brands, tags)**: primary category/brand picker (radio inside the category box, Yoast/Rank Math primaries imported) used for permalinks, hierarchical breadcrumbs, product schema `category`/`brand` and display order; WooCommerce core Brands (`product_brand`) and popular brand plugins; self-canonical paginated archives with "page N" titles; auto-noindex for empty/thin tag & brand archives and filtered/sorted URLs; SEO content below the product grid + FAQ; CollectionPage/ItemList, Brand and FAQPage schema; audit of terms, overlaps and missing primaries with one-click auto-assign.
- **GOD Coder**: the code-snippet manager, renamed (`[god_coder id="…"]`; the old shortcode still works).
- **GOD Statistics** (compared with and extended beyond Burst Statistics): pageviews, unique visitors, sessions, bounce rate, engaged time, exits, real-time visitors, period comparison (today/7/30/90 days), referrers, UTM campaigns, devices/browsers/OS, goals (CSS selector, page visit, form, `data-god-goal`), automatic events (phone, WhatsApp, Telegram, Eitaa/Bale, outbound, downloads, forms), WooCommerce funnel, views column in post lists, dashboard widget, weekly e-mail, CSV export, role/IP exclusions and a strict cookieless mode. Raw IPs are not stored; collection never boots WordPress fully.
- **Brand assets** for all four products (`assets/images/brand/`), used in the admin menu, admin bar, dashboards and module cards.

---

### 7. GOD Security — Complete Hardening, Firewall & Dedicated Staff Panel (v2.6.0)

- **Firewall, Suspicious IPs & Anti-Brute Force**: pre-hash brute-force lockout with escalating bans, hidden honeypot and optional Persian math captcha, honey usernames (only triggering on nonexistent accounts), binary IPv4/IPv6 CIDR allow/blocklists with trusted-proxy CIDR checking (immune to spoofed `X-Forwarded-For`), WAF rules (`.env`/`.git`/backups, LFI traversal, SQLi/XSS, scanner bots), suspicious hit auto-ban, XML-RPC multicall/pingback disable, and WooCommerce login lockout integration.
- **Hidden Login Route & Emergency Anti-Lockout**: optionally hide `wp-login.php` and unauthenticated `/wp-admin/` behind a custom slug (never leaked in `Location` redirects), paired with cryptographically hashed emergency recovery URL (`?god_sec_recovery=...`) and `GOD_SECURITY_SAFE_MODE` constant.
- **Dedicated Staff Panel & Scoped Access Links**: create dedicated RTL Staff Login Portals (`/god-staff/{slug}`) and SHA-256-hashed one-click Magic Access Links (`/god-staff/access/{token}`) with atomic single/max-use consumption, expiry, IP CIDR/user/role constraints, and per-session `wp-admin` page-scope isolation (`posts`, `products`, `orders`, `seo`, `media`, `comments`, `profile`).
- **HTTP Security Headers & Core Hardening**: `X-Frame-Options`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `COOP`, `CORP`, SSL-only `HSTS`, `CSP` (`Off` / `Report-Only` / `Enforce`), CR/LF header stripping, `?author=N` & `/wp/v2/users` enumeration protection, `DISALLOW_FILE_EDIT` cap lock, and Panic Lockdown mode.
- **SEO Security Shield & Anti-Corruption**: blocks `?s=...` casino/pharma/link/Japanese search spam (`noindex` header) while keeping Googlebot/AI GEO crawlers intact, scans posts/products/meta/`robots.txt`/`blog_public`/external redirects for tampering, checks SHA-256 plugin file integrity baselines and rogue PHP files (including backdoored `index.php`) in `/uploads/`, provides reversible `uploads/.htaccess` PHP blocking with 1-click rollback, and audits REST routes, `wp_ajax_nopriv_*` origins, and newly registered routes against a saved baseline with 1-click quarantine.
- **2FA (RFC 6238 TOTP), Activity Audit, Malware Scanner & Surface Protection**: built-in Google Authenticator / Authy TOTP with Persian/Arabic digit support, replay-proof windows, and 8 single-use hashed backup recovery codes; strong password complexity policy; session idle timeout & max concurrent session limit; 404 flood rate limiting (exempting search/AI crawlers); heuristic malware/webshell scanner; admin activity audit log with throttled email alerts & formula-safe CSV export; plus full XML-RPC and Application Passwords kill switches.

---

## Comparison

Feature coverage only (not a benchmark). Rank Math and WP Rocket are trademarks of their owners; check their sites for current features.

| Feature | Rank Math PRO | WP Rocket | GOD Package (free, GPL) |
| :--- | :---: | :---: | :---: |
| **SEO & Schema** | Yes | No | **Yes** |
| **Full-Page Disk Cache** | No | Yes | **Yes (Fast Disk Cache)** |
| **Delay JS & Asynchronous CSS** | No | Yes | **Yes (Native)** |
| **GEO & LLMs.txt Endpoints** | No | No | **Yes (`/llms.txt`)** |
| **AvalAI Persian AI Copilot** | No | No | **Yes (Integrated)** |
| **AI Visibility model probes** | No | No | **Yes** |
| **Torob & Emalls Integration** | No | No | **Yes (`/torob-products.json`)** |
| **Speculation Rules Instant Prerender** | No | No | **Yes (Native API)** |
| **WordPress Emoji Fix for Iran** | No | No | **Yes (Zero s.w.org requests)** |
| **Foundation/Growth/Operation Strategy Hub** | No | No | **Yes** |
| **Real-user Core Web Vitals + Speed Doctor** | No | No | **Yes (CX/UX/UI)** |
| **Organic Revenue Attribution (WooCommerce)** | No | No | **Yes** |
| **GOD Coder (code snippets)** | No | No | **Yes** |
| **GOD Statistics (privacy-first analytics)** | No | No | **Yes** |
| **Firewall, 2FA & staff login portals (GOD Security)** | No | No | **Yes** |
| **Works fully without AI (AI optional)** | — | — | **Yes** |

---

## Install & Automatic Updates

1. Download [`god-seo.zip`](https://github.com/hami9/GOD-Plugin/releases/latest) from the [Releases](https://github.com/hami9/GOD-Plugin/releases) page.
2. In your WordPress dashboard, navigate to **Plugins > Add New > Upload Plugin**.
3. Select `god-seo.zip`, click **Install Now**, and then **Activate Plugin**.
4. **1-Click GitHub Auto-Updates (v2.7.2.5+):** After initial installation, you never need to upload ZIP files manually again. Open **GOD Plugins → بروزرسانی خودکار (GitHub)** (`admin.php?page=god-seo-updates`) or the standard WordPress **Plugins** page to update directly from official GitHub Releases with **automatic SHA-256 checksum verification**, folder normalization, and automatic GOD Security baseline refresh.
5. Open **GOD Plugins** and choose GOD SEO, GOD Rocket, GOD Coder, GOD Security or GOD Statistics. Each product has its own grouped navigation. Use `Ctrl/Cmd+K` to open a specific tool.
6. In GOD SEO, open the strategy report and follow the *Foundation → Growth → Operation* checklist. Everything works without an AI key; add an AvalAI key later if you want the optional AI layer.

**Requirements:** WordPress 6.0+, PHP 7.4+ (8.2+ recommended), WP-Cron or a real server cron (GOD Statistics aggregates every 5 minutes). WooCommerce is optional.

---

## Works with other plugins

- **Yoast SEO, Rank Math, All in One SEO, SEOPress:** in the default *Auto* output mode GOD SEO detects them and stops printing its own title, meta, robots, canonical, social tags, schema and sitemap, so nothing is duplicated. The tools, reports, GOD Rocket, GOD Security, GOD Statistics and GOD Coder keep working. Switch to *Full* once you remove the other plugin; Rank Math and Yoast metadata, redirections and primary categories can be imported in one click.
- **WP Rocket, LiteSpeed Cache, W3 Total Cache and other page caches:** GOD Rocket never overwrites another plugin's `advanced-cache.php`, and Speed Doctor lists the active cache plugins. Use one page cache at a time: if you keep another cache plugin, turn GOD Rocket's page cache off.
- **Cloudflare / ArvanCloud:** GOD Security recognises their official edge ranges and reads the real visitor IP only from that provider's header; a CDN edge IP is never auto-banned.
- **WooCommerce:** optional; HPOS compatible. Cart, checkout and account pages are never cached or indexed.

---

## Usage

### Managing with WP-CLI

```bash
# Activate the plugin
wp plugin activate god-seo-pro

# Flush the object cache (GOD Rocket page cache: GOD Rocket → Purge cache)
wp cache flush

# Verify public endpoints
curl -I https://example.com/llms.txt
curl -I https://example.com/sitemap_index.xml
curl -I https://example.com/torob-products.json
```

### Shortcodes & helpers

| Shortcode / attribute | Purpose |
| :--- | :--- |
| `[god_coder id="sn1a2b3c4"]` | Output a GOD Coder snippet (old `[god_seo_snippet]` still works) |
| `[god_seo_breadcrumbs]` | Breadcrumbs based on the primary category |
| `[god_seo_contact_info]` | Local SEO contact block (NAP) |
| `data-god-goal="goal-id"` | Count clicks on any element as a GOD Statistics goal |
| `?god-seo-safe-mode=<nonce>` | Admins only: skip GOD Coder PHP snippets for one request (use the link shown in GOD Coder). Anonymous visitors cannot trigger it. |
| `?god_seo_assets_off=1` | Admins: preview a page without Asset Manager rules |

Constants: `GOD_SEO_DISABLE_PHP_SNIPPETS` (block PHP snippets entirely; also blocked when `DISALLOW_FILE_EDIT` is true), `GOD_SEO_SNIPPETS_SAFE_MODE` (skip PHP snippets on every request: the recovery switch for `wp-config.php` if a snippet breaks the site) and `GOD_SEO_HTTP_INSECURE_LOCAL` (local development only: skip TLS verification for requests to this site's own host).

### Running the tests

Requires Docker. Starts a disposable WordPress + MariaDB stack, lints every PHP file and runs the integration tests in `tests/integration/`:

```bash
bash tests/run-tests.sh            # all tests
bash tests/run-tests.sh rocket     # only files whose name contains "rocket"
KEEP=1 bash tests/run-tests.sh     # keep the stack running (http://localhost:8089)
```

Build the installable ZIP from a commit or tag with `bash bin/build-zip.sh v2.7.10` (output in `dist/`).

#### Latest test results (v2.7.10, 2026-12-13)

| Check | Environment | Result |
| --- | --- | --- |
| PHP syntax lint | PHP 8.3 (Docker CLI) | No syntax errors |
| WordPress integration suite (`tests/integration/*`, 204 tests incl. new `test-99-links-404.php`) | WordPress on PHP 8.3 + MariaDB 10.11 | **204 passed, 0 failed**; `debug.log` clean |
| Live admin UI (`tests/browser/test-admin-ui.js`, v2.7.0 baseline) | Playwright 1.62.0 + Chromium, headless | **7 / 7 scenarios passed** |

The browser run covers: five product workspaces and SEO navigation, focus links / keyboard search / Back button, legacy routes and the Rocket settings form, GEO links and anchors, related-product widgets, Statistics and the tool directory, and every core tool with RTL layout at **375, 768 and 1280 px** without horizontal overflow or JS page errors.

Not covered by automated tests yet: the real Google OAuth2, Cloudflare Turnstile, reCAPTCHA, Cloudflare/Varnish purge and Meta Conversions API calls (they need live credentials); the Turnstile/reCAPTCHA CAPTCHA paths (only the built-in math CAPTCHA is tested); importing from real WPCode / Code Snippets installs.

Run the browser tests yourself (needs Playwright and a disposable administrator):

```bash
GOD_TEST_URL=http://localhost:8089 GOD_TEST_USER=admin GOD_TEST_PASSWORD=... node tests/browser/test-admin-ui.js
```

### Dynamic SEO Variables

Use standard and Persian dynamic tags in titles and meta descriptions:

```text
%title% %sep% خرید با بهترین قیمت در %jyear% %sep% %sitename%
```

---

## Privacy & external services

- **GOD Statistics** sends nothing to third parties and stores no raw IP addresses or user IDs. It does store: daily aggregate counts; a short-lived buffer of raw events (random session ID, path, referrer, campaign, device/browser) until the next 5-minute aggregation; individual Core Web Vitals samples; and the traffic source on WooCommerce orders. Visitor/session detection uses the browser's `localStorage` (also in cookieless mode). One first-party cookie (`god_seo_src`, 30 days, `Secure` on HTTPS) credits orders to their traffic source; *strict cookieless mode* turns the cookie off. Check whether consent rules apply to you: cookieless does not automatically mean consent-exempt.
- **GOD Security** sends nothing to third parties. Emergency recovery tokens and Magic Staff Access Link secrets are stored strictly as SHA-256 hashes (non-autoloaded), security event logs older than 90 days are pruned automatically, and optional IP masking (`mask_logged_ips`) masks client IPs in stored event rows.
- The **404 monitor** stores request URL, referrer, user agent and a salted hash of the IP; rows older than 90 days are pruned.
- AI keys and the Google service-account key are stored in the WordPress database (not autoloaded) and are only shown to administrators, masked.
- External services are **opt-in** and called only from wp-admin when you use them:
  - AvalAI (`api.avalai.ir`) for the optional AI layer.
  - Google Search Console API and PageSpeed Insights API if you add credentials.
  - IndexNow when you submit URLs. IndexNow notifies participating search engines; it does not guarantee indexing (Google does not use IndexNow).
  - GitHub Releases API (`api.github.com`) for self-hosted 1-click updates and SHA-256 package verification (disabled automatically when `GOD_SEO_WPORG_BUILD` is defined for WordPress.org builds).
- Uninstalling with *delete data on uninstall* enabled removes all plugin tables and options.

---

## Contributing & Support

- **Bug reports & feature requests:** Open an issue on [GitHub Issues](https://github.com/hami9/GOD-Plugin/issues).
- **Security disclosures:** Please report security vulnerabilities privately; see [SECURITY.md](SECURITY.md).
- **Pull requests:** Run `bash tests/run-tests.sh` before submitting to verify PHP 7.4–8.4 syntax lint and all WordPress integration tests pass cleanly.

---

## License

Copyright © 2026 [hami](https://hami9.ir/).

GOD SEO, GOD Rocket, GOD Coder, GOD Security and GOD Statistics are free software released under the [GNU General Public License v2.0 or later](LICENSE) (GPL-2.0-or-later), the same license as WordPress. The license covers all PHP, JavaScript, CSS and image files in this repository. No third-party libraries are bundled.
