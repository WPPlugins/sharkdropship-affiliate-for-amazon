<?php
/**
 * Admin functionality for Sharkdropship for Amazon
 *
 * @package Sharkdropship_Amazon_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin class
 */
class SHARAMAF_Admin {

    /**
     * Minimum version of the Sharkdropship Chrome extension that stamps the
     * detection marker on wp-admin pages (data-sharkdropship-extension).
     */
    const EXTENSION_MIN_VERSION = '3.6.2';

    /**
     * Chrome Web Store listing of the companion extension (Amazon).
     */
    const EXTENSION_STORE_URL = 'https://chromewebstore.google.com/detail/sharkdropship-affiliate-f/lkdfdaconeeookejekfehcafogmbmcck';
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_sharamaf_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_sharamaf_admin_scripts' ) );
        add_action( 'wp_ajax_sharamaf_get_products', array( $this, 'sharamaf_ajax_get_products' ) );
        add_action( 'wp_ajax_sharamaf_update_views', array( $this, 'sharamaf_ajax_update_views' ) );
        add_action( 'wp_ajax_sharamaf_dismiss_notice', array( $this, 'sharamaf_ajax_dismiss_notice' ) );
    }
    
    /**
     * Add admin menu
     */
    public function add_sharamaf_admin_menu() {
        add_menu_page(
            esc_html__( 'Sharkdropship for Amazon', 'sharkdropship-affiliate-for-amazon' ),
            esc_html__( 'Sharkdropship for Amazon', 'sharkdropship-affiliate-for-amazon' ),
            'manage_options',
            'amazon-sharkdropship',
            array( $this, 'sharamaf_admin_page' ),
            'data:image/svg+xml;base64,' . base64_encode( '<svg width="20" height="20" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="9" fill="#FFD700" stroke="#FFA500" stroke-width="1"/><text x="10" y="13" font-family="Arial, sans-serif" font-size="10" font-weight="bold" text-anchor="middle" fill="#333333">A</text></svg>' ),
            31
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_sharamaf_admin_scripts( $hook ) {
        if ( 'toplevel_page_amazon-sharkdropship' !== $hook ) {
            return;
        }
        
        wp_enqueue_script(
            'sharamaf-admin',
            SHARAMAF_PLUGIN_URL . 'assets/js/amazon-admin.js',
            array( 'jquery' ),
            SHARAMAF_VERSION,
            true
        );
        

        // Live Chrome extension detection (status card at the top of the page).
        // Vanilla JS, no dependencies: it only reads the marker the extension
        // stamps on <html> and updates the card rendered by the admin page.
        wp_enqueue_script(
            'sharamaf-extension-status',
            SHARAMAF_PLUGIN_URL . 'assets/js/extension-status.js',
            array(),
            SHARAMAF_VERSION,
            true
        );

        wp_localize_script( 'sharamaf-extension-status', 'sharamafExtStatus', array(
            'minVersion' => self::EXTENSION_MIN_VERSION,
            'strings'    => array(
                'checking' => esc_html__( 'Checking this browser for the Sharkdropship Chrome extension…', 'sharkdropship-affiliate-for-amazon' ),
                'detected' => esc_html__( 'Extension detected ✓ — Sharkdropship extension version %s is active in this browser.', 'sharkdropship-affiliate-for-amazon' ),
                'outdated' => esc_html__( 'Your extension is outdated — version %s detected. Please update to version %s or later so this plugin can work with it.', 'sharkdropship-affiliate-for-amazon' ),
                'missing'  => sprintf( esc_html__( 'Extension not detected in this browser. Install it, or update it if you already have it — detection requires version %s or later.', 'sharkdropship-affiliate-for-amazon' ), self::EXTENSION_MIN_VERSION ),
                'install'  => esc_html__( 'Install the Chrome extension', 'sharkdropship-affiliate-for-amazon' ),
                'update'   => esc_html__( 'Update the Chrome extension', 'sharkdropship-affiliate-for-amazon' ),
            ),
        ) );

        wp_enqueue_style(
            'sharamaf-admin',
            SHARAMAF_PLUGIN_URL . 'assets/css/amazon-admin.css',
            array(),
            SHARAMAF_VERSION
        );
        
        wp_localize_script( 'sharamaf-admin', 'sharamaf_ajax', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'sharamaf_nonce' ),
            'currency_symbol' => get_woocommerce_currency_symbol(),
            'strings'  => array(
                'loading' => esc_html__( 'Loading...', 'sharkdropship-affiliate-for-amazon' ),
                'error'   => esc_html__( 'An error occurred. Please try again.', 'sharkdropship-affiliate-for-amazon' ),
            ),
        ) );
    }
    
    /**
     * Admin page content
     */
    public function sharamaf_admin_page() {
        // Check user capabilities
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        // Process form submission with nonce verification
        if ( isset( $_GET['sharamaf_admin_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sharamaf_admin_nonce'] ) ), 'sharamaf_admin_action' ) ) {
            $current_page = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
            $search_query = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
            
            // Validate sort_by parameter
            $allowed_sort_fields = array( 'title', 'date', 'views', 'sales', 'revenue' );
            $sort_by = isset( $_GET['sort'] ) ? sanitize_text_field( wp_unslash( $_GET['sort'] ) ) : 'title';
            if ( ! in_array( $sort_by, $allowed_sort_fields, true ) ) {
                $sort_by = 'title';
            }
            
            // Validate sort_order parameter
            $allowed_sort_orders = array( 'ASC', 'DESC' );
            $sort_order = isset( $_GET['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) : 'ASC';
            if ( ! in_array( $sort_order, $allowed_sort_orders, true ) ) {
                $sort_order = 'ASC';
            }
            
            // Validate views_filter parameter
            $allowed_views_filters = array( '', '0-10', '11-50', '51-100', '100+' );
            $views_filter = isset( $_GET['views_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['views_filter'] ) ) : '';
            if ( ! in_array( $views_filter, $allowed_views_filters, true ) ) {
                $views_filter = '';
            }
        } else {
            // Default values for initial page load (no nonce required for display)
            $current_page = 1;
            $search_query = '';
            $sort_by = 'title';
            $sort_order = 'ASC';
            $views_filter = '';
        }
        
        $products = $this->get_sharamaf_products( $current_page, $search_query, $sort_by, $sort_order, $views_filter );
        $total_products = $this->get_total_sharamaf_products( $search_query, $views_filter );
        $total_pages = ceil( $total_products / 20 );
        
        // Get metrics data
        $total_sales = $this->get_total_sharamaf_sales();
        $total_revenue = $this->get_total_sharamaf_revenue();
        
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Amazon Sharkdropship Dashboard', 'sharkdropship-affiliate-for-amazon' ); ?></h1>

            <!-- Chrome extension status: live detection of the extension marker.
                 The extension (3.6.2+) stamps data-sharkdropship-extension on <html>;
                 assets/js/extension-status.js reads it and updates this card.
                 Without JavaScript the card keeps its neutral "checking" state
                 and never blocks the page. -->
            <div class="sd-ext-status" id="sd-ext-status" data-state="checking" data-min-version="<?php echo esc_attr( self::EXTENSION_MIN_VERSION ); ?>">
                <div class="sd-ext-status-dot" aria-hidden="true"></div>
                <div class="sd-ext-status-body">
                    <h2 class="sd-ext-status-title"><?php esc_html_e( 'Chrome extension', 'sharkdropship-affiliate-for-amazon' ); ?></h2>
                    <p class="sd-ext-status-message"><?php esc_html_e( 'Checking this browser for the Sharkdropship Chrome extension…', 'sharkdropship-affiliate-for-amazon' ); ?></p>
                </div>
                <div class="sd-ext-status-actions" hidden>
                    <a href="<?php echo esc_url( self::EXTENSION_STORE_URL ); ?>" target="_blank" rel="noopener" class="button button-primary sd-ext-status-cta"><?php esc_html_e( 'Install the Chrome extension', 'sharkdropship-affiliate-for-amazon' ); ?></a>
                    <a href="https://sharkdropship.com" target="_blank" rel="noopener" class="sd-ext-status-link"><?php esc_html_e( 'See how it works at sharkdropship.com', 'sharkdropship-affiliate-for-amazon' ); ?></a>
                </div>
            </div>
            
            <?php if ( ! get_user_meta( get_current_user_id(), 'sharamaf_extension_notice_dismissed', true ) ) : ?>
            <!-- Chrome Extension Notice -->
            <div class="amazon-extension-notice">
                <div class="notice-header">
                    <div class="notice-badge">
                        <span class="dashicons dashicons-warning"></span>
                        <?php esc_html_e( 'REQUIRED', 'sharkdropship-affiliate-for-amazon' ); ?>
                    </div>
                    <h2><?php esc_html_e( '🚀 Install Chrome Extension to Import Products', 'sharkdropship-affiliate-for-amazon' ); ?></h2>
                </div>
                <div class="notice-content">
                    <div class="notice-icon">
                        <span class="dashicons dashicons-admin-plugins"></span>
                    </div>
                    <div class="notice-text">
                        <h3><?php esc_html_e( 'Chrome Extension Required for Product Import', 'sharkdropship-affiliate-for-amazon' ); ?></h3>
                        <div class="notice-benefits">
                            <div class="benefit-item">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e( 'One-click product import from Amazon', 'sharkdropship-affiliate-for-amazon' ); ?>
                            </div>
                            <div class="benefit-item">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e( 'Automatic image and price extraction', 'sharkdropship-affiliate-for-amazon' ); ?>
                            </div>
                            <div class="benefit-item">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e( 'Bulk import multiple products', 'sharkdropship-affiliate-for-amazon' ); ?>
                            </div>
                        </div>
                        <div class="notice-actions">
                            <a href="https://chromewebstore.google.com/detail/sharkdropship-affiliate-f/lkdfdaconeeookejekfehcafogmbmcck?hl=en" target="_blank" class="button button-primary button-large" id="download-extension">
                                <span class="dashicons dashicons-download"></span>
                                <?php esc_html_e( '📥 Install Chrome Extension Now', 'sharkdropship-affiliate-for-amazon' ); ?>
                            </a>
                            <a href="https://www.youtube.com/watch?v=Cs-06Xtf_V4" target="_blank" class="button button-secondary" id="learn-more">
                                <span class="dashicons dashicons-video-alt3"></span>
                                <?php esc_html_e( 'Watch Demo Video', 'sharkdropship-affiliate-for-amazon' ); ?>
                            </a>
                            <button type="button" class="notice-dismiss" id="dismiss-notice" title="<?php esc_attr_e( 'Dismiss this notice', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                <span class="dashicons dashicons-no-alt"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Metrics Dashboard -->
            <div class="amazon-metrics-dashboard">
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-products"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( number_format( $total_products ) ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Total Products', 'sharkdropship-affiliate-for-amazon' ); ?></div>
                    </div>
                </div>
                
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-cart"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( number_format( $total_sales ) ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Total Sales', 'sharkdropship-affiliate-for-amazon' ); ?></div>
                    </div>
                </div>
                
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-money-alt"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( get_woocommerce_currency_symbol() . number_format( $total_revenue, 2 ) ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Total Revenue', 'sharkdropship-affiliate-for-amazon' ); ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Search and Filter -->
            <div class="amazon-filters-section">
                <form method="get" action="">
                    <?php wp_nonce_field( 'sharamaf_admin_action', 'sharamaf_admin_nonce' ); ?>
                    <input type="hidden" name="page" value="amazon-sharkdropship">
                    
                    <div class="filters-container">
                        <div class="search-box">
                            <input type="text" 
                                   id="search-input"
                                   name="search" 
                                   value="<?php echo esc_attr( $search_query ); ?>" 
                                   placeholder="<?php esc_attr_e( 'Search products...', 'sharkdropship-affiliate-for-amazon' ); ?>">
                            <button type="submit" class="search-btn">
                                <span class="dashicons dashicons-search"></span>
                            </button>
                        </div>
                        
                        <div class="filter-controls">
                            <select name="views_filter" id="views-filter">
                                <option value=""><?php esc_html_e( 'All Views', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="0-10" <?php selected( $views_filter, '0-10' ); ?>><?php esc_html_e( '0-10 Views', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="11-50" <?php selected( $views_filter, '11-50' ); ?>><?php esc_html_e( '11-50 Views', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="51-100" <?php selected( $views_filter, '51-100' ); ?>><?php esc_html_e( '51-100 Views', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="100+" <?php selected( $views_filter, '100+' ); ?>><?php esc_html_e( '100+ Views', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                            </select>
                            
                            <select name="sort" id="sort-select">
                                <option value="title" <?php selected( $sort_by, 'title' ); ?>><?php esc_html_e( 'Sort by Title', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="date" <?php selected( $sort_by, 'date' ); ?>><?php esc_html_e( 'Sort by Date', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="views" <?php selected( $sort_by, 'views' ); ?>><?php esc_html_e( 'Sort by Views', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="sales" <?php selected( $sort_by, 'sales' ); ?>><?php esc_html_e( 'Sort by Sales', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="revenue" <?php selected( $sort_by, 'revenue' ); ?>><?php esc_html_e( 'Sort by Revenue', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                            </select>
                            
                            <select name="order" id="order-select">
                                <option value="ASC" <?php selected( $sort_order, 'ASC' ); ?>><?php esc_html_e( 'Ascending', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                                <option value="DESC" <?php selected( $sort_order, 'DESC' ); ?>><?php esc_html_e( 'Descending', 'sharkdropship-affiliate-for-amazon' ); ?></option>
                            </select>
                            
                            <button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'sharkdropship-affiliate-for-amazon' ); ?></button>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=amazon-sharkdropship' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Clear', 'sharkdropship-affiliate-for-amazon' ); ?></a>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Products Table -->
            <div class="amazon-sharkdropship-plugin-table-container">
                <?php if ( empty( $products ) ) : ?>
                    <div class="amazon-no-products-card" style="max-width: 480px; margin: 60px auto; padding: 32px 24px; background: #fff; border-radius: 12px; box-shadow: 0 2px 16px rgba(0,0,0,0.07); text-align: center;">
                        <div style="font-size: 48px; color: #ff9900; margin-bottom: 16px;">
                            <span class="dashicons dashicons-cart"></span>
                        </div>
                        <h2 style="margin-bottom: 12px;">
                            <?php esc_html_e( 'No Amazon products found', 'sharkdropship-affiliate-for-amazon' ); ?>
                        </h2>
                        <p style="margin-bottom: 24px; color: #555;">
                            <?php esc_html_e( 'You have not imported any products from Amazon yet. To get started, install the Sharkdropship Chrome extension and import your first product!', 'sharkdropship-affiliate-for-amazon' ); ?>
                        </p>
                                            <a href="https://chromewebstore.google.com/detail/sharkdropship-affiliate-f/lkdfdaconeeookejekfehcafogmbmcck?hl=en" target="_blank" class="button button-primary button-large" style="font-size: 16px; padding: 10px 32px;">
                        <?php esc_html_e( 'Get Chrome Extension', 'sharkdropship-affiliate-for-amazon' ); ?>
                    </a>
                    </div>
                <?php else : ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th class="column-product"><?php esc_html_e( 'Product', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                                <th class="column-price"><?php esc_html_e( 'Price', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                                <th class="column-views"><?php esc_html_e( 'Views', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                                <th class="column-sales"><?php esc_html_e( 'Sales', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                                <th class="column-revenue"><?php esc_html_e( 'Revenue', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                                <th class="column-date"><?php esc_html_e( 'Date Added', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                                <th class="column-actions"><?php esc_html_e( 'Actions', 'sharkdropship-affiliate-for-amazon' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $products as $product ) : ?>
                            <tr>
                                <td class="column-product">
                                    <div class="product-info">
                                        <div class="product-image">
                                            <?php 
                                            $thumbnail = get_the_post_thumbnail( $product->ID, array( 60, 60 ) );
                                            if ( $thumbnail ) {
                                                echo wp_kses_post( $thumbnail );
                                            } else {
                                                echo '<span class="dashicons dashicons-products"></span>';
                                            }
                                            ?>
                                        </div>
                                        <div class="product-details">
                                            <a href="<?php echo esc_url( get_edit_post_link( $product->ID ) ); ?>" class="product-title">
                                                <?php echo esc_html( $product->post_title ); ?>
                                            </a>
                                            <div class="product-id">
                                                <?php
                                                // translators: %d: Product ID
                                                printf( esc_html__( 'ID: %d', 'sharkdropship-affiliate-for-amazon' ), esc_html( $product->ID ) );
                                                ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="column-price" data-label="<?php esc_attr_e( 'Price', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                    <div class="product-price">
                                        <?php echo esc_html( get_woocommerce_currency_symbol() . get_post_meta( $product->ID, '_price', true ) ); ?>
                                    </div>
                                </td>
                                <td class="column-views" data-label="<?php esc_attr_e( 'Views', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                    <div class="views-count">
                                        <?php echo esc_html( $this->get_sharamaf_product_views( $product->ID ) ); ?>
                                    </div>
                                </td>
                                <td class="column-sales" data-label="<?php esc_attr_e( 'Sales', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                    <div class="sales-count">
                                        <?php echo esc_html( $this->get_sharamaf_product_sales( $product->ID ) ); ?>
                                    </div>
                                </td>
                                <td class="column-revenue" data-label="<?php esc_attr_e( 'Revenue', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                    <div class="revenue-amount">
                                        <?php echo esc_html( get_woocommerce_currency_symbol() . number_format( $this->get_sharamaf_product_revenue( $product->ID ), 2 ) ); ?>
                                    </div>
                                </td>
                                <td class="column-date" data-label="<?php esc_attr_e( 'Date Added', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                    <div class="date-added">
                                        <?php echo esc_html( get_the_date( 'Y-m-d', $product->ID ) ); ?>
                                    </div>
                                </td>
                                <td class="column-actions" data-label="<?php esc_attr_e( 'Actions', 'sharkdropship-affiliate-for-amazon' ); ?>">
                                    <div class="action-buttons">
                                        <a href="<?php echo esc_url( get_edit_post_link( $product->ID ) ); ?>" class="button button-edit">
                                            <span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Edit', 'sharkdropship-affiliate-for-amazon' ); ?>
                                        </a>
                                        <a href="<?php echo esc_url( get_permalink( $product->ID ) ); ?>" class="button button-view" target="_blank">
                                            <span class="dashicons dashicons-visibility"></span> <?php esc_html_e( 'View', 'sharkdropship-affiliate-for-amazon' ); ?>
                                        </a>
                                        <button type="button" class="button button-delete" data-product-id="<?php echo esc_attr( $product->ID ); ?>" data-product-title="<?php echo esc_attr( $product->post_title ); ?>">
                                            <span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Delete', 'sharkdropship-affiliate-for-amazon' ); ?>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            
            <!-- Delete Confirmation Modal -->
            <div class="delete-confirmation-modal" id="deleteConfirmationModal">
                <div class="delete-confirmation-content">
                    <div class="delete-confirmation-icon">
                        <span class="dashicons dashicons-warning"></span>
                    </div>
                    <h3 class="delete-confirmation-title"><?php esc_html_e( 'Delete Product', 'sharkdropship-affiliate-for-amazon' ); ?></h3>
                    <p class="delete-confirmation-message"><?php esc_html_e( 'Are you sure you want to delete this product? This action cannot be undone.', 'sharkdropship-affiliate-for-amazon' ); ?></p>
                    <div class="delete-confirmation-actions">
                        <button type="button" class="button button-cancel" id="cancelDelete"><?php esc_html_e( 'Cancel', 'sharkdropship-affiliate-for-amazon' ); ?></button>
                        <button type="button" class="button button-confirm" id="confirmDelete"><?php esc_html_e( 'Delete', 'sharkdropship-affiliate-for-amazon' ); ?></button>
                    </div>
                </div>
            </div>
            
            <!-- Pagination -->
            <?php if ( $total_pages > 1 ) : ?>
            <div class="amazon-pagination">
                <?php
                echo wp_kses_post( paginate_links( array(
                    'base' => add_query_arg( 'paged', '%#%' ),
                    'format' => '',
                    'prev_text' => esc_html__( '&laquo; Previous', 'sharkdropship-affiliate-for-amazon' ),
                    'next_text' => esc_html__( 'Next &raquo;', 'sharkdropship-affiliate-for-amazon' ),
                    'total' => $total_pages,
                    'current' => $current_page,
                ) ) );
                ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Get Amazon products
     */
    private function get_sharamaf_products( $page = 1, $search = '', $sort_by = 'title', $sort_order = 'ASC', $views_filter = '' ) {
        $args = array(
            'post_type' => 'product',
            'post_status' => 'any',
            'posts_per_page' => 20,
            'paged' => $page,
            'meta_query' => array(
                array(
                    'key' => 'productUrl',
                    'value' => 'amazon',
                    'compare' => 'LIKE',
                ),
            ),
        );
        
        // Add search
        if ( ! empty( $search ) ) {
            $args['s'] = $search;
        }
        
        // Add sorting
        switch ( $sort_by ) {
            case 'date':
                $args['orderby'] = 'date';
                break;
            case 'views':
                $args['meta_key'] = 'product_views';
                $args['orderby'] = 'meta_value_num';
                break;
            case 'sales':
                $args['meta_key'] = 'product_sales';
                $args['orderby'] = 'meta_value_num';
                break;
            case 'revenue':
                $args['meta_key'] = 'product_revenue';
                $args['orderby'] = 'meta_value_num';
                break;
            default:
                $args['orderby'] = 'title';
                break;
        }
        
        $args['order'] = $sort_order;
        
        $query = new WP_Query( $args );
        return $query->posts;
    }
    
    /**
     * Get total Amazon products count
     */
    private function get_total_sharamaf_products( $search = '', $views_filter = '' ) {
        $args = array(
            'post_type' => 'product',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'meta_query' => array(
                array(
                    'key' => 'productUrl',
                    'value' => 'amazon',
                    'compare' => 'LIKE',
                ),
            ),
        );
        
        if ( ! empty( $search ) ) {
            $args['s'] = $search;
        }
        
        $query = new WP_Query( $args );
        return $query->found_posts;
    }
    
    /**
     * Get product views
     */
    private function get_sharamaf_product_views( $product_id ) {
        return get_post_meta( $product_id, 'product_views', true ) ?: 0;
    }
    
    /**
     * Get product sales
     */
    private function get_sharamaf_product_sales( $product_id ) {
        // Check cache first
        $cache_key = 'amazon_product_sales_' . $product_id;
        $sales_count = wp_cache_get( $cache_key, 'sharamaf' );
        
        if ( false === $sales_count ) {
            // Use WordPress API instead of direct database query
            $orders = wc_get_orders( array(
                'status' => array( 'wc-completed', 'wc-processing' ),
                'limit' => -1,
                'return' => 'ids',
            ) );
            
            $sales_count = 0;
            foreach ( $orders as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( $order ) {
                    foreach ( $order->get_items() as $item ) {
                        if ( $item->get_product_id() == $product_id ) {
                            $sales_count++;
                        }
                    }
                }
            }
            
            // Cache the result for 1 hour
            wp_cache_set( $cache_key, $sales_count, 'sharamaf', HOUR_IN_SECONDS );
        }
        
        return intval( $sales_count );
    }
    
    /**
     * Get product revenue
     */
    private function get_sharamaf_product_revenue( $product_id ) {
        // Check cache first
        $cache_key = 'amazon_product_revenue_' . $product_id;
        $revenue = wp_cache_get( $cache_key, 'sharamaf' );
        
        if ( false === $revenue ) {
            // Use WordPress API instead of direct database query
            $orders = wc_get_orders( array(
                'status' => array( 'wc-completed', 'wc-processing' ),
                'limit' => -1,
            ) );
            
            $revenue = 0.00;
            foreach ( $orders as $order ) {
                foreach ( $order->get_items() as $item ) {
                    if ( $item->get_product_id() == $product_id ) {
                        $revenue += $item->get_total();
                    }
                }
            }
            
            // Cache the result for 1 hour
            wp_cache_set( $cache_key, $revenue, 'sharamaf', HOUR_IN_SECONDS );
        }
        
        return floatval( $revenue );
    }
    
    /**
     * Get total sales
     */
    private function get_total_sharamaf_sales() {
        // Check cache first
        $cache_key = 'amazon_total_sales';
        $total_sales = wp_cache_get( $cache_key, 'sharamaf' );
        
        if ( false === $total_sales ) {
            // Use WordPress API instead of direct database query
            $amazon_products = get_posts( array(
                'post_type' => 'product',
                'post_status' => 'any',
                'posts_per_page' => -1,
                'meta_query' => array(
                    array(
                        'key' => 'productUrl',
                        'value' => 'amazon',
                        'compare' => 'LIKE',
                    ),
                ),
                'fields' => 'ids',
            ) );
            
            $total_sales = 0;
            foreach ( $amazon_products as $product_id ) {
                $sales = $this->get_sharamaf_product_sales( $product_id );
                $total_sales += $sales;
            }
            
            // Cache the result for 1 hour
            wp_cache_set( $cache_key, $total_sales, 'sharamaf', HOUR_IN_SECONDS );
        }
        
        return $total_sales;
    }
    
    /**
     * Get total revenue
     */
    private function get_total_sharamaf_revenue() {
        // Check cache first
        $cache_key = 'amazon_total_revenue';
        $total_revenue = wp_cache_get( $cache_key, 'sharamaf' );
        
        if ( false === $total_revenue ) {
            // Use WordPress API instead of direct database query
            $amazon_products = get_posts( array(
                'post_type' => 'product',
                'post_status' => 'any',
                'posts_per_page' => -1,
                'meta_query' => array(
                    array(
                        'key' => 'productUrl',
                        'value' => 'amazon',
                        'compare' => 'LIKE',
                    ),
                ),
                'fields' => 'ids',
            ) );
            
            $total_revenue = 0;
            foreach ( $amazon_products as $product_id ) {
                $revenue = $this->get_sharamaf_product_revenue( $product_id );
                $total_revenue += $revenue;
            }
            
            // Cache the result for 1 hour
            wp_cache_set( $cache_key, $total_revenue, 'sharamaf', HOUR_IN_SECONDS );
        }
        
        return $total_revenue;
    }
    
    /**
     * Clear plugin cache
     */
    private function clear_sharamaf_cache() {
        wp_cache_delete_group( 'sharamaf' );
    }
    
    /**
     * AJAX get products
     */
    public function sharamaf_ajax_get_products() {
        // Verify nonce
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'sharamaf_nonce' ) ) {
            wp_send_json_error( esc_html__( 'Security check failed.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        $page = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
        $search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $sort_by = isset( $_POST['sort_by'] ) ? sanitize_text_field( wp_unslash( $_POST['sort_by'] ) ) : 'title';
        $sort_order = isset( $_POST['sort_order'] ) ? sanitize_text_field( wp_unslash( $_POST['sort_order'] ) ) : 'ASC';
        $views_filter = isset( $_POST['views_filter'] ) ? sanitize_text_field( wp_unslash( $_POST['views_filter'] ) ) : '';
        
        $products = $this->get_sharamaf_products( $page, $search, $sort_by, $sort_order, $views_filter );
        
        wp_send_json_success( $products );
    }
    
    /**
     * AJAX update views
     */
    public function sharamaf_ajax_update_views() {
        // Verify nonce
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'sharamaf_nonce' ) ) {
            wp_send_json_error( esc_html__( 'Security check failed.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        
        if ( ! $product_id ) {
            wp_send_json_error( esc_html__( 'Invalid product ID.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        $current_views = get_post_meta( $product_id, 'product_views', true );
        $new_views = $current_views ? absint( $current_views ) + 1 : 1;
        update_post_meta( $product_id, 'product_views', $new_views );
        
        // Clear cache for this product
        wp_cache_delete( 'amazon_product_sales_' . $product_id, 'sharamaf' );
        wp_cache_delete( 'amazon_product_revenue_' . $product_id, 'sharamaf' );
        
        wp_send_json_success( array( 'views' => $new_views ) );
    }
    
    /**
     * AJAX dismiss notice
     */
    public function sharamaf_ajax_dismiss_notice() {
        // Verify nonce
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'sharamaf_nonce' ) ) {
            wp_send_json_error( esc_html__( 'Security check failed.', 'sharkdropship-affiliate-for-amazon' ) );
        }
        
        update_user_meta( get_current_user_id(), 'sharamaf_extension_notice_dismissed', true );
        
        wp_send_json_success();
    }
} 