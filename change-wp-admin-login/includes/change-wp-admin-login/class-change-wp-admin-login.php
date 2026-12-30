<?php
/**
 * Class Change_WP_Admin_Login
 *
 * @package AIO Login
 */

namespace AIO_Login\Change_WP_Admin_Login;

use AIO_Login\Helper\Helper;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'AIO_Login\\Change_WP_Admin_Login\\Change_WP_Admin_Login' ) ) {
	/**
	 * Class Change_WP_Admin_Login
	 */
	class Change_WP_Admin_Login {
		/**
		 * WP login php.
		 *
		 * @var string $wp_login_php WP login php.
		 */
		private $wp_login_php;

		/**
		 * When true, wp-login.php was requested with Customizer preview flags; auth decided on wp_loaded.
		 *
		 * @var bool
		 */
		private $customizer_wp_login_pending = false;

		/**
		 * Get plugin base name.
		 *
		 * @return string
		 */
		private function basename() {
			return plugin_basename( __FILE__ );
		}

		/**
		 * Use trailing slashes.
		 *
		 * @return bool
		 */
		private function use_trailing_slashes() {
			return str_ends_with( get_option( 'permalink_structure' ), '/' );
		}

		/**
		 * User trailingslashit.
		 *
		 * @param string $str URL.
		 *
		 * @return string
		 */
		private function user_trailingslashit( $str ) {
			return $this->use_trailing_slashes() ? trailingslashit( $str ) : untrailingslashit( $str );
		}

		/**
		 * Load the front-end 404 template without including core template-loader.php.
		 */
		private function wp_template_loader() {
			global $pagenow, $wp_query;

			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$pagenow = 'index.php';

			if ( ! defined( 'WP_USE_THEMES' ) ) {
				define( 'WP_USE_THEMES', true );
			}

			wp();

			if ( isset( $_SERVER['REQUEST_URI'] ) && $_SERVER['REQUEST_URI'] === $this->user_trailingslashit( str_repeat( '-/', 10 ) ) ) {
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/wp-login-php/' );
			}

			if ( $wp_query instanceof \WP_Query ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();

			$template = get_404_template();
			if ( ! $template ) {
				$template = get_index_template();
			}
			if ( $template ) {
				include $template; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			}

			die;
		}


		/**
		 * One-time migrate legacy rwl_* options to aio_login_* (AIOL-832).
		 */
		public function maybe_migrate_rwl_options() {
			if ( get_option( 'aio_login_rwl_options_migrated' ) ) {
				return;
			}

			$page = get_option( 'rwl_page', false );
			if ( false !== $page && false === get_option( 'aio_login_page', false ) ) {
				update_option( 'aio_login_page', $page, false );
			}

			$redirect_field = get_option( 'rwl_redirect_field', false );
			if ( false !== $redirect_field && false === get_option( 'aio_login_redirect_field', false ) ) {
				update_option( 'aio_login_redirect_field', $redirect_field, false );
			}

			$redirect = get_option( 'rwl_redirect', false );
			if ( false !== $redirect && false === get_option( 'aio_login_redirect', false ) ) {
				update_option( 'aio_login_redirect', $redirect, false );
			}

			if ( is_multisite() ) {
				$site_page = get_site_option( 'rwl_page', false );
				if ( false !== $site_page && false === get_site_option( 'aio_login_page', false ) ) {
					update_site_option( 'aio_login_page', $site_page );
				}
			}

			update_option( 'aio_login_rwl_options_migrated', '1', false );
		}

		/**
		 * Login slug option with legacy rwl_page fallback.
		 *
		 * @param mixed $default Default when neither option is set.
		 * @return mixed
		 */
		private function get_login_page_option( $default = '' ) {
			$val = get_option( 'aio_login_page', null );
			if ( null === $val ) {
				$val = get_option( 'rwl_page', $default );
			}
			return $val;
		}

		/**
		 * Network login slug with legacy fallback.
		 *
		 * @param mixed $default Default.
		 * @return mixed
		 */
		private function get_login_page_site_option( $default = 'login' ) {
			$val = get_site_option( 'aio_login_page', null );
			if ( null === $val ) {
				$val = get_site_option( 'rwl_page', $default );
			}
			return $val;
		}

		/**
		 * Persist login slug (prefixed option).
		 *
		 * @param string $value Slug.
		 */
		private function update_login_page_option( $value ) {
			update_option( 'aio_login_page', $value );
		}

		/**
		 * Delete login slug (new + legacy).
		 */
		private function delete_login_page_option() {
			delete_option( 'aio_login_page' );
			delete_option( 'rwl_page' );
		}

		/**
		 * Persist network login slug.
		 *
		 * @param string $value Slug.
		 */
		private function update_login_page_site_option( $value ) {
			update_site_option( 'aio_login_page', $value );
		}

		/**
		 * Redirect path option with legacy rwl_redirect_field fallback.
		 *
		 * @param mixed $default Default.
		 * @return mixed
		 */
		private function get_redirect_field_option( $default = '' ) {
			$val = get_option( 'aio_login_redirect_field', null );
			if ( null === $val ) {
				$val = get_option( 'rwl_redirect_field', $default );
			}
			return $val;
		}

		/**
		 * Persist redirect path.
		 *
		 * @param string $value Path slug.
		 */
		private function update_redirect_field_option( $value ) {
			update_option( 'aio_login_redirect_field', $value );
		}

		/**
		 * New login slug.
		 *
		 * @return string
		 */
		private function new_login_slug() {
			$slug = $this->get_login_page_option( '' );

			if ( is_multisite() && is_plugin_active_for_network( $this->basename() ) ) {
				$slug = $this->get_login_page_site_option( 'login' );
			}

			if ( empty( $slug ) ) {
				$slug = 'login';
			}

			return $slug;
		}

		/**
		 * New login url.
		 *
		 * @param string $scheme Scheme.
		 *
		 * @return string
		 */
		public function new_login_url( $scheme = null ) {
			if ( get_option( 'permalink_structure' ) ) {
				return $this->user_trailingslashit( home_url( '/', $scheme ) . $this->new_login_slug() );
			} else {
				return home_url( '/', $scheme ) . '?' . $this->new_login_slug();
			}
		}

		/**
		 * Change_WP_Admin_Login constructor.
		 */
		public function __construct() {
			global $wp_version;

			if ( version_compare( $wp_version, '4.0-RC1-src', '<' ) ) {
				add_action( 'admin_notices', array( $this, 'admin_notices_incompatible' ) );
				add_action( 'network_admin_notices', array( $this, 'admin_notices_incompatible' ) );

				return;
			}

			$this->maybe_migrate_rwl_options();
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			add_action( 'admin_notices', array( $this, 'admin_notices' ) );
			add_action( 'network_admin_notices', array( $this, 'admin_notices' ) );

			if ( is_multisite() && ! function_exists( 'is_plugin_active_for_network' ) ) {
				require_once ABSPATH . '/wp-admin/includes/plugin.php';
			}

			if ( is_multisite() && is_plugin_active_for_network( $this->basename() ) ) {

				add_action( 'wpmu_options', array( $this, 'wpmu_options' ) );
				add_action( 'update_wpmu_options', array( $this, 'update_wpmu_options' ) );
			}

			// we are adding a toggle switch to the aio-login settings page.
			if ( $this->is_cwpal_enabled() ) {
				add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 1 );
				add_action( 'wp_loaded', array( $this, 'wp_loaded' ) );
				add_filter( 'site_url', array( $this, 'site_url' ), 10, 4 );
				add_filter( 'network_site_url', array( $this, 'network_site_url' ), 10, 3 );
				add_filter( 'wp_redirect', array( $this, 'wp_redirect' ), 10, 2 );
				add_filter( 'site_option_welcome_email', array( $this, 'welcome_email' ) );
				remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
			}

			add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
		}

		/**
		 * Is cwpal enabled.
		 *
		 * @return bool
		 */
		private function is_cwpal_enabled() {
			$enabled = get_option( 'aio_login__cwpal_enable' );

			return 'on' === $enabled;
		}

		/**
		 * Admin notices incompatible.
		 */
		public function admin_notices_incompatible() {
			echo '<div class="error">
				<p>'
					. sprintf(
						// translators: %1$s: plugin name.
						wp_kses_post( __( 'Please upgrade to the latest version of WordPress to activate %1$s.', 'change-wp-admin-login' ) ),
						'<strong>' . wp_kses_post( __( 'All In One Login', 'change-wp-admin-login' ) ) . '</strong>'
					)
				. '</p>
			</div>';
		}

		/**
		 * Wpmu options.
		 */
		public function wpmu_options() {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				return;
			}

			$value = $this->get_login_page_site_option( 'login' );
			?>
			<h3><?php echo esc_html__( 'Custom Login URL', 'change-wp-admin-login' ); ?></h3>
			<p>
				<?php
				echo esc_html__(
					'This option allows you to set a networkwide default, which can be overridden by individual sites. Simply go to the site\'s permalink settings to change the url.',
					'change-wp-admin-login'
				);
				?>
			</p>
			<table class="form-table">
				<tr valign="top">
					<th scope="row"><?php echo esc_html__( 'Networkwide default', 'change-wp-admin-login' ); ?></th>
					<td>
						<input
							id="aio-login-page-input"
							type="text"
							name="aio_login_page"
							value="<?php echo esc_attr( $value ); ?>"
						/>
					</td>
				</tr>
			</table>
			<?php
		}

		/**
		 * Update wpmu options.
		 */
		public function update_wpmu_options() {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				return;
			}

			check_admin_referer( 'siteoptions' );

			$page_raw = null;
			if ( isset( $_POST['aio_login_page'] ) ) {
				$page_raw = wp_unslash( $_POST['aio_login_page'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			} elseif ( isset( $_POST['rwl_page'] ) ) {
				$page_raw = wp_unslash( $_POST['rwl_page'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
			if ( null !== $page_raw ) {
				$rwl_page = sanitize_title_with_dashes( $page_raw );
				if ( ! str_contains( $rwl_page, 'wp-login' ) && ! in_array( $rwl_page, $this->forbidden_slugs(), true ) ) {
					$this->update_login_page_site_option( $rwl_page );
				}
			}
		}

		/**
		 * Admin init.
		 */
		public function admin_init() {
			global $pagenow;

			add_settings_section(
				'change-wp-admin-login-section',
				__( 'Custom Login URL', 'change-wp-admin-login' ),
				array( $this, 'rwl_section_desc' ),
				'permalink'
			);

			add_settings_section(
				'aio_login__cwpal_sections',
				__( 'Custom Login URL', 'change-wp-admin-login' ),
				array( $this, 'rwl_section_desc' ),
				'page=aio-login&tab=general'
			);

			add_settings_field(
				'aio_login__cwpal_enable',
				__( 'Enable', 'change-wp-admin-login' ),
				array( $this, 'rwl_enable_func' ),
				'page=aio-login&tab=general',
				'aio_login__cwpal_sections',
				array( 'label_for' => 'aio_login__cwpal_enable' )
			);

			add_settings_field(
				'aio-login-page',
				'<label for="aio-login-page-input">' . __( 'Login URL', 'change-wp-admin-login' ) . '</label>',
				array( $this, 'rwl_page_input' ),
				'permalink',
				'change-wp-admin-login-section'
			);

			// Add redirect field.
			add_settings_field(
				'aio_login_redirect_field',
				__( 'Redirect URL', 'change-wp-admin-login' ),
				array( $this, 'rwl_redirect_func' ),
				'permalink',
				'change-wp-admin-login-section'
			);

			add_settings_field(
				'aio-login-page',
				'<label for="aio-login-page-input">' . __( 'Login URL', 'change-wp-admin-login' ) . '</label>',
				array( $this, 'rwl_page_input' ),
				'page=aio-login&tab=general',
				'aio_login__cwpal_sections'
			);

			add_settings_field(
				'aio_login_redirect_field',
				__( 'Redirect URL', 'change-wp-admin-login' ),
				array( $this, 'rwl_redirect_func' ),
				'page=aio-login&tab=general',
				'aio_login__cwpal_sections'
			);

			register_setting(
				'permalink',
				'aio_login_page_input',
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_page_input' ),
				)
			);
			register_setting(
				'permalink',
				'aio_login_redirect_field',
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_redirect_field' ),
				)
			);

			register_setting(
				'aio_login__cwpal_settings',
				'aio_login__cwpal_enable',
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_toggle_switch' ),
				)
			);
			register_setting(
				'aio_login__cwpal_settings',
				'aio_login_page_input',
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_page_input' ),
				)
			);
			register_setting(
				'aio_login__cwpal_settings',
				'aio_login_redirect_field',
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_redirect_field' ),
				)
			);
			register_setting(
				'aio_login__cwpal_settings',
				'aio_login_page',
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_page_url' ),
				)
			);

			if ( current_user_can( 'manage_options' ) && isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-permalink' ) ) {
				if ( isset( $_POST['permalink_structure'] ) ) {
					$redirect_raw = null;
					if ( isset( $_POST['aio_login_redirect_field'] ) ) {
						$redirect_raw = wp_unslash( $_POST['aio_login_redirect_field'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					} elseif ( isset( $_POST['rwl_redirect_field'] ) ) {
						$redirect_raw = wp_unslash( $_POST['rwl_redirect_field'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					}
					if ( null !== $redirect_raw ) {
						$this->update_redirect_field_option( sanitize_title_with_dashes( $redirect_raw ) );
					}

					$page_raw = null;
					if ( isset( $_POST['aio_login_page'] ) ) {
						$page_raw = wp_unslash( $_POST['aio_login_page'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					} elseif ( isset( $_POST['rwl_page'] ) ) {
						$page_raw = wp_unslash( $_POST['rwl_page'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					}
					if ( null !== $page_raw ) {
						$rwl_page = sanitize_title_with_dashes( $page_raw );
						if ( ! str_contains( $rwl_page, 'wp-login' ) && ! in_array( $rwl_page, $this->forbidden_slugs(), true ) ) {
							if ( is_multisite() && $this->get_login_page_site_option( 'login' ) === $rwl_page ) {
								$this->delete_login_page_option();
							} else {
								$this->update_login_page_option( $rwl_page );
							}
						}
					}
				}

				if ( get_option( 'aio_login_redirect' ) || get_option( 'rwl_redirect' ) ) {
					delete_option( 'aio_login_redirect' );
					delete_option( 'rwl_redirect' );

					if ( is_multisite() && is_super_admin() && is_plugin_active_for_network( $this->basename() ) ) {
						$redirect = network_admin_url( 'settings.php#aio-login-page-input' );
					} else {
						$redirect = admin_url( 'options-permalink.php#aio-login-page-input' );
					}

					wp_safe_redirect( $redirect );

					die;
				}
			}
		}

		/**
		 * Sanitize urls.
		 *
		 * @param string $fields Fields.
		 *
		 * @return string
		 */
		public function sanitize_page_url( $fields ) {
			$rwl_page = sanitize_title_with_dashes( wp_unslash( $fields ) );
			if ( ! str_contains( $rwl_page, 'wp-login' ) && ! in_array( $rwl_page, $this->forbidden_slugs(), true ) ) {
				if ( is_multisite() && $this->get_login_page_site_option( 'login' ) === $rwl_page ) {
					return '';
				}
				return $rwl_page;
			}

			return sanitize_title_with_dashes( (string) $fields );
		}

		/**
		 * Sanitize redirect field.
		 *
		 * @param string $fields Fields.
		 *
		 * @return string
		 */
		public function sanitize_redirect_field( $fields ) {
			return sanitize_title_with_dashes( $fields );
		}

		/**
		 * Sanitize toggle switch.
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public function sanitize_toggle_switch( $value ) {
			return 'on' === $value ? 'on' : 'off';
		}

		/**
		 * Sanitize page input.
		 *
		 * @param string $fields Fields.
		 *
		 * @return string
		 */
		public function sanitize_page_input( $fields ) {
			return sanitize_text_field( wp_unslash( $fields ) );
		}

		/**
		 * RWL section desc.
		 */
		public function rwl_section_desc() {
			$out = '';

			if ( is_multisite() && is_super_admin() && is_plugin_active_for_network( $this->basename() ) ) {
				$out .= '<p>'
					. sprintf(
						// translators: %1$s: network settings url.
						wp_kses_post( __( 'To set a networkwide default, go to %1$s.', 'change-wp-admin-login' ) ),
						'<a href="' . network_admin_url( 'settings.php#aio-login-page-input' ) . '">' . __( 'Network Settings', 'change-wp-admin-login' ) . '</a>'
					)
				. '</p>';
			}

			echo wp_kses_post( $out );
		}

		/**
		 * RWL enable func.
		 */
		public function rwl_enable_func() {
			$value = get_option( 'aio_login__cwpal_enable' );

			echo '<div class="aio-login__toggle-switch-wrapper">
				<input class="aio-login__toggle-field" type="checkbox" id="aio_login__cwpal_enable" name="aio_login__cwpal_enable" value="on" ' . checked( 'on', $value, false ) . '>
				<label class="aio-login__toggle-switch" for="aio_login__cwpal_enable">
					<span class="aio-login__toggle-indicator"></span>
				</label>
			</div>';

			echo '<p class="description">
				<strong>'
					. esc_html__( 'Enable to customize your admin login URL.', 'change-wp-admin-login' )
				. '</strong>
			</p>';
		}

		/**
		 * RWL redirect func.
		 */
		public function rwl_redirect_func() {
			$value = $this->get_redirect_field_option();
			echo '<code>' . esc_url( trailingslashit( home_url() ) ) . '</code> <input type="text" value="' . esc_attr( $value ) . '" name="aio_login_redirect_field" id="aio_login_redirect_field" class="regular-text" /> <code>/</code>';
			echo '<p class="description">
				<strong>'
					. esc_html__( 'Specify URL where attempts to access wp-login or wp-admin should be redirected to. If custom URL is set above, By default, this will redirect to your site\'s Home page unless you set it to something else.', 'change-wp-admin-login' )
				. '</strong>
			</p>';
		}

		/**
		 * RWL page input.
		 */
		public function rwl_page_input() {
			if ( get_option( 'permalink_structure' ) ) {
				echo '<code>' . esc_url( trailingslashit( home_url() ) ) . '</code> <input id="aio-login-page-input" type="text" name="aio_login_page" value="' . esc_attr( $this->new_login_slug() ) . '">' . ( $this->use_trailing_slashes() ? ' <code>/</code>' : '' );
			} else {
				echo '<code>' . esc_url( trailingslashit( home_url() ) ) . '?</code> <input id="aio-login-page-input" type="text" name="aio_login_page" value="' . esc_attr( $this->new_login_slug() ) . '">';
			}

			echo '<p class="description">
				<strong>'
					. esc_html__( 'Protect your website by changing the login page URL.', 'change-wp-admin-login' )
				. '</strong>';
		}

		/**
		 * Admin notices.
		 */
		public function admin_notices() {
			global $pagenow;

			if ( ! is_network_admin() && 'options-permalink.php' === $pagenow && isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="updated">
					<p>'
						. sprintf(
							// translators: %1$s: new login url, %2$s: new login url.
							wp_kses_post( __( 'Your login page is now here: %1$s. Bookmark this page!', 'change-wp-admin-login' ) ),
							'<strong><a href="' . esc_url( $this->new_login_url() ) . '">' . esc_url( $this->new_login_url() ) . '</a></strong>'
						)
					. '</p>
				</div>';
			}
		}

		/**
		 * Whether the request query marks a WP Customizer / AIO Login login preview.
		 *
		 * @return bool
		 */
		private function request_has_customizer_login_preview_flags() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only Customizer flags.
			return (
				! empty( $_GET['aio_login_customizer_preview'] )
				|| ! empty( $_GET['customize_messenger_channel'] )
				|| ! empty( $_GET['customize_changeset_uuid'] )
			);
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Whether the current user may load real wp-login.php for Customizer preview.
		 *
		 * @return bool
		 */
		private function user_can_customizer_login_preview() {
			if ( ! is_user_logged_in() ) {
				return false;
			}

			return current_user_can( 'customize' ) || current_user_can( 'manage_options' );
		}

		/**
		 * Whether a login URL should stay on wp-login.php for Customizer (skip slug rewrite).
		 *
		 * @param string $url URL.
		 * @return bool
		 */
		private function url_is_customizer_login_preview( $url ) {
			if ( ! is_string( $url ) || '' === $url ) {
				return false;
			}

			return (
				false !== strpos( $url, 'aio_login_customizer_preview' )
				|| false !== strpos( $url, 'customize_messenger_channel' )
				|| false !== strpos( $url, 'customize_changeset_uuid' )
			);
		}

		/**
		 * Whether the current request is a ManageWP Worker master request.
		 *
		 * Worker POSTs the site URL with an `MWP-Action` header (handled on `init`).
		 * Never block / redirect these — a false positive here shows as a red status
		 * in the ManageWP dashboard with no error message.
		 *
		 * @return bool
		 */
		private function is_managewp_worker_request() {
			return ! empty( $_SERVER['HTTP_MWP_ACTION'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- presence-only check.
		}

		/**
		 * Basename of the current request path (no query string).
		 *
		 * @param string $request_url Raw REQUEST_URI.
		 * @return string
		 */
		private function request_path_basename( $request_url ) {
			$path = (string) ( wp_parse_url( rawurldecode( (string) $request_url ), PHP_URL_PATH ) ?? '' );
			return basename( untrailingslashit( $path ) );
		}

		/**
		 * Plugins loaded.
		 */
		public function plugins_loaded() {

			global $pagenow;

			// ManageWP Worker authenticates via headers — do not rewrite/die its requests.
			if ( $this->is_managewp_worker_request() ) {
				return;
			}

			if ( isset( $_SERVER['REQUEST_URI'] ) ) {
				$request_url = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
				$req_base    = $this->request_path_basename( $request_url );

				// Match real core scripts only — NEVER raw str_contains() on the full URI.
				// Example false positive: ".../_mwp-activate-pro.php" contains "wp-activate".
				if ( ! is_multisite() && in_array( $req_base, array( 'wp-signup.php', 'wp-activate.php', 'wp-signup', 'wp-activate' ), true ) ) {
					wp_die( esc_attr__( 'This feature is not enabled.', 'change-wp-admin-login' ) );
				}

				$request = wp_parse_url( rawurldecode( $request_url ) );

				if ( ( 'wp-login.php' === $req_base || ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === site_url( 'wp-login', 'relative' ) ) ) && ! is_admin() ) {

					// AIOL-813: let core handle password-form POSTs on the real wp-login.php.
					// Do not rewrite URI, set $pagenow, or re-require wp-login.php (that causes a blank page).
					if ( $this->request_is_postpass_post() ) {
						return;
					}

					// AIOL-806: defer block vs Customizer passthrough until wp_loaded (auth ready).
					if ( $this->request_has_customizer_login_preview_flags() ) {
						$this->customizer_wp_login_pending = true;
					} else {
						$this->wp_login_php = true;

						$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );

						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						$pagenow = 'index.php';
					}

				} elseif ( ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === home_url( $this->new_login_slug(), 'relative' ) ) || ( ! get_option( 'permalink_structure' ) && isset( $_GET[ $this->new_login_slug() ] ) && empty( $_GET[ $this->new_login_slug() ] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended

					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					$pagenow = 'wp-login.php';

				} elseif ( ( 'wp-register.php' === $req_base || ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === site_url( 'wp-register', 'relative' ) ) ) && ! is_admin() ) {

					$this->wp_login_php = true;

					$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );

					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					$pagenow = 'index.php';
				}
			}
		}

		/**
		 * WP loaded.
		 */
		public function wp_loaded() {
			global $pagenow;

			if ( $this->is_managewp_worker_request() ) {
				return;
			}
			// AIOL-813: postpass POSTs are already executing real wp-login.php — do not redirect/404/re-require.
			if ( $this->request_is_postpass_post() ) {
				return;
			}

			// AIOL-806: authorized Customizer preview may use real wp-login.php; others still get 404.
			if ( $this->customizer_wp_login_pending ) {
				if ( $this->user_can_customizer_login_preview() ) {
					return;
				}
				$this->wp_template_loader();
			}

			if ( is_admin() && ! is_user_logged_in() && ! defined( 'DOING_AJAX' ) ) {
				if ( 'false' === $this->get_redirect_field_option() ) {
					wp_safe_redirect( '/' );
				} else {
					wp_safe_redirect( '/' . $this->get_redirect_field_option() );
				}
				die;
			}

			if ( isset( $_SERVER['REQUEST_URI'] ) ) {
				$request = wp_parse_url( rawurldecode( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) );

				if ( 'wp-login.php' === $pagenow && $request['path'] !== $this->user_trailingslashit( $request['path'] ) && get_option( 'permalink_structure' ) ) {
					$query_string = '';
					if ( isset( $_SERVER['QUERY_STRING'] ) && ! empty( $_SERVER['QUERY_STRING'] ) ) {
						$query_string = '?' . sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) );
					}

					wp_safe_redirect( $this->user_trailingslashit( $request['path'] ) . $query_string );
					die;
				} elseif ( $this->wp_login_php ) {
					$referer = wp_get_referer();
					if ( $referer && str_contains( $referer, 'wp-activate.php' ) ) {
						$referer = wp_parse_url( $referer );
						if ( $referer && ! empty( $referer['query'] ) ) {
							parse_str( $referer['query'], $referer );
							if ( ! empty( $referer['key'] ) ) {
								$result = wpmu_activate_signup( $referer['key'] );
								if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'already_active', 'blog_taken' ), true ) ) {
									$query_string = '';
									if ( isset( $_SERVER['QUERY_STRING'] ) && ! empty( $_SERVER['QUERY_STRING'] ) ) {
										$query_string = '?' . sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) );
									}
									wp_safe_redirect( $this->new_login_url() . $query_string );
									die;
								}
							}
						}
					}

					$this->wp_template_loader();
				} elseif ( 'wp-login.php' === $pagenow ) {
					global $error, $interim_login, $action, $user_login;

					require_once ABSPATH . 'wp-login.php';

					die;
				}
			}
		}

		/**
		 * Site url.
		 *
		 * @param string $url URL.
		 * @param string $path Path.
		 * @param string $scheme Scheme.
		 *
		 * @return string
		 */
		public function site_url( $url, $path, $scheme ) {
			return $this->filter_wp_login_php( $url, $scheme );
		}

		/**
		 * Network site url.
		 *
		 * @param string $url URL.
		 * @param string $path Path.
		 * @param string $scheme Scheme.
		 *
		 * @return string
		 */
		public function network_site_url( $url, $path, $scheme ) {
			return $this->filter_wp_login_php( $url, $scheme );
		}

		/**
		 * Modify wp redirect.
		 *
		 * @param string $location Location.
		 *
		 * @return string
		 */
		public function wp_redirect( $location ) {
			// AIOL-819: during postpass, never rewrite a wp-login.php Location into the secret slug
			// (e.g. redirect_to / Referer pointing at wp-login.php). Send users home instead.
			if (
				$this->request_is_postpass_post()
				&& $this->url_points_to_wp_login( $location )
				&& ! $this->url_is_postpass_login( $location )
			) {
				return home_url( '/' );
			}

			// AIOL-827: for logged-out visitors outside the plugin's own login flow, never rewrite
			// a wp-login.php Location into the secret slug. Visitor-supplied redirect_to on scripts
			// like wp-comments-post.php would otherwise leak new_login_url() in the Location header.
			if ( $this->should_mask_logged_out_login_redirect( $location ) ) {
				return $this->get_logged_out_redirect_url();
			}

			return $this->filter_wp_login_php( $location );
		}

		/**
		 * Whether a wp_redirect Location targeting wp-login.php must be masked for a logged-out visitor.
		 *
		 * AIOL-827: applies on every script (not only /wp-admin/), so comment (and similar) redirects
		 * cannot disclose the custom login slug. Allows the plugin's own login page (logout, etc.).
		 *
		 * @param string $location Redirect Location.
		 * @return bool
		 */
		private function should_mask_logged_out_login_redirect( $location ) {
			if ( ! function_exists( 'is_user_logged_in' ) || is_user_logged_in() ) {
				return false;
			}

			if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
				return false;
			}

			// Own login flow (custom slug sets $pagenow to wp-login.php): logout / lostpassword redirects.
			global $pagenow;
			if ( isset( $pagenow ) && 'wp-login.php' === $pagenow ) {
				return false;
			}

			if ( ! $this->url_points_to_wp_login( $location ) ) {
				return false;
			}

			if ( $this->url_is_postpass_login( $location ) || $this->url_is_customizer_login_preview( $location ) ) {
				return false;
			}

			return true;
		}

		/**
		 * Safe redirect target for logged-out visitors instead of the secret login URL.
		 *
		 * AIOL-827: mirrors the /wp-admin/ masking branch — configured rwl_redirect_field, or home.
		 *
		 * @return string
		 */
		private function get_logged_out_redirect_url() {
			$redirect_url = get_option( 'rwl_redirect_field' );
			if ( empty( $redirect_url ) || false === $redirect_url || 'false' === $redirect_url ) {
				return home_url( '/' );
			}

			return home_url( '/' . ltrim( (string) $redirect_url, '/' ) );
		}

		/**
		 * Filter wp login php.
		 *
		 * @param string $url URL.
		 * @param string $scheme Scheme.
		 *
		 * @return string
		 */
		public function filter_wp_login_php( $url, $scheme = null ) {
			$current_url = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';

			// AIOL-806: keep Customizer preview on real wp-login.php (messenger + controls).
			if ( $this->url_is_customizer_login_preview( $url ) ) {
				return $url;
			}

			// AIOL-813: never rewrite postpass — password forms must not expose the secret login slug.
			if ( $this->url_is_postpass_login( $url ) ) {
				return $url;
			}

			// AIOL-819 defense-in-depth: during postpass POST, leave any wp-login.php URL alone
			// (site_url / network_site_url) so bare wp-login.php is never rewritten to the secret slug.
			if ( $this->request_is_postpass_post() && $this->url_points_to_wp_login( $url ) ) {
				return $url;
			}

			// Match real wp-login.php only — do NOT use bare "wp-login" (too broad) and never
			// treat "/wp-admin/" URLs as login URLs.
			if ( $this->url_points_to_wp_login( $url ) ) {
				if ( is_ssl() ) {
					$scheme = 'https';
				}
				$args = explode( '?', $url );
				if ( isset( $args[1] ) ) {
					wp_parse_str( $args[1], $args );

					// Fixed support ticket: https://wp.org/support/topic/plugin-causes-password-related-emails-to-fail/.
					$args = $this->rawurlencode_nested_array( $args );

					$url = add_query_arg( $args, $this->new_login_url( $scheme ) );
				} else {
					$url = $this->new_login_url( $scheme );
				}
			}

			// Important: plugin folder is "change-wp-admin-login" which CONTAINS the substring
			// "wp-admin". Never use raw strpos( $path, 'wp-admin' ) — that corrupts site_url()
			// / admin_url() / wp_login_url() and breaks Email OTP redirects into a loop.
			if ( ! $this->request_is_wp_admin_path( $current_url ) ) {
				return $url;
			}

			if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
				return $url;
			}

			if ( ! function_exists( 'is_user_logged_in' ) ) {
				return $url;
			}

			if ( ! is_user_logged_in() ) {
				$redirect_url = $this->get_redirect_field_option();
				if ( empty( $redirect_url ) || false === $redirect_url ) {
					$redirect_url = '';
				}

				return '/' . ltrim( (string) $redirect_url, '/' );
			}

			return $url;
		}

		/**
		 * Whether a URL targets core wp-login.php (not wp-admin, not the plugin directory name).
		 *
		 * @param string $url URL.
		 * @return bool
		 */
		private function url_points_to_wp_login( $url ) {
			if ( ! is_string( $url ) || '' === $url ) {
				return false;
			}
			$path = (string) ( wp_parse_url( $url, PHP_URL_PATH ) ?? $url );
			return (bool) preg_match( '#(?:^|/)wp-login\.php(?:$|/)#i', $path );
		}

		/**
		 * Whether a URL is the core post-password form endpoint (wp-login.php?action=postpass).
		 *
		 * AIOL-813: these URLs must stay on wp-login.php so password forms never print the secret slug.
		 *
		 * @param string $url URL.
		 * @return bool
		 */
		private function url_is_postpass_login( $url ) {
			if ( ! $this->url_points_to_wp_login( $url ) ) {
				return false;
			}
			$query = wp_parse_url( $url, PHP_URL_QUERY );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			wp_parse_str( $query, $args );
			return isset( $args['action'] ) && 'postpass' === $args['action'];
		}

		/**
		 * Whether the current request is a core post-password form submission.
		 *
		 * AIOL-813: must reach wp-login.php so the password cookie can be set.
		 *
		 * @return bool
		 */
		private function request_is_postpass_post() {
			if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
				return false;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Core postpass; action from request only.
			$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
			if ( '' === $action && isset( $_SERVER['QUERY_STRING'] ) ) {
				wp_parse_str( sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ), $query_args );
				$action = isset( $query_args['action'] ) ? (string) $query_args['action'] : '';
			}

			return 'postpass' === $action;
		}

		/**
		 * Whether the current script path is a real wp-admin request.
		 *
		 * Must not match plugin slugs like "change-wp-admin-login".
		 *
		 * @param string $script_path PHP_SELF or similar.
		 * @return bool
		 */
		private function request_is_wp_admin_path( $script_path ) {
			if ( ! is_string( $script_path ) || '' === $script_path ) {
				return false;
			}
			if ( defined( 'WP_ADMIN' ) && WP_ADMIN ) {
				return true;
			}
			return (bool) preg_match( '#(?:^|/)wp-admin(?:/|$)#', $script_path );
		}

		/**
		 * Raw url encode nested array.
		 *
		 * @param array $args Args.
		 *
		 * @fixed https://wp.org/support/topic/plugin-causes-password-related-emails-to-fail/
		 *
		 * @return array
		 */
		private function rawurlencode_nested_array( $args ) {

			foreach ( $args as $k => $v ) {
				if ( is_array( $v ) ) {
					$args[ $k ] = $this->rawurlencode_nested_array( $v );
				} else {
					$args[ $k ] = rawurlencode( $v );
				}
			}

			return $args;
		}

		/**
		 * Modify welcome email.
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public function welcome_email( $value ) {
			return str_replace( 'wp-login.php', trailingslashit( $this->new_login_slug() ), $value );
		}

		/**
		 * Forbidden slugs.
		 *
		 * @return array
		 */
		public function forbidden_slugs() {
			$wp = new \WP();

			return array_merge( $wp->public_query_vars, $wp->private_query_vars );
		}

		public function rest_api_init() {
			register_rest_route(
				'aio-login/change-wp-admin-login',
				'/get-settings',
				array(
					'methods'  => 'GET',
					'callback' => array( $this, 'get_settings' ),
					'permission_callback' => array( Helper::class, 'get_api_permission' ),
				)
			);

			register_rest_route(
				'aio-login/change-wp-admin-login',
				'/save-settings',
				array(
					'methods' => 'POST',
					'callback' => array( $this, 'save_settings' ),
					'permission_callback' => array( Helper::class, 'get_api_permission' ),
				)
			);
		}

		public function get_settings() {
			$settings = array(
				'login_url'    => $this->new_login_slug(),
				'redirect_url' => $this->get_redirect_field_option( '' ),
				'enabled'      => $this->is_cwpal_enabled(),
				'nonce'        => wp_create_nonce( 'change-wp-admin-login' ),
			);

			return rest_ensure_response( array(
				'success' => true,
				'data' => $settings,
			) );
		}

		public function save_settings( \WP_REST_Request $request ) {
			$params = $request->get_params();

			if ( isset( $params['_wpnonce'] ) && wp_verify_nonce( $params['_wpnonce'], 'change-wp-admin-login' ) ) {
				$enable       = 'off';
				$login_url    = sanitize_text_field( $params['login_url'] );
				$redirect_url = sanitize_text_field( $params['redirect_url'] );
				
				if ( isset( $params['enabled'] ) && true === $params['enabled'] ) {
					$enable = 'on';

					$this->update_login_page_option( sanitize_title_with_dashes( wp_unslash( $login_url ) ) );
					$this->update_redirect_field_option( sanitize_title_with_dashes( wp_unslash( $redirect_url ) ) );
				}

				update_option( 'aio_login__cwpal_enable', $enable );

				return rest_ensure_response(
					array(
						'success' => true,
						'message' => __( 'Settings saved successfully', 'change-wp-admin-login' ),
					)
				);
			}

			return new \WP_Error(
				'invalid_nonce',
				__( 'Nonce verification failed', 'change-wp-admin-login' ),
				array(
					'status' => 403,
				)
			);
		}

		/**
		 * Get instance.
		 *
		 * @return Change_WP_Admin_Login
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
