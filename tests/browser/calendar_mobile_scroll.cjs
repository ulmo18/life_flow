const assert = require('node:assert/strict');

async function main() {
  const { LIFEFLOW_QA_CDP_URL, LIFEFLOW_QA_BASE_URL, LIFEFLOW_QA_EMAIL, LIFEFLOW_QA_PASSWORD } = process.env;
  const targets = await (await fetch(LIFEFLOW_QA_CDP_URL + '/json/list')).json();
  const socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
  let id = 0;
  const pending = new Map();
  socket.onmessage = event => {
    const message = JSON.parse(event.data);
    const request = pending.get(message.id);
    if (!request) return;
    pending.delete(message.id);
    if (message.error) request.reject(new Error(message.error.message));
    else request.resolve(message.result);
  };
  function cdp(method, params = {}) {
    return new Promise((resolve, reject) => {
      const requestId = ++id;
      pending.set(requestId, { resolve, reject });
      socket.send(JSON.stringify({ id: requestId, method, params }));
    });
  }
  async function evaluate(expression) {
    const result = await cdp('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception.description);
    return result.result.value;
  }
  async function waitFor(expression) {
    for (let i = 0; i < 100; i++) {
      if (await evaluate(expression)) return;
      await new Promise(resolve => setTimeout(resolve, 100));
    }
    throw new Error('Timed out waiting for ' + expression);
  }

  try {
    await cdp('Page.navigate', { url: LIFEFLOW_QA_BASE_URL + '/login' });
    await waitFor('!!document.querySelector("input[name=email]") || (location.pathname === "/dashboard" && document.readyState === "complete")');
    if (await evaluate('location.pathname === "/login"')) await evaluate(`(() => {
      const email = document.querySelector('input[name=email]');
      email.value = ${JSON.stringify(LIFEFLOW_QA_EMAIL)};
      email.form.elements.password.value = ${JSON.stringify(LIFEFLOW_QA_PASSWORD)};
      email.form.requestSubmit();
    })()`);
    await waitFor('location.pathname !== "/login" && document.readyState === "complete"');
    await cdp('Emulation.setTouchEmulationEnabled', { enabled: true });
    for (const width of [360, 390, 430]) {
      await cdp('Emulation.setDeviceMetricsOverride', { width, height: 844, deviceScaleFactor: 2, mobile: true });
      await cdp('Page.navigate', { url: LIFEFLOW_QA_BASE_URL + '/calendar' });
      await waitFor('document.querySelector(".calendar-page")?.dataset.calendarViewReady === "1"');
      await evaluate('document.fonts.ready.then(() => new Promise(resolve => setTimeout(resolve, 350)))');
      for (const view of ['both', 'plan', 'actual']) {
        if (view !== 'both') await evaluate(`document.querySelector('button[data-calendar-view="${view}"]').click()`);
        for (const pace of ['slow', 'fast']) {
          const result = await evaluate(`(() => {
            const area = document.querySelector('[data-calendar-scroll]');
            area.scrollTop = 120;
            if (area.scrollTop !== 120) throw new Error(JSON.stringify({ height: area.clientHeight, scrollHeight: area.scrollHeight, overflow: getComputedStyle(area).overflow, body: document.body.className }));
            const targets = [...document.querySelectorAll('.daily-date-context, .calendar-sticky-timetable-titles > button, .calendar-ratio-dots')];
            window.qaScroll = { area, targets, before: targets.map(target => target.getBoundingClientRect().top), drift: 0, frames: 0 };
            const measure = () => {
              const state = window.qaScroll;
              if (!state.running) return;
              state.frames++;
              state.drift = Math.max(state.drift, ...targets.map((target, i) => Math.abs(target.getBoundingClientRect().top - state.before[i])));
              requestAnimationFrame(measure);
            };
            window.qaScroll.running = true;
            requestAnimationFrame(measure);
            const box = area.getBoundingClientRect();
            const x = Math.round(box.left + box.width / 3);
            const y = Math.round(box.top + box.height / 2);
            window.qaScroll.hit = document.elementFromPoint(x, y)?.className;
            window.qaScroll.viewport = { scale: visualViewport.scale, top: visualViewport.offsetTop };
            return { x, y };
          })()`);
          const steps = pace === 'slow' ? 24 : 8;
          await cdp('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [result] });
          for (let step = 1; step <= steps; step++) {
            await cdp('Input.dispatchTouchEvent', {
              type: 'touchMove', touchPoints: [{ x: result.x, y: result.y - Math.ceil(260 * step / steps) }],
            });
            if (pace === 'slow') await new Promise(resolve => setTimeout(resolve, 52));
          }
          await cdp('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
          const measured = await evaluate(`new Promise(resolve => setTimeout(() => {
            const state = window.qaScroll;
            state.running = false;
            resolve({ drift: state.drift, frames: state.frames, top: state.area.scrollTop, documentTop: window.scrollY, pageHeight: document.documentElement.scrollHeight,
              hit: state.hit, viewport: state.viewport, before: state.before, after: state.targets.map(target => target.getBoundingClientRect().top) });
          }, 240))`);
          assert(Math.abs(measured.top - 120) > 100 && measured.frames > 2, JSON.stringify(measured));
          assert.equal(measured.documentTop, 0);
          assert.equal(measured.pageHeight, 844);
          assert.equal(measured.drift, 0);
          console.log(`PASS ${width}px ${view} ${pace} touch scroll, header drift ${measured.drift}px`);
        }
      }
      await evaluate('document.querySelector("[data-calendar-fab-toggle]").click()');
      await waitFor('!document.querySelector("[data-event-sheet]").hidden');
      await evaluate('document.querySelector("[data-event-sheet] [data-calendar-close]").click()');
      assert.equal(await evaluate('document.querySelector(".calendar-page").dataset.calendarView'), 'actual');
    }
  } finally {
    socket.close();
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
