/**
 * WP Chat Widget JavaScript
 */

class WPChatWidget {
    constructor(widgetId) {
        this.widgetId = widgetId;
        this.widget = document.getElementById(widgetId);
        this.sessionId = this.widget.dataset.sessionId;
        this.maxMessages = parseInt(this.widget.dataset.maxMessages) || 50;
        this.autoScroll = this.widget.dataset.autoScroll === 'true';
        this.showTimestamps = this.widget.dataset.showTimestamps === 'true';
        
        this.messagesContainer = this.widget.querySelector('.wp-chat-messages');
        this.inputForm = this.widget.querySelector('.wp-chat-input-form');
        this.messageInput = this.widget.querySelector('.wp-chat-input');
        this.sendButton = this.widget.querySelector('.wp-chat-send-btn');
        this.typingIndicator = this.widget.querySelector('.wp-chat-typing-indicator');
        
        this.messages = [];
        this.isLoading = false;
        this.typingTimeout = null;
        
        this.init();
    }
    
    init() {
        this.bindEvents();
        this.loadMessages();
        this.startPolling();
    }
    
    bindEvents() {
        // Form submission
        this.inputForm.addEventListener('submit', (e) => {
            e.preventDefault();
            this.sendMessage();
        });
        
        // Input events
        this.messageInput.addEventListener('input', () => {
            this.handleTyping();
        });
        
        this.messageInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.sendMessage();
            }
        });
        
        // Session list join buttons
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('wp-chat-join-session')) {
                e.preventDefault();
                const sessionId = e.target.dataset.sessionId;
                this.joinSession(sessionId);
            }
        });
    }
    
    async sendAutoResponse() {
        const autoResponses = [
            "Thanks for your message! How can I help you today?",
            "I'm here to assist you. What would you like to know?",
            "Hello! I'll get back to you shortly.",
            "Thank you for reaching out. Let me help you with that.",
            "Hi there! What can I do for you?"
        ];
        
        const randomResponse = autoResponses[Math.floor(Math.random() * autoResponses.length)];
        
        try {
            const response = await fetch(`${wpChatAjax.rest_url}sessions/${this.sessionId}/messages`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': wpChatAjax.rest_nonce
                },
                body: JSON.stringify({
                    message: randomResponse,
                    message_type: 'admin'
                })
            });
            
            if (response.ok) {
                const newMessage = await response.json();
                this.messages.push(newMessage);
                this.renderMessages();
            }
        } catch (error) {
            console.error('Error sending auto response:', error);
        }
    }
    
    shouldSendAutoResponse() {
        // Only send auto response if it's the first user message or randomly (30% chance)
        const userMessages = this.messages.filter(msg => msg.message_type === 'user');
        return userMessages.length === 1 || Math.random() < 0.3;
    }
    
    renderMessages() {
        if (!this.messagesContainer) return;
        
        let html = '';
        
        this.messages.forEach(message => {
            html += this.createMessageHTML(message);
        });
        
        if (html === '') {
            html = '<div class="wp-chat-no-messages">No messages yet. Start the conversation!</div>';
        }
        
        this.messagesContainer.innerHTML = html;
        
        if (this.autoScroll) {
            this.scrollToBottom();
        }
    }
    
    createMessageHTML(message) {
        const messageClass = `wp-chat-message ${message.message_type}`;
        const timeString = this.formatTime(message.created_at);
        
        return `
            <div class="${messageClass}" data-message-id="${message.id}">
                <div class="wp-chat-message-bubble">
                    ${this.escapeHtml(message.message)}
                </div>
                ${this.showTimestamps ? `
                    <div class="wp-chat-message-meta">
                        <span class="wp-chat-message-author">${this.escapeHtml(message.user_name)}</span>
                        <span class="wp-chat-message-time">${timeString}</span>
                    </div>
                ` : ''}
            </div>
        `;
    }
    
    formatTime(dateString) {
        const date = new Date(dateString);
        const now = new Date();
        const diffMs = now - date;
        const diffMins = Math.floor(diffMs / 60000);
        const diffHours = Math.floor(diffMs / 3600000);
        
        if (diffMins < 1) {
            return 'Just now';
        } else if (diffMins < 60) {
            return `${diffMins}m ago`;
        } else if (diffHours < 24) {
            return `${diffHours}h ago`;
        } else {
            return date.toLocaleDateString();
        }
    }
    
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    scrollToBottom() {
        if (this.messagesContainer) {
            this.messagesContainer.scrollTop = this.messagesContainer.scrollHeight;
        }
    }
    
    showLoading() {
        const loadingEl = this.messagesContainer.querySelector('.wp-chat-loading');
        if (loadingEl) {
            loadingEl.style.display = 'flex';
        }
    }
    
    hideLoading() {
        const loadingEl = this.messagesContainer.querySelector('.wp-chat-loading');
        if (loadingEl) {
            loadingEl.style.display = 'none';
        }
    }
    
    showError(message) {
        const errorHTML = `
            <div class="wp-chat-error" style="
                padding: 15px;
                background: #f8d7da;
                color: #721c24;
                border-radius: 4px;
                margin: 10px 0;
                text-align: center;
            ">
                ${this.escapeHtml(message)}
            </div>
        `;
        
        this.messagesContainer.innerHTML = errorHTML;
    }
    
    handleTyping() {
        // Clear existing timeout
        if (this.typingTimeout) {
            clearTimeout(this.typingTimeout);
        }
        
        // Show typing indicator
        if (this.typingIndicator) {
            this.typingIndicator.style.display = 'block';
        }
        
        // Hide typing indicator after 2 seconds of no typing
        this.typingTimeout = setTimeout(() => {
            if (this.typingIndicator) {
                this.typingIndicator.style.display = 'none';
            }
        }, 2000);
    }
    
    startPolling() {
        // Poll for new messages every 5 seconds
        setInterval(() => {
            this.checkForNewMessages();
        }, 5000);
    }
    
    async checkForNewMessages() {
        if (this.isLoading) return;
        
        try {
            const response = await fetch(`${wpChatAjax.rest_url}sessions/${this.sessionId}/messages`, {
                headers: {
                    'X-WP-Nonce': wpChatAjax.rest_nonce
                }
            });
            
            if (response.ok) {
                const messages = await response.json();
                
                // Check if there are new messages
                if (messages.length > this.messages.length) {
                    this.messages = messages;
                    this.renderMessages();
                    
                    // Show notification for new messages
                    this.showNewMessageNotification();
                }
            }
        } catch (error) {
            console.error('Error checking for new messages:', error);
        }
    }
    
    showNewMessageNotification() {
        // Only show if the user is not currently viewing the chat
        if (!this.isUserActive()) {
            this.showDesktopNotification();
        }
    }
    
    isUserActive() {
        // Check if the chat widget is in viewport and user is active
        const rect = this.widget.getBoundingClientRect();
        const isVisible = rect.top >= 0 && rect.bottom <= window.innerHeight;
        return isVisible && !document.hidden;
    }
    
    showDesktopNotification() {
        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification('New chat message', {
                body: 'You have received a new message in the chat.',
                icon: wpChatAjax.plugin_url + 'assets/images/chat-icon.png'
            });
        }
    }
    
    joinSession(sessionId) {
        // Update current session
        this.sessionId = sessionId;
        this.widget.dataset.sessionId = sessionId;
        
        // Clear current messages
        this.messages = [];
        
        // Load new session messages
        this.loadMessages();
        
        // Update session title
        this.updateSessionTitle(sessionId);
    }
    
    async updateSessionTitle(sessionId) {
        try {
            const response = await fetch(`${wpChatAjax.rest_url}sessions/${sessionId}`, {
                headers: {
                    'X-WP-Nonce': wpChatAjax.rest_nonce
                }
            });
            
            if (response.ok) {
                const session = await response.json();
                const titleEl = this.widget.querySelector('.wp-chat-title');
                if (titleEl) {
                    titleEl.textContent = session.title;
                }
            }
        } catch (error) {
            console.error('Error updating session title:', error);
        }
    }
    
    // Public methods for external control
    clearMessages() {
        this.messages = [];
        this.renderMessages();
    }
    
    addMessage(message, type = 'user') {
        const messageData = {
            id: Date.now(), // Temporary ID
            session_id: this.sessionId,
            user_id: 0,
            user_name: 'Anonymous',
            message: message,
            message_type: type,
            created_at: new Date().toISOString()
        };
        
        this.messages.push(messageData);
        this.renderMessages();
    }
    
    setSession(sessionId) {
        this.joinSession(sessionId);
    }
    
    destroy() {
        // Clean up event listeners and intervals
        if (this.typingTimeout) {
            clearTimeout(this.typingTimeout);
        }
        
        // Remove event listeners
        this.inputForm.removeEventListener('submit', this.sendMessage);
        this.messageInput.removeEventListener('input', this.handleTyping);
    }
}

// Auto-initialize widgets when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    // Request notification permission
    if ('Notification' in window && Notification.permission === 'default') {
        Notification.requestPermission();
    }
    
    // Initialize all chat widgets on the page
    const widgets = document.querySelectorAll('.wp-chat-widget');
    widgets.forEach(widget => {
        if (!widget.dataset.initialized) {
            new WPChatWidget(widget.id);
            widget.dataset.initialized = 'true';
        }
    });
});

// Global utility functions
window.WPChatWidget = WPChatWidget;

// Export for module systems
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WPChatWidget;
} loadMessages() {
        if (this.isLoading) return;
        
        this.isLoading = true;
        this.showLoading();
        
        try {
            const response = await fetch(`${wpChatAjax.rest_url}sessions/${this.sessionId}/messages`, {
                headers: {
                    'X-WP-Nonce': wpChatAjax.rest_nonce
                }
            });
            
            if (!response.ok) {
                throw new Error('Failed to load messages');
            }
            
            const messages = await response.json();
            this.messages = messages;
            this.renderMessages();
            
        } catch (error) {
            console.error('Error loading messages:', error);
            this.showError('Failed to load messages. Please try again.');
        } finally {
            this.isLoading = false;
            this.hideLoading();
        }
    }
    
    async sendMessage() {
        const message = this.messageInput.value.trim();
        
        if (!message || this.isLoading) {
            return;
        }
        
        // Disable input while sending
        this.messageInput.disabled = true;
        this.sendButton.disabled = true;
        
        try {
            const response = await fetch(`${wpChatAjax.rest_url}sessions/${this.sessionId}/messages`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': wpChatAjax.rest_nonce
                },
                body: JSON.stringify({
                    message: message,
                    message_type: 'user'
                })
            });
            
            if (!response.ok) {
                throw new Error('Failed to send message');
            }
            
            const newMessage = await response.json();
            
            // Add message to local array
            this.messages.push(newMessage);
            this.renderMessages();
            
            // Clear input
            this.messageInput.value = '';
            
            // Auto-response simulation (you can replace with actual bot integration)
            if (this.shouldSendAutoResponse()) {
                setTimeout(() => {
                    this.sendAutoResponse();
                }, 1000 + Math.random() * 2000); // Random delay 1-3 seconds
            }
            
        } catch (error) {
            console.error('Error sending message:', error);
            this.showError('Failed to send message. Please try again.');
        } finally {
            // Re-enable input
            this.messageInput.disabled = false;
            this.sendButton.disabled = false;
            this.messageInput.focus();
        }
    }
    
    async