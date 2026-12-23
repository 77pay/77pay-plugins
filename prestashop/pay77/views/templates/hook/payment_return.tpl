<section class="pay77-payment-return">
  {if $pay77_status == 'paid'}
    <p>{l s='Your 77 Pay payment has been received. Thank you!' mod='pay77'}</p>
  {elseif $pay77_pending}
    <p>{l s='Your 77 Pay payment is being confirmed. The order will be updated automatically once the payment is received.' mod='pay77'}</p>
    {if $pay77_payment_url}
      <p><a class="btn btn-primary" href="{$pay77_payment_url|escape:'htmlall':'UTF-8'}">{l s='Open the payment page' mod='pay77'}</a></p>
    {/if}
  {else}
    <p>{l s='The 77 Pay payment was not completed. Please contact us if you have already paid.' mod='pay77'}</p>
  {/if}
  {if $pay77_invoice_id}
    <p class="text-muted">{l s='Invoice' mod='pay77'}: {$pay77_invoice_id|escape:'htmlall':'UTF-8'}</p>
  {/if}
</section>
