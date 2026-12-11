<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Repo;

/** 단계 처리자/참조자 해석. 특정 사용자 판정(isActor)과 목록 해석(userIds)을 제공한다. */
final class ActorResolver
{
    /** @return list<string> */
    public static function roleCodes(int $userId): array
    {
        return array_column(Repo::list('user_role', ['user_id' => $userId]), 'role_cd');
    }

    /** 요청별 담당자가 있으면 그 사람, 없으면 서비스 운영 담당자. */
    private static function itOwnerId(array $req, array $svc): ?int
    {
        $id = $req['it_assignee_id'] ?? $svc['it_owner_id'];
        return $id === null ? null : (int)$id;
    }

    /** @param array<string,mixed> $svc  @return list<int> 서비스 주관부서의 활성 현업 전산담당(BIZ_IT) 전원 */
    private static function bizDeptUserIds(array $svc): array
    {
        return self::roleUsersInDept($svc['biz_dept_id'] === null ? null : (int)$svc['biz_dept_id'], 'BIZ_IT');
    }

    /** @return list<int> 부서에 소속된 활성 사용자 중 해당 롤 보유자 전원. 부서가 없으면 빈 목록. */
    public static function roleUsersInDept(?int $deptId, string $role): array
    {
        if ($deptId === null) {
            return [];
        }
        return array_values(array_map('intval', array_column(Repo::query(
            'SELECT DISTINCT u.user_id FROM user u JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
              WHERE u.company_cd = :company_cd AND u.use_yn = 1 AND ur.role_cd = :r AND u.dept_id = :d',
            ['d' => $deptId, 'r' => $role]
        ), 'user_id')));
    }

    /** 사용자의 현재 소속 부서(없으면 null). */
    public static function deptIdOf(int $userId): ?int
    {
        $u = Repo::find('user', ['user_id' => $userId]);
        return $u === null || $u['dept_id'] === null ? null : (int)$u['dept_id'];
    }

    /** 요청자의 현재 소속 부서(없으면 null). 이 규칙은 RequestAccess::actorExpr(SQL)와 같아야 한다. */
    private static function requesterDeptId(array $req): ?int
    {
        return self::deptIdOf((int)$req['requester_id']);
    }

    /**
     * 프로세스(초안·적용 중 버전)에서 요청자 부서의 롤 로 쓰이는 롤 중, 이 사용자가 가진 롤을 같은 부서의 다른 활성 사용자도 가진 경우(부서당 1명 원칙 위반 점검용).
     * @return list<array{role:string,dept_id:int,n:int}>
     */
    public static function deptRoleDuplicates(int $userId): array
    {
        $u = Repo::find('user', ['user_id' => $userId, 'use_yn' => 1]);
        if ($u === null || $u['dept_id'] === null) {
            return [];
        }
        $used = array_column(Repo::query(
            'SELECT DISTINCT s.actor_value FROM process_step s JOIN process_version v ON v.company_cd = s.company_cd AND v.version_id = s.version_id
              WHERE s.company_cd = :company_cd AND s.actor_type = \'REQUESTER_DEPT_ROLE\' AND v.status IN (\'DRAFT\', \'ACTIVE\')'
        ), 'actor_value');
        $out = [];
        foreach (array_intersect(self::roleCodes($userId), $used) as $role) {
            $n = count(self::roleUsersInDept((int)$u['dept_id'], (string)$role));
            if ($n > 1) {
                $out[] = ['role' => (string)$role, 'dept_id' => (int)$u['dept_id'], 'n' => $n];
            }
        }
        return $out;
    }

    /** @return list<int> 서비스에 지정된 현업 IT 담당자(자격 여부와 무관) */
    public static function designatedBizOwners(int $serviceId): array
    {
        return array_values(array_map('intval', array_column(Repo::list('service_biz_it', ['service_id' => $serviceId]), 'user_id')));
    }

    /**
     * 지정된 현업 IT 담당자 중 지금 자격이 있는 사람(활성, BIZ_IT 롤, 서비스 주관부서 소속).
     * 이 규칙은 RequestAccess::bizOwnerCond(SQL)와 같아야 한다.
     * @param array<string,mixed> $svc  @return list<int>
     */
    public static function eligibleBizOwners(array $svc): array
    {
        if ($svc['biz_dept_id'] === null) {
            return [];
        }
        return array_values(array_map('intval', array_column(Repo::query(
            'SELECT DISTINCT u.user_id FROM service_biz_it b
               JOIN user u ON u.company_cd = b.company_cd AND u.user_id = b.user_id
               JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
              WHERE b.company_cd = :company_cd AND b.service_id = :s AND u.use_yn = 1 AND u.dept_id = :d AND ur.role_cd = \'BIZ_IT\'',
            ['s' => (int)$svc['service_id'], 'd' => (int)$svc['biz_dept_id']]
        ), 'user_id')));
    }

    /** 단계 처리 자격: 처리자 유형에 해당하거나, 현재 단계에 대리 지정된 사용자. @param array<string,mixed> $step process_step 행  @param array<string,mixed> $req  @param array<string,mixed> $svc */
    public static function isActor(array $step, array $req, array $svc, int $userId): bool
    {
        return self::isRegularActor($step, $req, $svc, $userId) || self::isDelegate($step, $req, $userId);
    }

    /**
     * 현재 단계(활성 회차)에 유효한 대리 지정. 단계가 넘어가거나 다시 활성화되면(회차 증가) 자동으로 사라진다.
     * 이 규칙은 RequestAccess::inbox(SQL)와 같아야 한다.
     * @param array<string,mixed> $req  @return list<array<string,mixed>>
     */
    public static function activeDelegates(array $req): array
    {
        if ((string)$req['status'] !== WorkflowService::ST_PROGRESS || $req['current_step_no'] === null) {
            return [];
        }
        return Repo::query(
            'SELECT d.delegate_id, d.user_id, d.assigned_by, d.reason, d.created_at, u.user_nm, bu.user_nm AS by_nm
               FROM step_delegate d
               JOIN request_step rs ON rs.company_cd = d.company_cd AND rs.rstep_id = d.rstep_id
               JOIN user u ON u.company_cd = d.company_cd AND u.user_id = d.user_id AND u.use_yn = 1
               LEFT JOIN user bu ON bu.company_cd = d.company_cd AND bu.user_id = d.assigned_by
              WHERE d.company_cd = :company_cd AND d.request_id = :r AND d.revoked_at IS NULL
                AND rs.status = \'ACTIVE\' AND d.round = rs.round AND rs.step_no = :n
              ORDER BY d.delegate_id',
            ['r' => (int)$req['request_id'], 'n' => (int)$req['current_step_no']]
        );
    }

    /** @param array<string,mixed> $step process_step 행  @param array<string,mixed> $req */
    public static function isDelegate(array $step, array $req, int $userId): bool
    {
        if ($req['current_step_no'] === null || (int)$step['step_no'] !== (int)$req['current_step_no']) {
            return false;
        }
        foreach (self::activeDelegates($req) as $d) {
            if ((int)$d['user_id'] === $userId) {
                return true;
            }
        }
        return false;
    }

    /** 현재 단계를 처리할 수 있는 활성 사용자 전원(처리자 유형 + 대리 지정). 진행 중이 아니면 빈 목록. @param array<string,mixed> $req  @param array<string,mixed> $svc  @return list<int> */
    public static function currentActorIds(array $req, array $svc): array
    {
        if ((string)$req['status'] !== WorkflowService::ST_PROGRESS || $req['current_step_no'] === null) {
            return [];
        }
        $def = Repo::find('process_step', ['version_id' => (int)$req['version_id'], 'step_no' => (int)$req['current_step_no']]);
        if ($def === null) {
            return [];
        }
        $ids = self::userIds($def, $req, $svc);
        foreach (self::activeDelegates($req) as $d) {
            $ids[] = (int)$d['user_id'];
        }
        return array_values(array_unique($ids));
    }

    /** 처리자 유형만으로 판정한 처리 자격(대리 지정 제외). @param array<string,mixed> $step  @param array<string,mixed> $req  @param array<string,mixed> $svc */
    public static function isRegularActor(array $step, array $req, array $svc, int $userId): bool
    {
        $u = Repo::find('user', ['user_id' => $userId, 'use_yn' => 1]);
        if ($u === null) {
            return false;
        }
        return match ((string)$step['actor_type']) {
            'ROLE' => in_array((string)$step['actor_value'], self::roleCodes($userId), true),
            'USER' => (string)$step['actor_value'] === (string)$userId,
            'REQUESTER' => (int)$req['requester_id'] === $userId,
            'REQUESTER_DEPT_ROLE' => $u['dept_id'] !== null && self::requesterDeptId($req) === (int)$u['dept_id']
                && in_array((string)$step['actor_value'], self::roleCodes($userId), true),
            'SERVICE_IT_OWNER' => ($owner = self::itOwnerId($req, $svc)) !== null && $owner === $userId,
            'SERVICE_BIZ_DEPT' => $svc['biz_dept_id'] !== null && $u['dept_id'] !== null
                && (int)$svc['biz_dept_id'] === (int)$u['dept_id'] && in_array('BIZ_IT', self::roleCodes($userId), true),
            'SERVICE_BIZ_OWNER' => in_array($userId, self::bizOwnerIds($svc), true),
            default => false,
        };
    }

    /** @return list<int> 해당 단계를 처리할 수 있는 활성 사용자 */
    public static function userIds(array $step, array $req, array $svc): array
    {
        $ids = match ((string)$step['actor_type']) {
            'ROLE' => array_column(Repo::query(
                'SELECT DISTINCT u.user_id FROM user u JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
                  WHERE u.company_cd = :company_cd AND u.use_yn = 1 AND ur.role_cd = :r',
                ['r' => (string)$step['actor_value']]
            ), 'user_id'),
            'USER' => array_column(Repo::list('user', ['user_id' => (int)$step['actor_value'], 'use_yn' => 1]), 'user_id'),
            'REQUESTER' => array_column(Repo::list('user', ['user_id' => (int)$req['requester_id'], 'use_yn' => 1]), 'user_id'),
            'REQUESTER_DEPT_ROLE' => self::roleUsersInDept(self::requesterDeptId($req), (string)$step['actor_value']),
            'SERVICE_IT_OWNER' => ($owner = self::itOwnerId($req, $svc)) === null ? [] : array_column(Repo::list('user', ['user_id' => $owner, 'use_yn' => 1]), 'user_id'),
            'SERVICE_BIZ_DEPT' => self::bizDeptUserIds($svc),
            'SERVICE_BIZ_OWNER' => self::bizOwnerIds($svc),
            default => [],
        };
        return array_values(array_map('intval', $ids));
    }

    /** 지정된 현업 IT 담당자중 자격 있는 사람, 없으면 주관부서 현업 전산담당 전원(미지정·자격 상실 폴백). @return list<int> */
    private static function bizOwnerIds(array $svc): array
    {
        $el = self::eligibleBizOwners($svc);
        return $el !== [] ? $el : self::bizDeptUserIds($svc);
    }

    /** @param array<string,mixed> $cc process_step_cc 행 @return list<int> 참조자로 해석된 활성 사용자 */
    public static function ccUserIds(array $cc, array $req, array $svc): array
    {
        if ((string)$cc['cc_type'] === 'DEPT') {
            return array_values(array_map('intval', array_column(Repo::list('user', ['dept_id' => (int)$cc['cc_value'], 'use_yn' => 1]), 'user_id')));
        }
        return self::userIds(['actor_type' => $cc['cc_type'], 'actor_value' => $cc['cc_value']], $req, $svc);
    }
}
