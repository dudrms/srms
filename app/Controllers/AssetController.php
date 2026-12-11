<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Repo;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AssetCertService;
use App\Services\AssetExpiry;
use App\Services\AssetFiles;
use App\Services\AssetLicenseService;
use App\Services\AssetSchema;
use App\Services\AssetServerService;
use App\Services\AssetService;
use App\Services\AssetSoftwareService;
use App\Services\AssetWarning;
use App\Services\AttachmentService;
use App\Services\ProcessError;
use App\Services\ReportService;

/** 자원관리(서버/장비, 소프트웨어, 라이선스, SSL 인증서). 조회는 ASSET_VIEW, 변경은 ASSET_EDIT. */
final class AssetController extends Controller
{
    private const PATHS = ['servers' => 'server', 'software' => 'software', 'licenses' => 'license', 'certs' => 'cert'];
    private const FILTERS = [
        'server' => ['q', 'category', 'form', 'location', 'status', 'crit', 'owner', 'host', 'view'],
        'software' => ['q', 'category', 'status', 'crit', 'owner'],
        'license' => ['q', 'type', 'status', 'software', 'within'],
        'cert' => ['q', 'type', 'status', 'owner', 'within'],
    ];

    // ------------------------------------------------------------ 현황판/만료

    public function dashboard(): Response
    {
        return $this->view('assets/dashboard', ['d' => AssetExpiry::dashboard(), 'canEdit' => can('ASSET_EDIT')]);
    }

    public function expiry(): Response
    {
        $within = Request::get('within', '90');
        $within = in_array($within, ['-1', '30', '60', '90', '180', 'all'], true) ? $within : '90';
        $over = Request::get('over');
        $over = in_array($over, ['-1', '30', '60'], true) ? (int)$over : null;
        $kind = Request::get('kind');
        $kind = in_array($kind, AssetExpiry::KINDS, true) ? $kind : '';
        return $this->view('assets/expiry', [
            'items' => AssetExpiry::items($within === 'all' ? null : (int)$within, null, $kind, $over),
            'within' => $within,
            'over' => $over,
            'kind' => $kind,
        ]);
    }

    // ------------------------------------------------------------ 목록

    public function index(string $entity): Response
    {
        $e = $this->ent($entity);
        $f = $this->filters($e);
        $data = $this->list($e, $f);
        return $this->view('assets/index', $data + [
            'entity' => $e, 'filter' => $f, 'maps' => $this->maps(), 'canEdit' => can('ASSET_EDIT'),
            'ctx' => ['users' => Repo::list('user', [], 'user_nm')],
            'swOptions' => AssetService::softwareOptions(),
        ]);
    }

    public function export(string $entity): Response
    {
        $e = $this->ent($entity);
        $data = $this->list($e, $this->filters($e), true);
        $maps = $this->maps();
        $fields = AssetSchema::entity($e)['fields'];
        $head = [];
        foreach ($fields as $f) {
            $head[] = AssetSchema::label($f);
        }
        $extra = ['server' => ['asset.f.ips', 'asset.f.host'], 'software' => [], 'license' => ['asset.f.software'], 'cert' => ['asset.f.domains']][$e];
        foreach ($extra as $k) {
            $head[] = t($k);
        }
        $rows = [];
        foreach ($data['rows'] as $r) {
            $line = [];
            foreach ($fields as $f) {
                $line[] = $this->plain($f, $r, $maps);
            }
            $line = array_merge($line, match ($e) {
                'server' => [(string)($r['ips'] ?? ''), $r['host_no'] === null ? '' : $r['host_no'] . ' ' . $r['host_nm']],
                'license' => [(string)$r['sw_nm']],
                'cert' => [(string)$r['domains']],
                default => [],
            });
            $rows[] = $line;
        }
        Audit::log('ASSET_EXPORT', $e);
        return new Response(200, ReportService::csv(['head' => $head, 'rows' => $rows]), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="srms_asset_' . $e . '_' . date('Ymd') . '.csv"',
        ]);
    }

    // ------------------------------------------------------------ 등록/수정

    public function create(string $entity): Response
    {
        $e = $this->ent($entity);
        $old = $this->defaults($e);
        $rel = $this->relation($e, null);
        if ($e === 'license' && $this->intParam(Request::get('software')) > 0) {
            $old['software_id'] = $this->intParam(Request::get('software'));
        }
        if ($e === 'server') {
            $src = $this->intParam(Request::get('copy'));
            $host = $this->intParam(Request::get('host'));
            if ($src > 0) {
                $row = Repo::find('asset_server', ['server_id' => $src]) ?? $this->abort(404);
                foreach (['asset_no', 'vm_name', 'vm_uid', 'serial_no'] as $k) {
                    $row[$k] = null;
                }
                $old = $row;
                $rel = $this->relation($e, $src);
                $rel['ips'] = [];
                $rel['accounts'] = [];
            } elseif ($host > 0) {
                $old = ['form_cd' => 'VIRTUAL', 'host_id' => $host, 'virt_platform_cd' => Repo::find('asset_server', ['server_id' => $host])['virt_platform_cd'] ?? null] + $old;
            }
        }
        return $this->form($e, null, $old, $rel);
    }

    public function store(string $entity): Response
    {
        return $this->saveForm($this->ent($entity), null);
    }

    public function edit(string $entity, string $id): Response
    {
        $e = $this->ent($entity);
        $row = $this->row($e, $id);
        return $this->form($e, (int)$row[AssetSchema::entity($e)['pk']], $row, $this->relation($e, (int)$row[AssetSchema::entity($e)['pk']]));
    }

    public function update(string $entity, string $id): Response
    {
        $e = $this->ent($entity);
        $row = $this->row($e, $id);
        return $this->saveForm($e, (int)$row[AssetSchema::entity($e)['pk']]);
    }

    private function saveForm(string $e, ?int $id): Response
    {
        $in = $_POST;
        // 확인 체크는 화면에 보여 준 경고 서명과 같을 때만 인정한다(확인 후 입력을 바꿔 새 경고가 생기면 다시 묻는다).
        $confirm = Request::post('confirm_warn') === '1' ? Request::post('confirm_sig') : '';
        // 등록 화면의 일회용 토큰: 같은 확인 요청을 다시 보내(새로고침·더블클릭) 같은 자원이 여러 건 생기지 않게 한다.
        $once = $id === null ? Request::post('once') : '';
        if ($once !== '') {
            $tokens = (array)Session::get('asset_once', []);
            if (!in_array($once, $tokens, true)) {
                $this->flash('warning', 'asset.err_replay');
                return $this->redirect('/resources/' . $this->path($e));
            }
        }
        try {
            $newId = match ($e) {
                'server' => AssetServerService::save($id, $in, $confirm),
                'software' => AssetSoftwareService::save($id, $in, $confirm),
                'license' => AssetLicenseService::save($id, $in, $confirm),
                'cert' => AssetCertService::save($id, $in, $confirm),
            };
        } catch (ProcessError $err) {
            $this->flash('danger', $err->key, $err->params);
            return $this->form($e, $id, $in, $this->relation($e, $id, true));
        } catch (AssetWarning $w) {
            return $this->form($e, $id, $in, $this->relation($e, $id, true), $w->items);
        }
        if ($once !== '') {
            Session::set('asset_once', array_values(array_diff((array)Session::get('asset_once', []), [$once])));
        }
        $this->flash('success', 'common.saved');
        return $this->redirect('/resources/' . $this->path($e) . '/' . $newId);
    }

    // ------------------------------------------------------------ 상세/첨부

    public function show(string $entity, string $id): Response
    {
        $e = $this->ent($entity);
        $this->row($e, $id);
        $pk = (int)$id;
        $d = match ($e) {
            'server' => AssetServerService::detail($pk),
            'software' => AssetSoftwareService::detail($pk),
            'license' => AssetLicenseService::detail($pk),
            'cert' => AssetCertService::detail($pk),
        };
        $type = AssetSchema::entity($e)['owner'];
        $maps = $this->maps();
        if ($e === 'server' && $d['host'] !== null) {
            $maps['hosts'][(int)$d['host']['server_id']] = $d['host']['asset_no'] . ' ' . $d['host']['server_nm'];
        }
        if ($e === 'license') {
            $maps['sw'][(int)$d['license']['software_id']] = (string)($d['software']['sw_nm'] ?? '');
        }
        return $this->view('assets/show', $d + [
            'entity' => $e, 'id' => $pk, 'maps' => $maps, 'canEdit' => can('ASSET_EDIT'),
            'files' => AssetFiles::list($type, $pk), 'history' => AssetService::history($type, $pk),
            'ctx' => ['users' => Repo::list('user', [], 'user_nm')],
        ]);
    }

    public function upload(string $entity, string $id): Response
    {
        $e = $this->ent($entity);
        $this->row($e, $id);
        $type = AssetSchema::entity($e)['owner'];
        $uid = (int)AssetService::uid();
        $files = $_FILES['files'] ?? null;
        if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                try {
                    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                        throw new ProcessError('attach.err_size', ['mb' => AssetFiles::MAX_MB]);
                    }
                    $tmp = (string)($files['tmp_name'][$i] ?? '');
                    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                        throw new ProcessError('attach.err_upload');
                    }
                    AssetFiles::ingest($type, (int)$id, $uid, $tmp, (string)$name);
                } catch (ProcessError $err2) {
                    Session::flash('danger', AttachmentService::cleanName((string)$name) . ': ' . t($err2->key, $err2->params));
                }
            }
        }
        return $this->redirect('/resources/' . $this->path($e) . '/' . (int)$id . '#files');
    }

    public function download(string $aid): Response
    {
        try {
            [$a, $path] = AssetFiles::locate($this->intParam($aid));
        } catch (ProcessError) {
            $this->abort(404);
        }
        return Response::download($path, (string)$a['orig_name'], (int)$a['size_byte']);
    }

    public function deleteFile(string $aid): Response
    {
        try {
            $a = AssetFiles::remove($this->intParam($aid));
        } catch (ProcessError) {
            $this->abort(404);
        }
        $this->flash('success', 'common.deleted');
        $e = AssetService::GROUPS[(string)$a['owner_type']] ?? 'server';
        return $this->redirect('/resources/' . $this->path($e) . '/' . (int)$a['owner_id'] . '#files');
    }

    // ------------------------------------------------------------ 내부

    private function ent(string $path): string
    {
        return self::PATHS[$path] ?? $this->abort(404);
    }

    private function path(string $entity): string
    {
        return (string)array_search($entity, self::PATHS, true);
    }

    /** @return array<string,mixed> */
    private function row(string $entity, string $id): array
    {
        $e = AssetSchema::entity($entity);
        $n = $this->intParam($id);
        return ($n > 0 ? Repo::find($e['table'], [$e['pk'] => $n]) : null) ?? $this->abort(404);
    }

    /** @return array<string,string> */
    private function filters(string $entity): array
    {
        $f = ['page' => Request::get('page', '1')];
        foreach (self::FILTERS[$entity] as $k) {
            $f[$k] = trim(Request::get($k));
        }
        return $f;
    }

    /** @param array<string,string> $f @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int} */
    private function list(string $entity, array $f, bool $all = false): array
    {
        return match ($entity) {
            'server' => AssetServerService::listFor($f, $all),
            'software' => AssetSoftwareService::listFor($f, $all),
            'license' => AssetLicenseService::listFor($f, $all),
            'cert' => AssetCertService::listFor($f, $all),
        };
    }

    /** @return array<string,mixed> */
    private function defaults(string $entity): array
    {
        return match ($entity) {
            'server' => AssetServerService::defaults(),
            'software' => AssetSoftwareService::defaults(),
            'license' => AssetLicenseService::defaults(),
            'cert' => AssetCertService::defaults(),
        };
    }

    /** @return array<string,mixed> */
    private function maps(): array
    {
        return ['users' => AssetService::userNames(), 'depts' => AssetService::deptNames(), 'sw' => [], 'hosts' => []];
    }

    private function plain(array $f, array $row, array $maps): string
    {
        $v = $row[$f['k']] ?? null;
        if ($f['t'] === 'b') {
            return (int)$v === 1 ? t('asset.yes') : t('asset.no');
        }
        if ($v === null || $v === '') {
            return '';
        }
        return match ($f['t']) {
            'c' => AssetService::codeName((string)$f['g'], (string)$v),
            'u' => (string)($maps['users'][(int)$v] ?? $v),
            'p' => (string)($maps['depts'][(int)$v] ?? $v),
            'sw' => (string)($row['sw_nm'] ?? $v),
            'host' => trim((string)($row['host_no'] ?? '') . ' ' . (string)($row['host_nm'] ?? '')),
            default => (string)$v,
        };
    }

    /**
     * 폼에 쓰는 매핑·행 데이터. 저장 실패로 다시 그릴 때는 제출한 값에서, 아니면 DB 에서 읽는다.
     * @return array<string,mixed>
     */
    private function relation(string $entity, ?int $id, bool $fromPost = false): array
    {
        $in = $_POST;
        $db = !$fromPost && $id !== null;
        $pick = static fn(string $name, array $valid, array $extras, callable $load): array
            => $fromPost ? AssetService::pickerIds($in, $name, $valid, $extras) : ($db ? $load() : []);
        $svcOpts = AssetService::serviceOptions()
            + ($entity === 'server' ? AssetService::linkedServices('asset_server_service', 'server_id', $id) : ($entity === 'software' ? AssetService::linkedServices('asset_software_service', 'software_id', $id) : []));
        switch ($entity) {
            case 'server':
                return [
                    'ips' => $fromPost ? AssetService::rows($in, 'rows_ip', ['ip_addr', 'use_cd', 'note'], 50, false) : ($db ? Repo::list('asset_ip', ['server_id' => $id], 'ip_id') : []),
                    'attrs' => $fromPost ? AssetService::rows($in, 'rows_attr', ['attr_nm', 'attr_val'], 50, false) : ($db ? Repo::list('asset_server_attr', ['server_id' => $id], 'sort_no, attr_id') : []),
                    'accounts' => $fromPost ? AssetService::rows($in, 'rows_acct', ['login_id', 'purpose', 'access_note', 'secret_loc', 'pw_changed_on', 'owner_id', 'note'], 50, false)
                        : ($db ? Repo::list('asset_account', ['server_id' => $id], 'account_id') : []),
                    'services' => $pick('map_service', $svcOpts, [], fn(): array => $this->idMap('asset_server_service', 'server_id', $id, 'service_id')),
                    'svcOptions' => $svcOpts,
                ];
            case 'software':
                $srv = AssetService::serverOptions();
                return [
                    'servers' => $pick('map_server', $srv + $this->idOptions('asset_software_server', 'software_id', (int)$id, 'server_id'), ['install_path', 'install_version'], function () use ($id): array {
                        $o = [];
                        foreach (Repo::list('asset_software_server', ['software_id' => $id]) as $r) {
                            $o[(int)$r['server_id']] = ['install_path' => (string)$r['install_path'], 'install_version' => (string)$r['install_version']];
                        }
                        return $o;
                    }),
                    'services' => $pick('map_service', $svcOpts, [], fn(): array => $this->idMap('asset_software_service', 'software_id', $id, 'service_id')),
                    'accounts' => $fromPost ? AssetService::rows($in, 'rows_acct', ['login_id', 'purpose', 'access_note', 'secret_loc', 'pw_changed_on', 'owner_id', 'note'], 50, false)
                        : ($db ? Repo::list('asset_account', ['software_id' => $id], 'account_id') : []),
                    'srvOptions' => $srv + $this->idOptions('asset_software_server', 'software_id', (int)$id, 'server_id'),
                    'svcOptions' => $svcOpts,
                ];
            case 'license':
                $srv = AssetService::serverOptions();
                return [
                    'servers' => $pick('map_server', $srv + $this->idOptions('asset_license_server', 'license_id', (int)$id, 'server_id'), ['qty_used'], function () use ($id): array {
                        $o = [];
                        foreach (Repo::list('asset_license_server', ['license_id' => $id]) as $r) {
                            $o[(int)$r['server_id']] = ['qty_used' => (string)$r['qty_used']];
                        }
                        return $o;
                    }),
                    'srvOptions' => $srv + $this->idOptions('asset_license_server', 'license_id', (int)$id, 'server_id'),
                ];
            default:
                $srv = AssetService::serverOptions();
                $sw = AssetService::softwareOptions();
                return [
                    'domains' => $fromPost ? AssetService::rows($in, 'rows_domain', ['domain_nm'], 50, false) : ($db ? Repo::list('asset_cert_domain', ['cert_id' => $id], 'domain_nm') : []),
                    'software' => $pick('map_software', $sw + $this->idOptions('asset_cert_software', 'cert_id', (int)$id, 'software_id'), [], fn(): array => $this->idMap('asset_cert_software', 'cert_id', $id, 'software_id')),
                    'servers' => $pick('map_server', $srv + $this->idOptions('asset_cert_server', 'cert_id', (int)$id, 'server_id'), [], fn(): array => $this->idMap('asset_cert_server', 'cert_id', $id, 'server_id')),
                    'srvOptions' => $srv + $this->idOptions('asset_cert_server', 'cert_id', (int)$id, 'server_id'),
                    'swOptions' => $sw + $this->idOptions('asset_cert_software', 'cert_id', (int)$id, 'software_id'),
                ];
        }
    }

    /** @return array<int,array<string,string>> id => [] */
    private function idMap(string $table, string $ownerCol, ?int $id, string $col): array
    {
        $o = [];
        foreach ($id === null ? [] : Repo::list($table, [$ownerCol => $id]) as $r) {
            $o[(int)$r[$col]] = [];
        }
        return $o;
    }

    /** 폐기되어 선택 목록에서 빠졌어도 이미 연결된 항목은 이름을 보여 주기 위한 옵션. @return array<int,string> */
    private function idOptions(string $table, string $ownerCol, int $id, string $col): array
    {
        if ($id <= 0) {
            return [];
        }
        $out = [];
        $names = $col === 'server_id' ? 'SELECT server_id AS id, asset_no || \' \' || server_nm AS nm FROM asset_server WHERE company_cd = :company_cd'
            : 'SELECT software_id AS id, sw_nm AS nm FROM asset_software WHERE company_cd = :company_cd';
        $all = array_column(Repo::query($names), 'nm', 'id');
        foreach (Repo::list($table, [$ownerCol => $id]) as $r) {
            $out[(int)$r[$col]] = (string)($all[(int)$r[$col]] ?? $r[$col]);
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $old @param array<string,mixed> $rel
     * @param list<array{0:string,1:array<string,mixed>}> $warnings
     */
    private function form(string $entity, ?int $id, array $old, array $rel, array $warnings = []): Response
    {
        $ctx = [
            'users' => Repo::list('user', [], 'user_nm'),
            'depts' => Repo::list('dept', [], 'sort_no, dept_nm'),
            'sw' => AssetService::softwareOptions(isset($old['software_id']) ? (int)$old['software_id'] : null),
            'hosts' => AssetService::serverOptions(true, isset($old['host_id']) && $old['host_id'] !== '' ? (int)$old['host_id'] : null),
        ];
        $once = '';
        if ($id === null) {
            $tokens = (array)Session::get('asset_once', []);
            $posted = Request::post('once');
            $once = $posted !== '' && in_array($posted, $tokens, true) ? $posted : bin2hex(random_bytes(16));
            if (!in_array($once, $tokens, true)) {
                $tokens[] = $once;
                Session::set('asset_once', array_slice($tokens, -20));
            }
        }
        return $this->view('assets/form', [
            'entity' => $entity, 'id' => $id, 'old' => $old, 'rel' => $rel, 'ctx' => $ctx, 'warnings' => $warnings,
            'once' => $once, 'warnSig' => $warnings === [] ? '' : AssetService::sig($warnings),
        ]);
    }
}
