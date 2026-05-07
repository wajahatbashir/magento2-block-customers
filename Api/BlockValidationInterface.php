<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Api;

/**
 * Lightweight checkout pre-validation endpoint.
 * Called by the frontend JS before the order is submitted so the error
 * can be shown prominently on the page instead of lost in a hidden container.
 */
interface BlockValidationInterface
{
    /**
     * Check whether the given email / phone / current IP are blocked.
     *
     * @param string $email
     * @param string $phone
     * @return string  Empty string = allowed. Non-empty = the error message to display.
     */
    public function validate(string $email, string $phone = ''): string;
}
