<?php
/**
 * Plugin Name: All In One Login
 * Plugin URI: https://aiologin.com/?utm_source=plugin&utm_medium=in-plugin&utm_campaign=website&utm_content=plugins-page_visit-plugin-site
 * Author: AIO Login
 * Author URI: https://aiologin.com/?utm_source=plugin&utm_medium=in-plugin&utm_campaign=website&utm_content=plugins-page_author-link
 * Description: A WordPress login security plugin with 2FA, login attempt limits, lockouts, CAPTCHA, social login, and custom login pages and URLs.
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Version: 2.6.0
 * Text Domain: change-wp-admin-login
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package All In One Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'AIO_LOGIN__FILE' ) ) {
	define( 'AIO_LOGIN__FILE', __FILE__ );
}

require_once plugin_dir_path( __FILE__ ) . 'aio-login.php';
