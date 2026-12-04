<?php

namespace App\Jobs;

use Sphp\Queue\JobInterface;
use Sphp\Services\SMTPMailer;

class SendWelcomeMail implements JobInterface
{
    public function __construct(
        private string $email,
        private string $name = '',
    ) {}

    public function handle(): void
    {
        $appName = env('APP_NAME', 'S-PHP');
        $from = env('MAIL_FROM_ADDRESS', env('MAIL_USERNAME', 'no-reply@example.com'));
        $greeting = $this->name !== '' ? htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8') : 'there';

        $subject = "Welcome to {$appName}";
        $body = "<h1>Welcome, {$greeting}!</h1><p>Thanks for registering with {$appName}.</p>";

        SMTPMailer::getInstance()->sendEmail($from, $this->email, $subject, $body);
    }
}
