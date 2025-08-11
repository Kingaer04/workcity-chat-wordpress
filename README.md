# WordPress Chat Plugin

A complete WordPress plugin that creates a custom chat system with REST API integration.

## What This Plugin Does

- **Custom Post Type**: Creates a "Chat Session" post type to store chat conversations
- **Shortcode**: Provides `[chat_widget]` shortcode to display chat interface anywhere
- **REST API**: Exposes endpoints for JavaScript frontend integration
- **Admin Interface**: WordPress admin integration for managing chat sessions

## File Structure

```
wp-chat-plugin/
├── wp-chat-plugin.php          # Main plugin file
├── includes/
│   ├── class-custom-post-type.php   # Custom post type handler
│   ├── class-shortcode.php          # Shortcode functionality
│   ├── class-rest-api.php           # REST API endpoints
│   └── class-admin.php              # Admin interface
├── assets/
│   ├── css/
│   │   └── chat-widget.css          # Frontend styles
│   └── js/
│       └── chat-widget.js           # Frontend JavaScript
└── README.md                        # This file
```

## WordPress Concepts for JavaScript Developers

### 1. **Plugins vs Themes**
- **Plugin**: Adds functionality (like our chat system)
- **Theme**: Controls appearance/layout
- Think of plugins like npm packages - they add features

### 2. **Custom Post Types**
- WordPress stores content as "posts" (like blog posts)
- Custom Post Types let you create new content types (like "Chat Sessions")
- Similar to creating a new database table/model in other frameworks

### 3. **Shortcodes**
- WordPress way to embed functionality in content
- `[chat_widget]` becomes a chat interface when rendered
- Like React components but for WordPress content

### 4. **WordPress REST API**
- Built-in API system in WordPress
- We extend it with custom endpoints
- Your JavaScript can make HTTP requests to these endpoints

### 5. **Hooks (Actions & Filters)**
- WordPress event system
- `add_action()` = addEventListener()
- `add_filter()` = middleware/transformers

## Installation

1. Create folder `wp-chat-plugin` in `/wp-content/plugins/`
2. Upload all plugin files to this folder
3. Go to WordPress Admin → Plugins
4. Find "WP Chat Plugin" and click "Activate"

## Usage

### For Content Creators
Add `[chat_widget]` shortcode to any page/post to display chat interface.

### For Developers
Make API calls to:
- `GET /wp-json/wp-chat/v1/sessions` - Get chat sessions
- `POST /wp-json/wp-chat/v1/sessions` - Create new session
- `POST /wp-json/wp-chat/v1/sessions/{id}/messages` - Add message

## API Endpoints

### Get Chat Sessions
```javascript
fetch('/wp-json/wp-chat/v1/sessions')
  .then(response => response.json())
  .then(sessions => console.log(sessions));
```

### Create New Chat Session
```javascript
fetch('/wp-json/wp-chat/v1/sessions', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({
    title: 'New Chat Session',
    user_id: 1
  })
});
```

### Add Message to Session
```javascript
fetch(`/wp-json/wp-chat/v1/sessions/${sessionId}/messages`, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({
    message: 'Hello world!',
    user_id: 1
  })
});
```

## Development Notes

- All classes are autoloaded when plugin activates
- Frontend JavaScript uses vanilla JS (no jQuery dependency)
- CSS uses modern flexbox for responsive design
- REST API includes proper WordPress nonces for security
- Custom post type integrates with WordPress admin

## Extending the Plugin

- Add new REST endpoints in `class-rest-api.php`
- Modify chat interface in `assets/js/chat-widget.js`
- Add admin features in `class-admin.php`
- Customize styling in `assets/css/chat-widget.css`

This plugin follows WordPress coding standards and best practices for security and performance.