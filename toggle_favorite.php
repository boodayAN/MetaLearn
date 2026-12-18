<?php
session_start();
require_once 'dbconnect.php';

// Устанавливаем заголовок ответа как JSON
header('Content-Type: application/json');

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Доступ запрещен. Пожалуйста, войдите в систему.']);
    exit;
}

// Проверяем метод запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный метод запроса.']);
    exit;
}

// Получаем ID пользователя и урока
$userId = $_SESSION['user_id'];
$lessonId = isset($_POST['lesson_id']) ? (int)$_POST['lesson_id'] : 0;

if ($lessonId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный ID урока.']);
    exit;
}

$conn->begin_transaction(); // Начинаем транзакцию для атомарности

$isFavorited = false; // Флаг текущего статуса
$newFavoritedStatus = false; // Флаг нового статуса
$message = '';

try {
    // 1. Проверяем, существует ли урок (опционально, но полезно)
    $stmt_check_lesson = $conn->prepare("SELECT lesson_id FROM lessons WHERE lesson_id = ?");
    if (!$stmt_check_lesson) throw new Exception('Ошибка подготовки проверки урока.');
    $stmt_check_lesson->bind_param('i', $lessonId);
    $stmt_check_lesson->execute();
    $result_check_lesson = $stmt_check_lesson->get_result();
    if ($result_check_lesson->num_rows === 0) {
        throw new Exception('Урок не найден.');
    }
    $stmt_check_lesson->close();

    // 2. Проверяем, есть ли уже запись в избранном
    $sql_check = "SELECT user_id FROM user_favorite_lessons WHERE user_id = ? AND lesson_id = ? LIMIT 1";
    $stmt_check = $conn->prepare($sql_check);
    if (!$stmt_check) throw new Exception('Ошибка подготовки проверки избранного.');
    $stmt_check->bind_param('ii', $userId, $lessonId);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $isFavorited = ($result_check->num_rows > 0);
    $stmt_check->close();

    // 3. Добавляем или удаляем запись
    if ($isFavorited) {
        // Удаляем из избранного
        $sql_delete = "DELETE FROM user_favorite_lessons WHERE user_id = ? AND lesson_id = ?";
        $stmt_delete = $conn->prepare($sql_delete);
        if (!$stmt_delete) throw new Exception('Ошибка подготовки удаления из избранного.');
        $stmt_delete->bind_param('ii', $userId, $lessonId);
        if (!$stmt_delete->execute()) {
            throw new Exception('Не удалось удалить из избранного.');
        }
        $stmt_delete->close();
        $newFavoritedStatus = false;
        $message = 'Урок удален из избранного.';

    } else {
        // Добавляем в избранное
        $sql_insert = "INSERT INTO user_favorite_lessons (user_id, lesson_id) VALUES (?, ?)";
        $stmt_insert = $conn->prepare($sql_insert);
        if (!$stmt_insert) throw new Exception('Ошибка подготовки добавления в избранное.');
        $stmt_insert->bind_param('ii', $userId, $lessonId);
        if (!$stmt_insert->execute()) {
            // Проверяем на дубликат (хотя ON DUPLICATE KEY UPDATE надежнее, но сложнее для простого добавления)
            if ($conn->errno === 1062) { // Код ошибки для дубликата ключа
                 $newFavoritedStatus = true; // Уже добавлено, считаем успехом
                 $message = 'Урок уже был в избранном.';
            } else {
                throw new Exception('Не удалось добавить в избранное.');
            }
        } else {
            $newFavoritedStatus = true;
            $message = 'Урок добавлен в избранное!';
        }
        $stmt_insert->close();
    }

    $conn->commit(); // Фиксируем транзакцию
    echo json_encode(['success' => true, 'isFavorited' => $newFavoritedStatus, 'message' => $message]);

} catch (Exception $e) {
    $conn->rollback(); // Откатываем транзакцию в случае ошибки
    error_log("Toggle Favorite Error: " . $e->getMessage() . " UserID: $userId, LessonID: $lessonId");
    echo json_encode(['success' => false, 'message' => 'Произошла ошибка: ' . $e->getMessage()]);
}

$conn->close(); // Закрываем соединение
?> 