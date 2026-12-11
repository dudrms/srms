<?php
declare(strict_types=1);

use App\Core\Db;
use App\Core\Env;
use App\Core\Repo;
use App\Core\Scope;
use App\Services\ActorResolver;
use App\Services\DashboardService;
use App\Services\DelegateService as DG;
use App\Services\Doctor;
use App\Services\RequestService as RS;
use App\Services\SplitService as SP;
use App\Services\StuckCheck;
use App\Services\Users;
use App\Services\WorkflowService as WF;
use App\Services\WorklogService as WL;

/** 현업 전산담당이 다른 부서로 옮겨 합의 단계(3단계, 주관부서 현업 전산담당)를 처리할 사람이 없어진 요청. */
function dg_stuck(array $w): int
{
    $rid = live($w);
    WF::act($rid, $w['owner'], 'PASS', '');
    eq(3, (int)rrow($rid)['current_step_no']);
    Repo::update('user', ['user_id' => $w['bizit']], ['dept_id' => $w['oth']]);
    return $rid;
}

// ======================================================================= 요청 부서 기록

test('요청 부서: 최초 제출 시 부서를 기록하고 이후 부서가 바뀌어도 그대로(재제출 포함), 처리자 판정은 현재 부서', function () {
    $w = rw();
    $rid = mk_req($w);
    eq(null, rrow($rid)['requester_dept_id'], '임시저장은 비어 있다');
    WF::submit($rid, $w['req']);
    eq($w['biz'], (int)rrow($rid)['requester_dept_id'], '제출 시점의 부서');

    Repo::update('user', ['user_id' => $w['req']], ['dept_id' => $w['oth']]);
    eq($w['biz'], (int)rrow($rid)['requester_dept_id'], '사용자 부서 이동 후에도 그대로');
    eq($w['oth'], ActorResolver::deptIdOf($w['req']), '현재 부서는 따로 바뀐다');

    eq('RETURNED', WF::act($rid, $w['owner'], 'REJECT', '보완하세요'));
    WF::submit($rid, $w['req']);
    eq($w['biz'], (int)rrow($rid)['requester_dept_id'], '보완 후 재제출해도 바뀌지 않는다');

    $row = list_of($w['req'], 'mine')['rows'][0];
    eq('Biz', $row['req_dept_nm'], '목록은 제출 당시 부서를 보여 준다');
    eq(1, (int)$row['req_dept_use']);
    Repo::update('dept', ['dept_id' => $w['biz']], ['use_yn' => 0]);
    eq(0, (int)list_of($w['req'], 'mine')['rows'][0]['req_dept_use'], '미사용 부서도 이름이 남는다');

    as_user('req');
    $list = http('GET', '/requests?scope=mine')->body;
    ok(str_contains($list, 'Biz (' . e(t('common.inactive')) . ')'), '목록에 미사용 표시');
    $show = http('GET', '/requests/' . $rid)->body;
    ok(str_contains($show, e(t('request.req_dept'))) && str_contains($show, 'Biz'), '상세에 요청 부서');
});

test('요청 부서: 작업일지와 분할 요청에도 기록되고, 요청자를 바꾼 경우에만 갱신', function () {
    $w = rw();
    $log = WL::save(null, $w['owner'], wl_in($w));
    eq($w['biz'], (int)rrow($log)['requester_dept_id'], '작업일지는 요청자의 부서');
    Repo::update('user', ['user_id' => $w['req']], ['dept_id' => $w['oth']]);
    WL::save($log, $w['owner'], wl_in($w, ['title' => '제목만 수정']));
    eq($w['biz'], (int)rrow($log)['requester_dept_id'], '요청자를 그대로 두면 유지');
    WL::save($log, $w['owner'], wl_in($w, ['requester_id' => (string)$w['other']]));
    eq($w['oth'], (int)rrow($log)['requester_dept_id'], '요청자를 바꾸면 새 요청자의 부서');

    $w2 = rw();
    $rid = live($w2);
    Repo::update('user', ['user_id' => $w2['req']], ['dept_id' => $w2['oth']]);
    $child = SP::split($rid, $w2['owner'], sp_in($w2));
    eq($w2['biz'], (int)rrow($child)['requester_dept_id'], '분할한 새 요청은 원본의 값을 상속');
});

test('migration 014: 제출된 기존 요청은 요청자의 현재 부서로 채우고 임시저장은 비워 둔다(멱등)', function () {
    $w = rw();
    $a = live($w);
    $b = mk_req($w);
    $log = WL::save(null, $w['owner'], wl_in($w));
    Repo::update('request', ['request_id' => $a], ['requester_dept_id' => null]);
    Repo::update('request', ['request_id' => $log], ['requester_dept_id' => null]);
    $sql = (string)preg_replace('/^(ALTER TABLE|CREATE INDEX).*$/m', '', (string)file_get_contents(APP_ROOT . '/database/migrations/014_request_dept.sql'));
    Db::pdo()->exec($sql);
    eq($w['biz'], (int)rrow($a)['requester_dept_id']);
    eq($w['biz'], (int)rrow($log)['requester_dept_id']);
    eq(null, rrow($b)['requester_dept_id'], '임시저장은 비워 둠');
    Repo::update('user', ['user_id' => $w['req']], ['dept_id' => $w['oth']]);
    Db::pdo()->exec($sql);
    eq($w['biz'], (int)rrow($a)['requester_dept_id'], '이미 값이 있으면 다시 실행해도 변하지 않음');
});

test('부서 관리: 요청이 참조하는 부서는 삭제할 수 없고, 안내 문구가 보인다', function () {
    $w = rw();
    $old = Repo::insert('dept', ['dept_nm' => 'OldDept', 'is_it' => 0, 'use_yn' => 0]);
    $rid = live($w);
    Repo::update('request', ['request_id' => $rid], ['requester_dept_id' => $old]);
    as_admin();
    http('POST', '/admin/depts/' . $old . '/delete');
    ok(Repo::find('dept', ['dept_id' => $old]) !== null, '요청이 참조하면 삭제되지 않는다');
    eq(t('dept.in_use'), last_flash());
    ok(str_contains(http('GET', '/admin/depts')->body, e(t('dept.reorg_hint'))), '조직 개편 안내');
    Repo::update('request', ['request_id' => $rid], ['requester_dept_id' => null]);
    http('POST', '/admin/depts/' . $old . '/delete');
    eq(null, Repo::find('dept', ['dept_id' => $old]), '참조가 없으면 삭제');
});

// ======================================================================= 처리자 0명 점검

test('처리자 점검: 처리자가 없는 진행 중 요청만 찾아내고 대시보드에 운영 권한자에게만 보인다', function () {
    $w = rw();
    $ok = live($w);                                   // 정상 요청(2단계 처리자 있음)
    $rid = dg_stuck($w);
    $list = StuckCheck::list();
    eq([$rid], array_column($list, 'request_id'));
    eq('SERVICE_BIZ_DEPT', $list[0]['actor_type']);
    ok($ok !== $rid);

    [$u, $r, $p] = ctx_of($w['owner']);
    eq([$rid], array_column(DashboardService::build($u, $r, $p)['stuck'], 'request_id'), '운영 권한자 대시보드');
    [$u, $r, $p] = ctx_of($w['req']);
    ok(!array_key_exists('stuck', DashboardService::build($u, $r, $p)), '일반 사용자에게는 없다');

    Repo::update('user', ['user_id' => $w['bizit']], ['dept_id' => $w['biz']]);
    eq([], StuckCheck::list(), '처리자가 다시 생기면 사라진다');
    WF::cancel($rid, $w['req']);
    Repo::update('user', ['user_id' => $w['bizit']], ['dept_id' => $w['oth']]);
    eq([], StuckCheck::list(), '진행 중이 아닌 요청은 대상이 아니다');
});

test('doctor: 처리자 없는 진행 중 요청을 경고', function () {
    fresh();
    $dir = tmp_dir();
    Db::reset();
    Env::set('DB_PATH', $dir . '/d.sqlite');
    Env::set('STORAGE_PATH', $dir . '/store');
    try {
        App\Core\Migrator::run();
        App\Services\CompanySetup::provision('HQ', 'Head', 'ko', 'admin', 'Admin', 'a@example.com', 'Admin1234');
        $name = '처리자 없는 진행 중 요청';
        eq('ok', array_column(Doctor::checks(), null, 'name')[$name]['level']);

        Scope::set('HQ');
        $u = Users::create('req1', 'Req1', 'r1@example.com', null, 'ko', PW, ['REQUESTER']);
        $svc = Repo::insert('service', ['service_cd' => 'ERP', 'service_nm' => 'ERP', 'use_yn' => 1]);
        $vid = (int)App\Services\ProcessService::resolveVersion(pid_of('GENERAL'))['version_id'];
        Repo::update('process_step', ['version_id' => $vid, 'step_no' => 2], ['actor_type' => 'USER', 'actor_value' => '999999']);
        $rid = Repo::insert('request', [
            'request_no' => 'SR-000000-0001', 'service_id' => $svc, 'maint_type' => 'MODIFY', 'title' => 't', 'content_html' => '<p>x</p>',
            'version_id' => $vid, 'requester_id' => $u, 'status' => 'IN_PROGRESS', 'current_step_no' => 2, 'req_due_date' => day(30),
            'created_at' => now_str(), 'updated_at' => now_str(),
        ]);
        Scope::set(null);
        $c = array_column(Doctor::checks(), null, 'name')[$name];
        eq('warn', $c['level']);
        ok(str_contains($c['detail'], 'HQ/SR-000000-0001'), $c['detail']);

        Scope::set('HQ');
        Repo::update('process_step', ['version_id' => $vid, 'step_no' => 2], ['actor_value' => (string)$u]);
        Scope::set(null);
        eq('ok', array_column(Doctor::checks(), null, 'name')[$name]['level'], '처리자가 있으면 정상');
        ok($rid > 0);
    } finally {
        Db::reset();
        Env::set('DB_PATH', ':memory:');
        Env::set('STORAGE_PATH', 'storage');
        fresh();
        rm_rf($dir);
    }
});

// ======================================================================= 처리자 대리 지정

test('대리 지정: 막힌 단계를 풀고 단계가 넘어가면 자동으로 끝난다(PHP/SQL 판정 일치, 메일, 이력)', function () {
    $w = rw();
    $rid = dg_stuck($w);
    $svc = WF::service(rrow($rid));
    $before = count(queue($rid));

    perr_p(fn() => DG::assign($rid, $w['owner'], $w['req'], '  '), 'delegate.err_reason');
    perr_p(fn() => DG::assign($rid, $w['owner'], $w['req'], str_repeat('가', 2001)), 'delegate.err_reason');
    Repo::update('user', ['user_id' => $w['other']], ['use_yn' => 0]);
    perr_p(fn() => DG::assign($rid, $w['owner'], $w['other'], '사유'), 'delegate.err_user');
    perr_p(fn() => DG::assign($rid, $w['owner'], 999999, '사유'), 'delegate.err_user');
    perr_p(fn() => DG::assign(mk_req($w), $w['owner'], $w['req'], '사유'), 'delegate.err_state');
    ok(!RS::canAct(rrow($rid), $svc, $w['req']), '지정 전에는 처리할 수 없다');

    $id = DG::assign($rid, $w['owner'], $w['req'], '조직 개편으로 부서장 공석');
    ok($id > 0);
    perr_p(fn() => DG::assign($rid, $w['it2'], $w['req'], '또'), 'delegate.err_dup');
    eq([], StuckCheck::list(), '대리 지정으로 처리자가 생긴다');
    eq([(int)$w['req']], array_map('intval', array_column(ActorResolver::activeDelegates(rrow($rid)), 'user_id')));
    eq([$w['req']], ActorResolver::currentActorIds(rrow($rid), $svc));

    $req = rrow($rid);
    foreach (['req' => true, 'owner' => false, 'bizit' => false, 'other' => false] as $k => $expect) {
        if ((int)Repo::find('user', ['user_id' => $w[$k]])['use_yn'] !== 1) {
            continue;
        }
        eq($expect, RS::canAct($req, $svc, $w[$k]), "PHP 판정: $k");
        eq($expect, in_array($rid, sp_inbox($w[$k]), true), "처리함(SQL) 판정: $k");
    }
    ok(can_view($rid, $w['req']));
    eq(['req'], rcpts(array_slice(queue($rid), $before)), '지정된 사람에게 처리 요청 메일');

    $kinds = array_column(array_filter(RS::timeline($rid), static fn(array $e): bool => $e['kind'] === 'DELEGATE'), 'text', 'user');
    eq(['Owner' => 'Req — 조직 개편으로 부서장 공석'], $kinds, '이력에 지정자·대상·사유');

    eq('ADVANCED', WF::act($rid, $w['req'], 'PASS', '대리 처리'));
    eq(4, (int)rrow($rid)['current_step_no']);
    $req = rrow($rid);
    ok(!RS::canAct($req, $svc, $w['req']) && !in_array($rid, sp_inbox($w['req']), true), '단계가 넘어가면 대리 지정은 끝난다');
    eq([], ActorResolver::activeDelegates($req));
    eq(1, Repo::count('approval', ['actor_id' => $w['req'], 'action' => 'AGREE']), '처리 이력은 대리 처리자 이름으로 남는다');
});

test('대리 지정: 취소, 모두 승인 단계의 대리 처리, 반려로 되돌아가면 효력 상실', function () {
    $w = rw();
    $rid = dg_stuck($w);
    $svc = WF::service(rrow($rid));
    $id = DG::assign($rid, $w['owner'], $w['req'], '사유');
    DG::revoke($rid, $id, $w['it2']);
    ok(!RS::canAct(rrow($rid), $svc, $w['req']), '취소하면 처리할 수 없다');
    eq([$rid], array_column(StuckCheck::list(), 'request_id'), '다시 처리자가 없다');
    perr_p(fn() => DG::revoke($rid, $id, $w['it2']), 'delegate.err_none');
    $ev = array_values(array_filter(RS::timeline($rid), static fn(array $e): bool => $e['kind'] === 'DELEGATE_REVOKE'));
    eq(1, count($ev));
    eq('It2', $ev[0]['user'], '취소한 사람');

    // 모두 승인: 정규 처리자가 남아 있어도 대리 처리자의 처리로 단계가 끝난다
    $w = rw();
    $b2 = Users::create('bizit2', 'Bizit2', 'bizit2@example.com', $w['biz'], 'ko', PW, ['BIZ_IT']);
    $rid = live($w);
    WF::act($rid, $w['owner'], 'PASS', '');
    Repo::update('process_step', ['version_id' => (int)rrow($rid)['version_id'], 'step_no' => 3], ['approval_mode' => 'ALL']);
    eq('WAITING_OTHERS', WF::act($rid, $w['bizit'], 'PASS', ''));
    DG::assign($rid, $w['owner'], $w['req'], '한 명이 장기 부재');
    eq('ADVANCED', WF::act($rid, $w['req'], 'PASS', ''), '대리 처리자가 처리하면 단계 완료');
    ok($b2 > 0);

    // 반려로 앞 단계에 갔다가 다시 오면(회차 증가) 이전 지정은 효력이 없다
    $w = rw();
    $rid = dg_stuck($w);
    DG::assign($rid, $w['owner'], $w['req'], '사유');
    WF::act($rid, $w['req'], 'REJECT', '다시 검토');
    eq(2, (int)rrow($rid)['current_step_no']);
    WF::act($rid, $w['owner'], 'PASS', '');
    eq(3, (int)rrow($rid)['current_step_no']);
    eq([], ActorResolver::activeDelegates(rrow($rid)), '새 회차에서는 이전 대리 지정이 없다');
    ok(!RS::canAct(rrow($rid), WF::service(rrow($rid)), $w['req']));
});

test('대리 지정: 운영 권한자(요청 분할·담당자 지정)만 화면·POST 가능, 감사 로그', function () {
    $w = rw();
    $rid = dg_stuck($w);
    as_user('req');
    $page = http('GET', '/requests/' . $rid)->body;
    ok(!str_contains($page, 'id="delegate"'), '일반 사용자에게는 카드가 없다');
    eq(403, http('POST', '/requests/' . $rid . '/delegate', ['delegate_user_id' => (string)$w['req'], 'reason' => 'x'])->status);

    as_user('owner');
    $page = http('GET', '/requests/' . $rid)->body;
    ok(str_contains($page, 'id="delegate"') && str_contains($page, e(t('delegate.title'))), '운영팀에게는 카드가 보인다');
    ok(str_contains($page, e(t('request.no_actor_now'))), '현재 단계에 처리자 없음 표시');
    http('POST', '/requests/' . $rid . '/delegate', ['delegate_user_id' => (string)$w['req'], 'reason' => '']);
    eq(t('delegate.err_reason'), last_flash());
    $r = http('POST', '/requests/' . $rid . '/delegate', ['delegate_user_id' => (string)$w['req'], 'reason' => '조직 개편']);
    eq(302, $r->status);
    eq(t('delegate.done'), last_flash());
    eq(1, Repo::count('audit_log', ['action' => 'STEP_DELEGATE']));
    $page = http('GET', '/requests/' . $rid)->body;
    ok(str_contains($page, e(t('delegate.revoke'))) && str_contains($page, e(t('delegate.badge'))), '지정 현황과 취소 버튼');
    $did = (int)ActorResolver::activeDelegates(rrow($rid))[0]['delegate_id'];
    http('POST', '/requests/' . $rid . '/delegate/' . $did . '/revoke');
    eq(t('delegate.revoked'), last_flash());
    eq(1, Repo::count('audit_log', ['action' => 'STEP_DELEGATE_REVOKE']));

    // 대리 처리자가 된 일반 사용자는 요청 화면의 처리 폼으로 처리할 수 있다
    DG::assign($rid, $w['owner'], $w['req'], '사유');
    as_user('req');
    $page = http('GET', '/requests/' . $rid)->body;
    ok(str_contains($page, e(t('request.action_title', ['step' => '합의']))), '처리 폼이 보인다');
    http('POST', '/requests/' . $rid . '/act', ['decision' => 'PASS', 'opinion' => '']);
    eq(4, (int)rrow($rid)['current_step_no']);
});

// ======================================================================= 권한 설명

test('롤·권한 화면: 권한마다 설명과 보유 사용자 수를 보여 준다', function () {
    $w = rw();
    as_admin();
    $body = http('GET', '/admin/roles')->body;
    foreach (array_keys(App\Services\Seeder::PERMISSIONS) as $p) {
        ok(str_contains($body, e(t('permdesc.' . $p))), "설명: $p");
    }
    ok(str_contains($body, e(t('permdesc.REQUEST_SPLIT'))) && str_contains($body, '처리자 대리 지정'), '분할 권한 설명에 대리 지정이 명시된다');
    $n = (int)Repo::queryVal(
        "SELECT COUNT(DISTINCT u.user_id) FROM user u JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
          WHERE u.company_cd = :company_cd AND u.use_yn = 1 AND ur.role_cd IN ('IT_TEAM', 'SYS_ADMIN')"
    );
    ok($n >= 3, '운영팀 2명 + 관리자');
    ok(str_contains($body, e(t('permdesc.REQUEST_SPLIT')) . ' · ' . e(t('role.perm_users', ['n' => $n]))), '보유 사용자 수');
    ok($w['owner'] > 0);
});
