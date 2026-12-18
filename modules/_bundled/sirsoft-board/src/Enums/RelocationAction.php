<?php

namespace Modules\Sirsoft\Board\Enums;

/**
 * 게시글 이동·복사의 처리 종류
 *
 * @since 1.3.3
 */
enum RelocationAction: string
{
    /** 이동 — 글이 원 게시판에서 사라지고 대상 게시판으로 간다 */
    case Move = 'move';

    /** 복사 — 원본은 그대로 두고 대상 게시판에 독립된 복사본을 만든다 */
    case Copy = 'copy';

    /**
     * 모든 값을 배열로 반환합니다.
     *
     * @return array<int, string> 값 목록
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
