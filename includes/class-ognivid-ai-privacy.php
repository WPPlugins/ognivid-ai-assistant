<?php
/**
 * WordPress privacy tools: personal data exporter, eraser and suggested policy text.
 *
 * @package OgnividAIAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects AI Briefs to Tools → Export / Erase Personal Data.
 */
class Ognivid_AI_Privacy {

	const PER_PAGE = 20;

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters['ognivid-ai-assistant'] = array(
			'exporter_friendly_name' => 'OGNIVID AI Assistant briefs',
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers['ognivid-ai-assistant'] = array(
			'eraser_friendly_name' => 'OGNIVID AI Assistant briefs',
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Briefs for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1-based).
	 * @return int[]
	 */
	private static function find( $email, $page ) {
		return get_posts(
			array(
				'post_type'      => Ognivid_AI_Brief::CPT,
				'post_status'    => 'any',
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, (int) $page ),
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => '_ognivid_ai_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => strtolower( trim( $email ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * Personal data exporter callback.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$items = array();
		$ids   = self::find( $email, $page );
		foreach ( $ids as $id ) {
			$b = Ognivid_AI_Brief::normalize( json_decode( (string) get_post_meta( $id, '_ognivid_ai_brief', true ), true ) );
			$c = $b['customer'];
			$d = array(
				array( 'name' => 'Reference', 'value' => (string) get_post_meta( $id, '_ognivid_ai_ref', true ) ),
				array( 'name' => 'Date', 'value' => get_the_date( 'Y-m-d H:i', $id ) ),
				array( 'name' => 'Name', 'value' => $c['name'] ),
				array( 'name' => 'Email', 'value' => $c['email'] ),
				array( 'name' => 'Company', 'value' => $c['company'] ),
				array( 'name' => 'Phone', 'value' => $c['phone'] ),
				array( 'name' => 'Role', 'value' => $c['role'] ),
				array( 'name' => 'Project', 'value' => $b['title'] ),
				array( 'name' => 'Summary', 'value' => $b['summary'] ),
				array( 'name' => 'Problem', 'value' => $b['problem'] ),
				array( 'name' => 'Timeline', 'value' => $b['timeline'] ),
				array( 'name' => 'Budget', 'value' => $b['budget'] ),
			);
			$consent = (string) get_post_meta( $id, '_ognivid_ai_consent', true );
			if ( '' !== $consent ) {
				$d[] = array( 'name' => 'Consent given', 'value' => $consent );
			}
			$transcript = (string) get_post_meta( $id, '_ognivid_ai_transcript', true );
			if ( '' !== $transcript ) {
				$d[] = array( 'name' => 'Conversation', 'value' => $transcript );
			}
			$items[] = array(
				'group_id'    => 'ognivid-ai-briefs',
				'group_label' => 'Project briefs',
				'item_id'     => 'ognivid-ai-brief-' . $id,
				'data'        => array_values( array_filter( $d, function ( $row ) {
					return '' !== (string) $row['value'];
				} ) ),
			);
		}
		return array(
			'data' => $items,
			'done' => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * Personal data eraser callback: deletes the briefs (and their PDFs) of this email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (always 1, because deleted posts drop out of the query).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$ids     = self::find( $email, 1 );
		$removed = false;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PER_PAGE,
		);
	}

	/** Suggested text for the site's privacy policy (Settings → Privacy → Policy Guide). */
	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$o    = Ognivid_AI_Settings::get();
		$text = '<p class="privacy-policy-tutorial">' . esc_html( 'Suggested text. Adjust it to your AI provider and settings.' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html( 'Suggested text:' ) . ' </strong>'
			. esc_html( 'When you use the project assistant on this website, the messages you write and the details you provide (such as your name, email address, company and phone number) are used to prepare a project brief and to contact you about your request. Briefs are stored on this website and sent to us by email; a copy is emailed to you.' ) . '</p>'
			. '<p>' . esc_html( 'If the AI assistant is enabled, your chat messages are sent to our AI service provider to generate replies. Messages are not used by this website for any other purpose.' ) . '</p>';
		if ( (int) $o['retention_days'] > 0 ) {
			/* translators: %d: number of days */
			$text .= '<p>' . esc_html( sprintf( 'Project briefs are deleted automatically after %d days.', (int) $o['retention_days'] ) ) . '</p>';
		}
		wp_add_privacy_policy_content( 'OGNIVID AI Assistant', wp_kses_post( $text ) );
	}
}
