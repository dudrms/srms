<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Response;
use App\Services\ProcessError;
use App\Services\ProcessService;

final class ProcessMapController extends Controller
{
    public function index(): Response
    {
        return $this->view('admin/processes/map', ProcessService::mappingMatrix());
    }

    /** 서비스×유지보수 타입별 적용 프로세스 표를 Excel(.xlsx)로 내려받는다. */
    public function export(): Response
    {
        $m = ProcessService::mappingMatrix();
        $pname = [];
        foreach ($m['processes'] as $p) {
            $pname[(int)$p['process_id']] = master_name('PROCESS', (string)$p['process_cd'], (string)$p['process_nm']);
        }
        $head = [t('service.code'), t('map.service')];
        foreach ($m['types'] as $t) {
            $head[] = master_name('CODE', 'MAINT_TYPE:' . $t['code_cd'], (string)$t['code_nm']);
        }
        $lines = [];
        foreach ($m['services'] as $s) {
            $line = [$s['service_cd'], master_name('SERVICE', (string)$s['service_cd'], (string)$s['service_nm'])];
            foreach ($m['types'] as $t) {
                $pid = $m['map'][$s['service_id'] . '|' . $t['code_cd']] ?? 0;
                $line[] = $pname[$pid] ?? '';
            }
            $lines[] = $line;
        }
        return $this->xlsx('process_map', [['name' => t('nav.process_map'), 'head' => $head, 'rows' => $lines]], 'PROCESS_MAP_EXPORT', (string)count($lines));
    }

    public function save(): Response
    {
        $post = $_POST['map'] ?? [];
        try {
            ProcessService::saveMapping(is_array($post) ? $post : []);
            Audit::log('PROCESS_MAP_SAVE');
            $this->flash('success', 'common.saved');
        } catch (ProcessError $e) {
            $this->flash('danger', $e->key, $e->params);
        }
        return $this->redirect('/admin/process-map');
    }
}
