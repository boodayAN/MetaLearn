<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
include 'dbconnect.php';

$action = $_POST['action'] ?? '';

// --- Публичные действия (доступны всем) ---
if ($action === 'get_subjects') {
    $subjects = [];
    // Используем prepared statement для безопасности
    $stmt = $conn->prepare('SELECT subject_id, name, subject_code, description, image_path FROM subjects ORDER BY subject_id ASC');
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $subjects[] = $row;
        }
        $stmt->close();
        echo json_encode(['success' => true, 'subjects' => $subjects]);
    } else {
        error_log("Prepare failed for get_subjects: (" . $conn->errno . ") " . $conn->error);
        echo json_encode(['success' => false, 'error' => 'Ошибка сервера при получении предметов.']);
    }
    exit();
}

// --- Действия, требующие авторизации ИЛИ прав администратора ---

// Проверка авторизации (требуется для всех действий НИЖЕ)
if (!isset($_SESSION['user_id'])) {
    // Если действие НЕ требует админа, но требует авторизации, можно добавить проверку сюда
    // Например, if ($action === 'add_review' || $action === 'get_my_progress'...) { ... }

    // Если же действие требует админа, то эта ошибка сработает и для неавторизованных
    if (in_array($action, ['get_users', 'set_admin', 'delete_user', /* ... другие админские действия ... */ 'add_subject', 'edit_subject', 'delete_subject', 'upload_subject_image', 'get_lessons', 'add_lesson', 'edit_lesson', 'delete_lesson', 'get_user_statistics'])) {
        echo json_encode(['success' => false, 'error' => 'Нет авторизации']);
        exit();
    }
    // Если действие не требует ни авторизации, ни админа, оно должно быть ВЫШЕ этой проверки
}

// --- Действия, требующие прав АДМИНИСТРАТОРА ---

// Получаем user_id и проверяем права админа (только если user_id установлен)
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare('SELECT is_admin FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $stmt->bind_result($is_admin);
    $stmt->fetch();
    $stmt->close();

    // Список действий, требующих ТОЛЬКО прав админа
    $admin_actions = [
        'get_users', 'set_admin', 'delete_user',
        'add_subject', 'edit_subject', 'delete_subject', 'upload_subject_image',
        'get_lessons', 'add_lesson', 'edit_lesson', 'delete_lesson',
        'add_test', 'edit_test', 'get_tests', 'get_test_questions', 'add_test_question',
        'edit_test_question', 'delete_test_question', 'add_test_answer', 'edit_test_answer',
        'delete_test_answer', 'set_correct_answer',
        'get_achievements', 'add_achievement', 'edit_achievement', 'delete_achievement', 'upload_achievement_icon',
        'get_reviews', 'edit_review', 'delete_review',
        'get_user_statistics'
    ];

    if (in_array($action, $admin_actions) && $is_admin != 1) {
        echo json_encode(['success' => false, 'error' => 'Нет прав администратора']);
        exit();
    }
}
// Если дошли сюда и action требует админа, а пользователь не админ - ошибка сработает выше.
// Если дошли сюда и action требует только авторизации, а пользователь авторизован - ОК.

// --- Обработчики АДМИНСКИХ действий (и других, требующих авторизации) ---

if ($action === 'get_users') {
    $users = [];
    $result = $conn->query('SELECT user_id, display_name, username, email, is_admin FROM users ORDER BY user_id ASC');
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    echo json_encode(['success' => true, 'users' => $users]);
    exit();
}

if ($action === 'set_admin') {
    $target_id = intval($_POST['user_id'] ?? 0);
    $set = intval($_POST['set'] ?? 0);
    if ($target_id === $user_id) {
        echo json_encode(['success' => false, 'error' => 'Нельзя изменить свои права']);
        exit();
    }
    $stmt = $conn->prepare('UPDATE users SET is_admin = ? WHERE user_id = ?');
    $stmt->bind_param('ii', $set, $target_id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]);
    exit();
}

if ($action === 'delete_user') {
    $target_id = intval($_POST['user_id'] ?? 0);
    if ($target_id === $user_id) {
        echo json_encode(['success' => false, 'error' => 'Нельзя удалить самого себя']);
        exit();
    }
    $stmt = $conn->prepare('DELETE FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $target_id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]);
    exit();
}

// SUBJECTS CRUD (Теперь только для админов)
if ($action === 'add_subject') {
    $name = trim($_POST['name'] ?? '');
    $code = trim($_POST['subject_code'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if ($name === '' || $code === '' || $desc === '') {
        echo json_encode(['success' => false, 'error' => 'Заполните все поля']); exit();
    }
    $stmt = $conn->prepare('INSERT INTO subjects (name, subject_code, description) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $name, $code, $desc);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'edit_subject') {
    $id = intval($_POST['subject_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $code = trim($_POST['subject_code'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if ($id <= 0 || $name === '' || $code === '' || $desc === '') {
        echo json_encode(['success' => false, 'error' => 'Заполните все поля']); exit();
    }
    $stmt = $conn->prepare('UPDATE subjects SET name = ?, subject_code = ?, description = ? WHERE subject_id = ?');
    $stmt->bind_param('sssi', $name, $code, $desc, $id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'delete_subject') {
    $id = intval($_POST['subject_id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'error' => 'Некорректный ID']); exit(); }
    $stmt = $conn->prepare('DELETE FROM subjects WHERE subject_id = ?');
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'upload_subject_image') {
    $id = intval($_POST['subject_id'] ?? 0);
    if ($id <= 0 || !isset($_FILES['image'])) {
        echo json_encode(['success' => false, 'error' => 'Некорректные данные']); exit();
    }
    $file = $_FILES['image'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif'];
    if (!in_array($ext, $allowed)) {
        echo json_encode(['success' => false, 'error' => 'Недопустимый формат файла']); exit();
    }
    if ($file['size'] > 5*1024*1024) {
        echo json_encode(['success' => false, 'error' => 'Слишком большой файл']); exit();
    }
    $dir = 'uploads/subjects/';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $filename = $dir.'subject_'.$id.'_'.uniqid().'.'.$ext;
    if (!move_uploaded_file($file['tmp_name'], $filename)) {
        echo json_encode(['success' => false, 'error' => 'Ошибка загрузки файла']); exit();
    }
    // Удалить старую картинку
    $old = $conn->query("SELECT image_path FROM subjects WHERE subject_id=$id")->fetch_assoc();
    if ($old && $old['image_path'] && file_exists($old['image_path'])) @unlink($old['image_path']);
    $stmt = $conn->prepare('UPDATE subjects SET image_path = ? WHERE subject_id = ?');
    $stmt->bind_param('si', $filename, $id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok, 'image' => $filename]); exit();
}

// LESSONS CRUD (Теперь только для админов)
if ($action === 'get_lessons') {
    $lessons = [];
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $where = $subject_id > 0 ? ' WHERE subject_id = ' . $subject_id : '';
    $result = $conn->query('SELECT lesson_id, title, content, subject_id FROM lessons' . $where . ' ORDER BY lesson_id ASC');
    while ($row = $result->fetch_assoc()) {
        $lessons[] = $row;
    }
    echo json_encode(['success' => true, 'lessons' => $lessons]);
    exit();
}
if ($action === 'add_lesson') {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $subject_id = intval($_POST['subject_id'] ?? 0);
    if ($title === '' || $content === '' || $subject_id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Заполните все поля']); exit();
    }
    // Определяем максимальный lesson_order для этого предмета
    $maxOrder = 0;
    $res = $conn->query("SELECT MAX(lesson_order) AS max_order FROM lessons WHERE subject_id = $subject_id");
    if ($row = $res->fetch_assoc()) {
        $maxOrder = (int)$row['max_order'];
    }
    $newOrder = $maxOrder + 1;
    $stmt = $conn->prepare('INSERT INTO lessons (title, content, subject_id, lesson_order) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('ssii', $title, $content, $subject_id, $newOrder);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'edit_lesson') {
    $id = intval($_POST['lesson_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $subject_id = intval($_POST['subject_id'] ?? 0);
    if ($id <= 0 || $title === '' || $content === '' || $subject_id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Заполните все поля']); exit();
    }
    $stmt = $conn->prepare('UPDATE lessons SET title = ?, content = ?, subject_id = ? WHERE lesson_id = ?');
    $stmt->bind_param('ssii', $title, $content, $subject_id, $id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'delete_lesson') {
    $id = intval($_POST['lesson_id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'error' => 'Некорректный ID']); exit(); }
    $stmt = $conn->prepare('DELETE FROM lessons WHERE lesson_id = ?');
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}

// TESTS CRUD (Теперь только для админов)
if ($action === 'add_test') {
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($subject_id <= 0 || $title === '' || $description === '') {
        echo json_encode(['success' => false, 'error' => 'Заполните все поля']); exit();
    }
    $stmt = $conn->prepare('INSERT INTO tests (subject_id, title, description) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $subject_id, $title, $description);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'edit_test') {
    $test_id = intval($_POST['test_id'] ?? 0);
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($test_id <= 0 || $subject_id <= 0 || $title === '' || $description === '') {
        echo json_encode(['success' => false, 'error' => 'Заполните все поля']); exit();
    }
    $stmt = $conn->prepare('UPDATE tests SET subject_id = ?, title = ?, description = ? WHERE test_id = ?');
    $stmt->bind_param('issi', $subject_id, $title, $description, $test_id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'get_tests') {
    $tests = [];
    $result = $conn->query('SELECT t.test_id, t.title, t.description, t.subject_id, s.name as subject_name FROM tests t LEFT JOIN subjects s ON t.subject_id = s.subject_id ORDER BY t.test_id ASC');
    while ($row = $result->fetch_assoc()) {
        $tests[] = $row;
    }
    echo json_encode(['success' => true, 'tests' => $tests]);
    exit();
}

// ACHIEVEMENTS CRUD (Теперь только для админов)
if ($action === 'get_achievements') {
    $achievements = [];
    $result = $conn->query('SELECT id, name, description, condition_value, condition_type, icon FROM achievements ORDER BY id ASC');
    if (!$result) {
        echo json_encode(['success' => false, 'error' => 'Ошибка SQL: ' . $conn->error]); exit();
    }
    while ($row = $result->fetch_assoc()) {
        $achievements[] = $row;
    }
    echo json_encode(['success' => true, 'achievements' => $achievements]);
    exit();
}
if ($action === 'add_achievement') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $condition_value = trim($_POST['condition_value'] ?? '');
    $condition_type = trim($_POST['condition_type'] ?? 'lessons_completed');
    $icon_path = '';

    if ($name === '' || $condition_value === '' || $condition_type === '') {
        echo json_encode(['success' => false, 'error' => 'Заполните все обязательные поля (Название, Значение условия, Тип)']); exit();
    }

    $stmt = $conn->prepare('INSERT INTO achievements (name, description, condition_value, condition_type, icon) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $name, $description, $condition_value, $condition_type, $icon_path);
    $ok = $stmt->execute();
    $new_id = $conn->insert_id;
    $stmt->close();

    if (!$ok) {
        echo json_encode(['success' => false, 'error' => 'Ошибка добавления достижения: ' . $conn->error]); exit();
    }

    if (isset($_FILES['icon']) && $_FILES['icon']['tmp_name']) {
        $file = $_FILES['icon'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif'];
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'error' => 'Недопустимый формат файла иконки']); exit();
        }
        if ($file['size'] > 2*1024*1024) {
            echo json_encode(['success' => false, 'error' => 'Слишком большой файл иконки (макс 2MB)']); exit();
        }
        $dir = 'uploads/achievements/';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $filename = $dir.'ach_'. $new_id .'_'.uniqid().'.'.$ext;
        if (move_uploaded_file($file['tmp_name'], $filename)) {
            $stmt_update = $conn->prepare('UPDATE achievements SET icon = ? WHERE id = ?');
            $stmt_update->bind_param('si', $filename, $new_id);
            $stmt_update->execute();
            $stmt_update->close();
        } else {
             echo json_encode(['success' => false, 'error' => 'Ошибка загрузки файла иконки']); exit();
        }
    }

    echo json_encode(['success' => true, 'id' => $new_id]); exit();
}
if ($action === 'edit_achievement') {
    $id = intval($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $condition_value = trim($_POST['condition_value'] ?? '');
    $condition_type = trim($_POST['condition_type'] ?? 'lessons_completed');

    if ($id <= 0 || $name === '' || $condition_value === '' || $condition_type === '') {
        echo json_encode(['success' => false, 'error' => 'Заполните все обязательные поля (ID, Название, Значение условия, Тип)']); exit();
    }

    $stmt = $conn->prepare('UPDATE achievements SET name = ?, description = ?, condition_value = ?, condition_type = ? WHERE id = ?');
    $stmt->bind_param('ssssi', $name, $description, $condition_value, $condition_type, $id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
         echo json_encode(['success' => false, 'error' => 'Ошибка обновления достижения: ' . $conn->error]); exit();
    }
    echo json_encode(['success' => true]); exit();
}
if ($action === 'delete_achievement') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'error' => 'Некорректный ID']); exit(); }

    $old = $conn->query("SELECT icon FROM achievements WHERE id=$id")->fetch_assoc();
    if ($old && $old['icon'] && file_exists($old['icon'])) {
        @unlink($old['icon']);
    }

    $stmt = $conn->prepare('DELETE FROM achievements WHERE id = ?');
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        echo json_encode(['success' => false, 'error' => 'Ошибка удаления достижения: ' . $conn->error]); exit();
    }
    echo json_encode(['success' => $ok]); exit();
}
if ($action === 'upload_achievement_icon') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0 || !isset($_FILES['icon']) || !$_FILES['icon']['tmp_name']) {
        echo json_encode(['success' => false, 'error' => 'Некорректные данные (ID или файл)']); exit();
    }

    $file = $_FILES['icon'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif'];
    if (!in_array($ext, $allowed)) {
        echo json_encode(['success' => false, 'error' => 'Недопустимый формат файла']); exit();
    }
    if ($file['size'] > 2*1024*1024) {
        echo json_encode(['success' => false, 'error' => 'Слишком большой файл (макс 2MB)']); exit();
    }

    $dir = 'uploads/achievements/';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $filename = $dir.'ach_'. $id .'_'.uniqid().'.'.$ext;

    $old = $conn->query("SELECT icon FROM achievements WHERE id=$id")->fetch_assoc();
    if ($old && $old['icon'] && file_exists($old['icon'])) {
        @unlink($old['icon']);
    }

    if (!move_uploaded_file($file['tmp_name'], $filename)) {
        echo json_encode(['success' => false, 'error' => 'Ошибка загрузки файла иконки']); exit();
    }

    $stmt = $conn->prepare('UPDATE achievements SET icon = ? WHERE id = ?');
    $stmt->bind_param('si', $filename, $id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        echo json_encode(['success' => false, 'error' => 'Ошибка обновления пути к иконке: ' . $conn->error]); exit();
    }
    echo json_encode(['success' => true, 'icon' => $filename]); exit();
}

// REVIEWS CRUD (Теперь только для админов)
if ($action === 'get_reviews') {
    $reviews = [];
    $sql = 'SELECT r.review_id, r.user_id, r.rating, r.review_text, r.created_at, u.display_name 
            FROM reviews r 
            JOIN users u ON r.user_id = u.user_id 
            ORDER BY r.created_at DESC';
    $result = $conn->query($sql);
    if (!$result) {
        echo json_encode(['success' => false, 'error' => 'Ошибка SQL: ' . $conn->error]); exit();
    }
    while ($row = $result->fetch_assoc()) {
        $reviews[] = $row;
    }
    echo json_encode(['success' => true, 'reviews' => $reviews]);
    exit();
}
if ($action === 'edit_review') {
    $id = intval($_POST['review_id'] ?? 0);
    $review_text = trim($_POST['review_text'] ?? '');

    if ($id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Некорректный ID отзыва']); exit();
    }

    $stmt = $conn->prepare('UPDATE reviews SET review_text = ? WHERE review_id = ?');
    $stmt->bind_param('si', $review_text, $id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        echo json_encode(['success' => false, 'error' => 'Ошибка обновления отзыва: ' . $conn->error]); exit();
    }
    echo json_encode(['success' => true]); exit();
}
if ($action === 'delete_review') {
    $id = intval($_POST['review_id'] ?? 0);
    if ($id <= 0) { echo json_encode(['success' => false, 'error' => 'Некорректный ID отзыва']); exit(); }

    $stmt = $conn->prepare('DELETE FROM reviews WHERE review_id = ?');
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        echo json_encode(['success' => false, 'error' => 'Ошибка удаления отзыва: ' . $conn->error]); exit();
    }
    echo json_encode(['success' => $ok]); exit();
}

// USER STATISTICS (Теперь только для админов)
if ($action === 'get_user_statistics') {
    $users = [];
    $popular_subjects = [];
    $popular_lesson = null;

    // Статистика по пользователям (оставляем как есть)
    $stmt = $conn->query('SELECT u.user_id, u.username, u.display_name, COUNT(cl.lesson_id) as lessons_completed FROM users u LEFT JOIN completed_lessons cl ON u.user_id = cl.user_id GROUP BY u.user_id, u.username, u.display_name ORDER BY u.user_id');
    while ($row = $stmt->fetch_assoc()) {
        $user_id = $row['user_id'];
        $subjects_stmt = $conn->query("SELECT DISTINCT s.name FROM completed_lessons cl JOIN lessons l ON cl.lesson_id = l.lesson_id JOIN subjects s ON l.subject_id = s.subject_id WHERE cl.user_id = $user_id ORDER BY s.name");
        $subjects = [];
        while ($subj = $subjects_stmt->fetch_assoc()) {
            $subjects[] = $subj['name'];
        }
        $users[] = [
            'user_id' => $user_id,
            'username' => $row['username'],
            'display_name' => $row['display_name'],
            'lessons_completed' => (int)$row['lessons_completed'],
            'subjects' => $subjects
        ];
    }
    $stmt->close();

    // Самые популярные предметы (по числу уникальных пользователей)
    $subject_counts = [];
    $max_users = 0;
    $stmt = $conn->query('SELECT s.subject_id, s.name, COUNT(DISTINCT cl.user_id) as user_count 
                          FROM subjects s 
                          JOIN lessons l ON s.subject_id = l.subject_id 
                          JOIN completed_lessons cl ON l.lesson_id = cl.lesson_id 
                          GROUP BY s.subject_id, s.name 
                          ORDER BY user_count DESC');
    while ($row = $stmt->fetch_assoc()) {
        $count = (int)$row['user_count'];
        $subject_counts[] = [
            'subject_id' => $row['subject_id'],
            'name' => $row['name'],
            'user_count' => $count
        ];
        if ($count > $max_users) {
            $max_users = $count;
        }
    }
    $stmt->close();

    // Фильтруем предметы с максимальным количеством пользователей
    if ($max_users > 0) {
        foreach ($subject_counts as $subject) {
            if ($subject['user_count'] === $max_users) {
                $popular_subjects[] = $subject;
            }
        }
    }

    // Самый популярный урок (оставляем как есть)
    $stmt = $conn->query('SELECT l.lesson_id, l.title, COUNT(*) as cnt FROM completed_lessons cl JOIN lessons l ON cl.lesson_id = l.lesson_id GROUP BY l.lesson_id, l.title ORDER BY cnt DESC LIMIT 1');
    if ($row = $stmt->fetch_assoc()) {
        $popular_lesson = [
            'lesson_id' => $row['lesson_id'],
            'title' => $row['title'],
            'completed_count' => (int)$row['cnt']
        ];
    }
    $stmt->close();

    echo json_encode(['success' => true, 'users' => $users, 'popular_subjects' => $popular_subjects, 'popular_lesson' => $popular_lesson]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Неизвестное действие']); 