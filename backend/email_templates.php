<?php

declare(strict_types=1);

/**
 * @return array{subject: string, html_body: string, text_body: string}
 */
function buildPasswordResetEmail(string $resetCode): array
{
    $safeCode = preg_replace('/\D/', '', $resetCode) ?? '';

    return [
        'subject' => 'T@ke9ine password reset code',
        'html_body' =>
            '<!DOCTYPE html><html><body style="margin:0;padding:24px;' .
            'background:#f7f9fc;color:#292b32;font-family:Arial,sans-serif">' .
            '<div style="max-width:560px;margin:0 auto;padding:32px;' .
            'border:1px solid #dbe3ef;border-radius:12px;background:#ffffff">' .
            '<h1 style="margin:0 0 16px;font-size:24px">Password reset code</h1>' .
            '<p>Enter this code in the T@ke9ine password reset form:</p>' .
            '<p style="margin:24px 0;padding:16px;border-radius:8px;' .
            'background:#eff6ff;color:#1d4ed8;font-size:32px;font-weight:bold;' .
            'letter-spacing:6px;text-align:center">' . $safeCode . '</p>' .
            '<p>This code expires in 10 minutes.</p>' .
            '<p style="color:#777b83;font-size:14px">If you did not request a ' .
            'password reset, you can ignore this email.</p>' .
            '</div></body></html>',
        'text_body' =>
            "Your T@ke9ine password reset code is {$safeCode}.\n\n" .
            "This code expires in 10 minutes. If you did not request a password " .
            "reset, you can ignore this message.",
    ];
}

/**
 * @return array{subject: string, html_body: string, text_body: string}
 */
function buildWelcomeEmail(string $fullName): array
{
    $safeName = htmlspecialchars(
        trim($fullName),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    return [
        'subject' => 'Welcome to T@ke9ine',
        'html_body' =>
            '<!DOCTYPE html><html><body style="margin:0;padding:24px;' .
            'background:#f7f9fc;color:#292b32;font-family:Arial,sans-serif">' .
            '<div style="max-width:560px;margin:0 auto;padding:32px;' .
            'border:1px solid #dbe3ef;border-radius:12px;background:#ffffff">' .
            '<h1 style="margin:0 0 16px;font-size:24px">Welcome to T@ke9ine</h1>' .
            '<p>Hello ' . $safeName . ',</p>' .
            '<p>Your guest account has been created. You can now sign in to book ' .
            'a room, manage reservations, leave verified reviews, and view referral rewards.</p>' .
            '<p>We look forward to welcoming you.</p>' .
            '<p style="color:#777b83;font-size:14px">T@ke9ine Hotel &amp; Suites</p>' .
            '</div></body></html>',
        'text_body' =>
            "Welcome to T@ke9ine, {$fullName}!\n\n" .
            "Your guest account has been created. You can now sign in to book a room, " .
            "manage reservations, leave verified reviews, and view referral rewards.\n\n" .
            "We look forward to welcoming you.\n\nT@ke9ine Hotel & Suites",
    ];
}
