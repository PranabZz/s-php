<?php
$userName = $user['name'] ?? $_SESSION['user']['name'] ?? 'User';
$userEmail = $user['email'] ?? $_SESSION['user']['email'] ?? '';
$initial = strtoupper(substr($userName, 0, 1));
?>
<div class="max-w-2xl space-y-10">

    <!-- Header -->
    <div>
        <h1 class="text-xl font-semibold tracking-tight text-neutral-900 dark:text-white">Profile Settings</h1>
        <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-1">Manage your account details and password.</p>
    </div>

    <!-- Profile Information -->
    <section class="space-y-5 pb-8 border-b border-neutral-200/80 dark:border-white/[0.08]">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3.5 min-w-0">
                <div class="w-12 h-12 rounded-full bg-brand-600 text-white flex items-center justify-center text-base font-semibold shrink-0">
                    <?= $initial ?>
                </div>
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-neutral-900 dark:text-white truncate"><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="text-xs text-neutral-500 dark:text-neutral-400 truncate"><?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            </div>
            <?php if (empty($user['verified'])): ?>
                <form action="/verify-email/resend" method="POST" class="shrink-0 m-0">
                    <?php csrf(); ?>
                    <?= component('button', [
                        'label' => 'Verify Email',
                        'type' => 'submit',
                        'variant' => 'secondary',
                        'size' => 'sm',
                    ]) ?>
                </form>
            <?php endif; ?>
        </div>

        <form action="/settings/profile" method="POST" class="space-y-4">
            <?php csrf(); ?>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <?= component('input', [
                    'name' => 'name',
                    'label' => 'Full name',
                    'type' => 'text',
                    'icon' => 'user',
                    'value' => $userName,
                    'placeholder' => 'Full name',
                    'autocomplete' => 'name',
                    'required' => true,
                ]) ?>

                <?= component('input', [
                    'name' => 'email',
                    'label' => 'Email address',
                    'type' => 'email',
                    'icon' => 'mail',
                    'value' => $userEmail,
                    'placeholder' => 'Email',
                    'autocomplete' => 'email',
                    'required' => true,
                ]) ?>
            </div>

            <div class="pt-1">
                <?= component('button', [
                    'label' => 'Save Changes',
                    'type' => 'submit',
                    'variant' => 'primary',
                    'size' => 'sm',
                ]) ?>
            </div>
        </form>
    </section>

    <!-- Update Password -->
    <section class="space-y-4 pb-8 border-b border-neutral-200/80 dark:border-white/[0.08]">
        <div>
            <h2 class="text-sm font-semibold text-neutral-900 dark:text-white">Reset Password</h2>
            <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-0.5">Use a strong password of at least 6 characters.</p>
        </div>

        <form action="/settings/password" method="POST" class="space-y-4 max-w-md">
            <?php csrf(); ?>

            <?= component('input', [
                'name' => 'current_password',
                'label' => 'Current password',
                'type' => 'password',
                'icon' => 'lock',
                'placeholder' => 'Current password',
                'autocomplete' => 'current-password',
                'required' => true,
            ]) ?>

            <?= component('input', [
                'name' => 'new_password',
                'label' => 'New password',
                'type' => 'password',
                'icon' => 'lock',
                'placeholder' => 'New password',
                'autocomplete' => 'new-password',
                'required' => true,
            ]) ?>

            <?= component('input', [
                'name' => 'confirm_password',
                'label' => 'Confirm new password',
                'type' => 'password',
                'icon' => 'lock',
                'placeholder' => 'Confirm new password',
                'autocomplete' => 'new-password',
                'required' => true,
            ]) ?>

            <div class="pt-1">
                <?= component('button', [
                    'label' => 'Update Password',
                    'type' => 'submit',
                    'variant' => 'dark',
                    'size' => 'sm',
                ]) ?>
            </div>
        </form>
    </section>

    <!-- Delete Account -->
    <section class="space-y-4">
        <div>
            <h2 class="text-sm font-semibold text-red-600 dark:text-red-400">Delete Account</h2>
            <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-0.5">Permanently remove your account and sign out. Enter your password to confirm.</p>
        </div>

        <form action="/settings/delete" method="POST" class="flex flex-col sm:flex-row sm:items-end gap-3 max-w-md" onsubmit="return confirm('Permanently delete your account? This cannot be undone.');">
            <?php csrf(); ?>
            <div class="flex-1">
                <?= component('input', [
                    'name' => 'password',
                    'id' => 'delete_password',
                    'type' => 'password',
                    'icon' => 'lock',
                    'placeholder' => 'Confirm password',
                    'autocomplete' => 'current-password',
                    'required' => true,
                ]) ?>
            </div>
            <?= component('button', [
                'label' => 'Delete Account',
                'type' => 'submit',
                'variant' => 'danger',
                'size' => 'md',
                'class' => 'border border-red-200 dark:border-red-900/60 shrink-0',
            ]) ?>
        </form>
    </section>

</div>
