<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Model;

use WB\BlockedCustomerByEmail\Api\BlockValidationInterface;
use WB\BlockedCustomerByEmail\Helper\BlockChecker;

class BlockValidation implements BlockValidationInterface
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
     * @param string $email
     * @param string $phone
     * @return string
     */
    public function validate(string $email, string $phone = ''): string
    {
        if (!$this->config->isEnabled()) {
            return '';
        }

        if ($this->blockChecker->isEmailBlocked($email)) {
            return (string)__(
                'We are unable to place an order using this email address. '
                . 'Please contact customer support for assistance.'
            );
        }

        if ($phone !== '' && $this->blockChecker->isPhoneBlocked($phone)) {
            return (string)__(
                'We are unable to process orders from this phone number. '
                . 'Please contact customer support for assistance.'
            );
        }

        if ($this->blockChecker->isIpBlocked()) {
            return (string)__(
                'We are unable to process your order from your current location. '
                . 'Please contact customer support for assistance.'
            );
        }

        return '';
    }
}
