# GOD SEO — Product Requirements Document

All-in-one WordPress and WooCommerce SEO, GEO (Generative Engine Optimization), and AI Visibility plugin tailored for Iranian websites with native AvalAI (`avalai.ir`) integration and WP Rocket synchronization.

## 1. Core Objectives
- Deliver every feature of Rank Math Free + PRO + AI in a single self-contained, zero-lockout WordPress plugin (`god-seo`).
- Power all AI capabilities (Content AI, AI Visibility Tracking, AI Link Genius, GOD Bot, Bulk Meta/Alt Generation) natively via **AvalAI API** (`https://api.avalai.ir/v1` and `https://api.avalai.ir/user/v1/credit`) with configurable base URL and model selection (`gpt-4o`, `gpt-4o-mini`, `gemini-2.5-flash`, `gemini-2.5-pro`, `claude-3-5-sonnet`, `deepseek-chat`).
- Optimize specifically for the Iranian ecosystem:
  - Persian NLP normalization (half-space / ZWNJ `نیم‌فاصله` handling, Arabic `ي`/`ك` to Persian `ی`/`ک` normalization, Persian stop-words, Persian readability analysis).
  - WooCommerce currency normalization (`IRT` Toman to standard ISO `IRR` Rial in JSON-LD Schema so Google Merchant Center validates cleanly) plus **Torob** and **Emalls** meta tag and feed compatibility.
  - Local SEO defaults for Iran (Saturday–Thursday workweek, Neshan/Balad/Google Maps coordinates, Aparat video detection in Video Sitemap & Video Schema).
- First-class **GEO (Generative Engine Optimization)**:
  - Dynamic `/llms.txt` and `/llms-full.txt` generation.
  - AI Crawler / Bot control (`GPTBot`, `OAI-SearchBot`, `ChatGPT-User`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `Applebot-Extended`).
  - AI Visibility Score, Brand Mention & Citation Tracker, Sentiment Analysis, and Competitor Share of Voice.
- First-class **WP Rocket Integration**:
  - Automatic exclusion of XML Sitemaps, `llms.txt`, and `llms-full.txt` from page caching (`rocket_cache_reject_uri`).
  - Automatic cache invalidation (`rocket_clean_post`, `rocket_clean_domain`) and sitemap preloading (`run_rocket_sitemap_preload`) on SEO metadata or redirection updates.

## 2. Module Matrix (22 Integrated Modules)
1. `setup-wizard`: 5-step onboarding wizard + 1-click importer from Rank Math and Yoast SEO.
2. `ai-visibility`: Brand mention tracking, citation audit, sentiment scoring, competitor comparison, AI bot manager.
3. `content-ai`: 40+ Persian/English SEO prompt tools, keyword/question research, 1-click SEO issue fixer, GOD Bot chat, bulk meta & alt text generator via AvalAI.
4. `llms-txt`: Dynamic `/llms.txt` and `/llms-full.txt` markdown generator for LLM context ingestion.
5. `link-genius`: Link Counter (internal/external/incoming), Auto-Link Keyword Variations, Orphan Page finder, Bulk Link Updater.
6. `schema`: 20+ JSON-LD Schema types, custom schema builder, FAQ/HowTo/Speakable/Product/LocalBusiness generators.
7. `woocommerce`: Product Schema (GTIN, MPN, Brand, IRR/IRT fix), Torob/Emalls tags, remove product/category base, auto-noindex hidden products.
8. `sitemap`: XML Sitemap Index, Post/Page/Product/Taxonomy sitemaps, Google News Sitemap, Video Sitemap (YouTube + Aparat), RTL XSL stylesheet.
9. `redirections`: 301/302/307/410/451 redirects, regex support, auto-redirect on slug change, hit counter, CSV import/export.
10. `monitor-404`: 404 error logger with hit count, referer, user-agent, and 1-click convert to 301 redirect.
11. `instant-indexing`: IndexNow API auto-ping on publish/update, virtual key file verification, manual batch URL submitter.
12. `image-seo`: Dynamic frontend `alt` and `title` injection, filename humanizer, AI Vision/Title alt generator.
13. `local-seo`: LocalBusiness & Organization Knowledge Graph, Iranian opening hours, Geo coordinates, `[god_seo_breadcrumbs]` & `[god_seo_contact_info]` shortcodes.
14. `seo-analysis`: 30+ Site-wide SEO & GEO audit checks + real-time Persian On-Page SEO Metabox (unlimited focus keywords).
15. `analytics`: Google Search Console / GA4 gtag integration + internal Keyword Rank & Post SEO Performance tracker.
16. `role-manager`: WordPress role capability matrix for granular access control.
17. `wp-rocket`: Deep cache & preload synchronization with WP Rocket.
18. `acf`: Advanced Custom Fields content parser for SEO analysis.
19. `amp`: Automatic SEO meta and JSON-LD injection on AMP endpoints.
20. `bbpress`: Forum, topic, and reply meta + Q&A Schema markup.
21. `buddypress`: Member profile and group activity SEO metadata.
22. `web-stories` & `podcast`: Google Web Stories metadata + Apple/Google Podcast RSS feed schema.

## 3. Database Schema
- `{$wpdb->prefix}god_seo_404_logs`
- `{$wpdb->prefix}god_seo_redirections`
- `{$wpdb->prefix}god_seo_links`
- `{$wpdb->prefix}god_seo_auto_links`
- `{$wpdb->prefix}god_seo_ai_visibility`
- `{$wpdb->prefix}god_seo_analytics`
