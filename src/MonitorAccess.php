<?php
declare(strict_types=1);

function restrictedMember(array $member): bool {
    return $member['role']!=='owner' && (bool)query(
        'SELECT 1 FROM monitor_access_scopes WHERE user_id=? AND organization_id=?',
        [$member['user_id'],$member['organization_id']]
    )->fetchColumn();
}

function monitorAccessFilter(array $member, string $column): array {
    if (!restrictedMember($member)) return ['',[]];
    return [" AND $column IN (SELECT monitor_id FROM monitor_access_grants WHERE user_id=? AND organization_id=?)",
        [$member['user_id'],$member['organization_id']]];
}

function canManageMonitor(array $member, int $id=0): bool {
    if (!allowed($member['role'],'monitor')) return false;
    if (!restrictedMember($member)) return true;
    return $id>0 && (bool)query(
        "SELECT 1 FROM monitor_access_grants WHERE organization_id=? AND user_id=? AND monitor_id=? AND permission='manage'",
        [$member['organization_id'],$member['user_id'],$id]
    )->fetchColumn();
}
