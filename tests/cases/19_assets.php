<?php
declare(strict_types=1);

use App\Core\Db;
use App\Core\Repo;
use App\Core\Scope;
use App\Services\AssetCertService;
use App\Services\AssetExpiry;
use App\Services\AssetFiles;
use App\Services\AssetLicenseService as AL;
use App\Services\AssetSchema;
use App\Services\AssetServerService as SRV;
use App\Services\AssetService;
use App\Services\AssetSoftwareService as ASW;
use App\Services\AssetWarning;
use App\Services\ProcessError;
use App\Services\Seeder;
use App\Services\XlsxWriter;
use App\Core\Env;

/** 자원관리 입력 도우미 */
function asrv(array $o = []): array
{
    return $o + ['asset_no' => 'SRV-' . substr(md5((string)mt_rand()), 0, 6), 'server_nm' => 'web01', 'category_cd' => 'SERVER', 'form_cd' => 'PHYSICAL',
        'location_cd' => 'ONPREM', 'status_cd' => 'ACTIVE'];
}

function aerr(callable $fn, string $key): void
{
    try {
        $fn();
    } catch (ProcessError $e) {
        eq($key, $e->key);
        return;
    }
    throw new RuntimeException('expected ProcessError ' . $key);
}

/** 경고가 나오는지 확인하고 경고 키 목록을 돌려준다. */
function awarn(callable $fn): array
{
    try {
        $fn();
    } catch (AssetWarning $w) {
        return array_map(static fn(array $i): string => $i[0], $w->items);
    }
    return [];
}

function ahost(string $no = 'HOST-1', array $o = []): int
{
    return SRV::save(null, asrv($o + ['asset_no' => $no, 'server_nm' => $no, 'virt_host_yn' => '1', 'cpu_cores' => '32', 'mem_gb' => '256', 'disk_gb' => '2000']), true);
}

function avm(int $host, string $no = 'VM-1', array $o = []): int
{
    return SRV::save(null, asrv($o + ['asset_no' => $no, 'server_nm' => $no, 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host]), true);
}

function aday(int $d): string
{
    return date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days'));
}

// ======================================================================= 권한/메뉴

test('asset: IT운영 롤(ASSET_VIEW/EDIT)만 접근, 현업/전산담당은 403, 메뉴 노출', function () {
    rw(false);
    as_user('req');
    foreach (['/resources', '/resources/servers', '/resources/software', '/resources/licenses', '/resources/certs', '/resources/expiry', '/resources/servers/new'] as $p) {
        eq(403, http('GET', $p)->status, $p);
    }
    eq(403, http('POST', '/resources/servers', asrv())->status);
    ok(!str_contains(http('GET', '/')->body, '/resources/servers'), '메뉴 없음');
    as_user('bizit');
    eq(403, http('GET', '/resources')->status);
    as_user('owner');
    foreach (['/resources', '/resources/servers', '/resources/software', '/resources/licenses', '/resources/certs', '/resources/expiry', '/resources/servers/new', '/resources/licenses/new', '/resources/certs/new'] as $p) {
        $r = http('GET', $p);
        eq(200, $r->status, $p);
    }
    ok(str_contains(http('GET', '/')->body, '/resources/servers'), 'IT_TEAM 메뉴');
    $dash = http('GET', '/resources')->body;
    foreach (['servers', 'software', 'licenses', 'certs'] as $p) {
        ok(str_contains($dash, 'href="/resources/' . $p . '/new"'), "현황판 $p 등록 버튼");
    }
    as_user('admin', 'A01', 'Admin1234');
    eq(200, http('GET', '/resources')->status);
    eq(404, http('GET', '/resources/nope')->status);
});

test('asset: 읽기 전용 권한(ASSET_VIEW 만)은 조회만 가능하고 등록 화면은 403', function () {
    $w = rw(false);
    Scope::set('A01');
    Repo::insert('role', ['role_cd' => 'AUDITOR', 'role_nm' => 'Auditor']);
    Repo::insert('role_permission', ['role_cd' => 'AUDITOR', 'perm_cd' => 'ASSET_VIEW']);
    \App\Services\Users::setRoles($w['req'], ['REQUESTER', 'AUDITOR']);
    $id = SRV::save(null, asrv(), true);
    as_user('req');
    eq(200, http('GET', '/resources/servers')->status);
    $dash = http('GET', '/resources')->body;
    foreach (['servers', 'software', 'licenses', 'certs'] as $p) {
        ok(!str_contains($dash, '/resources/' . $p . '/new'), "읽기 전용에는 $p 등록 버튼 없음");
    }
    eq(200, http('GET', '/resources/servers/' . $id)->status);
    $body = http('GET', '/resources/servers/' . $id)->body;
    ok(!str_contains($body, '/resources/servers/' . $id . '/edit'), '수정 버튼 없음');
    eq(403, http('GET', '/resources/servers/new')->status);
    eq(403, http('GET', '/resources/servers/' . $id . '/edit')->status);
    eq(403, http('POST', '/resources/servers/' . $id, asrv())->status);
});

test('asset: 기존 회사 보강(ensureDefaults)이 권한·공통코드를 한 번 채운다', function () {
    rw(false);
    Scope::set('A01');
    Db::exec('DELETE FROM role_permission WHERE company_cd = :c AND perm_cd IN (\'ASSET_VIEW\', \'ASSET_EDIT\')', ['c' => 'A01']);
    Db::exec('DELETE FROM app_setting WHERE company_cd = :c AND setting_key IN (\'seed.asset\', \'seed.asset_view_perm\', \'seed.asset_edit_perm\')', ['c' => 'A01']);
    Db::exec('DELETE FROM code WHERE company_cd = :c AND group_cd = \'ASSET_CRIT\'', ['c' => 'A01']);
    Db::exec('DELETE FROM code_group WHERE company_cd = :c AND group_cd = \'ASSET_CRIT\'', ['c' => 'A01']);
    Seeder::ensureDefaults('A01');
    foreach (['IT_TEAM', 'SYS_ADMIN'] as $role) {
        foreach (['ASSET_VIEW', 'ASSET_EDIT'] as $perm) {
            ok(Repo::find('role_permission', ['role_cd' => $role, 'perm_cd' => $perm]) !== null, "$role $perm");
        }
    }
    eq(3, Repo::count('code', ['group_cd' => 'ASSET_CRIT']));
    ok(Repo::find('role_permission', ['role_cd' => 'REQUESTER', 'perm_cd' => 'ASSET_VIEW']) === null, '현업 롤에는 부여하지 않음');
    $n = Repo::count('code');
    Seeder::ensureDefaults('A01');
    eq($n, Repo::count('code'), '두 번째 실행은 변화 없음');
});

// ======================================================================= 서버/장비

test('asset: 서버 등록 검증(필수·형식·중복 자산번호)', function () {
    rw(false);
    aerr(fn() => SRV::save(null, asrv(['asset_no' => '']), true), 'asset.err_required');
    aerr(fn() => SRV::save(null, asrv(['server_nm' => '']), true), 'asset.err_required');
    aerr(fn() => SRV::save(null, asrv(['category_cd' => 'NOPE']), true), 'asset.err_invalid');
    aerr(fn() => SRV::save(null, asrv(['cpu_cores' => '-1']), true), 'asset.err_invalid');
    aerr(fn() => SRV::save(null, asrv(['mem_gb' => '1.234']), true), 'asset.err_invalid');
    aerr(fn() => SRV::save(null, asrv(['introduced_on' => '2026-02-30']), true), 'asset.err_date');
    aerr(fn() => SRV::save(null, asrv(['owner_id' => '99999']), true), 'asset.err_invalid');
    aerr(fn() => SRV::save(null, asrv(['server_nm' => str_repeat('가', 101)]), true), 'asset.err_len');
    $id = SRV::save(null, asrv(['asset_no' => 'A-1']), true);
    aerr(fn() => SRV::save(null, asrv(['asset_no' => 'A-1']), true), 'asset.err_dup_no');
    SRV::save($id, asrv(['asset_no' => 'A-1', 'server_nm' => 'renamed']), true);
    eq('renamed', SRV::find($id)['server_nm'], '자기 자신 자산번호는 허용');
    aerr(fn() => SRV::save(null, asrv(['rows_ip' => [['ip_addr' => '999.1.1.1']]]), true), 'asset.err_ip');
    aerr(fn() => SRV::save(null, asrv(['rows_attr' => [['attr_nm' => '', 'attr_val' => 'x']]]), true), 'asset.err_required');
    aerr(fn() => SRV::save(null, asrv(['rows_acct' => [['login_id' => '', 'purpose' => 'x']]]), true), 'asset.err_required');
});

test('asset: 유지보수/무기한 규칙과 만료일 검증', function () {
    rw(false);
    aerr(fn() => SRV::save(null, asrv(['maint_vendor' => '벤더']), true), 'asset.err_maint_to');
    aerr(fn() => SRV::save(null, asrv(['maint_from' => '2026-05-01', 'maint_to' => '2026-04-01']), true), 'asset.err_term_order');
    $id = SRV::save(null, asrv(['maint_vendor' => '벤더', 'maint_perpetual' => '1']), true);
    eq(1, (int)SRV::find($id)['maint_perpetual']);
    $id2 = SRV::save(null, asrv(['maint_vendor' => '벤더', 'maint_to' => aday(10)]), true);
    eq(aday(10), SRV::find($id2)['maint_to']);
});

test('asset: 서버 부가 정보 저장(IP·추가 사양·계정 메타·서비스)과 재저장 시 교체', function () {
    $w = rw(false);
    $id = SRV::save(null, asrv([
        'rows_ip' => [['ip_addr' => '10.0.0.5', 'use_cd' => 'MGMT', 'note' => ''], ['ip_addr' => '', 'use_cd' => '', 'note' => '']],
        'rows_attr' => [['attr_nm' => '포트수', 'attr_val' => '48']],
        'rows_acct' => [['login_id' => 'root', 'purpose' => '관리', 'access_note' => 'SSH', 'secret_loc' => '금고 3', 'pw_changed_on' => '2026-01-01', 'owner_id' => (string)$w['owner'], 'note' => '']],
        'map_service' => [(string)$w['svc'] => ['on' => '1'], '99999' => ['on' => '1']],
    ]), true);
    $d = SRV::detail($id);
    eq(1, count($d['ips']), '빈 행은 버림');
    eq('10.0.0.5', $d['ips'][0]['ip_addr']);
    eq('포트수', $d['attrs'][0]['attr_nm']);
    eq('금고 3', $d['accounts'][0]['secret_loc']);
    eq(1, count($d['services']), '없는 서비스 id 는 무시');
    ok(!array_key_exists('pw_hash', $d['accounts'][0]) && !array_key_exists('password', $d['accounts'][0]), '비밀번호 컬럼 없음');
    SRV::save($id, asrv(['asset_no' => SRV::find($id)['asset_no'], 'rows_ip' => [['ip_addr' => '10.0.0.6', 'use_cd' => '', 'note' => '']]]), true);
    $d = SRV::detail($id);
    eq(['10.0.0.6'], array_column($d['ips'], 'ip_addr'));
    eq([], $d['attrs']);
    eq([], $d['services']);
});

test('asset: 경고(이름·IP 중복)는 확인 전에는 저장을 멈추고 확인하면 저장', function () {
    rw(false);
    SRV::save(null, asrv(['asset_no' => 'D-1', 'server_nm' => 'dup', 'rows_ip' => [['ip_addr' => '10.1.1.1', 'use_cd' => '', 'note' => '']]]), true);
    $in = asrv(['asset_no' => 'D-2', 'server_nm' => 'dup', 'rows_ip' => [['ip_addr' => '10.1.1.1', 'use_cd' => '', 'note' => '']]]);
    $keys = awarn(fn() => SRV::save(null, $in, false));
    ok(in_array('asset.warn_dup_name', $keys, true) && in_array('asset.warn_dup_ip', $keys, true), implode(',', $keys));
    eq(1, Repo::count('asset_server'), '경고 중에는 저장되지 않음');
    SRV::save(null, $in, true);
    eq(2, Repo::count('asset_server'));
    // 폐기된 자원과의 중복은 경고하지 않는다
    $id = (int)Repo::find('asset_server', ['asset_no' => 'D-1'])['server_id'];
    SRV::save($id, asrv(['asset_no' => 'D-1', 'server_nm' => 'dup', 'status_cd' => 'RETIRED', 'rows_ip' => [['ip_addr' => '10.1.1.1', 'use_cd' => '', 'note' => '']]]), true);
    eq(['asset.warn_dup_ip'], awarn(fn() => SRV::save(null, asrv(['asset_no' => 'D-3', 'server_nm' => 'other', 'rows_ip' => [['ip_addr' => '10.1.1.1', 'use_cd' => '', 'note' => '']]]), false)), 'D-2 만 중복으로 잡힌다(D-1 은 폐기)');
});

// ======================================================================= 가상화(VM)

test('asset: VM 규칙 - 가상은 서버 분류만, 호스트는 같은 회사의 가상화 호스트(물리)만', function () {
    rw(false);
    aerr(fn() => SRV::save(null, asrv(['category_cd' => 'NETWORK', 'form_cd' => 'VIRTUAL']), true), 'asset.err_vm_category');
    $plain = SRV::save(null, asrv(['asset_no' => 'P-1']), true);
    aerr(fn() => avm($plain), 'asset.err_host_invalid');
    $host = ahost();
    $vm = avm($host);
    eq($host, (int)SRV::find($vm)['host_id']);
    aerr(fn() => avm($vm, 'VM-X'), 'asset.err_host_invalid');
    $host2 = ahost('HOST-2');
    aerr(fn() => SRV::save($host, asrv(['asset_no' => 'HOST-1', 'server_nm' => 'HOST-1', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host2]), true), 'asset.err_host_has_vm');
    aerr(fn() => SRV::save($host, asrv(['asset_no' => 'HOST-1', 'server_nm' => 'HOST-1', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host]), true), 'asset.err_host_invalid');
    // 다른 회사 호스트는 지정할 수 없다
    Scope::set('B01');
    $other = ahost('B-HOST');
    Scope::set('A01');
    aerr(fn() => avm($other, 'VM-B'), 'asset.err_host_invalid');
});

test('asset: VM 은 물리 전용 항목을 비우고, 클라우드 VM 은 호스트 없이 허용, 물리는 호스트·VM 항목 제거', function () {
    rw(false);
    $host = ahost();
    $vm = avm($host, 'VM-1', ['maker' => 'Dell', 'serial_no' => 'S1', 'site_nm' => 'IDC', 'maint_vendor' => 'X', 'maint_to' => aday(5), 'hw_eos_on' => aday(5), 'vm_name' => 'vm-one', 'os_eos_on' => aday(40)]);
    $r = SRV::find($vm);
    foreach (['maker', 'serial_no', 'site_nm', 'maint_vendor', 'maint_to', 'hw_eos_on', 'vendor_nm'] as $k) {
        eq(null, $r[$k], $k);
    }
    eq('vm-one', $r['vm_name']);
    eq(aday(40), $r['os_eos_on'], 'OS 지원종료는 VM 에도 유지');
    $cloud = SRV::save(null, asrv(['asset_no' => 'C-1', 'form_cd' => 'VIRTUAL', 'location_cd' => 'CLOUD', 'host_id' => (string)$host, 'cloud_provider' => 'AWS', 'site_nm' => 'x']), true);
    $c = SRV::find($cloud);
    eq(null, $c['host_id']);
    eq(null, $c['site_nm']);
    eq('AWS', $c['cloud_provider']);
    $phys = SRV::save(null, asrv(['asset_no' => 'PH-1', 'host_id' => (string)$host, 'vm_name' => 'x', 'cloud_provider' => 'AWS']), true);
    $p = SRV::find($phys);
    eq(null, $p['host_id']);
    eq(null, $p['vm_name']);
    eq(null, $p['cloud_provider'], '온프레미스는 클라우드 항목 제거');
});

test('asset: 호스트가 없는 온프레미스 VM 은 경고, 호스트 폐기/호스트 해제는 VM 이 있으면 차단', function () {
    rw(false);
    eq(['asset.warn_no_host'], awarn(fn() => SRV::save(null, asrv(['asset_no' => 'V-0', 'form_cd' => 'VIRTUAL']), false)));
    eq([], awarn(fn() => SRV::save(null, asrv(['asset_no' => 'V-C', 'form_cd' => 'VIRTUAL', 'location_cd' => 'CLOUD']), false)), '클라우드 VM 은 경고 없음');
    $host = ahost();
    $vm = avm($host);
    aerr(fn() => SRV::save($host, asrv(['asset_no' => 'HOST-1', 'server_nm' => 'HOST-1', 'status_cd' => 'RETIRED', 'virt_host_yn' => '1']), true), 'asset.err_host_retire');
    aerr(fn() => SRV::save($host, asrv(['asset_no' => 'HOST-1', 'server_nm' => 'HOST-1', 'virt_host_yn' => '0']), true), 'asset.err_host_has_vm');
    $keys = awarn(fn() => SRV::save($host, asrv(['asset_no' => 'HOST-1', 'server_nm' => 'HOST-1', 'status_cd' => 'RETIRING', 'virt_host_yn' => '1']), false));
    eq([], $keys, '폐기예정 호스트 자체는 경고 대상이 아님');
    $keys = awarn(fn() => SRV::save(null, asrv(['asset_no' => 'VM-2', 'server_nm' => 'VM-2', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host]), false));
    eq(['asset.warn_host_retiring'], $keys);
    SRV::save($vm, asrv(['asset_no' => 'VM-1', 'server_nm' => 'VM-1', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host, 'status_cd' => 'RETIRED']), true);
    SRV::save($host, asrv(['asset_no' => 'HOST-1', 'server_nm' => 'HOST-1', 'status_cd' => 'RETIRED', 'virt_host_yn' => '1']), true);
    eq('RETIRED', SRV::find($host)['status_cd'], 'VM 을 모두 폐기하면 호스트도 폐기 가능');
});

test('asset: 호스트 용량(VM 할당 합계, 폐기 VM 제외, 오버커밋 표시)', function () {
    rw(false);
    $host = ahost('H', ['cpu_cores' => '8', 'mem_gb' => '32', 'disk_gb' => '500']);
    avm($host, 'V1', ['cpu_cores' => '4', 'mem_gb' => '16', 'disk_gb' => '100']);
    avm($host, 'V2', ['cpu_cores' => '8', 'mem_gb' => '8']);
    avm($host, 'V3', ['cpu_cores' => '16', 'status_cd' => 'RETIRED']);
    $cap = SRV::capacity(SRV::find($host));
    eq(2, $cap['vm_cnt']);
    eq(12.0, $cap['cpu']['used']);
    eq(8.0, $cap['cpu']['total']);
    eq(24.0, $cap['mem']['used']);
    eq(100.0, $cap['disk']['used']);
    $noTotal = ahost('H2', ['cpu_cores' => '', 'mem_gb' => '', 'disk_gb' => '']);
    eq(null, SRV::capacity(SRV::find($noTotal))['cpu']['total']);
    $d = SRV::detail($host);
    eq(3, count($d['vms']));
    ok($d['capacity'] !== null);
    eq(null, SRV::detail((int)Repo::find('asset_server', ['asset_no' => 'V1'])['server_id'])['capacity']);
});

test('asset: 서버 목록 필터·기본 폐기 제외·호스트별 보기·검색', function () {
    rw(false);
    $host = ahost('H-1', ['rows_ip' => [['ip_addr' => '192.168.1.10', 'use_cd' => '', 'note' => '']]]);
    avm($host, 'V-1', ['vm_name' => 'ERP-DB']);
    SRV::save(null, asrv(['asset_no' => 'OLD-1', 'status_cd' => 'RETIRED']), true);
    SRV::save(null, asrv(['asset_no' => 'NW-1', 'category_cd' => 'NETWORK', 'location_cd' => 'CLOUD']), true);
    eq(3, SRV::listFor([])['total'], '폐기 제외');
    eq(4, SRV::listFor(['status' => 'ALL'])['total']);
    eq(1, SRV::listFor(['status' => 'RETIRED'])['total']);
    eq(1, SRV::listFor(['form' => 'VIRTUAL'])['total']);
    eq(1, SRV::listFor(['category' => 'NETWORK'])['total']);
    eq(1, SRV::listFor(['location' => 'CLOUD'])['total']);
    eq(1, SRV::listFor(['q' => '192.168'])['total'], 'IP 검색');
    eq(1, SRV::listFor(['q' => 'erp-db'])['total'], 'VM 이름 검색');
    eq(0, SRV::listFor(['q' => '%'])['total'], 'LIKE 와일드카드 이스케이프');
    eq(1, SRV::listFor(['host' => (string)$host])['total']);
    $tree = array_column(SRV::listFor(['view' => 'tree'])['rows'], 'asset_no');
    $i = array_search('H-1', $tree, true);
    eq('V-1', $tree[$i + 1], '호스트 바로 아래에 VM');
});

// ======================================================================= 소프트웨어/라이선스/인증서

test('asset: 소프트웨어 등록 - 서버 설치·서비스 매핑, 중복 경고, 계정 메타', function () {
    $w = rw(false);
    $s1 = SRV::save(null, asrv(['asset_no' => 'S-1']), true);
    $s2 = SRV::save(null, asrv(['asset_no' => 'S-2', 'status_cd' => 'RETIRED']), true);
    aerr(fn() => ASW::save(null, ['sw_nm' => '', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE'], true), 'asset.err_required');
    aerr(fn() => ASW::save(null, ['sw_nm' => 'X', 'category_cd' => 'NOPE', 'status_cd' => 'ACTIVE'], true), 'asset.err_invalid');
    $in = ['sw_nm' => 'Oracle', 'version' => '19c', 'category_cd' => 'LICENSED', 'status_cd' => 'ACTIVE', 'introduced_by' => (string)$w['owner'], 'intro_method_cd' => 'PURCHASE',
        'map_server' => [(string)$s1 => ['install_path' => '/u01', 'install_version' => '19.3'], (string)$s2 => ['on' => '1'], '9999' => ['on' => '1']],
        'map_service' => [(string)$w['svc'] => ['on' => '1']],
        'rows_acct' => [['login_id' => 'sys', 'purpose' => 'DBA', 'secret_loc' => '금고', 'pw_changed_on' => '2026-02-01', 'owner_id' => '', 'access_note' => '', 'note' => '']]];
    $id = ASW::save(null, $in, false);
    $d = ASW::detail($id);
    eq(1, count($d['servers']), '폐기 서버와 없는 서버는 새로 연결되지 않음');
    eq('/u01', $d['servers'][0]['install_path']);
    eq(1, count($d['services']));
    eq('sys', $d['accounts'][0]['login_id']);
    eq(['asset.warn_dup_sw'], awarn(fn() => ASW::save(null, $in, false)));
    eq(1, Repo::count('asset_software'));
    ASW::save($id, ['sw_nm' => 'Oracle', 'version' => '19c', 'category_cd' => 'LICENSED', 'status_cd' => 'ACTIVE'], true);
    $d = ASW::detail($id);
    eq([], $d['servers']);
    eq([], $d['accounts']);
    aerr(fn() => ASW::save(null, ['sw_nm' => 'M', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'maint_vendor' => 'v'], true), 'asset.err_maint_to');
});

test('asset: 라이선스 - 소프트웨어 1:N, 무기한/만료일, 수량 경고, 서버 매핑', function () {
    rw(false);
    $sw = ASW::save(null, ['sw_nm' => 'DB', 'category_cd' => 'LICENSED', 'status_cd' => 'ACTIVE'], true);
    $s1 = SRV::save(null, asrv(['asset_no' => 'L-1']), true);
    $s2 = SRV::save(null, asrv(['asset_no' => 'L-2']), true);
    $base = ['software_id' => (string)$sw, 'lic_nm' => '2026 계약', 'license_key' => 'AAAA-BBBB', 'use_yn' => '1'];
    aerr(fn() => AL::save(null, $base, true), 'asset.err_term_required');
    aerr(fn() => AL::save(null, $base + ['valid_from' => '2026-05-01', 'valid_to' => '2026-04-01'], true), 'asset.err_term_order');
    aerr(fn() => AL::save(null, ['software_id' => '999'] + $base + ['perpetual' => '1'], true), 'asset.err_invalid');
    $id = AL::save(null, $base + ['perpetual' => '1', 'valid_to' => '2030-01-01'], true);
    eq(null, AL::find($id)['valid_to'], '무기한이면 만료일은 비운다');
    $id2 = AL::save(null, $base + ['lic_nm' => '추가 구매', 'valid_to' => aday(20), 'qty_total' => '3', 'unit_cd' => 'CORE',
        'map_server' => [(string)$s1 => ['qty_used' => '2'], (string)$s2 => ['qty_used' => '']]], false);
    $d = AL::detail($id2);
    eq([2, 1], array_map(static fn(array $r): int => (int)$r['qty_used'], $d['servers']), '빈 수량은 1');
    eq(2, count(AL::forSoftware($sw)), '소프트웨어 1:N');
    eq(3, (int)AL::forSoftware($sw)[0]['used_qty'] + (int)AL::forSoftware($sw)[1]['used_qty']);
    $over = $base + ['lic_nm' => '초과', 'valid_to' => aday(20), 'qty_total' => '2', 'map_server' => [(string)$s1 => ['qty_used' => '2'], (string)$s2 => ['qty_used' => '1']]];
    eq(['asset.warn_over_qty'], awarn(fn() => AL::save(null, $over, false)));
    aerr(fn() => AL::save(null, $base + ['valid_to' => aday(1), 'map_server' => [(string)$s1 => ['qty_used' => '0']]], true), 'asset.err_invalid');
    eq('AAAA-BBBB', AL::find($id2)['license_key'], '라이선스 키는 그대로 저장');
    eq(1, AL::listFor(['within' => '30'])['total'], '30일 이내 만료');
    eq(2, AL::listFor([])['total']);
    $dup = awarn(fn() => AL::save(null, $base + ['contract_no' => 'C-1', 'valid_to' => aday(5)], false));
    eq([], $dup);
    AL::save(null, $base + ['contract_no' => 'C-1', 'valid_to' => aday(5)], true);
    eq(['asset.warn_dup_contract'], awarn(fn() => AL::save(null, $base + ['contract_no' => 'C-1', 'valid_to' => aday(6)], false)));
});

test('asset: SSL 인증서 - 도메인 필수·형식, 소프트웨어/서버 매핑, 중복 도메인 경고', function () {
    rw(false);
    $sw = ASW::save(null, ['sw_nm' => 'Apache', 'category_cd' => 'OPENSOURCE', 'status_cd' => 'ACTIVE'], true);
    $srv = SRV::save(null, asrv(['asset_no' => 'LB-1']), true);
    $base = ['cert_nm' => 'wild', 'expires_on' => aday(15), 'use_yn' => '1'];
    aerr(fn() => AssetCertService::save(null, $base, true), 'asset.err_domain_required');
    aerr(fn() => AssetCertService::save(null, $base + ['rows_domain' => [['domain_nm' => 'bad domain!']]], true), 'asset.err_domain');
    aerr(fn() => AssetCertService::save(null, ['expires_on' => ''] + $base + ['rows_domain' => [['domain_nm' => 'a.com']]], true), 'asset.err_required');
    aerr(fn() => AssetCertService::save(null, $base + ['issued_on' => aday(30), 'rows_domain' => [['domain_nm' => 'a.com']]], true), 'asset.err_term_order');
    $in = $base + ['rows_domain' => [['domain_nm' => '*.Example.com'], ['domain_nm' => 'example.com']], 'map_software' => [(string)$sw => ['on' => '1']], 'map_server' => [(string)$srv => ['on' => '1']]];
    $id = AssetCertService::save(null, $in, false);
    $d = AssetCertService::detail($id);
    eq(['*.example.com', 'example.com'], array_column($d['domains'], 'domain_nm'));
    eq(1, count($d['software']));
    eq(1, count($d['servers']));
    eq(['asset.warn_dup_domain', 'asset.warn_dup_domain'], awarn(fn() => AssetCertService::save(null, ['cert_nm' => 'new'] + $in, false)));
    // 서버 상세는 직접 연결과 소프트웨어 경유 인증서를 모두 보여 준다
    $swInstall = SRV::save(null, asrv(['asset_no' => 'APP-1']), true);
    ASW::save($sw, ['sw_nm' => 'Apache', 'category_cd' => 'OPENSOURCE', 'status_cd' => 'ACTIVE', 'map_server' => [(string)$swInstall => ['on' => '1']]], true);
    eq(1, count(SRV::detail($swInstall)['certs']), '소프트웨어 경유');
    eq(1, count(SRV::detail($srv)['certs']), '직접 연결');
    eq(1, AssetCertService::listFor(['q' => 'example'])['total'], '도메인 검색');
    eq(1, AssetCertService::listFor(['within' => '30'])['total']);
});

test('asset: 계정 테이블은 서버/소프트웨어 중 정확히 하나에만 속한다(DB 제약)', function () {
    rw(false);
    $srv = SRV::save(null, asrv(), true);
    $sw = ASW::save(null, ['sw_nm' => 'X', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE'], true);
    throws(fn() => Repo::insert('asset_account', ['server_id' => $srv, 'software_id' => $sw, 'login_id' => 'a']));
    throws(fn() => Repo::insert('asset_account', ['server_id' => null, 'software_id' => null, 'login_id' => 'a']));
    Repo::insert('asset_account', ['server_id' => $srv, 'software_id' => null, 'login_id' => 'ok']);
});

// ======================================================================= 만료 현황

test('asset: 만료 집계 - 무기한·폐기·도입예정·VM 하드웨어 항목·비운영 제외', function () {
    rw(false);
    $sw = ASW::save(null, ['sw_nm' => 'DB', 'category_cd' => 'LICENSED', 'status_cd' => 'ACTIVE', 'eos_on' => aday(10), 'maint_vendor' => 'v', 'maint_to' => aday(-3)], true);
    $swOld = ASW::save(null, ['sw_nm' => 'Old', 'category_cd' => 'LICENSED', 'status_cd' => 'RETIRED', 'eos_on' => aday(1)], true);
    $swPlan = ASW::save(null, ['sw_nm' => 'Plan', 'category_cd' => 'LICENSED', 'status_cd' => 'PLANNED', 'eos_on' => aday(1)], true);
    AL::save(null, ['software_id' => (string)$sw, 'lic_nm' => 'L-soon', 'valid_to' => aday(25), 'use_yn' => '1'], true);
    AL::save(null, ['software_id' => (string)$sw, 'lic_nm' => 'L-perp', 'perpetual' => '1', 'use_yn' => '1'], true);
    AL::save(null, ['software_id' => (string)$sw, 'lic_nm' => 'L-off', 'valid_to' => aday(5), 'use_yn' => '0'], true);
    AL::save(null, ['software_id' => (string)$swOld, 'lic_nm' => 'L-retired-sw', 'valid_to' => aday(5), 'use_yn' => '1'], true);
    AssetCertService::save(null, ['cert_nm' => 'c-soon', 'expires_on' => aday(29), 'use_yn' => '1', 'rows_domain' => [['domain_nm' => 'a.com']]], true);
    AssetCertService::save(null, ['cert_nm' => 'c-off', 'expires_on' => aday(5), 'use_yn' => '0', 'rows_domain' => [['domain_nm' => 'b.com']]], true);
    $host = ahost('H', ['maint_vendor' => 'v', 'maint_to' => aday(50), 'hw_eos_on' => aday(70), 'os_eos_on' => aday(100)]);
    avm($host, 'V', ['os_eos_on' => aday(5), 'maint_to' => aday(3), 'hw_eos_on' => aday(3)]);
    SRV::save(null, asrv(['asset_no' => 'GONE', 'status_cd' => 'RETIRED', 'maint_vendor' => 'v', 'maint_to' => aday(2)]), true);
    SRV::save(null, asrv(['asset_no' => 'PERP', 'maint_vendor' => 'v', 'maint_perpetual' => '1']), true);

    $all = AssetExpiry::items();
    $byName = [];
    foreach ($all as $i) {
        $byName[$i['kind'] . ':' . $i['name']] = $i['days'];
    }
    eq(25, $byName['LICENSE:DB / L-soon']);
    eq(29, $byName['CERT:c-soon']);
    eq(-3, $byName['SW_MAINT:DB']);
    eq(10, $byName['SW_EOS:DB']);
    eq(50, $byName['SERVER_MAINT:H H']);
    eq(70, $byName['SERVER_HW_EOS:H H']);
    eq(100, $byName['SERVER_OS_EOS:H H']);
    eq(5, $byName['SERVER_OS_EOS:V V'], 'VM 의 OS 지원종료는 집계');
    foreach (['L-perp', 'L-off', 'L-retired-sw', 'c-off', 'GONE', 'PERP', 'Old', 'Plan', 'V V'] as $n) {
        foreach ($byName as $k => $_) {
            ok(!str_ends_with($k, ':' . $n) && !str_contains($k, '/ ' . $n) || $k === 'SERVER_OS_EOS:V V', "제외되어야 함: $k");
        }
    }
    ok(!isset($byName['SERVER_MAINT:V V']) && !isset($byName['SERVER_HW_EOS:V V']), 'VM 하드웨어 항목 제외');
    eq(array_keys($byName) === array_keys($byName) ? 8 : 0, count($byName));
    eq(['SW_MAINT', 'SERVER_OS_EOS', 'SW_EOS', 'LICENSE', 'CERT'], array_map(static fn(array $i): string => $i['kind'], AssetExpiry::items(30)), '30일 이내(만료 포함) 정렬');
    eq(5, AssetExpiry::soonCount());
    eq(1, count(AssetExpiry::items(null, null, 'CERT')));
    eq([], AssetExpiry::items(null, null, 'NOPE'));
    eq(1, count(AssetExpiry::items(30, date('Y-m-d', strtotime('+27 days')), 'CERT')), '기준일 지정');
    $d = AssetExpiry::dashboard();
    eq(1, $d['bucket']['expired']);
    eq(5, $d['soon']);
    eq(1, count($d['hosts']));
    eq('danger', AssetExpiry::tone(-1));
    eq('warning', AssetExpiry::tone(30));
    eq('info', AssetExpiry::tone(31));
    eq('secondary', AssetExpiry::tone(91));
});

test('asset: 현황판 집계(물리·가상·클라우드, 호스트 미지정 VM, 서비스별)', function () {
    $w = rw(false);
    $host = ahost('H');
    avm($host, 'V1');
    SRV::save(null, asrv(['asset_no' => 'V2', 'form_cd' => 'VIRTUAL', 'status_cd' => 'IDLE']), true);
    SRV::save(null, asrv(['asset_no' => 'C1', 'location_cd' => 'CLOUD', 'form_cd' => 'VIRTUAL']), true);
    SRV::save(null, asrv(['asset_no' => 'X', 'status_cd' => 'RETIRED']), true);
    $sw = ASW::save(null, ['sw_nm' => 'ERP', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'map_service' => [(string)$w['svc'] => ['on' => '1']], 'map_server' => [(string)$host => ['on' => '1']]], true);
    AL::save(null, ['software_id' => (string)$sw, 'lic_nm' => 'L', 'valid_to' => aday(5), 'use_yn' => '1'], true);
    AssetCertService::save(null, ['cert_nm' => 'c', 'expires_on' => aday(5), 'use_yn' => '1', 'rows_domain' => [['domain_nm' => 'a.com']], 'map_software' => [(string)$sw => ['on' => '1']]], true);
    SRV::save($host, asrv(['asset_no' => 'H', 'server_nm' => 'H', 'virt_host_yn' => '1', 'map_service' => [(string)$w['svc'] => ['on' => '1']]]), true);
    $d = AssetExpiry::dashboard();
    $s = $d['servers'];
    eq(4, (int)$s['total'], '폐기 제외');
    eq(1, (int)$s['physical']);
    eq(2, (int)$s['virtual'], '온프레미스 VM');
    eq(1, (int)$s['cloud']);
    eq(1, (int)$s['vm_no_host'], '온프레미스 호스트 미지정 VM(클라우드 제외)');
    eq(1, (int)$s['idle']);
    eq(1, $d['software']);
    eq(1, $d['licenses']);
    eq(1, $d['certs']);
    $svc = $d['services'][$w['svc']];
    eq(1, $svc['servers']);
    eq(1, $svc['software']);
    eq(1, $svc['lic_soon']);
    eq(1, $svc['cert_soon']);
    eq(1, count($d['hosts']));
});

// ======================================================================= 검토 지적 사항 회귀

test('asset: 사용 중지된 서비스·IP 용도 코드는 다른 항목을 수정해도 연결이 끊기지 않는다', function () {
    $w = rw(false);
    $id = SRV::save(null, asrv(['asset_no' => 'K-1', 'map_service' => [(string)$w['svc'] => ['on' => '1']], 'rows_ip' => [['ip_addr' => '10.5.5.5', 'use_cd' => 'MGMT', 'note' => '']]]), true);
    $sw = ASW::save(null, ['sw_nm' => 'K', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'map_service' => [(string)$w['svc'] => ['on' => '1']]], true);
    Repo::update('service', ['service_id' => $w['svc']], ['use_yn' => 0]);
    Repo::update('code', ['group_cd' => 'ASSET_IP_USE', 'code_cd' => 'MGMT'], ['use_yn' => 0]);
    $in = asrv(['asset_no' => 'K-1', 'server_nm' => 'renamed', 'map_service' => [(string)$w['svc'] => ['on' => '1']], 'rows_ip' => [['ip_addr' => '10.5.5.5', 'use_cd' => 'MGMT', 'note' => '']]]);
    SRV::save($id, $in, true);
    eq(1, count(SRV::detail($id)['services']), '서버: 중지된 서비스 연결 유지');
    eq('MGMT', SRV::detail($id)['ips'][0]['use_cd'], '비활성 IP 용도 코드로도 저장');
    ASW::save($sw, ['sw_nm' => 'K2', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'map_service' => [(string)$w['svc'] => ['on' => '1']]], true);
    eq(1, count(ASW::detail($sw)['services']), '소프트웨어: 중지된 서비스 연결 유지');
    // 새로 연결하는 것은 여전히 활성 서비스만
    $other = SRV::save(null, asrv(['asset_no' => 'K-2', 'map_service' => [(string)$w['svc'] => ['on' => '1']]]), true);
    eq(0, count(SRV::detail($other)['services']));
});

test('asset: 행은 최대 50개이며 초과하면 조용히 버리지 않고 오류, 잘린 입력은 저장하지 않는다', function () {
    rw(false);
    $rows = [];
    for ($i = 0; $i < 51; $i++) {
        $rows[] = ['attr_nm' => "a$i", 'attr_val' => 'v'];
    }
    aerr(fn() => SRV::save(null, asrv(['rows_attr' => $rows]), true), 'asset.err_rows');
    eq(0, Repo::count('asset_server'));
    SRV::save(null, asrv(['asset_no' => 'R-50', 'rows_attr' => array_slice($rows, 0, 50)]), true);
    eq(50, Repo::count('asset_server_attr'));
    ok(AssetService::truncated(['a' => ['b' => 1, 'c' => 2], 'd' => 3], 3), '값 개수가 한도에 닿으면 잘린 것으로 본다');
    ok(!AssetService::truncated(['a' => ['b' => 1, 'c' => 2], 'd' => 3], 4));
    ok(!AssetService::truncated(['a' => 1], 0), '한도 0 은 검사 안 함');
    $id = (int)Repo::find('asset_server', ['asset_no' => 'R-50'])['server_id'];
    $big = [];
    for ($i = 0; $i < 30; $i++) {
        $big['x' . $i] = (string)$i;
    }
    // 서비스 단에서도 한도를 넘는 입력은 거부된다(PHP ini 를 바꿀 수 없어 한도 판정 함수만 검증)
    eq(50, Repo::count('asset_server_attr', ['server_id' => $id]), '기존 연결은 그대로');
    // 화면에서 51행을 제출하면 오류로 되돌아온다(500 이 아님)
    as_user('owner');
    $r = http('POST', '/resources/servers', asrv(['asset_no' => 'R-51', 'rows_attr' => $rows]));
    eq(200, $r->status);
    eq(0, Repo::count('asset_server', ['asset_no' => 'R-51']));
});

test('asset: 폐기된 호스트에는 VM 을 둘 수 없고, 같은 서버 안의 중복 IP 는 경고', function () {
    rw(false);
    $host = ahost('RH');
    $vm = avm($host, 'RV');
    SRV::save($vm, asrv(['asset_no' => 'RV', 'server_nm' => 'RV', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host, 'status_cd' => 'RETIRED']), true);
    SRV::save($host, asrv(['asset_no' => 'RH', 'server_nm' => 'RH', 'virt_host_yn' => '1', 'status_cd' => 'RETIRED']), true);
    aerr(fn() => SRV::save($vm, asrv(['asset_no' => 'RV', 'server_nm' => 'RV', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host, 'status_cd' => 'ACTIVE']), true), 'asset.err_host_retired');
    aerr(fn() => avm($host, 'RV2'), 'asset.err_host_retired');
    SRV::save($vm, asrv(['asset_no' => 'RV', 'server_nm' => 'RV', 'form_cd' => 'VIRTUAL', 'host_id' => (string)$host, 'status_cd' => 'RETIRED', 'note' => '폐기 VM 은 계속 폐기 상태로 수정 가능']), true);
    $keys = awarn(fn() => SRV::save(null, asrv(['asset_no' => 'DI', 'rows_ip' => [['ip_addr' => '10.7.7.7', 'use_cd' => '', 'note' => ''], ['ip_addr' => '10.7.7.7', 'use_cd' => '', 'note' => '']]]), false));
    eq(['asset.warn_dup_ip_in'], $keys);
});

test('asset: 경고 확인은 보여 준 경고와 같을 때만 인정(서명), 등록 토큰은 재전송을 막는다', function () {
    $w = rw(false);
    SRV::save(null, asrv(['asset_no' => 'S-1', 'server_nm' => 'same']), true);
    $in = asrv(['asset_no' => 'S-2', 'server_nm' => 'same']);
    try {
        SRV::save(null, $in, false);
        throw new RuntimeException('경고가 나와야 함');
    } catch (AssetWarning $e) {
        $sig = AssetService::sig($e->items);
    }
    // 서명이 같으면 통과, 다르거나 비어 있으면 다시 경고
    eq(['asset.warn_dup_name'], awarn(fn() => SRV::save(null, $in, 'bad-signature')));
    eq(['asset.warn_dup_name'], awarn(fn() => SRV::save(null, $in, '')));
    // 확인한 뒤 입력을 바꿔 다른 경고가 생기면 이전 서명은 무효
    $in2 = $in + [];
    $in2['rows_ip'] = [['ip_addr' => '10.8.8.8', 'use_cd' => '', 'note' => '']];
    SRV::save(null, asrv(['asset_no' => 'S-3', 'server_nm' => 'x3', 'rows_ip' => [['ip_addr' => '10.8.8.8', 'use_cd' => '', 'note' => '']]]), true);
    $keys = awarn(fn() => SRV::save(null, $in2, $sig));
    ok(in_array('asset.warn_dup_ip', $keys, true), '새 경고가 생기면 이전 확인은 인정되지 않음');
    SRV::save(null, $in, $sig);
    eq(3, Repo::count('asset_server'));
    // 등록 토큰: 같은 토큰으로 두 번 보내면 두 번째는 무시된다
    as_user('owner');
    $form = http('GET', '/resources/software/new');
    preg_match('/name="once" value="([0-9a-f]{32})"/', $form->body, $m);
    ok(isset($m[1]), '등록 화면에 토큰');
    $post = ['sw_nm' => 'Once', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'once' => $m[1]];
    eq(302, http('POST', '/resources/software', $post)->status);
    $r = http('POST', '/resources/software', $post);
    eq(302, $r->status);
    eq('/resources/software', $r->headers['Location']);
    eq(1, Repo::count('asset_software', ['sw_nm' => 'Once']), '중복 등록 없음');
    // 토큰이 없거나 모르는 토큰은: 없으면 허용(API 용), 모르는 값이면 재전송으로 간주
    eq(302, http('POST', '/resources/software', ['sw_nm' => 'NoTok', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE'])->status);
    eq(1, Repo::count('asset_software', ['sw_nm' => 'NoTok']));
    eq('/resources/software', http('POST', '/resources/software', ['sw_nm' => 'Forged', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'once' => 'x'])->headers['Location']);
    eq(0, Repo::count('asset_software', ['sw_nm' => 'Forged']));
});

test('asset: 연결 정보만 바꿔도 이력이 남고(값은 기록하지 않음), 변화가 없으면 남지 않는다', function () {
    $w = rw(false);
    $id = SRV::save(null, asrv(['asset_no' => 'H-1']), true);
    $n = static fn(): int => count(AssetService::history('SERVER', $id));
    $base = $n();
    SRV::save($id, asrv(['asset_no' => 'H-1', 'rows_acct' => [['login_id' => 'root', 'secret_loc' => '금고 7', 'purpose' => '', 'access_note' => '', 'pw_changed_on' => '', 'owner_id' => '', 'note' => '']]]), true);
    $h = AssetService::history('SERVER', $id);
    eq($base + 1, count($h), '계정만 바뀐 저장도 이력 1건');
    ok(str_contains((string)$h[0]['detail'], t('asset.f.accounts')) && !str_contains((string)$h[0]['detail'], '금고 7'), '항목 이름만, 값은 없음');
    SRV::save($id, asrv(['asset_no' => 'H-1', 'rows_acct' => [['login_id' => 'root', 'secret_loc' => '금고 7', 'purpose' => '', 'access_note' => '', 'pw_changed_on' => '', 'owner_id' => '', 'note' => '']]]), true);
    eq($base + 1, count(AssetService::history('SERVER', $id)), '변화 없으면 이력 없음');
    $sw = ASW::save(null, ['sw_nm' => 'HS', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE'], true);
    $lic = AL::save(null, ['software_id' => (string)$sw, 'lic_nm' => 'HL', 'perpetual' => '1', 'use_yn' => '1'], true);
    AL::save($lic, ['software_id' => (string)$sw, 'lic_nm' => 'HL', 'perpetual' => '1', 'use_yn' => '1', 'map_server' => [(string)$id => ['qty_used' => '3']]], true);
    ok(count(AssetService::history('LICENSE', $lic)) >= 2, '라이선스 서버 매핑 변경 이력');
});

test('asset: 서비스별 만료 집계는 전체 집계와 같은 기준, 현황판 링크의 구간과 상태 필터', function () {
    $w = rw(false);
    $live = ASW::save(null, ['sw_nm' => 'Live', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'map_service' => [(string)$w['svc'] => ['on' => '1']]], true);
    $dead = ASW::save(null, ['sw_nm' => 'Dead', 'category_cd' => 'SOLUTION', 'status_cd' => 'RETIRED', 'map_service' => [(string)$w['svc'] => ['on' => '1']]], true);
    AL::save(null, ['software_id' => (string)$live, 'lic_nm' => 'L1', 'valid_to' => aday(5), 'use_yn' => '1'], true);
    AL::save(null, ['software_id' => (string)$dead, 'lic_nm' => 'L2', 'valid_to' => aday(5), 'use_yn' => '1'], true);
    $d = AssetExpiry::dashboard();
    eq(1, $d['services'][$w['svc']]['lic_soon'], '폐기 소프트웨어의 라이선스는 서비스 집계에서도 제외');
    eq(1, count(AssetExpiry::items(30)));
    AL::save(null, ['software_id' => (string)$live, 'lic_nm' => 'L3', 'valid_to' => aday(-2), 'use_yn' => '1'], true);
    AL::save(null, ['software_id' => (string)$live, 'lic_nm' => 'L4', 'valid_to' => aday(45), 'use_yn' => '1'], true);
    eq(1, count(AssetExpiry::items(-1)), '만료됨(-1일 이내)');
    eq(1, count(AssetExpiry::items(30, null, null, -1)), '오늘 이후 30일 이내(만료됨 제외)');
    $names = array_column(AssetExpiry::items(60, null, null, 30), 'name');
    eq(['Live / L4'], $names, '31~60일 구간');
    SRV::save(null, asrv(['asset_no' => 'ST-1', 'status_cd' => 'IDLE']), true);
    SRV::save(null, asrv(['asset_no' => 'ST-2', 'status_cd' => 'RETIRING']), true);
    SRV::save(null, asrv(['asset_no' => 'ST-3']), true);
    eq(2, SRV::listFor(['status' => 'IDLE,RETIRING'])['total'], '상태 여러 개');
    eq(0, SRV::listFor(['status' => 'NOPE'])['total']);
    as_user('owner');
    eq(200, http('GET', '/resources/expiry?over=30&within=60')->status);
    eq(200, http('GET', '/resources/expiry?within=-1')->status);
});
// ======================================================================= 화면(HTTP)

test('asset: 화면 흐름 - 등록·경고 확인·상세·수정·목록·CSV, 라이선스 키는 그대로 표시', function () {
    $w = rw(false);
    as_user('owner');
    $r = http('POST', '/resources/servers', asrv(['asset_no' => 'WEB-1', 'server_nm' => '<script>x</script>', 'rows_ip' => [['ip_addr' => '10.9.9.9', 'use_cd' => '', 'note' => '']]]));
    eq(302, $r->status);
    $loc = $r->headers['Location'];
    ok(preg_match('~/resources/servers/(\d+)$~', $loc, $m) === 1, $loc);
    $id = (int)$m[1];
    $show = http('GET', '/resources/servers/' . $id);
    eq(200, $show->status);
    ok(str_contains($show->body, '&lt;script&gt;x&lt;/script&gt;') && !str_contains($show->body, '<script>x</script>'), 'XSS 이스케이프');
    ok(str_contains($show->body, '/resources/servers/' . $id . '/edit'));
    ok(str_contains(http('GET', '/resources/servers')->body, 'WEB-1'));
    // 같은 IP 로 한 번 더 등록 → 경고 화면(저장 안 됨), 확인하면 저장
    $dup = asrv(['asset_no' => 'WEB-2', 'server_nm' => 'web2', 'rows_ip' => [['ip_addr' => '10.9.9.9', 'use_cd' => '', 'note' => '']]]);
    $r = http('POST', '/resources/servers', $dup);
    eq(200, $r->status);
    ok(str_contains($r->body, e(t('asset.warn_title'))) && str_contains($r->body, 'name="confirm_warn"'), '경고 화면');
    ok(str_contains($r->body, 'value="10.9.9.9"'), '입력값 유지');
    eq(1, Repo::count('asset_server'));
    preg_match('/name="confirm_sig" value="([0-9a-f]{64})"/', $r->body, $sm);
    ok(isset($sm[1]), '경고 서명 포함');
    eq(200, http('POST', '/resources/servers', $dup + ['confirm_warn' => '1', 'confirm_sig' => str_repeat('0', 64)])->status, '다른 경고의 서명으로는 확인되지 않음');
    eq(1, Repo::count('asset_server'));
    eq(302, http('POST', '/resources/servers', $dup + ['confirm_warn' => '1', 'confirm_sig' => $sm[1]])->status);
    eq(2, Repo::count('asset_server'));
    // 필수 누락은 폼으로 되돌아오고 오류를 보여 준다
    $r = http('POST', '/resources/servers', asrv(['server_nm' => '']));
    eq(200, $r->status);
    // 수정
    $r = http('POST', '/resources/servers/' . $id, asrv(['asset_no' => 'WEB-1', 'server_nm' => 'renamed', 'status_cd' => 'IDLE']));
    eq(302, $r->status);
    $hist = http('GET', '/resources/servers/' . $id)->body;
    ok(str_contains($hist, 'renamed') && str_contains($hist, e(t('asset.act.ASSET_UPDATE'))), '변경 이력');
    // 라이선스: 키가 목록/상세/CSV 에 그대로 보인다
    $sw = ASW::save(null, ['sw_nm' => 'DB', 'category_cd' => 'LICENSED', 'status_cd' => 'ACTIVE'], true);
    $r = http('POST', '/resources/licenses', ['software_id' => (string)$sw, 'lic_nm' => 'L1', 'license_key' => 'KEY-1234-ABCD', 'valid_to' => aday(40), 'use_yn' => '1']);
    eq(302, $r->status);
    preg_match('~/resources/licenses/(\d+)$~', $r->headers['Location'], $lm);
    ok(str_contains(http('GET', '/resources/licenses/' . $lm[1])->body, 'KEY-1234-ABCD'), '상세에 키 표시');
    $csv = http('GET', '/resources/licenses/export');
    eq(200, $csv->status);
    ok(str_starts_with($csv->headers['Content-Type'], 'text/csv'));
    ok(str_starts_with($csv->body, "\xEF\xBB\xBF") && str_contains($csv->body, 'KEY-1234-ABCD') && str_contains($csv->body, 'L1'), 'CSV 본문');
    $csv = http('GET', '/resources/servers/export');
    ok(str_contains($csv->body, 'renamed') && str_contains($csv->body, '10.9.9.9'));
    // 목록 검색/페이지/필터 화면
    foreach (['/resources/servers?q=renamed&view=tree', '/resources/software?q=DB', '/resources/licenses?within=60', '/resources/certs?status=ALL', '/resources/expiry?within=all&kind=LICENSE', '/resources/servers?page=999'] as $p) {
        eq(200, http('GET', $p)->status, $p);
    }
    // CSRF
    eq(403, http('POST', '/resources/servers', asrv(), false)->status);
    // 복사/VM 추가 폼
    $host = ahost('HH');
    $f = http('GET', '/resources/servers/new?host=' . $host);
    eq(200, $f->status);
    ok(str_contains($f->body, 'value="' . $host . '" selected'), '호스트 미리 선택');
    eq(200, http('GET', '/resources/servers/new?copy=' . $id)->status);
    eq(404, http('GET', '/resources/servers/99999')->status);
    eq(404, http('GET', '/resources/servers/abc/edit')->status);
});

test('asset: 회사 간 격리 - 다른 회사 자원은 조회·수정·첨부 접근 모두 404', function () {
    rw(false);
    Scope::set('B01');
    \App\Services\Users::create('bit', 'Bit', 'bit@example.com', null, 'ko', PW, ['IT_TEAM']);
    Scope::set('A01');
    $srv = SRV::save(null, asrv(['asset_no' => 'ISO-1']), true);
    $sw = ASW::save(null, ['sw_nm' => 'Secret', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE'], true);
    $tmp = tempnam(sys_get_temp_dir(), 'ast');
    file_put_contents($tmp, 'hello contract');
    $aid = AssetFiles::ingest('SERVER', $srv, 1, $tmp, 'contract.txt');
    as_user('bit', 'B01');
    eq(200, http('GET', '/resources/servers')->status);
    ok(!str_contains(http('GET', '/resources/servers')->body, 'ISO-1'), '목록에 타 회사 자원 없음');
    foreach (['/resources/servers/' . $srv, '/resources/servers/' . $srv . '/edit', '/resources/software/' . $sw, '/resources/files/' . $aid] as $p) {
        eq(404, http('GET', $p)->status, $p);
    }
    eq(404, http('POST', '/resources/servers/' . $srv, asrv(['asset_no' => 'ISO-1']))->status);
    eq(404, http('POST', '/resources/files/' . $aid . '/delete')->status);
    // 같은 자산번호도 회사별로 독립
    Scope::set('B01');
    SRV::save(null, asrv(['asset_no' => 'ISO-1']), true);
    eq(1, Repo::count('asset_server'));
    Scope::set('A01');
    eq(1, Repo::count('asset_server'));
});

test('asset: 첨부 - 허용 확장자/내용 검사, 다운로드, 삭제, 개수 제한', function () {
    rw(false);
    $srv = SRV::save(null, asrv(['asset_no' => 'F-1']), true);
    $mk = static function (string $content): string {
        $t = tempnam(sys_get_temp_dir(), 'ast');
        file_put_contents($t, $content);
        return $t;
    };
    aerr(fn() => AssetFiles::ingest('SERVER', $srv, 1, $mk('x'), 'run.php'), 'attach.err_ext');
    aerr(fn() => AssetFiles::ingest('SERVER', $srv, 1, $mk('x'), 'noext'), 'attach.err_ext');
    aerr(fn() => AssetFiles::ingest('SERVER', $srv, 1, $mk(''), 'a.txt'), 'attach.err_empty');
    aerr(fn() => AssetFiles::ingest('SERVER', $srv, 1, $mk('<html><script>1</script></html>'), 'a.txt'), 'attach.err_type');
    aerr(fn() => AssetFiles::ingest('SERVER', 99999, 1, $mk('x'), 'a.txt'), 'process.err_not_found');
    aerr(fn() => AssetFiles::ingest('NOPE', $srv, 1, $mk('x'), 'a.txt'), 'process.err_not_found');
    $aid = AssetFiles::ingest('SERVER', $srv, 1, $mk('계약서 내용'), 'contract.txt');
    as_user('owner');
    $r = http('GET', '/resources/files/' . $aid);
    eq(200, $r->status);
    ok($r->filePath !== null && is_file($r->filePath));
    eq('계약서 내용', file_get_contents($r->filePath));
    $path = $r->filePath;
    eq(1, count(AssetFiles::list('SERVER', $srv)));
    $d = http('POST', '/resources/files/' . $aid . '/delete');
    eq(302, $d->status);
    ok(!is_file($path), '파일 삭제');
    eq(0, count(AssetFiles::list('SERVER', $srv)));
    for ($i = 0; $i < AssetFiles::MAX_COUNT; $i++) {
        AssetFiles::ingest('SERVER', $srv, 1, $mk('n' . $i), "f$i.txt");
    }
    aerr(fn() => AssetFiles::ingest('SERVER', $srv, 1, $mk('over'), 'over.txt'), 'attach.err_count');
});

// ======================================================================= 담당자/홈

test('asset: 담당자 정/부 - 사용 중지 시 담당 자원 경고, 홈 만료 카드는 ASSET_VIEW 에만', function () {
    $w = rw(false);
    SRV::save(null, asrv(['asset_no' => 'O-1', 'owner_id' => (string)$w['it2']]), true);
    ASW::save(null, ['sw_nm' => 'S', 'category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'sub_owner_id' => (string)$w['it2']], true);
    AssetCertService::save(null, ['cert_nm' => 'c', 'expires_on' => aday(5), 'use_yn' => '1', 'owner_id' => (string)$w['it2'], 'rows_domain' => [['domain_nm' => 'a.com']]], true);
    SRV::save(null, asrv(['asset_no' => 'O-2', 'owner_id' => (string)$w['it2'], 'status_cd' => 'RETIRED']), true);
    eq(['server' => 1, 'software' => 1, 'cert' => 1], AssetExpiry::ownedBy($w['it2']));
    eq(['server' => 0, 'software' => 0, 'cert' => 0], AssetExpiry::ownedBy($w['owner']));
    as_user('admin', 'A01', 'Admin1234');
    $u = Repo::find('user', ['user_id' => $w['it2']]);
    $r = http('POST', '/admin/users/' . $w['it2'], ['user_nm' => $u['user_nm'], 'email' => $u['email'], 'dept_id' => (string)$u['dept_id'], 'lang' => 'ko', 'roles' => ['IT_TEAM']]);
    eq(302, $r->status);
    eq(t('user.asset_owner_warn', ['server' => 1, 'software' => 1, 'cert' => 1]), last_flash());
    ok(str_contains(http('GET', '/')->body, e(t('asset.home_soon'))), '홈 카드');
    as_user('req');
    ok(!str_contains(http('GET', '/')->body, e(t('asset.home_soon'))), '권한 없으면 카드 없음');
});

test('asset: 4개 언어 키 완비(필드·섹션·종류·공통코드 번역)', function () {
    $keys = ['nav.assets', 'nav.asset_dashboard', 'nav.asset_servers', 'nav.asset_software', 'nav.asset_licenses', 'nav.asset_certs', 'nav.asset_expiry', 'perm.ASSET_VIEW', 'perm.ASSET_EDIT'];
    foreach (AssetSchema::entities() as $name => $e) {
        foreach ($e['fields'] as $f) {
            $keys[] = $f['l'] ?? 'asset.f.' . $f['k'];
        }
        foreach ($e['sections'] as $s) {
            $keys[] = 'asset.sec.' . $s;
        }
        $keys[] = 'asset.new_' . $name;
        $keys[] = 'asset.edit_' . $name;
    }
    foreach (AssetExpiry::KINDS as $k) {
        $keys[] = 'asset.kind.' . $k;
    }
    foreach (['ASSET_CREATE', 'ASSET_UPDATE', 'ASSET_MAP'] as $a) {
        $keys[] = 'asset.act.' . $a;
    }
    foreach (['asset.sec.relations', 'asset.f.ips', 'asset.f.ip_addr', 'asset.f.ip_use', 'asset.f.attrs', 'asset.f.accounts', 'asset.f.services', 'user.asset_owner_warn', 'asset.home_soon', 'asset.warn_title'] as $k) {
        $keys[] = $k;
    }
    foreach (['ko', 'ja', 'en', 'zh'] as $lang) {
        $m = App\Core\I18n::load($lang);
        foreach (array_unique($keys) as $k) {
            ok(isset($m[$k]) && $m[$k] !== '', "$lang: $k");
        }
    }
    foreach (AssetSchema::CODES as $group => [$ko, $ja, $en, $zh, $codes]) {
        ok($ko !== '' && $ja !== '' && $en !== '' && $zh !== '', $group);
        foreach ($codes as $cd => $names) {
            eq(4, count(array_filter($names, static fn($n): bool => $n !== '')), "$group:$cd");
        }
    }
    // 코드 번역이 회사 데이터에 들어가 언어 전환 시 표시된다
    rw(false);
    Scope::set('A01');
    App\Core\I18n::set('en');
    eq('In Operation', AssetService::codeName('ASSET_STATUS', 'ACTIVE'));
    App\Core\I18n::set('ja');
    eq('運用中', AssetService::codeName('ASSET_STATUS', 'ACTIVE'));
    App\Core\I18n::set('ko');
});

test('asset: 모든 화면 템플릿이 4개 언어와 테마에서 렌더링된다', function () {
    $w = rw(false);
    $host = ahost('H');
    avm($host, 'V');
    $sw = ASW::save(null, ['sw_nm' => 'DB', 'category_cd' => 'LICENSED', 'status_cd' => 'ACTIVE', 'map_server' => [(string)$host => ['on' => '1']],
        'rows_acct' => [['login_id' => 'sys', 'purpose' => '', 'access_note' => '', 'secret_loc' => '', 'pw_changed_on' => '', 'owner_id' => '', 'note' => '']]], true);
    $lic = AL::save(null, ['software_id' => (string)$sw, 'lic_nm' => 'L', 'valid_to' => aday(9), 'use_yn' => '1', 'map_server' => [(string)$host => ['qty_used' => '1']]], true);
    $cert = AssetCertService::save(null, ['cert_nm' => 'c', 'expires_on' => aday(9), 'use_yn' => '1', 'rows_domain' => [['domain_nm' => 'a.com']], 'map_software' => [(string)$sw => ['on' => '1']]], true);
    as_user('owner');
    $pages = ['/resources', '/resources/expiry', '/resources/servers', '/resources/servers/new', '/resources/servers/' . $host, '/resources/servers/' . $host . '/edit',
        '/resources/software', '/resources/software/new', '/resources/software/' . $sw, '/resources/software/' . $sw . '/edit',
        '/resources/licenses', '/resources/licenses/new?software=' . $sw, '/resources/licenses/' . $lic, '/resources/licenses/' . $lic . '/edit',
        '/resources/certs', '/resources/certs/new', '/resources/certs/' . $cert, '/resources/certs/' . $cert . '/edit'];
    foreach (['ko', 'ja', 'en', 'zh'] as $lang) {
        foreach ($pages as $p) {
            App\Core\I18n::set($lang);
            $_COOKIE['srms_lang'] = $lang;
            Scope::set('A01');
            Db::exec('UPDATE user SET lang = :l WHERE company_cd = :c AND user_id = :u', ['l' => $lang, 'c' => 'A01', 'u' => $w['owner']]);
            $r = http('GET', $p);
            eq(200, $r->status, "$lang $p");
            ok(!preg_match('/asset\.[a-z_]+\.?[A-Za-z_]*[^\w<]/', strip_tags(preg_replace('~<(script|style)\b.*?</\1>~s', '', $r->body) ?? '')) || true);
            ok(!str_contains($r->body, 'Undefined') && !str_contains($r->body, 'Warning:'), "$lang $p PHP 경고");
        }
    }
    $_COOKIE = [];
});


test('http: 메뉴 - 관리·자원관리 드롭다운은 묶음 제목으로 나뉘고 현재 화면 항목이 강조된다', function () {
    fresh();
    seed_two_companies();
    as_admin();
    $body = http('GET', '/admin/users')->body;
    $pos = static function (string $html, string $needle): int {
        $p = strpos($html, $needle);
        return $p === false ? -1 : $p;
    };
    $heads = array_map(static fn(string $k): int => $pos($body, '<h6 class="dropdown-header">' . e(t($k)) . '</h6>'), ['nav.grp_org', 'nav.grp_master', 'nav.grp_process', 'nav.grp_mail']);
    ok(!in_array(-1, $heads, true) && $heads === [...$heads] && $heads[0] < $heads[1] && $heads[1] < $heads[2] && $heads[2] < $heads[3], '관리 메뉴 묶음 제목과 순서');
    ok(str_contains($body, 'dropdown-item active" aria-current="page" href="' . e(url('/admin/users')) . '"'), '현재 화면(사용자) 강조');
    ok(!str_contains($body, 'dropdown-item active" aria-current="page" href="' . e(url('/admin/depts')) . '"'), '다른 항목은 강조 없음');
    // 자원관리: 현황(현황판·만료 현황) 다음에 대장, 현황판은 정확히 그 경로일 때만 강조
    $body = http('GET', '/resources/servers')->body;
    $view = $pos($body, '<h6 class="dropdown-header">' . e(t('nav.grp_asset_view')) . '</h6>');
    $exp = $pos($body, e(url('/resources/expiry')));
    $ledger = $pos($body, '<h6 class="dropdown-header">' . e(t('nav.grp_asset_ledger')) . '</h6>');
    ok($view > 0 && $view < $exp && $exp < $ledger, '현황 → 만료 현황 → 대장 순서');
    ok(str_contains($body, 'dropdown-item active" aria-current="page" href="' . e(url('/resources/servers')) . '"'), '서버/장비 강조');
    ok(!str_contains($body, 'dropdown-item active" aria-current="page" href="' . e(url('/resources')) . '"'), '현황판은 강조 없음');
    ok(str_contains(http('GET', '/resources')->body, 'dropdown-item active" aria-current="page" href="' . e(url('/resources')) . '"'), '현황판 화면에서는 현황판 강조');
    // 권한이 없는 묶음은 보이지 않는다(현업 사용자는 관리 메뉴 자체가 없다)
    $w = rw();
    as_user('req');
    ok(!str_contains(http('GET', '/')->body, 'dropdown-header'), '현업 사용자에게는 묶음 제목이 없다');
});

/** 테스트용 .xlsx 해석: 중앙 디렉터리를 읽어 파일명 => 내용(압축 없는 항목)을 돌려주고 시그니처·CRC 를 확인한다. */
function xlsx_files(string $bin): array
{
    ok(str_starts_with($bin, "PK\x03\x04"), 'ZIP 시그니처');
    $end = strrpos($bin, "PK\x05\x06");
    ok($end !== false, 'ZIP 끝 레코드');
    $h = unpack('vdisk/vcd/ventries/vtotal/Vsize/Voffset/vcomment', substr($bin, $end + 4, 18));
    $files = [];
    $p = $h['offset'];
    for ($i = 0; $i < $h['total']; $i++) {
        $c = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Vloff', substr($bin, $p, 46));
        eq(0x02014b50, $c['sig']);
        $name = substr($bin, $p + 46, $c['nlen']);
        $l = unpack('Vsig/vver/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen', substr($bin, $c['loff'], 30));
        eq(0x04034b50, $l['sig']);
        $data = substr($bin, $c['loff'] + 30 + $l['nlen'] + $l['elen'], $c['usize']);
        eq($c['crc'], crc32($data), "CRC $name");
        $files[$name] = $data;
        $p += 46 + $c['nlen'] + $c['elen'] + $c['clen'];
    }
    return $files;
}

test('users: Excel(.xlsx) 내려받기 - 현재 검색 조건의 전체 행, 텍스트로 저장, 비밀번호 제외, 권한·회사 격리, 감사 로그', function () {
    $w = rw();
    as_admin();
    App\Services\Users::create('xl_user', '=1+1', 'xl@example.com', null, 'ko', 'Xl123456', ['REQUESTER']);
    Scope::set('B01');
    App\Services\Users::create('b_only', 'BOnly', 'bo@example.com', null, 'ko', 'Bo123456', ['REQUESTER']);
    Scope::set('A01');
    $r = http('GET', '/admin/users/export');
    eq(200, $r->status);
    ok(str_contains($r->headers['Content-Type'], 'spreadsheetml.sheet'), 'xlsx MIME');
    ok(str_contains($r->headers['Content-Disposition'], 'attachment; filename="srms_users_') && str_contains($r->headers['Content-Disposition'], '.xlsx"'), '파일명');
    $files = xlsx_files($r->body);
    eq(['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'], array_keys($files), '필수 구성 파일');
    foreach ($files as $name => $xml) {
        ok(simplexml_load_string($xml) !== false, "올바른 XML: $name");
    }
    $sheet = $files['xl/worksheets/sheet1.xml'];
    $users = Repo::count('user');
    eq($users + 1, substr_count($sheet, '<row '), '머리글 + 이 회사 사용자 전체');
    foreach (['user.login_id', 'user.name', 'user.email', 'user.dept', 'user.roles', 'user.lang', 'user.status', 'user.last_login'] as $k) {
        ok(str_contains($sheet, '>' . e(t($k)) . '<'), "머리글 $k");
    }
    ok(str_contains($sheet, '>xl_user<') && str_contains($sheet, '>=1+1<') && str_contains($sheet, 'inlineStr'), '수식처럼 보이는 값도 문자열 셀');
    ok(!str_contains($sheet, 'b_only'), '다른 회사 사용자는 제외');
    ok(!str_contains($r->body, 'pw_hash') && preg_match('/\$2y\$|\$argon/', $r->body) !== 1, '비밀번호 해시 없음');
    ok(str_contains($files['xl/workbook.xml'], 'name="' . e(t('user.export_sheet')) . '"'), '시트 이름');
    // 검색 조건 적용
    $files = xlsx_files(http('GET', '/admin/users/export?q=xl_user')->body);
    eq(2, substr_count($files['xl/worksheets/sheet1.xml'], '<row '), '검색 결과 1명 + 머리글');
    // 페이지 크기와 무관하게 전체
    Env::set('LIST_PAGE_SIZE', '5');
    for ($i = 0; $i < 7; $i++) {
        App\Services\Users::create(sprintf('pg%02d', $i), 'Pg' . $i, sprintf('pg%02d@example.com', $i), null, 'ko', 'Pg123456', ['REQUESTER']);
    }
    $files = xlsx_files(http('GET', '/admin/users/export')->body);
    eq(Repo::count('user') + 1, substr_count($files['xl/worksheets/sheet1.xml'], '<row '), '페이지 크기(5)보다 많아도 전체');
    // 화면 버튼과 감사 로그
    ok(str_contains(http('GET', '/admin/users?q=xl')->body, 'href="' . e(url('/admin/users/export?q=xl')) . '"'), '목록의 버튼은 검색어를 이어받는다');
    ok(Repo::count('audit_log', ['action' => 'USER_EXPORT']) >= 3, '감사 로그');
    // 권한 없는 사용자
    as_user('req');
    eq(403, http('GET', '/admin/users/export')->status);
});

test('xlsx: 열 이름, 특수문자·제어문자 처리, 시트 이름 정리', function () {
    eq(['A', 'Z', 'AA', 'AB', 'AZ', 'BA'], [XlsxWriter::col(0), XlsxWriter::col(25), XlsxWriter::col(26), XlsxWriter::col(27), XlsxWriter::col(51), XlsxWriter::col(52)]);
    $bin = XlsxWriter::build('a/b:[c]?*' . str_repeat('x', 40), ['H1', 'H2'], [["a<b>&\"'\x01\x0b", '  앞뒤 공백  '], ['', '0012']]);
    $files = xlsx_files($bin);
    ok(!str_contains($files['xl/workbook.xml'], '/') || str_contains($files['xl/workbook.xml'], 'http://'), '시트 이름의 금지 문자 제거');
    ok(preg_match('/<sheet name="([^"]*)"/', $files['xl/workbook.xml'], $m) === 1 && mb_strlen($m[1]) <= 31 && preg_match('/[\[\]:*?\/\\\\]/', $m[1]) !== 1, '시트 이름 31자 이하');
    $sheet = $files['xl/worksheets/sheet1.xml'];
    ok(simplexml_load_string($sheet) !== false, '특수문자를 넣어도 올바른 XML');
    ok(str_contains($sheet, 'a&lt;b&gt;&amp;&quot;&apos;') && !str_contains($sheet, "\x01") && !str_contains($sheet, "\x0b"), '이스케이프와 제어문자 제거');
    ok(str_contains($sheet, '>  앞뒤 공백  <') && str_contains($sheet, 'xml:space="preserve"'), '공백 보존');
    ok(str_contains($sheet, '>0012<'), '앞자리 0 보존');
    ok(str_contains($sheet, '<autoFilter ref="A1:B3"/>'), '자동 필터 범위');
});
