define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';
    return function (config, button) {
        var output = $(button).next();
        $(button).on('click', function () {
            button.disabled = true;
            output.text($t('Checking saved settings…'));
            $.ajax({
                url: config.url,
                type: 'POST',
                dataType: 'json',
                timeout: 35000,
                data: {form_key: window.FORM_KEY, website: config.website}
            }).done(function (result) {
                output.text(result.message || $t('Refresh the page and try again.'));
            }).fail(function () {
                output.text($t('Refresh the page and try again.'));
            }).always(function () {
                button.disabled = false;
            });
        });
    };
});
