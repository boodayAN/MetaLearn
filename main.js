document.addEventListener('DOMContentLoaded', () => {
    // Theme toggle
    const themeButtons = document.querySelectorAll('[data-theme-toggle]');
    const body = document.body;
    const themeText = document.getElementById('theme-toggle-text');

    const applyTheme = (theme) => {
        if (theme === 'dark') {
            body.classList.add('dark-mode');
            if (themeText) themeText.textContent = 'Дневная';
        } else {
            body.classList.remove('dark-mode');
            if (themeText) themeText.textContent = 'Ночная';
        }
    };

    // Apply saved theme on load
    const savedTheme = localStorage.getItem('theme') || 'light';
    applyTheme(savedTheme);

    themeButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const currentTheme = body.classList.contains('dark-mode') ? 'dark' : 'light';
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            localStorage.setItem('theme', newTheme);
            applyTheme(newTheme);
        });
    });

    // Scroll to top button
    const scrollTopBtn = document.getElementById('scroll-top-btn');

    window.addEventListener('scroll', () => {
        if (window.scrollY > 300) {
            scrollTopBtn.classList.add('show');
        } else {
            scrollTopBtn.classList.remove('show');
        }
    });

    if (scrollTopBtn) {
        scrollTopBtn.addEventListener('click', (e) => {
            e.preventDefault();
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });
    }

    // Redirect guest users to register on lesson icon clicks
    if (body.classList.contains('guest')) {
        document.querySelectorAll('.subject-card-link, .step-item a, .feature-block a').forEach(el => {
            el.addEventListener('click', (e) => {
                e.preventDefault();
                window.location.href = 'register.php';
            });
        });
    }
}); 