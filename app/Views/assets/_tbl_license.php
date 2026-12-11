<?php
/** @var list<array<string,mixed>> $rows */

use App\Core\Ui;
use App\Services\AssetService;

?>
<table class="table table-sm table-hover align-middle tbl-grid">
  <thead><tr>
    <th><?= e(t('asset.f.lic_nm')) ?></th><th><?= e(t('asset.f.software_id')) ?></th><th><?= e(t('asset.f.lic_type')) ?></th><th><?= e(t('asset.f.contract_no')) ?></th>
    <th><?= e(t('asset.col_qty')) ?></th><th><?= e(t('asset.col_servers')) ?></th><th><?= e(t('asset.f.valid_to')) ?></th><th><?= e(t('asset.f.use_yn')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $over = $r['qty_total'] !== null && (int)$r['used_qty'] > (int)$r['qty_total'];
  ?>
    <tr<?= (int)$r['use_yn'] === 0 ? ' class="row-inactive"' : '' ?>>
      <td><a href="<?= e(url('/resources/licenses/' . (int)$r['license_id'])) ?>"><?= e($r['lic_nm']) ?></a></td>
      <td><a href="<?= e(url('/resources/software/' . (int)$r['software_id'])) ?>"><?= e($r['sw_nm'] . ((string)$r['version'] !== '' ? ' ' . $r['version'] : '')) ?></a></td>
      <td><?= e(AssetService::codeName('ASSET_LIC_TYPE', (string)$r['type_cd'])) ?></td>
      <td><?= e((string)$r['contract_no']) ?></td>
      <td class="text-end text-nowrap<?= $over ? ' text-danger' : '' ?>"><?= (int)$r['used_qty'] ?><?= $r['qty_total'] === null ? '' : ' / ' . (int)$r['qty_total'] ?>
        <?= $r['unit_cd'] === null ? '' : e(AssetService::codeName('ASSET_LIC_UNIT', (string)$r['unit_cd'])) ?></td>
      <td class="text-end"><?= (int)$r['srv_cnt'] ?></td>
      <td class="text-nowrap"><?= Ui::due($r['valid_to'] === null ? null : (string)$r['valid_to'], (int)$r['perpetual'] === 1) ?></td>
      <td class="text-center"><?= e(t((int)$r['use_yn'] === 1 ? 'common.active' : 'common.inactive')) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="8" class="text-center text-muted py-3"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
  </tbody>
</table>
