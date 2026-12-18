<?php
session_start();
require_once 'dbconnect.php';

header('Content-Type: application/json'); // Ответ будет в JSON

// --- Инициализация ответа ---
$response = ['success' => false, 'message' => '', 'score' => 0, 'total_questions' => 0, 'results' => []];

// --- Проверки ---
if (!isset($_SESSION['user_id'])) {
    $response['message'] = 'Ошибка: Вы не авторизованы.';
    echo json_encode($response); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Ошибка: Неверный метод запроса.';
    echo json_encode($response); exit;
}

$userId = $_SESSION['user_id'];
$testId = isset($_POST['test_id']) ? (int)$_POST['test_id'] : 0;
$userAnswers = isset($_POST['answers']) && is_array($_POST['answers']) ? $_POST['answers'] : [];

if ($testId <= 0) {
    $response['message'] = 'Ошибка: Неверный ID теста.';
    echo json_encode($response); exit;
}
if (empty($userAnswers)) {
     $response['message'] = 'Ошибка: Вы не ответили ни на один вопрос.';
     echo json_encode($response); exit;
}

// --- Получение правильных ответов из БД ---
$correctAnswers = [];
$questionsInTest = []; // Для проверки, что ответили на все вопросы
$sql_correct = "SELECT q.question_id, a.answer_id
                FROM questions q
                JOIN answers a ON q.question_id = a.question_id
                WHERE q.test_id = ? AND a.is_correct = TRUE";
$stmt_correct = $conn->prepare($sql_correct);

if ($stmt_correct) {
    $stmt_correct->bind_param("i", $testId);
    $stmt_correct->execute();
    $result_correct = $stmt_correct->get_result();
    while ($row = $result_correct->fetch_assoc()) {
        $correctAnswers[$row['question_id']] = $row['answer_id']; // Запоминаем ID правильного ответа для каждого вопроса
    }
     $stmt_correct->close();
     $totalQuestions = count($correctAnswers); // Общее число вопросов (с правильными ответами)
     $response['total_questions'] = $totalQuestions;

     // Проверяем, ответил ли пользователь на все вопросы
     if (count($userAnswers) < $totalQuestions) {
        $response['message'] = 'Ошибка: Пожалуйста, ответьте на все вопросы перед завершением теста.';
        echo json_encode($response); exit;
     }

} else {
    $response['message'] = 'Ошибка получения данных теста из БД.';
    error_log("Submit test - fetch correct answers error: " . $conn->error);
    echo json_encode($response); exit;
}

// --- Проверка ответов пользователя и подсчет очков ---
$score = 0;
$detailedResults = []; // Для отправки пользователю (опционально)

foreach ($userAnswers as $questionId => $selectedAnswerId) {
    $questionId = (int)$questionId;
    $selectedAnswerId = (int)$selectedAnswerId;
    $isUserCorrect = false;

    if (isset($correctAnswers[$questionId])) { // Если такой вопрос был в тесте
        if ($correctAnswers[$questionId] === $selectedAnswerId) {
            $score++;
            $isUserCorrect = true;
        }
        // Сохраняем результат для отправки (опционально)
        // $detailedResults[$questionId] = [
        //     'selected' => $selectedAnswerId,
        //     'correct' => $correctAnswers[$questionId],
        //     'is_correct' => $isUserCorrect
        // ];
    }
}
$response['score'] = $score;
// $response['results'] = $detailedResults; // Раскомментируйте, если хотите отправлять детальные результаты

// --- Сохранение попытки в БД ---
$sql_save_attempt = "INSERT INTO user_test_attempts (user_id, test_id, score, total_questions, completed_at)
                     VALUES (?, ?, ?, ?, NOW())";
$stmt_save = $conn->prepare($sql_save_attempt);

if ($stmt_save) {
    $stmt_save->bind_param("iiii", $userId, $testId, $score, $totalQuestions);
    if ($stmt_save->execute()) {
        $response['success'] = true;
        $response['message'] = 'Тест успешно завершен!';
        // Закрываем stmt перед дальнейшими запросами (во избежание "Commands out of sync" при mysqli)
        $stmt_save->close();
        // Можно добавить логику начисления достижений за тест здесь
        // include 'check_achievements.php';
        // check_test_completion_achievements($userId, $testId, $score, $totalQuestions, $conn);
        // === Проверяем возможность выдачи сертификата ===
        if ($score === $totalQuestions) {
            // Получаем предмет, к которому относится тест
            $stmt_subject = $conn->prepare("SELECT subject_id FROM tests WHERE test_id = ?");
            if ($stmt_subject) {
                $stmt_subject->bind_param("i", $testId);
                $stmt_subject->execute();
                $stmt_subject->bind_result($subjectId);
                if ($stmt_subject->fetch()) {
                    $stmt_subject->close(); // закрываем перед новыми запросами

                    require_once 'certificate_utils.php';
                    ensureCertificateTableExists($conn);
                    [$eligible, $reason] = checkEligibleForCertificateWithReason($userId, $subjectId, $conn);
                    $response['cert_debug'] = $reason;
                    if ($eligible) {
                        $newCertId = issueCertificate($userId, $subjectId, $score, $conn);
                        if ($newCertId) {
                            $response['certificate_issued'] = true;
                            $response['certificate_id'] = $newCertId;
                        } else {
                            error_log("Certificate insert failed for user {$userId}, subject {$subjectId}");
                        }
                    } else {
                        error_log("Certificate NOT eligible for user {$userId}, subject {$subjectId}, reason={$reason}");
                    }
                } else {
                    $stmt_subject->close();
                }
            }
        }
    } else {
        $response['message'] = 'Ошибка сохранения результатов теста.';
        error_log("Submit test - save attempt error: " . $stmt_save->error);
    }
} else {
    $response['message'] = 'Ошибка подготовки запроса для сохранения результатов.';
    error_log("Submit test - save attempt prepare error: " . $conn->error);
}

$conn->close();
echo json_encode($response); // Отправляем финальный JSON
?>