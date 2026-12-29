<?php
/**
 * Plugin Name: باشگاه مشتریان امید
 * Description: باشگاه مشتریان ماژولار، نسخه اول: مدیریت مشتریان با جستجو و فیلتر ایجکس.
 * Version: 1.2.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: OJG & Copilot
 * Text Domain: ojg-customers-club
 */
defined('ABSPATH') || exit;
define('OJGCC_VERSION', '1.2.2');
define('OJGCC_PATH', plugin_dir_path(__FILE__));
define('OJGCC_URL', plugin_dir_url(__FILE__));
require_once OJGCC_PATH . 'includes/class-ojgcc-customers.php';
require_once OJGCC_PATH . 'includes/class-ojgcc-points.php';
require_once OJGCC_PATH . 'includes/class-ojgcc-points-extra.php';
add_action('plugins_loaded', ['OJGCC_Points_Extra','init'], 22);
add_action('plugins_loaded', ['OJGCC_Points','init'], 21);
add_action('plugins_loaded', ['OJGCC_Customers','boot'], 20);
add_action('before_woocommerce_init', static function () {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

register_activation_hook(__FILE__, ['OJGCC_Points','install']);
