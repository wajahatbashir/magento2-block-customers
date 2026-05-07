/**
 * WB_BlockedCustomerByEmail — place-order-btn mixin
 *
 * Intercepts BSS One Step Checkout's placeOrderContinue() to pre-validate
 * the email, phone and IP via a lightweight REST call. Shows a prominent error
 * message before the Place Order button if the user is blocked — works for
 * both guests and logged-in customers.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Customer/js/model/customer',
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/model/full-screen-loader'
], function ($, $t, customer, quote, fullScreenLoader) {
    'use strict';

    var ERROR_DIV_ID = 'wb-blocked-order-error';

    return function (PlaceOrderBtn) {

        return PlaceOrderBtn.extend({

            /**
             * Override placeOrderContinue.
             * Called after form validation + shipping address selection.
             * We pre-validate here before the heavy shipping-info save + place-order flow.
             */
            placeOrderContinue: function () {
                var self       = this;
                // Capture _super synchronously — accessing it inside an async callback
                // would find the wrong value because Magento's _super stack is unwound.
                var superFn    = this._super;
                var email      = self._getEmail();
                var phone      = self._getPhone();

                // No email available yet — skip pre-check (server gate still runs).
                if (!email) {
                    superFn.call(self);
                    return;
                }

                self._clearBlockedMessage();

                var serviceUrl = (window.BASE_URL || '/') + 'rest/V1/wb-blocked/validate';

                $.ajax({
                    url:         serviceUrl,
                    method:      'POST',
                    contentType: 'application/json',
                    data:        JSON.stringify({ email: email, phone: phone }),

                    success: function (response) {
                        // REST endpoint returns empty string = allowed, non-empty = error message.
                        if (response && String(response).length > 0) {
                            fullScreenLoader.stopLoader();
                            self._showBlockedMessage(String(response));
                        } else {
                            superFn.call(self);
                        }
                    },

                    error: function () {
                        // Network/server error — let the server-side gate handle it.
                        superFn.call(self);
                    }
                });
            },

            // ── helpers ──────────────────────────────────────────────────

            /**
             * Resolve the email to validate.
             * Guest: read the email field / quote.guestEmail.
             * Logged-in: read from the customer data.
             *
             * @return {string}
             */
            _getEmail: function () {
                if (customer.isLoggedIn()) {
                    var cd = customer.customerData;
                    return (cd && cd.email) ? cd.email : '';
                }
                // quote.guestEmail is set when the guest confirms their email
                if (quote.guestEmail) {
                    return quote.guestEmail;
                }
                // Fallback: read the visible email input
                return $('form[data-role=email-with-possible-login] input[name=username]').val() || '';
            },

            /**
             * Get the telephone from the billing address form (first match).
             *
             * @return {string}
             */
            _getPhone: function () {
                return $('input[name="telephone"]').first().val() || '';
            },

            /**
             * Show a prominent error message directly above the Place Order button.
             *
             * We intentionally do NOT use Magento's .message-error class here because
             * that class adds a ::before pseudo-element icon (theme-controlled) whose
             * left offset cannot be corrected with inline padding — it overlaps the text.
             * Instead we render a self-contained error box that is consistent across themes.
             *
             * @param {string} message
             */
            _showBlockedMessage: function (message) {
                this._clearBlockedMessage();

                var $msg = $('<div>', { id: ERROR_DIV_ID })
                    .css({
                        background:    '#fdf0ef',
                        border:        '1px solid #e22626',
                        borderLeft:    '4px solid #e22626',
                        borderRadius:  '4px',
                        color:         '#333333',
                        fontSize:      '1.4rem',
                        fontWeight:    '400',
                        lineHeight:    '1.5',
                        margin:        '0 0 15px 0',
                        padding:       '12px 16px',
                        boxSizing:     'border-box'
                    });

                $msg.append(
                    $('<span>').css({ color: '#e22626', fontWeight: '700', marginRight: '8px' }).text('✕'),
                    $('<span>').text(message)
                );

                // Insert directly before the .actions-toolbar that wraps the button.
                // BSS template: <div class="actions-toolbar"><div class="primary">
                //   <button class="btn-placeorder"> ... </button>
                var $toolbar = $('.btn-placeorder').closest('.actions-toolbar');
                if ($toolbar.length) {
                    $toolbar.before($msg);
                } else {
                    $('.bss-onestepcheckout').prepend($msg);
                }

                $('html, body').animate(
                    { scrollTop: Math.max(0, $msg.offset().top - 100) },
                    350
                );
            },

            /**
             * Remove any previously inserted error message.
             */
            _clearBlockedMessage: function () {
                $('#' + ERROR_DIV_ID).remove();
            }
        });
    };
});
