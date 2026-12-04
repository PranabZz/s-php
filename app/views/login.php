@layout('main', ['title' => 'Sign In - Sphp'])

<body class="relative bg-surface-light dark:bg-surface-dark min-h-screen flex flex-col justify-between text-neutral-900 dark:text-white font-sans antialiased overflow-hidden transition-colors duration-200 selection:bg-brand-600 selection:text-white">

    <!-- Top Brand Header -->
    <header class="relative z-10 w-full max-w-6xl mx-auto px-6 sm:px-10 py-6 flex items-center justify-between">
        <a href="/" class="inline-flex items-center gap-2.5">
            <img src="<?= asset('img/logo.png') ?>" class="w-8 h-8 object-contain" alt="Sphp">
            <span class="font-semibold text-base tracking-tight text-neutral-900 dark:text-white">Sphp</span>
        </a>

        @component('theme-toggle')
    </header>

    <!-- Centered Login Card -->
    <main class="relative z-10 flex-1 flex items-center justify-center px-4 pb-10">
        <div class="sphp-auth-card w-full max-w-[396px] rounded-[28px] border border-brand-200/60 dark:border-white/10 backdrop-blur-xl px-8 py-9">

            <div class="text-center mb-7">
                <h1 class="text-[22px] font-semibold tracking-tight text-neutral-900 dark:text-white mb-1.5">
                    Sign in with email
                </h1>
                <p class="text-[13px] leading-relaxed text-neutral-500 dark:text-neutral-400 max-w-[260px] mx-auto">
                    Enter your credentials to continue to your Sphp workspace.
                </p>
            </div>

            @component('toaster')

            <form action="/login" method="POST" class="space-y-3">
                <?php csrf(); ?>
                @component('input', [
                    'name' => 'email',
                    'type' => 'email',
                    'placeholder' => 'Email',
                    'icon' => 'mail',
                    'autocomplete' => 'email',
                    'required' => true,
                ])

                @component('input', [
                    'name' => 'password',
                    'type' => 'password',
                    'placeholder' => 'Password',
                    'icon' => 'lock',
                    'autocomplete' => 'current-password',
                    'required' => true,
                ])

                <div class="flex justify-end pt-0.5 pb-1.5">
                    <a href="/forgot-password" class="text-xs font-medium text-neutral-600 dark:text-neutral-400 hover:text-brand-600 dark:hover:text-brand-400 transition-colors">
                        Forgot password?
                    </a>
                </div>

                @component('button', [
                    'label' => 'Get Started',
                    'type' => 'submit',
                    'variant' => 'dark',
                    'full' => true,
                ])
            </form>

            <p class="mt-6 text-center text-xs text-neutral-500 dark:text-neutral-400">
                Don't have an account?
                <a href="/register" class="font-medium text-brand-600 dark:text-brand-400 hover:underline">
                    Sign up
                </a>
            </p>

        </div>
    </main>

    <div class="h-6"></div>
</body>
</html>
