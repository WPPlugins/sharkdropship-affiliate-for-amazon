<?php
/**
 * AJAX functionality for Sharkdropship for Amazon
 *
 * @package Sharkdropship_Amazon_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX class
 */
class SHARAMAF_Ajax {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'wp_ajax_sharamaf_frontend_track_view', array( $this, 'sharamaf_frontend_track_view' ) );
        add_action( 'wp_ajax_nopriv_sharamaf_frontend_track_view', array( $this, 'sharamaf_frontend_track_view' ) );
        add_action( 'wp_ajax_sharamaf_delete_product', array( $this, 'sharamaf_delete_product' ) );
    }
    
    /**
     * Frontend track view AJAX handler
     */
    public function sharamaf_frontend_track_view() {
        // Verify nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'sharamaf_frontend_nonce' ) ) {
            wp_send_json_error( esc_html__( 'Security check failed.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        
        if ( ! $product_id ) {
            wp_send_json_error( esc_html__( 'Invalid product ID.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Verify this is a valid product
        $product = get_post( $product_id );
        if ( ! $product || $product->post_type !== 'product' ) {
            wp_send_json_error( esc_html__( 'Invalid product.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Check if this is an Amazon product
        $product_url = get_post_meta( $product_id, 'productUrl', true );
        if ( ! $product_url || stripos( $product_url, 'amazon' ) === false ) {
            wp_send_json_error( esc_html__( 'Not an Amazon product.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Check if already viewed in this session
        $viewed_products = array();
        if ( isset( $_SESSION['sharamaf_viewed_products'] ) && is_array( $_SESSION['sharamaf_viewed_products'] ) ) {
            $viewed_products = array_map( 'absint', $_SESSION['sharamaf_viewed_products'] );
            $viewed_products = array_filter( $viewed_products );
        }
        
        if ( in_array( $product_id, $viewed_products, true ) ) {
            wp_send_json_success( array( 'message' => esc_html__( 'Already viewed in this session.', 'sharkdropship-affiliate-for-amazon' ) ) );
        }
        
        // Increment view count
        $current_views = get_post_meta( $product_id, 'product_views', true );
        $new_views = $current_views ? absint( $current_views ) + 1 : 1;
        update_post_meta( $product_id, 'product_views', $new_views );
        
        // Mark as viewed in session
        $viewed_products[] = $product_id;
        $_SESSION['sharamaf_viewed_products'] = $viewed_products;
        
        wp_send_json_success( array( 
            'views' => $new_views,
            'message' => esc_html__( 'View tracked successfully.', 'sharkdropship-affiliate-for-amazon' )
        ) );
    }
    
    /**
     * Delete product AJAX handler
     */
    public function sharamaf_delete_product() {
        // Verify nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'sharamaf_nonce' ) ) {
            wp_send_json_error( esc_html__( 'Security check failed.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Check user capabilities
        if ( ! current_user_can( 'delete_posts' ) ) {
            wp_send_json_error( esc_html__( 'You do not have permission to delete products.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        
        if ( ! $product_id ) {
            wp_send_json_error( esc_html__( 'Invalid product ID.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Verify this is a valid product
        $product = get_post( $product_id );
        if ( ! $product || $product->post_type !== 'product' ) {
            wp_send_json_error( esc_html__( 'Invalid product.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Check if this is an Amazon product
        $product_url = get_post_meta( $product_id, 'productUrl', true );
        if ( ! $product_url || stripos( $product_url, 'amazon' ) === false ) {
            wp_send_json_error( esc_html__( 'Not an Amazon product.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Delete the product
        $result = wp_delete_post( $product_id, true );
        
        if ( $result ) {
            wp_send_json_success( array(
                'message' => esc_html__( 'Product deleted successfully.', 'sharkdropship-affiliate-for-amazon' ),
                'product_id' => $product_id
            ) );
        } else {
            wp_send_json_error( esc_html__( 'Failed to delete product.', 'sharkdropship-affiliate-for-amazon' ) );
        }
    }
}
