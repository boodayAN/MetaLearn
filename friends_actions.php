<?php
session_start();
header('Content-Type: application/json');

include 'dbconnect.php';

// --- Helper Functions ---
function send_json_error($message, $log_message = '') {
    error_log($log_message ?: $message);
    echo json_encode(['success' => false, 'error' => $message]);
    exit();
}

function send_json_success($data = []) {
    $response = array_merge(['success' => true], $data);
    echo json_encode($response);
    exit();
}

// --- Check Authorization ---
if (!isset($_SESSION['user_id'])) {
    send_json_error('Ошибка авторизации. Пожалуйста, войдите снова.', 'Friends API: User not logged in.');
}
$user_id = $_SESSION['user_id'];

// --- Get Action from POST data ---
$action = $_POST['action'] ?? null;
if (!$action) {
    send_json_error('Не указано действие.', 'Friends API: No action specified.');
}

// --- Main Logic ---
try {
    $conn->begin_transaction();

    switch ($action) {
        case 'send_request':
            $to_user_id = filter_input(INPUT_POST, 'to_user_id', FILTER_VALIDATE_INT);
            if (!$to_user_id || $to_user_id == $user_id) {
                throw new Exception("Некорректный ID пользователя.");
            }
            // Check for existing relationship
            $stmt_check = $conn->prepare("SELECT id FROM friend_requests WHERE (from_user_id = ? AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = ?)");
            $stmt_check->bind_param('iiii', $user_id, $to_user_id, $to_user_id, $user_id);
            $stmt_check->execute();
            if ($stmt_check->get_result()->num_rows > 0) { throw new Exception("Заявка уже существует или была отправлена вам."); }
            
            $stmt_check_friend = $conn->prepare("SELECT user_id FROM friends WHERE user_id = ? AND friend_id = ?");
            $stmt_check_friend->bind_param('ii', $user_id, $to_user_id);
            $stmt_check_friend->execute();
            if ($stmt_check_friend->get_result()->num_rows > 0) { throw new Exception("Вы уже друзья с этим пользователем."); }

            // Insert new request
            $stmt_insert = $conn->prepare("INSERT INTO friend_requests (from_user_id, to_user_id, status) VALUES (?, ?, 'pending')");
            $stmt_insert->bind_param('ii', $user_id, $to_user_id);
            $stmt_insert->execute();

            // Fetch new request data to return to client
            $new_request_id = $stmt_insert->insert_id;
            
            // Создаем уведомление для получателя
            $notify_stmt = $conn->prepare("INSERT INTO notifications (user_id, initiator_id, type, related_id) VALUES (?, ?, 'friend_request', ?)");
            $notify_stmt->bind_param("iii", $to_user_id, $user_id, $new_request_id);
            $notify_stmt->execute();
            $notify_stmt->close();

            $conn->commit();
            send_json_success(['message' => 'Заявка отправлена!', 'request_id' => $new_request_id, 'to_user_id' => $to_user_id]);
            break;

        case 'accept_request':
            $request_id = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
            if (!$request_id) { throw new Exception("Некорректный ID заявки."); }

            // Get request data and verify ownership
            $stmt_get = $conn->prepare("SELECT from_user_id FROM friend_requests WHERE id = ? AND to_user_id = ?");
            $stmt_get->bind_param('ii', $request_id, $user_id);
            $stmt_get->execute();
            $result_get = $stmt_get->get_result();
            if (!($request_data = $result_get->fetch_assoc())) { throw new Exception("Заявка не найдена или адресована не вам."); }
            $from_user_id = $request_data['from_user_id'];
            
            // Add friendship both ways
            $stmt_add = $conn->prepare("INSERT INTO friends (user_id, friend_id) VALUES (?, ?), (?, ?)");
            $stmt_add->bind_param('iiii', $user_id, $from_user_id, $from_user_id, $user_id);
            $stmt_add->execute();

            // Delete request
            $stmt_delete = $conn->prepare("DELETE FROM friend_requests WHERE id = ?");
            $stmt_delete->bind_param('i', $request_id);
            $stmt_delete->execute();

            // Fetch new friend's data to return to client
            $stmt_friend = $conn->prepare("SELECT user_id, username, display_name, avatar FROM users WHERE user_id = ?");
            $stmt_friend->bind_param('i', $from_user_id);
            $stmt_friend->execute();
            $new_friend_data = $stmt_friend->get_result()->fetch_assoc();
            
            // Создаем уведомление для отправителя о том, что его запрос приняли
            $notify_stmt = $conn->prepare("INSERT INTO notifications (user_id, initiator_id, type, related_id) VALUES (?, ?, 'friend_accept', ?)");
            $notify_stmt->bind_param("iii", $from_user_id, $user_id, $request_id);
            $notify_stmt->execute();
            $notify_stmt->close();

            $conn->commit();
            send_json_success(['message' => 'Заявка принята!', 'new_friend' => $new_friend_data]);
            break;

        case 'cancel_request':
        case 'reject_request':
            $request_id = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
            if (!$request_id) { throw new Exception("Некорректный ID заявки."); }
            
            $user_check_field = ($action === 'reject_request') ? 'to_user_id' : 'from_user_id';
            $stmt_delete = $conn->prepare("DELETE FROM friend_requests WHERE id = ? AND $user_check_field = ?");
            $stmt_delete->bind_param('ii', $request_id, $user_id);
            $stmt_delete->execute();
            
            if ($stmt_delete->affected_rows === 0) { throw new Exception("Не удалось найти или удалить заявку."); }
            $message = ($action === 'reject_request') ? 'Заявка отклонена.' : 'Заявка отменена.';
            
            $conn->commit();
            send_json_success(['message' => $message]);
            break;
            
        case 'remove_friend':
            $friend_id = filter_input(INPUT_POST, 'friend_id', FILTER_VALIDATE_INT);
            if (!$friend_id) { throw new Exception("Некорректный ID друга."); }

            // Delete friendship both ways
            $stmt_delete = $conn->prepare("DELETE FROM friends WHERE (user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)");
            $stmt_delete->bind_param('iiii', $user_id, $friend_id, $friend_id, $user_id);
            $stmt_delete->execute();

            if ($stmt_delete->affected_rows === 0) { throw new Exception("Не удалось удалить друга."); }
            
            // Fetch removed friend's data to return to client
            $stmt_user = $conn->prepare("SELECT user_id, username, display_name, avatar FROM users WHERE user_id = ?");
            $stmt_user->bind_param('i', $friend_id);
            $stmt_user->execute();
            $removed_friend_data = $stmt_user->get_result()->fetch_assoc();

            $conn->commit();
            send_json_success(['message' => 'Друг удалён.', 'removed_friend' => $removed_friend_data]);
            break;
            
        default:
            send_json_error('Неизвестное действие.', 'Friends API: Unknown action: ' . $action);
            break;
    }
    
} catch (Exception $e) {
    $conn->rollback();
    send_json_error("Произошла ошибка: " . $e->getMessage(), "Friends API Exception: " . $e->getMessage());
}

$conn->close();
?> 