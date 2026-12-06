<?php

namespace Modules\Sirsoft\Board\Enums;

/**
 * 답변글 정렬 방향
 *
 * 형제 답변(같은 원글에 달린 같은 깊이의 답변)을 어느 방향으로 늘어놓을지 게시판별로 정의합니다.
 * 두 경우 모두 답변은 원글 바로 아래에 붙어 있고, 바뀌는 것은 형제끼리의 순서뿐입니다.
 *
 * 기본값은 Oldest — 종전 동작(원글 바로 아래에 오래된 답변 먼저)과 같아
 * 업데이트한 사이트의 목록 순서가 달라지지 않습니다.
 *
 * 이 값을 쓰는 곳은 목록 조립부 하나입니다 — 답글 레벨 조회의 정렬과 병합 단계의 정렬 키가
 * 같은 값을 받습니다(둘 중 한쪽만 바뀌면 「다음글이 목록과 다르다」는 제보가 됩니다).
 * **이전·다음글 이동은 이 값을 쓰지 않습니다** — 후보 집합이 원글만이라 형제 답변을 정렬하는
 * 자리가 없습니다(근거: PostRepository::replyOrderDirection() PHPDoc).
 */
enum ReplyOrder: string
{
    /**
     * 등록순 — 원글 바로 아래에 오래된 답변 먼저 (기본값)
     */
    case Oldest = 'oldest';

    /**
     * 최신순 — 원글 바로 아래에 최근 답변 먼저
     */
    case Newest = 'newest';

    /**
     * 모든 값 배열 반환
     *
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 유효한 값인지 확인
     *
     * @param  string  $value  검증할 값
     * @return bool 유효 여부
     */
    public static function isValid(string $value): bool
    {
        return in_array($value, self::values(), true);
    }

    /**
     * 형제 답변 정렬에 쓸 SQL 정렬 방향을 반환합니다.
     *
     * 목록 조립부의 두 자리(답글 레벨 조회의 `orderBy` 와 병합 단계의 정렬 키)가 같은 값을 쓰도록
     * 여기서 한 번만 정합니다. 이전·다음글 이동은 이 값을 쓰지 않습니다(클래스 PHPDoc 참조).
     *
     * @return string 'asc' 또는 'desc'
     */
    public function direction(): string
    {
        return $this === self::Newest ? 'desc' : 'asc';
    }

    /**
     * 번역 키를 반환합니다.
     *
     * @return string 번역 키
     */
    public function labelKey(): string
    {
        return 'sirsoft-board::enums.reply_order.'.$this->value;
    }

    /**
     * 다국어 라벨 반환
     *
     * @return string 번역된 라벨
     */
    public function label(): string
    {
        return __($this->labelKey());
    }

    /**
     * 모든 값을 배열로 반환 (value, label 포함)
     *
     * @return array<array{value: string, label: string}>
     */
    public static function toArray(): array
    {
        return array_map(
            fn (self $item) => [
                'value' => $item->value,
                'label' => $item->label(),
            ],
            self::cases()
        );
    }
}
