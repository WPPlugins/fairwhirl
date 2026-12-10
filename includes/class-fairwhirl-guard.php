<?php
/**
 * Abuse protection: email checks, spin tokens, rate limits.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks that run before a spin is accepted.
 */
class Fairwhirl_Guard {

	/**
	 * Common throwaway email domains. Filter: fairwhirl_disposable_domains.
	 *
	 * @return array
	 */
	public static function disposable_domains() {
		$list = array( '0-mail.com', '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonaddy.me', 'burnermail.io', 'byom.de', 'deadaddress.com', 'discard.email', 'discardmail.com', 'dispostable.com', 'dropmail.me', 'emailondeck.com', 'emailtemporanea.net', 'fakeinbox.com', 'fakemail.net', 'getairmail.com', 'getnada.com', 'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'harakirimail.com', 'inboxbear.com', 'incognitomail.org', 'jetable.org', 'mail-temp.com', 'mail.tm', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailinator.net', 'mailinator2.com', 'mailnesia.com', 'mailnull.com', 'mailpoof.com', 'mailsac.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'mytrashmail.com', 'nada.email', 'nowmymail.com', 'one-time.email', 'sharklasers.com', 'spam4.me', 'spambox.us', 'spamgourmet.com', 'spamex.com', 'temp-mail.io', 'temp-mail.org', 'tempail.com', 'tempinbox.com', 'tempmail.com', 'tempmail.dev', 'tempmail.net', 'tempmail.plus', 'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'tmail.ws', 'tmpmail.net', 'tmpmail.org', 'trash-mail.com', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'trbvm.com', 'wegwerfmail.de', 'yopmail.com', 'yopmail.fr', 'yopmail.net', 'emltmp.com', 'emlhub.com', 'emlpro.com', 'linshiyouxiang.net', 'mailto.plus', 'fexpost.com', 'fexbox.org', 'rover.info', 'chitthi.in', 'any.pink', 'tempmailaddress.com', 'mail7.io', 'inboxkitten.com', 'grr.la', 'pokemail.net', 'spamthisplease.com', 'cuvox.de', 'dayrep.com', 'einrot.com', 'fleckens.hu', 'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com', 'teleworm.us', 'armyspy.com' );
		return (array) apply_filters( 'fairwhirl_disposable_domains', $list );
	}

	/**
	 * The comparison key for an email: lower case, +tags removed, Gmail dots removed.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function email_key( $email ) {
		$email = strtolower( trim( $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return $email;
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$plus   = strpos( $local, '+' );
		if ( false !== $plus ) {
			$local = substr( $local, 0, $plus );
		}
		if ( 'googlemail.com' === $domain ) {
			$domain = 'gmail.com';
		}
		if ( 'gmail.com' === $domain ) {
			$local = str_replace( '.', '', $local );
		}
		return $local . '@' . $domain;
	}

	/**
	 * Whether the email's domain is a known throwaway service.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function is_disposable( $email ) {
		$domain = strtolower( substr( strrchr( $email, '@' ), 1 ) );
		return in_array( $domain, self::disposable_domains(), true );
	}

	/**
	 * Keyed hash used for IPs and device ids, so raw values are never stored.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function hash( $value ) {
		return '' === $value ? '' : hash_hmac( 'sha256', $value, wp_salt( 'auth' ) . 'fairwhirl' );
	}

	/**
	 * The visitor's IP address (REMOTE_ADDR only; proxies can be handled with the fairwhirl_client_ip filter).
	 *
	 * @return string
	 */
	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'fairwhirl_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * A spin token: time in milliseconds plus signature. It proves the form was opened at least a second earlier.
	 *
	 * @return string
	 */
	public static function token() {
		// Milliseconds as a float string: some PHP builds have 32-bit integers.
		$t = sprintf( '%.0f', floor( microtime( true ) * 1000 ) );
		return $t . '.' . substr( hash_hmac( 'sha256', $t, wp_salt( 'nonce' ) . 'fairwhirl-token' ), 0, 24 );
	}

	/**
	 * Check a spin token.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function token_ok( $token ) {
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}
		$expect = substr( hash_hmac( 'sha256', $parts[0], wp_salt( 'nonce' ) . 'fairwhirl-token' ), 0, 24 );
		$age    = floor( microtime( true ) * 1000 ) - (float) $parts[0];
		return hash_equals( $expect, $parts[1] ) && $age >= 1000 && $age <= 6 * HOUR_IN_SECONDS * 1000;
	}

	/**
	 * Count a spin attempt for this IP and say whether it is over the hourly limit.
	 *
	 * @param int $limit Limit per hour (0 = off).
	 * @return bool True when over the limit.
	 */
	public static function rate_limited( $limit ) {
		if ( $limit <= 0 ) {
			return false;
		}
		$ip = self::ip();
		if ( '' === $ip ) {
			return false;
		}
		$key   = 'fairwhirl_rl_' . substr( self::hash( $ip ), 0, 32 );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return false;
	}
}
