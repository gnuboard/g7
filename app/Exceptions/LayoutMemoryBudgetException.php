<?php

namespace App\Exceptions;

use App\Support\LayoutCompileBudget;
use RuntimeException;

/**
 * 레이아웃 등록 직전 메모리 여유가 모자라 작업을 시작하지 않았음을 알리는 예외 (7.2.3).
 *
 * 한도를 올리지 못했고(호스팅이 `php_admin_value` 로 잠금 등) 남은 메모리가 컴파일 예상치보다 작을 때
 * {@see LayoutCompileBudget::ensure()} 가 던진다. 종전에는 그 상태로 컴파일을 시작해 치명 종료했고, 치명 종료는 잡히지
 * 않아 사유가 운영자에게 닿지 않았다. 일반 예외라 설치·업데이트·갱신의 기존 실패 처리(롤백·오류 응답·CLI 오류 출력)를
 * 그대로 탄다.
 */
class LayoutMemoryBudgetException extends RuntimeException
{
    /**
     * 예외를 만듭니다.
     *
     * @param  string  $identifier  레이아웃을 등록하려던 확장 식별자
     * @param  int|null  $limit  메모리 한도 (바이트)
     * @param  int  $headroom  남은 메모리 (바이트)
     * @param  int  $needed  필요 추정 (바이트)
     */
    public function __construct(
        public readonly string $identifier,
        public readonly ?int $limit,
        public readonly int $headroom,
        public readonly int $needed,
    ) {
        parent::__construct(__('exceptions.layout.memory_budget_insufficient', [
            'identifier' => $identifier,
            'limit' => self::megabytes($limit),
            'headroom' => self::megabytes($headroom),
            'needed' => self::megabytes($needed),
        ]));
    }

    /**
     * 바이트를 `128M` 꼴로 씁니다 (php.ini 표기와 같게).
     *
     * @param  int|null  $bytes  바이트
     * @return string 표기 (모르면 `?`)
     */
    private static function megabytes(?int $bytes): string
    {
        return $bytes === null || $bytes < 0 ? '?' : ((int) ceil($bytes / 1048576)).'M';
    }
}
