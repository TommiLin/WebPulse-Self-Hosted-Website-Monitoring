'use strict';
(() => {
  const tr = window.WebPulseI18n.t;
  const root = document.getElementById('incident-explorer');
  if (!root) return;
  const data = JSON.parse(root.dataset.history);
  const chart = document.getElementById('pulse-chart');
  const legend = document.getElementById('pulse-chart-legend');
  const observation = document.getElementById('chart-observation');
  const detail = document.getElementById('incident-detail');
  let bins = data.bins;
  const storageKey = 'webpulse-chart-' + data.selectedId;
  let mode = 'latency', selected = -1, inspected = -1;
  try { const saved = sessionStorage.getItem(storageKey); if (['latency', 'errors', 'codes'].includes(saved)) mode = saved; } catch (_) { /* Storage may be disabled. */ }
  const utc = t => new Intl.DateTimeFormat(window.WebPulseI18n.locale, {timeZone:'UTC', day:'2-digit', month:'2-digit', hour:'2-digit', minute:'2-digit'}).format(new Date(t * 1000));
  const shortTime = t => new Intl.DateTimeFormat(window.WebPulseI18n.locale, data.period === '24h' ? {timeZone:'UTC',hour:'2-digit',minute:'2-digit'} : {timeZone:'UTC',day:'2-digit',month:'2-digit',hour:'2-digit'}).format(new Date(t * 1000));
  const el = (tag, cls, text) => { const node = document.createElement(tag); if (cls) node.className = cls; if (text !== undefined) node.textContent = text; return node; };
  const svgEl = (tag, attributes, text) => { const node = document.createElementNS('http://www.w3.org/2000/svg',tag); for (const [key,value] of Object.entries(attributes)) node.setAttribute(key,String(value)); if(text !== undefined) node.textContent=text; return node; };
  const duration = incident => {
    const end = incident.end || (incident.state === 'active' ? Math.floor(Date.now()/1000) : incident.last);
    const seconds = Math.max(0,end-incident.start), minutes = Math.floor(seconds/60);
    const value = minutes >= 60 ? Math.floor(minutes/60)+tr(" h ")+minutes%60+tr("min") : minutes+tr(" min ")+seconds%60+tr(" s");
    return (incident.state === 'unknown' ? '≥ ' : '') + value;
  };
  function addEvent(time, title) {
    const row=el('div','event-entry'), dot=el('i'), body=el('div');
    body.append(el('strong','',title),el('time','',utc(time)+' UTC')); row.append(dot,body); detail.append(row);
  }
  function showMonitor(id) {
    const series=data.series?.[id]; if(!series)return false;
    data.selectedId=+id;bins=series.bins;
    document.getElementById('chart-title').textContent=series.name;
    document.getElementById('chart-service').value=String(id);
    document.getElementById('selected-p95').textContent=series.p95===null?tr("No data"):series.p95+tr(" ms");
    document.getElementById('selected-p95-name').textContent=series.name;
    document.getElementById('workbench-service').textContent=series.name;
    if(document.getElementById('monitor-workbench').open){const address=new URL(location.href);address.searchParams.set('monitor',id);history.replaceState(null,'',address);document.querySelectorAll('.period-switch a').forEach(link=>{const target=new URL(link.href);target.searchParams.set('monitor',id);link.href=target.href;});}
    const hasIncidents=data.incidents.some(i=>i.monitor_id===+id);
    root.querySelector('.pulse-inspector').hidden=!hasIncidents;
    root.querySelector('.pulse-workspace').classList.toggle('without-incidents',!hasIncidents);
    document.querySelectorAll('[data-row-monitor]').forEach(row=>row.classList.toggle('selected-monitor',+row.dataset.rowMonitor===+id));
    return true;
  }
  function selectIncident(index) {
    const incident = data.incidents[index]; if (!incident) return;
    showMonitor(incident.monitor_id);
    selected=index; detail.replaceChildren();
    detail.append(el('span','detail-kind',incident.kind), el('div','detail-service',incident.name),el('div','detail-duration',duration(incident)));
    detail.append(el('p','detail-state'+(incident.state==='unknown'?' unknown':''),{resolved:tr("Recovery confirmed by a check"),active:tr("Ongoing · since detection"),unknown:tr("Recovery not confirmed")}[incident.state]));
    detail.append(el('div','incident-error',incident.error || (incident.code ? 'HTTP '+incident.code : tr("Connection error"))));
    addEvent(incident.start,tr("First failure in the selected history"));
    if (incident.last !== incident.start) addEvent(incident.last,tr("Last failure · total ")+incident.failures+tr(" checks"));
    if (incident.end) addEvent(incident.end,tr("Successful response received"));
    const deliveries=data.deliveries.filter(job => +job.monitor_id===incident.monitor_id && +job.created_at>=incident.start && +job.created_at<=(incident.end||data.until)).slice(0,5).reverse();
    for (const job of deliveries) addEvent(+(job.sent_at || job.created_at),job.channel+' · '+({pending:tr("queued"),processing:tr("sending"),sent:tr("accepted by provider"),failed:tr("delivery failed")}[job.state] || job.state));
    if (deliveries.length) detail.append(el('p','footnote',tr("Showing delivery events during the incident.")));
    const link=el('a','incident-detail-link',tr("Open monitor history →")); link.href='index.php?page=monitor&id='+incident.monitor_id; detail.append(link);
    root.querySelectorAll('[data-incident]').forEach(button => button.setAttribute('aria-pressed',String(+button.dataset.incident===index)));
    draw();
  }
  function inspectBin(index) {
    const bin=bins[index]; if(!bin)return; inspected=index;
    observation.textContent=utc(bin.time)+' UTC · '+bin.total+tr(" checks · ")+bin.errors+tr(" errors · p50: ")+(bin.p50===null?tr("no data"):bin.p50+tr(" ms"))+' · p95: '+(bin.p95===null?tr("no data"):bin.p95+tr(" ms"));
    draw();
  }
  function pickBin(index, monitor) {
    const width=(data.until-data.since)/Math.max(1,bins.length), start=data.since+index*width, end=start+width;
    root.querySelectorAll('[data-bin]').forEach(b=>b.setAttribute('aria-pressed',String(+b.dataset.bin===index && +b.dataset.monitor===monitor)));
    const incidentIndex=data.incidents.findIndex(incident=>incident.monitor_id===monitor && incident.start<end && (incident.end||incident.last+1)>=start);
    if(incidentIndex>=0)selectIncident(incidentIndex);
    else {
      selected=-1;detail.replaceChildren(el('div','detail-service',tr("Check interval")),el('p','muted',utc(start)+' — '+utc(end)+' UTC'),el('p','muted',tr("No incident from the displayed list overlaps this interval. Empty segments mean no checks were recorded.")));
      root.querySelectorAll('[data-incident]').forEach(b=>b.setAttribute('aria-pressed','false'));
    }
    if(monitor===data.selectedId) inspectBin(index); else draw();
  }
  function draw() {
    chart.replaceChildren(); legend.replaceChildren();
    const w=Math.round(chart.getBoundingClientRect().width), h=chart.clientHeight;
    if(w<120)return;
    if(!bins.some(bin=>bin.total>0)) { chart.append(el('div','chart-empty',tr("No scheduled checks in this period yet"))); return; }
    const left=47, right=12, top=21, bottom=35, pw=w-left-right, ph=h-top-bottom;
    const max=mode==='latency'?Math.max(1,...bins.map(bin=>bin.p95||0))*1.15:mode==='errors'?Math.max(1,...bins.map(bin=>bin.errors))*1.15:100;
    const x=time=>left+(time-data.since)/(data.until-data.since)*pw, y=value=>top+ph-value/max*ph;
    const svg=svgEl('svg',{viewBox:`0 0 ${w} ${h}`,role:'img','aria-label':mode==='latency'?tr("p50 and p95 latency in milliseconds"):mode==='errors'?tr("Errors by time interval"):tr("Check result proportions, percent")});
    const defs=svgEl('defs',{}), gradient=svgEl('linearGradient',{id:'pulse-gradient',x1:'0',x2:'0',y1:'0',y2:'1'});
    gradient.append(svgEl('stop',{offset:'0%','stop-color':'var(--chart-primary)','stop-opacity':'.25'}),svgEl('stop',{offset:'100%','stop-color':'var(--chart-primary)','stop-opacity':'.01'})); defs.append(gradient);svg.append(defs);
    for(let i=0;i<4;i++){const value=max*(3-i)/3, yy=y(value);svg.append(svgEl('line',{x1:left,x2:w-right,y1:yy,y2:yy,class:'pulse-gridline'}),svgEl('text',{x:left-8,y:yy+4,'text-anchor':'end',class:'pulse-axis-label'},Math.round(value)));}
    svg.append(svgEl('text',{x:left,y:11,class:'pulse-axis-label'},mode==='latency'?tr("ms"):mode==='errors'?tr("errors"):'%'));
    const ticks=w<450?3:5;
    for(let i=0;i<ticks;i++){const t=data.since+(data.until-data.since)*i/(ticks-1);svg.append(svgEl('text',{x:x(t),y:h-10,class:'pulse-axis-label','text-anchor':i===0?'start':i===ticks-1?'end':'middle'},shortTime(t)));}
    for(const [i,incident] of data.incidents.entries()){
      if(incident.monitor_id!==data.selectedId)continue;
      const start=Math.max(data.since,incident.start), end=Math.min(data.until,incident.end || (incident.state==='active'?data.until:incident.last+60));
      svg.append(svgEl('rect',{x:x(start),y:top,width:Math.max(3,x(end)-x(start)),height:ph,class:'pulse-band'+(selected===i?' selected':'')}));
    }
    const bucket=(data.until-data.since)/bins.length;
    if(mode==='latency'){
      for(const [key,cls] of [['p95','pulse-latency'],['p50','pulse-p50']]) {
        let segment=[];
        const flush=()=>{if(!segment.length)return;const points=segment.map(p=>p.join(',')).join(' ');if(key==='p95')svg.append(svgEl('polygon',{points:segment[0][0]+','+(top+ph)+' '+points+' '+segment.at(-1)[0]+','+(top+ph),fill:'url(#pulse-gradient)'}));svg.append(svgEl('polyline',{points,class:cls}));if(segment.length===1)svg.append(svgEl('circle',{cx:segment[0][0],cy:segment[0][1],r:3,class:'pulse-dot'}));segment=[];};
        bins.forEach(bin=>{if(bin[key]===null){flush();return;}segment.push([x(bin.time+bucket/2),y(bin[key])]);});flush();
      }
    } else {
      bins.forEach(bin=>{
        const xx=x(bin.time)+1, bar=Math.max(1,pw/bins.length-3);
        if(mode==='errors'){if(bin.errors>0)svg.append(svgEl('rect',{x:xx,y:y(bin.errors),width:bar,height:Math.max(1,top+ph-y(bin.errors)),rx:2,fill:'var(--chart-error)'}));}
        else if(bin.total>0){
          let accumulated=0;
          for(const [count,color] of [[bin.total-bin.errors,'var(--chart-primary)'],[bin.http5,'var(--chart-error)'],[bin.http4,'var(--chart-warning)'],[bin.network,'var(--chart-network)']]){const part=count/bin.total*100;if(part>0)svg.append(svgEl('rect',{x:xx,y:y(accumulated+part),width:bar,height:part/max*ph,fill:color}));accumulated+=part;}
        }
      });
    }
    if(inspected>=0 && bins[inspected]){const bin=bins[inspected], xx=x(bin.time+bucket/2);svg.append(svgEl('line',{x1:xx,x2:xx,y1:top,y2:top+ph,class:'pulse-guide'}));if(mode==='latency'&&bin.p95!==null)svg.append(svgEl('circle',{cx:xx,cy:y(bin.p95),r:4,class:'pulse-dot'}));}
    const hit=svgEl('rect',{x:left,y:top,width:pw,height:ph,fill:'transparent'});
    const binAt=event=>Math.max(0,Math.min(bins.length-1,Math.floor((event.clientX-svg.getBoundingClientRect().left-left)/pw*bins.length)));
    hit.addEventListener('pointermove',event=>{const index=binAt(event);if(index!==inspected)inspectBin(index);});
    hit.addEventListener('click',event=>pickBin(binAt(event),data.selectedId));svg.append(hit);chart.append(svg);
    const items=mode==='latency'?[['','p95'],['p50',tr("p50 · dashed")],['bad',tr("Incident")]]:mode==='errors'?[['bad',tr("Failed checks")]]:[['','HTTP 2xx/3xx'],['bad','HTTP 5xx'],['http4','HTTP 4xx'],['network',tr("TLS / DNS / network")]];
    for(const [cls,label] of items){const span=el('span');span.append(el('i','legend-mark '+cls),document.createTextNode(label));legend.append(span);}
  }
  const keyboard=el('div','chart-keyboard'), label=el('label','',tr("Interval")), slider=el('input');
  slider.type='range';slider.id='chart-interval';slider.min='0';slider.max=String(Math.max(0,bins.length-1));slider.value='0';slider.disabled=!bins.some(b=>b.total>0);label.htmlFor=slider.id;
  slider.addEventListener('input',()=>{inspectBin(+slider.value);});slider.addEventListener('change',()=>pickBin(+slider.value,data.selectedId));keyboard.append(label,slider);observation.after(keyboard);
  root.querySelectorAll('[data-chart]').forEach(button=>{button.setAttribute('aria-pressed',String(button.dataset.chart===mode));button.addEventListener('click',()=>{mode=button.dataset.chart;root.querySelectorAll('[data-chart]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));try{sessionStorage.setItem(storageKey,mode);}catch(_){}draw();});});
  root.querySelectorAll('[data-incident]').forEach(button=>button.addEventListener('click',()=>selectIncident(+button.dataset.incident)));
  document.querySelectorAll('[data-select-monitor]').forEach(link=>link.addEventListener('click',event=>{const id=+link.dataset.selectMonitor;if(!data.series?.[id] || id!==+data.selectedId)return;event.preventDefault();document.getElementById('monitor-workbench').open=true;showMonitor(id);const incident=data.incidents.findIndex(i=>i.monitor_id===id);if(incident>=0)selectIncident(incident);else{selected=-1;detail.replaceChildren();draw();}slider.disabled=!bins.some(b=>b.total>0);document.getElementById('monitor-workbench').scrollIntoView({block:'start',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});}));
  root.querySelectorAll('[data-bin]').forEach(button=>{button.title=button.getAttribute('aria-label');button.addEventListener('click',()=>pickBin(+button.dataset.bin,+button.dataset.monitor));});
  showMonitor(data.selectedId);
  const initial=data.incidents.findIndex(incident=>incident.monitor_id===data.selectedId);
  if(initial>=0)selectIncident(initial);else draw();
  new ResizeObserver(draw).observe(chart);
  setInterval(()=>{if(selected<0)return;const incident=data.incidents[selected];if(incident?.state==='active'){if(Math.floor(Date.now()/1000)>incident.fresh_until){incident.state='unknown';selectIncident(selected);return;}const value=detail.querySelector('.detail-duration');if(value)value.textContent=duration(incident);}},1000);
})();
