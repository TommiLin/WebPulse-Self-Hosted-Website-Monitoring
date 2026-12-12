'use strict';
(() => {
  const root=document.documentElement;
  let theme=root.dataset.theme==='dark'?'dark':'light';
  // A local preference is a fallback when the browser does not retain cookies.
  if(!document.cookie.split(';').some(c=>c.trim().startsWith('wp_theme='))){
    try { const saved=localStorage.getItem('webpulse-theme');if(saved==='light'||saved==='dark')theme=saved; } catch (_) {}
  }
  root.dataset.theme=theme;
  const refresh=()=>document.querySelectorAll('[data-theme-toggle]').forEach(button=>{
    const dark=theme==='dark';button.setAttribute('aria-pressed',String(dark));
    const label=dark?'Switch to light theme':'Switch to dark theme';
    button.setAttribute('aria-label',window.WebPulseI18n?.t(label)??label);
    button.title=window.WebPulseI18n?.t(label)??label;
    button.querySelector('[data-theme-icon]').textContent=dark?'☀':'☾';
  });
  document.addEventListener('DOMContentLoaded',()=>{
    refresh();
    document.querySelectorAll('[data-theme-toggle]').forEach(button=>button.addEventListener('click',()=>{
      theme=theme==='dark'?'light':'dark';root.dataset.theme=theme;
      try{localStorage.setItem('webpulse-theme',theme);}catch(_){}
      document.cookie='wp_theme='+theme+'; Path=/; Max-Age=31536000; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');
      refresh();
    }));
  });
})();
