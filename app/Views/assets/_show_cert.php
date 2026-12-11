<?php
/**
 * @var array<string,mixed> $cert
 * @var list<array<string,mixed>> $domains
 * @var list<array<string,mixed>> $software
 * @var list<array<string,mixed>> $servers
 */

use App\Core\Ui;

?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.domains')) ?></div><div class="card-body">
  <?php foreach ($domains as $d): ?><?= Ui::badge((string)$d['domain_nm'], 'primary') ?> <?php endforeach; ?>
</div></div>
<?php if ($software !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.cert_software')) ?></div><div class="card-body">
  <?php foreach ($software as $s): ?><a class="me-2" href="<?= e(url('/resources/software/' . (int)$s['software_id'])) ?>"><?= e($s['sw_nm'] . ((string)$s['version'] !== '' ? ' ' . $s['version'] : '')) ?></a><?php endforeach; ?>
</div></div>
<?php endif; ?>
<?php if ($servers !== []): ?>
<div class="card mb-3"><div class="card-header"><?= e(t('asset.f.cert_servers')) ?></div><div class="card-body">
  <?php foreach ($servers as $s): ?><a class="me-2" href="<?= e(url('/resources/servers/' . (int)$s['server_id'])) ?>"><?= e($s['asset_no'] . ' ' . $s['server_nm']) ?></a><?php endforeach; ?>
</div></div>
<?php endif; ?>
