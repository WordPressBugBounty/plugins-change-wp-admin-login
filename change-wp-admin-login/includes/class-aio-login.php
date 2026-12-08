<?php
/**
 * Class AIO_Login
 *
 * @package All In One Login
 */

namespace AIO_Login;

use AIO_Login\Admin\Admin;
use AIO_Login\Change_WP_Admin_Login\Change_WP_Admin_Login;
use AIO_Login\Google_Recaptcha\Google_Recaptcha;
use AIO_Login\Helper\Helper;
use AIO_Login\Login_Controller\Failed_Logins;
use AIO_Login\Login_Controller\Login_Controller;
use AIO_Login\Login_Controller\Login_Redirection;
use AIO_Login\Login_Controller\Security_Controls;
use AIO_Login\Login_Customization\Login_Customization;
use AIO_Login\Login_Customization\Login_Customization_Output;
use AIO_Login\Rest_API\Controller;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'AIO_Login\\AIO_Login' ) ) {
	/**
	 * Class AIO_Login
	 */
	class AIO_Login {
		/**
		 * Plugin dependencies
		 *
		 * @var array $dependencies Plugin dependencies.
		 */
		public static $dependencies = array();

		/**
		 * AIO_Login constructor.
		 */
		public function __construct() {
			$this->include_files();

			self::class_loader( Admin::class );
			self::class_loader( \AIO_Login\Multisite\Network_Admin::class );
			self::class_loader( \AIO_Login\Multisite\Network_WP_Settings::class );
			self::class_loader( Change_WP_Admin_Login::class );
			self::class_loader( Google_Recaptcha::class );
			self::class_loader( Login_Controller::class );
			self::class_loader( Security_Controls::class );
			self::class_loader( Login_Redirection::class );
			self::class_loader( Login_Customization::class );
			self::class_loader( Login_Customization_Output::class );
			/*
			 * Free-only template renderer (default + template-8). Pro loads after free; defer the
			 * class_exists check so Pro's Login_Customization_Output owns premium templates when active.
			 */
			add_action(
				'plugins_loaded',
				static function () {
					if ( ! class_exists( 'AIO_Login_Pro\\Login_Customization\\Login_Customization_Output' ) ) {
						\AIO_Login\Login_Customization\Login_Customization_Output_Free::get_instance();
					}
				},
				20
			);
			self::class_loader( \AIO_Login_Pro\Login_Customization\Login_Customizer::class );
			self::class_loader( \AIO_Login\User_Enumeration_Protection\User_Enumeration_Protection::class );
			self::class_loader( \AIO_Login\Passwordless_Otp\OTP_Admin_Rest::class );
			self::class_loader( \AIO_Login\Passwordless_Otp\OTP_Login::class );
			self::class_loader( \AIO_Login\Two_Factor\Two_Factor::class );
			self::class_loader( \AIO_Login\Two_Factor\Two_Factor_Auth::class );
			// Magic Link is Pro-only (Guideline 5) — implementation lives in aio-login-pro.

			$this->init();

			do_action( 'aio_login__plugin_init' );
		}

		/**
		 * Include files.
		 */
		private function include_files() {
			require_once AIO_LOGIN__DIR_PATH . 'includes/class-helper.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/multisite/class-network-settings.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/multisite/class-network-admin.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/multisite/class-network-wp-settings.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/captcha/class-captcha-validation.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/admin/class-admin-js-i18n.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/admin/class-admin-i18n.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/admin/class-admin.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/change-wp-admin-login/class-change-wp-admin-login.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/google-recaptcha/class-google-recaptcha.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-controller/class-login-controller.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-controller/class-security-controls.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-controller/class-login-redirection.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-controller/class-failed-logins.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-customization/class-login-customization.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-customization/class-login-customization-output.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-customization/class-login-customizer-preview-guard.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-customization/class-login-customization-output-free.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/login-customization/class-login-customizer.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/user-enumeration-protection/class-user-enumeration-protection.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/user-enumeration-protection/class-user-enumeration-activator.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-lockout.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-encryption.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-settings.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-captcha.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-service.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-email-sender.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-admin-rest.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/passwordless-otp/class-otp-login.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/two-factor/class-two-factor.php';
			require_once AIO_LOGIN__DIR_PATH . 'includes/two-factor/class-two-factor-auth.php';
			// SMS OTP (User Phone, Country Codes) and Magic Link live in Pro (Guideline 5).
		}

		/**
		 * Class loader.
		 *
		 * @param string $class_name Class name.
		 */
		public static function class_loader( $class_name ) {
			$return = false;
			if ( class_exists( $class_name ) ) {
				if ( method_exists( $class_name, 'get_instance' ) ) {
					$return = $class_name::get_instance();

					self::$dependencies[ $class_name ] = $return;
				}
			}

			return $return;
		}

		/**
		 * Init.
		 */
		private function init() {
			register_activation_hook( AIO_LOGIN__FILE, array( $this, 'activate_plugin' ) );
			register_uninstall_hook( AIO_LOGIN__FILE, array( self::class, 'uninstall_plugin' ) );

			// Priority -10 so domain is loaded before other init callbacks that call __().
			add_action( 'init', array( $this, 'load_textdomain' ), -10 );
			add_action( 'init', array( $this, 'maybe_upgrade_plugin' ), 5 );
			add_action( 'init', array( $this, 'if_activation_hook_not_triggered' ) );

			if ( is_multisite() ) {
				add_action( 'wp_initialize_site', array( $this, 'new_site_registered' ) );
			}
		}

		/**
		 * Check if pro version is installed.
		 *
		 * @return bool
		 */
		public static function has_pro() {
			// Check if pro plugin is active via filter (set by pro plugin)
			$has_pro = apply_filters( 'aio_login_has_pro', false );
			
			if ( $has_pro ) {
				return true;
			}

			if ( function_exists( 'is_plugin_active' ) ) {
				if ( is_plugin_active( 'aio-login-pro/aio-login-pro.php' ) ) {
					return true;
				}
			}

			if ( class_exists( 'AIO_Login_Pro\\AIO_Login_Pro' ) ) {
				return true;
			}

			return false;
		}

		/**
		 * Activate plugin.
		 */
		public function activate_plugin() {
			$attempts_ok = Helper::create_table(
				'login_attempts',
				array(
					'user_login' => 'varchar(255) NOT NULL',
					'ip_address' => 'varchar(255) NOT NULL',
					'country'    => 'varchar(255) NOT NULL',
					'city'       => 'varchar(255) NOT NULL',
					'time'       => 'VARCHAR(255) NOT NULL',
					'user_agent' => 'varchar(255) NOT NULL',
					// Single-quoted default — ANSI_QUOTES mode rejects DEFAULT "".
					'status'     => "varchar(255) NOT NULL DEFAULT ''",
				)
			);
			$lockouts_ok = Helper::create_table(
				'login_lockouts',
				array(
					'ip_address' => 'varchar(255) NOT NULL',
					'country'    => 'varchar(255) NOT NULL',
					'city'       => 'varchar(255) NOT NULL',
					'time'       => 'bigint(20) NOT NULL',
					'user_agent' => 'varchar(255) NOT NULL',
				)
			);

			if ( $attempts_ok && $lockouts_ok ) {
				update_option( 'aio_login__update', 'true' );
			}

			update_option( 'aio_login__version', AIO_LOGIN__VERSION );

			\AIO_Login\Passwordless_Otp\OTP_Settings::set_defaults();

			// Set default options
			if ( ! get_option( 'aio_login_limit_attempts_enable' ) ) {
				update_option( 'aio_login_limit_attempts_enable', 'off' );
			}

			if ( ! get_option( 'aio_login_change_login_url_enable' ) ) {
				update_option( 'aio_login_change_login_url_enable', 'off' );
			}

			if ( ! get_option( 'aio_login_user_enumeration_enable' ) ) {
				update_option( 'aio_login_user_enumeration_enable', 'off' );
			}

			// Flush rewrite rules
			flush_rewrite_rules();
		}

		/**
		 * Uninstall AIO Login Free plugin.
		 *
		 * Deletes Free-owned options explicitly. Does not use LIKE 'aio_login%' so
		 * Pro (or other) settings are not wiped when Free is removed while Pro remains.
		 */
		public static function uninstall_plugin() {
			\AIO_Login\Helper\Helper::drop_table( 'login_attempts' );
			\AIO_Login\Helper\Helper::drop_table( 'login_lockouts' );
			// Legacy cleanup if an older Free install created this table before G5 split.
			\AIO_Login\Helper\Helper::drop_table( 'aio_login_enumeration_logs' );

			$free_options = array(
				'aio_login__version',
				'aio_login__update',
				'aio_login__cwpal_enable',
				'aio_login_change_login_url_enable',
				'aio_login_page',
				'aio_login_redirect',
				'aio_login_redirect_field',
				'rwl_page',
				'rwl_redirect',
				'rwl_redirect_field',
				'aio_login_rwl_options_migrated',
				'aio_login_google_recaptcha_enable',
				'aio_login_google_recaptcha_version',
				'aio_login_google_recaptcha_v2_site_key',
				'aio_login_google_recaptcha_v2_secret_key',
				'aio_login_google_recaptcha_v2_theme',
				'aio_login_google_recaptcha_v3_site_key',
				'aio_login_google_recaptcha_v3_secret_key',
				'aio_login_google_recaptcha_v3_threshold',
				'aio_login_user_enumeration_enable',
				'aio_login_user_enumeration_rest_api',
				'aio_login_user_enumeration_oembed',
				'aio_login_user_enumeration_sitemaps',
				'aio_login_user_enumeration_comments',
				'aio_login_user_enumeration_login_registration',
				'aio_login_otp_email_enable',
				'aio_login_otp_email_length',
				'aio_login_otp_email_expiration',
				'aio_login_otp_email_resend_timer',
				'aio_login_otp_email_max_retries',
				'aio_login_otp_block_duration',
				'aio_login_otp_length_hardened_6',
				'aio_login_otp_upgrade_hardened_241',
				'aio_login_logo',
				'aio_login_logo_url',
				'aio_login_logo_width',
				'aio_login_logo_height',
				'aio_login_logo_title',
				'aio_login_margin_bottom',
				'aio_login_disable_logo',
				'aio_login_background_color',
				'aio_login_background_image',
				'aio_login_background_image_mobile',
				'aio_login_favicon',
				'aio_login_login_page_title',
				'aio_login__customization_templates',
				'aio_login_el_text_font_family',
				'aio_login_elements_settings',
				'aio_login_forgot_background_color',
				'aio_login_forgot_background_image',
				'aio_login_trusted_proxies',
				'aio_login_trusted_proxy_header',
				'aio_login_incompatible_pro_notice',
				'aio_login_incompatible_pro_notice_dismissed',
				'aio_login_limit_attempts_enable',
				'aio_login_limit_attempts_maximum_attempts',
				'aio_login_limit_attempts_timeout',
			);

			foreach ( $free_options as $option ) {
				delete_option( $option );
			}

			// Shared Free/Pro-named options: only remove when Pro is not installed.
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$pro_present = defined( 'AIO_LOGIN_PRO__VERSION' )
				|| defined( 'AIO_LOGIN_PRO__FILE' )
				|| is_plugin_active( 'aio-login-pro/aio-login-pro.php' )
				|| is_plugin_active( 'aio-login-pro-released/aio-login-pro.php' );

			if ( ! $pro_present ) {
				$shared_when_free_only = array(
					'aio_login_pro__two_factor_auth_enable',
					'aio_login_pro__2fa_email_otp_enable',
					'aio_login_pro__2fa_email_settings',
					'aio_login_pro__2fa_policy_enforce_all',
					'aio_login_pro__2fa_policy_enforce_specific',
					'aio_login_pro__2fa_policy_roles',
					'aio_login_pro_login_redirection_enabled',
					'aio_login_pro_login_redirection_fallback_enabled',
					'aio_login_pro_login_redirection_fallback_type',
					'aio_login_pro_login_redirection_fallback_custom_url',
					'aio_login_pro_login_redirection_rules',
				);
				foreach ( $shared_when_free_only as $option ) {
					delete_option( $option );
				}
			}
		}

		/**
		 * Load textdomain for non–WordPress.org installs (local /languages .mo).
		 *
		 * WordPress.org auto-loads translations for hosted plugins; avoid load_plugin_textdomain().
		 */
		public function load_textdomain() {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			$mofile = AIO_LOGIN__DIR_PATH . 'languages/change-wp-admin-login-' . $locale . '.mo';
			if ( is_readable( $mofile ) ) {
				load_textdomain( 'change-wp-admin-login', $mofile );
			}
		}

		/**
		 * Run version-keyed migrations (including passwordless hardening on upgrade).
		 */
		public function maybe_upgrade_plugin() {
			\AIO_Login\Passwordless_Otp\OTP_Settings::apply_passwordless_upgrade_hardening();

			$stored = (string) get_option( 'aio_login__version', '0' );
			if ( version_compare( $stored, AIO_LOGIN__VERSION, '>=' ) ) {
				return;
			}

			update_option( 'aio_login__version', AIO_LOGIN__VERSION );
		}

		/**
		 * If activation hook not triggered (or tables missing after a failed create).
		 */
		public function if_activation_hook_not_triggered() {
			if ( ! is_admin() ) {
				return;
			}

			global $wpdb;
			$attempts_table = $wpdb->prefix . 'aio_login_login_attempts';
			$lockouts_table = $wpdb->prefix . 'aio_login_login_lockouts';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Activation repair check.
			$attempts_missing = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $attempts_table ) ) !== $attempts_table;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Activation repair check.
			$lockouts_missing = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lockouts_table ) ) !== $lockouts_table;
			$needs_setup      = ( 'true' !== get_option( 'aio_login__update' ) ) || $attempts_missing || $lockouts_missing;

			if ( $needs_setup ) {
				$attempts_ok = Helper::create_table(
					'login_attempts',
					array(
						'user_login' => 'varchar(255) NOT NULL',
						'ip_address' => 'varchar(255) NOT NULL',
						'country'    => 'varchar(255) NOT NULL',
						'city'       => 'varchar(255) NOT NULL',
						'time'       => 'VARCHAR(255) NOT NULL',
						'user_agent' => 'varchar(255) NOT NULL',
						// Single-quoted default — ANSI_QUOTES mode rejects DEFAULT "".
						'status'     => "varchar(255) NOT NULL DEFAULT ''",
					)
				);
				$lockouts_ok = Helper::create_table(
					'login_lockouts',
					array(
						'ip_address' => 'varchar(255) NOT NULL',
						'country'    => 'varchar(255) NOT NULL',
						'city'       => 'varchar(255) NOT NULL',
						'time'       => 'bigint(20) NOT NULL',
						'user_agent' => 'varchar(255) NOT NULL',
					)
				);

				\AIO_Login\Passwordless_Otp\OTP_Settings::set_defaults();

				// Only mark complete when both tables created successfully (allows retry).
				if ( $attempts_ok && $lockouts_ok ) {
					update_option( 'aio_login__update', 'true' );
				} else {
					delete_option( 'aio_login__update' );
				}
			}

			if ( ! get_option( 'aio_login__version' ) ) {
				// Only set default if the option doesn't exist
				if ( ! get_option( 'aio_login__cwpal_enable' ) ) {
					update_option( 'aio_login__cwpal_enable', 'on' );
				}
			}

		}

		/**
		 * New site registered.
		 *
		 * @param \WP_Site $new_site New site.
		 */
		 public function new_site_registered( $new_site ) {
			$site_id = $new_site->blog_id;
			switch_to_blog( $site_id );
			$this->activate_plugin();
			restore_current_blog();
		}

		/**
		 * Get instance.
		 *
		 * @return AIO_Login
		 */
		public static function get_instance() {
			static $instance = null;

			if ( is_null( $instance ) ) {
				$instance = new self();
			}

			return $instance;
		}
	}
}
