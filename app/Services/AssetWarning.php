<?php
declare(strict_types=1);

namespace App\Services;

/** 사용자가 경고를 확인하기 전에 저장을 멈출 때 던진다. */
final class AssetWarning extends \RuntimeException
{
    /** @param list<array{0:string,1:array<string,mixed>}> $items [번역 키, 치환값] */
    public function __construct(public readonly array $items)
    {
        parent::__construct('asset warning');
    }
}
