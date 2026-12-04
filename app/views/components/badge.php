<?php
/**
 * Reusable Badge Component
 * Props: label, variant (brand|neutral|success|danger), class
 */
$label = (string) ($label ?? '');
$variant = $variant ?? 'brand';
$extraClass = $class ?? '';

$variants = [
    'brand' => 'bg-brand-50 dark:bg-brand-950/70 text-brand-600 dark:text-brand-400 border-brand-200/80 dark:border-brand-900/70',
    'neutral' => 'bg-neutral-100 dark:bg-white/[0.08] text-neutral-600 dark:text-neutral-300 border-neutral-200/80 dark:border-white/10',
    'success' => 'bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-400 border-emerald-200/80 dark:border-emerald-900/70',
    'danger' => 'bg-red-50 dark:bg-red-950/70 text-red-700 dark:text-red-400 border-red-200/80 dark:border-red-900/70',
];
?>
<span class="inline-flex items-center px-2 py-0.5 rounded-md border font-mono text-[11px] font-medium <?= $variants[$variant] ?? $variants['brand'] ?> <?= htmlspecialchars((string) $extraClass, ENT_QUOTES, 'UTF-8') ?>">
    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
</span>
