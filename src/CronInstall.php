<?php
declare(strict_types=1);

function installLocalCron(): void {
    if (PHP_OS_FAMILY !== 'Linux' || !function_exists('proc_open')) {
        throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
    }
    $crontab = '/usr/bin/crontab';
    $php = (string)cfg('cron_php_binary');
    if (!is_executable($crontab) || !str_starts_with($php,'/') || !is_executable($php)) {
        throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
    }
    $run = static function (array $args, string $input='') use ($crontab): array {
        $process=@proc_open([$crontab,...$args],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,['LC_ALL'=>'C','PATH'=>'/usr/bin:/bin']);
        if (!is_resource($process)) return [1,'',''];
        fwrite($pipes[0],$input);
        fclose($pipes[0]);
        $output=stream_get_contents($pipes[1]);
        $error=stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process),$output,$error];
    };
    $lock=fopen(dirname(__DIR__).'/var/cron-setup.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new DomainException(t('Cron setup is busy. Try again shortly.'));
    try {
        [$code,$existing,$error]=$run(['-l']);
        if ($code!==0 && !preg_match('/^no crontab for [^\r\n]+\s*$/D',$error)) {
            throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
        }
        $minutes=max(1,(int)cfg('scheduler_interval_min'));
        if ($minutes>=60 || 60%$minutes!==0) throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
        $minute=$minutes===1?'*':'*/'.$minutes;
        $updated=rtrim($existing,"\r\n");
        foreach (['worker.php','mail-worker.php'] as $script) {
            $path=dirname(__DIR__).'/bin/'.$script;
            if (str_contains($path,'%') || str_contains($php,'%') || strpbrk($path.$php,"\r\n")!==false) {
                throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
            }
            if (str_contains($existing,$path)) continue;
            $updated.=($updated===''?'':"\n").$minute.' * * * * '.escapeshellarg($php).' '.escapeshellarg($path);
        }
        if ($updated!==rtrim($existing,"\r\n") && $run(['-'],$updated."\n")[0]!==0) {
            throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
        }
    } finally {
        fclose($lock);
    }
}
