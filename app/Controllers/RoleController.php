<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Repo;
use App\Core\Request;
use App\Core\Response;
use App\Services\Seeder;
use App\Services\SortOrder;
use App\Services\Translations;

final class RoleController extends Controller
{
    private const LOCKED = 'SYS_ADMIN';

    /** @return array{roles:list<array>,granted:array<string,array<string,bool>>,names:array<string,array<string,string>>,used:array<string,int>} */
    private function load(): array
    {
        $roles = Repo::list('role', [], 'sort_no, role_cd');
        $granted = [];
        foreach (Repo::list('role_permission') as $rp) {
            $granted[(string)$rp['role_cd']][(string)$rp['perm_cd']] = true;
        }
        $names = [];
        $used = [];
        foreach ($roles as $r) {
            $cd = (string)$r['role_cd'];
            $names[$cd] = ['ko' => (string)$r['role_nm']] + Translations::get('ROLE', $cd);
            $used[$cd] = Repo::count('user_role', ['role_cd' => $cd]);
        }
        return ['roles' => $roles, 'granted' => $granted, 'names' => $names, 'used' => $used];
    }

    /** @return array<string,int> 권한 => 그 권한을 가진 활성 사용자 수(시스템관리자 포함) */
    private function permUsers(): array
    {
        $permUsers = [];
        foreach (array_keys(Seeder::PERMISSIONS) as $p) {
            $permUsers[$p] = (int)Repo::queryVal(
                'SELECT COUNT(DISTINCT u.user_id) FROM user u JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
                  WHERE u.company_cd = :company_cd AND u.use_yn = 1 AND (ur.role_cd = :adm OR EXISTS (
                        SELECT 1 FROM role_permission rp WHERE rp.company_cd = ur.company_cd AND rp.role_cd = ur.role_cd AND rp.perm_cd = :p))',
                ['adm' => self::LOCKED, 'p' => $p]
            );
        }
        return $permUsers;
    }

    public function index(): Response
    {
        $d = $this->load();
        return $this->view('admin/roles/index', [
            'roles' => $d['roles'],
            'perms' => array_keys(Seeder::PERMISSIONS),
            'granted' => $d['granted'],
            'names' => $d['names'],
            'used' => $d['used'],
            'permUsers' => $this->permUsers(),
            'nextSort' => SortOrder::next('role'),
            'locked' => self::LOCKED,
            'systemRoles' => array_keys(Seeder::ROLES),
        ]);
    }

    /** 롤 목록(시트1)과 롤별 권한 표(시트2)를 Excel(.xlsx)로 내려받는다. */
    public function export(): Response
    {
        $d = $this->load();
        $perms = array_keys(Seeder::PERMISSIONS);
        $roleLines = [];
        foreach ($d['roles'] as $r) {
            $cd = (string)$r['role_cd'];
            $n = $d['names'][$cd];
            $roleLines[] = [(int)$r['sort_no'], $cd, $n['ko'] ?? '', $n['ja'] ?? '', $n['en'] ?? '', $n['zh'] ?? '', $d['used'][$cd] ?? 0];
        }
        $roleHead = [t('code.sort'), t('role.code'), '한국어'];
        foreach (Translations::LANGS as $l) {
            $roleHead[] = lang_name($l);
        }
        $roleHead[] = t('role.users');

        $permUsers = $this->permUsers();
        $matrixHead = [t('role.permission'), t('export.perm_code'), t('export.perm_desc')];
        foreach ($d['roles'] as $r) {
            $matrixHead[] = master_name('ROLE', (string)$r['role_cd'], (string)$r['role_nm']) . ' (' . $r['role_cd'] . ')';
        }
        $matrixHead[] = t('export.perm_users');
        $matrix = [];
        foreach ($perms as $p) {
            $line = [t('perm.' . $p), $p, t('permdesc.' . $p)];
            foreach ($d['roles'] as $r) {
                $cd = (string)$r['role_cd'];
                $line[] = $cd === self::LOCKED || !empty($d['granted'][$cd][$p]) ? 'O' : '';
            }
            $line[] = $permUsers[$p] ?? 0;
            $matrix[] = $line;
        }
        return $this->xlsx('roles', [
            ['name' => t('role.names'), 'head' => $roleHead, 'rows' => $roleLines],
            ['name' => t('role.perm_matrix'), 'head' => $matrixHead, 'rows' => $matrix],
        ], 'ROLE_EXPORT', count($roleLines) . ' roles');
    }

    public function save(): Response
    {
        $perms = array_keys(Seeder::PERMISSIONS);
        $post = $_POST['perm'] ?? [];
        $names = $_POST['name'] ?? [];
        $sorts = is_array($_POST['sort'] ?? null) ? $_POST['sort'] : [];
        foreach (Repo::list('role') as $r) {
            $cd = (string)$r['role_cd'];
            Repo::update('role', ['role_cd' => $cd], ['sort_no' => SortOrder::parse($sorts[$cd] ?? '', (int)$r['sort_no'])]);
            $nm = is_array($names[$cd] ?? null) ? $names[$cd] : [];
            $ko = trim((string)($nm['ko'] ?? ''));
            if ($ko !== '') {
                Repo::update('role', ['role_cd' => $cd], ['role_nm' => mb_substr($ko, 0, 100)]);
            }
            $tr = [];
            foreach (Translations::LANGS as $lang) {
                $tr[$lang] = mb_substr((string)($nm[$lang] ?? ''), 0, 100);
            }
            Translations::save('ROLE', $cd, $tr);
            if ($cd === self::LOCKED) {
                continue;
            }
            $checked = is_array($post[$cd] ?? null) ? array_keys($post[$cd]) : [];
            Repo::delete('role_permission', ['role_cd' => $cd]);
            foreach (array_intersect($perms, array_map('strval', $checked)) as $p) {
                Repo::insert('role_permission', ['role_cd' => $cd, 'perm_cd' => $p]);
            }
        }
        Audit::log('ROLE_PERMISSION_SAVE');
        $this->flash('success', 'role.saved');
        return $this->redirect('/admin/roles');
    }

    public function store(): Response
    {
        $cd = strtoupper($this->post('role_cd'));
        $name = $this->post('role_nm');
        if (preg_match('/^[A-Z][A-Z0-9_]{1,29}$/', $cd) !== 1 || $name === '') {
            $this->flash('danger', 'role.err_code');
        } elseif (Repo::find('role', ['role_cd' => $cd]) !== null) {
            $this->flash('danger', 'role.err_duplicate');
        } else {
            Repo::insert('role', [
                'role_cd' => $cd, 'role_nm' => mb_substr($name, 0, 100),
                'sort_no' => SortOrder::parse(Request::post('sort_no'), SortOrder::next('role')),
            ]);
            Audit::log('ROLE_CREATE', $cd);
            $this->flash('success', 'common.saved');
        }
        return $this->redirect('/admin/roles');
    }

    public function delete(string $code): Response
    {
        $role = Repo::find('role', ['role_cd' => $code]) ?? $this->abort(404);
        if (array_key_exists($code, Seeder::ROLES) || Repo::count('user_role', ['role_cd' => $code]) > 0) {
            $this->flash('danger', 'role.in_use');
        } elseif (Repo::count('process_step', ['actor_value' => $code]) > 0 || Repo::count('process_step_cc', ['cc_value' => $code, 'cc_type' => 'ROLE']) > 0) {
            $this->flash('danger', 'role.in_process');
        } else {
            Repo::delete('role_permission', ['role_cd' => $code]);
            Repo::delete('role', ['role_cd' => $code]);
            Translations::remove('ROLE', $code);
            Audit::log('ROLE_DELETE', (string)$role['role_cd']);
            $this->flash('success', 'common.deleted');
        }
        return $this->redirect('/admin/roles');
    }
}
