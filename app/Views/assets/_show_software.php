<?php
/**
 * @var array<string,mixed> $software
 * @var list<array<string,mixed>> $servers
 * @var list<array<string,mixed>> $services
 * @var list<array<string,mixed>> $licenses
 * @var list<array<string,mixed>> $certs
 * @var list<array<string,mixed>> $accounts
 * @var array<string,mixed> $maps
 */

use App\Core\Ui;
use App\Services\AssetService;

?>
<?php if ($servers !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.install_servers')) ?></div><div class="card-body p-0">
  <table class="table table-sm mb-0"><thead><tr>
    <th><?= e(t('asset.f.asset_no')) ?></th><th><?= e(t('asset.f.server_nm')) ?></th><th><?= e(t('asset.f.form_cd')) ?></th><th><?= e(t('asset.f.install_path')) ?></th><th><?= e(t('asset.f.install_version')) ?></th></tr></thead><tbody>
  <?php foreach ($servers as $s): ?>
    <tr<?= $s['status_cd'] === 'RETIRED' ? ' class="row-inactive"' : '' ?>><td><a href="<?= e(url('/resources/servers/' . (int)$s['server_id'])) ?>"><?= e($s['asset_no']) ?></a></td><td><?= e($s['server_nm']) ?></td>
      <td><?= e(AssetService::codeName('ASSET_FORM', (string)$s['form_cd'])) ?></td><td><?= e((string)$s['install_path']) ?></td><td><?= e((string)$s['install_version']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div></div>
<?php endif; ?>

<?php if ($services !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.services')) ?></div><div class="card-body">
  <?php foreach ($services as $s): ?><?= Ui::badge(master_name('SERVICE', (string)$s['service_cd'], (string)$s['service_nm']), 'primary') ?> <?php endforeach; ?>
</div></div>
<?php endif; ?>

<div class="card mb-3"><div class="card-header d-flex justify-content-between"><span><?= e(t('nav.asset_licenses')) ?></span>
  <?php if ($canEdit): ?><a class="btn btn-sm btn-outline-primary py-0" href="<?= e(url('/resources/licenses/new?software=' . (int)$software['software_id'])) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.new_license')) ?></a><?php endif; ?></div>
  <div class="card-body p-0">
  <?php if ($licenses === []): ?><div class="p-3 text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
  <table class="table table-sm mb-0"><thead><tr>
    <th><?= e(t('asset.f.lic_nm')) ?></th><th><?= e(t('asset.f.contract_no')) ?></th><th><?= e(t('asset.col_qty')) ?></th><th><?= e(t('asset.f.valid_to')) ?></th></tr></thead><tbody>
  <?php foreach ($licenses as $l): ?>
    <tr<?= (int)$l['use_yn'] === 0 ? ' class="row-inactive"' : '' ?>><td><a href="<?= e(url('/resources/licenses/' . (int)$l['license_id'])) ?>"><?= e($l['lic_nm']) ?></a></td><td><?= e((string)$l['contract_no']) ?></td>
      <td><?= (int)$l['used_qty'] ?><?= $l['qty_total'] === null ? '' : ' / ' . (int)$l['qty_total'] ?></td>
      <td class="text-nowrap"><?= Ui::due($l['valid_to'] === null ? null : (string)$l['valid_to'], (int)$l['perpetual'] === 1) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div></div>

<?php if ($certs !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('nav.asset_certs')) ?></div><div class="card-body p-0">
  <table class="table table-sm mb-0"><tbody>
  <?php foreach ($certs as $c): ?>
    <tr><td><a href="<?= e(url('/resources/certs/' . (int)$c['cert_id'])) ?>"><?= e($c['cert_nm']) ?></a></td><td class="text-nowrap"><?= Ui::due((string)$c['expires_on']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div></div>
<?php endif; ?>

<?php if ($accounts !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.accounts')) ?></div><div class="card-body p-0"><?php include __DIR__ . '/_accounts.php'; ?></div></div>
<?php endif; ?>
