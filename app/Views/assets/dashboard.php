<?php
/**
 * @var array<string,mixed> $d
 * @var bool $canEdit
 */

use App\Core\Ui;

$stat = static function (string $label, int|string $n, string $href = '', string $tone = '', string $band = '', string $sub = ''): string {
    $inner = '<div class="card-body py-2"><div class="text-muted small">' . e($label) . '</div><div class="fs-3 lh-sm' . ($tone !== '' && (int)$n > 0 ? ' text-' . $tone : '') . '">' . e((string)$n) . '</div>'
        . ($sub === '' ? '' : '<div class="text-muted small">' . e($sub) . '</div>') . '</div>';
    $card = '<div class="card h-100 stat-card' . ($band !== '' ? ' stat-' . $band : '') . ($tone !== '' && (int)$n > 0 ? ' border-' . $tone : '') . '">' . $inner . '</div>';
    return '<div class="col-6 col-md-3 col-xl">' . ($href === '' ? $card : '<a class="text-decoration-none" href="' . e($href) . '">' . $card . '</a>') . '</div>';
};
$s = $d['servers'];
$b = $d['bucket'];
$pct = static fn(array $c): string => $c['total'] === null || (float)$c['total'] <= 0 ? '-' : (int)round($c['used'] / $c['total'] * 100) . '%';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h2 class="h4 mb-0"><?= e(t('nav.asset_dashboard')) ?></h2>
  <?php if ($canEdit): ?>
    <div class="d-flex gap-2 flex-wrap">
      <a class="btn btn-primary" href="<?= e(url('/resources/servers/new')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.new_server')) ?></a>
      <a class="btn btn-primary" href="<?= e(url('/resources/software/new')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.new_software')) ?></a>
      <a class="btn btn-primary" href="<?= e(url('/resources/licenses/new')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.new_license')) ?></a>
      <a class="btn btn-primary" href="<?= e(url('/resources/certs/new')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.new_cert')) ?></a>
    </div>
  <?php endif; ?>
</div>

<h3 class="h6 text-muted"><?= e(t('asset.dash_inventory')) ?></h3>
<div class="row g-2 mb-3">
  <?= $stat(t('nav.asset_servers'), (int)$s['total'], url('/resources/servers'), '', 'primary', t('asset.dash_server_sub', ['p' => (int)$s['physical'], 'v' => (int)$s['virtual'], 'c' => (int)$s['cloud']])) ?>
  <?= $stat(t('nav.asset_software'), (int)$d['software'], url('/resources/software'), '', 'info') ?>
  <?= $stat(t('nav.asset_licenses'), (int)$d['licenses'], url('/resources/licenses'), '', 'success') ?>
  <?= $stat(t('nav.asset_certs'), (int)$d['certs'], url('/resources/certs'), '', 'secondary') ?>
  <?= $stat(t('asset.dash_idle'), (int)$s['idle'] + (int)$s['retiring'], url('/resources/servers?status=IDLE,RETIRING'), '', 'warning', t('asset.dash_idle_sub', ['i' => (int)$s['idle'], 'r' => (int)$s['retiring']])) ?>
</div>

<h3 class="h6 text-muted"><?= e(t('asset.dash_expiry')) ?></h3>
<div class="row g-2 mb-3">
  <?= $stat(t('asset.expired'), (int)$b['expired'], url('/resources/expiry?within=-1'), 'danger', 'danger') ?>
  <?= $stat(t('asset.within', ['n' => 30]), (int)$b['d30'], url('/resources/expiry?over=-1&within=30'), 'warning', 'warning') ?>
  <?= $stat(t('asset.within_range', ['a' => 31, 'b' => 60]), (int)$b['d60'], url('/resources/expiry?over=30&within=60'), '', 'info') ?>
  <?= $stat(t('asset.within_range', ['a' => 61, 'b' => 90]), (int)$b['d90'], url('/resources/expiry?over=60&within=90'), '', 'secondary') ?>
  <?php if ((int)$s['vm_no_host'] > 0): ?><?= $stat(t('asset.dash_vm_no_host'), (int)$s['vm_no_host'], url('/resources/servers?form=VIRTUAL&location=ONPREM'), 'warning', 'warning') ?><?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h3 class="h6"><i class="bi bi-hourglass-split"></i> <?= e(t('asset.dash_soon_items')) ?></h3>
    <?php if ($d['soon_items'] === []): ?><div class="text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
    <table class="table table-sm mb-0"><tbody>
      <?php foreach ($d['soon_items'] as $i): ?>
        <tr><td class="text-nowrap"><?= Ui::badge(t('asset.kind.' . $i['kind']), 'secondary') ?></td>
          <td><a href="<?= e(url('/resources/' . ['license' => 'licenses', 'cert' => 'certs', 'server' => 'servers', 'software' => 'software'][\App\Services\AssetExpiry::KIND_REF[$i['kind']]] . '/' . $i['ref_id'])) ?>"><?= e($i['name']) ?></a></td>
          <td class="text-nowrap text-end"><?= Ui::due($i['due']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <div class="mt-2"><a href="<?= e(url('/resources/expiry?within=30')) ?>"><?= e(t('asset.view_all')) ?></a></div>
    <?php endif; ?>
  </div></div></div>

  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h3 class="h6"><i class="bi bi-hdd-rack"></i> <?= e(t('asset.dash_hosts')) ?></h3>
    <?php if ($d['hosts'] === []): ?><div class="text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
    <table class="table table-sm mb-0"><thead><tr>
      <th><?= e(t('asset.dash_host')) ?></th><th class="text-end">VM</th><th class="text-end">CPU</th><th class="text-end"><?= e(t('asset.f.mem_gb')) ?></th><th class="text-end"><?= e(t('asset.f.disk_gb')) ?></th></tr></thead><tbody>
      <?php foreach ($d['hosts'] as $h): ?>
        <tr><td><a href="<?= e(url('/resources/servers/' . (int)$h['host']['server_id'])) ?>"><?= e($h['host']['asset_no'] . ' ' . $h['host']['server_nm']) ?></a></td>
          <td class="text-end"><?= (int)$h['cap']['vm_cnt'] ?></td>
          <td class="text-end"><?= e($pct($h['cap']['cpu'])) ?></td><td class="text-end"><?= e($pct($h['cap']['mem'])) ?></td><td class="text-end"><?= e($pct($h['cap']['disk'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <div class="form-text"><?= e(t('asset.capacity_hint')) ?></div>
    <?php endif; ?>
  </div></div></div>
</div>

<h3 class="h6 text-muted"><?= e(t('asset.dash_services')) ?></h3>
<div class="card mb-3"><div class="card-body p-0">
  <?php if ($d['services'] === []): ?><div class="p-3 text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
  <table class="table table-sm mb-0"><thead><tr>
    <th><?= e(t('request.service')) ?></th><th class="text-end"><?= e(t('nav.asset_servers')) ?></th><th class="text-end"><?= e(t('nav.asset_software')) ?></th>
    <th class="text-end"><?= e(t('asset.dash_lic_soon')) ?></th><th class="text-end"><?= e(t('asset.dash_cert_soon')) ?></th></tr></thead><tbody>
  <?php foreach ($d['services'] as $sv): ?>
    <tr><td><?= e($sv['name']) ?></td><td class="text-end"><?= (int)$sv['servers'] ?></td><td class="text-end"><?= (int)$sv['software'] ?></td>
      <td class="text-end<?= (int)$sv['lic_soon'] > 0 ? ' text-danger' : '' ?>"><?= (int)$sv['lic_soon'] ?></td>
      <td class="text-end<?= (int)$sv['cert_soon'] > 0 ? ' text-danger' : '' ?>"><?= (int)$sv['cert_soon'] ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div></div>
