<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Repo;

/** 자원관리 공통: 입력 수집·검증(스키마 기반), 저장, 변경 이력, 조회용 목록. */
final class AssetService
{
    public const GROUPS = ['SERVER' => 'server', 'SOFTWARE' => 'software', 'LICENSE' => 'license', 'CERT' => 'cert'];

    public static function uid(): ?int
    {
        $u = Auth::user();
        return $u === null ? null : (int)$u['user_id'];
    }

    /** @return array<string,list<array<string,mixed>>> 그룹 => 코드 행(비활성 포함) */
    public static function codes(): array
    {
        $out = [];
        foreach (Repo::query(
            'SELECT group_cd, code_cd, code_nm, use_yn FROM code WHERE company_cd = :company_cd AND group_cd LIKE \'ASSET\\_%\' ESCAPE \'\\\' ORDER BY group_cd, sort_no, code_cd'
        ) as $r) {
            $out[(string)$r['group_cd']][] = $r;
        }
        return $out;
    }

    public static function codeName(string $group, ?string $cd): string
    {
        if ($cd === null || $cd === '') {
            return '';
        }
        foreach (Repo::list('code', ['group_cd' => $group, 'code_cd' => $cd]) as $r) {
            return master_name('CODE', $group . ':' . $cd, (string)$r['code_nm']);
        }
        return $cd;
    }

    /** @return array<string,string> 코드 => 표시 이름 (활성 코드 + 현재 값) */
    public static function codeOptions(string $group, ?string $current = null): array
    {
        $out = [];
        foreach (self::codes()[$group] ?? [] as $r) {
            if ((int)$r['use_yn'] === 1 || (string)$r['code_cd'] === $current) {
                $out[(string)$r['code_cd']] = master_name('CODE', $group . ':' . $r['code_cd'], (string)$r['code_nm']);
            }
        }
        return $out;
    }

    /** @return array<int,string> */
    public static function userNames(): array
    {
        return array_column(Repo::list('user'), 'user_nm', 'user_id');
    }

    /** @return array<int,string> */
    public static function deptNames(): array
    {
        return array_column(Repo::list('dept'), 'dept_nm', 'dept_id');
    }

    /** @return array<int,string> 서버 id => `자산번호 이름` (폐기 제외 옵션) */
    public static function serverOptions(bool $hostsOnly = false, ?int $include = null): array
    {
        $out = [];
        foreach (Repo::query(
            'SELECT server_id, asset_no, server_nm, status_cd, virt_host_yn, form_cd FROM asset_server WHERE company_cd = :company_cd ORDER BY asset_no'
        ) as $r) {
            $id = (int)$r['server_id'];
            if ($hostsOnly && !((int)$r['virt_host_yn'] === 1 && $r['form_cd'] === 'PHYSICAL') && $id !== $include) {
                continue;
            }
            if ($r['status_cd'] === 'RETIRED' && $id !== $include) {
                continue;
            }
            $out[$id] = $r['asset_no'] . ' ' . $r['server_nm'];
        }
        return $out;
    }

    /** 이미 연결된 서비스(사용 중지된 것 포함). 저장할 때 조용히 끊기지 않도록 선택 목록과 검증에 합친다. @return array<int,string> */
    public static function linkedServices(string $table, string $ownerCol, ?int $id): array
    {
        $out = [];
        foreach ($id === null ? [] : Repo::query(
            'SELECT v.service_id, v.service_cd, v.service_nm FROM ' . $table . ' m JOIN service v ON v.company_cd = m.company_cd AND v.service_id = m.service_id
              WHERE m.company_cd = :company_cd AND m.' . $ownerCol . ' = :id',
            ['id' => $id]
        ) as $s) {
            $out[(int)$s['service_id']] = master_name('SERVICE', (string)$s['service_cd'], (string)$s['service_nm']);
        }
        return $out;
    }

    /** @return array<int,string> */
    public static function softwareOptions(?int $include = null): array
    {
        $out = [];
        foreach (Repo::query('SELECT software_id, sw_nm, version, status_cd FROM asset_software WHERE company_cd = :company_cd ORDER BY sw_nm, version') as $r) {
            if ($r['status_cd'] === 'RETIRED' && (int)$r['software_id'] !== $include) {
                continue;
            }
            $out[(int)$r['software_id']] = $r['sw_nm'] . ((string)$r['version'] !== '' ? ' ' . $r['version'] : '');
        }
        return $out;
    }

    /** @return array<int,string> */
    public static function serviceOptions(): array
    {
        $out = [];
        foreach (Repo::list('service', ['use_yn' => 1], 'sort_no, service_cd') as $s) {
            $out[(int)$s['service_id']] = master_name('SERVICE', (string)$s['service_cd'], (string)$s['service_nm']);
        }
        return $out;
    }

    // ------------------------------------------------------------ 입력 수집/검증

    /**
     * 스키마에 따라 입력을 값으로 바꾼다. 형식 오류·필수 누락은 ProcessError.
     * @param array<string,mixed> $in
     * @param array<string,mixed>|null $cur 수정 중인 기존 행(비활성 코드/사용자 값 유지 판단용)
     * @return array<string,mixed>
     */
    public static function collect(string $entity, array $in, ?array $cur = null): array
    {
        $out = [];
        foreach (AssetSchema::entity($entity)['fields'] as $f) {
            $k = $f['k'];
            $raw = isset($in[$k]) && is_scalar($in[$k]) ? trim((string)$in[$k]) : '';
            $label = AssetSchema::label($f);
            $v = null;
            switch ($f['t']) {
                case 's':
                case 'a':
                    $max = $f['max'] ?? ($f['t'] === 'a' ? 2000 : 200);
                    if (mb_strlen($raw) > $max) {
                        throw new ProcessError('asset.err_len', ['field' => $label, 'max' => $max]);
                    }
                    $v = $raw === '' ? null : $raw;
                    break;
                case 'i':
                    if ($raw !== '' && (preg_match('/^\d{1,9}$/', $raw) !== 1)) {
                        throw new ProcessError('asset.err_invalid', ['field' => $label]);
                    }
                    $v = $raw === '' ? null : (int)$raw;
                    break;
                case 'd':
                    if ($raw !== '' && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) !== 1) {
                        throw new ProcessError('asset.err_invalid', ['field' => $label]);
                    }
                    $v = $raw === '' ? null : (float)$raw;
                    break;
                case 'dt':
                    if ($raw !== '' && !self::validDate($raw)) {
                        throw new ProcessError('asset.err_date', ['field' => $label]);
                    }
                    $v = $raw === '' ? null : $raw;
                    break;
                case 'c':
                    if ($raw !== '' && !isset(self::codeOptions((string)$f['g'], $cur === null ? null : (string)($cur[$k] ?? ''))[$raw])) {
                        throw new ProcessError('asset.err_invalid', ['field' => $label]);
                    }
                    $v = $raw === '' ? null : $raw;
                    break;
                case 'u':
                    $v = self::refId('user', 'user_id', $raw, $label);
                    break;
                case 'p':
                    $v = self::refId('dept', 'dept_id', $raw, $label);
                    break;
                case 'sw':
                    $v = self::refId('asset_software', 'software_id', $raw, $label);
                    break;
                case 'host':
                    $v = ctype_digit($raw) && (int)$raw > 0 ? (int)$raw : null;
                    break;
                case 'b':
                    $v = $raw === '1' ? 1 : 0;
                    break;
            }
            if (!empty($f['req']) && $v === null) {
                throw new ProcessError('asset.err_required', ['field' => $label]);
            }
            $out[$k] = $v;
        }
        return $out;
    }

    public static function validDate(string $s): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        return $d !== false && $d->format('Y-m-d') === $s;
    }

    private static function refId(string $table, string $pk, string $raw, string $label): ?int
    {
        if ($raw === '') {
            return null;
        }
        if (!ctype_digit($raw) || Repo::find($table, [$pk => (int)$raw]) === null) {
            throw new ProcessError('asset.err_invalid', ['field' => $label]);
        }
        return (int)$raw;
    }

    /** 기간 쌍 검증: 무기한 항목이 있으면(체크 안 됨) 종료일 필수, 시작일 ≤ 종료일. $perpetual 이 null 이면 종료일은 선택. */
    public static function checkTerm(array $v, string $from, string $to, ?string $perpetual, string $fromLabel, string $toLabel): void
    {
        if ($perpetual !== null && (int)($v[$perpetual] ?? 0) === 1) {
            return;
        }
        if ($perpetual !== null && $v[$to] === null) {
            throw new ProcessError('asset.err_term_required', ['field' => $toLabel]);
        }
        if ($v[$from] !== null && $v[$to] !== null && (string)$v[$from] > (string)$v[$to]) {
            throw new ProcessError('asset.err_term_order', ['from' => $fromLabel, 'to' => $toLabel]);
        }
    }

    /** 유지보수 정보: 업체·계약번호·시작일 중 하나라도 입력하면 만료일이 필요하다(무기한 제외). */
    public static function checkMaint(array $v): void
    {
        if ((int)($v['maint_perpetual'] ?? 0) === 1) {
            return;
        }
        $any = $v['maint_vendor'] !== null || $v['maint_no'] !== null || $v['maint_from'] !== null;
        if ($any && $v['maint_to'] === null) {
            throw new ProcessError('asset.err_maint_to');
        }
        if ($v['maint_from'] !== null && $v['maint_to'] !== null && (string)$v['maint_from'] > (string)$v['maint_to']) {
            throw new ProcessError('asset.err_term_order', ['from' => t('asset.f.maint_from'), 'to' => t('asset.f.maint_to')]);
        }
    }

    // ------------------------------------------------------------ 저장/이력

    /** @param array<string,mixed> $values */
    public static function insert(string $entity, array $values): int
    {
        $e = AssetSchema::entity($entity);
        $id = Repo::insert($e['table'], $values + ['created_by' => self::uid(), 'created_at' => now_str()]);
        Audit::log('ASSET_CREATE', $e['owner'] . ':' . $id, mb_substr((string)$values[$e['name']], 0, 200));
        return $id;
    }

    /** @param array<string,mixed> $values @param array<string,mixed> $cur */
    public static function update(string $entity, int $id, array $values, array $cur): void
    {
        $e = AssetSchema::entity($entity);
        $diff = [];
        foreach ($e['fields'] as $f) {
            $k = $f['k'];
            $old = $cur[$k] ?? null;
            $new = $values[$k] ?? null;
            if ((string)$old === (string)$new) {
                continue;
            }
            $diff[] = $k === 'license_key'
                ? AssetSchema::label($f) . ': ' . t('asset.history_secret')
                : AssetSchema::label($f) . ': ' . self::histVal($old) . ' → ' . self::histVal($new);
        }
        Repo::update($e['table'], [$e['pk'] => $id], $values + ['updated_by' => self::uid(), 'updated_at' => now_str()]);
        if ($diff !== []) {
            Audit::log('ASSET_UPDATE', $e['owner'] . ':' . $id, mb_substr(implode(' | ', $diff), 0, 1500));
        }
    }

    private static function histVal(mixed $v): string
    {
        return $v === null || $v === '' ? '-' : mb_substr((string)$v, 0, 80);
    }

    public static function logMap(string $ownerType, int $id, string $what): void
    {
        Audit::log('ASSET_MAP', $ownerType . ':' . $id, mb_substr($what, 0, 500));
    }

    /** @return list<array<string,mixed>> 최근 변경 이력 */
    public static function history(string $ownerType, int $id, int $limit = 50): array
    {
        return Repo::query(
            'SELECT a.created_at, a.action, a.detail, u.user_nm
               FROM audit_log a LEFT JOIN user u ON u.company_cd = a.company_cd AND u.user_id = a.user_id
              WHERE a.company_cd = :company_cd AND a.target = :t AND a.action LIKE \'ASSET\\_%\' ESCAPE \'\\\'
              ORDER BY a.audit_id DESC LIMIT ' . $limit,
            ['t' => $ownerType . ':' . $id]
        );
    }

    // ------------------------------------------------------------ 매핑/행 입력

    /**
     * 피커 입력(`name[id][field]`)을 id => [field => 값] 로 모은다. 존재하지 않는 id 는 무시한다.
     * @param array<string,mixed> $in
     * @param list<string> $extras 부가 필드 이름
     * @param array<int,string> $valid 허용 id => 이름
     * @return array<int,array<string,string>>
     */
    public static function pickerIds(array $in, string $name, array $valid, array $extras = []): array
    {
        $raw = $in[$name] ?? [];
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $id => $row) {
            if (!is_array($row) || !ctype_digit((string)$id) || !isset($valid[(int)$id])) {
                continue;
            }
            $one = [];
            foreach ($extras as $x) {
                $one[$x] = isset($row[$x]) && is_scalar($row[$x]) ? trim((string)$row[$x]) : '';
            }
            $out[(int)$id] = $one;
        }
        return $out;
    }

    /**
     * 행 입력(`name[i][field]`) 모음. 모든 값이 비어 있는 행은 버린다.
     * @param array<string,mixed> $in
     * @param list<string> $cols
     * @return list<array<string,string>>
     */
    public static function rows(array $in, string $name, array $cols, int $max = 50, bool $strict = true): array
    {
        $raw = $in[$name] ?? [];
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $one = [];
            foreach ($cols as $c) {
                $one[$c] = isset($row[$c]) && is_scalar($row[$c]) ? trim((string)$row[$c]) : '';
            }
            if (implode('', $one) !== '') {
                $out[] = $one;
            }
        }
        if (count($out) > $max) {
            if ($strict) {
                throw new ProcessError('asset.err_rows', ['max' => $max]);
            }
            $out = array_slice($out, 0, $max);
        }
        return $out;
    }

    /**
     * PHP 는 `max_input_vars` 를 넘는 입력을 조용히 버린다. 연결 정보를 통째로 교체하는 저장이 잘린 입력으로 기존 연결을 지우지 않도록,
     * 제출된 값의 개수가 한도에 닿았으면 잘린 것으로 본다.
     * @param array<string,mixed> $post
     */
    public static function truncated(array $post, ?int $limit = null): bool
    {
        $limit ??= (int)ini_get('max_input_vars');
        if ($limit <= 0) {
            return false;
        }
        $n = 0;
        array_walk_recursive($post, static function () use (&$n): void {
            $n++;
        });
        return $n >= $limit;
    }

    /** 경고 집합의 서명. 사용자가 확인한 경고와 지금 계산된 경고가 같을 때만 확인으로 인정한다. @param list<array{0:string,1:array<string,mixed>}> $warnings */
    public static function sig(array $warnings): string
    {
        return hash('sha256', (string)json_encode($warnings, JSON_UNESCAPED_UNICODE));
    }

    /** @param list<array{0:string,1:array<string,mixed>}> $warnings $confirm: true(내부 호출) 또는 화면에서 받은 서명 */
    public static function confirmed(bool|string $confirm, array $warnings): bool
    {
        return $confirm === true || (is_string($confirm) && $confirm !== '' && hash_equals(self::sig($warnings), $confirm));
    }

    /** 연결 정보(행 입력·매핑) 이력용 구성: 엔티티 => 항목 => [테이블, 소유 컬럼, 컬럼, 정렬, 라벨 키] */
    private const REL = [
        'server' => [
            'ips' => ['asset_ip', 'server_id', ['ip_addr', 'use_cd', 'note'], 'ip_id', 'asset.f.ips'],
            'attrs' => ['asset_server_attr', 'server_id', ['attr_nm', 'attr_val'], 'sort_no, attr_id', 'asset.f.attrs'],
            'accounts' => ['asset_account', 'server_id', ['login_id', 'purpose', 'access_note', 'secret_loc', 'pw_changed_on', 'owner_id', 'note'], 'account_id', 'asset.f.accounts'],
            'services' => ['asset_server_service', 'server_id', ['service_id'], 'service_id', 'asset.f.services'],
        ],
        'software' => [
            'servers' => ['asset_software_server', 'software_id', ['server_id', 'install_path', 'install_version'], 'server_id', 'asset.f.install_servers'],
            'services' => ['asset_software_service', 'software_id', ['service_id'], 'service_id', 'asset.f.services'],
            'accounts' => ['asset_account', 'software_id', ['login_id', 'purpose', 'access_note', 'secret_loc', 'pw_changed_on', 'owner_id', 'note'], 'account_id', 'asset.f.accounts'],
        ],
        'license' => [
            'servers' => ['asset_license_server', 'license_id', ['server_id', 'qty_used'], 'server_id', 'asset.f.license_servers'],
        ],
        'cert' => [
            'domains' => ['asset_cert_domain', 'cert_id', ['domain_nm'], 'domain_nm', 'asset.f.domains'],
            'software' => ['asset_cert_software', 'cert_id', ['software_id'], 'software_id', 'asset.f.cert_software'],
            'servers' => ['asset_cert_server', 'cert_id', ['server_id'], 'server_id', 'asset.f.cert_servers'],
        ],
    ];

    /** @return array<string,list<array<string,mixed>>> */
    public static function relSnapshot(string $entity, int $id): array
    {
        $out = [];
        foreach (self::REL[$entity] as $key => [$table, $col, $cols, $order]) {
            $out[$key] = Repo::query(
                'SELECT ' . implode(', ', $cols) . ' FROM ' . $table . ' WHERE company_cd = :company_cd AND ' . $col . ' = :id ORDER BY ' . $order,
                ['id' => $id]
            );
        }
        return $out;
    }

    /** 저장 전 스냅샷과 비교해 바뀐 연결 항목을 이력에 남긴다(값은 기록하지 않고 항목 이름만). @param array<string,list<array<string,mixed>>> $before */
    public static function logRelChanges(string $entity, int $id, array $before): void
    {
        $changed = [];
        foreach (self::relSnapshot($entity, $id) as $key => $rows) {
            if (json_encode($rows) !== json_encode($before[$key] ?? [])) {
                $changed[] = t(self::REL[$entity][$key][4]);
            }
        }
        if ($changed !== []) {
            self::logMap(AssetSchema::entity($entity)['owner'], $id, t('asset.rel_changed', ['items' => implode(', ', $changed)]));
        }
    }

    /** 일부 필드만 채워진 행이 있는지 검사하기 위한 도우미: 날짜/사용자/길이 검증 후 정리한다. */
    public static function cleanText(string $v, int $max, string $label): ?string
    {
        if (mb_strlen($v) > $max) {
            throw new ProcessError('asset.err_len', ['field' => $label, 'max' => $max]);
        }
        return $v === '' ? null : $v;
    }

    public static function cleanDate(string $v, string $label): ?string
    {
        if ($v !== '' && !self::validDate($v)) {
            throw new ProcessError('asset.err_date', ['field' => $label]);
        }
        return $v === '' ? null : $v;
    }

    public static function cleanUser(string $v, string $label): ?int
    {
        return self::refId('user', 'user_id', $v, $label);
    }

    /** @param array<string,string> $get */
    public static function page(array $get): int
    {
        $p = $get['page'] ?? '1';
        return ctype_digit($p) && (int)$p > 0 ? (int)$p : 1;
    }

    /**
     * 공통 목록 조회(검색 조건은 호출자가 만든다).
     * @param array<string,mixed> $p 바인딩 값(:company_cd 제외)
     * @param array<string,string> $f page 를 읽는다
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public static function paged(string $cols, string $from, string $where, array $p, string $order, array $f, bool $all = false): array
    {
        $total = (int)Repo::queryVal('SELECT COUNT(*) FROM ' . $from . ' WHERE ' . $where, $p);
        $size = $all ? 100000 : RequestService::pageSize();
        $pages = max(1, (int)ceil($total / $size));
        $page = min(max(1, self::page($f)), $pages);
        $rows = Repo::query(
            'SELECT ' . $cols . ' FROM ' . $from . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size),
            $p
        );
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** 소유자(정/부 담당) 필터 조건을 where/params 에 더한다. @param list<string> $where @param array<string,mixed> $p */
    public static function ownerFilter(array &$where, array &$p, string $alias, string $owner): void
    {
        if (ctype_digit($owner) && (int)$owner > 0) {
            $where[] = '(' . $alias . '.owner_id = :ow OR ' . $alias . '.sub_owner_id = :ow2)';
            $p['ow'] = (int)$owner;
            $p['ow2'] = (int)$owner;
        }
    }

    /** LIKE 검색어 이스케이프 */
    public static function like(string $q): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    }
}
