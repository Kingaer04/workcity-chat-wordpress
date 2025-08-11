<?php
/**
 * Shortcode Handler for Chat Widget
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class WPChatShortcode {
    
    public function __construct() {
        add_shortcode('chat_widget', array($this, 'render_chat_widget'));
        add_shortcode('chat_sessions', array($this, 'render_chat_sessions_list'));
    }
    
    /**
     * Render the chat widget shortcode
     * Usage: [chat_widget session_id="123" height="400px" theme="light"]
     */
    public function render_chat_widget($atts) {
        $atts = shortcode_atts(array(
            'session_id' => '',
            'height' => '400px',
            'width' => '100%',
            'theme' => 'light',
            'placeholder' => 'Type your message...',
            'auto_scroll' => 'true',
            'show_timestamps' => 'true',
            'max_messages' => '50'
        ), $atts, 'chat_widget');
        
        // Generate unique widget ID
        $widget_id = 'wp-chat-widget-' . uniqid();
        
        // If no session_id provided, create a new session
        if (empty($atts['session_id'])) {
            $session_title = 'Chat Session - ' . date('Y-m-d H:i:s');
            $atts['session_id'] = WPChatCustomPostType::create_session($session_title);
        }
        
        // Build the widget HTML
        ob_start();
        ?>
        <div id="<?php echo esc_attr($widget_id); ?>" 
             class="wp-chat-widget wp-chat-theme-<?php echo esc_attr($atts['theme']); ?>"
             data-session-id="<?php echo esc_attr($atts['session_id']); ?>"
             data-max-messages="<?php echo esc_attr($atts['max_messages']); ?>"
             data-auto-scroll="<?php echo esc_attr($atts['auto_scroll']); ?>"
             data-show-timestamps="<?php echo esc_attr($atts['show_timestamps']); ?>"
             style="height: <?php echo esc_attr($atts['height']); ?>; width: <?php echo esc_attr($atts['width']); ?>;">
            
            <!-- Chat Header -->
            <div class="wp-chat-header">
                <h4 class="wp-chat-title">
                    <?php echo esc_html(get_the_title($atts['session_id'])); ?>
                </h4>
                <div class="wp-chat-status">
                    <span class="wp-chat-status-indicator active"></span>
                    <span class="wp-chat-status-text">Active</span>
                </div>
            </div>
            
            <!-- Chat Messages Container -->
            <div class="wp-chat-messages" id="<?php echo esc_attr($widget_id); ?>-messages">
                <div class="wp-chat-loading">
                    <div class="wp-chat-loading-spinner"></div>
                    <span>Loading messages...</span>
                </div>
            </div>
            
            <!-- Chat Input -->
            <div class="wp-chat-input-container">
                <form class="wp-chat-input-form" id="<?php echo esc_attr($widget_id); ?>-form">
                    <input type="text" 
                           class="wp-chat-input" 
                           placeholder="<?php echo esc_attr($atts['placeholder']); ?>"
                           maxlength="500"
                           required>
                    <button type="submit" class="wp-chat-send-btn">
                        <span class="wp-chat-send-icon">➤</span>
                    </button>
                </form>
                <div class="wp-chat-typing-indicator" style="display: none;">
                    <span>Someone is typing...</span>
                </div>
            </div>
        </div>
        
        <script>
        // Initialize chat widget when DOM is ready
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof WPChatWidget !== 'undefined') {
                new WPChatWidget('<?php echo esc_js($widget_id); ?>');
            }
        });
        </script>
        <?php
        
        return ob_get_clean();
    }
    
    /**
     * Render list of chat sessions shortcode
     * Usage: [chat_sessions limit="10" status="active" show_excerpt="true"]
     */
    public function render_chat_sessions_list($atts) {
        $atts = shortcode_atts(array(
            'limit' => '10',
            'status' => 'any',
            'order' => 'DESC',
            'orderby' => 'date',
            'show_excerpt' => 'false',
            'show_meta' => 'true',
            'show_author' => 'true'
        ), $atts, 'chat_sessions');
        
        // Query arguments
        $args = array(
            'post_type' => 'chat_session',
            'posts_per_page' => intval($atts['limit']),
            'post_status' => 'publish',
            'order' => strtoupper($atts['order']),
            'orderby' => $atts['orderby']
        );
        
        // Add meta query for status filter
        if ($atts['status'] !== 'any') {
            $args['meta_query'] = array(
                array(
                    'key' => '_chat_session_status',
                    'value' => $atts['status'],
                    'compare' => '='
                )
            );
        }
        
        $query = new WP_Query($args);
        
        if (!$query->have_posts()) {
            return '<p class="wp-chat-no-sessions">No chat sessions found.</p>';
        }
        
        ob_start();
        ?>
        <div class="wp-chat-sessions-list">
            <?php while ($query->have_posts()) : $query->the_post(); ?>
                <div class="wp-chat-session-item" data-session-id="<?php echo get_the_ID(); ?>">
                    <h3 class="wp-chat-session-title">
                        <a href="<?php echo get_permalink(); ?>"><?php echo get_the_title(); ?></a>
                    </h3>
                    
                    <?php if ($atts['show_meta'] === 'true') : ?>
                        <div class="wp-chat-session-meta">
                            <span class="wp-chat-session-date">
                                <?php echo get_the_date(); ?>
                            </span>
                            
                            <?php if ($atts['show_author'] === 'true') : ?>
                                <span class="wp-chat-session-author">
                                    by <?php echo get_the_author(); ?>
                                </span>
                            <?php endif; ?>
                            
                            <?php 
                            $status = get_post_meta(get_the_ID(), '_chat_session_status', true);
                            if ($status) :
                            ?>
                                <span class="wp-chat-session-status wp-chat-status-<?php echo esc_attr($status); ?>">
                                    <?php echo esc_html(ucfirst($status)); ?>
                                </span>
                            <?php endif; ?>
                            
                            <?php 
                            $participant_count = get_post_meta(get_the_ID(), '_chat_participant_count', true);
                            if ($participant_count) :
                            ?>
                                <span class="wp-chat-session-participants">
                                    <?php echo esc_html($participant_count); ?> participants
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($atts['show_excerpt'] === 'true' && has_excerpt()) : ?>
                        <div class="wp-chat-session-excerpt">
                            <?php echo get_the_excerpt(); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="wp-chat-session-actions">
                        <a href="<?php echo get_permalink(); ?>" class="wp-chat-view-session">
                            View Session
                        </a>
                        <button class="wp-chat-join-session" data-session-id="<?php echo get_the_ID(); ?>">
                            Join Chat
                        </button>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
        
        <?php if ($query->max_num_pages > 1) : ?>
            <div class="wp-chat-pagination">
                <?php
                echo paginate_links(array(
                    'total' => $query->max_num_pages,
                    'prev_text' => '← Previous',
                    'next_text' => 'Next →'
                ));
                ?>
            </div>
        <?php endif; ?>
        <?php
        
        wp_reset_postdata();
        return ob_get_clean();
    }
    
    /**
     * Get chat messages for a session (helper method)
     */
    private function get_chat_messages($session_id, $limit = 50) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'chat_messages';
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_name} 
             WHERE session_id = %d 
             ORDER BY created_at DESC 
             LIMIT %d",
            $session_id,
            $limit
        ));
        
        return array_reverse($results);
    }
}
