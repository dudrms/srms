<?php
/** @var string $content */

use App\Core\Auth;
use App\Core\I18n;
use App\Core\Request;
use App\Core\Session;

$u = Auth::user();
$back = Request::path();
$isAdmin = can('USER_EDIT') || can('CODE_EDIT') || can('SERVICE_EDIT') || can('PROCESS_EDIT');
$langNames = \App\Core\I18n::NAMES;
// 내비바 현재 메뉴 표시(경로 기준). 인박스는 /requests?scope=inbox 로 이동하므로 scope 로 구분한다.
$onPath = static fn(string $p): bool => $back === $p || str_starts_with($back, $p . '/');
$isInbox = $onPath('/requests') && Request::get('scope') === 'inbox';
$nav = [
    'home' => $back === '/',
    'new' => $onPath('/requests/new'),
    'requests' => $onPath('/requests') && !$onPath('/requests/new') && !$isInbox,
    'inbox' => $onPath('/inbox') || $isInbox,
    'logs' => $onPath('/logs'),
    'reports' => $onPath('/reports'),
    'admin' => $onPath('/admin'),
    'assets' => $onPath('/resources'),
];
$navCls = static fn(string $k): string => $nav[$k] ? ' active' : '';
// 드롭다운 항목: 현재 화면이면 강조(exact=true 는 정확히 그 경로일 때만), 묶음 제목은 둘째부터 구분선을 앞에 둔다.
$item = static function (string $path, string $key, bool $exact = false) use ($back, $onPath): string {
    $on = $exact ? $back === $path : $onPath($path);
    return '<li><a class="dropdown-item' . ($on ? ' active' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' href="' . e(url($path)) . '">' . e(t($key)) . '</a></li>';
};
$grpHead = static function (string $key, bool &$shown): string {
    $html = ($shown ? '<li><hr class="dropdown-divider"></li>' : '') . '<li><h6 class="dropdown-header">' . e(t($key)) . '</h6></li>';
    $shown = true;
    return $html;
};
$navAria = static fn(string $k): string => $nav[$k] ? ' aria-current="page"' : '';
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>" data-bs-theme="<?= e(theme()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(t('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="<?= e(url('/')) ?>"><i class="bi bi-tools"></i> <?= e(t('app.name')) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link<?= $navCls('home') ?>"<?= $navAria('home') ?> href="<?= e(url('/')) ?>"><?= e(t('nav.home')) ?></a></li>
        <?php if (can('REQUEST_CREATE')): ?>
        <li class="nav-item"><a class="nav-link<?= $navCls('new') ?>"<?= $navAria('new') ?> href="<?= e(url('/requests/new')) ?>"><?= e(t('nav.request_new')) ?></a></li>
        <?php endif; ?>
        <?php if (can('REQUEST_VIEW_OWN')): ?>
        <li class="nav-item"><a class="nav-link<?= $navCls('requests') ?>"<?= $navAria('requests') ?> href="<?= e(url('/requests')) ?>"><?= e(t('nav.requests')) ?></a></li>
        <?php endif; ?>
        <?php if (can('STEP_ACT')): ?>
        <li class="nav-item"><a class="nav-link<?= $navCls('inbox') ?>"<?= $navAria('inbox') ?> href="<?= e(url('/inbox')) ?>"><?= e(t('nav.inbox')) ?></a></li>
        <?php endif; ?>
        <?php if (can('WORKLOG_REG')): ?>
        <li class="nav-item"><a class="nav-link<?= $navCls('logs') ?>"<?= $navAria('logs') ?> href="<?= e(url('/logs')) ?>"><?= e(t('nav.worklog')) ?></a></li>
        <?php endif; ?>
        <?php if (can('REPORT_VIEW')): ?>
        <li class="nav-item"><a class="nav-link<?= $navCls('reports') ?>"<?= $navAria('reports') ?> href="<?= e(url('/reports')) ?>"><?= e(t('nav.reports')) ?></a></li>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle<?= $navCls('admin') ?>"<?= $navAria('admin') ?> href="#" data-bs-toggle="dropdown"><?= e(t('nav.admin')) ?></a>
          <ul class="dropdown-menu">
            <?php $shown = false; ?>
            <?php if (can('USER_EDIT')): ?>
              <?= $grpHead('nav.grp_org', $shown) ?>
              <?= $item('/admin/users', 'nav.users') ?>
              <?= $item('/admin/depts', 'nav.depts') ?>
              <?= $item('/admin/roles', 'nav.roles') ?>
            <?php endif; ?>
            <?php if (can('SERVICE_EDIT') || can('CODE_EDIT')): ?>
              <?= $grpHead('nav.grp_master', $shown) ?>
              <?php if (can('SERVICE_EDIT')): ?><?= $item('/admin/services', 'nav.services') ?><?php endif; ?>
              <?php if (can('CODE_EDIT')): ?><?= $item('/admin/codes', 'nav.codes') ?><?php endif; ?>
            <?php endif; ?>
            <?php if (can('PROCESS_EDIT')): ?>
              <?= $grpHead('nav.grp_process', $shown) ?>
              <?= $item('/admin/processes', 'nav.processes') ?>
              <?= $item('/admin/process-map', 'nav.process_map') ?>
              <?= $grpHead('nav.grp_mail', $shown) ?>
              <?= $item('/admin/mail-templates', 'nav.mail_templates') ?>
              <?= $item('/admin/mail-log', 'nav.mail_log') ?>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>
        <?php if (can('ASSET_VIEW')): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle<?= $navCls('assets') ?>"<?= $navAria('assets') ?> href="#" data-bs-toggle="dropdown"><?= e(t('nav.assets')) ?></a>
          <ul class="dropdown-menu">
            <?php $shown = false; ?>
            <?= $grpHead('nav.grp_asset_view', $shown) ?>
            <?= $item('/resources', 'nav.asset_dashboard', true) ?>
            <?= $item('/resources/expiry', 'nav.asset_expiry') ?>
            <?= $grpHead('nav.grp_asset_ledger', $shown) ?>
            <?= $item('/resources/servers', 'nav.asset_servers') ?>
            <?= $item('/resources/software', 'nav.asset_software') ?>
            <?= $item('/resources/licenses', 'nav.asset_licenses') ?>
            <?= $item('/resources/certs', 'nav.asset_certs') ?>
          </ul>
        </li>
        <?php endif; ?>      </ul>
      <ul class="navbar-nav">
        <li class="nav-item">
          <form method="post" action="<?= e(url('/theme')) ?>" data-theme-form data-switch-light="<?= e(t('nav.theme_light')) ?>" data-switch-dark="<?= e(t('nav.theme_dark')) ?>" data-hint-light="<?= e(t('nav.theme_to_light')) ?>" data-hint-dark="<?= e(t('nav.theme_to_dark')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="theme" value="<?= theme() === 'dark' ? 'light' : 'dark' ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <button class="nav-link" title="<?= e(t(theme() === 'dark' ? 'nav.theme_to_light' : 'nav.theme_to_dark')) ?>">
              <i class="bi <?= theme() === 'dark' ? 'bi-sun' : 'bi-moon-stars' ?>"></i> <span data-theme-label><?= e(t(theme() === 'dark' ? 'nav.theme_light' : 'nav.theme_dark')) ?></span>
            </button>
          </form>
        </li>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown"><i class="bi bi-translate"></i> <?= e($langNames[I18n::lang()] ?? '') ?></a>
          <ul class="dropdown-menu dropdown-menu-end">
            <?php foreach (I18n::enabled() as $l): ?>
              <li>
                <form method="post" action="<?= e(url('/lang')) ?>" data-dirty-confirm="<?= e(t('nav.lang_dirty_confirm')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="lang" value="<?= e($l) ?>">
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button class="dropdown-item<?= $l === I18n::lang() ? ' active' : '' ?>"><?= e($langNames[$l]) ?></button>
                </form>
              </li>
            <?php endforeach; ?>
          </ul>
        </li>
        <?php if ($u !== null): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown"><i class="bi bi-person-circle"></i> <?= e($u['user_nm']) ?></a>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?= e(url('/profile')) ?>"><?= e(t('nav.profile')) ?></a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?>
                <button class="dropdown-item"><?= e(t('nav.logout')) ?></button>
              </form>
            </li>
          </ul>
        </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<main class="container-fluid py-3">
  <?php foreach (Session::pullFlash() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
      <?= e($f['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if ($nav['assets']): ?><script src="<?= e(asset('js/assets.js')) ?>"></script><?php endif; ?>
</body>
</html>
