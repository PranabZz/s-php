<?php
/**
 * Reusable Button Component
 * Props: label, variant (primary|dark|secondary|ghost|danger), size (sm|md|lg),
 *        type (button|submit), href, full (bool), pill (bool), arrow (bool), class, id
 */
$label = $label ?? 'Button';
$variant = $variant ?? 'primary';
$size = $size ?? 'md';
$type = $type ?? 'button';
$href = $href ?? null;
$full = !empty($full);
$pill = !empty($pill);
$arrow = !empty($arrow);
$extraClass = $class ?? '';
$idAttr = !empty($id) ? ' id="' . htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8') . '"' : '';

$variants = [
    'primary' => 'bg-brand-600 hover:bg-brand-700 active:bg-brand-800 text-white shadow-sm',
    'dark' => 'text-white bg-gradient-to-b from-[#2c303b] to-[#111318] hover:from-[#363b48] hover:to-[#181b22] dark:from-brand-500 dark:to-brand-600 dark:hover:from-brand-400 dark:hover:to-brand-500 shadow-[0_10px_24px_-8px_rgba(15,17,23,0.55),inset_0_1px_0_rgba(255,255,255,0.18)]',
    'secondary' => 'bg-neutral-100 hover:bg-neutral-200 dark:bg-white/[0.08] dark:hover:bg-white/[0.13] text-neutral-900 dark:text-white border border-neutral-200/80 dark:border-white/10',
    'ghost' => 'bg-transparent hover:bg-neutral-100 dark:hover:bg-white/[0.06] text-neutral-700 dark:text-neutral-300',
    'danger' => 'bg-transparent hover:bg-red-50 dark:hover:bg-red-950/40 text-red-600 dark:text-red-400',
];

$sizes = [
    'sm' => 'h-9 px-3.5 text-xs',
    'md' => 'h-11 px-5 text-sm',
    'lg' => 'h-12 px-6 text-base',
];

$classes = trim(implode(' ', [
    'inline-flex items-center justify-center gap-2 font-medium transition-all active:scale-[0.99] cursor-pointer select-none',
    $pill ? 'rounded-full' : 'rounded-xl',
    $full ? 'w-full' : '',
    $variants[$variant] ?? $variants['primary'],
    $sizes[$size] ?? $sizes['md'],
    $extraClass,
]));
?>
<?php if ($href !== null): ?>
<a href="<?= htmlspecialchars((string) $href, ENT_QUOTES, 'UTF-8') ?>"<?= $idAttr ?> class="<?= $classes ?>">
    <span><?= htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8') ?></span>
    <?php if ($arrow): ?><span>&rarr;</span><?php endif; ?>
</a>
<?php else: ?>
<button type="<?= htmlspecialchars((string) $type, ENT_QUOTES, 'UTF-8') ?>"<?= $idAttr ?> class="<?= $classes ?>">
    <span><?= htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8') ?></span>
    <?php if ($arrow): ?><span>&rarr;</span><?php endif; ?>
</button>
<?php endif; ?>
