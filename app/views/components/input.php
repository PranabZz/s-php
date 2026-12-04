<?php
/**
 * Reusable Input Component
 * Props: name, type (text|email|password), placeholder, icon (mail|lock|user|null),
 *        required (bool), value, autocomplete, id, label
 */
$name = (string) ($name ?? '');
$type = (string) ($type ?? 'text');
$id = (string) ($id ?? $name);
$placeholder = (string) ($placeholder ?? '');
$value = (string) ($value ?? '');
$autocomplete = (string) ($autocomplete ?? '');
$required = !empty($required);
$icon = $icon ?? null;
$labelText = $label ?? null;
$isPassword = $type === 'password';
?>
<div>
    <?php if ($labelText): ?>
        <label for="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>" class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1.5">
            <?= htmlspecialchars((string) $labelText, ENT_QUOTES, 'UTF-8') ?>
        </label>
    <?php endif; ?>
    <div<?= $isPassword ? ' data-password-wrap' : '' ?> class="flex items-center h-11 px-3.5 rounded-xl bg-[var(--sphp-surface-input)] border border-transparent focus-within:bg-white dark:focus-within:bg-white/[0.11] focus-within:border-brand-400/60 dark:focus-within:border-brand-500/50 focus-within:shadow-sm transition-all">
        <?php if ($icon === 'mail'): ?>
            <svg class="w-4 h-4 text-neutral-400 mr-2.5 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z" />
                <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z" />
            </svg>
        <?php elseif ($icon === 'lock'): ?>
            <svg class="w-4 h-4 text-neutral-400 mr-2.5 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
            </svg>
        <?php elseif ($icon === 'user'): ?>
            <svg class="w-4 h-4 text-neutral-400 mr-2.5 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
            </svg>
        <?php endif; ?>

        <input
            type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
            id="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"
            name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
            value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="<?= htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') ?>"
            <?= $autocomplete !== '' ? 'autocomplete="' . htmlspecialchars($autocomplete, ENT_QUOTES, 'UTF-8') . '"' : '' ?>
            <?= $required ? 'required' : '' ?>
            class="w-full bg-transparent text-sm text-neutral-900 dark:text-white placeholder-neutral-400 focus:outline-none"
        >

        <?php if ($isPassword): ?>
            <button type="button" data-toggle-password aria-label="Show password"
                class="ml-2 text-neutral-400 hover:text-neutral-600 dark:hover:text-neutral-200 transition-colors cursor-pointer bg-transparent border-0 p-0">
                <svg data-eye-off class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                </svg>
                <svg data-eye-on class="w-4 h-4 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
            </button>
        <?php endif; ?>
    </div>
</div>
