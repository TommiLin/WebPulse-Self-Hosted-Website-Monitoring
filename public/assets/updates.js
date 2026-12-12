'use strict';
(() => {
  const panel = document.querySelector('[data-version-panel]');
  if (!panel) return;
  const status = panel.querySelector('[data-version-status]');
  const install = panel.querySelector('[data-install-update]');
  const retry = panel.querySelector('[data-version-retry]');
  const releaseLink = panel.querySelector('[data-release-link]');
  const progress = panel.querySelector('[data-update-progress]');
  const orbit = panel.querySelector('[role="progressbar"]');
  const reload = panel.querySelector('[data-update-reload]');
  let busy = false;

  function state(name, message) {
    panel.classList.remove('version-checking', 'version-current', 'version-available', 'version-error');
    panel.classList.add('version-' + name);
    status.textContent = message;
    releaseLink.hidden = name !== 'error';
    retry.hidden = busy;
  }

  function request(action) {
    return fetch('index.php?page=update_api', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ action, csrf: panel.dataset.csrf })
    });
  }

  async function check() {
    if (busy) return;
    busy = true;
    if (install) install.hidden = true;
    state('checking', panel.dataset.checking);
    try {
      const response = await request('check');
      const result = await response.json();
      if (!response.ok || result.state === 'error') throw new Error(result.message || panel.dataset.error);
      if (!['current', 'available'].includes(result.state)) throw new Error(panel.dataset.error);
      panel.querySelector('[data-version-number]').textContent = result.version;
      state(result.state, result.state === 'current' ? panel.dataset.current : panel.dataset.available + ' · ' + result.latest);
      if (install) install.hidden = result.state !== 'available' || !result.canUpdate;
    } catch (error) {
      state('error', error.message || panel.dataset.error);
    } finally {
      busy = false;
      retry.hidden = false;
    }
  }

  function eventReceived(event) {
    if (event.type === 'error') throw new Error(event.message);
    if (event.type === 'progress') {
      const percent = Math.max(0, Math.min(100, Number(event.percent) || 0));
      orbit.setAttribute('aria-valuenow', String(percent));
      panel.querySelector('[data-update-arc]').setAttribute('stroke-dasharray', percent + ' 100');
      panel.querySelector('[data-update-percent]').textContent = percent + '%';
      panel.querySelector('[data-update-stage]').textContent = event.stage;
    }
    if (event.type === 'done') {
      progress.classList.remove('is-running');
      panel.querySelector('[data-version-number]').textContent = event.version;
      state('current', event.message);
      reload.hidden = false;
      return true;
    }
    return false;
  }

  async function update() {
    if (busy) return;
    busy = true;
    install.hidden = true;
    retry.hidden = true;
    progress.hidden = false;
    progress.classList.add('is-running');
    reload.hidden = true;
    orbit.setAttribute('aria-valuenow', '0');
    panel.querySelector('[data-update-arc]').setAttribute('stroke-dasharray', '0 100');
    panel.querySelector('[data-update-percent]').textContent = '0%';
    state('available', panel.dataset.working);
    let completed = false;
    try {
      const response = await request('install');
      if (!response.ok) {
        const error = await response.json();
        throw new Error(error.message || panel.dataset.failed);
      }
      if (!response.body) throw new Error(panel.dataset.failed);
      const reader = response.body.getReader();
      const decoder = new TextDecoder();
      let buffer = '';
      while (true) {
        const chunk = await reader.read();
        buffer += decoder.decode(chunk.value || new Uint8Array(), { stream: !chunk.done });
        const lines = buffer.split('\n');
        buffer = lines.pop();
        for (const line of lines) {
          if (line.trim()) completed = eventReceived(JSON.parse(line)) || completed;
        }
        if (chunk.done) break;
      }
      if (buffer.trim()) completed = eventReceived(JSON.parse(buffer)) || completed;
      if (!completed) throw new Error(panel.dataset.failed);
    } catch (error) {
      state('error', error.message || panel.dataset.failed);
    } finally {
      busy = false;
      progress.classList.remove('is-running');
      retry.hidden = false;
    }
  }

  retry.addEventListener('click', check);
  install?.addEventListener('click', update);
  reload.addEventListener('click', () => location.reload());
  check();
})();
