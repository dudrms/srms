<?php
/** @var array<string,string> $filter @var array<string,mixed> $ctx @var string $range */

use App\Core\Ui;
use App\Services\AssetService;

$status = ['' => t('asset.use_on'), 'OFF' => t('asset.use_off'), 'ALL' => t('asset.status_all')];
$within = ['' => t('asset.within_all'), '30' => t('asset.within', ['n' => 30]), '60' => t('asset.within', ['n' => 60]), '90' => t('asset.within', ['n' => 90])];
?>
<div class="col-auto"><input class="form-control form-control-sm" name="q" value="<?= e($filter['q']) ?>" placeholder="<?= e(t('asset.search_cert_ph')) ?>"></div>
<div class="col-auto"><select class="form-select form-select-sm" name="type"><?= Ui::options(AssetService::codeOptions('ASSET_CERT_TYPE'), $filter['type'], t('asset.all_type')) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="status"><?= Ui::options($status, $filter['status']) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="within"><?= Ui::options($within, $filter['within']) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="owner"<?= Ui::filterAttrs() ?>><option value=""><?= e(t('asset.all_owner')) ?></option><?= user_options($ctx['users'], $filter['owner'] === '' ? null : (int)$filter['owner']) ?></select></div>
<div class="col-auto"><button class="btn btn-sm btn-outline-secondary"><?= e(t('common.search')) ?></button></div>
<div class="col-auto align-self-center text-muted small"><?= e($range) ?></div>
