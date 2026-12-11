<?php
/**
 * @var string $entity
 * @var ?int $id
 * @var array<string,mixed> $old
 * @var array<string,mixed> $rel
 * @var array<string,mixed> $ctx
 * @var list<array{0:string,1:array<string,mixed>}> $warnings
 * @var string $once
 * @var string $warnSig
 */

use App\Core\Ui;

$path = ['server' => 'servers', 'software' => 'software', 'license' => 'licenses', 'cert' => 'certs'][$entity];
$back = url('/resources/' . $path . ($id === null ? '' : '/' . $id));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h2 class="h4 mb-0"><?= e(t($id === null ? 'asset.new_' . $entity : 'asset.edit_' . $entity)) ?></h2>
</div>
<?php if ($warnings !== []): ?>
<div class="alert alert-warning">
  <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle"></i> <?= e(t('asset.warn_title')) ?></div>
  <ul class="mb-2"><?php foreach ($warnings as [$key, $params]): ?><li><?= e(t($key, $params)) ?></li><?php endforeach; ?></ul>
  <div class="form-check"><input class="form-check-input" type="checkbox" id="confirm_warn" name="confirm_warn" value="1" form="asset-form" required>
    <label class="form-check-label" for="confirm_warn"><?= e(t('asset.warn_confirm')) ?></label></div>
</div>
<?php endif; ?>
<form method="post" id="asset-form" action="<?= e(url('/resources/' . $path . ($id === null ? '' : '/' . $id))) ?>">
  <?= csrf_field() ?>
  <?php if ($once !== ''): ?><input type="hidden" name="once" value="<?= e($once) ?>"><?php endif; ?>
  <?php if ($warnSig !== ''): ?><input type="hidden" name="confirm_sig" value="<?= e($warnSig) ?>"><?php endif; ?>
  <div class="card mb-3"><div class="card-body">
    <?= Ui::formSections($entity, $old, $ctx) ?>
    <fieldset class="asset-sec mb-0"><legend class="asset-legend"><?= e(t('asset.sec.relations')) ?></legend>
      <div class="row g-3"><?php include __DIR__ . '/_form_' . $entity . '.php'; ?></div>
    </fieldset>
  </div></div>
  <button class="btn btn-primary"><?= e(t('common.save')) ?></button>
  <a class="btn btn-outline-secondary" href="<?= e($back) ?>"><?= e(t('common.cancel')) ?></a>
</form>
