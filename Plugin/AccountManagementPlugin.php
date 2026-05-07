<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Plugin;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AccountManagement;
use WB\BlockedCustomerByEmail\Helper\BlockChecker;
use WB\BlockedCustomerByEmail\Model\Config;

/**
 * Blocks restricted emails and IPs at login and account-creation time.
 */
class AccountManagementPlugin
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var BlockChecker
     */
    private $blockChecker;

    public function __construct(Config $config, BlockChecker $blockChecker)
    {
        $this->config       = $config;
        $this->blockChecker = $blockChecker;
    }

    /**
     * Block restricted emails/IPs from logging in.
     *
     * @param AccountManagement $subject
     * @param string $username
     * @param string $password
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function beforeAuthenticate(AccountManagement $subject, $username, $password)
    {
        if (!$this->config->isEnabled()) {
            return [$username, $password];
        }

        $this->blockChecker->assertEmailAllowed((string)$username);
        $this->blockChecker->assertIpAllowed();

        return [$username, $password];
    }

    /**
     * Block restricted emails/IPs from creating a new account.
     *
     * @param AccountManagement $subject
     * @param CustomerInterface $customer
     * @param string|null $password
     * @param string $redirectUrl
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function beforeCreateAccount(
        AccountManagement $subject,
        CustomerInterface $customer,
        $password = null,
        $redirectUrl = ''
    ) {
        if (!$this->config->isEnabled()) {
            return [$customer, $password, $redirectUrl];
        }

        $this->blockChecker->assertEmailAllowed((string)$customer->getEmail());
        $this->blockChecker->assertIpAllowed();

        return [$customer, $password, $redirectUrl];
    }

    /**
     * Block restricted emails from account creation via password hash (API/social).
     *
     * @param AccountManagement $subject
     * @param CustomerInterface $customer
     * @param string $hash
     * @param string $redirectUrl
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function beforeCreateAccountWithPasswordHash(
        AccountManagement $subject,
        CustomerInterface $customer,
        $hash,
        $redirectUrl = ''
    ) {
        if (!$this->config->isEnabled()) {
            return [$customer, $hash, $redirectUrl];
        }

        $this->blockChecker->assertEmailAllowed((string)$customer->getEmail());
        $this->blockChecker->assertIpAllowed();

        return [$customer, $hash, $redirectUrl];
    }
}
