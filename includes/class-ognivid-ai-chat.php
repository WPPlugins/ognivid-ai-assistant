<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end widget + REST endpoints.
 *
 * Conversation state lives server-side (transient keyed by a random session id), so visitors
 * cannot inject assistant turns and Claude's thinking blocks are replayed unchanged.
 */
class Ognivid_AI_Chat {

	const NS          = 'ognivid-ai/v1';
	const SESSION_TTL = 7200; // 2 hours
	const TURNSTILE   = 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- server-side Turnstile verification API call, not an offloaded asset.

	/** True when the page contains the embedded chat (block or shortcode). */
	private static $embedded = false;

	public static function visible() {
		$o       = Ognivid_AI_Settings::get();
		$visible = ! ( empty( $o['enabled'] ) || is_admin() ) && ( empty( $o['test_mode'] ) || current_user_can( 'manage_options' ) );
		/**
		 * Filters whether the assistant is shown on the current page.
		 *
		 * @param bool $visible Visible.
		 */
		return (bool) apply_filters( 'ognivid_ai_widget_visible', $visible );
	}

	/** Whether Turnstile is configured. */
	public static function turnstile_on() {
		$o = Ognivid_AI_Settings::get();
		return '' !== $o['turnstile_site'] && '' !== $o['turnstile_secret'];
	}

	public static function enqueue() {
		if ( ! self::visible() ) {
			return;
		}
		$o       = Ognivid_AI_Settings::get();
		$privacy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		wp_enqueue_style( 'ognivid-ai-widget', OGNIVID_AI_URL . 'assets/widget.css', array(), OGNIVID_AI_VERSION );
		wp_enqueue_script( 'ognivid-ai-widget', OGNIVID_AI_URL . 'assets/widget.js', array(), OGNIVID_AI_VERSION, true );
		$cfg = array(
			'rest'      => esc_url_raw( rest_url( self::NS ) ),
			'position'  => $o['position'],
			'aiOn'      => Ognivid_AI_Provider::ready(),
			'services'  => array_values( array_merge( Ognivid_AI_Settings::services(), array( 'Other' ) ) ),
			'consent'   => ! empty( $o['require_consent'] ),
			'consentEn' => Ognivid_AI_Settings::consent_text( 'en' ),
			'consentId' => Ognivid_AI_Settings::consent_text( 'id' ),
			'privacy'   => $privacy ? esc_url_raw( $privacy ) : '',
			'turnstile' => self::turnstile_on() ? $o['turnstile_site'] : '',
			'maxChars' => (int) $o['max_chars'],
			'wa'       => preg_replace( '/\D+/', '', $o['whatsapp'] ),
			'test'     => ! empty( $o['test_mode'] ),
			'brand'    => $o['business_name'],
			'accent'   => $o['accent'],
			'helloEn'  => $o['greeting_en'],
			'helloId'  => $o['greeting_id'],
			// Only logged-in users get a REST nonce (needed for test mode); public cached pages never carry one.
			'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		);
		/**
		 * Filters the widget configuration passed to the browser.
		 *
		 * @param array $cfg Widget configuration.
		 */
		wp_localize_script( 'ognivid-ai-widget', 'ognividAiCfg', (array) apply_filters( 'ognivid_ai_widget_config', $cfg ) );
	}

	/** Floating widget root (skipped on pages with the embedded chat). */
	public static function render_root() {
		if ( self::visible() && ! self::$embedded ) {
			echo '<div id="oaa-root" data-no-translation></div>';
		}
	}

	/**
	 * Embedded chat: [ognivid_ai_assistant] shortcode and the OGNIVID AI Assistant block.
	 *
	 * @return string
	 */
	public static function render_embed() {
		if ( ! self::visible() ) {
			return '';
		}
		self::$embedded = true;
		if ( ! wp_script_is( 'ognivid-ai-widget', 'enqueued' ) ) {
			self::enqueue();
		}
		return '<div id="oaa-root" class="oaa-embed-root" data-oaa-inline="1" data-no-translation></div>';
	}

	/** Register the shortcode and block. */
	public static function register_embed() {
		add_shortcode( 'ognivid_ai_assistant', array( __CLASS__, 'render_embed' ) );
		if ( function_exists( 'register_block_type' ) ) {
			register_block_type( OGNIVID_AI_DIR . 'blocks/assistant', array( 'render_callback' => array( __CLASS__, 'render_embed' ) ) );
		}
	}

	/**
	 * Verify a Turnstile token (only when Turnstile is configured).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return bool
	 */
	private static function turnstile_ok( $req ) {
		if ( ! self::turnstile_on() ) {
			return true;
		}
		$token = sanitize_text_field( (string) $req->get_param( 'cf' ) );
		if ( '' === $token ) {
			return false;
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$res = wp_remote_post(
			self::TURNSTILE,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => Ognivid_AI_Settings::get( 'turnstile_secret' ),
					'response' => $token,
					'remoteip' => $ip,
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return true; // Do not lose leads when Cloudflare is unreachable; the other limits still apply.
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		return ! empty( $data['success'] );
	}

	/**
	 * Consent check (only when Settings → Privacy → Consent is on).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return bool
	 */
	private static function consent_ok( $req ) {
		return empty( Ognivid_AI_Settings::get( 'require_consent' ) ) || '1' === (string) $req->get_param( 'consent' );
	}

	public static function routes() {
		register_rest_route( self::NS, '/chat', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'chat' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/form', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'form' ), 'permission_callback' => '__return_true' ) );
	}

	/* ---------- helpers ---------- */

	private static function ip_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		return substr( hash( 'sha256', $ip . get_option( 'ognivid_ai_salt', 'ognivid-ai' ) ), 0, 20 );
	}

	/** Increment a counter; return the new value. */
	private static function bump( $key, $ttl ) {
		$v = (int) get_transient( $key ) + 1;
		set_transient( $key, $v, $ttl );
		return $v;
	}

	/** Reject requests that clearly don't come from this site. */
	private static function same_origin() {
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$host = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER[ $h ] ) ), PHP_URL_HOST );
				return $host === $site;
			}
		}
		return false;
	}

	private static function lang( $req ) {
		return 'id' === $req->get_param( 'lang' ) ? 'id' : 'en';
	}

	private static function msg( $lang, $key ) {
		$m = array(
			'en' => array(
				'limit'   => 'You have reached the message limit for now. You can still send us your request with the short form below.',
				'busy'    => 'Our AI assistant is not available right now. Please use the short form below and we will get back to you.',
				'refusal' => 'Sorry, I can\'t help with that here. If you have a project in mind, tell me about it, or use the short form below.',
				'done'    => 'Thank you, %1$s! Your project brief (ref. %2$s) has been sent to the %4$s team. We will contact you at %3$s, usually within 1-2 business days.',
				'email'   => 'That email address doesn\'t look valid. Could you check it?',
				'closed'  => 'This conversation is complete. Start a new chat if you want to send another request.',
				'spam'    => 'Something went wrong. Please try again.',
				'consent' => 'Please tick the consent box first.',
				'verify'  => 'Please complete the security check and try again.',
			),
			'id' => array(
				'limit'   => 'Batas pesan untuk saat ini sudah tercapai. Anda tetap bisa mengirim permintaan lewat formulir singkat di bawah.',
				'busy'    => 'Asisten AI kami sedang tidak tersedia. Silakan isi formulir singkat di bawah dan kami akan menghubungi Anda.',
				'refusal' => 'Maaf, saya tidak bisa membantu hal tersebut di sini. Jika Anda punya rencana proyek, ceritakan kepada saya, atau gunakan formulir singkat di bawah.',
				'done'    => 'Terima kasih, %1$s! Project brief Anda (ref. %2$s) sudah terkirim ke tim %4$s. Kami akan menghubungi Anda di %3$s, biasanya dalam 1-2 hari kerja.',
				'email'   => 'Alamat email tersebut sepertinya tidak valid. Bisa dicek kembali?',
				'closed'  => 'Percakapan ini sudah selesai. Mulai chat baru jika ingin mengirim permintaan lain.',
				'spam'    => 'Terjadi kesalahan. Silakan coba lagi.',
				'consent' => 'Mohon centang kotak persetujuan terlebih dahulu.',
				'verify'  => 'Mohon selesaikan pemeriksaan keamanan lalu coba lagi.',
			),
		);
		return $m[ $lang ][ $key ];
	}

	private static function fallback( $lang, $key, $sid = '' ) {
		return new WP_REST_Response( array( 'sid' => $sid, 'reply' => self::msg( $lang, $key ), 'mode' => 'form', 'done' => false ), 200 );
	}

	private static function transcript( $s ) {
		$lines = array();
		foreach ( $s['log'] as $l ) {
			$lines[] = ( 'user' === $l[0] ? 'Customer: ' : 'Assistant: ' ) . $l[1];
		}
		return implode( "\n\n", $lines );
	}

	/* ---------- endpoints ---------- */

	public static function chat( WP_REST_Request $req ) {
		$o    = Ognivid_AI_Settings::get();
		$lang = self::lang( $req );
		if ( ! self::same_origin() ) {
			return new WP_REST_Response( array( 'error' => 'origin' ), 403 );
		}
		if ( ! self::visible_for_rest() ) {
			return new WP_REST_Response( array( 'error' => 'disabled' ), 403 );
		}
		$text = trim( sanitize_textarea_field( (string) $req->get_param( 'message' ) ) );
		$sid  = preg_replace( '/[^A-Za-z0-9]/', '', (string) $req->get_param( 'sid' ) );
		if ( '' === $text ) {
			return new WP_REST_Response( array( 'error' => 'empty' ), 400 );
		}
		$text = mb_substr( $text, 0, (int) $o['max_chars'] );

		if ( ! Ognivid_AI_Provider::ready() ) {
			return self::fallback( $lang, 'busy', $sid );
		}
		if ( self::bump( 'ognivid_ai_ip_' . self::ip_key() . '_' . gmdate( 'YmdH' ), HOUR_IN_SECONDS ) > (int) $o['hourly_per_ip'] ) {
			return self::fallback( $lang, 'limit', $sid );
		}

		$s = $sid ? get_transient( 'ognivid_ai_s_' . $sid ) : false;
		if ( ! is_array( $s ) || $s['provider'] !== $o['provider'] ) {
			// New conversation: consent and Turnstile are checked once per conversation.
			if ( ! self::consent_ok( $req ) ) {
				return new WP_REST_Response( array( 'sid' => '', 'reply' => self::msg( $lang, 'consent' ), 'mode' => 'chat', 'done' => false, 'need' => 'consent' ), 200 );
			}
			if ( ! self::turnstile_ok( $req ) ) {
				return new WP_REST_Response( array( 'sid' => '', 'reply' => self::msg( $lang, 'verify' ), 'mode' => 'chat', 'done' => false, 'need' => 'verify' ), 200 );
			}
			$daily = (int) get_transient( 'ognivid_ai_daily_' . wp_date( 'Ymd' ) );
			if ( $daily >= (int) $o['daily_sessions'] ) {
				return self::fallback( $lang, 'limit' );
			}
			set_transient( 'ognivid_ai_daily_' . wp_date( 'Ymd' ), $daily + 1, DAY_IN_SECONDS );
			$sid = wp_generate_password( 24, false );
			/**
			 * Fires when a new AI conversation starts.
			 *
			 * @param string $sid  Session ID.
			 * @param string $lang Visitor language (en|id).
			 */
			do_action( 'ognivid_ai_chat_started', $sid, $lang );
			$s   = array( 'provider' => $o['provider'], 'messages' => array(), 'log' => array(), 'turns' => 0, 'done' => false, 'lang' => $lang, 'consent' => '1' === (string) $req->get_param( 'consent' ) );
		}
		if ( $s['done'] ) {
			return new WP_REST_Response( array( 'sid' => $sid, 'reply' => self::msg( $lang, 'closed' ), 'done' => true, 'mode' => 'chat' ), 200 );
		}
		if ( $s['turns'] >= (int) $o['max_turns'] ) {
			return self::fallback( $lang, 'limit', $sid );
		}

		$s['turns']++;
		$s['messages'][] = Ognivid_AI_Provider::user_message( $text );
		$s['log'][]      = array( 'user', $text );

		$reply   = '';
		$done    = false;
		$actions = array();
		for ( $i = 0; $i < 3; $i++ ) { // at most 2 self-corrections (e.g. invalid email)
			$r = Ognivid_AI_Provider::call( $s['messages'], $s['lang'] );
			if ( ! $r['ok'] ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'OGNIVID AI Assistant: ' . $r['error'] ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				// Drop the unanswered user turn so the history stays valid.
				array_pop( $s['messages'] );
				array_pop( $s['log'] );
				$s['turns']--;
				set_transient( 'ognivid_ai_s_' . $sid, $s, self::SESSION_TTL );
				return self::fallback( $lang, $r['refusal'] ? 'refusal' : 'busy', $sid );
			}
			$s['messages'][] = $r['assistant'];
			if ( '' !== $r['text'] ) {
				$reply      = $r['text'];
				$s['log'][] = array( 'assistant', $r['text'] );
			}
			if ( ! $r['tool'] ) {
				break;
			}
			$brief = Ognivid_AI_Brief::normalize( $r['tool']['input'] );
			if ( ! is_email( $brief['customer']['email'] ) || '' === $brief['customer']['name'] ) {
				$s['messages'][] = Ognivid_AI_Provider::tool_error( $r['tool'], 'The customer name or email is missing or invalid. Ask the customer for a valid name and email address, then submit again.' );
				continue;
			}
			$id = Ognivid_AI_Brief::submit( $brief, 'ai', self::transcript( $s ), array( 'consent' => ! empty( $s['consent'] ) ) );
			if ( is_wp_error( $id ) ) {
				$s['messages'][] = Ognivid_AI_Provider::tool_error( $r['tool'], 'Could not submit: ' . $id->get_error_message() );
				continue;
			}
			$done      = true;
			$s['done'] = true;
			$reply     = sprintf( self::msg( $brief['language'], 'done' ), $brief['customer']['name'], get_post_meta( $id, '_ognivid_ai_ref', true ), $brief['customer']['email'], $o['business_name'] );
			$s['log'][] = array( 'assistant', $reply );
			$actions    = self::done_actions( $id, $brief );
			break;
		}
		set_transient( 'ognivid_ai_s_' . $sid, $s, self::SESSION_TTL );
		if ( '' === $reply ) {
			$reply = 'id' === $lang ? 'Bisa dijelaskan sedikit lagi?' : 'Could you tell me a bit more?';
		}
		return new WP_REST_Response( array( 'sid' => $sid, 'reply' => $reply, 'done' => $done, 'mode' => 'chat', 'actions' => $actions ), 200 );
	}

	/**
	 * Buttons shown to the visitor after a brief is sent (for example a booking link).
	 *
	 * @param int   $post_id Brief post ID.
	 * @param array $brief   Normalized brief.
	 * @return array[] Each: label, url, style (primary|whatsapp|default).
	 */
	private static function done_actions( $post_id, $brief ) {
		/**
		 * Filters the buttons shown after a brief is sent.
		 *
		 * @param array $actions List of array( 'label' => string, 'url' => string, 'style' => 'primary'|'whatsapp'|'default' ).
		 * @param int   $post_id Brief post ID.
		 * @param array $brief   Normalized brief.
		 */
		$actions = (array) apply_filters( 'ognivid_ai_done_actions', array(), $post_id, $brief );
		$out     = array();
		foreach ( $actions as $a ) {
			$url = isset( $a['url'] ) ? esc_url_raw( (string) $a['url'], array( 'https', 'http' ) ) : '';
			if ( '' === $url || empty( $a['label'] ) ) {
				continue;
			}
			$out[] = array(
				'label' => sanitize_text_field( (string) $a['label'] ),
				'url'   => $url,
				'style' => isset( $a['style'] ) && in_array( $a['style'], array( 'primary', 'whatsapp' ), true ) ? $a['style'] : 'default',
			);
		}
		return array_slice( $out, 0, 3 );
	}

	/** Same visibility rule as the widget, evaluated for REST calls (cookie auth may be absent). */
	private static function visible_for_rest() {
		$o = Ognivid_AI_Settings::get();
		if ( empty( $o['enabled'] ) ) {
			return false;
		}
		// In test mode, require a logged-in admin (the widget sends the REST nonce for this).
		return empty( $o['test_mode'] ) || current_user_can( 'manage_options' );
	}

	public static function form( WP_REST_Request $req ) {
		$o    = Ognivid_AI_Settings::get();
		$lang = self::lang( $req );
		if ( ! self::same_origin() || ! self::visible_for_rest() ) {
			return new WP_REST_Response( array( 'error' => 'forbidden' ), 403 );
		}
		// Honeypot + minimum fill time against bots.
		if ( '' !== (string) $req->get_param( 'website' ) || ( time() - (int) $req->get_param( 'ts' ) ) < 4 ) {
			return new WP_REST_Response( array( 'ok' => false, 'reply' => self::msg( $lang, 'spam' ) ), 400 );
		}
		if ( ! self::consent_ok( $req ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'reply' => self::msg( $lang, 'consent' ) ), 400 );
		}
		if ( self::bump( 'ognivid_ai_form_' . self::ip_key() . '_' . gmdate( 'YmdH' ), HOUR_IN_SECONDS ) > 5 ) {
			return new WP_REST_Response( array( 'ok' => false, 'reply' => self::msg( $lang, 'limit' ) ), 429 );
		}
		if ( ! self::turnstile_ok( $req ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'reply' => self::msg( $lang, 'verify' ), 'need' => 'verify' ), 400 );
		}
		$f     = function ( $k ) use ( $req ) {
			return trim( sanitize_textarea_field( (string) $req->get_param( $k ) ) );
		};
		$split = function ( $v ) {
			return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n;]+/', $v ) ) ) );
		};
		$problem = $f( 'problem' );
		$brief   = array(
			'language'               => $lang,
			'customer'               => array( 'name' => $f( 'name' ), 'email' => $f( 'email' ), 'company' => $f( 'company' ), 'phone' => $f( 'phone' ), 'role' => '' ),
			'title'                  => mb_substr( $f( 'title' ) ? $f( 'title' ) : $problem, 0, 80 ),
			'summary'                => mb_substr( $problem, 0, 300 ),
			'problem'                => $problem,
			'goals'                  => $split( $f( 'goals' ) ),
			'current_systems'        => $split( $f( 'systems' ) ),
			'requirements'           => array(),
			'constraints'            => array(),
			'urgency'                => $f( 'urgency' ),
			'timeline'               => $f( 'timeline' ),
			'budget'                 => $f( 'budget' ),
			'suggested_services'     => $split( $f( 'service' ) ),
			'initial_recommendation' => '',
			'open_questions'         => array(),
			'consent_to_contact'     => true,
		);
		if ( '' === $brief['customer']['name'] || ! is_email( $brief['customer']['email'] ) || mb_strlen( $problem ) < 10 ) {
			return new WP_REST_Response( array( 'ok' => false, 'reply' => self::msg( $lang, 'email' ) ), 400 );
		}
		$id = Ognivid_AI_Brief::submit( $brief, 'form', '', array( 'consent' => '1' === (string) $req->get_param( 'consent' ) ) );
		if ( is_wp_error( $id ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'reply' => self::msg( $lang, 'spam' ) ), 500 );
		}
		return new WP_REST_Response( array( 'ok' => true, 'reply' => sprintf( self::msg( $lang, 'done' ), $brief['customer']['name'], get_post_meta( $id, '_ognivid_ai_ref', true ), $brief['customer']['email'], $o['business_name'] ), 'actions' => self::done_actions( $id, Ognivid_AI_Brief::normalize( $brief ) ) ), 200 );
	}
}
