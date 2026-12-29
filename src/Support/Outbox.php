<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Contact message dispatcher abstraction.
 * Never logs plaintext OTPs or recovery secrets to application logs.
 */
final class Outbox
{
    /** @var callable|null Test-only observer (never active in production) */
    private $testObserver = null;

    public function setTestObserver(?callable $observer): void
    {
        $this->testObserver = $observer;
    }

    public function sendOtp(string $channel, string $destination, string $otp, string $purpose): void
    {
        if ($this->testObserver !== null) {
            ($this->testObserver)($channel, $destination, $otp, $purpose);
        }
        // Production integration point for SMTP / SMS gateway adapter (no plaintext OTP logging).
    }

    public function sendRecoveryLink(string $channel, string $destination, string $token): void
    {
        if ($this->testObserver !== null) {
            ($this->testObserver)($channel, $destination, $token, 'account_recovery');
        }
    }
}
