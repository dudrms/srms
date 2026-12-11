<?php
/**
 * @var int $id
 * @var string $entity
 * @var array<string,mixed> $row
 * @var bool $canEdit
 * @var list<array<string,mixed>> $files
 */

use App\Services\AssetSchema;

$type = AssetSchema::entity($entity)['owner'];
$path = ['server' => 'servers', 'software' => 'software', 'license' => 'licenses', 'cert' => 'certs'][$entity];
?>
<div class="card mb-3" id="files">
  <div class="card-header"><?= e(t('asset.files')) ?></div>
  <div class="card-body">
    <?php if ($files === []): ?><div class="text-muted"><?= e(t('asset.no_files')) ?></div><?php endif; ?>
    <ul class="list-unstyled mb-2">
      <?php foreach ($files as $a): ?>
        <li class="d-flex align-items-center gap-2 mb-1">
          <i class="bi bi-paperclip"></i>
          <a href="<?= e(url('/resources/files/' . (int)$a['attach_id'])) ?>"><?= e($a['orig_name']) ?></a>
          <span class="text-muted small"><?= e(fmt_size((int)$a['size_byte'])) ?> · <?= e((string)$a['user_nm']) ?> · <?= e(fmt_date((string)$a['uploaded_at'])) ?></span>
          <?php if ($canEdit): ?>
            <form method="post" action="<?= e(url('/resources/files/' . (int)$a['attach_id'] . '/delete')) ?>" data-confirm="<?= e(t('common.confirm_delete')) ?>">
              <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger py-0"><?= e(t('common.delete')) ?></button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($canEdit): ?>
      <form method="post" enctype="multipart/form-data" action="<?= e(url('/resources/' . $path . '/' . $id . '/files')) ?>" class="d-flex gap-2 flex-wrap align-items-center">
        <?= csrf_field() ?>
        <input class="form-control form-control-sm w-auto" type="file" name="files[]" multiple required>
        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-upload"></i> <?= e(t('asset.upload')) ?></button>
        <span class="text-muted small"><?= e(t('asset.files_hint', ['mb' => \App\Services\AssetFiles::MAX_MB])) ?></span>
      </form>
    <?php endif; ?>
  </div>
</div>
