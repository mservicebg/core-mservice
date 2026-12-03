<?php
/**
 * Защита: само за влезли потребители, ограничаване на опитите за вход, заглавки.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MFD_LOCK_MAX_FAILS' ) ) {
	define( 'MFD_LOCK_MAX_FAILS', 5 );   // неуспешни опити
}
if ( ! defined( 'MFD_LOCK_WINDOW' ) ) {
	define( 'MFD_LOCK_WINDOW', 900 );    // 15 минути
}

/* ------------------------------------------------------------------ */
/* Достъп до сайта                                                    */
/* ------------------------------------------------------------------ */

add_action( 'template_redirect', 'mfd_gate', 0 );

/** Гост не вижда нищо: отива на входа. */
function mfd_gate() {
	if ( is_robots() || is_favicon() ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( mfd_current_url() ) );
		exit;
	}
}

function mfd_current_url() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
	$uri = strtok( $uri, '#' );
	return esc_url_raw( home_url( '/' . ltrim( (string) $uri, '/' ) ) );
}

/** Служители без право за администрация не влизат във wp-admin (освен AJAX и admin-post). */
add_action( 'admin_init', 'mfd_keep_staff_out_of_admin' );
function mfd_keep_staff_out_of_admin() {
	global $pagenow;
	if ( wp_doing_ajax() || 'admin-post.php' === $pagenow || current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/' ) );
	exit;
}

add_filter( 'show_admin_bar', '__return_false' );
add_filter( 'xmlrpc_enabled', '__return_false' );

/** Без списък на потребителите през REST за гости. */
add_filter( 'rest_endpoints', 'mfd_hide_user_endpoints' );
function mfd_hide_user_endpoints( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		foreach ( array_keys( (array) $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
	}
	return $endpoints;
}

/* ------------------------------------------------------------------ */
/* Заглавки и търсачки                                                */
/* ------------------------------------------------------------------ */

add_action( 'send_headers', 'mfd_send_headers' );
function mfd_send_headers() {
	foreach ( mfd_security_headers() as $name => $value ) {
		header( $name . ': ' . $value );
	}
	nocache_headers();
}

function mfd_security_headers() {
	return array(
		'X-Robots-Tag'            => 'noindex, nofollow, noarchive',
		'X-Frame-Options'         => 'SAMEORIGIN',
		'X-Content-Type-Options'  => 'nosniff',
		'Referrer-Policy'         => 'same-origin',
		'Permissions-Policy'      => 'camera=(self), microphone=(), geolocation=()',
	);
}

add_filter( 'wp_robots', 'mfd_robots' );
function mfd_robots( $robots ) {
	$robots['noindex']   = true;
	$robots['nofollow']  = true;
	$robots['noarchive'] = true;
	return $robots;
}

add_filter( 'robots_txt', 'mfd_robots_txt', 99 );
function mfd_robots_txt() {
	return "User-agent: *\nDisallow: /\n";
}

/* ------------------------------------------------------------------ */
/* Вход: ограничаване на опитите, общи съобщения, срок на сесията     */
/* ------------------------------------------------------------------ */

function mfd_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	// Зад Cloudflare: в wp-config.php добави define( 'MFD_PROXY_HEADER', 'HTTP_CF_CONNECTING_IP' );
	// Включвай го само ако сайтът наистина е зад това прокси, иначе заглавието може да се подправи.
	if ( defined( 'MFD_PROXY_HEADER' ) && isset( $_SERVER[ MFD_PROXY_HEADER ] ) ) {
		$parts = explode( ',', (string) $_SERVER[ MFD_PROXY_HEADER ] );
		$ip    = trim( $parts[0] );
	}
	$ip = (string) apply_filters( 'mfd_client_ip', $ip );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
}

function mfd_lock_key( $ip ) {
	return 'mfd_fail_' . substr( hash_hmac( 'sha256', (string) $ip, wp_salt( 'auth' ) ), 0, 32 );
}

/** @param array|false $record */
function mfd_lock_state( $record, $now ) {
	if ( ! is_array( $record ) ) {
		return array( 'locked' => false, 'retry_in' => 0 );
	}
	$count = (int) ( $record['count'] ?? 0 );
	$last  = (int) ( $record['last'] ?? 0 );
	if ( $count >= MFD_LOCK_MAX_FAILS && ( $now - $last ) < MFD_LOCK_WINDOW ) {
		return array( 'locked' => true, 'retry_in' => MFD_LOCK_WINDOW - ( $now - $last ) );
	}
	return array( 'locked' => false, 'retry_in' => 0 );
}

/** @param array|false $record */
function mfd_next_record( $record, $now ) {
	$count = 0;
	if ( is_array( $record ) && ( $now - (int) ( $record['last'] ?? 0 ) ) < MFD_LOCK_WINDOW ) {
		$count = (int) ( $record['count'] ?? 0 );
	}
	return array( 'count' => $count + 1, 'last' => $now );
}

add_filter( 'authenticate', 'mfd_authenticate_gate', 30, 3 );
function mfd_authenticate_gate( $user, $username, $password ) {
	if ( '' === (string) $username && '' === (string) $password ) {
		return $user; // първо зареждане на формата
	}
	$state = mfd_lock_state( get_transient( mfd_lock_key( mfd_client_ip() ) ), time() );
	if ( $state['locked'] ) {
		return new WP_Error( 'mfd_locked', 'Твърде много неуспешни опити. Опитай отново след ' . max( 1, (int) ceil( $state['retry_in'] / 60 ) ) . ' мин.' );
	}
	return $user;
}

add_action( 'wp_login_failed', 'mfd_record_failure', 10, 2 );
function mfd_record_failure( $username, $error = null ) {
	if ( $error instanceof WP_Error && 'mfd_locked' === $error->get_error_code() ) {
		return; // блокиран опит не удължава заключването
	}
	$key = mfd_lock_key( mfd_client_ip() );
	set_transient( $key, mfd_next_record( get_transient( $key ), time() ), MFD_LOCK_WINDOW );
}

add_action( 'wp_login', 'mfd_clear_failures' );
function mfd_clear_failures() {
	delete_transient( mfd_lock_key( mfd_client_ip() ) );
}

/** Едно и също съобщение за грешно име и грешна парола: не издава кои потребители съществуват. */
add_filter( 'wp_login_errors', 'mfd_generic_login_errors' );
function mfd_generic_login_errors( $errors ) {
	foreach ( array( 'incorrect_password', 'invalid_username', 'invalid_email', 'authentication_failed' ) as $code ) {
		if ( $errors->get_error_message( $code ) ) {
			$errors->remove( $code );
			$errors->add( 'mfd_generic', 'Грешно потребителско име или парола.' );
			break;
		}
	}
	return $errors;
}

add_filter( 'auth_cookie_expiration', 'mfd_session_length', 10, 3 );
function mfd_session_length( $seconds, $user_id = 0, $remember = false ) {
	return $remember ? 7 * DAY_IN_SECONDS : 12 * HOUR_IN_SECONDS;
}

add_filter( 'login_headerurl', 'mfd_login_url' );
function mfd_login_url() {
	return home_url( '/' );
}

add_filter( 'login_headertext', 'mfd_login_text' );
function mfd_login_text() {
	return 'Mservice Frontdesk';
}

add_action( 'login_enqueue_scripts', 'mfd_login_style' );
function mfd_login_style() {
	wp_enqueue_style( 'mfd-login', MFD_URI . '/assets/login.css', array( 'login' ), MFD_VERSION );
}
