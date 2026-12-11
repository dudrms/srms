<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Repo;
use App\Core\Request;
use App\Core\Response;
use App\Services\SortOrder;

final class DeptController extends Controller
{
    /** @return list<array<string,mixed>> */
    private function rows(): array
    {
        return Repo::query(
            'SELECT d.dept_id, d.dept_nm, d.is_it, d.use_yn, d.sort_no,
                    (SELECT COUNT(*) FROM user u WHERE u.company_cd = d.company_cd AND u.dept_id = d.dept_id) AS user_cnt,
                    (SELECT COUNT(*) FROM service s WHERE s.company_cd = d.company_cd AND s.biz_dept_id = d.dept_id) AS service_cnt
               FROM dept d WHERE d.company_cd = :company_cd ORDER BY d.sort_no, d.dept_nm, d.dept_id'
        );
    }

    public function index(): Response
    {
        return $this->view('admin/depts/index', ['rows' => $this->rows(), 'nextSort' => SortOrder::next('dept')]);
    }

    /** 부서 목록 전체를 Excel(.xlsx)로 내려받는다. */
    public function export(): Response
    {
        $rows = $this->rows();
        $lines = [];
        foreach ($rows as $r) {
            $lines[] = [
                (int)$r['sort_no'], $r['dept_nm'], (int)$r['is_it'] === 1 ? t('dept.is_it') : '',
                t((int)$r['use_yn'] === 1 ? 'common.active' : 'common.inactive'), (int)$r['user_cnt'], (int)$r['service_cnt'],
            ];
        }
        $head = [t('code.sort'), t('dept.name'), t('dept.is_it'), t('common.active'), t('dept.users'), t('dept.services')];
        return $this->xlsx('depts', [['name' => t('dept.title'), 'head' => $head, 'rows' => $lines]], 'DEPT_EXPORT', (string)count($rows));
    }

    public function store(): Response
    {
        $name = $this->post('dept_nm');
        if ($name === '' || mb_strlen($name) > 100) {
            $this->flash('danger', 'dept.err_name');
            return $this->redirect('/admin/depts');
        }
        Repo::insert('dept', [
            'dept_nm' => $name, 'is_it' => Request::post('is_it') === '1' ? 1 : 0, 'use_yn' => 1,
            'sort_no' => SortOrder::parse(Request::post('sort_no'), SortOrder::next('dept')),
        ]);
        Audit::log('DEPT_CREATE', $name);
        $this->flash('success', 'common.saved');
        return $this->redirect('/admin/depts');
    }

    public function update(string $id): Response
    {
        $dept = Repo::find('dept', ['dept_id' => $this->intParam($id)]) ?? $this->abort(404);
        $name = $this->post('dept_nm');
        if ($name === '' || mb_strlen($name) > 100) {
            $this->flash('danger', 'dept.err_name');
            return $this->redirect('/admin/depts');
        }
        Repo::update('dept', ['dept_id' => $dept['dept_id']], [
            'dept_nm' => $name,
            'is_it' => Request::post('is_it') === '1' ? 1 : 0,
            'use_yn' => Request::post('use_yn') === '1' ? 1 : 0,
            'sort_no' => SortOrder::parse(Request::post('sort_no'), (int)$dept['sort_no']),
        ]);
        Audit::log('DEPT_UPDATE', (string)$dept['dept_id']);
        $this->flash('success', 'common.saved');
        return $this->redirect('/admin/depts');
    }

    public function delete(string $id): Response
    {
        $dept = Repo::find('dept', ['dept_id' => $this->intParam($id)]) ?? $this->abort(404);
        $used = Repo::count('user', ['dept_id' => $dept['dept_id']]) + Repo::count('service', ['biz_dept_id' => $dept['dept_id']])
            + Repo::count('request', ['requester_dept_id' => $dept['dept_id']]);
        if ($used > 0) {
            $this->flash('danger', 'dept.in_use');
        } else {
            Repo::delete('dept', ['dept_id' => $dept['dept_id']]);
            Audit::log('DEPT_DELETE', (string)$dept['dept_nm']);
            $this->flash('success', 'common.deleted');
        }
        return $this->redirect('/admin/depts');
    }
}
