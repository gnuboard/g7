# 훅 시스템 (Hook System)

> G7의 훅 시스템은 WordPress 스타일로 구현되어 코어 수정 없이 비즈니스 로직을 확장할 수 있습니다.

---

## TL;DR (5초 요약)

```text
1. Action 훅: doAction() - 부가 작업 (로그, 알림, 캐시)
2. Filter 훅: applyFilters() - 데이터 변형 (type => 'filter' 필수!)
3. 네이밍: [vendor-module].[entity].[action]_[timing]
4. 우선순위: 1-5(높음), 10(기본), 15+(낮음)
5. Service 패턴: before_* → filter_* → 로직 → after_* (조회 결과 훅은 캐시를 읽은 뒤·권한 후처리 뒤에 — §조회 결과 훅과 캐시)
6. 공개 훅의 이름·인자 모양은 마이너에서 바꾸지 않는다 — 새 훅 추가 + 옛 훅 deprecated, 제거는 메이저
```

---

## 목차

- [개요](#개요)
- [훅 타입](#훅-타입)
- [리스너 실패 계약 — 격리와 비격리](#리스너-실패-계약--격리와-비격리)
- [훅 네이밍 규칙](#훅-네이밍-규칙)
- [리스너 구현](#리스너-구현)
- [코어 리스너 자동 발견](#코어-리스너-자동-발견)
- [우선순위 가이드라인](#우선순위-가이드라인)
- [모듈에 리스너 등록](#모듈에-리스너-등록)
- [Service에서 훅 사용 패턴](#service에서-훅-사용-패턴)
- [필터 훅 리스너 예시](#필터-훅-리스너-예시)
- [훅 권한 시스템](#훅-권한-시스템)
- [관련 문서](#관련-문서)

---

## 개요

G7의 훅 시스템은 WordPress 스타일로 구현되어 코어 수정 없이 비즈니스 로직을 확장할 수 있습니다.

**핵심 파일 위치**: `app/Extension/HookManager.php`

---

## 훅 타입

### 환경설정 검증 규칙과 라벨 계약

`core.settings.save_validation_rules`(규칙)와 `core.settings.save_validation_attributes`(라벨)는
코어 소유 필터이며 **짝으로 씁니다**. 각각 `(array $rules, SaveSettingsRequest $request)` ·
`(array $attributes, SaveSettingsRequest $request)` 를 받아 같은 형태로 반환합니다.

확장이 규칙만 더하면 그 필드의 오류 문구에 **원시 키가 그대로** 나갑니다(`x.y 필드는 …`) —
화면은 확장이 그렸는데 문구는 코어가 만들므로 운영자에게 고칠 자리가 보이지 않습니다.
라벨 값은 확장 네임스페이스 문구(`__('sirsoft-x::messages.…')`)를 씁니다. 확장 lang 은 코어
`validation.attributes` 경로에 합류하지 않습니다. 규율과 배경은 `docs/backend/validation.md`
「검증 문구의 필드 라벨」 절에 있습니다.

### 개인정보 통지 섹션 계약

`core.privacy.notice_sections`는 코어 소유 필터이며 개인정보 통지 소비자가 호출합니다.
입력은 `(array $sections, string $locale)`, 반환은 `array<array{title: string, body: string}>`입니다.
확장은 수신자 로케일에 맞춘 수집 항목·이용 목적·보유 기간 섹션을 추가합니다.
반환 텍스트는 소비자가 HTML 이스케이프합니다. 개인 식별정보를 포함하지 않습니다.
통지 플러그인 설치 여부와 관계없이 확장이 구독할 수 있으며 통지 발행자는 독립적으로 선택합니다.

### 동의 제공자 계약

방문자가 쿠키·추적에 무엇을 동의했는지는 **동의 관리 확장(제공자)** 이 답하고, 코어와 다른 확장은 코어 계약으로만 묻습니다.
코어는 어느 확장이 동의를 관리하는지 모르며, 코어 코드는 특정 확장의 식별자·클래스·API 경로·이벤트명을 참조하지 않습니다.
구현·소비 가이드 전문은 [동의 제공자 계약](consent-provider.md)입니다.

| 훅 | 유형 | 인자 → 반환 | 의미 |
| --- | --- | --- | --- |
| `core.consent.registered_providers` | filter | `(array $providers)` → `array<ConsentProviderInterface>` | 제공자 등록. 앞선 구독자의 항목을 지우지 말고 덧붙입니다 |
| `core.consent.changed` | action | `(string $providerId, ConsentSubject $subject, array<string, bool> $changes)` | 선택된 제공자가 알린 동의 변경(카테고리 → 새 동의 여부). 선택되지 않은 제공자의 알림은 코어가 버립니다 |

- 제공자는 `App\Contracts\Extension\ConsentProviderInterface` 를 구현합니다(`getId`·`getLabel`·`isAvailable`·
  `getCategories`·`resolveSubjectKey`·`getSnapshot`).
- 제공자가 여럿이면 운영자가 환경설정 > 개인정보 탭에서 고릅니다(설정 `privacy.consent_provider`, 빈 값은 자동).
  수집 중인 제공자가 하나면 자동으로 선택되고, 둘 이상인데 고르지 않았거나 고른 제공자가 사라지면 모든 방문자가 「모름」입니다.
- 브라우저는 코어 API `GET /api/consent` 의 스냅샷을 코어 동의 런타임(`_global.consent`, `G7Core.consent`)으로 받습니다.
  확장은 자체 조회·자체 window 이벤트를 두지 말고 코어 이벤트 `consent:changed` 를 구독합니다.
- 코어 방문자 통계도 이 계약의 소비자입니다(분석 동의 = `ready` 이면서 재동의 필요 없음 + `analytics`, 식별자 추적 = 분석 + `functional`).
  예전의 분석 전용 훅(`core.analytics.consent_session_id`·`visitor_has_consent`·`tracking_permission`·`consent_revoked`)과
  `GET /api/analytics/consent`, 브라우저 이벤트 `g7:analytics-permission-changed` 는 이 계약으로 대체되어 없어졌습니다.
- 스크립트 로드 지연: 동의 전 스크립트를 막는 확장은 `<script>` src setter 에서 코어 속성 `data-g7-script-deferred`
  를 붙입니다. 코어 `loadScript` 는 그 태그를 붙이지 않고 미완료(`false`)로 돌려주며 캐시하지 않습니다.

### 개인정보 보유기간 핸들러 계약

`core.privacy.retention_handlers`는 코어 소유 필터이며 보유기간 처리 진입점
(`App\Privacy\PrivacyRetentionManager`)이 호출합니다. 입력·반환 모두
`array<int, class-string>`(핸들러 클래스명 목록)이고, 각 클래스는
`App\Privacy\Contracts\PrivacyRetentionHandlerInterface`를 구현해야 합니다.

```php
HookManager::addFilter('core.privacy.retention_handlers', function (array $handlers) {
    $handlers[] = OrderRetentionHandler::class;

    return $handlers;
});
```

계약을 구현하지 않았거나 생성·식별자 조회(`id()`)에 실패한 클래스는 **기록 후 건너뜁니다** — 등록된 클래스 하나의
결함이 다른 도메인의 법정 파기를 함께 멈추면 안 되기 때문입니다. 반대로 조용히
버리지도 않습니다: 건너뛴 사실이 로그에 남지 않으면 운영자는 그 도메인이 처리되고 있다고
믿게 됩니다. 같은 `id()` 가 둘이면 먼저 등록된 쪽만 남습니다.

다만 **등록 필터의 리스너가 예외를 던지면 파기 배치 전체가 실패합니다** — 법정 기한이 걸린 작업이라 일부만 적용된 채
완료로 보이지 않게 하기 위함입니다. 이 훅은 격리되지 않습니다. 리스너가 던지면 코어 작업도 **함께 실패**합니다 — 한쪽만
적용된 채 완료로 보이는 것이 더 나쁘기 때문입니다([리스너 실패 계약](#리스너-실패-계약--격리와-비격리)).

구현 시 지켜야 할 것:

- `isEnabled()`는 **자기 도메인 설정을 기본 false 폴백으로** 읽습니다. 확장을 설치했다는
  사실만으로 회원 데이터가 지워지면 안 됩니다.
- `process()`는 수집기가 이미 걸러 주더라도 **자기 토글을 다시 봅니다.** 되돌릴 수 없는
  파기라 호출자를 믿지 않습니다. 단 관리자 직권 실행(`process($dryRun, force: true)`)은 토글만
  건너뜁니다 — 처리 조건식은 그대로입니다.
- `runPermissions()`는 설정 화면 「지금 실행」의 권한(**설정 수정 + 그 도메인 수정**, 행을 지우는
  방식이면 도메인 삭제까지)을 돌려줍니다. 핸들러를 등록하면 코어가 `retention:{id}` 직권 실행 대상을
  자동으로 만듭니다.
- `preview()`·`targets()`·`process()`는 **같은 조건식**을 공유합니다. 어긋나면 운영자가 화면에서 본
  숫자·명단과 실제로 지워진 양이 달라집니다. 멱등(이미 처리된 행 제외)도 그 조건식이 책임집니다.
- `preview()`·`targets()`는 기능이 **꺼져 있어도** 저장된 기간값으로 셉니다 — 운영자는 켜기 전에
  규모와 명단을 확인합니다. 꺼짐 여부는 수집기가 `enabled` 로 따로 알립니다.
- `targets()`는 대상 명단 한 쪽(`LengthAwarePaginator`, 항목은 `App\Privacy\DTO\PrivacyRetentionTarget`)을,
  `targetColumns()`는 쓰는 열의 라벨을, `targetPermissions()`는 명단을 볼 권한(**설정 읽기 + 그 도메인
  읽기**, 모두 필요)을 돌려줍니다. 코어의 대상 명단 API(`GET /api/admin/privacy/retention-targets/{handler}`)가
  핸들러를 식별자로 찾아 그 권한을 요청 시점에 검사하므로, 확장은 등록만으로 설정 화면의 「대상 보기」
  모달을 얻습니다.
- 대량 순회는 `chunkById`입니다 — 처리하면서 조건에서 빠지는 행을 다루므로 OFFSET 순회는
  커서가 밀려 건을 건너뜁니다.

각 핸들러는 처리 전후로 자기 도메인 prune 훅을 발행합니다(7.0.7 규약):
`{prefix}.before_prune`(보존일) / `{prefix}.after_prune`(보존일, 건수).
**`--dry-run` 에서는 발행하지 않습니다** — 리허설에서 자기 리스너가 돌았다고 착각하지 않도록
실제 처리 때만 발행합니다. 번들 핸들러의 접두사 전수는 아래 「보존 기간 자동 파기」 카탈로그에 있습니다.
코어 탈퇴 회원 핸들러의 접두사는 `core.privacy.withdrawn_user`입니다. 코어 최근 검색어 보관 기한 핸들러(7.1.5)는
`core.privacy.search_history` 이고, 인자가 보존일 대신 범위별 기한 맵(`array<범위 id, 일>`)입니다.

최근 검색어 기록(7.1.5)은 `core.search_history.filter_keyword`(filter — 검색어·범위·회원, 빈 문자열이나 문자열이 아닌 값을 돌려주면
기록하지 않음, 예: 금칙어)와 `core.search_history.after_record`(action — 기록한 행·회원)를 발행합니다.
구현 예시·규약 표·검증 매트릭스는 [개인정보 보유기간 처리 가이드](../backend/privacy-retention.md)에 있습니다.

### 개인정보 조치 직권 실행 대상·알림 훅

`core.privacy.manual_run_targets`는 코어 소유 필터입니다. 입력·반환 모두 `array<int, class-string>`이고,
각 클래스는 `App\Privacy\Contracts\PrivacyManualRunnerInterface`를 구현합니다. 보유기간 핸들러와 휴면
단계는 코어가 이미 등록하므로, **핸들러가 아닌 조치**(예: gdpr 연간 통지 발송)만 이 필터로 더합니다.
리스너는 DB 에 접근하지 않고 클래스명만 더하며, 대상 키는 `{확장 식별자}:{이름}` 으로 전역 유일해야
합니다(같은 키가 둘이면 먼저 등록된 쪽만 남습니다 — 확장이 코어 대상을 가로채지 못하게).

```php
HookManager::addFilter('core.privacy.manual_run_targets', function (array $runners) {
    $runners[] = AnnualNoticeManualRunner::class;

    return $runners;
});
```

접수·종료는 코어 소유 액션 훅으로 알립니다. 인자는 `(PrivacyManualRun $run, string $label)` 이고 코어 활동
로그 리스너가 구독합니다.

| 훅 | 발행 시점 | 비고 |
| --- | --- | --- |
| `core.privacy.manual_run_queued` | 「지금 실행」 접수 직후(관리자 요청 안) | `$run->skip_waiting` 로 휴면 대기기간 생략 여부를 안다 |
| `core.privacy.manual_run_finished` | 큐 작업이 완료·실패로 기록을 닫은 뒤(버려진 기록을 닫을 때 포함) | 인증 사용자가 없다 — 접수자는 `$run->requested_by` |

계약·운영 규약은 [개인정보 보유기간 처리 가이드 — 관리자 직권 실행](../backend/privacy-retention.md#10-관리자-직권-실행)에 있습니다.

### 휴면 계정 생명주기 알림 훅

`core.privacy.dormant_pre_notice` · `core.privacy.dormant_converted` ·
`core.privacy.dormant_withdraw_notice`는 코어 소유 액션 훅이며 인자는 `(User $user, array $extra)`
입니다. 코어 알림 정의 3종이 이 훅을 구독하고, 치환값은 `core.privacy.notification.extract_data`
필터(`CorePrivacyNotificationDataListener`)가 채웁니다.

`$extra`의 내용은 **훅마다 다릅니다** — 구독 측은 키가 있다고 가정하지 말고 없을 때를 함께
다루십시오.

| 훅                                     | `$extra`                                                    |
| -------------------------------------- | ----------------------------------------------------------- |
| `core.privacy.dormant_pre_notice`      | `dormant_days` · `scheduled_date`                            |
| `core.privacy.dormant_converted`       | 없음(빈 배열) — 전환은 이미 일어난 일이라 예정일이 없습니다  |
| `core.privacy.dormant_withdraw_notice` | `scheduled_date`                                             |

예정일은 커맨드가 계산해 실어 보냅니다 — 리스너가 다시 계산하면 하루 차이로 어긋나
"오늘 전환된다" 는 메일을 받은 다음 날 전환되는 식의 불일치가 생깁니다. 계산 기준은 **집행
쿼리와 같은 시점**(통지 시각 + `privacy.dormant_notice_days`)입니다.

### 비밀번호 정책 훅 (7.1.0)

비밀번호를 **바꾸는** 경로(재설정·마이페이지·정보수정·관리자 수정·로그인 변경 단계)는 코어의 변경 기록 지점
한 곳을 지나며 `core.auth.password_change_recorded` 를 발행합니다. 새 회원을 **만드는** 경로(가입·관리자 등록·설치)는
변경일만 기록하고 이 훅을 발행하지 않습니다 — 그 시점이 필요하면 `core.auth.after_register`(가입)·`core.user.after_create`
(관리자 등록)를 구독합니다. 기존 `core.auth.after_password_changed($user)` 는 인자를 바꾸지 않고 바꾸는 경로 5곳에서
그대로 발행합니다.

| 훅 | 종류 | 인자 | 발행 시점 |
| --- | --- | --- | --- |
| `core.auth.password_change_recorded` | action | `(User $user, array $context)` — `source`(`self`·`reset`·`admin`·`login_required`) · `actor_id` · `sessions_revoked`(폐기한 토큰 수) · 로그인 변경 단계면 `reason` | 비밀번호가 바뀐 뒤 — 트랜잭션 안이면 커밋 뒤 |
| `core.auth.password_change_required` | action | `(User $user, array $context)` — `reason`(`expired`·`admin_assigned`) · `guard`(`user`·`admin`) | 로그인 관문이 변경 단계 식별자를 발급할 때 |
| `core.auth.password_change_postponed` | action | `(User $user, array $context)` — `until`(ISO8601) · `until_display`(수신자 시간대 날짜) | '다음에 변경 허용' 모드에서 회원이 변경을 미뤘을 때 |
| `core.auth.password_expiry_notice` | action | `(User $user, array $context)` — `expires_at`(수신자 시간대 `Y-m-d`) · `days_left` | 만료 처리 배치의 사전 안내 (주기당 1회) |
| `core.auth.password_expired` | action | `(User $user, array $context)` — `expired_at`(수신자 시간대 `Y-m-d`) · `sessions_revoked`(폐기한 토큰 수 — '다음에 변경 허용' 모드면 0) | 만료 처리 배치의 만료일 처리 (주기당 1회) |
| `core.auth.password_change_validation_rules` | filter | `(array $rules, FormRequest $request)` | 로그인 변경 단계 완료 요청 검증 |
| `core.auth.password_change_postpone_validation_rules` | filter | `(array $rules, FormRequest $request)` | 로그인 변경 단계 연기 요청 검증 |
| `core.settings.password_expiry_preview_validation_rules` | filter | `(array $rules, FormRequest $request)` | 보안 탭 만료 대상 건수 요청 검증 |

코어 알림 정의 `password_expiry_notice`·`password_expired` 가 두 배치 훅을 구독하고, 치환값은
`core.auth.notification.extract_data` 필터가 채웁니다. 날짜는 배치가 수신자 시간대로 계산해 싣습니다 — 리스너가
다시 계산하면 집행 시점과 하루 어긋날 수 있습니다. 배치 훅은 표지(이번 주기 처리 기록)를 먼저 남긴 뒤 발행하고,
발행이 던지면 표지를 되돌립니다(휴면 사전 안내와 같은 규칙) — 큐 안에서 실패한 발송은 표지를 되돌리지 못합니다.

### 로그인 완료 훅의 로그인 수단 (7.2.0)

`core.auth.after_login` 의 두 번째 인자(컨텍스트 배열)에 `login_method` 키가 더해졌습니다. 기존 키(`email`·`login_time`·
`ip_address`·`user_agent`)는 그대로입니다.

| 값 | 언제 |
| --- | --- |
| `password` | 비밀번호 로그인(일반·관리자) |
| 외부 인증이 정한 이름(예 `social:kakao`) | 로그인 인계(`LoginHandoffService::issue()`) 또는 `AuthService::loginVerifiedUser()` 로 들어온 로그인 — 2단계 인증(인증번호 재발송 포함)·비밀번호 변경 단계를 거쳐도 같은 이름이 실린다 |

- 외부 인증은 이름을 반드시 넘깁니다 — 비어 있으면 `issue()`·`loginVerifiedUser()` 가 거절합니다(비밀번호 로그인으로 잘못 기록되지 않게).
- 활동 로그·통계처럼 수단별로 세는 리스너는 이 키로 가릅니다. 키가 없는 경우(7.2.0 이전 코어)는 `password` 로 봅니다.
- 같은 문맥에 `token_id`(이번 로그인으로 발급한 토큰 id)와 `external_ref`(외부 인증이 넘긴 외부 세션 참조, 없으면 `null`)도 실립니다.
  외부 로그아웃(IdP 쪽 세션 종료)을 코어 토큰과 짝지을 때 씁니다.
- 계약 전체는 [인증 문서 — 외부 인증 로그인·로그인 인계](../backend/authentication.md) 를 봅니다.

### 외부 인증 확장점 훅 (7.2.0)

SSO·디렉터리 로그인·헤더 인증처럼 **비밀번호가 아닌 수단으로 로그인시키는 확장**이 코어 관문에 끼어드는 자리입니다. 확장이 등록하지
않으면 모두 지금 동작 그대로입니다(필터는 기본값을 돌려준다). 필터가 돌려준 경로는 **같은 출처 경로만** 쓰이고 다른 출처 주소는
버려집니다. 쓰는 법은 [인증 문서](../backend/authentication.md#외부-인증-확장점-720)에 있습니다.

| 훅 | 종류 | 인자 | 언제 · 돌려줄 것 |
| --- | --- | --- | --- |
| `core.auth.password_auth_decision` | filter | `(?PasswordAuthDecision $decision = null, array $subject)` — `$subject` = `identifier`·`user`(없으면 식별자 기준 1차 판정)·`guard`·`purpose`(`login`·`reset_request`·`reset_complete`·`set_password`·`admin_set_password`·`login_password_change`) | 비밀번호 로그인·재설정·설정 직전. `PasswordAuthDecision::deny()` 를 돌려주면 막힌다(로그인 403·재설정 422 `auth.password_auth_disabled`). `null`·이상한 값은 허용 |
| `core.auth.password_reset_blocked` | action | `(User $user, PasswordAuthDecision $decision)` | 재설정 요청이 회원 기준으로 막혔을 때 1회 — 응답은 계정 열거를 막으려고 일반 성공 응답이다 |
| `core.auth.registered_credential_verifiers` | filter | `(array $verifiers)` — `id => ExternalCredentialVerifierInterface` | 외부 자격 증명 검증자(디렉터리 로그인 등) 등록. 계약 미구현 값은 버려진다 |
| `core.auth.login_discovery` | filter | `(?LoginDiscoveryResult $result = null, string $identifier, string $guard)` | 로그인 화면 이메일 칸을 벗어날 때(`POST /api/auth/login/discover`·`/api/auth/admin/login/discover`). `LoginDiscoveryResult::external($label, $path)` 이면 비밀번호 칸 대신 그 수단으로 안내. 회원 유무가 드러나지 않게 식별자 모양(도메인)으로만 판정한다 |
| `core.auth.login_discover_validation_rules` | filter | `(array $rules, LoginDiscoverRequest $request)` | 진입 판정 요청 검증 규칙 |
| `core.auth.login_auto_redirect` | filter | `(?string $path = null, string $guard)` | 로그인 화면에 오면 바로 보낼 경로(사이트 전체 SSO). 화면은 `?local=1`·인계·오류 쿼리가 있으면 이동하지 않는다 |
| `core.auth.logout_redirect_url` | filter | `(?string $path = null, User $user, array{guard: string, token_id: ?int})` | 로그아웃 응답 `data.redirect_url`(토큰을 지우기 **전**에 부른다 — IdP 로그아웃 주소 계산용). 엔진은 같은 출처 경로면 그리로, 아니면 로그인 화면으로 간다 |
| `core.auth.self_registration_open` | filter | `(bool $open)` | 「일반 회원가입 받기」 판정(`AuthService::isSelfRegistrationOpen()`). 거짓이면 공개 가입 API 403 `auth.registration_disabled` — 확장 내부 가입(`AuthService::register()` 직접 호출)은 막지 않는다 |
| `core.user.locked_fields` | filter | `(array $fields = [], User $user, string $surface)` — `$surface` = `profile`·`admin` | 외부에서 관리하는 회원 칸. 허용 이름(`name`·`nickname`·`mobile`·`phone`·`language`·`email`)만 남고, 요청으로 다른 값이 오면 422 `user.field_locked`. 응답 `locked_fields` 로 화면이 읽기 전용으로 그린다. 서비스 직접 호출(동기화)은 막지 않는다 |
| `core.user.after_block` | action | `(User $user, array $context)` — `reason_key`·`source` | `UserService::blockUser()` 뒤(토큰 전량 회수 뒤, 이미 차단이어도) |
| `core.user.after_unblock` | action | `(User $user, array $context)` | `UserService::unblockUser()` 뒤 |
| `core.user.after_sessions_revoked` | action | `(User $user, ?User $actor, array{count: int})` | `UserService::revokeAllSessions()` 뒤(관리자 「모든 기기에서 로그아웃」 또는 시스템 경로 — 행위자 없음) |
### 가입 트랜잭션 안 훅 `core.auth.registering` (7.1.6)

회원가입(`AuthService::register()`)은 사용자 행 생성·역할 연결·토큰 발급을 한 DB 트랜잭션으로 묶습니다.
`core.auth.registering` 은 그 트랜잭션 **안**(역할 연결 뒤, 토큰 발급 앞)에서 발행되는 액션 훅입니다. 「가입과 함께
성공하거나 함께 취소」되어야 하는 기록 — 예: 본인확인 플러그인의 실명 정보(DI/CI) 선점 — 을 확장이 남기는 자리입니다.
같은 사람이 이메일 두 개로 동시에 가입할 때, 가입 전 훅(`core.auth.before_register`, 트랜잭션 밖)의 조회만으로는 두 요청이
모두 「중복 없음」을 볼 수 있어 DB 유니크 선점을 이 훅에서 합니다.

| 훅 | 종류 | 인자 | 발행 시점 |
| --- | --- | --- | --- |
| `core.auth.registering` | action | `(User $user, array $data, array $context)` — `$data` = 가입 요청 데이터(`password`·`password_confirmation` 제외), `$context` = `['signup_stage' => 'in_transaction']` | 가입 트랜잭션 안, 사용자 생성·역할 연결 뒤 토큰 발급 전 |

계약:

- **동기 구독만 의미가 있습니다.** `getSubscribedHooks()` 에서 `'sync' => true` 로 받으세요. 큐 구독은 트랜잭션 커밋 뒤로
  밀려 실행되므로 롤백 대상이 되지 않고, 이 훅을 쓰는 이유(가입과 원자적 기록)가 사라집니다.
- **구독자가 예외를 던지면 가입 전체가 롤백됩니다** — 사용자 행·역할 연결·이 훅 안에서 쓴 다른 구독자의 기록이 함께
  취소되고 토큰은 발급되지 않습니다. 화면에 보일 거절이면 `ValidationException`·422 계열 예외를 던집니다.
- 트랜잭션 안이므로 외부 호출(PG·메일·HTTP)을 하지 않습니다. 잠금을 오래 잡으면 동시 가입이 그만큼 기다립니다.
- 커밋 뒤 처리(알림·후속 기록)는 기존 `core.auth.after_register` 를 구독합니다.
- 번들 구독자: 본인확인 플러그인 `sirsoft-verification_nhnkcp`·`sirsoft-verification_kginicis` 가 우선순위 20 으로 실명 정보를
  선점합니다(플러그인별 선점 표의 UNIQUE). 이미 다른 계정이 선점했으면 중복가입 차단 오류(422)로 가입을 되돌립니다.

### 회원 역할 변경 훅 (7.1.0)

회원 등록·수정(`UserService::createUser`·`updateUser`)으로 역할이나 최고관리자 지정이 **실제로 바뀌면**
`core.user.after_update_roles` 를 발행합니다. 바뀐 것이 없으면(같은 역할로 다시 저장, 역할을 싣지 않는 정보수정) 발행하지
않습니다. 여러 회원의 역할을 한꺼번에 바꾸는 일괄 경로는 짝 훅 `core.user.after_bulk_update_roles` 가 따로 알립니다.
코어 활동 로그가 이 훅으로 `user.roles_update` 를 남기며, 이 기록은 권한 부여·변경 기록이라 활동 로그 보관 기간과
관계없이 최소 3년 보관됩니다(`config('core.activity_log.long_retention_actions')`).

| 훅 | 종류 | 인자 | 발행 시점 |
| --- | --- | --- | --- |
| `core.user.after_update_roles` | action | `(User $user, array $changes, string $source)` — `$changes` = `attached`(붙은 역할 ID 목록) · `detached`(떨어진 역할 ID 목록) · `is_super`(최고관리자 지정이 바뀌었으면 `['from' => bool, 'to' => bool]`, 아니면 `null`), `$source` = `create`·`update` | 등록은 `core.user.after_create` 뒤, 수정은 커밋 뒤 `core.user.after_update` 뒤 |

### 관리자 회원 목록 확장 필터 훅

관리자 회원 목록(`GET /api/admin/users`)에 모듈·플러그인이 자기 필터를 더하는 경로다. 값은 화면이
`ext_filters[]` 배열 한 칸으로 보내고(원소 `{확장id}.{키}={값}`), `UserListRequest` 가 검증 전에
`ext.{확장id}.{키}` 중첩 배열로 편다. 코어 조건을 다 건 **뒤에** 확장 조건이 붙으므로 확장은 결과를
좁히기만 할 수 있다.

| 훅 | 타입 | 인자 | 용도 |
| --- | --- | --- | --- |
| `core.user.list_validation_rules` | filter | `(array $rules, UserListRequest $request)` | `ext.{확장id}.{키}` 규칙을 더한다. 다른 키와의 비교 규칙(`gte:` 등)은 대상 값이 있을 때만 건다 — 비교 대상이 없으면 실패한다 |
| `core.user.list_validation_attributes` | filter | `(array $attributes, UserListRequest $request)` | 같은 키의 오류 문구 항목명. 없으면 422 문구에 내부 키가 그대로 나온다 |
| `core.user.filter_list_params` | filter | `(array $filters)` | 검증된 조건의 정규화·기본값 |
| `core.user.list_query_extensions` | filter | `(array $closures, array $filters)` | `fn(Builder $query, array $filters)` 클로저를 더한다. 확장 값은 `$filters['ext'][확장id][키]` |

규칙:

- 쿼리 클로저는 **저장소 서브쿼리**(`whereIn('id', …)`)로 조건을 건다. 행마다 판정하는 방식(`whereHas` 의 상관
  서브쿼리, 모델 메서드 호출)은 목록 비용을 회원 수에 비례시킨다.
- 그 데이터를 볼 권한이 없는 운영자에게는 조건을 **적용하지 않는다**(화면 행도 같은 권한의 노드 `<permissions>`
  로 숨긴다). 조건을 적용하면 결과 건수로 값을 추정할 수 있다.
- 목록 응답 행에 확장 값을 싣는 `core.user.filter_resource_data` 는 쓰지 않는다 — 행마다 발화해 N+1 이 된다.
  목록 열에 값을 보여야 하면 아래 `core.user.filter_list_rows` 로 현재 페이지 회원을 **한 번에** 조회해 붙인다
  (또는 자기 데이터소스로 현재 페이지 id 를 배치 조회한다).

**목록 열 데이터 — `core.user.filter_list_rows`** (7.2.0)

| 훅 | 타입 | 인자 | 용도 |
| --- | --- | --- | --- |
| `core.user.filter_list_rows` | filter | `(array $rows, Collection $users)` | 관리자 회원 목록 응답의 한 페이지 행 전체와 그 회원 모델 묶음을 요청당 **한 번** 받는다. `$users->pluck('id')` 로 한 번 조회해 각 행에 자기 키를 **더한다** |

- 행 수와 순서를 바꾸지 않는다 — 돌려준 값이 배열이 아니거나 행 수가 다르면 코어가 원래 행을 쓰고 경고를 남긴다.
- 기존 키를 덮어쓰지 않는다. 키 이름은 자기 확장을 알 수 있게 짓는다(예: `social_providers`).
- 볼 권한이 없는 운영자에게 보이면 안 되는 값은 싣지 않는다(응답에 실리면 화면이 숨겨도 노출이다).

예제: 이커머스 `UserListMileageFilterListener`(마일리지 잔액 범위)·`UserListAddressFilterListener`(배송지 국가·등록 여부).
화면 쪽 규약은 [관리자 목록 필터 컨벤션](../frontend/admin-list-filter-convention.md) 을 본다.

### 목록 쿼리 확장 훅(`*.list_query_extensions`) 표준

확장이 다른 확장·코어의 **목록 쿼리에 조건을 더하는** 표준 형태다. 이름은 `{vendor-module}.{entity}.list_query_extensions`
(코어는 `core.{entity}.list_query_extensions`) 이고 filter 다. 리스너는 받은 배열에 **조건 함수**
`fn (Builder $query, array $context): void` 를 더해 돌려준다. 발행하는 쪽은 자기 조건을 다 건 **뒤에** 조건 함수를
붙이므로 확장은 결과를 좁히기만 한다. 구현 예: 코어 회원 목록(`core.user.list_query_extensions`, 위 절),
게시판 목록(`sirsoft-board.post.list_query_extensions` — 목록·건수·공지·답글·상세의 답글 스레드·이전/다음·검색·통합검색·최근/인기·
마이페이지·프로필·관리자 대시보드·사이트맵을 `$context['context']` 로 구분, 게시판 모듈의 확장 포인트 문서).

발행하는 쪽 규칙:

- 훅은 Service·리스너에서 발행하고, 저장소에는 모은 조건을 값 객체·인자로 넘겨 **적용만** 한다(저장소는 훅을 모른다).
- 같은 목록의 행과 건수(페이지 수)는 같은 조건을 받아야 한다 — 건수 경로에도 같은 훅을 발행한다.
- 리스너가 없으면 쿼리·결과·캐시 키가 지금과 같아야 한다.
- 목록 캐시가 있으면 **캐시 축 훅**(`{vendor-module}.{entity}.filter_list_cache_variant`)을 짝으로 둔다. 리스너가 돌려준
  축 값(스칼라 목록)으로 키 접미사를 만들고, 비면 키를 바꾸지 않는다. 조건을 사람·언어마다 다르게 거는 리스너는
  같은 축을 이 훅으로 돌려줘야 한다 — 돌려주지 않으면 먼저 연 사람의 건수·위젯이 다른 사람에게 보인다.
- 저장된 총계(글 수 컬럼·일별 통계)처럼 쿼리가 아닌 숫자는 조건으로 나눌 수 없다. 반영되지 않는 값을 문서에 적는다.

리스너 규칙은 위 절과 같다 — 저장소 서브쿼리(`whereIn`)로 걸고, 조인이 있는 쿼리에서는 `$query->qualifyColumn()` 으로
컬럼을 한정하고, 볼 권한이 없는 운영자에게는 걸지 않는다.

> `*.filter_list_query`·`*.filter_list_params` 는 **검색 조건 배열**을 고치는 필터이며 쿼리 빌더가 아니다
> (예: `sirsoft-page.page.filter_list_query`, `sirsoft-ecommerce.product.filter_public_list_params`). 쿼리에 조건을 더하려면
> 이 절의 `*.list_query_extensions` 를 쓴다.

### 알림 추출의 선택 채널

`{hookPrefix}.notification.extract_data` 반환의 `context.channels`에 채널 ID 배열을 지정하면
코어 알림 리스너가 해당 채널의 활성 템플릿만 발송합니다. 키가 없으면 기존 전체 채널 동작을
유지하며 빈 배열은 발송하지 않습니다. `context.skip`은 기존처럼 전체 발송을 중단합니다.

### 알림 채널 후보 계약 (7.1.0)

문자·알림톡·앱 푸시처럼 **채널을 제공하는 확장은 도메인을 알지 못한 채** 코어 훅 하나에 답합니다.
코어는 채널을 정하지 않은 알림(다채널 결정)마다 후보를 다음 순서로 거칩니다 —
`NotificationChannelService::resolveChannelCandidates()` 가 단일 진입점입니다.

| 순서 | 훅 | 종류 | 인자 | 답하는 쪽 |
| --- | --- | --- | --- | --- |
| 1 | `core.notification.channels` | filter | `(array $channels, string $type, ?object $notifiable, string $hookPrefix)` | 채널 제공 확장 — 모든 도메인 공통으로 후보를 더함 |
| 2 | `{hookPrefix}.notification.channels` | filter | `(array $channels, string $type, ?object $notifiable)` | 알림을 보내는 도메인 — 자기 설정으로 후보를 좁히거나 더함 |

- 채널 제공 확장은 `core.auth`·게시판·이커머스 같은 **도메인 접두사를 구독하지 않습니다.** 접두사 목록을
  적으면 목록에 없는 도메인(새로 생긴 모듈 등)에서 채널이 빠지고, 그 도메인이 없는 설치에서도 이름을
  들고 있게 됩니다.
- 도메인이 채널 후보를 화면 표시 등으로 직접 계산해야 하면 자기 훅을 발화하지 말고 코어 진입점을 부릅니다
  (`resolveChannelCandidates($hookPrefix, $channels, $type)`) — 그래야 채널 제공 확장의 후보가 같이 보입니다.
- 후보에 올라도 실제 발송 여부는 이어지는 확장 단위 활성(`core.notification.channel_enabled`)·준비 상태
  (`core.notification.channel_readiness`)·게스트 허용 판정이 정합니다.

### 수신 전화번호 표준 키 (7.1.0)

수신자 객체에 전화번호(`mobile`)가 없는 알림(비회원 주문 등)은 **알림을 보내는 도메인이**
`{hookPrefix}.notification.extract_data` 반환의 `data` 에 코어 표준 키
`GenericNotification::RECIPIENT_PHONE_KEY`(`'_recipient_phone'`)로 수신 번호를 싣습니다. 문자·알림톡 채널은
도메인의 모델을 읽지 않고 이 키만 읽습니다. 번호가 없으면 키를 넣지 않습니다(빈 문자열 금지).

```php
// 도메인의 extract_data 리스너
if ($order->isGuestOrder() && $phone !== '') {
    $data[GenericNotification::RECIPIENT_PHONE_KEY] = $phone;
}
```

### 언어별 변수 값 (7.2.0)

`extract_data` 반환의 `data` 값은 문자열 대신 `{로케일: 문자열}` 배열을 줄 수 있습니다
(`'idp_label' => ['ko' => '회사 계정', 'en' => 'Company account']`). 코어가 수신자 언어 → 사이트 기본 언어 →
영어 → 첫 유효값 순으로 골라 제목·본문·`click_url`·저장 data·`to_{채널}` 필터 data 에 씁니다. 자체 템플릿으로
본문을 만드는 채널 드라이버는 `getData()` 대신 `$notification->getDataFor($notifiable)` 로 같은 값을 받습니다.
상세: [알림 시스템 — 언어별 변수 값](../backend/notification-system.md#언어별-변수-값-720).

### 광고성 메일 수신거부 훅 (7.2.2)

광고성 메일은 도메인이 `data` 에 예약 키 `GenericNotification::MARKETING_KEY`(`'_marketing'`)를 `true` 로 싣습니다.
그러면 코어가 회원 수신자의 메일을 만들 때 아래 필터로 수신거부 주소를 묻습니다.

| 훅 | 타입 | 인자 | 시점 |
| --- | --- | --- | --- |
| `core.mail.filter_unsubscribe_url` | filter | `(?array $urls, User $user, string $type, array $data)` — 첫 인자 기본값 `null` | 광고성 메일의 본문 치환 직전. `['header' => API 주소, 'page' => 화면 주소]` 를 돌려주면 `header` 는 `List-Unsubscribe` 헤더로, `page` 는 변수 `{unsubscribe_url}` 과 자동 안내 문단의 링크로 쓴다. 둘 중 하나라도 http(s) 주소가 아니면 둘 다 버린다 |

상세: [알림 시스템 — 광고성 메일과 원클릭 수신거부](../backend/notification-system.md#광고성-메일과-원클릭-수신거부-722).

### 알림 정의 시딩 계약 (7.1.0)

채널을 제공하는 확장이 **모든 도메인의 알림 정의에 자기 채널 템플릿을 더할 때** 답하는 코어 훅입니다.
코어 알림 정의 시딩과 모든 모듈·플러그인의 알림 정의 동기화(설치·업데이트·재동기화)가 DB 에 쓰기 직전
이 필터를 한 번 통과시킵니다 — 상수 `NotificationSyncHelper::SEED_DEFINITIONS_FILTER`.

| 훅 | 종류 | 인자 | 답하는 쪽 |
| --- | --- | --- | --- |
| `core.notification.filter_seed_definitions` | filter | `(array $definitions, array $context)` | 채널 제공 확장 — 반환한 정의 목록이 그대로 저장됨 |

- `$definitions` 는 순차 배열이고 각 항목에 `type`·`extension_type`·`extension_identifier` 가 들어 있습니다.
  `$context` 는 `['extension_type' => 'core'|'module'|'plugin', 'extension_identifier' => 식별자]`(코어는 `'core'`)입니다.
- 도메인별 언어팩 훅(`seed.{id}.notifications.translations`) **다음에** 발화합니다. 받은 본문에는 언어팩 로케일이
  이미 병합돼 있습니다. 도메인별 언어팩 훅은 언어팩 병합 전용이라 채널 확장이 구독하지 않습니다 — 도메인 목록을
  적으면 목록에 없는 새 모듈의 알림에 채널 템플릿이 생기지 않습니다.
- 더한 템플릿은 시딩 주체가 자기 선언처럼 저장하므로 운영자 수정 보존·재동기화 시 정리 규칙을 그대로 따릅니다.
  정의의 소유자는 바꿀 수 없고(시딩 주체가 다시 채움), 빈 목록을 반환하면 원본으로 시딩합니다.
- 같은 증강을 [기본값 복원] 경로 `core.notification.filter_default_definitions` 에도 걸어야 복원이 시드값과 같아집니다.
- 채널 확장이 켜지는 순간 이미 저장된 정의에도 훅을 다시 태우려면, 활성화 처리에서 코어 시더와 함께
  `ModuleManager::resyncActiveModuleNotificationDefinitions()` · `PluginManager::resyncActivePluginNotificationDefinitions()`
  를 부릅니다. 설치·활성 확장의 **알림 정의만** 설치본 기준으로 다시 동기화하며(`_bundled` 를 읽지 않고 역할·권한·메뉴는
  건드리지 않음), 운영자가 고친 내용(`user_overrides`)은 보존됩니다. 대상 확장을 고르지 않습니다 — 활성 목록 전체입니다.

```php
public static function getSubscribedHooks(): array
{
    return [
        'core.notification.filter_seed_definitions' => ['method' => 'augment', 'priority' => 50, 'type' => 'filter'],
        'core.notification.filter_default_definitions' => ['method' => 'augment', 'priority' => 50, 'type' => 'filter'],
    ];
}
```

### 예약 작업(스케줄) 실행 훅 (7.2.0)

7.2.0 부터 예약 작업은 DB 에 저장된 스케줄을 실행기 한 곳(`ScheduleExecutor`)이 실행합니다. 매분 틱·관리자
「즉시 실행」·큐로 보낸 실행 잡이 모두 이 실행기를 거치므로, 아래 실행 훅은 실행 계기와 관계없이 같은 자리에서
발행됩니다. 소유 확장이 비활성이거나, 수동 실행인데 앞선 실행이 아직 끝나지 않아 **실행 전에 거부**되면 어떤 실행
훅도 발행하지 않습니다. 예약 실행이 중복 방지 잠금으로 건너뛸 때도 마찬가지입니다.

| 훅 | 종류 | 인자 | 발행 시점 |
| --- | --- | --- | --- |
| `core.schedule.before_run` | action | `(Schedule $schedule)` | 실행 직전 (인자 변경 없음) |
| `core.schedule.after_run` | action | `(Schedule $schedule, ScheduleHistory $history)` | 실행이 끝나고 이력·스케줄 상태를 확정한 뒤 — **성공과 실패 모두**. 결과는 `$history->status` 로 구분한다 |
| `core.schedule.run_failed` | action | `(Schedule $schedule, ?ScheduleHistory $history, \Throwable\|string $error)` | 실행이 실패했을 때 `after_run` 다음, 그리고 큐 워커가 실행 잡 도중 죽어(timeout·kill) 실행 중 이력을 실패로 마감할 때 |
| `core.schedule.filter_allowed_job_classes` | filter | `(array $classes)` — 기본값 `config('schedule_security.job.allowed_classes')` | `job` 유형 스케줄의 저장 검증과 실행 직전 검증 |
| `core.schedules.config` | filter | `(array $catalog)` — 스케줄 `name` ⇒ 선언 | 코어 예약 작업 카탈로그(`config('core.schedules')`)를 DB 와 동기화하기 직전 |
| `seed.{확장 식별자}.schedules.translations` | filter | `(array $definitions)` — 정규화된 선언 목록 | 모듈·플러그인의 `getSchedules()` 선언을 새 형식으로 정규화한 뒤, DB 와 동기화하기 직전 |

- **`after_run` 의 의미가 넓어졌습니다.** 7.2.0 이전에는 성공한 실행에서만 발행했습니다. 성공만 다뤄야 하는
  구독자는 `$history->status` 를 확인하십시오. 실패를 따로 다루려면 `run_failed` 를 구독합니다.
- 이력 방식이 「실패만 기록」인 스케줄이 성공하면 이력 행을 남기지 않지만, `after_run` 은 인자 모양을 지키기 위해
  **저장되지 않은** `ScheduleHistory` 인스턴스를 넘깁니다(`$history->exists === false`, `id` 없음). 이력 ID 를
  저장하거나 이력을 다시 조회하는 구독자는 `exists` 를 먼저 확인하십시오.
- `run_failed` 는 수동·예약 실행을 가리지 않고 실패마다 발행합니다. 구독자는 `$error` 를 `\Throwable|string` 으로 받으십시오 — 코어 실행기는 실패 사유 **문자열**을 넘깁니다. 큐로
  가는 리스너가 예외 객체를 직렬화하지 못하기 때문입니다. 워커가 죽어 마감하는 경로에서는 `after_run` 없이
  `run_failed` 만 발행합니다. 코어 알림 정의 `schedule_failed` 가 이 훅을 구독하며, 스케줄의 「실패 시 알림」 설정·
  수동 실행 제외·같은 스케줄 하루 1회 제한은 알림 쪽에서 판정합니다.
- `filter_allowed_job_classes` 는 `job` 유형 스케줄이 실행할 수 있는 Job 클래스(FQCN, 앞 `\` 없이) 목록입니다.
  확장은 자기 Job 을 **더하기만** 합니다. 저장 검증과 실행기가 같은 필터를 거치므로 두 곳의 목록이 어긋나지 않습니다.
- `core.schedules.config` 는 코어 언어팩이 카탈로그의 `label`·`description` 에 자기 로케일 문구를 병합하는 데
  씁니다. 반환한 카탈로그가 그대로 코어 스케줄로 동기화되므로, 항목을 더하거나 지우지 말고 기존 항목의 값만
  보강하십시오. 확장이 자기 예약 작업을 등록하는 경로는 이 필터가 아니라 확장 자신의 스케줄 선언(`getSchedules()`)입니다.
- `seed.{확장 식별자}.schedules.translations` 는 확장 언어팩이 자기 확장 스케줄의 `label`·`description` 에 로케일
  문구를 병합하는 데 씁니다(매칭 키 `name`). 언어팩 병합 전용이므로 다른 확장이 구독해 선언을 바꾸지 않습니다.

### 큐 관리 훅 (7.2.0)

관리자 큐 관리 화면의 실패 작업 재시도·삭제와 처리 기록 정리(`queue:prune-records`)가 발행합니다.
대상은 `failed_jobs.uuid` 문자열입니다. 결과 배열 원소는 `uuid` · `ok`(bool) · `message`(다국어 키)이며, 재시도
결과에는 다시 넣은 `connection`·`queue` 가 더 붙을 수 있습니다. 한 건이 실패해도 나머지는 계속 처리하므로
`after_*` 는 일부 실패가 섞인 결과로도 발행됩니다 — 성공 여부는 원소의 `ok` 로 판단합니다.

| 훅 | 종류 | 인자 | 발행 시점 |
| --- | --- | --- | --- |
| `core.queue_job.before_retry` | action | `(string $uuid)` | 실패 작업 1건 재시도 전 |
| `core.queue_job.after_retry` | action | `(string $uuid, array $result)` | 실패 작업 1건 재시도 후 |
| `core.queue_job.before_retry_many` | action | `(array $uuids)` | 실패 작업 일괄 재시도 전 |
| `core.queue_job.after_retry_many` | action | `(array $uuids, array $results)` — 건별 결과 목록 | 실패 작업 일괄 재시도 후 |
| `core.queue_job.before_delete` | action | `(string $uuid)` | 실패 작업 1건 삭제 전 |
| `core.queue_job.after_delete` | action | `(string $uuid, array $result)` | 실패 작업 1건 삭제 후 |
| `core.queue_job.before_delete_many` | action | `(array $uuids)` | 실패 작업 일괄 삭제 전 |
| `core.queue_job.after_delete_many` | action | `(array $uuids, array $results)` — 건별 결과 목록 | 실패 작업 일괄 삭제 후 |
| `core.queue_job.before_prune` | action | `(int $days)` | 보관 기간이 지난 처리 기록·실패 작업 정리 전 |
| `core.queue_job.after_prune` | action | `(int $days, array $result)` — `days` · `before`(기준 시각, ISO8601) · `logs`(지운 처리 기록 수) · `failed`(지운 실패 작업 수) | 정리 후 |
| `core.queue_job.pending_list_validation_rules` | filter | `(array $rules, FormRequest $request)` | 대기 작업 목록 요청 검증 |
| `core.queue_job.failed_list_validation_rules` | filter | `(array $rules, FormRequest $request)` | 실패 작업 목록 요청 검증 |
| `core.queue_job.log_list_validation_rules` | filter | `(array $rules, FormRequest $request)` | 처리 기록 목록 요청 검증 |
| `core.queue_job.bulk_retry_validation_rules` | filter | `(array $rules, FormRequest $request)` | 실패 작업 일괄 재시도 요청 검증 |
| `core.queue_job.bulk_delete_validation_rules` | filter | `(array $rules, FormRequest $request)` | 실패 작업 일괄 삭제 요청 검증 |

`core.queue_job.after_prune` 의 두 번째 인자는 다른 보존 기간 파기 훅(`(보존일, 삭제건수)`)과 달리 결과 배열입니다 —
처리 기록과 실패 작업 두 대상을 한 번에 정리하기 때문입니다.
### 이미지 썸네일 훅 (7.2.0)

이미지 썸네일(`?size=`·`?w=`)의 규격·서빙 경로·원본 제공자·주소·엔진을 확장이 더하거나 바꾸는 지점과, 파생본을 지운 뒤의
알림입니다. 계약 전체와 예제는 [이미지 썸네일](../backend/image-thumbnails.md) 을 보십시오.

| 훅 | 종류 | 값·인자 | 쓰임 |
| --- | --- | --- | --- |
| `core.thumbnail.filter_presets` | filter | `(array $presets)` — 규격 행 목록. 이름은 `{확장 식별자}.{키}` 만 받는다. 행의 `label`(선택)은 관리자 표에 보일 이름의 다국어 키(`{확장 식별자}::messages.…`)로, 코어가 로케일 맵으로 풀어 싣고 생략하면 식별자를 보인다 | 확장 규격 등록 |
| `core.thumbnail.filter_url_patterns` | filter | `(array $patterns)` — `/api/…` 고정 접두 + `*` 한 조각 와일드카드 | 화면·SEO 가 `size` 를 붙여도 되는 자기 서빙 경로 |
| `core.thumbnail.filter_source_providers` | filter | `(array $providers)` — `App\Thumbnails\Contracts\ThumbnailSourceProvider` 구현체 목록 | 원본의 게이트 여부·소속 경로 판정, 기존 이미지 순회 |
| `core.thumbnail.filter_url` | filter | `(string $url, string $originalUrl, string $preset)` | 봇 화면과 `og:image` 의 썸네일 주소를 이미지 변환 서비스 주소로 바꾸기. 사람 화면 주소는 바뀌지 않는다 |
| `core.thumbnail.filter_processors` | filter | `(array $processors)` — `[엔진 id => ImageProcessorInterface]` | 이미지 처리 엔진 추가(드라이버 카탈로그 `core.settings.available_image_drivers` 와 짝). 배열이 아니면 코어 엔진만 쓰고, 엔진이 아닌 항목은 버리며, 비거나 빠진 코어 id(`gd`·`imagick`) 자리는 코어 엔진이다 |
| `core.thumbnail.filter_animated_original` | filter | `(bool $serveOriginal, string $format, ThumbnailSource $source, ThumbnailSpec $spec)` — 형식 `gif`·`webp`·`png`, 기본값은 설정 `upload.thumbnail_animated_original` | 움직이는 이미지를 원본으로 낼지(`true`) 첫 프레임 썸네일로 만들지(`false`) 형식·원본·규격별로 바꾸기 |
| `core.thumbnail.before_purge` | action | `(string $location, ?string $preset, ?string $source, ?string $scope)` — 원천(원본 제공자 키·`__unclassified`)과 범위는 원천별 비우기일 때만 값이 있고, 뒤에 붙인 인자라 두 인자만 받는 리스너도 그대로 돈다 | 관리자 「비우기」 직전 |
| `core.thumbnail.before_pregenerate` / `after_pregenerate` | action | `(?string $cursor, array $sources, array $presets)` / `(array $result, array $sources, array $presets)` | 「기존 이미지 썸네일 만들기」 한 번분 앞뒤 |
| `core.thumbnail.after_purge` | action | `(array $items)` — `[{source_disk, prefix, thumbnail_disk, public_url_prefix, original_public_url, original_is_directory}]` | 원본 삭제·덮어쓰기·「비우기」로 지운 접두. 요청 하나(큐 작업 하나) 동안 모아 한 번 발행 — CDN 무효화용 |

`after_purge` 의 `public_url_prefix` 는 썸네일 디스크가 직접 URL 을 내는 공개 자산 디스크일 때만 값이 있고,
`original_public_url` 은 원본이 공개 자산 디스크에 있을 때만 값이 있습니다(그 밖에는 `null`).

### 회원 항목 훅 (7.2.0)

회원이 가입, 내 정보 수정, 관리자 회원 폼에서 채우는 칸은 코어의 항목 등록소가 관리합니다. 항목의 사용 여부, 필수 여부, 가입 화면 표시는
운영자가 환경설정의 회원 탭에서 정하고, 요청 검증 규칙과 화면 계약이 모두 그 설정에서 만들어집니다. 확장은 보통 확장 게터
(`getFieldSets()`, `getFields()`, `getFieldTypes()`)로 집합, 항목, 유형을 선언하고, 요청 시점에만 정할 수 있는 것(선택지, 초기값,
요청 한 번의 잠금)을 아래 필터로 조정합니다. 선언 방법은 [회원 항목과 항목 집합](field-sets.md)을 봅니다.

| 훅 | 종류 | 인자 | 쓰임 |
| --- | --- | --- | --- |
| `core.field.filter_sets` | filter | `(array $sets)` — `집합 키 => FieldSet` | 코어와 확장이 선언한 항목 집합을 모은 뒤 한 번. 집합을 더하거나 뺀다. `FieldSet` 이 아닌 값은 버려지고, 배열이 아닌 값을 돌려주면 원래 목록을 쓴다 |
| `core.field.filter_types` | filter | `(array $types)` — `유형 키 => FieldTypeInterface` | 항목 유형을 모은 뒤 한 번. 유형을 더하거나 뺀다. 계약을 구현하지 않은 값은 버려진다 |
| `core.fields.config` | filter | `(array $declarations)` | 코어 기본 항목의 선언 배열(`field_set`, `key`, `type`, `name` 등). 저장된 코어 항목이 아직 없는 집합에서 선언으로 항목을 만들 때 읽는다. 확장의 항목은 이 필터가 아니라 `getFields()` 로 선언한다 |
| `core.field.filter_definitions` | filter | `(Collection $definitions, string $set, ?string $scopeKey, array $context)` — `$context` = `surface`, `owner`, `actor`, `scope_key`, `only_keys`, `extra` | 집합의 항목 목록을 만들 때마다(화면 계약, 요청 검증, 저장이 모두 이 목록을 쓴다). 넘어오는 항목은 요청 한 번만 쓰는 사본이라 고쳐도 저장되지 않는다. 선택지(`options`), 초기값(`constraints.default`), 요청 한정 잠금(`ui.readonly`, `ui.locked_reason`)을 채우거나 항목을 뺀다. `Collection` 을 돌려줘야 하고 `FieldDefinition` 이 아닌 원소는 버려진다. 문맥 없이 불리는 경우(운영자 항목 표 등)는 `$context` 가 빈 배열이다 |
| `core.field.filter_rules` | filter | `(array $rules, string $set, string $surface, array $context)` | 항목 설정에서 만든 검증 규칙(`폼 경로 => 규칙 배열`)을 조정한다. 요청 클래스의 고정 규칙과 합쳐지기 전에 돈다. 배열이 아닌 값을 돌려주면 원래 규칙을 쓴다 |
| `core.auth.register_validation_rules` | filter | `(array $rules, FormRequest $request)` | 가입 요청의 최종 검증 규칙. 고정 규칙(이메일, 비밀번호, 약관 동의, `fields_version`, `verification_token`)과 회원 항목 규칙, 표시 이름 종류 선택 규칙을 합친 뒤에 돈다. 호출 지점은 아래 표를 본다 |
| `core.auth.register_fields_validation_rules` | filter | `(array $rules, RegisterFieldsRequest $request)` | 가입 화면 항목 조회(`GET /api/auth/register/fields`)의 조회 인자 규칙. 여기서 받은 인자는 미리보기 인자를 빼고 `core.field.filter_definitions` 의 `$context['extra']` 로 넘어간다 |
| `core.user.profile_fields_validation_rules` | filter | `(array $rules, ProfileFieldsRequest $request)` | 내 정보 항목 조회(`GET /api/me/fields`)의 조회 인자 규칙 |
| `core.user.admin_form_fields_validation_rules` | filter | `(array $rules = [], AdminUserFormFieldsRequest $request)` | 관리자 회원 폼 항목 조회(`GET /api/admin/users/form-fields`, `GET /api/admin/users/{user}/form-fields`)의 조회 인자 규칙 |
| `core.auth.filter_register_data` | filter | `(array $userData, array $data, array $options)` — `$data` 는 가입 요청 데이터, `$options` 는 `AuthService::register()` 의 옵션 | 가입으로 만들 회원 행의 컬럼 값을 조정한다. 이메일, 비밀번호, 상태, 접속 IP 는 필터가 돌려준 값과 상관없이 코어 값으로 덮인다. 컬럼이 아닌 항목 값(운영자 추가 항목, 확장 핸들러 항목)은 여기에 없다. 배열이 아닌 값을 돌려주면 원래 값을 쓴다 |
| `core.user.locked_field_reasons` | filter | `(array $reasons = [], User $user, string $surface)` — `$surface` = `profile`, `admin` | `core.user.locked_fields` 로 잠근 칸의 사유를 `칸 이름 => 사유` 로 준다(회사 계정 연동은 `sso`, 본인인증은 `identity`). 화면 계약의 `locked_reason` 과 회원 응답의 `locked_reasons` 로 나가 화면이 안내 문구를 고른다. 사유를 주지 않은 잠긴 칸은 `locked`, 잠기지 않은 칸의 사유는 버려진다. 먼저 준 사유를 덮지 않으려면 `??=` 로 넣는다 |
| `core.field_definition.after_create` | action | `(FieldDefinition $definition)` | 운영자가 추가 항목을 만든 뒤 |
| `core.field_definition.after_update` | action | `(FieldDefinition $definition, array $attributes)` — `$attributes` 는 실제로 저장한 속성(잠긴 속성은 빠져 있다) | 운영자가 항목 설정을 고친 뒤. 선언 항목의 사용, 필수 변경도 여기로 온다 |
| `core.field_definition.after_delete` | action | `(FieldDefinition $snapshot)` — 삭제 직전의 사본 | 운영자가 추가 항목과 그 값을 지운 뒤 |
| `core.user.fields.after_update` | action | `(User $user, array $changes, string $surface)` — `$changes` = `항목 키 => ['old' => 값, 'new' => 값]` | 회원 수정으로 컬럼이 아닌 항목 값(운영자 추가 항목, 확장 핸들러 항목)이 실제로 바뀐 뒤. `core.user.after_update` 뒤에 발화하고 바뀐 것이 없으면 발화하지 않는다. 회원 행의 스냅샷에는 이 값이 없으므로 항목 값 변경을 기록하려면 이 액션을 구독한다 |
| `core.user.profile_visibility_changed` | action | `(User $user, bool $public)` | 회원이 내 정보 수정(`PUT /api/me`)에서 프로필 공개 여부를 실제로 바꾼 뒤(7.2.2). 같은 값으로 다시 저장하거나 관리자 경로로 보낸 값은 버려져 발화하지 않는다. 공개 프로필을 미리 그려 두거나 캐시하는 쪽이 구독한다(코어 SEO 캐시 무효화가 이 액션을 쓴다) |
| `core.user.nickname_rejected` | action | `(User $user, string $nickname, string $reason, array $context)` — `$reason` = `duplicate`, `forbidden_word`, `change_interval`, `$context` = `surface`, `operation`(`register`, `update`) | 닉네임이 닉네임 정책에 걸렸는데 호출 쪽이 옵션 `nickname_policy => 'skip_field'` 로 닉네임만 버리고 저장하게 한 경우(화면 없는 외부 인증 가입과 동기화). 옵션이 없는 요청은 이 액션 없이 422 로 끝난다 |
| `core.user.field_file.after_upload` | action | `(User $owner, FieldDefinition $definition, Attachment $attachment)` | 회원의 파일, 이미지 항목에 파일을 올린 뒤 |
| `core.user.field_file.after_delete` | action | `(User $owner, FieldDefinition $definition, int $attachmentId)` | 회원의 파일, 이미지 항목에서 파일을 지운 뒤 |

`core.auth.register_validation_rules` 는 코어 가입 요청만이 아니라 가입 창을 따로 가진 번들 플러그인도 태웁니다. 구독자는 두 번째 인자가
`RegisterRequest` 가 아닐 수 있다는 점을 알고 써야 합니다(공통 부모인 `FormRequest` 로 받습니다).

| 호출 지점 | 조건 | 차이 |
| --- | --- | --- |
| 코어 가입 (`POST /api/auth/register`) | 항상 | 없음 |
| sirsoft-social_login 의 소셜 가입 완료 요청 | 가입 창이 `fields_version` 을 실어 보낸 요청(코어 가입 화면과 같은 회원 항목을 그린 창)일 때만 | 비밀번호 규칙이 없다. 이 라우트는 코어 가입과 같은 본인인증 미들웨어를 가지므로 필터 결과를 그대로 쓴다 |
| sirsoft-sso 의 처음 로그인 동의 완료 요청 | 동의 창이 `fields_version` 을 실어 보낸 요청일 때만 | 필터 결과에서 `verification_token` 규칙을 뺀다(이 라우트에는 본인인증 미들웨어가 없고 본인 확인은 IdP 가 했다). IdP 가 값을 주는 칸의 규칙도 뺀다 |

코어는 이 필터로 가입 전 본인인증 정책이 켜진 사이트에서 `verification_token` 을 필수 규칙으로 바꿉니다. 번들 마케팅 플러그인은
동의 항목의 옛 요청 키(`agree_*`)를 받는 규칙을 이 필터로 더합니다. 새 확장이 가입에서 값을 받으려면 이 필터에 규칙을 더하기보다
`getFields()` 로 회원 항목을 선언하는 쪽을 씁니다. 선언한 항목은 가입, 내 정보, 관리자 폼, 추가 정보 입력 화면에 함께 나타나고
운영자가 사용과 필수를 정할 수 있습니다.

세 요청 모두 `fields_version` 이 지금 항목 정의 버전과 다르면 검증보다 먼저 409 `fields_changed` 로 답하므로, 그 경우에는 이 필터가
불리지 않습니다.

### 기존 회원 입력 요구와 본인인증 값 훅 (7.2.0)

운영자가 회원 항목에 「기존 회원에게도 입력 요구」를 켜면, 그 필수 항목이 비어 있는 회원의 쓰기 요청(POST, PUT, PATCH, DELETE)을
코어가 `api` 미들웨어 그룹 전체에서 `403` + `error_code: required_fields_pending` 으로 거부합니다. 모듈과 플러그인의 API 도
`api` 그룹을 받으므로 따로 할 일 없이 같은 판정을 받습니다. 필수 항목을 건너뛰고 만들어진 회원(`AuthService::register()` 의
`required_fields => 'defer'`)은 요구를 켜지 않은 필수 항목까지 대상입니다.

거부하지 않는 요청은 다음과 같습니다.

| 조건 | 설명 |
| --- | --- |
| 인증된 회원이 없음 | 비회원 요청과 인증 미들웨어(`auth:sanctum`, `optional.sanctum`)가 없는 라우트 |
| 읽기 요청 | GET, HEAD, OPTIONS |
| 관리자 API | URI 에 `admin` 구간이 있거나 `admin` 미들웨어가 붙은 라우트 |
| 통과 표식 | 라우트에 미들웨어 별칭 `allow.pending_required_fields` 를 붙인 경우 |
| 확장 필터 | 필터 `core.required_fields.filter_exempt_routes` 가 돌려준 라우트 이름 |

확장은 회원이 추가 정보를 입력하는 동안에도 열려 있어야 하는 자기 라우트를 둘 중 하나로 통과시킵니다. 대상은 결제 결과 처리,
외부 계정 연결과 해제, 2단계 인증 등록처럼 「막으면 회원이 빠져나갈 길이 없거나 진행 중인 거래가 끊기는」 요청입니다.
글쓰기, 주문처럼 사용자 콘텐츠를 만드는 요청은 통과시키지 않습니다.

```php
// 1) 라우트에 표식을 붙인다
Route::post('payment/close-report', [PaymentController::class, 'closeReport'])
    ->middleware(['optional.sanctum', 'allow.pending_required_fields'])
    ->name('payment.close-report');

// 2) 또는 리스너에서 라우트 이름을 보탠다 (이름 끝의 * 는 접두가 같은 라우트 전부)
public static function getSubscribedHooks(): array
{
    return [
        'core.required_fields.filter_exempt_routes' => ['method' => 'exemptRoutes', 'priority' => 10, 'type' => 'filter'],
    ];
}

public function exemptRoutes(array $routes, Request $request): array
{
    return [...$routes, 'api.plugins.vendor-plugin.me.accounts.*'];
}
```

| 훅 | 종류 | 인자 | 쓰임 |
| --- | --- | --- | --- |
| `core.required_fields.filter_exempt_routes` | filter | `(array $routeNames = [], Request $request)` | 미입력 회원의 쓰기 요청을 막지 않을 라우트 이름 목록. 미입력 회원의 쓰기 요청에서만 불린다 |
| `core.user.complete_required_fields_validation_rules` | filter | `(array $rules, CompleteRequiredFieldsRequest $request)` | 추가 정보 저장(`PUT /api/me/required-fields`) 요청 검증 규칙 |
| `core.identity.filter_verified_claims` | filter | `(?VerifiedClaims $claims, IdentityVerificationLog $log, ?User $user)` | 본인인증 수단이 준 인증 값(이름, 휴대폰, 생년월일, 성별)을 고치거나, 선택 계약을 구현하지 않은 수단의 값을 대신 준다. `VerifiedClaims` 가 아닌 값을 돌려주면 인증 값이 없는 것으로 본다 |
| `core.identity.verified_claims_validation_rules` | filter | `(array $rules, VerifiedClaimsRequest $request)` | 본인인증 채움값 조회(`POST /api/identity/claims`) 요청 검증 규칙 |

비어 있는 필수 항목 판정은 회원과 항목 정의 버전별로 캐시됩니다. 확장이 회원 항목 값을 저장할 때 `UserService::updateUser()` 나
항목 값 서비스(`FieldValueService::write()`)를 거치면 캐시가 자동으로 지워집니다. 자기 저장소(핸들러 저장 항목)에 값을 직접 쓰는
확장은 저장 뒤 `app(\App\Services\RequiredFieldsChecker::class)->forget($user)` 를 부르십시오. 부르지 않아도 쓰기 요청을 거부하기
직전에는 항상 다시 판정하므로 회원이 낡은 판정으로 막히지는 않지만, 화면의 추가 정보 유도가 최대 10분 늦게 풀립니다.

본인인증 값을 회원 항목에 채우는 계약(`ProvidesVerifiedClaimsInterface`)은 [본인인증 정책](../backend/identity-policies.md#53-본인인증-값을-회원-항목에-채우기-720) 문서에 있습니다.

### 시스템 정보 카드 훅 (7.2.0)

관리자 환경설정 > 정보 탭의 「시스템 정보」 카드 옆에 확장이 카드를 더합니다. 코어는 카드를 그리는 일반 렌더러(배지·항목·접는 목록·알림)만
갖고, 무엇을 싣는지는 확장이 정합니다 — 예: 서버 상태를 보여 주는 플러그인이 큐 적체·디스크 경고를 한 카드로 냅니다.

| 훅 | 종류 | 인자 | 쓰임 |
| --- | --- | --- | --- |
| `core.settings.filter_system_info_sections` | filter | `(array $sections = [])` | 시스템 정보 응답(`GET /api/admin/settings/system-info`)의 `extra_sections`. 받은 배열에 자기 섹션을 더해 돌려준다 |

섹션 형식(서버가 검증한 뒤 화면에 넘긴다):

| 키 | 형식 | 필수 | 뜻 |
| --- | --- | --- | --- |
| `id` | 문자열 | 예 | 확장 식별자로 시작(`vendor-name`, 뒤에 `.`·`:` 로 이은 이름 가능, 100자 이하). 겹치면 뒤 섹션을 버린다 |
| `title` | 문자열 | 예 | 카드 제목 — 다국어는 확장이 풀어서 넘긴다(`__()`) |
| `badge` | `{text, tone}` | 아니오 | 제목 옆 배지. `tone`: `neutral`·`success`·`warning`·`danger` |
| `rows` | `[{label, value, mono?}]` | 예(빈 목록 가능) | 라벨/값 행. `value` 는 문자열·숫자(문자열로 바뀐다), `mono: true` 면 고정폭 글꼴 |
| `list` | `{title, items: [문자열], collapsible}` | 아니오 | 항목 목록. `collapsible: true` 면 단추로 열고 닫는다 |
| `notice` | `{tone, text}` | 아니오 | 카드 안 알림 상자(색조는 배지와 같다) |

```php
// 서버 상태 플러그인의 리스너 — getSubscribedHooks() 에 'core.settings.filter_system_info_sections' => ['method' => 'addCard', 'type' => 'filter']
public function addCard(array $sections): array
{
    $pending = $this->queueStats->pendingCount();

    $sections[] = [
        'id' => 'acme-server_status.overview',
        'title' => __('acme-server_status::admin.card_title'),
        'badge' => ['text' => $pending > 100 ? __('acme-server_status::admin.busy') : __('acme-server_status::admin.ok'),
            'tone' => $pending > 100 ? 'warning' : 'success'],
        'rows' => [
            ['label' => __('acme-server_status::admin.queue_pending'), 'value' => $pending],
            ['label' => __('acme-server_status::admin.host'), 'value' => gethostname() ?: '-', 'mono' => true],
        ],
    ];

    return $sections;
}
```

- **매 요청 새로 계산한다** — 코어 정보는 1시간 캐시지만 이 훅은 캐시 밖에서 돈다. 무거운 조회는 확장이 스스로 캐시한다.
- 형식이 틀린 섹션은 통째로 버리고 경고 로그를 남긴다. 알 수 없는 키는 지운다.
- 리스너가 던지면 `report()` 로 남기고 **그 리스너의 섹션만** 뺀다 — 응답은 계속 200 이다(격리된 훅 — [리스너 실패 계약](#리스너-실패-계약--격리와-비격리)).
  리스너는 요청마다 **정확히 한 번** 돈다. 시스템 정보 화면을 열 때마다 불리는 자리이므로 리스너는 정보를 읽어 섹션을 만들기만 하고
  상태를 바꾸지 않는다.
- 화면은 모든 값을 글자로 그린다(HTML 해석 없음). 응답 권한은 시스템 정보 API 그대로 `core.settings.read` 다 — 그 권한의 관리자에게
  보여도 되는 정보만 싣는다(비밀번호·토큰 금지).

### 셸 head 훅 (`core.shell.filter_head_tags`)

사람 화면 셸(`app.blade.php`)과 관리자 화면 셸(`admin.blade.php`)의 `<head>` 에 확장이 `meta`·`link` 태그를 더하는 필터 훅입니다(7.2.2). 아이콘·웹 앱 매니페스트·소유 확인 메타·RSS 자동 발견 링크처럼 **최초 문서에 있어야 하는** 태그를 위한 자리입니다. 두 셸이 같은 훅 하나를 쓰고, 문맥 `shell` 로 구분합니다.

| 구분 | 내용 |
|------|------|
| 값 | 구조화 태그 목록 — 처음엔 빈 배열. `[['tag' => 'meta', 'attrs' => ['name' => 'theme-color', 'content' => '#112233']], ['tag' => 'link', 'attrs' => ['rel' => 'manifest', 'href' => '/site.webmanifest']]]` |
| 문맥 | `shell`(`user`\|`admin`), `path`(쿼리 없는 요청 경로, `RequestPath::normalize` — 끝 슬래시·겹 슬래시 정리), `locale`(현재 언어), `templateIdentifier`(활성 템플릿, 없으면 null) |
| 출력 위치 | `</head>` 직전(확장 CSS 층 선언 뒤) |
| 발화 | 셸 View Composer(`TemplateComposer`·`UserTemplateComposer`). 점검·오류·DB 오류·메일·개발 대시보드 화면에서는 발화하지 않습니다 |

**허용 규칙** — 코어가 `App\Support\ShellHeadTags` 로 걸러 이스케이프한 뒤 출력합니다. 어긋난 항목은 경고 로그를 남기고 버립니다.

- `meta`: `name` 또는 `property` 중 **하나** + `content`(필수), 선택 `media`. `http-equiv`·`charset` 은 받지 않습니다.
- `link`: `rel` + `href`(필수), 선택 `type`·`sizes`·`media`·`hreflang`·`title`·`color`·`crossorigin`(`anonymous`\|`use-credentials`).
  - `rel` 허용 목록: `icon`, `apple-touch-icon`, `apple-touch-icon-precomposed`, `mask-icon`, `manifest`, `canonical`, `alternate`, `author`, `license`, `me`, `prev`, `next`. `stylesheet`·`preload` 등은 거부합니다.
  - `href` 는 `https://`·`http://` 절대 주소 또는 `/` 로 시작하는 같은 출처 경로. `javascript:`·`data:`·`//외부` 는 거부합니다.
- `script`·`style` 등 그 밖의 태그, 허용 목록 밖의 속성이 하나라도 있는 항목, 문자열이 아닌 값은 통째로 거부합니다.
- 중복은 첫 항목만 남깁니다 — `meta` 는 `name`/`property`+`media`, `link` 는 `rel`+`href`+`hreflang` 기준입니다.
- 필터가 예외를 던지거나 배열이 아닌 값을 돌려주면 빈 목록으로 봅니다(셸은 확장 오류로 깨지지 않습니다).

**엄격 CSP** — 스크립트·스타일은 이 슬롯으로 넣을 수 없습니다. 인라인 코드는 엄격 정책(`script-src 'self'`·`style-src 'self'`)에서 실행되지 않기 때문입니다([content-security-policy.md](../backend/content-security-policy.md)). CSP 는 스크립트·스타일 출처만 제한하므로 아이콘·매니페스트 링크는 정책과 충돌하지 않습니다. 스타일·스크립트가 필요하면 템플릿 `externals` 나 확장 자산(`module-assets.md`)을 씁니다.

**한계** — 셸 head 는 **최초 문서 응답 기준**입니다. 사람 화면은 SPA 라 링크를 눌러 다른 화면으로 옮겨도 head 가 다시 그려지지 않으므로, 경로별로 다른 태그(게시판별 RSS 링크 등)는 그 화면에 **직접 들어왔을 때**만 정확합니다. 라우트마다 바뀌는 head 는 이 훅의 범위 밖입니다. 검색봇 화면은 별도 경로(`core.seo.filter_meta` 의 `extraMetaTags` — 같은 허용 규칙)로 냅니다.

코어는 이 슬롯에 기본 태그를 넣지 않습니다 — 구독하는 확장이 없으면 출력이 없습니다.

```php
HookManager::addFilter('core.shell.filter_head_tags', function (array $tags, array $ctx): array {
    if ($ctx['shell'] === 'user') {
        $tags[] = ['tag' => 'link', 'attrs' => ['rel' => 'manifest', 'href' => '/site.webmanifest']];
        $tags[] = ['tag' => 'meta', 'attrs' => ['name' => 'theme-color', 'content' => '#112233']];
    }

    return $tags;
});
```

리스너 클래스로 구독할 때는 `getSubscribedHooks()` 에 `'type' => 'filter'` 로 등록합니다(필터는 항상 동기).

### 1. Action Hooks (액션 훅)

**목적**: 특정 시점에 부가 작업 실행

**사용 예시**:
- 이메일 발송
- 활동 로그 기록 (→ [활동 로그 시스템](../backend/activity-log.md) 참조)
- 캐시 무효화
- 알림 전송

**패턴**:

```php
// Service에서 훅 실행
HookManager::doAction('sirsoft-ecommerce.product.after_create', $product, $data);
```

### 2. Filter Hooks (필터 훅)

**목적**: 데이터 변형 및 가공

**사용 예시**:
- 가격 계산
- 데이터 포맷 변경
- 권한 확인

**패턴**:

```php
// Service에서 필터 적용
$finalPrice = HookManager::applyFilters('sirsoft-ecommerce.product.calculate_price', $basePrice, $product);
```

---

## 리스너 실패 계약 — 격리와 비격리

한 훅을 여러 확장이 구독할 때, 리스너 하나가 예외를 던지면 무엇이 남는지는 **훅마다 정해져 있습니다**. 이 절이 그 계약의
기준이고, 다른 문서는 아래 표준 문구를 그대로 옮겨 쓰고 이 절로 링크합니다.

### 표준 문구

> **격리된 훅** — 이 훅은 **리스너 단위로 격리**됩니다. 리스너 하나가 던지면 그 리스너의 기여만 빠지고, 같은 훅을 구독한 다른 확장의 기여는 그대로 남습니다. 실패는 확장 식별자·훅 이름과 함께 기록되고 코어 작업은 이어집니다.

> **격리되지 않는 훅** — 이 훅은 격리되지 않습니다. 리스너가 던지면 코어 작업도 **함께 실패**합니다 — 한쪽만 적용된 채 완료로 보이는 것이 더 나쁘기 때문입니다.

> **`after_*` 훅** — `after_*` 훅의 실패는 이미 끝난 작업의 성공 판정을 **바꾸지 않습니다**. 보낸 메일이 발송 실패로 기록되거나, 만들어진 사이트맵이 실패로 보고되는 일은 없습니다.

격리는 코어 호출부가 고릅니다. 코어는 격리할 자리에서 `HookManager::applyFiltersIsolated()`·`doActionIsolated()` 를
부르고, 그 밖의 자리는 `applyFilters()`·`doAction()` 으로 종전대로 예외를 올립니다. 필터에서 리스너가 던지면 다음
리스너는 **던진 리스너 직전까지의 값**을 받고, 모든 리스너가 던지면 원래 값이 그대로 돌아옵니다.

### 격리된 훅

| 훅 | 자리 | 던졌을 때 남는 값 | 실패 기록 위치 |
| --- | --- | --- | --- |
| `core.analytics.exclusion_rules` · `resolve_dimensions` · `after_track` | 방문 수집 | 다른 확장의 제외 판정·분류 값·알림 | 수집 진단 실패 목록 `listener_exception` |
| `core.analytics.search_engines` · `campaign_params` · `stripped_query_params` · `ua_rules` · `registered_goals` · `registered_dimensions` · `registered_exclusion_reasons` | 방문 판정표·등록부 | 다른 확장이 보탠 항목과 코어 항목 | 수집 중이면 실패 목록 `listener_exception`, 그 밖은 애플리케이션 로그 |
| `core.analytics.tracking_request_received` | 비콘 수집 API · 서버 폴백 수집 | 코어 적재와 다른 확장 (방문자 쿠키 발급 포함) | 확장 리스너는 `listener_exception`, 코어 적재 리스너는 `db_error` |
| `core.analytics.storage_tables` | 수집 진단 저장소 현황 | 다른 확장의 표와 코어 표 | 애플리케이션 로그 |
| `core.consent.registered_providers` | 동의 제공자 등록 | 다른 확장의 동의 제공자 | 애플리케이션 로그 + 에러 추적기(`report()`) |
| `core.content.filter_embed_providers` · `filter_media_source_patterns` | 본문 외부 영상·미디어 출처 | 다른 확장의 서비스·패턴과 코어 패턴 | 애플리케이션 로그 |
| `core.display_name.filter_resolved` | 표시 이름 | 다른 확장의 가공 | 애플리케이션 로그 (같은 리스너는 프로세스에 한 번) |
| `core.settings.filter_system_info_sections` | 시스템 정보 카드 | 다른 확장의 섹션 | 애플리케이션 로그 + 에러 추적기 |
| `seed.{식별자}.schedules.translations` | 업데이트 미리보기의 스케줄 정리 계산 | 다른 리스너의 번역 | 애플리케이션 로그 |
| `core.thumbnail.after_purge` | 썸네일 삭제 후 퍼지 | 다른 확장의 퍼지 | 애플리케이션 로그 |
| `core.privacy.manual_run_queued` | 개인정보 조치 직권 실행 접수 | 다른 구독자 | 애플리케이션 로그 |
| `core.settings.apply_driver_config` | 부팅 때 플러그인 드라이버 설정 적용 | 다른 플러그인의 적용과 남은 분류의 적용 | 애플리케이션 로그 |
| `core.analytics.anonymized` | 방문자 통계 소급 익명화 완료 뒤 | 익명화 실행 결과(성공 판정 그대로) | 애플리케이션 로그 |
| `core.seo.sitemap.after_regenerate` · `after_regenerate_failed` | 사이트맵 재생성 뒤 | 재생성 결과(성공·실패 판정 그대로) | 애플리케이션 로그 |
| `core.mail.after_send` · `send_failed` | 메일 발송 뒤 (알림 메일·시험 메일) | 발송 결과 | 애플리케이션 로그 |
| `core.notification.after_channel_send` · `channel_send_failed` · `after_send` | 알림 채널·수신자 발송 뒤 | 채널 발송 상태·수신자 집계·중복 방지 선점 | 애플리케이션 로그 |

애플리케이션 로그 경고와 에러 추적기 보고는 (훅·확장·리스너·예외 종류) 단위로 **프로세스에 한 번** 남습니다 — 고장 난
필터가 요청마다 스택 트레이스를 쌓지 않게 하기 위함입니다. 매 발화의 기록은 수집 진단 실패 목록처럼 전용 원장이 있는
자리에만 남습니다. 실패 문구는 `훅 · 확장 {식별자}({리스너 클래스}): 예외 문구` 형식입니다(코어 리스너는 `코어(…)`,
출처를 알 수 없으면 `출처 미상(…)`).

### 격리되지 않는 훅

| 훅 | 자리 | 리스너가 던지면 |
| --- | --- | --- |
| `core.auth.registered_credential_verifiers` | 로그인 수단 등록 | 로그인 수단 목록 조회가 함께 실패한다 — 로그인 수단이 조용히 사라져 회원이 모르는 것보다 명확한 실패가 낫다 |
| `core.identity.registered_providers` · `core.identity.purposes` | 본인인증 제공자·목적 등록 | 본인인증 제공자 조회가 함께 실패한다 — 같은 이유 |
| `core.field.filter_definitions` · `core.fields.config` | 회원 항목 정의 | 회원 항목 조회가 함께 실패한다 — 입력 칸이 조용히 빠지면 그 항목 없이 가입이 끝나 회원 데이터가 빠진 채 남는다 |
| `core.privacy.retention_handlers` | 개인정보 보유기간 핸들러 등록 | 파기 배치가 함께 실패한다 — 법정 기한이 걸린 작업이라 일부만 처리된 채 완료로 보이면 안 된다 |
| `module.{식별자}.manifest.translations` · `core.modules.installed` · `core.modules.updated` (플러그인·템플릿도 같다) | 확장 설치·갱신 | 설치·갱신이 롤백된다 |
| `core.schedule.*` · `core.user.*` 의 생성·수정 훅 · `core.settings.after_save` | 관리자 저장 | 저장이 검증 오류로 실패한다 |
| `core.auth.registering` | 가입 트랜잭션 안 | 가입 전체가 롤백된다 |
| `core.geoip.database.after_update` | GeoIP 갱신 | 갱신 작업이 실패로 끝난다 |

위 표에 없는 훅도 **기본은 격리되지 않습니다**(`doAction`·`applyFilters` 의 종전 동작). 어떤 자리가 격리되는지는 코어
시험(`ListenerIsolationCensusTest`)이 소스에서 잠급니다 — 「일관성」을 이유로 위 훅을 격리하면 시험이 실패합니다.

### 확장 개발자가 지킬 것

- **필터는 받은 값에 보태서 돌려줍니다**(가산·멱등). 리스너가 던지면 그 리스너가 값을 바꾸던 중이었더라도 변경은 체인에
  들어가지 않고 직전 값이 다음 리스너로 갑니다. 받은 값을 통째로 갈아 끼우는 필터는 앞선 확장의 기여를 지웁니다.
- **필터나 after 훅에서 예외를 던져 코어 작업을 막는 데 기대지 않습니다.** 격리된 훅에서는 더 이상 막히지 않습니다 — 그
  리스너의 기여만 빠지고 코어 작업은 이어집니다. 작업을 막아야 하면 그 목적의 훅(검증 규칙 필터·`before_*` 훅)을 씁니다.
- 격리는 던진 리스너의 **기여 손실**만 보장합니다. 그 리스너가 이미 만든 외부 부수효과(파일·외부 API 호출)는 되돌리지 않습니다.

### 알려진 한계

- `Event::listen('hook.{이름}')` 으로 직접 단 리스너(HookManager 를 거치지 않는 Laravel 이벤트 리스너)는 리스너 단위로
  쪼갤 수 없습니다 — 그 리스너들은 **한 묶음**으로 격리되어, 하나가 던지면 뒤의 직접 등록 리스너는 그 발화에서 돌지 않습니다.
  확장은 `getSubscribedHooks()` 로 구독합니다.
- 격리하지 않는 자리에서는 `sync` 큐 드라이버가 큐 구독 리스너의 예외를 호출부로 올립니다(실큐 드라이버에서는 잡 단위로
  분리됩니다). `sync` 드라이버 + 열린 DB 트랜잭션에서는 큐 구독 잡이 커밋 시점으로 밀려 격리 범위 밖에서 실행됩니다.
- 새 코어 확장점을 들이면 위 두 표와 코어 시험의 목록에 함께 넣어야 계약이 덮입니다.

---

## 훅 네이밍 규칙

### 표준 패턴

```text
[vendor-module].[entity].[action]_[timing]
```

### 타이밍 접미사

| 접미사     | 설명               |
| ---------- | ------------------ |
| `before_*` | 작업 실행 전       |
| `after_*`  | 작업 실행 후       |
| `on_*`     | 특정 이벤트 발생 시 |
| `filter_*` | 데이터 변형용 필터 |

### 예시

```text
# 생성/수정/삭제 (변경 작업)
sirsoft-ecommerce.product.before_create
sirsoft-ecommerce.product.after_create
sirsoft-ecommerce.product.after_update
sirsoft-ecommerce.product.filter_create_data

# 조회 작업
sirsoft-ecommerce.product.before_public_list
sirsoft-ecommerce.product.filter_public_list_params   # 검색 조건 배열 필터 — 쿼리 빌더가 아니다
sirsoft-ecommerce.product.after_public_list
sirsoft-ecommerce.product.filter_list_params          # 관리자 목록의 검색 조건 배열 필터
sirsoft-ecommerce.product.filter_popular_list_result  # 결과 필터
sirsoft-ecommerce.product.after_read
sirsoft-board.post.list_query_extensions              # 목록 쿼리에 조건 함수를 더한다 — §목록 쿼리 확장 훅 표준

# 이벤트/기타
sirsoft-ecommerce.order.on_payment_success
sirsoft-ecommerce.product.calculate_price

# 코어 훅
core.attachment.download
core.attachment.update
core.attachment.delete

# 이미지 썸네일 (7.2.0) — 아래 「이미지 썸네일 훅」 표 참조
core.thumbnail.filter_presets           core.thumbnail.filter_url_patterns
core.thumbnail.filter_source_providers  core.thumbnail.filter_url
core.thumbnail.filter_processors        core.thumbnail.after_purge
core.thumbnail.filter_animated_original

# 본문 미디어 공용 훅 (7.1.5) — 모든 확장(모듈·플러그인)의 편집기 본문 미디어. 마지막 인자는 ContentMediaContext
# (어느 확장·문서의 미디어인지). 확장별 첨부 훅은 본문 미디어에 발화하지 않는다. 상세: content-media.md 「공용 훅」
core.content_media.before_upload        # (UploadedFile, ctx) 저장 전
core.content_media.filter_upload_file   # (UploadedFile, ctx) → UploadedFile — 돌려준 파일은 형식·크기 판정을 다시 거친다
core.content_media.after_upload         # (행, ctx) 행 생성 뒤
core.content_media.before_delete        # (행, ctx) 행·파일 영구 삭제 직전에만 — 소프트 삭제 때는 발화하지 않는다

# 스토리지 공개 URL 훅 (Filter) — StorageInterface::url() 결과 공급/수정/차단 (공개 #100)
# 컨텍스트 6키는 아래 "스토리지·드라이버 확장 훅 페이로드" 표 참조
core.storage.filter_url

# 보존 기간 자동 파기 (7.0.7) — 운영자 일괄 삭제 훅과 별개로 발행한다.
# 운영자 삭제 훅에는 본인인증 같은 대화형 가드가 물려 있어 무인 예약이 탈 수 없고,
# 그렇다고 훅 없이 지우면 확장이 가장 큰 삭제 경로(첫 실행의 누적분)를 볼 수 없다.
# 인자는 (보존일) / (보존일, 삭제건수) — 대상을 ID 로 지목하지 않는다.
core.activity_log.before_prune          core.activity_log.after_prune
core.notification_log.before_prune      core.notification_log.after_prune
core.schedule.before_prune_history      core.schedule.after_prune_history
core.queue_job.before_prune             core.queue_job.after_prune      # 7.2.0 — 두 번째 인자가 건수 대신 결과 배열 (아래 「큐 관리 훅」)

# 개인정보 보유기간 파기 (7.1.0, privacy:process-retention) — 핸들러마다 자기 접두사로 발행한다.
# 같은 (보존일) / (보존일, 처리건수) 인자 규약이다. --dry-run 에서는 발행하지 않는다 —
# 리허설에서 리스너가 돌았다고 착각하지 않도록 실제 처리 때만 발행한다.
core.privacy.withdrawn_user.before_prune        core.privacy.withdrawn_user.after_prune
sirsoft-ecommerce.order.before_prune            sirsoft-ecommerce.order.after_prune
sirsoft-board.author_ip.before_prune            sirsoft-board.author_ip.after_prune
sirsoft-board.guest_author.before_prune         sirsoft-board.guest_author.after_prune

# 본문 첫 내부 이미지 썸네일 캐시 (Filter, 공개 #22) — 각 모델 saving 이벤트가 발행.
# 값 = 추출된 첫 내부 이미지 URL(없으면 null), 인자 = (값, 모델, 전체 후보 src 배열).
# 확장이 후보를 대체(CDN prefix 승격 등)하거나 차단(null 반환)할 수 있다.
# 특정 에디터 확장에 의존하지 않는다 — 페이로드는 일반 HTML 파싱 결과뿐이다.
sirsoft-board.post.filter_content_thumbnail
sirsoft-ecommerce.product.filter_content_thumbnail
sirsoft-page.page.filter_content_thumbnail

# 업로드 트라이어드 — 사용자 첨부 업로드 지점의 표준 3훅 패턴
# before_upload(액션) → filter_upload_file(필터: UploadedFile 을 받아 변형본을 반환.
# 저장 파일명·MIME·크기가 모두 반환 파일 기준이 된다) → after_upload(액션)
# 포맷 변환(예: jpg → webp) 시에는 바이트만 제자리 덮어쓰지 말고, 변환된 임시 파일 경로와
# 새 원본 파일명(xxx.webp)으로 UploadedFile 을 재구성해 반환할 것 — 일부 소비처는 저장
# 확장자를 원본 파일명에서 얻으므로, 이름을 갱신하지 않으면 확장자와 내용이 어긋난다.
core.attachment.filter_upload_file                      # 코어 첨부 (아바타 포함)
core.content_media.before_upload                        # 편집기 본문 미디어 — 모든 확장 공용 (7.1.5)
core.content_media.filter_upload_file                   # 편집기 본문 미디어 — 반환 파일은 정책 판정을 다시 거침 (7.1.5)
core.content_media.after_upload                         # 편집기 본문 미디어 (7.1.5)
core.template_layout_attachment.before_upload           # 레이아웃 편집기 첨부 (7.0.7)
core.template_layout_attachment.filter_upload_file      # 레이아웃 편집기 첨부 (7.0.7)
core.template_layout_attachment.after_upload            # 레이아웃 편집기 첨부 (7.0.7)
sirsoft-board.attachment.filter_upload_file             # 게시판 첨부
sirsoft-page.attachment.filter_upload_file              # 페이지 첨부
sirsoft-ecommerce.product-image.filter_upload_file      # 상품 이미지
sirsoft-ecommerce.category-image.filter_upload_file     # 카테고리 이미지
sirsoft-ecommerce.review-image.filter_upload_file       # 리뷰 이미지 (공개 #96)
sirsoft-ecommerce.claim-image.before_upload             # 클레임 첨부 (교환·반품·환불 증빙)
sirsoft-ecommerce.claim-image.filter_upload_file        # 클레임 첨부
sirsoft-ecommerce.claim-image.after_upload              # 클레임 첨부
sirsoft-ckeditor5.image.before_upload                   # 에디터 이미지
sirsoft-ckeditor5.image.filter_upload_file              # 에디터 이미지
sirsoft-ckeditor5.image.after_upload                    # 에디터 이미지

# 업로드 잔존물 회수 — 어떤 콘텐츠에서도 쓰이지 않는 에디터 이미지의 참조 판정 대상 선언 (필터)
# 자기 콘텐츠를 가진 확장이 이 훅으로 테이블/컬럼을 등록하지 않으면, 그 확장에서만 쓰이는
# 이미지가 "미참조" 로 판정돼 자동 정리 대상이 된다.
sirsoft-ckeditor5.image.filter_reference_sources        # 에디터 이미지 참조 소스

# FormRequest Validation Rules 훅 (Filter)
core.user.create_validation_rules
core.user.update_validation_rules
core.user.update_profile_validation_rules          # 본인 프로필 수정 (PUT /api/me)
core.auth.register_validation_rules                # 가입 (POST /api/auth/register). 소셜 가입 완료, SSO 동의 완료 요청도 탄다
core.auth.register_fields_validation_rules         # 가입 화면 항목 조회 (GET /api/auth/register/fields)
core.user.profile_fields_validation_rules          # 내 정보 항목 조회 (GET /api/me/fields)
core.user.complete_required_fields_validation_rules # 추가 정보 저장 (PUT /api/me/required-fields)
core.user.admin_form_fields_validation_rules       # 관리자 회원 폼 항목 조회
core.user.field_file_upload_validation_rules       # 회원 항목 파일 올리기
core.user.field_file_delete_validation_rules       # 회원 항목 파일 지우기
core.field_definition.show_validation_rules        # 회원 항목 설정 조회와 삭제
core.field_definition.store_validation_rules       # 회원 항목 추가
core.field_definition.update_validation_rules      # 회원 항목 설정 수정
core.field_definition.reorder_validation_rules     # 회원 항목 순서 변경
core.role.store_validation_rules
core.role.update_validation_rules
core.permission.store_validation_rules
core.permission.update_validation_rules
core.menu.store_validation_rules
core.menu.update_validation_rules
core.privacy.target_list_validation_rules           # 개인정보 조치 대상 명단 조회 (page · per_page)
core.settings.privacy_preview_validation_rules      # 개인정보 탭 대상 건수 미리보기 (기본 규칙 없음)
core.privacy.manual_run_validation_rules            # 개인정보 조치 직권 실행 접수·건수 확인 (skip_waiting)
core.privacy.manual_run_status_validation_rules     # 개인정보 조치 직권 실행 상태 조회 (targets · since)

# 구 이름에서 표준 이름으로 옮긴 훅 (7.0.6) — 구 이름도 함께 발행되므로 기존 구독은 유지되나,
# 새로 구독할 때는 표준 이름을 쓴다. 구 이름에 구독자가 있으면 로그에 1회 안내가 남는다.
core.plugin_settings.update_validation_rules        # 구: core.plugin_settings.update_rules
core.auth.validate_reset_token_validation_rules     # 구: core.auth.validate_reset_token_rules
core.auth.verify_password_validation_rules          # 구: core.auth.verify_password_rules
core.extension.changelog_validation_rules           # 구: core.extension.changelog_rules
core.search.index_validation_rules                  # 구: core.search.validation_rules
core.user.upload_avatar_validation_rules            # 구: core.user.upload_avatar_rules

# Layout Extension 훅
core.layout_extension.before_apply
core.layout_extension.after_apply

# 레이아웃 파일 관리 훅 (Action) — 관리자 코드 편집기에서 파일을 만들고·옮기고·지운 전후
core.layout.before_create    # doAction($templateId, $name, $content)
core.layout.after_create     # doAction($layout, $templateId, $name)  — 지워진 같은 이름을 되살린 경우도 같은 훅
core.layout.before_rename    # doAction($templateId, $name, $newName)
core.layout.after_rename     # doAction($layout, $templateId, $name, $newName)  — 같은 행(판본 이력 승계)
core.layout.before_delete    # doAction($templateId, $name)
core.layout.after_delete     # doAction($layout, $templateId, $name)  — soft delete, 행은 남는다

# 레이아웃 파일 관리 검증 훅 (Filter) — FormRequest 규칙 확장
core.layout.create_validation_rules
core.layout.rename_validation_rules
core.layout.search_validation_rules

# 드라이버 확장 훅 (Filter) — 플러그인이 새 드라이버를 등록
# 항목 3키 구조는 아래 "스토리지·드라이버 확장 훅 페이로드" 표 참조
core.settings.available_storage_drivers
core.settings.available_public_asset_drivers   # 공개 자산 직접 URL 서빙 디스크 (공개 #100)
core.settings.available_image_drivers          # 이미지 처리 엔진 (구현체는 core.thumbnail.filter_processors)
core.settings.available_cache_drivers
core.settings.available_session_drivers
core.settings.available_queue_drivers
core.settings.available_log_drivers
core.settings.available_websocket_drivers
core.settings.available_mail_drivers

# 드라이버 확장 훅 (Action) — 플러그인 드라이버 선택 시 Config 적용
core.settings.apply_driver_config

# IP 접근 제한 제외 경로 훅 (Filter) — 확장이 자기 인바운드 콜백 경로를 제외 목록에 추가
# 아래 "IP 접근 제한 제외 경로 훅 페이로드" 참조
core.security.ip_restriction_exempt_paths   # applyFilters($patterns)

# 사용자 추가 에셋 훅 (Filter) — 운영자가 확장에 덧붙인 CSS·JS 목록을 보정/추가
core.assets.custom_assets   # applyFilters($assets, $extensionType, $identifier)

# 사용자 추가 에셋 관리 훅 (Action) — 화면에서 파일을 저장/업로드/삭제한 직후
core.custom_assets.after_change   # doAction($extensionType, $identifier, $operation, $path)

# 사용자 추가 에셋 관리 검증 훅 (Filter) — 관리 API 의 FormRequest 규칙 확장
core.extension_custom_asset.read_validation_rules
core.extension_custom_asset.save_validation_rules
core.extension_custom_asset.upload_validation_rules

# SEO 렌더링 훅 (Filter)
core.seo.filter_context        # DataSource 결합 후 컨텍스트 보강 ($context 배열)
core.seo.filter_og_data         # OG 태그 분기별 hook ($og 배열) — image_width/site_name/extra 주입
core.seo.filter_twitter_data    # Twitter 카드 분기별 hook ($twitter 배열)
core.seo.filter_structured_data # JSON-LD 분기별 hook ($structuredData 배열)
core.seo.filter_meta            # 통합 hook (모든 분기 결합 후 $meta 전체)
core.seo.filter_view_data       # View 직전 ($viewData) — extraHeadTags / extraBodyEnd
#   두 번째 인자(메타)의 layoutName 은 확장 식별자를 뗀 이름, storedLayoutName 은 전체 이름(`{확장}.{레이아웃}` — 7.1.4+)

# SEO 봇 감지 훅 (Filter) — null 반환 시 라이브러리 평가로 fallthrough
core.seo.resolve_is_bot

# Sitemap 증분 인덱싱 훅 (Filter) — 리소스→sitemap 항목 가공/추가
sitemap.index.collect_for_resource   # SitemapIndexer 가 리소스 index 시 발화 — applyFilters($entries, $type, $id, $contributor)

# Sitemap 재생성 훅 (Action)
core.seo.sitemap.before_regenerate       # 재생성 시작 직전
core.seo.sitemap.after_regenerate        # 재생성 성공 후 ($meta)
core.seo.sitemap.after_regenerate_failed # 재생성 실패 시 (['status'=>'failed', 'success'=>false, ...])

# 방문자 통계 확장 기여 훅 — 페이로드는 아래 "방문자 통계 확장 기여 훅 페이로드" 표 참조
core.analytics.registered_goals          # (Filter) 모은 목표 선언 보정
core.analytics.registered_dimensions     # (Filter) 모은 분류 기준 선언 보정
core.analytics.resolve_dimensions        # (Filter) 수집 요청의 분류 값을 서버가 보탠다
core.analytics.search_engines            # (Filter) 검색엔진 표
core.analytics.campaign_params           # (Filter) 캠페인 파라미터 이름
core.analytics.stripped_query_params     # (Filter) URL 정규화 때 지울 추적 파라미터
core.analytics.ua_rules                  # (Filter) 브라우저·OS 판정 패턴
core.analytics.filter_search_keyword     # (Filter) 검색어를 기록·노출해도 되는지
core.analytics.exclusion_rules           # (Filter) 코어 판정 통과 요청을 더 뺀다
core.analytics.registered_exclusion_reasons # (Filter) 확장 제외 사유 등록
core.analytics.archive.day               # (Action, sync 필수) 하루 집계에 확장 분류 기준 행을 얹는다
core.analytics.subject_delete            # (Filter) 정보주체 삭제 — 코어와 같은 트랜잭션
core.analytics.subject_export            # (Filter) 정보주체 내보내기에 확장 데이터 병합
core.analytics.purge_all                 # (Filter) 전체 삭제 — 코어보다 먼저, 트랜잭션
core.analytics.anonymize_attributes      # (Filter) 소급 익명화가 방문 하나에 덮어쓸 값
core.analytics.csv_columns / csv_row     # (Filter) 리포트 CSV 확장 열
core.analytics.diagnostics_sections      # (Filter) 진단 응답의 확장 섹션
core.analytics.realtime_fields           # (Filter) 실시간 행의 확장 값
core.analytics.storage_tables            # (Filter) 저장소 현황에 확장 표
core.analytics.extension_purged          # (Action) 확장을 데이터까지 지우며 제거하거나 analytics:purge-extension 을 돌린 뒤 — {extension_type, extension_identifier, counts, failed}
core.analytics.labels_deleted            # (Action) 검색어 한 건 삭제 뒤 — {report, count, rows, actions, names, url_rows, url_actions, url_names, blocked, from, to} (검색어 자체는 싣지 않는다, 지운 것이 없으면 발화하지 않는다)
```

> `sitemap.index.collect_for_resource` 는 제3자 확장이 리소스 하나에 대한 sitemap 항목을 추가/보정할 때 씁니다(filter — `'type' => 'filter'` 명시 필수). `core.seo.sitemap.after_regenerate_failed` 는 재생성 잡이 실패했을 때 확장이 알림/복구를 걸 수 있는 action 훅입니다.

### 조회 결과 훅과 캐시

조회 작업도 변경 작업처럼 `before_*` / `filter_*_result` / `after_*` 세 훅을 둔다. 확장은 결과 훅으로 목록을 재정렬·변환하거나 값을 덧붙인다. 결과 훅은 **캐시와 권한 후처리의 바깥**에 있어야 한다 — 위치를 잘못 잡으면 한 사용자의 결과가 모든 방문자에게 나간다.

1. **Service 계층에서 발행한다.** 컨트롤러·Repository 에서 발행하지 않는다. Service 메서드를 관리자 화면과 함께 쓰면 사용자 맥락(`$context === 'user'`)에서만 발행해 관리자 조회 동작을 바꾸지 않는다.
2. **캐시를 읽은 뒤에 발행한다.** `remember()` 콜백 안에서 `applyFilters()` 를 부르면 처음 채운 요청의 결과(그 사용자의 권한·언어로 거른 값)가 공용 캐시에 저장된다. 캐시는 사용자와 무관한 값으로 채우고, 결과 훅은 꺼낸 값에 적용한다.
3. **사용자별 권한 후처리 뒤에 발행한다.** 열람 권한으로 거르기·시간 표시 다시 계산 같은 사용자별 처리를 먼저 하고 결과 훅을 부른다. 리스너는 이미 걸러진 목록을 받으므로 권한 필터를 다시 구현하지 않는다(리스너가 목록에 항목을 더하면 그 항목의 열람 판정은 리스너 책임이다).
4. **리스너는 같은 타입의 새 값을 돌려준다.** 컬렉션은 `map()`·`reverse()` 등으로 새 컬렉션을, 페이지네이터는 `through()`·`setCollection()` 으로 고쳐 돌려준다. 캐시에서 꺼낸 모델을 제자리에서 바꾸지 않는다 — `array` 캐시 저장소는 직렬화 없이 같은 인스턴스를 돌려주므로 같은 요청의 다음 호출이 오염된다. 캐시된 모델 컬렉션을 넘기는 Service 는 복제본을 넘긴다.
5. **페이지네이터에서 항목을 빼도 건수(`total`·`last_page`)는 그대로다.** 결과 훅은 변환·재정렬·주석 용도이고, 목록을 좁히려면 조회 쿼리 단계의 확장 지점을 쓴다.
6. **리스너는 가볍게 둔다.** 결과 훅은 요청마다 동기로 돈다. 무거운 일(외부 호출·집계)은 `after_*` 액션 훅에서 큐로 보낸다.

훅 인자는 `(값, 요청 정보 배열)` 이다. 요청 정보에는 현재 사용자(`user`, 비회원은 `null`)와 화면 언어(`locale`)가 들어 있고, 경로마다 필요한 값(게시판·필터·조회 대상 회원 등)이 더해진다. `after_*` 는 결과 훅이 돌려준 값을 받는다. 단건 조회에서 대상이 없으면 `before_*` 만 발행한다.

```php
// 올바른 예 — 캐시를 읽고, 사용자별로 거른 뒤, 복제본에 결과 훅을 적용한다
public function getMenuBoards(): Collection
{
    $context = ['user' => Auth::user(), 'locale' => app()->getLocale()];

    HookManager::doAction('sirsoft-board.board.before_menu_list', $context);

    $boards = $this->cache->remember('board_menu', fn () => $this->repository->getActiveBoardsForMenu(), $ttl, tags: ['board-menu'])
        ->filter(fn (Board $board) => PermissionHelper::check("sirsoft-board.{$board->slug}.posts.read", $context['user']))
        ->map(fn (Board $board) => clone $board)
        ->values();

    $boards = HookManager::applyFilters('sirsoft-board.board.filter_menu_list_result', $boards, $context);

    HookManager::doAction('sirsoft-board.board.after_menu_list', $boards, $context);

    return $boards;
}
```

```php
// 잘못된 예 — 콜백 안에서 거른 결과가 공용 캐시에 저장된다
$boards = $this->cache->remember('board_menu', function () {
    return HookManager::applyFilters('sirsoft-board.board.filter_menu_list_result', $this->repository->getActiveBoardsForMenu());
}, $ttl);
```

서버 훅은 어느 화면이 불렀는지 모른다. 리스너를 등록하면 같은 API 를 쓰는 모든 화면(헤더 메뉴·모바일 메뉴·검색엔진용 페이지 등)의 결과가 함께 바뀐다. 한 템플릿의 한 화면에서만 순서를 바꾸려면 레이아웃의 데이터 바인딩에서 정렬한다(예: `{{[...(boards.data ?? [])].reverse()}}`).

### 방문자 통계 확장 기여 훅 페이로드

전환·분류 기준(dimension) **선언**은 훅이 아니라 진입 클래스의 `getAnalyticsGoals()`·`getAnalyticsDimensions()`
오버라이드다 — 선언 스키마와 예시는 [analytics-extension-points.md](analytics-extension-points.md).
아래 훅은 선언 뒤의 판정·집계·개인정보·출력에 끼어드는 자리다. 판정표·등록부 필터(`search_engines`·`campaign_params`·
`stripped_query_params`·`ua_rules`·`registered_goals`·`registered_dimensions`)는 반환값이 그대로 쓰이므로 **받은 목록에
보태서** 돌려준다 — 받은 항목을 빼면 코어 항목도 판정에서 빠진다. `exclusion_rules` 와 출력·개인정보 필터(`csv_columns`·
`diagnostics_sections`·`realtime_fields`·`storage_tables`·`anonymize_attributes`)는 코어 값을 덮지 못한다. 형식이 틀린
반환은 그 항목만 버린다(선언·반환 검증). 이와 별개로 판정표·등록부·제외 규칙·분류 값·`storage_tables` 필터는 **리스너 단위로
격리**된다 — 리스너가 던지면 그 리스너의 기여만 빠지고 다른 확장의 기여는 남는다([리스너 실패 계약](#리스너-실패-계약--격리와-비격리)).

| 훅 | 값 (첫 인자) | 나머지 인자 | 반환 |
| --- | --- | --- | --- |
| `core.analytics.registered_goals` | `array<키, GoalDefinition>` | — | 같은 모양. 정의 객체가 아닌 항목은 버려지고 경고 |
| `core.analytics.registered_dimensions` | `array<원장이름, DimensionDefinition>` | — | 같은 모양 |
| `core.analytics.resolve_dimensions` | `array<분류 기준 이름, 값>` | 수집 요청 배열 | 보탠 맵 — 결과는 등록부로 다시 걸러진다 |
| `core.analytics.search_engines` | `[{name, hosts[], params[]}]` | — | 항목을 더한 목록 — 이름이 100자를 넘으면 잘려 저장된다 |
| `core.analytics.campaign_params` | `{name, source, medium}` | — | 이름을 바꾼 맵 |
| `core.analytics.stripped_query_params` | `string[]` | — | 더한 목록 |
| `core.analytics.ua_rules` | `{browsers: [[찾을값, 이름]], os: [[…]], hint_brands: {브랜드: 이름}}` | — | 판정은 앞에서부터 — 인앱 브라우저는 앞에 끼운다. 이름이 50자를 넘으면 잘려 저장된다 |
| `core.analytics.filter_search_keyword` | `bool` (코어 금지어 판정 결과) | 검색어, 노출 금지어 목록 | `bool` — 결론이 최종이다. 금지어에 걸린 검색어를 `true` 로 되살릴 수도 있다(그 책임은 확장에 있다) |
| `core.analytics.exclusion_rules` | `null` | 수집 요청 배열 | 제외할 때 `'{식별자}:{사유}'`, 아니면 그대로 |
| `core.analytics.registered_exclusion_reasons` | `[]` | — | `'{식별자}:{사유}' => 이름` 을 더한 맵. 등록하지 않은 사유로는 제외되지 않는다 |
| `core.analytics.subject_delete` | `[]` | 찾을 기준(마스킹·해시 반영), 방문 ID 목록, 시작일, 종료일(`Y-m-d`, 운영자가 기간을 고르지 않으면 `null` = 전 기간) | `{식별자: 지운 건수}` — 던지면 코어 삭제도 롤백. 방문 ID 로 묶이지 않는 표는 기간 안의 것만 지운다 |
| `core.analytics.subject_export` | `[]` | 찾을 기준, 방문 ID 목록, 시작일, 종료일(삭제와 같음) | `{식별자: 내용}` |
| `core.analytics.purge_all` | `[]` | — | `{식별자: 지운 건수}` — 던지면 코어 삭제 전에 멈춤 |
| `core.analytics.anonymize_attributes` | 덮어쓸 속성 배열 | 방문 모델, `{mask_octets, hash}` | 보탠 배열 — 코어가 정한 키는 되돌려지지 않는다 |
| `core.analytics.csv_columns` | `[]` | 집계 이름(코어 리포트 또는 `ext:` 분류 기준), 리포트 이름 | `{헤더: extra 키}` — 코어 열 이름은 받지 않는다 |
| `core.analytics.csv_row` | 한 줄 배열 | 화면용 행, 집계 이름 | 같은 길이의 배열 |
| `core.analytics.diagnostics_sections` | `[]` | 설정 | `{식별자: 섹션 배열}` → 응답 `extensions` |
| `core.analytics.realtime_fields` | `[]` | 방문 모델 | `{식별자: 값}` → 행의 `extensions` |
| `core.analytics.storage_tables` | `[]` | — | 표 이름 목록(영소문자·숫자·밑줄) |

`core.analytics.archive.day` 는 액션이며 인자는 `{date, collector, is_final, run_type}` 이다. `date` 는 사이트
시간대(관리자 환경설정) 기준 날짜다 — 앱 시간대(UTC)가 아니다.
`collector->addDimensionRow('ext:{식별자}:{키}', 라벨, 방문자유형, 지표)` 로 행을 얹는다 — 집계가
「지우고 넣기」라 확장이 집계 표에 직접 쓰면 다음 집계가 지운다. 이 훅은 반드시 `'sync' => true` 로
구독한다(아래 판정표).

### 본문 콘텐츠 규칙 확장 훅 (7.1.5)

| 훅 | 타입 | 받는 값 → 돌려줄 값 |
| --- | --- | --- |
| `core.content.filter_embed_providers` | filter | `array $providers`(처음 `[]`) → 외부 영상 서비스 항목 목록. 항목에 `extension`(확장 식별자) 필수, 검증 실패 항목은 버린다. 운영자가 「본문 콘텐츠」 탭에서 켜야 쓰인다 |
| `core.content.filter_media_source_patterns` | filter | `array $patterns`(구분자 없는 정규식 — 확장이 등록한 서빙 라우트에서 만든 패턴) → 목록. 본문 `<video>`·`<audio>`·`<source>` 의 `src`·`poster` 가 맞아야 남는 서빙 주소를 더한다(기본 패턴 없음) |

항목 형식·서빙 주소 패턴 생성 규칙·예시는 [본문 미디어 업로드 계약 — 본문 콘텐츠 규칙](content-media.md#본문-콘텐츠-규칙-코어-설정-content-g7corecontentpolicy)을 보세요.
본문 미디어 업로드·영구 삭제 훅(`core.content_media.*`)의 인자·발화 시점은 [본문 미디어 업로드 계약 — 공용 훅](content-media.md#공용-훅-corecontent_media)에 있습니다.

### 스토리지·드라이버 확장 훅 페이로드

#### `core.storage.filter_url`

`StorageInterface::url()` 의 결과를 공급·수정·차단합니다. 첫 인자는 생성된 URL(`?string`)이며, **디스크 종류와 무관하게 항상 발화**합니다 — 직접 URL 을 만들 수 없어 `null` 인 경우에도 발화하므로 확장이 서명 URL 등을 공급할 수 있습니다. 반환이 문자열이 아니거나 빈 문자열/공백이면 호출측이 스트리밍으로 폴백합니다.

두 번째 인자는 컨텍스트 배열입니다.

| 키 | 타입 | 값 |
| --- | --- | --- |
| `scope` | string | `core` / `module` / `plugin` — 호출한 드라이버 종류 |
| `identifier` | ?string | 확장 식별자 (`sirsoft-ecommerce` 등). 코어 드라이버는 `null` |
| `disk` | string | 대상 디스크명 |
| `category` | string | 스토리지 카테고리 (`images`, `settings` 등) |
| `path` | string | 카테고리 하위 상대 경로 |
| `full_path` | string | 디스크 루트 기준 전체 경로 — `Storage::temporaryUrl()` 등에 그대로 사용 가능 |

#### `core.settings.available_{category}_drivers`

플러그인이 드라이버/디스크 선택지를 카탈로그에 추가합니다. 첫 인자인 드라이버 배열에 다음 구조의 항목을 append 합니다.

| 키 | 타입 | 값 |
| --- | --- | --- |
| `id` | string | 드라이버/디스크 식별자 — 저장값이자 config 조회 키 |
| `label` | array | 로케일별 표시 라벨 (예: `['ko' => 'CDN', 'en' => 'CDN']`) |
| `provider` | string | 공급 플러그인 식별자 — 비활성화 시 "사용 중 드라이버" 경고 판정에 사용 (코어 기본 항목에는 없음) |

`core.settings.available_public_asset_drivers` 로 등록하는 디스크는 플러그인 ServiceProvider 에서 `filesystems.disks.{id}` 정의가 함께 있어야 하며, 그 정의에 `url` 키가 있어야 직접 URL 이 생성됩니다(없으면 스트리밍 폴백). 플러그인이 비활성화되어 디스크 정의가 사라지면 저장값은 보존된 채 스트리밍으로 자동 폴백합니다.

#### `core.security.ip_restriction_exempt_paths`

운영자가 켠 **IP 접근 제한**(환경설정 > 보안)이 확장의 인바운드 콜백을 끊지 않도록, 확장이 자기 콜백 경로를 제외 목록에 추가합니다. 첫 인자는 URI 패턴 문자열 배열이며 같은 모양의 문자열을 append 합니다.

| 항목 | 값 |
| --- | --- |
| 패턴 문법 | `Str::is()` 글롭 — `*` 는 `/` 를 포함해 무엇이든 맞습니다 (예: `plugins/my-pay/notify/*`) |
| 기준 경로 | 앞뒤 `/` 를 뗀 요청 경로 (`$request->path()` 와 같은 모양) |
| 적용 시점 | 규칙 판정 **이전**. 제외에 걸리면 그 요청은 규칙을 보지 않고 통과합니다 |
| 적용 한계 | **관리자 영역은 이 훅으로 열 수 없습니다** — 관리자 화면·관리자 API·관리자 로그인 API 는 제외 판정 자체를 건너뜁니다 |

코어는 관례적인 콜백 경로(`plugins/*/payment/*`, `plugins/*/webhook`, `plugins/*/webhooks`, `api/plugins/*/webhook*`, `plugins/*/plugin/*/callback`)를 이미 제외하므로, 그 관례를 따르는 확장은 훅을 구독하지 않아도 됩니다. 관례 밖 경로로 외부 통보를 받는 확장만 등록하면 됩니다 — 등록하지 않으면 운영자가 `plugins/*` 류 규칙을 넣는 순간 결제 승인·입금 통보가 403 으로 끊기고, 실패는 상대편 재시도 로그에만 남습니다.

```php
public static function getSubscribedHooks(): array
{
    return [
        'core.security.ip_restriction_exempt_paths' => [
            'method' => 'exemptCallbacks',
            'priority' => 10,
        ],
    ];
}

/**
 * 이 플러그인이 외부에서 통보받는 경로를 IP 제한 제외 목록에 더합니다.
 *
 * @param  array<int, string>  $patterns  현재 제외 패턴 목록
 * @return array<int, string> 패턴 목록
 */
public static function exemptCallbacks(array $patterns): array
{
    $patterns[] = 'pay/my-gateway/notify';
    $patterns[] = 'pay/my-gateway/notify/*';

    return $patterns;
}
```

#### `sirsoft-ckeditor5.image.filter_reference_sources`

에디터 업로드 이미지가 "어디선가 쓰이고 있는지" 판정할 때 훑을 테이블/컬럼 목록을 확장합니다. 첫 인자인 소스 배열에 다음 구조의 항목을 append 합니다.

| 키 | 타입 | 값 |
| --- | --- | --- |
| `table` | string | 테이블명 — **프리픽스 제외 원시 이름** (`board_posts`) |
| `columns` | list\<string\> | 본문이 담긴 컬럼명 목록 (`['content']`) |

자기 콘텐츠에 에디터를 노출하는 확장은 이 훅을 반드시 구독해야 합니다. 등록하지 않으면 그 확장에서만 쓰이는 이미지가 "미참조" 로 판정돼 자동 정리 대상이 됩니다.

리스너는 테이블명 문자열만 덧붙이고 DB 에 접근하지 않습니다 — 실재 검증(테이블·컬럼 존재)과 조회는 플러그인이 수행하며, 존재하지 않는 선언은 경고만 남기고 건너뜁니다(한 확장의 잘못된 선언이 판정 전체를 멈추지 않습니다).

로그 사본 테이블(발송 이력·신고 스냅샷 등)은 등록하지 않습니다. 이들은 자체 보존기간으로 삭제되므로 참조 소스로 삼으면 "로그가 지워지는 순간 이미지가 고아가 되는" 역전이 생깁니다.

```php
public static function getSubscribedHooks(): array
{
    return [
        'sirsoft-ckeditor5.image.filter_reference_sources' => [
            'method' => 'addSources',
            'priority' => 10,
            'type' => 'filter',
        ],
    ];
}

public function addSources(array $sources): array
{
    $sources[] = ['table' => 'my_documents', 'columns' => ['body']];

    return $sources;
}
```

---

## 리스너 구현

### HookListenerInterface 사용

`getHookListeners()` 에 적은 클래스가 없거나 `HookListenerInterface` 를 구현하지 않으면 그 리스너는 등록되지 않고 경고 로그가 남는다. 7.1.3 부터는 리스너 일부가 실패한 확장을 훅 캐시(`bootstrap/cache/hooks.php`)에 넣지 않으므로(고친 뒤 다음 요청에서 다시 스캔), 캐시 생성 결과의 생명주기 경고에도 실린다. 확장 파일만 교체했을 때 훅 캐시가 다시 만들어지는 조건은 [확장 업데이트 시스템 — 파일만 교체했을 때](extension-update-system.md#파일만-교체했을-때-업데이트-명령-없이)를 본다.

```php
<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProductCacheInvalidationListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록 반환
     *
     * @return array
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // Action 훅: type 생략 시 기본값 'action'
            'sirsoft-ecommerce.product.after_create' => ['method' => 'handleProductChange', 'priority' => 10],
            'sirsoft-ecommerce.product.after_update' => ['method' => 'handleProductChange', 'priority' => 10],
            'sirsoft-ecommerce.product.after_delete' => ['method' => 'handleProductChange', 'priority' => 10],
        ];
    }

    /**
     * 상품 변경 시 캐시 무효화
     *
     * @param mixed ...$args
     * @return void
     */
    public function handleProductChange(...$args): void
    {
        // CacheInterface 를 컨테이너에서 lazy resolve (모듈 리스너면 ModuleCacheDriver)
        $cache = app(\App\Contracts\Extension\CacheInterface::class);

        // 모든 상품 목록 캐시 삭제
        $cache->forget('products.all');
        $cache->forget('products.active');

        // 특정 상품 캐시 삭제
        if (isset($args[0]->id)) {
            $cache->forget("product.{$args[0]->id}");
        }

        Log::info('상품 캐시가 무효화되었습니다.', [
            'product_id' => $args[0]->id ?? null,
        ]);
    }
}
```

### Listener 데이터 접근 규정

Listener 는 thin orchestrator 로 동작하며 영속/도메인 책임은 Service / Repository 가 갖는다. 다음 패턴은 자동 검증이 차단한다.

| ❌ 금지 | ✅ 올바른 사용 |
|--------|---------------|
| `Model::query()->where(...)->get()` | `$this->modelRepository->findByXxx()` 위임 |
| `Model::find($id)`, `Model::create($data)` | Repository 의 `findById/create` 메서드 |
| `DB::table('xxx')->update(...)` | Repository 의 도메인 의도 메서드 (`recalculateXxxCount`, `anonymizeUser` 등) |
| `$row->save()`, `$row->saveQuietly()`, `$row->delete()` | Repository 의 `update/save/delete` |
| 생성자에 구체 Repository 클래스 (`UserRepository $r`) | Repository Interface (`UserRepositoryInterface $r`) |
| `request()->input(...)`, `$_POST` | Service 가 검증 후 도메인 객체로 전달 — Listener 는 받기만 |
| Filter 훅 `'method' => '...'` 만 (`type` 누락) | `'type' => 'filter'` 명시 (반환값 무시 회귀 차단) |

#### Service-Repository 위임 패턴 예시 — 카운트 동기화

```php
class BoardCommentsCountSyncListener implements HookListenerInterface
{
    public function __construct(
        protected BoardRepositoryInterface $boardRepository,
    ) {}

    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-board.comment.after_create' => ['method' => 'syncCommentsCount', 'priority' => 10, 'sync' => true],
            'sirsoft-board.comment.after_delete' => ['method' => 'syncCommentsCount', 'priority' => 10, 'sync' => true],
        ];
    }

    public function syncCommentsCount(Comment $comment, string $slug): void
    {
        // ❌ 금지: DB::table('board_comments')->where(...)->count() + DB::table('boards')->update(...)
        // ✅ 위임: 카운트 재계산은 Repository 의 단일 진입점
        $this->boardRepository->recalculateCommentsCount((int) $comment->board_id);
    }
}
```

#### Bulk lookup 패턴 — `findByIdsKeyed`

ActivityLogListener 등에서 ID 목록으로 모델을 일괄 조회 후 ID 키 맵으로 사용하는 패턴은 Repository 의 `findByIdsKeyed(array $ids): Collection` 으로 캡슐화한다.

```php
// ❌ 금지
$products = Product::whereIn('id', $ids)->get()->keyBy('id');

// ✅ 위임
$products = $this->productRepository->findByIdsKeyed($ids);
```

#### 면제 (allowlist)

다음과 같은 의도된 예외는 인라인 주석으로 명시한다 (자동 검증이 해당 라인을 건너뜀).

```php
// audit:allow listener-direct-db-facade reason: 동적 modelClass dispatch (description resolver 의 unified ID→name 변환)
$entity = $modelClass::find($id);
```

면제는 *실제로 Repository 추상화가 부적절한* 경우에만 (예: 동적 `$modelClass::find` dispatcher, boot 컨텍스트 정적 메서드) 사용하며, reason 을 반드시 작성한다.

#### 명시 등록 패턴 (HookListenerInterface 면제)

대부분의 Listener 는 `HookListenerInterface` 구현 + auto-discovery 로 등록되지만, ServiceProvider 가 직접 `HookManager::addAction/addFilter` 로 등록하는 명시 등록 패턴 (예: LanguagePack 라이프사이클 listeners) 은 인터페이스 미구현이 합법이다. 이 경우 클래스 선언 직전에 다음 면제를 추가:

```php
// audit:allow listener-must-implement-hooklistenerinterface reason: ServiceProvider 가 HookManager::addAction 으로 직접 등록하는 명시 등록 패턴
class SyncDatabaseTranslations
{
    public function __construct(
        private readonly LanguagePackTranslationRepositoryInterface $translationRepository,
    ) {}

    public function handleActivated(LanguagePack $pack): void
    {
        // Service / Repository 위임만 수행
        $audit = DB::transaction(fn () => $this->translationRepository->applySeedFromPack($pack, $seedBundle));
    }
}
```

---

## 큐 자동 실행

Action 훅 리스너는 환경설정의 **큐 드라이버** 설정에 따라 자동으로 동기/비동기 실행됩니다. 리스너 개발자가 별도로 설정할 필요 없습니다 — 큐 실행 조건(큐 이름·재시도·제한 시간 등)을 바꿔야 할 때만 아래 [큐 옵션](#큐-옵션--등록-큐만-허용폴백timeout-클램프)을 선언합니다.

### 큐 드라이버별 동작

| 큐 드라이버 | 리스너 실행 방식 | 큐 워커 필요 |
|------------|-----------------|-------------|
| `sync` | 즉시 실행 (동기) | 불필요 |
| `database` | jobs 테이블 저장 → 워커 처리 | 필요 — 환경설정 → 드라이버 → 「큐 워커」에 등록한 연결·큐마다 `php artisan queue:work {연결} --queue={큐,…}` (화면이 명령을 보여 준다) |
| `redis` | Redis 큐 저장 → 워커 처리 | 필요 — 위와 같음 |
| 커스텀 (플러그인 추가) | 해당 드라이버 큐 → 워커 처리 | 필요 |

> **Filter 훅**은 반환값 체인이므로 **항상 동기 실행**됩니다 (큐 드라이버 무관).

### 동기 실행 강제 (opt-out)

리스너가 반드시 HTTP 요청 스레드에서 동기 실행되어야 하는 경우, `'sync' => true`를 선언합니다.

```php
public static function getSubscribedHooks(): array
{
    return [
        'core.user.after_create' => [
            'method' => 'handleUserCreated',
            'priority' => 10,
            'sync' => true,  // 큐 드라이버 무관하게 항상 즉시 실행
        ],
    ];
}
```

#### 호출자 트랜잭션 안에서 끝나야 하는 처리는 `sync` 가 필수다

기본값(큐 래핑)은 `DispatchHookListenerJob` 의 `afterCommit` 정책을 탄다. 즉 **호출자 트랜잭션이 커밋된 뒤에** 실행된다 — 큐 드라이버가 `sync` 여도 마찬가지다(같은 요청 안에서, 커밋 이후에 실행된다).

따라서 훅 안에서 실패했을 때 **호출자의 작업을 되돌려야 하는 처리**는 기본값으로 두면 안 된다. 되돌릴 대상이 이미 커밋된 뒤라 예외를 던져도 롤백되지 않고, 호출자는 오류 응답을 받는데 데이터는 남는다.

| 판정 | 예 |
|------|-----|
| `sync` 필수 | 쿠폰 차감·복원, 적립금 차감·복원 등 실패 시 호출자 트랜잭션을 되돌려야 하는 처리 · 호출자가 넘긴 객체에 값을 채워 돌려받는 처리(방문자 통계 `core.analytics.archive.day` 의 수집기 — 큐로 가면 사본에 채워져 집계에 돌아오지 않는다) · 다음 요청의 판정에 바로 쓰이는 보안 카운터(로그인 실패 횟수·계정 잠금과 성공 시 초기화 — 큐로 가면 워커가 없거나 밀린 동안 실패가 세지지 않아 잠금이 걸리지 않는다) |
| `sync` 필수 | 요청 안 메모리(싱글톤·scoped 서비스의 속성, static 캐시) 비우기 — 큐로 가면 워커 프로세스의 사본만 비우고 웹 요청은 옛 값을 계속 쓴다 |
| `sync` 필수 | 공유 캐시 무효화(검색엔진용 화면 캐시·카테고리 트리 같은 여러 화면이 읽는 캐시) — 큐로 가면 워커가 돌 때까지, 워커가 없으면 TTL 이 끝날 때까지 옛 화면이 보인다. 본문은 `DB::afterCommit(fn () => ...)` 으로 감싸 트랜잭션 안에서 발화해도 커밋 뒤에 비운다(커밋 전에 비우면 다른 요청이 옛 데이터로 다시 채운다). 무거운 다시 그리기·대량 재색인은 별도 큐 리스너로 나눈다 |
| `sync` 필수 | 같은 응답·바로 다시 연 화면에 보이는 파생 데이터 갱신(상품 총재고·옵션 그룹, 가입 직후 배정값, 저장한 동의값) |
| `sync` 필수 | `before_*` 훅에서 삭제 전 데이터 정리 — 큐로 가면 커밋 뒤에 돌아 외래키가 이미 값을 지운 상태에서 정리 대상을 찾지 못하고, 실패해도 삭제를 되돌리지 못한다 |
| `sync` 필수 | 같은 발송·처리 사이클의 문맥을 잇는 리스너(발송 로그 기록과 그 로그에 외부 발송 건을 잇는 리스너) — 큐로 가면 요청 단위 문맥이 작업 경계에서 사라지고, 가리기 전 본문이 큐 인자로 남는다 |
| `sync` 필수 | 저장 트랜잭션 안 훅(`sirsoft-board.post.before_create_commit`·`before_update_commit`, `sirsoft-ecommerce.product.before_create_commit`·`before_update_commit`) — 큐로 가면 커밋 뒤에 돌아 같은 트랜잭션에 저장할 수 없고 실패해도 저장을 되돌리지 못한다 |
| 기본값(큐) 유지 | 활동 로그, 알림 발송, 통계 갱신 등 실패해도 호출자를 되돌리지 않는 후속 처리 |

큐로 도는 리스너는 **발행 시점의 페이로드로 처리**한다. 작업은 워커가 돌 때(워커가 1분마다 돌면 최대 1분 뒤) 실행되므로, 그 사이 대상이 지워지거나 다시 고쳐질 수 있다. 넘겨받은 ID 로 DB 를 다시 읽어 기록하면 지워진 대상은 조용히 빠지고, 남은 대상은 나중 상태가 섞인다. 모델 인자는 코어가 속성 스냅숏을 함께 실어 지워져도 복원하지만, ID 목록은 그렇지 않다 — 일괄 처리 훅은 변경 전 값(스냅숏)을 인자로 넘기고 리스너는 그것으로 기록한다.

선언만으로는 검증되지 않는다 — 회귀 테스트는 리스너를 손으로 `addAction` 하지 말고 실제 등록 경로(`HookListenerRegistrar::register()`)를 태운 뒤, **호출자 트랜잭션 안에서 반영되는지**와 **예외가 호출자를 롤백시키는지**를 단언한다. 손으로 등록하면 프로덕션이 쓰지 않는 경로를 검증하게 되어, 커밋 이후 실행 문제를 그대로 통과시킨다.

#### 저장 트랜잭션 안 훅

게시글·상품 저장에는 트랜잭션 **안**에서 도는 훅이 있다(7.1.5+). 기존 `after_create`·`after_update` 는 커밋 뒤 그대로다.

| 훅 | 위치 | 인자 |
| --- | --- | --- |
| `sirsoft-board.post.before_create_commit` | 글 생성 — 첨부 연결 뒤, 커밋 앞 | `(Post $post, string $slug, array $data, array $options)` |
| `sirsoft-board.post.before_update_commit` | 글 수정 — 첨부 연결 뒤, 커밋 앞 | `(Post $post, string $slug, array $data, array $snapshot)` |
| `sirsoft-ecommerce.product.before_create_commit` | 상품 생성 — 트랜잭션 안 마지막 저장 뒤 | `(Product $product, array $data)` |
| `sirsoft-ecommerce.product.before_update_commit` | 상품 수정 — 트랜잭션 안 마지막 저장 뒤 | `(Product $product, array $data, array $snapshot)` |

- 확장이 글·상품 ID 가 정해진 뒤 같은 트랜잭션에서 자기 데이터를 저장하는 자리다. 리스너는 `'sync' => true` 로 구독한다 — 아니면
  큐 래핑 + `afterCommit` 이라 커밋 뒤에 돈다.
- 리스너의 예외는 저장 전체를 되돌린다. 오류 응답이 사용자에게 간다.
- 커밋 전이라 외부 호출·메일·알림을 보내지 않는다(롤백돼도 되돌릴 수 없다). 그런 일은 `after_*` 에서 한다.
- 파일을 옮기거나 지우면 `StorageTransaction`([저장소 드라이버 — 트랜잭션 파일 보상](storage-driver.md#트랜잭션-파일-보상-storagetransaction-715))
  을 쓴다 — 롤백되면 파일도 제자리로 돌아간다.

### getSubscribedHooks() 옵션 요약

| 옵션 | 타입 | 기본값 | 설명 |
|------|------|--------|------|
| `method` | string | `'handle'` | 실행할 메서드명 |
| `priority` | int | `10` | 실행 우선순위 (낮을수록 먼저) |
| `type` | string | `'action'` | `'action'` 또는 `'filter'` |
| `sync` | bool | `false` | `true`: 큐 드라이버 무관하게 동기 실행 |
| `queue` | array | `[]` | 큐로 도는 Action 의 실행 옵션(아래 10개 키). Filter·`sync: true` 와 함께 쓰면 무시하고 경고한다 |

#### 큐 옵션 키 (`'queue' => [...]`)

라라벨 큐 리스너와 같은 10개 키다. 적지 않은 키는 종전 기본값(재시도 3·제한 시간 없음·커밋 후 실행·기본 연결/큐)을 쓴다. 허용 범위를 벗어난 키는 **그 키만** 버리고 경고 로그를 남긴다(다른 키는 살린다).

| 키 | 허용 값 | 설명 |
| --- | --- | --- |
| `connection` | 64자 이하 문자열 | 큐 연결. **운영자가 등록한 연결만** 쓴다 — 미등록이면 기본 연결 + 경고 |
| `queue` | `[A-Za-z0-9_.:-]` 1~64자 | 큐 이름. **등록된 큐만** 쓴다 — 미등록이면 그 연결의 기본 큐 + 경고 |
| `delay` | 0 이상 정수(초) | 처음 실행까지 지연 |
| `after_commit` | bool | `false` 면 호출자 트랜잭션 커밋을 기다리지 않는다(기본 `true`). 호출자가 롤백하면 결과가 드라이버마다 다르다 — database 큐는 잡이 같은 트랜잭션에 적재돼 함께 사라지고(실행 안 됨), redis 큐는 이미 넣은 잡이 남아 실행되며, sync 는 롤백 전에 이미 실행됐다 |
| `tries` | 1~25 정수 | 최대 시도 횟수(0=무제한은 허용하지 않는다) |
| `timeout` | 1 이상 정수(초) | 제한 시간. 연결의 `retry_after` 이상이면 줄인다(아래) |
| `backoff` | 0 이상 정수 또는 그 목록 | 재시도 간격 |
| `retry_until` | 1 이상 정수(초) | 디스패치 시점부터 이 시간까지 재시도(있으면 `tries` 는 무시된다 — 라라벨 규칙) |
| `max_exceptions` | 1 이상 정수 | 이 횟수만큼 예외가 나면 실패(재예약·release 는 세지 않는다) |
| `fail_on_timeout` | bool | 제한 시간 초과를 재시도 없이 실패로 |

```php
public static function getSubscribedHooks(): array
{
    return [
        'sirsoft-board.post.after_create' => [
            'method' => 'handlePostCreated',
            'queue' => ['queue' => 'notifications', 'tries' => 5, 'timeout' => 60, 'backoff' => [10, 60]],
        ],
    ];
}
```

동적 구독(`HookListenerRegistrar::registerDynamicAction()`)은 마지막 인자 `queueOptions` 로 같은 배열을 넘긴다.

### 큐 옵션 — 등록 큐만 허용·폴백·timeout 클램프

- **등록 큐만 허용** — 큐·연결 이름은 자유지만 실제로 쓰이는 것은 운영자가 환경설정 → 드라이버 → 「큐 워커」에 등록한 것뿐이다. 아무 워커도 보지 않는 큐에 잡을 쌓아 두면 그 일은 영영 실행되지 않기 때문이다. 미등록이면 기본값으로 보내고 경고를 남긴다(같은 경고는 1시간에 한 번). 보낸 횟수와 마지막 사례(리스너·가리킨 연결·큐)는 「큐 워커」 구역에 경고 안내로 뜨고(마지막 발생 뒤 24시간 보관), 상태 API `placement.fallback` 에도 실린다.
- **timeout 클램프** — `timeout` 이 해석된 연결의 `retry_after` 이상이면 `retry_after − 10` 초로 줄여 보내고 경고한다. 그대로 두면 실행이 끝나기 전에 다른 워커가 같은 잡을 다시 집어 같은 일을 두 번 한다. 화면에 「제한 시간 조정 n건」이 뜬다. 정말 오래 도는 일은 긴 작업 연결(`database-long`·`redis-long`, `retry_after` 3900초)과 `long` 큐를 쓰라고 운영자에게 안내한다.
- **다시 실행 요청** — 리스너가 「다른 사본이 같은 일을 처리 중이라 지금은 끝낼 수 없다」면 `App\Exceptions\RetryHookListenerLaterException($delaySeconds)` 를 던진다. 큐 잡이면 그 시간 뒤로 되돌리고(실패가 아니다 — 시도 횟수 1을 쓴다), sync 드라이버면 경고만 남긴다.
- **이벤트 ID** — 리스너 잡마다 디스패치 때 uuid 가 붙고 재시도·재예약된 사본도 같은 값이다. 실행 중에 `App\Extension\HookContextCapture::eventId()` 로 읽어 「이 사건에서 이미 한 일」을 가려낸다(알림 수신자별 중복 방지가 이 값을 쓴다). 큐를 거치지 않는 동기 실행에서는 null 이다.
- **큐 안에서 또 잡을 띄우는 리스너** — SEO 캐시 리스너처럼 큐 잡 안에서 다시 잡(사이트맵 생성 등)을 디스패치하면 큐를 두 번 거친다. 지연이 문제면 `'queue'` 옵션으로 첫 잡의 큐·지연을 조정한다.

### 내부 구현

`HookListenerRegistrar`가 리스너 등록 시 큐/동기 분기를 처리합니다:

- Action + `sync: false` (기본) → `DispatchHookListenerJob`으로 래핑하여 `dispatch()` — `'queue'` 옵션이 있으면 디스패치 직전에 `ListenerQueueOptions::apply()` 가 잡 프로퍼티(연결·큐·tries·timeout 등)를 채운다. 라라벨은 이 값을 디스패치 시점에 payload 로 굳히므로 재시도 중 설정이 바뀌어도 그 잡은 처음 값을 유지한다. 옵션이 없으면 종전과 같은 payload 다
- Action + `sync: true` → 기존 방식 동기 실행
- Filter → 항상 동기 실행

`DispatchHookListenerJob`은 리스너 클래스명과 메서드명을 직렬화하고, 큐 워커에서 DI 컨테이너로 리스너를 재생성하여 호출합니다.

리스너 클래스는 훅이 발화할 때 지연 로딩합니다. 확장 업데이트가 리스너 클래스를 지우면, 업데이트를 실행한 프로세스에는 부팅 때 등록한 옛 구독이 남아 있습니다 — 그 구독은 클래스가 없으면 **건너뛰고**(필터는 값을 그대로 넘김, 큐 액션은 싣지 않음) WARNING 을 한 번 남깁니다. 다음 프로세스는 새 판의 구독으로 부팅합니다. 그래서 리스너를 지우는 판으로 업데이트해도 업데이트 완료 훅에서 실패하지 않습니다.

### 사용자 컨텍스트 자동 복원

큐 워커는 별도 프로세스이므로 `Auth::user()`, `request()->ip()`, `App::getLocale()` 등이 모두 리셋됩니다. 이를 보완하기 위해 `HookContextCapture`가 디스패치 시점에 다음 항목을 자동 캡처하고, 워커에서 복원합니다:

| 항목 | 캡처 출처 | 복원 효과 |
| ---- | --------- | --------- |
| `user_id` | `Auth::id()` | 워커에서 `Auth::user()` 사용 가능 (활동로그 actor 정상 기록) |
| `ip_address` | `request()->ip()` | 워커에서 `request()->ip()` 사용 가능 |
| `user_agent` | `request()->userAgent()` | 워커에서 `request()->userAgent()` 사용 가능 |
| `locale` | `App::getLocale()` | 워커에서 다국어 메시지가 원래 요청 로케일로 발송됨 |
| `path` | `request()->path()` | `ResolvesActivityLogType`이 워커에서 정상 동작 |

리스너 코드는 변경 불필요 — 평소처럼 `Auth::user()`, `request()->ip()` 호출하면 됩니다.

컨텍스트에 `user_id` 가 없으면(비회원·시스템 작업) 복원은 인증 사용자를 비웁니다. 상주 워커(`queue:work`)는 컨테이너를 작업 사이에 재사용하므로, 확장이 자기 큐 작업에서 컨텍스트를 복원할 때는 작업이 끝나면 되돌려야 합니다 — 남기면 같은 워커가 이어서 처리한 다른 사람의 작업이 그 사용자로 기록되거나 그 사용자의 권한으로 돕니다.

```php
// 복원한 채 콜백을 실행하고, 끝나면(예외여도) 작업 전 상태로 되돌린다
HookContextCapture::within($export->context, fn () => $this->run($export));

// 또는 짝으로
$snapshot = HookContextCapture::snapshot();
try {
    HookContextCapture::restore($context);
    // ...
} finally {
    HookContextCapture::revert($snapshot);
}
```

`revert()` 는 코어 항목(요청·인증 사용자·로케일·진입점·이벤트 ID)만 되돌립니다. 확장이 `hook.context.restore` 에서 따로 바꾼 상태나 직접 바인딩한 값(예: 보는 사람 시간대 `user_timezone`)은 그 확장이 되돌립니다. 워커는 작업을 집을 때마다 사용자 없음·콘솔 요청·기본 로케일로 한 번 더 돌립니다(`sync` 연결 제외).

#### 확장 컨텍스트 추가 (플러그인)

플러그인이 `tenant_id`, `trace_id` 등 추가 컨텍스트를 캡처/복원하려면 코어 수정 없이 훅으로 확장 가능:

```php
// 캡처 시 키 추가
HookManager::addFilter('hook.context.capture', function (array $context) {
    $context['tenant_id'] = app('tenant')->id;
    return $context;
});

// 복원 시 처리
HookManager::addAction('hook.context.restore', function (array $context) {
    if (! empty($context['tenant_id'])) {
        app('tenant')->setId($context['tenant_id']);
    }
});
```

### 큐 리스너가 받는 인자

큐 리스너는 별도 프로세스라 훅 인자를 `HookArgumentSerializer` 가 표식을 붙여 싣고, 워커가 되살립니다. 아래 다섯 가지와 스칼라·배열(안쪽도 재귀)만 그대로 받습니다.

| 인자 | 표식 | 워커에서 받는 값 |
|------|------|------------------|
| Eloquent 모델 | `__hook_model__` | 클래스 + PK 로 DB 다시 조회(소프트 삭제 포함). 하드 삭제된 행은 디스패치 시점 속성 스냅샷으로 만든 메모리 모델(`exists=false`) |
| 컬렉션 | `__hook_collection__` | 같은 요소의 컬렉션(요소도 재귀) |
| enum | `__hook_enum__` | 같은 case (backed 는 값, unit 은 이름) |
| 날짜(Carbon·DateTime 계열) | `__hook_datetime__` | 같은 클래스·마이크로초·시간대 (7.2.0) |
| 공개 DTO(`App\Contracts\Extension\HookPayloadInterface` 구현) | `__hook_payload__` | `fromHookPayload(toHookPayload())` 로 되살린 같은 클래스 객체 — 안의 모델·enum·DTO 도 재귀 (7.2.2) |

- 그 밖의 객체(Closure·일반 객체)는 `null` 로 바뀌고 경고가 남습니다.
- `__hook_payload__` 는 클래스가 있고 `HookPayloadInterface` 를 구현할 때만 되살립니다. 없거나 계약 밖 클래스면 객체를 만들지 않고 `null` 입니다.
- 훅 인자로 내보내는 공개 DTO 는 `HookPayloadInterface` 를 구현합니다 — 구현하지 않으면 동기 리스너는 객체를 받지만 큐 리스너는 `null` 을 받습니다. 코어의 본문 미디어 문맥(`ContentMediaContext`, `core.content_media.*` 훅)과 이커머스 재고 변동 줄(`StockChangeLine`)·마일리지 장부 변동(`MileageBalanceChange`)이 구현합니다. 소유 증명 해시처럼 큐 작업 표에 남으면 안 되는 값은 `toHookPayload()` 에서 뺍니다 — `ContentMediaContext` 의 `guestOwnerHash` 는 큐 리스너에서 `null` 입니다.

### 주의사항

- 큐 디스패치 시 인자는 `HookArgumentSerializer`로 직렬화됩니다. Eloquent Model은 PK로 변환 후 워커에서 DB 재조회합니다. 받는 값 전체는 위 「큐 리스너가 받는 인자」 표를 봅니다.
- Closure 등 직렬화 불가능한 인자는 null로 대체되므로, 훅 인자로 Closure를 전달하지 마세요.
- 큐 드라이버가 `database`/`redis`일 때 큐 워커가 미실행이면 작업이 적체됩니다.
- 요청 단위로 한 번 읽어 들고 있는 메모 서비스(설정·기본값 해석기 등)는 `singleton` 이 아니라 `scoped` 로 등록합니다. 큐 워커는 작업마다 scoped 인스턴스만 비우고 싱글톤은 프로세스가 끝날 때까지 살리므로, 싱글톤이면 워커가 다시 시작할 때까지 옛 값을 씁니다. scoped 로 만들 수 없는 static 캐시는 `Queue::before()` 에서 비웁니다(연결 이름이 `sync` 인 작업은 웹 요청 안에서 돌므로 건너뜁니다).
- 큐 워커는 작업을 시작하기 직전에 설정 버전을 비교해, 그사이 관리자가 코어·모듈·플러그인 설정을 저장했으면 설정(드라이버 계열 제외)과 설정 미러를 다시 읽습니다. 확장의 설정 저장 서비스는 `g7_refresh_module_settings_config()`(모듈)·`PluginSettingsService`(플러그인) 공통 지점을 거쳐야 이 신호가 남습니다. 큐·캐시 같은 드라이버 설정은 전처럼 저장 시 워커 재시작으로 반영됩니다.
- 사용자 컨텍스트는 자동 복원되지만, `request()->session()` 등 세션 의존 정보는 복원되지 않습니다 (큐 컨텍스트는 단발 실행).
- 훅 인자에 비밀번호·토큰 같은 비밀값 원문을 싣지 마세요. 큐 구독자가 하나라도 있으면 인자 사본이 작업 대기 표(`jobs`, 처리에 실패하면 `failed_jobs`)에 남습니다. 요청 데이터를 통째로 넘기는 훅은 `Arr::except($data, ['password', 'password_confirmation'])` 처럼 비밀값을 빼고 넘깁니다(`core.auth.after_register`·`core.auth.record_consents`·`core.user.after_create`·`core.user.after_update` 가 이렇게 합니다). 비밀값이 꼭 필요한 구독자는 `'sync' => true` 로 받고, 그 훅의 인자 표에 비밀값이 있다고 적습니다(`core.auth.after_reset_password_request` 의 재설정 토큰).

---

## 코어 리스너 자동 발견

코어 애플리케이션의 훅 리스너는 `app/Listeners/` 디렉토리에서 **자동 발견**됩니다. `HookListenerInterface`를 구현한 클래스는 별도 등록 없이 자동으로 HookManager에 등록됩니다.

### 자동 발견 조건

| 조건 | 설명 |
|------|------|
| 위치 | `app/Listeners/` 및 모든 하위 디렉토리 |
| 인터페이스 | `HookListenerInterface` 구현 필수 |
| 등록 방식 | `CoreServiceProvider::boot()`에서 재귀 스캔 |

### 디렉토리 구조 예시

```text
app/Listeners/
├── ActivityLogListener.php           ✅ 자동 발견
├── CoreActivityLogListener.php       ✅ 자동 발견
├── ExtensionCompatibilityAlertListener.php  ✅ 자동 발견
├── Dashboard/
│   ├── DashboardModuleListener.php   ✅ 자동 발견 (하위 디렉토리)
│   └── DashboardStatsListener.php    ✅ 자동 발견 (하위 디렉토리)
└── UserLogin/
    └── UpdateLastLoginListener.php   ✅ 자동 발견 (하위 디렉토리)
```

### CoreServiceProvider 구현

```php
// app/Providers/CoreServiceProvider.php

private function registerCoreHookListeners(): void
{
    $listenersPath = app_path('Listeners');

    if (! is_dir($listenersPath)) {
        return;
    }

    // 재귀적으로 모든 PHP 파일 스캔
    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($listenersPath, \RecursiveDirectoryIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        // 파일 경로에서 클래스명 추출
        $relativePath = str_replace($listenersPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
        $relativePath = str_replace('.php', '', $relativePath);
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);
        $listenerClass = 'App\\Listeners\\'.$relativePath;

        // 클래스 존재 여부 확인
        if (! class_exists($listenerClass)) {
            Log::warning("코어 훅 리스너 클래스를 찾을 수 없습니다: {$listenerClass}");
            continue;
        }

        // HookListenerInterface 구현 여부 확인
        if (! in_array(HookListenerInterface::class, class_implements($listenerClass))) {
            continue;
        }

        $this->registerCoreHookListener($listenerClass);
    }
}
```

### 장점

| 장점 | 설명 |
|------|------|
| 자동 활성화 | 리스너 파일 생성만으로 훅 구독 시작 |
| ServiceProvider 수정 불필요 | 새 리스너 추가 시 코드 변경 없음 |
| 모듈/플러그인과 동일 패턴 | 일관된 아키텍처 |
| 메모리 효율 | 클로저 래퍼로 지연 인스턴스 생성 |

### 모듈/플러그인과의 차이점

| 항목 | 코어 리스너 | 모듈/플러그인 리스너 |
|------|------------|-------------------|
| 발견 방식 | 디렉토리 재귀 스캔 | `getHookListeners()` 메서드 |
| 위치 | `app/Listeners/**/*.php` | `modules/**/Listeners/`, `plugins/**/Listeners/` |
| 등록 주체 | `CoreServiceProvider` | `ModuleServiceProvider`, `PluginServiceProvider` |

---

## 정적 훅 매핑 캐시 (Static Hook Cache)

매 요청 부팅 시 코어(`app/Listeners` 재귀 스캔) + 모듈/플러그인(`getHookListeners()`)의 정적 훅 리스너를 발견·리플렉션·`getSubscribedHooks()` 클래스 로딩하는 비용을 제거하기 위해, 사전 계산한 훅 매핑을 `bootstrap/cache/hooks.php` 에 캐시합니다 (오토로드 캐시 `autoload-extensions.php` 와 동일 위치·생명주기).

캐시는 "무엇을 등록할지 목록" 만 제공하며 **등록 자체는 여전히 부팅에서 수행** 되므로 등록↔발화 순서 계약은 불변입니다. 캐시 경로 등록 결과는 스캔 경로와 **훅 매핑이 바이트 동일** 합니다 (`HookListenerRegistrar::registerFromCache()` 가 `register()` 와 동일한 `applySubscribedHooks()` 에 위임).

### 동작

| 상태 | 부팅 시 동작 |
|------|-------------|
| 캐시 존재 (`bootstrap/cache/hooks.php`) | 스캔·리플렉션·클래스 로딩 없이 캐시 매핑으로 등록 |
| 캐시 부재 / 손상 / 구조 불일치 | 기존 스캔 경로로 **안전 폴백** (항상 동작) |
| 테스트 환경 (`APP_ENV=testing`) | 캐시 미사용 — 매 setUp 스캔이 정확·격리 우선 |

- 동적 훅(알림 등 `registerDynamicHooks()`)은 캐시 대상이 아니며 코드 변경 없이 그대로 동작합니다. 캐시에는 각 리스너의 `dynamic` 플래그만 저장하여, 동적 훅 보유 코어 리스너의 boot 후반부 지연 실행 순서를 스캔 경로와 동일하게 유지합니다.
- 동적 훅의 DB 조회(`NotificationDefinitionService::getAllActive()`)는 이미 `['notification']` 태그로 캐시되어 있으므로 첫 요청(캐시 워밍) 이후 DB 조회가 발생하지 않습니다.

### 재생성 (무효화 = 재생성)

정적 훅 매핑은 **확장 변경 또는 코어 리스너 코드 배포 시에만** 바뀝니다. 해당 시점에 자동/수동 재생성됩니다:

| 사건 | 재생성 경로 |
|------|-----------|
| 확장 install / activate / deactivate / uninstall / update | `ExtensionManager::updateComposerAutoload()` 가 오토로드 캐시와 나란히 재생성 (자동) |
| 코어 업데이트 (`core:update`) | `clearAllCaches()` → `extension:update-autoload` 가 오토로드 + 훅 캐시 함께 재생성 (자동). 코어 리스너 추가/변경/삭제 반영 |
| 코어 리스너 코드 배포 | `php artisan hooks:cache` (배포 파이프라인 — `route:cache` 동형). 구독 옵션(`sync` 등)만 바뀐 배포도 해당한다 — 캐시는 파일 부재·손상에만 폴백하므로 굽지 않으면 이전 구독이 조용히 계속 쓰인다 |

```bash
php artisan hooks:cache   # 정적 훅 매핑 캐시 생성 (bootstrap/cache/hooks.php)
php artisan hooks:clear   # 캐시 삭제 (삭제 후 스캔 폴백 — 항상 안전)
```

캐시 파일은 Git 미추적(`bootstrap/cache/*`) 이며 배포 환경마다 생성됩니다. 캐시가 없어도 스캔 폴백으로 정상 동작하므로 필수는 아니지만, 프로덕션 배포 시 부팅 비용 절감을 위해 `config:cache`/`route:cache` 와 함께 실행하는 것을 권장합니다.

**핵심 파일**: `app/Extension/HookCacheManager.php`, `app/Extension/HookListenerRegistrar.php` (`registerFromCache`)

### 동적 훅 리스너 (DB 기반)

DB 설정에 따라 훅 구독 대상이 동적으로 변하는 경우, 리스너에 `registerDynamicHooks()` 메서드를 구현합니다.
자동 발견 시스템이 이 메서드를 감지하여 `boot()` 후반부(DB 접근 가능 시점)에서 자동 호출합니다.

```php
class NotificationHookListener implements HookListenerInterface
{
    // 정적 훅은 빈 배열 (DB 기반이므로)
    public static function getSubscribedHooks(): array
    {
        return [];
    }

    public function handle(...$args): void {}

    /**
     * DB 기반 동적 훅을 등록합니다.
     * CoreServiceProvider 자동 발견 시스템이 boot 후반부에서 자동 호출합니다.
     */
    public function registerDynamicHooks(): void
    {
        // notification_definitions 테이블에서 훅 목록 조회 후
        // 각 훅을 HookListenerRegistrar::registerDynamicAction() 으로 등록
        foreach ($definitions as $definition) {
            foreach ($definition->hooks as $hook) {
                HookListenerRegistrar::registerDynamicAction(
                    hookName: $hook,
                    listenerClass: self::class,
                    method: 'dispatchForDefinition',
                    boundArgs: [$definition],  // 워커가 dispatchForDefinition($definition, ...$hookArgs) 로 복원 호출
                    priority: 30,
                );
            }
        }
    }
}
```

동적 훅도 **큐 디스패치가 기본**이다. 직접 `HookManager::addAction($hook, fn() => $this->send(...))` 로 등록하면
콜백이 훅 발화 시점(HTTP 요청 스레드)에서 동기 실행되어, 발송 대상이 많을 때 요청이 전체 처리 완료까지 막힌다
(정적 `getSubscribedHooks` 리스너는 `HookListenerRegistrar` 가 자동으로 큐 래핑하지만, 동적 등록은 Registrar 를
거치지 않으므로 이 누락이 발생하기 쉽다). 동적 등록은 반드시 `HookListenerRegistrar::registerDynamicAction()` 에
위임해 정적 등록과 동일한 큐/동기 정책을 적용한다. 직접 `dispatch(new DispatchHookListenerJob(...))` 를 리스너에
작성하지 않는다 — 큐 래핑 로직의 소유권은 Registrar 한 곳에 둔다.

| `registerDynamicAction` 인자 | 설명 |
|------|------|
| `hookName` | 구독할 훅 이름 |
| `listenerClass` / `method` | 큐 워커가 복원해 호출할 리스너 FQCN·public 메서드 |
| `boundArgs` | 훅 발화 인자 앞에 고정으로 붙일 인자 (예: DB 정의 모델). 직렬화 가능해야 함 |
| `priority` | 실행 우선순위 (기본 10) |
| `sync` | `true` 면 큐 래핑 없이 즉시 동기 실행 (큐 드라이버 무관). IDV 가드 등 요청 스레드 동기 실행이 필수일 때만 |

| 조건 | 설명 |
|------|------|
| 메서드명 | `registerDynamicHooks()` (덕 타이핑) |
| 호출 시점 | `CoreServiceProvider::boot()` 후반부 (DB 유효성 검증 후) |
| 별도 인터페이스 | 불필요 — `method_exists()` 체크 |
| 안전성 | 테이블 미존재 시 `Schema::hasTable()` 체크 필수 |
| 큐 정책 | `HookListenerRegistrar::registerDynamicAction()` 위임 (기본 큐, `sync: true` opt-out) — 직접 `addAction` 으로 동기 발송 금지 |

---

### HookManager::broadcast() — WebSocket 브로드캐스트

훅 리스너에서 WebSocket 브로드캐스트를 실행할 때 사용합니다.

```php
use App\Extension\HookManager;

HookManager::broadcast(
    'user.notifications.123',     // 채널
    'notification.received',      // 이벤트명
    ['subject' => '새 알림']      // 데이터
);
```

개별 Event 클래스(`app/Events/`)를 직접 생성하지 않습니다. `HookManager::broadcast()`가 내부적으로 `GenericBroadcastEvent`를 사용합니다.

---

## 우선순위 가이드라인

**우선순위 범위**: 1 ~ 100 (낮을수록 먼저 실행)

| 우선순위 | 용도       | 예시               |
| -------- | ---------- | ------------------ |
| 1-5      | 매우 높음  | 데이터 검증, 보안 체크 |
| 10       | 기본값     | 일반 리스너        |
| 15-20    | 낮음       | 알림, 로깅         |
| 25+      | 매우 낮음  | 분석, 통계         |

### 정렬 메커니즘

HookManager는 `ksort()`를 사용하여 우선순위별 정렬 후 실행합니다:

| 규칙 | 설명 |
| ---- | ---- |
| 정렬 방식 | `ksort()` — 숫자 오름차순 (낮을수록 먼저 실행) |
| 기본값 | `$priority = 10` (`addAction`, `addFilter` 공통) |
| 동일 우선순위 | 등록 순서대로 실행 (FIFO — 배열 push 순서 유지) |

```php
// 우선순위 5 → 10 → 20 순서로 실행
HookManager::addAction('order.created', $securityCheck, 5);
HookManager::addAction('order.created', $businessLogic, 10);
HookManager::addAction('order.created', $notification, 20);
```

---

## 모듈에 리스너 등록

### module.php에서 등록

```php
<?php

namespace Modules\Sirsoft\Ecommerce;

use App\Contracts\Extension\ModuleInterface;
use Modules\Sirsoft\Ecommerce\Listeners\ProductCacheInvalidationListener;
use Modules\Sirsoft\Ecommerce\Listeners\OrderNotificationListener;

class Module implements ModuleInterface
{
    // ... 기타 메서드들 ...

    /**
     * 훅 리스너 목록 반환
     *
     * @return array
     */
    public function getHookListeners(): array
    {
        return [
            ProductCacheInvalidationListener::class,
            OrderNotificationListener::class,
        ];
    }
}
```

---

## Service에서 훅 사용 패턴

```php
<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Repositories\ProductRepository;

class ProductService
{
    public function __construct(
        private ProductRepository $productRepository
    ) {}

    public function createProduct(array $data): Product
    {
        // 1. Before 훅 - 데이터 검증, 전처리
        HookManager::doAction('sirsoft-ecommerce.product.before_create', $data);

        // 2. 필터 훅 - 데이터 변형
        $data = HookManager::applyFilters('sirsoft-ecommerce.product.filter_create_data', $data);

        // 3. 비즈니스 로직 실행
        $product = $this->productRepository->create($data);

        // 4. After 훅 - 후처리, 알림, 캐시 등
        HookManager::doAction('sirsoft-ecommerce.product.after_create', $product, $data);

        return $product;
    }

    public function calculateProductPrice(Product $product): float
    {
        $basePrice = $product->price;

        // 필터 훅으로 가격 계산 (할인, 세금 등)
        $finalPrice = HookManager::applyFilters(
            'sirsoft-ecommerce.product.calculate_price',
            $basePrice,
            $product
        );

        return $finalPrice;
    }
}
```

### After 훅은 상태를 확정한 뒤 발화한다

`after_*` 훅의 소비자(알림·활동 로그)는 넘겨받은 모델의 **현재 상태를 읽는다**. 그래서 상태 전이와 훅 발화의 순서가 계약이다 — 훅을 먼저 발화하면 정상 경로에서도 소비자가 보는 값이 전이 **전** 값이라, '완료' 를 통지하면서 본문에는 '대기' 라고 적는 알림이 나간다. 예외도 오류도 남지 않고 문구만 어긋난다.

| ❌ 금지 | ✅ 올바른 사용 |
|--------|---------------|
| `doAction(...)` 뒤에 상태 전이 | 전이 → `doAction(...)` |
| 전이 전 인스턴스를 훅 인자로 전달 | 전이가 돌려준 인스턴스(또는 `refresh()` 한 모델)를 전달 |
| 전이가 거절됐는데 훅은 그대로 발화 | 전이 실패 시 훅도 발화하지 않는다 — 훅 이름이 약속하는 사실이 성립하지 않았다 |
| 문서가 "옮겨지고 … 훅이 발행됩니다" 로 약속하는데 구현은 반대 순서 | 문서의 순서 서술과 구현을 일치시킨다(어느 쪽을 정본으로 삼을지 먼저 정한다) |

전이 결과를 되받지 않으면 순서만 바꾸고 효과가 없다 — 서비스의 `transition()` 이 새 인스턴스를 돌려주는 구조에서는 지역 변수가 낡은 채로 남는다.

```php
// ✅ 전이 → (성공한 경우에만) 훅. 훅 인자는 전이 결과 인스턴스.
if ($this->statusOf($claim) === 'payment_pending') {
    try {
        $claim = $this->transition($claim, 'paid');
    } catch (DomainException $e) {
        Log::info('전이 거절 — 상태 유지', ['reason' => $e->getMessageKey()]);

        return $payment;   // 훅도 발화하지 않는다
    }
}

HookManager::doAction('...payment_completed', $claim, $payment);
```

### 완료 훅은 모든 진입점이 거치는 계층에서 한 번 발화한다

같은 작업을 여러 진입점(어드민 UI·Artisan 커맨드·스케줄러·큐 작업)이 수행하면, 완료 훅은 **그 진입점들이 모두 거치는 가장 안쪽 계층**에서 발화한다. 바깥 계층(Service·Controller)에서만 발화하면 그 계층을 거치지 않는 진입점에서 구독 리스너가 조용히 누락된다 — 확장 생명주기 훅이 Service 에서만 발화해, CLI 로 확장을 업데이트하면 큐 워커 재시작·활동 로그·언어팩 동기화가 모두 빠졌던 것이 그 사례다(공개 이슈 #138). 같은 사건을 두 계층에서 발화하면 리스너가 두 번 돌아 활동 로그가 두 줄 남으므로, 안쪽으로 옮길 때는 바깥 발화를 **같은 변경에서** 제거한다.

### 확장 생명주기 훅 계약

모듈·플러그인·템플릿의 설치·활성화·업데이트·제거 완료 훅은 Manager(`ModuleManager`·`PluginManager`·`TemplateManager`)가 발화한다. 어드민 UI(Service 경유)와 Artisan 커맨드(Manager 직접) 모두에서 **정확히 한 번** 발화한다.

| 사건 | 훅 | 인자 | 비고 |
|------|-----|------|------|
| 모듈 설치 | `core.modules.after_install` | `(string $identifier, array $info)` | |
| 모듈 활성화 | `core.modules.after_activate` | `(string $identifier, array $info)` | |
| 모듈 비활성화 | `core.modules.after_deactivate` | `(string $identifier)` | |
| 모듈 업데이트 | `core.modules.after_update` | `(string $identifier, array $result, array $info)` | 업데이트할 것이 없을 때도 `result.success = false` 로 발화 |
| 모듈 제거 | `core.modules.after_uninstall` | `(string $identifier, array $info, bool $deleteData)` | `$info` 는 제거 전 캡처 |
| 플러그인 설치 | `core.plugins.after_install` | `(string $identifier, array $info)` | |
| 플러그인 활성화 | `core.plugins.after_activate` | `(string $identifier, array $info)` | |
| 플러그인 비활성화 | `core.plugins.after_deactivate` | `(string $identifier)` | |
| 플러그인 업데이트 | `core.plugins.after_update` | `(string $identifier, array $result, array $info)` | 업데이트할 것이 없을 때도 발화 |
| 플러그인 제거 | `core.plugins.after_uninstall` | `(string $identifier, bool $deleteData, bool $result)` | **인자 순서가 다르다.** 실패(`$result = false`)에도 발화 |
| 템플릿 설치 | `core.templates.after_install` | `(string $identifier, array $info)` | DB 트랜잭션 밖에서 발화 |
| 템플릿 활성화 | `core.templates.after_activate` | `(array $info)` | **식별자 없이** 정보 배열 1개(`$info['identifier']`) |
| 템플릿 비활성화 | `core.templates.after_deactivate` | `(string $identifier)` | |
| 템플릿 버전 업데이트 | `core.templates.after_version_update` | `(string $identifier, array $result, array $info)` | 업데이트할 것이 없을 때도 발화 |
| 템플릿 제거 | `core.templates.after_uninstall` | `(string $identifier, array $info, bool $deleteData)` | `$info` 는 제거 전 캡처 |

- `core.templates.after_update` 는 템플릿 **레코드 수정**(`TemplateService::updateTemplate()`) 훅이다 — 그 메서드는 7.2.2 부터 사용 중단이라 지금 운영 경로에서는 나지 않는다(아래 「사용 중단 훅」 표). 템플릿 버전 업데이트를 구독하려면 `after_version_update` 를 쓴다.
- `$info` 는 확장 정보 배열이며 정보를 구할 수 없으면 빈 배열이다(템플릿 활성화는 `['identifier' => ...]`). 리스너는 `$info['version'] ?? null` 처럼 키 부재를 전제로 읽는다.
- 모듈·플러그인 `$info['permissions']` 는 권한 분류 목록(분류마다 `identifier`·`name`·`permissions[]`)이다. 플러그인은 7.1.0 부터 이 모양이며, 종전에는 권한 선언 전체(`{name, description, categories}`)였다 — 그때 `$info['permissions']['categories']` 를 읽던 리스너는 `$info['permissions']` 를 그대로 읽는다.
- 직전 훅도 Manager 가 CLI·어드민 UI 공통으로 한 번 발화한다(7.1.0~). 인자는 종전 Service 발화와 같다 — 모듈 `before_install(id)`·`before_activate(id, force)`·`before_deactivate(id, force)`·`before_update(id)`·`before_uninstall(id, deleteData)`, 플러그인 `before_install|activate|deactivate|update(id)`·`before_uninstall(id, deleteData)`, 템플릿 `before_install|activate|deactivate|version_update(id)`·`before_uninstall(id, deleteData)`.
- **켜진 확장의 제거는 비활성화를 먼저 거친다(7.2.0).** 순서는 `before_uninstall` → 진행 중 상태 가드 → 의존 확장 검사(모듈·플러그인. 템플릿은 어드민 UI 의 「유형의 마지막 활성 템플릿」 거절이 그보다 먼저) → `before_deactivate` → `after_deactivate` → 제거 → `after_uninstall` 이다. 가드나 검사에 막히면 끄지 않는다. 비활성화는 제거 트랜잭션 밖에서 끝나므로 제거가 실패해 롤백되면 확장은 꺼진 채 남는다. 종전에는 켜진 확장을 바로 지워 비활성화 훅이 돌지 않았다 — 끌 때 하던 정리를 제거 훅에 따로 두던 리스너는 비활성화 훅 하나로 합칠 수 있다(이미 꺼진 확장의 제거는 비활성화 훅이 다시 돌지 않는다).
- 직전 훅은 "시도" 시점에 발화하므로 없는 식별자처럼 실패할 호출에서도 발화한다. 직전 훅 리스너가 예외를 던지면 그 작업이 멈춘다 — 이제 CLI 설치·업데이트에도 똑같이 적용된다.

**구훅 (deprecated)** — `core.{modules,plugins,templates}.installed` · `activated` · `updated` 9개는 식별자 1개만 넘기는 이전 이름이다. 코어·번들 확장은 모두 정규 훅으로 옮겼고, 사외 확장 호환을 위해 성공 시 계속 발화하지만 다음 메이저에서 제거할 예정이다. 새 구독은 위 정규 훅을 쓴다(구훅 목록은 아래 「사용 중단 훅」). 구훅은 "업데이트할 것 없음" 에서는 발화하지 않는다.

### 공개 훅 호환 원칙

공개 훅(코어·번들 확장이 발화하는 훅)의 **이름과 인자 위치는 서드파티 확장이 코드에 박아 쓰는 계약**이다. 바꾸면 업데이트한 사이트에서 서드파티 리스너가 조용히 멈추거나 오류를 낸다.

- 마이너 버전에서는 공개 훅의 이름을 바꾸거나 지우지 않고, 인자를 빼거나 순서를 바꾸지 않는다. 뒤에 선택 인자를 더하는 것만 허용된다.
- 바꿔야 하면 **새 이름의 훅을 더하고 옛 훅은 지금 모양 그대로 계속 발화**한다. 옛 훅은 아래 「사용 중단 훅」 표(기본 제공 확장의 훅은 그 확장 문서)와 CHANGELOG 에 대체 이름과 함께 적는다. 제거는 메이저 버전에서만 한다.
- 같은 훅이 발화처마다 다른 모양으로 나가고 있으면 기존 훅을 "정리" 하지 않는다 — 모양을 이름에 드러낸 새 훅(예: `core.templates.after_list_paginated`, `core.menu.after_update_order_flat`)을 나란히 발화한다.
- 메뉴 순서 훅(7.2.2): 관리자 메뉴 관리 화면의 순서 저장(`PUT admin/menus/order`)은 `core.menu.before_update_order` 와 `core.menu.after_update_order` 를 **계층 배열**(`parent_menus`·`child_menus`·`moved_items`) 하나로 낸다. `before_update_order` 는 스코프 검사 뒤·저장 전이고 본인인증 정책의 가드 지점이다(정책이 걸리면 428, 순서는 바뀌지 않는다). 종전에는 이 경로에서 before 훅이 나지 않아 정책을 걸어도 통과했다.
- 모듈·플러그인 설정 훅(7.2.2): `core.module_settings.before_save(식별자, 값)`·`filter_save_data(값, 식별자)` 는 관리자 설정 저장(번들 모듈 컨트롤러)과 `settings:set` 에서 **쓰기 전에** 나고, 필터가 돌려준 값으로 저장한다. `core.{module,plugin}_settings.before_delete_directory`·`after_delete_directory(식별자)` 는 「데이터도 삭제」 제거에서 설정·저장소 폴더를 지우기 전후에 난다(설치 실패 롤백에서는 나지 않는다).
- 레이아웃 해석 캐시 훅(7.2.2): `core.layout_resolver.before_all_cache_clear(템플릿 id)`·`after_all_cache_clear(템플릿 id, 레이아웃 수)` 는 템플릿 캐시를 비울 때(템플릿 업데이트·활성화·레이아웃 동기화) 함께 난다.
- 고유 ID 훅: `core.unique_id.before_generate(종류)`·`after_generate(종류, 값)` — 이커머스 주문·상품 번호의 NanoID 채번도 코어 서비스를 지나 이 훅을 낸다(7.2.2).
- 문서·선언에는 있는데 발화처가 없는 훅은 문서에서 지우기보다 **발화를 만든다**(그 문서를 보고 구독한 확장이 있다). 발화가 불가능하면(예: 브라우저에서 일어나는 흐름) 선언·문서에서 빼고 CHANGELOG 에 확장 개발자 영향으로 적는다.
- 이름을 옮길 때 액션은 `HookManager::doActionWithLegacyName($new, $old, ...$args)`, 필터는 `applyFiltersWithLegacyName()` 을 쓴다. 옛 이름은 구독자가 있을 때만 발화하고 개명 경고를 한 번 남긴다. **공개 배포본에서 한 번도 발화된 적 없는 옛 이름은 되살리지 않는다**(한 번도 돈 적 없는 코드가 갑자기 돈다).

**장치**

| 장치 | 위치 | 하는 일 |
|------|------|---------|
| 공개 훅 목록 | [hook-catalog.md](hook-catalog.md) (자동 생성) | 코어가 발화하는 훅 이름·유형·인자 개수. 기본 제공 확장의 훅은 각 확장의 확장 지점 문서(예: `modules/_bundled/sirsoft-board/docs/extension-points.md` 「발행 훅」)에 있다 |
| 옛 이름 병행 발화 | `HookManager::doActionWithLegacyName()` · `applyFiltersWithLegacyName()` | 표준 이름을 먼저 발화하고, 옛 이름에 구독자가 있을 때만 같은 인자로 한 번 더 발화한다 |
| 변경 검사 | G7 개발 과정(공개판에는 포함하지 않는다) | 직전 공개 릴리스와 현재 코드를 각각 훑어, 공개 훅의 이름 삭제·인자 개수 감소를 막는다. 아직 배포되지 않은 훅은 개발 중에 바꿀 수 있다 |

### 사용 중단 훅

새 구독에 쓰지 않는다. 대체 훅이 있으면 그쪽으로 옮긴다. 「공개 배포 발화 이력」 이 「있음」 인 훅은 다음 메이저까지 계속 발화한다. 「없음」 인 이름은 공개 배포본에서 한 번도 발화된 적이 없어 되살리지 않는다.

| 훅 | 대체 | 공개 배포 발화 이력 | 사유 |
|----|------|--------------------|------|
| `core.modules.installed` | `core.modules.after_install` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.modules.activated` | `core.modules.after_activate` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.modules.updated` | `core.modules.after_update` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.plugins.installed` | `core.plugins.after_install` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.plugins.activated` | `core.plugins.after_activate` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.plugins.updated` | `core.plugins.after_update` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.templates.installed` | `core.templates.after_install` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.templates.activated` | `core.templates.after_activate` | 있음 | 식별자 1개만 전달하는 구훅 |
| `core.templates.updated` | `core.templates.after_version_update` | 있음 | 식별자 1개만 전달하는 구훅 (레코드 수정용 after_update 와 다르다) |
| `core.auth.register` | `core.auth.after_register` | 없음 | 발화 이름은 처음부터 after_register 였다 |
| `core.auth.forgot_password` | `core.auth.after_reset_password_request` | 없음 | 발화 이름은 after_reset_password_request 다 |
| `core.auth.reset_password` | `core.auth.after_password_changed` | 없음 | 발화 이름은 after_password_changed 다 |
| `core.module.after_activate` | `core.modules.after_activate` | 없음 | 생명주기 훅은 복수형(core.modules.*)이다 |
| `core.module.after_deactivate` | `core.modules.after_deactivate` | 없음 | 생명주기 훅은 복수형(core.modules.*)이다 |
| `core.plugin.after_activate` | `core.plugins.after_activate` | 없음 | 생명주기 훅은 복수형(core.plugins.*)이다 |
| `core.plugin.after_deactivate` | `core.plugins.after_deactivate` | 없음 | 생명주기 훅은 복수형(core.plugins.*)이다 |
| `core.identity.message.before_send` | `core.notification.before_channel_send` | 있음 | 본인인증 메일이 알림 시스템으로 통합됨(7.1.0) — 호환용으로 계속 발화. 4종 공통으로 인자에서 `template_id`·`rendered` 가 빠지고 `definition_id` 는 알림 정의 ID, `notification_type` 추가. 건너뛴 발송도 `send_failed`(`delivery_status` = `skipped`) |
| `core.identity.message.after_send` | `core.notification.after_channel_send` | 있음 | 〃 |
| `core.identity.message.send_failed` | `core.notification.channel_send_failed` | 있음 | 〃 |
| `core.identity.message.resolve_failed` | — | 있음 | 〃 — 정책·목적·기본 문구가 모두 없을 때만 발화하며 알림 쪽 대응 훅은 없다 |
| `core.templates.before_delete` | `core.templates.before_uninstall` | 있음 | 7.2.0 폐지 예정 — `TemplateService::deleteTemplate()` 안에서만 발화하는데 그 메서드도 폐지 예정이다(코어 안 호출처 없음). 템플릿 제거는 `TemplateManager::uninstallTemplate()` 를 쓰고, 제거 전후는 `core.templates.before_uninstall`·`after_uninstall` 로 구독한다(인자 모양이 다르다: 식별자·데이터 삭제 여부). 메서드와 함께 다음 메이저에서 지운다 |
| `core.templates.after_delete` | `core.templates.after_uninstall` | 있음 | 〃 |
| `core.menu.after_update_order_flat` | `core.menu.after_update_order`(계층 배열) | 없음(호출처 없음) | 7.2.2 — ID 목록 경로 `MenuService::updateMenuOrder()` 에서만 나는데 그 메서드를 부르는 곳이 없다(관리자 화면은 계층 경로). 메서드와 함께 deprecated |
| `core.module_settings.before_reset` · `after_reset` | — | 없음(호출처 없음) | 7.2.2 — 모듈 설정을 기본값으로 되돌리는 기능이 없다(`ModuleSettingsService::reset()` deprecated). 현재 발화하지 않는다 |
| `core.plugin_settings.before_reset` · `after_reset` | — | 없음(호출처 없음) | 7.2.2 — 〃 (`PluginSettingsService::reset()` deprecated) |
| `core.templates.before_show` · `after_show` | — | 없음(호출처 없음) | 7.2.2 — 템플릿 상세 조회 경로가 없다(`TemplateService::getTemplateById()` deprecated). 현재 발화하지 않는다 |
| `core.templates.before_update` · `filter_update_data` · `after_update` | — | 없음(호출처 없음) | 7.2.2 — 템플릿 정보는 매니페스트가 정하고 화면에서 고치지 않는다(`TemplateService::updateTemplate()` deprecated). 현재 발화하지 않는다. 템플릿 **버전** 업데이트는 `core.templates.after_version_update` |
| `core.identity.runtime_policy_registered` | `core.identity.resolve_policy`(필터) | 없음(호출처 없음) | 7.2.2 — `IdentityPolicyService::registerRuntime()` 을 부르는 곳도, 등록한 정책을 적용하는 경로도 없다. 런타임 정책 조정은 필터로 한다 |

**7.1.0 사용 중단 — 본인인증 메시지 관리 훅 23종** — 본인인증 메시지 전용 관리 기능이 알림 정의(`category = identity`)로 합쳐졌다.
옛 이름은 **본인인증 분류의 정의·템플릿을 다룰 때만** 새 알림 훅과 같은 시점·같은 인자 개수로 계속 발화한다(공개 배포 발화 이력 있음,
8.0 제거). 인자로 넘어가는 대상이 옛 본인인증 메시지 모델에서 알림 정의(`NotificationDefinition`)·템플릿(`NotificationTemplate`) 모델로
바뀌었으므로, 모델 속성을 읽는 구독자는 그에 맞게 고친다. 새 구독은 오른쪽 알림 훅으로 한다.

| 사용 중단 훅 (본인인증 분류에서만 발화) | 대체 |
|---------|---------|
| `core.identity.message_definition.{before,after}_create` · `filter_create_data` · `store_validation_rules` | `core.notification_definition.{before,after}_create` · `filter_create_data` · `store_validation_rules` |
| `core.identity.message_definition.{before,after}_delete` | `core.notification_definition.{before,after}_delete` |
| `core.identity.message_definition.{before,after}_update` · `filter_update_data` · `update_validation_rules` · `index_validation_rules`(목록이 `category=identity` 일 때) · `{before,after}_toggle_active` | `core.notification_definition.*` 같은 이름 |
| `core.identity.message_template.{before,after}_update` · `filter_update_data` · `update_validation_rules` · `{before,after}_toggle_active` | `core.notification_template.*` 같은 이름 |
| `core.identity.message_template.{before,after}_reset` · `reset_no_default` | 알림 템플릿·정의 기본값 복원 경로(대응 알림 훅 없음) |
| `core.identity.filter_default_message_definitions` | `core.notification.filter_default_definitions` (옛 이름은 본인인증 분류 기본값 목록만 받는다) |

**7.1.0 에서 발화가 멈춘 이름** — 이름을 조립하던 발화처라 공개 훅 목록의 고정 이름이 아니다.

| 멈춘 이름 | 옮길 곳 |
|---------|---------|
| `core.identity.message.send_{channel}` | `core.notification.before_channel_send` / `after_channel_send` |
| `seed.identity_messages.translations` · `seed.{확장}.identity_messages.translations` | `seed.notifications.translations` · `seed.{확장}.notifications.translations` |

---

### 수신자별 알림 값 — `{prefix}.notification.personalize_data`

코어가 알림 한 건을 만들 때 데이터는 **수신자를 알기 전에 한 벌만** 만들어진다. 그래서 같은 알림을 관리자와 구매자가 함께 받으면 링크도 한 벌이고, 관리자가 자기 화면 대신 마이페이지로 가게 된다.

코어는 수신자 루프 **안에서** 아래 필터를 발행한다(`NotificationHookListener::personalize()`). 구독자가 없으면 값이 그대로이므로 비용은 0이다.

```php
// 발행: 수신자 한 사람마다 1회
HookManager::applyFilters("{$prefix}.notification.personalize_data", $data, $notifiable, $definition->type, $context, $args);
```

| 인자 | 무엇인가 |
|------|----------|
| `$data` | 이 수신자에게 나갈 치환 값 배열 (반환값이 그대로 쓰인다) |
| `$notifiable` | 이번 수신자 — `User` 또는 게스트(`GuestNotifiable`) |
| `$type` | 알림 정의의 유형 문자열(`$definition->type`) — 정의 모델이 아니다. 구독자는 이 값으로 자기 알림인지 가른다 |
| `$context` | 발행 측이 `extract_data` 에서 실어 둔 **스칼라** 컨텍스트 |
| `$args` | 원래 훅 인자 |

**규약 — `personalize` 는 `$context` 의 스칼라만 읽는다.** `$args` 의 모델을 다시 읽으면 안 된다. 알림은 큐를 타고 나중에 실행되므로 그 시점의 모델은 **"지금" 상태**다. 과거 사건을 알리는 알림에 현재 상태가 실리고, 오류도 로그도 남지 않는다. 필요한 값은 발행 시점에 `$context` 에 스칼라로 실어 둔다.

**링크 승격은 역할 이름이 아니라 권한으로 가른다.** "이 사람에게 관리자 주소를 줘도 되는가" 는 그 사람이 실제로 그 화면을 열 수 있는지(`NotificationRecipientCapability::can()`)로 판정한다. 역할 이름을 리스너에 박으면 상점이 새 역할을 만들 때마다 리스너를 고쳐야 하고, 권한 없는 사람에게 관리자 주소가 간다.

**받는 사람 이름과 회원 항목 변수는 이 필터 앞에서 채워진다(7.2.0).** 값이 `{recipient_name}` 인 칸은 받는 사람의 그 채널 표시 이름으로 바뀌고, 템플릿이 참조한 회원 항목 변수(`member.…`)가 `$data` 에 들어간 뒤에 이 필터가 돈다. 필터의 인자는 그대로다(채널은 넘어오지 않는다).

### 알림의 회원 항목 변수 훅

템플릿은 받는 회원의 항목 값을 `{member.<키>}`, `{member.custom.<키>}`, `{member.display_name}` 으로 쓸 수 있다. 자세한 규칙은 [알림 시스템](../backend/notification-system.md)의 「회원 항목 변수」를 본다.

| 훅 | 종류 | 인자 | 쓰임 |
| --- | --- | --- | --- |
| `core.notification.filter_member_variable_keys` | 필터 | `array $keys, string $type, string $channel` | 이번 발송에서 채울 회원 변수 이름 목록. 코어는 템플릿의 제목, 본문, 이동 주소에서 뽑는다. 자기 문구를 코어가 읽지 못하는 확장 채널이 이름을 보탠다. `member.` 로 시작하지 않는 이름은 버려진다 |
| `core.notification.filter_template_variables` | 필터 | `array $variables, NotificationDefinition $definition` | 템플릿 편집 화면의 변수 목록(`[{key, description, group?}]`). 코어가 회원 공통 변수(`group: member`)를 덧붙인 뒤에 돈다. 여기서 더한 `member.…` 변수는 저장 응답의 없는 변수 경고에서 빠진다 |

---

## 필터 훅 리스너 예시

### `type` 필드 사용법

`getSubscribedHooks()` 메서드에서 `type` 필드를 사용하여 훅 타입을 명시해야 합니다.

| type 값 | 설명 | 기본값 |
|---------|------|--------|
| `action` | Action 훅 - 반환값 없음 | ✅ (생략 시 기본값) |
| `filter` | Filter 훅 - 반환값 필수 | |

**중요**: Filter 훅 리스너는 반드시 `'type' => 'filter'`를 명시해야 합니다. 명시하지 않으면 Action 훅으로 처리되어 **반환값이 무시**됩니다.

### Filter 훅 리스너 구현

```php
<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;

class ProductPriceCalculationListener implements HookListenerInterface
{
    public static function getSubscribedHooks(): array
    {
        return [
            // Filter 훅은 반드시 'type' => 'filter' 명시
            'sirsoft-ecommerce.product.calculate_price' => [
                'method' => 'applyDiscounts',
                'priority' => 10,
                'type' => 'filter',  // 필수!
            ],
        ];
    }

    /**
     * 할인 적용
     *
     * @param float $price 기본 가격
     * @param Product $product 상품 객체
     * @return float 할인 적용된 가격
     */
    public function applyDiscounts(float $price, $product): float
    {
        // 10% 할인 적용 (예시)
        if ($product->category->name === 'Special') {
            $price = $price * 0.9;
        }

        return $price;  // 반드시 값을 반환해야 함
    }
}
```

### Action과 Filter 혼합 사용

하나의 리스너에서 Action 훅과 Filter 훅을 함께 구독할 수 있습니다:

```php
<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Models\User;

class UserNotificationSettingsListener implements HookListenerInterface
{
    public static function getSubscribedHooks(): array
    {
        return [
            // Filter 훅: 데이터 변형 (type 필수)
            'core.user.filter_create_data' => [
                'method' => 'filterCreateData',
                'priority' => 10,
                'type' => 'filter',
            ],
            'core.user.filter_update_data' => [
                'method' => 'filterUpdateData',
                'priority' => 10,
                'type' => 'filter',
            ],
            'core.user.filter_resource_data' => [
                'method' => 'filterResourceData',
                'priority' => 10,
                'type' => 'filter',
            ],

            // Action 훅: 부가 작업 (type 생략 가능)
            'core.user.after_create' => [
                'method' => 'afterCreate',
                'priority' => 10,
                // type 생략 = 'action'
            ],
        ];
    }

    /**
     * 생성 데이터 필터: 모듈 필드 추출 후 제거
     *
     * @param array $data 요청 데이터
     * @return array 모듈 필드가 제거된 데이터
     */
    public function filterCreateData(array $data): array
    {
        // 모듈 필드 추출 및 임시 저장
        $moduleData = $this->extractModuleData($data);
        session(['module_data' => $moduleData]);

        // 모듈 필드 제거 후 반환
        return $this->removeModuleFields($data);
    }

    /**
     * 생성 후 액션: 임시 저장된 데이터로 모듈 데이터 저장
     *
     * @param User $user 생성된 사용자
     * @param array $originalData 원본 요청 데이터
     * @return void
     */
    public function afterCreate(User $user, array $originalData): void
    {
        $moduleData = session('module_data', []);
        session()->forget('module_data');

        if (!empty($moduleData)) {
            $this->saveModuleData($user->id, $moduleData);
        }
    }

    /**
     * API 응답 필터: 모듈 데이터 병합
     *
     * @param array $data API 응답 데이터
     * @param User $user 조회 대상 사용자
     * @return array 모듈 데이터가 병합된 응답
     */
    public function filterResourceData(array $data, User $user): array
    {
        $moduleData = $this->getModuleData($user->id);
        return array_merge($data, $moduleData);
    }
}
```

### 표시 이름 훅

회원을 어떤 이름으로 보일지는 코어의 표시 이름 계산기가 정한다. 확장은 아래 훅으로 종류와 영역을 더하고 결과를 조정한다. 구조와 등록 방법은 [표시 이름](display-name.md)을 본다.

| 훅 | 종류 | 인자 | 쓰임 |
| --- | --- | --- | --- |
| `core.display_name.filter_kinds` | 필터 | `array $kinds` | 표시 이름 종류를 더하거나 뺀다. 보통은 확장 게터 `getDisplayNameKinds()` 를 쓴다 |
| `core.display_name.filter_areas` | 필터 | `array $areas` | 표시 이름 영역을 더하거나 뺀다. 보통은 확장 게터 `getDisplayNameAreas()` 를 쓴다 |
| `core.display_name.filter_resolved` | 필터 | `?string $name, ?User $user, string $area, array $context` | 계산된 표시 이름을 바꾼다. 목록에서는 회원마다 불리므로 쿼리를 하지 않는다 |
| `core.user.display_name_changed` | 액션 | `User $user, array $changed` | 회원의 이름, 닉네임, 이메일, 고른 종류, 표시 이름으로 쓰는 추가 항목 값이 바뀐 뒤. 이름이 구워진 캐시를 무효화할 때 구독한다 |
| `core.field_definition.filter_values_count` | 필터 | `int $count, FieldDefinition $definition` | 항목에 값이 있는 소유자 수를 알린다. 값을 값 테이블이 아닌 곳에 두는 항목의 삭제 안내에 쓰인다 |
| `core.field_definition.filter_usages` | 필터 | `array $usages, FieldDefinition $definition` | 항목 삭제 전에 그 항목을 쓰는 곳을 보탠다. 하나라도 있으면 삭제가 409 로 막힌다 |

### 회원 수정 화면에 확장 필드를 싣는 계약

회원 수정 화면(관리자 회원 수정, 마이페이지 프로필 수정)은 **코어 회원 저장 API 하나만** 호출합니다
(`PUT /api/admin/users/{user}`, `PUT /api/me`). 확장이 화면에 주입한 칸은 `name` 바인딩으로 같은 요청 본문에
실리고, 확장은 아래 코어 훅으로 자기 필드를 같은 요청 안에서 검증·저장합니다. 저장 성공 뒤 확장 전용
엔드포인트를 따로 부르면 한 번의 [저장]이 두 요청으로 갈라져 한쪽만 실패하는 상태가 생깁니다.

| 단계 | 훅 | 확장이 할 일 |
| --- | --- | --- |
| 검증 | `core.user.update_validation_rules`(관리자) · `core.user.update_profile_validation_rules`(본인) | 자기 필드 규칙을 추가한다. 두 번째 인자는 검증 중인 FormRequest 다. 구독하지 않은 키는 `validated()` 에 들어오지 않아 무시된다 |
| 분리 | `core.user.filter_update_data` | 자기 키를 데이터에서 제거해 반환한다 — `users` 쓰기에 섞이지 않게 |
| 저장 | `core.user.after_update` (`'sync' => true`) | 두 번째 인자(필터 적용 전 원본 데이터)에서 값을 읽어 저장한다. 코어 저장이 커밋된 뒤, 응답을 만들기 전에 실행된다 |

- 검증 오류는 필드 이름 키로 돌아오므로 화면은 주입 칸 아래에 `_local.errors.{필드}`(관리자) ·
  `_local.profileErrors.{필드}`(마이페이지)로 표시한다.
- 폼이 조회 응답으로 시드되면 저장된 값이 그대로 다시 전송된다. 저장된 값과 같은 값은 다시 검증하지 않아야
  운영자가 선택지를 나중에 비활성화했을 때도 다른 칸만 고친 저장이 막히지 않는다.
- 관리자 경로에서 확장 고유 권한이 필요하면 값이 **바뀔 때만** 확인하고, 없으면 그 필드 키로 검증 오류를 낸다.
- 등록(`POST /api/admin/users`)은 별도 훅(`core.user.create_validation_rules` · `core.user.filter_create_data` ·
  `core.user.after_create`)을 같은 방식으로 쓴다.
- 선례: sirsoft-ecommerce `UserPreferenceCoreSaveListener`(결제 통화·배송국가).

### SEO 훅 활용 예시 — 리뷰 플러그인이 JSON-LD에 리뷰 데이터 주입

```php
<?php

namespace Plugins\Sirsoft\Reviews\Listeners;

use App\Extension\Contracts\HookListenerInterface;

class SeoReviewMetaListener implements HookListenerInterface
{
    public static function getSubscribedHooks(): array
    {
        return [
            'core.seo.filter_meta' => [
                'method' => 'injectReviewJsonLd',
                'priority' => 10,
                'type' => 'filter',  // 필수!
            ],
        ];
    }

    /**
     * SEO 메타에 리뷰 JSON-LD를 주입합니다.
     *
     * @param array $meta 메타 태그 배열
     * @param array $hookMeta 훅 메타 정보 (layoutName, moduleIdentifier 등)
     * @return array 수정된 메타 배열
     */
    public function injectReviewJsonLd(array $meta, array $hookMeta): array
    {
        // 상품 상세 페이지에서만 동작
        if ($hookMeta['moduleIdentifier'] !== 'sirsoft-ecommerce') {
            return $meta;
        }

        $context = $hookMeta['context'] ?? [];
        $productId = $context['route']['id'] ?? null;
        if (! $productId) {
            return $meta;
        }

        // 리뷰 데이터 조회 및 JSON-LD 주입
        $reviews = $this->getReviewAggregate($productId);
        if ($reviews && $meta['jsonLd']) {
            $jsonLd = json_decode($meta['jsonLd'], true);
            $jsonLd['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $reviews['average'],
                'reviewCount' => $reviews['count'],
            ];
            $meta['jsonLd'] = json_encode($jsonLd, JSON_UNESCAPED_UNICODE);
        }

        return $meta;
    }
}
```

### 훅 타입별 동작 비교

| 구분 | Action 훅 | Filter 훅 |
|------|----------|-----------|
| `type` 필드 | 생략 가능 (`'action'` 기본값) | **필수** (`'type' => 'filter'`) |
| 반환값 | 무시됨 | **필수** (다음 필터로 전달) |
| HookManager 메서드 | `doAction()` | `applyFilters()` |
| 사용 목적 | 부가 작업 (로그, 알림, 캐시 등) | 데이터 변형 (필터링, 병합, 제거 등) |

---

## 훅 내부 메커니즘

### 중복 실행 방지 (가드 플래그)

HookManager는 `$dispatching` 배열을 사용하여 동일 훅의 중복 실행을 방지합니다. Laravel Event 시스템과의 하이브리드 동작에서 발생할 수 있는 무한 루프를 차단합니다.

```text
doAction('hook.name')
  → $dispatching['hook.name'] = true  (가드 설정)
  → Event::dispatch('hook.name')
  → 리스너 실행 중 doAction('hook.name') 재호출 시
    → $dispatching 체크 → 스킵 (중복 방지)
  → unset($dispatching['hook.name'])  (가드 해제)
```

### addAction/addFilter 내부 동작

```text
addAction()    → 액션 배열에 추가 + 지금 이벤트 디스패처에 `hook.*` 와일드카드 미러가 없으면 1개 등록
addFilter()    → 필터 배열에 추가 (Laravel 이벤트에는 등록하지 않음)
doAction()     → 배열의 콜백을 우선순위 순으로 실행 → Event::dispatch("hook.{이름}") (바깥 리스너용)
removeAction() → 배열에서 그 콜백만 제거 (같은 훅에 바깥에서 건 Event::listen 리스너는 남음)
clearAction()  → 배열에서 그 훅 전체 제거 + Event::forget("hook.{이름}") (바깥 리스너도 제거)
removeFilter() / clearFilter() → 필터 배열에서만 제거
```

**이벤트 미러 (7.1.5)** — 바깥 코드가 `Event::listen('hook.x')` 로 듣거나 `Event::dispatch('hook.x')` 로 직접 보내는 계약을 위해, 액션은 Laravel 이벤트로도 연결됩니다. 7.1.4 까지는 액션 콜백마다 이름 리스너를 하나씩 걸었고(요청마다 액션 수만큼), 7.1.5 부터는 디스패처당 `hook.*` 와일드카드 리스너 하나가 액션 배열을 읽어 실행합니다. 등록 여부는 디스패처 객체별로 기억하므로 새 앱·테스트의 새 디스패처에도 다시 걸리고, `Event::fake()` 가 감싼 경우에도 실제 디스패처에 두 번 걸리지 않습니다.

- `doAction()` 안에서 나가는 `Event::dispatch` 는 위 가드(`$dispatching`)로 미러가 건너뛰므로 액션은 **정확히 1회** 실행됩니다.
- 바깥에서 `Event::dispatch('hook.x', [$a, $b])` 로 보내면 액션이 doAction 과 같은 우선순위 순·같은 인자로 1회 실행됩니다(7.1.4 까지는 등록 순).
- Laravel 은 이름 리스너를 와일드카드보다 먼저 부르므로, 바깥에서 직접 보낼 때는 같은 이름으로 건 `Event::listen` 리스너가 액션보다 먼저 실행됩니다.
- 액션이 하나라도 등록된 뒤에는 `Event::hasListeners('hook.x')` 가 모든 훅 이름에 참입니다 — 훅 존재 여부 판정에 쓰지 마세요.

---

## 훅 권한 시스템

G7은 훅 실행 시 **권한 체크**를 지원합니다. `permission_hooks` 테이블을 통해 특정 훅을 실행하려면 어떤 권한이 필요한지 매핑할 수 있습니다.

### 하이브리드 권한 체계

```text
┌─────────────────────────────────────────────────────────────┐
│                    권한 체크 레이어                          │
├─────────────────────────────────────────────────────────────┤
│  1단계: permission_hooks (기능 레벨)                        │
│         → 'core.attachment.download' 훅 실행 권한           │
│         → 이 기능 자체를 사용할 수 있는가?                   │
│         → 미매핑 시 모든 사용자 허용                         │
│         → 매핑 시 해당 퍼미션 보유자만 허용                  │
├─────────────────────────────────────────────────────────────┤
│  2단계: role_* (리소스 레벨)                                │
│         → 특정 파일/메뉴에 대한 접근 권한                    │
│         → 이 리소스를 읽을/수정할/삭제할 수 있는가?          │
│         → 현행 로직 유지                                    │
└─────────────────────────────────────────────────────────────┘
```

### permission_hooks 테이블

```php
Schema::create('permission_hooks', function (Blueprint $table) {
    $table->id();
    $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
    $table->string('hook_name')->comment('훅 이름 (예: core.attachment.download)');
    $table->timestamps();

    $table->unique(['permission_id', 'hook_name']);
    $table->index('hook_name');
});
```

### PermissionHook 모델

```php
// app/Models/PermissionHook.php

class PermissionHook extends Model
{
    protected $fillable = ['permission_id', 'hook_name'];

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    /**
     * 특정 훅에 매핑된 권한 ID 목록 조회
     */
    public static function getPermissionsForHook(string $hookName): array
    {
        return static::where('hook_name', $hookName)
            ->pluck('permission_id')
            ->toArray();
    }

    /**
     * 훅에 권한이 매핑되어 있는지 확인
     */
    public static function hasPermissionMapping(string $hookName): bool
    {
        return static::where('hook_name', $hookName)->exists();
    }
}
```

### HookManager의 권한 체크 메서드

```php
// app/Extension/HookManager.php

class HookManager
{
    /**
     * 훅 실행 전 권한 체크
     *
     * @param string $hookName 훅 이름
     * @param User|null $user 사용자 (null이면 비로그인)
     * @return bool 실행 허용 여부
     */
    public static function checkHookPermission(string $hookName, ?User $user): bool
    {
        // 1. 훅에 매핑된 권한이 없으면 모든 사용자 허용
        if (!PermissionHook::hasPermissionMapping($hookName)) {
            return true;
        }

        // 2. 비로그인 사용자는 권한 매핑된 훅 실행 불가
        if ($user === null) {
            return false;
        }

        // 3. 관리자는 모든 훅 실행 가능
        if ($user->hasRole('admin')) {
            return true;
        }

        // 4. 사용자의 역할에 해당 권한이 있는지 확인
        $requiredPermissionIds = PermissionHook::getPermissionsForHook($hookName);

        return $user->roles()
            ->whereHas('permissions', function ($query) use ($requiredPermissionIds) {
                $query->whereIn('permissions.id', $requiredPermissionIds);
            })
            ->exists();
    }

    /**
     * 권한 체크 후 Action 실행
     *
     * @param string $hookName 훅 이름
     * @param User|null $user 사용자
     * @param mixed ...$args 훅 인자
     * @return bool 실행 성공 여부
     */
    public static function doActionWithPermission(string $hookName, ?User $user, ...$args): bool
    {
        if (!static::checkHookPermission($hookName, $user)) {
            return false;
        }

        static::doAction($hookName, ...$args);
        return true;
    }

    /**
     * 권한 체크 후 Filter 적용
     *
     * @param string $hookName 훅 이름
     * @param User|null $user 사용자
     * @param mixed $value 필터링할 값
     * @param mixed ...$args 추가 인자
     * @return mixed 필터링된 값 (권한 없으면 원본 반환)
     */
    public static function applyFiltersWithPermission(string $hookName, ?User $user, $value, ...$args)
    {
        if (!static::checkHookPermission($hookName, $user)) {
            return $value;
        }

        return static::applyFilters($hookName, $value, ...$args);
    }
}
```

### 훅에 권한 매핑하기

```php
// 시더 또는 관리자 기능에서

// 'attachment.download' 권한을 'core.attachment.download' 훅에 매핑
$permission = Permission::where('identifier', 'attachment.download')->first();

PermissionHook::create([
    'permission_id' => $permission->id,
    'hook_name' => 'core.attachment.download',
]);
```

### 권한 매핑 해제 (모든 사용자 허용)

```php
PermissionHook::where('hook_name', 'core.attachment.download')->delete();
```

### Service에서 사용 예시

```php
// app/Services/AttachmentService.php

public function download(int $id, ?User $user): ?Attachment
{
    // 1단계: 기능 레벨 권한 체크 (permission_hooks)
    if (!HookManager::checkHookPermission('core.attachment.download', $user)) {
        throw new AuthorizationException(__('attachment.download_permission_denied'));
    }

    $attachment = $this->repository->findById($id);

    // 2단계: 리소스 레벨 권한 체크 (role_attachments)
    if (!$this->checkResourcePermission($user, $attachment, AttachmentPermissionType::Read)) {
        throw new AuthorizationException(__('attachment.resource_access_denied'));
    }

    return $attachment;
}
```

### 권한 체크 흐름 요약

```text
┌─────────────────────────────────────────────────────────────┐
│  checkHookPermission() 흐름                                 │
├─────────────────────────────────────────────────────────────┤
│  1. permission_hooks에 훅 매핑 확인                         │
│     → 매핑 없음: 모든 사용자 허용 (return true)             │
├─────────────────────────────────────────────────────────────┤
│  2. 비로그인 사용자                                          │
│     → 매핑 있으면 거부 (return false)                       │
├─────────────────────────────────────────────────────────────┤
│  3. 관리자(admin) 역할                                       │
│     → 모든 훅 실행 허용 (return true)                       │
├─────────────────────────────────────────────────────────────┤
│  4. 사용자 역할의 권한 확인                                  │
│     → 매핑된 권한 보유 여부 반환                            │
└─────────────────────────────────────────────────────────────┘
```

---

### SEO 캐시 무효화 리스너

모듈의 CRUD 훅에서 SEO 캐시를 무효화하는 패턴:

| 훅 | 리스너 메서드 | 무효화 대상 |
|----|-------------|-----------|
| `[module].product.after_create` | `onProductChange` | 해당 URL + 목록/카테고리 |
| `[module].product.after_update` | `onProductUpdate` | 해당 URL + 목록 |
| `[module].*.after_delete` | `onProductChange` | 전체 관련 캐시 |

캐시 무효화 시 `app(CacheInterface::class)->forget('seo.sitemap')` 도 함께 호출 (드라이버가 `g7:core:` 접두사 자동 적용)

> 구현 상세: [seo-system.md](../backend/seo-system.md)

---

## 관련 문서

- [공개 훅 목록](hook-catalog.md) - 코어·번들 확장이 발화하는 훅 전부 (자동 생성)
- [모듈 개발 기초](module-basics.md) - 모듈에서 훅 리스너 등록
- [Service-Repository 패턴](../backend/service-repository.md) - Service에서 훅 실행 패턴
- [활동 로그 시스템](../backend/activity-log.md) - 활동 로그 Listener 작성 패턴, Per-Item Bulk 로깅 규칙
- [권한 시스템](permissions.md) - Permission, Role 체계
- [확장 시스템 인덱스](README.md) - 전체 확장 시스템 개요
