<?php
session_start();
include 'dbconnect.php';
header('Content-Type: application/json');

// Helper-функции для JSON-ответов
function send_json_success($data) {
    echo json_encode(array_merge(['success' => true], $data));
    exit();
}
function send_json_error($message) {
    echo json_encode(['success' => false, 'error' => $message]);
    exit();
}

// Проверка, авторизован ли пользователь
if (!isset($_SESSION['user_id'])) {
    send_json_error('Not authorized');
}
$user_id = $_SESSION['user_id'];

// Основной роутер для действий
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'fetch':
        fetch_notifications($conn, $user_id);
        break;
    case 'count':
        count_unread_notifications($conn, $user_id);
        break;
    case 'mark_read':
        mark_notifications_as_read($conn, $user_id);
        break;
    default:
        send_json_error('Invalid action specified.');
}

// --- Функции-обработчики ---

/**
 * Получает последние 10 уведомлений для пользователя.
 */
function fetch_notifications($conn, $user_id) {
    $sql = "SELECT n.id, n.type, n.is_read, n.created_at, u.display_name as initiator_name, u.avatar
            FROM notifications n
            JOIN users u ON n.initiator_id = u.user_id
            WHERE n.user_id = ?
            ORDER BY n.created_at DESC
            LIMIT 10";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $notifications = [];
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
    
    $stmt->close();
    send_json_success(['notifications' => $notifications]);
}

/**
 * Считает количество непрочитанных уведомлений.
 */
function count_unread_notifications($conn, $user_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    send_json_success(['unread_count' => $result['unread_count'] ?? 0]);
}

/**
 * Отмечает все уведомления пользователя как прочитанные.
 */
function mark_notifications_as_read($conn, $user_id) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param('i', $user_id);
    
    if ($stmt->execute()) {
        send_json_success(['message' => 'All notifications marked as read.']);
    } else {
        send_json_error('Failed to mark notifications as read.');
    }
    $stmt->close();
}

$conn->close();
?> 