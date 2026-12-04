@layout('main', ['title' => 'Sphp'])

<body class="relative bg-surface-light dark:bg-surface-dark text-neutral-900 dark:text-neutral-100 min-h-screen flex flex-col justify-between transition-colors duration-200 font-sans selection:bg-brand-600 selection:text-white overflow-x-hidden">

    <!-- Purple Himalayan Stippled Particle Canvas -->
    <div id="himalaya-wrap" aria-hidden="true" class="fixed inset-0 pointer-events-none z-0 overflow-hidden">
        <canvas id="himalaya-canvas" class="w-full h-full will-change-transform transition-transform duration-300 ease-out"></canvas>
    </div>

    <!-- Top Navigation -->
    <nav class="relative z-10 w-full max-w-6xl mx-auto px-6 sm:px-10 py-6 flex justify-between items-center">
        <a href="/" class="flex items-center gap-2.5 group">
            <img src="<?= asset('img/logo.png') ?>" class="w-8 h-8 object-contain" alt="Sphp">
            <span class="font-semibold text-base tracking-tight">Sphp</span>
        </a>

        <div class="flex items-center gap-5 text-sm">
            <?php if (!(isset($user) && $user)): ?>
            <a href="https://docs-delta-amber.vercel.app/" target="_blank" class="text-neutral-500 hover:text-brand-600 dark:hover:text-brand-400 transition-colors">
                Docs
            </a>
            <a href="https://github.com/pranabZz/S-PHP" target="_blank" class="text-neutral-500 hover:text-brand-600 dark:hover:text-brand-400 transition-colors">
                GitHub
            </a>
            <?php endif; ?>

            <?php if (isset($user) && $user): ?>
            <a href="/dashboard" class="font-medium text-neutral-800 dark:text-neutral-200 hover:text-brand-600 dark:hover:text-brand-400 transition-colors">
                <?= htmlspecialchars($user['name'] ?? $user['email']) ?>
            </a>
            <form action="/logout" method="POST" class="inline m-0">
                <?php csrf(); ?>
                <button type="submit" class="text-neutral-500 hover:text-brand-600 dark:hover:text-brand-400 transition-colors bg-transparent border-0 cursor-pointer p-0">
                    Sign Out
                </button>
            </form>
            <?php else: ?>
            <a href="/login" class="text-neutral-500 hover:text-brand-600 dark:hover:text-brand-400 transition-colors">
                Sign In
            </a>
            <?php endif; ?>

            @component('theme-toggle')
        </div>
    </nav>

    <!-- Open Hero (sits in the clear sky above the Himalayan ridges) -->
    <main class="relative z-10 w-full max-w-6xl mx-auto px-6 sm:px-10 flex-1 flex flex-col justify-between pt-8 sm:pt-14 pb-10">

        <section class="max-w-2xl">
            <h1 class="text-4xl sm:text-6xl font-semibold tracking-tight leading-[1.06] mb-6">
                Build fast.<br>
                <span class="bg-gradient-to-r from-brand-600 via-purple-600 to-indigo-500 dark:from-brand-400 dark:via-purple-400 dark:to-indigo-400 bg-clip-text text-transparent">Stay lightweight.</span>
            </h1>

            @component('button', [
                'label' => (isset($user) && $user) ? 'Open Dashboard' : 'Get Started',
                'href' => (isset($user) && $user) ? '/dashboard' : '/register',
                'variant' => 'primary',
                'pill' => true,
                'arrow' => true,
            ])
        </section>

        <!-- Breathing room so the Himalayan peaks stand clear -->
        <div class="h-36 sm:h-52"></div>

        <!-- Containerless Open Features Strip -->
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-10 gap-y-8 pt-6">

            <a href="https://docs-delta-amber.vercel.app/" target="_blank" class="group block">
                <div class="text-xs font-mono text-brand-600 dark:text-brand-400 mb-1.5">01</div>
                <h2 class="text-base font-semibold mb-1.5 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors inline-flex items-center gap-1.5">
                    <span>Documentation</span>
                    <span class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </h2>
                <p class="text-sm text-neutral-600 dark:text-neutral-400 leading-relaxed">
                    Routing, controllers, auth middleware, and project architecture.
                </p>
            </a>

            <div onclick="copyCli()" class="group cursor-pointer">
                <div class="text-xs font-mono text-brand-600 dark:text-brand-400 mb-1.5">02</div>
                <h2 class="text-base font-semibold mb-1.5 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors inline-flex items-center gap-1.5">
                    <span id="cli-title">Live Dev CLI</span>
                    <span class="font-mono text-xs font-normal text-neutral-400">php do up</span>
                </h2>
                <p class="text-sm text-neutral-600 dark:text-neutral-400 leading-relaxed">
                    Server, queue worker, live logs, and resource usage in one terminal view.
                </p>
            </div>

            <div>
                <div class="text-xs font-mono text-brand-600 dark:text-brand-400 mb-1.5">03</div>
                <h2 class="text-base font-semibold mb-1.5 inline-flex items-center gap-2">
                    <span>Queues &amp; Workers</span>
                    <span class="font-mono text-xs font-normal text-neutral-400">php do work</span>
                </h2>
                <p class="text-sm text-neutral-600 dark:text-neutral-400 leading-relaxed">
                    DB-backed jobs with atomic locking, retries, backoff, and failed-job logs.
                </p>
            </div>

            <a href="https://github.com/pranabZz/S-PHP" target="_blank" class="group block">
                <div class="text-xs font-mono text-brand-600 dark:text-brand-400 mb-1.5">04</div>
                <h2 class="text-base font-semibold mb-1.5 group-hover:text-brand-600 dark:group-hover:text-brand-400 transition-colors inline-flex items-center gap-1.5">
                    <span>Multi-Database</span>
                    @component('badge', ['label' => strtoupper(env('DB_CONNECTION', 'sqlite'))])
                </h2>
                <p class="text-sm text-neutral-600 dark:text-neutral-400 leading-relaxed">
                    Zero-config SQLite ready instantly, with MySQL and PostgreSQL drivers built in.
                </p>
            </a>

        </section>

    </main>

    <!-- Minimal Footer -->
    <footer class="relative z-10 w-full max-w-6xl mx-auto px-6 sm:px-10 py-6 flex flex-col sm:flex-row justify-between items-center gap-2 text-xs text-neutral-500">
        <span class="font-mono">app/views/welcome.php</span>
        <a href="https://vertexnp.com" target="_blank" rel="noopener noreferrer"
            class="hover:text-brand-600 dark:hover:text-brand-400 transition-colors">
            Powered by <span class="font-semibold text-neutral-800 dark:text-neutral-200">vertexnp</span>
        </a>
    </footer>

    @component('toaster')
    <script src="<?= asset('js/himalaya.js') ?>"></script>
    <script>
        function copyCli() {
            navigator.clipboard.writeText('php do up').then(() => {
                if (window.toast) window.toast.success('Copied "php do up" to clipboard');
            });
        }
    </script>
</body>
</html>
