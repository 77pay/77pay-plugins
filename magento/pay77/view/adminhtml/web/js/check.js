define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';
    return function (config, element) {
        var panel = $(element).empty(),
            group = panel.closest('fieldset'),
            busy = false, dirty = false, state = config.state,
            tip = $t('Save the current API key and webhook public key before testing.'),
            actions = $('<div class="pay77-actions">').attr('title', tip).appendTo(panel),
            save = $('<button type="button">').text($t('Save Changes')).appendTo(actions),
            test = $('<button type="button" class="action-primary">').text($t('Test connection')).appendTo(actions),
            result = $('<p role="status" aria-live="polite">').appendTo(panel),
            rows = $('<div>').appendTo(panel),
            copyRow, url, output;

        $('<strong>').text($t('Webhook URL')).appendTo(panel);
        copyRow = $('<div class="pay77-actions">').appendTo(panel);
        url = $('<input readonly class="admin__control-text" aria-label="Webhook URL">')
            .val(config.webhook).appendTo(copyRow);
        $('<button type="button">').text($t('Copy URL')).appendTo(copyRow).on('click', function () {
            url[0].select();
            if (navigator.clipboard) {
                navigator.clipboard.writeText(config.webhook).then(function () {
                    result.text($t('URL copied.'));
                }).catch(function () { result.text($t('Copy the selected URL manually.')); });
            } else {
                result.text($t('Copy the selected URL manually.'));
            }
        });
        $('<p>').text($t('Save this URL in the same 77 Pay merchant account.')).appendTo(panel);
        output = $('<div>').appendTo(panel);
        if (config.readonly) {
            actions.remove();
            result.text($t('Select website or default scope to test.'));
        } else {
            $('<p>').text(config.store + ' · ' + $t('Test connection creates a real USD 1 order and invoice. An open test is reused. Payment is optional. Customer fees may increase the amount due.')).appendTo(panel);
        }

        function badge(label, value, good) {
            var line = $('<div class="pay77-line">').appendTo(rows);
            $('<span>').text(label).appendTo(line);
            $('<b>').text(value).toggleClass('verified', !!good).appendTo(line);
        }
        function render() {
            rows.empty();
            output.empty();
            badge($t('API connection'), state.checked ? $t('Read access') + ' · ' + state.checked + ' UTC' : $t('Not verified'), state.checked);
            badge($t('Public key'), state.bits ? 'RSA · ' + state.bits + ' bits' : $t('Check PEM'), state.bits);
            badge($t('Webhook'), state.signed ? $t('Signature verified') + ' · ' + state.signed + ' UTC' : $t('Waiting for signed notification'), state.signed);
            if (state.label) {
                $('<strong>').text(state.label).appendTo(output);
            }
            if (state.pay) {
                $('<a class="action-primary" target="_blank" rel="noopener noreferrer">')
                    .attr('href', state.pay).text($t('Pay test production invoice for 1 USD')).appendTo(output);
                $('<p>').text($t('Refresh this page one minute after payment.')).appendTo(output);
            } else if (state.complete) {
                $('<p>').text($t('Payment recorded. Test connection starts a new test.')).appendTo(output);
            } else if (state.blocked) {
                $('<p>').text($t('Check this order in Magento and 77 Pay before retrying. No new invoice will be created.')).appendTo(output);
            } else if (state.ended) {
                $('<p>').text($t('The previous invoice ended. You can start a new test.')).appendTo(output);
            }
            test.prop('disabled', busy || dirty || !state.saved);
            save.prop('disabled', busy);
        }
        group.on('input change', ':input', function (e) {
            if (!panel.has(e.target).length && e.originalEvent) {
                dirty = true;
                result.text(tip);
                render();
            }
        });
        save.on('click', function () { $('#save').trigger('click'); });
        test.on('click', function () {
            if (busy || dirty || !state.saved || config.readonly) { return; }
            busy = true;
            render();
            result.text($t('Checking saved keys and test order…'));
            $.ajax({
                url: config.url, type: 'POST', dataType: 'json', timeout: 80000,
                data: {form_key: window.FORM_KEY, website: config.website, create_test: 1, seen: state.order}
            }).done(function (data) {
                if (typeof data.order === 'number') { state = data; }
                result.text(data.message || (data.checked ? $t('Connection checked.') : $t('Refresh the page to check the order.')));
            }).fail(function () {
                result.text($t('Refresh this page and check the last order before retrying.'));
            }).always(function () {
                busy = false;
                render();
            });
        });
        render();
        if (!state.saved && !config.readonly) { result.text(tip); }
    };
});
