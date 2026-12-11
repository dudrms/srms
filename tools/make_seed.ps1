# 고객사 배포용 시드 DB 생성(개발 전용): 샘플 없는 데모 DB 를 만들고 회사코드/회사명/비밀번호를 바꿔 단일 파일로 저장한다.
# 사용: powershell -File tools\make_seed.ps1 [-Company PMCM] [-CompanyName "포스코MC머티리얼즈"] [-OutDir dist\seed] [-Password ...] [-MailDomain ...]
param(
    [string]$Company = 'PMCM',
    [string]$CompanyName = '포스코MC머티리얼즈',
    [string]$OutDir = 'dist\seed',
    [string]$Password = '',
    [string]$MailDomain = ''
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
$php = Join-Path $root '.tools\php\php.exe'
if (-not (Test-Path $php)) { $php = 'php' }
$ini = Join-Path $root '.tools\php\php.ini'
$phpArgs = @(); if (Test-Path $ini) { $phpArgs = @('-c', $ini) }

# 운영 환경 변수가 남아 있으면 데모 생성이 거부되고, 개발 설정이 섞이면 결과가 달라진다.
foreach ($k in 'APP_ENV', 'DB_PATH', 'STORAGE_PATH', 'SINGLE_COMPANY') { Remove-Item "Env:$k" -ErrorAction SilentlyContinue }

$out = Join-Path $root $OutDir
$work = Join-Path $env:TEMP ('srms_seed_' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Force $out, $work | Out-Null
$final = Join-Path $out 'srms.sqlite'
if (Test-Path $final) { Remove-Item $final -Force }

try {
    Write-Host '[1/3] 데모 DB 생성(샘플 없음)'
    & $php @phpArgs bin\demo.php "--db=$work\demo.sqlite" --reset --no-samples | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'demo.php failed' }

    Write-Host '[2/3] 회사코드/회사명/비밀번호 정리 + 무결성 검사'
    $a = @('tools\seed_finalize.php', "--db=$work\demo.sqlite", "--out=$final", "--company=$Company", "--name=$CompanyName")
    if ($Password -ne '') { $a += "--password=$Password" }
    if ($MailDomain -ne '') { $a += "--mail-domain=$MailDomain" }
    $res = & $php @phpArgs @a
    if ($LASTEXITCODE -ne 0) { throw ($res -join "`n") }
    $res | ForEach-Object { Write-Host "      $_" }

    Write-Host '[3/3] 결과 파일 확인'
    $f = Get-Item $final
    $hash = (Get-FileHash $final -Algorithm SHA256).Hash
    Write-Host ("      {0} ({1:N0} bytes) SHA256={2}" -f $f.FullName, $f.Length, $hash)
    Write-Host ("      -wal/-shm 파일 없음: " + (-not ((Test-Path "$final-wal") -or (Test-Path "$final-shm"))))

    # 비밀번호는 패키지 밖(dist\seed)에 따로 보관한다. 패키지에는 포함하지 않는다.
    $pwLine = ($res | Where-Object { $_ -like 'password*' }) -join ''
    Set-Content -Path (Join-Path $out 'credentials.txt') -Value @("company: $Company", $pwLine) -Encoding UTF8
    Write-Host "      계정 정보 저장: $out\credentials.txt (패키지에 넣지 마세요)"
} finally {
    Remove-Item $work -Recurse -Force -ErrorAction SilentlyContinue
}
