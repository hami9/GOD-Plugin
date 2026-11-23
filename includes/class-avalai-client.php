<?php
/**
 * Native AvalAI (avalai.ir) & OpenAI-Compatible API Client for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Avalai_Client {

	/**
	 * Default AvalAI API base URL.
	 */
	const DEFAULT_BASE_URL = 'https://api.avalai.ir/v1';

	/**
	 * Default AvalAI Billing/User credit URL.
	 */
	const CREDIT_URL = 'https://api.avalai.ir/user/v1/credit';

	/**
	 * Output-token cap applied when the caller does not pass one.
	 */
	const DEFAULT_MAX_TOKENS = 1200;

	/**
	 * Get configured AI settings.
	 *
	 * @return array
	 */
	public function get_settings() {
		$defaults = array(
			'provider'       => 'avalai',
			'base_url'       => self::DEFAULT_BASE_URL,
			'api_key'        => '',
			'default_model'  => 'gpt-4o-mini',
			'analysis_model' => 'gemini-2.5-flash',
			'language'       => 'fa_IR',
			'country'        => 'IR',
			'brand_name'     => get_bloginfo( 'name' ),
			'brand_domain'   => wp_parse_url( home_url(), PHP_URL_HOST ),
			'competitors'    => '',
			'tone'           => 'professional_persian',
			'temperature'    => 0.6,
		);
		$saved = get_option( 'god_seo_ai', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Return curated list of popular models supported on AvalAI.
	 *
	 * @return array
	 */
	public function get_supported_models() {
		return array(
			'gpt-4o-mini'              => 'OpenAI GPT-4o Mini (سریع و اقتصادی - پیشنهادی AvalAI)',
			'gpt-4o'                   => 'OpenAI GPT-4o (دقت فوق‌العاده برای تولید محتوا و سئو)',
			'gemini-2.5-flash'         => 'Google Gemini 2.5 Flash (فوق‌سریع برای تحلیل GEO و کلمات کلیدی)',
			'gemini-2.5-pro'           => 'Google Gemini 2.5 Pro (تحلیل عمیق رقبا و اسکیما)',
			'claude-3-5-sonnet-latest' => 'Anthropic Claude 3.5 Sonnet (بهترین قلم فارسی و نگارش طبیعی)',
			'deepseek-chat'            => 'DeepSeek V3 Chat (بسیار مقرون‌به‌صرفه برای عملیات دسته‌جمعی)',
			'deepseek-reasoner'        => 'DeepSeek R1 Reasoner (استدلال پیشرفته استراتژی سئو)',
		);
	}

	/**
	 * Policy for AI endpoint requests: https, public host, never this site.
	 *
	 * @return array
	 */
	private function endpoint_policy() {
		return array(
			'allow_self'    => false,
			'require_https' => (bool) apply_filters( 'god_seo_ai_endpoint_require_https', true ),
		);
	}

	/**
	 * Validate and perform a request to an AI endpoint. Never follows redirects
	 * (the Authorization header must not travel to another host).
	 *
	 * @param string $method GET|POST.
	 * @param string $url    Full URL.
	 * @param array  $args   Request args.
	 * @return array|WP_Error
	 */
	private function remote( $method, $url, $args ) {
		$ok = God_Seo_Http_Policy::validate_ai_endpoint( $url );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$args['method']      = $method;
		$args['redirection'] = 0;
		return God_Seo_Http_Policy::request( $url, $args, $this->endpoint_policy() );
	}

	/**
	 * Is the given base URL the AvalAI service itself?
	 *
	 * @param string $base_url Base URL.
	 * @return bool
	 */
	private function is_avalai_base( $base_url ) {
		$host = wp_parse_url( (string) $base_url, PHP_URL_HOST );
		return is_string( $host ) && 'api.avalai.ir' === strtolower( $host );
	}

	/**
	 * Check AI provider key validity (and AvalAI wallet credit when AvalAI is the provider).
	 *
	 * @param string $api_key  Optional API key override for a live test (never saved here).
	 * @param string $base_url Optional base URL override for a live test (never saved here).
	 * @return array
	 */
	public function check_credit( $api_key = '', $base_url = '' ) {
		$settings = $this->get_settings();
		$key      = ! empty( $api_key ) ? trim( $api_key ) : trim( $settings['api_key'] );
		$base_url = rtrim( ! empty( $base_url ) ? $base_url : ( ! empty( $settings['base_url'] ) ? $settings['base_url'] : self::DEFAULT_BASE_URL ), '/' );

		if ( empty( $key ) ) {
			return array(
				'connected' => false,
				'message'   => 'کلید API اول هوش مصنوعی (AvalAI) هنوز وارد نشده است.',
				'credit'    => null,
			);
		}

		$ok = God_Seo_Http_Policy::validate_ai_endpoint( $base_url );
		if ( is_wp_error( $ok ) ) {
			return array(
				'connected' => false,
				'message'   => 'آدرس سرور API مجاز نیست: ' . $ok->get_error_message(),
				'credit'    => null,
			);
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Accept'        => 'application/json',
		);
		$code    = 0;
		$body    = null;

		// The fixed AvalAI credit endpoint only ever receives a key meant for AvalAI.
		if ( $this->is_avalai_base( $base_url ) ) {
			$response = $this->remote(
				'GET',
				self::CREDIT_URL,
				array(
					'timeout' => 15,
					'headers' => $headers,
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'connected' => false,
					'message'   => 'خطا در برقراری ارتباط با سرور AvalAI: ' . $response->get_error_message(),
					'credit'    => null,
				);
			}

			$code = wp_remote_retrieve_response_code( $response );
			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( 200 === (int) $code && is_array( $body ) ) {
				return array(
					'connected' => true,
					'message'   => 'اتصال به AvalAI با موفقیت برقرار شد.',
					'credit'    => $body,
				);
			}
			if ( in_array( (int) $code, array( 401, 403 ), true ) ) {
				return array(
					'connected' => false,
					'message'   => isset( $body['error']['message'] ) ? $body['error']['message'] : 'کلید API نامعتبر است یا دسترسی رد شد (کد ' . $code . ').',
					'credit'    => null,
				);
			}
		}

		// Provider-neutral check against {base}/models.
		$mod_res = $this->remote(
			'GET',
			$base_url . '/models',
			array(
				'timeout' => 15,
				'headers' => $headers,
			)
		);

		if ( is_wp_error( $mod_res ) ) {
			return array(
				'connected' => false,
				'message'   => 'خطا در برقراری ارتباط با سرور هوش مصنوعی: ' . $mod_res->get_error_message(),
				'credit'    => null,
			);
		}

		if ( 200 === (int) wp_remote_retrieve_response_code( $mod_res ) ) {
			return array(
				'connected' => true,
				'message'   => 'کلید API معتبر است و به سرور هوش مصنوعی متصل شدید.',
				'credit'    => array( 'status' => 'active' ),
			);
		}

		if ( ! $code ) {
			$code = (int) wp_remote_retrieve_response_code( $mod_res );
		}
		$mod_body = json_decode( wp_remote_retrieve_body( $mod_res ), true );
		if ( ! is_array( $body ) && is_array( $mod_body ) ) {
			$body = $mod_body;
		}

		return array(
			'connected' => false,
			'message'   => isset( $body['error']['message'] ) ? $body['error']['message'] : 'کلید API نامعتبر است یا دسترسی رد شد (کد ' . $code . ').',
			'credit'    => null,
		);
	}

	/**
	 * Send a Chat Completion request to AvalAI (/v1/chat/completions).
	 *
	 * @param string $user_prompt   Main prompt instruction.
	 * @param string $system_prompt System persona instruction.
	 * @param string $model         Optional model override.
	 * @param bool   $json_mode     Whether to request structured JSON output.
	 * @param int    $max_tokens    Optional output cap (0 = DEFAULT_MAX_TOKENS).
	 * @return array{success:bool, content:string, data:mixed, model:string, fallback:bool, error:string}
	 */
	public function chat( $user_prompt, $system_prompt = '', $model = '', $json_mode = false, $max_tokens = 0 ) {
		$settings = $this->get_settings();
		$api_key  = trim( $settings['api_key'] );
		$base_url = rtrim( ! empty( $settings['base_url'] ) ? $settings['base_url'] : self::DEFAULT_BASE_URL, '/' );
		$use_mod  = ! empty( $model ) ? $model : $settings['default_model'];

		if ( empty( $system_prompt ) ) {
			$system_prompt = 'شما یک متخصص ارشد سئو (SEO)، بهینه‌سازی موتورهای هوش مصنوعی (GEO) و بازاریابی محتوا به زبان فارسی برای بازار ایران هستید. پاسخ‌های خود را دقیق، استاندارد، با رعایت اصول نگارش فارسی و نیم‌فاصله ارائه دهید.';
		}

		if ( empty( $api_key ) ) {
			return array(
				'success'  => false,
				'content'  => '',
				'data'     => null,
				'model'    => $use_mod,
				'fallback' => true,
				'pre_provider' => true,
				'error'    => 'کلید API اول هوش مصنوعی (AvalAI) تنظیم نشده است. لطفاً از بخش «هوش مصنوعی AvalAI» کلید خود را وارد کنید.',
			);
		}

		// Endpoint policy is checked before any slot is reserved (a blocked call is never metered).
		$endpoint_ok = God_Seo_Http_Policy::validate_ai_endpoint( $base_url . '/chat/completions' );
		if ( is_wp_error( $endpoint_ok ) ) {
			return array(
				'success'      => false,
				'content'      => '',
				'data'         => null,
				'model'        => $use_mod,
				'fallback'     => false,
				'error'        => $endpoint_ok->get_error_message(),
				'pre_provider' => true,
			);
		}

		// Shared daily request cap: atomic reservation (the Growth gateway reserves in ask()).
		if ( class_exists( 'God_Seo_Growth_Ai' ) && ! God_Seo_Growth_Ai::in_gateway() && ! God_Seo_Growth_Ai::reserve() ) {
			return array(
				'success'      => false,
				'content'      => '',
				'data'         => null,
				'model'        => $use_mod,
				'fallback'     => false,
				'error'        => 'سقف روزانه درخواست AI پر شده است؛ سقف را در «هوش مصنوعی و مصرف» تغییر دهید یا فردا تلاش کنید.',
				'pre_provider' => true,
			);
		}

		$payload = array(
			'model'       => $use_mod,
			'messages'    => array(
				array(
					'role'    => 'system',
					'content' => $system_prompt,
				),
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
			'temperature' => (float) $settings['temperature'],
		);

		if ( $json_mode ) {
			$payload['response_format'] = array( 'type' => 'json_object' );
		}
		$payload['max_tokens'] = $max_tokens > 0 ? (int) $max_tokens : self::DEFAULT_MAX_TOKENS;

		$response = $this->remote(
			'POST',
			$base_url . '/chat/completions',
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			// Refused by the outbound policy (DNS/private/unpinnable): the provider was
			// never contacted, so the reserved daily slot is given back.
			$never_sent = 0 === strpos( (string) $response->get_error_code(), 'god_seo_url_' );
			if ( $never_sent && class_exists( 'God_Seo_Growth_Ai' ) && ! God_Seo_Growth_Ai::in_gateway() ) {
				God_Seo_Growth_Ai::release();
			}
			return array(
				'success'      => false,
				'content'      => '',
				'data'         => null,
				'model'        => $use_mod,
				'fallback'     => false,
				'error'        => $response->get_error_message(),
				'pre_provider' => $never_sent,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$body = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || empty( $body['choices'][0]['message']['content'] ) ) {
			$err_msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'خطای سرور AvalAI (کد ' . $code . ')';
			return array(
				'success'  => false,
				'content'  => '',
				'data'     => null,
				'model'    => $use_mod,
				'fallback' => false,
				'error'    => $err_msg,
			);
		}

		// Count calls made outside the Growth gateway (which records its own usage).
		if ( class_exists( 'God_Seo_Growth_Ai' ) && ! God_Seo_Growth_Ai::in_gateway() ) {
			God_Seo_Growth_Ai::record_request( isset( $body['usage'] ) && is_array( $body['usage'] ) ? $body['usage'] : array() );
		}

		$content = trim( $body['choices'][0]['message']['content'] );
		$parsed  = null;

		if ( $json_mode ) {
			// Strip optional ```json ... ``` markdown wrappers before decoding.
			$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $content );
			$parsed     = json_decode( trim( $clean_json ), true );
		}

		return array(
			'success'  => true,
			'content'  => $content,
			'data'     => $parsed,
			'model'    => $use_mod,
			'fallback' => false,
			'error'    => '',
			'usage'    => isset( $body['usage'] ) && is_array( $body['usage'] ) ? $body['usage'] : array(),
		);
	}
}
