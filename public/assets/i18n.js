'use strict';
(() => {
  const catalog=JSON.parse(document.body.dataset.i18n || '{}');
  window.WebPulseI18n={
    locale:catalog.locale || 'en-US',
    t(key,values={}) {
      const message=catalog.messages?.[key] ?? key;
      return message.replace(/\{([a-zA-Z0-9_]+)\}/g,(match,name)=>Object.hasOwn(values,name)?String(values[name]):match);
    }
  };
  document.querySelectorAll('[data-auto-language] select, [data-auto-submit] select').forEach(select=>{
    select.addEventListener('change',()=>select.form.requestSubmit());
  });
})();

document.querySelectorAll('.monitor-directory-row').forEach(row=>{
  const link=row.querySelector('[data-monitor-link]');
  if (!link) return;
  row.addEventListener('click',event=>{
    if (event.defaultPrevented || event.target.closest('a,button,input,select,textarea,label')) return;
    if (window.getSelection()?.toString()) return;
    if (event.ctrlKey || event.metaKey) window.open(link.href,'_blank','noopener');
    else window.location.assign(link.href);
  });
});
