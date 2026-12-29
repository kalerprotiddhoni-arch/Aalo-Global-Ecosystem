<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Lightweight i18n dictionary supporting English (primary) and Bengali.
 */
final class I18n
{
    private const STRINGS = [
        'en' => [
            'brand' => 'Alo Global Ecosystem',
            'signup_title' => 'Create Your Personal Account',
            'login_title' => 'Sign In to Your Account',
            'verify_email_title' => 'Verify Your Email Address',
            'verify_phone_title' => 'Verify Your Phone Number',
            'forgot_title' => 'Reset Your Password',
            'btn_signup' => 'Create Account',
            'btn_login' => 'Sign In',
            'btn_verify' => 'Verify Code',
            'btn_resend' => 'Resend Code',
        ],
        'bn' => [
            'brand' => 'আলো গ্লোবাল ইকোসিস্টেম',
            'signup_title' => 'আপনার ব্যক্তিগত অ্যাকাউন্ট তৈরি করুন',
            'login_title' => 'অ্যাকাউন্টে সাইন ইন করুন',
            'verify_email_title' => 'ইমেইল ঠিকানা যাচাই করুন',
            'verify_phone_title' => 'ফোন নম্বর যাচাই করুন',
            'forgot_title' => 'পাসওয়ার্ড রিসেট করুন',
            'btn_signup' => 'অ্যাকাউন্ট তৈরি করুন',
            'btn_login' => 'সাইন ইন',
            'btn_verify' => 'কোড যাচাই করুন',
            'btn_resend' => 'পুনরায় কোড পাঠান',
        ],
    ];

    public static function t(string $key, string $lang = 'en'): string
    {
        return self::STRINGS[$lang][$key] ?? self::STRINGS['en'][$key] ?? $key;
    }
}
