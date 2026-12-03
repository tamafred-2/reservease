<?php
declare(strict_types=1);

function sendAccountLink(string $email, string $fullName, string $token, string $subject): bool
{
    $appUrl = rtrim((string) ($_ENV['APP_URL'] ?? ''), '/');
    $from = (string) ($_ENV['APP_MAIL_FROM'] ?? 'no-reply@feuroosevelt.edu.ph');
    if ($appUrl === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $url = $appUrl . '/public/reset-password.php?token=' . rawurlencode($token);
    $body = "Hello {$fullName},\r\n\r\nUse this one-time link to set or reset your ReservEase password. It expires in one hour:\r\n{$url}\r\n\r\nIf you did not request this, you can ignore this email.\r\n";
    $headers = ['From: ReservEase <' . $from . '>', 'Content-Type: text/plain; charset=UTF-8'];
    return mail($email, $subject, $body, implode("\r\n", $headers));
}
