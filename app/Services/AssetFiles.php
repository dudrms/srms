<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Repo;
use App\Core\Scope;

/** 자원 대장 첨부(계약서·견적서 등). 저장 위치와 검사 규칙은 요청 첨부와 같고 백업 대상에도 포함된다. */
final class AssetFiles
{
    public const MAX_MB = 20;
    public const MAX_COUNT = 20;

    /** @return list<array<string,mixed>> */
    public static function list(string $type, int $id): array
    {
        return Repo::query(
            'SELECT a.*, u.user_nm FROM asset_attachment a LEFT JOIN user u ON u.company_cd = a.company_cd AND u.user_id = a.uploaded_by
              WHERE a.company_cd = :company_cd AND a.owner_type = :t AND a.owner_id = :id ORDER BY a.attach_id',
            ['t' => $type, 'id' => $id]
        );
    }

    private static function assertOwner(string $type, int $id): void
    {
        $name = AssetService::GROUPS[$type] ?? null;
        if ($name === null) {
            throw new ProcessError('process.err_not_found');
        }
        $e = AssetSchema::entity($name);
        if (Repo::find($e['table'], [$e['pk'] => $id]) === null) {
            throw new ProcessError('process.err_not_found');
        }
    }

    public static function ingest(string $type, int $id, int $uid, string $tmpPath, string $origName): int
    {
        self::assertOwner($type, $id);
        $name = AttachmentService::cleanName($origName);
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        $allowed = array_values(array_diff(AttachmentService::DEFAULT_EXTS, ProcessService::BLOCKED_EXTS));
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            throw new ProcessError('attach.err_ext', ['ext' => $ext === '' ? '-' : $ext]);
        }
        $size = is_file($tmpPath) ? (int)filesize($tmpPath) : 0;
        if ($size <= 0) {
            throw new ProcessError('attach.err_empty');
        }
        if ($size > self::MAX_MB * 1048576) {
            throw new ProcessError('attach.err_size', ['mb' => self::MAX_MB]);
        }
        if (Repo::count('asset_attachment', ['owner_type' => $type, 'owner_id' => $id]) >= self::MAX_COUNT) {
            throw new ProcessError('attach.err_count', ['n' => self::MAX_COUNT]);
        }
        $mime = AttachmentService::checkContent($ext, $tmpPath);
        $rel = date('Y') . '/' . date('m') . '/' . bin2hex(random_bytes(16));
        $dest = AttachmentService::fullPath(Scope::cd(), $rel);
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0750, true) && !is_dir(dirname($dest))) {
            throw new \RuntimeException('cannot create storage directory');
        }
        if (!copy($tmpPath, $dest)) {
            throw new \RuntimeException('cannot store attachment');
        }
        @unlink($tmpPath);
        $aid = Repo::insert('asset_attachment', [
            'owner_type' => $type, 'owner_id' => $id, 'orig_name' => $name, 'stored_name' => $rel, 'mime_type' => $mime,
            'size_byte' => $size, 'sha256' => hash_file('sha256', $dest), 'uploaded_by' => $uid, 'uploaded_at' => now_str(),
        ]);
        AssetService::logMap($type, $id, 'attach+ ' . $name);
        return $aid;
    }

    /** @return array<string,mixed> */
    public static function find(int $aid): array
    {
        return Repo::find('asset_attachment', ['attach_id' => $aid]) ?? throw new ProcessError('process.err_not_found');
    }

    /** @return array{0:array<string,mixed>,1:string} */
    public static function locate(int $aid): array
    {
        $a = self::find($aid);
        $path = AttachmentService::fullPath(Scope::cd(), (string)$a['stored_name']);
        if (!is_file($path)) {
            throw new ProcessError('process.err_not_found');
        }
        return [$a, $path];
    }

    public static function remove(int $aid): array
    {
        $a = self::find($aid);
        Repo::delete('asset_attachment', ['attach_id' => $aid]);
        $path = AttachmentService::fullPath(Scope::cd(), (string)$a['stored_name']);
        if (is_file($path)) {
            @unlink($path);
        }
        AssetService::logMap((string)$a['owner_type'], (int)$a['owner_id'], 'attach- ' . $a['orig_name']);
        return $a;
    }
}
