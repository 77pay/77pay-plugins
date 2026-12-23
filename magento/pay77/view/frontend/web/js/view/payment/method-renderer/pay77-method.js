define([
    'Magento_Checkout/js/view/payment/default',
    'Magento_Checkout/js/model/full-screen-loader'
], function (Component, fullScreenLoader) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Pay77_Payment/payment/pay77',
            redirectAfterPlaceOrder: false
        },

        getConfig: function () {
            return window.checkoutConfig.payment.pay77 || {};
        },

        getTitle: function () {
            return this.getConfig().title || '77 Pay';
        },

        getDescription: function () {
            return this.getConfig().description || '';
        },

        getLogoUrl: function () {
            return this.getConfig().logoUrl || '';
        },

        afterPlaceOrder: function () {
            fullScreenLoader.startLoader();
            window.location.replace(this.getConfig().redirectUrl);
        }
    });
});
