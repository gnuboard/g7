<?php

namespace Modules\Sirsoft\Board\Enums;

/**
 * 새글 모음에서 비밀글을 어떻게 보일지 (게시판 설정 `new_secret_visibility`)
 *
 * 새글 모음은 여러 게시판을 가로지르는 공개 화면이라, 비밀글을 어떻게 다룰지가 게시판마다 다를 수
 * 있다. 기본값은 기존 화면(홈 최근 글·게시판 목록)과 같은 **제목 보이기**다 — 행과 제목은 남고 본문
 * 미리보기만 빈 문자열이 된다.
 *
 * `Hidden` 은 **열람자와 무관하게** 행 자체를 뺀다(작성자 본인 창에서도 빠진다). 숨김이 열람자마다
 * 달라지면 같은 주소의 총 건수와 페이지 경계가 사람마다 갈려 쪽나눔 설계가 통째로 흔들린다. 본인
 * 글은 게시판 목록과 마이페이지 활동에서 그대로 보인다.
 */
enum NewSecretVisibility: string
{
    /**
     * 제목 보이기 (기본값) — 행·제목은 남고 본문 미리보기만 가린다
     */
    case Title = 'title';

    /**
     * 목록에서 제외 — 열람자와 무관하게 행 자체를 뺀다
     */
    case Hidden = 'hidden';

    /**
     * 행 자체를 목록에서 빼는 설정인지 여부
     *
     * @return bool 행 제외 여부
     */
    public function hidesRow(): bool
    {
        return $this === self::Hidden;
    }

    /**
     * 모든 값 배열 반환
     *
     * @return array<string> 값 목록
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
        return 'sirsoft-board::enums.new_secret_visibility.'.$this->value;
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
     * @return array<array{value: string, label: string}> 값과 라벨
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
