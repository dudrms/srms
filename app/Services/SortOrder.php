<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Repo;

/** 코드성 마스터(부서·서비스·롤·공통코드 그룹)의 표시 순서(sort_no). 목록·선택 목록은 `sort_no, 이름(코드)` 순으로 보여 준다. */
final class SortOrder
{
    private const TABLES = ['dept', 'service', 'role', 'code_group'];
    private const MAX = 99999;

    /** 새 항목의 기본 순서(현재 회사의 마지막 번호 + 1). */
    public static function next(string $table): int
    {
        if (!in_array($table, self::TABLES, true)) {
            throw new \InvalidArgumentException('invalid table');
        }
        return min(self::MAX, (int)Repo::queryVal('SELECT COALESCE(MAX(sort_no), 0) FROM ' . $table . ' WHERE company_cd = :company_cd') + 1);
    }

    /** 입력값을 순서 번호로 해석한다. 비었거나 숫자가 아니면 $default. 범위는 0~99999. */
    public static function parse(mixed $raw, int $default): int
    {
        $v = is_scalar($raw) ? trim((string)$raw) : '';
        if ($v === '' || !ctype_digit($v) || strlen($v) > 9) {
            return $default;
        }
        return min(self::MAX, (int)$v);
    }
}
