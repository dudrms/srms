<?php
/**
 * @var list<array<string,mixed>> $items
 * @var string $within
 * @var string $kind
 */

use App\Core\Ui;
use App\Services\AssetExpiry;

$paths = ['license' => 'licenses', 'cert' => 'certs', 'server' => 'servers', 'software' => 'software'];
$windows = ['-1' => t('asset.expired'), '30' => t('asset.within', ['n' => 30]), '60' => t('asset.within', ['n' => 60]), '90' => t('asset.within', ['n' => 90]), '180' => t('asset.within', ['n' => 180]), 'all' => t('asset.within_all')];
$kinds = ['' => t('asset.kind_all')];
foreach (AssetExpiry::KINDS as $k) {
    $kinds[$k] = t('asset.kind.' . $k);
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h2 class="h4 mb-0"><?= e(t('nav.asset_expiry')) ?></h2>
</div>
<form class="row g-2 mb-3" method="get" action="<?= e(url('/resources/expiry')) ?>">
  <div class="col-auto"><select class="form-select form-select-sm" name="within"><?= Ui::options($windows, $within) ?></select></div>
  <div class="col-auto"><select class="form-select form-select-sm" name="kind"><?= Ui::options($kinds, $kind) ?></select></div>
  <div class="col-auto"><button class="btn btn-sm btn-outline-secondary"><?= e(t('common.search')) ?></button></div>
  <div class="col-auto align-self-center text-muted small"><?= e(t('request.total', ['n' => count($items)])) ?></div>
</form>
<div class="table-responsive">
<table class="table table-sm table-hover align-middle tbl-grid">
  <thead><tr><th><?= e(t('asset.col_kind')) ?></th><th><?= e(t('asset.col_name')) ?></th><th><?= e(t('asset.col_due')) ?></th><th><?= e(t('asset.f.crit_cd')) ?></th><th><?= e(t('asset.f.owner_id')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($items as $i): ?>
    <tr<?= $i['days'] < 0 ? ' class="row-late"' : '' ?>>
      <td class="text-nowrap"><?= e(t('asset.kind.' . $i['kind'])) ?></td>
      <td><a href="<?= e(url('/resources/' . $paths[AssetExpiry::KIND_REF[$i['kind']]] . '/' . $i['ref_id'])) ?>"><?= e($i['name']) ?></a></td>
      <td class="text-nowrap"><?= Ui::due($i['due']) ?></td>
      <td class="text-center"><?= Ui::crit($i['crit']) ?></td>
      <td><?= e((string)$i['owner']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($items === []): ?><tr><td colspan="5" class="text-center text-muted py-3"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
  </tbody>
</table>
</div>
