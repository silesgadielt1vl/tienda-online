/**
 * Modo claro / oscuro global para TuTienda (Portal público, Mi Cuenta, PagoSim y Backoffice).
 * Persiste en localStorage bajo la clave "tutienda_theme" sin parpadeo al recargar.
 */
(function () {
    var KEY = 'tutienda_theme';

    function getSaved() {
        try {
            var v = localStorage.getItem(KEY);
            return v === 'dark' ? 'dark' : 'light';
        } catch (e) {
            return 'light';
        }
    }

    function applyTheme(theme, persist) {
        var isDark = (theme === 'dark');
        document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
        if (persist) {
            try { localStorage.setItem(KEY, isDark ? 'dark' : 'light'); } catch (e) {}
        }
        var btns = document.querySelectorAll('.theme-toggle-btn');
        for (var i = 0; i < btns.length; i++) {
            btns[i].setAttribute('aria-pressed', isDark ? 'true' : 'false');
            btns[i].setAttribute('title', isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
        }
    }

    // Aplicar de inmediato antes del primer pintado
    applyTheme(getSaved(), false);

    window.toggleTheme = function () {
        var current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        applyTheme(current === 'dark' ? 'light' : 'dark', true);
    };

    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(getSaved(), false);
        document.addEventListener('click', function (ev) {
            var btn = ev.target.closest ? ev.target.closest('.theme-toggle-btn') : null;
            if (!btn) return;
            window.toggleTheme();
        });
    });
})();
