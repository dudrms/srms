<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Repo;

/** 소프트웨어 대장: 저장 규칙, 서버 설치·서비스 매핑, 계정 메타, 목록, 상세. */
final class AssetSoftwareService
{
    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return ['category_cd' => 'SOLUTION', 'status_cd' => 'ACTIVE', 'crit_cd' => 'MID'];
    }

    /** @return array<string,mixed> */
    public static function find(int $id): array
    {
        return Repo::find('asset_software', ['software_id' => $id]) ?? throw new ProcessError('process.err_not_found');
    }

    /** @param array<string,mixed> $in @param bool|string $confirm true(내부 호출) 또는 화면에서 확인한 경고 서명 */
    public static function save(?int $id, array $in, bool|string $confirm): int
    {
        if (AssetService::truncated($in)) {
            throw new ProcessError('asset.err_truncated');
        }
        return (int)Db::tx(static function () use ($id, $in, $confirm): int {
            $cur = $id === null ? null : self::find($id);
            $v = AssetService::collect('software', $in, $cur);
            AssetService::checkMaint($v);
            $servers = AssetService::pickerIds($in, 'map_server', AssetService::serverOptions(false, null) + self::installedServers($id), ['install_path', 'install_version']);
            foreach ($servers as $row) {
                AssetService::cleanText($row['install_path'], 300, t('asset.f.install_path'));
                AssetService::cleanText($row['install_version'], 50, t('asset.f.install_version'));
            }
            $services = AssetService::pickerIds($in, 'map_service', AssetService::serviceOptions() + AssetService::linkedServices('asset_software_service', 'software_id', $id));
            $accts = AssetServerService::accountRows($in);

            $dup = Repo::queryOne(
                'SELECT software_id FROM asset_software WHERE company_cd = :company_cd AND sw_nm = :n AND COALESCE(version, \'\') = :v AND software_id <> :id AND status_cd <> \'RETIRED\'',
                ['n' => $v['sw_nm'], 'v' => (string)$v['version'], 'id' => $id ?? 0]
            );
            $warn = $dup === null ? [] : [['asset.warn_dup_sw', []]];
            if ($warn !== [] && !AssetService::confirmed($confirm, $warn)) {
                throw new AssetWarning($warn);
            }

            $before = $id === null ? [] : AssetService::relSnapshot('software', $id);
            if ($id === null) {
                $id = AssetService::insert('software', $v);
            } else {
                AssetService::update('software', $id, $v, (array)$cur);
            }
            Repo::delete('asset_software_server', ['software_id' => $id]);
            Repo::delete('asset_software_service', ['software_id' => $id]);
            Repo::delete('asset_account', ['software_id' => $id]);
            foreach ($servers as $sid => $x) {
                Repo::insert('asset_software_server', [
                    'software_id' => $id, 'server_id' => $sid,
                    'install_path' => $x['install_path'] === '' ? null : $x['install_path'],
                    'install_version' => $x['install_version'] === '' ? null : $x['install_version'],
                ]);
            }
            foreach (array_keys($services) as $sid) {
                Repo::insert('asset_software_service', ['software_id' => $id, 'service_id' => $sid]);
            }
            foreach ($accts as $r) {
                Repo::insert('asset_account', ['software_id' => $id, 'server_id' => null] + $r);
            }
            if ($before !== []) {
                AssetService::logRelChanges('software', $id, $before);
            }
            return $id;
        });
    }
    /** 이미 설치로 연결된(폐기된 서버 포함) 서버는 저장 시에도 유지할 수 있어야 한다. @return array<int,string> */
    private static function installedServers(?int $id): array
    {
        if ($id === null) {
            return [];
        }
        $out = [];
        foreach (Repo::query(
            'SELECT s.server_id, s.asset_no, s.server_nm FROM asset_software_server m JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
              WHERE m.company_cd = :company_cd AND m.software_id = :id',
            ['id' => $id]
        ) as $r) {
            $out[(int)$r['server_id']] = $r['asset_no'] . ' ' . $r['server_nm'];
        }
        return $out;
    }

    /** @param array<string,string> $f @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public static function listFor(array $f, bool $all = false): array
    {
        $where = ['s.company_cd = :company_cd'];
        $p = [];
        $status = $f['status'] ?? '';
        if ($status === '') {
            $where[] = 's.status_cd <> \'RETIRED\'';
        } elseif ($status !== 'ALL') {
            $where[] = 's.status_cd = :st';
            $p['st'] = $status;
        }
        foreach (['category' => 'category_cd', 'crit' => 'crit_cd'] as $k => $col) {
            if (($f[$k] ?? '') !== '') {
                $where[] = 's.' . $col . ' = :' . $k;
                $p[$k] = $f[$k];
            }
        }
        AssetService::ownerFilter($where, $p, 's', $f['owner'] ?? '');
        if (($f['q'] ?? '') !== '') {
            $like = AssetService::like($f['q']);
            $or = [];
            foreach (['s.sw_nm', 's.vendor_nm', 's.version', 's.repo_url'] as $i => $c) {
                $or[] = $c . ' LIKE :q' . $i . ' ESCAPE \'\\\'';
                $p['q' . $i] = $like;
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        return AssetService::paged(
            's.*, u.user_nm AS owner_nm,
             (SELECT COUNT(*) FROM asset_software_server m WHERE m.company_cd = s.company_cd AND m.software_id = s.software_id) AS srv_cnt,
             (SELECT COUNT(*) FROM asset_license l WHERE l.company_cd = s.company_cd AND l.software_id = s.software_id AND l.use_yn = 1) AS lic_cnt',
            'asset_software s LEFT JOIN user u ON u.company_cd = s.company_cd AND u.user_id = s.owner_id',
            implode(' AND ', $where), $p, 's.sw_nm, s.version', $f, $all
        );
    }

    /** @return array<string,mixed> */
    public static function detail(int $id): array
    {
        $s = self::find($id);
        return [
            'software' => $s,
            'servers' => Repo::query(
                'SELECT sv.server_id, sv.asset_no, sv.server_nm, sv.form_cd, sv.status_cd, m.install_path, m.install_version
                   FROM asset_software_server m JOIN asset_server sv ON sv.company_cd = m.company_cd AND sv.server_id = m.server_id
                  WHERE m.company_cd = :company_cd AND m.software_id = :id ORDER BY sv.asset_no',
                ['id' => $id]
            ),
            'services' => Repo::query(
                'SELECT v.service_id, v.service_cd, v.service_nm FROM asset_software_service m JOIN service v ON v.company_cd = m.company_cd AND v.service_id = m.service_id
                  WHERE m.company_cd = :company_cd AND m.software_id = :id ORDER BY v.sort_no, v.service_cd',
                ['id' => $id]
            ),
            'licenses' => AssetLicenseService::forSoftware($id),
            'certs' => Repo::query(
                'SELECT c.cert_id, c.cert_nm, c.expires_on, c.use_yn FROM asset_cert_software m JOIN asset_cert c ON c.company_cd = m.company_cd AND c.cert_id = m.cert_id
                  WHERE m.company_cd = :company_cd AND m.software_id = :id ORDER BY c.expires_on',
                ['id' => $id]
            ),
            'accounts' => Repo::list('asset_account', ['software_id' => $id], 'account_id'),
        ];
    }
}
