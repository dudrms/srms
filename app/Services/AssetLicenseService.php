<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Repo;

/** 라이선스 대장(소프트웨어 1:N, 적용 서버 N:M). */
final class AssetLicenseService
{
    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return ['use_yn' => 1];
    }

    /** @return array<string,mixed> */
    public static function find(int $id): array
    {
        return Repo::find('asset_license', ['license_id' => $id]) ?? throw new ProcessError('process.err_not_found');
    }

    /** @param array<string,mixed> $in @param bool|string $confirm true(내부 호출) 또는 화면에서 확인한 경고 서명 */
    public static function save(?int $id, array $in, bool|string $confirm): int
    {
        if (AssetService::truncated($in)) {
            throw new ProcessError('asset.err_truncated');
        }
        return (int)Db::tx(static function () use ($id, $in, $confirm): int {
            $cur = $id === null ? null : self::find($id);
            $v = AssetService::collect('license', $in, $cur);
            AssetService::checkTerm($v, 'valid_from', 'valid_to', 'perpetual', t('asset.f.valid_from'), t('asset.f.valid_to'));
            if ((int)$v['perpetual'] === 1) {
                $v['valid_to'] = null;
            }
            $servers = AssetService::pickerIds($in, 'map_server', AssetService::serverOptions(false, null) + self::mappedServers($id), ['qty_used']);
            $used = 0;
            foreach ($servers as $sid => $x) {
                if ($x['qty_used'] === '') {
                    $servers[$sid]['qty_used'] = '1';
                } elseif (preg_match('/^\d{1,9}$/', $x['qty_used']) !== 1 || (int)$x['qty_used'] < 1) {
                    throw new ProcessError('asset.err_invalid', ['field' => t('asset.f.qty_used')]);
                }
                $used += (int)$servers[$sid]['qty_used'];
            }

            $warn = [];
            if ($v['qty_total'] !== null && $used > (int)$v['qty_total']) {
                $warn[] = ['asset.warn_over_qty', ['used' => $used, 'total' => (int)$v['qty_total']]];
            }
            if ($v['contract_no'] !== null) {
                $o = Repo::queryOne(
                    'SELECT lic_nm FROM asset_license WHERE company_cd = :company_cd AND contract_no = :c AND license_id <> :id LIMIT 1',
                    ['c' => $v['contract_no'], 'id' => $id ?? 0]
                );
                if ($o !== null) {
                    $warn[] = ['asset.warn_dup_contract', ['name' => $o['lic_nm']]];
                }
            }
            if ($warn !== [] && !AssetService::confirmed($confirm, $warn)) {
                throw new AssetWarning($warn);
            }

            $before = $id === null ? [] : AssetService::relSnapshot('license', $id);
            if ($id === null) {
                $id = AssetService::insert('license', $v);
            } else {
                AssetService::update('license', $id, $v, (array)$cur);
            }
            Repo::delete('asset_license_server', ['license_id' => $id]);
            foreach ($servers as $sid => $x) {
                Repo::insert('asset_license_server', ['license_id' => $id, 'server_id' => $sid, 'qty_used' => (int)$x['qty_used']]);
            }
            if ($before !== []) {
                AssetService::logRelChanges('license', $id, $before);
            }
            return $id;
        });
    }
    /** @return array<int,string> */
    private static function mappedServers(?int $id): array
    {
        if ($id === null) {
            return [];
        }
        $out = [];
        foreach (Repo::query(
            'SELECT s.server_id, s.asset_no, s.server_nm FROM asset_license_server m JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
              WHERE m.company_cd = :company_cd AND m.license_id = :id',
            ['id' => $id]
        ) as $r) {
            $out[(int)$r['server_id']] = $r['asset_no'] . ' ' . $r['server_nm'];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public static function forSoftware(int $softwareId): array
    {
        return Repo::query(
            'SELECT l.*, (SELECT COALESCE(SUM(m.qty_used), 0) FROM asset_license_server m WHERE m.company_cd = l.company_cd AND m.license_id = l.license_id) AS used_qty
               FROM asset_license l WHERE l.company_cd = :company_cd AND l.software_id = :id ORDER BY l.valid_to IS NULL, l.valid_to',
            ['id' => $softwareId]
        );
    }

    /** @param array<string,string> $f @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public static function listFor(array $f, bool $all = false): array
    {
        $where = ['l.company_cd = :company_cd'];
        $p = [];
        $status = $f['status'] ?? '';
        if ($status === '') {
            $where[] = 'l.use_yn = 1';
        } elseif ($status === 'OFF') {
            $where[] = 'l.use_yn = 0';
        }
        if (($f['type'] ?? '') !== '') {
            $where[] = 'l.type_cd = :ty';
            $p['ty'] = $f['type'];
        }
        if (ctype_digit($f['software'] ?? '') && (int)$f['software'] > 0) {
            $where[] = 'l.software_id = :sw';
            $p['sw'] = (int)$f['software'];
        }
        if (ctype_digit($f['within'] ?? '') && (int)$f['within'] > 0) {
            $where[] = 'l.perpetual = 0 AND l.valid_to IS NOT NULL AND l.valid_to <= :lim';
            $p['lim'] = date('Y-m-d', strtotime('+' . (int)$f['within'] . ' days'));
        }
        if (($f['q'] ?? '') !== '') {
            $like = AssetService::like($f['q']);
            $or = [];
            foreach (['l.lic_nm', 'l.contract_no', 'l.vendor_nm', 'sw.sw_nm'] as $i => $c) {
                $or[] = $c . ' LIKE :q' . $i . ' ESCAPE \'\\\'';
                $p['q' . $i] = $like;
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        return AssetService::paged(
            'l.*, sw.sw_nm, sw.version, (SELECT COALESCE(SUM(m.qty_used), 0) FROM asset_license_server m WHERE m.company_cd = l.company_cd AND m.license_id = l.license_id) AS used_qty,
             (SELECT COUNT(*) FROM asset_license_server m WHERE m.company_cd = l.company_cd AND m.license_id = l.license_id) AS srv_cnt',
            'asset_license l JOIN asset_software sw ON sw.company_cd = l.company_cd AND sw.software_id = l.software_id',
            implode(' AND ', $where), $p, 'l.perpetual, l.valid_to IS NULL, l.valid_to, l.lic_nm', $f, $all
        );
    }

    /** @return array<string,mixed> */
    public static function detail(int $id): array
    {
        $l = self::find($id);
        return [
            'license' => $l,
            'software' => Repo::find('asset_software', ['software_id' => (int)$l['software_id']]),
            'servers' => Repo::query(
                'SELECT s.server_id, s.asset_no, s.server_nm, s.form_cd, m.qty_used FROM asset_license_server m
                   JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
                  WHERE m.company_cd = :company_cd AND m.license_id = :id ORDER BY s.asset_no',
                ['id' => $id]
            ),
        ];
    }
}
