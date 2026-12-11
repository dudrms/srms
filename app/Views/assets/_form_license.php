<?php
/** @var array<string,mixed> $rel */

use App\Core\Ui;

?>
<?= Ui::picker('map_server', t('asset.f.license_servers'), $rel['srvOptions'], $rel['servers'], [
    ['k' => 'qty_used', 'l' => 'asset.f.qty_used', 'w' => '6rem'],
]) ?>
<div class="col-12"><div class="form-text"><?= e(t('asset.license_hint')) ?></div></div>
