<?php
/**
 * @var array<string,mixed> $license
 * @var ?array<string,mixed> $software
 * @var list<array<string,mixed>> $servers
 */

use App\Services\AssetService;

$used = array_sum(array_map(static fn(array $s): int => (int)$s['qty_used'], $servers));
$total = $license['qty_total'] === null ? null : (int)$license['qty_total'];
?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.license_servers')) ?>
  <span class="ms-2 <?= $total !== null && $used > $total ? 'text-danger' : 'text-muted' ?> small"><?= e(t('asset.col_qty')) ?>: <?= $used ?><?= $total === null ? '' : ' / ' . $total ?>
    <?= $license['unit_cd'] === null ? '' : e(AssetService::codeName('ASSET_LIC_UNIT', (string)$license['unit_cd'])) ?></span></div>
  <div class="card-body p-0">
  <?php if ($servers === []): ?><div class="p-3 text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
  <table class="table table-sm mb-0"><thead><tr>
    <th><?= e(t('asset.f.asset_no')) ?></th><th><?= e(t('asset.f.server_nm')) ?></th><th><?= e(t('asset.f.form_cd')) ?></th><th class="text-end"><?= e(t('asset.f.qty_used')) ?></th></tr></thead><tbody>
  <?php foreach ($servers as $s): ?>
    <tr><td><a href="<?= e(url('/resources/servers/' . (int)$s['server_id'])) ?>"><?= e($s['asset_no']) ?></a></td><td><?= e($s['server_nm']) ?></td>
      <td><?= e(AssetService::codeName('ASSET_FORM', (string)$s['form_cd'])) ?></td><td class="text-end"><?= (int)$s['qty_used'] ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div></div>
