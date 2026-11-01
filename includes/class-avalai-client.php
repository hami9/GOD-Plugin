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
	 * Check AvalAI user wallet credit & API key validity.
	 *
	 * @param string $api_key Optional API key override for live test before saving.
	 * @return array
	 */
	public function check_credit( $api_key = '' ) {
		$settings = $this->get_settings();
		$key      = ! empty( $api_key ) ? trim( $api_key ) : trim( $settings['api_key'] );

		if ( empty( $key ) ) {
			return array(
				'connected' => false,
				'message'   => 'کلید API اول هوش مصنوعی (AvalAI) هنوز وارد نشده است.',
				'credit'    => null,
			);
		}

		$response = wp_remote_get(
			self::CREDIT_URL,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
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

		// Fallback check against /v1/models if custom OpenAI-compatible endpoint is used.
		$base_url = rtrim( $settings['base_url'], '/' );
		$mod_res  = wp_remote_get(
			$base_url . '/models',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( ! is_wp_error( $mod_res ) && 200 === (int) wp_remote_retrieve_response_code( $mod_res ) ) {
			return array(
				'connected' => true,
				'message'   => 'کلید API معتبر است و به سرور هوش مصنوعی متصل شدید.',
				'credit'    => array( 'status' => 'active' ),
			);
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
	 * @param int    $max_tokens    Optional output cap (0 = provider default).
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
				'error'    => 'کلید API اول هوش مصنوعی (AvalAI) تنظیم نشده است. لطفاً از بخش «هوش مصنوعی AvalAI» کلید خود را وارد کنید.',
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
		if ( $max_tokens > 0 ) {
			$payload['max_tokens'] = (int) $max_tokens;
		}

		$response = wp_remote_post(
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
			return array(
				'success'  => false,
				'content'  => '',
				'data'     => null,
				'model'    => $use_mod,
				'fallback' => false,
				'error'    => $response->get_error_message(),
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
