<?php
/** @var array<string,mixed> $rel @var array<string,mixed> $ctx */

use App\Core\Ui;

?>
<?= Ui::picker('map_service', t('asset.f.services'), $rel['svcOptions'], $rel['services']) ?>
<?= Ui::rows('rows_ip', t('asset.f.ips'), $rel['ips'], [
    ['k' => 'ip_addr', 't' => 's', 'l' => 'asset.f.ip_addr', 'w' => '11rem'],
    ['k' => 'use_cd', 't' => 'c', 'l' => 'asset.f.ip_use', 'g' => 'ASSET_IP_USE', 'w' => '8rem'],
    ['k' => 'note', 't' => 's', 'l' => 'asset.f.note', 'w' => '14rem'],
]) ?>
<?= Ui::rows('rows_attr', t('asset.f.attrs'), $rel['attrs'], [
    ['k' => 'attr_nm', 't' => 's', 'l' => 'asset.f.attr_nm', 'w' => '12rem'],
    ['k' => 'attr_val', 't' => 's', 'l' => 'asset.f.attr_val', 'w' => '18rem'],
]) ?>
<?= Ui::rows('rows_acct', t('asset.f.accounts'), $rel['accounts'], [
    ['k' => 'login_id', 't' => 's', 'l' => 'asset.f.acct_login', 'w' => '10rem'],
    ['k' => 'purpose', 't' => 's', 'l' => 'asset.f.acct_purpose', 'w' => '8rem'],
    ['k' => 'access_note', 't' => 's', 'l' => 'asset.f.acct_access', 'w' => '10rem'],
    ['k' => 'secret_loc', 't' => 's', 'l' => 'asset.f.acct_secret_loc', 'w' => '12rem'],
    ['k' => 'pw_changed_on', 't' => 'dt', 'l' => 'asset.f.acct_changed', 'w' => '9rem'],
    ['k' => 'owner_id', 't' => 'u', 'l' => 'asset.f.owner_id', 'w' => '9rem'],
    ['k' => 'note', 't' => 's', 'l' => 'asset.f.note', 'w' => '10rem'],
], $ctx) ?>
<div class="col-12"><div class="form-text"><i class="bi bi-shield-exclamation"></i> <?= e(t('asset.acct_notice')) ?></div></div>
