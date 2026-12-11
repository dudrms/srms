<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Repo;
use App\Core\Request;
use App\Core\Response;
use App\Services\SortOrder;
use App\Services\Translations;

final class CodeController extends Controller
{
    private const CODE_RE = '/^[A-Z][A-Z0-9_]{1,29}$/';

    public function groups(): Response
    {
        $rows = Repo::query(
            'SELECT g.group_cd, g.group_nm, g.use_yn, g.sort_no,
                    (SELECT COUNT(*) FROM code c WHERE c.company_cd = g.company_cd AND c.group_cd = g.group_cd) AS item_cnt
               FROM code_group g WHERE g.company_cd = :company_cd ORDER BY g.sort_no, g.group_cd'
        );
        $names = [];
        foreach ($rows as $r) {
            $names[(string)$r['group_cd']] = Translations::get('CODE_GROUP', (string)$r['group_cd']);
        }
        return $this->view('admin/codes/groups', ['rows' => $rows, 'names' => $names, 'nextSort' => SortOrder::next('code_group')]);
    }

    /** 그룹 목록(시트1)과 모든 코드 항목(시트2)을 언어별 이름과 순서·사용 여부까지 Excel(.xlsx)로 내려받는다. */
    public function export(): Response
    {
        $tr = [];
        foreach (Repo::list('translation', []) as $t) {
            if (in_array((string)$t['entity'], ['CODE_GROUP', 'CODE'], true)) {
                $tr[$t['entity'] . '|' . $t['entity_key']][(string)$t['lang']] = (string)$t['text'];
            }
        }
        $groups = Repo::query(
            'SELECT g.group_cd, g.group_nm, g.sort_no, (SELECT COUNT(*) FROM code c WHERE c.company_cd = g.company_cd AND c.group_cd = g.group_cd) AS item_cnt
               FROM code_group g WHERE g.company_cd = :company_cd ORDER BY g.sort_no, g.group_cd'
        );
        $groupLines = [];
        foreach ($groups as $g) {
            $n = $tr['CODE_GROUP|' . $g['group_cd']] ?? [];
            $groupLines[] = [(int)$g['sort_no'], $g['group_cd'], $g['group_nm'], $n['ja'] ?? '', $n['en'] ?? '', $n['zh'] ?? '', (int)$g['item_cnt']];
        }
        $items = Repo::query(
            'SELECT c.group_cd, c.code_cd, c.code_nm, c.sort_no, c.use_yn FROM code c
               JOIN code_group g ON g.company_cd = c.company_cd AND g.group_cd = c.group_cd
              WHERE c.company_cd = :company_cd ORDER BY g.sort_no, g.group_cd, c.sort_no, c.code_cd'
        );
        $itemLines = [];
        foreach ($items as $c) {
            $n = $tr['CODE|' . $c['group_cd'] . ':' . $c['code_cd']] ?? [];
            $itemLines[] = [
                $c['group_cd'], $c['code_cd'], $c['code_nm'], $n['ja'] ?? '', $n['en'] ?? '', $n['zh'] ?? '',
                (int)$c['sort_no'], t((int)$c['use_yn'] === 1 ? 'common.active' : 'common.inactive'),
            ];
        }
        $names = ['한국어'];
        foreach (Translations::LANGS as $l) {
            $names[] = lang_name($l);
        }
        return $this->xlsx('codes', [
            ['name' => t('code.groups'), 'head' => array_merge([t('code.sort'), t('code.group_cd')], $names, [t('code.item_cnt')]), 'rows' => $groupLines],
            ['name' => t('code.items'), 'head' => array_merge([t('code.group_cd'), t('code.code_cd')], $names, [t('code.sort'), t('common.active')]), 'rows' => $itemLines],
        ], 'CODE_EXPORT', count($groupLines) . ' groups, ' . count($itemLines) . ' items');
    }

    /** 그룹 이름(언어별)과 표시 순서를 고친다. 그룹 코드는 바꿀 수 없다. */
    public function updateGroup(string $group): Response
    {
        $g = Repo::find('code_group', ['group_cd' => $group]) ?? $this->abort(404);
        $name = $this->post('group_nm');
        if ($name === '') {
            $this->flash('danger', 'code.err_code');
        } else {
            Repo::update('code_group', ['group_cd' => $group], [
                'group_nm' => mb_substr($name, 0, 100),
                'sort_no' => SortOrder::parse(Request::post('sort_no'), (int)$g['sort_no']),
            ]);
            Translations::save('CODE_GROUP', $group, Translations::collect($_POST));
            Audit::log('CODEGROUP_UPDATE', $group);
            $this->flash('success', 'common.saved');
        }
        return $this->redirect('/admin/codes');
    }

    public function storeGroup(): Response
    {
        $cd = strtoupper($this->post('group_cd'));
        $name = $this->post('group_nm');
        if (preg_match(self::CODE_RE, $cd) !== 1 || $name === '') {
            $this->flash('danger', 'code.err_code');
        } elseif (Repo::find('code_group', ['group_cd' => $cd]) !== null) {
            $this->flash('danger', 'code.err_duplicate');
        } else {
            Repo::insert('code_group', [
                'group_cd' => $cd, 'group_nm' => mb_substr($name, 0, 100), 'use_yn' => 1,
                'sort_no' => SortOrder::parse(Request::post('sort_no'), SortOrder::next('code_group')),
            ]);
            Translations::save('CODE_GROUP', $cd, Translations::collect($_POST));
            Audit::log('CODEGROUP_CREATE', $cd);
            $this->flash('success', 'common.saved');
        }
        return $this->redirect('/admin/codes');
    }

    public function items(string $group): Response
    {
        $g = Repo::find('code_group', ['group_cd' => $group]) ?? $this->abort(404);
        $items = Repo::list('code', ['group_cd' => $group], 'sort_no, code_cd');
        $names = [];
        foreach ($items as $it) {
            $names[(string)$it['code_cd']] = Translations::get('CODE', $group . ':' . $it['code_cd']);
        }
        return $this->view('admin/codes/items', ['group' => $g, 'items' => $items, 'names' => $names]);
    }

    public function storeItem(string $group): Response
    {
        Repo::find('code_group', ['group_cd' => $group]) ?? $this->abort(404);
        $cd = strtoupper($this->post('code_cd'));
        $name = $this->post('code_nm');
        if (preg_match(self::CODE_RE, $cd) !== 1 || $name === '') {
            $this->flash('danger', 'code.err_code');
        } elseif (Repo::find('code', ['group_cd' => $group, 'code_cd' => $cd]) !== null) {
            $this->flash('danger', 'code.err_duplicate');
        } else {
            Repo::insert('code', [
                'group_cd' => $group,
                'code_cd' => $cd,
                'code_nm' => mb_substr($name, 0, 100),
                'sort_no' => $this->intParam($this->post('sort_no', '0')),
                'use_yn' => 1,
            ]);
            Translations::save('CODE', $group . ':' . $cd, Translations::collect($_POST));
            Audit::log('CODE_CREATE', $group . ':' . $cd);
            $this->flash('success', 'common.saved');
        }
        return $this->redirect('/admin/codes/' . rawurlencode($group));
    }

    public function updateItem(string $group, string $code): Response
    {
        $item = Repo::find('code', ['group_cd' => $group, 'code_cd' => $code]) ?? $this->abort(404);
        $name = $this->post('code_nm');
        if ($name === '') {
            $this->flash('danger', 'code.err_code');
        } else {
            Repo::update('code', ['group_cd' => $group, 'code_cd' => $code], [
                'code_nm' => mb_substr($name, 0, 100),
                'sort_no' => $this->intParam($this->post('sort_no', '0')),
                'use_yn' => Request::post('use_yn') === '1' ? 1 : 0,
            ]);
            Translations::save('CODE', $group . ':' . $item['code_cd'], Translations::collect($_POST));
            Audit::log('CODE_UPDATE', $group . ':' . $code);
            $this->flash('success', 'common.saved');
        }
        return $this->redirect('/admin/codes/' . rawurlencode($group));
    }
}
