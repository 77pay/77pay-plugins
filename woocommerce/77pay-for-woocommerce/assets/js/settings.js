(() => {
 const panel = document.getElementById('pay77-panel');
 if (!panel) return;
 const copy = document.getElementById('pay77-copy');
 const message = document.getElementById('pay77-message');
 const btn = document.getElementById('pay77-test');
 const form = panel.closest('form');
 const reset = document.getElementById('pay77-reset-urls');
 if (reset) reset.onclick = () => {
  for (const key of ['success_url', 'fail_url']) {
   const input = form.elements['woocommerce_pay77_' + key];
   input.value = '';
   input.dispatchEvent(new Event('input', { bubbles: true }));
  }
 };
 const fields = '[name^="woocommerce_pay77_"]';
 const dirty = () => Array.from(form.querySelectorAll(fields)).some(field => {
  if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
  if (field.options) return Array.from(field.options).some(option => option.selected !== option.defaultSelected);
  return field.value !== field.defaultValue;
 });
 for (const event of ['change', 'input']) form.addEventListener(event, e => {
  if (!e.target.matches(fields)) return;
  message.textContent = dirty() ? message.dataset.dirty : '';
 });
 if (copy) copy.onclick = async () => {
  const field = document.getElementById('pay77-url');
  try { await navigator.clipboard.writeText(field.value); }
  catch (_) { field.select(); if (!document.execCommand('copy')) return; }
  copy.textContent = copy.dataset.done;
 };
 btn.addEventListener('click', event => {
  if (dirty()) {
   event.preventDefault();
   message.textContent = message.dataset.dirty;
   return;
  }
  if (btn.getAttribute('aria-busy') === 'true') {
   event.preventDefault();
   return;
  }
  btn.setAttribute('aria-busy', 'true');
  btn.textContent = btn.dataset.progress;
 });
 window.addEventListener('pageshow', event => {
  if (event.persisted && btn.hasAttribute('aria-busy')) location.reload();
 });
})();
