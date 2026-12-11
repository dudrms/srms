<?php
/**
 * @var array<string,mixed> $server
 * @var ?array<string,mixed> $host
 * @var list<array<string,mixed>> $vms
 * @var list<array<string,mixed>> $ips
 * @var list<array<string,mixed>> $attrs
 * @var list<array<string,mixed>> $accounts
 * @var list<array<string,mixed>> $services
 * @var list<array<string,mixed>> $software
 * @var list<array<string,mixed>> $licenses
 * @var list<array<string,mixed>> $certs
 * @var ?array<string,mixed> $capacity
 * @var array<string,mixed> $maps
 */

use App\Core\Ui;
use App\Services\AssetService;

$bar = static function (string $label, array $c, string $unit): string {
    if ($c['total'] === null || (float)$c['total'] <= 0) {
        return '<div class="mb-2"><div class="small text-muted">' . e($label) . '</div><div>' . e(rtrim(rtrim(number_format($c['used'], 2), '0'), '.')) . ' ' . e($unit) . ' <span class="text-muted">/ -</span></div></div>';
    }
    $pct = (int)round($c['used'] / $c['total'] * 100);
    $tone = $pct > 100 ? 'danger' : ($pct >= 80 ? 'warning' : 'primary');
    return '<div class="mb-2"><div class="small text-muted">' . e($label) . '</div><div>' . e(rtrim(rtrim(number_format($c['used'], 2), '0'), '.')) . ' / ' . e(rtrim(rtrim(number_format($c['total'], 2), '0'), '.'))
        . ' ' . e($unit) . ' (' . $pct . '%)</div><div class="progress" style="height: 6px"><div class="progress-bar bg-' . $tone . '" style="width: ' . min(100, $pct) . '%"></div></div></div>';
};
$isVm = $server['form_cd'] === 'VIRTUAL';
?>
<?php if ($host !== null): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.host_id')) ?></div><div class="card-body">
  <a href="<?= e(url('/resources/servers/' . (int)$host['server_id'])) ?>"><?= e($host['asset_no'] . ' ' . $host['server_nm']) ?></a> <?= Ui::status((string)$host['status_cd']) ?>
</div></div>
<?php endif; ?>

<?php if ($capacity !== null): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.capacity')) ?> <?= Ui::badge('VM ' . (int)$capacity['vm_cnt'], 'info') ?></div><div class="card-body">
  <div class="row"><div class="col-md-4"><?= $bar(t('asset.f.cpu_cores'), $capacity['cpu'], t('asset.unit_core')) ?></div>
  <div class="col-md-4"><?= $bar(t('asset.f.mem_gb'), $capacity['mem'], 'GB') ?></div>
  <div class="col-md-4"><?= $bar(t('asset.f.disk_gb'), $capacity['disk'], 'GB') ?></div></div>
  <div class="form-text"><?= e(t('asset.capacity_hint')) ?></div>
</div></div>
<?php endif; ?>

<?php if ($vms !== [] || (int)$server['virt_host_yn'] === 1): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.vm_list')) ?></div><div class="card-body p-0">
  <?php if ($vms === []): ?><div class="p-3 text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
  <table class="table table-sm mb-0"><thead><tr>
    <th><?= e(t('asset.f.asset_no')) ?></th><th><?= e(t('asset.f.server_nm')) ?></th><th><?= e(t('asset.f.cpu_cores')) ?></th><th><?= e(t('asset.f.mem_gb')) ?></th>
    <th><?= e(t('asset.f.disk_gb')) ?></th><th><?= e(t('asset.f.status_cd')) ?></th></tr></thead><tbody>
  <?php foreach ($vms as $v): ?>
    <tr<?= $v['status_cd'] === 'RETIRED' ? ' class="row-inactive"' : '' ?>><td><a href="<?= e(url('/resources/servers/' . (int)$v['server_id'])) ?>"><?= e($v['asset_no']) ?></a></td>
      <td><?= e($v['server_nm']) ?></td><td><?= e((string)$v['cpu_cores']) ?></td><td><?= e((string)$v['mem_gb']) ?></td><td><?= e((string)$v['disk_gb']) ?></td>
      <td><?= Ui::status((string)$v['status_cd']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div></div>
<?php endif; ?>

<?php if ($ips !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.ips')) ?></div><div class="card-body p-0">
  <table class="table table-sm mb-0"><tbody>
  <?php foreach ($ips as $i): ?>
    <tr><td><?= e($i['ip_addr']) ?></td><td><?= e(AssetService::codeName('ASSET_IP_USE', (string)$i['use_cd'])) ?></td><td class="text-muted"><?= e((string)$i['note']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div></div>
<?php endif; ?>

<?php if ($attrs !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.attrs')) ?></div><div class="card-body p-0">
  <table class="table table-sm mb-0"><tbody>
  <?php foreach ($attrs as $a): ?><tr><td class="text-muted w-25"><?= e($a['attr_nm']) ?></td><td><?= e((string)$a['attr_val']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div></div>
<?php endif; ?>

<?php if ($services !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.services')) ?></div><div class="card-body">
  <?php foreach ($services as $s): ?><?= Ui::badge(master_name('SERVICE', (string)$s['service_cd'], (string)$s['service_nm']), 'primary') ?> <?php endforeach; ?>
</div></div>
<?php endif; ?>

<?php if ($software !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.installed_software')) ?></div><div class="card-body p-0">
  <table class="table table-sm mb-0"><thead><tr>
    <th><?= e(t('asset.f.sw_nm')) ?></th><th><?= e(t('asset.f.version')) ?></th><th><?= e(t('asset.installed_on')) ?></th><th><?= e(t('asset.f.install_path')) ?></th></tr></thead><tbody>
  <?php foreach ($software as $s): ?>
    <tr><td><a href="<?= e(url('/resources/software/' . (int)$s['software_id'])) ?>"><?= e($s['sw_nm']) ?></a></td>
      <td><?= e((string)($s['install_version'] ?? '') !== '' ? (string)$s['install_version'] : (string)$s['version']) ?></td>
      <td><?= (int)$s['server_id'] === (int)$server['server_id'] ? e(t('asset.this_server')) : e($s['asset_no'] . ' ' . $s['server_nm']) ?></td>
      <td><?= e((string)$s['install_path']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div></div>
<?php endif; ?>

<?php if ($licenses !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('nav.asset_licenses')) ?></div><div class="card-body p-0">
  <table class="table table-sm mb-0"><tbody>
  <?php foreach ($licenses as $l): ?>
    <tr><td><a href="<?= e(url('/resources/licenses/' . (int)$l['license_id'])) ?>"><?= e($l['sw_nm'] . ' / ' . $l['lic_nm']) ?></a></td>
      <td class="text-end"><?= (int)$l['qty_used'] ?></td><td class="text-nowrap"><?= Ui::due($l['valid_to'] === null ? null : (string)$l['valid_to'], (int)$l['perpetual'] === 1) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div></div>
<?php endif; ?>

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
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.accounts')) ?></div><div class="card-body p-0">
  <?php include __DIR__ . '/_accounts.php'; ?>
</div></div>
<?php endif; ?>
