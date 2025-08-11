<?php
/**
 * Plugin Name: WP Chat Plugin
 * Description: A complete chat system with custom post types, shortcodes, and REST API
 * Version: 1.0.0
 * Author: Your Name
 * Text Domain: wp-chat-plugin
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WP_CHAT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WP_CHAT_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WP_CHAT_PLUGIN_VERSION', '1.0.0');

/**
 * Main Plugin Class
 */
class WPChatPlugin {
    
    public function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Load required files
        $this->load_dependencies();
        
        // Initialize components
        new WPChatCustomPostType();
        new WPChatShortcode();
        new WPChatRestAPI();
        new WPChatAdmin();
        
        // Load assets
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        require_once WP_CHAT_PLUGIN_PATH . 'includes/class-custom-post-type.php';
        require_once WP_CHAT_PLUGIN_PATH . 'includes/class-shortcode.php';
        require_once WP_CHAT_PLUGIN_PATH . 'includes/class-rest-api.php';
        require_once WP_CHAT_PLUGIN_PATH . 'includes/class-admin.php';
    }
    
    /**
     * Enqueue frontend scripts and styles
     */
    public function enqueue_scripts() {
        wp_enqueue_style(
            'wp-chat-widget', 
            WP_CHAT_PLUGIN_URL . 'assets/css/chat-widget.css', 
            array(), 
            WP_CHAT_PLUGIN_VERSION
        );
        
        wp_enqueue_script(
            'wp-chat-widget', 
            WP_CHAT_PLUGIN_URL . 'assets/js/chat-widget.js', 
            array(), 
            WP_CHAT_PLUGIN_VERSION, 
            true
        );
        
        // Localize script for AJAX
        wp_localize_script('wp-chat-widget', 'wpChatAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_chat_nonce'),
            'rest_url' => rest_url('wp-chat/v1/'),
            'rest_nonce' => wp_create_nonce('wp_rest')
        ));
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts() {
        wp_enqueue_style(
            'wp-chat-admin', 
            WP_CHAT_PLUGIN_URL . 'assets/css/chat-widget.css', 
            array(), 
            WP_CHAT_PLUGIN_VERSION
        );
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Flush rewrite rules to register custom post type URLs
        flush_rewrite_rules();
        
        // Create database tables if needed (for future expansion)
        $this->create_tables();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Create custom database tables
     */
    private function create_tables() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'chat_messages';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            session_id bigint(20) NOT NULL,
            user_id bigint(20) NOT NULL,
            message text NOT NULL,
            message_type varchar(50) DEFAULT 'user',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY user_id (user_id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
}

// Initialize the plugin
new WPChatPlugin();