<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\I18n;
use App\Core\Repo;
use App\Core\Request;
use App\Core\Response;
use App\Services\ActorResolver;
use App\Services\AssetExpiry;
use App\Services\RequestService;
use App\Services\Users;

final class UserController extends Controller
{
    /** 검색어(ID/이름/이메일) 조건. @return array{0:string,1:array<string,string>} */
    private function searchCond(string $q): array
    {
        if ($q === '') {
            return ['', []];
        }
        return [' AND (u.login_id LIKE :q OR u.user_nm LIKE :q OR u.email LIKE :q)', ['q' => '%' . $q . '%']];
    }

    public function index(): Response
    {
        $q = trim(Request::get('q'));
        [$cond, $params] = $this->searchCond($q);
        // 요청 목록과 같은 페이지 크기(`LIST_PAGE_SIZE`)로 나누어 보여 준다.
        $size = RequestService::pageSize();
        $total = (int)Repo::queryVal('SELECT COUNT(*) FROM user u WHERE u.company_cd = :company_cd' . $cond, $params);
        $pages = max(1, (int)ceil($total / $size));
        $page = min(max(1, $this->intParam(Request::get('page', '1'))), $pages);
        $rows = Repo::query(
            'SELECT u.user_id, u.login_id, u.user_nm, u.email, u.use_yn, u.lang, u.last_login, d.dept_nm,
                    (SELECT GROUP_CONCAT(ur.role_cd, \',\') FROM user_role ur
                      WHERE ur.company_cd = u.company_cd AND ur.user_id = u.user_id) AS roles
               FROM user u LEFT JOIN dept d ON d.company_cd = u.company_cd AND d.dept_id = u.dept_id
              WHERE u.company_cd = :company_cd' . $cond . ' ORDER BY u.login_id LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size),
            $params
        );
        return $this->view('admin/users/index', [
            'rows' => $rows, 'q' => $q, 'roleMap' => $this->roleMap(),
            'total' => $total, 'page' => $page, 'pages' => $pages, 'size' => $size,
        ]);
    }

    /** 현재 검색 조건에 맞는 전체 사용자(페이지와 무관)를 Excel(.xlsx)로 내려받는다. 비밀번호·인증 정보는 포함하지 않는다. */
    public function export(): Response
    {
        $q = trim(Request::get('q'));
        [$cond, $params] = $this->searchCond($q);
        $rows = Repo::query(
            'SELECT u.login_id, u.user_nm, u.email, u.use_yn, u.lang, u.last_login, d.dept_nm,
                    (SELECT GROUP_CONCAT(ur.role_cd, \',\') FROM user_role ur
                      WHERE ur.company_cd = u.company_cd AND ur.user_id = u.user_id) AS roles
               FROM user u LEFT JOIN dept d ON d.company_cd = u.company_cd AND d.dept_id = u.dept_id
              WHERE u.company_cd = :company_cd' . $cond . ' ORDER BY u.login_id',
            $params
        );
        $roleMap = $this->roleMap();
        $lines = [];
        foreach ($rows as $r) {
            $roles = array_map(static fn(string $rc): string => $roleMap[$rc] ?? $rc, array_filter(explode(',', (string)$r['roles'])));
            $lines[] = [
                $r['login_id'], $r['user_nm'], $r['email'], $r['dept_nm'] ?? '', implode(', ', $roles), lang_name((string)$r['lang']),
                t((int)$r['use_yn'] === 1 ? 'common.active' : 'common.inactive'), fmt_date($r['last_login']),
            ];
        }
        $head = [t('user.login_id'), t('user.name'), t('user.email'), t('user.dept'), t('user.roles'), t('user.lang'), t('user.status'), t('user.last_login')];
        return $this->xlsx('users', [[
            'name' => t('user.export_sheet'), 'head' => $head, 'rows' => $lines, 'widths' => [14, 16, 30, 14, 28, 10, 8, 18],
        ]], 'USER_EXPORT', count($rows) . ($q === '' ? '' : ' q=' . mb_substr($q, 0, 50)));
    }

    public function create(): Response
    {
        return $this->form(null, ['lang' => I18n::defaultLang(), 'roles' => ['REQUESTER']]);
    }

    public function store(): Response
    {
        $old = $this->collect();
        try {
            $newId = Users::create(
                $old['login_id'],
                $old['user_nm'],
                $old['email'],
                $old['dept_id'],
                $old['lang'],
                Request::post('password'),
                $old['roles']
            );
        } catch (\InvalidArgumentException $e) {
            $this->flash('danger', $e->getMessage());
            return $this->form(null, $old);
        }
        Audit::log('USER_CREATE', $old['login_id']);
        $this->flash('success', 'user.created');
        $this->warnDeptRoles($newId);
        return $this->redirect('/admin/users');
    }

    public function edit(string $id): Response
    {
        $user = $this->load($id);
        $roles = array_column(Repo::list('user_role', ['user_id' => $user['user_id']]), 'role_cd');
        return $this->form($user, $user + ['roles' => $roles]);
    }

    public function update(string $id): Response
    {
        $user = $this->load($id);
        $old = $this->collect() + [];
        $old['login_id'] = (string)$user['login_id'];
        $old['use_yn'] = Request::post('use_yn') === '1' ? 1 : 0;
        try {
            Users::validateProfile($old['login_id'], $old['user_nm'], $old['email'], $old['lang']);
            if ($old['dept_id'] !== null && Repo::find('dept', ['dept_id' => $old['dept_id']]) === null) {
                throw new \InvalidArgumentException('user.err_dept');
            }
            $this->guardAdmins($user, $old);
        } catch (\InvalidArgumentException $e) {
            $this->flash('danger', $e->getMessage());
            return $this->form($user, $old);
        }
        Repo::update('user', ['user_id' => $user['user_id']], [
            'user_nm' => $old['user_nm'],
            'email' => $old['email'],
            'dept_id' => $old['dept_id'],
            'lang' => $old['lang'],
            'use_yn' => $old['use_yn'],
        ]);
        Users::setRoles((int)$user['user_id'], $old['roles']);
        Audit::log('USER_UPDATE', (string)$user['login_id']);
        $this->flash('success', 'user.updated');
        $this->warnDeptRoles((int)$user['user_id']);
        if ((int)$user['use_yn'] === 1 && (int)$old['use_yn'] === 0) {
            $owned = AssetExpiry::ownedBy((int)$user['user_id']);
            if (array_sum($owned) > 0) {
                $this->flash('warning', 'user.asset_owner_warn', ['server' => $owned['server'], 'software' => $owned['software'], 'cert' => $owned['cert']]);
            }
        }
        return $this->redirect('/admin/users');
    }

    /** 프로세스에서 요청자 부서의 롤 로 쓰는 롤을 같은 부서에서 2명 이상이 가지면 알린다(부서당 1명 원칙). */
    private function warnDeptRoles(int $userId): void
    {
        foreach (ActorResolver::deptRoleDuplicates($userId) as $d) {
            $role = Repo::find('role', ['role_cd' => $d['role']]);
            $dept = Repo::find('dept', ['dept_id' => $d['dept_id']]);
            $this->flash('warning', 'user.dept_role_dup', [
                'role' => master_name('ROLE', $d['role'], (string)($role['role_nm'] ?? $d['role'])),
                'dept' => (string)($dept['dept_nm'] ?? '-'), 'n' => $d['n'],
            ]);
        }
    }

    public function resetPassword(string $id): Response
    {
        $user = $this->load($id);
        $pw = Request::post('password');
        if (($err = Auth::passwordError($pw, (string)$user['login_id'])) !== null) {
            $this->flash('danger', $err);
        } else {
            Repo::update('user', ['user_id' => $user['user_id']], ['pw_hash' => Auth::hashPassword($pw)]);
            Repo::delete('login_fail', ['login_id' => $user['login_id']]);
            Audit::log('PASSWORD_RESET', (string)$user['login_id']);
            $this->flash('success', 'user.pw_reset');
        }
        return $this->redirect('/admin/users/' . (int)$user['user_id'] . '/edit');
    }

    /** @return array<string,mixed> */
    private function load(string $id): array
    {
        $user = Repo::find('user', ['user_id' => $this->intParam($id)]);
        return $user ?? $this->abort(404);
    }

    /** @return array<string,mixed> */
    private function collect(): array
    {
        $dept = $this->intParam(Request::post('dept_id'));
        return [
            'login_id' => $this->post('login_id'),
            'user_nm' => $this->post('user_nm'),
            'email' => $this->post('email'),
            'dept_id' => $dept > 0 ? $dept : null,
            'lang' => $this->post('lang', 'ko'),
            'roles' => Request::postList('roles'),
            'use_yn' => 1,
        ];
    }

    /** 자기 자신 비활성/관리자 롤 제거 및 마지막 관리자 소실을 막는다. */
    private function guardAdmins(array $user, array $new): void
    {
        $wasAdmin = (int)$user['use_yn'] === 1 && Repo::find('user_role', ['user_id' => $user['user_id'], 'role_cd' => 'SYS_ADMIN']) !== null;
        $stillAdmin = (int)$new['use_yn'] === 1 && in_array('SYS_ADMIN', $new['roles'], true);
        if (!$wasAdmin || $stillAdmin) {
            return;
        }
        if ((int)$user['user_id'] === (int)Auth::user()['user_id']) {
            throw new \InvalidArgumentException('user.err_self');
        }
        $others = (int)Repo::queryVal(
            'SELECT COUNT(*) FROM user u JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
              WHERE u.company_cd = :company_cd AND u.use_yn = 1 AND ur.role_cd = \'SYS_ADMIN\' AND u.user_id <> :id',
            ['id' => $user['user_id']]
        );
        if ($others === 0) {
            throw new \InvalidArgumentException('user.err_last_admin');
        }
    }

    private function form(?array $user, array $old): Response
    {
        return $this->view('admin/users/form', [
            'user' => $user,
            'old' => $old,
            'depts' => Repo::list('dept', ['use_yn' => 1], 'sort_no, dept_nm'),
            'roleMap' => $this->roleMap(),
            'langs' => I18n::enabled(),
        ]);
    }

    /** @return array<string,string> 롤코드 => 표시명 */
    private function roleMap(): array
    {
        $m = [];
        foreach (Repo::list('role', [], 'sort_no, role_cd') as $r) {
            $m[(string)$r['role_cd']] = master_name('ROLE', (string)$r['role_cd'], (string)$r['role_nm']);
        }
        return $m;
    }
}
