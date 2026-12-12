<?php
declare(strict_types=1);
?>
<details class="version-panel">
<summary>WebPulse <?=h(appVersion())?><?php
$releaseFile=dirname(__DIR__).'/var/release-cache.json';
$cached=is_file($releaseFile)?json_decode((string)file_get_contents($releaseFile),true):null;
if (is_array($cached) && version_compare((string)($cached['version']??'0.0.0'),appVersion(),'>')) echo ' · '.ht('Update available');
?></summary>
<?php if(canUpdateApplication($user)): ?>
<?php formStart('check_updates'); ?><button class="quiet"><?=ht('Check for updates')?></button></form>
<?php if (is_array($cached) && version_compare((string)($cached['version']??'0.0.0'),appVersion(),'>')): ?>
<p><?=h($cached['version'])?></p>
<?php formStart('apply_update'); ?><button data-confirm="<?=ht('Install the update? A backup will be created.')?>"><?=ht('Install update')?></button></form>
<?php endif; ?>
<?php endif; ?>
</details>
