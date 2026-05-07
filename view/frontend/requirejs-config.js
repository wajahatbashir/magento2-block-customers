var config = {
    config: {
        mixins: {
            /**
             * Default Magento 2 checkout compatibility.
             * Pre-validates via REST before the place-order API call and surfaces
             * the error in the payment step's native message container.
             */
            'Magento_Checkout/js/action/place-order': {
                'WB_BlockedCustomerByEmail/js/mixin/place-order-action-mixin': true
            },

            /**
             * BSS One Step Checkout enhanced UX.
             * Pre-validates before the shipping-save flow starts and shows a
             * prominent error directly above the Place Order button.
             * Runs earlier in the flow than the action mixin above.
             */
            'Bss_OneStepCheckout/js/view/place-order-btn': {
                'WB_BlockedCustomerByEmail/js/mixin/place-order-btn-mixin': true
            }
        }
    }
};
