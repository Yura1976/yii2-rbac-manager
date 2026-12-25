<?php

namespace yura1976\rbac\reset;

/**
 * Storage and delivery of password reset codes for staff ("Forgot password?" on the admin login page).
 *
 * The package ships {@see DbResetCodeProvider} (own table + the `mailer` component). Implement this interface to use
 * your own codes and e-mail templates.
 */
interface ResetCodeProviderInterface
{
    /** number of digits in a code */
    public function codeLength(): int;

    /** wrong codes allowed for one code */
    public function maxAttempts(): int;

    /** seconds before a new code can be requested */
    public function resendAfter(): int;

    /** code lifetime, minutes (shown on the page) */
    public function ttlMinutes(): int;

    /** @return string|null message when requests from this client (IP) are throttled; null — not throttled */
    public function throttled(): ?string;

    /** count a request from this client (IP) for an unknown address too, so that the limit does not reveal accounts */
    public function hit(): void;

    /**
     * Generate and send a code to the user. Limits per address must work silently (their text would reveal the account).
     * @param \yii\db\ActiveRecord $user
     */
    public function send($user): void;

    /**
     * Check a code. A successful check consumes the code.
     * @param \yii\db\ActiveRecord $user
     * @return string|null null — the code is valid; otherwise the error text for the user
     */
    public function check($user, string $code): ?string;
}
