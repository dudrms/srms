<?php
declare(strict_types=1);

// 고객사 배포용 시드 DB 마무리(개발 전용). 사용: php tools/seed_finalize.php --db=<입력> --out=<출력> --company=PMCM --name="회사명" [--from=DEMO] [--password=...] [--mail-domain=example.co.kr]
// - 회사코드/회사명 변경, 모든 사용자 비밀번호 교체, 요청·로그 비움, 무결성 검사 후 단일 파일(VACUUM INTO)로 저장한다.

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Auth;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$opt = getopt('', ['db:', 'out:', 'company:', 'name:', 'from::', 'password::', 'mail-domain::']);
foreach (['db', 'out', 'company', 'name'] as $k) {
    if (empty($opt[$k]) || !is_string($opt[$k])) {
        fwrite(STDERR, "missing --$k\n");
        exit(1);
    }
}
$in = $opt['db'];
$out = $opt['out'];
$to = $opt['company'];
$name = $opt['name'];
$from = is_string($opt['from'] ?? null) && $opt['from'] !== '' ? $opt['from'] : 'DEMO';
$domain = is_string($opt['mail-domain'] ?? null) ? $opt['mail-domain'] : '';

function fail(string $msg): never
{
    fwrite(STDERR, "ERROR: $msg\n");
    exit(1);
}

if (preg_match('/^[A-Za-z0-9_-]{1,20}$/', $to) !== 1) {
    fail('company code must be 1-20 chars of A-Z a-z 0-9 _ -');
}
if (!is_file($in)) {
    fail("input DB not found: $in");
}
if (file_exists($out)) {
    fail("output already exists: $out");
}
if ($domain !== '' && preg_match('/^[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/', $domain) !== 1) {
    fail('invalid --mail-domain');
}

$password = is_string($opt['password'] ?? null) && $opt['password'] !== '' ? $opt['password'] : null;
$generated = $password === null;
if ($generated) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    do {
        $password = '';
        for ($i = 0; $i < 12; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
    } while (preg_match('/[A-Za-z]/', $password) !== 1 || preg_match('/\d/', $password) !== 1);
}
if (strlen($password) < 8 || preg_match('/[A-Za-z]/', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
    fail('password must be at least 8 chars with letters and digits');
}

$pdo = new PDO('sqlite:' . $in);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = OFF');

$companies = $pdo->query('SELECT company_cd FROM company')->fetchAll(PDO::FETCH_COLUMN);
if ($companies !== [$from]) {
    fail('input DB must contain exactly one company (' . $from . '), found: ' . implode(',', $companies));
}

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$hasCompany = [];
foreach ($tables as $t) {
    $cols = array_column($pdo->query('PRAGMA table_info("' . $t . '")')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (in_array('company_cd', $cols, true)) {
        $hasCompany[] = $t;
    }
}

// 실적/이력 테이블(자식 → 부모 순서). 이 도구의 입력은 샘플 없는 데모 DB 이므로 보통 이미 비어 있다.
$purge = ['approval', 'attachment', 'comment', 'schedule_change', 'schedule_agreement', 'step_delegate', 'request_step', 'request', 'request_seq', 'audit_log', 'notification_log', 'login_fail'];

$pdo->beginTransaction();
try {
    foreach ($purge as $t) {
        if (in_array($t, $tables, true)) {
            $pdo->exec('DELETE FROM "' . $t . '"');
        }
    }
    if ($to !== $from) {
        foreach ($hasCompany as $t) {
            $st = $pdo->prepare('UPDATE "' . $t . '" SET company_cd = :n WHERE company_cd = :o');
            $st->execute(['n' => $to, 'o' => $from]);
        }
    }
    $pdo->prepare('UPDATE company SET company_nm = :n WHERE company_cd = :c')->execute(['n' => $name, 'c' => $to]);

    $users = (int)$pdo->query('SELECT COUNT(*) FROM "user"')->fetchColumn();
    $upd = $pdo->prepare('UPDATE "user" SET pw_hash = :h, last_login = NULL WHERE user_id = :id');
    foreach ($pdo->query('SELECT user_id FROM "user"')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $upd->execute(['h' => Auth::hashPassword($password), 'id' => $id]);
    }
    if ($domain !== '') {
        $pdo->prepare("UPDATE \"user\" SET email = login_id || '@' || :d")->execute(['d' => $domain]);
    }

    $bad = $pdo->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);
    if ($bad !== []) {
        throw new RuntimeException('foreign_key_check failed: ' . json_encode($bad[0]));
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fail($e->getMessage());
}

$ic = $pdo->query('PRAGMA integrity_check')->fetchColumn();
if ($ic !== 'ok') {
    fail('integrity_check: ' . $ic);
}
$pdo->exec('VACUUM INTO ' . $pdo->quote($out));
$pdo = null;

// 결과 파일 검증
$chk = new PDO('sqlite:' . $out);
$chk->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$rows = $chk->query('SELECT company_cd, company_nm FROM company')->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) !== 1 || $rows[0]['company_cd'] !== $to) {
    fail('output verification failed (company)');
}
// 시스템 기본 프로세스(기타작업일지)가 처음부터 들어 있어야 한다.
$wl = (int)$chk->query("SELECT COUNT(*) FROM process_master WHERE process_cd = 'WORKLOG' AND company_cd = " . $chk->quote($to))->fetchColumn();
if ($wl !== 1) {
    fail('output verification failed: WORKLOG process missing');
}
foreach ($hasCompany as $t) {
    $n = (int)$chk->query('SELECT COUNT(*) FROM "' . $t . '" WHERE company_cd <> ' . $chk->quote($to))->fetchColumn();
    if ($n !== 0) {
        fail("output verification failed: $t has rows of another company");
    }
}
$left = 0;
foreach ($purge as $t) {
    if (in_array($t, $tables, true)) {
        $left += (int)$chk->query('SELECT COUNT(*) FROM "' . $t . '"')->fetchColumn();
    }
}
if ($left !== 0) {
    fail('output verification failed: transactional rows remain');
}
$migs = (int)$chk->query('SELECT COUNT(*) FROM schema_migration')->fetchColumn();
$logins = $chk->query('SELECT group_concat(login_id, \', \') FROM "user"')->fetchColumn();
$chk = null;

echo "seed DB   : $out\n";
echo "company   : $to ($name)\n";
echo "migration : $migs applied\n";
echo "accounts  : $users ($logins)\n";
echo 'password  : ' . $password . ($generated ? "   (generated; shared by all accounts)\n" : "\n");
if ($domain === '') {
    echo "WARNING   : account emails are still <id>@example.com. Change them in the admin screen or pass --mail-domain.\n";
}
