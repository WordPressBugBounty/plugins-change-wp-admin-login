<?php
/**
 * Class Two_Factor_Auth — Free Email-only login challenge (Guideline 5 / AIOL-745).
 *
 * @package AIO_Login
 */

namespace AIO_Login\Two_Factor;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'AIO_Login\\Two_Factor\\Two_Factor_Auth' ) ) {
	/**
	 * Class Two_Factor_Auth
	 */
	class Two_Factor_Auth {

		/**
		 * @var \WP_User $current_user Current user.
		 */
		private $current_user;

		/**
		 * @var \WP_Error $wp_error WP Error.
		 */
		private $wp_error;

		/**
		 * Two Factor Auth constructor.
		 */
		private function __construct() {
			$this->wp_error = new \WP_Error();

			// When Pro is active, Pro owns full 2FA login challenge.
			if ( Two_Factor::should_defer_to_pro() ) {
				return;
			}

			add_action( 'login_init', array( $this, 'two_factor_authentication' ) );
			add_action( 'aio_login_pro__tfa_errors', array( $this, 'display_errors' ) );
			add_action( 'wp_logout', array( $this, 'two_factor_authentication_logout' ) );
			add_filter( 'show_admin_bar', array( $this, 'hide_admin_bar' ) );
			// After Login Redirection (100), 2FA setup (101), and passwordless finalize (102)
			// so the OTP verification URL is the final redirect target.
			add_filter( 'login_redirect', array( $this, 'maybe_redirect_to_tfa' ), 103, 3 );
			// Hard gate: if Login Redirection (or anything else) skipped the OTP URL, force it.
			add_action( 'template_redirect', array( $this, 'maybe_force_pending_otp_challenge' ), 1 );
			// Handoff must run before the pending-OTP force redirect.
			add_action( 'admin_init', array( $this, 'maybe_complete_2fa_cookie_handoff' ), 0 );
			add_action( 'template_redirect', array( $this, 'maybe_complete_2fa_cookie_handoff' ), 0 );
			add_action( 'admin_init', array( $this, 'maybe_force_pending_otp_challenge' ), 1 );
			// Also block AJAX / REST while Email OTP is still pending (G02-002).
			add_action( 'admin_init', array( $this, 'maybe_block_pending_otp_ajax' ), 0 );
			add_filter( 'rest_authentication_errors', array( $this, 'maybe_block_pending_otp_rest' ), 99 );
		}

		public function two_factor_authentication() {
			$this->current_user = wp_get_current_user();
			if ( $this->is_active() ) {

				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Action routes GET challenge + POST verify.
				$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
				if ( 'aio_login_pro__two_factor_auth' === $action ) {
					$this->process_tfa();
				}

				if ( ! $this->is_user_logged_in() ) {
					$this->maybe_handle_email_otp_resend();
					$this->maybe_issue_email_otp();
					$template_path = AIO_LOGIN__DIR_PATH . 'includes/two-factor/settings/two-factor-auth.php';
					$template_path = apply_filters( 'aio_login_pro__two_factor_template_path', $template_path );
					if ( file_exists( $template_path ) ) {
						load_template( $template_path, true );
						exit;
					}
				}
			}
		}

		public function user_has_pending_login_challenge( $user ) {
			if ( ! ( $user instanceof \WP_User ) ) {
				return false;
			}
			$prev               = $this->current_user;
			$this->current_user = $user;
			$pending            = $this->is_active() && ! $this->is_user_logged_in();
			$this->current_user = $prev;
			return $pending;
		}

		public function is_active() {
			$user_id = 0;
			if ( $this->current_user instanceof \WP_User ) {
				$user_id = (int) $this->current_user->ID;
			}
			if ( $user_id <= 0 && is_user_logged_in() ) {
				$user_id = (int) get_current_user_id();
			}
			if ( $user_id <= 0 ) {
				return false;
			}
			if ( ! ( $this->current_user instanceof \WP_User ) || (int) $this->current_user->ID !== $user_id ) {
				$this->current_user = get_user_by( 'id', $user_id );
				if ( ! ( $this->current_user instanceof \WP_User ) ) {
					return false;
				}
			}

			if ( ! Two_Factor::is_2fa_module_master_enabled() ) {
				return false;
			}

			$user_id        = (int) $this->current_user->ID;
			$email_verified = '1' === get_user_meta( $user_id, 'aio_login_pro__2fa_email_profile_verified', true );
			$user_method    = (string) get_user_meta( $user_id, 'aio_login_pro__2fa_user_method', true );

			if ( $email_verified && ( 'email' === $user_method || '' === $user_method ) ) {
				return apply_filters( 'aio_login_pro__two_factor_enabled', true, $user_id );
			}

			return apply_filters( 'aio_login_pro__two_factor_enabled', false, $user_id );
		}

		/**
		 * Free is Email-only — always use email OTP when 2FA is active for the user.
		 *
		 * @param int $user_id User ID.
		 * @return bool
		 */
		public function should_use_email_otp_challenge( $user_id ) {
			return $this->is_email_otp_enabled();
		}

		public function process_tfa() {
			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'verify_otp' ) ) {
				return;
			}

			if ( $this->is_otp_lockout_active( (int) $this->current_user->ID ) ) {
				$remaining = (int) ceil( ( $this->get_otp_lockout_until( (int) $this->current_user->ID ) - time() ) / 60 );
				$remaining = max( 1, $remaining );
				$this->wp_error->add(
					'otp_locked',
					sprintf(
						/* translators: %d: minutes remaining until unlock */
						esc_html__( 'Too many OTP attempts. Try again in %d minute(s).', 'change-wp-admin-login' ),
						$remaining
					)
				);
				return;
			}

			$otp = '';
			if ( isset( $_POST['totp'] ) ) {
				$otp = sanitize_text_field( wp_unslash( $_POST['totp'] ) );
			}

			// Validate without consuming — only clear OTP after the 2FA cookie/session is established.
			// Otherwise a failed setcookie (e.g. headers already sent) clears the code and re-issues a new email (loop).
			if ( $this->verify_email_otp( $otp, false ) ) {
				$user_id = (int) $this->current_user->ID;
				$this->clear_otp_attempt_state( $user_id );
				$this->login_user();
				if ( ! $this->is_user_logged_in() ) {
					$this->wp_error->add(
						'email_otp_session',
						esc_html__( 'Could not complete verification for this browser. Please try again.', 'change-wp-admin-login' )
					);
					return;
				}
				$this->invalidate_login_email_otp_challenge( $user_id );
				$redirect_to = isset( $_POST['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ), admin_url() ) : admin_url(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
				// If Set-Cookie could not be sent on this login request, hand the session to the next URL.
				$redirect_to = $this->append_2fa_cookie_handoff_arg( $redirect_to, $user_id );
				wp_safe_redirect( $redirect_to );
				exit;
			}

			$this->record_failed_otp_attempt( (int) $this->current_user->ID );
			if ( ! $this->wp_error->has_errors() ) {
				$user_id   = (int) $this->current_user->ID;
				$cfg       = $this->get_otp_lockout_settings( $user_id );
				$failed    = (int) get_user_meta( $user_id, 'aio_login_pro__2fa_failed_attempts', true );
				$remaining = max( 0, (int) $cfg['max_attempts'] - $failed );
				$this->wp_error->add(
					'invalid_otp',
					sprintf(
						/* translators: %d: number of OTP attempts remaining before lockout */
						esc_html__( 'Invalid OTP. %d attempt(s) remaining.', 'change-wp-admin-login' ),
						$remaining
					)
				);
			}
		}

		private function get_otp_lockout_settings( $user_id ) {
			$email_settings = get_option( 'aio_login_pro__2fa_email_settings', array() );
			$max_attempts   = isset( $email_settings['max_otp_attempts'] ) ? max( 1, min( 50, absint( $email_settings['max_otp_attempts'] ) ) ) : 5;
			$duration       = isset( $email_settings['block_duration_minutes'] ) ? max( 1, min( 10080, absint( $email_settings['block_duration_minutes'] ) ) ) : 15;
			return array(
				'enabled'          => true,
				'max_attempts'     => $max_attempts,
				'duration_minutes' => $duration,
			);
		}

		private function get_otp_lockout_until( $user_id ) {
			return (int) get_user_meta( $user_id, 'aio_login_pro__2fa_lockout_until', true );
		}

		private function is_otp_lockout_active( $user_id ) {
			$cfg = $this->get_otp_lockout_settings( $user_id );
			if ( ! $cfg['enabled'] ) {
				return false;
			}
			$until = $this->get_otp_lockout_until( $user_id );
			if ( $until <= 0 ) {
				return false;
			}
			if ( $until > time() ) {
				return true;
			}
			delete_user_meta( $user_id, 'aio_login_pro__2fa_lockout_until' );
			delete_user_meta( $user_id, 'aio_login_pro__2fa_failed_attempts' );
			return false;
		}

		private function clear_otp_attempt_state( $user_id ) {
			delete_user_meta( $user_id, 'aio_login_pro__2fa_failed_attempts' );
			delete_user_meta( $user_id, 'aio_login_pro__2fa_lockout_until' );
			delete_user_meta( $user_id, 'aio_login_pro__totp_attempts' );
		}

		private function record_failed_otp_attempt( $user_id ) {
			$cfg    = $this->get_otp_lockout_settings( $user_id );
			$failed = (int) get_user_meta( $user_id, 'aio_login_pro__2fa_failed_attempts', true );
			$failed++;
			update_user_meta( $user_id, 'aio_login_pro__2fa_failed_attempts', $failed );
			if ( $failed >= (int) $cfg['max_attempts'] ) {
				update_user_meta( $user_id, 'aio_login_pro__2fa_lockout_until', time() + ( (int) $cfg['duration_minutes'] * MINUTE_IN_SECONDS ) );
				$this->log_otp_lockout_event();
				$this->wp_error->add(
					'otp_locked',
					sprintf(
						/* translators: %d: lockout duration in minutes */
						esc_html__( 'Too many OTP attempts. Try again in %d minute(s).', 'change-wp-admin-login' ),
						(int) $cfg['duration_minutes']
					)
				);
			}
		}

		private function log_otp_lockout_event() {
			if ( ! class_exists( '\AIO_Login\Login_Controller\Failed_Logins' ) ) {
				return;
			}
			$ip      = class_exists( '\AIO_Login\Helper\Helper' ) ? \AIO_Login\Helper\Helper::get_ip() : '';
			$country = '';
			$city    = '';
			if ( class_exists( '\AIO_Login\Helper\Helper' ) ) {
				$loc     = \AIO_Login\Helper\Helper::get_location( $ip );
				$country = isset( $loc['country'] ) ? (string) $loc['country'] : '';
				$city    = isset( $loc['city'] ) ? (string) $loc['city'] : '';
			}
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'UNKNOWN';

			\AIO_Login\Login_Controller\Failed_Logins::log_blocked_user(
				array(
					'ip_address' => $ip,
					'country'    => $country,
					'city'       => $city,
					'time'       => current_time( 'timestamp' ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
					'user_agent' => $user_agent,
				)
			);
		}

		public function login_user( $user = null ) {
			$user_id = 0;
			if ( $user instanceof \WP_User ) {
				$this->current_user = $user;
				$user_id            = (int) $user->ID;
			} elseif ( is_numeric( $user ) && (int) $user > 0 ) {
				$user_id = (int) $user;
			} elseif ( $this->current_user instanceof \WP_User ) {
				$user_id = (int) $this->current_user->ID;
			} elseif ( is_numeric( $this->current_user ) && (int) $this->current_user > 0 ) {
				$user_id = (int) $this->current_user;
			}

			if ( $user_id <= 0 ) {
				$user_id = (int) get_current_user_id();
			}
			if ( $user_id <= 0 ) {
				return;
			}
			if ( ! ( $this->current_user instanceof \WP_User ) || (int) $this->current_user->ID !== $user_id ) {
				$this->current_user = get_user_by( 'id', $user_id );
				if ( ! ( $this->current_user instanceof \WP_User ) ) {
					return;
				}
			}

			$user_hash = $this->issue_remember_token( $user_id );
			if ( '' === $user_hash ) {
				return;
			}

			$this->set_2fa_auth_cookie( $user_id, $user_hash );
			// Bridge covers the next request when Set-Cookie failed (headers already sent / PHP notices).
			update_user_meta(
				$user_id,
				'aio_login_pro__2fa_auth_bridge',
				array(
					'token'   => $user_hash,
					'expires' => time() + 5 * MINUTE_IN_SECONDS,
				)
			);
		}

		/**
		 * Cookie name for remembered 2FA completion (blog-scoped).
		 *
		 * @return string
		 */
		private function get_2fa_auth_cookie_name() {
			return 'bid_' . get_current_blog_id() . '_aio_login_pro__two_factor_auth';
		}

		/**
		 * Write the 2FA auth cookie (and $_COOKIE for same-request checks).
		 *
		 * @param int    $user_id User ID.
		 * @param string $token   Remember token.
		 */
		private function set_2fa_auth_cookie( $user_id, $token ) {
			$user_id = (int) $user_id;
			$token   = (string) $token;
			if ( $user_id <= 0 || '' === $token ) {
				return;
			}

			$cookie_name = $this->get_2fa_auth_cookie_name();
			$hash        = $user_id . '|' . $token;
			$expire      = (int) apply_filters( 'aio_login_pro__two_factor_expire', 14 * DAY_IN_SECONDS );
			if ( $expire <= 0 ) {
				$expire = 14 * DAY_IN_SECONDS;
			}
			$expires_at = time() + $expire;

			$opts = array(
				'expires'  => $expires_at,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			);
			if ( ! headers_sent() ) {
				setcookie( $cookie_name, $hash, $opts );
				if ( SITECOOKIEPATH !== COOKIEPATH ) {
					$opts['path'] = SITECOOKIEPATH;
					setcookie( $cookie_name, $hash, $opts );
				}
			}
			$_COOKIE[ $cookie_name ] = $hash;
		}

		/**
		 * Remembered-device TTL (seconds).
		 *
		 * @return int
		 */
		private function get_remember_token_ttl() {
			$ttl = (int) apply_filters( 'aio_login_pro__two_factor_expire', 14 * DAY_IN_SECONDS );
			return $ttl > 0 ? $ttl : 14 * DAY_IN_SECONDS;
		}

		/**
		 * Max remembered 2FA devices (browser tokens) per user.
		 *
		 * @return int
		 */
		private function get_max_remember_devices() {
			$max = (int) apply_filters( 'aio_login_pro__two_factor_max_remember_devices', 10 );
			return $max > 0 ? min( 50, $max ) : 10;
		}

		/**
		 * Normalize + prune remembered-device list from user meta.
		 *
		 * Supports legacy plain-string tokens, single `{token,expires}`, and multi-device lists.
		 * Plain-string / missing-expiry tokens are migrated (not revoked) so plugin updates
		 * do not force a new OTP challenge for already-verified sessions (AIOL-809).
		 *
		 * @param int  $user_id User ID.
		 * @param bool $persist Persist pruned/migrated list when changed.
		 * @return array<int, array{token:string,expires:int}>
		 */
		private function get_remember_devices( $user_id, $persist = true ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return array();
			}

			$raw       = get_user_meta( $user_id, 'aio_login_pro__user_logged_in_token', true );
			$devices   = array();
			$migrating = false;

			if ( is_array( $raw ) && isset( $raw['token'] ) && is_string( $raw['token'] ) ) {
				// Legacy single-device shape.
				$expires = isset( $raw['expires'] ) ? (int) $raw['expires'] : 0;
				if ( $expires <= 0 ) {
					$expires   = time() + $this->get_remember_token_ttl();
					$migrating = true;
				}
				$devices[] = array(
					'token'   => (string) $raw['token'],
					'expires' => $expires,
				);
				$migrating = true;
			} elseif ( is_array( $raw ) ) {
				foreach ( $raw as $row ) {
					if ( ! is_array( $row ) || empty( $row['token'] ) || ! is_string( $row['token'] ) ) {
						continue;
					}
					$expires = isset( $row['expires'] ) ? (int) $row['expires'] : 0;
					if ( $expires <= 0 ) {
						$expires   = time() + $this->get_remember_token_ttl();
						$migrating = true;
					}
					$devices[] = array(
						'token'   => (string) $row['token'],
						'expires' => $expires,
					);
				}
			} elseif ( is_string( $raw ) && '' !== $raw ) {
				// Released Free/Pro stored a plain string — keep the session across updates.
				$expires = (int) get_user_meta( $user_id, 'aio_login_pro__user_logged_in_token_expires', true );
				if ( $expires <= time() ) {
					$expires = time() + $this->get_remember_token_ttl();
				}
				$devices[] = array(
					'token'   => $raw,
					'expires' => $expires,
				);
				$migrating = true;
			}

			$now     = time();
			$valid   = array();
			$changed = $migrating;
			foreach ( $devices as $device ) {
				if ( '' === $device['token'] || $device['expires'] < $now ) {
					$changed = true;
					continue;
				}
				$valid[] = $device;
			}

			if ( $persist && $changed ) {
				if ( array() === $valid ) {
					$this->revoke_all_remember_tokens( $user_id );
				} else {
					update_user_meta( $user_id, 'aio_login_pro__user_logged_in_token', array_values( $valid ) );
					delete_user_meta( $user_id, 'aio_login_pro__user_logged_in_token_expires' );
				}
			}

			return $valid;
		}

		/**
		 * Issue a new per-browser remembered-2FA token (does not invalidate other devices).
		 *
		 * @param int $user_id User ID.
		 * @return string Token or empty string.
		 */
		private function issue_remember_token( $user_id ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return '';
			}

			$devices = $this->get_remember_devices( $user_id, true );
			$token   = wp_generate_password( 32, false );
			$devices[] = array(
				'token'   => $token,
				'expires' => time() + $this->get_remember_token_ttl(),
			);

			$max = $this->get_max_remember_devices();
			if ( count( $devices ) > $max ) {
				$devices = array_slice( $devices, -1 * $max );
			}

			update_user_meta( $user_id, 'aio_login_pro__user_logged_in_token', array_values( $devices ) );
			delete_user_meta( $user_id, 'aio_login_pro__user_logged_in_token_expires' );
			return $token;
		}

		/**
		 * Whether a remember token is still valid for the user.
		 *
		 * @param int    $user_id User ID.
		 * @param string $token   Token from cookie/bridge.
		 * @return bool
		 */
		private function is_remember_token_valid( $user_id, $token ) {
			$token = (string) $token;
			if ( '' === $token ) {
				return false;
			}
			foreach ( $this->get_remember_devices( $user_id, true ) as $device ) {
				if ( hash_equals( (string) $device['token'], $token ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Revoke one remembered-device token (this browser), or all when $token is empty.
		 *
		 * @param int    $user_id User ID.
		 * @param string $token   Token to remove; empty = revoke all.
		 */
		private function revoke_remember_token( $user_id, $token = '' ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return;
			}

			$token = (string) $token;
			if ( '' === $token ) {
				$this->revoke_all_remember_tokens( $user_id );
				return;
			}

			$devices = $this->get_remember_devices( $user_id, false );
			$kept    = array();
			foreach ( $devices as $device ) {
				if ( hash_equals( (string) $device['token'], $token ) ) {
					continue;
				}
				$kept[] = $device;
			}

			if ( array() === $kept ) {
				$this->revoke_all_remember_tokens( $user_id );
				return;
			}

			update_user_meta( $user_id, 'aio_login_pro__user_logged_in_token', array_values( $kept ) );
			delete_user_meta( $user_id, 'aio_login_pro__user_logged_in_token_expires' );
		}

		/**
		 * Revoke all remembered-2FA server tokens for a user.
		 *
		 * @param int $user_id User ID.
		 */
		private function revoke_all_remember_tokens( $user_id ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return;
			}
			delete_user_meta( $user_id, 'aio_login_pro__user_logged_in_token' );
			delete_user_meta( $user_id, 'aio_login_pro__user_logged_in_token_expires' );
		}

		public function is_user_logged_in() {
			if ( ! ( $this->current_user instanceof \WP_User ) || (int) $this->current_user->ID <= 0 ) {
				return false;
			}

			$current_id  = (int) $this->current_user->ID;
			$cookie_name = $this->get_2fa_auth_cookie_name();
			$cookie      = '';
			if ( isset( $_COOKIE[ $cookie_name ] ) ) {
				$cookie = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );
			}

			if ( '' !== $cookie ) {
				$parts = explode( '|', $cookie );
				if ( 2 === count( $parts ) ) {
					list( $user_id, $hash ) = $parts;
					if ( absint( $user_id ) === $current_id && $this->is_remember_token_valid( $current_id, (string) $hash ) ) {
						// Only drop the bridge once the browser itself sent the cookie.
						// Same-request $_COOKIE injection must not clear it or the next page loops.
						if ( $this->browser_sent_2fa_cookie() ) {
							$bridge = get_user_meta( $current_id, 'aio_login_pro__2fa_auth_bridge', true );
							if ( is_array( $bridge ) ) {
								$bridge_token = isset( $bridge['token'] ) ? (string) $bridge['token'] : '';
								if ( '' === $bridge_token || hash_equals( $bridge_token, (string) $hash ) ) {
									delete_user_meta( $current_id, 'aio_login_pro__2fa_auth_bridge' );
								}
							}
						}
						return true;
					}
				}
			}

			// Short-lived bridge when Set-Cookie could not be sent on the verify request.
			$bridge = get_user_meta( $current_id, 'aio_login_pro__2fa_auth_bridge', true );
			if ( ! is_array( $bridge ) ) {
				return false;
			}
			$bridge_token   = isset( $bridge['token'] ) ? (string) $bridge['token'] : '';
			$bridge_expires = isset( $bridge['expires'] ) ? (int) $bridge['expires'] : 0;
			if ( '' === $bridge_token || $bridge_expires < time() ) {
				delete_user_meta( $current_id, 'aio_login_pro__2fa_auth_bridge' );
				return false;
			}

			if ( ! $this->is_remember_token_valid( $current_id, $bridge_token ) ) {
				delete_user_meta( $current_id, 'aio_login_pro__2fa_auth_bridge' );
				return false;
			}

			// Promote bridge → real cookie when headers are free (post-verify admin/front request).
			// Keep bridge until handoff / browser-sent cookie confirms storage (avoids OTP loop).
			if ( ! headers_sent() ) {
				$this->set_2fa_auth_cookie( $current_id, $bridge_token );
			}
			return true;
		}

		/**
		 * Whether the HTTP Cookie header from the browser includes the 2FA auth cookie.
		 *
		 * @return bool
		 */
		private function browser_sent_2fa_cookie() {
			if ( empty( $_SERVER['HTTP_COOKIE'] ) ) {
				return false;
			}
			$raw  = (string) wp_unslash( $_SERVER['HTTP_COOKIE'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$name = $this->get_2fa_auth_cookie_name();
			return (bool) preg_match( '/(?:^|;\s*)' . preg_quote( $name, '/' ) . '=/', $raw );
		}

		/**
		 * Append a one-time handoff flag so the next page can set the 2FA cookie with clean headers.
		 *
		 * @param string $redirect_to Redirect URL.
		 * @param int    $user_id     User ID.
		 * @return string
		 */
		private function append_2fa_cookie_handoff_arg( $redirect_to, $user_id ) {
			$user_id = (int) $user_id;
			$bridge  = get_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge', true );
			if ( ! is_array( $bridge ) || empty( $bridge['token'] ) ) {
				return $redirect_to;
			}
			// If the browser already has the cookie, no handoff needed.
			if ( $this->browser_sent_2fa_cookie() ) {
				return $redirect_to;
			}
			return add_query_arg(
				array(
					'aio_2fa_complete' => rawurlencode( wp_hash( (string) $bridge['token'] . '|' . $user_id ) ),
				),
				$redirect_to
			);
		}

		/**
		 * Consume ?aio_2fa_complete=… and set the real 2FA cookie (headers are free here).
		 *
		 * @return void
		 */
		public function maybe_complete_2fa_cookie_handoff() {
			if ( empty( $_GET['aio_2fa_complete'] ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}

			$user_id = (int) get_current_user_id();
			if ( $user_id <= 0 ) {
				return;
			}

			$this->current_user = wp_get_current_user();
			$bridge             = get_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge', true );
			if ( ! is_array( $bridge ) || empty( $bridge['token'] ) ) {
				return;
			}
			$expires = isset( $bridge['expires'] ) ? (int) $bridge['expires'] : 0;
			if ( $expires < time() ) {
				delete_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge' );
				return;
			}

			$provided = sanitize_text_field( wp_unslash( $_GET['aio_2fa_complete'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$expected = wp_hash( (string) $bridge['token'] . '|' . $user_id );
			if ( ! hash_equals( $expected, $provided ) ) {
				return;
			}

			$bridge_token = (string) $bridge['token'];
			if ( ! $this->is_remember_token_valid( $user_id, $bridge_token ) ) {
				delete_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge' );
				return;
			}

			$this->set_2fa_auth_cookie( $user_id, $bridge_token );
			delete_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge' );

			$clean = remove_query_arg( 'aio_2fa_complete' );
			wp_safe_redirect( $clean );
			exit;
		}

		public static function get_verification_url( $redirect_to = '' ) {
			$args = array(
				'action' => 'aio_login_pro__two_factor_auth',
			);

			if ( ! empty( $redirect_to ) ) {
				$args['redirect_to'] = wp_validate_redirect( $redirect_to, admin_url() );
			}

			// Prefer the CWPAL slug URL when enabled. Avoids broken site_url()/wp_login_url()
			// rewrites (Free-only path) that turn OTP form actions / redirects into a loop.
			$login_base = self::get_login_base_url();

			return add_query_arg( $args, $login_base );
		}

		/**
		 * Login base URL for Email OTP (respects Change WP Admin Login slug).
		 *
		 * @return string
		 */
		private static function get_login_base_url() {
			if ( 'on' === get_option( 'aio_login__cwpal_enable' ) ) {
				if ( class_exists( '\AIO_Login\Change_WP_Admin_Login\Change_WP_Admin_Login' )
					&& method_exists( '\AIO_Login\Change_WP_Admin_Login\Change_WP_Admin_Login', 'get_instance' )
				) {
					$cwpal = \AIO_Login\Change_WP_Admin_Login\Change_WP_Admin_Login::get_instance();
					if ( $cwpal && method_exists( $cwpal, 'new_login_url' ) ) {
						return $cwpal->new_login_url();
					}
				}

				$slug = (string) get_option( 'aio_login_page', '' );
				if ( '' === $slug ) {
					$slug = (string) get_option( 'rwl_page', 'login' );
				}
				$slug = trim( $slug, '/' );
				if ( '' === $slug ) {
					$slug = 'login';
				}
				if ( get_option( 'permalink_structure' ) ) {
					return user_trailingslashit( home_url( '/' . $slug ) );
				}
				return home_url( '/' ) . '?' . rawurlencode( $slug );
			}

			return wp_login_url();
		}

		public function maybe_redirect_to_tfa( $redirect_to, $requested_redirect_to, $user ) {
			if ( ! ( $user instanceof \WP_User ) ) {
				return $redirect_to;
			}

			$this->current_user = $user;
			if ( ! $this->is_active() ) {
				return $redirect_to;
			}
			if ( $this->is_user_logged_in() ) {
				return $redirect_to;
			}

			$this->maybe_issue_email_otp();

			return self::get_verification_url( $redirect_to );
		}

		/**
		 * Force OTP challenge if the user is WP-authenticated but has not completed 2FA.
		 * Covers Login Redirection (and similar) sending users to frontend/admin without the OTP URL.
		 *
		 * @return void
		 */
		public function maybe_force_pending_otp_challenge() {
			if ( ! is_user_logged_in() ) {
				return;
			}
			if ( wp_doing_cron() ) {
				return;
			}
			// AJAX / REST handled by dedicated blockers — avoid query-param bypasses here.
			if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
				return;
			}

			$user = wp_get_current_user();
			if ( ! ( $user instanceof \WP_User ) || $user->ID <= 0 ) {
				return;
			}

			$this->current_user = $user;
			if ( ! $this->user_has_pending_login_challenge( $user ) ) {
				return;
			}

			if ( $this->is_allowed_pending_otp_request() ) {
				return;
			}

			$dest = '';
			if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
				$dest = home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
			$dest = wp_validate_redirect( $dest, admin_url() );

			wp_safe_redirect( self::get_verification_url( $dest ) );
			exit;
		}

		/**
		 * Block admin-ajax while Email OTP is pending (except logout).
		 *
		 * @return void
		 */
		public function maybe_block_pending_otp_ajax() {
			if ( ! wp_doing_ajax() || ! is_user_logged_in() ) {
				return;
			}

			$user = wp_get_current_user();
			if ( ! ( $user instanceof \WP_User ) || $user->ID <= 0 ) {
				return;
			}

			$this->current_user = $user;
			if ( ! $this->user_has_pending_login_challenge( $user ) ) {
				return;
			}

			// Logout must go through wp-login.php?action=logout&_wpnonce=… — never via admin-ajax.
			wp_send_json_error(
				array(
					'code'    => 'aio_login_2fa_required',
					'message' => __( 'Two-factor authentication is required before continuing.', 'change-wp-admin-login' ),
				),
				403
			);
		}

		/**
		 * Block cookie-authenticated REST while Email OTP is pending.
		 *
		 * @param mixed $result Existing auth result.
		 * @return mixed|\WP_Error
		 */
		public function maybe_block_pending_otp_rest( $result ) {
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! is_user_logged_in() ) {
				return $result;
			}

			$user = wp_get_current_user();
			if ( ! ( $user instanceof \WP_User ) || $user->ID <= 0 ) {
				return $result;
			}

			$this->current_user = $user;
			if ( ! $this->user_has_pending_login_challenge( $user ) ) {
				return $result;
			}

			return new \WP_Error(
				'aio_login_2fa_required',
				__( 'Two-factor authentication is required before continuing.', 'change-wp-admin-login' ),
				array( 'status' => 403 )
			);
		}

		/**
		 * Requests allowed while OTP is still pending (challenge screen + real logout only).
		 *
		 * @return bool
		 */
		private function is_allowed_pending_otp_request() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

			// Core logout only: wp-login.php?action=logout with a valid log-out nonce.
			if ( 'logout' === $action && $this->is_wp_login_request() && $this->is_valid_logout_request() ) {
				return true;
			}

			// Only the real OTP challenge on wp-login.php — not arbitrary pages with ?action=…
			if ( 'aio_login_pro__two_factor_auth' !== $action ) {
				return false;
			}

			return $this->is_wp_login_request();
		}

		/**
		 * Whether the current request is served by wp-login.php.
		 *
		 * @return bool
		 */
		private function is_wp_login_request() {
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? (string) wp_unslash( $_SERVER['SCRIPT_NAME'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( '' !== $script && false !== strpos( $script, 'wp-login.php' ) ) {
				return true;
			}

			if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
				return true;
			}

			// Change WP Login custom slug (pretty permalinks serve index.php, not wp-login.php).
			$slug = (string) get_option( 'aio_login_page', '' );
			if ( '' === $slug ) {
				$slug = (string) get_option( 'rwl_page', '' );
			}
			if ( '' === $slug ) {
				return false;
			}
			$path = '';
			if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
				$parsed = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
				$path   = isset( $parsed['path'] ) ? untrailingslashit( (string) $parsed['path'] ) : '';
			}
			$login_path = untrailingslashit( (string) wp_parse_url( home_url( '/' . $slug ), PHP_URL_PATH ) );

			return ( '' !== $path && '' !== $login_path && $path === $login_path );
		}

		/**
		 * Validate WordPress core logout nonce (same action as wp_nonce_url( …, 'log-out' )).
		 *
		 * @return bool
		 */
		private function is_valid_logout_request() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
			return '' !== $nonce && (bool) wp_verify_nonce( $nonce, 'log-out' );
		}

		private function is_email_otp_enabled() {
			return 'on' === get_option( 'aio_login_pro__2fa_email_otp_enable', 'off' );
		}

		/**
		 * Limited-user OTP CC: saved meta, else site admin email (matches UI default).
		 *
		 * @param int $user_id User ID.
		 * @return string Valid email or empty.
		 */
		private function get_limited_user_otp_cc_email( $user_id ) {
			$user_id = (int) $user_id;
			$cc      = sanitize_email( (string) get_user_meta( $user_id, 'aio_login_pro__2fa_email_cc', true ) );
			if ( empty( $cc ) || ! is_email( $cc ) ) {
				$cc = sanitize_email( (string) get_option( 'admin_email', '' ) );
			}
			return ( ! empty( $cc ) && is_email( $cc ) ) ? $cc : '';
		}

		/**
		 * Deliver OTP mail and a reliable copy to CC (Cc header alone is often dropped by SMTP).
		 *
		 * @param string       $recipient To address.
		 * @param string       $subject   Subject.
		 * @param string       $body      Body.
		 * @param string[]     $headers   Headers (without Cc).
		 * @param string       $cc_email  Optional CC address.
		 * @return bool Whether the primary recipient mail was sent.
		 */
		private function send_otp_mail_with_cc( $recipient, $subject, $body, $headers, $cc_email = '' ) {
			$recipient = sanitize_email( (string) $recipient );
			$cc_email  = sanitize_email( (string) $cc_email );
			$headers   = is_array( $headers ) ? $headers : array();

			$sent = wp_mail( $recipient, $subject, $body, $headers );
			if ( ! empty( $cc_email ) && is_email( $cc_email ) && 0 !== strcasecmp( $cc_email, $recipient ) ) {
				// Separate message so the copy is not lost when providers strip Cc / match From.
				wp_mail( $cc_email, $subject, $body, $headers );
			}

			return (bool) $sent;
		}

		/**
		 * Send a login email OTP when needed.
		 *
		 * @param bool $force Bypass resend cooldown (caller already enforced it).
		 */
		private function maybe_issue_email_otp( $force = false ) {
			if ( ! ( $this->current_user instanceof \WP_User ) ) {
				return;
			}
			$user_id = (int) $this->current_user->ID;
			$now     = time();

			$existing_hash = (string) get_user_meta( $user_id, 'aio_login_pro__email_otp_hash', true );
			$expires_at    = (int) get_user_meta( $user_id, 'aio_login_pro__email_otp_expires', true );
			$last_sent     = (int) get_user_meta( $user_id, 'aio_login_pro__email_otp_last_sent', true );
			if ( ! empty( $existing_hash ) && $expires_at > $now ) {
				return;
			}

			$email_settings  = get_option( 'aio_login_pro__2fa_email_settings', array() );
			$resend_cooldown = isset( $email_settings['resend_cooldown'] ) ? max( 0, absint( $email_settings['resend_cooldown'] ) ) : 30;
			// Avoid OTP email storms when the challenge reloads without a valid hash (e.g. cookie race).
			if ( ! $force && $resend_cooldown > 0 && $last_sent > 0 && ( $now - $last_sent ) < $resend_cooldown ) {
				return;
			}
			$cc_email = '';

			if ( user_can( $user_id, 'manage_options' ) ) {
				$admin_email = isset( $email_settings['admin_notification_email'] ) ? sanitize_email( $email_settings['admin_notification_email'] ) : '';
				$recipient   = ! empty( $admin_email ) ? $admin_email : $this->current_user->user_email;
			} else {
				$user_recipient = sanitize_email( (string) get_user_meta( $user_id, 'aio_login_pro__2fa_email_recipient', true ) );
				$recipient      = ! empty( $user_recipient ) ? $user_recipient : $this->current_user->user_email;
				$cc_email       = $this->get_limited_user_otp_cc_email( $user_id );
			}

			if ( empty( $recipient ) || ! is_email( $recipient ) ) {
				$this->wp_error->add( 'email_otp_failed', esc_html__( 'Invalid OTP recipient email. Please update Email One-Time Code settings.', 'change-wp-admin-login' ) );
				return;
			}

			$otp        = (string) wp_rand( 100000, 999999 );
			$otp_expiry = isset( $email_settings['otp_expiry'] ) ? max( 1, absint( $email_settings['otp_expiry'] ) ) : 5;
			$subject    = isset( $email_settings['email_subject'] ) ? sanitize_text_field( $email_settings['email_subject'] ) : __( 'Your One-Time Verification Code', 'change-wp-admin-login' );
			$template   = isset( $email_settings['email_template'] ) ? (string) $email_settings['email_template'] : '';
			if ( empty( $template ) ) {
				$template = self::get_default_email_otp_template();
			}

			$body = str_replace(
				array( '{user_name}', '{code}', '{expiry}', '{site_name}', '{site_url}' ),
				array(
					$this->current_user->display_name,
					$otp,
					(string) $otp_expiry,
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					home_url(),
				),
				$template
			);

			$headers      = array( 'Content-Type: text/plain; charset=UTF-8' );
			$sender_name  = isset( $email_settings['sender_name'] ) ? sanitize_text_field( $email_settings['sender_name'] ) : '';
			$sender_email = isset( $email_settings['sender_email'] ) ? sanitize_email( $email_settings['sender_email'] ) : '';
			$from_name    = ! empty( $sender_name ) ? $sender_name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$from_email   = ( ! empty( $sender_email ) && is_email( $sender_email ) ) ? $sender_email : '';
			if ( empty( $from_email ) ) {
				$from_email = sanitize_email( get_option( 'admin_email', '' ) );
			}
			if ( empty( $from_email ) || ! is_email( $from_email ) ) {
				$domain     = wp_parse_url( home_url(), PHP_URL_HOST );
				$domain     = $domain ? $domain : 'localhost';
				$from_email = 'wordpress@' . $domain;
			}
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );

			$sent = $this->send_otp_mail_with_cc( $recipient, $subject, $body, $headers, $cc_email );
			if ( ! $sent ) {
				$retry_headers   = array( 'Content-Type: text/plain; charset=UTF-8' );
				$retry_from_mail = sanitize_email( get_option( 'admin_email', '' ) );
				if ( ! empty( $retry_from_mail ) && is_email( $retry_from_mail ) ) {
					$retry_headers[] = sprintf( 'From: %s <%s>', $from_name, $retry_from_mail );
				} else {
					$retry_headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );
				}
				$sent = $this->send_otp_mail_with_cc( $recipient, $subject, $body, $retry_headers, $cc_email );
			}

			if ( ! $sent ) {
				$this->wp_error->add(
					'email_otp_failed',
					sprintf(
						/* translators: %s recipient email */
						esc_html__( 'Unable to send OTP email to %s. Please verify email settings/SMTP and try again.', 'change-wp-admin-login' ),
						esc_html( $recipient )
					)
				);
				return;
			}

			update_user_meta( $user_id, 'aio_login_pro__email_otp_hash', wp_hash_password( $otp ) );
			update_user_meta( $user_id, 'aio_login_pro__email_otp_expires', $now + ( $otp_expiry * MINUTE_IN_SECONDS ) );
			update_user_meta( $user_id, 'aio_login_pro__email_otp_attempts', 0 );
			update_user_meta( $user_id, 'aio_login_pro__email_otp_last_sent', $now );
		}

		private function maybe_handle_email_otp_resend() {
			if ( empty( $_GET['resend_otp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}
			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'aio_login_pro_resend_otp' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$this->wp_error->add( 'email_otp_resend_nonce', esc_html__( 'Invalid resend request. Please try again.', 'change-wp-admin-login' ) );
				return;
			}

			$user_id          = (int) $this->current_user->ID;
			$email_settings   = get_option( 'aio_login_pro__2fa_email_settings', array() );
			$resend_cooldown  = isset( $email_settings['resend_cooldown'] ) ? max( 0, absint( $email_settings['resend_cooldown'] ) ) : 30;
			$last_sent        = (int) get_user_meta( $user_id, 'aio_login_pro__email_otp_last_sent', true );
			if ( $resend_cooldown > 0 && ( time() - $last_sent ) < $resend_cooldown ) {
				$wait = $resend_cooldown - ( time() - $last_sent );
				$this->wp_error->add(
					'email_otp_resend_wait',
					sprintf(
						/* translators: %d seconds */
						esc_html__( 'Please wait %d second(s) before requesting another code.', 'change-wp-admin-login' ),
						max( 1, $wait )
					)
				);
				return;
			}

			delete_user_meta( $user_id, 'aio_login_pro__email_otp_hash' );
			delete_user_meta( $user_id, 'aio_login_pro__email_otp_expires' );
			$this->maybe_issue_email_otp( true );

			$redirect_to = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), admin_url() ) : admin_url(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect(
				add_query_arg(
					array(
						'action'     => 'aio_login_pro__two_factor_auth',
						'resent_otp' => '1',
						'redirect_to'=> $redirect_to,
					),
					wp_login_url()
				)
			);
			exit;
		}

		/**
		 * Verify submitted login email OTP.
		 *
		 * @param string $otp     Submitted code.
		 * @param bool   $consume When true, clear the challenge after a successful match.
		 * @return bool
		 */
		private function verify_email_otp( $otp, $consume = true ) {
			$user_id      = (int) $this->current_user->ID;
			$hash         = (string) get_user_meta( $user_id, 'aio_login_pro__email_otp_hash', true );
			$expires_at   = (int) get_user_meta( $user_id, 'aio_login_pro__email_otp_expires', true );
			$attempts     = (int) get_user_meta( $user_id, 'aio_login_pro__email_otp_attempts', true );
			$cfg          = $this->get_otp_lockout_settings( $user_id );
			$max_attempts = (int) $cfg['max_attempts'];

			if ( empty( $hash ) || $expires_at < time() ) {
				$this->wp_error->add( 'email_otp_expired', esc_html__( 'OTP expired. Please login again to receive a new code.', 'change-wp-admin-login' ) );
				return false;
			}

			if ( $attempts >= $max_attempts ) {
				$this->invalidate_login_email_otp_challenge( $user_id );
				$this->wp_error->add( 'email_otp_exhausted', esc_html__( 'Too many invalid codes. Please login again to receive a new code.', 'change-wp-admin-login' ) );
				return false;
			}

			if ( ! wp_check_password( (string) $otp, $hash ) ) {
				$attempts++;
				update_user_meta( $user_id, 'aio_login_pro__email_otp_attempts', $attempts );
				if ( $attempts >= $max_attempts ) {
					$this->invalidate_login_email_otp_challenge( $user_id );
					$this->wp_error->add( 'email_otp_exhausted', esc_html__( 'Too many invalid codes. Please login again to receive a new code.', 'change-wp-admin-login' ) );
				}
				return false;
			}

			if ( $consume ) {
				$this->invalidate_login_email_otp_challenge( $user_id );
			}
			return true;
		}

		/**
		 * Drop the active login email-OTP challenge for a user.
		 *
		 * @param int $user_id User ID.
		 */
		private function invalidate_login_email_otp_challenge( $user_id ) {
			$user_id = (int) $user_id;
			delete_user_meta( $user_id, 'aio_login_pro__email_otp_hash' );
			delete_user_meta( $user_id, 'aio_login_pro__email_otp_expires' );
			delete_user_meta( $user_id, 'aio_login_pro__email_otp_attempts' );
			delete_user_meta( $user_id, 'aio_login_pro__email_otp_last_sent' );
		}

		public function display_errors() {
			if ( $this->wp_error->has_errors() ) {
				foreach ( $this->wp_error->get_error_messages() as $message ) {
					echo '<div id="login_error"><p>' . wp_kses_post( $message ) . '</p></div>';
				}
			}
		}

		/**
		 * Clear this browser's remembered-2FA cookie and revoke only that device token.
		 * Other browsers keep their own tokens (avoids forcing OTP after logout elsewhere).
		 *
		 * @param int $user_id Trusted user ID from core's wp_logout action (before current user is cleared).
		 */
		public function two_factor_authentication_logout( $user_id = 0 ) {
			$user_id     = absint( $user_id );
			$cookie_name = $this->get_2fa_auth_cookie_name();

			$this_token = '';
			if ( isset( $_COOKIE[ $cookie_name ] ) ) {
				$parts = explode( '|', sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) ) );
				if ( 2 === count( $parts ) ) {
					$this_token = (string) $parts[1];
				}
			}

			// Always clear this browser's remember cookie; ownership comes from the hook, not the cookie.
			if ( ! headers_sent() ) {
				$opts = array(
					'expires'  => time() - YEAR_IN_SECONDS,
					'path'     => COOKIEPATH,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				);
				setcookie( $cookie_name, '', $opts );
				if ( SITECOOKIEPATH !== COOKIEPATH ) {
					$opts['path'] = SITECOOKIEPATH;
					setcookie( $cookie_name, '', $opts );
				}
			}
			unset( $_COOKIE[ $cookie_name ] );

			if ( $user_id > 0 ) {
				if ( '' !== $this_token ) {
					$this->revoke_remember_token( $user_id, $this_token );
				}
				$bridge = get_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge', true );
				if ( is_array( $bridge ) ) {
					$bridge_token = isset( $bridge['token'] ) ? (string) $bridge['token'] : '';
					if ( '' === $this_token || '' === $bridge_token || hash_equals( $bridge_token, $this_token ) ) {
						delete_user_meta( $user_id, 'aio_login_pro__2fa_auth_bridge' );
					}
				}
			}
		}

		public function hide_admin_bar( $show_admin_bar ) {
			if ( ! is_user_logged_in() ) {
				return $show_admin_bar;
			}
			$this->current_user = wp_get_current_user();
			if ( $this->is_active() && ! $this->is_user_logged_in() ) {
				return false;
			}
			return $show_admin_bar;
		}

		public function send_profile_setup_email_otp( $user_id ) {
			$user_id = (int) $user_id;
			$user    = get_userdata( $user_id );
			if ( ! $user ) {
				return new \WP_Error( 'aio_login_pro__error', esc_html__( 'Invalid user.', 'change-wp-admin-login' ), array( 'status' => 400 ) );
			}

			if ( ! Two_Factor::is_2fa_module_master_enabled() && ! $this->is_email_otp_enabled() ) {
				return new \WP_Error( 'aio_login_pro__error', esc_html__( 'Email OTP is not available.', 'change-wp-admin-login' ), array( 'status' => 400 ) );
			}

			$email_settings  = get_option( 'aio_login_pro__2fa_email_settings', array() );
			$resend_cooldown = isset( $email_settings['resend_cooldown'] ) ? max( 0, absint( $email_settings['resend_cooldown'] ) ) : 30;
			$last_sent       = (int) get_user_meta( $user_id, 'aio_login_pro__profile_email_otp_last_sent', true );
			if ( $resend_cooldown > 0 && ( time() - $last_sent ) < $resend_cooldown ) {
				$wait = $resend_cooldown - ( time() - $last_sent );
				return new \WP_Error(
					'aio_login_pro__error',
					sprintf(
						/* translators: %d seconds */
						esc_html__( 'Please wait %d second(s) before requesting another code.', 'change-wp-admin-login' ),
						max( 1, $wait )
					),
					array( 'status' => 429 )
				);
			}

			$cc_email = '';
			if ( user_can( $user_id, 'manage_options' ) ) {
				$admin_email = isset( $email_settings['admin_notification_email'] ) ? sanitize_email( $email_settings['admin_notification_email'] ) : '';
				$recipient   = ! empty( $admin_email ) ? $admin_email : $user->user_email;
			} else {
				$user_recipient = sanitize_email( (string) get_user_meta( $user_id, 'aio_login_pro__2fa_email_recipient', true ) );
				$recipient      = ! empty( $user_recipient ) ? $user_recipient : $user->user_email;
				$cc_email       = $this->get_limited_user_otp_cc_email( $user_id );
			}

			if ( empty( $recipient ) || ! is_email( $recipient ) ) {
				return new \WP_Error( 'aio_login_pro__error', esc_html__( 'Invalid OTP recipient email. Please update Email One-Time Code settings.', 'change-wp-admin-login' ), array( 'status' => 400 ) );
			}

			$otp        = (string) wp_rand( 100000, 999999 );
			$otp_expiry = isset( $email_settings['otp_expiry'] ) ? max( 1, absint( $email_settings['otp_expiry'] ) ) : 5;
			$subject    = isset( $email_settings['email_subject'] ) ? sanitize_text_field( $email_settings['email_subject'] ) : __( 'Your One-Time Verification Code', 'change-wp-admin-login' );
			$template   = isset( $email_settings['email_template'] ) ? (string) $email_settings['email_template'] : '';
			if ( empty( $template ) ) {
				$template = self::get_default_email_otp_template();
			}

			$body = str_replace(
				array( '{user_name}', '{code}', '{expiry}', '{site_name}', '{site_url}' ),
				array(
					$user->display_name,
					$otp,
					(string) $otp_expiry,
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					home_url(),
				),
				$template
			);

			$headers      = array( 'Content-Type: text/plain; charset=UTF-8' );
			$sender_name  = isset( $email_settings['sender_name'] ) ? sanitize_text_field( $email_settings['sender_name'] ) : '';
			$sender_email = isset( $email_settings['sender_email'] ) ? sanitize_email( $email_settings['sender_email'] ) : '';
			$from_name    = ! empty( $sender_name ) ? $sender_name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$from_email   = ( ! empty( $sender_email ) && is_email( $sender_email ) ) ? $sender_email : sanitize_email( get_option( 'admin_email', '' ) );
			if ( empty( $from_email ) || ! is_email( $from_email ) ) {
				$domain     = wp_parse_url( home_url(), PHP_URL_HOST );
				$from_email = 'wordpress@' . ( $domain ? $domain : 'localhost' );
			}
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );

			$sent = $this->send_otp_mail_with_cc( $recipient, $subject, $body, $headers, $cc_email );
			if ( ! $sent ) {
				return new \WP_Error(
					'aio_login_pro__error',
					sprintf(
						/* translators: %s recipient email */
						esc_html__( 'Unable to send OTP email to %s. Please verify email settings/SMTP and try again.', 'change-wp-admin-login' ),
						esc_html( $recipient )
					),
					array( 'status' => 500 )
				);
			}

			$now = time();
			update_user_meta( $user_id, 'aio_login_pro__profile_email_otp_hash', wp_hash_password( $otp ) );
			update_user_meta( $user_id, 'aio_login_pro__profile_email_otp_expires', $now + ( $otp_expiry * MINUTE_IN_SECONDS ) );
			update_user_meta( $user_id, 'aio_login_pro__profile_email_otp_attempts', 0 );
			update_user_meta( $user_id, 'aio_login_pro__profile_email_otp_last_sent', $now );

			return true;
		}

		public function verify_profile_setup_email_otp( $user_id, $otp ) {
			$user_id = (int) $user_id;
			$hash    = (string) get_user_meta( $user_id, 'aio_login_pro__profile_email_otp_hash', true );
			$expires = (int) get_user_meta( $user_id, 'aio_login_pro__profile_email_otp_expires', true );
			$attempts = (int) get_user_meta( $user_id, 'aio_login_pro__profile_email_otp_attempts', true );
			$email_settings = get_option( 'aio_login_pro__2fa_email_settings', array() );
			$max_attempts   = isset( $email_settings['max_otp_attempts'] ) ? max( 1, min( 50, absint( $email_settings['max_otp_attempts'] ) ) ) : 5;

			if ( empty( $hash ) || $expires < time() ) {
				return new \WP_Error( 'aio_login_pro__error', esc_html__( 'OTP expired. Please request a new code.', 'change-wp-admin-login' ), array( 'status' => 400 ) );
			}

			if ( $attempts >= $max_attempts ) {
				$this->invalidate_profile_email_otp_challenge( $user_id );
				return new \WP_Error(
					'aio_login_pro__error',
					esc_html__( 'Too many invalid codes. Please request a new code.', 'change-wp-admin-login' ),
					array( 'status' => 400 )
				);
			}

			if ( ! wp_check_password( (string) $otp, $hash ) ) {
				$attempts++;
				update_user_meta( $user_id, 'aio_login_pro__profile_email_otp_attempts', $attempts );
				if ( $attempts >= $max_attempts ) {
					$this->invalidate_profile_email_otp_challenge( $user_id );
					return new \WP_Error(
						'aio_login_pro__error',
						esc_html__( 'Too many invalid codes. Please request a new code.', 'change-wp-admin-login' ),
						array( 'status' => 400 )
					);
				}
				$remaining = max( 0, $max_attempts - $attempts );
				return new \WP_Error(
					'aio_login_pro__error',
					sprintf(
						/* translators: %d: remaining verification attempts */
						esc_html__( 'Invalid code. %d attempt(s) remaining.', 'change-wp-admin-login' ),
						$remaining
					),
					array( 'status' => 400 )
				);
			}

			$this->invalidate_profile_email_otp_challenge( $user_id );

			update_user_meta( $user_id, 'aio_login_pro__2fa_user_method', 'email' );
			delete_user_meta( $user_id, 'aio_login_pro__user_secret' );
			update_user_meta( $user_id, 'aio_login_pro__two_factor_auth_enable', 'off' );

			return true;
		}

		/**
		 * Drop the active profile-setup email-OTP challenge for a user.
		 *
		 * @param int $user_id User ID.
		 */
		private function invalidate_profile_email_otp_challenge( $user_id ) {
			$user_id = (int) $user_id;
			delete_user_meta( $user_id, 'aio_login_pro__profile_email_otp_hash' );
			delete_user_meta( $user_id, 'aio_login_pro__profile_email_otp_expires' );
			delete_user_meta( $user_id, 'aio_login_pro__profile_email_otp_attempts' );
			delete_user_meta( $user_id, 'aio_login_pro__profile_email_otp_last_sent' );
		}

		/**
		 * Default 2FA email OTP body (translatable placeholders must stay literal).
		 *
		 * @return string
		 */
		public static function get_default_email_otp_template() {
			/* translators: Placeholders {user_name}, {code}, {expiry}, {site_name}, and {site_url} must be kept unchanged. */
			return __( "Hello {user_name},\n\nYour verification code is: {code}\n\nThis code will expire in {expiry} minutes.\n\nIf you did not request this code, please ignore this email.\n\nThanks,\n{site_name}\n{site_url}", 'change-wp-admin-login' );
		}

		public function is_aio_2fa_cookie_valid_for_user( $user_id ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return false;
			}
			$user = get_userdata( $user_id );
			if ( ! $user instanceof \WP_User ) {
				return false;
			}
			$prev               = $this->current_user;
			$this->current_user = $user;
			$ok                 = $this->is_user_logged_in();
			$this->current_user = $prev;
			return $ok;
		}

		public static function get_instance() {
			static $instance = null;

			if ( is_null( $instance ) ) {
				$instance = new self();
			}

			return $instance;
		}
	}
}
