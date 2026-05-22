<?php
// components/messaging_system.php - Complete messaging system in one file

/**
 * Initialize messaging system for current user
 */
function initializeMessagingSystem($pdo, $current_user_id, $current_user_name) {
    // Fetch employees for messaging (excluding current user)
    $employees_stmt = $pdo->prepare("
        SELECT employee_id, first_name, last_name, department, position 
        FROM em_employee 
        WHERE employee_id != ? AND status != 'archived'
        ORDER BY first_name, last_name
    ");
    $employees_stmt->execute([$current_user_id]);
    $employees = $employees_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch unread message count
    $unread_stmt = $pdo->prepare("
        SELECT COUNT(*) as unread_count 
        FROM ee_messages 
        WHERE receiver_id = ? AND is_read = 0
    ");
    $unread_stmt->execute([$current_user_id]);
    $unread_count = $unread_stmt->fetch(PDO::FETCH_ASSOC)['unread_count'] ?? 0;

    // Get unread counts per conversation for badge display
    $unread_counts_stmt = $pdo->prepare("
        SELECT 
            CASE 
                WHEN participant1_id = ? THEN participant2_id 
                ELSE participant1_id 
            END as other_user_id,
            unread_count
        FROM ee_message_conversations 
        WHERE (participant1_id = ? OR participant2_id = ?) AND unread_count > 0
    ");
    $unread_counts_stmt->execute([$current_user_id, $current_user_id, $current_user_id]);
    $unread_counts = $unread_counts_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Create a map for quick lookup
    $unread_map = [];
    foreach ($unread_counts as $item) {
        $unread_map[$item['other_user_id']] = $item['unread_count'];
    }

    return [
        'employees' => $employees,
        'unread_count' => $unread_count,
        'unread_map' => $unread_map,
        'current_user_id' => $current_user_id,
        'current_user_name' => $current_user_name
    ];
}

/**
 * Handle messaging AJAX requests
 */
function handleMessagingRequests($pdo, $current_user_id, $current_user_name) {
    // Handle sending new message
    if ($_POST['action'] ?? '' === 'send_message') {
        $receiver_id = $_POST['receiver_id'];
        $content = $_POST['content'];
        
        // Insert message
        $stmt = $pdo->prepare("
            INSERT INTO ee_messages (sender_id, receiver_id, content) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$current_user_id, $receiver_id, $content]);
        $message_id = $pdo->lastInsertId();
        
        // Update or create conversation
        $conv_stmt = $pdo->prepare("
            INSERT INTO ee_message_conversations (participant1_id, participant2_id, last_message_at, unread_count) 
            VALUES (LEAST(?, ?), GREATEST(?, ?), NOW(), 1)
            ON DUPLICATE KEY UPDATE 
            last_message_at = NOW(),
            unread_count = unread_count + 1
        ");
        $conv_stmt->execute([$current_user_id, $receiver_id, $current_user_id, $receiver_id]);
        
        // Create notification for the receiver if notification function exists
        if (function_exists('createEmployeeNotification')) {
            createEmployeeNotification($pdo, $receiver_id, 'message', 'New Message', 
                "You have a new message from {$current_user_name}", $message_id);
        }
        
        echo json_encode(['success' => true]);
        exit;
    }

    // Handle fetching conversation
    if ($_GET['action'] ?? '' === 'get_conversation') {
        $other_user_id = $_GET['other_user_id'];
        
        // Mark messages as read
        $pdo->prepare("
            UPDATE ee_messages 
            SET is_read = 1 
            WHERE receiver_id = ? AND sender_id = ? AND is_read = 0
        ")->execute([$current_user_id, $other_user_id]);
        
        // Update conversation unread count
        $pdo->prepare("
            UPDATE ee_message_conversations 
            SET unread_count = GREATEST(0, unread_count - 1) 
            WHERE participant1_id = LEAST(?, ?) AND participant2_id = GREATEST(?, ?)
        ")->execute([$current_user_id, $other_user_id, $current_user_id, $other_user_id]);
        
        // Fetch conversation
        $conv_stmt = $pdo->prepare("
            SELECT m.*, 
                   s.first_name as sender_first_name, 
                   s.last_name as sender_last_name,
                   r.first_name as receiver_first_name,
                   r.last_name as receiver_last_name
            FROM ee_messages m
            JOIN em_employee s ON m.sender_id = s.employee_id
            JOIN em_employee r ON m.receiver_id = r.employee_id
            WHERE (m.sender_id = ? AND m.receiver_id = ?) 
               OR (m.sender_id = ? AND m.receiver_id = ?)
            ORDER BY m.created_at ASC
        ");
        $conv_stmt->execute([$current_user_id, $other_user_id, $other_user_id, $current_user_id]);
        $conversation = $conv_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode($conversation);
        exit;
    }
}

/**
 * Render the complete messaging system
 */
function renderMessagingSystem($pdo, $current_user_id, $current_user_name) {
    // Get messaging data
    $messaging_data = initializeMessagingSystem($pdo, $current_user_id, $current_user_name);
    extract($messaging_data);
    ?>
    
    <style>
    /* Floating Message System */
    .floating-message {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1000;
    }

    .message-icon {
        width: 60px;
        height: 60px;
        background: var(--gradient);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        box-shadow: 0 4px 20px var(--shadow);
        transition: all 0.3s ease;
        border: 2px solid var(--accent);
    }

    .message-icon:hover {
        transform: scale(1.1);
        box-shadow: 0 6px 25px rgba(0, 217, 255, 0.4);
    }

    .message-icon i {
        font-size: 24px;
        color: var(--text-primary);
    }

    .message-badge {
        position: absolute;
        top: -5px;
        right: -5px;
        background: var(--danger);
        color: var(--text-primary);
        border-radius: 50%;
        width: 20px;
        height: 20px;
        font-size: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        border: 2px solid var(--bg-primary);
    }

    /* Employees List */
    .employees-list {
        position: absolute;
        top: 70px;
        right: 0;
        width: 300px;
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: 12px;
        box-shadow: 0 8px 32px var(--shadow);
        display: none;
        max-height: 400px;
        overflow-y: auto;
    }

    .employees-list.active {
        display: block;
        animation: slideDown 0.3s ease;
    }

    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .employees-header {
        padding: 15px;
        border-bottom: 1px solid var(--border);
        background: var(--bg-secondary);
        border-radius: 12px 12px 0 0;
    }

    .employees-header h3 {
        margin: 0;
        color: var(--text-primary);
        font-size: 1.1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .employee-search {
        width: 100%;
        padding: 8px 12px;
        background: var(--bg-tertiary);
        border: 1px solid var(--border);
        border-radius: 6px;
        color: var(--text-primary);
        margin-top: 10px;
        font-size: 0.9rem;
    }

    .employee-search::placeholder {
        color: var(--text-muted);
    }

    .employees-container {
        max-height: 300px;
        overflow-y: auto;
    }

    .employee-item {
        display: flex;
        align-items: center;
        padding: 12px 15px;
        cursor: pointer;
        transition: background 0.3s ease;
        border-bottom: 1px solid var(--border);
    }

    .employee-item:hover {
        background: var(--bg-tertiary);
    }

    .employee-item:last-child {
        border-bottom: none;
    }

    .employee-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: var(--gradient);
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
        flex-shrink: 0;
    }

    .employee-avatar i {
        color: var(--text-primary);
        font-size: 16px;
    }

    .employee-info {
        flex: 1;
        min-width: 0;
    }

    .employee-name {
        color: var(--text-primary);
        font-weight: 600;
        margin-bottom: 2px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .employee-department {
        color: var(--text-muted);
        font-size: 0.8rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .employee-unread {
        background: var(--accent);
        color: var(--bg-primary);
        border-radius: 50%;
        width: 20px;
        height: 20px;
        font-size: 0.7rem;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        flex-shrink: 0;
    }

    /* Message Modal */
    .message-modal {
        display: none;
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 90%;
        max-width: 500px;
        max-height: 80vh;
        background: var(--bg-card);
        border-radius: 12px;
        box-shadow: 0 10px 40px var(--shadow);
        z-index: 1001;
        border: 1px solid var(--border);
        animation: modalSlideIn 0.3s ease;
    }

    .message-modal.active {
        display: block;
    }

    @keyframes modalSlideIn {
        from {
            opacity: 0;
            transform: translate(-50%, -60%);
        }
        to {
            opacity: 1;
            transform: translate(-50%, -50%);
        }
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 20px;
        background: var(--bg-secondary);
        border-bottom: 1px solid var(--border);
        border-radius: 12px 12px 0 0;
    }

    .modal-header h3 {
        margin: 0;
        color: var(--text-primary);
        font-size: 1.2rem;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .close-modal {
        background: none;
        border: none;
        color: var(--text-muted);
        font-size: 24px;
        cursor: pointer;
        padding: 0;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        transition: background 0.3s;
    }

    .close-modal:hover {
        background: var(--bg-tertiary);
        color: var(--text-primary);
    }

    .modal-body {
        padding: 0;
        max-height: 50vh;
        overflow-y: auto;
        background: var(--bg-card);
    }

    .conversation-header {
        display: flex;
        align-items: center;
        padding: 15px 20px;
        border-bottom: 1px solid var(--border);
        background: var(--bg-tertiary);
    }

    .conversation-avatar {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        background: var(--gradient);
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
    }

    .conversation-avatar i {
        color: var(--text-primary);
        font-size: 18px;
    }

    .conversation-info h4 {
        margin: 0;
        color: var(--text-primary);
        font-size: 1rem;
    }

    .conversation-info p {
        margin: 2px 0 0 0;
        color: var(--text-muted);
        font-size: 0.85rem;
    }

    .messages-container {
        padding: 20px;
        min-height: 200px;
        max-height: 300px;
        overflow-y: auto;
    }

    .message {
        margin-bottom: 15px;
        display: flex;
        flex-direction: column;
    }

    .message.sent {
        align-items: flex-end;
    }

    .message.received {
        align-items: flex-start;
    }

    .message-bubble {
        max-width: 70%;
        padding: 12px 16px;
        border-radius: 18px;
        position: relative;
        word-wrap: break-word;
    }

    .message.sent .message-bubble {
        background: var(--accent);
        color: var(--bg-primary);
        border-bottom-right-radius: 4px;
    }

    .message.received .message-bubble {
        background: var(--bg-tertiary);
        color: var(--text-primary);
        border-bottom-left-radius: 4px;
    }

    .message-time {
        font-size: 0.75rem;
        color: var(--text-muted);
        margin-top: 4px;
        padding: 0 8px;
    }

    .message-input-container {
        padding: 15px 20px;
        border-top: 1px solid var(--border);
        background: var(--bg-secondary);
        border-radius: 0 0 12px 12px;
    }

    .message-input-wrapper {
        display: flex;
        gap: 10px;
        align-items: flex-end;
    }

    .message-input {
        flex: 1;
        min-height: 40px;
        max-height: 120px;
        padding: 10px 15px;
        background: var(--bg-tertiary);
        border: 1px solid var(--border);
        border-radius: 20px;
        color: var(--text-primary);
        font-size: 0.9rem;
        resize: none;
        outline: none;
    }

    .message-input::placeholder {
        color: var(--text-muted);
    }

    .send-button {
        width: 40px;
        height: 40px;
        background: var(--accent);
        border: none;
        border-radius: 50%;
        color: var(--bg-primary);
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s ease;
        flex-shrink: 0;
    }

    .send-button:hover {
        background: var(--accent-hover);
        transform: scale(1.05);
    }

    .send-button:disabled {
        background: var(--text-muted);
        cursor: not-allowed;
        transform: none;
    }

    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(15, 15, 35, 0.8);
        z-index: 1000;
        backdrop-filter: blur(2px);
    }

    .modal-overlay.active {
        display: block;
    }

    .no-messages {
        text-align: center;
        color: var(--text-muted);
        padding: 40px 20px;
        font-style: italic;
    }

    .no-employees {
        text-align: center;
        color: var(--text-muted);
        padding: 20px;
        font-style: italic;
    }

    /* Scrollbar Styling */
    .employees-container::-webkit-scrollbar,
    .messages-container::-webkit-scrollbar {
        width: 6px;
    }

    .employees-container::-webkit-scrollbar-track,
    .messages-container::-webkit-scrollbar-track {
        background: var(--bg-secondary);
    }

    .employees-container::-webkit-scrollbar-thumb,
    .messages-container::-webkit-scrollbar-thumb {
        background: var(--border);
        border-radius: 3px;
    }

    .employees-container::-webkit-scrollbar-thumb:hover,
    .messages-container::-webkit-scrollbar-thumb:hover {
        background: var(--accent);
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        .floating-message {
            top: 10px;
            right: 10px;
        }
        
        .message-icon {
            width: 50px;
            height: 50px;
        }
        
        .employees-list {
            width: 280px;
            right: -10px;
        }
        
        .message-modal {
            width: 95%;
            max-height: 90vh;
        }
    }
    </style>

    <!-- HTML Structure -->
    <div class="floating-message">
        <div class="message-icon" id="messageIcon">
            <i class="fas fa-comment-alt"></i>
            <?php if ($unread_count > 0): ?>
                <span class="message-badge"><?= $unread_count ?></span>
            <?php endif; ?>
        </div>
        
        <div class="employees-list" id="employeesList">
            <div class="employees-header">
                <h3><i class="fas fa-users"></i> Employees</h3>
                <input type="text" class="employee-search" id="employeeSearch" placeholder="Search employees...">
            </div>
            <div class="employees-container" id="employeesContainer">
                <?php if (empty($employees)): ?>
                    <div class="no-employees">No employees found</div>
                <?php else: ?>
                    <?php foreach ($employees as $employee): ?>
                        <?php 
                        $employee_unread = $unread_map[$employee['employee_id']] ?? 0;
                        ?>
                        <div class="employee-item" data-employee-id="<?= $employee['employee_id'] ?>">
                            <div class="employee-avatar">
                                <i class="fas fa-user"></i>
                            </div>
                            <div class="employee-info">
                                <div class="employee-name">
                                    <?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?>
                                </div>
                                <div class="employee-department">
                                    <?= htmlspecialchars($employee['department'] . ' • ' . $employee['position']) ?>
                                </div>
                            </div>
                            <?php if ($employee_unread > 0): ?>
                                <div class="employee-unread"><?= $employee_unread ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Message Modal -->
    <div class="message-modal" id="messageModal">
        <div class="modal-header">
            <h3><i class="fas fa-comments"></i> Conversation</h3>
            <button class="close-modal" id="closeModal">&times;</button>
        </div>
        <div class="modal-body">
            <div class="conversation-header" id="conversationHeader">
                <div class="conversation-avatar">
                    <i class="fas fa-user"></i>
                </div>
                <div class="conversation-info">
                    <h4 id="conversationName">Loading...</h4>
                    <p id="conversationDepartment">Loading...</p>
                </div>
            </div>
            <div class="messages-container" id="messagesContainer">
                <div class="no-messages">Loading conversation...</div>
            </div>
            <div class="message-input-container">
                <div class="message-input-wrapper">
                    <textarea class="message-input" id="messageInput" placeholder="Type your message..." rows="1"></textarea>
                    <button class="send-button" id="sendButton">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="modalOverlay"></div>

    <script>
    // Floating Message System
    document.addEventListener('DOMContentLoaded', function() {
        const messageIcon = document.getElementById('messageIcon');
        const employeesList = document.getElementById('employeesList');
        const employeesContainer = document.getElementById('employeesContainer');
        const employeeSearch = document.getElementById('employeeSearch');
        const messageModal = document.getElementById('messageModal');
        const closeModal = document.getElementById('closeModal');
        const modalOverlay = document.getElementById('modalOverlay');
        const messagesContainer = document.getElementById('messagesContainer');
        const messageInput = document.getElementById('messageInput');
        const sendButton = document.getElementById('sendButton');
        const conversationHeader = document.getElementById('conversationHeader');
        const conversationName = document.getElementById('conversationName');
        const conversationDepartment = document.getElementById('conversationDepartment');

        let currentEmployeeId = null;
        let currentEmployeeName = null;
        let currentEmployeeDept = null;

        // Toggle employees list
        messageIcon.addEventListener('click', function(e) {
            e.stopPropagation();
            employeesList.classList.toggle('active');
        });

        // Close employees list when clicking outside
        document.addEventListener('click', function() {
            employeesList.classList.remove('active');
        });

        // Employee search functionality
        employeeSearch.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const employeeItems = employeesContainer.querySelectorAll('.employee-item');
            
            employeeItems.forEach(item => {
                const name = item.querySelector('.employee-name').textContent.toLowerCase();
                const department = item.querySelector('.employee-department').textContent.toLowerCase();
                
                if (name.includes(searchTerm) || department.includes(searchTerm)) {
                    item.style.display = 'flex';
                } else {
                    item.style.display = 'none';
                }
            });
        });

        // Open conversation with employee
        employeesContainer.addEventListener('click', function(e) {
            const employeeItem = e.target.closest('.employee-item');
            if (employeeItem) {
                currentEmployeeId = employeeItem.dataset.employeeId;
                currentEmployeeName = employeeItem.querySelector('.employee-name').textContent;
                currentEmployeeDept = employeeItem.querySelector('.employee-department').textContent;
                
                openConversation(currentEmployeeId, currentEmployeeName, currentEmployeeDept);
                employeesList.classList.remove('active');
            }
        });

        // Open conversation modal
        function openConversation(employeeId, employeeName, employeeDept) {
            conversationName.textContent = employeeName;
            conversationDepartment.textContent = employeeDept;
            
            loadConversation(employeeId);
            messageModal.classList.add('active');
            modalOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';
            
            // Focus on message input
            setTimeout(() => {
                messageInput.focus();
            }, 300);
        }

        // Close modal
        closeModal.addEventListener('click', closeMessageModal);
        modalOverlay.addEventListener('click', closeMessageModal);

        function closeMessageModal() {
            messageModal.classList.remove('active');
            modalOverlay.classList.remove('active');
            document.body.style.overflow = '';
            currentEmployeeId = null;
            
            // Refresh unread counts
            updateUnreadCounts();
        }

        // Load conversation
        function loadConversation(employeeId) {
            messagesContainer.innerHTML = '<div class="no-messages">Loading conversation...</div>';
            
            fetch(`?action=get_conversation&other_user_id=${employeeId}`)
                .then(response => response.json())
                .then(messages => {
                    displayMessages(messages);
                })
                .catch(error => {
                    console.error('Error loading conversation:', error);
                    messagesContainer.innerHTML = '<div class="no-messages">Error loading conversation</div>';
                });
        }

        // Display messages
        function displayMessages(messages) {
            if (messages.length === 0) {
                messagesContainer.innerHTML = '<div class="no-messages">No messages yet. Start the conversation!</div>';
                return;
            }

            messagesContainer.innerHTML = '';
            messages.forEach(message => {
                const isSent = message.sender_id == <?= $current_user_id ?>;
                const messageTime = new Date(message.created_at).toLocaleTimeString([], { 
                    hour: '2-digit', minute: '2-digit' 
                });
                
                const messageElement = document.createElement('div');
                messageElement.className = `message ${isSent ? 'sent' : 'received'}`;
                messageElement.innerHTML = `
                    <div class="message-bubble">${escapeHtml(message.content)}</div>
                    <div class="message-time">${messageTime}</div>
                `;
                
                messagesContainer.appendChild(messageElement);
            });
            
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
        }

        // Send message
        sendButton.addEventListener('click', sendMessage);
        messageInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });

        function sendMessage() {
            const content = messageInput.value.trim();
            if (!content || !currentEmployeeId) return;

            // Disable send button
            sendButton.disabled = true;

            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=send_message&receiver_id=${currentEmployeeId}&content=${encodeURIComponent(content)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    messageInput.value = '';
                    messageInput.style.height = 'auto';
                    loadConversation(currentEmployeeId); // Reload conversation
                }
            })
            .catch(error => {
                console.error('Error sending message:', error);
            })
            .finally(() => {
                sendButton.disabled = false;
            });
        }

        // Auto-resize textarea
        messageInput.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 120) + 'px';
        });

        // Update unread counts (refresh badge)
        function updateUnreadCounts() {
            // Simple page reload to update counts
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        }

        // Escape HTML to prevent XSS
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Close with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeMessageModal();
            }
        });

        // Prevent employees list from closing when clicking inside it
        employeesList.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    });
    </script>
    <?php
}
?>