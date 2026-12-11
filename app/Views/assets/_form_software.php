<?php
/** @var array<string,mixed> $rel @var array<string,mixed> $ctx */

use App\Core\Ui;

?>
<?= Ui::picker('map_server', t('asset.f.install_servers'), $rel['srvOptions'], $rel['servers'], [
    ['k' => 'install_path', 'l' => 'asset.f.install_path', 'w' => '14rem'],
    ['k' => 'install_version', 'l' => 'asset.f.install_version', 'w' => '8rem'],
]) ?>
<?= Ui::picker('map_service', t('asset.f.services'), $rel['svcOptions'], $rel['services']) ?>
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
