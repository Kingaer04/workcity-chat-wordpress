<?php
/**
 * Custom Post Type: Chat Session
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class WPChatCustomPostType {
    
    public function __construct() {
        add_action('init', array($this, 'register_post_type'));
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_meta_boxes'));
    }
    
    /**
     * Register the Chat Session custom post type
     */
    public function register_post_type() {
        $labels = array(
            'name'               => 'Chat Sessions',
            'singular_name'      => 'Chat Session',
            'menu_name'          => 'Chat Sessions',
            'add_new'            => 'Add New Session',
            'add_new_item'       => 'Add New Chat Session',
            'edit_item'          => 'Edit Chat Session',
            'new_item'           => 'New Chat Session',
            'view_item'          => 'View Chat Session',
            'search_items'       => 'Search Chat Sessions',
            'not_found'          => 'No chat sessions found',
            'not_found_in_trash' => 'No chat sessions found in Trash',
        );
        
        $args = array(
            'labels'              => $labels,
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_rest'        => true, // Enable Gutenberg editor
            'query_var'           => true,
            'rewrite'             => array('slug' => 'chat-session'),
            'capability_type'     => 'post',
            'has_archive'         => true,
            'hierarchical'        => false,
            'menu_position'       => 20,
            'menu_icon'           => 'dashicons-format-chat',
            'supports'            => array('title', 'editor', 'author', 'thumbnail', 'excerpt'),
            'taxonomies'          => array('category', 'post_tag'),
        );
        
        register_post_type('chat_session', $args);
    }
    
    /**
     * Add meta boxes for additional chat session data
     */
    public function add_meta_boxes() {
        add_meta_box(
            'chat-session-details',
            'Chat Session Details',
            array($this, 'render_meta_box'),
            'chat_session',
            'normal',
            'default'
        );
    }
    
    /**
     * Render the meta box content
     */
    public function render_meta_box($post) {
        // Add nonce for security
        wp_nonce_field('chat_session_meta_box', 'chat_session_meta_box_nonce');
        
        // Get existing values
        $session_status = get_post_meta($post->ID, '_chat_session_status', true);
        $participant_count = get_post_meta($post->ID, '_chat_participant_count', true);
        $session_type = get_post_meta($post->ID, '_chat_session_type', true);
        $last_activity = get_post_meta($post->ID, '_chat_last_activity', true);
        
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">Session Status</th>
                <td>
                    <select name="chat_session_status" id="chat_session_status">
                        <option value="active" <?php selected($session_status, 'active'); ?>>Active</option>
                        <option value="paused" <?php selected($session_status, 'paused'); ?>>Paused</option>
                        <option value="completed" <?php selected($session_status, 'completed'); ?>>Completed</option>
                        <option value="archived" <?php selected($session_status, 'archived'); ?>>Archived</option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row">Session Type</th>
                <td>
                    <select name="chat_session_type" id="chat_session_type">
                        <option value="support" <?php selected($session_type, 'support'); ?>>Support</option>
                        <option value="sales" <?php selected($session_type, 'sales'); ?>>Sales</option>
                        <option value="general" <?php selected($session_type, 'general'); ?>>General</option>
                        <option value="feedback" <?php selected($session_type, 'feedback'); ?>>Feedback</option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row">Participant Count</th>
                <td>
                    <input type="number" name="chat_participant_count" id="chat_participant_count" 
                           value="<?php echo esc_attr($participant_count); ?>" min="1" max="10" />
                </td>
            </tr>
            <tr>
                <th scope="row">Last Activity</th>
                <td>
                    <input type="datetime-local" name="chat_last_activity" id="chat_last_activity" 
                           value="<?php echo esc_attr($last_activity); ?>" />
                </td>
            </tr>
        </table>
        <?php
    }
    
    /**
     * Save meta box data
     */
    public function save_meta_boxes($post_id) {
        // Check if nonce is valid
        if (!isset($_POST['chat_session_meta_box_nonce']) || 
            !wp_verify_nonce($_POST['chat_session_meta_box_nonce'], 'chat_session_meta_box')) {
            return;
        }
        
        // Check if user has permissions to save data
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Check if not an autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check post type
        if (get_post_type($post_id) != 'chat_session') {
            return;
        }
        
        // Save meta data
        $fields = array(
            'chat_session_status',
            'chat_session_type',
            'chat_participant_count',
            'chat_last_activity'
        );
        
        foreach ($fields as $field) {
            if (isset($_POST[$field])) {
                $meta_key = '_' . $field;
                $meta_value = sanitize_text_field($_POST[$field]);
                update_post_meta($post_id, $meta_key, $meta_value);
            }
        }
        
        // Update last activity automatically
        update_post_meta($post_id, '_chat_last_activity', current_time('mysql'));
    }
    
    /**
     * Get chat session by ID
     */
    public static function get_session($session_id) {
        $post = get_post($session_id);
        
        if (!$post || $post->post_type != 'chat_session') {
            return false;
        }
        
        return array(
            'id' => $post->ID,
            'title' => $post->post_title,
            'content' => $post->post_content,
            'status' => get_post_meta($post->ID, '_chat_session_status', true),
            'type' => get_post_meta($post->ID, '_chat_session_type', true),
            'participant_count' => get_post_meta($post->ID, '_chat_participant_count', true),
            'last_activity' => get_post_meta($post->ID, '_chat_last_activity', true),
            'created_at' => $post->post_date,
            'author_id' => $post->post_author
        );
    }
    
    /**
     * Create new chat session
     */
    public static function create_session($title, $user_id = null, $args = array()) {
        $user_id = $user_id ?: get_current_user_id();
        
        $post_data = array(
            'post_title' => sanitize_text_field($title),
            'post_content' => isset($args['content']) ? $args['content'] : '',
            'post_status' => 'publish',
            'post_author' => $user_id,
            'post_type' => 'chat_session'
        );
        
        $session_id = wp_insert_post($post_data);
        
        if (is_wp_error($session_id)) {
            return false;
        }
        
        // Set default meta values
        update_post_meta($session_id, '_chat_session_status', 'active');
        update_post_meta($session_id, '_chat_session_type', 'general');
        update_post_meta($session_id, '_chat_participant_count', 1);
        update_post_meta($session_id, '_chat_last_activity', current_time('mysql'));
        
        return $session_id;
    }
}
