<?php
/**
 * Frontend functionality for Sharkdropship for Amazon
 *
 * @package Sharkdropship_Amazon_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend class
 */
class SHARAMAF_Frontend {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'wp_head', array( $this, 'track_sharamaf_product_view' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_sharamaf_frontend_scripts' ) );
    }
    
    /**
     * Track product view
     */
    public function track_sharamaf_product_view() {
        // Only track on single product pages
        if ( ! is_product() ) {
            return;
        }
        
        global $post;
        
        if ( ! $post || $post->post_type !== 'product' ) {
            return;
        }
        
        // Check if this is an Amazon product
        $product_url = get_post_meta( $post->ID, 'productUrl', true );
        if ( ! $product_url || stripos( $product_url, 'amazon' ) === false ) {
            return;
        }
        
        // Only track once per session
        $viewed_products = array();
        if ( isset( $_SESSION['sharamaf_viewed_products'] ) && is_array( $_SESSION['sharamaf_viewed_products'] ) ) {
            $viewed_products = array_map( 'absint', $_SESSION['sharamaf_viewed_products'] );
            $viewed_products = array_filter( $viewed_products );
        }
        
        if ( ! in_array( $post->ID, $viewed_products, true ) ) {
            // Increment view count
            $current_views = get_post_meta( $post->ID, 'product_views', true );
            $new_views = $current_views ? absint( $current_views ) + 1 : 1;
            update_post_meta( $post->ID, 'product_views', $new_views );
            
            // Mark as viewed in session
            $viewed_products[] = absint( $post->ID );
            $_SESSION['sharamaf_viewed_products'] = $viewed_products;
            
            // Log the view for debugging (optional)
            // if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            //     error_log( sprintf( 'Amazon product view tracked: Product ID %d, Views: %d', $post->ID, $new_views ) );
            // }
        }
    }
    
    /**
     * Enqueue frontend scripts
     */
    public function enqueue_sharamaf_frontend_scripts() {
        // Only enqueue on single product pages
        if ( ! is_product() ) {
            return;
        }
        
        global $post;
        
        if ( ! $post || $post->post_type !== 'product' ) {
            return;
        }
        
        // Check if this is an Amazon product
        $product_url = get_post_meta( $post->ID, 'productUrl', true );
        if ( ! $product_url || stripos( $product_url, 'amazon' ) === false ) {
            return;
        }
        
        wp_enqueue_script(
            'sharamaf-frontend',
            SHARAMAF_PLUGIN_URL . 'assets/js/amazon-frontend.js',
            array( 'jquery' ),
            SHARAMAF_VERSION,
            true
        );
        
        wp_localize_script( 'sharamaf-frontend', 'sharamaf_frontend', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'sharamaf_frontend_nonce' ),
            'product_id' => $post->ID,
        ) );
    }
}
