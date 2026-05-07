/**
 * WB_BlockedCustomerByEmail — place-order action mixin
 *
 * Works with DEFAULT Magento 2 checkout (Magento_Checkout/js/action/place-order).
 * Pre-validates the email/phone/IP via REST before the order API call is made,
 * then adds the error to the payment step's native messageContainer so it appears
 * in the standard checkout error area.
 *
 * For BSS One Step Checkout the button-level mixin (place-order-btn-mixin.js)
 * already pre-validates before this fires, so this acts as a secondary safety net.
 */
define([
    'jquery',
    'mage/utils/wrapper',
    'Magento_Customer/js/model/customer',
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/model/full-screen-loader'
], function ($, wrapper, customer, quote, fullScreenLoader) {
    'use strict';

    return function (placeOrderAction) {

        return wrapper.wrap(placeOrderAction, function (originalAction, paymentData, messageContainer) {

            var email = '';
            if (customer.isLoggedIn()) {
                var cd = customer.customerData;
                email = (cd && cd.email) ? cd.email : '';
            } else {
                email = quote.guestEmail
                    || $('form[data-role=email-with-possible-login] input[name=username]').val()
                    || '';
            }

            var phone = $('input[name="telephone"]').first().val() || '';

            // No email to validate — let the server gate handle it.
            if (!email) {
                return originalAction(paymentData, messageContainer);
            }

            var deferred    = $.Deferred();
            var serviceUrl  = (window.BASE_URL || '/') + 'rest/V1/wb-blocked/validate';

            $.ajax({
                url:         serviceUrl,
                method:      'POST',
                contentType: 'application/json',
                data:        JSON.stringify({ email: email, phone: phone }),

                success: function (response) {
                    if (response && String(response).length > 0) {
                        // Blocked — show message in the checkout's native error container
                        // and reject the deferred so the payment method re-enables its button.
                        fullScreenLoader.stopLoader();
                        messageContainer.addErrorMessage({ message: String(response) });
                        deferred.reject();
                    } else {
                        // Allowed — hand off to the real place-order action.
                        originalAction(paymentData, messageContainer)
                            .done(function () { deferred.resolve.apply(deferred, arguments); })
                            .fail(function () { deferred.reject.apply(deferred, arguments); });
                    }
                },

                error: function () {
                    // Network/server error — proceed; server-side gate still blocks if needed.
                    originalAction(paymentData, messageContainer)
                        .done(function () { deferred.resolve.apply(deferred, arguments); })
                        .fail(function () { deferred.reject.apply(deferred, arguments); });
                }
            });

            return deferred.promise();
        });
    };
});
