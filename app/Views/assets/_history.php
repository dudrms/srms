<?php
/** @var list<array<string,mixed>> $history */
?>
<div class="card mb-3">
  <div class="card-header"><?= e(t('asset.history')) ?></div>
  <div class="card-body p-0">
    <?php if ($history === []): ?><div class="p-3 text-muted"><?= e(t('common.empty')) ?></div><?php else: ?>
    <table class="table table-sm mb-0">
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr>
          <td class="text-nowrap text-muted small"><?= e(fmt_date((string)$h['created_at'])) ?></td>
          <td class="text-nowrap"><?= e((string)($h['user_nm'] ?? '')) ?></td>
          <td class="text-nowrap"><?= e(t('asset.act.' . $h['action'])) ?></td>
          <td class="small"><?= e((string)$h['detail']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>
