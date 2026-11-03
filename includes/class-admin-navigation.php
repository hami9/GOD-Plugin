<?php
/** Shared, capability-aware navigation for both admin renderers. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Admin_Navigation {
	/** Shared identity registry, also used by client-side navigation. */
	public static function brands() {
		$brands = array(
			'plugins'    => array( 'label' => 'GOD Plugins', 'description' => 'ابزارهای یکپارچه برای مدیریت و رشد سایت', 'width' => 1672, 'height' => 941 ),
			'seo'        => array( 'label' => 'GOD SEO', 'description' => 'سئو، محتوا و رشد در جستجو', 'width' => 835, 'height' => 177 ),
			'rocket'     => array( 'label' => 'GOD Rocket', 'description' => 'سرعت، کش و تجربه بهتر بازدیدکننده', 'width' => 1046, 'height' => 174 ),
			'coder'      => array( 'label' => 'GOD Coder', 'description' => 'مدیریت قطعه کدها و سفارشی‌سازی سایت', 'width' => 972, 'height' => 174 ),
			'statistics' => array( 'label' => 'GOD Statistics', 'description' => 'آمار بازدید، رفتار کاربران و عملکرد سایت', 'width' => 1115, 'height' => 174 ),
			'security'   => array( 'label' => 'GOD Security', 'description' => 'در حال آماده‌سازی', 'width' => 1774, 'height' => 887 ),
			'sync'       => array( 'label' => 'GOD Sync', 'description' => 'در حال آماده‌سازی', 'width' => 1774, 'height' => 887 ),
		);
		foreach ( $brands as $key => &$brand ) {
			$brand['logo'] = in_array( $key, array( 'security', 'sync' ), true ) ? GOD_SEO_URL . 'assets/images/brand/god-products-source.png' : God_Seo_Helper::brand( $key, 'logo' );
		}
		unset( $brand );
		return $brands;
	}

	public static function brand_for( $view, $focus = '' ) {
		if ( in_array( $view, array( 'modules', 'wizard', 'growth:settings' ), true ) ) {
			return 'plugins';
		}
		if ( in_array( $view, array( 'speed', 'growth:speed', 'growth:assets' ), true ) ) {
			return 'rocket';
		}
		if ( 'growth:snippets' === $view ) {
			return 'coder';
		}
		if ( 'growth:statistics' === $view ) {
			return 'statistics';
		}
		if ( 'seo-audit' === $view && in_array( $focus, array( 'god-seo-card-status-tools', 'god-seo-card-role-manager', 'god-seo-card-system' ), true ) ) {
			return 'plugins';
		}
		return 'seo';
	}

	public static function sections() {
		return array(
			'overview' => array( 'پیشخوان', 'god-seo', 'modules', 'edit_posts' ),
			'seo'      => array( 'سئو و لینک‌ها', 'god-seo-titles', 'titles', 'manage_options' ),
			'growth'   => array( 'رشد و آمار', 'god-seo-growth', 'growth:strategy', 'manage_options' ),
			'ai'       => array( 'محتوا و AI', 'god-seo-ai', 'ai-visibility', 'edit_posts' ),
			'speed'    => array( 'سرعت و کش', 'god-seo-speed', 'speed', 'manage_options' ),
			'tools'    => array( 'ابزار و تنظیمات', 'god-seo-tools', 'seo-audit', 'manage_options' ),
		);
	}

	public static function growth_section( $tab ) {
		if ( in_array( $tab, array( 'speed', 'assets' ), true ) ) {
			return 'speed';
		}
		if ( in_array( $tab, array( 'snippets', 'settings' ), true ) ) {
			return 'tools';
		}
		if ( in_array( $tab, array( 'ai-strategy', 'geo', 'ai-usage' ), true ) ) {
			return 'ai';
		}
		return 'growth';
	}

	public static function section_for( $view ) {
		if ( 0 === strpos( $view, 'growth:' ) ) {
			return self::growth_section( substr( $view, 7 ) );
		}
		$map = array( 'modules' => 'overview', 'titles' => 'seo', 'links-redirects' => 'seo', 'seo-audit' => 'tools', 'ai-visibility' => 'ai', 'content-ai' => 'ai', 'llms-txt' => 'ai', 'speed' => 'speed', 'wizard' => 'tools' );
		return isset( $map[ $view ] ) ? $map[ $view ] : 'overview';
	}

	/** Every entry is a real link; no REST request is needed to find a tool. */
	public static function tools() {
		$rows = array(
			array( 'overview', 'modules', '', 'پیشخوان و ماژول‌ها', 'dashboard modules' ),
			array( 'seo', 'titles', 'god-seo-card-titles-meta', 'عنوان‌ها و متا', 'title meta' ),
			array( 'seo', 'titles', 'god-seo-card-general-wc', 'تنظیمات عمومی و فروشگاه', 'woocommerce general' ),
			array( 'seo', 'titles', 'god-seo-card-sitemap-settings', 'نقشه سایت', 'sitemap xml' ),
			array( 'seo', 'titles', 'god-seo-card-schema-templates', 'الگوهای اسکیما', 'schema templates' ),
			array( 'seo', 'titles', 'god-seo-card-instant-indexing', 'نمایه‌سازی فوری', 'indexnow indexing' ),
			array( 'seo', 'titles', 'god-seo-card-local-seo', 'تنظیمات سئو محلی', 'local nap گراف دانش آدرس تلفن' ),
			array( 'seo', 'links-redirects', 'god-seo-lg-card-main', 'نابغه لینک', 'link genius لینک سازی' ),
			array( 'seo', 'links-redirects', 'god-seo-card-redirections', 'تغییر مسیرها', 'redirect ریدایرکت 301' ),
			array( 'seo', 'links-redirects', 'god-seo-card-404-monitor', 'مانیتور ۴۰۴', '404 errors خطا' ),
			array( 'ai', 'ai-visibility', 'god-seo-card-ai-visibility', 'دیده شدن در هوش مصنوعی', 'ai visibility avalai' ),
			array( 'ai', 'ai-visibility', 'god-seo-card-ai-bots', 'مدیریت ربات‌های هوش مصنوعی', 'ai bots خزنده robots policy' ),
			array( 'ai', 'content-ai', 'god-seo-card-ai-settings', 'اتصال و تنظیمات AvalAI', 'content api key کلید' ),
			array( 'ai', 'content-ai', 'god-seo-card-ai-chat', 'دستیار محتوا', 'chat bot چت تولید محتوا' ),
			array( 'ai', 'content-ai', 'god-seo-card-ai-keywords', 'آزمایشگاه کلمات و محتوا', 'keywords paa faq سوال تحقیق' ),
			array( 'ai', 'llms-txt', 'god-seo-card-llms-settings', 'فایل LLMs.txt و GEO', 'llms geo aeo' ),
			array( 'ai', 'llms-txt', 'god-seo-card-llms-preview', 'پیش‌نمایش LLMs.txt', 'llms preview خروجی' ),
			array( 'speed', 'speed', 'god-seo-card-speed-cache', 'تنظیمات سرعت و کش', 'rocket cache کش بهینه سازی css js' ),
			array( 'speed', 'speed', 'god-seo-card-speed-media', 'رسانه، فونت و پیش‌بارگذاری', 'lazyload vitals lcp cls inp fonts تصاویر' ),
			array( 'speed', 'speed', 'god-seo-card-speed-cdn', 'CDN و استثناهای کش', 'cloudflare arvan کلودفلر ابرآروان' ),
			array( 'speed', 'speed', 'god-seo-card-speed-comparison', 'راهنمای قابلیت‌های سرعت', 'comparison wp rocket مقایسه' ),
			array( 'tools', 'seo-audit', 'god-seo-card-site-audit', 'تحلیلگر سئو', 'audit آنالیز' ),
			array( 'tools', 'seo-audit', 'god-seo-card-analytics', 'ردیاب رتبه کلمات', 'analytics rank keyword' ),
			array( 'tools', 'seo-audit', 'god-seo-card-role-manager', 'مدیریت دسترسی', 'roles permissions' ),
			array( 'tools', 'seo-audit', 'god-seo-card-status-tools', 'وضعیت سیستم و درون‌ریزی', 'import export backup خروجی' ),
			array( 'tools', 'seo-audit', 'god-seo-card-robots', 'ویرایش robots.txt', 'robots ربات خزنده' ),
			array( 'tools', 'seo-audit', 'god-seo-card-system', 'گزارش فنی سیستم', 'php server memory سرور حافظه' ),
			array( 'tools', 'wizard', '', 'راه‌اندازی', 'setup wizard جادوگر' ),
		);
		$tools = array();
		foreach ( $rows as $row ) {
			$cap = in_array( $row[1], array( 'ai-visibility', 'content-ai' ), true ) && ! in_array( $row[2], array( 'god-seo-card-ai-bots', 'god-seo-card-ai-settings' ), true ) ? 'edit_posts' : 'manage_options';
			if ( ! current_user_can( $cap ) ) {
				continue;
			}
			$tools[] = array( 'section' => $row[0], 'view' => $row[1], 'focus' => $row[2], 'label' => $row[3], 'keywords' => $row[4], 'url' => add_query_arg( array_filter( array( 'page' => 'god-seo', 'tab' => $row[1], 'focus' => $row[2] ) ), admin_url( 'admin.php' ) ) );
		}
		if ( current_user_can( 'manage_options' ) && class_exists( 'God_Seo_Growth_Admin' ) ) {
			foreach ( God_Seo_Growth_Admin::nav() as $group => $items ) {
				foreach ( $items as $tab => $label ) {
					$tools[] = array( 'section' => self::growth_section( $tab ), 'view' => 'growth:' . $tab, 'focus' => '', 'label' => $label, 'keywords' => $group . ' ' . $tab, 'url' => add_query_arg( array( 'page' => 'god-seo-growth', 'tab' => $tab ), admin_url( 'admin.php' ) ) );
				}
			}
		}
		return $tools;
	}

	/** A visible directory keeps every available tool discoverable on the overview. */
	public static function render_directory() {
		$groups = array();
		foreach ( self::tools() as $tool ) {
			$groups[ $tool['section'] ][] = $tool;
		}
		?>
		<section class="god-tool-directory" aria-labelledby="god-tool-directory-title">
			<header class="god-tool-directory-head">
				<h2 id="god-tool-directory-title">همه ابزارها</h2>
				<p class="god-seo-muted">ابزار مورد نیازتان را مستقیم باز کنید.</p>
			</header>
			<div class="god-tool-directory-grid">
				<?php foreach ( self::sections() as $id => $section ) : ?>
					<?php if ( ! current_user_can( $section[3] ) || empty( $groups[ $id ] ) ) { continue; } ?>
					<section class="god-tool-directory-group" aria-labelledby="god-tool-group-<?php echo esc_attr( $id ); ?>">
						<h3 id="god-tool-group-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $section[0] ); ?></h3>
						<ul>
							<?php foreach ( $groups[ $id ] as $tool ) : ?>
								<li><a href="<?php echo esc_url( $tool['url'] ); ?>" <?php if ( 0 === strpos( $tool['view'], 'growth:' ) ) : ?>data-god-growth="<?php echo esc_attr( substr( $tool['view'], 7 ) ); ?>"<?php else : ?>data-god-view="<?php echo esc_attr( $tool['view'] ); ?>" data-god-focus="<?php echo esc_attr( $tool['focus'] ); ?>"<?php endif; ?>><?php echo esc_html( $tool['label'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'god-seo' ) && false === strpos( (string) $hook, 'god-statistics' ) ) {
			return;
		}
		wp_enqueue_style( 'god-seo-shell', GOD_SEO_URL . 'assets/css/admin-shell.css', array(), GOD_SEO_VERSION );
		wp_enqueue_script( 'god-seo-navigation', GOD_SEO_URL . 'assets/js/admin-navigation.js', array(), GOD_SEO_VERSION, true );
		wp_localize_script( 'god-seo-navigation', 'GodSeoNavigation', array( 'brands' => self::brands() ) );
	}

	public static function render( $view, $focus = '' ) {
		$sections = self::sections();
		$current  = self::section_for( $view );
		$tools    = self::tools();
		$brands   = self::brands();
		$focus    = '' === $focus && isset( $_GET['focus'] ) ? sanitize_key( wp_unslash( $_GET['focus'] ) ) : $focus;
		$brand_id = self::brand_for( $view, $focus );
		$brand    = $brands[ $brand_id ];
		$products = array(
			'seo'        => array( 'titles', 'god-seo-card-titles-meta', 'god-seo-titles', 'edit_posts', 'سئو و محتوا' ),
			'rocket'     => array( 'speed', 'god-seo-card-speed-cache', 'god-seo-speed', 'manage_options', 'سرعت و کش' ),
			'coder'      => array( 'growth:snippets', '', 'god-seo-snippets', 'manage_options', 'قطعه کدها' ),
			'statistics' => array( 'growth:statistics', '', 'god-statistics', 'manage_options', 'آمار بازدید' ),
		);
		if ( ! current_user_can( 'manage_options' ) ) {
			$products['seo'] = array( 'content-ai', 'god-seo-card-ai-chat', 'god-seo-ai', 'edit_posts', 'سئو و محتوا' );
		}
		?>
		<div class="god-shell" data-view="<?php echo esc_attr( $view ); ?>" data-section="<?php echo esc_attr( $current ); ?>" data-brand="<?php echo esc_attr( $brand_id ); ?>">
			<header class="god-shell-head">
				<div class="god-shell-brand"><a class="god-brand-logo" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo' ) ); ?>" data-god-view="modules" data-god-focus="" data-god-product="plugins" aria-label="پیشخوان GOD Plugins" <?php echo 'plugins' === $brand_id ? 'aria-current="page"' : ''; ?>><img src="<?php echo esc_url( $brand['logo'] ); ?>" alt="<?php echo esc_attr( $brand['label'] ); ?>" width="<?php echo esc_attr( (string) $brand['width'] ); ?>" height="<?php echo esc_attr( (string) $brand['height'] ); ?>" /></a><div><h1 class="screen-reader-text god-brand-title"><?php echo esc_html( $brand['label'] ); ?></h1><p class="god-brand-suite" dir="ltr"><?php echo 'plugins' === $brand_id ? 'GOD Plugins' : esc_html( 'GOD Plugins / ' . $brand['label'] ); ?></p><p class="god-brand-description"><?php echo esc_html( $brand['description'] ); ?></p><span class="god-shell-version"><?php echo esc_html( GOD_SEO_VERSION ); ?></span></div></div>
				<button type="button" class="god-shell-search" aria-haspopup="dialog"><span class="dashicons dashicons-search" aria-hidden="true"></span> جستجوی ابزار <kbd>Ctrl K</kbd></button>
			</header>
			<nav class="god-product-nav" aria-label="محصولات GOD Plugins">
				<?php foreach ( $products as $id => $product ) : if ( ! current_user_can( $product[3] ) ) { continue; } ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $product[2] ) ); ?>" data-god-product="<?php echo esc_attr( $id ); ?>" <?php if ( 0 === strpos( $product[0], 'growth:' ) ) : ?>data-god-growth="<?php echo esc_attr( substr( $product[0], 7 ) ); ?>"<?php else : ?>data-god-view="<?php echo esc_attr( $product[0] ); ?>" data-god-focus="<?php echo esc_attr( $product[1] ); ?>"<?php endif; ?> <?php echo $brand_id === $id ? 'aria-current="page"' : ''; ?>><?php if ( 'plugins' === $id ) : ?><span class="god-product-suite-icon"><img src="<?php echo esc_url( $brands['plugins']['logo'] ); ?>" alt="" width="1672" height="941" /></span><?php else : ?><img src="<?php echo esc_url( God_Seo_Helper::brand( $id, 'icon-32' ) ); ?>" alt="" width="24" height="24" /><?php endif; ?><span class="god-product-label"><strong dir="ltr"><?php echo esc_html( $brands[ $id ]['label'] ); ?></strong><small><?php echo esc_html( $product[4] ); ?></small></span></a>
				<?php endforeach; ?>
				<?php foreach ( array( 'security', 'sync' ) as $id ) : ?>
					<span class="god-product-upcoming" data-god-product="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $brands[ $id ]['label'] . ' — به‌زودی' ); ?>"><span class="god-product-source-icon" data-source-product="<?php echo esc_attr( $id ); ?>"><img src="<?php echo esc_url( $brands[ $id ]['logo'] ); ?>" alt="" width="1774" height="887" /></span><span class="god-product-label"><strong dir="ltr"><?php echo esc_html( $brands[ $id ]['label'] ); ?></strong><small>به‌زودی</small></span></span>
				<?php endforeach; ?>
			</nav>
			<nav class="god-shell-nav" aria-label="بخش‌های GOD Plugins">
				<?php foreach ( $sections as $id => $section ) : if ( ! current_user_can( $section[3] ) ) { continue; } ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $section[1] ) ); ?>" data-god-section="<?php echo esc_attr( $id ); ?>" <?php if ( 0 === strpos( $section[2], 'growth:' ) ) : ?>data-god-growth="<?php echo esc_attr( substr( $section[2], 7 ) ); ?>"<?php else : ?>data-god-view="<?php echo esc_attr( $section[2] ); ?>" data-god-focus="<?php echo 'tools' === $id ? 'god-seo-card-status-tools' : ( 'seo' === $id ? 'god-seo-card-titles-meta' : ( 'ai' === $id ? 'god-seo-card-ai-visibility' : ( 'speed' === $id ? 'god-seo-card-speed-cache' : '' ) ) ); ?>"<?php endif; ?> <?php echo $current === $id ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $section[0] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="god-shell-context"><label for="god-tool-select">ابزار</label><select id="god-tool-select" aria-label="انتخاب ابزار این بخش">
				<?php foreach ( $tools as $i => $tool ) : ?>
					<option value="<?php echo esc_attr( (string) $i ); ?>" data-section="<?php echo esc_attr( $tool['section'] ); ?>" <?php echo $current !== $tool['section'] ? 'hidden disabled' : ''; ?> <?php selected( $view, $tool['view'] ); ?>><?php echo esc_html( $tool['label'] ); ?></option>
				<?php endforeach; ?>
			</select><span class="god-shell-context-hint">همه ابزارها از جستجو در دسترس‌اند</span></div>
			<dialog class="god-tool-dialog" aria-labelledby="god-tool-title">
				<div class="god-tool-dialog-head"><h2 id="god-tool-title">دسترسی سریع به ابزارها</h2><button type="button" class="button god-tool-close" aria-label="بستن جستجو">بستن</button></div>
				<label class="screen-reader-text" for="god-tool-search">نام یا کاربرد ابزار</label><input id="god-tool-search" type="search" placeholder="مثلا: کش، اسکیما، ریدایرکت، آمار…" autocomplete="off" />
				<p class="god-tool-count" role="status" aria-live="polite"></p><div class="god-tool-results">
				<?php foreach ( $tools as $i => $tool ) : ?>
					<a href="<?php echo esc_url( $tool['url'] ); ?>" data-tool-index="<?php echo esc_attr( (string) $i ); ?>" data-tool-section="<?php echo esc_attr( $tool['section'] ); ?>" data-tool-view="<?php echo esc_attr( $tool['view'] ); ?>" data-tool-brand="<?php echo esc_attr( self::brand_for( $tool['view'], $tool['focus'] ) ); ?>" data-keywords="<?php echo esc_attr( $tool['keywords'] ); ?>" <?php if ( 0 === strpos( $tool['view'], 'growth:' ) ) : ?>data-god-growth="<?php echo esc_attr( substr( $tool['view'], 7 ) ); ?>"<?php else : ?>data-god-view="<?php echo esc_attr( $tool['view'] ); ?>" data-god-focus="<?php echo esc_attr( $tool['focus'] ); ?>"<?php endif; ?>><span><?php echo esc_html( $tool['label'] ); ?></span><small><?php echo esc_html( $sections[ $tool['section'] ][0] ); ?></small></a>
				<?php endforeach; ?>
				</div><p class="god-tool-empty" hidden>ابزاری پیدا نشد. نام کوتاه‌تر یا کاربرد آن را جستجو کنید.</p>
			</dialog>
		</div>
		<?php
	}
}
