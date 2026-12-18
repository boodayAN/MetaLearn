        <!-- ==================== FOOTER ==================== -->
        <footer class="site-footer-bottom">
             <div class="container footer-container">
                <div class="footer-column about-column">
                    <h2>MetaLearn</h2>
                    <p>© 2025 MetaLearn. Платформа для быстрого и качественного обучения.</p>
                 </div>
                 <div class="footer-column links-column">
                     <h3>Полезные ссылки</h3>
                     <ul>
                         <li><a href="index.php?content=about.php">О нас</a></li>
                         <?php $taskLink = isset($_SESSION['user_id']) ? 'index.php?content=zadaniya.php' : 'register.php'; ?>
                         <?php $achieveLink = isset($_SESSION['user_id']) ? 'index.php?content=achievements.php' : 'register.php'; ?>
                         <li><a href="<?= $taskLink ?>">Задания</a></li>
                         <li><a href="<?= $achieveLink ?>">Достижения</a></li>
                     </ul>
                 </div>
                 <div class="footer-column contact-column">
                     <h3>Контактная информация</h3>
                     <p>Email: <a href="mailto:artemantsybor@mail.ru">artemantsybor@mail.ru</a></p>
                     <p>Телефон: <a href="tel:+79951350335">+7 (995) 145-03-35</a></p>
                 </div>
                 <div class="footer-column social-column">
                     <h3>Социальные сети</h3>
                     <div class="social-icons">
                        <!-- Замените src на ваши реальные пути к иконкам -->
                         <a href="https://t.me/ddujop" target="_blank" rel="noopener noreferrer"><img src="images/tg.png" alt="Telegram"></a>
                         <a href="https://vk.com/artemanc" target="_blank" rel="noopener noreferrer"><img src="images/vk.png" alt="Vk"></a>
                     </div>
                 </div>
             </div>
             <div class="footer-copyright">
                 <div class="container">
                    <p>Все права защищены.</p>
                 </div>
             </div>
        </footer>

    </div> <!-- /.page-wrapper закрывается здесь -->

    <a href="#" id="scroll-top-btn" class="scroll-top-btn" title="Наверх">↑</a>

    <!-- Сюда можно подключить JS файлы, если они нужны -->
    <script src="main.js"></script>

</body>
</html>