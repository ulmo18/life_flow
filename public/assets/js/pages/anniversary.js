(() => {
  const dialog = document.getElementById('calendarAnniversary');
  if (!dialog) return;
  const form = dialog.querySelector('form');
  const remove = dialog.querySelector('[data-anniversary-delete]');
  let hold;
  let trigger;
  function cancelHold() {
    clearTimeout(hold);
    hold = undefined;
    remove.classList.remove('is-holding');
  }
  function startHold() {
    if (hold) return;
    remove.classList.add('is-holding');
    hold = setTimeout(() => {
      cancelHold();
      form.elements.operation.value = 'delete';
      form.submit();
    }, 1500);
  }
  document.querySelectorAll('[data-anniversary-open]').forEach((button) => {
    button.addEventListener('click', () => {
      trigger = button;
      form.reset();
      form.elements.operation.value = 'save';
      form.elements.id.value = button.dataset.id || '';
      form.elements.title.value = button.dataset.title || '';
      form.elements.anniversary_date.value = button.dataset.date || form.elements.view_date.value;
      form.elements.repeats_yearly.value = button.dataset.yearly || '0';
      remove.hidden = !button.dataset.id;
      dialog.showModal();
    });
  });
  dialog.querySelector('[data-anniversary-close]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => { cancelHold(); trigger?.focus(); });
  form.elements.anniversary_date.addEventListener('click', (event) => {
    if (window.LifeFlowDatePicker?.open(event.currentTarget)) event.preventDefault();
  });
  remove.addEventListener('pointerdown', (event) => {
    if (event.isPrimary && event.button === 0) startHold();
  });
  ['pointerup', 'pointerleave', 'pointercancel', 'blur'].forEach((name) => remove.addEventListener(name, cancelHold));
  remove.addEventListener('keydown', (event) => {
    if (event.key === ' ' || event.key === 'Enter') {
      event.preventDefault();
      if (!event.repeat) startHold();
    }
  });
  remove.addEventListener('keyup', (event) => {
    if ((event.key === ' ' || event.key === 'Enter') && hold) {
      event.preventDefault();
      cancelHold();
      window.LifeFlowToast?.show('삭제하려면 1.5초 이상 눌러 주세요.');
    }
  });
  remove.addEventListener('click', () => window.LifeFlowToast?.show('삭제하려면 1.5초 이상 눌러 주세요.'));
})();
