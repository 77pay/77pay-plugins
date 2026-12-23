{$statuses = fn_get_simple_statuses($smarty.const.STATUSES_ORDER, true, true)}
{$currencies = fn_get_currencies()}
{$webhook_url = "payment_notification.notify?payment=pay77"|fn_url:"C"}
{$cron_url = "payment_notification.notify?payment=pay77&pay77=cron&token=`$processor_params.cron_token`"|fn_url:"C"}

<div class="control-group">
    <label class="control-label" for="pay77_api_key">{__("pay77.api_key")}:</label>
    <div class="controls">
        <input type="password" name="payment_data[processor_params][api_key]" id="pay77_api_key" value="{$processor_params.api_key}" size="60" autocomplete="new-password" />
        <p class="muted description">{__("pay77.api_key_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="pay77_api_base_url">{__("pay77.api_base_url")}:</label>
    <div class="controls">
        <input type="text" name="payment_data[processor_params][api_base_url]" id="pay77_api_base_url" value="{if $processor_params.api_base_url}{$processor_params.api_base_url}{else}https://77.me/api{/if}" size="60" />
        <p class="muted description">{__("pay77.api_base_url_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="pay77_public_key">{__("pay77.public_key")}:</label>
    <div class="controls">
        <textarea name="payment_data[processor_params][public_key]" id="pay77_public_key" rows="6" cols="60" class="input-large">{$processor_params.public_key}</textarea>
        <p class="muted description">{__("pay77.public_key_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="pay77_accepted_crypto">{__("pay77.accepted_crypto")}:</label>
    <div class="controls">
        <input type="text" name="payment_data[processor_params][accepted_crypto]" id="pay77_accepted_crypto" value="{$processor_params.accepted_crypto}" size="60" />
        <p class="muted description">{__("pay77.accepted_crypto_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="pay77_expiration_time">{__("pay77.expiration_time")}:</label>
    <div class="controls">
        <input type="text" name="payment_data[processor_params][expiration_time]" id="pay77_expiration_time" value="{if $processor_params.expiration_time}{$processor_params.expiration_time}{else}30{/if}" size="5" />
        <p class="muted description">{__("pay77.expiration_time_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="pay77_currency">{__("pay77.currency")}:</label>
    <div class="controls">
        <select name="payment_data[processor_params][currency]" id="pay77_currency">
            <option value="">{__("pay77.currency_primary")}</option>
            {foreach from=$currencies key="code" item="currency"}
                <option value="{$code}"{if $processor_params.currency == $code} selected="selected"{/if}>{$code} - {$currency.description}</option>
            {/foreach}
        </select>
        <p class="muted description">{__("pay77.currency_tip")}</p>
    </div>
</div>

{foreach from=["status_pending" => "N", "status_paid" => "P", "status_expired" => "I", "status_failed" => "F", "status_mismatch" => "Y"] key="field" item="default"}
    <div class="control-group">
        <label class="control-label" for="pay77_{$field}">{__("pay77.`$field`")}:</label>
        <div class="controls">
            <select name="payment_data[processor_params][{$field}]" id="pay77_{$field}">
                {foreach from=$statuses key="code" item="name"}
                    <option value="{$code}"{if ($processor_params.$field|default:$default) == $code} selected="selected"{/if}>{$name}</option>
                {/foreach}
            </select>
            <p class="muted description">{__("pay77.`$field`_tip")}</p>
        </div>
    </div>
{/foreach}

<div class="control-group">
    <label class="control-label" for="pay77_cron_token">{__("pay77.cron_token")}:</label>
    <div class="controls">
        <input type="text" name="payment_data[processor_params][cron_token]" id="pay77_cron_token" value="{$processor_params.cron_token}" size="60" />
        <p class="muted description">{__("pay77.cron_token_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label" for="pay77_debug">{__("pay77.debug")}:</label>
    <div class="controls">
        <input type="hidden" name="payment_data[processor_params][debug]" value="N" />
        <input type="checkbox" name="payment_data[processor_params][debug]" id="pay77_debug" value="Y"{if $processor_params.debug == "Y"} checked="checked"{/if} />
        <p class="muted description">{__("pay77.debug_tip")}</p>
    </div>
</div>

<div class="control-group">
    <label class="control-label">{__("pay77.endpoints")}:</label>
    <div class="controls">
        <p><strong>{__("pay77.webhook_url")}</strong><br /><code>{$webhook_url}</code></p>
        <p><strong>{__("pay77.cron_url")}</strong><br /><code>{$cron_url}</code></p>
        <p class="muted description">{__("pay77.endpoints_tip")}</p>
    </div>
</div>
