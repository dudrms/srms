<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Repo;

/** 만료 현황(라이선스·인증서·유지보수·지원종료)과 자원관리 현황판 집계. */
final class AssetExpiry
{
    public const SOON_DAYS = 30;
    /** 만료 집계에서 제외하는 자원 상태 */
    private const SKIP = '\'RETIRED\', \'PLANNED\'';
    public const KINDS = ['LICENSE', 'CERT', 'SERVER_MAINT', 'SW_MAINT', 'SERVER_HW_EOS', 'SERVER_OS_EOS', 'SW_EOS'];

    /** 종류 => [상세 경로 종류(entity), 라벨 키] */
    public const KIND_REF = [
        'LICENSE' => 'license', 'CERT' => 'cert', 'SERVER_MAINT' => 'server', 'SW_MAINT' => 'software',
        'SERVER_HW_EOS' => 'server', 'SERVER_OS_EOS' => 'server', 'SW_EOS' => 'software',
    ];

    /**
     * 만료일이 있는 모든 항목. 무기한·값 없음·폐기/도입예정·가상 서버의 하드웨어 항목은 제외한다.
     * @param ?int $within 오늘부터 N일 이내(이미 지난 것 포함)만. null 이면 전체
     * @param ?int $over 남은 일수가 이 값보다 큰 것만(예: -1 이면 오늘 이후). 구간(31~60일 등) 조회용
     * @return list<array{kind:string,ref_id:int,name:string,due:string,days:int,crit:?string,owner:?string}>
     */
    public static function items(?int $within = null, ?string $today = null, ?string $kind = null, ?int $over = null): array
    {
        $today ??= date('Y-m-d');
        $skip = self::SKIP;
        $sql = [
            'LICENSE' => "SELECT 'LICENSE' AS kind, l.license_id AS ref_id, sw.sw_nm || ' / ' || l.lic_nm AS name, l.valid_to AS due, sw.crit_cd AS crit, ou.user_nm AS owner
                FROM asset_license l JOIN asset_software sw ON sw.company_cd = l.company_cd AND sw.software_id = l.software_id
                LEFT JOIN user ou ON ou.company_cd = sw.company_cd AND ou.user_id = sw.owner_id
               WHERE l.company_cd = :company_cd AND l.use_yn = 1 AND l.perpetual = 0 AND l.valid_to IS NOT NULL AND sw.status_cd NOT IN ($skip)",
            'CERT' => "SELECT 'CERT', c.cert_id, c.cert_nm, c.expires_on, NULL, ou.user_nm
                FROM asset_cert c LEFT JOIN user ou ON ou.company_cd = c.company_cd AND ou.user_id = c.owner_id
               WHERE c.company_cd = :company_cd AND c.use_yn = 1",
            'SERVER_MAINT' => "SELECT 'SERVER_MAINT', s.server_id, s.asset_no || ' ' || s.server_nm, s.maint_to, s.crit_cd, ou.user_nm
                FROM asset_server s LEFT JOIN user ou ON ou.company_cd = s.company_cd AND ou.user_id = s.owner_id
               WHERE s.company_cd = :company_cd AND s.form_cd = 'PHYSICAL' AND s.maint_perpetual = 0 AND s.maint_to IS NOT NULL AND s.status_cd NOT IN ($skip)",
            'SW_MAINT' => "SELECT 'SW_MAINT', s.software_id, s.sw_nm, s.maint_to, s.crit_cd, ou.user_nm
                FROM asset_software s LEFT JOIN user ou ON ou.company_cd = s.company_cd AND ou.user_id = s.owner_id
               WHERE s.company_cd = :company_cd AND s.maint_perpetual = 0 AND s.maint_to IS NOT NULL AND s.status_cd NOT IN ($skip)",
            'SERVER_HW_EOS' => "SELECT 'SERVER_HW_EOS', s.server_id, s.asset_no || ' ' || s.server_nm, s.hw_eos_on, s.crit_cd, ou.user_nm
                FROM asset_server s LEFT JOIN user ou ON ou.company_cd = s.company_cd AND ou.user_id = s.owner_id
               WHERE s.company_cd = :company_cd AND s.form_cd = 'PHYSICAL' AND s.hw_eos_on IS NOT NULL AND s.status_cd NOT IN ($skip)",
            'SERVER_OS_EOS' => "SELECT 'SERVER_OS_EOS', s.server_id, s.asset_no || ' ' || s.server_nm, s.os_eos_on, s.crit_cd, ou.user_nm
                FROM asset_server s LEFT JOIN user ou ON ou.company_cd = s.company_cd AND ou.user_id = s.owner_id
               WHERE s.company_cd = :company_cd AND s.os_eos_on IS NOT NULL AND s.status_cd NOT IN ($skip)",
            'SW_EOS' => "SELECT 'SW_EOS', s.software_id, s.sw_nm, s.eos_on, s.crit_cd, ou.user_nm
                FROM asset_software s LEFT JOIN user ou ON ou.company_cd = s.company_cd AND ou.user_id = s.owner_id
               WHERE s.company_cd = :company_cd AND s.eos_on IS NOT NULL AND s.status_cd NOT IN ($skip)",
        ];
        if ($kind !== null && $kind !== '') {
            if (!isset($sql[$kind])) {
                return [];
            }
            $sql = [$kind => $sql[$kind]];
        }
        $p = [];
        $limit = '';
        if ($within !== null) {
            $limit = ' WHERE due <= :lim';
            $p['lim'] = date('Y-m-d', strtotime($today . ' +' . $within . ' days'));
        }
        $rows = Repo::query('WITH x(kind, ref_id, name, due, crit, owner) AS (' . implode(' UNION ALL ', $sql) . ') SELECT * FROM x' . $limit . ' ORDER BY due, name', $p);
        $t = strtotime($today);
        $out = [];
        foreach ($rows as $r) {
            $days = (int)round((strtotime((string)$r['due']) - $t) / 86400);
            if ($over !== null && $days <= $over) {
                continue;
            }
            $out[] = [
                'kind' => (string)$r['kind'], 'ref_id' => (int)$r['ref_id'], 'name' => (string)$r['name'], 'due' => (string)$r['due'],
                'days' => $days, 'crit' => $r['crit'] === null ? null : (string)$r['crit'],
                'owner' => $r['owner'] === null ? null : (string)$r['owner'],
            ];
        }
        return $out;
    }

    /** 만료됨 + 30일 이내 건수(홈 카드). */
    public static function soonCount(?string $today = null): int
    {
        return count(self::items(self::SOON_DAYS, $today));
    }

    /** @return string bootstrap 배경 색 이름 */
    public static function tone(int $days): string
    {
        return $days < 0 ? 'danger' : ($days <= 30 ? 'warning' : ($days <= 90 ? 'info' : 'secondary'));
    }

    /** @return array<string,mixed> 현황판 집계 */
    public static function dashboard(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $srv = Repo::queryOne(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(form_cd = 'PHYSICAL' AND location_cd = 'ONPREM'), 0) AS physical,
                    COALESCE(SUM(form_cd = 'VIRTUAL' AND location_cd = 'ONPREM'), 0) AS virtual,
                    COALESCE(SUM(location_cd = 'CLOUD'), 0) AS cloud,
                    COALESCE(SUM(form_cd = 'VIRTUAL' AND location_cd = 'ONPREM' AND host_id IS NULL), 0) AS vm_no_host,
                    COALESCE(SUM(status_cd = 'IDLE'), 0) AS idle,
                    COALESCE(SUM(status_cd = 'RETIRING'), 0) AS retiring
               FROM asset_server WHERE company_cd = :company_cd AND status_cd <> 'RETIRED'"
        ) ?? [];
        $items = self::items(null, $today);
        $bucket = ['expired' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0];
        foreach ($items as $i) {
            if ($i['days'] < 0) {
                $bucket['expired']++;
            } elseif ($i['days'] <= 30) {
                $bucket['d30']++;
            } elseif ($i['days'] <= 60) {
                $bucket['d60']++;
            } elseif ($i['days'] <= 90) {
                $bucket['d90']++;
            }
        }
        $hosts = [];
        foreach (Repo::query(
            "SELECT * FROM asset_server WHERE company_cd = :company_cd AND virt_host_yn = 1 AND form_cd = 'PHYSICAL' AND status_cd <> 'RETIRED' ORDER BY asset_no"
        ) as $h) {
            $hosts[] = ['host' => $h, 'cap' => AssetServerService::capacity($h)];
        }
        $svc = [];
        foreach (Repo::list('service', ['use_yn' => 1], 'sort_no, service_cd') as $s) {
            $svc[(int)$s['service_id']] = [
                'name' => master_name('SERVICE', (string)$s['service_cd'], (string)$s['service_nm']),
                'servers' => 0, 'software' => 0, 'lic_soon' => 0, 'cert_soon' => 0,
            ];
        }
        $lim = date('Y-m-d', strtotime($today . ' +' . self::SOON_DAYS . ' days'));
        $q = [
            'servers' => 'SELECT m.service_id AS sid, COUNT(DISTINCT m.server_id) AS n FROM asset_server_service m JOIN asset_server s ON s.company_cd = m.company_cd AND s.server_id = m.server_id
                           WHERE m.company_cd = :company_cd AND s.status_cd <> \'RETIRED\' GROUP BY m.service_id',
            'software' => 'SELECT m.service_id AS sid, COUNT(DISTINCT m.software_id) AS n FROM asset_software_service m JOIN asset_software s ON s.company_cd = m.company_cd AND s.software_id = m.software_id
                           WHERE m.company_cd = :company_cd AND s.status_cd <> \'RETIRED\' GROUP BY m.service_id',
            'lic_soon' => 'SELECT m.service_id AS sid, COUNT(DISTINCT l.license_id) AS n FROM asset_software_service m JOIN asset_license l ON l.company_cd = m.company_cd AND l.software_id = m.software_id
                           JOIN asset_software sw ON sw.company_cd = l.company_cd AND sw.software_id = l.software_id AND sw.status_cd NOT IN (' . self::SKIP . ')
                           WHERE m.company_cd = :company_cd AND l.use_yn = 1 AND l.perpetual = 0 AND l.valid_to IS NOT NULL AND l.valid_to <= :lim GROUP BY m.service_id',
            'cert_soon' => 'SELECT sid, COUNT(DISTINCT cert_id) AS n FROM (
                              SELECT m.service_id AS sid, c.cert_id AS cert_id FROM asset_software_service m JOIN asset_cert_software x ON x.company_cd = m.company_cd AND x.software_id = m.software_id
                                JOIN asset_cert c ON c.company_cd = x.company_cd AND c.cert_id = x.cert_id WHERE m.company_cd = :company_cd AND c.use_yn = 1 AND c.expires_on <= :lim
                              UNION
                              SELECT m.service_id, c.cert_id FROM asset_server_service m JOIN asset_cert_server x ON x.company_cd = m.company_cd AND x.server_id = m.server_id
                                JOIN asset_cert c ON c.company_cd = x.company_cd AND c.cert_id = x.cert_id WHERE m.company_cd = :company_cd AND c.use_yn = 1 AND c.expires_on <= :lim
                            ) GROUP BY sid',
        ];
        foreach ($q as $key => $sql) {
            foreach (Repo::query($sql, $key === 'servers' || $key === 'software' ? [] : ['lim' => $lim]) as $r) {
                if (isset($svc[(int)$r['sid']])) {
                    $svc[(int)$r['sid']][$key] = (int)$r['n'];
                }
            }
        }
        return [
            'servers' => $srv,
            'software' => (int)Repo::queryVal("SELECT COUNT(*) FROM asset_software WHERE company_cd = :company_cd AND status_cd <> 'RETIRED'"),
            'licenses' => (int)Repo::queryVal('SELECT COUNT(*) FROM asset_license WHERE company_cd = :company_cd AND use_yn = 1'),
            'certs' => (int)Repo::queryVal('SELECT COUNT(*) FROM asset_cert WHERE company_cd = :company_cd AND use_yn = 1'),
            'bucket' => $bucket,
            'soon' => $bucket['expired'] + $bucket['d30'],
            'hosts' => $hosts,
            'services' => $svc,
            'soon_items' => array_slice(array_values(array_filter($items, static fn(array $i): bool => $i['days'] <= 30)), 0, 10),
        ];
    }

    /** 사용자가 정/부 담당으로 지정된 자원(미사용 처리 경고용). @return array{server:int,software:int,cert:int} */
    public static function ownedBy(int $userId): array
    {
        $n = static fn(string $table, string $extra): int => (int)Repo::queryVal(
            'SELECT COUNT(*) FROM ' . $table . ' WHERE company_cd = :company_cd AND (owner_id = :u OR sub_owner_id = :u2)' . $extra,
            ['u' => $userId, 'u2' => $userId]
        );
        return [
            'server' => $n('asset_server', " AND status_cd <> 'RETIRED'"),
            'software' => $n('asset_software', " AND status_cd <> 'RETIRED'"),
            'cert' => $n('asset_cert', ' AND use_yn = 1'),
        ];
    }
}
