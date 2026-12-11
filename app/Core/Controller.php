<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function view(string $view, array $data = [], ?string $layout = 'layouts/main'): Response
    {
        return Response::html(View::render($view, $data, $layout));
    }

    protected function redirect(string $path): Response
    {
        return Response::redirect($path);
    }

    protected function flash(string $type, string $key, array $params = []): void
    {
        Session::flash($type, t($key, $params));
    }

    protected function abort(int $status): never
    {
        throw new HttpException($status);
    }

    protected function post(string $key, string $default = ''): string
    {
        return trim(Request::post($key, $default));
    }

    /** 오픈 리다이렉트 방지: 내부 경로만 허용한다. */
    protected function safePath(string $path, string $fallback = '/'): string
    {
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || preg_match('/[\\\\\r\n]/', $path) === 1) {
            return $fallback;
        }
        return $path;
    }

    protected function intParam(string $v): int
    {
        return ctype_digit($v) ? (int)$v : 0;
    }

    /**
     * Excel(.xlsx) 내려받기 응답(여러 시트 가능). 파일명은 `srms_<name>_YYYYMMDD.xlsx`, 캐시를 막고 감사 로그를 남긴다.
     * @param list<array{name:string,head:list<string>,rows:list<list<mixed>>,widths?:list<int>}> $sheets
     */
    protected function xlsx(string $name, array $sheets, string $audit, string $detail = ''): Response
    {
        Audit::log($audit, $detail);
        return new Response(200, \App\Services\XlsxWriter::buildSheets($sheets), [
            'Content-Type' => \App\Services\XlsxWriter::MIME,
            'Content-Disposition' => 'attachment; filename="srms_' . $name . '_' . date('Ymd') . '.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
