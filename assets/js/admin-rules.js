/* Page edit screen: add and remove listing rules. */
(() => {
  const box = document.querySelector('[data-promoctl-rules]');
  if (!box) return;
  const list = box.querySelector('[data-promoctl-rule-list]');
  const select = box.querySelector('[data-promoctl-rule-field]');
  let added = 0;

  box.addEventListener('click', (event) => {
    if (event.target.closest('[data-promoctl-rule-remove]')) {
      event.target.closest('li').remove();
      return;
    }
    if (!event.target.closest('[data-promoctl-rule-add]') || !select.value) return;
    const template = box.querySelector(`template[data-field="${select.value}"]`);
    added += 1;
    list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__index__', `new${added}`));
    select.value = '';
  });
})();
