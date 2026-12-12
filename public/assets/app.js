'use strict';
document.querySelectorAll('[data-open]').forEach(button => button.addEventListener('click', () => document.getElementById(button.dataset.open)?.showModal()));
document.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog')?.close()));
document.querySelectorAll('[data-confirm]').forEach(button => button.addEventListener('click', event => { if (!window.confirm(button.dataset.confirm)) event.preventDefault(); }));
const search = document.getElementById('search') || document.getElementById('monitor-search');
search?.addEventListener('input', () => { const term = search.value.toLocaleLowerCase(); document.querySelectorAll('[data-search]').forEach(row => { row.hidden = !row.dataset.search.includes(term); }); });
// Refresh the entire snapshot, including counters. Never refresh while editing.
if (search) setInterval(() => {
  if (document.visibilityState !== 'visible' || document.querySelector('dialog[open]') || document.activeElement?.matches('input,select,textarea') || document.activeElement?.closest('#incident-explorer') || search.value !== '') return;
  location.reload();
}, 30000);
