<?php
/** @var list<array<string,mixed>> $rows */

use App\Core\Ui;
use App\Services\AssetService;

?>
<table class="table table-sm table-hover align-middle tbl-grid">
  <thead><tr>
    <th><?= e(t('asset.f.cert_nm')) ?></th><th><?= e(t('asset.f.domains')) ?></th><th><?= e(t('asset.f.cert_type')) ?></th><th><?= e(t('asset.f.issuer')) ?></th>
    <th><?= e(t('asset.f.expires_on')) ?></th><th><?= e(t('asset.f.owner_id')) ?></th><th><?= e(t('asset.f.use_yn')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr<?= (int)$r['use_yn'] === 0 ? ' class="row-inactive"' : '' ?>>
      <td><a href="<?= e(url('/resources/certs/' . (int)$r['cert_id'])) ?>"><?= e($r['cert_nm']) ?></a></td>
      <td><?= e((string)$r['domains']) ?></td>
      <td><?= e(AssetService::codeName('ASSET_CERT_TYPE', (string)$r['type_cd'])) ?></td>
      <td><?= e((string)$r['issuer']) ?></td>
      <td class="text-nowrap"><?= Ui::due((string)$r['expires_on']) ?></td>
      <td><?= e((string)($r['owner_nm'] ?? '')) ?></td>
      <td class="text-center"><?= e(t((int)$r['use_yn'] === 1 ? 'common.active' : 'common.inactive')) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted py-3"><?= e(t('common.empty')) ?></td></tr><?php endif; ?>
  </tbody>
</table>
