<?php
session_start();
include 'dbconnect.php';

// Проверка авторизации и прав администратора
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare('SELECT is_admin, display_name FROM users WHERE user_id = ?');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stmt->bind_result($is_admin, $display_name);
$stmt->fetch();
$stmt->close();
if ($is_admin != 1) {
    echo '<p style="color:red;text-align:center;margin-top:40px;">Доступ запрещён. Только для администраторов.</p>';
    exit();
}

// Получаем список предметов для выпадающего списка уроков
$lesson_subjects = [];
$res = $conn->query("SELECT subject_id, name FROM subjects ORDER BY name");
while ($row = $res->fetch_assoc()) {
    $lesson_subjects[] = $row;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Админ-панель</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/admin.css">
    <script src="https://cdn.jsdelivr.net/npm/vue@2.7.14/dist/vue.min.js"></script>
</head>
<body>
<div class="admin-panel-greeting-block" id="adminGreetingBlock">
    <div class="admin-panel-title">Админ-панель</div>
    <div class="admin-panel-greeting">Здравствуйте, <?= htmlspecialchars($display_name) ?>! Вы вошли как <b>администратор</b>.</div>
    <button class="admin-btn admin-btn--icon" style="float:right;" onclick="document.getElementById('adminGreetingBlock').style.display='none';" title="Скрыть приветствие">✕</button>
    <div class="admin-tip">Выберите раздел слева для управления контентом сайта. Все изменения вступают в силу сразу.</div>
</div>
<div class="admin-panel-wrapper">
    <nav class="admin-menu">
        <a href="#subjects" class="active" onclick="showSection(event, 'subjects')">Предметы</a>
        <a href="#lessons" onclick="showSection(event, 'lessons')">Уроки</a>
        <a href="#achievements" onclick="showSection(event, 'achievements')">Достижения</a>
        <a href="#reviews" onclick="showSection(event, 'reviews')">Отзывы</a>
        <a href="#users" onclick="showSection(event, 'users')">Пользователи</a>
        <a href="#statistics" onclick="showSection(event, 'statistics')">Статистика</a>
    </nav>
    <div class="admin-content">
        <section id="section-subjects" class="admin-section active">
            <h2>Управление предметами</h2>
            <p>Добавляйте, редактируйте и удаляйте предметы. <span style="color:#17B198">(CRUD)</span></p>
            <div class="admin-form" id="subject-form-block">
                <h3 id="subject-form-title">Добавить предмет</h3>
                <form id="subjectForm" onsubmit="return saveSubject(event)">
                    <input type="hidden" name="subject_id" id="subject_id">
                    <div style="display:flex;gap:16px;flex-wrap:wrap;">
                        <div style="flex:1;min-width:180px;">
                            <label>Название предмета</label>
                            <input type="text" name="name" id="subject_name" required>
                        </div>
                        <div style="flex:1;min-width:180px;">
                            <label>Код предмета</label>
                            <input type="text" name="subject_code" id="subject_code" required>
                        </div>
                    </div>
                    <div style="margin:12px 0 0 0;">
                        <label>Описание предмета</label>
                        <textarea name="description" id="subject_description" rows="2" style="width:100%;resize:vertical;min-height:38px;max-height:120px;"></textarea>
                    </div>
                    <button type="submit" class="admin-btn admin-btn--success" id="subject-save-btn">Добавить</button>
                    <button type="button" class="admin-btn" style="display:none" id="subject-cancel-btn" onclick="resetSubjectForm()">Отмена</button>
                </form>
            </div>
            <div id="subjects-table-block">
                <div style="text-align:center; color:#aaa; padding:30px;">Загрузка предметов...</div>
            </div>
        </section>
        <section id="section-lessons" class="admin-section">
            <h2>Управление уроками</h2>
            <p>Выберите предмет для просмотра и редактирования уроков.</p>
            <div style="margin-bottom:18px;">
                <label for="lessons-subject-select"><b>Предмет:</b></label>
                <select id="lessons-subject-select" class="admin-form-select" style="margin-left:10px;min-width:220px;padding:7px 12px;border-radius:7px;border:1px solid #dde2e8;background:#fff;font-size:15px;" onchange="onLessonsSubjectChange()">
                    <option value="">— Выберите предмет —</option>
                    <?php foreach ($lesson_subjects as $s): ?>
                        <option value="<?= $s['subject_id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="admin-form" id="lesson-form-block" style="display:none;">
                <h3 id="lesson-form-title">Добавить урок</h3>
                <form id="lessonForm" onsubmit="return saveLesson(event)">
                    <input type="hidden" name="lesson_id" id="lesson_id">
                    <div style="display:flex;gap:16px;flex-wrap:wrap;">
                        <div style="flex:1;min-width:180px;">
                            <label>Название урока</label>
                            <input type="text" name="title" id="lesson_title" required>
                        </div>
                    </div>
                    <div style="margin:12px 0 0 0;">
                        <label>Контент урока</label>
                        <textarea name="content" id="lesson_content" rows="3" style="width:100%;resize:vertical;min-height:48px;max-height:200px;"></textarea>
                    </div>
                    <button type="submit" class="admin-btn admin-btn--success" id="lesson-save-btn">Добавить</button>
                    <button type="button" class="admin-btn" style="display:none" id="lesson-cancel-btn" onclick="resetLessonForm()">Отмена</button>
                </form>
            </div>
            <div id="lessons-table-block" class="admin-table-block">
                <div style="text-align:center; color:#aaa; padding:30px;">Сначала выберите предмет.</div>
            </div>
        </section>
        <section id="section-achievements" class="admin-section">
            <h2>Достижения</h2>
            <p>Добавляйте новые достижения, редактируйте существующие, загружайте иконки.</p>
            <div id="achievements-app"></div>
        </section>
        <section id="section-reviews" class="admin-section">
            <h2>Отзывы</h2>
            <p>Модерируйте отзывы пользователей.</p>
            <div id="reviews-app"></div>
        </section>
        <section id="section-users" class="admin-section">
            <h2>Пользователи</h2>
            <p>Назначайте и снимайте права администратора, удаляйте пользователей.</p>
            <div id="users-table-block">
                <div style="text-align:center; color:#aaa; padding:30px;" id="users-loading">Загрузка пользователей...</div>
            </div>
        </section>
        <section id="section-statistics" class="admin-section">
            <h2>Статистика пользователей</h2>
            <p>Обзор активности и прогресса пользователей.</p>
            <div id="statistics-app"></div>
        </section>
    </div>
</div>
<script>
function showSection(e, section) {
    e.preventDefault();
    document.querySelectorAll('.admin-menu a').forEach(a => a.classList.remove('active'));
    document.querySelectorAll('.admin-section').forEach(s => s.classList.remove('active'));
    document.querySelector('.admin-menu a[href="#'+section+'"]').classList.add('active');
    document.getElementById('section-'+section).classList.add('active');

    // Загрузка данных для конкретных секций
    if (section === 'users') loadUsers();
    else if (section === 'subjects') loadSubjects();
    else if (section === 'lessons') loadLessonsSubjects(); // Загружаем предметы для уроков
    else if (section === 'statistics') {
        if (typeof statisticsApp !== 'undefined' && statisticsApp.loadStatistics) {
            statisticsApp.loadStatistics(); // Вызываем метод Vue компонента
        }
    }
    // Для Vue-компонентов (achievements, reviews) загрузка происходит при монтировании
}

function loadUsers() {
    const block = document.getElementById('users-table-block');
    block.innerHTML = '<div style="text-align:center; color:#aaa; padding:30px;">Загрузка пользователей...</div>';
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=get_users'
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            block.innerHTML = '<div style="color:red;">Ошибка: '+(data.error||'Не удалось загрузить пользователей')+'</div>';
            return;
        }
        let html = `<table class="admin-table"><thead><tr><th>ID</th><th>Логин</th><th>Имя</th><th>Email</th><th>Админ</th><th>Действия</th></tr></thead><tbody>`;
        data.users.forEach(u => {
            html += `<tr>
                <td>${u.user_id}</td>
                <td>${u.username}</td>
                <td>${u.display_name}</td>
                <td>${u.email}</td>
                <td>${u.is_admin == 1 ? '<span style=\'color:#27ae60;font-weight:bold\'>Да</span>' : 'Нет'}</td>
                <td>`;
            if (u.user_id != <?= $user_id ?>) {
                html += u.is_admin == 1
                    ? `<button class="admin-btn admin-btn--danger" onclick="setAdmin(${u.user_id},0,this)">Снять админа</button>`
                    : `<button class="admin-btn admin-btn--success" onclick="setAdmin(${u.user_id},1,this)">Сделать админом</button>`;
                html += `<button class="admin-btn admin-btn--danger" onclick="deleteUser(${u.user_id},this)">Удалить</button>`;
            } else {
                html += '<span style="color:#aaa">(Вы)</span>';
            }
            html += `</td></tr>`;
        });
        html += '</tbody></table>';
        block.innerHTML = html;
    });
}
function setAdmin(uid, set, btn) {
    btn.disabled = true;
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=set_admin&user_id='+uid+'&set='+set
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        if (data.success) {
            showToast(set ? 'Пользователь стал админом' : 'Права админа сняты', true);
            loadUsers();
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
}
function deleteUser(uid, btn) {
    if (!confirm('Удалить пользователя?')) return;
    btn.disabled = true;
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=delete_user&user_id='+uid
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        if (data.success) {
            showToast('Пользователь удалён', true);
            loadUsers();
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
}
// Toast уведомления
function showToast(msg, ok) {
    let toast = document.createElement('div');
    toast.className = 'admin-toast';
    toast.style.position = 'fixed';
    toast.style.bottom = '30px';
    toast.style.right = '30px';
    toast.style.background = ok ? '#27ae60' : '#e74c3c';
    toast.style.color = '#fff';
    toast.style.padding = '14px 28px';
    toast.style.borderRadius = '8px';
    toast.style.fontWeight = 'bold';
    toast.style.zIndex = 9999;
    toast.style.boxShadow = '0 2px 10px rgba(0,0,0,0.12)';
    toast.innerText = msg;
    document.body.appendChild(toast);
    setTimeout(() => { toast.style.opacity = 0; toast.style.transition = 'opacity 0.5s'; }, 1800);
    setTimeout(() => { toast.remove(); }, 2500);
}
// SUBJECTS CRUD
function loadSubjects() {
    const block = document.getElementById('subjects-table-block');
    block.innerHTML = '<div style="text-align:center; color:#aaa; padding:30px;">Загрузка предметов...</div>';
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=get_subjects'
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            block.innerHTML = '<div style="color:red;">Ошибка: '+(data.error||'Не удалось загрузить предметы')+'</div>';
            return;
        }
        let html = `<table class=\"admin-table\"><thead><tr><th>ID</th><th>Картинка</th><th>Название</th><th>Код</th><th>Описание</th><th>Действия</th></tr></thead><tbody>`;
        data.subjects.forEach(s => {
            html += `<tr>
                <td>${s.subject_id}</td>
                <td>
                    <img src="${s.image_path ? s.image_path : 'images/default_subject.png'}" alt="img" style="width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid #eee;display:block;margin-bottom:4px;">
                    <label class='admin-btn admin-btn--icon' style='display:block;text-align:center;margin:0 auto 0 auto;font-size:14px;cursor:pointer;'>
                        Изменить
                        <input type='file' accept='image/*' style='display:none' onchange='uploadSubjectImage(${s.subject_id},this)'>
                    </label>
                </td>
                <td>${s.name}</td>
                <td>${s.subject_code}</td>
                <td>${s.description ? s.description.replace(/</g,'&lt;').replace(/>/g,'&gt;') : ''}</td>
                <td>
                    <button class=\"admin-btn\" onclick=\"editSubject(${s.subject_id},'${encodeURIComponent(s.name)}','${encodeURIComponent(s.subject_code)}','${encodeURIComponent(s.description||'')}')\">Редактировать</button>
                    <button class=\"admin-btn admin-btn--danger\" onclick=\"deleteSubject(${s.subject_id},this)\">Удалить</button>
                </td>
            </tr>`;
        });
        html += '</tbody></table>';
        block.innerHTML = html;
    });
}
function saveSubject(e) {
    e.preventDefault();
    const id = document.getElementById('subject_id').value;
    const name = document.getElementById('subject_name').value.trim();
    const code = document.getElementById('subject_code').value.trim();
    const desc = document.getElementById('subject_description').value.trim();
    if (!name || !code) { showToast('Заполните все поля', false); return false; }
    const formData = new URLSearchParams();
    formData.append('name', name);
    formData.append('subject_code', code);
    formData.append('description', desc);
    if (id) {
        formData.append('action', 'edit_subject');
        formData.append('subject_id', id);
    } else {
        formData.append('action', 'add_subject');
    }
    document.getElementById('subject-save-btn').disabled = true;
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: formData.toString()
    })
    .then(r => r.json())
    .then(data => {
        document.getElementById('subject-save-btn').disabled = false;
        if (data.success) {
            showToast(id ? 'Изменено' : 'Добавлено', true);
            resetSubjectForm();
            loadSubjects();
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
    return false;
}
function editSubject(id, name, code, desc) {
    document.getElementById('subject_id').value = id;
    document.getElementById('subject_name').value = decodeURIComponent(name);
    document.getElementById('subject_code').value = decodeURIComponent(code);
    document.getElementById('subject_description').value = decodeURIComponent(desc||'');
    document.getElementById('subject-form-title').innerText = 'Редактировать предмет';
    document.getElementById('subject-save-btn').innerText = 'Сохранить';
    document.getElementById('subject-cancel-btn').style.display = '';
}
function resetSubjectForm() {
    document.getElementById('subject_id').value = '';
    document.getElementById('subject_name').value = '';
    document.getElementById('subject_code').value = '';
    document.getElementById('subject_description').value = '';
    document.getElementById('subject-form-title').innerText = 'Добавить предмет';
    document.getElementById('subject-save-btn').innerText = 'Добавить';
    document.getElementById('subject-cancel-btn').style.display = 'none';
}
function deleteSubject(id, btn) {
    if (!confirm('Удалить предмет?')) return;
    btn.disabled = true;
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=delete_subject&subject_id='+id
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        if (data.success) {
            showToast('Удалено', true);
            loadSubjects();
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
}
function uploadSubjectImage(id, input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    if (!file.type.match(/^image\//)) { showToast('Файл не является изображением', false); return; }
    if (file.size > 5*1024*1024) { showToast('Слишком большой файл', false); return; }
    let formData = new FormData();
    formData.append('action', 'upload_subject_image');
    formData.append('subject_id', id);
    formData.append('image', file);
    input.disabled = true;
    fetch('admin_actions.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        input.disabled = false;
        if (data.success) {
            showToast('Картинка обновлена', true);
            loadSubjects();
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
}
// LESSONS CRUD (ВОССТАНОВЛЕННЫЙ РАБОЧИЙ ВАРИАНТ)
let lessonsSubjects = [];
let currentSubjectLessons = []; // Массив для хранения уроков текущего предмета

function escapeHtml(text) {
    const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
    return String(text).replace(/[&<>"']/g, m => map[m]);
}

function loadLessonsSubjects(selectedId) {
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=get_subjects'
    })
    .then(r => r.json())
    .then(data => {
        let sel = document.getElementById('lessons-subject-select');
        if (!data.success || !data.subjects || data.subjects.length === 0) {
            sel.innerHTML = '<option value="">— Нет предметов —</option>';
            document.getElementById('lessons-table-block').innerHTML = '<div style="color:#888;text-align:center;padding:30px;">Нет предметов для отображения</div>';
            document.getElementById('lesson-form-block').style.display = 'none';
            return;
        }
        lessonsSubjects = data.subjects;
        sel.innerHTML = '<option value="">— Выберите предмет —</option>';
        data.subjects.forEach(s => {
            sel.innerHTML += `<option value="${s.subject_id}"${selectedId==s.subject_id?' selected':''}>${s.name}</option>`;
        });
        // Если был выбран предмет ранее — оставить его выбранным
        if (selectedId) {
            sel.value = selectedId;
            onLessonsSubjectChange();
        }
    });
}
function onLessonsSubjectChange() {
    let subjectId = document.getElementById('lessons-subject-select').value;
    if (!subjectId) {
        document.getElementById('lessons-table-block').innerHTML = '<div style="text-align:center; color:#aaa; padding:30px;">Выберите предмет...</div>';
        document.getElementById('lesson-form-block').style.display = 'none';
        return;
    }
    loadLessonsTable(subjectId);
    document.getElementById('lesson-form-block').style.display = '';
    resetLessonForm();
}
function loadLessonsTable(subjectId) {
    const block = document.getElementById('lessons-table-block');
    block.innerHTML = '<div style="text-align:center; color:#aaa; padding:30px;">Загрузка уроков...</div>';
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=get_lessons&subject_id='+subjectId
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            block.innerHTML = '<div style="color:red;">Ошибка: '+(data.error||'Не удалось загрузить уроки')+'</div>';
            return;
        }
        
        currentSubjectLessons = data.lessons || []; // << ИСПРАВЛЕНИЕ: Сохраняем уроки в переменную

        if (!currentSubjectLessons || currentSubjectLessons.length === 0) {
            block.innerHTML = '<div style="color:#888;text-align:center;padding:30px;">Нет уроков для этого предмета</div>';
            return;
        }
        let html = `<table class="admin-table table-valign-top">
            <thead>
                <tr>
                    <th class="col-title">Название урока</th>
                    <th class="col-content">Контент</th>
                    <th class="col-actions">Действия</th>
                </tr>
            </thead>
            <tbody>`;
        
        currentSubjectLessons.forEach(lesson => {
            html += `
                <tr id="lesson-row-${lesson.lesson_id}">
                    <td class="col-title">${escapeHtml(lesson.title)}</td>
                    <td class="col-content">${escapeHtml(lesson.content)}</td>
                    <td class="col-actions">
                        <button class="admin-btn" onclick="editLesson(${lesson.lesson_id})">Изменить</button>
                        <button class="admin-btn admin-btn--danger" onclick="deleteLesson(${lesson.lesson_id})">Удалить</button>
                </td>
            </tr>`;
        });

        html += '</tbody></table>';
        html += `<div style='text-align:right;color:#888;font-size:15px;margin-top:8px;'>Всего уроков: <b>${currentSubjectLessons.length}</b></div>`;
        block.innerHTML = html;
    });
}
function saveLesson(e) {
    e.preventDefault();
    const id = document.getElementById('lesson_id').value;
    const title = document.getElementById('lesson_title').value.trim();
    const content = document.getElementById('lesson_content').value.trim();
    const subjectId = document.getElementById('lessons-subject-select').value;
    if (!title || !content || !subjectId) { showToast('Заполните все поля', false); return false; }
    const formData = new URLSearchParams();
    formData.append('title', title);
    formData.append('content', content);
    formData.append('subject_id', subjectId);
    if (id) {
        formData.append('action', 'edit_lesson');
        formData.append('lesson_id', id);
    } else {
        formData.append('action', 'add_lesson');
    }
    document.getElementById('lesson-save-btn').disabled = true;
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: formData.toString()
    })
    .then(r => r.json())
    .then(data => {
        document.getElementById('lesson-save-btn').disabled = false;
        if (data.success) {
            showToast(id ? 'Изменено' : 'Добавлено', true);
            resetLessonForm();
            loadLessonsTable(subjectId);
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
    return false;
}
function editLesson(id) {
    const lesson = currentSubjectLessons.find(l => l.lesson_id == id); // Ищем в массиве уроков, а не предметов
    if (lesson) {
    document.getElementById('lesson_id').value = id;
        document.getElementById('lesson_title').value = lesson.title;
        document.getElementById('lesson_content').value = lesson.content;
    document.getElementById('lesson-form-title').innerText = 'Редактировать урок';
    document.getElementById('lesson-save-btn').innerText = 'Сохранить';
    document.getElementById('lesson-cancel-btn').style.display = '';
        document.getElementById('lesson_title').focus();
    } else {
        showToast('Не удалось найти данные урока для редактирования.', false);
    }
}
function resetLessonForm() {
    document.getElementById('lesson_id').value = '';
    document.getElementById('lesson_title').value = '';
    document.getElementById('lesson_content').value = '';
    document.getElementById('lesson-form-title').innerText = 'Добавить урок';
    document.getElementById('lesson-save-btn').innerText = 'Добавить';
    document.getElementById('lesson-cancel-btn').style.display = 'none';
}
function deleteLesson(id) {
    if (!confirm('Удалить урок?')) return;
    fetch('admin_actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=delete_lesson&lesson_id='+id
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast('Удалено', true);
            let subjectId = document.getElementById('lessons-subject-select').value;
            loadLessonsTable(subjectId);
        } else {
            showToast(data.error||'Ошибка', false);
        }
    });
}
// Весь функционал достижений теперь только внутри Vue-компонента achievements-app
if (document.getElementById('achievements-app')) {
new Vue({
    el: '#achievements-app',
    data: {
        achievements: [],
        loading: true,
        error: '',
        form: {
            id: '',
            name: '',
            description: '',
            condition_value: '',
            condition_type: 'lessons_completed',
            icon: null,
            icon_preview: ''
        },
        isEdit: false
    },
    mounted() {
        this.loadAchievements();
    },
    methods: {
        loadAchievements() {
            this.loading = true;
            fetch('admin_actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_achievements'
            })
            .then(r => r.json())
            .then(data => {
                this.loading = false;
                if (data.success) {
                    this.achievements = data.achievements;
                    this.error = '';
                } else {
                    this.error = data.error || 'Ошибка загрузки';
                    this.achievements = [];
                }
            })
            .catch(() => { this.loading = false; this.error = 'Ошибка сети. Проверьте соединение с сервером или базой данных.'; this.achievements = []; });
        },
        resetForm() {
            this.form = {
                id: '',
                name: '',
                description: '',
                condition_value: '',
                condition_type: 'lessons_completed',
                icon: null,
                icon_preview: ''
            };
            this.isEdit = false;
            this.$refs.iconInput && (this.$refs.iconInput.value = '');
        },
        editAchievement(a) {
            this.form.id = a.id;
            this.form.name = a.name;
            this.form.description = a.description;
            this.form.condition_value = a.condition_value;
            this.form.condition_type = a.condition_type || 'lessons_completed';
            this.form.icon = null;
            this.form.icon_preview = a.icon || '';
            this.isEdit = true;
        },
        deleteAchievement(id) {
            if (!confirm('Удалить достижение?')) return;
            fetch('admin_actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=delete_achievement&id='+id
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) this.loadAchievements();
                else alert(data.error||'Ошибка');
            });
        },
        onIconChange(e) {
            const file = e.target.files[0];
            if (!file) return;
            this.form.icon = file;
            const reader = new FileReader();
            reader.onload = e => { this.form.icon_preview = e.target.result; };
            reader.readAsDataURL(file);
        },
        saveAchievement() {
            if (!this.form.name || !this.form.condition_value) {
                alert('Заполните все поля');
                return;
            }
            let formData = new FormData();
            formData.append('name', this.form.name);
            formData.append('description', this.form.description);
            formData.append('condition_value', this.form.condition_value);
            formData.append('condition_type', this.form.condition_type);
            if (this.form.icon) formData.append('icon', this.form.icon);
            if (this.isEdit) {
                formData.append('action', 'edit_achievement');
                formData.append('id', this.form.id);
            } else {
                formData.append('action', 'add_achievement');
            }
            fetch('admin_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.resetForm();
                    this.loadAchievements();
                } else {
                    alert(data.error||'Ошибка');
                }
            });
        },
        uploadIcon(a, e) {
            const file = e.target.files[0];
            if (!file) return;
            if (!file.type.match(/^image\//)) { alert('Файл не является изображением'); return; }
            if (file.size > 5*1024*1024) { alert('Слишком большой файл'); return; }
            let formData = new FormData();
            formData.append('action', 'upload_achievement_icon');
            formData.append('id', a.id);
            formData.append('icon', file);
            fetch('admin_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) this.loadAchievements();
                else alert(data.error||'Ошибка');
            });
        }
    },
    template: `
    <div>
        <form @submit.prevent="saveAchievement" class="admin-form" style="margin-bottom:30px;">
            <h3>{{ isEdit ? 'Редактировать достижение' : 'Добавить достижение' }}</h3>
            <div style="display:flex;gap:16px;flex-wrap:wrap;">
                <div style="flex:1;min-width:180px;">
                    <label>Название</label>
                    <input type="text" v-model="form.name" required>
                </div>
                <div style="flex:1;min-width:180px;">
                    <label>Значение условия</label>
                    <input type="text" v-model="form.condition_value" required>
                </div>
                <div style="flex:1;min-width:180px;">
                    <label>Тип условия</label>
                    <select v-model="form.condition_type" required>
                        <option value="lessons_completed">Выполненные уроки</option>
                        <option value="subjects_completed">Завершённые предметы</option>
                    </select>
                </div>
            </div>
            <div style="margin:12px 0 0 0;">
                <label>Описание</label>
                <textarea v-model="form.description" rows="2" style="width:100%;resize:vertical;min-height:38px;max-height:120px;"></textarea>
            </div>
            <div style="margin:12px 0 0 0;">
                <label>Логотип (иконка)</label><br>
                <input type="file" ref="iconInput" @change="onIconChange" accept="image/*" style="margin-top:6px;">
                <div v-if="form.icon_preview" style="margin-top:8px;"><img :src="form.icon_preview" style="width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid #eee;"></div>
            </div>
            <button type="submit" class="admin-btn admin-btn--success">{{ isEdit ? 'Сохранить' : 'Добавить' }}</button>
            <button type="button" class="admin-btn" v-if="isEdit" @click="resetForm">Отмена</button>
        </form>
        <div v-if="loading" style="text-align:center; color:#aaa; padding:30px;">Загрузка достижений...</div>
        <div v-if="error" style="color:red;text-align:center;">{{ error }}</div>
        <table v-if="!loading && achievements.length" class="admin-table">
            <thead><tr><th>ID</th><th>Иконка</th><th>Название</th><th>Значение</th><th>Тип</th><th>Описание</th><th>Действия</th></tr></thead>
            <tbody>
                <tr v-for="a in achievements" :key="a.id">
                    <td>{{ a.id }}</td>
                    <td>
                        <img :src="a.icon || 'images/default_achievement.png'" alt="icon" style="width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid #eee;display:block;margin:0 auto 6px auto;">
                        <label class='admin-btn admin-btn--icon' style='display:block;text-align:center;margin:0 auto 0 auto;font-size:14px;cursor:pointer;'>
                            Изменить
                            <input type='file' accept='image/*' style='display:none' @change="e => uploadIcon(a, e)">
                        </label>
                    </td>
                    <td>{{ a.name }}</td>
                    <td>{{ a.condition_value }}</td>
                    <td>{{ a.condition_type === 'subjects_completed' ? 'Завершённые предметы' : 'Выполненные уроки' }}</td>
                    <td>{{ a.description }}</td>
                    <td>
                        <button class="admin-btn" @click="editAchievement(a)">Редактировать</button>
                        <button class="admin-btn admin-btn--danger" @click="deleteAchievement(a.id)">Удалить</button>
                    </td>
                </tr>
            </tbody>
        </table>
        <div v-if="!loading && !achievements.length && !error" style="color:#888;text-align:center;padding:30px;">Пока нет достижений</div>
    </div>
    `
});
}
// Автоматически загружаем пользователей при первом открытии
if(document.querySelector('.admin-menu a.active[href="#users"]')) loadUsers();
// Автоматически загружаем предметы при первом открытии
if(document.querySelector('.admin-menu a.active[href="#subjects"]')) loadSubjects();
// Автоматически загружаем предметы для уроков при первом открытии
if(document.querySelector('.admin-menu a.active[href="#lessons"]')) loadLessonsSubjects();
if (document.getElementById('reviews-app')) {
new Vue({
    el: '#reviews-app',
    data: {
        reviews: [],
        loading: true,
        error: '',
        editingReview: null // Отзыв, который редактируется
    },
    mounted() {
        this.loadReviews();
    },
    methods: {
        loadReviews() {
            this.loading = true;
            fetch('admin_actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_reviews'
            })
            .then(r => r.json())
            .then(data => {
                this.loading = false;
                if (data.success) {
                    this.reviews = data.reviews.map(r => ({...r, isEditing: false, editText: r.review_text }));
                    this.error = '';
                } else {
                    this.error = data.error || 'Ошибка загрузки отзывов';
                    this.reviews = [];
                }
            })
            .catch(() => { this.loading = false; this.error = 'Ошибка сети при загрузке отзывов.'; this.reviews = []; });
        },
        startEditing(review) {
            // Сбрасываем редактирование для других отзывов
            this.reviews.forEach(r => r.isEditing = false);
            review.isEditing = true;
            review.editText = review.review_text; // Сохраняем оригинальный текст для редактирования
        },
        cancelEditing(review) {
            review.isEditing = false;
        },
        saveReview(review) {
            fetch('admin_actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `action=edit_review&review_id=${review.review_id}&review_text=${encodeURIComponent(review.editText)}`
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    review.review_text = review.editText;
                    review.isEditing = false;
                    alert('Отзыв обновлен');
                } else {
                    alert(data.error || 'Ошибка сохранения отзыва');
                }
            })
            .catch(() => alert('Ошибка сети при сохранении отзыва.'));
        },
        deleteReview(review_id) {
            if (!confirm('Удалить отзыв?')) return;
            fetch('admin_actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `action=delete_review&review_id=${review_id}`
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.loadReviews(); // Перезагружаем список
                    alert('Отзыв удален');
                } else {
                    alert(data.error || 'Ошибка удаления отзыва');
                }
            })
            .catch(() => alert('Ошибка сети при удалении отзыва.'));
        },
        formatDate(dateString) {
            if (!dateString) return '';
            const options = { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' };
            return new Date(dateString).toLocaleDateString('ru-RU', options);
        }
    },
    template: `
    <div>
        <div v-if="loading" style="text-align:center; color:#aaa; padding:30px;">Загрузка отзывов...</div>
        <div v-if="error" style="color:red;text-align:center;">{{ error }}</div>
        <table v-if="!loading && reviews.length" class="admin-table">
            <thead><tr><th>ID</th><th>Пользователь</th><th>Рейтинг</th><th>Текст отзыва</th><th>Дата</th><th>Действия</th></tr></thead>
            <tbody>
                <tr v-for="r in reviews" :key="r.review_id">
                    <td>{{ r.review_id }}</td>
                    <td>{{ r.display_name }} (ID: {{ r.user_id }})</td>
                    <td>{{ r.rating }}⭐</td>
                    <td>
                        <div v-if="!r.isEditing">{{ r.review_text }}</div>
                        <div v-else>
                            <textarea v-model="r.editText" rows="3" style="width:100%;resize:vertical;"></textarea>
                        </div>
                    </td>
                    <td>{{ formatDate(r.created_at) }}</td>
                    <td>
                        <div v-if="!r.isEditing">
                            <button class="admin-btn" @click="startEditing(r)">Редактировать</button>
                            <button class="admin-btn admin-btn--danger" @click="deleteReview(r.review_id)">Удалить</button>
                        </div>
                        <div v-else>
                            <button class="admin-btn admin-btn--success" @click="saveReview(r)">Сохранить</button>
                            <button class="admin-btn" @click="cancelEditing(r)">Отмена</button>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
        <div v-if="!loading && !reviews.length && !error" style="color:#888;text-align:center;padding:30px;">Пока нет отзывов</div>
    </div>
    `
});
}

// Добавляем Vue-компонент для статистики
let statisticsApp; // Глобальная переменная для доступа к Vue-инстансу
if (document.getElementById('statistics-app')) {
statisticsApp = new Vue({
    el: '#statistics-app',
    data: {
        stats: {
            users: [],
            popular_subjects: [],
            popular_lesson: null
        },
        loading: true,
        error: ''
    },
    mounted() {
        // Загрузка при первом показе секции (если она активна при загрузке страницы)
        if (document.getElementById('section-statistics').classList.contains('active')) {
            this.loadStatistics();
        }
    },
    methods: {
        loadStatistics() {
            this.loading = true;
            fetch('admin_actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_user_statistics'
            })
            .then(r => r.json())
            .then(data => {
                this.loading = false;
                if (data.success) {
                    this.stats = data;
                    this.error = '';
                } else {
                    this.error = data.error || 'Ошибка загрузки статистики';
                    this.stats = { users: [], popular_subjects: [], popular_lesson: null };
                }
            })
            .catch(() => {
                this.loading = false;
                this.error = 'Ошибка сети при загрузке статистики.';
                this.stats = { users: [], popular_subjects: [], popular_lesson: null };
            });
        }
    },
    template: `
    <div>
        <div v-if="loading" style="text-align:center; color:#aaa; padding:30px;">Загрузка статистики...</div>
        <div v-if="error" style="color:red;text-align:center;margin-bottom:20px;">{{ error }}</div>

        <div v-if="!loading && !error" style="margin-bottom:30px;display:flex;gap:20px;flex-wrap:wrap;">
            <div style="background:#F6F7F7;border:1px solid #e9ecef;padding:15px 20px;border-radius:8px;flex:1;min-width:250px;">
                <h4 style="margin:0 0 8px 0;color:#303030;">{{ stats.popular_subjects.length > 1 ? 'Самые популярные предметы:' : 'Самый популярный предмет:' }}</h4>
                <div v-if="stats.popular_subjects.length > 0">
                    <ul>
                        <li v-for="subject in stats.popular_subjects" :key="subject.subject_id">
                            <strong>{{ subject.name }}</strong>
                            <span style="color:#303030;font-size:0.9em;"> ({{ subject.user_count }} пользователей)</span>
                        </li>
                    </ul>
                </div>
                <div v-else style="color:#888;">Нет данных</div>
            </div>
            <div style="background:#F6F7F7;border:1px solid #e9ecef;padding:15px 20px;border-radius:8px;flex:1;min-width:250px;">
                <h4 style="margin:0 0 8px 0;color:#303030;">Самый популярный урок:</h4>
                <div v-if="stats.popular_lesson">
                    <strong>{{ stats.popular_lesson.title }}</strong>
                    <span style="color:#303030;font-size:0.9em;"> (пройдено {{ stats.popular_lesson.completed_count }} раз)</span>
                 </div>
                 <div v-else style="color:#888;">Нет данных</div>
            </div>
        </div>

        <h3 v-if="!loading && !error">Статистика по пользователям:</h3>
        <table v-if="!loading && stats.users.length" class="admin-table">
            <thead>
                <tr>
                    <th>Пользователь</th>
                    <th>Пройдено уроков</th>
                    <th>Затронутые предметы</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="user in stats.users" :key="user.username">
                    <td>{{ user.username }} ({{user.display_name}})</td>
                    <td>{{ user.lessons_completed }}</td>
                    <td>{{ user.subjects.join(', ') || '-' }}</td>
                </tr>
            </tbody>
        </table>
        <div v-if="!loading && !stats.users.length && !error" style="color:#888;text-align:center;padding:30px;">Нет данных о пользователях</div>
    </div>
    `
});
}

// Инициализация загрузки данных для активной секции при загрузке страницы
document.addEventListener('DOMContentLoaded', () => {
    const activeLink = document.querySelector('.admin-menu a.active');
    if (activeLink) {
        const sectionId = activeLink.getAttribute('href').substring(1);
        showSection({ preventDefault: () => {} }, sectionId); // Вызываем showSection для загрузки данных
    }
});

// --- Функция для адаптивных таблиц ---
function makeTablesResponsive() {
    document.querySelectorAll('.admin-table').forEach(table => {
        const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
        table.querySelectorAll('tbody tr').forEach(row => {
            row.querySelectorAll('td').forEach((td, index) => {
                td.setAttribute('data-label', headers[index]);
            });
        });
    });
}

// Добавим небольшой хак для ожидания рендера таблиц
const observer = new MutationObserver((mutationsList, observer) => {
    for(const mutation of mutationsList) {
        if (mutation.type === 'childList') {
            makeTablesResponsive();
        }
    }
});

// Наблюдаем за контейнерами таблиц
const subjectsTableBlock = document.getElementById('subjects-table-block');
const lessonsTableBlock = document.getElementById('lessons-table-block');
if (subjectsTableBlock) observer.observe(subjectsTableBlock, { childList: true, subtree: true });
if (lessonsTableBlock) observer.observe(lessonsTableBlock, { childList: true, subtree: true });
</script>
</body>
</html> 