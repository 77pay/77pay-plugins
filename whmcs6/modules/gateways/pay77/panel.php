<?php defined('WHMCS') or exit; ?>
<style>
#Payment-Gateway-Config-pay77 td.fieldlabel{vertical-align:top;padding-top:9px;width:22%;overflow-wrap:anywhere}
#Payment-Gateway-Config-pay77 td.fieldarea{vertical-align:top}
#Payment-Gateway-Config-pay77 input.form-control,#Payment-Gateway-Config-pay77 textarea{max-width:100%;box-sizing:border-box}
#Payment-Gateway-Config-pay77 textarea{display:block;width:100%}
#Payment-Gateway-Config-pay77 .p77cell{padding:10px 5px}
#Payment-Gateway-Config-pay77{table-layout:fixed;width:100%}
#Payment-Gateway-Config-pay77 td.fieldarea{padding:9px 5px;overflow-wrap:anywhere}
#Payment-Gateway-Config-pay77 .p77heading{font-size:16px;font-weight:600;padding:18px 5px 8px;border-top:1px solid #d5dee6}
#Payment-Gateway-Config-pay77 .p77required{color:#ba2020;font-weight:bold}
#Payment-Gateway-Config-pay77 .p77wide{display:block;width:100%;max-width:100%;min-width:0;box-sizing:border-box}
#Payment-Gateway-Config-pay77 .p77help code{white-space:normal;overflow-wrap:anywhere}
#Payment-Gateway-Config-pay77 .select2-container{max-width:100%}
/* Select2 measures the placeholder before the gateway panel is visible. */
#Payment-Gateway-Config-pay77 .p77coins .select2-search--inline:only-child,
#Payment-Gateway-Config-pay77 .p77coins .select2-search--inline:only-child .select2-search__field{
 width:100%!important;max-width:100%;min-width:0;box-sizing:border-box
}
@media(max-width:767px){
 #Payment-Gateway-Config-pay77,#Payment-Gateway-Config-pay77 tbody,#Payment-Gateway-Config-pay77 tr,#Payment-Gateway-Config-pay77 tr td{display:block;width:100%;box-sizing:border-box}
 #Payment-Gateway-Config-pay77 td.fieldlabel{width:100%;text-align:left;font-weight:600}
 #Payment-Gateway-Config-pay77 td.fieldlabel:empty{display:none}
}
#Payment-Gateway-Config-pay77 .p77save{display:flex;align-items:center;gap:8px 12px;flex-wrap:wrap;margin-top:12px}
#Payment-Gateway-Config-pay77 .p77save small{flex:1 1 190px}
#pay77-panel{font:14px/1.5 system-ui,sans-serif;color:#20364a;background:#fff;border:1px solid #cddbe6;border-radius:8px;padding:16px;margin:0;white-space:normal}
#pay77-panel .p77checkwrap{position:relative;display:inline-flex;max-width:100%}
#pay77-panel #p77check:disabled{pointer-events:none}
#pay77-panel .p77checkwrap:focus{outline:2px solid #337ab7;outline-offset:3px}
#pay77-panel #p77tip{display:none;position:absolute;z-index:20;right:0;bottom:100%;width:min(265px,70vw);box-sizing:border-box;padding:9px 12px;background:#20364a;color:#fff;border-radius:6px;white-space:normal;text-align:left;font:13px/1.45 system-ui,sans-serif}
#pay77-panel .p77checkwrap:hover #p77tip,#pay77-panel .p77checkwrap:focus-within #p77tip{display:block}
#pay77-panel{container-type:inline-size}
@container(max-width:420px){#pay77-panel .p77checkwrap{margin-left:auto}#pay77-panel #p77tip{width:min(265px,95cqw)}}
#pay77-panel .p77row{display:flex;gap:8px 18px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin:8px 0}
#Payment-Gateway-Config-pay77 .p77save .p77tag,#pay77-panel .p77tag{padding:4px 10px;border-radius:6px;font-weight:600;overflow-wrap:anywhere}
#Payment-Gateway-Config-pay77 .p77save .ok,#pay77-panel .ok{background:#e2f6ec;color:#106043}
#Payment-Gateway-Config-pay77 .p77save .bad,#pay77-panel .bad{background:#ffebea;color:#9e2920}
#Payment-Gateway-Config-pay77 .p77save .off,#pay77-panel .off{background:#fff3d4;color:#774907}
#pay77-panel small,.p77help{display:block;color:#506476;font-size:13px;font-weight:400;margin:5px 0}
#pay77-panel input{flex:1;min-width:0;font-family:monospace}
#pay77-panel #p77url,#pay77-panel #p77copy{height:36px;box-sizing:border-box}
#pay77-panel .p77copyrow{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
#pay77-panel .btn{max-width:100%;white-space:normal}
#pay77-panel #p77notice:not(:empty){margin-top:10px;font-weight:600}
#pay77-panel .p77tag{max-width:100%;white-space:normal}
#pay77-panel hr{margin:14px 0}
#pay77-panel .p77test{margin-top:14px;padding:12px;background:#f1f7fb;border-radius:6px}
#pay77-panel .p77test a{white-space:normal;margin-top:6px;color:white}
</style>
<section hidden id="pay77-panel" aria-label="77 Pay connection">
<div class="p77row"><strong style="font-size:17px">77 Pay · Connection status</strong>
<span class="p77checkwrap">
<button class="btn btn-primary btn-sm" type="button" id="p77check" aria-describedby="p77tip">Test connection</button>
<span id="p77tip" role="tooltip">Save your current API key and webhook public key before testing. Test connection uses the last saved settings.</span>
</span></div>
<div id="p77result" data-keys="<?= ($api!=='' && $pem!=='') ? 'yes' : 'no' ?>" data-ticket="<?= $ticket ?>" data-previous="<?= $previous ?>" aria-live="polite">
<?php foreach($rows as $name=>list($state,$label)): ?>
<div class="p77row"><span><?= $name ?></span><span class="p77tag <?= $state ?>"><?= htmlspecialchars($label,ENT_QUOTES,'UTF-8') ?></span></div>
<?php endforeach; ?>
<small>API checked at <?= gmdate('H:i:s',$cache['at']) ?> UTC using saved settings. A signed notification confirms that the public key matches the sender.</small>
<div class="p77test">
<?php if (!empty($test['url'])): ?>
<strong><?= htmlspecialchars($test['message'],ENT_QUOTES,'UTF-8') ?></strong>
<small>Test with a real 1 USD invoice. If the customer covers the fee, 77 Pay adds it at checkout.</small>
<a class="btn btn-success" target="_blank" rel="noopener noreferrer" href="<?= htmlspecialchars($test['url'],ENT_QUOTES,'UTF-8') ?>">Pay test production invoice for 1 USD</a>
<small><strong>After payment, wait one minute and refresh this page</strong> to check the invoice status. If the payment is still processing, check again later. Do not pay twice.</small>
<?php elseif (!empty($test['paid'])): ?>
<strong><?= htmlspecialchars($test['message'],ENT_QUOTES,'UTF-8') ?></strong>
<small>Click Test connection again to create a new real 1 USD invoice. No payment is taken automatically.</small>
<?php elseif (!empty($test['message'])): ?>
<strong><?= htmlspecialchars($test['message'],ENT_QUOTES,'UTF-8') ?></strong>
<?php else: ?>
<strong>Test a live payment</strong>
<small>Click Test connection to check your saved settings. If successful, 77 Pay creates a dedicated test client and a real 1 USD invoice in WHMCS. You choose whether to pay. Repeating the check reuses the same invoice.</small>
<?php endif; ?>
</div>
</div>
<hr>
<strong>Webhook URL</strong>
<?php if ($available): ?>
<div class="p77row p77copyrow"><input type="text" aria-label="Webhook URL" readonly class="form-control" id="p77url" value="<?= htmlspecialchars($url,ENT_QUOTES,'UTF-8') ?>"><button class="btn btn-default" id="p77copy" type="button">Copy URL</button></div>
<small>In the 77 Pay dashboard, open the same merchant account, paste this address into Webhook URL and save. <a href="https://docs.77.me" target="_blank" rel="noopener">Documentation ↗</a></small>
<?php else: ?>
<small>Set a publicly accessible HTTPS System URL in WHMCS General Settings. A local address cannot receive notifications.</small>
<?php endif; ?>
<div id="p77notice" role="status"></div>
</section>
<script>
(function(){
 const box=document.getElementById('pay77-panel');
 const form=Array.from(document.forms).find(f=>f.elements.module && f.elements.module.value==='pay77' && f.elements['field[publicKey]']);
 if(!box||!form)return;
 const pem=form.elements['field[publicKey]'], api=form.elements['field[apiKey]'];
 pem.spellcheck=false; pem.style.fontFamily='monospace'; pem.style.fontSize='13px';
 const host=pem.closest('td')||pem.parentNode;
 const submit=form.querySelector('input[type="submit"],button[type="submit"],button:not([type])');
 const actions=document.createElement('div'),save=document.createElement('button'),hint=document.createElement('small');
 actions.className='p77save';
 save.id='p77save';save.type='button';save.className='btn btn-primary';
 save.textContent=(submit && (submit.tagName==='INPUT' ? submit.value : submit.textContent.trim())) || 'Save Changes';
 hint.className='p77help';hint.id='p77savehint';
 hint.textContent='Save both keys and all other settings, then click Test connection below. Saving does not create an invoice.';
 save.setAttribute('aria-describedby',hint.id);
 save.onclick=()=>{
    if(submit)submit.click();
    else if(form.requestSubmit)form.requestSubmit();
    else if(form.reportValidity())form.submit();
 };
 actions.appendChild(save);actions.appendChild(hint);host.appendChild(actions);
 const row=host.closest('tr');
 if(row && row.parentElement && host.tagName==='TD'){
    const field=k=>form.querySelector('[name="field['+k+']"]:not([type=hidden])');
    const section=document.createElement('tr');
    const spacer=section.insertCell();
    spacer.className='fieldlabel';
    spacer.setAttribute('aria-hidden','true');
    const cell=section.insertCell();
    cell.className='fieldarea p77cell';
    row.after(section);
    cell.appendChild(box);
    const name=field('name');
    if(name) section.after(name.closest('tr'));
    for(const [key,title] of [['name','Checkout settings'],['feePayer','Payment options'],['successUrl','Redirect settings'],['debug','Advanced settings']]){
       if(!field(key))continue;
       const heading=document.createElement('tr'), label=heading.insertCell();
       label.className='p77heading'; label.colSpan=row.cells.length; label.textContent=title;
       if(key==='successUrl'){
          const hint=document.createElement('small');hint.className='p77help';
          hint.textContent='Optional HTTPS links for new invoices. Replace shop.example with your domain. WHMCS inserts the invoice number for {order_id}. Returning to a page does not confirm payment.';
          label.appendChild(hint);
       }
       field(key).closest('tr').before(heading);
    }
    for(const key of ['apiKey','publicKey','expirationTime']){
       const input=field(key);
       if(!input)continue;
       input.setAttribute('aria-required','true');
       const star=document.createElement('span');star.className='p77required';star.title='Required';star.textContent=' *';
       input.closest('tr').cells[0].appendChild(star);
    }
    for(const key of ['apiKey','publicKey','name','invoiceTitle','invoiceDescription','successUrl','failUrl']){
       if(field(key))field(key).classList.add('p77wide');
    }
 }else host.appendChild(box);
 box.hidden=false;
 for(const [field,help] of [['visible','Enable this to offer 77 Pay at checkout.'],['name','Customers see this payment method name on orders and invoices.']]){
    const input=form.elements['field['+field+']'];
    if(input && input.parentNode){const hint=document.createElement('small');hint.className='p77help';hint.textContent=help;input.parentNode.appendChild(hint);}
 }
 const status=box.querySelector('#p77notice'),test=box.querySelector('#p77check'),copy=box.querySelector('#p77copy');
 function disableTest(disabled){
   test.disabled=disabled;
   test.parentElement.tabIndex=disabled?0:-1;
 }
 disableTest(<?= ($api==='' || $pem==='') ? 'true' : 'false' ?>);
 let revision=0,requestId=0;
 function feedback(text,state){
    hint.textContent=text;
    hint.className='p77help';
    if(state)hint.classList.add('p77tag',state);
 }
 hint.setAttribute('role','status');
 function dirty(){
    revision++;
    disableTest(true);
    box.querySelector('#p77result').hidden=true;
    status.textContent='';
    feedback('Save Changes before testing the updated settings.','off');
 }
 // WHMCS submits gateway settings via AJAX without rebuilding the form.
 if(window.jQuery){
    jQuery(document).on('ajaxSend.pay77',function(event,xhr,options){
       if(options.type!=='POST' || typeof options.data!=='string')return;
       const dest=new URL(options.url,location.href);
       if(dest.origin!==location.origin || !dest.pathname.endsWith('/configgateways.php'))return;
       const fields=new URLSearchParams(options.data);
       if(fields.get('module')!=='pay77' || !fields.has('field[publicKey]'))return;
       const at=revision,id=++requestId;
       const current=()=>id===requestId && revision===at;
       disableTest(true);
       save.disabled=true;
       feedback('Saving settings…');
       status.textContent='';
       xhr.always(function(){refreshSaved();});
       async function refreshSaved(){
          let saved=false;
          try{
             if(!current())return;
             const data=xhr.responseJSON || JSON.parse(xhr.responseText);
             if(xhr.status!==200 || !data || data.success!==true)throw Error();
             saved=true;
             feedback('Saved. Checking your settings…');
             // GET refreshes the API status and the ticket without creating an invoice.
             const r=await fetch('configgateways.php?manage=pay77',{credentials:'same-origin',cache:'no-store'});
             const doc=new DOMParser().parseFromString(await r.text(),'text/html');
             if(!current())return;
             const result=doc.querySelector('#p77result');
             if(!r.ok || !result || !result.dataset.ticket)throw Error();
             box.querySelector('#p77result').replaceWith(result);
             const ready=result.dataset.keys==='yes';
             disableTest(!ready);
             feedback(ready?'Settings saved. You can now click Test connection.':'Settings saved. Enter both keys before testing.',ready?'ok':'off');
          }catch(e){
             if(current())feedback(saved?'Saved. Reload the page to refresh the connection status.':'Could not confirm the save. Check the form and try again.','bad');
          }finally{
             if(id===requestId)save.disabled=false;
          }
       }
    });
 }
 const coins=form.elements['field[acceptedCrypto]'], life=form.elements['field[expirationTime]'];
 if(life){if(!life.value)life.value='30';life.type='number';life.min=5;life.max=1440;life.step=1;life.required=true;}
 if(coins){
   (coins.closest('td')||coins.parentNode).classList.add('p77coins');
   const selected=coins.value.toUpperCase().split(/[\s,;]+/).filter(Boolean);
   const list=document.createElement('select');
   list.multiple=true; list.size=5; list.style.width='100%';
   list.setAttribute('aria-label','Accepted cryptocurrencies');
   for(const code of new Set([...selected,'BTC','ETH','USDT','USDC','TON','SOL','LTC','TRX','XMR','BNB','ZEC','DAI'])){
     list.add(new Option(code,code,false,selected.includes(code)));
   }
   coins.before(list); coins.type='hidden';
   const sync=()=>{coins.value=Array.from(list.selectedOptions,x=>x.value).join(',');dirty();};
   list.addEventListener('change',sync);
   if(window.jQuery && jQuery.fn.select2){
     jQuery(list).select2({width:'100%',tags:true,placeholder:'All currencies',tokenSeparators:[',',' ']}).on('change',sync);
   }
 }
 const redirects=['successUrl','failUrl'].map(k=>form.elements['field['+k+']']);
 if(redirects.every(Boolean)){
   const reset=document.createElement('button');
   reset.style.display='block';reset.type='button';reset.className='btn btn-default btn-sm';reset.textContent='Restore default URLs';
   reset.onclick=()=>{redirects.forEach(el=>{el.value='';el.setCustomValidity('');});dirty();};
   redirects[1].parentNode.appendChild(reset);
   for(const input of redirects){
     input.addEventListener('input',()=>{
       const value=input.value.trim().split('{order_id}').join('123');
       let ok=!value;
       try{const u=new URL(value);ok=u.protocol==='https:' && u.hostname.includes('.') && !u.username && !u.password && !/[{}\\\s]/.test(value) && value.length<=500;}catch(e){}
       input.setCustomValidity(ok?'':'Enter an HTTPS URL or clear this field.');
       dirty();
     });
   }
 }
 for(const name of ['visible','name','feePayer','invoiceTitle','invoiceDescription']){
   const input=form.elements['field['+name+']'];
   if(input){input.addEventListener('input',dirty);input.addEventListener('change',dirty);}
 }
 [api,pem,life,form.querySelector('input[type=checkbox][name="field[debug]"]')].forEach(el=>el&&el.addEventListener('input',dirty));
 if(copy)copy.onclick=async function(){
   const input=box.querySelector('#p77url');input.select();
   let done=false;
   try{await navigator.clipboard.writeText(input.value);done=true;}catch(e){try{done=document.execCommand('copy');}catch(ignore){}}
   status.textContent=done?'Webhook URL copied.':'URL selected. Press Ctrl+C or ⌘C to copy.';
 };
 test.onclick=async function(){
    disableTest(true);test.textContent='Checking…';status.textContent='Checking saved settings…';
    try{
       const current=box.querySelector('#p77result').dataset;
       const body=new URLSearchParams({pay77_test:'production-usd',pay77_previous:current.previous,token:form.elements.token.value});
       const r=await fetch('configgateways.php',{method:'POST',body,credentials:'same-origin',cache:'no-store',headers:{'X-Pay77-Check':current.ticket}});
       const result=new DOMParser().parseFromString(await r.text(),'text/html').getElementById('p77result');
       const old=box.querySelector('#p77result');
       if(!result||!r.ok)throw Error();
       if(!old.hidden){old.replaceWith(result);status.textContent='';}
    }catch(e){status.textContent='Could not refresh. Reload this page and confirm your admin password if prompted.';}
    test.textContent='Test connection';
    disableTest(box.querySelector('#p77result').hidden);
 };
})();
</script>
