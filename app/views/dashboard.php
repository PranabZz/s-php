@layout('main', ['title' => (isset($section) && $section === 'settings') ? 'Profile Settings - Sphp' : 'Dashboard - Sphp'])

<?php
$section = $section ?? 'dashboard';
$userName = $user['name'] ?? $_SESSION['user']['name'] ?? $_SESSION['name'] ?? 'User';
$userEmail = $user['email'] ?? $_SESSION['user']['email'] ?? $_SESSION['email'] ?? '';
$firstName = explode(' ', trim($userName))[0] ?: 'User';
$initial = strtoupper(substr($userName, 0, 1));
?>

<body class="bg-[#f3f3f6] dark:bg-[#0a0a0d] text-neutral-900 dark:text-neutral-100 h-screen flex overflow-hidden font-sans antialiased selection:bg-brand-600 selection:text-white">

    <!-- Left Sidebar -->
    <aside class="hidden md:flex w-64 shrink-0 flex-col justify-between px-3.5 py-4 select-none">

        <div class="space-y-5 overflow-y-auto">
            <!-- Brand Header -->
            <a href="/" class="flex items-center justify-between px-2 py-1 rounded-lg hover:bg-neutral-200/60 dark:hover:bg-white/[0.05] transition-colors">
                <span class="flex items-center gap-2.5">
                    <img src="<?= asset('img/logo.png') ?>" class="w-6 h-6 object-contain" alt="Sphp">
                    <span class="font-semibold text-[15px] tracking-tight text-neutral-900 dark:text-white">Sphp</span>
                </span>
                <svg class="w-3.5 h-3.5 text-neutral-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                </svg>
            </a>

            <!-- Top Quick Links -->
            <nav class="space-y-0.5 text-[13px]">
                <a href="/" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-neutral-600 dark:text-neutral-400 hover:bg-neutral-200/60 dark:hover:bg-white/[0.06] hover:text-neutral-900 dark:hover:text-white transition-colors">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    <span>Home</span>
                </a>
                <button type="button" id="sidebar-agent-btn" class="w-full flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-neutral-600 dark:text-neutral-400 hover:bg-neutral-200/60 dark:hover:bg-white/[0.06] hover:text-neutral-900 dark:hover:text-white transition-colors cursor-pointer bg-transparent border-0 text-left">
                    <svg class="w-4 h-4 shrink-0 text-brand-500" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                    </svg>
                    <span>Agent</span>
                </button>
            </nav>

            <!-- Workspace Section -->
            <div class="space-y-1">
                <p class="px-2.5 text-[10px] font-semibold uppercase tracking-wider text-neutral-400 dark:text-neutral-500">Workspace</p>
                <nav class="space-y-0.5 text-[13px]">
                    <a href="/dashboard" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition-colors <?= $section === 'dashboard' ? 'font-medium bg-neutral-200/80 dark:bg-white/[0.09] text-neutral-900 dark:text-white' : 'text-neutral-600 dark:text-neutral-400 hover:bg-neutral-200/60 dark:hover:bg-white/[0.06] hover:text-neutral-900 dark:hover:text-white' ?>">
                        <svg class="w-4 h-4 shrink-0 <?= $section === 'dashboard' ? 'text-brand-600 dark:text-brand-400' : '' ?>" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z" />
                        </svg>
                        <span>Dashboard</span>
                    </a>
                    <a href="/settings" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg transition-colors <?= $section === 'settings' ? 'font-medium bg-neutral-200/80 dark:bg-white/[0.09] text-neutral-900 dark:text-white' : 'text-neutral-600 dark:text-neutral-400 hover:bg-neutral-200/60 dark:hover:bg-white/[0.06] hover:text-neutral-900 dark:hover:text-white' ?>">
                        <svg class="w-4 h-4 shrink-0 <?= $section === 'settings' ? 'text-brand-600 dark:text-brand-400' : '' ?>" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Profile Settings</span>
                    </a>
                    <a href="https://docs-delta-amber.vercel.app/" target="_blank" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-neutral-600 dark:text-neutral-400 hover:bg-neutral-200/60 dark:hover:bg-white/[0.06] hover:text-neutral-900 dark:hover:text-white transition-colors">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Docs</span>
                    </a>
                    <a href="https://github.com/pranabZz/S-PHP" target="_blank" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-neutral-600 dark:text-neutral-400 hover:bg-neutral-200/60 dark:hover:bg-white/[0.06] hover:text-neutral-900 dark:hover:text-white transition-colors">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                        </svg>
                        <span>Repository</span>
                    </a>
                </nav>
            </div>
        </div>

        <!-- Bottom Sidebar: Spacious User Card + Dropdown -->
        <div class="relative pt-3" id="user-menu-wrap">
            <!-- Popover Menu (opens upward) -->
            <div id="user-menu-popover" class="hidden absolute bottom-full left-0 right-0 mb-2 p-1.5 rounded-2xl bg-white dark:bg-[#16161d] border border-neutral-200/90 dark:border-white/10 shadow-[0_12px_32px_-8px_rgba(15,23,42,0.18)] dark:shadow-[0_16px_40px_-8px_rgba(0,0,0,0.7)] z-30 space-y-0.5">
                <a href="/settings" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-neutral-700 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-white/[0.07] transition-colors">
                    <svg class="w-4 h-4 shrink-0 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    <span>Profile Settings</span>
                </a>
                <form action="/logout" method="POST" class="m-0">
                    <?php csrf(); ?>
                    <button type="submit" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-red-600 dark:text-red-400 hover:bg-red-500/10 transition-colors cursor-pointer bg-transparent border-0 text-left">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                        <span>Log out</span>
                    </button>
                </form>
            </div>

            <button type="button" id="user-menu-btn" aria-expanded="false" class="w-full flex items-center gap-3 px-3 py-2.5 rounded-2xl bg-white dark:bg-[#141419] border border-neutral-200/90 dark:border-white/[0.09] hover:border-neutral-300 dark:hover:border-white/20 shadow-[0_1px_3px_rgba(15,23,42,0.05)] transition-colors cursor-pointer text-left">
                <div class="w-10 h-10 rounded-full bg-brand-600 text-white flex items-center justify-center text-sm font-semibold shrink-0">
                    <?= $initial ?>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold leading-snug text-neutral-900 dark:text-white truncate"><?= htmlspecialchars($userName) ?></p>
                    <?php if (!empty($userEmail)): ?>
                        <p class="text-xs leading-snug text-neutral-500 dark:text-neutral-400 truncate mt-0.5"><?= htmlspecialchars($userEmail) ?></p>
                    <?php endif; ?>
                </div>
                <svg id="user-menu-chevron" class="w-4 h-4 text-neutral-500 dark:text-neutral-400 shrink-0 transition-transform duration-150" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                </svg>
            </button>
        </div>

    </aside>

    <!-- Framed Workspace Shell (Center Pane + Right Agent Pane) -->
    <div class="flex-1 md:my-2 md:mr-2 md:rounded-2xl bg-white dark:bg-[#111115] md:border border-neutral-200/80 dark:border-white/[0.08] flex min-w-0 overflow-hidden shadow-sm">

        <!-- Center Workspace Column -->
        <div class="flex-1 flex flex-col min-w-0">

            <!-- Center Top Bar -->
            <header class="h-14 shrink-0 border-b border-neutral-200/80 dark:border-white/[0.07] px-5 flex items-center justify-between gap-4">
                <!-- Left Breadcrumb -->
                <div class="flex items-center gap-2 text-xs min-w-0">
                    <a href="/" class="md:hidden inline-flex items-center mr-1">
                        <img src="<?= asset('img/logo.png') ?>" class="w-6 h-6 object-contain" alt="Sphp">
                    </a>
                    <span class="text-neutral-400 dark:text-neutral-500 hidden sm:inline">Workspace</span>
                    <span class="text-neutral-300 dark:text-neutral-700 hidden sm:inline">&middot;</span>
                    <span class="font-medium text-neutral-900 dark:text-white truncate"><?= $section === 'settings' ? 'Profile Settings' : 'Dashboard' ?></span>
                </div>

                <!-- Center Search Bar -->
                <label class="flex items-center justify-between h-8 w-full max-w-xs px-2.5 rounded-lg bg-neutral-100/90 dark:bg-white/[0.05] border border-neutral-200/80 dark:border-white/[0.08] focus-within:border-brand-500/60 transition-colors">
                    <span class="flex items-center gap-2 flex-1 min-w-0">
                        <svg class="w-3.5 h-3.5 text-neutral-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input id="cmd-search" type="text" placeholder="Search..." class="w-full bg-transparent text-xs text-neutral-900 dark:text-white placeholder-neutral-400 dark:placeholder-neutral-500 focus:outline-none">
                    </span>
                    <kbd class="hidden sm:inline-flex items-center px-1.5 py-0.5 text-[10px] font-mono text-neutral-500 dark:text-neutral-400 bg-white dark:bg-white/[0.07] rounded border border-neutral-200/80 dark:border-white/10">⌘K</kbd>
                </label>

                <!-- Right Subtle Utility Icons -->
                <div class="flex items-center gap-2">
                    <a href="https://docs-delta-amber.vercel.app/" target="_blank" class="hidden sm:inline text-xs text-neutral-500 hover:text-neutral-900 dark:hover:text-white transition-colors mr-1">
                        Need help?
                    </a>

                    <button type="button" aria-label="Notifications" class="relative p-1.5 rounded-lg border border-neutral-200/80 dark:border-white/[0.08] text-neutral-500 hover:text-neutral-900 dark:hover:text-white transition-colors cursor-pointer bg-transparent">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        <span class="absolute top-1 right-1 w-1.5 h-1.5 rounded-full bg-brand-500"></span>
                    </button>

                    <div class="rounded-lg border border-neutral-200/80 dark:border-white/[0.08]">
                        @component('theme-toggle')
                    </div>

                    <button type="button" id="topbar-agent-open" title="Open Agent" class="hidden items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-neutral-200/80 dark:border-white/[0.08] text-xs font-medium text-neutral-600 dark:text-neutral-300 hover:border-brand-500/60 hover:text-brand-600 dark:hover:text-brand-400 transition-colors cursor-pointer bg-transparent">
                        <svg class="w-3.5 h-3.5 text-brand-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                        </svg>
                        <span>Agent</span>
                    </button>
                </div>
            </header>

            <!-- Center Workspace Body -->
            <main class="flex-1 overflow-y-auto p-6">
                @component('toaster')

                <?php if ($section === 'settings'): ?>
                    @component('settings-panel', ['user' => $user])
                <?php endif; ?>
            </main>

        </div>

        <!-- Right Agent Panel -->
        <aside id="agent-panel" class="flex w-[320px] xl:w-[350px] shrink-0 flex-col border-l border-neutral-200/80 dark:border-white/[0.07] bg-neutral-50/60 dark:bg-[#0e0e12]">

            <!-- Agent Top Header -->
            <div class="h-14 shrink-0 border-b border-neutral-200/80 dark:border-white/[0.07] px-4 flex items-center justify-between">
                <span class="text-xs font-medium text-neutral-800 dark:text-neutral-200">Agent</span>
                <div class="flex items-center gap-1.5">
                    <button type="button" id="agent-reset" title="New conversation" class="p-1.5 rounded-lg border border-neutral-200/80 dark:border-white/[0.08] text-neutral-500 hover:text-neutral-900 dark:hover:text-white transition-colors cursor-pointer bg-transparent">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                        </svg>
                    </button>
                    <button type="button" id="agent-close" title="Close Agent" aria-label="Close Agent" class="p-1.5 rounded-lg border border-neutral-200/80 dark:border-white/[0.08] text-neutral-500 hover:text-neutral-900 dark:hover:text-white transition-colors cursor-pointer bg-transparent">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Agent Content Area -->
            <div class="flex-1 overflow-y-auto px-5 py-6 flex flex-col">

                <!-- Initial Empty State -->
                <div id="agent-empty" class="my-auto flex flex-col items-center text-center">
                    <div class="w-11 h-11 rounded-full bg-brand-500/15 dark:bg-brand-500/15 border border-brand-500/25 flex items-center justify-center text-brand-600 dark:text-brand-400 shadow-[0_0_28px_rgba(139,92,246,0.28)] mb-4">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 2l2.1 7.9L22 12l-7.9 2.1L12 22l-2.1-7.9L2 12l7.9-2.1L12 2z" />
                        </svg>
                    </div>
                    <h2 id="agent-greeting" class="text-[15px] font-semibold tracking-tight text-neutral-900 dark:text-white">
                        Good morning, <?= htmlspecialchars($firstName) ?>
                    </h2>
                    <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-1 mb-5">
                        You can ask me anything about Sphp.
                    </p>

                    <!-- Quick Prompt Pills -->
                    <div class="flex flex-wrap justify-center gap-2 max-w-[290px]">
                        <button type="button" data-prompt="How do queues and workers work?" class="px-2.5 py-1.5 rounded-lg text-[11px] text-neutral-700 dark:text-neutral-300 bg-white dark:bg-white/[0.04] hover:bg-neutral-100 dark:hover:bg-white/[0.08] border border-neutral-200/80 dark:border-white/[0.08] transition-colors cursor-pointer">
                            How do queues work?
                        </button>
                        <button type="button" data-prompt="Create a new job class" class="px-2.5 py-1.5 rounded-lg text-[11px] text-neutral-700 dark:text-neutral-300 bg-white dark:bg-white/[0.04] hover:bg-neutral-100 dark:hover:bg-white/[0.08] border border-neutral-200/80 dark:border-white/[0.08] transition-colors cursor-pointer">
                            Create a job
                        </button>
                        <button type="button" data-prompt="Check database setup" class="px-2.5 py-1.5 rounded-lg text-[11px] text-neutral-700 dark:text-neutral-300 bg-white dark:bg-white/[0.04] hover:bg-neutral-100 dark:hover:bg-white/[0.08] border border-neutral-200/80 dark:border-white/[0.08] transition-colors cursor-pointer">
                            Database setup
                        </button>
                        <button type="button" data-prompt="Add a new route and controller" class="px-2.5 py-1.5 rounded-lg text-[11px] text-neutral-700 dark:text-neutral-300 bg-white dark:bg-white/[0.04] hover:bg-neutral-100 dark:hover:bg-white/[0.08] border border-neutral-200/80 dark:border-white/[0.08] transition-colors cursor-pointer">
                            Add a route
                        </button>
                    </div>
                </div>

                <!-- Live Messages Container -->
                <div id="agent-messages" class="hidden space-y-3 text-xs"></div>

            </div>

            <!-- Agent Composer Box -->
            <form id="agent-form" class="p-3.5 shrink-0">
                <div class="rounded-2xl bg-white dark:bg-[#16161c] border border-neutral-200/90 dark:border-white/[0.09] focus-within:border-brand-500/60 p-3 flex flex-col justify-between min-h-[100px] transition-colors shadow-sm">
                    <textarea
                        id="agent-input"
                        rows="2"
                        placeholder="How can I help you today?"
                        class="w-full resize-none bg-transparent text-[13px] text-neutral-900 dark:text-white placeholder-neutral-400 dark:placeholder-neutral-500 focus:outline-none"
                    ></textarea>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" aria-label="Attach" class="w-7 h-7 rounded-lg text-neutral-400 hover:text-neutral-700 dark:hover:text-white hover:bg-neutral-100 dark:hover:bg-white/[0.07] flex items-center justify-center transition-colors cursor-pointer bg-transparent border-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                        </button>
                        <button type="submit" aria-label="Send" class="w-7 h-7 rounded-lg bg-brand-600 hover:bg-brand-500 text-white flex items-center justify-center transition-colors cursor-pointer border-0 shadow-sm">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                            </svg>
                        </button>
                    </div>
                </div>
            </form>

        </aside>

    </div>

    <script>
        // User profile card dropdown
        const userMenuWrap = document.getElementById('user-menu-wrap');
        const userMenuBtn = document.getElementById('user-menu-btn');
        const userMenuPopover = document.getElementById('user-menu-popover');
        const userMenuChevron = document.getElementById('user-menu-chevron');

        function setUserMenu(open) {
            userMenuPopover.classList.toggle('hidden', !open);
            userMenuBtn.setAttribute('aria-expanded', String(open));
            userMenuChevron.classList.toggle('rotate-180', open);
        }

        userMenuBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            setUserMenu(userMenuPopover.classList.contains('hidden'));
        });

        document.addEventListener('click', (e) => {
            if (userMenuWrap && !userMenuWrap.contains(e.target)) {
                setUserMenu(false);
            }
        });

        // Dynamic time-of-day greeting
        (function () {
            const h = new Date().getHours();
            const part = h < 12 ? 'Good morning' : (h < 18 ? 'Good afternoon' : 'Good evening');
            const el = document.getElementById('agent-greeting');
            if (el) el.textContent = part + ', ' + <?= json_encode($firstName, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        })();

        // Cmd/Ctrl+K focuses search
        document.addEventListener('keydown', (e) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                document.getElementById('cmd-search')?.focus();
            }
        });

        // Agent panel open/close state
        const agentPanel = document.getElementById('agent-panel');
        const topbarAgentOpen = document.getElementById('topbar-agent-open');
        const agentEmpty = document.getElementById('agent-empty');
        const agentMessages = document.getElementById('agent-messages');
        const agentForm = document.getElementById('agent-form');
        const agentInput = document.getElementById('agent-input');

        let isAgentOpen = localStorage.agentOpen !== undefined
            ? localStorage.agentOpen === 'true'
            : window.innerWidth >= 1024;

        function setAgentOpen(open, focusInput = false) {
            isAgentOpen = open;
            localStorage.agentOpen = String(open);
            agentPanel.classList.toggle('hidden', !open);
            agentPanel.classList.toggle('flex', open);
            topbarAgentOpen.classList.toggle('hidden', open);
            topbarAgentOpen.classList.toggle('inline-flex', !open);
            if (open && focusInput) {
                agentInput.focus();
            }
        }

        setAgentOpen(isAgentOpen);

        document.getElementById('sidebar-agent-btn')?.addEventListener('click', () => setAgentOpen(!isAgentOpen, true));
        topbarAgentOpen?.addEventListener('click', () => setAgentOpen(true, true));
        document.getElementById('agent-close')?.addEventListener('click', () => setAgentOpen(false));

        document.getElementById('agent-reset')?.addEventListener('click', () => {
            agentMessages.innerHTML = '';
            agentMessages.classList.add('hidden');
            agentEmpty.classList.remove('hidden');
            agentInput.value = '';
            agentInput.focus();
        });

        document.querySelectorAll('[data-prompt]').forEach((btn) => {
            btn.addEventListener('click', () => {
                agentInput.value = btn.getAttribute('data-prompt') || '';
                agentInput.focus();
            });
        });

        function submitAgentPrompt() {
            const text = agentInput.value.trim();
            if (!text) return;
            agentEmpty.classList.add('hidden');
            agentMessages.classList.remove('hidden');

            const userBubble = document.createElement('div');
            userBubble.className = 'ml-8 px-3 py-2 rounded-xl bg-brand-600 text-white leading-relaxed';
            userBubble.textContent = text;
            agentMessages.appendChild(userBubble);

            const replyBubble = document.createElement('div');
            replyBubble.className = 'mr-6 px-3 py-2 rounded-xl bg-white dark:bg-white/[0.06] border border-neutral-200/80 dark:border-white/[0.08] text-neutral-700 dark:text-neutral-300 leading-relaxed';
            replyBubble.textContent = 'Agent endpoint not connected yet — wire /api/agent to handle prompts here.';
            agentMessages.appendChild(replyBubble);

            agentInput.value = '';
            agentMessages.parentElement.scrollTop = agentMessages.parentElement.scrollHeight;
        }

        agentForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitAgentPrompt();
        });

        agentInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                submitAgentPrompt();
            }
        });
    </script>
</body>
</html>
