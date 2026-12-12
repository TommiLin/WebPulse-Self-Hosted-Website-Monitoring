<?php
declare(strict_types=1);
?>
<section class="version-panel version-checking" data-version-panel
    data-csrf="<?=h(csrf())?>" data-checking="<?=ht('Checking version')?>"
    data-current="<?=ht('Version is current')?>" data-available="<?=ht('Update available')?>"
    data-error="<?=ht('Version check failed.')?>" data-working="<?=ht('Installing update')?>"
    data-failed="<?=ht('Update failed. Check the server log and retry.')?>">
    <div><strong>WebPulse <span data-version-number><?=h(appVersion())?></span></strong></div>
    <p data-version-status role="status"><?=ht('Checking version')?></p>
    <a data-release-link hidden href="https://github.com/TommiLin/WebPulse-Self-Hosted-Website-Monitoring/releases" target="_blank" rel="noopener noreferrer"><?=ht('Check releases on GitHub')?></a>
    <?php if(canUpdateApplication($user)): ?>
    <button class="quiet" type="button" data-install-update hidden><?=ht('Install update')?></button>
    <?php endif; ?>
    <button class="quiet" type="button" data-version-retry hidden><?=ht('Check for updates')?></button>
    <div class="update-progress" data-update-progress hidden>
        <div class="update-orbit" role="progressbar" aria-label="<?=ht('Installing update')?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
            <svg viewBox="0 0 100 100" aria-hidden="true"><circle class="update-track" cx="50" cy="50" r="42"/><circle class="update-arc" cx="50" cy="50" r="42" pathLength="100" data-update-arc/></svg>
            <strong data-update-percent>0%</strong>
        </div>
        <p data-update-stage role="status"></p>
    </div>
    <button class="quiet" type="button" data-update-reload hidden><?=ht('Reload page')?></button>
    <noscript><a href="https://github.com/TommiLin/WebPulse-Self-Hosted-Website-Monitoring/releases"><?=ht('Check releases on GitHub')?></a></noscript>
</section>
