<?php
declare(strict_types=1);

function failureKind(int $code, string $error): string {
    if ($code >= 500) return 'HTTP 5xx';
    if ($code >= 400) return 'HTTP 4xx';
    $error = strtolower($error);
    if (preg_match('/ssl|tls|certificate/', $error)) return 'TLS';
    if (preg_match('/timed out|timeout/', $error)) return t('Timeout');
    if (preg_match('/resolve|dns/', $error)) return 'DNS';
    return t('Connection');
}

function percentile(array $values, float $percentile): ?int {
    if (!$values) return null;
    sort($values, SORT_NUMERIC);
    return (int)$values[max(0, (int)ceil(count($values) * $percentile) - 1)];
}

/** Summarize observations without interpolating a healthy state across missing data. */
function summarizeChecks(iterable $rows, array $monitor, int $since, int $until, int $count): array {
    $bins = array_fill(0, $count, null);
    for ($i = 0; $i < $count; $i++) {
        $bins[$i] = ['time'=>(int)($since+($until-$since)*$i/$count), 'total'=>0, 'errors'=>0,
            'http5'=>0, 'http4'=>0, 'network'=>0, 'durations'=>[]];
    }
    $incidents = []; $open = null; $previous = null; $durations = [];
    $gap = max(180, max((int)$monitor['interval_min'], (int)cfg('scheduler_interval_min')) * 120);
    foreach ($rows as $row) {
        $time = (int)$row['created_at'];
        if ($time < $since || $time > $until) continue;
        if ($open !== null && $previous !== null && $time-$previous > $gap) {
            $open['state']='unknown'; $incidents[]=$open; $open=null;
        }
        $index = min($count-1, (int)floor(($time-$since)/max(1,$until-$since)*$count));
        $bin = &$bins[$index]; $bin['total']++;
        if ((int)$row['is_success'] === 1) {
            $value=(int)$row['response_time']; $bin['durations'][]=$value; $durations[]=$value;
            if ($open !== null) { $open['end']=$time; $open['state']='resolved'; $incidents[]=$open; $open=null; }
        } else {
            $bin['errors']++;
            $code=(int)$row['status_code']; $bin[$code>=500?'http5':($code>=400?'http4':'network')]++;
            if ($open === null) {
                $open=['monitor_id'=>(int)$monitor['id'], 'name'=>$monitor['name'], 'start'=>$time, 'last'=>$time,
                    'end'=>null, 'state'=>'active', 'fresh_until'=>$time+$gap, 'kind'=>failureKind($code,(string)$row['error']),
                    'code'=>$code, 'error'=>(string)$row['error'], 'failures'=>0];
            }
            $open['failures']++; $open['last']=$time; $open['fresh_until']=$time+$gap;
        }
        unset($bin); $previous=$time;
    }
    if ($open !== null) {
        if ($until-$open['last']>$gap || (int)$monitor['paused']===1) $open['state']='unknown';
        $incidents[]=$open;
    }
    foreach ($bins as &$bin) {
        $bin['p50']=percentile($bin['durations'],.5); $bin['p95']=percentile($bin['durations'],.95);
        unset($bin['durations']);
    }
    unset($bin);
    return ['bins'=>$bins, 'incidents'=>$incidents, 'p95'=>percentile($durations,.95)];
}

function dashboardData(int $org, string $period, int $selectedId,array $member): array {
    $days=['24h'=>1,'7d'=>7,'30d'=>30][$period]??1;
    $until=time(); $since=$until-$days*86400; $binCount=$days===1?48:($days===7?56:60);
    [$filter,$params]=monitorAccessFilter($member,'id');
    $monitors=query('SELECT * FROM monitors WHERE organization_id=?'.$filter.' ORDER BY CASE WHEN status=0 AND paused=0 THEN 0 ELSE 1 END,id DESC',[$org,...$params])->fetchAll();
    $selected=null;
    foreach ($monitors as $monitor) if ((int)$monitor['id']===$selectedId) $selected=$monitor;
    if ($selected===null && $monitors) $selected=$monitors[0];
    $selectedId=(int)($selected['id']??0);
    $lanes=array_slice($monitors,0,12);
    if ($selected && !in_array($selectedId,array_map('intval',array_column($lanes,'id')),true)) $lanes[11]=$selected;
    $summaries=[]; $incidents=[];
    foreach ($lanes as $monitor) {
        $rows=query("SELECT created_at,is_success,response_time,status_code,error FROM checks WHERE monitor_id=? AND source='scheduled' AND created_at>=? AND created_at<=? ORDER BY created_at,id",[$monitor['id'],$since,$until]);
        $summary=summarizeChecks($rows,$monitor,$since,$until,$binCount);
        $summaries[(int)$monitor['id']]=$summary;
        foreach ($summary['incidents'] as $incident) $incidents[]=$incident;
    }
    usort($incidents,static fn($a,$b)=>$b['start']<=>$a['start']);
    [$filter,$params]=monitorAccessFilter($member,'m.id');
    $stats=query("SELECT COUNT(*) total,COALESCE(SUM(c.is_success),0) success FROM checks c JOIN monitors m ON m.id=c.monitor_id WHERE m.organization_id=? AND c.source='scheduled' AND c.created_at>=? AND c.created_at<=?".$filter,[$org,$since,$until,...$params])->fetch();
    $down=0; $unknown=0;
    foreach ($monitors as $monitor) { [$state]=monitorState($monitor); $down+=(int)($state==='down'); $unknown+=(int)in_array($state,['stale','pending'],true); }
    return ['period'=>$period,'since'=>$since,'until'=>$until,'monitors'=>$monitors,'selected'=>$selected,
        'lanes'=>$lanes,'summaries'=>$summaries,'incidents'=>$incidents,'stats'=>$stats,'down'=>$down,'unknown'=>$unknown];
}
