<?php
/**
 * @var string $entity
 * @var list<array<string,mixed>> $rows
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array<string,string> $filter
 * @var array<string,mixed> $maps
 * @var bool $canEdit
 * @var array<string,mixed> $ctx
 * @var array<int,string> $swOptions
 */

use App\Core\Ui;

$path = ['server' => 'servers', 'software' => 'software', 'license' => 'licenses', 'cert' => 'certs'][$entity];
$params = array_filter($filter, static fn($v, $k): bool => $k !== 'page' && $v !== '', ARRAY_FILTER_USE_BOTH);
$size = \App\Services\RequestService::pageSize();
$range = $total > 0
    ? t('request.range', ['from' => ($page - 1) * $size + 1, 'to' => min($total, $page * $size), 'n' => $total])
    : t('request.total', ['n' => $total]);
$plural = ['server' => 'servers', 'software' => 'software', 'license' => 'licenses', 'cert' => 'certs'][$entity];
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h4 mb-0"><?= e(t(['server' => 'nav.asset_servers', 'software' => 'nav.asset_software', 'license' => 'nav.asset_licenses', 'cert' => 'nav.asset_certs'][$entity])) ?></h2>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('/resources/' . $path . '/export' . ($params === [] ? '' : '?' . http_build_query($params)))) ?>"><i class="bi bi-download"></i> <?= e(t('asset.export')) ?></a>
    <?php if ($canEdit): ?><a class="btn btn-primary" href="<?= e(url('/resources/' . $path . '/new')) ?>"><i class="bi bi-plus-lg"></i> <?= e(t('asset.new_' . $entity)) ?></a><?php endif; ?>
  </div>
</div>
<form class="row g-2 mb-3" method="get" action="<?= e(url('/resources/' . $path)) ?>">
  <?php include __DIR__ . '/_idx_' . $entity . '.php'; ?>
</form>
<div class="table-responsive">
<?php include __DIR__ . '/_tbl_' . $entity . '.php'; ?>
</div>
<?= Ui::pager('/resources/' . $path, $params, $page, $pages) ?>
