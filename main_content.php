<?php
// Получаем все предметы для отображения в секции "Здесь Вы изучите:"
$main_page_subjects = [];
// Переменная $conn должна быть доступна из dbconnect.php, подключенного в index.php/header.php
if (isset($conn)) {
    $result_subjects = $conn->query("SELECT subject_id, name, image_path, subject_code FROM subjects ORDER BY name");
    if ($result_subjects) {
        while ($row = $result_subjects->fetch_assoc()) {
            $main_page_subjects[] = $row;
        }
    }
}
?>

<!-- Секция приветствия (из старого index.php) -->
<section class="welcome-section hero-section">
    <div class="container hero-container">
        <div class="hero-text">
            <h1>Добро пожаловать на MetaLearn!</h1>
            <h2>Вашу персональную платформу для обучения!</h2>
            <p>
                Здесь вы можете не только изучать новые предметы,
                но и отслеживать свои достижения, общаться с единомышленниками
                и находить друзей.
            </p>
            <p>
                Наша удобная система планирования поможет вам организовать процесс
                обучения и сделать его более эффективным.
            </p>
            <?php if (!isset($_SESSION['user_id'])): // Показываем только неавторизованным ?>
             <p>
               Начните свое путешествие в мир знаний с нами —
               <strong><a href="register.php">зарегистрируйтесь</a></strong> или <strong><a href="login.php">войдите</a></strong>
               на сайт и откройте для себя новые возможности!
             </p>
            <?php endif; ?>
             <a href="<?php echo isset($_SESSION['user_id']) ? 'index.php?content=zadaniya.php' : 'register.php'; ?>" class="button button-cta">
                 <?php echo isset($_SESSION['user_id']) ? 'Перейти к заданиям' : 'Начать обучение'; ?>
             </a>
        </div>
        <div class="hero-image">
            <div id="subject-slider-app"></div>
        </div>
    </div>
</section>

<!-- Секция "Как это работает?" (Новый блок) -->
<section class="how-it-works-section">
    <div class="container">
        <h2>Как работает MetaLearn?</h2>
        <div class="steps-container">
            <div class="step-item">
                <div class="step-icon-wrapper"><span class="step-number">1</span></div>
                <h3>Регистрация</h3>
                <p>Создайте аккаунт за пару минут, чтобы получить доступ ко всем возможностям.</p>
            </div>
            <div class="step-item">
                 <div class="step-icon-wrapper"><span class="step-number">2</span></div>
                <h3>Выбор предмета</h3>
                <p>Найдите интересующие вас курсы и задания в нашей обширной библиотеке.</p>
            </div>
            <div class="step-item">
                 <div class="step-icon-wrapper"><span class="step-number">3</span></div>
                <h3>Обучение</h3>
                <p>Проходите уроки, выполняйте задания и тесты в удобном для вас темпе.</p>
            </div>
            <div class="step-item">
                <div class="step-icon-wrapper"><span class="step-number">4</span></div>
                <h3>Достижения</h3>
                <p>Отслеживайте свой прогресс, получайте награды и соревнуйтесь с друзьями!</p>
            </div>
        </div>
    </div>
</section>

<!-- Секция предметов (обновленная) -->
<section class="subjects-section">
    <div class="container">
        <h2>Здесь Вы изучите:</h2>
        <div class="subjects-grid">
            <?php if (!empty($main_page_subjects)): ?>
                <?php foreach ($main_page_subjects as $subject): ?>
                    <a href="index.php?content=lessons.php&subject=<?= urlencode($subject['subject_code']) ?>" class="subject-card-link">
                        <div class="subject-card">
                            <img src="<?= htmlspecialchars($subject['image_path'] ?: 'https://placehold.co/200x130/cccccc/333333?text=Предмет') ?>"
                                 alt="<?= htmlspecialchars($subject['name']) ?>">
                            <p><?= htmlspecialchars($subject['name']) ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="text-align:center; color: #888; grid-column: 1 / -1;">Предметы пока не добавлены.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

 <!-- Инфо-блоки (из старого index.php) -->
 <section class="features-section">
     <div class="container">
         <h2>Мы предлагаем нашим пользователям:</h2>
         <div class="features-grid">
             <div class="feature-block">
                <img src="https://placehold.co/60x60/17B198/FFFFFF?text=Tasks" alt="Иконка Задания" class="feature-icon">
                 <h3>Решение задач и обучение</h3>
                 <p>Решайте задания по различным предметам, обучайтесь новым темам и сразу проверяйте свои знания.</p>
             </div>
             <div class="feature-block">
                 <img src="https://placehold.co/60x60/17B198/FFFFFF?text=Achieve" alt="Иконка Достижения" class="feature-icon">
                 <h3>Просмотр достижений</h3>
                 <p>Следите за своими успехами! В вашем профиле вы сможете видеть все свои достижения и награды.</p>
             </div>
             <div class="feature-block">
                 <img src="https://placehold.co/60x60/17B198/FFFFFF?text=Friends" alt="Иконка Друзья" class="feature-icon">
                 <h3>Отслеживание успехов друзей</h3>
                 <p>Сравнивайте свои результаты с достижениями друзей, вдохновляйтесь и мотивируйте друг друга.</p>
             </div>

         </div>
     </div>
 </section>

 <section class="testimonial-section">
    <div class="container testimonial-container">
        <div class="testimonial-image">
            <!-- Замените src на реальное фото -->
            <img src="https://placehold.co/400x400/4D5766/FFFFFF?text=Student+Photo" alt="Фото ученика">
        </div>
        <div class="testimonial-content">
            <h2>Истории Успеха</h2>
            <blockquote>
                "MetaLearn кардинально изменил мой подход к изучению физики! Задания стали понятнее, а возможность обсуждать темы с другими учениками помогла разобраться в сложных моментах. Я сдал экзамен на отлично!"
            </blockquote>
            <p class="testimonial-author">Алексей Петров</p>
            <p class="testimonial-source">Ученик 11 класса, курс "Подготовка к ЕГЭ по Физике"</p>
            <a href="index.php?content=about.php" class="button button-secondary">Читать больше отзывов</a>
        </div>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/vue@2.7.14/dist/vue.min.js"></script>
<style>
@media (max-width: 600px){
   .subject-slider{width:calc(100% - 10px)!important;max-width:calc(100% - 10px)!important;height:auto!important;aspect-ratio:3/2;border-radius:12px!important;margin:0 auto!important;}
   .subject-slider img{object-fit:cover;width:100%;height:100%;}
   .slider-arrow{width:36px!important;height:36px!important;}
   .hero-image{width:100%!important;display:flex;justify-content:center;}

   /* сетка предметов */
   .subjects-section .subjects-grid{display:flex;flex-direction:column;gap:20px;max-width:calc(100% - 10px);margin:0 auto;}
   .subjects-section .subject-card{width:100%;border-radius:12px;overflow:hidden;}
   .subjects-section .subject-card img{width:100%;height:150px;object-fit:cover;}
 }
</style>
<script>
new Vue({
    el: '#subject-slider-app',
    data: {
        subjects: [],
        current: 0,
        loading: true,
        error: ''
    },
    mounted() {
        fetch('admin_actions.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=get_subjects'
        })
        .then(r => r.json())
        .then(data => {
            if (data.success && data.subjects && data.subjects.length) {
                this.subjects = data.subjects;
                this.loading = false;
            } else {
                this.error = 'Нет предметов для отображения';
                this.loading = false;
            }
        })
        .catch(() => { this.error = 'Ошибка загрузки предметов'; this.loading = false; });
    },
    methods: {
        prev() {
            this.current = (this.current - 1 + this.subjects.length) % this.subjects.length;
        },
        next() {
            this.current = (this.current + 1) % this.subjects.length;
        },
        shortDesc(desc) {
            if (!desc) return '';
            return desc.length > 100 ? desc.substr(0, 100) + '...' : desc;
        },
        getImage(subject) {
            return subject.image_path && subject.image_path !== '' ? subject.image_path : 'https://placehold.co/554x424/cccccc/333333?text=Предмет';
        }
    },
    template: `
    <div v-if="loading" style="text-align:center;padding:60px 0;color:#aaa;">Загрузка...</div>
    <div v-else-if="error" style="text-align:center;padding:60px 0;color:#e74c3c;">{{ error }}</div>
    <div v-else class="subject-slider" style="position:relative;width:554px;height:424px;margin:0 auto;box-shadow:0 8px 32px rgba(0,0,0,0.10);border-radius:18px;overflow:hidden;background:#222;">
        <img :src="getImage(subjects[current])" :alt="subjects[current].name" style="width:100%;height:100%;object-fit:cover;display:block;">
        <div style="position:absolute;left:0;right:0;bottom:0;height:48%;background:linear-gradient(0deg,rgba(30,30,30,0.92) 60%,rgba(30,30,30,0.0) 100%);z-index:2;"></div>
        <div style="position:absolute;left:0;right:0;bottom:60px;padding:38px 32px 18px 32px;z-index:3;color:#fff;">
            <div style="font-size:1.5em;font-weight:700;line-height:1.2;margin-bottom:10px;">{{ subjects[current].name }}</div>
            <div style="font-size:1em;opacity:0.85;">{{ shortDesc(subjects[current].description) }}</div>
        </div>
        <button @click="prev" class="slider-arrow slider-arrow--left" aria-label="Назад" style="position:absolute;top:50%;left:18px;transform:translateY(-50%);background:rgba(30,30,30,0.55);border:none;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:4;transition:background 0.2s;"><svg width="22" height="22" viewBox="0 0 22 22" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M14 18L8 11L14 4" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        <button @click="next" class="slider-arrow slider-arrow--right" aria-label="Вперёд" style="position:absolute;top:50%;right:18px;transform:translateY(-50%);background:rgba(30,30,30,0.55);border:none;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:4;transition:background 0.2s;"><svg width="22" height="22" viewBox="0 0 22 22" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M8 4L14 11L8 18" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        <div style="position:absolute;bottom:18px;left:0;right:0;text-align:center;z-index:5;">
            <span v-for="(s,i) in subjects" :key="i" :style="{display:'inline-block',width:'10px',height:'10px',borderRadius:'50%',background:i===current?'#17B198':'#fff',opacity:i===current?1:0.4,margin:'0 4px',transition:'background 0.2s'}"></span>
        </div>
    </div>
    `
});
</script>