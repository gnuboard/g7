<?php

namespace App\Notifications;

use App\Support\LocalizedValue;
use Illuminate\Contracts\Support\Htmlable;

/**
 * 알림 변수 값을 받는 사람 언어로 해석하는 단일 기준.
 *
 * 변수 값은 문자열·숫자 외에 언어별 값(`['ko' => '모의 회사 계정', 'en' => 'Mock company account']`)을 줄 수 있다.
 * 언어별 값은 받는 사람 언어 → 사이트 기본 언어 → 영어 → 첫 유효값 순(`LocalizedValue::pick`)으로 고른다.
 * 메일·사이트 알림 렌더(`NotificationContentBehavior`)와 확장 채널로 넘기는 data(`GenericNotification`)가
 * 모두 여기서 해석해, 같은 알림의 채널마다 고른 값이 갈리지 않게 한다.
 *
 * HTML 메일 본문에 넣는 값은 글자로 이스케이프한다(`replacements(..., escapeHtml: true)`). 고객이 주문자 이름에
 * `<a href=…>` 를 적으면 메일에 진짜 링크가 생기던 문제를 막는다. 일부러 HTML 을 넣는 변수(표·링크 문단·`nl2br` 결과)는
 * 값을 `Illuminate\Support\HtmlString`(또는 다른 `Htmlable`)으로 감싸 그대로 통과시킨다 — 그 안의 사용자 글은 감싸는
 * 쪽이 `e()` 로 이스케이프해야 한다. 제목·문자·알림톡·사이트 알림은 HTML 이 아니라 이스케이프하지 않는다.
 */
final class NotificationVariables
{
    /** 언어별 값의 키로 인정하는 로케일 모양(ko, en, ja, zh-CN, pt_BR …) */
    private const LOCALE_KEY_PATTERN = '/^[a-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})*$/';

    /**
     * data 의 언어별 값을 주어진 언어의 문자열로 바꿉니다.
     *
     * 언어별 값이 아닌 값(문자열·숫자·null·구조 배열)은 그대로 둔다.
     *
     * @param  array<string, mixed>  $data  알림 변수 data
     * @param  string|null  $locale  받는 사람 언어 (null 이면 현재 요청 언어)
     * @return array<string, mixed> 언어별 값을 문자열로 해석한 data
     */
    public static function resolve(array $data, ?string $locale = null): array
    {
        foreach ($data as $key => $value) {
            if (self::isLocalized($value)) {
                $data[$key] = LocalizedValue::pick($value, $locale) ?? '';
            } elseif ($value instanceof Htmlable) {
                // 채널·저장소로 넘기는 data 는 글자로 — 객체는 JSON 으로 `{}` 가 되고 문자 채널은 스칼라만 치환한다
                $data[$key] = $value->toHtml();
            }
        }

        return $data;
    }

    /**
     * 템플릿 `{key}` 치환표를 만듭니다.
     *
     * 언어별 값은 해석하고, 문자열로 바꿀 수 없는 값(구조 배열·객체)은 치환하지 않는다.
     *
     * @param  array<string, mixed>  $data  알림 변수 data
     * @param  string|null  $locale  받는 사람 언어 (null 이면 현재 요청 언어)
     * @param  bool  $includeNull  null 값을 빈 문자열로 치환할지 (false 면 자리표시자를 그대로 둔다)
     * @param  bool  $escapeHtml  HTML 본문에 넣을 값인지 — true 면 `Htmlable` 이 아닌 값을 `e()` 로 이스케이프한다
     * @return array<string, string> `{key}` => 값
     */
    public static function replacements(array $data, ?string $locale = null, bool $includeNull = true, bool $escapeHtml = false): array
    {
        $replacements = [];
        foreach ($data as $key => $value) {
            if ($value === null && ! $includeNull) {
                continue;
            }

            if ($value instanceof Htmlable) {
                $replacements['{'.$key.'}'] = $value->toHtml();

                continue;
            }

            if (self::isLocalized($value)) {
                $value = LocalizedValue::pick($value, $locale) ?? '';
            }

            if (is_scalar($value) || $value === null || $value instanceof \Stringable) {
                $replacements['{'.$key.'}'] = $escapeHtml ? e((string) $value) : (string) $value;
            }
        }

        return $replacements;
    }

    /**
     * 언어별 값(`{로케일: 문자열}`)인지 판정합니다.
     *
     * @param  mixed  $value  변수 값
     * @return bool 비어 있지 않은 배열이고 모든 키가 로케일 모양, 모든 값이 문자열·숫자·null 이면 true
     */
    public static function isLocalized(mixed $value): bool
    {
        if (! is_array($value) || $value === []) {
            return false;
        }

        foreach ($value as $locale => $text) {
            if (! is_string($locale) || ! preg_match(self::LOCALE_KEY_PATTERN, $locale)) {
                return false;
            }

            if (! (is_string($text) || is_int($text) || is_float($text) || $text === null)) {
                return false;
            }
        }

        return true;
    }
}
