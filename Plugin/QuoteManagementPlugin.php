<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Plugin;

use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteManagement;
use WB\BlockedCustomerByEmail\Helper\BlockChecker;
use WB\BlockedCustomerByEmail\Model\Config;

/**
 * Final gate: checks all restriction rules immediately before an order is
 * submitted, covering both logged-in customers and guests.
 *
 * This intercepts QuoteManagement::submit which is the single code path
 * for all order placements — frontend checkout, REST API, and admin orders.
 */
class QuoteManagementPlugin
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
     * @param QuoteManagement $subject
     * @param Quote           $quote
     * @param mixed           $orderData
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function beforeSubmit(QuoteManagement $subject, Quote $quote, $orderData = [])
    {
        if (!$this->config->isEnabled()) {
            return [$quote, $orderData];
        }

        $email        = (string)$quote->getCustomerEmail();
        $phone        = '';
        $addressParts = [];

        $billing = $quote->getBillingAddress();
        if ($billing) {
            $phone = (string)$billing->getTelephone();
            $addressParts = $this->extractAddressParts($billing);
        }

        // Also fold shipping address into the keyword check
        if (!$quote->getIsVirtual()) {
            $shipping = $quote->getShippingAddress();
            if ($shipping) {
                $addressParts = array_merge($addressParts, $this->extractAddressParts($shipping));
            }
        }

        $this->blockChecker->assertOrderAllowed($email, $phone, $addressParts);

        return [$quote, $orderData];
    }

    /**
     * @param \Magento\Quote\Model\Quote\Address $address
     * @return string[]
     */
    private function extractAddressParts($address): array
    {
        $street = $address->getStreet();
        $parts  = is_array($street) ? $street : [$street];
        $parts[] = (string)$address->getCity();
        $parts[] = (string)$address->getRegion();
        $parts[] = (string)$address->getPostcode();
        return $parts;
    }
}
