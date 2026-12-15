=== GOD Package ===
Contributors: hami9
Tags: seo, cache, security, analytics, woocommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.7.14
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

All-in-one WordPress suite combining SEO, Schema, Disk Page Cache, Firewall & 2FA Security, Privacy-First Analytics, and Code Snippets.

== Description ==

**GOD Package** brings five integrated WordPress products into a single lightweight, RTL-first, WooCommerce HPOS-ready suite:

* **GOD SEO** — Titles & Meta with live SERP preview, JSON-LD Schema templates, paginated XML / News / Video sitemaps, 301/302/410 Redirections, 404 Monitor, Link Genius internal link auditor, Taxonomy SEO (primary categories & brands), `/llms.txt` export, optional AvalAI content copilot, and Growth Hub diagnostics.
* **GOD Rocket** — Full-page disk HTML cache with mobile & WooCommerce exclusions, CSS/JS minification & combination, Remove Unused CSS (RUCSS), Critical Path CSS (CPCSS), Delay/Defer JS, Image/Iframe/Background LazyLoad, LCP `fetchpriority="high"`, local Google Fonts, Speculation Rules API, Asset Manager, and Speed Doctor.
* **GOD Security** — Web Application Firewall (WAF) with 6G rules & real-world secret/probe protection, progressive auto-ban escalation, IPv4/IPv6 CIDR allow/blocklists, 24h Top Threat IPs radar, RFC 6238 TOTP Two-Factor Authentication (2FA), anti-brute-force lockout & CAPTCHA (Math / Turnstile / reCAPTCHA), HTTP security headers (CSP/HSTS/COOP/CORP), dedicated scoped Staff Portals, SHA-256 plugin file integrity monitoring, uploads `.htaccess` PHP execution guard, heuristic malware/webshell scanner, REST/AJAX route auditor, and admin activity audit logs.
* **GOD Statistics** — Privacy-first, cookieless-capable first-party analytics with buffered file collection (zero full WP boot per beacon), real-user Core Web Vitals (LCP, INP, CLS, TTFB, FCP), AI search referral tracking, custom goals, WooCommerce organic revenue attribution, and CSV export.
* **GOD Coder** — Managed HTML/CSS/JS/Text/Universal snippet manager with conditional display rules, WooCommerce insertion locations, revisions, Test Mode, and automatic error recovery.

Built with native RTL Persian & English support, WooCommerce HPOS compatibility, and zero bundled third-party bloat.

= External Services =

All external integrations are **opt-in** and only send requests when explicitly configured or triggered by an administrator:

* **AvalAI API** (`https://api.avalai.ir`) — Optional AI assistant for title/meta suggestions, content briefs, and AI visibility probes. Sends only the prompt/content snippet you submit. [Terms](https://avalai.ir/terms) | [Privacy](https://avalai.ir/privacy)
* **Google Search Console, GA4 & PageSpeed Insights APIs** (`https://www.googleapis.com`) — Optional OAuth2 / Service-Account sync for search analytics and mobile speed audits. [Terms](https://policies.google.com/terms) | [Privacy](https://policies.google.com/privacy)
* **IndexNow** (`https://api.indexnow.org`) — Optional URL submission to participating search engines when you publish or manually submit URLs. [Terms](https://www.indexnow.org/terms)
* **Cloudflare Turnstile / Google reCAPTCHA** (`https://challenges.cloudflare.com`, `https://www.google.com/recaptcha`) — Optional anti-bot CAPTCHA verification on login, registration, comment, and checkout forms when enabled with your own site/secret keys.
* **Cloudflare API** (`https://api.cloudflare.com`) — Optional cache purge when you configure your Cloudflare Zone ID and API token in GOD Rocket.
* **GitHub Releases API** (`https://api.github.com`) — Used only in self-hosted GitHub distributions for 1-click updates with SHA-256 verification; disabled automatically in WordPress.org builds (`GOD_SEO_WPORG_BUILD`).

== Installation ==

1. Upload the plugin ZIP via **Plugins > Add New > Upload Plugin** or extract it into `/wp-content/plugins/god-seo-pro/`.
2. Activate **GOD Plugins** through the **Plugins** screen in WordPress.
3. Open **GOD Plugins** from the WordPress admin menu to configure GOD SEO, GOD Rocket, GOD Security, GOD Statistics, and GOD Coder.
4. For self-hosted GitHub installs, visit **GOD Plugins > Updates (GitHub)** for 1-click updates with SHA-256 verification.

== Frequently Asked Questions ==

= Does GOD Plugins work without an AI API key? =
Yes. Every SEO, caching, security, and analytics module works 100% locally without any AI key. AvalAI is strictly optional.

= Is it compatible with WooCommerce HPOS? =
Yes. GOD Plugins declares full WooCommerce High-Performance Order Storage (`custom_order_tables`) compatibility and reads/writes orders strictly via `WC_Order` APIs.

= Will GOD Security lock me out of wp-admin? =
It is designed not to. Your current IP cannot be blocked by a manual rule, you can whitelist your office IP in one click, a CDN edge IP is never auto-banned, and defining `GOD_SECURITY_SAFE_MODE` as `true` in `wp-config.php` immediately pauses all firewall restrictions. An emergency recovery URL (`?god_sec_recovery=...`) can also be generated in the settings; keep it somewhere safe.

= Does GOD Statistics store visitor IP addresses? =
No. Raw visitor IP addresses are never stored by GOD Statistics, and a strict cookieless mode is included.

== Screenshots ==

1. GOD SEO workspace — titles, schema, sitemaps, and Growth Hub strategy checklist.
2. GOD Rocket workspace — disk page cache, Core Web Vitals optimization, and Speed Doctor.
3. GOD Security workspace — WAF, 24h Top Threat IPs radar, 2FA TOTP, and integrity checks.
4. GOD Statistics workspace — privacy-first traffic, AI search referrals, and WooCommerce revenue.
5. GOD Coder workspace — managed code snippets with conditional rules and safe recovery.

== Changelog ==

= 2.7.14 =
* Fixed: the Index coverage report said a Persian page had a canonical to another address when it pointed to itself.
* Fixed: the shop page ignored the noindex, nofollow and canonical set on the Shop page.

= 2.7.13 =
* Fixed: categories with Persian names returned 404 when the category base was removed (WordPress and WooCommerce).
* Fixed: SEO titles and descriptions changed hamza letters and Persian digits.
* Fixed: HTML codes such as &#038; in JSON-LD names and headlines.
* Fixed: unticking the redirect of a post left it active, and ticking it on a draft redirected the homepage.
* Fixed: encoded Persian letters were removed from canonical and redirect addresses on save.
* Fixed: sitemaps listed redirected posts, dropped Persian posts canonical to themselves, and answered for disabled types and missing pages.
* Fixed: the Google sync reported success when Google answered with an error, and erased the saved Analytics numbers.
* Fixed: the shop page ignored its SEO title and description.

= 2.7.12 =
* Fixed: scans for secret files, server tools and other CMSs no longer fill the real 404 list. Existing rows are sorted correctly right after the update.
* Fixed: a new release could stay invisible for up to six hours after WordPress checked for updates. "Check again" now asks GitHub at once.

= 2.7.11 =
* Fixed: the 404 monitor listed most scanner probes as real errors, because scanners send the requested address as its own referring page. Existing rows are sorted correctly right after the update.

= 2.7.10 =
* Fixed: the link audit never finished and still said "Complete". It now checks every link, keeps earlier results and "safe" marks, and shows the true progress.
* Fixed: timeouts were reported as 404 and some blocked pages as healthy. Links that do not answer have their own "no answer" list.
* Fixed: source map requests filled the 404 log. Old rows are removed during the update.
* New: the 404 monitor has paging, sorting, the referring page, and a separate list for scanner probes.
* Fixed: checking many dead links could make the 404 flood limiter ban the server's own IP.

= 2.7.9 =
* Fixed: updating GOD Package from the Plugins page could show "Update failed: Download failed" although the update worked. A failed translation download in the same request is no longer reported as a failed plugin update.

= 2.7.8 =
* Fixed: the update button on the GOD Plugins GitHub update page showed "the link you followed has expired". Updating from the Plugins page was not affected.

= 2.7.7 =
* New "Settings & Help" page (GOD Plugins menu): links to every settings screen, a six-step quick start, a short FAQ and support links.
* Simpler admin wording: "one-click" and "PRO" labels, hype phrases and duplicated English text removed; the SEO box button is now "تکمیل خودکار سئو".
* GOD Rocket: per-post options (HTML minify, Async CSS, Defer JS, Delay JS) now follow the global settings unless set to on or off for that post. Old per-post copies of the global settings are converted automatically.

= 2.7.6 =
* GOD Security: automatic Cloudflare / ArvanCloud detection. The real visitor IP is read only from the provider's own header on its official edge ranges, and a CDN edge IP is never auto-banned or locked (new setting, on by default).
* GOD Security: panic lockdown no longer blocks bank payment callbacks (WooCommerce `wc-api`) or shop managers.
* GOD Security: restoring `.htaccess` (root and uploads) now removes only the GOD block instead of writing back an old snapshot, so rules added later are kept.
* GOD Coder: the Meta purchase pixel fires only for paid orders and shares one event ID with the Conversions API (no double counting); a failed CAPI send is retried.
* GOD Coder: restoring a snippet revision keeps its conditions, priority and test mode; restored PHP snippets stay off until re-enabled.
* GOD SEO: the canonical of page 2+ of shop and archive pages drops sort and filter parameters.
* Docs: Persian README (README.fa.md), plugin compatibility notes and a security policy.

= 2.7.5 =
* Fixed: the Speed report (GOD Rocket) failed with HTTP 500 on hosts that disable curl_multi_* functions; asset checks now fall back to one-by-one requests.
* Fixed: saving the AI Bots card lowercased bot names (GPTBot → gptbot), so "Disallow" was never applied to robots.txt. Existing choices are repaired automatically on update.
* Fixed (GOD Security): trap usernames (user, test, administrator, root) no longer ban an IP when typed on the WooCommerce my-account login; the trap now only applies to wp-login.php and XML-RPC, so a shared office IP is not blocked by a typo.
* Fixed (GOD Security): the 2FA code field is now shown on the WooCommerce login form, so 2FA users can log in there.
* Fixed (GOD Rocket): changing Rocket settings now purges cached pages, and WooCommerce price/stock changes made via REST, CSV import, bulk edit or scheduled sales purge the product cache.
* Fixed (SEO): WooCommerce cart, checkout and my-account pages are noindex and left out of the sitemap when GOD SEO owns the robots tag; sitemap pages use a stable order so no product is duplicated or missed.

= 2.7.4 =
* Fixed: changing a product or post permalink with WordPress's own "Edit" button no longer reverts to the old slug on save. The GOD snippet editor's slug field now only applies when you edit it, so the stray "new URL → old URL" redirect is no longer created. Renaming to that slug again removes any such stale redirect automatically.

= 2.7.3 =
* Added an exact **Blocked IPs** table in GOD Security → Firewall & IPs: every blocked IP/range with its cause (brute-force, WAF, 404 flood, comment spam, manual), full reason, block time, time remaining and rejected-request count.
* Added one-tap **Unblock** and **Unblock + Whitelist** actions, a separate whitelist table, "Add my current IP to whitelist", and an **IP status lookup** that explains exactly why an IP is blocked.
* Added a mobile-friendly detail sheet (bottom sheet on phones) with full IP details and the unblock / whitelist buttons.
* Fixed: removing a block rule now also clears the login lockout, failed-attempt counter, strike escalation, WAF score and 404/spam counters, so a mistakenly blocked staff member can log in again immediately.

= 2.7.2.5 =
* Added built-in GitHub Releases Auto-Updater integrated with WordPress native `Plugins -> Update Now`, `plugins_api` changelog modal, automatic folder-name normalization, and SHA-256 checksum verification (`god-seo.zip.sha256`).
* Added dedicated **Updates (GitHub)** admin screen (`GOD Plugins -> بروزرسانی خودکار (GitHub)`) with 1-click update button, release history table, channel selector (`stable`/`prerelease`), optional GitHub token support, and automatic GOD Security SHA-256 baseline refresh after verified updates.
* Prepared public plugin package (`readme.txt`, `Update URI`, `GOD_SEO_WPORG_BUILD` guard, clean `.gitattributes` archive exclusions).

= 2.7.2 =
* Hardened GOD Security WAF against real-world secret/config probes (`/.aws/*`, `*.env`, Firebase/Docker/Laravel/Spring leaks), Nginx-safe direct PHP execution blocking under `wp-content/uploads/`, double-encoded traversal, Log4Shell JNDI, and expanded SQLi/scanner signatures.
* Added 60-second `ip_blocked` log-flood throttling, progressive strike escalation for WAF and 404 floods, 24h Top Threat IPs radar table, requested URI column in Security Overview, `user_agent` in CSV exports, new-IP admin login anomaly detection, deeper activity audit hooks, 4 new webshell signatures + root PHP scanning, and daily integrity watchdog cron.
* Fixed `?author=N` hook conflict, removed `DELETE` from 6G `.htaccess` method block, and added `0644` chmod recovery for `.htaccess` writes.

= 2.7.1 =
* Added automatic `admin-ajax.php` fallback for Growth Hub & Security actions behind restrictive host WAFs, inline status banner, uploads `.htaccess` chmod recovery, and wired remaining check action buttons.

= 2.7.0 =
* Major flagship parity upgrade across GOD Rocket, GOD Security, GOD SEO, and GOD Coder.

== Upgrade Notice ==

= 2.7.14 =
The shop page follows its own robots and canonical settings, and Index coverage stops false canonical warnings.

= 2.7.13 =
Persian category addresses work without the category base, and SEO titles keep their spelling.

= 2.7.12 =
The real 404 list is free of file scans, and new releases show up sooner.

= 2.7.11 =
The 404 monitor now recognises scanners that fake their referring page.

= 2.7.10 =
The link audit now finishes and shows real results, and the 404 log is free of noise. Run the link audit once after updating.

= 2.7.9 =
No more false "update failed" message after updating from the Plugins page.

= 2.7.8 =
Fixes the update button on the GitHub update page. Install this one update from the Plugins page.

= 2.7.7 =
New Settings & Help page, simpler admin labels, and per-post GOD Rocket options that follow the global settings.

= 2.7.6 =
Cloudflare/ArvanCloud real-IP detection, bank callbacks allowed during lockdown, accurate Meta purchase events, safer .htaccess and snippet restores, clean paged canonicals.

= 2.7.5 =
Fixes the Speed report on restricted hosts, AI-bot Disallow rules, staff IP bans from the WooCommerce login, 2FA on the WooCommerce login and stale Rocket cache after price/settings changes.

= 2.7.4 =
Fixes permalink edits being reverted to the old slug (and a wrong redirect being added) when the slug is changed with WordPress's own Edit button.

= 2.7.3 =
Shows exactly which IPs are blocked and lets you unblock or whitelist them in one tap (desktop and mobile); unblocking now also lifts the login lockout.

= 2.7.2.5 =
Adds built-in 1-click GitHub Releases auto-updating with SHA-256 verification and prepares the public plugin directory readme.
