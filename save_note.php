<?php
session_start();

// Устанавливаем заголовок ответа как JSON (ОБЯЗАТЕЛЬНО в самом начале)
header('Content-Type: application/json');

require_once 'dbconnect.php'; // Подключение к БД

// --- Начало проверок --- 

// 1. Проверка авторизации пользователя
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Доступ запрещен. Пожалуйста, войдите в систему.']);
    exit;
}
$userId = $_SESSION['user_id'];

// 2. Проверка метода запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный метод запроса. Ожидался POST.']);
    exit;
}

// 3. Получение и валидация входных данных
$lessonId = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
// Получаем текст заметки. filter_input с FILTER_SANITIZE_STRING устарел/удален в PHP 8.
// Используем прямое получение и проверим его наличие.
$notesText = isset($_POST['notes_text']) ? trim($_POST['notes_text']) : null;

if ($lessonId === false || $lessonId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный или отсутствующий ID урока.']);
    exit;
}

// Заметка может быть пустой, но переменная должна быть передана
if ($notesText === null) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Отсутствует текст заметки.']);
    exit;
}

// Ограничение длины заметки (если необходимо)
/*
$maxNoteLength = 65535; // Максимальная длина для TEXT
if (mb_strlen($notesText) > $maxNoteLength) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Заметка слишком длинная.']);
    exit;
}
*/

// --- Конец проверок ---

$conn->begin_transaction(); // Начинаем транзакцию
$message = '';

try {
    // Используем INSERT ... ON DUPLICATE KEY UPDATE, т.к. есть UNIQUE KEY (user_id, lesson_id)
    // Это атомарно вставит новую запись или обновит существующую
    $sql_save = "INSERT INTO user_lesson_notes (user_id, lesson_id, notes_text, created_at, updated_at)
                 VALUES (?, ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE notes_text = VALUES(notes_text), updated_at = NOW()";
    
    $stmt_save = $conn->prepare($sql_save);
    if (!$stmt_save) throw new Exception("DB Error (prepare save note): " . $conn->error);
    
    // Привязываем параметры: user_id (int), lesson_id (int), notes_text (string)
    $stmt_save->bind_param("iss", $userId, $lessonId, $notesText);
    
    if (!$stmt_save->execute()) throw new Exception("DB Error (execute save note): " . $stmt_save->error);
    
    // Определяем, была ли вставка или обновление
    // affected_rows: 1 = INSERT, 2 = UPDATE (если значение изменилось), 0 = UPDATE (если значение не изменилось)
    $affectedRows = $stmt_save->affected_rows;
    $stmt_save->close();

    if ($affectedRows == 1) {
        $message = 'Заметка успешно сохранена.';
    } elseif ($affectedRows >= 0) { // 0 или 2
        $message = 'Заметка успешно обновлена.';
    }

    // Фиксируем транзакцию
    $conn->commit();

    // Отправляем успешный ответ клиенту
    echo json_encode([
        'success' => true,
        'message' => $message
        // Можно добавить и другие данные при необходимости, например, updated_at
    ]);

} catch (Exception $e) {
    // В случае любой ошибки
    $conn->rollback(); // Откатываем транзакцию

    // Логируем детальную ошибку для отладки
    error_log("Save Note Error: " . $e->getMessage() . " | UserID: $userId, LessonID: $lessonId");

    // Отправляем клиенту общее сообщение об ошибке
    echo json_encode([
        'success' => false,
        'message' => 'Произошла внутренняя ошибка сервера при сохранении заметки. Попробуйте позже.'
    ]);

} finally {
    // Закрытие соединения обычно не требуется
    // if (isset($conn) && $conn instanceof mysqli) { $conn->close(); }
}

exit; // Убедимся, что после JSON ничего не выводится
?> 