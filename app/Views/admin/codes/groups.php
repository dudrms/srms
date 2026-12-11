<?php
/** @var list<array> $rows */
/** @var array<string,array<string,string>> $names */
/** @var int $nextSort */
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h2 class="h4 mb-0"><?= e(t('code.groups')) ?></h2>
  <a class="btn btn-outline-secondary" href="<?= e(url('/admin/codes/export')) ?>"><i class="bi bi-file-earmark-excel"></i> <?= e(t('common.excel')) ?></a>
</div>
<div class="card mb-3"><div class="card-body">
  <form class="row g-2" method="post" action="<?= e(url('/admin/codes')) ?>">
    <?= csrf_field() ?>
    <div class="col-md-2"><label class="form-label required small mb-1" for="cg_cd"><?= e(t('code.group_cd')) ?></label><input class="form-control" id="cg_cd" name="group_cd" placeholder="GROUP_CODE" pattern="[A-Za-z][A-Za-z0-9_]{1,29}" required></div>
    <div class="col-md-3"><label class="form-label required small mb-1" for="cg_nm">한국어</label><input class="form-control" id="cg_nm" name="group_nm" maxlength="100" required></div>
    <?php foreach (\App\Services\Translations::LANGS as $l): ?>
      <div class="col-md-2"><label class="form-label small mb-1"><?= e(lang_name($l)) ?></label><input class="form-control" name="name_<?= e($l) ?>" maxlength="100"></div>
    <?php endforeach; ?>
    <div class="col-md-1"><label class="form-label small mb-1" for="cg_sort"><?= e(t('code.sort')) ?></label><input class="form-control" id="cg_sort" name="sort_no" type="number" min="0" value="<?= (int)$nextSort ?>"></div>
    <div class="col-auto align-self-end"><button class="btn btn-primary"><?= e(t('common.add')) ?></button></div>
    <div class="col-12 form-text"><?= e(t('code.hint_group')) ?> <?= e(t('common.sort_hint')) ?></div>
  </form>
</div></div>
<table class="table table-sm table-hover align-middle tbl-grid">
  <thead><tr><th><?= e(t('code.group_cd')) ?></th><th>한국어</th><?php foreach (\App\Services\Translations::LANGS as $l): ?><th><?= e(lang_name($l)) ?></th><?php endforeach; ?>
    <th><?= e(t('code.sort')) ?></th><th><?= e(t('code.item_cnt')) ?></th><th><?= e(t('common.manage')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $cd = (string)$r['group_cd']; ?>
    <tr>
      <td><code><?= e($cd) ?></code>
        <form method="post" action="<?= e(url('/admin/codes/' . rawurlencode($cd))) ?>" id="g_<?= e($cd) ?>"><?= csrf_field() ?></form></td>
      <td><input form="g_<?= e($cd) ?>" class="form-control form-control-sm" name="group_nm" value="<?= e($r['group_nm']) ?>" maxlength="100" required></td>
      <?php foreach (\App\Services\Translations::LANGS as $l): ?>
        <td><input form="g_<?= e($cd) ?>" class="form-control form-control-sm" name="name_<?= e($l) ?>" value="<?= e($names[$cd][$l] ?? '') ?>" maxlength="100"></td>
      <?php endforeach; ?>
      <td style="width:90px"><input form="g_<?= e($cd) ?>" class="form-control form-control-sm" type="number" min="0" name="sort_no" value="<?= (int)$r['sort_no'] ?>" aria-label="<?= e(t('code.sort')) ?>"></td>
      <td class="text-end"><?= (int)$r['item_cnt'] ?></td>
      <td class="text-center text-nowrap">
        <button form="g_<?= e($cd) ?>" class="btn btn-sm btn-outline-primary"><?= e(t('common.save')) ?></button>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/admin/codes/' . rawurlencode($cd))) ?>"><?= e(t('code.items')) ?></a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
