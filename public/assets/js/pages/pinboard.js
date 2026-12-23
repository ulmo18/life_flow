document.querySelectorAll('[data-pinboard-entry]').forEach((entry) => {
  const type = entry.querySelector('[data-pinboard-type]');
  if (!type) return;
  const update = () => {
    entry.querySelector('[data-pinboard-date]').hidden = ['memo', 'goal'].includes(type.value);
    entry.querySelector('[data-pinboard-time]').hidden = !['plan', 'actual'].includes(type.value);
    entry.querySelector('[data-pinboard-anniversary]').hidden = type.value !== 'anniversary';
  };
  type.addEventListener('change', update);
  entry.querySelector('input[type="date"]').addEventListener('click', (event) => {
    if (window.LifeFlowDatePicker?.open(event.currentTarget)) event.preventDefault();
  });
  update();
});
