<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    const XML_PATH_ENABLED                = 'wb_blockedcustomerbyemail/general/enabled';
    const XML_PATH_BLOCKED_EMAILS         = 'wb_blockedcustomerbyemail/general/blocked_emails';
    const XML_PATH_BLOCKED_EMAIL_DOMAINS  = 'wb_blockedcustomerbyemail/general/blocked_email_domains';
    const XML_PATH_BLOCKED_PHONES         = 'wb_blockedcustomerbyemail/blocking/blocked_phones';
    const XML_PATH_BLOCKED_IPS            = 'wb_blockedcustomerbyemail/blocking/blocked_ips';
    const XML_PATH_BLOCKED_ADDRESS_KWDS   = 'wb_blockedcustomerbyemail/blocking/blocked_address_keywords';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    public function getBlockedEmails(): array
    {
        return array_map('strtolower', $this->parseList(self::XML_PATH_BLOCKED_EMAILS));
    }

    public function getBlockedEmailDomains(): array
    {
        $domains = $this->parseList(self::XML_PATH_BLOCKED_EMAIL_DOMAINS);
        return array_map(function ($d) {
            return strtolower(ltrim($d, '@'));
        }, $domains);
    }

    public function getBlockedPhones(): array
    {
        return $this->parseList(self::XML_PATH_BLOCKED_PHONES);
    }

    public function getBlockedIps(): array
    {
        return $this->parseList(self::XML_PATH_BLOCKED_IPS);
    }

    public function getBlockedAddressKeywords(): array
    {
        return array_map('strtolower', $this->parseList(self::XML_PATH_BLOCKED_ADDRESS_KWDS));
    }

    /**
     * @param string $path
     * @return string[]
     */
    private function parseList(string $path): array
    {
        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
        if (!$value) {
            return [];
        }
        // Support both newline and comma as separators
        $value = str_replace(["\r\n", "\r", "\n"], ',', $value);
        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
