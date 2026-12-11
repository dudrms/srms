# 개발용 서버(PHP 내장 서버). 운영에서는 Apache/Nginx 를 사용한다.
param([int]$Port = 8080)
$root = Split-Path -Parent $PSScriptRoot
$php = Join-Path $root '.tools\php\php.exe'
if (-not (Test-Path $php)) { $php = 'php' }
$ini = Join-Path $root '.tools\php\php.ini'
$phpArgs = @(); if (Test-Path $ini) { $phpArgs = @('-c', $ini) }
# 코드가 새 마이그레이션을 가지고 있으면 DB 에 먼저 적용한다(멱등). 미적용 상태로 서버를 띄우면 화면이 500 이 된다.
& $php @phpArgs (Join-Path $root 'bin\migrate.php')
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
$serveArgs = @('-S', "127.0.0.1:$Port", '-t', (Join-Path $root 'public'))
& $php @phpArgs @serveArgs
