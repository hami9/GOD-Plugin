# GOD-SEO-GEO-SPEED-plugin

Open-source WordPress SEO, GEO (Generative Engine Optimization), AvalAI Content AI, AI Visibility, and GOD Rocket Speed & Cache Suite built for the Iranian ecosystem and WooCommerce by [hami](https://hami9.ir/).

## Install

1. Upload `god-seo.zip` in **WordPress Admin > Plugins > Add New > Upload Plugin**, or copy the plugin folder to `wp-content/plugins/god-seo-pro`.
2. Activate **GOD SEO & GOD Rocket**.
3. Open **GOD SEO > هوش مصنوعی و GEO** and enter your AvalAI API key (`aa-...` from `https://avalai.ir`).
4. Open **GOD Rocket** to configure Full-Page Disk Cache, Delay JS Execution, LCP `fetchpriority="high"`, and Speculation Rules API.

## Usage

Configure global SEO, AI Visibility, LLMs.txt, Speed Engine, and WooCommerce settings via WP-CLI or the Admin Dashboard:

```bash
# Activate the plugin via WP-CLI
wp plugin activate god-seo-pro

# Verify public GEO, Sitemap, and Torob endpoints
curl -I https://example.com/llms.txt
curl -I https://example.com/llms-full.txt
curl -I https://example.com/sitemap_index.xml
curl -I https://example.com/torob-products.json
```

Use Shamsi and WooCommerce dynamic variables in SEO title and meta templates:

```text
%title% %sep% خرید با بهترین قیمت در %jyear% %sep% %sitename%
```

## License

GPLv2 or later — Created by [hami](https://hami9.ir/)
