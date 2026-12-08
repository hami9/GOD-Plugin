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
			'security'   => array( 'label' => 'GOD Security', 'description' => 'امنیت کامل، ضد بروت‌فورس، هدرها و پنل کارکنان', 'width' => 1012, 'height' => 174 ),
			'sync'       => array( 'label' => 'GOD Sync', 'description' => 'در حال آماده‌سازی', 'width' => 1774, 'height' => 887 ),
		);
		foreach ( $brands as $key => &$brand ) {
			$brand['logo'] = ( 'sync' === $key ) ? GOD_SEO_URL . 'assets/images/brand/god-products-source.png' : God_Seo_Helper::brand( $key, 'logo' );
		}
		unset( $brand );
		return $brands;
	}

	/** Product ownership is shared by menus, links, headers and the browser. */
	public static function workspace_for( $view, $focus = '' ) {
		if ( in_array( $view, array( 'modules', 'wizard', 'system', 'help', 'growth:settings', 'growth:updates' ), true ) ) {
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
		if ( 0 === strpos( (string) $view, 'growth:security' ) ) {
			return 'security';
		}
		if ( 'seo-audit' === $view && self::is_system_focus( $focus ) ) {
			return 'plugins';
		}
		return 'seo';
	}

	public static function brand_for( $view, $focus = '' ) {
		return self::workspace_for( $view, $focus );
	}

	public static function sections() {
		$seo_is_admin = current_user_can( 'manage_options' );
		return array(
			'plugins'    => array( 'GOD Plugins — مدیریت مجموعه', 'god-seo', 'modules', 'edit_posts' ),
			'seo'        => array( 'GOD SEO — سئو و محتوا', $seo_is_admin ? 'god-seo-titles' : 'god-seo-ai', $seo_is_admin ? 'titles' : 'content-ai', 'edit_posts' ),
			'rocket'     => array( 'GOD Rocket — سرعت و کش', 'god-seo-speed', 'speed', 'manage_options' ),
			'coder'      => array( 'GOD Coder — قطعه کدها', 'god-seo-snippets', 'growth:snippets', 'manage_options' ),
			'statistics' => array( 'GOD Statistics — آمار بازدید', 'god-statistics', 'growth:statistics', 'manage_options' ),
			'security'   => array( 'GOD Security — امنیت و محافظت', 'god-security', 'growth:security', 'manage_options' ),
		);
	}

	public static function growth_section( $tab ) {
		return self::workspace_for( 'growth:' . $tab );
	}

	public static function section_for( $view, $focus = '' ) {
		return self::workspace_for( $view, $focus );
	}

	private static function is_system_focus( $focus ) {
		return in_array( $focus, array( 'god-seo-card-status-tools', 'god-seo-card-role-manager', 'god-seo-card-system' ), true );
	}

	/** Resolve old bookmarks and current links without changing their capability checks. */
	public static function resolve_route( $page, $tab = '', $focus = '' ) {
		$routes = array(
			'god-seo' => array( 'modules', '' ),
			'god-seo-links' => array( 'links-redirects', 'god-seo-lg-card-main' ),
			'god-seo-ai' => array( 'ai-visibility', '' ),
			'god-seo-analytics' => array( 'seo-audit', 'god-seo-card-analytics' ),
			'god-seo-general' => array( 'titles', 'god-seo-card-general-wc' ),
			'god-seo-titles' => array( 'titles', 'god-seo-card-titles-meta' ),
			'god-seo-sitemap' => array( 'titles', 'god-seo-card-sitemap-settings' ),
			'god-seo-schema' => array( 'titles', 'god-seo-card-schema-templates' ),
			'god-seo-instant-indexing' => array( 'titles', 'god-seo-card-instant-indexing' ),
			'god-seo-role-manager' => array( 'system', 'god-seo-card-role-manager' ),
			'god-seo-404-monitor' => array( 'links-redirects', 'god-seo-card-404-monitor' ),
			'god-seo-redirections' => array( 'links-redirects', 'god-seo-card-redirections' ),
			'god-seo-audit' => array( 'seo-audit', '' ),
			'god-seo-speed' => array( 'speed', '' ),
			'god-seo-tools' => array( 'system', 'god-seo-card-status-tools' ),
			'god-seo-wizard' => array( 'wizard', '' ),
			'god-seo-help' => array( 'help', '' ),
			'god-seo-growth' => array( 'growth:strategy', '' ),
			'god-seo-speed-doctor' => array( 'growth:speed', '' ),
			'god-seo-snippets' => array( 'growth:snippets', '' ),
			'god-statistics' => array( 'growth:statistics', '' ),
			'god-security' => array( 'growth:security', '' ),
			'god-seo-updates' => array( 'growth:updates', '' ),
		);
		$route = isset( $routes[ $page ] ) ? $routes[ $page ] : $routes['god-seo'];
		if ( '' !== $tab ) {
			$route = array( 0 === strpos( $route[0], 'growth:' ) ? 'growth:' . preg_replace( '/^growth:/', '', $tab ) : $tab, '' );
		}
		if ( '' !== $focus ) {
			$route[1] = $focus;
		}
		if ( 'seo-audit' === $route[0] && self::is_system_focus( $route[1] ) ) {
			$route[0] = 'system';
		}
		return $route;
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
			array( 'seo', 'links-redirects', 'god-seo-lg-card-main', 'لینک‌سازی داخلی', 'link genius نابغه لینک لینک سازی' ),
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
			array( 'plugins', 'system', 'god-seo-card-role-manager', 'مدیریت دسترسی', 'roles permissions' ),
			array( 'plugins', 'system', 'god-seo-card-status-tools', 'وضعیت سیستم و درون‌ریزی', 'import export backup خروجی' ),
			array( 'tools', 'seo-audit', 'god-seo-card-robots', 'ویرایش robots.txt', 'robots ربات خزنده' ),
			array( 'plugins', 'system', 'god-seo-card-system', 'گزارش فنی سیستم', 'php server memory سرور حافظه' ),
			array( 'tools', 'wizard', '', 'راه‌اندازی', 'setup wizard جادوگر' ),
			array( 'plugins', 'help', '', 'تنظیمات و راهنما', 'help settings faq راهنما تنظیمات پشتیبانی سوال' ),
		);
		$tools = array();
		foreach ( $rows as $row ) {
			$cap = 'help' === $row[1] ? 'edit_posts' : ( in_array( $row[1], array( 'ai-visibility', 'content-ai' ), true ) && ! in_array( $row[2], array( 'god-seo-card-ai-bots', 'god-seo-card-ai-settings' ), true ) ? 'edit_posts' : 'manage_options' );
			if ( ! current_user_can( $cap ) ) {
				continue;
			}
			$groups = array( 'modules' => 'مدیریت مجموعه', 'titles' => 'تنظیمات سئو', 'links-redirects' => 'لینک‌ها و مسیرها', 'ai-visibility' => 'محتوا و هوش مصنوعی', 'content-ai' => 'محتوا و هوش مصنوعی', 'llms-txt' => 'محتوا و هوش مصنوعی', 'seo-audit' => 'گزارش‌ها و بررسی سئو', 'speed' => 'تنظیمات سرعت', 'system' => 'مدیریت و تنظیمات', 'wizard' => 'مدیریت و تنظیمات', 'help' => 'مدیریت و تنظیمات' );
			$workspace = self::workspace_for( $row[1], $row[2] );
			$tools[] = array( 'section' => $workspace, 'workspace' => $workspace, 'group' => $groups[ $row[1] ], 'view' => $row[1], 'focus' => $row[2], 'label' => $row[3], 'keywords' => $row[4], 'url' => add_query_arg( array_filter( array( 'page' => 'god-seo', 'tab' => $row[1], 'focus' => $row[2] ) ), admin_url( 'admin.php' ) ) );
		}
		if ( current_user_can( 'manage_options' ) && class_exists( 'God_Seo_Growth_Admin' ) ) {
			foreach ( God_Seo_Growth_Admin::nav() as $group => $items ) {
				foreach ( $items as $tab => $label ) {
					$tools[] = array( 'section' => self::growth_section( $tab ), 'workspace' => self::growth_section( $tab ), 'group' => $group, 'view' => 'growth:' . $tab, 'focus' => '', 'label' => $label, 'keywords' => $group . ' ' . $tab, 'url' => add_query_arg( array( 'page' => 'god-seo-growth', 'tab' => $tab ), admin_url( 'admin.php' ) ) );
				}
			}
		}
		return $tools;
	}

	/** Native links work across the two renderers and without JavaScript. */
	private static function link_attributes( $tool ) {
		if ( 0 === strpos( $tool['view'], 'growth:' ) ) {
			echo 'data-god-growth="' . esc_attr( substr( $tool['view'], 7 ) ) . '"';
		} else {
			echo 'data-god-view="' . esc_attr( $tool['view'] ) . '" data-god-focus="' . esc_attr( $tool['focus'] ) . '"';
		}
	}

	/** All groups in the active product remain visible. */
	public static function render_workspace( $view, $focus = '' ) {
		$tools = self::tools();
		$workspace = self::workspace_for( $view, $focus );
		$active = null;
		foreach ( $tools as $tool ) {
			if ( $tool['view'] === $view && ( null === $active || $tool['focus'] === $focus ) ) {
				$active = $tool;
			}
			if ( null !== $active && $active['focus'] === $focus ) {
				break;
			}
		}
		?>
		<nav class="god-workspace-nav" aria-label="ابزارهای محصول">
			<?php foreach ( self::sections() as $id => $section ) : ?>
				<?php
				$groups = array();
				foreach ( $tools as $tool ) {
					if ( $tool['workspace'] === $id ) {
						$groups[ $tool['group'] ][] = $tool;
					}
				}
				if ( empty( $groups ) || ! current_user_can( $section[3] ) ) { continue; }
				?>
				<div class="god-workspace-panel" data-workspace-panel="<?php echo esc_attr( $id ); ?>" <?php echo $workspace !== $id ? 'hidden' : ''; ?>>
					<h2><?php echo esc_html( $section[0] ); ?></h2>
					<div class="god-workspace-groups">
						<?php foreach ( $groups as $label => $items ) : ?>
							<section class="god-workspace-group">
								<h3><?php echo esc_html( $label ); ?></h3>
								<?php foreach ( $items as $tool ) : ?>
									<a href="<?php echo esc_url( $tool['url'] ); ?>" data-workspace-link="<?php echo esc_attr( $id ); ?>" <?php self::link_attributes( $tool ); ?> <?php echo null !== $active && $active['view'] === $tool['view'] && $active['focus'] === $tool['focus'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $tool['label'] ); ?></a>
								<?php endforeach; ?>
							</section>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/** Related product links describe real tools and do not load extra reports. */
	public static function render_connections( $view, $focus = '' ) {
		$connections = array(
			'seo' => array(
				array( 'growth:speed', '', 'GOD Rocket Doctor', 'مشکل‌های سرعت صفحات را بررسی کنید.' ),
				array( 'growth:statistics', '', 'GOD Statistics', 'بازدیدها و مسیر ورود کاربران را ببینید.' ),
				array( 'growth:snippets', '', 'GOD Coder', 'کدهای سفارشی مورد نیاز سایت را مدیریت کنید.' ),
			),
			'rocket' => array(
				array( 'growth:page-audit', '', 'بررسی صفحه در GOD SEO', 'محتوا و وضعیت فنی یک صفحه را بررسی کنید.' ),
				array( 'growth:snippets', '', 'GOD Coder', 'قطعه کدهای سفارشی مرتبط با سایت را مدیریت کنید.' ),
			),
			'statistics' => array(
				array( 'growth:performance', '', 'عملکرد جستجو در GOD SEO', 'صفحات و ترافیک ارگانیک را بررسی کنید.' ),
				array( 'growth:ctr', '', 'فرصت‌های CTR در GOD SEO', 'فرصت‌های بهبود کلیک در جستجو را پیدا کنید.' ),
			),
			'coder' => array(
				array( 'growth:assets', '', 'مدیریت فایل‌ها در GOD Rocket', 'بارگذاری فایل‌های JS و CSS را برای صفحات تنظیم کنید.' ),
				array( 'growth:security', '', 'GOD Security', 'فایروال، امنیت کدها و ضد خرابی را بررسی کنید.' ),
			),
			'security' => array(
				array( 'growth:snippets', '', 'GOD Coder', 'قطعه کدهای PHP را با حالت امن مدیریت کنید.' ),
				array( 'growth:architecture', '', 'سئو تکنیکال در GOD SEO', 'ساختار URLها، robots و وضعیت ایندکس را ببینید.' ),
				array( 'speed', 'god-seo-card-speed-cache', 'GOD Rocket', 'پاکسازی کش و تنظیم استثناهای سرعت و کش.' ),
			),
		);
		$tools = self::tools();
		$workspace = self::workspace_for( $view, $focus );
		$panels = array();
		foreach ( $connections as $id => $items ) {
			foreach ( $items as $item ) {
				foreach ( $tools as $tool ) {
					if ( $tool['view'] === $item[0] && $tool['focus'] === $item[1] ) {
						$panels[ $id ][] = array( $tool, $item );
					}
				}
			}
		}
		if ( empty( $panels ) ) {
			return;
		}
		?>
		<section class="god-connections" aria-label="ابزارهای مرتبط در مجموعه" <?php echo empty( $panels[ $workspace ] ) ? 'hidden' : ''; ?>>
			<h2>ابزارهای مرتبط در مجموعه</h2>
			<?php foreach ( $panels as $id => $items ) : ?>
				<div class="god-connection-panel" data-connection-workspace="<?php echo esc_attr( $id ); ?>" <?php echo $workspace !== $id ? 'hidden' : ''; ?>>
					<?php foreach ( $items as $entry ) : $tool = $entry[0]; $item = $entry[1]; ?>
						<a class="god-connection-widget" href="<?php echo esc_url( $tool['url'] ); ?>" data-connection-product="<?php echo esc_attr( $tool['workspace'] ); ?>" <?php self::link_attributes( $tool ); ?>><img src="<?php echo esc_url( God_Seo_Helper::brand( $tool['workspace'], 'icon-64' ) ); ?>" alt="" width="40" height="40" /><strong><?php echo esc_html( $item[2] ); ?></strong><span><?php echo esc_html( $item[3] ); ?></span></a>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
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
		if ( false === strpos( (string) $hook, 'god-seo' ) && false === strpos( (string) $hook, 'god-statistics' ) && false === strpos( (string) $hook, 'god-security' ) ) {
			return;
		}
		wp_enqueue_style( 'god-seo-shell', GOD_SEO_URL . 'assets/css/admin-shell.css', array(), GOD_SEO_VERSION );
		wp_enqueue_script( 'god-seo-navigation', GOD_SEO_URL . 'assets/js/admin-navigation.js', array(), GOD_SEO_VERSION, true );
		wp_localize_script( 'god-seo-navigation', 'GodSeoNavigation', array( 'brands' => self::brands(), 'tools' => self::tools(), 'sections' => self::sections() ) );
	}

	public static function render( $view, $focus = '' ) {
		$sections = self::sections();
		$tools    = self::tools();
		$brands   = self::brands();
		$focus    = '' === $focus && isset( $_GET['focus'] ) ? sanitize_key( wp_unslash( $_GET['focus'] ) ) : $focus;
		$brand_id = self::brand_for( $view, $focus );
		$current  = $brand_id;
		$brand    = $brands[ $brand_id ];
		$products = array(
			'seo'        => array( 'titles', 'god-seo-card-titles-meta', 'god-seo-titles', 'edit_posts', 'سئو و محتوا' ),
			'rocket'     => array( 'speed', 'god-seo-card-speed-cache', 'god-seo-speed', 'manage_options', 'سرعت و کش' ),
			'coder'      => array( 'growth:snippets', '', 'god-seo-snippets', 'manage_options', 'قطعه کدها' ),
			'statistics' => array( 'growth:statistics', '', 'god-statistics', 'manage_options', 'آمار بازدید' ),
			'security'   => array( 'growth:security', '', 'god-security', 'manage_options', 'امنیت و محافظت' ),
		);
		if ( ! current_user_can( 'manage_options' ) ) {
			$products['seo'] = array( 'content-ai', 'god-seo-card-ai-chat', 'god-seo-ai', 'edit_posts', 'سئو و محتوا' );
		}
		?>
		<div class="god-shell" data-view="<?php echo esc_attr( $view ); ?>" data-focus="<?php echo esc_attr( $focus ); ?>" data-section="<?php echo esc_attr( $current ); ?>" data-workspace="<?php echo esc_attr( $brand_id ); ?>" data-brand="<?php echo esc_attr( $brand_id ); ?>">
			<header class="god-shell-head">
				<div class="god-shell-brand"><a class="god-brand-logo" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo' ) ); ?>" data-god-view="modules" data-god-focus="" data-god-product="plugins" aria-label="پیشخوان GOD Plugins" <?php echo 'plugins' === $brand_id ? 'aria-current="page"' : ''; ?>><img src="<?php echo esc_url( $brand['logo'] ); ?>" alt="<?php echo esc_attr( $brand['label'] ); ?>" width="<?php echo esc_attr( (string) $brand['width'] ); ?>" height="<?php echo esc_attr( (string) $brand['height'] ); ?>" /></a><div><h1 class="screen-reader-text god-brand-title"><?php echo esc_html( $brand['label'] ); ?></h1><p class="god-brand-suite" dir="ltr"><?php echo 'plugins' === $brand_id ? 'GOD Plugins' : esc_html( 'GOD Plugins / ' . $brand['label'] ); ?></p><p class="god-brand-description"><?php echo esc_html( $brand['description'] ); ?></p><span class="god-shell-version"><?php echo esc_html( GOD_SEO_VERSION ); ?></span></div></div>
				<button type="button" class="god-shell-search" aria-haspopup="dialog"><span class="dashicons dashicons-search" aria-hidden="true"></span> جستجوی ابزار <kbd>Ctrl K</kbd></button>
			</header>
			<nav class="god-product-nav" aria-label="محصولات GOD Plugins">
				<?php foreach ( $products as $id => $product ) : if ( ! current_user_can( $product[3] ) ) { continue; } ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $product[2] ) ); ?>" data-god-product="<?php echo esc_attr( $id ); ?>" <?php if ( 0 === strpos( $product[0], 'growth:' ) ) : ?>data-god-growth="<?php echo esc_attr( substr( $product[0], 7 ) ); ?>"<?php else : ?>data-god-view="<?php echo esc_attr( $product[0] ); ?>" data-god-focus="<?php echo esc_attr( $product[1] ); ?>"<?php endif; ?> <?php echo $brand_id === $id ? 'aria-current="page"' : ''; ?>><?php if ( 'plugins' === $id ) : ?><span class="god-product-suite-icon"><img src="<?php echo esc_url( $brands['plugins']['logo'] ); ?>" alt="" width="1672" height="941" /></span><?php else : ?><img src="<?php echo esc_url( God_Seo_Helper::brand( $id, 'icon-32' ) ); ?>" alt="" width="24" height="24" /><?php endif; ?><span class="god-product-label"><strong dir="ltr"><?php echo esc_html( $brands[ $id ]['label'] ); ?></strong><small><?php echo esc_html( $product[4] ); ?></small></span></a>
				<?php endforeach; ?>
				<?php foreach ( array( 'sync' ) as $id ) : ?>
					<span class="god-product-upcoming" data-god-product="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $brands[ $id ]['label'] . ' — به‌زودی' ); ?>"><span class="god-product-source-icon" data-source-product="<?php echo esc_attr( $id ); ?>"><img src="<?php echo esc_url( $brands[ $id ]['logo'] ); ?>" alt="" width="1774" height="887" /></span><span class="god-product-label"><strong dir="ltr"><?php echo esc_html( $brands[ $id ]['label'] ); ?></strong><small>به‌زودی</small></span></span>
				<?php endforeach; ?>
			</nav>
			<?php self::render_workspace( $view, $focus ); ?>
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
