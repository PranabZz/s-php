@layout('main', ['title' => 'Reset Password - Sphp'])

<body class="relative bg-surface-light dark:bg-surface-dark min-h-screen flex flex-col justify-between text-neutral-900 dark:text-white font-sans antialiased overflow-hidden transition-colors duration-200 selection:bg-brand-600 selection:text-white">

    <header class="relative z-10 w-full max-w-6xl mx-auto px-6 sm:px-10 py-6 flex items-center justify-between">
        <a href="/" class="inline-flex items-center gap-2.5">
            <img src="<?= asset('img/logo.png') ?>" class="w-8 h-8 object-contain" alt="Sphp">
            <span class="font-semibold text-base tracking-tight text-neutral-900 dark:text-white">Sphp</span>
        </a>

        @component('theme-toggle')
    </header>

    <main class="relative z-10 flex-1 flex items-center justify-center px-4 pb-10">
        <div class="sphp-auth-card w-full max-w-[396px] rounded-[28px] border border-brand-200/60 dark:border-white/10 backdrop-blur-xl px-8 py-9">

            <div class="text-center mb-7">
                <h1 class="text-[22px] font-semibold tracking-tight text-neutral-900 dark:text-white mb-1.5">
                    Set new password
                </h1>
                <p class="text-[13px] leading-relaxed text-neutral-500 dark:text-neutral-400 max-w-[260px] mx-auto">
                    Choose a new password for your Sphp account.
                </p>
            </div>

            @component('toaster')

            <form action="/reset-password" method="POST" class="space-y-3">
                <?php csrf(); ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars((string) ($token ?? ''), ENT_QUOTES, 'UTF-8') ?>">

                @component('input', [
                    'name' => 'email',
                    'type' => 'email',
                    'value' => (string) ($email ?? ''),
                    'placeholder' => 'Email',
                    'icon' => 'mail',
                    'autocomplete' => 'email',
                    'required' => true,
                ])

                @component('input', [
                    'name' => 'password',
                    'type' => 'password',
                    'placeholder' => 'New password',
                    'icon' => 'lock',
                    'autocomplete' => 'new-password',
                    'required' => true,
                ])

                @component('input', [
                    'name' => 'password_confirmation',
                    'type' => 'password',
                    'placeholder' => 'Confirm new password',
                    'icon' => 'lock',
                    'autocomplete' => 'new-password',
                    'required' => true,
                ])

                <div class="pt-2">
                    @component('button', [
                        'label' => 'Reset Password',
                        'type' => 'submit',
                        'variant' => 'dark',
                        'full' => true,
                    ])
                </div>
            </form>

            <p class="mt-6 text-center text-xs text-neutral-500 dark:text-neutral-400">
                <a href="/login" class="font-medium text-brand-600 dark:text-brand-400 hover:underline">
                    Back to sign in
                </a>
            </p>

        </div>
    </main>

    <div class="h-6"></div>
</body>
</html>
