<?php
/** @var list<array<string,mixed>> $rows @var array<string,mixed> $maps @var array<string,string> $filter */

use App\Core\Ui;
use App\Services\AssetService;

$tree = $filter['view'] === 'tree';
?>
<table class="table table-sm table-hover align-middle tbl-grid">
  <thead><tr>
    <th><?= e(t('asset.f.asset_no')) ?></th><th><?= e(t('asset.f.server_nm')) ?></th><th><?= e(t('asset.f.category_cd')) ?></th>
    <th><?= e(t('asset.f.form_cd')) ?></th><th><?= e(t('asset.f.host_id')) ?></th><th><?= e(t('asset.f.ips')) ?></th>
    <th><?= e(t('asset.f.os_nm')) ?></th><th><?= e(t('asset.f.owner_id')) ?></th><th><?= e(t('asset.f.status_cd')) ?></th><th><?= e(t('asset.f.crit_cd')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $vm = $r['form_cd'] === 'VIRTUAL';
      $inactive = in_array($r['status_cd'], ['RETIRED'], true);
  ?>
    <tr<?= $inactive ? ' class="row-inactive"' : '' ?>>
      <td class="text-nowrap"><a href="<?= e(url('/resources/servers/' . (int)$r['server_id'])) ?>"><?= e($r['asset_no']) ?></a></td>
      <td><?= $tree && $r['host_id'] !== null ? '<span class="text-muted">&nbsp;&nbsp;&#8627;</span> ' : '' ?><?= e($r['server_nm']) ?>
        <?php if ((int)$r['vm_cnt'] > 0): ?><?= Ui::badge('VM ' . (int)$r['vm_cnt'], 'info') ?><?php endif; ?></td>
      <td><?= e(AssetService::codeName('ASSET_CATEGORY', (string)$r['category_cd'])) ?></td>
      <td class="text-nowrap"><?= e(AssetService::codeName('ASSET_FORM', (string)$r['form_cd'])) ?> / <?= e(AssetService::codeName('ASSET_LOCATION', (string)$r['location_cd'])) ?></td>
      <td><?php if ($r['host_id'] !== null): ?><a href="<?= e(url('/resources/servers/' . (int)$r['host_id'])) ?>"><?= e($r['host_no'] . ' ' . $r['host_nm']) ?></a><?php endif; ?></td>
      <td><?= e((string)$r['ips']) ?></td>
      <td><?= e((string)$r['os_nm']) ?></td>
      <td><?= e((string)($r['owner_nm'] ?? '')) ?></td>
      <td class="text-center"><?= Ui::status((string)$r['status_cd']) ?></td>
      <td class="text-center"><?= Ui::crit($r['crit_cd'] === null ? null : (string)$r['crit_cd']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="10" class="text-center text-muted py-3"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
  </tbody>
</table>
