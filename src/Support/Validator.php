<?php
declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;

/**
 * Strict server-side input validation and normalization helpers.
 */
final class Validator
{
    private const COMPROMISED_PASSWORDS = [
        '123456789012', 'password1234', 'password12345', 'qwerty123456',
        'letmein12345', 'admin1234567', 'welcome12345', 'iloveyou1234',
        '111111111111', '000000000000', 'abcdefghijkl', 'correcthorsebatterystaple',
    ];

    public static function validateFullName(string $name): ?string
    {
        $trimmed = trim($name);
        $len = mb_strlen($trimmed);
        if ($len < 2 || $len > 80) {
            return 'Full name must be between 2 and 80 characters.';
        }
        return null;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }
        $trimmed = strtolower(trim($email));
        return $trimmed === '' ? null : $trimmed;
    }

    public static function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 255;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $clean = preg_replace('/[\s\-\(\)]+/', '', trim($phone)) ?? '';
        if ($clean === '') {
            return null;
        }
        if (str_starts_with($clean, '00')) {
            $clean = '+' . substr($clean, 2);
        }
        return $clean;
    }

    public static function isValidE164(string $phone): bool
    {
        return preg_match('/^\+[1-9]\d{6,14}$/', $phone) === 1;
    }

    public static function validatePassword(string $password): ?string
    {
        if (mb_strlen($password) < 12) {
            return 'Password must be at least 12 characters long.';
        }
        if (mb_strlen($password) > 256) {
            return 'Password must not exceed 256 characters.';
        }
        $lower = strtolower($password);
        if (in_array($lower, self::COMPROMISED_PASSWORDS, true)) {
            return 'This password is too common or has appeared in known breaches. Choose a stronger passphrase.';
        }
        return null;
    }

    public static function validateDob(string $dob, int $minAge = 13): ?string
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', trim($dob));
        if (!$dt || $dt->format('Y-m-d') !== trim($dob)) {
            return 'Please enter a valid date of birth (YYYY-MM-DD).';
        }
        $now = new DateTimeImmutable('today');
        $age = $dt->diff($now)->y;
        if ($dt > $now || $age < $minAge || $age > 120) {
            return "You must be at least {$minAge} years old to create an account.";
        }
        return null;
    }
}
