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
  if (agendaForm) {
    const date = agendaForm.elements.date;
    const dateMode = agendaForm.elements.date_mode;
    const planEditor = agendaForm.querySelector('[data-todo-plan-editor]');
    const rows = planEditor.querySelector('[data-todo-plan-rows]');
    const rangeTemplate = planEditor.querySelector('[data-todo-plan-template]');
    const reminder = agendaForm.querySelector('[data-todo-create-reminder]');
    const routine = agendaForm.elements.is_routine;
    const error = agendaForm.querySelector('[data-todo-agenda-error]');
    const dateChoices = Array.from(agendaForm.querySelectorAll('[data-todo-date-choice]'));
    function syncPlanFields() {
      const someday = dateMode.value === 'someday';
      routine.disabled = someday;
      if (someday && routine.checked) {
        routine.checked = false;
        routine.dispatchEvent(new Event('change', {bubbles: true}));
      }
      planEditor.hidden = planEditor.disabled = someday || routine.checked;
      reminder.hidden = reminder.querySelector('select').disabled = planEditor.disabled || rows.children.length === 0;
      const location = agendaForm.querySelector('[data-location-fields]');
      if (location) location.hidden = location.querySelector('[data-location-value]').disabled = routine.checked;
    }
    function selectDate(mode) {
      dateMode.value = mode;
      date.hidden = mode !== 'custom';
      dateChoices.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.todoDateChoice === mode)));
      const routineStart = agendaForm.elements.routine_start_date;
      if (date.value && routineStart) {
        routineStart.value = date.value;
        routineStart.dispatchEvent(new Event('change'));
      }
      syncPlanFields();
    }
    dateChoices.forEach(button => button.addEventListener('click', () => {
      const mode = button.dataset.todoDateChoice;
      if (mode === 'custom') {
        date.hidden = false;
        selectDate('custom');
        if (!window.LifeFlowDatePicker?.open(date, button)) date.focus();
        return;
      }
      date.value = mode === 'tomorrow' ? date.dataset.tomorrow : date.defaultValue;
      selectDate(mode);
    }));
    date.addEventListener('change', () => selectDate('custom'));
    agendaForm.querySelector('[data-todo-add-range]').addEventListener('click', () => {
      if (rows.children.length >= 144) return;
      rows.append(rangeTemplate.content.cloneNode(true));
      syncPlanFields();
      rows.lastElementChild.querySelector('select').focus();
    });
    rows.addEventListener('click', event => {
      const button = event.target.closest('[data-todo-remove-range]');
      if (!button) return;
      button.closest('.todo-plan-range').remove();
      syncPlanFields();
      agendaForm.querySelector('[data-todo-add-range]').focus();
    });
    routine.addEventListener('change', syncPlanFields);
    agendaForm.querySelectorAll('[data-todo-recent]').forEach(button => button.addEventListener('click', () => {
      agendaForm.elements.title.value = button.dataset.title;
      const goal = agendaForm.elements.goal_id;
      goal.value = button.dataset.goal;
      if (goal.selectedIndex < 0) goal.value = '';
      window.LifeFlowLocation?.fill(agendaForm, JSON.parse(button.dataset.location));
    }));
    const editDate = document.getElementById('todoEditSomedayDate');
    editDate?.addEventListener('click', () => window.LifeFlowDatePicker?.open(editDate, editDate));
    agendaForm.addEventListener('submit', async event => {
      event.preventDefault();
      const submitter = agendaForm.querySelector('[type="submit"]');
      if (submitter.disabled) return;
      submitter.disabled = true;
      error.hidden = true;
      try {
        const response = await fetch(agendaForm.action, {method: 'POST', body: new FormData(agendaForm), headers: {Accept: 'application/json'}});
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || '할 일을 추가하지 못했어요.');
        window.location.assign('/todo?date=' + encodeURIComponent(result.date || date.defaultValue));
      } catch (failure) {
        error.textContent = failure instanceof SyntaxError ? '저장 결과를 확인하지 못했어요.' : failure.message;
        error.hidden = false;
        submitter.disabled = false;
      }
    });
    syncPlanFields();
  }
  const routineCheckbox = createLayer?.querySelector('[data-todo-create-routine]');
  const routinePeriod = createLayer?.querySelector('[data-todo-routine-period]');
  if (routineCheckbox && routinePeriod) {
    const start = routinePeriod.querySelector('[name="routine_start_date"]');
    const end = routinePeriod.querySelector('[name="routine_end_date"]');
    const notice = routinePeriod.querySelector('[data-todo-routine-long-period]');
    const syncRoutinePeriod = () => {
      routinePeriod.hidden = routinePeriod.disabled = !routineCheckbox.checked;
      end.min = start.value;
      const days = (Date.parse(end.value) - Date.parse(start.value)) / 86400000 + 1;
      notice.hidden = !(days >= 90);
    };
    [routineCheckbox, start, end].forEach(input => input.addEventListener('change', syncRoutinePeriod));
    syncRoutinePeriod();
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
  const editGoalPicker = document.querySelector('[data-todo-goal-picker]');
  const editGoalSummary = document.querySelector('[data-todo-goal-summary]');
  const editGoalInputs = Array.from(document.querySelectorAll('[data-todo-goal-picker] input[name="goal_id"]'));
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

  function closeEdit() {
    if (!editLayer || todoDeletePending) return;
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

  function setEditGoal(goalId) {
    const selectedValue = String(goalId || '');
    let selected = editGoalInputs.find(input => input.value === selectedValue);
    if (!selected) selected = editGoalInputs.find(input => input.value === '');
    if (selected) selected.checked = true;
    if (editGoalSummary) {
      const label = selected?.dataset.goalLabel?.trim() || '';
      editGoalSummary.textContent = label === '' ? '연결하기 ›' : `${label} ›`;
    }
  }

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
    createLayer.hidden = false;
    document.body.classList.add('is-menu-open');
    window.setTimeout(() => document.getElementById('todoCreateTitle')?.focus(), 0);
  }));
  if (routineCheckbox && new URLSearchParams(window.location.search).get('create') === 'routine') {
    routineCheckbox.checked = true;
    routineCheckbox.dispatchEvent(new Event('change'));
    document.querySelector('[data-todo-create-open]')?.click();
  }
  if (window.location?.search && new URLSearchParams(window.location.search).get('create') === 'todo') {
    document.querySelector('[data-todo-create-open]')?.click();
  }
  function closeCreate() {
    if (!createLayer) return;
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
    recurringHeading.textContent = editing ? '반복 할 일 수정' : '반복 할 일 추가';
    recurringSubmit.textContent = editing ? '수정 저장' : '반복 할 일 추가';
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
      if (!response.ok || !result.ok) throw new Error(result.message || '반복 할 일을 삭제하지 못했습니다.');
      const url = new URL(window.location.href);
      url.searchParams.set('tab', 'recurring');
      window.location.assign(url.toString());
    } catch (error) {
      recurringSaving = false;
      recurringDelete.disabled = false;
      recurringSubmit.disabled = false;
      showTodoDeleteMessage(error.message || '반복 할 일을 삭제하지 못했습니다.');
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
    const fallbackMessage = recurringId.value ? '반복 할 일을 수정하지 못했습니다.' : '반복 할 일을 추가하지 못했습니다.';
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
    const heading = todoSortList.querySelector('[data-todo-untimed-heading]');
    const firstUntimed = todoSortMode === 'time' && ordered.find(({row}) => row.dataset.sortTime === '');
    if (heading) {
      heading.hidden = !firstUntimed;
      if (firstUntimed) firstUntimed.row.before(heading);
    }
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
    document.body.classList.remove('is-menu-open');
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
  document.querySelectorAll('[data-todo-block-status]').forEach(button => button.addEventListener('click', () => {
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
  }));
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
  async function moveAgenda(row, destination) {
    if (movingAgenda || !row) return;
    movingAgenda = true;
    try {
      const body = new FormData();
      body.set('_csrf_token', editForm.elements._csrf_token.value);
      body.set('daily_plan_item_id', row.dataset.itemId);
      body.set('source_date', row.dataset.sourceDate);
      body.set('destination', destination);
      const response = await fetch('/todo/agenda/move', {method: 'POST', body, headers: {Accept: 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message);
      window.location.assign('/todo?date=' + encodeURIComponent(result.date));
    } catch (error) {
      showTodoDeleteMessage(error instanceof SyntaxError ? '이동 결과를 확인하지 못했어요.' : (error.message || '할 일을 옮기지 못했어요.'));
      movingAgenda = false;
    }
  }
  editForm?.querySelectorAll?.('[data-todo-agenda-move]')?.forEach(button =>
    button.addEventListener('click', () => moveAgenda(editTrigger, button.dataset.todoAgendaMove)));

  const dropTargets = Array.from(page.querySelectorAll('[data-todo-today-drop]'));
  let agendaDrag;
  function trackAgendaDrop(event) {
    if (!agendaDrag || event.pointerId !== agendaDrag.pointerId) return;
    const {grip, x, y} = agendaDrag;
    if (!agendaDrag.active && Math.hypot(event.clientX - x, event.clientY - y) < 8) return;
    agendaDrag.active = true;
    grip.classList.add('is-dragging');
    agendaDrag.target = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-todo-today-drop]');
    dropTargets.forEach(target => target.classList.toggle('is-todo-drop-target', target === agendaDrag.target));
    agendaDrag.yNow = event.clientY;
    if (!agendaDrag.frame) agendaDrag.frame = requestAnimationFrame(scrollAgendaDrag);
  }
  function scrollAgendaDrag() {
    if (!agendaDrag?.active) return;
    const {yNow} = agendaDrag;
    if (yNow < 100) window.scrollBy(0, -10);
    else if (yNow > window.innerHeight - 100) window.scrollBy(0, 10);
    agendaDrag.frame = requestAnimationFrame(scrollAgendaDrag);
  }
  document.querySelectorAll('[data-todo-agenda-grip]').forEach(grip => {
    const row = grip.parentElement.querySelector('[data-todo-edit-open]');
    let ignoreClick = false;
    grip.addEventListener('pointerdown', event => {
      if (!event.isPrimary || event.button !== 0 || movingAgenda) return;
      ignoreClick = false;
      agendaDrag = {grip, pointerId: event.pointerId, x: event.clientX, y: event.clientY};
      grip.setPointerCapture(event.pointerId);
    });
    grip.addEventListener('pointermove', trackAgendaDrop);
    const finish = event => {
      if (!agendaDrag || event.pointerId !== agendaDrag.pointerId) return;
      const drag = agendaDrag;
      agendaDrag = null;
      if (drag.frame) cancelAnimationFrame(drag.frame);
      grip.classList.remove('is-dragging');
      dropTargets.forEach(target => target.classList.remove('is-todo-drop-target'));
      ignoreClick = drag.active;
      if (drag.active && event.type === 'pointerup' && document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-todo-today-drop]')) {
        moveAgenda(row, 'today');
      }
    };
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(type => grip.addEventListener(type, finish));
    grip.addEventListener('click', event => {
      if (ignoreClick && event.detail !== 0) { ignoreClick = false; return; }
      row?.click();
    });
  });
  sortTodoRows();
  document.querySelectorAll('[data-todo-edit-open]').forEach(button => button.addEventListener('click', () => {
    if (!editLayer || !editForm || !editId || !editTitle || editGoalInputs.length === 0) return;
    editTrigger = button;
    editId.value = button.dataset.itemId || '';
    const actions = editForm.querySelector('[data-todo-agenda-sheet-actions]');
    if (actions) {
      const sourceDate = button.dataset.sourceDate;
      const hasDate = Boolean(sourceDate) && button.dataset.someday !== '1';
      actions.hidden = !sourceDate;
      actions.querySelector('[data-todo-agenda-move="today"]').hidden = button.dataset.canMove !== '1';
      actions.querySelector('[data-todo-agenda-move="someday"]').hidden = !hasDate || button.dataset.canMove !== '1';
      const link = actions.querySelector('[data-todo-agenda-date-link]');
      link.hidden = !hasDate;
      link.href = hasDate ? '/todo?date=' + encodeURIComponent(sourceDate) : '/todo';
      const readOnly = button.dataset.readOnly === '1';
      editTitle.readOnly = readOnly;
      editForm.querySelectorAll('input[name="importance"], input[name="goal_id"]').forEach(input => { input.disabled = readOnly; });
      editForm.querySelector('[data-todo-delete]').hidden = readOnly || button.dataset.canDelete === '0' || hasDate;
      editForm.querySelector('button[type="submit"]').hidden = readOnly;
      editForm.querySelector('[data-location-fields]').hidden = readOnly;
    }
    const dateField = editForm.querySelector('[data-todo-someday-date]');
    if (dateField) {
      dateField.hidden = button.dataset.someday !== '1';
      const input = dateField.querySelector('input');
      input.disabled = dateField.hidden;
      input.value = '';
    }
    window.LifeFlowLocation?.open(editForm, 'todo', editId.value);
    editTitle.value = button.dataset.title || '';
    setEditGoal(button.dataset.goalId || '');
    if (editGoalPicker) editGoalPicker.open = false;
    editForm.querySelectorAll('input[name="importance"]').forEach(input => {
      input.checked = input.value === (button.dataset.importance || 'D');
    });
    editLayer.hidden = false;
    document.body.classList.add('is-menu-open');
    window.setTimeout(() => editTitle.focus(), 0);
  }));
  document.querySelectorAll('[data-todo-edit-close]').forEach(button => button.addEventListener('click', closeEdit));
  editGoalInputs.forEach(input => input.addEventListener('change', () => setEditGoal(input.value)));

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
