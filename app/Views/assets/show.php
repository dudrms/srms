<?php
/**
 * @var string $entity
 * @var int $id
 * @var array<string,mixed> $maps
 * @var bool $canEdit
 * @var list<array<string,mixed>> $files
 * @var list<array<string,mixed>> $history
 */

use App\Core\Ui;
use App\Services\AssetSchema;

$e = AssetSchema::entity($entity);
$row = ${$entity};
$path = ['server' => 'servers', 'software' => 'software', 'license' => 'licenses', 'cert' => 'certs'][$entity];
$name = (string)$row[$e['name']];
$sub = '';
if ($entity === 'server') {
    $sub = (string)$row['asset_no'];
} elseif ($entity === 'license') {
    $sub = (string)($software['sw_nm'] ?? '');
}
?>
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
  <div>
    <h2 class="h4 mb-1"><?= e($name) ?> <?php if (isset($row['status_cd'])): ?><?= Ui::status((string)$row['status_cd']) ?><?php endif; ?>
      <?php if (isset($row['use_yn']) && (int)$row['use_yn'] === 0): ?><?= Ui::badge(t('common.inactive')) ?><?php endif; ?></h2>
    <?php if ($sub !== ''): ?><div class="text-muted"><?= e($sub) ?></div><?php endif; ?>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-outline-secondary" href="<?= e(url('/resources/' . $path)) ?>"><?= e(t('asset.to_list')) ?></a>
    <?php if ($canEdit): ?>
      <?php if ($entity === 'server' && (int)$row['virt_host_yn'] === 1): ?>
        <a class="btn btn-outline-primary" href="<?= e(url('/resources/servers/new?host=' . $id)) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.add_vm')) ?></a>
      <?php endif; ?>
      <?php if ($entity === 'server'): ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('/resources/servers/new?copy=' . $id)) ?>"><i class="bi bi-files"></i> <?= e(t('asset.copy')) ?></a>
      <?php endif; ?>
      <a class="btn btn-primary" href="<?= e(url('/resources/' . $path . '/' . $id . '/edit')) ?>"><i class="bi bi-pencil"></i> <?= e(t('common.edit')) ?></a>
    <?php endif; ?>
  </div>
</div>

<?= Ui::detailSections($entity, $row, $maps) ?>
<?php include __DIR__ . '/_show_' . $entity . '.php'; ?>
<?php include __DIR__ . '/_files.php'; ?>
<?php include __DIR__ . '/_history.php'; ?>
