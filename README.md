# Magento 2 — Block Customers & Guests

**Module:** `WB_BlockedCustomerByEmail`
**Composer:** `wajahatbashir/magento2-block-customers`
**Version:** 1.1.0
**License:** MIT
**Author:** [Wajahat Bashir](https://github.com/wajahatbashir)
**Email:** wajahat.bashir786@gmail.com

A Magento 2 module that gives store admins fine-grained control over who can place orders. Block suspicious or fraudulent customers and guests by **email address**, **email domain**, **phone number**, **IP address** (with CIDR range support), or **address keywords** — across every touchpoint: login, account creation, add-to-cart, and order placement.

> **Primary use case:** Prevent fake customers from holding product stock in the cart, and stop repeat fraudulent orders from known emails, phone numbers, or IP addresses.

---

## Features

### Blocking Rules
| Rule | What it blocks | Example |
|------|---------------|---------|
| **Email address** | Exact match, case-insensitive | `fakecustomer@gmail.com` |
| **Email domain** | Entire domain blocked | `@tempmail.com`, `@guerrillamail.com` |
| **Phone number** | Format-agnostic digit comparison | `03001234567` matches `0300-123-4567` |
| **IP address** | Exact or CIDR range (IPv4) | `192.168.1.100` or `192.168.1.0/24` |
| **Address keyword** | Match in street, city, region, postcode | `test street`, `fake city`, `00000` |

### What gets blocked

| Action | Blocked? |
|--------|---------|
| Customer login | ✅ Email + IP |
| Account creation | ✅ Email + IP |
| Add to cart (logged-in) | ✅ Email + IP |
| Add to cart (guest) | ✅ IP only |
| Order placement (logged-in) | ✅ All rules |
| Order placement (guest checkout) | ✅ All rules |
| REST API order placement | ✅ All rules (server-side) |
| Active session invalidation | ✅ Force-logout on next page load |

### Frontend UX
- **Default Magento checkout**: pre-validates via REST before the order API call; error shown in the payment step's native message area.
- **BSS One Step Checkout**: pre-validates before shipping is saved; error shown prominently **above the Place Order button** with auto-scroll.
- **Add to cart**: immediate error on the product page / cart page.
- **Login page**: error shown in the login form area, login is prevented.

### Admin
- Module configuration under **Stores → Configuration → 💻 WB → Block Customers & Guests**
- Enable/disable without touching code
- All rule lists accept one entry per line **or** comma-separated values

---

## Compatibility

| Magento | PHP | Default Checkout | BSS One Step Checkout |
|---------|-----|-----------------|----------------------|
| 2.3.x | 7.3, 7.4 | ✅ | ✅ |
| 2.4.x | 7.4, 8.1, 8.2, 8.3 | ✅ | ✅ |

> All server-side blocking (login, add-to-cart, order placement, force-logout) works with **any** checkout module. The enhanced pre-validation UI requires BSS One Step Checkout; for other one-step checkout modules the standard Magento error processor displays the message after the order attempt.

---

## Installation

### Via Composer (recommended)

```bash
composer require wajahatbashir/magento2-block-customers
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f
php bin/magento cache:flush
```

### Manual

1. Create the directory `app/code/WB/BlockedCustomerByEmail/`
2. Copy all module files into it
3. Run:

```bash
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f
php bin/magento cache:flush
```

---

## Configuration

**Admin path:** `Stores → Configuration → 💻 WB → Block Customers & Guests`

### General Settings

| Field | Description |
|-------|-------------|
| Enable Module | Master on/off switch |
| Blocked Emails | One email per line or comma-separated. Case-insensitive. |
| Blocked Email Domains | One domain per line, e.g. `@tempmail.com`. Blocks all addresses at that domain. |

### Additional Blocking Rules

| Field | Description |
|-------|-------------|
| Blocked Phone Numbers | One phone per line. Digits-only comparison — formatting is ignored (`03001234567` matches `0300-123-4567`). |
| Blocked IP Addresses | One IP per line. Supports IPv4 CIDR ranges, e.g. `192.168.1.0/24`. |
| Blocked Address Keywords | One keyword per line. Case-insensitive match against billing/shipping street, city, region, and postcode. |

> All fields support both **newline** and **comma** as separators.

---

## How It Works

### Server-side gates (always active)

```
Login attempt
    └── AccountManagementPlugin::beforeAuthenticate()
            ↳ checks: email, email domain, IP

Account creation
    └── AccountManagementPlugin::beforeCreateAccount()
        AccountManagementPlugin::beforeCreateAccountWithPasswordHash()
            ↳ checks: email, email domain, IP

Add to cart
    └── CartPlugin::beforeAddProduct()
            ↳ logged-in: checks email, email domain, IP
            ↳ guest:     checks IP only

Order submission (all channels — frontend, REST API, admin)
    └── QuoteManagementPlugin::beforeSubmit()
            ↳ checks: email, email domain, phone, address keywords, IP

Active session invalidation
    └── ForceLogoutBlockedCustomer observer (controller_action_predispatch)
            ↳ If a logged-in customer's email is on the block list,
              forces logout and redirects to the login page.
              (Handles the case where a customer was already logged in
               before their email was added to the block list.)
```

### Frontend pre-validation (REST endpoint)

```
POST /rest/V1/wb-blocked/validate
Body: { "email": "...", "phone": "..." }

Response:
  "" (empty string) → allowed
  "Error message"   → blocked, display to user
```

The JS mixins call this endpoint **before** submitting the order, so the error is shown instantly without a full page reload.

---

## Error Messages

| Trigger | Message shown |
|---------|--------------|
| Login (email/domain) | *"This email address has been restricted from accessing our store. Please contact customer support for assistance."* |
| Login (IP) | *"Your access has been restricted. Please contact customer support for assistance."* |
| Account creation | Same as login messages |
| Add to cart | Same as above |
| Order — email/domain | *"We are unable to place an order using this email address. Please contact customer support for assistance."* |
| Order — phone | *"We are unable to process orders from this phone number. Please contact customer support for assistance."* |
| Order — address | *"We are unable to deliver to the provided address. Please contact customer support for assistance."* |
| Order — IP | *"We are unable to process your order from your current location. Please contact customer support for assistance."* |
| Force logout | *"Your account access has been restricted. Please contact customer support for assistance."* |

---

## Architecture

```
WB/BlockedCustomerByEmail/
├── Api/
│   └── BlockValidationInterface.php      # REST endpoint interface
├── Helper/
│   └── BlockChecker.php                  # Central block-check logic (single source of truth)
├── Model/
│   ├── BlockValidation.php               # REST endpoint implementation
│   └── Config.php                        # Admin config reader
├── Observer/
│   └── ForceLogoutBlockedCustomer.php    # Session invalidation observer
├── Plugin/
│   ├── AccountManagementPlugin.php       # login + account creation gate
│   ├── CartPlugin.php                    # add-to-cart gate
│   └── QuoteManagementPlugin.php         # order submission gate
├── view/frontend/
│   ├── requirejs-config.js
│   └── web/js/mixin/
│       ├── place-order-action-mixin.js   # Default Magento checkout pre-validation
│       └── place-order-btn-mixin.js      # BSS One Step Checkout pre-validation
└── etc/
    ├── acl.xml
    ├── adminhtml/system.xml
    ├── config.xml
    ├── di.xml
    ├── frontend/events.xml
    ├── module.xml
    └── webapi.xml
```

---

## Contributing

Contributions, bug reports and feature requests are welcome.

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/your-feature`
3. Commit your changes: `git commit -m "Add your feature"`
4. Push and open a Pull Request

Please follow [PSR-2](https://www.php-fig.org/psr/psr-2/) coding standards.

---

## License

[MIT](LICENSE) © [Wajahat Bashir](https://github.com/wajahatbashir)
