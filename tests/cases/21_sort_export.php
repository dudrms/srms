<?php
declare(strict_types=1);

use App\Core\Db;
use App\Core\Repo;
use App\Core\Scope;
use App\Services\SortOrder;
use App\Services\Translations;
use App\Services\XlsxWriter;

/** 본문에서 각 문자열이 처음 나오는 위치 순으로 키를 돌려준다(없으면 제외). @param array<string,string> $needles 키 => 찾을 문자열 */
function order_of(string $body, array $needles): array
{
    $pos = [];
    foreach ($needles as $k => $n) {
        $p = strpos($body, $n);
        if ($p !== false) {
            $pos[$k] = $p;
        }
    }
    asort($pos);
    return array_keys($pos);
}

/** 시트 XML → 행 목록(열 위치 순 배열, 빈 칸은 ''). */
function xl_table(string $sheetXml): array
{
    $x = simplexml_load_string($sheetXml);
    $out = [];
    foreach ($x->sheetData->row as $row) {
        $line = [];
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)/', (string)$c['r'], $m);
            $idx = 0;
            foreach (str_split($m[1]) as $ch) {
                $idx = $idx * 26 + (ord($ch) - 64);
            }
            $line[$idx - 1] = (string)$c->is->t;
        }
        $max = $line === [] ? -1 : max(array_keys($line));
        $full = [];
        for ($i = 0; $i <= $max; $i++) {
            $full[] = $line[$i] ?? '';
        }
        $out[] = $full;
    }
    return $out;
}

/** @return list<string> 통합문서의 시트 이름(순서대로) */
function xl_sheet_names(array $files): array
{
    preg_match_all('/<sheet name="([^"]*)"/', $files['xl/workbook.xml'], $m);
    return array_map(static fn(string $s): string => html_entity_decode($s, ENT_QUOTES | ENT_XML1), $m[1]);
}

/** 내려받기 URL 을 호출해 200 과 xlsx 형식을 확인하고 [파일들, 시트별 표]를 돌려준다. */
function xl_get(string $path): array
{
    $r = http('GET', $path);
    eq(200, $r->status, $path);
    ok(str_contains($r->headers['Content-Type'], 'spreadsheetml.sheet'), "$path MIME");
    ok(str_contains($r->headers['Content-Disposition'], 'attachment; filename="srms_') && str_contains($r->headers['Content-Disposition'], '.xlsx"'), "$path 파일명");
    eq('no-store', $r->headers['Cache-Control']);
    $files = xlsx_files($r->body);
    $tables = [];
    foreach (array_keys($files) as $name) {
        ok(simplexml_load_string($files[$name]) !== false, "올바른 XML: $name");
        if (str_starts_with($name, 'xl/worksheets/sheet')) {
            $tables[] = xl_table($files[$name]);
        }
    }
    return [$files, $tables];
}

// ======================================================================= 정렬 순서(sort_no)

test('migration 016: 기존 데이터에 지금 보이던 순서대로 번호를 채운다(회사별, 멱등)', function () {
    $w = rw();
    Repo::update('dept', ['dept_id' => $w['biz']], ['dept_nm' => 'Zeta']);
    Repo::update('dept', ['dept_id' => $w['oth']], ['dept_nm' => 'Alpha']);
    Scope::set('B01');
    $b = Repo::insert('dept', ['dept_nm' => 'BOnly', 'is_it' => 0, 'use_yn' => 1]);
    Scope::set('A01');
    foreach (['dept', 'service', 'role', 'code_group'] as $t) {
        Db::pdo()->exec("UPDATE $t SET sort_no = 0");
    }
    $sql = (string)preg_replace('/^ALTER TABLE.*$/m', '', (string)file_get_contents(APP_ROOT . '/database/migrations/016_sort_no.sql'));
    Db::pdo()->exec($sql);
    $names = array_column(Repo::list('dept', [], 'sort_no, dept_id'), 'dept_nm');
    eq(['Alpha', 'Zeta'], array_values(array_intersect($names, ['Alpha', 'Zeta'])), '부서명순');
    eq(range(1, count($names)), array_map('intval', array_column(Repo::list('dept', [], 'sort_no'), 'sort_no')), '1부터 연속');
    eq(['BIZ_IT', 'IT_TEAM', 'REQUESTER', 'SYS_ADMIN'], array_column(Repo::list('role', [], 'sort_no'), 'role_cd'), '롤 코드순');
    eq([1, 2, 3, 4], array_map('intval', array_column(Repo::list('role', [], 'sort_no'), 'sort_no')));
    $groups = array_column(Repo::list('code_group', [], 'sort_no'), 'group_cd');
    $sorted = $groups;
    sort($sorted);
    eq($sorted, $groups, '그룹 코드순');
    Scope::set('B01');
    eq(1, (int)Repo::find('dept', ['dept_id' => $b])['sort_no'], '다른 회사는 따로 1부터');
    Scope::set('A01');
    Db::pdo()->exec($sql);
    eq(['Alpha', 'Zeta'], array_values(array_intersect(array_column(Repo::list('dept', [], 'sort_no, dept_id'), 'dept_nm'), ['Alpha', 'Zeta'])), '다시 실행해도 같다');
});

test('SortOrder: 입력 해석과 기본값(마지막+1)', function () {
    rw();
    eq(5, SortOrder::parse('5', 9));
    eq(0, SortOrder::parse('0', 9));
    eq(9, SortOrder::parse('', 9));
    eq(9, SortOrder::parse('abc', 9));
    eq(9, SortOrder::parse('-3', 9));
    eq(9, SortOrder::parse(['1'], 9));
    eq(9, SortOrder::parse('1234567890', 9));
    eq(99999, SortOrder::parse('100000', 9), '상한');
    $max = (int)Db::val('SELECT MAX(sort_no) FROM dept WHERE company_cd = :c', ['c' => 'A01']);
    eq($max + 1, SortOrder::next('dept'));
    try {
        SortOrder::next('user');
        throw new RuntimeException('expected exception');
    } catch (InvalidArgumentException) {
        ok(true);
    }
});

test('정렬 설정: 부서·서비스·롤·공통코드 그룹의 순서가 선택 목록과 관리 목록에 반영된다', function () {
    $w = rw();
    Repo::insert('service', ['service_cd' => 'HRS', 'service_nm' => 'HRS', 'biz_dept_id' => $w['biz'], 'it_owner_id' => $w['owner'], 'use_yn' => 1, 'sort_no' => 0]);
    as_admin();

    // 부서: 화면에서 순서 저장 → 사용자 등록 화면의 부서 선택 순서
    foreach (['oth' => 1, 'it' => 2, 'biz' => 3] as $k => $n) {
        http('POST', '/admin/depts/' . $w[$k], ['dept_nm' => Repo::find('dept', ['dept_id' => $w[$k]])['dept_nm'], 'sort_no' => (string)$n, 'use_yn' => '1', 'is_it' => $k === 'it' ? '1' : '0']);
    }
    eq([$w['oth'], $w['it'], $w['biz']], array_map('intval', array_column(array_filter(
        Repo::list('dept', [], 'sort_no, dept_nm'), static fn(array $d): bool => in_array((int)$d['dept_id'], [$w['oth'], $w['it'], $w['biz']], true)
    ), 'dept_id')));
    $body = http('GET', '/admin/users/new')->body;
    eq(['oth', 'it', 'biz'], order_of($body, ['biz' => '>Biz</option>', 'oth' => '>Other</option>', 'it' => '>운영팀</option>']), '사용자 부서 선택 순서');
    $list = http('GET', '/admin/depts')->body;
    eq(['oth', 'it', 'biz'], order_of($list, ['biz' => 'value="Biz"', 'oth' => 'value="Other"', 'it' => 'value="운영팀"']), '관리 목록 순서');
    // 비운 값은 기존 번호 유지, 새 부서는 마지막+1
    http('POST', '/admin/depts/' . $w['oth'], ['dept_nm' => 'Other', 'sort_no' => '', 'use_yn' => '1']);
    eq(1, (int)Repo::find('dept', ['dept_id' => $w['oth']])['sort_no'], '비우면 기존 값 유지');
    $max = (int)Db::val('SELECT MAX(sort_no) FROM dept WHERE company_cd = :c', ['c' => 'A01']);
    http('POST', '/admin/depts', ['dept_nm' => 'Newest']);
    eq($max + 1, (int)Repo::find('dept', ['dept_nm' => 'Newest'])['sort_no'], '새 부서는 마지막+1');
    http('POST', '/admin/depts', ['dept_nm' => 'Pinned', 'sort_no' => '0']);
    eq(0, (int)Repo::find('dept', ['dept_nm' => 'Pinned'])['sort_no'], '직접 입력한 번호');

    // 서비스: 폼에서 순서 → 요청 등록 화면의 서비스 선택 순서, 관리 목록의 순서 열
    $erp = $w['svc'];
    $hrs = (int)Repo::find('service', ['service_cd' => 'HRS'])['service_id'];
    http('POST', '/admin/services/' . $erp, ['service_nm' => 'ERP', 'biz_dept_id' => (string)$w['biz'], 'it_owner_id' => (string)$w['owner'], 'use_yn' => '1', 'sort_no' => '20']);
    http('POST', '/admin/services/' . $hrs, ['service_nm' => 'HRS', 'biz_dept_id' => (string)$w['biz'], 'it_owner_id' => (string)$w['owner'], 'use_yn' => '1', 'sort_no' => '10']);
    eq(20, (int)Repo::find('service', ['service_id' => $erp])['sort_no']);
    as_user('req');
    $body = http('GET', '/requests/new')->body;
    eq(['hrs', 'erp'], order_of($body, ['erp' => '>ERP</option>', 'hrs' => '>HRS</option>']), '요청 등록 서비스 순서');
    as_admin();
    $body = http('GET', '/admin/services')->body;
    eq(['hrs', 'erp'], order_of($body, ['erp' => '<code>ERP</code>', 'hrs' => '<code>HRS</code>']), '서비스 관리 목록 순서');
    ok(str_contains(http('GET', '/admin/services/' . $erp . '/edit')->body, 'name="sort_no"'), '서비스 폼에 순서 입력');
    http('POST', '/admin/services', ['service_cd' => 'NEWSVC', 'service_nm' => 'New', 'biz_dept_id' => '', 'it_owner_id' => '']);
    eq(21, (int)Repo::find('service', ['service_cd' => 'NEWSVC'])['sort_no'], '새 서비스는 마지막+1');

    // 롤: 이름 표에서 순서 → 사용자 등록 화면의 롤 체크 순서
    $post = ['name' => [], 'perm' => [], 'sort' => ['SYS_ADMIN' => '1', 'REQUESTER' => '2', 'BIZ_IT' => '3', 'IT_TEAM' => '4']];
    foreach (Repo::list('role') as $r) {
        $post['name'][$r['role_cd']] = ['ko' => $r['role_nm']];
    }
    foreach (Repo::list('role_permission') as $rp) {
        $post['perm'][$rp['role_cd']][$rp['perm_cd']] = '1';
    }
    http('POST', '/admin/roles/save', $post);
    eq(['SYS_ADMIN', 'REQUESTER', 'BIZ_IT', 'IT_TEAM'], array_values(array_intersect(array_column(Repo::list('role', [], 'sort_no, role_cd'), 'role_cd'), ['SYS_ADMIN', 'REQUESTER', 'BIZ_IT', 'IT_TEAM'])));
    $body = http('GET', '/admin/users/new')->body;
    eq(['SYS_ADMIN', 'REQUESTER', 'BIZ_IT', 'IT_TEAM'], order_of($body, ['IT_TEAM' => 'id="r_IT_TEAM"', 'BIZ_IT' => 'id="r_BIZ_IT"', 'REQUESTER' => 'id="r_REQUESTER"', 'SYS_ADMIN' => 'id="r_SYS_ADMIN"']), '롤 체크 순서');
    http('POST', '/admin/roles', ['role_cd' => 'NEW_ROLE', 'role_nm' => '새 롤']);
    ok((int)Repo::find('role', ['role_cd' => 'NEW_ROLE'])['sort_no'] > 4, '새 롤은 마지막');

    // 공통코드 그룹: 수정 화면 신설(이름·번역·순서), 코드는 변경 불가
    $groups = array_column(Repo::list('code_group', [], 'sort_no, group_cd'), 'group_cd');
    ok(count($groups) >= 2);
    foreach ($groups as $i => $g) {
        Repo::update('code_group', ['group_cd' => $g], ['sort_no' => $i + 10]);
    }
    $last = end($groups);
    http('POST', '/admin/codes/' . $last, ['group_nm' => '맨앞 그룹', 'name_en' => 'First group', 'sort_no' => '0']);
    eq($last, Repo::list('code_group', [], 'sort_no, group_cd')[0]['group_cd'], '그룹 순서 변경');
    eq('맨앞 그룹', (string)Repo::find('code_group', ['group_cd' => $last])['group_nm']);
    eq('First group', Translations::get('CODE_GROUP', (string)$last)['en'] ?? '');
    ok(str_contains(http('GET', '/admin/codes')->body, 'value="맨앞 그룹"'), '관리 목록에 수정 입력');
    http('POST', '/admin/codes/' . $last, ['group_nm' => '', 'sort_no' => '5']);
    eq('맨앞 그룹', (string)Repo::find('code_group', ['group_cd' => $last])['group_nm'], '이름이 비면 저장하지 않는다');
    eq(404, http('POST', '/admin/codes/NO_SUCH_GROUP', ['group_nm' => 'x'])->status);
    http('POST', '/admin/codes', ['group_cd' => 'NEW_GRP', 'group_nm' => '새 그룹']);
    ok((int)Repo::find('code_group', ['group_cd' => 'NEW_GRP'])['sort_no'] > 0, '새 그룹은 마지막');
    eq(1, Repo::count('audit_log', ['action' => 'CODEGROUP_UPDATE']), '그룹 수정 감사 로그');
});

test('정렬 설정: 사용자 선택 목록은 부서 순서대로 묶이고 부서 없는 사용자는 마지막', function () {
    $w = rw();
    Repo::update('dept', ['dept_id' => $w['oth']], ['sort_no' => 1]);
    Repo::update('dept', ['dept_id' => $w['biz']], ['sort_no' => 2]);
    Repo::update('dept', ['dept_id' => $w['it']], ['sort_no' => 3]);
    $html = user_options(Repo::list('user', ['use_yn' => 1], 'user_nm'), null);
    eq(['oth', 'biz', 'it'], order_of($html, ['biz' => 'label="Biz"', 'oth' => 'label="Other"', 'it' => 'label="운영팀"']));
    Repo::update('dept', ['dept_id' => $w['oth']], ['sort_no' => 9]);
    $html = user_options(Repo::list('user', ['use_yn' => 1], 'user_nm'), null);
    eq(['biz', 'it', 'oth'], order_of($html, ['biz' => 'label="Biz"', 'oth' => 'label="Other"', 'it' => 'label="운영팀"']));
});

// ======================================================================= Excel 내려받기(관리 화면)

test('XlsxWriter: 여러 시트(이름 중복·금지 문자 정리), 시트 없음은 오류', function () {
    $bin = XlsxWriter::buildSheets([
        ['name' => 'Data', 'head' => ['A'], 'rows' => [['1']]],
        ['name' => 'data', 'head' => ['B', 'C'], 'rows' => [['x', 'y'], ['z', '']]],
        ['name' => 'a/b', 'head' => ['D'], 'rows' => []],
    ]);
    $files = xlsx_files($bin);
    eq(['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml',
        'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'xl/worksheets/sheet3.xml'], array_keys($files));
    foreach ($files as $n => $xml) {
        ok(simplexml_load_string($xml) !== false, "올바른 XML: $n");
    }
    eq(['Data', 'data_2', 'a_b'], xl_sheet_names($files), '대소문자만 달라도 겹치면 번호');
    eq([['B', 'C'], ['x', 'y'], ['z']], xl_table($files['xl/worksheets/sheet2.xml']));
    ok(substr_count($files['xl/workbook.xml'], '_xlnm._FilterDatabase') === 3, '시트마다 자동 필터');
    ok(str_contains($files['xl/_rels/workbook.xml.rels'], 'Id="rId4"') && str_contains($files['xl/_rels/workbook.xml.rels'], 'styles.xml'), '스타일 관계 번호');
    try {
        XlsxWriter::buildSheets([]);
        throw new RuntimeException('expected exception');
    } catch (InvalidArgumentException) {
        ok(true);
    }
});

test('내보내기: 부서·롤·서비스·공통코드 - 형식, 내용, 정렬 순서, 회사 격리, 권한, 감사 로그', function () {
    $w = rw();
    Scope::set('B01');
    Repo::insert('dept', ['dept_nm' => 'BOnlyDept', 'is_it' => 0, 'use_yn' => 1]);
    Repo::insert('service', ['service_cd' => 'BSVC', 'service_nm' => 'BService', 'use_yn' => 1]);
    Scope::set('A01');
    Translations::save('SERVICE', 'ERP', ['ja' => 'ERP日本', 'en' => 'ERP EN']);
    Repo::update('dept', ['dept_id' => $w['oth']], ['sort_no' => 1]);
    Repo::update('dept', ['dept_id' => $w['biz']], ['sort_no' => 2]);
    Repo::update('dept', ['dept_id' => $w['it']], ['sort_no' => 3]);
    as_admin();

    // 부서
    [$files, $t] = xl_get('/admin/depts/export');
    eq([t('dept.title')], xl_sheet_names($files));
    eq([t('code.sort'), t('dept.name'), t('dept.is_it'), t('common.active'), t('dept.users'), t('dept.services')], $t[0][0]);
    eq(Repo::count('dept') + 1, count($t[0]), '머리글 + 이 회사 부서 전체');
    eq(['Other', 'Biz', '운영팀'], array_slice(array_column($t[0], 1), 1, 3), '순서 번호대로');
    $it = array_values(array_filter($t[0], static fn(array $r): bool => ($r[1] ?? '') === '운영팀'))[0];
    eq(t('dept.is_it'), $it[2]);
    ok(!str_contains($files['xl/worksheets/sheet1.xml'], 'BOnlyDept'), '다른 회사 부서는 제외');

    // 서비스
    [$files, $t] = xl_get('/admin/services/export');
    $row = array_values(array_filter($t[0], static fn(array $r): bool => ($r[1] ?? '') === 'ERP'))[0];
    eq('ERP日本', $row[3]);
    eq('ERP EN', $row[4]);
    eq('Biz', $row[6], '주관부서');
    eq('Owner', $row[8], '운영 담당자');
    eq(t('common.active'), $row[9]);
    ok(!str_contains($files['xl/worksheets/sheet1.xml'], 'BSVC'), '다른 회사 서비스는 제외');

    // 롤·권한: 시트 2개, 시스템관리자는 모든 권한
    [$files, $t] = xl_get('/admin/roles/export');
    eq([t('role.names'), t('role.perm_matrix')], xl_sheet_names($files));
    eq(Repo::count('role') + 1, count($t[0]));
    $head = $t[1][0];
    $col = static function (string $code) use ($head): int {
        foreach ($head as $i => $h) {
            if (str_ends_with($h, '(' . $code . ')')) {
                return $i;
            }
        }
        throw new RuntimeException("column $code");
    };
    eq(count(App\Services\Seeder::PERMISSIONS) + 1, count($t[1]));
    foreach (array_slice($t[1], 1) as $r) {
        eq('O', $r[$col('SYS_ADMIN')], 'SYS_ADMIN ' . $r[1]);
    }
    $byCode = array_column(array_slice($t[1], 1), null, 1);
    eq('O', $byCode['REQUEST_SPLIT'][$col('IT_TEAM')]);
    eq('', $byCode['REQUEST_SPLIT'][$col('REQUESTER')] ?? '');
    eq(t('permdesc.REQUEST_SPLIT'), $byCode['REQUEST_SPLIT'][2]);

    // 공통코드: 그룹 시트 + 항목 시트(순서·사용 여부 포함)
    Repo::update('code', ['group_cd' => 'MAINT_TYPE', 'code_cd' => 'MODIFY'], ['sort_no' => 99, 'use_yn' => 0]);
    [$files, $t] = xl_get('/admin/codes/export');
    eq([t('code.groups'), t('code.items')], xl_sheet_names($files));
    eq(Repo::count('code_group') + 1, count($t[0]));
    eq(Repo::count('code') + 1, count($t[1]));
    $mt = array_values(array_filter($t[1], static fn(array $r): bool => ($r[0] ?? '') === 'MAINT_TYPE'));
    eq('MODIFY', end($mt)[1], '순서 번호가 가장 큰 코드가 그룹의 마지막');
    eq(['99', t('common.inactive')], array_slice(end($mt), 6, 2));

    // 권한 없는 사용자와 감사 로그
    foreach (['DEPT_EXPORT', 'SERVICE_EXPORT', 'ROLE_EXPORT', 'CODE_EXPORT'] as $a) {
        eq(1, Repo::count('audit_log', ['action' => $a]), $a);
    }
    as_user('req');
    foreach (['/admin/depts/export', '/admin/roles/export', '/admin/services/export', '/admin/codes/export', '/admin/processes/export', '/admin/process-map/export'] as $p) {
        eq(403, http('GET', $p)->status, $p);
    }
    foreach (['/admin/depts', '/admin/roles', '/admin/services', '/admin/codes', '/admin/processes', '/admin/process-map'] as $p) {
        as_admin();
        ok(str_contains(http('GET', $p)->body, 'href="' . e(url($p . '/export')) . '"'), "$p 의 내려받기 버튼");
    }
});

test('내보내기: 프로세스 단계 명세와 서비스×타입 적용 대상 표', function () {
    $w = rw();
    Scope::set('B01');
    Repo::insert('service', ['service_cd' => 'BSVC', 'service_nm' => 'BService', 'use_yn' => 1]);
    Scope::set('A01');
    as_admin();
    [$files, $t] = xl_get('/admin/processes/export');
    eq([t('process.versions'), t('process.step_list')], xl_sheet_names($files));
    eq(Repo::count('process_version') + 1, count($t[0]), '버전 행');
    eq(Repo::count('process_step') + 1, count($t[1]), '단계 행');
    $steps = array_values(array_filter($t[1], static fn(array $r): bool => ($r[0] ?? '') === 'GENERAL'));
    $by = array_column($steps, null, 3);
    eq(t('actor.SERVICE_BIZ_DEPT'), $by['3'][6], '3번 합의 단계의 처리자 유형');
    eq(t('ptype.AGREE'), $by['3'][5]);
    eq(t('process.reject_arrow', ['to' => '2']), $by['3'][9], '반려 이동 단계');
    eq(t('actor.ROLE'), $by['2'][6]);
    eq(master_name('ROLE', 'IT_TEAM', '운영팀'), $by['2'][7], '롤 이름');
    eq(t('process.reject_off'), $by['5'][9], '반려 불가');
    eq(t('amode.ANY'), $by['2'][8]);
    // 참조자
    $pid = pid_of('GENERAL');
    $vid = latest_vid($pid);
    $step = array_values(array_filter(App\Services\ProcessService::steps($vid), static fn(array $s): bool => (int)$s['step_no'] === 5))[0];
    Repo::insert('process_step_cc', ['step_id' => (int)$step['step_id'], 'cc_type' => 'ROLE', 'cc_value' => 'IT_TEAM', 'notify_on' => 'ACTIVATE']);
    [, $t] = xl_get('/admin/processes/export');
    $row = array_column(array_filter($t[1], static fn(array $r): bool => ($r[0] ?? '') === 'GENERAL'), null, 3)['5'];
    ok(str_contains($row[13], t('cctype.ROLE') . ': ' . master_name('ROLE', 'IT_TEAM', '운영팀') . ' [' . t('ccn.ACTIVATE') . ']'), $row[13]);

    [$files, $t] = xl_get('/admin/process-map/export');
    eq([t('nav.process_map')], xl_sheet_names($files));
    eq([t('service.code'), t('map.service')], array_slice($t[0][0], 0, 2));
    $erp = array_values(array_filter($t[0], static fn(array $r): bool => ($r[0] ?? '') === 'ERP'))[0];
    $head = $t[0][0];
    $modify = array_search(master_name('CODE', 'MAINT_TYPE:MODIFY', '기능수정'), $head, true);
    ok($modify !== false, '타입 열');
    eq(master_name('PROCESS', 'GENERAL', (string)Repo::find('process_master', ['process_cd' => 'GENERAL'])['process_nm']), $erp[$modify], '매핑된 프로세스 이름');
    ok(!str_contains($files['xl/worksheets/sheet1.xml'], 'BSVC'), '다른 회사 서비스는 제외');
    eq(2, Repo::count('audit_log', ['action' => 'PROCESS_EXPORT']), '감사 로그(프로세스)');
    eq(1, Repo::count('audit_log', ['action' => 'PROCESS_MAP_EXPORT']), '감사 로그(적용 대상)');
});
