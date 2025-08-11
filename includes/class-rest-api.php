<?php
/**
 * REST API Handler for Chat Plugin
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class WPChatRestAPI {
    
    public function __construct() {
        add_action('rest_api_init', array($this, 'register_routes'));
    }
    
    /**
     * Register REST API routes
     */
    public function register_routes() {
        $namespace = 'wp-chat/v1';
        
        // Sessions endpoints
        register_rest_route($namespace, '/sessions', array(
            array(
                'methods' => 'GET',
                'callback' => array($this, 'get_sessions'),
                'permission_callback' => array($this, 'check_permissions'),
            ),
            array(
                'methods' => 'POST',
                'callback' => array($this, 'create_session'),
                'permission_callback' => array($this, 'check_permissions'),
                'args' => array(
                    'title' => array(
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'content' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_textarea_field',
                    ),
                    'session_type' => array(
                        'required' => false,
                        'type' => 'string',
                        'enum' => array('support', 'sales', 'general', 'feedback'),
                        'default' => 'general',
                    ),
                ),
            ),
        ));
        
        // Single session endpoints
        register_rest_route($namespace, '/sessions/(?P<id>\d+)', array(
            array(
                'methods' => 'GET',
                'callback' => array($this, 'get_session'),
                'permission_callback' => array($this, 'check_permissions'),
            ),
            array(
                'methods' => 'PUT',
                'callback' => array($this, 'update_session'),
                'permission_callback' => array($this, 'check_permissions'),
            ),
            array(
                'methods' => 'DELETE',
                'callback' => array($this, 'delete_session'),
                'permission_callback' => array($this, 'check_permissions'),
            ),
        ));
        
        // Messages endpoints
        register_rest_route($namespace, '/sessions/(?P<id>\d+)/messages', array(
            array(
                'methods' => 'GET',
                'callback' => array($this, 'get_messages'),
                'permission_callback' => array($this, 'check_permissions'),
            ),
            array(
                'methods' => 'POST',
                'callback' => array($this, 'add_message'),
                'permission_callback' => array($this, 'check_permissions'),
                'args' => array(
                    'message' => array(
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_textarea_field',
                    ),
                    'message_type' => array(
                        'required' => false,
                        'type' => 'string',
                        'enum' => array('user', 'admin', 'system', 'bot'),
                        'default' => 'user',
                    ),
                ),
            ),
        ));
        
        // Delete message endpoint
        register_rest_route($namespace, '/messages/(?P<id>\d+)', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'delete_message'),
            'permission_callback' => array($this, 'check_permissions'),
        ));
        
        // Chat statistics endpoint
        register_rest_route($namespace, '/stats', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_chat_stats'),
            'permission_callback' => array($this, 'check_admin_permissions'),
        ));
    }
    
    /**
     * Get all chat sessions
     */
    public function get_sessions($request) {
        $params = $request->get_params();
        $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
        $per_page = isset($params['per_page']) ? max(1, min(100, intval($params['per_page']))) : 10;
        $status = isset($params['status']) ? sanitize_text_field($params['status']) : 'any';
        
        $args = array(
            'post_type' => 'chat_session',
            'post_status' => 'publish',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'date',
            'order' => 'DESC',
        );
        
        if ($status !== 'any') {
            $args['meta_query'] = array(
                array(
                    'key' => '_chat_session_status',
                    'value' => $status,
                    'compare' => '=',
                ),
            );
        }
        
        $query = new WP_Query($args);
        $sessions = array();
        
        foreach ($query->posts as $post) {
            $sessions[] = $this->format_session_data($post);
        }
        
        $response = rest_ensure_response($sessions);
        $response->header('X-Total-Count', $query->found_posts);
        $response->header('X-Total-Pages', $query->max_num_pages);
        
        return $response;
    }
    
    /**
     * Create new chat session
     */
    public function create_session($request) {
        $params = $request->get_params();
        $user_id = get_current_user_id();
        
        $session_id = WPChatCustomPostType::create_session(
            $params['title'], 
            $user_id,
            array('content' => isset($params['content']) ? $params['content'] : '')
        );
        
        if (!$session_id) {
            return new WP_Error('session_creation_failed', 'Failed to create chat session', array('status' => 500));
        }
        
        // Set session type if provided
        if (isset($params['session_type'])) {
            update_post_meta($session_id, '_chat_session_type', $params['session_type']);
        }
        
        $session = get_post($session_id);
        return rest_ensure_response($this->format_session_data($session));
    }
    
    /**
     * Get single chat session
     */
    public function get_session($request) {
        $session_id = (int) $request['id'];
        $post = get_post($session_id);
        
        if (!$post || $post->post_type !== 'chat_session') {
            return new WP_Error('session_not_found', 'Chat session not found', array('status' => 404));
        }
        
        return rest_ensure_response($this->format_session_data($post));
    }
    
    /**
     * Update chat session
     */
    public function update_session($request) {
        $session_id = (int) $request['id'];
        $params = $request->get_params();
        
        $post = get_post($session_id);
        if (!$post || $post->post_type !== 'chat_session') {
            return new WP_Error('session_not_found', 'Chat session not found', array('status' => 404));
        }
        
        $update_data = array('ID' => $session_id);
        
        if (isset($params['title'])) {
            $update_data['post_title'] = sanitize_text_field($params['title']);
        }
        
        if (isset($params['content'])) {
            $update_data['post_content'] = sanitize_textarea_field($params['content']);
        }
        
        $result = wp_update_post($update_data);
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Update meta fields
        $meta_fields = array('session_status', 'session_type', 'participant_count');
        foreach ($meta_fields as $field) {
            if (isset($params[$field])) {
                update_post_meta($session_id, '_chat_' . $field, sanitize_text_field($params[$field]));
            }
        }
        
        $updated_post = get_post($session_id);
        return rest_ensure_response($this->format_session_data($updated_post));
    }
    
    /**
     * Delete chat session
     */
    public function delete_session($request) {
        $session_id = (int) $request['id'];
        $post = get_post($session_id);
        
        if (!$post || $post->post_type !== 'chat_session') {
            return new WP_Error('session_not_found', 'Chat session not found', array('status' => 404));
        }
        
        $result = wp_delete_post($session_id, true);
        
        if (!$result) {
            return new WP_Error('session_deletion_failed', 'Failed to delete chat session', array('status' => 500));
        }
        
        // Delete associated messages
        global $wpdb;
        $table_name = $wpdb->prefix . 'chat_messages';
        $wpdb->delete($table_name, array('session_id' => $session_id));
        
        return rest_ensure_response(array('deleted' => true));
    }
    
    /**
     * Get messages for a session
     */
    public function get_messages($request) {
        $session_id = (int) $request['id'];
        $params = $request->get_params();
        $limit = isset($params['limit']) ? max(1, min(100, intval($params['limit']))) : 50;
        $offset = isset($params['offset']) ? max(0, intval($params['offset'])) : 0;
        
        // Verify session exists
        $post = get_post($session_id);
        if (!$post || $post->post_type !== 'chat_session') {
            return new WP_Error('session_not_found', 'Chat session not found', array('status' => 404));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'chat_messages';
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT m.*, u.display_name as user_name, u.user_email 
             FROM {$table_name} m 
             LEFT JOIN {$wpdb->users} u ON m.user_id = u.ID 
             WHERE m.session_id = %d 
             ORDER BY m.created_at ASC 
             LIMIT %d OFFSET %d",
            $session_id,
            $limit,
            $offset
        ));
        
        $messages = array();
        foreach ($results as $message) {
            $messages[] = array(
                'id' => (int) $message->id,
                'session_id' => (int) $message->session_id,
                'user_id' => (int) $message->user_id,
                'user_name' => $message->user_name ?: 'Anonymous',
                'message' => $message->message,
                'message_type' => $message->message_type,
                'created_at' => $message->created_at,
            );
        }
        
        return rest_ensure_response($messages);
    }
    
    /**
     * Add message to session
     */
    public function add_message($request) {
        $session_id = (int) $request['id'];
        $params = $request->get_params();
        $user_id = get_current_user_id();
        
        // Verify session exists
        $post = get_post($session_id);
        if (!$post || $post->post_type !== 'chat_session') {
            return new WP_Error('session_not_found', 'Chat session not found', array('status' => 404));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'chat_messages';
        
        $result = $wpdb->insert(
            $table_name,
            array(
                'session_id' => $session_id,
                'user_id' => $user_id,
                'message' => $params['message'],
                'message_type' => isset($params['message_type']) ? $params['message_type'] : 'user',
                'created_at' => current_time('mysql'),
            ),
            array('%d', '%d', '%s', '%s', '%s')
        );
        
        if ($result === false) {
            return new WP_Error('message_creation_failed', 'Failed to add message', array('status' => 500));
        }
        
        // Update session last activity
        update_post_meta($session_id, '_chat_last_activity', current_time('mysql'));
        
        $message_id = $wpdb->insert_id;
        $user = get_user_by('id', $user_id);
        
        return rest_ensure_response(array(
            'id' => $message_id,
            'session_id' => $session_id,
            'user_id' => $user_id,
            'user_name' => $user ? $user->display_name : 'Anonymous',
            'message' => $params['message'],
            'message_type' => isset($params['message_type']) ? $params['message_type'] : 'user',
            'created_at' => current_time('mysql'),
        ));
    }
    
    /**
     * Delete message
     */
    public function delete_message($request) {
        $message_id = (int) $request['id'];
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'chat_messages';
        
        $message = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id = %d",
            $message_id
        ));
        
        if (!$message) {
            return new WP_Error('message_not_found', 'Message not found', array('status' => 404));
        }
        
        $result = $wpdb->delete($table_name, array('id' => $message_id));
        
        if ($result === false) {
            return new WP_Error('message_deletion_failed', 'Failed to delete message', array('status' => 500));
        }
        
        return rest_ensure_response(array('deleted' => true));
    }
    
    /**
     * Get chat statistics
     */
    public function get_chat_stats($request) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'chat_messages';
        
        // Total sessions
        $total_sessions = wp_count_posts('chat_session')->publish;
        
        // Active sessions
        $active_sessions = get_posts(array(
            'post_type' => 'chat_session',
            'meta_query' => array(
                array(
                    'key' => '_chat_session_status',
                    'value' => 'active',
                    'compare' => '=',
                ),
            ),
            'fields' => 'ids',
        ));
        
        // Total messages
        $total_messages = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
        
        // Messages today
        $messages_today = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} WHERE DATE(created_at) = %s",
            current_time('Y-m-d')
        ));
        
        return rest_ensure_response(array(
            'total_sessions' => (int) $total_sessions,
            'active_sessions' => count($active_sessions),
            'total_messages' => (int) $total_messages,
            'messages_today' => (int) $messages_today,
        ));
    }
    
    /**
     * Check permissions for API access
     */
    public function check_permissions($request) {
        // Allow read access for logged-in users
        if ($request->get_method() === 'GET') {
            return is_user_logged_in();
        }
        
        // Require edit capabilities for write operations
        return current_user_can('edit_posts');
    }
    
    /**
     * Check admin permissions
     */
    public function check_admin_permissions($request) {
        return current_user_can('manage_options');
    }
    
    /**
     * Format session data for API response
     */
    private function format_session_data($post) {
        return array(
            'id' => (int) $post->ID,
            'title' => $post->post_title,
            'content' => $post->post_content,
            'status' => get_post_meta($post->ID, '_chat_session_status', true) ?: 'active',
            'type' => get_post_meta($post->ID, '_chat_session_type', true) ?: 'general',
            'participant_count' => (int) get_post_meta($post->ID, '_chat_participant_count', true),
            'last_activity' => get_post_meta($post->ID, '_chat_last_activity', true),
            'created_at' => $post->post_date,
            'modified_at' => $post->post_modified,
            'author_id' => (int) $post->post_author,
            'author_name' => get_the_author_meta('display_name', $post->post_author),
        );
    }
}
