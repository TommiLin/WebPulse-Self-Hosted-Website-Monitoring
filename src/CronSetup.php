<?php
declare(strict_types=1);

$cronMinutes=max(1,(int)cfg('scheduler_interval_min'));
$minuteField=$cronMinutes===1?'*':($cronMinutes<60?'*/'.$cronMinutes:null);
$appDirectory=dirname(__DIR__);
?>
<details id="cron-setup" class="panel cron-setup" <?= $page!=='dashboard'?'open':'' ?>>
    <summary><?=ht('Set up scheduled checks and notifications')?></summary>
    <?php if ($page==='settings'): ?>
        <?php if ((int)cfg('cron_manager_user_id') === (int)$user['id']): ?>
            <?php formStart('install_cron'); ?><button><?=ht('Create missing cron jobs automatically')?></button></form>
        <?php else: ?>
            <p><?=ht('Automatic setup is available when the hosting account enables local cron management. You can use the commands below now.')?></p>
        <?php endif; ?>
    <?php endif; ?>
    <ol>
        <li><?=ht('Open Cron Jobs or Scheduled Tasks in your hosting control panel. Create two jobs.')?></li>
        <li><?php if ($minuteField!==null): ?>
            <?=h(t('Enter {minute} in Minute and * in Hour, Day, Month and Weekday.',['minute'=>$minuteField]))?>
        <?php else: ?>
            <?=h(t('Set each task to run every {minutes} minutes using the scheduling options offered by your host.',['minutes'=>$cronMinutes]))?>
        <?php endif; ?></li>
        <li><?=ht('Paste one command per job. Replace /usr/bin/php with the PHP CLI path provided by your host if it differs.')?></li>
    </ol>
    <?php foreach (['worker.php'=>'Check monitors','mail-worker.php'=>'Send queued email and Telegram notifications'] as $script=>$label): ?>
        <p><strong><?=ht($label)?></strong></p>
        <pre tabindex="0"><code><?=h('/usr/bin/php '.escapeshellarg($appDirectory.'/bin/'.$script))?></code></pre>
    <?php endforeach; ?>
    <p><?=ht('After the first scheduled run, refresh the dashboard to check the status of both jobs.')?></p>
    <?php if ($page==='dashboard'): ?>
        <p><?=ht('Monitor job last seen')?> · <?=h(when($heartbeat))?><br>
           <?=ht('Notification job last completed')?> · <?=h(when($mailHeartbeat))?></p>
    <?php endif; ?>
</details>
