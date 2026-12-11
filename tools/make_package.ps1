# 고객사 배포 패키지(tar.gz) 생성(개발 전용).
# 최초 설치용:  powershell -File tools\make_package.ps1 [-Company PMCM] [-ServerIp 10.0.0.5] [-Port 4321] [-SeedDb dist\seed\srms.sqlite]   → dist\srms-<버전>-full.tar.gz (시드 DB 포함)
# 재배포용:     powershell -File tools\make_package.ps1 -Update                                                                          → dist\srms-<버전>-update.tar.gz (시드 DB 없음, 운영 DB 를 덮어쓰지 않음)
# 포함: app bin(demo.php 제외) database deploy public vendor docs(사내용 문서 제외) docker-compose.yml .env.example VERSION env.pmcm.sample storage 빈 폴더 (+ full 은 seed\srms.sqlite)
# 제외: .tools .git .env tests tools 설계서.md 개발관리.md 개발 DB/첨부/로그/메일 및 그 밖의 *.sqlite
param(
    [string]$Company = 'PMCM',
    [string]$ServerIp = 'SERVER_IP',
    [int]$Port = 4321,
    [string]$SeedDb = 'dist\seed\srms.sqlite',
    [string]$OutDir = 'dist',
    [string]$Version = (Get-Date -Format 'yyyyMMdd-HHmm'),
    [switch]$Update
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
$utf8 = New-Object System.Text.UTF8Encoding($false)
$type = if ($Update) { 'update' } else { 'full' }

if (-not $Update -and -not (Test-Path $SeedDb)) { throw "시드 DB 가 없습니다: $SeedDb (먼저 tools\make_seed.ps1 실행)" }
$out = Join-Path $root $OutDir
$stage = Join-Path $out 'stage'
$pkgRoot = Join-Path $stage 'srms'
if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory -Force $pkgRoot | Out-Null

Write-Host '[1/5] 파일 복사'
foreach ($d in 'app', 'bin', 'database', 'deploy', 'public', 'vendor', 'docs') {
    Copy-Item (Join-Path $root $d) (Join-Path $pkgRoot $d) -Recurse -Force
}
Copy-Item (Join-Path $root 'docker-compose.yml') $pkgRoot
Copy-Item (Join-Path $root '.env.example') $pkgRoot
Remove-Item (Join-Path $pkgRoot 'bin\demo.php') -Force
# 사내용 문서(개발 계정·경로·QA 기록 포함)는 고객사에 주지 않는다. 남기는 문서의 링크도 패키지 복사본에서만 정리한다.
foreach ($n in '유지보수인수인계.md', '신규회사설치가이드.md', '테스트시나리오.md', '배포운영가이드.md') { Remove-Item (Join-Path $pkgRoot "docs\$n") -Force -ErrorAction SilentlyContinue }
function Edit-Doc([string]$name, [string]$pattern, [string]$replacement) {
    $p = Join-Path $pkgRoot "docs\$name"
    $t = [IO.File]::ReadAllText($p, $utf8)
    $n = [regex]::Replace($t, $pattern, $replacement)
    if ($n -eq $t) { throw "문서 링크 정리 실패: $name" }
    [IO.File]::WriteAllText($p, $n, $utf8)
}
Edit-Doc '설치운영가이드.md' '(?m)^관련 문서:.*$' '관련 문서: [사용자매뉴얼.md](사용자매뉴얼.md)'
Edit-Doc '사용자매뉴얼.md' ' 자세한 현장 설치 순서는 \[신규회사설치가이드\.md\]\(신규회사설치가이드\.md\) 를 보세요\.' ''
Get-ChildItem $pkgRoot -Recurse -Force | Where-Object { $_.Name -in '__pycache__', 'Thumbs.db' -or $_.Extension -in '.sqlite', '.log', '.tmp' } | Remove-Item -Recurse -Force
foreach ($s in 'db', 'attachments', 'logs', 'backup', 'mail') {
    New-Item -ItemType Directory -Force (Join-Path $pkgRoot "storage\$s") | Out-Null
    New-Item -ItemType File -Force (Join-Path $pkgRoot "storage\$s\.gitkeep") | Out-Null
}
if (-not $Update) {
    New-Item -ItemType Directory -Force (Join-Path $pkgRoot 'seed') | Out-Null
    Copy-Item $SeedDb (Join-Path $pkgRoot 'seed\srms.sqlite')
}
$ver = @('SRMS package', "version: $Version", "type: $type", "company: $Company", ('built: ' + (Get-Date -Format 'yyyy-MM-dd HH:mm')))
[IO.File]::WriteAllText((Join-Path $pkgRoot 'VERSION'), (($ver -join "`n") + "`n"), $utf8)

Write-Host '[2/5] 줄바꿈 LF 정규화(docker-compose.yml, .env.example)'
foreach ($f in 'docker-compose.yml', '.env.example') {
    $p = Join-Path $pkgRoot $f
    $t = [IO.File]::ReadAllText($p, $utf8) -replace "`r`n", "`n"
    [IO.File]::WriteAllText($p, $t, $utf8)
}

Write-Host '[3/5] 설정 예시(env.pmcm.sample) 생성'
$set = [ordered]@{
    'APP_ENV' = 'production'
    'APP_URL' = "http://${ServerIp}:$Port"
    'SINGLE_COMPANY' = $Company
    'MAIL_DRIVER' = 'off'
}
$lines = foreach ($l in ([IO.File]::ReadAllText((Join-Path $pkgRoot '.env.example'), $utf8) -split "`n")) {
    $k = if ($l -match '^([A-Z_]+)=') { $Matches[1] } else { '' }
    if ($k -ne '' -and $set.Contains($k)) { "$k=$($set[$k])" } else { $l }
}
$lines += ''
$lines += '# Docker 접속 포트(docker-compose.yml). 바꾸면 APP_URL 의 포트도 함께 바꾸세요'
$lines += "SRMS_PORT=$Port"
$lines += '# 회사를 추가로 운영하려면 SINGLE_COMPANY 를 비우고 `bin/company.php add` 를 사용합니다'
[IO.File]::WriteAllText((Join-Path $pkgRoot 'env.pmcm.sample'), (($lines -join "`n").TrimEnd() + "`n"), $utf8)

Write-Host '[4/5] tar.gz 생성'
$tgz = Join-Path $out "srms-$Version-$type.tar.gz"
if (Test-Path $tgz) { Remove-Item $tgz -Force }
& tar.exe -czf $tgz -C $stage srms
if ($LASTEXITCODE -ne 0) { throw 'tar failed' }

Write-Host '[5/5] 패키지 내용 검증'
$list = & tar.exe -tzf $tgz
$bad = $list | Where-Object { $_ -match '(^|/)(\.tools|\.git|tests|tools)(/|$)|(^|/)\.env$|설계서\.md|개발관리\.md|bin/demo\.php' }
$sq = $list | Where-Object { $_ -match '\.sqlite' }
Write-Host ("      항목 수: {0}" -f $list.Count)
Write-Host ("      금지 항목(.tools/.git/tests/tools/.env/개발문서/demo.php): {0}" -f @($bad).Count)
Write-Host ("      sqlite 파일: {0}" -f (($sq | ForEach-Object { $_ }) -join ', '))
$chk = Join-Path $env:TEMP ('srms_pkgchk_' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory $chk | Out-Null
try {
    & tar.exe -xzf $tgz -C $chk
    $dc = [IO.File]::ReadAllBytes((Join-Path $chk 'srms\docker-compose.yml'))
    $crCount = ($dc | Where-Object { $_ -eq 13 }).Count
    Write-Host ("      docker-compose.yml CR 개수: {0}" -f $crCount)
    if ($Update) {
        $sameSeed = -not (Test-Path (Join-Path $chk 'srms\seed'))
        Write-Host ("      업데이트 패키지에 seed 폴더 없음: {0}" -f $sameSeed)
        $expectSq = 0
    } else {
        $sameSeed = (Get-FileHash (Join-Path $chk 'srms\seed\srms.sqlite')).Hash -eq (Get-FileHash $SeedDb).Hash
        Write-Host ("      시드 DB 원본과 동일: {0}" -f $sameSeed)
        $expectSq = 1
    }
    $leak = Get-ChildItem $chk -Recurse -File -Include *.php, *.md, *.yml, *.sample, *.example, *.txt, *.json | Select-String -Pattern 'Admin1234|Sadmin1234|Demo1234|c:\\dev|\.\./(유지보수인수인계|신규회사설치가이드|테스트시나리오|배포운영가이드)|\]\((유지보수인수인계|신규회사설치가이드|테스트시나리오|배포운영가이드)\.md\)' -Encoding UTF8
    Write-Host ("      개발 계정/경로/끊어진 링크 검색 결과: {0}건" -f @($leak).Count)
    if (@($leak).Count -ne 0) { $leak | Select-Object -First 5 | ForEach-Object { Write-Host "        $($_.Path):$($_.LineNumber)" } }
    Write-Host ("      VERSION 파일: " + ((Get-Content (Join-Path $chk 'srms\VERSION') -Encoding UTF8) -join ' / '))
    if (@($bad).Count -ne 0 -or $crCount -ne 0 -or -not $sameSeed -or @($sq).Count -ne $expectSq -or @($leak).Count -ne 0) { throw '패키지 검증 실패' }
} finally {
    Remove-Item $chk -Recurse -Force -ErrorAction SilentlyContinue
    Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
}
$f = Get-Item $tgz
Write-Host ("`n완료: {0} ({1:N1} MB)" -f $f.FullName, ($f.Length / 1MB))
Write-Host ("SHA256: {0}" -f (Get-FileHash $tgz -Algorithm SHA256).Hash)
