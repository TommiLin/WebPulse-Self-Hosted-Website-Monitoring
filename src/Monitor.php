<?php
declare(strict_types=1);
function checkMonitor(int $id,int $org,string $source='scheduled'): bool {
    $mon=transaction(function()use($id,$org,$source) {
        $mon=query('SELECT * FROM monitors WHERE id=? AND organization_id=?',[$id,$org])->fetch();
        if(!$mon || (int)$mon['paused']===1 || (int)($mon['lease_until']??0)>time() || ($source==='scheduled' && (int)$mon['next_check']>time())) return null;
        $mon['lease_token']=bin2hex(random_bytes(16));
        query('UPDATE monitors SET lease_token=?,lease_until=? WHERE id=?',[$mon['lease_token'],time()+60,$id]);
        return $mon;
    });
    if(!$mon) return false;
    try {
        try { $r=probe($mon['target']); }
        catch(DomainException $e) { $r=['success'=>0,'code'=>0,'duration'=>0,'error'=>$e->getMessage(),'ssl_days'=>null,'ssl_error'=>t('Check unavailable.')]; }
        transaction(function()use($mon,$r,$id,$source){
            $current=query('SELECT * FROM monitors WHERE id=? AND lease_token=?',[$id,$mon['lease_token']])->fetch();
            if(!$current) return;
            $now=time();
            query('INSERT INTO checks(monitor_id,status_code,response_time,is_success,error,source,created_at) VALUES(?,?,?,?,?,?,?)',[$id,$r['code'],$r['duration'],$r['success'],$r['error'],$source,$now]);
            $checkId=(int)db()->lastInsertId();
            query('UPDATE monitors SET status=?,status_code=?,response_time=?,error=?,last_check=?,next_check=?,ssl_days_left=?,ssl_checked_at=?,ssl_error=?,lease_token=NULL,lease_until=NULL WHERE id=?',[$r['success'],$r['code'],$r['duration'],$r['error'],$now,$source==='scheduled'?$now+max((int)cfg('scheduler_interval_min'),(int)$current['interval_min'])*60:(int)$current['next_check'],$r['ssl_days'],$now,$r['ssl_error'],$id]);
            if(($current['status']!==null && (int)$current['status']!==$r['success']) || ($current['status']===null && $r['success']===0)) {
                $text=alertTemplate($current,$r['success']?'up':'down',['error'=>$r['error']?:'HTTP '.$r['code'],'code'=>$r['code']]);
                queueMonitorAlert($current,$text,'check:'.$checkId);
            }
            $today=gmdate('Y-m-d'); $warn=(int)setting((int)$current['organization_id'],'ssl_warning_days','14');
            if($r['ssl_days']!==null && $r['ssl_days']<=$warn && $current['ssl_last_notified_at']!==$today) {
                queueMonitorAlert($current,alertTemplate($current,'ssl',['days'=>$r['ssl_days']]),'ssl:'.$id.':'.$today);
                query('UPDATE monitors SET ssl_last_notified_at=? WHERE id=?',[$today,$id]);
            }
        });
        return true;
    } finally { query('UPDATE monitors SET lease_token=NULL,lease_until=NULL WHERE id=? AND lease_token=?',[$id,$mon['lease_token']]); }
}
function monitorState(array $m): array {
    if((int)$m['paused']===1) return ['paused',t('Paused')];
    if($m['last_check']===null || $m['status']===null) return ['pending',t('Pending first check')];
    if(time()-(int)$m['last_check']>max(180,max((int)$m['interval_min'],(int)cfg('scheduler_interval_min'))*120)) return ['stale',t('No recent data')];
    return (int)$m['status']===1?['up',t('Up')]:['down',t('Down')];
}
