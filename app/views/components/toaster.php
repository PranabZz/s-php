<?php
/**
 * Reusable Bottom-Right Toaster Component
 * Usage:
 *   @component('toaster')                                     // auto-pops $_SESSION['message']
 *   @component('toaster', ['message' => 'Saved', 'type' => 'success'])
 *   JS anywhere: toast('Saved!', 'success') / toast.error('Failed') / toast.info('Note') / toast.warning('Careful')
 */
$queue = [];

if (!empty($message)) {
    $queue[] = [
        'type' => (string) ($type ?? 'info'),
        'message' => (string) $message,
        'duration' => (int) ($duration ?? 4000),
    ];
} elseif (!empty($_SESSION['message'])) {
    $flash = $_SESSION['message'];
    $flashType = 'info';
    $messages = [];

    if (is_array($flash)) {
        if (isset($flash['error'])) {
            $flashType = 'error';
            $messages = is_array($flash['error']) ? $flash['error'] : [$flash['error']];
        } elseif (isset($flash['success'])) {
            $flashType = 'success';
            $messages = is_array($flash['success']) ? $flash['success'] : [$flash['success']];
        } elseif (isset($flash['warning'])) {
            $flashType = 'warning';
            $messages = is_array($flash['warning']) ? $flash['warning'] : [$flash['warning']];
        } else {
            $messages = $flash;
        }
    } else {
        $messages = [(string) $flash];
    }

    unset($_SESSION['message']);

    foreach ($messages as $msg) {
        $queue[] = [
            'type' => $flashType,
            'message' => (string) $msg,
            'duration' => 4000,
        ];
    }
}

if (empty($queue)) {
    return;
}
?>
<script>
    (function () {
        const items = <?= json_encode($queue, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const fire = () => {
            if (typeof window.toast !== 'function') return;
            items.forEach((item) => window.toast(item.message, item.type, item.duration));
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fire, { once: true });
        } else {
            fire();
        }
    })();
</script>
