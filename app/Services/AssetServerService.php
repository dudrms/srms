<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Repo;

/** 서버/장비 대장(물리·가상·클라우드): 저장 규칙, 목록, 상세, 호스트 용량. */
final class AssetServerService
{
    /** 가상 서버에서는 의미 없는 물리 장비 전용 필드 */
    private const PHYSICAL_ONLY = ['site_nm', 'rack_pos', 'maker', 'model', 'serial_no', 'introduced_on', 'vendor_nm', 'hw_eos_on',
        'maint_vendor', 'maint_no', 'maint_from', 'maint_to'];

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return ['category_cd' => 'SERVER', 'form_cd' => 'PHYSICAL', 'location_cd' => 'ONPREM', 'status_cd' => 'ACTIVE', 'crit_cd' => 'MID'];
    }

    /** @return array<string,mixed> */
    public static function find(int $id): array
    {
        return Repo::find('asset_server', ['server_id' => $id]) ?? throw new ProcessError('process.err_not_found');
    }

    /**
     * 입력을 검증하고 저장한다. 경고가 있고 확인되지 않았으면 AssetWarning 을 던진다.
     * 검증과 저장을 하나의 쓰기 트랜잭션(BEGIN IMMEDIATE)에서 수행해 호스트·VM 검사와 쓰기 사이에 다른 요청이 끼어들지 못하게 한다.
     * @param array<string,mixed> $in
     * @param bool|string $confirm true(내부 호출) 또는 화면에서 확인한 경고 서명
     */
    public static function save(?int $id, array $in, bool|string $confirm): int
    {
        if (AssetService::truncated($in)) {
            throw new ProcessError('asset.err_truncated');
        }
        return (int)Db::tx(static function () use ($id, $in, $confirm): int {
            $cur = $id === null ? null : self::find($id);
            $v = AssetService::collect('server', $in, $cur);
            $v = self::normalize($v, $id);
            AssetService::checkMaint($v);
            $dup = Repo::queryOne(
                'SELECT server_id FROM asset_server WHERE company_cd = :company_cd AND asset_no = :n AND server_id <> :id',
                ['n' => $v['asset_no'], 'id' => $id ?? 0]
            );
            if ($dup !== null) {
                throw new ProcessError('asset.err_dup_no');
            }
            if ($cur !== null) {
                self::checkHostChange($cur, $v);
            }

            $services = AssetService::pickerIds($in, 'map_service', AssetService::serviceOptions() + AssetService::linkedServices('asset_server_service', 'server_id', $id));
            $ips = self::ipRows($in, $id);
            $attrs = self::attrRows($in);
            $accts = self::accountRows($in);

            $warn = self::warnings($v, $id, $ips);
            if ($warn !== [] && !AssetService::confirmed($confirm, $warn)) {
                throw new AssetWarning($warn);
            }

            $before = $id === null ? [] : AssetService::relSnapshot('server', $id);
            if ($id === null) {
                $id = AssetService::insert('server', $v);
            } else {
                AssetService::update('server', $id, $v, (array)$cur);
            }
            foreach (['asset_ip', 'asset_server_attr', 'asset_server_service'] as $t) {
                Repo::delete($t, ['server_id' => $id]);
            }
            Repo::delete('asset_account', ['server_id' => $id]);
            foreach ($ips as $r) {
                Repo::insert('asset_ip', ['server_id' => $id] + $r);
            }
            foreach ($attrs as $i => $r) {
                Repo::insert('asset_server_attr', ['server_id' => $id, 'sort_no' => $i + 1] + $r);
            }
            foreach ($accts as $r) {
                Repo::insert('asset_account', ['server_id' => $id, 'software_id' => null] + $r);
            }
            foreach (array_keys($services) as $sid) {
                Repo::insert('asset_server_service', ['server_id' => $id, 'service_id' => $sid]);
            }
            if ($before !== []) {
                AssetService::logRelChanges('server', $id, $before);
            }
            return $id;
        });
    }
    /**
     * 형태/위치에 따라 의미 없는 값을 비우고 호스트·VM 규칙을 검사한다.
     * @param array<string,mixed> $v
     * @return array<string,mixed>
     */
    public static function normalize(array $v, ?int $selfId): array
    {
        $virtual = $v['form_cd'] === 'VIRTUAL';
        if ($v['category_cd'] !== 'SERVER') {
            if ($virtual) {
                throw new ProcessError('asset.err_vm_category');
            }
            $v['virt_host_yn'] = 0;
        }
        if ($v['location_cd'] === 'ONPREM') {
            $v['cloud_provider'] = $v['cloud_region'] = $v['instance_type'] = null;
        } else {
            $v['site_nm'] = $v['rack_pos'] = null;
            $v['virt_host_yn'] = 0;
        }
        if ($virtual) {
            $v['virt_host_yn'] = 0;
            foreach (self::PHYSICAL_ONLY as $k) {
                $v[$k] = null;
            }
            $v['maint_perpetual'] = 0;
            if ($v['location_cd'] === 'CLOUD') {
                $v['host_id'] = null;
            }
            if ($v['host_id'] !== null) {
                $host = Repo::find('asset_server', ['server_id' => (int)$v['host_id']]);
                if ($host === null || $host['form_cd'] !== 'PHYSICAL' || (int)$host['virt_host_yn'] !== 1 || (int)$host['server_id'] === $selfId) {
                    throw new ProcessError('asset.err_host_invalid');
                }
                if ($host['status_cd'] === 'RETIRED' && $v['status_cd'] !== 'RETIRED') {
                    throw new ProcessError('asset.err_host_retired');
                }
            }
        } else {
            $v['host_id'] = null;
            $v['vm_name'] = $v['vm_uid'] = null;
        }
        return $v;
    }

    /** @param array<string,mixed> $cur @param array<string,mixed> $v */
    private static function checkHostChange(array $cur, array $v): void
    {
        $id = (int)$cur['server_id'];
        $wasHost = (int)$cur['virt_host_yn'] === 1;
        $vms = (int)Repo::queryVal(
            'SELECT COUNT(*) FROM asset_server WHERE company_cd = :company_cd AND host_id = :h AND status_cd <> \'RETIRED\'',
            ['h' => $id]
        );
        if ($vms === 0) {
            return;
        }
        if ($wasHost && ((int)$v['virt_host_yn'] !== 1 || $v['form_cd'] !== 'PHYSICAL')) {
            throw new ProcessError('asset.err_host_has_vm', ['n' => $vms]);
        }
        if ($v['status_cd'] === 'RETIRED') {
            throw new ProcessError('asset.err_host_retire', ['n' => $vms]);
        }
    }

    /**
     * 차단하지 않는 경고: 이름·IP·VM 이름 중복, 호스트 없는 온프레미스 VM, 폐기예정 호스트의 VM.
     * @param array<string,mixed> $v @param list<array<string,string>> $ips
     * @return list<array{0:string,1:array<string,mixed>}>
     */
    public static function warnings(array $v, ?int $id, array $ips): array
    {
        $w = [];
        $self = $id ?? 0;
        $other = Repo::queryOne(
            'SELECT asset_no FROM asset_server WHERE company_cd = :company_cd AND server_nm = :n AND server_id <> :id AND status_cd <> \'RETIRED\' LIMIT 1',
            ['n' => $v['server_nm'], 'id' => $self]
        );
        if ($other !== null) {
            $w[] = ['asset.warn_dup_name', ['no' => $other['asset_no']]];
        }
        if ($v['vm_name'] !== null) {
            $o = Repo::queryOne(
                'SELECT asset_no FROM asset_server WHERE company_cd = :company_cd AND vm_name = :n AND server_id <> :id AND status_cd <> \'RETIRED\' LIMIT 1',
                ['n' => $v['vm_name'], 'id' => $self]
            );
            if ($o !== null) {
                $w[] = ['asset.warn_dup_vm', ['no' => $o['asset_no']]];
            }
        }
        $seen = [];
        foreach ($ips as $ip) {
            if (isset($seen[$ip['ip_addr']])) {
                $w[] = ['asset.warn_dup_ip_in', ['ip' => $ip['ip_addr']]];
            }
            $seen[$ip['ip_addr']] = true;
            $o = Repo::queryOne(
                'SELECT s.asset_no FROM asset_ip i JOIN asset_server s ON s.company_cd = i.company_cd AND s.server_id = i.server_id
                  WHERE i.company_cd = :company_cd AND i.ip_addr = :ip AND s.server_id <> :id AND s.status_cd <> \'RETIRED\' LIMIT 1',
                ['ip' => $ip['ip_addr'], 'id' => $self]
            );
            if ($o !== null) {
                $w[] = ['asset.warn_dup_ip', ['ip' => $ip['ip_addr'], 'no' => $o['asset_no']]];
            }
        }
        if ($v['form_cd'] === 'VIRTUAL' && $v['location_cd'] === 'ONPREM' && $v['host_id'] === null) {
            $w[] = ['asset.warn_no_host', []];
        }
        if ($v['host_id'] !== null && $v['status_cd'] !== 'RETIRED') {
            $h = Repo::find('asset_server', ['server_id' => (int)$v['host_id']]);
            if ($h !== null && in_array($h['status_cd'], ['RETIRING', 'RETIRED'], true)) {
                $w[] = ['asset.warn_host_retiring', ['no' => $h['asset_no']]];
            }
        }
        return $w;
    }

    /** @param array<string,mixed> $in @return list<array<string,mixed>> */
    private static function ipRows(array $in, ?int $serverId): array
    {
        $out = [];
        $uses = AssetService::codeOptions('ASSET_IP_USE');
        // 이미 저장된 용도 코드는 나중에 비활성이 되어도 그대로 저장할 수 있어야 한다.
        foreach ($serverId === null ? [] : Repo::list('asset_ip', ['server_id' => $serverId]) as $r) {
            if ($r['use_cd'] !== null) {
                $uses[(string)$r['use_cd']] = (string)$r['use_cd'];
            }
        }
        foreach (AssetService::rows($in, 'rows_ip', ['ip_addr', 'use_cd', 'note']) as $r) {
            if (filter_var($r['ip_addr'], FILTER_VALIDATE_IP) === false) {
                throw new ProcessError('asset.err_ip', ['ip' => $r['ip_addr']]);
            }
            if ($r['use_cd'] !== '' && !isset($uses[$r['use_cd']])) {
                throw new ProcessError('asset.err_invalid', ['field' => t('asset.f.ip_use')]);
            }
            $out[] = [
                'ip_addr' => $r['ip_addr'], 'use_cd' => $r['use_cd'] === '' ? null : $r['use_cd'],
                'note' => AssetService::cleanText($r['note'], 200, t('asset.f.note')),
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $in @return list<array<string,mixed>> */
    private static function attrRows(array $in): array
    {
        $out = [];
        foreach (AssetService::rows($in, 'rows_attr', ['attr_nm', 'attr_val']) as $r) {
            if ($r['attr_nm'] === '') {
                throw new ProcessError('asset.err_required', ['field' => t('asset.f.attr_nm')]);
            }
            $out[] = [
                'attr_nm' => AssetService::cleanText($r['attr_nm'], 100, t('asset.f.attr_nm')),
                'attr_val' => AssetService::cleanText($r['attr_val'], 300, t('asset.f.attr_val')),
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $in @return list<array<string,mixed>> */
    public static function accountRows(array $in): array
    {
        $out = [];
        foreach (AssetService::rows($in, 'rows_acct', ['login_id', 'purpose', 'access_note', 'secret_loc', 'pw_changed_on', 'owner_id', 'note']) as $r) {
            if ($r['login_id'] === '') {
                throw new ProcessError('asset.err_required', ['field' => t('asset.f.acct_login')]);
            }
            $out[] = [
                'login_id' => AssetService::cleanText($r['login_id'], 100, t('asset.f.acct_login')),
                'purpose' => AssetService::cleanText($r['purpose'], 100, t('asset.f.acct_purpose')),
                'access_note' => AssetService::cleanText($r['access_note'], 200, t('asset.f.acct_access')),
                'secret_loc' => AssetService::cleanText($r['secret_loc'], 200, t('asset.f.acct_secret_loc')),
                'pw_changed_on' => AssetService::cleanDate($r['pw_changed_on'], t('asset.f.acct_changed')),
                'owner_id' => AssetService::cleanUser($r['owner_id'], t('asset.f.owner_id')),
                'note' => AssetService::cleanText($r['note'], 300, t('asset.f.note')),
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------ 목록

    /**
     * @param array<string,string> $f 필터(q, category, form, location, status, crit, owner, view, page)
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public static function listFor(array $f, bool $all = false): array
    {
        $where = ['s.company_cd = :company_cd'];
        $p = [];
        $status = $f['status'] ?? '';
        if ($status === '') {
            $where[] = 's.status_cd <> \'RETIRED\'';
        } elseif ($status !== 'ALL') {
            // 쉼표로 여러 상태(예: IDLE,RETIRING)를 지정할 수 있다.
            $valid = array_keys(AssetService::codeOptions('ASSET_STATUS', null));
            $list = array_values(array_intersect(explode(',', $status), $valid));
            $ph = [];
            foreach ($list === [] ? [''] : $list as $i => $st) {
                $ph[] = ':st' . $i;
                $p['st' . $i] = $st;
            }
            $where[] = 's.status_cd IN (' . implode(', ', $ph) . ')';
        }
        foreach (['category' => 'category_cd', 'form' => 'form_cd', 'location' => 'location_cd', 'crit' => 'crit_cd'] as $k => $col) {
            if (($f[$k] ?? '') !== '') {
                $where[] = 's.' . $col . ' = :' . $k;
                $p[$k] = $f[$k];
            }
        }
        if (ctype_digit($f['owner'] ?? '') && (int)$f['owner'] > 0) {
            $where[] = '(s.owner_id = :ow OR s.sub_owner_id = :ow2)';
            $p['ow'] = (int)$f['owner'];
            $p['ow2'] = (int)$f['owner'];
        }
        if (ctype_digit($f['host'] ?? '') && (int)$f['host'] > 0) {
            $where[] = 's.host_id = :hid';
            $p['hid'] = (int)$f['host'];
        }
        if (($f['q'] ?? '') !== '') {
            $like = AssetService::like($f['q']);
            $cols = ['s.asset_no', 's.server_nm', 's.vm_name', 's.os_nm', 's.model', 's.serial_no'];
            $or = [];
            foreach ($cols as $i => $c) {
                $or[] = $c . ' LIKE :q' . $i . ' ESCAPE \'\\\'';
                $p['q' . $i] = $like;
            }
            $or[] = 'EXISTS (SELECT 1 FROM asset_ip i WHERE i.company_cd = s.company_cd AND i.server_id = s.server_id AND i.ip_addr LIKE :qip ESCAPE \'\\\')';
            $p['qip'] = $like;
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $w = implode(' AND ', $where);
        $total = (int)Repo::queryVal('SELECT COUNT(*) FROM asset_server s WHERE ' . $w, $p);
        $size = $all ? 100000 : RequestService::pageSize();
        $pages = max(1, (int)ceil($total / $size));
        $page = min(max(1, AssetService::page($f)), $pages);
        $order = ($f['view'] ?? '') === 'tree'
            ? 'COALESCE(s.host_id, s.server_id), s.host_id IS NOT NULL, s.asset_no'
            : 's.asset_no';
        $rows = Repo::query(
            'SELECT s.*, h.asset_no AS host_no, h.server_nm AS host_nm, u.user_nm AS owner_nm,
                    (SELECT GROUP_CONCAT(i.ip_addr, \', \') FROM asset_ip i WHERE i.company_cd = s.company_cd AND i.server_id = s.server_id) AS ips,
                    (SELECT COUNT(*) FROM asset_server v WHERE v.company_cd = s.company_cd AND v.host_id = s.server_id AND v.status_cd <> \'RETIRED\') AS vm_cnt
               FROM asset_server s
               LEFT JOIN asset_server h ON h.company_cd = s.company_cd AND h.server_id = s.host_id
               LEFT JOIN user u ON u.company_cd = s.company_cd AND u.user_id = s.owner_id
              WHERE ' . $w . ' ORDER BY ' . $order . ' LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size),
            $p
        );
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    // ------------------------------------------------------------ 상세

    /** @return array<string,mixed> */
    public static function detail(int $id): array
    {
        $s = self::find($id);
        $vms = Repo::list('asset_server', ['host_id' => $id], 'asset_no');
        $ids = array_merge([$id], array_map(static fn(array $r): int => (int)$r['server_id'], $vms));
        $in = implode(',', array_map('intval', $ids));
        $software = Repo::query(
            'SELECT sw.software_id, sw.sw_nm, sw.version, sw.status_cd, m.server_id, m.install_path, m.install_version, s.asset_no, s.server_nm
               FROM asset_software_server m
               JOIN asset_software sw ON sw.company_cd = m.company_cd AND sw.software_id = m.software_id
               JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
              WHERE m.company_cd = :company_cd AND m.server_id IN (' . $in . ') ORDER BY sw.sw_nm'
        );
        $swIds = array_values(array_unique(array_map(static fn(array $r): int => (int)$r['software_id'], $software)));
        $swIn = $swIds === [] ? '0' : implode(',', $swIds);
        return [
            'server' => $s,
            'host' => $s['host_id'] === null ? null : Repo::find('asset_server', ['server_id' => (int)$s['host_id']]),
            'vms' => $vms,
            'ips' => Repo::list('asset_ip', ['server_id' => $id], 'ip_id'),
            'attrs' => Repo::list('asset_server_attr', ['server_id' => $id], 'sort_no, attr_id'),
            'accounts' => Repo::list('asset_account', ['server_id' => $id], 'account_id'),
            'services' => Repo::query(
                'SELECT v.service_id, v.service_cd, v.service_nm FROM asset_server_service m JOIN service v ON v.company_cd = m.company_cd AND v.service_id = m.service_id
                  WHERE m.company_cd = :company_cd AND m.server_id = :id ORDER BY v.sort_no, v.service_cd',
                ['id' => $id]
            ),
            'software' => $software,
            'licenses' => Repo::query(
                'SELECT l.license_id, l.lic_nm, l.valid_to, l.perpetual, l.use_yn, m.qty_used, sw.sw_nm
                   FROM asset_license_server m
                   JOIN asset_license l ON l.company_cd = m.company_cd AND l.license_id = m.license_id
                   JOIN asset_software sw ON sw.company_cd = l.company_cd AND sw.software_id = l.software_id
                  WHERE m.company_cd = :company_cd AND m.server_id IN (' . $in . ') ORDER BY sw.sw_nm, l.lic_nm'
            ),
            'certs' => Repo::query(
                'SELECT c.cert_id, c.cert_nm, c.expires_on, c.use_yn FROM asset_cert c
                  WHERE c.company_cd = :company_cd AND (c.cert_id IN (SELECT cert_id FROM asset_cert_server WHERE company_cd = c.company_cd AND server_id IN (' . $in . '))
                     OR c.cert_id IN (SELECT cert_id FROM asset_cert_software WHERE company_cd = c.company_cd AND software_id IN (' . $swIn . '))) ORDER BY c.expires_on'
            ),
            'capacity' => (int)$s['virt_host_yn'] === 1 ? self::capacity($s) : null,
        ];
    }

    /**
     * 호스트 총량 대비 VM 할당 합계(폐기 VM 제외). 값이 입력된 항목만 합산하고 초과(오버커밋)도 그대로 보여 준다.
     * @param array<string,mixed> $host
     * @return array{vm_cnt:int,cpu:array{total:?float,used:float},mem:array{total:?float,used:float},disk:array{total:?float,used:float}}
     */
    public static function capacity(array $host): array
    {
        $r = Repo::queryOne(
            'SELECT COUNT(*) AS n, COALESCE(SUM(cpu_cores), 0) AS cpu, COALESCE(SUM(mem_gb), 0) AS mem, COALESCE(SUM(disk_gb), 0) AS disk
               FROM asset_server WHERE company_cd = :company_cd AND host_id = :h AND status_cd <> \'RETIRED\'',
            ['h' => (int)$host['server_id']]
        ) ?? [];
        $t = static fn(string $k): ?float => $host[$k] === null ? null : (float)$host[$k];
        return [
            'vm_cnt' => (int)($r['n'] ?? 0),
            'cpu' => ['total' => $t('cpu_cores'), 'used' => (float)($r['cpu'] ?? 0)],
            'mem' => ['total' => $t('mem_gb'), 'used' => (float)($r['mem'] ?? 0)],
            'disk' => ['total' => $t('disk_gb'), 'used' => (float)($r['disk'] ?? 0)],
        ];
    }
}
