(function () {
  const page = document.querySelector('[data-todo-page]');
  const layer = document.querySelector('[data-todo-layer]');
  const timeForm = document.querySelector('[data-todo-time-form]');
  const itemIdInput = timeForm?.querySelector('[data-todo-item-id]');
  const startInput = timeForm?.querySelector('select[name="start_index"]');
  const endInput = timeForm?.querySelector('select[name="end_index"]');
  const message = document.querySelector('[data-todo-time-message]');
  const createLayer = document.querySelector('[data-todo-create-layer]');
  const agendaForm = createLayer?.querySelector('[data-todo-agenda-form]');
  const sheetEditors = new Map();
  for (const form of document.querySelectorAll('[data-todo-agenda-form], [data-todo-edit-form]')) {
    const date = form.elements.date;
    const mode = form.elements.date_mode;
    const routine = form.elements.is_routine;
    const title = form.elements.title;
    const more = form.querySelector('[data-todo-more]');
    const saveButton = form.querySelector('[type="submit"]');
    const placeButton = form.querySelector('[name="after_save"]');
    const error = form.querySelector('[data-todo-agenda-error]');
    const choices = [...form.querySelectorAll('[data-todo-date-choice]')];
    const endRow = form.querySelector('[data-todo-routine-end]');
    const end = form.elements.routine_end_date;
    const today = date.dataset.today;
    const tomorrow = date.dataset.tomorrow;
    let locked = false;
    let readOnly = false;
    let loading = false;
    let saved = '';
    const signature = () => JSON.stringify([...new FormData(form)].filter(([name]) => name !== 'location_json')) + '|' + form.elements.location_json.value;
    function refresh() {
      const someday = mode.value === 'someday';
      if (someday) routine.checked = false;
      routine.disabled = someday || locked || readOnly;
      endRow.hidden = end.disabled = !routine.checked;
      end.min = date.value;
      choices.forEach(button => {
        button.disabled = locked || readOnly;
        button.setAttribute('aria-pressed', String(button.dataset.todoDateChoice === mode.value));
        if (button.dataset.todoDateChoice === 'custom') button.textContent = mode.value === 'custom' ? date.value.slice(5).split('-').map(Number).join('.') : '날짜 선택';
      });
      const caption = {A:'중요하고 급함', B:'중요하지만 급하지 않음', C:'급하지만 중요하지 않음', D:'보통'};
      form.querySelector('[data-todo-priority-caption]').textContent = caption[form.elements.importance.value] || caption.D;
      saveButton.disabled = loading || readOnly || !title.value.trim();
      if (placeButton) placeButton.disabled = saveButton.disabled || someday;
    }
    function chooseDate(value, choice = value === today ? 'today' : value === tomorrow ? 'tomorrow' : 'custom') {
      date.value = value;
      mode.value = choice;
      refresh();
    }
    choices.forEach(button => button.addEventListener('click', () => {
      const choice = button.dataset.todoDateChoice;
      if (choice === 'custom') {
        if (!window.LifeFlowDatePicker?.open(date, button)) { date.classList.remove('todo-sheet-date'); date.focus(); }
      } else chooseDate(choice === 'tomorrow' ? tomorrow : today, choice);
    }));
    date.addEventListener('change', () => chooseDate(date.value, 'custom'));
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const wantsPlacement = Boolean(placeButton && event.submitter === placeButton);
      if (saveButton.disabled || (wantsPlacement && placeButton.disabled)) return;
      const body = new FormData(form);
      if (wantsPlacement) body.set(placeButton.name, placeButton.value);
      loading = true;
      refresh();
      error.hidden = true;
      try {
        const response = await fetch(form.action, {method:'POST', body, headers:{Accept:'application/json'}});
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || '저장하지 못했어요.');
        saved = signature();
        const targetDate = result.date || form.elements.view_date.value;
        const placement = wantsPlacement && result.date;
        window.location.assign(placement
          ? '/calendar?date=' + encodeURIComponent(targetDate) + '&mode=plan&place=1' + (result.item ? '&place_item=' + encodeURIComponent(result.item.id) : '')
          : '/todo?date=' + encodeURIComponent(targetDate));
      } catch (failure) {
        error.textContent = failure instanceof SyntaxError ? '저장 결과를 확인하지 못했어요.' : failure.message;
        error.hidden = false;
        loading = false;
        refresh();
      }
    });
    sheetEditors.set(form, {
      start(value, someday = false, options = {}) {
        locked = Boolean(options.locked);
        readOnly = Boolean(options.readOnly);
        loading = false;
        more.open = false;
        error.hidden = true;
        form.querySelector('[data-todo-routine-choice]').hidden = locked;
        routine.checked = !locked && Boolean(options.routine);
        end.value = '';
        form.elements.plan_reminder.value = '';
        chooseDate(someday ? today : value, someday ? 'someday' : undefined);
        saved = signature();
      },
      remember() { saved = signature(); },
      dirty() { return !loading && saved !== signature(); },
      refresh,
    });
  }
  let confirmingClose = false;
  function markSheetHistory() {
    if (!window.history.state?.todoSheet) window.history.pushState({...window.history.state, todoSheet: true}, '');
  }
  function clearSheetHistory() {
    if (window.history.state?.todoSheet) window.history.back();
  }
  window.addEventListener('popstate', async () => {
    if (window.history.state?.todoSheet) return;
    if (statusLayer && !statusLayer.hidden) closeStatus();
    const current = [createLayer, editLayer].find(layer => layer && !layer.hidden);
    if (current && current === createLayer) await closeCreate();
    if (current && current === editLayer) await closeEdit();
    if (current && !current.hidden) markSheetHistory();
  });
  const viewport = window.visualViewport;
  function syncSheetViewport() {
    if (!viewport) return;
    document.documentElement.style.setProperty('--todo-viewport-bottom', Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop) + 'px');
    document.documentElement.style.setProperty('--todo-viewport-height', viewport.height + 'px');
  }
  viewport?.addEventListener('resize', syncSheetViewport);
  viewport?.addEventListener('scroll', syncSheetViewport);
  syncSheetViewport();
  async function allowSheetClose(form) {
    if (confirmingClose) return false;
    if (!sheetEditors.get(form)?.dirty()) return true;
    confirmingClose = true;
    try {
      const message = '입력한 변경 사항을 저장하지 않고 닫을까요?';
      return window.LifeFlowUI?.confirm ? await window.LifeFlowUI.confirm({title:'변경 사항',message,confirmText:'닫기'}) : window.confirm(message);
    } finally { confirmingClose = false; }
  }
  const recurringLayer = document.querySelector('[data-todo-recurring-layer]');
  const recurringForm = document.querySelector('[data-todo-recurring-form]');
  const recurringDelete = document.querySelector('[data-recurring-delete]');
  const recurringId = recurringForm?.querySelector('[data-recurring-template-id]');
  const recurringDuration = recurringForm?.querySelector('[data-recurring-duration]');
  const recurringSubmit = recurringForm?.querySelector('[data-recurring-submit]');
  const recurringEnabled = recurringForm?.querySelector('[data-recurring-enabled]');
  const recurringHeading = document.getElementById('todoRecurringCreateTitle');
  let recurringTrigger = null;
  let recurringHold = null;
  let ignoreRecurringClick = false;
  let recurringSaving = false;
  const editLayer = document.querySelector('[data-todo-edit-layer]');
  const editForm = document.querySelector('[data-todo-edit-form]');
  const editId = editForm?.querySelector('[data-todo-edit-id]');
  const editTitle = document.getElementById('todoEditTitleInput');
  let editTrigger = null;
  let todoDeleteHold = null;
  let todoDeletePending = false;
  let createTrigger = null;
  if (!page || !layer || !timeForm || !itemIdInput || !startInput || !endInput) return;

  const carryoverLayer = document.querySelector('[data-todo-carryovers-layer]');
  let carryoverTrigger = null;
  function closeCarryovers() {
    if (!carryoverLayer || carryoverLayer.hidden) return;
    carryoverLayer.hidden = true;
    document.body.classList.remove('is-menu-open');
    carryoverTrigger?.focus({preventScroll:true});
    carryoverTrigger = null;
  }
  document.querySelectorAll('[data-todo-carryovers-open]').forEach(button => button.addEventListener('click', () => {
    if (!carryoverLayer) return;
    carryoverTrigger = button;
    carryoverLayer.hidden = false;
    document.body.classList.add('is-menu-open');
    const panel = carryoverLayer.querySelector('[role="dialog"]');
    panel.scrollTop = 0;
    panel.querySelector('.ui-close-button').focus({preventScroll:true});
  }));
  document.querySelectorAll('[data-todo-carryovers-close]').forEach(button => button.addEventListener('click', closeCarryovers));

  const listTabs = Array.from(page.querySelectorAll('[data-todo-list-tab]'));
  const listPanels = Array.from(page.querySelectorAll('[data-todo-list-panel]'));
  function selectListTab(tab, focus = false) {
    listTabs.forEach(item => {
      const selected = item === tab;
      item.setAttribute('aria-selected', String(selected));
      item.tabIndex = selected ? 0 : -1;
    });
    listPanels.forEach(panel => { panel.hidden = panel.dataset.todoListPanel !== tab.dataset.todoListTab; });
    document.querySelectorAll('[data-todo-add-tab]').forEach(button => { button.hidden = button.dataset.todoAddTab !== tab.dataset.todoListTab; });
    if (focus) tab.focus();
  }
  listTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => selectListTab(tab));
    tab.addEventListener('keydown', event => {
      let next;
      if (event.key === 'ArrowRight') next = (index + 1) % listTabs.length;
      else if (event.key === 'ArrowLeft') next = (index + listTabs.length - 1) % listTabs.length;
      else if (event.key === 'Home') next = 0;
      else if (event.key === 'End') next = listTabs.length - 1;
      else return;
      event.preventDefault();
      selectListTab(listTabs[next], true);
    });
  });

  function close() {
    layer.hidden = true;
    document.body.classList.remove('is-menu-open');
  }

  function open(itemId, startIndex, endIndex, text) {
    itemIdInput.value = itemId;
    startInput.value = String(startIndex);
    endInput.value = String(endIndex);
    if (message && text) message.textContent = text;
    layer.hidden = false;
    document.body.classList.add('is-menu-open');
    startInput.focus();
  }

  async function closeEdit() {
    if (!editLayer || todoDeletePending || !await allowSheetClose(editForm)) return;
    clearSheetHistory();
    cancelTodoDeleteHold();
    editLayer.hidden = true;
    document.body.classList.remove('is-menu-open');
    editTrigger?.focus();
    editTrigger = null;
  }

  const todoDeleteButton = document.querySelector('[data-todo-delete]');
  const todoDeleteMessage = '삭제하려면 1.5초 이상 눌러서 삭제하세요.';
  let ignoreTodoDeleteClick = false;
  function cancelTodoDeleteHold() {
    if (!todoDeleteHold) return;
    window.clearTimeout(todoDeleteHold.timer);
    todoDeleteButton?.classList.remove('is-holding');
    todoDeleteHold = null;
  }
  function showTodoDeleteMessage(message) {
    if (window.LifeFlowToast?.show) window.LifeFlowToast.show(message);
    else window.alert(message);
  }
  async function deleteTodo() {
    if (!editId?.value || todoDeletePending) return;
    todoDeletePending = true;
    const message = '계획도 함께 삭제돼요. 실제 일정은 남고, 계획과의 연결만 해제돼요.';
    const confirmed = window.LifeFlowUI?.confirm
      ? await window.LifeFlowUI.confirm({title: '할 일을 삭제할까요?', message, confirmText: '삭제'})
      : window.confirm(message);
    if (!confirmed) { todoDeletePending = false; return; }
    todoDeleteButton.disabled = true;
    const saveButton = editForm.querySelector('button[type="submit"]');
    if (saveButton) saveButton.disabled = true;
    const body = new FormData();
    body.set('_csrf_token', editForm.querySelector('input[name="_csrf_token"]').value);
    body.set('daily_plan_item_id', editId.value);
    try {
      const response = await fetch('/todo/delete', {method: 'POST', body, headers: {'Accept': 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || '할 일을 삭제하지 못했습니다.');
      window.location.reload();
    } catch (error) {
      todoDeletePending = false;
      todoDeleteButton.disabled = false;
      if (saveButton) saveButton.disabled = false;
      showTodoDeleteMessage(error.message || '할 일을 삭제하지 못했습니다.');
    }
  }
  function completeTodoDeleteHold(hold) {
    if (todoDeleteHold !== hold) return;
    if (!editLayer || editLayer.hidden) { cancelTodoDeleteHold(); return; }
    cancelTodoDeleteHold();
    deleteTodo();
  }
  function startTodoDeleteHold(kind, key) {
    if (!todoDeleteButton || !editLayer || editLayer.hidden || todoDeletePending || todoDeleteHold) return;
    const hold = {kind, key, startedAt: window.performance.now(), timer: null};
    todoDeleteHold = hold;
    todoDeleteButton.classList.add('is-holding');
    hold.timer = window.setTimeout(() => completeTodoDeleteHold(hold), 1500);
  }
  function finishTodoDeleteHold(kind, key) {
    const hold = todoDeleteHold;
    if (!hold || hold.kind !== kind || hold.key !== key) return;
    if (window.performance.now() - hold.startedAt >= 1500) { completeTodoDeleteHold(hold); return; }
    cancelTodoDeleteHold();
    ignoreTodoDeleteClick = true;
    window.setTimeout(() => { ignoreTodoDeleteClick = false; }, 0);
    showTodoDeleteMessage(todoDeleteMessage);
  }
  todoDeleteButton?.addEventListener('pointerdown', event => {
    if (!event.isPrimary || (event.pointerType === 'mouse' && event.button !== 0)) return;
    startTodoDeleteHold('pointer', event.pointerId);
    if (todoDeleteHold?.kind === 'pointer' && todoDeleteHold.key === event.pointerId) {
      try { todoDeleteButton.setPointerCapture(event.pointerId); } catch (error) { /* Optional. */ }
    }
  });
  todoDeleteButton?.addEventListener('pointermove', event => {
    if (todoDeleteHold?.kind !== 'pointer' || todoDeleteHold.key !== event.pointerId) return;
    const bounds = todoDeleteButton.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) cancelTodoDeleteHold();
  });
  todoDeleteButton?.addEventListener('pointerup', event => finishTodoDeleteHold('pointer', event.pointerId));
  ['pointercancel', 'lostpointercapture'].forEach(type => todoDeleteButton?.addEventListener(type, event => {
    if (todoDeleteHold?.kind === 'pointer' && todoDeleteHold.key === event.pointerId) cancelTodoDeleteHold();
  }));
  todoDeleteButton?.addEventListener('contextmenu', event => { if (todoDeleteHold) event.preventDefault(); });
  todoDeleteButton?.addEventListener('keydown', event => {
    if (event.key !== ' ' && event.key !== 'Enter') return;
    event.preventDefault();
    if (!event.repeat) startTodoDeleteHold('keyboard', event.key);
  });
  todoDeleteButton?.addEventListener('keyup', event => {
    if (event.key !== ' ' && event.key !== 'Enter') return;
    event.preventDefault();
    finishTodoDeleteHold('keyboard', event.key);
  });
  todoDeleteButton?.addEventListener('blur', cancelTodoDeleteHold);
  todoDeleteButton?.addEventListener('click', event => {
    event.preventDefault();
    if (event.detail === 0 && !ignoreTodoDeleteClick && !todoDeletePending) showTodoDeleteMessage(todoDeleteMessage);
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden) cancelTodoDeleteHold(); });



  const createTabs = Array.from(document.querySelectorAll('[data-todo-create-tab]'));
  const createPanels = Array.from(document.querySelectorAll('[data-todo-create-panel]'));
  function selectCreateTab(name) {
    createTabs.forEach(tab => {
      const selected = tab.dataset.todoCreateTab === name;
      tab.setAttribute('aria-selected', String(selected));
      tab.tabIndex = selected ? 0 : -1;
    });
    createPanels.forEach(panel => { panel.hidden = panel.dataset.todoCreatePanel !== name; });
  }
  createTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => selectCreateTab(tab.dataset.todoCreateTab));
    tab.addEventListener('keydown', event => {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? createTabs.length - 1
        : (index + (event.key === 'ArrowRight' ? 1 : -1) + createTabs.length) % createTabs.length;
      selectCreateTab(createTabs[next].dataset.todoCreateTab);
      createTabs[next].focus();
    });
  });
  document.querySelectorAll('[data-todo-create-open]').forEach(button => button.addEventListener('click', () => {
    if (!createLayer) return;
    createTrigger = button;
    selectCreateTab('direct');
    agendaForm.reset();
    sheetEditors.get(agendaForm).start(agendaForm.elements.date.defaultValue, false, {routine: new URLSearchParams(window.location.search).get('create') === 'routine'});
    markSheetHistory();
    createLayer.hidden = false;
    document.body.classList.add('is-menu-open');
    window.setTimeout(() => document.getElementById('todoCreateTitle')?.focus(), 0);
  }));
  if (['todo','routine'].includes(new URLSearchParams(window.location.search).get('create'))) document.querySelector('[data-todo-create-open]')?.click();
  async function closeCreate() {
    if (!createLayer || !await allowSheetClose(agendaForm)) return;
    clearSheetHistory();
    createLayer.hidden = true;
    document.body.classList.remove('is-menu-open');
    createTrigger?.focus({ preventScroll: true });
    createTrigger = null;
  }
  document.querySelectorAll('[data-todo-create-close]').forEach(button => button.addEventListener('click', closeCreate));
  function closeRecurring() {
    if (!recurringLayer || recurringSaving) return;
    cancelRecurringHold();
    recurringLayer.hidden = true;
    document.body.classList.remove('is-menu-open');
    recurringTrigger?.focus();
    recurringTrigger = null;
  }
  function openRecurring(trigger, editing) {
    if (!recurringLayer || !recurringForm) return;
    recurringForm.reset();
    recurringTrigger = trigger;
    recurringForm.action = editing ? '/plan/block-template/update' : '/todo/recurring';
    recurringId.value = editing ? trigger.dataset.templateId : '';
    recurringDuration.value = editing ? trigger.dataset.duration : '6';
    recurringHeading.textContent = editing ? '자주 하는 일 수정' : '자주 하는 일 추가';
    recurringSubmit.textContent = editing ? '수정 저장' : '자주 하는 일 추가';
    recurringDelete.hidden = !editing;
    recurringEnabled.hidden = !editing;
    recurringEnabled.dataset.nextEnabled = editing && trigger.dataset.enabled === '1' ? '0' : '1';
    recurringEnabled.textContent = recurringEnabled.dataset.nextEnabled === '0' ? '미사용으로 변경' : '사용으로 변경';
    if (editing) {
      recurringForm.elements.title.value = trigger.dataset.title || '';
      const importance = Array.from(recurringForm.querySelectorAll('input[name="importance"]')).find(input => input.value === trigger.dataset.importance);
      if (importance) importance.checked = true;
      recurringForm.elements.goal_id.value = trigger.dataset.goalId || '';
    }
    recurringLayer.hidden = false;
    document.body.classList.add('is-menu-open');
    window.setTimeout(() => document.getElementById('todoRecurringName')?.focus(), 0);
  }
  document.querySelector('[data-todo-recurring-open]')?.addEventListener('click', event => openRecurring(event.currentTarget, false));
  document.querySelectorAll('[data-todo-recurring-edit]').forEach(button => button.addEventListener('click', () => openRecurring(button, true)));
  document.querySelectorAll('[data-todo-recurring-close]').forEach(button => button.addEventListener('click', closeRecurring));
  recurringEnabled?.addEventListener('click', async () => {
    if (recurringSaving || !recurringId.value) return;
    cancelRecurringHold();
    recurringSaving = true;
    recurringEnabled.disabled = true;
    recurringDelete.disabled = true;
    recurringSubmit.disabled = true;
    const body = new FormData();
    body.set('_csrf_token', recurringForm.querySelector('input[name="_csrf_token"]').value);
    body.set('block_template_id', recurringId.value);
    body.set('enabled', recurringEnabled.dataset.nextEnabled);
    try {
      const response = await fetch('/plan/block-template/enabled', {method:'POST', body, headers:{'Accept':'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || '사용 상태를 변경하지 못했습니다.');
      const url = new URL(window.location.href);
      url.searchParams.set('tab', 'recurring');
      window.location.assign(url.toString());
    } catch (error) {
      recurringSaving = false;
      recurringEnabled.disabled = false;
      recurringDelete.disabled = false;
      recurringSubmit.disabled = false;
      showTodoDeleteMessage(error.message || '사용 상태를 변경하지 못했습니다.');
    }
  });
  function cancelRecurringHold() {
    if (!recurringHold) return;
    window.clearTimeout(recurringHold.timer);
    recurringDelete.classList.remove('is-holding');
    recurringHold = null;
  }
  async function deleteRecurring() {
    if (recurringSaving || !recurringId.value) return;
    recurringSaving = true;
    recurringDelete.disabled = true;
    recurringSubmit.disabled = true;
    const body = new FormData();
    body.set('_csrf_token', recurringForm.querySelector('input[name="_csrf_token"]').value);
    body.set('block_template_id', recurringId.value);
    try {
      const response = await fetch('/plan/block-template/delete', {method: 'POST', body, headers: {'Accept': 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || '자주 하는 일을 삭제하지 못했습니다.');
      const url = new URL(window.location.href);
      url.searchParams.set('tab', 'recurring');
      window.location.assign(url.toString());
    } catch (error) {
      recurringSaving = false;
      recurringDelete.disabled = false;
      recurringSubmit.disabled = false;
      showTodoDeleteMessage(error.message || '자주 하는 일을 삭제하지 못했습니다.');
    }
  }
  function completeRecurringHold(hold) {
    if (recurringHold !== hold) return;
    if (recurringLayer.hidden) { cancelRecurringHold(); return; }
    cancelRecurringHold();
    deleteRecurring();
  }
  function startRecurringHold(kind, key) {
    if (recurringSaving || recurringHold || recurringLayer.hidden || recurringDelete.hidden) return;
    const hold = {kind, key, startedAt: window.performance.now(), timer: null};
    recurringHold = hold;
    recurringDelete.classList.add('is-holding');
    hold.timer = window.setTimeout(() => completeRecurringHold(hold), 1500);
  }
  function finishRecurringHold(kind, key) {
    const hold = recurringHold;
    if (!hold || hold.kind !== kind || hold.key !== key) return;
    if (window.performance.now() - hold.startedAt >= 1500) { completeRecurringHold(hold); return; }
    cancelRecurringHold();
    ignoreRecurringClick = true;
    window.setTimeout(() => { ignoreRecurringClick = false; }, 0);
    showTodoDeleteMessage(todoDeleteMessage);
  }
  recurringDelete?.addEventListener('pointerdown', event => {
    if (!event.isPrimary || (event.pointerType === 'mouse' && event.button !== 0)) return;
    startRecurringHold('pointer', event.pointerId);
    if (recurringHold?.kind === 'pointer' && recurringHold.key === event.pointerId) {
      try { recurringDelete.setPointerCapture(event.pointerId); } catch (error) { /* Optional. */ }
    }
  });
  recurringDelete?.addEventListener('pointermove', event => {
    if (recurringHold?.kind !== 'pointer' || recurringHold.key !== event.pointerId) return;
    const bounds = recurringDelete.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) cancelRecurringHold();
  });
  recurringDelete?.addEventListener('pointerup', event => finishRecurringHold('pointer', event.pointerId));
  ['pointercancel', 'lostpointercapture'].forEach(type => recurringDelete?.addEventListener(type, event => {
    if (recurringHold?.kind === 'pointer' && recurringHold.key === event.pointerId) cancelRecurringHold();
  }));
  recurringDelete?.addEventListener('contextmenu', event => { if (recurringHold) event.preventDefault(); });
  recurringDelete?.addEventListener('keydown', event => {
    if (event.key !== ' ' && event.key !== 'Enter') return;
    event.preventDefault();
    if (!event.repeat) startRecurringHold('keyboard', event.key);
  });
  recurringDelete?.addEventListener('keyup', event => {
    if (event.key !== ' ' && event.key !== 'Enter') return;
    event.preventDefault();
    finishRecurringHold('keyboard', event.key);
  });
  recurringDelete?.addEventListener('blur', cancelRecurringHold);
  recurringDelete?.addEventListener('click', event => {
    event.preventDefault();
    if (event.detail === 0 && !ignoreRecurringClick && !recurringSaving) showTodoDeleteMessage(todoDeleteMessage);
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden) cancelRecurringHold(); });
  recurringForm?.addEventListener('submit', async event => {
    event.preventDefault();
    if (recurringSaving) return;
    cancelRecurringHold();
    recurringSaving = true;
    const submit = recurringForm.querySelector('button[type="submit"]');
    if (submit) submit.disabled = true;
    const fallbackMessage = recurringId.value ? '자주 하는 일을 수정하지 못했습니다.' : '자주 하는 일을 추가하지 못했습니다.';
    try {
      const response = await fetch(recurringForm.action, {method: 'POST', body: new FormData(recurringForm), headers: {'Accept': 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || fallbackMessage);
      const url = new URL(window.location.href);
      url.searchParams.set('tab', 'recurring');
      window.location.assign(url.toString());
    } catch (error) {
      recurringSaving = false;
      if (submit) submit.disabled = false;
      if (window.LifeFlowToast?.show) window.LifeFlowToast.show(error.message || fallbackMessage);
      else window.alert(error.message || fallbackMessage);
    }
  });
  document.querySelectorAll('[data-todo-template-form]').forEach(form => form.addEventListener('submit', () => {
    form.querySelector('button[type="submit"]').disabled = true;
  }));
  const todoSortList = page.querySelector('[data-todo-sort-list]');
  const todoSortButtons = Array.from(page.querySelectorAll('[data-todo-sort]'));
  const todoSortRows = todoSortList ? Array.from(todoSortList.querySelectorAll('[data-todo-item]')) : [];
  const todoImportanceOrder = {A: 0, B: 1, C: 2, D: 3};
  const todoStatusOrder = {pending: 0, in_progress: 1, completed: 2, cancelled: 3, postponed: 4, external: 5};
  let todoSortMode = todoSortButtons.some(button => button.dataset.todoSort === 'time') ? 'time' : 'importance';
  function sortTodoRows() {
    if (!todoSortList) return;
    const rank = row => {
      if (todoSortMode === 'time') return [Number(row.dataset.sortTime || '144'), 0, 0];
      const status = row.querySelector('[data-todo-block-status]')?.dataset;
      const importanceRank = todoImportanceOrder[row.dataset.sortImportance] ?? 4;
      const statusRank = todoStatusOrder[status?.savedStatus] ?? 6;
      const typeRank = status?.isRoutine === '1' ? 0 : 1;
      return todoSortMode === 'type'
        ? [typeRank, statusRank, importanceRank]
        : [importanceRank, statusRank, typeRank];
    };
    const ordered = todoSortRows.map((row, index) => ({row, index}));
    ordered.sort((left, right) => {
      const a = rank(left.row);
      const b = rank(right.row);
      return a[0] - b[0] || a[1] - b[1] || a[2] - b[2] || left.index - right.index;
    });
    ordered.forEach(({row}) => todoSortList.append(row));
  }
  todoSortButtons.forEach(button => button.addEventListener('click', () => {
    todoSortMode = button.dataset.todoSort;
    todoSortButtons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    sortTodoRows();
  }));

  const statusLayer = document.querySelector('[data-todo-status-layer]');
  const statusOptions = Array.from(document.querySelectorAll('[data-todo-status-option]'));
  const statusTitle = document.querySelector('[data-todo-status-title]');
  const statusNote = document.querySelector('[data-todo-status-note]');
  const statusRecord = document.querySelector('[data-todo-status-record]');
  let statusTrigger = null;
  let statusSaving = false;
  let selectedStatus = null;
  let statusLoadVersion = 0;
  let statusNoteLoading = false;
  let statusNoteReady = false;
  const statusFollowup = statusLayer?.querySelector('[data-status-followup]');
  const statusFollowupLabel = statusLayer?.querySelector('[data-status-followup-label]');
  const statusFollowupNote = statusLayer?.querySelector('[data-status-followup-note]');
  const statusFollowupMessage = statusLayer?.querySelector('[data-status-followup-message]');
  const statusSaveActions = statusLayer?.querySelector('[data-status-save-actions]');
  const statusSaveButton = statusLayer?.querySelector('[data-status-save]');
  const needsFollowup = status => ['in_progress', 'postponed'].includes(status);
  function updateStatusDraft() {
    const visible = needsFollowup(selectedStatus) && statusTrigger?.dataset.statusEditable !== '0';
    if (statusFollowup) statusFollowup.hidden = !visible;
    if (statusSaveActions) statusSaveActions.hidden = !visible;
    if (statusFollowupLabel) statusFollowupLabel.textContent = selectedStatus === 'postponed' ? '미룬 이유 · 다음 행동' : '다음에 할 행동';
    if (statusSaveButton) statusSaveButton.disabled = statusSaving || statusNoteLoading || !statusNoteReady;
    if (statusFollowupNote) statusFollowupNote.disabled = statusSaving || statusNoteLoading || !statusNoteReady || statusFollowupNote.dataset.unsupported === '1';
    if (statusNote && statusTrigger?.dataset.statusEditable !== '0') statusNote.textContent = visible ? '메모는 선택 사항이며, 상태 저장을 누르면 함께 반영됩니다.' : '선택하면 상태를 바로 저장합니다.';
  }
  async function loadStatusNote(button) {
    if (!statusFollowupNote || button.dataset.statusEditable === '0') return;
    const version = ++statusLoadVersion;
    statusFollowupNote.value = '';
    statusFollowupNote.dataset.unsupported = '0';
    statusNoteLoading = true; statusNoteReady = false;
    statusFollowupMessage.textContent = '메모를 불러오는 중…'; updateStatusDraft();
    try {
      const response = await fetch('/todo/followup?daily_plan_item_id=' + encodeURIComponent(button.dataset.itemId), {headers:{Accept:'application/json'}});
      const result = await response.json();
      if (version !== statusLoadVersion || statusTrigger !== button) return;
      if (!response.ok || !result.ok) throw new Error(result.message || '메모를 불러오지 못했습니다.');
      statusFollowupNote.value = result.note || '';
      statusFollowupNote.dataset.unsupported = result.supported ? '0' : '1';
      statusNoteReady = true;
      statusFollowupMessage.textContent = result.supported ? '메모 없이도 저장할 수 있어요.' : '현재 메모 저장을 사용할 수 없어 상태만 저장합니다.';
    } catch (error) {
      if (version === statusLoadVersion) statusFollowupMessage.textContent = '메모를 불러오지 못했습니다. 닫고 다시 열어 주세요.';
    } finally {
      if (version === statusLoadVersion) { statusNoteLoading = false; updateStatusDraft(); }
    }
  }
  function closeStatus() {
    if (!statusLayer || statusSaving) return;
    statusLayer.hidden = true;
    if (!document.querySelector('[data-todo-edit-layer]:not([hidden])')) document.body.classList.remove('is-menu-open');
    statusTrigger?.focus();
    statusTrigger = null;
    selectedStatus = null;
    statusLoadVersion++;
  }
  function updateStatusOptions() {
    statusLayer?.querySelector('.ui-status-row')?.toggleAttribute?.('data-routine-status', statusTrigger?.dataset.isRoutine === '1');
    statusOptions.forEach(option => {
      option.hidden = statusTrigger?.dataset.isRoutine === '1'
        && !['pending', 'completed', 'cancelled'].includes(option.dataset.todoStatusOption);
      option.disabled = option.hidden || statusSaving || statusTrigger?.dataset.statusEditable === '0';
      option.setAttribute('aria-pressed', String(option.dataset.todoStatusOption === (selectedStatus || statusTrigger?.dataset.savedStatus)));
    });
    updateStatusDraft();
  }
  function openStatus(button) {
    if (!statusLayer || !button.dataset.itemId || statusSaving) return;
    statusTrigger = button;
    selectedStatus = button.dataset.savedStatus;
    if (statusTitle) statusTitle.textContent = button.dataset.blockTitle || '';
    const template = button.parentElement?.querySelector('[data-todo-record-template]');
    if (statusRecord) {
      if (template) statusRecord.replaceChildren(template.content.cloneNode(true));
      else statusRecord.replaceChildren();
    }
    if (statusNote) statusNote.textContent = button.dataset.statusEditable === '0' ? '상태를 변경할 수 없는 기록입니다.' : '이 할 일의 상태를 변경합니다.';
    updateStatusOptions();
    statusLayer.hidden = false;
    loadStatusNote(button);
    const sheet = statusLayer.querySelector('.todo-sheet');
    if (sheet) sheet.scrollTop = 0;
    document.body.classList.add('is-menu-open');
    (statusOptions.find(option => option.getAttribute('aria-pressed') === 'true' && !option.disabled) || statusOptions.find(option => !option.disabled) || statusLayer.querySelector('[data-todo-status-close].ui-close-button'))?.focus();
  }
  document.querySelectorAll('[data-todo-block-status]').forEach(button => button.addEventListener('click', () => openStatus(button)));
  document.querySelectorAll('[data-todo-status-close]').forEach(button => button.addEventListener('click', closeStatus));
  async function saveSelectedStatus(status, withNote = false) {
    if (!statusTrigger || statusSaving) return;
    if (withNote && (!statusNoteReady || statusNoteLoading)) return;
    const option = statusOptions.find(item => item.dataset.todoStatusOption === status);
    const body = new FormData();
    body.set('_csrf_token', timeForm.querySelector('input[name="_csrf_token"]').value);
    body.set('daily_plan_item_id', statusTrigger.dataset.itemId);
    body.set('status', status);
    if (withNote && statusFollowupNote?.dataset.unsupported !== '1') body.set('note', statusFollowupNote.value);
    statusSaving = true;
    updateStatusOptions();
    try {
      const response = await fetch('/todo/status', {method: 'POST', body, headers: {'Accept': 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || '상태를 변경하지 못했습니다.');
      if (window.location?.pathname === '/todo') { window.location.reload(); return; }
      document.querySelectorAll('[data-todo-block-status]').forEach(button => {
        if (button.dataset.itemId !== statusTrigger.dataset.itemId) return;
        button.dataset.savedStatus = status;
        const symbols = {pending: '—', completed: 'V', cancelled: 'X', postponed: '→', in_progress: '·', external: '○'};
        const symbol = button.querySelector('[data-todo-status-symbol]');
        if (symbol) symbol.textContent = symbols[status] || '—';
        button.setAttribute('aria-label', `${button.dataset.blockTitle} 상태: ${option.textContent.trim()}, 상태와 연결 기록 보기`);
        const itemTime = button.closest('[data-todo-item]')?.querySelector('[data-todo-item-time]');
        if (itemTime) {
          const display = status === 'completed' ? itemTime.dataset.actualTime : ['cancelled', 'postponed', 'external'].includes(status) ? '' : itemTime.dataset.plannedTime;
          itemTime.hidden = !display;
          itemTime.querySelector('.todo-time').textContent = display || '';
        }
      });
      sortTodoRows();
      statusSaving = false;
      updateStatusOptions();
      closeStatus();
    } catch (error) {
      statusSaving = false;
      updateStatusOptions();
      const message = error instanceof SyntaxError || error instanceof TypeError ? '상태 변경 결과를 확인하지 못했습니다. 새로고침 후 확인해 주세요.' : (error.message || '상태를 변경하지 못했습니다.');
      if (window.LifeFlowToast?.show) window.LifeFlowToast.show(message);
      else window.alert(message);
    }
  }
  statusOptions.forEach(option => option.addEventListener('click', async () => {
    if (!statusTrigger || statusSaving || option.disabled) return;
    selectedStatus = option.dataset.todoStatusOption;
    updateStatusOptions();
    if (needsFollowup(selectedStatus)) return;
    if (selectedStatus === statusTrigger.dataset.savedStatus) { closeStatus(); return; }
    await saveSelectedStatus(selectedStatus);
  }));
  statusSaveButton?.addEventListener('click', () => saveSelectedStatus(selectedStatus, true));

  let movingAgenda = false;
  async function moveAgenda(row, destination, targetDate, sourceDate = row?.dataset.sourceDate) {
    if (movingAgenda || !row) return;
    movingAgenda = true;
    try {
      const body = new FormData();
      body.set('_csrf_token', editForm.elements._csrf_token.value);
      body.set('daily_plan_item_id', row.dataset.itemId);
      body.set('source_date', sourceDate);
      body.set('destination', destination);
      if (targetDate) body.set('target_date', targetDate);
      const response = await fetch('/todo/agenda/move', {method: 'POST', body, headers: {Accept: 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message);
      window.location.assign('/todo?' + new URLSearchParams({date: result.date, moved: result.undoToken}));
    } catch (error) {
      showTodoDeleteMessage(error instanceof SyntaxError ? '이동 결과를 확인하지 못했어요.' : (error.message || '할 일을 옮기지 못했어요.'));
      movingAgenda = false;
    }
  }
  editForm?.querySelectorAll?.('[data-todo-agenda-move]')?.forEach(button =>
    button.addEventListener('click', () => moveAgenda(editTrigger, button.dataset.todoAgendaMove)));

  const moveNotice = page.querySelector('[data-todo-move-toast]');
  if (moveNotice) window.addEventListener('load', () => {
    const url = new URL(window.location.href);
    url.searchParams.delete('moved');
    history.replaceState(history.state, '', url);
    window.LifeFlowToast?.show(moveNotice.dataset.todoMoveToast, {
      duration: 5000,
      actionText: '되돌리기',
      async onAction() {
        if (movingAgenda) return;
        movingAgenda = true;
        try {
          const body = new FormData();
          body.set('_csrf_token', editForm.elements._csrf_token.value);
          body.set('undo_token', moveNotice.dataset.undoToken);
          const response = await fetch('/todo/agenda/undo', {method: 'POST', body, headers: {Accept: 'application/json'}});
          if (!response.ok || !(await response.json()).ok) throw new Error();
          window.location.reload();
        } catch {
          movingAgenda = false;
          showTodoDeleteMessage('이동을 되돌릴 수 없어요.');
        }
      },
    });
  }, {once: true});

  const dropZones = page.querySelector('[data-todo-drag-zones]');
  const dropTargets = Array.from(dropZones.querySelectorAll('[data-todo-drop]'));
  const dropFeedback = page.querySelector('[data-todo-drop-feedback]');
  const todoAddAction = document.querySelector('[data-todo-add-tab="items"]');
  const today = editForm.elements.date.dataset.today;
  let agendaDrag;
  let suppressedRow;

  function showAgendaTarget(drag) {
    const target = document.elementFromPoint(drag.x, drag.y)?.closest('.todo-dropzone');
    dropTargets.forEach(area => area.classList.toggle('is-target', area === target));
    const message = {today: '놓으면 오늘로', someday: '놓으면 언젠가로', upcoming: '놓으면 ' + displayDay(drag.nextDate) + '로'};
    const label = target ? message[target.dataset.todoDrop] : '';
    if (dropFeedback.textContent !== label) dropFeedback.textContent = label;
    const {offsetWidth, offsetHeight} = drag.preview;
    const margin = 8;
    const gap = 12;
    const right = drag.x + gap;
    const left = right + offsetWidth <= window.innerWidth - margin ? right : drag.x - gap - offsetWidth;
    drag.preview.style.left = Math.max(margin, Math.min(left, window.innerWidth - offsetWidth - margin)) + 'px';
    drag.preview.style.top = Math.max(margin, Math.min(drag.y - offsetHeight / 2, window.innerHeight - offsetHeight - margin)) + 'px';
  }

  function displayDay(date) {
    return date.slice(5).split('-').map(Number).join('.');
  }

  function scrollAgendaDrag() {
    if (!agendaDrag?.preview) return;
    const {y} = agendaDrag;
    if (y < 100 || y > window.innerHeight - 100) {
      window.scrollBy(0, y < 100 ? -10 : 10);
      showAgendaTarget(agendaDrag);
    }
    agendaDrag.frame = requestAnimationFrame(scrollAgendaDrag);
  }

  function startAgendaDrag(drag) {
    const isSomeday = drag.row.dataset.someday === '1';
    const date = new Date((isSomeday ? today : drag.sourceDate) + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + 1);
    drag.nextDate = date.toISOString().slice(0, 10);
    dropTargets[0].hidden = drag.sourceDate === today;
    dropTargets[1].hidden = drag.nextDate >= '9999-12-31';
    dropTargets[2].hidden = isSomeday;
    dropZones.querySelector('[data-todo-next-day]').textContent = displayDay(drag.nextDate);
    dropZones.querySelector('[data-todo-plan-stays]').textContent = isSomeday ? '날짜를 정해요' : '계획은 ' + displayDay(drag.sourceDate) + '에 그대로 남아요';
    dropZones.hidden = false;
    todoAddAction?.classList.add('is-todo-dragging');
    const preview = document.createElement('div');
    preview.className = 'todo-drag-preview';
    preview.textContent = drag.row.dataset.title;
    preview.setAttribute('aria-hidden', 'true');
    page.setPointerCapture(drag.pointerId);
    drag.preview = preview;
    page.append(preview);
    drag.item.classList.remove('is-todo-holding');
    drag.item.hidden = true;
    navigator.vibrate?.(10);
    showAgendaTarget(drag);
    drag.frame = requestAnimationFrame(scrollAgendaDrag);
  }

  function finishAgendaDrag(event) {
    const drag = agendaDrag;
    if (!drag || (event.pointerId !== undefined && event.pointerId !== drag.pointerId)) return;
    if (event.type === 'lostpointercapture' && event.target !== page) return;
    agendaDrag = null;
    clearTimeout(drag.timer);
    drag.item.classList.remove('is-todo-holding');
    if (event.type === 'pointerup' && drag.holdReached) {
      suppressedRow = drag.row;
      setTimeout(() => { if (suppressedRow === drag.row) suppressedRow = null; }, 500);
    }
    if (!drag.preview) return;
    cancelAnimationFrame(drag.frame);
    const target = event.type === 'pointerup' ? document.elementFromPoint(event.clientX, event.clientY)?.closest('.todo-dropzone') : null;
    drag.preview.remove();
    drag.item.hidden = false;
    dropZones.hidden = true;
    todoAddAction?.classList.remove('is-todo-dragging');
    dropTargets.forEach(area => area.classList.remove('is-target'));
    dropFeedback.textContent = '';
    if (page.hasPointerCapture(drag.pointerId)) page.releasePointerCapture(drag.pointerId);
    if (target) {
      const destination = target.dataset.todoDrop;
      moveAgenda(drag.row, destination, destination === 'upcoming' ? drag.nextDate : null, drag.sourceDate);
    }
  }

  page.addEventListener('pointerdown', event => {
    if (agendaDrag?.preview && !event.isPrimary) { finishAgendaDrag({type: 'cancel'}); return; }
    const item = event.target.closest('li.todo-row, li.todo-agenda-row');
    if (!item || agendaDrag || !event.isPrimary || event.button !== 0 || movingAgenda || event.target.closest('a, select, summary, button:not([data-todo-edit-open])')) return;
    const row = item.querySelector('[data-todo-edit-open]');
    const routine = row?.dataset.isRoutine === '1';
    if (!row || (!routine && !item.hasAttribute('data-todo-drag-date'))) return;
    suppressedRow = null;
    const drag = {item, row, routine, sourceDate: item.dataset.todoDragDate, pointerId: event.pointerId, x: event.clientX, y: event.clientY};
    agendaDrag = drag;
    item.classList.add('is-todo-holding');
    drag.timer = setTimeout(() => {
      if (agendaDrag !== drag) return;
      drag.holdReached = true;
      if (routine) {
        item.classList.remove('is-todo-holding');
        window.LifeFlowToast?.show('루틴은 정해진 날짜에서 옮길 수 없어요.');
      } else startAgendaDrag(drag);
    }, 500);
  });
  window.addEventListener('pointermove', event => {
    const drag = agendaDrag;
    if (!drag || event.pointerId !== drag.pointerId) return;
    if (!drag.holdReached) {
      if (Math.hypot(event.clientX - drag.x, event.clientY - drag.y) > (event.pointerType === 'mouse' ? 18 : 12)) finishAgendaDrag(event);
      return;
    }
    if (!drag.preview) return;
    drag.x = event.clientX;
    drag.y = event.clientY;
    showAgendaTarget(drag);
  });
  for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) window.addEventListener(type, finishAgendaDrag);
  page.addEventListener('touchmove', event => { if (agendaDrag?.preview && event.cancelable) event.preventDefault(); }, {passive: false});
  page.addEventListener('contextmenu', event => { if (agendaDrag?.item.contains(event.target)) event.preventDefault(); });
  page.addEventListener('click', event => {
    if (suppressedRow && event.detail !== 0 && (event.target === page || suppressedRow.closest('li')?.contains(event.target))) {
      suppressedRow = null;
      event.stopImmediatePropagation();
      event.preventDefault();
    }
  }, true);
  page.querySelectorAll('.todo-row').forEach(item => item.addEventListener('click', event => {
    if (event.target.closest('button, a, summary, select, details')) return;
    item.querySelector('[data-todo-edit-open]')?.click();
  }));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && agendaDrag) finishAgendaDrag(event);
  });
  sortTodoRows();
  const sortMenu = page.querySelector('[data-todo-sort-menu]');
  if (sortMenu) {
    const trigger = sortMenu.querySelector('summary');
    todoSortButtons.forEach(button => button.addEventListener('click', () => {
      trigger.querySelector('[data-todo-sort-label]').textContent = button.textContent;
      sortMenu.open = false;
      trigger.focus();
    }));
    document.addEventListener('click', event => {
      if (!sortMenu.contains(event.target)) sortMenu.open = false;
    });
    sortMenu.addEventListener('keydown', event => {
      if (event.key !== 'Escape' || !sortMenu.open) return;
      sortMenu.open = false;
      trigger.focus();
    });
  }
  let editLoad = 0;
  const favorite = editLayer?.querySelector('[data-todo-favorite]');
  const findStatusButton = id => [...document.querySelectorAll('[data-todo-block-status]')].find(button => button.dataset.itemId === id);
  document.querySelectorAll('[data-todo-edit-open]').forEach(button => button.addEventListener('click', async () => {
    if (!editLayer || !editForm) return;
    const version = ++editLoad;
    editTrigger = button;
    editId.value = button.dataset.itemId;
    const source = button.dataset.sourceDate;
    const isRoutine = button.dataset.isRoutine === '1';
    const readOnly = isRoutine || button.dataset.readOnly === '1';
    const date = !source ? editForm.elements.view_date.value : source;
    editTitle.value = button.dataset.title;
    editTitle.readOnly = readOnly;
    editForm.elements.goal_id.value = button.dataset.goalId || '';
    if (editForm.elements.goal_id.selectedIndex < 0) editForm.elements.goal_id.value = '';
    [...editForm.elements.importance].forEach(input => { input.checked = input.value === (button.dataset.importance || 'D'); input.disabled = readOnly; });
    editForm.elements.goal_id.disabled = readOnly;
    editForm.elements.plan_reminder.disabled = true;
    const actions = editForm.querySelector('[data-todo-agenda-sheet-actions]');
    actions.hidden = !source || isRoutine;
    actions.querySelector('[data-todo-agenda-move="today"]').hidden = button.dataset.canMove !== '1';
    const link = actions.querySelector('[data-todo-agenda-date-link]');
    link.hidden = !source || button.dataset.someday === '1';
    link.href = '/todo?date=' + encodeURIComponent(date);
    editForm.querySelector('[data-todo-delete]').hidden = readOnly || button.dataset.canDelete === '0' || button.dataset.canMove === '1' && button.dataset.someday !== '1';
    editForm.querySelector('[type="submit"]').hidden = readOnly;
    favorite.hidden = isRoutine;
    favorite.disabled = false;
    const state = findStatusButton(button.dataset.itemId);
    const stateRow = editForm.querySelector('[data-todo-edit-status]');
    stateRow.toggleAttribute('data-routine-status', isRoutine);
    stateRow.querySelectorAll('[data-todo-sheet-state]').forEach(option => {
      option.hidden = isRoutine && !['pending','completed','cancelled'].includes(option.dataset.todoSheetState);
      option.disabled = state?.dataset.statusEditable === '0' || (isRoutine && !state);
      option.setAttribute('aria-pressed', String(option.dataset.todoSheetState === (state?.dataset.savedStatus || button.dataset.todoState || 'pending')));
    });
    const records = editForm.querySelector('[data-todo-record-section]');
    records.hidden = !state && button.dataset.someday === '1';
    const recordTemplate = state?.parentElement.querySelector('[data-todo-record-template]');
    const actualCount = Number(recordTemplate?.dataset.actualCount || 0);
    records.querySelector('[data-todo-record-count]').textContent = actualCount ? '실제 일정 ' + actualCount + '건' : '';
    records.querySelector('[data-todo-record-summary]').textContent = recordTemplate?.dataset.recordSummary || '기록 보기';
    const routineManage = editForm.querySelector('[data-todo-edit-routine]');
    routineManage.hidden = !button.dataset.routineId;
    routineManage.dataset.routineOpen = 'edit-' + (button.dataset.routineId || '');
    editForm.querySelector('[data-todo-edit-readonly]').hidden = !readOnly || isRoutine;
    const editor = sheetEditors.get(editForm);
    editor.start(date, button.dataset.someday === '1', {locked:isRoutine,readOnly});
    editLayer.hidden = false;
    markSheetHistory();
    document.body.classList.add('is-menu-open');
    editLayer.querySelector('.ui-close-button').focus();
    await window.LifeFlowLocation?.open(editForm, 'todo', editId.value);
    if (version !== editLoad) return;
    try {
      const result = await (await fetch('/todo/sheet-settings?id=' + encodeURIComponent(editId.value))).json();
      if (version !== editLoad || editLayer.hidden) return;
      if (result.ok) {
        const wasDirty = editor.dirty();
        editForm.elements.plan_reminder.disabled = readOnly;
        if (result.reminder !== null) editForm.elements.plan_reminder.value = String(result.reminder);
        if (!wasDirty) editor.remember();
      }
    } catch { /* Optional settings can be retried on reopening. */ }
  }));
  document.querySelectorAll('[data-todo-edit-close]').forEach(button => button.addEventListener('click', closeEdit));
  editForm?.querySelector('[data-todo-routine-choice] input')?.addEventListener('change', event => {
    favorite.disabled = event.target.checked;
  });
  editForm?.querySelectorAll('[data-todo-sheet-state]').forEach(option => option.addEventListener('click', async () => {
    if (option.disabled) return;
    const row = editTrigger;
    const state = findStatusButton(row.dataset.itemId);
    if (state) {
      openStatus(state);
      statusOptions.find(choice => choice.dataset.todoStatusOption === option.dataset.todoSheetState)?.click();
    } else {
      const body = new FormData();
      body.set('_csrf_token', editForm.elements._csrf_token.value);
      body.set('daily_plan_item_id', row.dataset.itemId);
      body.set('status', option.dataset.todoSheetState);
      try {
        const response = await fetch('/todo/status', {method:'POST',body,headers:{Accept:'application/json'}});
        const result = await response.json();
        if (!response.ok || !result.ok) throw Error(result.message);
        row.dataset.todoState = result.status;
        editForm.querySelectorAll('[data-todo-sheet-state]').forEach(button => button.setAttribute('aria-pressed', String(result.status === button.dataset.todoSheetState)));
      } catch (error) { showTodoDeleteMessage(error.message); }
    }
  }));
  editForm?.querySelector('[data-todo-open-records]')?.addEventListener('click', () => {
    const state = findStatusButton(editId.value);
    if (state) openStatus(state);
    else if (editTrigger?.dataset.sourceDate) window.location.assign('/todo?date=' + encodeURIComponent(editTrigger.dataset.sourceDate) + '&item_id=' + encodeURIComponent(editId.value));
  });
  editForm?.querySelector('[data-todo-edit-routine]')?.addEventListener('click', async event => {
    const routine = event.currentTarget.dataset.routineOpen;
    await closeEdit();
    if (!editLayer.hidden || !/^edit-\d+$/.test(routine)) return;
    window.LifeFlowRoutine?.open(routine);
  });
  favorite?.addEventListener('click', async () => {
    favorite.disabled = true;
    try {
      const body = new FormData(editForm);
      const save = async () => (await fetch('/todo/favorite', {method:'POST',body,headers:{Accept:'application/json'}})).json();
      let result = await save();
      if (result.replaceId) {
        const message = '같은 이름의 자주 하는 일을 덮어쓸까요?';
        const confirmed = window.LifeFlowUI?.confirm ? await window.LifeFlowUI.confirm({title:'자주 하는 일',message,confirmText:'덮어쓰기'}) : window.confirm(message);
        if (!confirmed) { showTodoDeleteMessage('기존 저장본을 유지했어요.'); return; }
        body.set('replace_id', String(result.replaceId));
        result = await save();
      }
      showTodoDeleteMessage(result.message || '자주 하는 일을 저장하지 못했어요.');
    } catch { showTodoDeleteMessage('자주 하는 일을 저장하지 못했어요.'); }
    finally { favorite.disabled = editForm.elements.is_routine.checked; }
  });
  async function submit(body) {
    const response = await fetch('/todo/complete', {
      method: 'POST',
      body,
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const payload = await response.json();
    if (payload.needsTime) {
      open(body.get('daily_plan_item_id'), payload.startIndex, payload.endIndex, payload.message);
      return;
    }
    if (!response.ok || !payload.ok) throw new Error(payload.message || page.dataset.messageFallback);
    window.LifeFlowToast?.show?.(payload.message);
    window.location.reload();
  }

  document.querySelectorAll('[data-todo-complete]').forEach(button => {
    button.addEventListener('click', async () => {
      const body = new FormData();
      body.append('_csrf_token', timeForm.querySelector('input[name="_csrf_token"]').value);
      body.append('daily_plan_item_id', button.dataset.itemId || '');
      if (button.dataset.startIndex !== '' && button.dataset.endIndex !== '') {
        body.append('start_index', button.dataset.startIndex);
        body.append('end_index', button.dataset.endIndex);
      }
      button.disabled = true;
      try { await submit(body); }
      catch (error) { window.LifeFlowToast?.show?.(error.message || page.dataset.messageFallback); }
      finally { button.disabled = false; }
    });
  });

  timeForm.addEventListener('submit', async event => {
    event.preventDefault();
    const submitButton = timeForm.querySelector('button[type="submit"]');
    if (submitButton) submitButton.disabled = true;
    try { await submit(new FormData(timeForm)); }
    catch (error) { window.LifeFlowToast?.show?.(error.message || page.dataset.messageFallback); }
    finally { if (submitButton) submitButton.disabled = false; }
  });

  document.querySelectorAll('[data-todo-close]').forEach(button => button.addEventListener('click', close));
  document.addEventListener('keydown', event => {
    if (event.defaultPrevented || document.querySelector('.lf-date-dialog[open]') || document.getElementById('lifeFlowUiLayer')?.hidden === false) return;
    if (event.key === 'Tab') {
      const activeLayer = [carryoverLayer, statusLayer, recurringLayer, editLayer, createLayer, layer].find(item => item && !item.hidden);
      const panel = activeLayer?.querySelector('[role="dialog"]');
      if (!panel) return;
      const controls = Array.from(panel.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
        .filter(control => control.getClientRects().length > 0);
      const first = controls[0], last = controls[controls.length - 1];
      if (!first) return;
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
      return;
    }
    if (event.key !== 'Escape') return;
    if (carryoverLayer && !carryoverLayer.hidden) { closeCarryovers(); return; }
    if (statusLayer && !statusLayer.hidden) { closeStatus(); return; }
    if (recurringLayer && !recurringLayer.hidden) { closeRecurring(); return; }
    if (!layer.hidden) close();
    if (createLayer && !createLayer.hidden) {
      closeCreate();
    }
    if (editLayer && !editLayer.hidden) closeEdit();
  });
  const linkedItem = window.location?.search ? new URLSearchParams(window.location.search).get('item_id') : null;
  const somedayItem = window.location?.search ? new URLSearchParams(window.location.search).get('someday_id') : null;
  const openPlanKey = 'lifeflow.todo.open-plan:' + window.location?.search;
  try {
    const openPlanId = window.sessionStorage.getItem(openPlanKey);
    if (openPlanId && /^\d+$/.test(openPlanId)) {
      const details = page.querySelector(`[data-todo-item="${openPlanId}"] .todo-agenda-plans`);
      if (details) details.open = true;
      window.sessionStorage.removeItem(openPlanKey);
    }
  } catch { /* Session storage may be unavailable. */ }
  document.addEventListener('change', async event => {
    const select = event.target;
    const form = select.closest?.('[data-todo-plan-status]');
    if (!form || select.name !== 'manual_status') return;
    const previous = Array.from(select.options).find(option => option.defaultSelected)?.value;
    const body = new FormData(form);
    select.disabled = true;
    try {
      const response = await fetch(form.action, {method: 'POST', body, headers: {Accept: 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message);
      const row = form.closest('[data-todo-item]');
      if (row) {
        try { window.sessionStorage.setItem(openPlanKey, row.dataset.todoItem); } catch { /* Reload still applies saved status. */ }
      }
      window.location.reload();
    } catch (error) {
      select.value = previous;
      select.disabled = false;
      showTodoDeleteMessage(error.message || '계획 상태를 변경하지 못했어요.');
    }
  });
  document.querySelectorAll('[data-todo-carryover-form]').forEach(form => form.addEventListener('submit', async event => {
    event.preventDefault();
    if (form.dataset.saving === '1') return;
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    form.dataset.saving = '1'; button.disabled = true;
    try {
      const response = await fetch(form.action, {method:'POST', body:new FormData(form), headers:{Accept:'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || '오늘 할 일로 등록하지 못했습니다.');
      window.location.href = '/todo?date=' + encodeURIComponent(result.date);
    } catch (error) {
      const message = error.message || '오늘 할 일로 등록하지 못했습니다.';
      if (window.LifeFlowToast?.show) window.LifeFlowToast.show(message);
      else window.alert(message);
      form.dataset.saving = '0'; button.disabled = false;
    }
  }));
  if (linkedItem && /^\d+$/.test(linkedItem)) {
    Array.from(document.querySelectorAll('[data-todo-block-status]')).find(button => button.dataset.itemId === linkedItem)?.click();
  }
  if (somedayItem && /^\d+$/.test(somedayItem)) {
    document.querySelector(`[data-someday="1"][data-item-id="${somedayItem}"]`)?.click();
  }
})();
