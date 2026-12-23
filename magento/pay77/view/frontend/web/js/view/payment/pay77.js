define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'pay77',
        component: 'Pay77_Payment/js/view/payment/method-renderer/pay77-method'
    });

    return Component.extend({});
});
