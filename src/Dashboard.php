<?php
declare(strict_types=1);
require_once __DIR__.'/Analytics.php';
$period=$_GET['period']??'24h';
if(!is_string($period) || !in_array($period,['24h','7d','30d'],true)) $period='24h';
$selectedId=isset($_GET['monitor']) && is_scalar($_GET['monitor'])?(int)$_GET['monitor']:0;
$data=dashboardData($org,$period,$selectedId,$membership);
$monitors=$data['monitors']; $selected=$data['selected']; $incidents=$data['incidents'];
$summary=$selected?$data['summaries'][(int)$selected['id']]:null;
$heartbeat=query("SELECT checked_at FROM heartbeats WHERE name='scheduler'")->fetchColumn();
$schedulerOk=$heartbeat && time()-(int)$heartbeat<max(180,(int)cfg('scheduler_interval_min')*120);
$mailHeartbeat=query("SELECT checked_at FROM heartbeats WHERE name='mail'")->fetchColumn();
$mailSchedulerOk=$mailHeartbeat && time()-(int)$mailHeartbeat<max(180,(int)cfg('scheduler_interval_min')*120);
[$deliveryFilter,$deliveryParams]=monitorAccessFilter($membership,'monitor_id');
$deliveries=query("SELECT monitor_id,created_at,sent_at,state,channel FROM outbox WHERE organization_id=? AND created_at>=? AND dedupe_key LIKE 'check:%'".$deliveryFilter." ORDER BY id DESC LIMIT 200",[$org,$data['since'],...$deliveryParams])->fetchAll();
$payload=['since'=>$data['since'],'until'=>$data['until'],'period'=>$period,'selectedId'=>(int)($selected['id']??0),
    'bins'=>$summary['bins']??[],'incidents'=>array_slice($incidents,0,200),'deliveries'=>$deliveries];
foreach($data['lanes'] as $lane) $payload['series'][(int)$lane['id']]=['name'=>$lane['name'],'bins'=>$data['summaries'][(int)$lane['id']]['bins'],'p95'=>$data['summaries'][(int)$lane['id']]['p95']];
?>
<div class="dashboard-layout">
<aside class="dashboard-diagnostics" aria-label="<?=ht('Diagnostics')?>">
<details class="dashboard-status" <?=$dashboardLayout==='side'?'open':''?>>
<summary><?=ht(!$schedulerOk?'Configure monitor cron':(!$mailSchedulerOk?'Check notification cron':'Status summary'))?></summary>
<div class="compact-overview"><div class="compact-health"><span class="health-dot <?= $data['down']?'bad':($data['unknown']?'unknown':'good') ?>"></span><strong><?= !$monitors?t('Add your first service'):(!$schedulerOk?t('Check scheduler'):($data['down']?t('Down: ').$data['down']:($data['unknown']?t('No recent data: ').$data['unknown']:t('All services are operational')))) ?></strong><span class="muted"><?=h(tp('monitor_count',count($monitors)))?></span></div><div class="compact-numbers"><span><?= ht('Successful') ?> <strong><?=h(periodUptime($data['stats']))?></strong> · <?=h($data['stats']['total']).' '.ht('Checks')?></span><span class="badge <?=$schedulerOk?'up':'stale'?>"><?=$schedulerOk?t('Scheduler running'):t('Check scheduler')?></span></div></div>
<?php
if (!$schedulerOk || !$mailSchedulerOk): ?>
<div class="notice" role="status">
<?php if (!$schedulerOk): ?><p><?=ht('Automatic monitor updates are unavailable. Configure or check the monitor cron job.')?></p><?php endif;?>
<?php if (!$mailSchedulerOk): ?><p><?=ht('The notification cron job has not run recently. Queued messages may be delayed.')?></p><?php endif;?>
<?php if (allowed($membership['role'],'settings')): ?><a href="index.php?page=settings#cron-setup"><?=ht('Open scheduler settings')?></a><?php endif;?>
</div>
<?php if (allowed($membership['role'],'settings')) require __DIR__.'/CronSetup.php';
endif;
?>
</details>
<?php
$q=isset($_GET['q'])&&is_string($_GET['q'])?mb_substr(trim($_GET['q']),0,120):'';
$filter=isset($_GET['state'])&&is_string($_GET['state'])?$_GET['state']:'all';
if(!in_array($filter,['all','down','attention','up','paused','stale','ssl'],true))$filter='all';
$sslWarningDays = (int)setting($org,'ssl_warning_days','14');
$needsSsl = static fn(array $m): bool => $m['ssl_days_left'] !== null && (int)$m['ssl_days_left'] <= $sslWarningDays;
$staleCount = count(array_filter($monitors,static fn(array $m): bool => monitorState($m)[0] === 'stale'));
$sslCount = count(array_filter($monitors,$needsSsl));
$filtered=array_values(array_filter($monitors,static function($m)use($q,$filter,$needsSsl){
    [$state]=monitorState($m);
    if($q!==''&&!str_contains(mb_strtolower($m['name'].' '.$m['target']),mb_strtolower($q)))return false;
    if ($filter==='ssl') return $needsSsl($m);
    return $filter==='all'||($filter==='attention'?in_array($state,['down','stale','pending'],true):$state===$filter);
}));
$pages=max(1,(int)ceil(count($filtered)/25));
$listPage=max(1,min($pages,is_scalar($_GET['list_page']??1)?(int)($_GET['list_page']??1):1));
$visible=array_slice($filtered,($listPage-1)*25,25);
$openWorkbench=$selectedId>0&&$selected&&(int)$selected['id']===$selectedId;
$openWorkbench = $openWorkbench || $dashboardView==='incidents';
?>
<?php if($dashboardLayout!=='minimal' && $dashboardView!=='incidents'): ?>
<nav class="dashboard-shortcuts" aria-label="<?=ht('Needs attention')?>">
<?php foreach (['down'=>['Down',$data['down']],'stale'=>['Overdue checks',$staleCount],'ssl'=>['Expiring SSL',$sslCount]] as $key=>[$label,$count]): ?>
<a class="panel" data-state="<?=h($key)?>" data-count="<?=$count?>" href="index.php?<?=h(http_build_query(['page'=>'dashboard','period'=>$period,'state'=>$key,'view'=>$dashboardView==='incidents'?'auto':$dashboardView]))?>" <?=$filter===$key?'aria-current="true"':''?>><strong><?=$count?></strong> <?=ht($label)?></a>
<?php endforeach; ?>
</nav>
<?php endif;?>
</aside>
<div class="dashboard-primary">
<section class="panel table-panel monitor-directory"><div class="directory-toolbar"><h2><?= ht('Monitors') ?> <span class="count"><?=count($monitors)?></span></h2><nav class="period-switch" aria-label="<?= ht('History period') ?>"><?php foreach(['24h'=>t('24 hours'),'7d'=>t('7 days'),'30d'=>t('30 days')] as $key=>$label):?><a href="index.php?<?=h(http_build_query(['page'=>'dashboard','period'=>$key,'q'=>$q,'state'=>$filter]))?>" <?=$key===$period?'aria-current="true"':''?>><?=h($label)?></a><?php endforeach;?></nav></div>
<form method="get" class="directory-filters"><input type="hidden" name="page" value="dashboard"><input type="hidden" name="period" value="<?=h($period)?>"><label class="sr-only" for="monitor-search"><?= ht('Search all monitors') ?></label><input type="search" id="monitor-search" name="q" value="<?=h($q)?>" placeholder="<?= ht('Search by name or URL') ?>"><label class="sr-only" for="monitor-state"><?= ht('Status') ?></label><select id="monitor-state" name="state"><?php foreach(['all'=>t('All statuses'),'attention'=>t('Needs attention'),'down'=>t('Down'),'up'=>t('Up'),'paused'=>t('Paused'),'stale'=>t('Overdue checks'),'ssl'=>t('Expiring SSL')] as $key=>$label):?><option value="<?=$key?>" <?=$filter===$key?'selected':''?>><?=h($label)?></option><?php endforeach;?></select><button class="quiet"><?= ht('Apply') ?></button></form>
<div class="table-scroll"><table class="compact-monitor-table"><thead><tr><th><?= ht('Service') ?></th><th><?= ht('Status') ?></th><th><?= ht('Response') ?></th><th><?= ht('History ·') ?> <?=h(['24h'=>t('24 h'),'7d'=>t('7 days'),'30d'=>t('30 days')][$period])?></th><th>TLS</th><th><?= ht('Last checked, UTC') ?></th><th><span class="sr-only"><?= ht('Actions') ?></span></th></tr></thead><tbody>
<?php foreach($visible as $m):$rowSummary=$data['summaries'][(int)$m['id']]??null;?><tr class="monitor-directory-row" data-row-monitor="<?=$m['id']?>"><td><a class="monitor-name" data-monitor-link data-select-monitor="<?=$m['id']?>" href="index.php?<?=h(http_build_query(['page'=>'dashboard','monitor'=>$m['id'],'period'=>$period,'q'=>$q,'state'=>$filter,'list_page'=>$listPage]))?>#monitor-workbench"><?=h($m['name'])?></a><span class="url"><?=h($m['target'])?></span></td><td><?=badge($m)?><?php if(monitorState($m)[0]==='down' && $m['error']):?><small class="monitor-error"><?=h($m['error'])?></small><?php endif;?></td><td class="number"><?=$m['response_time']!==null?h($m['response_time']).t(' ms'):'—'?></td><td><a class="row-history" data-select-monitor="<?=$m['id']?>" href="index.php?<?=h(http_build_query(['page'=>'dashboard','period'=>$period,'monitor'=>$m['id'],'q'=>$q,'state'=>$filter,'list_page'=>$listPage]))?>#monitor-workbench" aria-label="<?=h(t('Chart: ').$m['name'])?>"><?php if($rowSummary):foreach($rowSummary['bins'] as $bin):?><span class="mini-check <?=$bin['total']===0?'missing':($bin['errors']?'bad':'good')?>"></span><?php endforeach;else:?><span class="history-link"><?= ht('Open chart →') ?></span><?php endif;?></a></td><td><?=$m['ssl_days_left']!==null?h($m['ssl_days_left']).t(' days'):($m['ssl_error']?t('Error'):'—')?></td><td class="time"><?=h($m['last_check']?gmdate('d.m H:i',(int)$m['last_check']):'—')?></td><td><a class="monitor-settings-link" href="index.php?page=monitor&amp;id=<?=$m['id']?>" aria-label="<?=ht('Monitor settings')?>" title="<?=ht('Monitor settings')?>">&#9881;</a></td></tr><?php endforeach;?>
</tbody></table></div>
<div class="dashboard-cards">
<?php foreach($visible as $m): $rowSummary=$data['summaries'][(int)$m['id']]??null; ?>
<article class="panel dashboard-card" data-row-monitor="<?=$m['id']?>">
<div class="dashboard-card-header"><a class="monitor-name dashboard-card-link" data-select-monitor="<?=$m['id']?>" href="index.php?<?=h(http_build_query(['page'=>'dashboard','monitor'=>$m['id'],'period'=>$period,'q'=>$q,'state'=>$filter,'list_page'=>$listPage]))?>#monitor-workbench"><?=h($m['name'])?></a><?=badge($m)?></div>
<div class="url"><?=h($m['target'])?></div>
<dl><div><dt><?=ht('Last checked, UTC')?></dt><dd><?=h(when($m['last_check']))?></dd></div>
<div><dt><?=ht('Response')?></dt><dd><?=$m['response_time']!==null?h($m['response_time']).' '.ht('ms'):'—'?></dd></div>
<div><dt>TLS</dt><dd><?=$m['ssl_days_left']!==null?h($m['ssl_days_left']).ht(' days'):($m['ssl_error']?ht('Error'):'—')?></dd></div></dl>
<?php if(monitorState($m)[0]==='down' && $m['error']):?><small class="monitor-error"><?=h($m['error'])?></small><?php endif;?>
<a class="dashboard-card-chart monitor-settings-link" href="index.php?page=monitor&amp;id=<?=$m['id']?>" aria-label="<?=ht('Monitor settings')?>" title="<?=ht('Monitor settings')?>">&#9881;</a>
</article>
<?php endforeach;?>
</div>
<?php if(!$visible):?><div class="directory-empty"><?=!$monitors?t('Use the button above to add your first monitor.'):t('No monitors match these filters.')?></div><?php endif;?>
<div class="directory-pagination"><span><?=count($filtered)?t('Rows ').(($listPage-1)*25+1).'–'.min(count($filtered),$listPage*25).t(' of ').count($filtered):t('0 monitors')?></span><div><?php if($listPage>1):?><a href="index.php?<?=h(http_build_query(['page'=>'dashboard','period'=>$period,'q'=>$q,'state'=>$filter,'list_page'=>$listPage-1]))?>"><?= ht('← Previous') ?></a><?php endif;?><span><?=$listPage?> / <?=$pages?></span><?php if($listPage<$pages):?><a href="index.php?<?=h(http_build_query(['page'=>'dashboard','period'=>$period,'q'=>$q,'state'=>$filter,'list_page'=>$listPage+1]))?>"><?= ht('Next →') ?></a><?php endif;?></div></div></section>
<?php if ($dashboardView==='incidents'): ?>
<section class="panel dashboard-incident-heading">
<h2><?=ht('Incidents')?></h2>
<p><?=h(['24h'=>t('24 hours'),'7d'=>t('7 days'),'30d'=>t('30 days')][$period])?> · <?=count($incidents)?> · <?=ht('across up to 12 services in the timeline')?></p>
<nav class="period-switch" aria-label="<?=ht('History period')?>">
<?php foreach(['24h'=>t('24 hours'),'7d'=>t('7 days'),'30d'=>t('30 days')] as $key=>$label):?>
<a href="index.php?<?=h(http_build_query(['page'=>'dashboard','view'=>'incidents','period'=>$key,'monitor'=>$selectedId,'q'=>$q,'state'=>$filter]))?>" <?=$key===$period?'aria-current="true"':''?>><?=h($label)?></a>
<?php endforeach;?>
</nav>
<?php if(!$incidents):?><p><?=ht('No failures were observed in this history. Missing checks do not count as success.')?></p><?php endif;?>
</section>
<?php endif; ?>
<details id="monitor-workbench" class="monitor-workbench" <?=$openWorkbench?'open':''?>><summary><span><?= ht('Selected service: charts and history') ?></span><small id="workbench-service"><?=h($selected['name']??t('Select a monitor in the list'))?></small></summary>
<div class="workbench-stats"><span>p95 <strong id="selected-p95"><?=$summary&&$summary['p95']!==null?h($summary['p95']).t(' ms'):t('No data')?></strong></span><span id="selected-p95-name"><?=h($selected['name']??'')?></span><span><?= ht('Incidents:') ?> <?=count($incidents)?> <?= ht('across up to 12 services in the timeline') ?></span></div>
<div id="incident-explorer" data-history="<?=h(json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?>">
<div class="pulse-workspace <?=!$incidents?'without-incidents':''?>">
  <div class="pulse-main">
    <section class="panel pulse-chart-panel">
      <div class="pulse-chart-heading"><div><div class="eyebrow"> <?=ht('Performance and events')?> </div><h2 id="chart-title"><?=h($selected['name']??t('Service performance'))?></h2><p class="muted"><?= ht('Red intervals mark observed failures') ?></p></div>
      <form method="get" class="service-picker"><input type="hidden" name="page" value="dashboard"><input type="hidden" name="period" value="<?=h($period)?>"><label for="chart-service"><?= ht('Service') ?></label><div><select name="monitor" id="chart-service"><?php foreach($monitors as $m):?><option value="<?=$m['id']?>" <?=($selected && $m['id']===$selected['id'])?'selected':''?>><?=h($m['name'])?></option><?php endforeach;?></select><button class="quiet"><?= ht('Open') ?></button></div></form></div>
      <div class="chart-switch" role="group" aria-label="<?= ht('Chart type') ?>"><button type="button" data-chart="latency" aria-pressed="true"><?= ht('Response time') ?></button><button type="button" data-chart="errors" aria-pressed="false"><?= ht('Errors') ?></button><button type="button" data-chart="codes" aria-pressed="false"><?= ht('HTTP status codes') ?></button></div>
      <div id="pulse-chart" role="img" aria-labelledby="chart-title"></div><div id="pulse-chart-legend" class="pulse-legend"></div>
      <?php if($summary): ?>
      <details><summary><?=ht('Interval data')?></summary><div class="table-scroll"><table>
      <thead><tr><th>UTC</th><th><?=ht('Checks')?></th><th><?=ht('Errors')?></th><th>p95</th></tr></thead>
      <tbody><?php foreach($summary['bins'] as $bin):?><tr><td><?=h(when($bin['time']))?></td><td><?=$bin['total']?></td><td><?=$bin['errors']?></td><td><?=h($bin['p95']??'—')?></td></tr><?php endforeach;?></tbody>
      </table></div></details>
      <?php endif;?>
      <div id="chart-observation" class="chart-observation" aria-live="polite"><?= ht('Hover over the chart or select an interval to inspect values. All times are UTC.') ?></div>
    </section>
    <section class="panel pulse-timeline"><div class="section-heading"><div><div class="eyebrow"> <?=ht('Service timeline')?> </div><h2><?= ht('Failures across services') ?></h2></div><span class="muted"><?= ht('One shared timeline') ?></span></div>
      <div class="pulse-legend"><span><i class="legend-mark good"></i><?= ht('Successful') ?></span><span><i class="legend-mark bad"></i><?= ht('Errors observed') ?></span><span><i class="legend-mark missing"></i><?= ht('No checks') ?></span></div>
      <?php foreach($data['lanes'] as $m):$bins=$data['summaries'][(int)$m['id']]['bins'];?><div class="service-lane"><a href="index.php?page=dashboard&amp;period=<?=h($period)?>&amp;monitor=<?=$m['id']?>"><?=h($m['name'])?></a><div class="lane-bins" data-monitor="<?=$m['id']?>"><?php foreach($bins as $i=>$bin):$state=$bin['total']===0?'missing':($bin['errors']?'bad':'good');?><button type="button" class="lane-bin <?=$state?>" data-bin="<?=$i?>" data-monitor="<?=$m['id']?>" aria-label="<?=h($m['name'].' · '.when($bin['time']).' · '.$bin['errors'].t(' errors / ').$bin['total'].t(' checks'))?>" aria-pressed="false"></button><?php endforeach;?></div></div><?php endforeach;?>
      <?php if(!$monitors):?><p class="muted"><?= ht('The timeline will appear after you add a monitor and run scheduled checks.') ?></p><?php endif;?>
      <div class="lane-axis"><span><?=h(gmdate('d.m H:i',$data['since']))?></span><span><?=h(gmdate('d.m H:i',(int)(($data['since']+$data['until'])/2)))?></span><span><?=h(gmdate('d.m H:i',$data['until']))?> UTC</span></div>
      <p class="footnote"><?= ht('Showing') ?> <?=count($data['lanes'])?> <?= ht('of') ?> <?=count($monitors)?> <?= ht('services. Each segment summarizes observed checks; an empty segment does not mean the service was up.') ?></p>
    </section>
  </div>
  <aside class="pulse-inspector panel" aria-label="<?= ht('Incident details') ?>" <?=!$incidents?'hidden':''?>><div class="eyebrow"> <?=ht('Incident inspector')?> </div><h2><?= ht('Incident timeline') ?></h2><div id="incident-detail" aria-live="polite"><p class="muted"><?= $incidents?t('Select an incident below or a red interval.'):t('No failures were observed in this history. Missing checks do not count as success.') ?></p></div><div class="incident-list" aria-label="<?= ht('Incidents in this period') ?>"><?php foreach(array_slice($incidents,0,200) as $index=>$incident):?><button type="button" data-incident="<?=$index?>" aria-pressed="false"><span class="incident-kind"><?=h($incident['kind'])?></span><strong><?=h($incident['name'])?></strong><small><?=h(when($incident['start']))?> · <?=h(['resolved'=>t('Resolved'),'active'=>t('Ongoing'),'unknown'=>t('No recent data')][$incident['state']])?></small></button><?php endforeach;?></div><?php if(count($incidents)>200):?><p class="footnote"><?= ht('Showing the latest 200 incidents. Select a shorter period for more detail.') ?></p><?php endif;?></aside>
</div>
</div>
</details>
<?php if(canManageMonitor($membership))renderMonitorDialog(null);?>
<p class="footnote"><?= ht('Charts and history use scheduled checks only. Incident boundaries reflect detection and recovery checks, not exact server state changes. Redirects are not followed.') ?></p>

</div></div>
