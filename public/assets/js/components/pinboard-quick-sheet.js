(function () {
  const openers = document.querySelectorAll('[data-pinboard-quick-open]');
  const sheet = document.getElementById('pinboardQuickSheet');
  if (!openers.length || typeof sheet?.showModal !== 'function') return;
  let opener;

  const form = sheet.querySelector('[data-pinboard-quick-form]');
  const content = form.elements.content;
  const submit = form.querySelector('button[type="submit"]');
  const errorMessage = form.querySelector('[data-pinboard-quick-error]');
  const viewport = window.visualViewport;
  let saving = false;

  function showError(message) {
    errorMessage.textContent = message;
    errorMessage.hidden = message === '';
  }

  function fitViewport() {
    if (!sheet.open || !viewport) return;
    sheet.style.setProperty('--pinboard-sheet-bottom', Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop) + 'px');
    sheet.style.setProperty('--pinboard-sheet-viewport', viewport.height + 'px');
  }

  function syncSaveButton() {
    submit.disabled = saving || content.value.trim() === '';
  }

  openers.forEach(button => button.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (sheet.open) return;
    opener = button;
    sheet.showModal();
    syncSaveButton();
    fitViewport();
    content.focus({ preventScroll: true });
  }));
  sheet.querySelector('[data-pinboard-quick-close]').addEventListener('click', () => sheet.close());
  sheet.addEventListener('click', event => {
    if (event.target !== sheet) return;
    const bounds = sheet.getBoundingClientRect();
    if (event.clientY < bounds.top || event.clientX < bounds.left || event.clientX > bounds.right) sheet.close();
  });
  sheet.addEventListener('close', () => opener?.focus({ preventScroll: true }));
  viewport?.addEventListener('resize', fitViewport);
  viewport?.addEventListener('scroll', fitViewport);
  content.addEventListener('input', () => {
    showError('');
    syncSaveButton();
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (saving) return;
    saving = true;
    content.readOnly = true;
    syncSaveButton();
    showError('');
    const fallback = '저장 여부를 확인하지 못했습니다. 핀보드에서 확인해 주세요.';
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        body: new FormData(form),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) {
        showError(result.message || fallback);
        return;
      }
      form.reset();
      sheet.close();
      if (window.location.pathname === '/pinboard' && !window.location.search) {
        window.location.reload();
      } else {
        window.LifeFlowToast?.show(result.message);
      }
    } catch {
      showError(fallback);
    } finally {
      saving = false;
      content.readOnly = false;
      syncSaveButton();
    }
  });
})();
