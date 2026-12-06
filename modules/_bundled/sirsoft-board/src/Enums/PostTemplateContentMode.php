<?php

namespace Modules\Sirsoft\Board\Enums;

/**
 * 게시판 양식의 본문 형태
 *
 * 양식을 글쓰기 본문에 깔 때 에디터를 어느 모드로 둘지 정합니다.
 * HTML 양식은 본문 저장과 같은 「살릴 표(allow-list)」 정화를 거쳐 저장됩니다.
 */
enum PostTemplateContentMode: string
{
    /**
     * 일반 글자 — 본문에 글자 그대로 들어간다 (기본값)
     */
    case Text = 'text';

    /**
     * HTML — 정화를 거친 HTML 로 들어간다
     */
    case Html = 'html';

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
     * 번역 키를 반환합니다.
     *
     * @return string 번역 키
     */
    public function labelKey(): string
    {
        return 'sirsoft-board::enums.post_template_content_mode.'.$this->value;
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
