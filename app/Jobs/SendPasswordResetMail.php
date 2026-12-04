<?php

namespace App\Jobs;

use Sphp\Queue\JobInterface;
use Sphp\Services\SMTPMailer;

class SendPasswordResetMail implements JobInterface
{
    public function __construct(
        private string $email,
        private string $resetUrl,
    ) {}

    public function handle(): void
    {
        $appName = env('APP_NAME', 'S-PHP');
        $from = env('MAIL_FROM_ADDRESS', env('MAIL_USERNAME', 'no-reply@example.com'));
        $safeUrl = htmlspecialchars($this->resetUrl, ENT_QUOTES, 'UTF-8');

        $subject = "Reset your {$appName} password";
        $body = "<p>You requested a password reset for {$appName}.</p>"
            . "<p><a href=\"{$safeUrl}\">Reset Password</a></p>"
            . '<p>This link expires in 60 minutes. If you did not request this, you can safely ignore this email.</p>';

        SMTPMailer::getInstance()->sendEmail($from, $this->email, $subject, $body);
    }
}
