<?php
/**
 * Outgoing webhook for new briefs.
 *
 * @package OgnividAIAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends each new brief as JSON to the webhook URL set in the settings (Zapier, Make, n8n…).
 */
class Ognivid_AI_Integrations {

	/**
	 * JSON payload for a brief.
	 *
	 * @param int    $post_id    Brief post ID (0 for the test payload).
	 * @param array  $brief      Normalized brief.
	 * @param string $source     'ai' or 'form'.
	 * @param string $ref        Reference.
	 * @param string $transcript Transcript.
	 * @return array
	 */
	public static function payload( $post_id, $brief, $source, $ref, $transcript ) {
		$payload = array(
			'event'      => 'brief.created',
			'test'       => 0 === $post_id,
			'site'       => home_url( '/' ),
			'id'         => $post_id,
			'reference'  => $ref,
			'source'     => $source,
			'created_at' => gmdate( 'c' ),
			'admin_url'  => $post_id ? admin_url( 'post.php?post=' . $post_id . '&action=edit' ) : '',
			'brief'      => $brief,
			'transcript' => $transcript,
		);
		/**
		 * Filters the webhook payload.
		 *
		 * @param array $payload Payload.
		 * @param int   $post_id Brief post ID (0 for a test).
		 */
		return (array) apply_filters( 'ognivid_ai_webhook_payload', $payload, $post_id );
	}

	/**
	 * Send a payload to the webhook (blocking, so delivery can be confirmed).
	 *
	 * @param array $payload Payload.
	 * @return array|WP_Error|null Null when no webhook is set.
	 */
	public static function send( $payload ) {
		$o   = Ognivid_AI_Settings::get();
		$url = (string) $o['webhook_url'];
		if ( '' === $url ) {
			return null;
		}
		$body    = wp_json_encode( $payload );
		$headers = array(
			'Content-Type' => 'application/json; charset=utf-8',
			'User-Agent'   => 'OGNIVID-AI-Assistant/' . OGNIVID_AI_VERSION . '; ' . home_url( '/' ),
		);
		if ( '' !== $o['webhook_secret'] ) {
			$headers['X-OGNIVID-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $o['webhook_secret'] );
		}
		return wp_safe_remote_post(
			$url,
			array(
				'timeout'  => 15,
				'headers'  => $headers,
				'body'     => $body,
			)
		);
	}

	/**
	 * Hooked to ognivid_ai_brief_created.
	 *
	 * @param int    $post_id    Brief post ID.
	 * @param array  $brief      Brief.
	 * @param string $source     Source.
	 * @param string $ref        Reference.
	 * @param string $transcript Transcript.
	 */
	public static function on_brief( $post_id, $brief, $source, $ref, $transcript ) {
		if ( '' === (string) Ognivid_AI_Settings::get( 'webhook_url' ) ) {
			return;
		}
		// Deliver in the background (WP-Cron) so the visitor does not wait for the webhook endpoint.
		wp_schedule_single_event( time(), 'ognivid_ai_send_webhook', array( (int) $post_id ) );
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Cron callback: send one brief to the webhook and record the result on the brief.
	 *
	 * @param int $post_id Brief post ID.
	 */
	public static function deliver( $post_id ) {
		if ( Ognivid_AI_Brief::CPT !== get_post_type( $post_id ) ) {
			return;
		}
		$brief = Ognivid_AI_Brief::normalize( json_decode( (string) get_post_meta( $post_id, '_ognivid_ai_brief', true ), true ) );
		$res   = self::send(
			self::payload(
				$post_id,
				$brief,
				(string) get_post_meta( $post_id, '_ognivid_ai_source', true ),
				(string) get_post_meta( $post_id, '_ognivid_ai_ref', true ),
				(string) get_post_meta( $post_id, '_ognivid_ai_transcript', true )
			)
		);
		if ( null === $res ) {
			return;
		}
		$result = is_wp_error( $res ) ? 'error: ' . $res->get_error_message() : 'HTTP ' . (int) wp_remote_retrieve_response_code( $res );
		update_post_meta( $post_id, '_ognivid_ai_webhook', gmdate( 'c' ) . ' ' . $result );
	}

	/** Admin action: send a sample brief to the webhook and report the result. */
	public static function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'ognivid-ai-assistant' ), 403 );
		}
		check_admin_referer( 'ognivid_ai_test_webhook' );
		$sample = Ognivid_AI_Brief::normalize(
			array(
				'language' => 'en',
				'customer' => array( 'name' => 'Test Customer', 'email' => 'test@example.com', 'company' => 'Example Ltd', 'phone' => '', 'role' => 'Owner' ),
				'title'    => 'Test brief from OGNIVID AI Assistant',
				'summary'  => 'This is a test sent from Settings → OGNIVID AI Assistant.',
				'problem'  => 'Checking that the webhook receives new briefs.',
				'urgency'  => 'low',
			)
		);
		$res = self::send( self::payload( 0, $sample, 'ai', 'OGN-TEST', '' ) );
		if ( is_wp_error( $res ) ) {
			$msg = 'error:' . $res->get_error_message();
		} else {
			$msg = 'http:' . (int) wp_remote_retrieve_response_code( $res );
		}
		wp_safe_redirect( add_query_arg( 'ognivid_ai_webhook', rawurlencode( $msg ), admin_url( 'options-general.php?page=ognivid-ai-assistant' ) ) );
		exit;
	}

	/** Result notice after the test button. */
	public static function notice() {
		if ( empty( $_GET['ognivid_ai_webhook'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$msg = sanitize_text_field( wp_unslash( $_GET['ognivid_ai_webhook'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 === strpos( $msg, 'http:2' ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( 'Webhook test sent: the endpoint answered ' . substr( $msg, 5 ) . '.' ) );
		} else {
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( 'Webhook test failed: ' . preg_replace( '/^(http|error):/', '', $msg ) ) );
		}
	}
}
