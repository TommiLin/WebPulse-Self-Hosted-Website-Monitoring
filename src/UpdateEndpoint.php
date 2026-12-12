<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
try {
    $user=currentUser();
    if (!$user || !$user['email_verified_at']) {
        http_response_code(403);
        throw new DomainException(t('Sign in to your account.'));
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST') {
        http_response_code(405);
        header('Allow: POST');
        throw new DomainException(t('Unknown action.'));
    }
    verifyCsrf();
    $action=input('action',24);
    if ($action==='check') {
        session_write_close();
        try {
            $release=latestRelease();
            echo json_encode([
                'state'=>version_compare($release['version'],appVersion(),'>')?'available':'current',
                'version'=>appVersion(),'latest'=>$release['version'],'canUpdate'=>canUpdateApplication($user),
                'checkedAt'=>$release['checked_at']
            ],JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            error_log('Release check failed: '.$e->getMessage());
            echo json_encode(['state'=>'error','message'=>t('Version check failed.')],JSON_THROW_ON_ERROR);
        }
    } elseif ($action==='install') {
        if (!canUpdateApplication($user)) {
            http_response_code(403);
            throw new DomainException(t('You do not have permission to perform this action.'));
        }
        rateLimit('updates:'.$user['id'],10,3600);
        session_write_close();
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) @set_time_limit(180);
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('X-Accel-Buffering: no');
        ini_set('zlib.output_compression','0');
        while (ob_get_level()>0) {
            if (!@ob_end_flush()) break;
        }
        $emit=static function(array $event): void {
            echo json_encode($event,JSON_THROW_ON_ERROR)."
";
            flush();
        };
        try {
            applyApplicationUpdate(static function(int $percent,string $stage) use ($emit): void {
                $emit(['type'=>'progress','percent'=>$percent,'stage'=>t($stage)]);
            });
            $emit(['type'=>'done','version'=>appVersion(),'message'=>t('Update installed. Reload the page.')]);
        } catch (Throwable $e) {
            error_log('Update installation failed: '.$e->getMessage());
            $emit(['type'=>'error','message'=>$e instanceof DomainException?$e->getMessage():t('Update failed. Check the server log and retry.')]);
        }
    } else {
        http_response_code(400);
        throw new DomainException(t('Unknown action.'));
    }
} catch (Throwable $e) {
    if (http_response_code()<400) http_response_code(400);
    echo json_encode(['state'=>'error','message'=>$e instanceof DomainException?$e->getMessage():t('Could not complete the action. Check the server configuration and error log.')],JSON_THROW_ON_ERROR);
}
