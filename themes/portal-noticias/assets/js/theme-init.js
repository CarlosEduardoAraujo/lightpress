(function () {
    var root = document.documentElement;
    var saved = null;
    try {
        saved = localStorage.getItem('sr_theme');
    } catch (e) {
        saved = null;
    }

    var defaultMode = root.getAttribute('data-default-theme') || 'dark';
    var resolvedTheme = 'dark';

    if (saved === 'light' || saved === 'dark') {
        resolvedTheme = saved;
    } else if (defaultMode === 'light') {
        resolvedTheme = 'light';
    } else if (defaultMode === 'system') {
        try {
            resolvedTheme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
        } catch (e) {
            resolvedTheme = 'dark';
        }
    } else {
        resolvedTheme = 'dark';
    }

    if (resolvedTheme === 'light') {
        root.classList.remove('dark');
        root.setAttribute('data-theme', 'light');
    } else {
        root.classList.add('dark');
        root.setAttribute('data-theme', 'dark');
    }

    var gf = document.getElementById('gf-async');
    if (gf) {
        gf.addEventListener('load', function () { this.media = 'all'; });
        if (gf.sheet) { gf.media = 'all'; }
    }
})();
