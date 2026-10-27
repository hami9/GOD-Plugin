# god-seo

WordPress and WooCommerce SEO, GEO, and AI visibility plugin with AvalAI integration and WP Rocket cache sync.

## Install

Upload `god-seo.zip` in **WordPress Admin > Plugins > Add New > Upload Plugin**, or clone directly into `wp-content/plugins/god-seo`:

```bash
cd wp-content/plugins
git clone https://github.com/example/god-seo.git
wp plugin activate god-seo
```

## Usage

Configure your AvalAI API key in **GOD SEO > Content AI (AvalAI)** or via WP-CLI:

```bash
# Set AvalAI API key and default model
wp option patch update god_seo_ai api_key "aa-your-avalai-key"
wp option patch update god_seo_ai default_model "gpt-4o-mini"
```

Use the built-in shortcodes in pages or templates:

```text
[god_seo_breadcrumbs]
[god_seo_contact_info]
```

Public endpoints generated automatically:
- `/sitemap_index.xml`, `/post-sitemap.xml`, `/product-sitemap.xml`, `/news-sitemap.xml`, `/video-sitemap.xml`
- `/llms.txt` and `/llms-full.txt`
- `/torob-products.json`

## License

GPL-2.0-or-later
