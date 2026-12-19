# GDPR (일반 데이터 보호 규정) — 확장점

> 발행/구독 훅·미들웨어·채널·스케줄 · 진입점: [AGENTS.md](../AGENTS.md)

## 발행 훅

<!-- @generated:hooks-published START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
발행 훅 6종 / 호출 지점 15곳. 이 중 2종은 `getHooks()` 선언에 없어 소스에서 자동 감지한 것입니다 — 선언에 추가하면 유형과 설명이 함께 실립니다. 훅 이름이 상수·변수로 조립된 호출이 1곳 있어 호출 위치가 표에 다 실리지 않을 수 있습니다.

| 훅 이름 | 유형 | 설명 | 발행 위치 |
|---|---|---|---|
| `core.privacy.notice_sections` | filter | — | `src/Services/GdprAnnualNoticeService.php:176` |
| `sirsoft-gdpr` | action | — | `src/Services/GdprConsentService.php:177` 외 10곳 |
| `sirsoft-gdpr.consent.granted` | action | 동의 부여 시 발화 | 선언 (호출 위치 미확인) |
| `sirsoft-gdpr.consent.revoked` | action | 동의 철회 시 발화 | 선언 (호출 위치 미확인) |
| `sirsoft-gdpr.necessary_storage.filter_provided_keys` | filter | 확장이 쿠키 미동의 방문자에게도 필요한 자기 저장 키를 제공 (strictly necessary 허용목록에 합쳐진다) | `plugin.php:580` |
| `sirsoft-gdpr.privacy.annual_notice_due` | action | 개인정보 연간 통지 접수 후 발화 | `src/Services/GdprAnnualNoticeService.php:197` |
<!-- @generated:hooks-published END -->

<!-- @intent START -->
위 표의 `core.privacy.notice_sections` 는 **이 플러그인의 훅이 아닙니다.** 코어가 소유한 필터이고
계약 정본은 코어 `docs/extension/hooks.md` 의 「개인정보 통지 섹션 계약」 절입니다. 이 플러그인은
통지문을 조립하는 **소비자**로서 그 필터를 호출할 뿐이고, 표에 실린 것은 위 머리말이 밝힌 대로
소스의 호출 지점을 자동 감지한 결과입니다. 자기 섹션을 기여하려는 확장은 gdpr 이 아니라 **코어
문서의 계약**을 보고 `addFilter` 하면 되며, gdpr 설치 여부와 무관하게 구독할 수 있습니다.

동의 granted/revoked 두 훅은 `?GdprUserConsent $consent, string $source, string $consentKey, ?int $userId, ?string $sessionId`
를 넘깁니다. **`$consent` 는 null 일 수 있습니다** — 게스트(회원 상태 행이 없다)와 필수 항목의 변경이 그렇습니다.
무엇이 바뀌었는지는 `$consentKey` 로, 누구의 동의인지는 `$userId`(회원) 또는 `$sessionId`(게스트)로 판단하세요.
뒤 세 인자는 1.1.0 에서 덧붙였고, 앞 두 인자만 받는 기존 구독자는 그대로 동작합니다. `$source` 값은
`banner`/`mypage`/`mypage_renew_all`/`register`/`withdraw` 중 하나이며, 어떤 화면에서 동의가
바뀌었는지 구분해야 하는 리스너(예: 배너 동의만 특정 방식으로 처리하고 싶은 경우)는 이 값으로
분기합니다. `revoked` 는 명시적 철회(마이페이지)뿐 아니라 회원탈퇴로 인한 일괄 철회
(`source=withdraw`)에서도 발화됩니다 — "동의 취소" 이벤트를 하나로 통일해 구독자가 두 경로를
따로 처리하지 않아도 되게 합니다.

**코어 동의 계약 쪽은 이 훅이 아니라 코어 액션을 구독하세요.** 이 플러그인은 쿠키 동의 변경을
`GdprConsentChangeRelayListener` 가 모아 요청이 끝날 때 코어 범용 액션 `core.consent.changed`
(`string $providerId, ConsentSubject $subject, array $changes`)로 한 번 다시 알립니다. `$changes` 에는 직전 결정과
**달라진** 카테고리만 실립니다 — 위 두 훅은 게스트에게 이전 값과 상관없이 저장마다 나가므로, 중계 리스너가 훅 직전에
남은 동의 이력의 바로 앞 행과 비교해 같은 값은 뺍니다(한 번도 동의하지 않은 방문자의 첫 「모두 거부」는 철회가 아님). 다른 확장이 「방문자 동의가
바뀌었다」에 반응하려면 그 코어 액션을 구독해야 동의 관리 확장이 바뀌어도 코드가 그대로 동작합니다
(코어 `docs/extension/consent-provider.md`).

**위 표에 실리지 않는 발행 훅** — 이름을 `self::PLUGIN_ID.'...'` 로 이어 붙여 만들어 자동 감지가 못 잡습니다.

| 훅 이름 | 유형 | 인자 | 발행 위치 |
|---|---|---|---|
| `sirsoft-gdpr.consent.before_update` | action | `?int $userId, string $consentKey, array $data` | `GdprConsentService` 동의 갱신 직전 |
| `sirsoft-gdpr.consent.filter_update_data` | filter | `array $data, ?int $userId, string $consentKey` | 같은 자리 — 저장할 값 가공 |
| `sirsoft-gdpr.policy_version.before_publish` | action | `array $data` | `GdprPolicyVersionService` 정책 버전 발행 직전 |
| `sirsoft-gdpr.policy_version.filter_publish_data` | filter | `array $data` | 같은 자리 — 발행 값 가공 |
| `sirsoft-gdpr.policy_version.after_publish` | action | `GdprPolicyVersion $version` | 발행 직후 |
| `sirsoft-gdpr.settings.before_save` | action | `array $payload` | `GdprSettingsService` 설정 저장 직전 |
| `sirsoft-gdpr.settings.filter_save_payload` | filter | `array $payload` | 같은 자리 — 저장 값 가공 |
| `sirsoft-gdpr.settings.after_save` | action | `array $savedSettings` | 저장 직후 |

**필수 저장 키 제공 계약 — `sirsoft-gdpr.necessary_storage.filter_provided_keys` (filter)**

이 플러그인은 쿠키 미동의 방문자의 브라우저에서 허용목록 밖의 저장 키를 부팅마다 지웁니다. 어떤
확장이 설치돼 있는지 모르므로, 동의 전에도 필요한 키(결제창 복귀 기록 · 본인인증 입력 보관 · 비회원
장바구니·주문 조회 토큰 등)는 **그 키를 쓰는 확장이 이 필터로 제공**합니다.

- 인자: `array $keys` — `['localStorage' => string[], 'sessionStorage' => string[], 'cookie' => string[]]`.
  앞선 리스너가 덧붙인 값이 들어 있으므로 **지우지 말고 덧붙여** 돌려줍니다.
- 반환: 같은 모양의 배열. 항목은 운영자 입력과 같은 형식 규칙을 통과해야 받습니다(영숫자·`_ . : @ + -`,
  끝의 `*` 하나만 앞부분 매칭, `*` 단독 불가, 128자 이하). 규칙을 벗어난 항목과 모르는 저장소 종류는 버립니다.
- 시점: 판정(서버 쿠키 게이트)·인라인 페이로드 때마다 요청당 한 번 당겨 모읍니다. 모은 목록
  (`necessary_storage_provided`)과 잠금 목록(`necessary_storage_locked`)은 코어 계산값 키
  (`getComputedSettingKeys()`)로 선언돼 있어 설정 파일에 저장되지 않고 읽을 때마다 새로 계산되므로, 확장을
  켜고 끄면 다음 요청부터 반영됩니다. 1.1.1 까지는 설치 시점의 계산값이 설정 파일에 굳어 이후 실시간 값을
  덮을 수 있었고, 1.1.2 업그레이드가 굳은 값을 지웁니다(코어 7.1.3 미만에서는 계산값 키 선언이 쓰이지 않습니다).
- 이 플러그인의 클래스를 참조하지 마십시오. 훅 이름과 배열 모양만이 계약이며, 이 플러그인이 없으면 훅이
  발행되지 않을 뿐 제공 확장은 그대로 동작합니다.
- 제공 키는 저장 코드가 실제로 쓰는 저장소 종류에 넣습니다 — 다른 종류에 넣으면 제공해도 지켜지지 않습니다.

**템플릿 선언 통로 — `template.json` `necessary_storage` (코어 7.1.3+, 1.1.2+)**

PHP 리스너가 없는 템플릿은 위 필터를 구독할 수 없으므로, `template.json` 에 같은 모양으로 선언합니다.

```json
"necessary_storage": {
    "localStorage": ["g7_color_scheme"],
    "sessionStorage": [],
    "cookie": []
}
```

- 코어 `TemplateManager::getActiveTemplatesNecessaryStorage()` 가 **활성** 사용자·관리자 템플릿의 선언을 합쳐 주고,
  이 플러그인이 그것을 필터 결과와 합쳐 제공 목록(`necessary_storage_provided`)에 넣습니다. 같은 형식 규칙을
  통과한 항목만 받습니다.
- 템플릿을 바꾸면 이전 템플릿의 키는 다음 요청부터 빠집니다. 운영자 목록에 넣을 필요가 없습니다.
- 코어가 이 함수를 제공하지 않는 옛 버전이면 이 통로는 건너뜁니다(필터 제공분만 반영).
- 형식 규칙과 선언 위치는 코어 문서 「템플릿 시스템 기초 — 필수 브라우저 저장 키」를 봅니다.

**코어 선언 통로 — `App\Support\CoreNecessaryStorage::keys()` (코어 7.1.5+, 1.1.4+)**

코어 엔진이 쓰는 키 중 방문자 동의와 무관하게 있어야 하는 키(지금은 비회원 최근 검색어 `localStorage` `g7_search_history`)를
코어가 같은 모양으로 선언하고, 이 플러그인이 필터·템플릿 선언과 함께 제공 목록에 합칩니다. 코어가 이 플러그인을 모르는
의존 방향을 지키기 위한 통로이고, 운영자 설정에 저장하지 않으므로 운영자가 지울 수 없습니다. 클래스가 없는 옛 코어에서는 건너뜁니다.

**이 플러그인이 출하 목록에 적지 않는 키**: 이커머스 주문 목록의 표시 열 키(`g7_order_*`)는 이커머스(1.3.2+)가
필터로 직접 제공합니다. 1.1.2 업그레이드는 1.0.4 가 운영자 목록에 시드한 `g7_order_*` 를 걷어내되, 이커머스가
아직 1.3.2 미만으로 설치돼 있으면 남깁니다(지우면 쿠키 미동의 관리자의 열 선택이 새로고침마다 초기화됩니다).
<!-- @intent END -->

## 구독 훅

<!-- @generated:hooks-subscribed START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 훅 이름 | 유형 | 리스너 | 메서드 | 우선순위 |
|---|---|---|---|---|
| `core.auth.logout` | action (미선언) | `GdprAuthLogoutListener` | `forgetGdprCookies` | 10 |
| `core.auth.record_consents` | action (미선언) | `GdprAuthConsentListener` | `recordRegisterConsents` | 10 |
| `core.consent.registered_providers` | filter | `RegisterGdprConsentProviderListener` | `register` | 20 |
| `core.notification.after_channel_send` | action (미선언) | `GdprAnnualNoticeListener` | `sent` | - |
| `core.notification.channel_send_failed` | action (미선언) | `GdprAnnualNoticeListener` | `failed` | - |
| `core.notification.filter_default_definitions` | filter | `GdprAnnualNoticeListener` | `defaults` | 20 |
| `core.privacy.manual_run_targets` | filter | `GdprAnnualNoticeListener` | `addManualRunTarget` | 20 |
| `core.required_fields.filter_exempt_routes` | filter | `ExemptRequiredFieldsRoutesListener` | `exemptRoutes` | 10 |
| `core.user.after_withdraw` | action (미선언) | `GdprUserWithdrawListener` | `handleWithdraw` | 10 |
| `core.user.before_delete` | action (미선언) | `GdprUserDeleteListener` | `cascadePluginData` | 10 |
| `sirsoft-gdpr.consent.granted` | action (미선언) | `GdprConsentChangeRelayListener` | `onGranted` | 20 |
| `sirsoft-gdpr.consent.revoked` | action (미선언) | `GdprConsentChangeRelayListener` | `onRevoked` | 20 |
| `sirsoft-gdpr.notification.extract_data` | filter | `GdprAnnualNoticeListener` | `extract` | - |
<!-- @generated:hooks-subscribed END -->

<!-- @intent START -->
`core.auth.record_consents` 는 회원가입 폼에서 받은 동의 값을 코어가 이 플러그인에 **위임**하는
자리입니다 — 회원가입 컨트롤러는 동의 저장 로직을 몰라도 되고, 이 플러그인이 폼 데이터에서
동의 관련 키만 추출해 회원가입과 같은 트랜잭션에서 기록합니다. 나머지 3개
(`logout`/`after_withdraw`/`before_delete`)는 전부 회원 생명주기 이벤트에 반응하는 정리 로직이며,
§핵심 흐름(AGENTS.md)에서 다룬 대로 탈퇴와 완전삭제는 반드시 구분해서 처리합니다.
<!-- @intent END -->

## 훅 리스너

<!-- @generated:listeners START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 리스너 | 구독 훅 | 등록 방식 | HookListenerInterface | 파일 |
|---|---|---|---|---|
| `ExemptRequiredFieldsRoutesListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/ExemptRequiredFieldsRoutesListener.php` |
| `GdprAnnualNoticeListener` | 5개 | 명시 등록 | ✅ | `src/Listeners/GdprAnnualNoticeListener.php` |
| `GdprAuthConsentListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/GdprAuthConsentListener.php` |
| `GdprAuthLogoutListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/GdprAuthLogoutListener.php` |
| `GdprConsentChangeRelayListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/GdprConsentChangeRelayListener.php` |
| `GdprUserDeleteListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/GdprUserDeleteListener.php` |
| `GdprUserWithdrawListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/GdprUserWithdrawListener.php` |
| `RegisterGdprConsentProviderListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/RegisterGdprConsentProviderListener.php` |
<!-- @generated:listeners END -->

<!-- @intent START -->
`RegisterGdprConsentProviderListener` 는 코어 필터 `core.consent.registered_providers` 에 이 플러그인의 동의
제공자(`GdprConsentProvider`)를 더합니다 — 코어·다른 확장의 「이 방문자가 무엇에 동의했나」에 코어 계약으로 답하는
자리입니다(배너를 끄면 `isAvailable()` 이 false). `GdprConsentChangeRelayListener` 는 위 「코어 동의 계약」 단락의
중계자입니다. 예전 `GdprAnalyticsConsentListener`(코어 방문자 통계 전용 필터 3종에 답하던 리스너)는 코어가 그 질문을
동의 제공자 계약으로 흡수하면서 없어졌습니다.

회원 생명주기 리스너 4개가 전부 훅 1개씩만 구독하는 것은 각자 트리거가 회원 생명주기의 서로 다른 순간
(로그인 로그아웃/동의 기록/탈퇴/완전삭제)이라 합쳐도 이득이 없기 때문입니다.
`GdprAuthLogoutListener` 는 로그아웃 시 `gdpr_session` 게스트 쿠키를 폐기합니다 — 로그인
후에는 신원이 회원으로 바뀌므로, 로그아웃 시 남아 있는 게스트 세션 쿠키가 다음 방문자와
뒤섞이지 않도록 정리하는 것입니다.

`gdpr_session` 은 쿠키 암호화 대상에서 빠져 있습니다(`GdprServiceProvider::boot()` 의
`EncryptCookies::except`). 이 쿠키는 API 응답이 서명값 그대로 심는데, 화면 요청 쪽의 쿠키 암호화가
그 값을 복호화하다 버리면 화면 요청에서는 동의한 게스트도 「식별 불가 = 미동의」로 읽힙니다 —
코어 방문자 통계의 서버 기록이 동의자의 첫 화면을 빠뜨리던 원인입니다. 위변조는 서명
(`IssuesGuestSessionCookie`)으로 막습니다.
<!-- @intent END -->

## 레이아웃 확장

<!-- @generated:layout-extensions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 대상 | 설명 |
|---|---|
| `resources/extensions/cookie_banner.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `user_global_overlay` |
| `resources/extensions/mypage_privacy_tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `mypage/profile` |
<!-- @generated:layout-extensions END -->

<!-- @intent START -->
`cookie_banner.g7.html` 은 사이트 전역에 배너를 띄우는 조각(코어/템플릿 공용 확장 지점에 주입)이고,
`mypage_privacy_tab.g7.html` 은 마이페이지에 "개인정보/동의 관리" 탭을 추가하는 조각입니다. 둘 다
`sirsoft-basic` 템플릿의 확장 지점에 의존하므로, 다른 사용자 템플릿을 쓰려면 그 템플릿에도
같은 지점이 있어야 두 UI 가 정상 노출됩니다(README "다른 확장과의 연동" 참고).

배너 루트는 `id="gdpr_cookie_banner"` 를 **직접 지정**합니다. 코어 7.2.1(engine-v1.99.0)부터 확장점에 주입된 조각의
정적 노드 id 는 화면에서 `{id}__{확장점 호스트 id}` 로 바뀌는데, 팝업 플러그인이 `getElementById('gdpr_cookie_banner')`
로 배너 위치를 재서 팝업을 배너 위로 올리므로 이 id 는 바뀌면 안 됩니다. 배너 안의 다른 노드(환경설정 펼침 단추 등)는
접두어 셀렉터 `[id^="gdpr_preferences_toggle_button__"]` 로 찾습니다.
<!-- @intent END -->

## 미들웨어

<!-- @generated:middleware START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 미들웨어 | 부착 대상(targets) | 우선순위 |
|---|---|---|
| `CookieConsentMiddleware` | `everything` | - |
<!-- @generated:middleware END -->

<!-- @intent START -->
대상이 `everything`(모든 요청)인 이유는 functional 미동의 상태에서 어느 응답이 쿠키를
심으려 하는지 이 플러그인이 미리 알 수 없기 때문입니다 — 특정 라우트만 골라 부착하면 그
목록에서 빠진 응답의 쿠키는 게이팅되지 않습니다. 등록은 `GdprServiceProvider::boot()` 에서
Laravel 커널의 `prependMiddlewareToGroup('web'|'api')` 로 이뤄지며, 코어의 미들웨어
self-gate 규정(대상 명시)에 대한 근거가 바로 이 전면 적용 필요성입니다.
<!-- @intent END -->

## 브로드캐스트 채널

<!-- @generated:channels START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 브로드캐스트 채널이 없습니다._
<!-- @generated:channels END -->

<!-- @intent START -->
동의 상태 변경은 실시간 브로드캐스트 대상이 아닙니다 — 같은 방문자가 여러 탭을 열어둔 상태를
동기화해야 할 만큼 시급한 이벤트가 아니고, 다음 페이지 요청 시 미들웨어가 최신 상태를 다시
평가하므로 자연스럽게 수렴합니다.
<!-- @intent END -->

## 스케줄

<!-- @generated:schedules START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 스케줄 | 주기 | 설명 |
|---|---|---|
| `send-annual-notices` | `0 0 * * *` | 개인정보 연간 통지 |
<!-- @generated:schedules END -->

<!-- @intent START -->
동의 이력은 영구 보존이 원칙(Art.30)이라 배치로 정리할 대상이 없습니다. 게스트 세션 데이터의
만료·정리는 코어 세션 메커니즘에 위임하며, 이 플러그인이 별도 정리 스케줄을 두지 않습니다.
<!-- @intent END -->

## 알림 정의

<!-- @generated:notifications START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 알림 키 | 채널 |
|---|---|
| `annual_privacy_notice` | `mail`, `database` |
<!-- @generated:notifications END -->

**템플릿이 없는 수단(7.2.0)** 설정 화면 알림 카드에서 template 이 없는 발송 수단을 켜고 [발송 수단 저장]하면 코어가 빈 template(꺼짐)을 만든다(코어 `docs/backend/notification-system.md` 「운영자가 켠 발송 수단의 빈 템플릿」). 그 수단 줄에는 「빈 템플릿이 만들어졌습니다…」 안내가 서고, template 켜기가 422 로 거절되면 `card_gdpr_notifications_fields` 를 remount 해 스위치를 되돌린다.

<!-- @intent START -->
동의 부여/철회는 방문자 본인의 조작 결과이므로 본인에게 알림을 보낼 이유가 없고, 정책 버전
발행처럼 운영자가 이미 인지하고 수행한 조작도 마찬가지입니다. 관리자에게 알려야 할 이벤트가
생기면(예: 대량 철회 급증 같은 이상 신호) 그때 코어 알림 정의를 신설합니다.
<!-- @intent END -->
