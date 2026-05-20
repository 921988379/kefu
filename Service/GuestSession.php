<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie based visitor identity for no-login conversations.
 */
class GuestSession {

	public const COOKIE_NAME = 'wp_chatgpt_guest_id';
	public const META_KEY    = 'wp_chatgpt_guest_id';

	public static function is_guest_mode( array $settings ): bool {
		return ! is_user_logged_in() && ! empty( $settings['custom-conversation'] ) && ! empty( $settings['guest-session-enable'] );
	}

	public static function get_id(): string {
		$guest_id = '';
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			$guest_id = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) );
		}

		if ( ! preg_match( '/^[a-f0-9]{32}$/', $guest_id ) ) {
			$guest_id = strtolower( wp_generate_password( 32, false, false ) );
			$guest_id = preg_replace( '/[^a-f0-9]/', '', md5( $guest_id . microtime( true ) . wp_rand() ) );
			self::set_cookie( $guest_id );
		}

		return $guest_id;
	}

	public static function set_cookie( string $guest_id ): void {
		$secure = is_ssl();
		$expire = time() + YEAR_IN_SECONDS;
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE_NAME, $guest_id, array(
				'expires'  => $expire,
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			) );
		}
		$_COOKIE[ self::COOKIE_NAME ] = $guest_id;
	}
}
