{extends file='page.tpl'}

{block name='page_title'}
  {l s='Payment was not completed' mod='pay77'}
{/block}

{block name='page_content'}
  <p>{l s='Order %reference% has not been paid through 77 Pay (invoice status: %status%).' sprintf=['%reference%' => $pay77_reference, '%status%' => $pay77_status] mod='pay77'}</p>
  <p>{l s='You can place the order again or contact us if you believe the payment went through.' mod='pay77'}</p>
  <p>
    <a class="btn btn-primary" href="{$pay77_history_url|escape:'htmlall':'UTF-8'}">{l s='My orders' mod='pay77'}</a>
    <a class="btn btn-secondary" href="{$pay77_home_url|escape:'htmlall':'UTF-8'}">{l s='Back to the shop' mod='pay77'}</a>
  </p>
{/block}
