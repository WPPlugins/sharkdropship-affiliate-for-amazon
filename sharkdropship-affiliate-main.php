<?php
/**
 * Plugin Name: Sharkdropship & affiliate for Amazon
 * Description: Amazon dropshipping & affiliate solution. Import products from Amazon to your WooCommerce store.
 * Version: 1.0.3
 * Author: Sharkdropship Team
 * Contributors: sharkdropship
 * Text Domain: sharkdropship-affiliate-for-amazon
 * Domain Path: /languages
 * Plugin URI: https://sharkdropship.com/amazon-plugin
 * Author URI: https://sharkdropship.com
 * Icon: assets/images/plugin-icon.svg
 * Requires at least: 5.0
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 11.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Sharkdropship_Amazon_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants
define( 'SHARAMAF_VERSION', '1.0.3' );
define( 'SHARAMAF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHARAMAF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SHARAMAF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Declare compatibility with WooCommerce HPOS (custom order tables).
// The plugin only reads orders through the wc_get_orders() / wc_get_order()
// APIs, which are HPOS-safe.
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

// Main plugin class
class SHARAMAF_Plugin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'init', array( $this, 'init' ) );
    }
    
    /**
     * Initialize the plugin
     */
    public function init() {
        // Check if WooCommerce is active
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return;
        }
        
        // Load admin functionality
        if ( is_admin() ) {
            require_once SHARAMAF_PLUGIN_DIR . 'includes/class-amazon-admin.php';
            new SHARAMAF_Admin();
        }
        
        // Load frontend functionality
        require_once SHARAMAF_PLUGIN_DIR . 'includes/class-amazon-frontend.php';
        new SHARAMAF_Frontend();
        
        // Load AJAX handlers
        require_once SHARAMAF_PLUGIN_DIR . 'includes/class-amazon-ajax.php';
        new SHARAMAF_Ajax();
    }
    
    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e( 'Sharkdropship for Amazon requires WooCommerce to be installed and activated.', 'sharkdropship-affiliate-for-amazon' ); ?></p>
        </div>
        <?php
    }
}

// Initialize the plugin
new SHARAMAF_Plugin();

// Activation hook
register_activation_hook( __FILE__, 'sharamaf_activate' );

/**
 * Plugin activation function
 */
function sharamaf_activate() {
    // Check if WooCommerce is active
    if ( ! class_exists( 'WooCommerce' ) ) {
        deactivate_plugins( SHARAMAF_PLUGIN_BASENAME );
        wp_die( esc_html__( 'This plugin requires WooCommerce to be installed and activated.', 'sharkdropship-affiliate-for-amazon' ) );
    }
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

// Deactivation hook
register_deactivation_hook( __FILE__, 'sharamaf_deactivate' );

/**
 * Plugin deactivation function
 */
function sharamaf_deactivate() {
    flush_rewrite_rules();
} 