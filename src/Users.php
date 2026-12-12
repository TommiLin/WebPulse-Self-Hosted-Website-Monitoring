<?php
declare(strict_types=1);

$members=query('SELECT u.id,u.username,u.email,m.user_id,m.organization_id,m.role FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.organization_id=? ORDER BY u.username',[$org])->fetchAll();
$organizations=query('SELECT o.id,o.name FROM organizations o JOIN memberships m ON m.organization_id=o.id WHERE m.user_id=? ORDER BY o.name',[$user['id']])->fetchAll();
$canAssign=allowed($membership['role'],'members');
$sites=$canAssign?query('SELECT id,name,target FROM monitors WHERE organization_id=? ORDER BY name,id',[$org])->fetchAll():[];
?>
<section class="panel user-management">
    <h2><?=ht('Organization members')?></h2>
    <?php formStart('switch_org','inline'); ?>
    <input type="hidden" name="return_to" value="team">
    <label for="users-org"><?=ht('Organization')?></label>
    <select name="organization_id" id="users-org">
        <?php foreach ($organizations as $organization): ?>
        <option value="<?=$organization['id']?>" <?=(int)$organization['id']===$org?'selected':''?>><?=h($organization['name'])?></option>
        <?php endforeach; ?>
    </select>
    <button class="quiet"><?=ht('Open')?></button></form>
    <?php foreach ($members as $member): $id=(int)$member['id']; ?>
    <details class="user-access">
        <summary><strong><?=h($member['email']??$member['username'])?></strong> · <?=h(roleName($member['role']))?></summary>
        <?php if ($canAssign):
            $grants=query('SELECT monitor_id,permission FROM monitor_access_grants WHERE organization_id=? AND user_id=?',[$org,$id])->fetchAll(PDO::FETCH_KEY_PAIR);
            formStart('member_access');
        ?>
        <input type="hidden" name="access_org" value="<?=$org?>">
        <input type="hidden" name="id" value="<?=$id?>">
        <label for="role-<?=$id?>"><?=ht('Role')?></label>
        <select name="role" id="role-<?=$id?>">
            <?php foreach (['owner','admin','operator','viewer'] as $role): ?>
            <option value="<?=$role?>" <?=$member['role']===$role?'selected':''?>><?=h(roleName($role))?></option>
            <?php endforeach; ?>
        </select>
        <label for="site-mode-<?=$id?>"><?=ht('Site access')?></label>
        <select name="access_mode" id="site-mode-<?=$id?>">
            <option value="all"><?=ht('All sites in this organization')?></option>
            <option value="selected" <?=restrictedMember($member)?'selected':''?>><?=ht('Only selected sites')?></option>
        </select>
        <p class="muted"><?=ht('Owners can access all sites. A Viewer can only view assigned sites. Choose Administrator or Operator to allow site management.')?></p>
        <?php foreach ($sites as $site): $siteId=(int)$site['id']; ?>
        <div class="user-site">
            <label for="site-<?=$id?>-<?=$siteId?>"><?=h($site['name'])?> <small><?=h($site['target'])?></small></label>
            <select id="site-<?=$id?>-<?=$siteId?>" name="sites[<?=$siteId?>]">
                <?php foreach (['none'=>'No access','view'=>'View site','manage'=>'Manage site'] as $value=>$label): ?>
                <option value="<?=$value?>" <?=($grants[$siteId]??'none')===$value?'selected':''?>><?=ht($label)?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endforeach; ?>
        <button><?=ht('Save access')?></button></form>
        <?php formStart('member_remove'); ?>
        <input type="hidden" name="id" value="<?=$id?>">
        <button class="danger-button" data-confirm="<?=ht('Remove this member from the organization?')?>"><?=ht('Remove')?></button></form>
        <?php endif; ?>
    </details>
    <?php endforeach; ?>
</section>
