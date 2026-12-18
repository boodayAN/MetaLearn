<?php

/**
 * Проверяет и присваивает пользователю новые достижения, если условия выполнены.
 *
 * @param int $userId ID пользователя.
 * @param mysqli $conn Активное соединение с базой данных.
 * @return void
 */
function checkAndGrantAchievements(int $userId, mysqli $conn): void
{
    // 1. Получаем все ДОСТУПНЫЕ достижения из базы
    $sql_all_ach = "SELECT id, condition_type, condition_value FROM achievements";
    $result_all_ach = $conn->query($sql_all_ach); 
    if (!$result_all_ach) {
        error_log("CheckAchievements Error: Failed to fetch all achievements - " . $conn->error);
        return; // Выходим при ошибке
    }
    $possibleAchievements = $result_all_ach->fetch_all(MYSQLI_ASSOC);

    // 2. Получаем все УЖЕ ПОЛУЧЕННЫЕ достижения пользователя
    $currentUserAchievements = [];
    $sql_user_ach = "SELECT achievement_id FROM user_achievements WHERE user_id = ?";
    $stmt_user_ach = $conn->prepare($sql_user_ach);
    if ($stmt_user_ach) {
        $stmt_user_ach->bind_param("i", $userId);
        $stmt_user_ach->execute();
        $result_user_ach = $stmt_user_ach->get_result();
        while ($row = $result_user_ach->fetch_assoc()) {
            // Используем ID достижения как ключ для быстрой проверки
            $currentUserAchievements[$row['achievement_id']] = true;
        }
        $stmt_user_ach->close();
    } else {
         error_log("CheckAchievements Error: Failed to prepare user achievements query - " . $conn->error);
         return; // Выходим при ошибке
    }


    // 3. Вычисляем необходимые метрики пользователя
    $totalCompletedLessonsCount = 0;
    $numberOfCompletedSubjects = 0;

    // 3.1 Считаем общее количество пройденных уроков
    $sql_total_lessons = "SELECT COUNT(*) as total FROM completed_lessons WHERE user_id = ?";
    $stmt_total_lessons = $conn->prepare($sql_total_lessons);
    if ($stmt_total_lessons) {
        $stmt_total_lessons->bind_param("i", $userId);
        $stmt_total_lessons->execute();
        $result_total_lessons = $stmt_total_lessons->get_result();
        $totalCompletedLessonsCount = $result_total_lessons->fetch_assoc()['total'] ?? 0;
        $stmt_total_lessons->close();
    } else {
         error_log("CheckAchievements Error: Failed to get total completed lessons - " . $conn->error);
    }


    // 3.2 Считаем количество полностью пройденных ПРЕДМЕТОВ
    // Запрос, который группирует уроки по предметам и сравнивает общее
    // количество уроков в предмете с количеством пройденных пользователем.
    $sql_completed_subjects = "
        SELECT COUNT(s.subject_id) as completed_subject_count
        FROM subjects s
        WHERE (
            SELECT COUNT(l.lesson_id)
            FROM lessons l
            WHERE l.subject_id = s.subject_id
        ) > 0 -- Убедимся, что в предмете есть уроки
        AND (
            SELECT COUNT(l.lesson_id)
            FROM lessons l
            WHERE l.subject_id = s.subject_id
        ) <= (
            SELECT COUNT(cl.lesson_id)
            FROM completed_lessons cl
            JOIN lessons l2 ON cl.lesson_id = l2.lesson_id
            WHERE cl.user_id = ? AND l2.subject_id = s.subject_id
        )
    ";
     $stmt_completed_subjects = $conn->prepare($sql_completed_subjects);
     if ($stmt_completed_subjects) {
         $stmt_completed_subjects->bind_param("i", $userId);
         $stmt_completed_subjects->execute();
         $result_completed_subjects = $stmt_completed_subjects->get_result();
         $numberOfCompletedSubjects = $result_completed_subjects->fetch_assoc()['completed_subject_count'] ?? 0;
         $stmt_completed_subjects->close();
     } else {
          error_log("CheckAchievements Error: Failed to get completed subjects count - " . $conn->error);
     }


    // 4. Проходим по всем ВОЗМОЖНЫМ достижениям
    foreach ($possibleAchievements as $achievement) {
        $achievementId = $achievement['id'];

        // Пропускаем, если пользователь уже имеет это достижение
        if (isset($currentUserAchievements[$achievementId])) {
            continue;
        }

        $conditionMet = false; // Флаг выполнения условия

        // Проверяем условие в зависимости от типа
        switch ($achievement['condition_type']) {
            case 'lessons_completed':
                if ($totalCompletedLessonsCount >= (int)$achievement['condition_value']) {
                    $conditionMet = true;
                }
                break;

            case 'subjects_completed':
                 if ($numberOfCompletedSubjects >= (int)$achievement['condition_value']) {
                     $conditionMet = true;
                 }
                break;

             // Можно добавить другие типы условий здесь (например, 'test_passed', 'score_reached' и т.д.)
             // case 'test_passed':
             //     // Логика проверки прохождения теста
             //     break;

            default:
                // Неизвестный тип условия, пропускаем
                error_log("CheckAchievements Warning: Unknown condition type '{$achievement['condition_type']}' for achievement ID {$achievementId}");
                break;
        }

        // 5. Если условие выполнено, присваиваем достижение
        if ($conditionMet) {
            $sql_grant = "INSERT INTO user_achievements (user_id, achievement_id, achieved_at) VALUES (?, ?, NOW())";
            $stmt_grant = $conn->prepare($sql_grant);
            if ($stmt_grant) {
                $stmt_grant->bind_param("ii", $userId, $achievementId);
                if ($stmt_grant->execute()) {
                    // Успешно присвоено! Можно добавить уведомление пользователю (сложнее)
                    error_log("Achievement Granted: User ID {$userId}, Achievement ID {$achievementId}"); // Лог для админа
                } else {
                    // Ошибка при вставке (возможно, уникальное ограничение сработало - не страшно)
                    if ($conn->errno !== 1062) { // 1062 - код ошибки дубликата UNIQUE ключа
                         error_log("CheckAchievements Error: Failed to grant achievement ID {$achievementId} to user ID {$userId} - " . $stmt_grant->error);
                    }
                }
                $stmt_grant->close();
            } else {
                 error_log("CheckAchievements Error: Failed to prepare grant achievement query - " . $conn->error);
            }
        }
    }
}

?> 