<?php
/**
 * Admin Interface Handler
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class WPChatAdmin {
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('manage_chat_session_posts_columns', array($this, 'add_custom_columns'));
        add_action('manage_chat_session_posts_custom_column', array($this, 'render_custom_columns'), 10, 2);
        add_filter('manage_edit-chat_session_sortable_columns', array($this, 'make_columns_sortable'));
        add_action('pre_get_posts', array($this, 'handle_column_sorting'));
        add_action('admin_notices', array($this, 'show_admin_notices'));
    }
    
    /**
     * Add admin menu pages
     */
    public function add_admin_menu() {
        // Main chat menu
        add_menu_page(
            'Chat Management',
            'Chat Management',
            'manage_options',
            'wp-chat-management',
            array($this, 'render_dashboard_page'),
            'dashicons-format-chat',
            25
        );
        
        // Dashboard submenu
        add_submenu_page(
            'wp-chat-management',
            'Chat Dashboard',
            'Dashboard',
            'manage_options',
            'wp-chat-management',
            array($this, 'render_dashboard_page')
        );
        
        // Settings submenu
        add_submenu_page(
            'wp-chat-management',
            'Chat Settings',
            'Settings',
            'manage_options',
            'wp-chat-settings',
            array($this, 'render_settings_page')
        );
        
        // Live chat submenu
        add_submenu_page(
            'wp-chat-management',
            'Live Chat Monitor',
            'Live Monitor',
            'edit_posts',
            'wp-chat-monitor',
            array($this, 'render_monitor_page')
        );
    }
    
    /**
     * Register plugin settings
     */
    public function register_settings() {
        register_setting('wp_chat_settings_group', 'wp_chat_settings', array($this, 'sanitize_settings'));
        
        add_settings_section(
            'wp_chat_general_section',
            'General Settings',
            array($this, 'render_general_section'),
            'wp-chat-settings'
        );
        
        add_settings_field(
            'enable_auto_responses',
            'Enable Auto Responses',
            array($this, 'render_checkbox_field'),
            'wp-chat-settings',
            'wp_chat_general_section',
            array('field_name' => 'enable_auto_responses')
        );
        
        add_settings_field(
            'max_messages_per_session',
            'Max Messages Per Session',
            array($this, 'render_number_field'),
            'wp-chat-settings',
            'wp_chat_general_section',
            array('field_name' => 'max_messages_per_session', 'default' => 100)
        );
        
        add_settings_field(
            'default_session_type',
            'Default Session Type',
            array($this, 'render_select_field'),
            'wp-chat-settings',
            'wp_chat_general_section',
            array(
                'field_name' => 'default_session_type',
                'options' => array(
                    'support' => 'Support',
                    'sales' => 'Sales',
                    'general' => 'General',
                    'feedback' => 'Feedback'
                ),
                'default' => 'general'
            )
        );
        
        add_settings_field(
            'chat_widget_theme',
            'Chat Widget Theme',
            array($this, 'render_select_field'),
            'wp-chat-settings',
            'wp_chat_general_section',
            array(
                'field_name' => 'chat_widget_theme',
                'options' => array(
                    'light' => 'Light',
                    'dark' => 'Dark',
                    'blue' => 'Blue',
                    'green' => 'Green'
                ),
                'default' => 'light'
            )
        );
    }
    
    /**
     * Add custom columns to chat session list
     */
    public function add_custom_columns($columns) {
        $new_columns = array();
        
        foreach ($columns as $key => $value) {
            $new_columns[$key] = $value;
            
            if ($key === 'title') {
                $new_columns['session_status'] = 'Status';
                $new_columns['session_type'] = 'Type';
                $new_columns['participant_count'] = 'Participants';
                $new_columns['message_count'] = 'Messages';
                $new_columns['last_activity'] = 'Last Activity';
            }
        }
        
        return $new_columns;
    }
    
    /**
     * Render custom column content
     */
    public function render_custom_columns($column, $post_id) {
        switch ($column) {
            case 'session_status':
                $status = get_post_meta($post_id, '_chat_session_status', true);
                $status_class = 'wp-chat-status-' . $status;
                echo '<span class="' . esc_attr($status_class) . '">' . esc_html(ucfirst($status ?: 'active')) . '</span>';
                break;
                
            case 'session_type':
                $type = get_post_meta($post_id, '_chat_session_type', true);
                echo esc_html(ucfirst($type ?: 'general'));
                break;
                
            case 'participant_count':
                $count = get_post_meta($post_id, '_chat_participant_count', true);
                echo esc_html($count ?: '1');
                break;
                
            case 'message_count':
                global $wpdb;
                $table_name = $wpdb->prefix . 'chat_messages';
                $count = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_name} WHERE session_id = %d",
                    $post_id
                ));
                echo esc_html($count ?: '0');
                break;
                
            case 'last_activity':
                $last_activity = get_post_meta($post_id, '_chat_last_activity', true);
                if ($last_activity) {
                    echo esc_html(human_time_diff(strtotime($last_activity)) . ' ago');
                } else {
                    echo '—';
                }
                break;
        }
    }
    
    /**
     * Make custom columns sortable
     */
    public function make_columns_sortable($columns) {
        $columns['session_status'] = 'session_status';
        $columns['session_type'] = 'session_type';
        $columns['participant_count'] = 'participant_count';
        $columns['last_activity'] = 'last_activity';
        
        return $columns;
    }
    
    /**
     * Handle column sorting
     */
    public function handle_column_sorting($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        
        $orderby = $query->get('orderby');
        
        if ($orderby === 'session_status') {
            $query->set('meta_key', '_chat_session_status');
            $query->set('orderby', 'meta_value');
        } elseif ($orderby === 'session_type') {
            $query->set('meta_key', '_chat_session_type');
            $query->set('orderby', 'meta_value');
        } elseif ($orderby === 'participant_count') {
            $query->set('meta_key', '_chat_participant_count');
            $query->set('orderby', 'meta_value_num');
        } elseif ($orderby === 'last_activity') {
            $query->set('meta_key', '_chat_last_activity');
            $query->set('orderby', 'meta_value');
        }
    }
    
    /**
     * Render dashboard page
     */
    public function render_dashboard_page() {
        ?>
        <div class="wrap">
            <h1>Chat Dashboard</h1>
            
            <div class="wp-chat-dashboard">
                <!-- Statistics Cards -->
                <div class="wp-chat-stats-grid">
                    <?php $this->render_stats_cards(); ?>
                </div>
                
                <!-- Recent Sessions -->
                <div class="wp-chat-recent-sessions">
                    <h2>Recent Chat Sessions</h2>
                    <?php $this->render_recent_sessions(); ?>
                </div>
                
                <!-- Quick Actions -->
                <div class="wp-chat-quick-actions">
                    <h2>Quick Actions</h2>
                    <div class="wp-chat-actions-grid">
                        <a href="<?php echo admin_url('post-new.php?post_type=chat_session'); ?>" 
                           class="button button-primary">
                            Create New Session
                        </a>
                        <a href="<?php echo admin_url('edit.php?post_type=chat_session'); ?>" 
                           class="button">
                            View All Sessions
                        </a>
                        <a href="<?php echo admin_url('admin.php?page=wp-chat-monitor'); ?>" 
                           class="button">
                            Live Monitor
                        </a>
                        <a href="<?php echo admin_url('admin.php?page=wp-chat-settings'); ?>" 
                           class="button">
                            Settings
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <style>
        .wp-chat-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .wp-chat-stat-card {
            background: #fff;
            border: 1px solid #ccd0d4;
            border-radius: 4px;
            padding: 20px;
            text-align: center;
        }
        
        .wp-chat-stat-number {
            font-size: 2em;
            font-weight: bold;
            color: #0073aa;
        }
        
        .wp-chat-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
        }
        
        .wp-chat-status-active { color: #00a32a; font-weight: bold; }
        .wp-chat-status-paused { color: #ff8c00; font-weight: bold; }
        .wp-chat-status-completed { color: #666; font-weight: bold; }
        .wp-chat-status-archived { color: #999; font-weight: bold; }
        </style>
        <?php
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1>Chat Settings</h1>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('wp_chat_settings_group');
                do_settings_sections('wp-chat-settings');
                submit_button();
                ?>
            </form>
            
            <div class="wp-chat-shortcode-help">
                <h2>Shortcode Usage</h2>
                <p>Use these shortcodes to display chat functionality on your site:</p>
                
                <h3>[chat_widget]</h3>
                <p>Display a chat widget. Optional parameters:</p>
                <ul>
                    <li><code>session_id</code> - Specific session ID (creates new if not provided)</li>
                    <li><code>height</code> - Widget height (default: 400px)</li>
                    <li><code>theme</code> - Theme: light, dark, blue, green (default: light)</li>
                    <li><code>placeholder</code> - Input placeholder text</li>
                </ul>
                <p><strong>Example:</strong> <code>[chat_widget height="500px" theme="dark"]</code></p>
                
                <h3>[chat_sessions]</h3>
                <p>Display a list of chat sessions. Optional parameters:</p>
                <ul>
                    <li><code>limit</code> - Number of sessions to show (default: 10)</li>
                    <li><code>status</code> - Filter by status: active, paused, completed, archived</li>
                    <li><code>show_excerpt</code> - Show session excerpts (true/false)</li>
                </ul>
                <p><strong>Example:</strong> <code>[chat_sessions limit="5" status="active"]</code></p>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render monitor page
     */
    public function render_monitor_page() {
        ?>
        <div class="wrap">
            <h1>Live Chat Monitor</h1>
            
            <div id="wp-chat-monitor" class="wp-chat-monitor-container">
                <div class="wp-chat-monitor-controls">
                    <button id="refresh-sessions" class="button">Refresh Sessions</button>
                    <button id="auto-refresh-toggle" class="button">Auto Refresh: OFF</button>
                </div>
                
                <div id="active-sessions-list" class="wp-chat-active-sessions">
                    <h2>Active Sessions</h2>
                    <div class="wp-chat-loading">Loading active sessions...</div>
                </div>
            </div>
            
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const monitor = new WPChatMonitor();
                monitor.init();
            });
            
            class WPChatMonitor {
                constructor() {
                    this.autoRefresh = false;
                    this.refreshInterval = null;
                }
                
                init() {
                    this.bindEvents();
                    this.loadActiveSessions();
                }
                
                bindEvents() {
                    document.getElementById('refresh-sessions').addEventListener('click', () => {
                        this.loadActiveSessions();
                    });
                    
                    document.getElementById('auto-refresh-toggle').addEventListener('click', (e) => {
                        this.toggleAutoRefresh(e.target);
                    });
                }
                
                toggleAutoRefresh(button) {
                    this.autoRefresh = !this.autoRefresh;
                    
                    if (this.autoRefresh) {
                        button.textContent = 'Auto Refresh: ON';
                        this.refreshInterval = setInterval(() => {
                            this.loadActiveSessions();
                        }, 10000); // Refresh every 10 seconds
                    } else {
                        button.textContent = 'Auto Refresh: OFF';
                        if (this.refreshInterval) {
                            clearInterval(this.refreshInterval);
                        }
                    }
                }
                
                async loadActiveSessions() {
                    try {
                        const response = await fetch('<?php echo rest_url('wp-chat/v1/sessions'); ?>?status=active', {
                            headers: {
                                'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>'
                            }
                        });
                        
                        const sessions = await response.json();
                        this.renderActiveSessions(sessions);
                    } catch (error) {
                        console.error('Failed to load active sessions:', error);
                    }
                }
                
                renderActiveSessions(sessions) {
                    const container = document.getElementById('active-sessions-list');
                    
                    if (sessions.length === 0) {
                        container.innerHTML = '<h2>Active Sessions</h2><p>No active sessions found.</p>';
                        return;
                    }
                    
                    let html = '<h2>Active Sessions (' + sessions.length + ')</h2>';
                    
                    sessions.forEach(session => {
                        html += `
                            <div class="wp-chat-session-monitor-item">
                                <h3>${session.title}</h3>
                                <div class="session-meta">
                                    <span>Type: ${session.type}</span>
                                    <span>Participants: ${session.participant_count}</span>
                                    <span>Last Activity: ${session.last_activity}</span>
                                </div>
                                <div class="session-actions">
                                    <a href="post.php?post=${session.id}&action=edit" class="button button-small">Edit</a>
                                    <button class="button button-small" onclick="this.loadSessionMessages(${session.id})">View Messages</button>
                                </div>
                            </div>
                        `;
                    });
                    
                    container.innerHTML = html;
                }
            }
            </script>
            
            <style>
            .wp-chat-monitor-container {
                max-width: 1200px;
            }
            
            .wp-chat-monitor-controls {
                margin-bottom: 20px;
            }
            
            .wp-chat-monitor-controls .button {
                margin-right: 10px;
            }
            
            .wp-chat-session-monitor-item {
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 4px;
                padding: 15px;
                margin-bottom: 15px;
            }
            
            .wp-chat-session-monitor-item h3 {
                margin: 0 0 10px 0;
            }
            
            .session-meta {
                color: #666;
                margin-bottom: 10px;
            }
            
            .session-meta span {
                margin-right: 15px;
            }
            
            .session-actions {
                display: flex;
                gap: 10px;
            }
            </style>
        </div>
        <?php
    }
    
    /**
     * Render statistics cards
     */
    private function render_stats_cards() {
        // Get statistics
        global $wpdb;
        $table_name = $wpdb->prefix . 'chat_messages';
        
        $total_sessions = wp_count_posts('chat_session')->publish;
        
        $active_sessions = count(get_posts(array(
            'post_type' => 'chat_session',
            'meta_query' => array(
                array(
                    'key' => '_chat_session_status',
                    'value' => 'active',
                    'compare' => '=',
                ),
            ),
            'fields' => 'ids',
        )));
        
        $total_messages = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
        
        $messages_today = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} WHERE DATE(created_at) = %s",
            current_time('Y-m-d')
        ));
        
        $stats = array(
            array('label' => 'Total Sessions', 'value' => $total_sessions),
            array('label' => 'Active Sessions', 'value' => $active_sessions),
            array('label' => 'Total Messages', 'value' => $total_messages),
            array('label' => 'Messages Today', 'value' => $messages_today),
        );
        
        foreach ($stats as $stat) :
        ?>
            <div class="wp-chat-stat-card">
                <div class="wp-chat-stat-number"><?php echo esc_html($stat['value']); ?></div>
                <div class="wp-chat-stat-label"><?php echo esc_html($stat['label']); ?></div>
            </div>
        <?php
        endforeach;
    }
    
    /**
     * Render recent sessions
     */
    private function render_recent_sessions() {
        $sessions = get_posts(array(
            'post_type' => 'chat_session',
            'posts_per_page' => 5,
            'post_status' => 'publish',
            'orderby' => 'date',
            'order' => 'DESC',
        ));
        
        if (empty($sessions)) {
            echo '<p>No recent sessions found.</p>';
            return;
        }
        
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead>';
        echo '<tr>';
        echo '<th>Session Title</th>';
        echo '<th>Status</th>';
        echo '<th>Type</th>';
        echo '<th>Created</th>';
        echo '<th>Actions</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';
        
        foreach ($sessions as $session) {
            $status = get_post_meta($session->ID, '_chat_session_status', true) ?: 'active';
            $type = get_post_meta($session->ID, '_chat_session_type', true) ?: 'general';
            
            echo '<tr>';
            echo '<td><strong>' . esc_html($session->post_title) . '</strong></td>';
            echo '<td><span class="wp-chat-status-' . esc_attr($status) . '">' . esc_html(ucfirst($status)) . '</span></td>';
            echo '<td>' . esc_html(ucfirst($type)) . '</td>';
            echo '<td>' . esc_html(get_the_date('', $session)) . '</td>';
            echo '<td>';
            echo '<a href="' . get_edit_post_link($session->ID) . '" class="button button-small">Edit</a> ';
            echo '<a href="' . get_permalink($session->ID) . '" class="button button-small">View</a>';
            echo '</td>';
            echo '</tr>';
        }
        
        echo '</tbody>';
        echo '</table>';
    }
    
    /**
     * Show admin notices
     */
    public function show_admin_notices() {
        // Check if plugin is properly configured
        $settings = get_option('wp_chat_settings', array());
        
        if (empty($settings) && isset($_GET['page']) && $_GET['page'] === 'wp-chat-management') {
            ?>
            <div class="notice notice-info is-dismissible">
                <p>
                    <strong>WP Chat Plugin:</strong> 
                    Welcome! Consider reviewing the 
                    <a href="<?php echo admin_url('admin.php?page=wp-chat-settings'); ?>">plugin settings</a> 
                    to customize your chat experience.
                </p>
            </div>
            <?php
        }
    }
    
    /**
     * Sanitize settings
     */
    public function sanitize_settings($input) {
        $sanitized = array();
        
        if (isset($input['enable_auto_responses'])) {
            $sanitized['enable_auto_responses'] = (bool) $input['enable_auto_responses'];
        }
        
        if (isset($input['max_messages_per_session'])) {
            $sanitized['max_messages_per_session'] = max(1, intval($input['max_messages_per_session']));
        }
        
        if (isset($input['default_session_type'])) {
            $allowed_types = array('support', 'sales', 'general', 'feedback');
            if (in_array($input['default_session_type'], $allowed_types)) {
                $sanitized['default_session_type'] = $input['default_session_type'];
            }
        }
        
        if (isset($input['chat_widget_theme'])) {
            $allowed_themes = array('light', 'dark', 'blue', 'green');
            if (in_array($input['chat_widget_theme'], $allowed_themes)) {
                $sanitized['chat_widget_theme'] = $input['chat_widget_theme'];
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Render form fields
     */
    public function render_general_section() {
        echo '<p>Configure general chat plugin settings.</p>';
    }
    
    public function render_checkbox_field($args) {
        $settings = get_option('wp_chat_settings', array());
        $field_name = $args['field_name'];
        $value = isset($settings[$field_name]) ? $settings[$field_name] : false;
        
        echo '<input type="checkbox" id="' . esc_attr($field_name) . '" name="wp_chat_settings[' . esc_attr($field_name) . ']" value="1" ' . checked(1, $value, false) . ' />';
    }
    
    public function render_number_field($args) {
        $settings = get_option('wp_chat_settings', array());
        $field_name = $args['field_name'];
        $value = isset($settings[$field_name]) ? $settings[$field_name] : $args['default'];
        
        echo '<input type="number" id="' . esc_attr($field_name) . '" name="wp_chat_settings[' . esc_attr($field_name) . ']" value="' . esc_attr($value) . '" min="1" max="1000" />';
    }
    
    public function render_select_field($args) {
        $settings = get_option('wp_chat_settings', array());
        $field_name = $args['field_name'];
        $value = isset($settings[$field_name]) ? $settings[$field_name] : $args['default'];
        
        echo '<select id="' . esc_attr($field_name) . '" name="wp_chat_settings[' . esc_attr($field_name) . ']">';
        
        foreach ($args['options'] as $option_value => $option_label) {
            echo '<option value="' . esc_attr($option_value) . '" ' . selected($value, $option_value, false) . '>' . esc_html($option_label) . '</option>';
        }
        
        echo '</select>';
    }
}
