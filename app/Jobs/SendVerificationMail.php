<?php

namespace App\Jobs;

use Sphp\Queue\JobInterface;
use Sphp\Services\SMTPMailer;

class SendVerificationMail implements JobInterface
{
    public function __construct(
        private string $email,
        private string $verifyUrl,
        private string $name = '',
    ) {}

    public function handle(): void
    {
        $appName = env('APP_NAME', 'S-PHP');
        $from = env('MAIL_FROM_ADDRESS', env('MAIL_USERNAME', 'no-reply@example.com'));
        $safeUrl = htmlspecialchars($this->verifyUrl, ENT_QUOTES, 'UTF-8');
        $greeting = $this->name !== '' ? htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8') : 'there';

        $subject = "Verify your {$appName} email";
        $body = "<p>Hi {$greeting},</p>"
            . "<p>Please verify your email address for {$appName}: <a href=\"{$safeUrl}\">Verify Email</a></p>"
            . '<p>This link expires in 60 minutes.</p>';

        SMTPMailer::getInstance()->sendEmail($from, $this->email, $subject, $body);
    }
}
