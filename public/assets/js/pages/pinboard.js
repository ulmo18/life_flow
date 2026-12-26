document.querySelectorAll('[data-pinboard-entry]').forEach((entry) => {
  const opener = entry.querySelector('[data-pinboard-classify-open]');
  const sheet = document.getElementById(opener?.getAttribute('aria-controls'));
  if (!sheet || typeof sheet.showModal !== 'function') return;
  const apply = sheet.querySelector('[data-pinboard-classify-apply]');
  const fields = sheet.querySelector('.pinboard-classify-fields');
  const selectedType = () => fields.querySelector('[data-pinboard-type]:checked');
  const title = fields.querySelector('[data-pinboard-title]');
  const placeholders = JSON.parse(title.dataset.placeholders);
  const controls = Array.from(sheet.querySelectorAll('input,select,textarea'));
  let original = [];
  let applied = false;
  let modal = false;
  const update = () => {
    const type = selectedType().value;
    title.placeholder = placeholders[type] ?? '';
    title.maxLength = type === 'routine' ? 60 : 80;
    window.LifeFlowTimePicker?.sync(sheet);
  };
  const open = () => {
    if (sheet.open) return;
    original = controls.map(field => [field.value, field.checked]);
    applied = false;
    sheet.showModal();
    modal = true;
  };
  opener.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    try {
      open();
      if (modal) event.preventDefault();
    } catch {
      // Let the link open the server-rendered sheet if modal opening fails.
    }
  });
  sheet.querySelector('[data-pinboard-classify-close]').addEventListener('click', event => {
    if (!modal) return;
    event.preventDefault();
    sheet.close();
  });
  apply?.addEventListener('click', () => {
    applied = true;
    const type = selectedType();
    const badge = entry.querySelector('[data-pinboard-chosen]');
    badge.textContent = '선택 · ' + type.dataset.label;
    badge.hidden = type.value === fields.dataset.suggestedType;
    const selection = entry.querySelector('input[type="checkbox"]');
    if (selection) selection.checked = true;
    sheet.close();
  });
  sheet.addEventListener('close', () => {
    modal = false;
    if (!applied && original.length) controls.forEach((field, index) => {
      field.value = original[index][0];
      if (field.type === 'radio') field.checked = original[index][1];
    });
    update();
    opener.focus({ preventScroll: true });
  });
  fields.addEventListener('change', event => {
    if (event.target.matches('[data-pinboard-type]')) update();
  });
  entry.querySelector('input[type="date"]').addEventListener('click', (event) => {
    if (window.LifeFlowDatePicker?.open(event.currentTarget)) event.preventDefault();
  });
  update();
  if (sheet.hasAttribute('data-pinboard-classify-reopen')) {
    sheet.removeAttribute('open');
    try {
      open();
    } catch {
      sheet.setAttribute('open', '');
    }
  }
});
