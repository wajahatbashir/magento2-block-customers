<?php
declare(strict_types=1);

namespace WB\BlockedCustomerByEmail\Observer;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Customer\Model\Session as CustomerSession;
use WB\BlockedCustomerByEmail\Helper\BlockChecker;
use WB\BlockedCustomerByEmail\Model\Config;

/**
 * Fires on every frontend page load.
 *
 * If the currently logged-in customer's email is on the block list we force
 * an immediate logout and redirect them to the login page with an error message.
 *
 * This handles the case where a customer was already logged in at the time
 * their email was added to the block list — their active session would
 * otherwise bypass the beforeAuthenticate plugin entirely.
 */
class ForceLogoutBlockedCustomer implements ObserverInterface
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

    /**
     * @var ManagerInterface
     */
    private $messageManager;

    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var ResponseInterface
     */
    private $response;

    /**
     * @var UrlInterface
     */
    private $url;

    public function __construct(
        Config $config,
        BlockChecker $blockChecker,
        CustomerSession $customerSession,
        ManagerInterface $messageManager,
        RequestInterface $request,
        ResponseInterface $response,
        UrlInterface $url
    ) {
        $this->config          = $config;
        $this->blockChecker    = $blockChecker;
        $this->customerSession = $customerSession;
        $this->messageManager  = $messageManager;
        $this->request         = $request;
        $this->response        = $response;
        $this->url             = $url;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        // AJAX requests are handled by operation-level plugins (CartPlugin,
        // QuoteManagementPlugin) — redirecting an AJAX caller breaks the JS.
        if ($this->request->isAjax()) {
            return;
        }

        if (!$this->customerSession->isLoggedIn()) {
            return;
        }

        $email = (string)$this->customerSession->getCustomer()->getEmail();
        if ($email === '' || !$this->blockChecker->isEmailBlocked($email)) {
            return;
        }

        // ── Blocked customer is still holding an active session ──────────
        // Destroy the session and send them to the login page.

        $this->customerSession->logout();
        $this->customerSession->start();

        $this->messageManager->addErrorMessage(__(
            'Your account access has been restricted. '
            . 'Please contact customer support for assistance.'
        ));

        // Prevent the original controller action from dispatching.
        $observer->getControllerAction()
            ->getActionFlag()
            ->set('', 'no-dispatch', true);

        $this->response->setRedirect($this->url->getUrl('customer/account/login'));
    }
}
