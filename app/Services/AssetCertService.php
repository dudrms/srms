<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Repo;

/** SSL 인증서 대장(도메인 1:N, 소프트웨어·서버 N:M). */
final class AssetCertService
{
    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return ['use_yn' => 1];
    }

    /** @return array<string,mixed> */
    public static function find(int $id): array
    {
        return Repo::find('asset_cert', ['cert_id' => $id]) ?? throw new ProcessError('process.err_not_found');
    }

    /** @param array<string,mixed> $in @param bool|string $confirm true(내부 호출) 또는 화면에서 확인한 경고 서명 */
    public static function save(?int $id, array $in, bool|string $confirm): int
    {
        if (AssetService::truncated($in)) {
            throw new ProcessError('asset.err_truncated');
        }
        return (int)Db::tx(static function () use ($id, $in, $confirm): int {
            $cur = $id === null ? null : self::find($id);
            $v = AssetService::collect('cert', $in, $cur);
            AssetService::checkTerm($v, 'issued_on', 'expires_on', null, t('asset.f.issued_on'), t('asset.f.expires_on'));
            $domains = [];
            foreach (AssetService::rows($in, 'rows_domain', ['domain_nm']) as $r) {
                $d = strtolower($r['domain_nm']);
                if (preg_match('/^(\*\.)?[a-z0-9]([a-z0-9._-]{0,251}[a-z0-9])?$/', $d) !== 1) {
                    throw new ProcessError('asset.err_domain', ['domain' => $r['domain_nm']]);
                }
                $domains[$d] = $d;
            }
            if ($domains === []) {
                throw new ProcessError('asset.err_domain_required');
            }
            $software = AssetService::pickerIds($in, 'map_software', AssetService::softwareOptions() + self::mappedSoftware($id));
            $servers = AssetService::pickerIds($in, 'map_server', AssetService::serverOptions() + self::mappedServers($id));

            $warn = [];
            if ((int)$v['use_yn'] === 1) {
                foreach ($domains as $d) {
                    $o = Repo::queryOne(
                        'SELECT c.cert_nm FROM asset_cert_domain x JOIN asset_cert c ON c.company_cd = x.company_cd AND c.cert_id = x.cert_id
                          WHERE x.company_cd = :company_cd AND x.domain_nm = :d AND c.cert_id <> :id AND c.use_yn = 1 LIMIT 1',
                        ['d' => $d, 'id' => $id ?? 0]
                    );
                    if ($o !== null) {
                        $warn[] = ['asset.warn_dup_domain', ['domain' => $d, 'name' => $o['cert_nm']]];
                    }
                }
            }
            if ($warn !== [] && !AssetService::confirmed($confirm, $warn)) {
                throw new AssetWarning($warn);
            }

            $before = $id === null ? [] : AssetService::relSnapshot('cert', $id);
            if ($id === null) {
                $id = AssetService::insert('cert', $v);
            } else {
                AssetService::update('cert', $id, $v, (array)$cur);
            }
            foreach (['asset_cert_domain', 'asset_cert_software', 'asset_cert_server'] as $t) {
                Repo::delete($t, ['cert_id' => $id]);
            }
            foreach ($domains as $d) {
                Repo::insert('asset_cert_domain', ['cert_id' => $id, 'domain_nm' => $d]);
            }
            foreach (array_keys($software) as $sid) {
                Repo::insert('asset_cert_software', ['cert_id' => $id, 'software_id' => $sid]);
            }
            foreach (array_keys($servers) as $sid) {
                Repo::insert('asset_cert_server', ['cert_id' => $id, 'server_id' => $sid]);
            }
            if ($before !== []) {
                AssetService::logRelChanges('cert', $id, $before);
            }
            return $id;
        });
    }
    /** @return array<int,string> */
    private static function mappedSoftware(?int $id): array
    {
        $out = [];
        foreach ($id === null ? [] : Repo::query(
            'SELECT s.software_id, s.sw_nm, s.version FROM asset_cert_software m JOIN asset_software s ON s.company_cd = m.company_cd AND s.software_id = m.software_id
              WHERE m.company_cd = :company_cd AND m.cert_id = :id',
            ['id' => $id]
        ) as $r) {
            $out[(int)$r['software_id']] = $r['sw_nm'] . ((string)$r['version'] !== '' ? ' ' . $r['version'] : '');
        }
        return $out;
    }

    /** @return array<int,string> */
    private static function mappedServers(?int $id): array
    {
        $out = [];
        foreach ($id === null ? [] : Repo::query(
            'SELECT s.server_id, s.asset_no, s.server_nm FROM asset_cert_server m JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
              WHERE m.company_cd = :company_cd AND m.cert_id = :id',
            ['id' => $id]
        ) as $r) {
            $out[(int)$r['server_id']] = $r['asset_no'] . ' ' . $r['server_nm'];
        }
        return $out;
    }

    /** @param array<string,string> $f @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public static function listFor(array $f, bool $all = false): array
    {
        $where = ['c.company_cd = :company_cd'];
        $p = [];
        $status = $f['status'] ?? '';
        if ($status === '') {
            $where[] = 'c.use_yn = 1';
        } elseif ($status === 'OFF') {
            $where[] = 'c.use_yn = 0';
        }
        if (($f['type'] ?? '') !== '') {
            $where[] = 'c.type_cd = :ty';
            $p['ty'] = $f['type'];
        }
        AssetService::ownerFilter($where, $p, 'c', $f['owner'] ?? '');
        if (ctype_digit($f['within'] ?? '') && (int)$f['within'] > 0) {
            $where[] = 'c.expires_on <= :lim';
            $p['lim'] = date('Y-m-d', strtotime('+' . (int)$f['within'] . ' days'));
        }
        if (($f['q'] ?? '') !== '') {
            $like = AssetService::like($f['q']);
            $or = [];
            foreach (['c.cert_nm', 'c.issuer'] as $i => $c) {
                $or[] = $c . ' LIKE :q' . $i . ' ESCAPE \'\\\'';
                $p['q' . $i] = $like;
            }
            $or[] = 'EXISTS (SELECT 1 FROM asset_cert_domain x WHERE x.company_cd = c.company_cd AND x.cert_id = c.cert_id AND x.domain_nm LIKE :qd ESCAPE \'\\\')';
            $p['qd'] = $like;
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        return AssetService::paged(
            'c.*, u.user_nm AS owner_nm, (SELECT GROUP_CONCAT(x.domain_nm, \', \') FROM asset_cert_domain x WHERE x.company_cd = c.company_cd AND x.cert_id = c.cert_id) AS domains',
            'asset_cert c LEFT JOIN user u ON u.company_cd = c.company_cd AND u.user_id = c.owner_id',
            implode(' AND ', $where), $p, 'c.expires_on, c.cert_nm', $f, $all
        );
    }

    /** @return array<string,mixed> */
    public static function detail(int $id): array
    {
        $c = self::find($id);
        return [
            'cert' => $c,
            'domains' => Repo::list('asset_cert_domain', ['cert_id' => $id], 'domain_nm'),
            'software' => Repo::query(
                'SELECT s.software_id, s.sw_nm, s.version FROM asset_cert_software m JOIN asset_software s ON s.company_cd = m.company_cd AND s.software_id = m.software_id
                  WHERE m.company_cd = :company_cd AND m.cert_id = :id ORDER BY s.sw_nm',
                ['id' => $id]
            ),
            'servers' => Repo::query(
                'SELECT s.server_id, s.asset_no, s.server_nm FROM asset_cert_server m JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
                  WHERE m.company_cd = :company_cd AND m.cert_id = :id ORDER BY s.asset_no',
                ['id' => $id]
            ),
        ];
    }
}
