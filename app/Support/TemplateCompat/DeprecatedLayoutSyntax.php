<?php

namespace App\Support\TemplateCompat;

/**
 * 레이아웃에서 쓰지 않는 표기 목록 — 사이트 템플릿 점검이 쓴다.
 *
 * 개발용 정적 검사 규칙과 같은 목록이다. 한쪽만 바뀌면 저장소 검사는 통과하고 사이트 점검만 잡는(또는 그 반대) 차이가 생기므로
 * 두 목록이 같은지 시험이 잠근다.
 */
final class DeprecatedLayoutSyntax
{
    /**
     * 없는(또는 이름이 바뀐) 액션 핸들러 → 대신 쓸 핸들러. 그 이름으로는 등록된 핸들러가 없어 아무 일도 일어나지 않는다.
     *
     * @var array<string, string>
     */
    public const HANDLERS = [
        'api' => 'apiCall',
        'nav' => 'navigate',
        'setLocalState' => 'setState (target: "local")',
        'showToast' => 'toast',
    ];

    /**
     * 구현되지 않은 컴포넌트 → 대신 쓸 컴포넌트.
     *
     * @var array<string, string>
     */
    public const COMPONENTS = [
        'RichTextEditor' => 'HtmlEditor',
    ];

    /**
     * 화면 폭에 따라 모양이 바뀌는 의미 클래스 — 기본 템플릿의 빌드 CSS 에서 빠진다.
     *
     * @var array<int, string>
     */
    public const RESPONSIVE_SEMANTIC_CLASSES = ['filter-row', 'grid-2col-responsive', 'page-title'];

    /** Tailwind 화면 폭 변형 — 기본 경계·max 짝·임의 값 경계 */
    private const BREAKPOINT = '(?:sm|md|lg|xl|2xl|max-(?:sm|md|lg|xl|2xl)|min-\[[^\]\s]+\]|max-\[[^\]\s]+\])';

    /** 클래스 값을 담는 키 이름 */
    private const CLASS_KEY = '/^(?:[A-Za-z_:-]*(?:class|Class|ClassName|className)|classes|classNames|class_name|classMerge)$/';

    /**
     * 키가 클래스 값을 담는 자리인지 봅니다.
     *
     * @param  string  $key  레이아웃 JSON 키
     * @return bool 클래스 자리면 true
     */
    public static function isClassKey(string $key): bool
    {
        return preg_match(self::CLASS_KEY, $key) === 1;
    }

    /**
     * 클래스 값에 화면 폭 접두(`md:` 등)나 폭 의존 의미 클래스가 있는지 봅니다.
     *
     * @param  string  $value  클래스 값(표현식 포함)
     * @return bool 있으면 true
     */
    public static function hasResponsiveClass(string $value): bool
    {
        if (preg_match('/(?:^|[\s\'"`(\[{,?:+])!?(?:[a-z0-9_-]+:)*!?'.self::BREAKPOINT.':[!a-z0-9\[-]/', $value) === 1) {
            return true;
        }

        return preg_match('/(?:^|[\s\'"`])(?:'.implode('|', array_map('preg_quote', self::RESPONSIVE_SEMANTIC_CLASSES)).')(?=$|[\s\'"`])/', $value) === 1;
    }
}
