<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Helper;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use WB\BlockedCustomerByEmail\Model\Config;

/**
 * Central block-check helper. All restriction logic lives here so every
 * plugin/observer reaches the same decision via a single code path.
 */
class BlockChecker
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var RequestInterface
     */
    private $request;

    public function __construct(Config $config, RequestInterface $request)
    {
        $this->config  = $config;
        $this->request = $request;
    }

    // -----------------------------------------------------------------------
    // Public check methods (return bool, no side-effects)
    // -----------------------------------------------------------------------

    /**
     * @param string $email
     * @return bool
     */
    public function isEmailBlocked(string $email): bool
    {
        if ($email === '') {
            return false;
        }
        $normalised = strtolower(trim($email));
        if (in_array($normalised, $this->config->getBlockedEmails(), true)) {
            return true;
        }
        return $this->isDomainBlocked($normalised);
    }

    /**
     * @param string $phone  Raw phone string from address form
     * @return bool
     */
    public function isPhoneBlocked(string $phone): bool
    {
        if ($phone === '') {
            return false;
        }
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if ($digits === '') {
            return false;
        }
        foreach ($this->config->getBlockedPhones() as $blocked) {
            $blockedDigits = preg_replace('/[^0-9]/', '', $blocked);
            if ($blockedDigits !== '' && $blockedDigits === $digits) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string|null $ip  Defaults to the current request IP
     * @return bool
     */
    public function isIpBlocked(string $ip = null): bool
    {
        $ip = $ip ?? $this->getClientIp();
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        foreach ($this->config->getBlockedIps() as $entry) {
            if (strpos($entry, '/') !== false) {
                if ($this->ipMatchesCidr($ip, $entry)) {
                    return true;
                }
            } elseif ($ip === $entry) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string[] $addressParts  Street lines, city, region, postcode
     * @return bool
     */
    public function isAddressBlocked(array $addressParts): bool
    {
        $keywords = $this->config->getBlockedAddressKeywords();
        if (empty($keywords)) {
            return false;
        }
        $haystack = strtolower(implode(' ', array_filter($addressParts)));
        foreach ($keywords as $keyword) {
            if ($keyword !== '' && strpos($haystack, $keyword) !== false) {
                return true;
            }
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Assert helpers (throw on block — used inside plugins)
    // -----------------------------------------------------------------------

    /**
     * Throw if the email (or its domain) is blocked.
     * Used at login and account-creation points.
     *
     * @param string $email
     * @throws LocalizedException
     */
    public function assertEmailAllowed(string $email): void
    {
        if ($this->isEmailBlocked($email)) {
            throw new LocalizedException(__(
                'This email address has been restricted from accessing our store. '
                . 'Please contact customer support for assistance.'
            ));
        }
    }

    /**
     * Throw if the current request IP is blocked.
     *
     * @throws LocalizedException
     */
    public function assertIpAllowed(): void
    {
        if ($this->isIpBlocked()) {
            throw new LocalizedException(__(
                'Your access has been restricted. '
                . 'Please contact customer support for assistance.'
            ));
        }
    }

    /**
     * Full order-placement check: email, email-domain, phone, IP, address.
     * Used in QuoteManagementPlugin right before an order is submitted.
     *
     * @param string   $email
     * @param string   $phone
     * @param string[] $addressParts
     * @throws LocalizedException
     */
    public function assertOrderAllowed(string $email, string $phone = '', array $addressParts = []): void
    {
        if ($this->isEmailBlocked($email)) {
            throw new LocalizedException(__(
                'We are unable to place an order using this email address. '
                . 'Please contact customer support for assistance.'
            ));
        }

        if ($phone !== '' && $this->isPhoneBlocked($phone)) {
            throw new LocalizedException(__(
                'We are unable to process orders from this phone number. '
                . 'Please contact customer support for assistance.'
            ));
        }

        if (!empty($addressParts) && $this->isAddressBlocked($addressParts)) {
            throw new LocalizedException(__(
                'We are unable to deliver to the provided address. '
                . 'Please contact customer support for assistance.'
            ));
        }

        if ($this->isIpBlocked()) {
            throw new LocalizedException(__(
                'We are unable to process your order from your current location. '
                . 'Please contact customer support for assistance.'
            ));
        }
    }

    // -----------------------------------------------------------------------
    // Internal utilities
    // -----------------------------------------------------------------------

    /**
     * @return string  Best-effort client IP; empty string if indeterminate
     */
    public function getClientIp(): string
    {
        // Priority: Cloudflare → forwarded → real-ip header → remote addr
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $header) {
            $value = $this->request->getServer($header);
            if ($value) {
                // X-Forwarded-For can be a comma-separated list; take the first
                $ip = trim(explode(',', $value)[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '';
    }

    /**
     * @param string $normalizedEmail  Already lowercased
     * @return bool
     */
    private function isDomainBlocked(string $normalizedEmail): bool
    {
        $atPos = strrpos($normalizedEmail, '@');
        if ($atPos === false) {
            return false;
        }
        $domain = substr($normalizedEmail, $atPos + 1);
        return in_array($domain, $this->config->getBlockedEmailDomains(), true);
    }

    /**
     * IPv4 CIDR match only.
     *
     * @param string $ip    e.g. "192.168.1.50"
     * @param string $cidr  e.g. "192.168.1.0/24"
     * @return bool
     */
    private function ipMatchesCidr(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr, 2);
        $subnet = $parts[0];
        $mask   = isset($parts[1]) ? (int)$parts[1] : 32;

        if (!filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        ) {
            return false;
        }

        $ipLong     = ip2long($ip);
        $subnetLong = ip2long($subnet);
        $maskLong   = $mask === 0 ? 0 : ~((1 << (32 - $mask)) - 1);

        return ($ipLong & $maskLong) === ($subnetLong & $maskLong);
    }
}
