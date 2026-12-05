/**
 * templateSettingsLayout.ts — 템플릿 설정 화면 레이아웃 이름 판정 (공개 #167)
 *
 * 설정 화면 레이아웃 이름은 코어가 `{소유 템플릿 식별자}.template_settings` 로 만든다
 * (`App\Models\TemplateLayout::templateSettingsLayoutName()`). 엔진은 이 이름으로 「지금 들어가는 화면이
 * 어느 템플릿의 설정 화면인가」를 가린다 — 주소(`/admin/templates/{id}/settings`)를 파싱하지 않는 이유는
 * 관리자 템플릿이 `overrides` 로 그 화면을 덮어쓴 경우에도 **레이아웃 이름은 같기** 때문이다.
 *
 * @since engine-v1.99.5
 */

/**
 * 설정 화면 레이아웃 이름의 끝부분.
 *
 * 코어 상수 `App\Models\TemplateLayout::TEMPLATE_SETTINGS_SUFFIX` 와 **같은 문자열이어야 한다**.
 * 한쪽만 바꾸면 설정 화면이 묶음을 못 받아 조용히 비므로, 코어 쪽 상수 주석에도 이 파일을 적어 둔다.
 */
export const TEMPLATE_SETTINGS_LAYOUT_SUFFIX = 'template_settings';

/**
 * 레이아웃 이름에서 설정 화면을 공급하는 템플릿 식별자를 꺼냅니다.
 *
 * 설정 화면이 아니면 null — 그 경우 호출부는 묶음을 싣지 않는다.
 *
 * @param layout 라우트의 레이아웃 이름 (`route.layout`)
 * @returns 소유 템플릿 식별자 또는 null
 * @since engine-v1.99.5
 */
export function templateSettingsOwnerFromLayout(layout: string | null | undefined): string | null {
    if (typeof layout !== 'string' || layout === '') {
        return null;
    }

    const tail = '.' + TEMPLATE_SETTINGS_LAYOUT_SUFFIX;

    if (!layout.endsWith(tail)) {
        return null;
    }

    const identifier = layout.slice(0, -tail.length);

    // `.template_settings` 만 온 경우(접두 없음)는 소유자가 없다 — 코어는 그런 이름을 만들지 않는다.
    return identifier === '' ? null : identifier;
}
