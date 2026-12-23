<div class="card mt-2" id="pay77-order-side">
  <div class="card-header"><h3 class="card-header-title">77 Pay</h3></div>
  <div class="card-body">
    <p class="mb-1">{l s='Invoice' mod='pay77'}:
      {if $pay77_payment_url}<a href="{$pay77_payment_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener">{$pay77_invoice_id|escape:'htmlall':'UTF-8'}</a>{else}{$pay77_invoice_id|escape:'htmlall':'UTF-8'}{/if}
    </p>
    <p class="mb-1">{l s='Expected amount' mod='pay77'}: {$pay77_expected|escape:'htmlall':'UTF-8'}</p>
    <p class="mb-0">{l s='Last known status' mod='pay77'}: {$pay77_last_status|escape:'htmlall':'UTF-8'}</p>
  </div>
</div>
