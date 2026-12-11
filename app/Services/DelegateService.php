<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Repo;

/**
 * 처리자 대리 지정: 조직 개편·퇴사·롤 회수로 현재 단계를 처리할 사람이 없을 때 운영 권한자(요청 분할·담당자 지정)가
 * 진행 중 요청의 현재 단계에 한해 추가 처리자를 지정한다. 기존 처리자 규칙은 그대로이고, 단계가 넘어가면(회차 증가) 효력이 사라진다.
 */
final class DelegateService
{
    /** 지정할 수 있는 상태인가(진행 중이고 현재 단계가 활성). */
    public static function canDelegate(array $req): bool
    {
        try {
            self::current($req);
            return true;
        } catch (ProcessError) {
            return false;
        }
    }

    /** @return array{0:array<string,mixed>,1:array<string,mixed>} [현재 단계 정의, 현재 request_step] */
    private static function current(array $req): array
    {
        if ((string)$req['status'] !== WorkflowService::ST_PROGRESS || WorklogService::isLog($req) || $req['current_step_no'] === null) {
            throw new ProcessError('delegate.err_state');
        }
        $no = (int)$req['current_step_no'];
        $def = Repo::find('process_step', ['version_id' => (int)$req['version_id'], 'step_no' => $no]) ?? throw new ProcessError('process.err_not_found');
        $rs = Repo::find('request_step', ['request_id' => (int)$req['request_id'], 'step_no' => $no]) ?? throw new ProcessError('process.err_not_found');
        if ((string)$rs['status'] !== 'ACTIVE') {
            throw new ProcessError('delegate.err_state');
        }
        return [$def, $rs];
    }

    /** 단계 처리 권한(STEP_ACT)이 있는 활성 사용자. 대리 처리자는 이 권한이 있어야 처리 화면에 들어올 수 있다. @return list<array<string,mixed>> */
    public static function candidates(): array
    {
        return Repo::query(
            'SELECT DISTINCT u.user_id, u.user_nm, u.login_id, u.dept_id, d.dept_nm
               FROM user u JOIN user_role ur ON ur.company_cd = u.company_cd AND ur.user_id = u.user_id
               LEFT JOIN dept d ON d.company_cd = u.company_cd AND d.dept_id = u.dept_id
              WHERE u.company_cd = :company_cd AND u.use_yn = 1 AND (ur.role_cd = \'SYS_ADMIN\' OR EXISTS (
                    SELECT 1 FROM role_permission rp WHERE rp.company_cd = ur.company_cd AND rp.role_cd = ur.role_cd AND rp.perm_cd = \'STEP_ACT\'))
              ORDER BY u.user_nm, u.login_id'
        );
    }

    /** @return int 새 delegate_id */
    public static function assign(int $rid, int $byUserId, int $toUserId, string $reason): int
    {
        return (int)Db::tx(static function () use ($rid, $byUserId, $toUserId, $reason): int {
            $req = WorkflowService::request($rid);
            [$def, $rs] = self::current($req);
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 2000) {
                throw new ProcessError('delegate.err_reason');
            }
            if (!in_array($toUserId, array_map('intval', array_column(self::candidates(), 'user_id')), true)) {
                throw new ProcessError('delegate.err_user');
            }
            foreach (ActorResolver::activeDelegates($req) as $d) {
                if ((int)$d['user_id'] === $toUserId) {
                    throw new ProcessError('delegate.err_dup');
                }
            }
            $id = Repo::insert('step_delegate', [
                'request_id' => $rid, 'rstep_id' => (int)$rs['rstep_id'], 'round' => (int)$rs['round'], 'user_id' => $toUserId,
                'assigned_by' => $byUserId, 'reason' => $reason, 'created_at' => now_str(),
            ]);
            if ($toUserId !== $byUserId) {
                Notifier::delegated($req, $def, $rs, $toUserId, $byUserId, $id);
            }
            return $id;
        });
    }

    /** 유효한 대리 지정을 취소한다. */
    public static function revoke(int $rid, int $delegateId, int $byUserId): void
    {
        Db::tx(static function () use ($rid, $delegateId, $byUserId): void {
            $req = WorkflowService::request($rid);
            foreach (ActorResolver::activeDelegates($req) as $d) {
                if ((int)$d['delegate_id'] === $delegateId) {
                    Repo::update('step_delegate', ['delegate_id' => $delegateId], ['revoked_at' => now_str(), 'revoked_by' => $byUserId]);
                    return;
                }
            }
            throw new ProcessError('delegate.err_none');
        });
    }

    /** 요청 이력(타임라인)용 이벤트: 지정과 취소. @return list<array<string,mixed>> */
    public static function timeline(int $rid): array
    {
        $ev = [];
        foreach (Repo::query(
            'SELECT d.delegate_id, d.created_at, d.revoked_at, d.reason, d.round, rs.step_no, rs.step_nm, tu.user_nm AS to_nm, bu.user_nm AS by_nm, ru.user_nm AS rev_nm
               FROM step_delegate d
               JOIN request_step rs ON rs.company_cd = d.company_cd AND rs.rstep_id = d.rstep_id
               JOIN user tu ON tu.company_cd = d.company_cd AND tu.user_id = d.user_id
               JOIN user bu ON bu.company_cd = d.company_cd AND bu.user_id = d.assigned_by
               LEFT JOIN user ru ON ru.company_cd = d.company_cd AND ru.user_id = d.revoked_by
              WHERE d.company_cd = :company_cd AND d.request_id = :rid',
            ['rid' => $rid]
        ) as $d) {
            $base = ['ord' => 1, 'step_no' => (int)$d['step_no'], 'step_nm' => (string)$d['step_nm'], 'action' => null];
            $ev[] = $base + [
                'at' => (string)$d['created_at'], 'id' => (int)$d['delegate_id'] * 2, 'kind' => 'DELEGATE', 'user' => (string)$d['by_nm'],
                'text' => (string)$d['to_nm'] . ' — ' . (string)$d['reason'],
            ];
            if ($d['revoked_at'] !== null) {
                $ev[] = $base + [
                    'at' => (string)$d['revoked_at'], 'id' => (int)$d['delegate_id'] * 2 + 1, 'kind' => 'DELEGATE_REVOKE', 'user' => (string)($d['rev_nm'] ?? $d['by_nm']),
                    'text' => (string)$d['to_nm'],
                ];
            }
        }
        return $ev;
    }
}
