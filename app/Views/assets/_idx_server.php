<?php
/** @var array<string,string> $filter @var array<string,mixed> $ctx @var string $range */

use App\Core\Ui;
use App\Services\AssetService;

$status = ['' => t('asset.status_default'), 'ALL' => t('asset.status_all')] + AssetService::codeOptions('ASSET_STATUS');
?>
<div class="col-auto"><input class="form-control form-control-sm" name="q" value="<?= e($filter['q']) ?>" placeholder="<?= e(t('asset.search_server_ph')) ?>"></div>
<div class="col-auto"><select class="form-select form-select-sm" name="category"><?= Ui::options(AssetService::codeOptions('ASSET_CATEGORY'), $filter['category'], t('asset.all_category')) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="form"><?= Ui::options(AssetService::codeOptions('ASSET_FORM'), $filter['form'], t('asset.all_form')) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="location"><?= Ui::options(AssetService::codeOptions('ASSET_LOCATION'), $filter['location'], t('asset.all_location')) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="status"><?= Ui::options($status, $filter['status']) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="crit"><?= Ui::options(AssetService::codeOptions('ASSET_CRIT'), $filter['crit'], t('asset.all_crit')) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="owner"<?= Ui::filterAttrs() ?>><option value=""><?= e(t('asset.all_owner')) ?></option><?= user_options($ctx['users'], $filter['owner'] === '' ? null : (int)$filter['owner']) ?></select></div>
<div class="col-auto"><select class="form-select form-select-sm" name="view"><?= Ui::options(['' => t('asset.view_list'), 'tree' => t('asset.view_tree')], $filter['view']) ?></select></div>
<div class="col-auto"><button class="btn btn-sm btn-outline-secondary"><?= e(t('common.search')) ?></button></div>
<div class="col-auto align-self-center text-muted small"><?= e($range) ?></div>
