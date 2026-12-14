<?php
/**
 * GOD Plugins — GitHub Releases Auto-Updater & Admin Updates Dashboard.
 *
 * Integrates cleanly with WordPress core's native plugin update pipeline
 * (`pre_set_site_transient_update_plugins`, `plugins_api`, `upgrader_pre_download`,
 * `upgrader_source_selection`, `upgrader_process_complete`) using SSRF-safe
 * `God_Seo_Http_Policy::request()` and optional SHA-256 archive verification.
 *
 * Disabled automatically when `GOD_SEO_WPORG_BUILD` is defined and truthy so a
 * WordPress.org directory build complies strictly with Guideline #4 / #8.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Github_Updater {

	const OPTION_KEY       = 'god_seo_updater';
	const CACHE_KEY        = 'god_seo_gh_releases_v1';
	const DEFAULT_REPO     = 'hami9/GOD-Plugin';
	const CACHE_TTL        = HOUR_IN_SECONDS;
	const ASSET_ZIP_NAME   = 'god-seo.zip';
	const ASSET_SHA_NAME   = 'god-seo.zip.sha256';

	/**
	 * Pending SHA-256 verification metadata for an active download.
	 *
	 * @var array|null
	 */
	private static $pending_release = null;

	/**
	 * Boot updater hooks when not running a WordPress.org distribution build.
	 */
	public static function boot() {
		if ( defined( 'GOD_SEO_WPORG_BUILD' ) && GOD_SEO_WPORG_BUILD ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update_transient' ) );
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'inject_known_release' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'filter_plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'maybe_download_and_verify' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'normalize_extracted_folder' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrade_complete' ), 10, 2 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'filter_auto_update' ), 10, 2 );
	}

	/**
	 * Default updater settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'repo'                  => self::DEFAULT_REPO,
			'channel'               => 'stable', // stable | prerelease
			'verify_checksum'       => 1,
			'auto_refresh_baseline' => 1,
			'auto_update'           => 0,
			'token'                 => '',
		);
	}

	/**
	 * Read merged updater settings cleanly.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Validate and persist updater settings (non-autoloaded; keeps existing token on empty submit).
	 *
	 * @param array $input Raw form args.
	 * @return array{ok:bool,message:string,settings:array}
	 */
	public static function save_settings( $input ) {
		$cur = self::settings();
		$in  = is_array( $input ) ? $input : array();

		if ( isset( $in['repo'] ) ) {
			$repo = trim( (string) $in['repo'] );
			$repo = preg_replace( '#^https?://github\.com/#i', '', $repo );
			$repo = trim( preg_replace( '#\.git$#i', '', (string) $repo ), '/' );
			if ( '' === $repo ) {
				$repo = self::DEFAULT_REPO;
			}
			if ( ! preg_match( '/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo ) ) {
				return array(
					'ok'       => false,
					'message'  => 'فرمت نام مخزن گیت‌هاب نامعتبر است (مثال صحیح: hami9/GOD-Plugin).',
					'settings' => $cur,
				);
			}
			$cur['repo'] = $repo;
		}

		if ( isset( $in['channel'] ) && in_array( $in['channel'], array( 'stable', 'prerelease' ), true ) ) {
			$cur['channel'] = $in['channel'];
		}

		foreach ( array( 'verify_checksum', 'auto_refresh_baseline', 'auto_update' ) as $bk ) {
			if ( array_key_exists( $bk, $in ) ) {
				$cur[ $bk ] = ! empty( $in[ $bk ] ) ? 1 : 0;
			}
		}

		if ( ! empty( $in['clear_token'] ) ) {
			$cur['token'] = '';
		} elseif ( isset( $in['token'] ) && '' !== trim( (string) $in['token'] ) ) {
			$tok = trim( (string) $in['token'] );
			if ( false === strpos( $tok, '••' ) ) {
				$cur['token'] = preg_replace( '/\s+/', '', $tok );
			}
		}

		update_option( self::OPTION_KEY, $cur, false );
		self::clear_cache();

		return array(
			'ok'       => true,
			'message'  => 'تنظیمات بروزرسانی خودکار گیت‌هاب ذخیره و کش بررسی نسخه تازه‌سازی شد.',
			'settings' => $cur,
		);
	}

	/**
	 * Clear cached GitHub release metadata and WordPress plugin update transient.
	 */
	public static function clear_cache() {
		delete_transient( self::CACHE_KEY );
		delete_site_transient( 'update_plugins' );
	}

	/**
	 * Normalize a GitHub tag name (e.g. `v2.7.2.5`) into a comparable version string.
	 *
	 * @param string $tag Raw tag name.
	 * @return string
	 */
	public static function normalize_version( $tag ) {
		$clean = ltrim( trim( (string) $tag ), "vV \t\n\r" );
		return preg_replace( '/[^0-9A-Za-z._-]/', '', $clean );
	}

	/**
	 * Parse a GitHub Releases API JSON list into structured, sanitized release records.
	 *
	 * @param array  $raw_releases Decoded GitHub API array.
	 * @param string $repo         `owner/repo` string.
	 * @return array
	 */
	public static function parse_releases_payload( $raw_releases, $repo = self::DEFAULT_REPO ) {
		$items = array();
		if ( ! is_array( $raw_releases ) ) {
			return $items;
		}
		foreach ( $raw_releases as $rel ) {
			if ( ! is_array( $rel ) || ! empty( $rel['draft'] ) || empty( $rel['tag_name'] ) ) {
				continue;
			}
			$tag     = sanitize_text_field( (string) $rel['tag_name'] );
			$version = self::normalize_version( $tag );
			if ( '' === $version ) {
				continue;
			}

			$package_url = '';
			$package_sz  = 0;
			$sha_url     = '';
			if ( ! empty( $rel['assets'] ) && is_array( $rel['assets'] ) ) {
				foreach ( $rel['assets'] as $asset ) {
					if ( ! is_array( $asset ) || empty( $asset['name'] ) ) {
						continue;
					}
					$aname = (string) $asset['name'];
					$dl    = ! empty( $asset['browser_download_url'] ) ? esc_url_raw( (string) $asset['browser_download_url'] ) : '';
					if ( self::ASSET_ZIP_NAME === $aname && '' !== $dl ) {
						$package_url = $dl;
						$package_sz  = isset( $asset['size'] ) ? (int) $asset['size'] : 0;
					} elseif ( self::ASSET_SHA_NAME === $aname && '' !== $dl ) {
						$sha_url = $dl;
					}
				}
			}
			if ( '' === $package_url && ! empty( $rel['zipball_url'] ) ) {
				$package_url = esc_url_raw( (string) $rel['zipball_url'] );
			}

			$items[] = array(
				'tag'          => $tag,
				'version'      => $version,
				'name'         => ! empty( $rel['name'] ) ? sanitize_text_field( (string) $rel['name'] ) : $tag,
				'prerelease'   => ! empty( $rel['prerelease'] ),
				'published_at' => ! empty( $rel['published_at'] ) ? sanitize_text_field( (string) $rel['published_at'] ) : '',
				'html_url'     => ! empty( $rel['html_url'] ) ? esc_url_raw( (string) $rel['html_url'] ) : 'https://github.com/' . $repo . '/releases/tag/' . rawurlencode( $tag ),
				'package_url'  => $package_url,
				'package_size' => $package_sz,
				'sha256_url'   => $sha_url,
				'body'         => isset( $rel['body'] ) ? (string) $rel['body'] : '',
			);
		}
		return $items;
	}

	/**
	 * Pick the newest eligible release matching the configured channel (`stable` or `prerelease`).
	 *
	 * @param array  $releases Parsed releases list.
	 * @param string $channel  `stable` or `prerelease`.
	 * @return array|null
	 */
	public static function select_latest_release( $releases, $channel = 'stable' ) {
		$best = null;
		foreach ( (array) $releases as $rel ) {
			if ( 'stable' === $channel && ! empty( $rel['prerelease'] ) ) {
				continue;
			}
			if ( empty( $rel['package_url'] ) ) {
				continue;
			}
			if ( null === $best || version_compare( $rel['version'], $best['version'], '>' ) ) {
				$best = $rel;
			}
		}
		return $best;
	}

	/**
	 * The last GitHub answer for the configured repository, whatever its age, or null.
	 *
	 * @return array|null
	 */
	private static function remembered_releases() {
		$s      = self::settings();
		$cached = get_transient( self::CACHE_KEY );
		if ( ! is_array( $cached ) || ! isset( $cached['repo'], $cached['releases'] ) || $cached['repo'] !== $s['repo'] ) {
			return null;
		}
		$cached['latest'] = self::select_latest_release( $cached['releases'], $s['channel'] );
		return $cached;
	}

	/**
	 * Fetch GitHub releases (cached for `CACHE_TTL`, a failure for 10 minutes, unless `$force` is true).
	 * A failed answer keeps the releases found before.
	 *
	 * @param bool $force Bypass transient cache.
	 * @return array{ok:bool,checked_at:int,repo:string,releases:array,latest:array|null,error:string}
	 */
	public static function fetch_releases( $force = false ) {
		$s     = self::settings();
		$known = self::remembered_releases();
		if ( ! $force && null !== $known ) {
			$ttl = empty( $known['ok'] ) ? 10 * MINUTE_IN_SECONDS : self::CACHE_TTL;
			if ( time() - (int) ( $known['checked_at'] ?? 0 ) <= $ttl ) {
				return $known;
			}
		}

		$endpoint = 'https://api.github.com/repos/' . $s['repo'] . '/releases?per_page=8';
		$headers  = array(
			'Accept'               => 'application/vnd.github+json',
			'User-Agent'           => 'GOD-Plugins/' . GOD_SEO_VERSION . '; ' . home_url( '/' ),
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		if ( '' !== (string) $s['token'] ) {
			$headers['Authorization'] = 'Bearer ' . (string) $s['token'];
		}

		$req_args = array(
			'method'  => 'GET',
			'timeout' => 12,
			'headers' => $headers,
		);

		$res = class_exists( 'God_Seo_Http_Policy' )
			? God_Seo_Http_Policy::request( $endpoint, $req_args, array( 'allow_self' => false, 'require_https' => true, 'max_bytes' => 524288 ) )
			: wp_remote_get( $endpoint, $req_args );

		$result = array(
			'ok'         => false,
			'checked_at' => time(),
			'repo'       => $s['repo'],
			'releases'   => null !== $known ? $known['releases'] : array(),
			'latest'     => null !== $known ? $known['latest'] : null,
			'error'      => '',
		);

		if ( is_wp_error( $res ) ) {
			$result['error'] = 'خطا در ارتباط با GitHub API: ' . $res->get_error_message();
			set_transient( self::CACHE_KEY, $result, WEEK_IN_SECONDS );
			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$hint            = 403 === $code ? ' (احتمال محدودیت نرخ GitHub — می‌توانید توکن اختیاری وارد کنید)' : ( 404 === $code ? ' (مخزن یافت نشد یا خصوصی است)' : '' );
			$result['error'] = sprintf( 'پاسخ ناموفق از GitHub API (HTTP %d)%s', $code, $hint );
			set_transient( self::CACHE_KEY, $result, WEEK_IN_SECONDS );
			return $result;
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $decoded ) ) {
			$result['error'] = 'پاسخ JSON معتبر از GitHub دریافت نشد.';
			set_transient( self::CACHE_KEY, $result, WEEK_IN_SECONDS );
			return $result;
		}

		$releases           = self::parse_releases_payload( $decoded, $s['repo'] );
		$result['ok']       = true;
		$result['releases'] = $releases;
		$result['latest']   = self::select_latest_release( $releases, $s['channel'] );

		set_transient( self::CACHE_KEY, $result, WEEK_IN_SECONDS );
		return $result;
	}

	/**
	 * Inject GitHub release update payload into WordPress native plugin updater transient.
	 *
	 * @param object $transient WordPress update_plugins transient.
	 * @return object
	 */
	public static function inject_update_transient( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		// "Check again" on the Updates screen means now. WordPress saves this list twice per check, so ask GitHub only once.
		// phpcs:ignore WordPress.Security.NonceVerification
		$again = ! empty( $_GET['force-check'] ) && current_user_can( 'update_plugins' );
		$known = $again ? self::remembered_releases() : null;
		return self::with_release( $transient, self::fetch_releases( $again && ( null === $known || time() - (int) ( $known['checked_at'] ?? 0 ) >= MINUTE_IN_SECONDS ) ) );
	}

	/**
	 * Show a release the plugin already knows about without waiting for the next WordPress check. Never asks GitHub.
	 *
	 * @param object|false $transient WordPress update_plugins transient.
	 * @return object|false
	 */
	public static function inject_known_release( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		return self::with_release( $transient, self::remembered_releases() );
	}

	/**
	 * Put our newest release into the update list.
	 *
	 * @param object     $transient WordPress update_plugins transient.
	 * @param array|null $data      Result of fetch_releases().
	 * @return object
	 */
	private static function with_release( $transient, $data ) {
		if ( empty( $data['latest'] ) ) {
			return $transient;
		}

		$latest = $data['latest'];
		$slug   = dirname( GOD_SEO_BASENAME );
		if ( '.' === $slug || '' === $slug ) {
			$slug = 'god-seo-pro';
		}

		$item = (object) array(
			'id'           => 'https://github.com/' . $data['repo'],
			'slug'         => $slug,
			'plugin'       => GOD_SEO_BASENAME,
			'new_version'  => $latest['version'],
			'url'          => $latest['html_url'],
			'package'      => $latest['package_url'],
			'icons'        => array(
				'1x' => GOD_SEO_URL . 'assets/images/brand/god-seo-icon-128.png',
				'2x' => GOD_SEO_URL . 'assets/images/brand/god-seo-icon-128.png',
			),
			'requires'     => '6.0',
			'requires_php' => '7.4',
			'tested'       => get_bloginfo( 'version' ),
		);

		if ( version_compare( $latest['version'], GOD_SEO_VERSION, '>' ) ) {
			$transient->response[ GOD_SEO_BASENAME ] = $item;
			unset( $transient->no_update[ GOD_SEO_BASENAME ] );
		} else {
			$transient->no_update[ GOD_SEO_BASENAME ] = $item;
			unset( $transient->response[ GOD_SEO_BASENAME ] );
		}

		return $transient;
	}

	/**
	 * Supply plugin details modal ("View version details") inside WP-Admin Plugins screen.
	 *
	 * @param false|object|array $res    Existing result.
	 * @param string             $action API action.
	 * @param object             $args   Request args.
	 * @return false|object|array
	 */
	public static function filter_plugin_info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) ) {
			return $res;
		}
		$own_slug = dirname( GOD_SEO_BASENAME );
		if ( $args->slug !== $own_slug && 'god-seo' !== $args->slug && 'god-seo-pro' !== $args->slug ) {
			return $res;
		}

		$data   = self::fetch_releases( false );
		$latest = ! empty( $data['latest'] ) ? $data['latest'] : null;
		if ( ! $latest ) {
			return $res;
		}

		$changelog_html = '';
		foreach ( array_slice( (array) $data['releases'], 0, 5 ) as $rel ) {
			$changelog_html .= '<h4>' . esc_html( $rel['name'] ) . ' (' . esc_html( substr( (string) $rel['published_at'], 0, 10 ) ) . ')</h4>';
			$changelog_html .= '<pre style="white-space:pre-wrap;direction:auto;background:#f8fafc;padding:12px;border-radius:8px;">' . esc_html( $rel['body'] ?: 'بدون توضیح اضافی.' ) . '</pre>';
		}

		return (object) array(
			'name'          => 'GOD Package — SEO, Rocket, Coder, Security & Statistics',
			'slug'          => $own_slug,
			'version'       => $latest['version'],
			'author'        => '<a href="https://hami9.ir/">hami</a>',
			'homepage'      => 'https://github.com/' . $data['repo'],
			'requires'      => '6.0',
			'tested'        => get_bloginfo( 'version' ),
			'requires_php'  => '7.4',
			'last_updated'  => $latest['published_at'],
			'download_link' => $latest['package_url'],
			'sections'      => array(
				'description' => '<p>پکیج یکپارچه GOD SEO، GOD Rocket (سرعت و کش)، GOD Coder (قطعه کد)، GOD Security (فایروال و ضد خرابی) و GOD Statistics (آمار بازدید) با بروزرسانی مستقیم از ریلیزهای رسمی گیت‌هاب.</p>',
				'changelog'   => $changelog_html,
			),
			'icons'         => array(
				'1x' => GOD_SEO_URL . 'assets/images/brand/god-seo-icon-128.png',
				'2x' => GOD_SEO_URL . 'assets/images/brand/god-seo-icon-128.png',
			),
		);
	}

	/**
	 * Verify whether a package URL belongs to our configured GitHub repository release.
	 *
	 * @param string $package Download URL.
	 * @param string $repo    `owner/repo`.
	 * @return bool
	 */
	public static function is_own_github_package( $package, $repo = '' ) {
		$repo = '' !== $repo ? $repo : self::settings()['repo'];
		$url  = (string) $package;
		if ( '' === $url ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( 'github.com' === $host && 0 === stripos( $path, '/' . $repo . '/releases/download/' ) ) {
			return true;
		}
		if ( 'api.github.com' === $host && 0 === stripos( $path, '/repos/' . $repo . '/zipball/' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Download our GitHub release ZIP cleanly (supporting optional token + SHA-256 verification).
	 *
	 * @param bool        $reply      Existing reply (false = let WP download).
	 * @param string      $package    Package URL.
	 * @param WP_Upgrader $upgrader   Upgrader instance.
	 * @param array       $hook_extra Hook extra metadata.
	 * @return bool|string|WP_Error
	 */
	public static function maybe_download_and_verify( $reply, $package, $upgrader, $hook_extra = array() ) {
		if ( false !== $reply ) {
			return $reply;
		}
		$s = self::settings();
		if ( ! self::is_own_github_package( $package, $s['repo'] ) ) {
			return false;
		}

		$data = self::fetch_releases( false );
		$rel  = null;
		foreach ( (array) $data['releases'] as $cand ) {
			if ( ! empty( $cand['package_url'] ) && $cand['package_url'] === $package ) {
				$rel = $cand;
				break;
			}
		}
		self::$pending_release = $rel;

		$tmp = wp_tempnam( 'god-seo-update.zip' );
		if ( ! $tmp ) {
			return new WP_Error( 'god_updater_tmp', 'امکان ایجاد فایل موقت برای دانلود بسته بروزرسانی وجود ندارد.' );
		}

		$headers = array(
			'User-Agent' => 'GOD-Plugins/' . GOD_SEO_VERSION . '; ' . home_url( '/' ),
		);
		if ( '' !== (string) $s['token'] ) {
			$headers['Authorization'] = 'Bearer ' . (string) $s['token'];
		}

		$dl_res = wp_safe_remote_get(
			$package,
			array(
				'timeout'  => 60,
				'stream'   => true,
				'filename' => $tmp,
				'headers'  => $headers,
			)
		);
		if ( is_wp_error( $dl_res ) || 200 !== (int) wp_remote_retrieve_response_code( $dl_res ) ) {
			@unlink( $tmp ); // phpcs:ignore
			$err = is_wp_error( $dl_res ) ? $dl_res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $dl_res );
			return new WP_Error( 'god_updater_download', 'دانلود بسته بروزرسانی از گیت‌هاب ناموفق بود: ' . $err );
		}

		// Supply-chain SHA-256 verification against the official release .sha256 file when present.
		if ( ! empty( $s['verify_checksum'] ) && is_array( $rel ) && ! empty( $rel['sha256_url'] ) ) {
			$sha_res = class_exists( 'God_Seo_Http_Policy' )
				? God_Seo_Http_Policy::request( $rel['sha256_url'], array( 'timeout' => 15, 'headers' => $headers ), array( 'allow_self' => false, 'require_https' => true, 'max_bytes' => 4096 ) )
				: wp_safe_remote_get( $rel['sha256_url'], array( 'timeout' => 15, 'headers' => $headers ) );

			if ( is_wp_error( $sha_res ) || 200 !== (int) wp_remote_retrieve_response_code( $sha_res ) ) {
				@unlink( $tmp ); // phpcs:ignore
				return new WP_Error( 'god_updater_sha_fetch', 'دریافت فایل امضای SHA-256 برای راستی‌آزمایی بسته ناموفق بود.' );
			}
			$expected = self::extract_sha256_from_manifest( (string) wp_remote_retrieve_body( $sha_res ) );
			$actual   = hash_file( 'sha256', $tmp );
			if ( '' === $expected || false === $actual || ! hash_equals( strtolower( $expected ), strtolower( $actual ) ) ) {
				@unlink( $tmp ); // phpcs:ignore
				return new WP_Error( 'god_updater_sha_mismatch', 'خطای امنیتی: امضای SHA-256 فایل دانلودشده با ریلیز رسمی گیت‌هاب مطابقت ندارد!' );
			}
		}

		return $tmp;
	}

	/**
	 * Extract a 64-char hex SHA-256 digest from standard `sha256sum` text.
	 *
	 * @param string $raw File body.
	 * @return string
	 */
	public static function extract_sha256_from_manifest( $raw ) {
		if ( preg_match( '/\b([a-f0-9]{64})\b/i', (string) $raw, $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/**
	 * Ensure the extracted archive folder matches the currently installed plugin directory slug
	 * so both `dist/god-seo.zip` (`god-seo-pro/`) and GitHub zipballs (`hami9-GOD-Plugin-xxx/`)
	 * replace the active plugin cleanly without deactivation or duplicate folders.
	 *
	 * @param string      $source        Extracted folder path.
	 * @param string      $remote_source Parent temp folder.
	 * @param WP_Upgrader $upgrader      Upgrader instance.
	 * @param array       $hook_extra    Extra hook args.
	 * @return string|WP_Error
	 */
	public static function normalize_extracted_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		$is_ours = ( isset( $hook_extra['plugin'] ) && GOD_SEO_BASENAME === $hook_extra['plugin'] )
			|| ( is_array( self::$pending_release ) && ! empty( self::$pending_release['version'] ) );
		if ( ! $is_ours || ! $wp_filesystem ) {
			return $source;
		}

		$target_slug = dirname( GOD_SEO_BASENAME );
		if ( '.' === $target_slug || '' === $target_slug ) {
			return $source;
		}

		$corrected = trailingslashit( $remote_source ) . trailingslashit( $target_slug );
		if ( untrailingslashit( $source ) === untrailingslashit( $corrected ) ) {
			return $source;
		}
		if ( $wp_filesystem->move( $source, $corrected, true ) ) {
			return $corrected;
		}
		return $source;
	}

	/**
	 * Post-update cleanup: clear update caches and refresh GOD Security SHA-256 baseline cleanly.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $options  Upgrade payload.
	 */
	public static function on_upgrade_complete( $upgrader, $options ) {
		self::$pending_release = null;
		if ( ! is_array( $options ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
			return;
		}
		$plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
		if ( ! empty( $options['plugin'] ) ) {
			$plugins[] = (string) $options['plugin'];
		}
		if ( ! in_array( GOD_SEO_BASENAME, $plugins, true ) ) {
			return;
		}

		self::clear_cache();
		$s = self::settings();
		if ( ! empty( $s['auto_refresh_baseline'] ) && class_exists( 'God_Seo_Security_Integrity' ) ) {
			God_Seo_Security_Integrity::save_file_baseline();
		}

		// "Update now" on the Plugins page runs through the AJAX skin, and WordPress then
		// downloads every pending translation (priority 20) into that same skin. A failed
		// translation download (wordpress.org often answers 403/404 to some hosts) is
		// reported as "update failed" for GOD Package although the update worked. Leave
		// translations to WordPress's own schedule and the Updates screen for this request.
		if ( class_exists( 'WP_Ajax_Upgrader_Skin' ) && is_object( $upgrader ) && isset( $upgrader->skin ) && $upgrader->skin instanceof WP_Ajax_Upgrader_Skin ) {
			add_filter( 'async_update_translation', '__return_false', 99 );
		}
	}

	/**
	 * Honor opt-in WordPress background auto-update setting for GOD Plugins.
	 *
	 * @param bool|null $update Existing decision.
	 * @param object    $item   Plugin update item.
	 * @return bool|null
	 */
	public static function filter_auto_update( $update, $item ) {
		if ( is_object( $item ) && ! empty( $item->plugin ) && GOD_SEO_BASENAME === $item->plugin ) {
			$s = self::settings();
			return ! empty( $s['auto_update'] );
		}
		return $update;
	}

	/* ==================================================================
	 * Dedicated Admin Updates Page (`GOD Plugins → بروزرسانی و گیت‌هاب`)
	 * ================================================================== */

	/**
	 * Build Growth Hub report for `tab=updates` (`admin.php?page=god-seo-updates`).
	 *
	 * @return array
	 */
	public static function report() {
		$s       = self::settings();
		$data    = self::fetch_releases( false );
		$latest  = ! empty( $data['latest'] ) ? $data['latest'] : null;
		$has_new = ( is_array( $latest ) && version_compare( $latest['version'], GOD_SEO_VERSION, '>' ) );

		$r = new God_Seo_Growth_Report(
			'بروزرسانی خودکار افزونه (متصل به GitHub Releases)',
			'بررسی لحظه‌ای آخرین نسخه رسمی روی گیت‌هاب، راستی‌آزمایی امضای SHA-256 و بروزرسانی یک‌کلیکی بدون نیاز به آپلود دستی فایل ZIP.'
		);

		$r->kpi( 'نسخه فعلی نصب‌شده', 'v' . GOD_SEO_VERSION, 'brand' );
		$r->kpi( 'آخرین نسخه گیت‌هاب', $latest ? 'v' . $latest['version'] : 'نامشخص', $latest ? ( $has_new ? 'warn' : 'good' ) : 'bad' );
		$r->kpi( 'وضعیت بروزرسانی', ! empty( $data['error'] ) ? 'خطای اتصال' : ( $has_new ? 'نسخه جدید آماده' : 'کاملاً به‌روز' ), ! empty( $data['error'] ) ? 'bad' : ( $has_new ? 'warn' : 'good' ) );
		$r->kpi( 'راستی‌آزمایی SHA-256', ! empty( $s['verify_checksum'] ) ? 'فعال' : 'خاموش', ! empty( $s['verify_checksum'] ) ? 'good' : 'warn' );

		// Raw URL (not wp_nonce_url(), which HTML-escapes "&" to "&amp;"): the report
		// escapes it once on output, a second escape broke the plugin/_wpnonce args.
		$upgrade_url = add_query_arg(
			array(
				'action'   => 'upgrade-plugin',
				'plugin'   => rawurlencode( GOD_SEO_BASENAME ),
				'_wpnonce' => wp_create_nonce( 'upgrade-plugin_' . GOD_SEO_BASENAME ),
			),
			self_admin_url( 'update.php' )
		);
		$buttons = array();
		if ( $has_new ) {
			$buttons[] = array(
				'label'   => 'بروزرسانی خودکار به نسخه v' . $latest['version'],
				'url'     => $upgrade_url,
				'primary' => true,
			);
		}
		$buttons[] = array(
			'label'   => 'بررسی مجدد نسخه جدید در گیت‌هاب',
			'action'  => 'updater_check',
			'primary' => ! $has_new,
		);
		$buttons[] = array(
			'label'  => 'مشاهده مخزن و ریلیزها در گیت‌هاب',
			'url'    => 'https://github.com/' . $s['repo'] . '/releases',
			'target' => '_blank',
		);
		$r->actions( $buttons );

		$checks = array();
		$checks[] = God_Seo_Growth_Report::check(
			! empty( $data['ok'] ) ? 'pass' : 'fail',
			'اتصال به GitHub Releases API (' . $s['repo'] . ')',
			! empty( $data['ok'] ) ? sprintf( 'متصل — آخرین بررسی: %s (%d ریلیز دریافت شد).', wp_date( 'Y-m-d H:i', (int) $data['checked_at'] ), count( $data['releases'] ) ) : (string) $data['error'],
			'از اتصال خروجی HTTPS سرور به api.github.com مطمئن شوید یا در صورت محدودیت نرخ، توکن اختیاری گیت‌هاب ثبت کنید.',
			array( 'priority' => 'high', 'action' => array( 'label' => 'بررسی مجدد', 'action' => 'updater_check' ) )
		);
		$checks[] = God_Seo_Growth_Report::check(
			$has_new ? 'warn' : 'pass',
			'وضعیت نسخه نصب‌شده نسبت به گیت‌هاب',
			$has_new ? sprintf( 'نسخه جدید v%s روی گیت‌هاب منتشر شده است (نسخه فعلی شما: v%s).', $latest['version'], GOD_SEO_VERSION ) : sprintf( 'شما آخرین نسخه موجود (v%s) را اجرا می‌کنید.', GOD_SEO_VERSION ),
			$has_new ? 'دکمه «بروزرسانی خودکار» بالا یا دکمه بروزرسانی در صفحه افزونه‌ها را بزنید.' : '',
			array( 'priority' => 'very_high' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			! empty( $s['verify_checksum'] ) ? 'pass' : 'warn',
			'راستی‌آزمایی امنیتی امضای SHA-256 پکیج قبل از نصب',
			! empty( $s['verify_checksum'] ) ? 'پیش از استخراج ZIP، هش SHA-256 با فایل رسمی god-seo.zip.sha256 گیت‌هاب تطبیق داده می‌شود.' : 'راستی‌آزمایی SHA-256 خاموش است (توصیه می‌شود روشن نگه دارید).',
			'در فرم تنظیمات زیر گزینه بررسی امضای SHA-256 را فعال کنید.',
			array( 'priority' => 'high' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			wp_is_writable( GOD_SEO_PATH ) ? 'pass' : 'warn',
			'دسترسی نوشتن پوشه افزونه (' . dirname( GOD_SEO_BASENAME ) . ')',
			wp_is_writable( GOD_SEO_PATH ) ? 'پوشه افزونه قابل نوشتن است و بروزرسانی یک‌کلیکی وردپرس بدون نیاز به FTP انجام می‌شود.' : 'پوشه افزونه مستقیم قابل نوشتن نیست؛ وردپرس هنگام بروزرسانی اطلاعات FTP/SSH می‌پرسد.',
			'در صورت نیاز مالکیت پوشه wp-content/plugins/' . dirname( GOD_SEO_BASENAME ) . ' را بررسی کنید.',
			array( 'priority' => 'medium' )
		);
		$r->checks( 'وضعیت سیستم بروزرسانی خودکار', $checks );

		if ( $latest && '' !== trim( (string) $latest['body'] ) ) {
			$sha_line = ! empty( $latest['sha256_url'] ) ? "\n\nفایل امضای SHA-256 رسمی: متصل و آماده راستی‌آزمایی" : '';
			$r->output(
				'تغییرات آخرین نسخه گیت‌هاب (' . $latest['name'] . ')',
				trim( (string) $latest['body'] ) . $sha_line
			);
		}

		$rel_rows = array();
		foreach ( array_slice( (array) $data['releases'], 0, 8 ) as $rel ) {
			$is_cur     = version_compare( $rel['version'], GOD_SEO_VERSION, '==' );
			$is_newer   = version_compare( $rel['version'], GOD_SEO_VERSION, '>' );
			$state_txt  = $is_cur ? 'نسخه فعلی شما' : ( $is_newer ? 'جدیدتر' : 'قدیمی‌تر' );
			$state_tone = $is_cur ? 'good' : ( $is_newer ? 'warn' : 'neutral' );
			$size_kb    = ! empty( $rel['package_size'] ) ? number_format_i18n( round( $rel['package_size'] / 1024 ) ) . ' KB' : 'Source ZIP';
			$rel_rows[] = array(
				'tag'     => God_Seo_Growth_Report::link( $rel['tag'], $rel['html_url'] ),
				'title'   => mb_substr( (string) $rel['name'], 0, 70, 'UTF-8' ),
				'channel' => God_Seo_Growth_Report::badge( ! empty( $rel['prerelease'] ) ? 'آزمایشی' : 'پایدار', ! empty( $rel['prerelease'] ) ? 'warn' : 'good' ),
				'state'   => God_Seo_Growth_Report::badge( $state_txt, $state_tone ),
				'size'    => $size_kb,
				'date'    => substr( (string) $rel['published_at'], 0, 10 ) ?: '—',
			);
		}
		$r->table(
			'تاریخچه نسخه‌های منتشرشده روی گیت‌هاب',
			array( 'tag' => 'نسخه', 'title' => 'عنوان ریلیز', 'channel' => 'کانال', 'state' => 'تطابق', 'size' => 'حجم بسته', 'date' => 'تاریخ انتشار' ),
			$rel_rows,
			'هنوز هیچ ریلیزی از گیت‌هاب دریافت نشده است.'
		);

		$r->form(
			'تنظیمات اتصال به گیت‌هاب و بروزرسانی خودکار',
			'updater_save',
			array(
				array( 'name' => 'repo', 'label' => 'مخزن گیت‌هاب (owner/repo)', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['repo'], 'placeholder' => self::DEFAULT_REPO ),
				array(
					'name'    => 'channel',
					'label'   => 'کانال دریافت نسخه‌ها',
					'type'    => 'select',
					'value'   => $s['channel'],
					'options' => array(
						'stable'     => 'فقط نسخه‌های پایدار (Stable Releases — پیشنهادی)',
						'prerelease' => 'شامل نسخه‌های آزمایشی (Pre-releases / Beta)',
					),
				),
				array( 'name' => 'verify_checksum', 'label' => 'بررسی اجباری امضای SHA-256 بسته دانلودشده پیش از نصب (ضد دستکاری)', 'type' => 'checkbox', 'value' => $s['verify_checksum'] ),
				array( 'name' => 'auto_refresh_baseline', 'label' => 'تازه‌سازی خودکار اثر انگشت امنیتی فایل‌ها (GOD Security SHA-256) پس از هر بروزرسانی', 'type' => 'checkbox', 'value' => $s['auto_refresh_baseline'] ),
				array( 'name' => 'auto_update', 'label' => 'فعال‌سازی بروزرسانی خودکار پس‌زمینه توسط کران وردپرس (Auto-Updates)', 'type' => 'checkbox', 'value' => $s['auto_update'] ),
				array( 'name' => 'token', 'label' => 'توکن اختیاری GitHub (فقط برای مخزن خصوصی یا افزایش سقف درخواست — ' . ( '' !== (string) $s['token'] ? 'ثبت‌شده' : 'ثبت‌نشده' ) . ')', 'type' => 'password', 'dir' => 'ltr', 'value' => '', 'placeholder' => '' !== (string) $s['token'] ? '•••••••• (برای حفظ توکن فعلی خالی بگذارید)' : 'ghp_...' ),
				array( 'name' => 'clear_token', 'label' => 'حذف توکن ذخیره‌شده گیت‌هاب', 'type' => 'checkbox', 'value' => 0 ),
			),
			'ذخیره تنظیمات بروزرسانی'
		);

		return $r->to_array();
	}

	/**
	 * Handle Growth Hub REST/AJAX actions (`updater_check`, `updater_save`).
	 *
	 * @param string $action Action key.
	 * @param array  $args   Payload args.
	 * @return array|null
	 */
	public static function handle_action( $action, $args ) {
		if ( 'updater_check' === $action ) {
			$data = self::fetch_releases( true );
			delete_site_transient( 'update_plugins' );
			wp_update_plugins();
			if ( empty( $data['ok'] ) ) {
				return array( 'ok' => false, 'refresh' => true, 'message' => (string) $data['error'] );
			}
			$latest = $data['latest'];
			if ( $latest && version_compare( $latest['version'], GOD_SEO_VERSION, '>' ) ) {
				return array(
					'ok'      => true,
					'refresh' => true,
					'message' => sprintf( 'نسخه جدید v%s روی گیت‌هاب پیدا شد! اکنون می‌توانید با دکمه «بروزرسانی خودکار» نصب کنید.', $latest['version'] ),
				);
			}
			return array(
				'ok'      => true,
				'refresh' => true,
				'message' => sprintf( 'بررسی انجام شد — نسخه فعلی شما (v%s) کاملاً به‌روز است.', GOD_SEO_VERSION ),
			);
		}

		if ( 'updater_save' === $action ) {
			$res            = self::save_settings( $args );
			$res['refresh'] = true;
			return $res;
		}

		return null;
	}
}
