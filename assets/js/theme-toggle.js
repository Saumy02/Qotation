// Theme Toggle – reads localStorage, syncs to server for sales users
(function() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    applyTheme(savedTheme);

    function applyTheme(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
    }

    // Persist theme to server (sales users only) + localStorage
    function saveTheme(theme) {
        localStorage.setItem('theme', theme);
        applyTheme(theme);

        // Determine API base path (works from /sales/ or /admin/ subdirs)
        const depth = window.location.pathname.split('/').length - 2;
        const base = depth >= 2 ? '../' : './';
        fetch(base + 'api/save_theme.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ theme: theme })
        }).catch(function() {}); // silent – localStorage is the fallback
    }

    function initToggleButton() {
        const sidebarNav = document.querySelector('.sidebar .nav');
        if (!sidebarNav) { setTimeout(initToggleButton, 100); return; }

        const currentTheme = localStorage.getItem('theme') || 'light';

        const toggleLink = document.createElement('a');
        toggleLink.className = 'nav-link theme-toggle-link';
        toggleLink.href = 'javascript:void(0);';
        toggleLink.innerHTML = currentTheme === 'dark'
            ? '<i class="bi bi-sun-fill"></i> Light Mode'
            : '<i class="bi bi-moon-fill"></i> Dark Mode';
        toggleLink.setAttribute('aria-label', 'Toggle theme');

        const logoutLink = sidebarNav.querySelector('.nav-logout');
        if (logoutLink) {
            sidebarNav.insertBefore(toggleLink, logoutLink);
        } else {
            sidebarNav.appendChild(toggleLink);
        }

        toggleLink.addEventListener('click', function(e) {
            e.preventDefault();
            const cur = document.documentElement.getAttribute('data-theme') || 'light';
            const next = cur === 'dark' ? 'light' : 'dark';
            saveTheme(next);
            this.innerHTML = next === 'dark'
                ? '<i class="bi bi-sun-fill"></i> Light Mode'
                : '<i class="bi bi-moon-fill"></i> Dark Mode';
        });
    }

    // Expose setTheme globally for admin settings page
    window.setTheme = function(theme) { saveTheme(theme); };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initToggleButton);
    } else {
        initToggleButton();
    }
})();
