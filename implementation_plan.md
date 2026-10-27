# GOD SEO — Implementation Plan

## 1. Plugin Architecture & Directory Structure

The plugin resides at root (`god-seo.php`) and follows a modular, zero-dependency, PSR-inspired WordPress architecture:

```
god-seo/
├── god-seo.php                          # Main WordPress plugin bootstrap, constants, hooks
├── uninstall.php                        # Optional clean uninstall handler
├── README.md                            # GitHub House Style documentation
├── PRD.md                               # Product Requirements Document
├── implementation_plan.md               # Architectural plan
├── progress.txt                         # Step-by-step build & verification log
├── assets/
│   ├── css/
│   │   └── admin.css                    # Modern RTL-first glassmorphic UI, <dialog:modal>, @container responsive tables, :user-invalid validation
│   └── js/
│       └── admin.js                     # Admin SPA tabs, native <dialog> showModal/closedby fallback, live Persian SEO analyzer, AvalAI client UI
└── includes/
    ├── class-installer.php              # DB table creation, default options, capabilities, rewrite rules
    ├── class-helper.php                 # Persian NLP normalizer (ZWNJ/Arabic chars), variable replacer (%title%, %sitename%, etc.), sanitization
    ├── class-avalai-client.php          # Native AvalAI API client (v1/chat/completions, v1/models, user/v1/credit)
    ├── class-rest-api.php               # WP REST API endpoints (/wp-json/god-seo/v1/*) for all modules & AJAX actions
    ├── class-frontend.php               # Frontend <head> SEO tags, OpenGraph, Twitter/Telegram cards, Canonical, Robots, Breadcrumbs
    ├── class-metabox.php                # Post/Page/Product Editor SEO + GEO + Content AI + Schema + Social Preview Metabox
    ├── class-admin.php                  # Admin menu pages, Dashboard, Setup Wizard, Settings, Analytics, Tools
    └── modules/
        ├── class-module-manager.php     # Registry and loader for all 22 toggleable modules
        ├── class-ai-visibility.php      # Brand AI Visibility score, ChatGPT/Gemini/Claude/Perplexity citation & sentiment tracker, AI Bot controller
        ├── class-content-ai.php         # 40+ SEO AI tools, Keyword/PAA research, 1-click SEO fixer, Bulk Meta/Alt generator, GOD Bot assistant
        ├── class-llms-txt.php           # Virtual /llms.txt and /llms-full.txt generator + GEO entity citation headers
        ├── class-link-genius.php        # Link Counter, Auto-Link Keyword Variations, Orphan Pages detector, Bulk Link Updater
        ├── class-schema.php             # 20+ Schema.org JSON-LD types, custom builder, FAQ/HowTo/Speakable/Article/LocalBusiness
        ├── class-woocommerce.php        # WooCommerce Product Schema (IRR/IRT Toman fix, GTIN/MPN/Brand), Torob & Emalls meta/JSON feed, URL cleaner
        ├── class-sitemap.php            # XML Sitemap Index, Post/Page/Product/Taxonomy, News Sitemap, Video Sitemap (YouTube + Aparat), XSL
        ├── class-redirections.php       # 301/302/307/410/451 Redirects, Regex, Auto-slug redirect, Hit counter, CSV import/export
        ├── class-monitor-404.php        # 404 logger, bot filter, hit counter, 1-click convert to 301 redirect
        ├── class-instant-indexing.php   # IndexNow API auto-submit on publish/update, virtual key file, batch submitter
        ├── class-image-seo.php          # Dynamic frontend alt/title injection, filename humanizer, AI bulk alt generator
        ├── class-local-seo.php          # Iranian LocalBusiness Schema, Saturday-Thursday hours, Neshan/Balad/Google geo, shortcodes
        ├── class-seo-analysis.php       # 30+ Site-wide SEO & GEO audit engine + Persian On-Page content scorer
        ├── class-analytics.php          # Search Console & GA4 integration + Keyword Rank & Post Performance Tracker
        ├── class-role-manager.php       # WordPress Role Capability manager
        └── class-integrations.php       # WP Rocket sync, ACF field scanner, AMP, bbPress, BuddyPress, Web Stories, Podcast RSS, Yoast/RankMath Importer
```

## 2. Execution Steps
1. **Step 1 — Core Bootstrap, Installer & Persian NLP Helper**:
   - Create `god-seo.php`, `includes/class-installer.php`, `includes/class-helper.php`, `includes/class-avalai-client.php`.
   - Verify syntax with PHP lint (`php -l`) or automated AST/syntax checker.
2. **Step 2 — AI, GEO & Link Modules**:
   - Create `class-module-manager.php`, `class-ai-visibility.php`, `class-content-ai.php`, `class-llms-txt.php`, `class-link-genius.php`.
3. **Step 3 — Schema, WooCommerce (Torob/Emalls + IRR/IRT), Sitemap & Local SEO**:
   - Create `class-schema.php`, `class-woocommerce.php`, `class-sitemap.php`, `class-local-seo.php`.
4. **Step 4 — Technical SEO Modules & Integrations**:
   - Create `class-redirections.php`, `class-monitor-404.php`, `class-instant-indexing.php`, `class-image-seo.php`, `class-seo-analysis.php`, `class-analytics.php`, `class-role-manager.php`, `class-integrations.php` (WP Rocket, ACF, AMP, bbPress, BuddyPress, Web Stories, Podcast, Rank Math/Yoast Importer).
5. **Step 5 — Frontend Head Engine, Post/Product Metabox, REST API & Admin Dashboard UI**:
   - Create `class-frontend.php`, `class-metabox.php`, `class-rest-api.php`, `class-admin.php`, `assets/css/admin.css`, `assets/js/admin.js`.
6. **Step 6 — Automated Verification & Packaging**:
   - Run full PHP syntax & WordPress mock integration test suite across all files and modules.
   - Package `god-seo.zip` ready for direct WordPress upload (`Plugins > Add New > Upload Plugin`).
