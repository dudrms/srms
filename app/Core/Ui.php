<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\AssetExpiry;
use App\Services\AssetSchema;
use App\Services\AssetService;

/** 자원관리 화면의 폼·표시 조각(HTML 문자열). 모든 값은 여기서 이스케이프한다. */
final class Ui
{
    public static function filterAttrs(): string
    {
        return ' data-filter data-filter-short="' . e(t('common.search')) . '" data-filter-ph="' . e(t('common.filter_ph')) . '" data-filter-empty="' . e(t('common.empty')) . '"';
    }

    /** @param array<int|string,string> $options 값 => 이름 */
    public static function options(array $options, string $current, string $blank = ''): string
    {
        $h = $blank === '' ? '' : '<option value="">' . e($blank) . '</option>';
        foreach ($options as $v => $name) {
            $h .= '<option value="' . e((string)$v) . '"' . ((string)$v === $current ? ' selected' : '') . '>' . e($name) . '</option>';
        }
        return $h;
    }

    /** @param array<string,mixed> $ctx users(list), depts(list), sw(id=>name), hosts(id=>name) */
    public static function field(array $f, mixed $val, array $ctx): string
    {
        $k = (string)$f['k'];
        $id = 'f_' . $k;
        $label = e(AssetSchema::label($f));
        $show = isset($f['show']) ? ' data-show="' . e((string)$f['show']) . '"' : '';
        $v = $val === null ? '' : (string)$val;
        $open = '<div class="col-md-' . (int)($f['w'] ?? 4) . '"' . $show . '>';
        $lab = '<label class="form-label' . (!empty($f['req']) ? ' required' : '') . '" for="' . $id . '">' . $label . '</label>';
        $req = !empty($f['req']) ? ' required' : '';
        switch ($f['t']) {
            case 'b':
                $perp = ['maint_perpetual' => 'maint_to', 'perpetual' => 'valid_to'][$k] ?? null;
                return $open . '<div class="form-check form-switch mt-md-4 pt-md-2"><input class="form-check-input" type="checkbox" role="switch" id="' . $id . '" name="' . $k . '" value="1"'
                    . ($perp === null ? '' : ' data-perp-for="' . $perp . '"') . ((int)$val === 1 ? ' checked' : '') . '><label class="form-check-label" for="' . $id . '">' . $label . '</label></div></div>';
            case 'a':
                return $open . $lab . '<textarea class="form-control" id="' . $id . '" name="' . $k . '" rows="' . (int)($f['rows'] ?? 3) . '" maxlength="' . (int)($f['max'] ?? 2000) . '">' . e($v) . '</textarea></div>';
            case 'i':
                return $open . $lab . '<input class="form-control" type="number" min="0" step="1" id="' . $id . '" name="' . $k . '" value="' . e($v) . '"' . $req . '></div>';
            case 'd':
                return $open . $lab . '<input class="form-control" type="number" min="0" step="0.01" id="' . $id . '" name="' . $k . '" value="' . e($v) . '"' . $req . '></div>';
            case 'dt':
                return $open . $lab . '<input class="form-control" type="date" id="' . $id . '" name="' . $k . '" value="' . e($v) . '"' . $req . '></div>';
            case 'c':
                $opts = AssetService::codeOptions((string)$f['g'], $v);
                return $open . $lab . '<select class="form-select" id="' . $id . '" name="' . $k . '"' . $req . '>' . self::options($opts, $v, !empty($f['req']) ? '' : t('common.none')) . '</select></div>';
            case 'u':
                $users = array_values(array_filter((array)($ctx['users'] ?? []), static fn(array $u): bool => (int)$u['use_yn'] === 1 || (string)$u['user_id'] === $v));
                return $open . $lab . '<select class="form-select" id="' . $id . '" name="' . $k . '"' . self::filterAttrs() . '><option value="">' . e(t('common.none')) . '</option>'
                    . user_options($users, $v === '' ? null : (int)$v) . '</select></div>';
            case 'p':
                $depts = [];
                foreach ((array)($ctx['depts'] ?? []) as $d) {
                    if ((int)$d['use_yn'] === 1 || (string)$d['dept_id'] === $v) {
                        $depts[(int)$d['dept_id']] = (string)$d['dept_nm'];
                    }
                }
                return $open . $lab . '<select class="form-select" id="' . $id . '" name="' . $k . '"><option value="">' . e(t('common.none')) . '</option>' . self::options($depts, $v) . '</select></div>';
            case 'sw':
                return $open . $lab . '<select class="form-select" id="' . $id . '" name="' . $k . '"' . $req . self::filterAttrs() . '><option value="">' . e(t('common.select')) . '</option>'
                    . self::options((array)($ctx['sw'] ?? []), $v) . '</select></div>';
            case 'host':
                return $open . $lab . '<select class="form-select" id="' . $id . '" name="' . $k . '"' . self::filterAttrs() . '><option value="">' . e(t('common.none')) . '</option>'
                    . self::options((array)($ctx['hosts'] ?? []), $v) . '</select></div>';
            default:
                return $open . $lab . '<input class="form-control" type="text" id="' . $id . '" name="' . $k . '" value="' . e($v) . '" maxlength="' . (int)($f['max'] ?? 200) . '"' . $req . '></div>';
        }
    }

    /** 스키마의 모든 섹션을 폼 입력으로 그린다. @param array<string,mixed> $values @param array<string,mixed> $ctx */
    public static function formSections(string $entity, array $values, array $ctx): string
    {
        $e = AssetSchema::entity($entity);
        $h = '';
        foreach ($e['sections'] as $sec) {
            $h .= '<fieldset class="asset-sec mb-3"><legend class="asset-legend">' . e(t('asset.sec.' . $sec)) . '</legend><div class="row g-2">';
            foreach ($e['fields'] as $f) {
                if ($f['sec'] === $sec) {
                    $h .= self::field($f, $values[$f['k']] ?? null, $ctx);
                }
            }
            $h .= '</div></fieldset>';
        }
        return $h;
    }

    // ------------------------------------------------------------ 표시

    public static function badge(string $text, string $tone = 'secondary'): string
    {
        return '<span class="badge text-bg-' . e($tone) . '">' . e($text) . '</span>';
    }

    /** 만료일 + D-day 배지. $perpetual 이면 `무기한`. */
    public static function due(?string $date, bool $perpetual = false, ?string $today = null): string
    {
        if ($perpetual) {
            return self::badge(t('asset.perpetual'));
        }
        if ($date === null || $date === '') {
            return '';
        }
        $days = (int)round((strtotime($date) - strtotime($today ?? date('Y-m-d'))) / 86400);
        $txt = $days < 0 ? t('asset.expired') : ($days === 0 ? t('asset.d_day') : 'D-' . $days);
        return e(fmt_date($date)) . ' ' . self::badge($txt, AssetExpiry::tone($days));
    }

    /** 상태/중요도 배지 */
    public static function status(?string $cd): string
    {
        if ($cd === null || $cd === '') {
            return '';
        }
        $tone = ['PLANNED' => 'info', 'ACTIVE' => 'success', 'IDLE' => 'secondary', 'RETIRING' => 'warning', 'RETIRED' => 'dark'][$cd] ?? 'secondary';
        return self::badge(AssetService::codeName('ASSET_STATUS', $cd), $tone === 'dark' ? 'secondary' : $tone);
    }

    public static function crit(?string $cd): string
    {
        if ($cd === null || $cd === '') {
            return '';
        }
        $tone = ['HIGH' => 'danger', 'MID' => 'warning', 'LOW' => 'secondary'][$cd] ?? 'secondary';
        return self::badge(AssetService::codeName('ASSET_CRIT', $cd), $tone);
    }

    /**
     * 필드 값을 표시용 HTML 로 바꾼다.
     * @param array<string,mixed> $row @param array<string,mixed> $maps users(id=>name), depts(id=>name), sw(id=>name), hosts(id=>name)
     */
    public static function display(array $f, array $row, array $maps, string $path = ''): string
    {
        $k = (string)$f['k'];
        $v = $row[$k] ?? null;
        if ($v === null || $v === '') {
            return $f['t'] === 'b' ? e((int)$v === 1 ? t('asset.yes') : t('asset.no')) : '<span class="text-muted">-</span>';
        }
        switch ($f['t']) {
            case 'a':
                return nl2br(e((string)$v), false);
            case 'dt':
                if (isset($f['exp'])) {
                    $perp = ($k === 'maint_to' && (int)($row['maint_perpetual'] ?? 0) === 1) || ($k === 'valid_to' && (int)($row['perpetual'] ?? 0) === 1);
                    return self::due((string)$v, $perp);
                }
                return e(fmt_date((string)$v));
            case 'c':
                if ($k === 'status_cd') {
                    return self::status((string)$v);
                }
                if ($k === 'crit_cd') {
                    return self::crit((string)$v);
                }
                return e(AssetService::codeName((string)$f['g'], (string)$v));
            case 'u':
                return e((string)($maps['users'][(int)$v] ?? $v));
            case 'p':
                return e((string)($maps['depts'][(int)$v] ?? $v));
            case 'b':
                return e((int)$v === 1 ? t('asset.yes') : t('asset.no'));
            case 'sw':
                return '<a href="' . e(url('/resources/software/' . (int)$v)) . '">' . e((string)($maps['sw'][(int)$v] ?? $v)) . '</a>';
            case 'host':
                return '<a href="' . e(url('/resources/servers/' . (int)$v)) . '">' . e((string)($maps['hosts'][(int)$v] ?? $v)) . '</a>';
            case 'i':
            case 'd':
                return e(rtrim(rtrim(number_format((float)$v, 2, '.', ','), '0'), '.'));
            default:
                if ($k === 'repo_url' && preg_match('~^https?://~i', (string)$v) === 1) {
                    return '<a href="' . e((string)$v) . '" target="_blank" rel="noopener noreferrer">' . e((string)$v) . '</a>';
                }
                return e((string)$v);
        }
    }

    /** 상세 화면: 값이 있는 필드만 섹션별 표로 보여 준다(가상 서버에서 의미 없는 항목은 숨김). */
    public static function detailSections(string $entity, array $row, array $maps): string
    {
        $e = AssetSchema::entity($entity);
        $virtual = ($row['form_cd'] ?? '') === 'VIRTUAL';
        $cloud = ($row['location_cd'] ?? '') === 'CLOUD';
        $h = '';
        foreach ($e['sections'] as $sec) {
            $cells = '';
            foreach ($e['fields'] as $f) {
                if ($f['sec'] !== $sec) {
                    continue;
                }
                $show = (string)($f['show'] ?? '');
                if (($show === 'physical' && $virtual) || ($show === 'virtual' && !$virtual) || ($show === 'cloud' && !$cloud)
                    || ($show === 'onprem_physical' && ($virtual || $cloud)) || ($show === 'onprem_virtual' && (!$virtual || $cloud))) {
                    continue;
                }
                $val = $row[$f['k']] ?? null;
                if ($f['t'] !== 'b' && ($val === null || $val === '')) {
                    continue;
                }
                if ($f['t'] === 'b' && (int)$val !== 1 && !in_array($f['k'], ['use_yn'], true)) {
                    continue;
                }
                $cells .= '<div class="col-md-' . ($f['t'] === 'a' ? 12 : 4) . '"><div class="asset-k">' . e(AssetSchema::label($f)) . '</div><div class="asset-v">'
                    . self::display($f, $row, $maps) . '</div></div>';
            }
            if ($cells !== '') {
                $h .= '<div class="card mb-3"><div class="card-header">' . e(t('asset.sec.' . $sec)) . '</div><div class="card-body"><div class="row g-3">' . $cells . '</div></div></div>';
            }
        }
        return $h;
    }

    // ------------------------------------------------------------ 매핑/행 입력

    /**
     * 선택해서 추가하는 N:M 매핑 입력. 서버 쪽은 `name[id][필드]` 로 받는다.
     * @param array<int,string> $options id => 표시 이름
     * @param array<int,array<string,string>> $selected id => 부가 필드 값
     * @param list<array{k:string,l:string,w?:string}> $extras
     */
    public static function picker(string $name, string $label, array $options, array $selected, array $extras = []): string
    {
        $row = static function (string $id, string $text, array $vals) use ($name, $extras): string {
            $h = '<tr data-id="' . e($id) . '"><td><span data-pick-label>' . e($text) . '</span><input type="hidden" name="' . e($name) . '[' . e($id) . '][on]" value="1"></td>';
            foreach ($extras as $x) {
                $h .= '<td><input class="form-control form-control-sm" style="width:' . e($x['w'] ?? '10rem') . '" name="' . e($name) . '[' . e($id) . '][' . e($x['k']) . ']" value="'
                    . e($vals[$x['k']] ?? '') . '" placeholder="' . e(t($x['l'])) . '" aria-label="' . e(t($x['l'])) . '"></td>';
            }
            return $h . '<td><button type="button" class="btn btn-sm btn-outline-danger" data-pick-del aria-label="' . e(t('common.delete')) . '"><i class="bi bi-x-lg"></i></button></td></tr>';
        };
        $h = '<div class="col-12" data-pick="' . e($name) . '"><label class="form-label">' . e($label) . '</label>'
            . '<div class="input-group input-group-sm mb-2 asset-pick-bar"><select class="form-select form-select-sm" data-pick-sel' . self::filterAttrs() . '><option value="">' . e(t('common.select')) . '</option>'
            . self::options($options, '') . '</select><button type="button" class="btn btn-outline-primary" data-pick-add><i class="bi bi-plus-lg"></i> ' . e(t('common.add')) . '</button></div>'
            . '<table class="table table-sm align-middle w-auto mb-0"><tbody data-pick-rows>';
        foreach ($selected as $id => $vals) {
            $h .= $row((string)$id, (string)($options[$id] ?? $id), $vals);
        }
        return $h . '</tbody></table><template data-pick-tpl>' . $row('__ID__', '', []) . '</template></div>';
    }

    /**
     * 행 추가형 입력(IP, 추가 사양, 계정, 도메인). 서버 쪽은 `name[i][열]` 로 받는다.
     * @param list<array<string,mixed>> $rows 기존 값
     * @param list<array{k:string,t:string,l:string,w?:string,g?:string}> $cols t: s 텍스트, dt 날짜, c 공통코드(g), u 사용자
     * @param array<string,mixed> $ctx
     */
    public static function rows(string $name, string $label, array $rows, array $cols, array $ctx = []): string
    {
        $cell = static function (string $i, array $c, string $val) use ($name, $ctx): string {
            $n = e($name) . '[' . $i . '][' . e($c['k']) . ']';
            $w = e($c['w'] ?? '10rem');
            $aria = ' aria-label="' . e(t($c['l'])) . '"';
            if ($c['t'] === 'c') {
                return '<td><select class="form-select form-select-sm" style="width:' . $w . '" name="' . $n . '"' . $aria . '>'
                    . self::options(AssetService::codeOptions((string)$c['g'], $val), $val, t('common.none')) . '</select></td>';
            }
            if ($c['t'] === 'u') {
                $users = array_values(array_filter((array)($ctx['users'] ?? []), static fn(array $u): bool => (int)$u['use_yn'] === 1 || (string)$u['user_id'] === $val));
                return '<td><select class="form-select form-select-sm" style="width:' . $w . '" name="' . $n . '"' . $aria . '><option value="">' . e(t('common.none')) . '</option>'
                    . user_options($users, $val === '' ? null : (int)$val) . '</select></td>';
            }
            return '<td><input class="form-control form-control-sm" style="width:' . $w . '" type="' . ($c['t'] === 'dt' ? 'date' : 'text') . '" name="' . $n . '" value="' . e($val) . '"' . $aria . '></td>';
        };
        $tr = static function (string $i, array $vals) use ($cols, $cell): string {
            $h = '<tr>';
            foreach ($cols as $c) {
                $h .= $cell($i, $c, (string)($vals[$c['k']] ?? ''));
            }
            return $h . '<td><button type="button" class="btn btn-sm btn-outline-danger" data-rows-del aria-label="' . e(t('common.delete')) . '"><i class="bi bi-x-lg"></i></button></td></tr>';
        };
        $h = '<div class="col-12" data-rows="' . e($name) . '"><label class="form-label">' . e($label) . '</label><div class="table-responsive"><table class="table table-sm align-middle w-auto mb-1"><thead><tr>';
        foreach ($cols as $c) {
            $h .= '<th class="small fw-normal text-muted">' . e(t($c['l'])) . '</th>';
        }
        $h .= '<th></th></tr></thead><tbody data-rows-body>';
        foreach (array_values($rows) as $i => $vals) {
            $h .= $tr((string)$i, $vals);
        }
        return $h . '</tbody></table></div><button type="button" class="btn btn-sm btn-outline-secondary" data-rows-add><i class="bi bi-plus-lg"></i> ' . e(t('asset.add_row')) . '</button>'
            . '<template data-rows-tpl>' . $tr('__I__', []) . '</template></div>';
    }

    /** 목록 페이지 이동. @param array<string,string> $params 현재 검색 조건 */
    public static function pager(string $path, array $params, int $page, int $pages): string
    {
        if ($pages <= 1) {
            return '';
        }
        $href = static fn(int $p): string => e(url($path) . '?' . http_build_query(array_filter(array_merge($params, ['page' => $p]), static fn($v): bool => $v !== '' && $v !== null)));
        $link = static fn(string $text, ?int $p, bool $active = false): string => '<li class="page-item' . ($p === null ? ' disabled' : '') . ($active ? ' active' : '') . '">'
            . ($p === null ? '<span class="page-link">' . $text . '</span>' : '<a class="page-link" href="' . $href($p) . '">' . $text . '</a>') . '</li>';
        $nums = array_unique(array_merge([1], range(max(1, $page - 2), min($pages, $page + 2)), [$pages]));
        sort($nums);
        $h = '<nav><ul class="pagination pagination-sm flex-wrap">' . $link('&lsaquo; ' . e(t('common.page_prev')), $page > 1 ? $page - 1 : null);
        $last = 0;
        foreach ($nums as $i) {
            if ($last > 0 && $i > $last + 1) {
                $h .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
            }
            $h .= $link((string)$i, $i, $i === $page);
            $last = $i;
        }
        return $h . $link(e(t('common.page_next')) . ' &rsaquo;', $page < $pages ? $page + 1 : null) . '</ul></nav>';
    }
}
