<?php
/** @var array<string,mixed> $rel */

use App\Core\Ui;

?>
<?= Ui::rows('rows_domain', t('asset.f.domains'), $rel['domains'], [
    ['k' => 'domain_nm', 't' => 's', 'l' => 'asset.f.domain_nm', 'w' => '22rem'],
]) ?>
<?= Ui::picker('map_software', t('asset.f.cert_software'), $rel['swOptions'], $rel['software']) ?>
<?= Ui::picker('map_server', t('asset.f.cert_servers'), $rel['srvOptions'], $rel['servers']) ?>
<div class="col-12"><div class="form-text"><?= e(t('asset.cert_hint')) ?></div></div>
