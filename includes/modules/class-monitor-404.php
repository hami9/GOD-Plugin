<?php
/**
 * Module: 404 Monitor (مانیتور خطاهای ۴۰۴ با قابلیت تبدیل ۱ کلیکی به ریدایرکت ۳۰۱).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Monitor_404 {

	/** Browser/devtools asset requests that are never a site problem (matched on the path, without the query). */
	const STATIC_NOISE_RX = '/\.(?:map|ico|woff2?)$/i';

	/** Paths scanners guess. Only exact paths, so e.g. /backup-charger stays a real error. */
	const PROBE_RX = '#^/(?:(?:19|20)\d{2}|backups?|bak|bac|bk|bc|back|old|old-?(?:site|website|wp)|new-?site|main|www|site\d?|sites|sito|sitio|website|demo|dev|test|tests|testing|tmp|temp|staging|beta|wp|wordpress|wp1|wp2|v\d|blog\d|cms|administrator|phpmyadmin|pma|ads\.txt|app-ads\.txt|ai\.txt|sellers\.json|xmlrpc\.php)/?$|(?:^|/)\.(?:env|git|svn|aws|ssh|vscode|ds_store|htaccess|htpasswd)|/wp-config\.|/(?:phpinfo|info|test|cache)\.php$|/wlwmanifest\.xml$|\.(?:sql|bak|swp)$#i';

	/** Ordinary section names: a scanner only when the request also names itself as its referrer. */
	const FORGED_PROBE_RX = '#^/(?:new|news|en|press|media|store|content|portal|home|web|blog|shop)/?$#i';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'log_404_request' ), 99 );
	}

	/**
	 * Log 404 error requests into {$wpdb->prefix}god_seo_404_logs.
	 */
	public function log_404_request() {
		if ( ! is_404() || is_admin() || God_Seo_Link_Genius::is_own_audit_request() ) {
			return;
		}

		$raw_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) )
			? trim( wp_strip_all_tags( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) )
			: '';
		if ( '' === $raw_uri ) {
			return;
		}
		$uri = mb_substr( $raw_uri, 0, 250, 'UTF-8' );

		// Ignore static asset noise like browser favicon or source maps.
		if ( self::is_static_noise( $uri ) ) {
			return;
		}

		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_hash = ! empty( $ip ) ? substr( hash( 'sha256', $ip . wp_salt() ), 0, 16 ) : '';
		$now_gmt = gmdate( 'Y-m-d H:i:s' );

		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_404_logs';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, hits, referer FROM {$wpdb->prefix}god_seo_404_logs WHERE uri = %s LIMIT 1", $uri ),
			ARRAY_A
		);

		if ( $existing ) {
			$data = array(
				'hits'        => ( (int) $existing['hits'] ) + 1,
				'user_agent'  => mb_substr( $ua, 0, 250, 'UTF-8' ),
				'accessed_at' => $now_gmt,
			);
			// A visit without a source page must not erase the page we know links here.
			if ( '' !== self::source_page( $uri, $referer ) || '' === self::source_page( $uri, $existing['referer'] ) ) {
				$data['referer'] = mb_substr( $referer, 0, 250, 'UTF-8' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, $data, array( 'id' => (int) $existing['id'] ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$table,
				array(
					'uri'         => $uri,
					'hits'        => 1,
					'referer'     => mb_substr( $referer, 0, 250, 'UTF-8' ),
					'user_agent'  => mb_substr( $ua, 0, 250, 'UTF-8' ),
					'ip_hash'     => $ip_hash,
					'created_at'  => $now_gmt,
					'accessed_at' => $now_gmt,
				)
			);

			// Cap 404 logs table at 1000 rows and drop rows older than the retention window (default 90 days).
			if ( 1 === wp_rand( 1, 20 ) ) {
				self::prune_old();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_404_logs" );
				if ( $total > 1000 ) {
					$excess = $total - 1000;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_404_logs ORDER BY accessed_at ASC LIMIT %d", $excess ) );
				}
			}
		}
	}

	/**
	 * Path of a logged URI, without the query string.
	 *
	 * @param string $uri Logged URI.
	 * @return string
	 */
	private static function path_of( $uri ) {
		return (string) strtok( (string) $uri, '?#' );
	}

	/**
	 * Source maps, favicons and fonts: requested by tools and browsers, never by readers.
	 *
	 * @param string $uri Logged URI.
	 * @return bool
	 */
	public static function is_static_noise( $uri ) {
		return 1 === preg_match( self::STATIC_NOISE_RX, self::path_of( $uri ) );
	}

	/**
	 * The page that links to a logged address, or '' when the referrer names none: scanners send the
	 * requested address itself, or a bare "http://www.google.com" (browsers always send a path).
	 *
	 * @param string $uri     Logged URI.
	 * @param string $referer Logged referrer.
	 * @return string
	 */
	public static function source_page( $uri, $referer ) {
		$ref = wp_parse_url( (string) $referer );
		if ( empty( $ref['host'] ) || empty( $ref['path'] ) ) {
			return '';
		}
		$ref_uri = $ref['path'] . ( isset( $ref['query'] ) ? '?' . $ref['query'] : '' );
		$uri     = (string) $uri;
		// The log keeps 250 characters of each: compare a cut address up to its cut, a complete one in full.
		$len = min( strlen( $uri ), strlen( $ref_uri ) );
		if ( ( mb_strlen( $uri, 'UTF-8' ) >= 250 && strlen( $uri ) === $len ) || ( mb_strlen( $referer, 'UTF-8' ) >= 250 && strlen( $ref_uri ) === $len ) ) {
			$uri     = substr( $uri, 0, $len );
			$ref_uri = substr( $ref_uri, 0, $len );
		}
		$norm    = function ( $u ) {
			$parts = explode( '?', rawurldecode( (string) $u ), 2 );
			return mb_strtolower( rtrim( $parts[0], '/' ) . ( isset( $parts[1] ) ? '?' . $parts[1] : '' ), 'UTF-8' );
		};
		return ( God_Seo_Http_Policy::is_own_host( $ref['host'] ) && $norm( $ref_uri ) === $norm( $uri ) ) ? '' : (string) $referer;
	}

	/**
	 * Is this log row a scanner guessing paths? A row somebody links to (own page, Google, backlink) never is.
	 *
	 * @param string $uri     Logged URI.
	 * @param string $referer Logged referrer.
	 * @return bool
	 */
	public static function is_probe( $uri, $referer = '' ) {
		if ( '' !== self::source_page( $uri, $referer ) ) {
			return false;
		}
		$path = self::path_of( $uri );
		return 1 === preg_match( self::PROBE_RX, $path )
			|| ( '' !== (string) $referer && 1 === preg_match( self::FORGED_PROBE_RX, $path ) );
	}

	/**
	 * Read the log: real errors or scanner probes, sorted and paged.
	 *
	 * @param array $args view (real|bot), sort (recent|hits), page, per_page, since (GMT MySQL datetime).
	 * @return array rows, total, page, pages, counts (real, bot).
	 */
	public static function query_logs( $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'view'     => 'real',
				'sort'     => 'recent',
				'page'     => 1,
				'per_page' => 50,
				'since'    => '1970-01-01 00:00:00',
			)
		);
		// The log is capped near 1000 rows (see log_404_request), so sorting out noise in PHP is cheap.
		$order = 'hits' === $args['sort'] ? 'hits DESC, accessed_at DESC, id DESC' : 'accessed_at DESC, id DESC';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$all    = $wpdb->get_results( $wpdb->prepare( "SELECT id, uri, hits, referer, accessed_at FROM {$wpdb->prefix}god_seo_404_logs WHERE accessed_at >= %s ORDER BY {$order} LIMIT 5000", $args['since'] ), ARRAY_A );
		$groups = array(
			'real' => array(),
			'bot'  => array(),
		);
		foreach ( (array) $all as $row ) {
			if ( ! self::is_static_noise( $row['uri'] ) ) {
				$group              = self::is_probe( $row['uri'], $row['referer'] ) ? 'bot' : 'real';
				$row['referer']     = self::source_page( $row['uri'], $row['referer'] );
				$groups[ $group ][] = $row;
			}
		}
		$rows     = $groups[ 'bot' === $args['view'] ? 'bot' : 'real' ];
		$per_page = max( 1, (int) $args['per_page'] );
		$pages    = max( 1, (int) ceil( count( $rows ) / $per_page ) );
		$page     = min( $pages, max( 1, (int) $args['page'] ) );
		return array(
			'rows'   => array_slice( $rows, ( $page - 1 ) * $per_page, $per_page ),
			'total'  => count( $rows ),
			'page'   => $page,
			'pages'  => $pages,
			'counts' => array(
				'real' => count( $groups['real'] ),
				'bot'  => count( $groups['bot'] ),
			),
		);
	}

	/**
	 * Delete source-map/font rows that versions before 2.7.10 logged (the ?ver= query hid them from the filter).
	 */
	public static function prune_noise() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT id, uri FROM {$wpdb->prefix}god_seo_404_logs", ARRAY_A );
		$ids  = array();
		foreach ( (array) $rows as $row ) {
			if ( self::is_static_noise( $row['uri'] ) ) {
				$ids[] = (int) $row['id'];
			}
		}
		if ( $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- integers only.
			$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_404_logs WHERE id IN (" . implode( ',', $ids ) . ')' );
		}
	}

	/**
	 * Time-based retention for the 404 log (IP hashes, referrers, user agents).
	 *
	 * @param string $table Unused legacy parameter kept for backward compatibility.
	 * @return int|false Rows deleted.
	 */
	public static function prune_old( $table = '' ) {
		global $wpdb;
		$days = (int) apply_filters( 'god_seo_404_retention_days', 90 );
		if ( $days < 1 ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_404_logs WHERE accessed_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
}
