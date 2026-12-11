<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Repo;

/** 처리자가 없어 멈춘 진행 중 요청 점검: 현재 단계를 처리할 활성 사용자(처리자 유형 + 대리 지정)가 한 명도 없는 요청. */
final class StuckCheck
{
    /** @return list<array{request_id:int,request_no:string,title:string,step_nm:string,actor_type:string,requester_nm:string}> */
    public static function list(): array
    {
        $out = [];
        foreach (Repo::query(
            "SELECT r.request_id FROM request r
              WHERE r.company_cd = :company_cd AND r.status = 'IN_PROGRESS' AND r.current_step_no IS NOT NULL
              ORDER BY r.request_id"
        ) as $row) {
            $req = WorkflowService::request((int)$row['request_id']);
            $svc = WorkflowService::service($req);
            if (ActorResolver::currentActorIds($req, $svc) !== []) {
                continue;
            }
            $def = Repo::find('process_step', ['version_id' => (int)$req['version_id'], 'step_no' => (int)$req['current_step_no']]);
            $requester = Repo::find('user', ['user_id' => (int)$req['requester_id']]);
            $out[] = [
                'request_id' => (int)$req['request_id'], 'request_no' => (string)$req['request_no'], 'title' => (string)$req['title'],
                'step_nm' => (string)($def['step_nm'] ?? ''), 'actor_type' => (string)($def['actor_type'] ?? ''),
                'requester_nm' => (string)($requester['user_nm'] ?? ''),
            ];
        }
        return $out;
    }
}
