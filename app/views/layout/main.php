<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <?php if (isset($title)): ?>
        <title><?= htmlspecialchars($title) ?></title>
    <?php endif; ?>
    <link rel="icon" type="image/png" href="<?= function_exists('asset') ? asset('img/logo.png') : '/img/logo.png' ?>">
    <link href="<?= function_exists('asset') ? asset('css/output.css') : '/css/output.css' ?>" rel="stylesheet">
    <link href="<?= function_exists('asset') ? asset('css/theme.css') : '/css/theme.css' ?>" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (typeof tailwind !== 'undefined') {
            tailwind.config = {
                darkMode: 'class',
                theme: {
                    extend: {
                        colors: {
                            brand: {
                                50: '#f5f3ff',
                                100: '#ede9fe',
                                200: '#ddd6fe',
                                300: '#c4b5fd',
                                400: '#a78bfa',
                                500: '#8b5cf6',
                                600: '#7c3aed',
                                700: '#6d28d9',
                                800: '#5b21b6',
                                900: '#4c1d95',
                                950: '#2e1065',
                            },
                            surface: {
                                light: '#ffffff',
                                dark: '#09080f',
                            },
                        },
                    },
                },
            };
        }
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body, .font-sans {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif !important;
        }
    </style>

    <script src="<?= function_exists('asset') ? asset('js/toaster.js') : '/js/toaster.js' ?>"></script>
    <script>
        // Shared handlers for S-PHP UI components (theme toggle + password eye toggle)
        document.addEventListener('click', (e) => {
            const themeBtn = e.target.closest('[data-theme-toggle]');
            if (themeBtn) {
                const isDark = document.documentElement.classList.toggle('dark');
                localStorage.setItem('theme', isDark ? 'dark' : 'light');
                if (window.__redrawHimalaya) window.__redrawHimalaya();
                return;
            }

            const pwdBtn = e.target.closest('[data-toggle-password]');
            if (pwdBtn) {
                const wrap = pwdBtn.closest('[data-password-wrap]');
                const input = wrap ? wrap.querySelector('input') : null;
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                const offIcon = pwdBtn.querySelector('[data-eye-off]');
                const onIcon = pwdBtn.querySelector('[data-eye-on]');
                if (offIcon) offIcon.classList.toggle('hidden', show);
                if (onIcon) onIcon.classList.toggle('hidden', !show);
                pwdBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            }
        });
    </script>
</head>
