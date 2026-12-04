<?php

namespace Sphp\Services;

use Exception;

class SMTPMailer
{
    private static ?self $instance = null;
    private string $mailer;
    private string $smtpHost;
    private int $smtpPort;
    private string $smtpUsername;
    private string $smtpPassword;
    private string $encryption;
    private string $logPath;
    private $connection = null;
    private int $timeout = 30;

    private function __construct(
        string $mailer,
        string $smtpHost,
        int $smtpPort,
        string $smtpUsername,
        string $smtpPassword,
        string $encryption,
        string $logPath,
    ) {
        $this->mailer = $mailer;
        $this->smtpHost = $smtpHost;
        $this->smtpPort = $smtpPort;
        $this->smtpUsername = $smtpUsername;
        $this->smtpPassword = $smtpPassword;
        $this->encryption = $encryption;
        $this->logPath = $logPath;
    }

    public static function getInstance(?array $overrideConfig = null): self
    {
        if ($overrideConfig !== null) {
            return self::buildFromConfig($overrideConfig);
        }

        if (self::$instance === null) {
            $config = file_exists(__DIR__ . '/../../app/config/config.php')
                ? require __DIR__ . '/../../app/config/config.php'
                : [];
            self::$instance = self::buildFromConfig($config);
        }

        return self::$instance;
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    private static function buildFromConfig(array $config): self
    {
        $mailer = strtolower((string) ($config['mailer'] ?? env('MAIL_MAILER', 'smtp')));
        $smtpHost = (string) ($config['smtpHost'] ?? env('MAIL_HOST', 'smtp.gmail.com'));
        $smtpPort = (int) ($config['smtpPort'] ?? env('MAIL_PORT', 587));
        $smtpUsername = (string) ($config['smtpUsername'] ?? env('MAIL_USERNAME', ''));
        $smtpPassword = (string) ($config['smtpPassword'] ?? env('MAIL_PASSWORD', ''));
        $encryption = strtolower((string) ($config['smtpEncryption'] ?? env('MAIL_ENCRYPTION', 'tls')));
        $logPath = (string) ($config['mailLogPath'] ?? env('MAIL_LOG_PATH', __DIR__ . '/../../public/storage/logs/debug.log'));

        if ($mailer === 'smtp') {
            $missing = [];
            if ($smtpHost === '') {
                $missing[] = 'MAIL_HOST';
            }
            if ($smtpPort <= 0) {
                $missing[] = 'MAIL_PORT';
            }
            if (!empty($missing)) {
                throw new Exception('SMTP configuration is incomplete. Missing: ' . implode(', ', $missing));
            }
        } elseif ($mailer !== 'log') {
            throw new Exception("Unsupported MAIL_MAILER [{$mailer}]. Use 'smtp' or 'log'.");
        }

        return new self($mailer, $smtpHost, $smtpPort, $smtpUsername, $smtpPassword, $encryption, $logPath);
    }

    private function connect(): void
    {
        if (is_resource($this->connection)) {
            return;
        }

        $target = ($this->encryption === 'ssl' || ($this->smtpPort === 465 && $this->encryption !== 'none'))
            ? "ssl://{$this->smtpHost}"
            : $this->smtpHost;

        $this->connection = @fsockopen(
            $target,
            $this->smtpPort,
            $errno,
            $errstr,
            $this->timeout
        );

        if (!is_resource($this->connection)) {
            $this->connection = null;
            throw new Exception("SMTP connection failed: {$errstr} ({$errno})");
        }

        stream_set_timeout($this->connection, $this->timeout);
        $this->checkResponse('220');

        $ehloHost = $this->sanitizeHeader((string) ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $this->sendCommand("EHLO {$ehloHost}");
        $this->checkResponse('250');

        if ($this->encryption === 'tls' || $this->encryption === 'starttls') {
            $this->sendCommand('STARTTLS');
            $this->checkResponse('220');

            if (!stream_socket_enable_crypto(
                $this->connection,
                true,
                STREAM_CRYPTO_METHOD_TLS_CLIENT
            )) {
                throw new Exception('Failed to start TLS encryption');
            }

            $this->sendCommand("EHLO {$ehloHost}");
            $this->checkResponse('250');
        }
    }

    private function authenticate(): void
    {
        if ($this->smtpUsername === '') {
            return;
        }

        $this->sendCommand('AUTH LOGIN');
        $this->checkResponse('334');

        $this->sendCommand(base64_encode($this->smtpUsername));
        $this->checkResponse('334');

        $this->sendCommand(base64_encode($this->smtpPassword));
        $this->checkResponse('235');
    }

    public function sendEmail(string $fromEmail, string $toEmail, string $subject, string $body): bool
    {
        $fromEmail = $this->sanitizeHeader($fromEmail);
        $toEmail = $this->sanitizeHeader($toEmail);
        $subject = $this->sanitizeHeader($subject);

        if (!$this->isValidEmail($fromEmail) || !$this->isValidEmail($toEmail)) {
            throw new Exception('Invalid email address format');
        }

        if ($this->mailer === 'log') {
            return $this->writeToLog($fromEmail, $toEmail, $subject, $body);
        }

        try {
            $this->connect();
            $this->authenticate();

            $this->sendCommand("MAIL FROM:<{$fromEmail}>");
            $this->checkResponse('250');

            $this->sendCommand("RCPT TO:<{$toEmail}>");
            $this->checkResponse('250');

            $this->sendCommand('DATA');
            $this->checkResponse('354');

            // Normalize CRLF and dot-stuff lines starting with '.' (RFC 5321)
            $normalizedBody = preg_replace('/\r\n|\r|\n/', "\r\n", $body) ?? $body;
            $safeBody = preg_replace('/^\./m', '..', $normalizedBody) ?? $normalizedBody;

            $emailContent = "Subject: {$subject}\r\n"
                . "From: {$fromEmail}\r\n"
                . "To: {$toEmail}\r\n"
                . 'Date: ' . date('r') . "\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n\r\n"
                . $safeBody . "\r\n.";

            $this->sendCommand($emailContent);
            $this->checkResponse('250');

            $this->sendCommand('QUIT');
            $this->checkResponse('221');

            return true;
        } catch (Exception $e) {
            error_log('SMTPMailer Error: ' . $e->getMessage());
            throw $e;
        } finally {
            $this->disconnect();
        }
    }

    private function writeToLog(string $fromEmail, string $toEmail, string $subject, string $body): bool
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $compactBody = trim(preg_replace('/\s+/', ' ', $body) ?? $body);
        $entry = sprintf(
            "[%s] MAIL (log) From: %s | To: %s | Subject: %s | Body: %s\n",
            date('Y-m-d H:i:s'),
            $fromEmail,
            $toEmail,
            $subject,
            $compactBody
        );

        if (file_put_contents($this->logPath, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new Exception("Failed to write mail log to {$this->logPath}");
        }

        return true;
    }

    private function sendCommand(string $command): void
    {
        if (!$this->connection) {
            throw new Exception('No active SMTP connection');
        }
        fputs($this->connection, "{$command}\r\n");
    }

    private function getResponse(): string
    {
        $response = '';
        while ($line = fgets($this->connection, 515)) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $response;
    }

    private function checkResponse(string $expectedCode): void
    {
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== $expectedCode) {
            throw new Exception("SMTP error - Expected {$expectedCode}, got: " . trim($response));
        }
    }

    private function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n"], '', $value));
    }

    private function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function disconnect(): void
    {
        if (is_resource($this->connection)) {
            @fclose($this->connection);
        }
        $this->connection = null;
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    private function __clone() {}
}
