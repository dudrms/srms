<?php
/** @var list<array<string,mixed>> $accounts @var array<string,mixed> $maps */
?>
<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr>
  <th><?= e(t('asset.f.acct_login')) ?></th><th><?= e(t('asset.f.acct_purpose')) ?></th><th><?= e(t('asset.f.acct_access')) ?></th>
  <th><?= e(t('asset.f.acct_secret_loc')) ?></th><th><?= e(t('asset.f.acct_changed')) ?></th><th><?= e(t('asset.f.owner_id')) ?></th><th><?= e(t('asset.f.note')) ?></th></tr></thead><tbody>
<?php foreach ($accounts as $a): ?>
  <tr><td><?= e($a['login_id']) ?></td><td><?= e((string)$a['purpose']) ?></td><td><?= e((string)$a['access_note']) ?></td><td><?= e((string)$a['secret_loc']) ?></td>
    <td class="text-nowrap"><?= e(fmt_date($a['pw_changed_on'] === null ? null : (string)$a['pw_changed_on'])) ?></td>
    <td><?= e((string)($a['owner_id'] === null ? '' : ($maps['users'][(int)$a['owner_id']] ?? ''))) ?></td><td><?= e((string)$a['note']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<div class="px-3 py-2 form-text"><i class="bi bi-shield-exclamation"></i> <?= e(t('asset.acct_notice')) ?></div>
