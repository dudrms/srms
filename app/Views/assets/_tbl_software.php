<?php
/** @var list<array<string,mixed>> $rows */

use App\Core\Ui;
use App\Services\AssetService;

?>
<table class="table table-sm table-hover align-middle tbl-grid">
  <thead><tr>
    <th><?= e(t('asset.f.sw_nm')) ?></th><th><?= e(t('asset.f.version')) ?></th><th><?= e(t('asset.f.category_cd')) ?></th><th><?= e(t('asset.f.vendor_nm')) ?></th>
    <th><?= e(t('asset.col_servers')) ?></th><th><?= e(t('asset.col_licenses')) ?></th><th><?= e(t('asset.f.owner_id')) ?></th>
    <th><?= e(t('asset.f.eos_on')) ?></th><th><?= e(t('asset.f.maint_to')) ?></th><th><?= e(t('asset.f.status_cd')) ?></th><th><?= e(t('asset.f.crit_cd')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr<?= $r['status_cd'] === 'RETIRED' ? ' class="row-inactive"' : '' ?>>
      <td><a href="<?= e(url('/resources/software/' . (int)$r['software_id'])) ?>"><?= e($r['sw_nm']) ?></a></td>
      <td><?= e((string)$r['version']) ?></td>
      <td><?= e(AssetService::codeName('ASSET_SW_CATEGORY', (string)$r['category_cd'])) ?></td>
      <td><?= e((string)$r['vendor_nm']) ?></td>
      <td class="text-end"><?= (int)$r['srv_cnt'] ?></td>
      <td class="text-end"><?= (int)$r['lic_cnt'] ?></td>
      <td><?= e((string)($r['owner_nm'] ?? '')) ?></td>
      <td class="text-nowrap"><?= Ui::due($r['eos_on'] === null ? null : (string)$r['eos_on']) ?></td>
      <td class="text-nowrap"><?= Ui::due($r['maint_to'] === null ? null : (string)$r['maint_to'], (int)$r['maint_perpetual'] === 1) ?></td>
      <td class="text-center"><?= Ui::status((string)$r['status_cd']) ?></td>
      <td class="text-center"><?= Ui::crit($r['crit_cd'] === null ? null : (string)$r['crit_cd']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="11" class="text-center text-muted py-3"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
  </tbody>
</table>
