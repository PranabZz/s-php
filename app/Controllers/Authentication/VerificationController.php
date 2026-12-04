<?php

namespace App\Controllers\Authentication;

use App\Jobs\SendVerificationMail;
use App\Models\Users;
use Sphp\Auth\Auth;
use Sphp\Core\ApiController;
use Sphp\Core\Request;

class VerificationController extends ApiController
{
    private static function secret(): string
    {
        $key = (string) env('APP_KEY', '');
        // ponytail: fallback key derived from project path if APP_KEY is unset; set APP_KEY in production .env
        return $key !== '' ? $key : hash('sha256', realpath(__DIR__ . '/../../..') ?: __DIR__);
    }

    public static function buildSignedUrl(int $userId, string $email, int $ttlSeconds = 3600): string
    {
        $expires = time() + max(60, $ttlSeconds);
        $sig = hash_hmac('sha256', "{$userId}|{$email}|{$expires}", self::secret());
        $baseUrl = rtrim((string) env('APP_URL', 'http://127.0.0.1:' . env('APP_PORT', '8000')), '/');
        return "{$baseUrl}/verify-email?id={$userId}&expires={$expires}&signature={$sig}";
    }

    public static function verifySignature(int $userId, string $email, int $expires, string $signature): bool
    {
        if ($expires < time() || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', "{$userId}|{$email}|{$expires}", self::secret());
        return hash_equals($expected, $signature);
    }

    public function verify(): void
    {
        $id = (int) Request::query('id', 0);
        $expires = (int) Request::query('expires', 0);
        $signature = (string) Request::query('signature', '');

        $user = $id > 0 ? Users::findByID($id) : null;
        if (!$user || !self::verifySignature($id, (string) $user['email'], $expires, $signature)) {
            redirect(Auth::check() ? '/settings' : '/login', ['error' => 'Invalid or expired verification link.']);
            return;
        }

        Users::update(['verified' => 1], $id);
        $fresh = Users::findByID($id);
        if ($fresh && Auth::check() && (int) ($_SESSION['auth_user_id'] ?? 0) === $id) {
            $_SESSION['user'] = $fresh;
        }

        redirect(Auth::check() ? '/dashboard' : '/login', ['success' => 'Email verified successfully.']);
    }

    public function resend(): void
    {
        $user = Auth::user();
        if (!$user) {
            redirect('/login', ['error' => 'Please sign in first.']);
            return;
        }

        if (!empty($user['verified'])) {
            redirect('/settings', ['info' => 'Your email is already verified.']);
            return;
        }

        $url = self::buildSignedUrl((int) $user['id'], (string) $user['email']);
        dispatch(new SendVerificationMail((string) $user['email'], $url, (string) ($user['name'] ?? '')));

        redirect('/settings', ['success' => 'Verification email sent.']);
    }
}
