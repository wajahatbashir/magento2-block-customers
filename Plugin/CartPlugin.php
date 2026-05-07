<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Plugin;

use Magento\Checkout\Model\Cart;
use Magento\Customer\Model\Session as CustomerSession;
use WB\BlockedCustomerByEmail\Helper\BlockChecker;
use WB\BlockedCustomerByEmail\Model\Config;

/**
 * Prevents blocked logged-in customers (and any blocked IP) from adding
 * items to cart — stopping fake-cart stock-holding attacks early.
 */
class CartPlugin
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var BlockChecker
     */
    private $blockChecker;

    /**
     * @var CustomerSession
     */
    private $customerSession;

    public function __construct(
        Config $config,
        BlockChecker $blockChecker,
        CustomerSession $customerSession
    ) {
        $this->config          = $config;
        $this->blockChecker    = $blockChecker;
        $this->customerSession = $customerSession;
    }

    /**
     * @param Cart $subject
     * @param mixed $productInfo
     * @param mixed $requestInfo
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function beforeAddProduct(Cart $subject, $productInfo, $requestInfo = null)
    {
        if (!$this->config->isEnabled()) {
            return [$productInfo, $requestInfo];
        }

        // Block any request from a restricted IP (guest and customer alike)
        $this->blockChecker->assertIpAllowed();

        // Block logged-in customers whose email is restricted
        if ($this->customerSession->isLoggedIn()) {
            $email = (string)$this->customerSession->getCustomer()->getEmail();
            if ($email !== '') {
                $this->blockChecker->assertEmailAllowed($email);
            }
        }

        return [$productInfo, $requestInfo];
    }
}
