# 알림 시스템 (Notification System)

> 그누보드7 알림 시스템의 아키텍처와 확장 가이드

## TL;DR (5초 요약)

```text
1. GenericNotification 범용 클래스 1개로 모든 알림 처리 (개별 클래스 불필요)
2. notification_definitions 테이블 = 알림 타입 SSoT (채널, 훅, 변수 정의)
3. notification_templates 테이블 = 채널별 독립 템플릿 + 수신자 (mail/database/fcm)
4. 훅 기반 트리거: NotificationHookListener가 template별 독립 발송
5. 수신자 설정: template.recipients JSON으로 채널별 독립 수신자 (5종 타입)
6. 채널 확장: 채널 제공 확장은 코어 훅 `core.notification.channels` 하나에 답하고(도메인 비인지), 도메인은 `{hookPrefix}.notification.channels`로 좁힌다
7. 전칭 규칙: 사용자·운영자에게 나가는 모든 발송 메시지는 알림 시스템의 정의·템플릿·채널 설정·디스패처를 경유한다.
   별도 발송 경로·별도 메시지 정의 테이블을 만들지 않는다. 예외는 아래 「예외」 표에 이유와 함께 등재해야 한다
8. 본인인증 메일(인증번호·인증 링크)도 알림 정의다 — category=identity (7.1.0~, 아래 「본인인증 알림」)
```

> **본인인증 메일도 이 시스템을 쓴다(7.1.0~)**: 예전의 별도 메시지 테이블(`identity_message_definitions`·`identity_message_templates`)은
> 7.1.0 에서 알림 정의(`category = 'identity'`)로 통합되었습니다. 규칙·폴백·마스킹은 아래 [본인인증 알림](#본인인증-알림-categoryidentity) 절,
> 확장 개발자용 요약은 [identity-messages.md](identity-messages.md) 에 있습니다.

### 발송 경로 단일화

| ❌ 금지 | ✅ 올바른 사용 |
|---|---|
| 서비스·리스너에서 `Mail::to()->send()`·`Mail::raw()`·`Notification::route()` 로 직접 보내기, 기능 전용 `*_message_definitions`·`*_mail_templates` 테이블 만들기 | 알림 정의를 선언(`config('core.notification_definitions')` 또는 확장 `getNotificationDefinitions()`)하고 `GenericNotification` 을 `notify()`/`NotificationDispatcher` 로 보낸다 |

직접 보내면 운영자가 끈 채널로도 메일이 나가고(채널 토글 무시), 발송 로그(`notification_logs`)가 남지 않으며, 문구를 관리 화면에서
고칠 수 없습니다. 같은 이유로 기능마다 메시지 정의 테이블을 따로 두면 언어팩·기본값 복원·편집 화면을 기능 수만큼 다시 만들게 됩니다.

**예외** — 아래만 알림 시스템을 거치지 않습니다. 새 예외는 이 표에 이유와 함께 추가합니다.

| 대상 | 이유 |
|---|---|
| `SettingsService::sendTestMail()` (환경설정 > 메일 [테스트 메일 발송]) | 입력 중인 SMTP 설정 자체를 시험하는 기능이다 — 알림 채널이 꺼져 있어도, 저장 전 설정으로도 보내야 의미가 있다 |
| `App\Models\MailTemplate` (호환 심) | 테이블 없는 빈 모델이다. 업데이트 도중 메모리에 남은 옛 코드가 클래스를 찾다 죽지 않게 남겨 둔 것으로, 발송·정의에 쓰지 않는다 |
| `Database\Seeders\IdentityMessageDefinitionSeeder` (호환 심) | 아무것도 하지 않는 시더다. 7.0.x 에서 7.1.0 으로 올리는 업데이트 프로세스는 메모리에 남은 옛 코어 설정 재동기화 코드를 실행하고, 그 코드가 이 클래스를 만든다 — 클래스가 없으면 업데이트는 진행되지만 업데이트 로그에 재시딩 실패 경고가 남아 운영자를 오도하므로 이름만 남겼다. 본인인증 정의는 `NotificationDefinitionSeeder` 가 시드한다 |

---

## 아키텍처 개요

### Before vs After

```text
Before (기존):
  17개 개별 Notification 클래스 → 각각 toMail() 하드코딩 → mail 채널만
  mail_templates 테이블 → mail 전용 템플릿
  BoardNotificationChannelListener → Board만 채널 설정 가능

After (현재):
  GenericNotification 1개 → DB 설정 기반 → 다채널 동시 발송
  notification_definitions 테이블 → 알림 타입 정의 (채널, 훅, 변수)
  notification_templates 테이블 → 채널별 독립 템플릿
  코어 채널 관리 API → 전체 모듈 공용
```

### 핵심 테이블

**notification_definitions** — 알림 타입 정의 (SSoT)

| 컬럼 | 설명 |
|------|------|
| type | 알림 타입 (unique): welcome, order_confirmed 등 |
| hook_prefix | 훅 접두사: core.auth, sirsoft-ecommerce 등 |
| extension_type | 확장 타입: core, module, plugin |
| extension_identifier | 확장 식별자 |
| category | 분류 (7.1.0~): `identity`(본인인증 메일 문구) 또는 null(일반 알림). 관리 화면 분류 칩·발송 로그 마스킹이 이 값을 본다 |
| name | 다국어 이름 (JSON) |
| variables | 사용 가능 변수 메타데이터 (JSON) |
| channels | 활성 채널 배열 (JSON): ["mail", "database"] |
| hooks | 트리거 훅 목록 (JSON): ["core.auth.after_register"] |
| is_active | 활성 여부 |

**notification_templates** — 채널별 템플릿

| 컬럼 | 설명 |
|------|------|
| definition_id | 알림 정의 FK |
| channel | 채널: mail, database, fcm |
| subject | 다국어 제목 (JSON) |
| body | 다국어 본문 (JSON) |
| is_active | 해당 채널 활성 여부 |
| user_overrides | 사용자 수정 필드 목록 |
| unique | (definition_id, channel) |

### GenericNotification 클래스

**위치**: `app/Notifications/GenericNotification.php`

```php
$user->notify(new GenericNotification(
    type: 'welcome',
    hookPrefix: 'core.auth',
    data: ['name' => '홍길동', 'app_name' => config('app.name'), ...],
    extensionType: 'core',
    extensionIdentifier: 'core',
));
```

**3계층 구조**:

| 메서드 | 채널 | 동작 |
|--------|------|------|
| `via()` | - | notification_definitions.channels 조회 + Filter 훅 적용 |
| `toMail()` | mail | notification_templates(mail) 조회 → DbTemplateMail 생성 |
| `toArray()` | database | notification_templates(database) 조회 → 변수 치환 |
| `__call()` | 기타 | Filter 훅으로 위임 (fcm 등 미래 채널) |

### 발송 흐름

```text
1. Listener에서 GenericNotification 생성 + $user->notify() 호출
2. via() → notification_definitions에서 채널 조회 → Filter 훅 적용
   → NotificationChannelService 필터 (확장 단위 채널 토글 OFF 채널 제외) ← 0단계
   → ChannelReadinessService 필터 (미설정 채널 제외)
   → NotificationTemplateService 필터 (활성 템플릿 없는 채널 제외)
   → skipped 채널 → notification_logs에 사유 기록
3. toMail() → notification_templates(mail) 조회 → replaceVariables() → DbTemplateMail
4. toArray() → notification_templates(database) 조회 → replaceVariables() → 배열
```

> **템플릿 없는 채널 자동 제외**: 채널이 활성(channels 배열 포함)이고 readiness도 통과해도, 해당 채널에 활성 템플릿이 없으면 via()에서 제외됩니다. 이로써 빈 subject/body가 DB에 저장되는 것을 방지합니다.

### 확장 단위 채널 전역 토글 (channel_disabled_by_extension)

코어/모듈/플러그인 환경설정 > "알림 채널 관리"의 토글이 OFF인 채널은 발송 경로 0단계에서 차단됩니다 — 활성 템플릿 존재 여부와 무관하게 제외되며 `notification_logs`에 `channel_disabled_by_extension` 사유로 skipped 기록됩니다.

**저장 위치** (확장별 독립):

| 확장 타입 | 저장소 | 키 |
|----------|--------|-----|
| 코어 | `settings` 테이블 (`SettingsService`) | `notifications.channels` |
| 모듈 | 모듈 settings (`ModuleSettingsService`) | `notifications.channels` |
| 플러그인 | 플러그인 settings (`PluginSettingsService`) | `notifications.channels` |

**스키마**: `[{id: string, is_active: boolean, sort_order?: number}]`

**조회 API**: `NotificationChannelService::isChannelEnabledForExtension($extensionType, $extensionIdentifier, $channelId)` — 단일 진입점. 엔트리가 없는 채널은 기본 `true`(활성) 반환 — 하위호환 + 플러그인이 추가한 신규 채널 기본 활성 보장.

**훅 필터**: `core.notification.channel_enabled` — 시그니처 `(bool $enabled, string $extensionType, ?string $extensionIdentifier, string $channelId)`. 플러그인이 동적으로 재정의 가능.

**메모이제이션**: 같은 요청 내 동일 조합 반복 조회는 in-memory 캐시. `clearChannelEnabledCache()`로 초기화.

### 언어팩 다국어 보강

`notification_definitions` 는 **다국어 데이터 직접 보유 SSoT** (config/core.php 의 각 entry 가 `name`/`description`/`templates.subject`/`templates.body` 의 ko/en 배열) — lang pack seed 대상.

흐름:

```text
NotificationDefinitionSeeder 실행 (코어)
    ↓
config('core.notification_definitions') 로드
    ↓
applyFilters('seed.notifications.translations', $definitions)
    ↓
LanguagePackSeedInjector::injectNotifications($definitions)
    ↓ 활성 코어 ja 언어팩의 seed/notifications.json 로드
    ↓ 각 entry 에 ja 키 병합 (이미 존재하는 ko/en 보존)
    ↓
applyFilters('core.notification.filter_seed_definitions', $list, $context)   ← 공통 시딩 훅 (7.1.0)
    ↓ type 을 담은 순차 배열 + 소유자 컨텍스트 — 채널 제공 확장이 자기 채널 template 을 더함
    ↓
NotificationSyncHelper::syncDefinition() — DB upsert
    ↑ user_overrides 마킹된 필드는 운영자 수정값 보존
```

모듈/플러그인 측: `ModuleManager::syncModuleNotificationDefinitions` / `PluginManager::syncPluginNotificationDefinitions` 가 동일 패턴 (`seed.{id}.notifications.translations` 필터 → 공통 시딩 훅 순서로 발화).

### 공통 시딩 훅 (7.1.0)

`core.notification.filter_seed_definitions` 는 코어·모든 모듈·플러그인의 알림 정의가 저장되기 직전 한 번 발화하는
코어 필터입니다(`NotificationSyncHelper::applySeedDefinitionsFilter()` 가 단일 진입점, 상수 `SEED_DEFINITIONS_FILTER`).

- 인자: `(array $definitions, array $context)` — 정의는 `type`·`extension_type`·`extension_identifier` 를 담은 순차 배열,
  컨텍스트는 `['extension_type' => 'core'|'module'|'plugin', 'extension_identifier' => 식별자]`.
- 문자·알림톡처럼 채널을 제공하는 확장은 도메인 이름을 모른 채 이 훅 하나에 답해 회원 대상 정의에 자기 채널 template 을
  더합니다. 도메인별 `seed.{id}.notifications.translations` 는 언어팩 병합 전용이라 채널 확장이 구독하지 않습니다.
- 수신자가 이메일 주소뿐인 정의(전화번호가 없는 비회원 수신자 — 판매자 주문 알림 등)는 `'mail_only' => true` 를 선언합니다.
  채널 확장은 이 정의에 문자·알림톡 template 을 더하지 않습니다(비즈뿌리오 1.2.3+).
- 훅이 더한 template 은 시딩 주체가 자기 선언처럼 저장하므로 `cleanupStaleTemplates` 에서 지워지지 않습니다.
- 리스너가 빈 목록이나 배열이 아닌 값을 돌려주면 원본으로 시딩합니다(소유자 정의 전량 삭제 방어). 소유자 필드는
  시딩 주체가 다시 채우므로 리스너가 바꿀 수 없습니다.
- 채널 확장을 켤 때 이미 저장된 정의에 훅을 다시 태우는 공개 진입점:
  `ModuleManager::resyncActiveModuleNotificationDefinitions()` / `PluginManager::resyncActivePluginNotificationDefinitions()`.
  설치·활성 확장의 알림 정의만 설치본 기준으로 재동기화하고(`_bundled`·역할·권한·메뉴 무관), `user_overrides` 는 보존합니다.
  코어 정의는 `NotificationDefinitionSeeder` 를 다시 실행합니다. 반환값: `['synced' => 식별자[], 'failed' => [식별자 => 사유]]`.

상세 계약: [훅 시스템 — 알림 정의 시딩 계약](../extension/hooks.md#알림-정의-시딩-계약-710).

신규 lang pack 추가 시 운영자가 수정하지 않은 키만 자동 보강. 운영자 편집값은 user_overrides 로 보존되어 시더 재실행/lang pack 재설치에도 덮어써지지 않음.

---

## 훅 기반 트리거

### NotificationHookListener

**위치**: `app/Listeners/NotificationHookListener.php`

notification_definitions의 hooks 필드에 정의된 훅을 동적으로 구독합니다.

```text
notification_definitions 레코드:
  type: "order_confirmed"
  hooks: ["sirsoft-ecommerce.order.after_confirm"]

→ NotificationHookListener가 부팅 시 모든 정의된 훅을 구독
→ 훅 발화 시 → definition 조회 → GenericNotification 생성 → 발송
```

**데이터 추출**: `{hookPrefix}.notification.extract_data` Filter 훅으로 수신자와 데이터를 추출합니다.

### 상태별 알림은 상태마다 고유 훅이 필요하다

`NotificationHookListener` 는 정의의 `hooks` 에 적힌 이름을 **그대로** 구독한다 — 그 훅이 발화하면 그 훅에 묶인 정의가 **전부** 발송된다. 그래서 여러 상태를 하나의 전이 훅(`*.status_changed` 등)에 묶으면, 어떤 상태로 옮겨도 그 훅에 묶인 알림이 한꺼번에 나간다.

| ❌ 금지 | ✅ 올바른 사용 |
|--------|---------------|
| 상태 N종의 정의를 공통 전이 훅 하나에 묶기 | 상태마다 고유한 알림 전용 훅(`{도메인}.notify_{상태}` 등)을 두고 매핑 리스너가 전이 훅을 받아 그 하나만 발화 |
| 매핑 기준을 재조회한 모델의 현재 상태로 삼기 | 발화 측이 넘긴 **전이 시점 목표 상태**(스칼라)로 판정 — 리스너는 큐로 디스패치되고 워커가 모델을 PK 로 재조회하므로, 큐가 밀린 사이 또 전이되면 엉뚱한 알림이 나간다 |
| 발화 목록과 정의 목록을 각각 손으로 유지 | 한쪽을 정본으로 두고 다른 쪽이 읽게 한다 — 갈라지면 **발화되는데 정의가 없거나(무음) 정의만 있고 아무도 발화하지 않는다(사문)** |
| 같은 사실을 알리는 도메인 훅과 알림 훅을 둘 다 정의에 묶기 | 알림 소스는 하나로 — 두 훅이 같은 순간에 발화하는 경로가 있으면 같은 고객이 두 통을 받는다 |

발화 측이 이 규칙을 따른 예: 주문 축은 `order.after_status_change` 를 `OrderStatusNotificationListener` 가 받아 `order.after_ship` 등 순수 알림 훅으로 옮기고, 정의는 그 알림 훅에만 묶는다.

### 큐 워커에서의 사용자/로케일 컨텍스트

알림 발송 리스너는 기본적으로 큐로 디스패치되며, 큐 워커는 별도 프로세스라 `Auth::user()`/`App::getLocale()`이 모두 리셋됩니다. 그러나 G7은 디스패치 시점의 컨텍스트를 자동 복원하므로 다음이 보장됩니다:

- 알림 발송 로그(`NotificationLogListener`)의 행위자가 실제 트리거한 사용자로 정상 기록

리스너 코드는 변경 불필요 — 평소처럼 `Auth::user()`, `__('...')` 호출하면 됩니다.

#### 알림 언어는 수신자 기준

알림 본문/제목의 렌더 언어는 요청자(트리거한 관리자/사용자)의 app locale 이 아니라 **수신자 본인 언어(`users.language`)** 로 결정됩니다. 관리자가 한국어 UI 에서 영어 사용자에게 주문 알림을 보내도, 그 알림은 수신자 언어로 렌더됩니다.

- `User` 는 Laravel `HasLocalePreference` contract 를 구현하며, `preferredLocale()` 이 `users.language`(SSoT)를 반환합니다. 빈값/미지원 로케일이면 `config('app.locale')` 으로 폴백합니다 (요청자 locale 폴백 없음).
- 비회원(`GuestNotifiable`)도 동일 contract 를 구현하며, 발송 트리거 시점에 저장된 로케일(예: 주문 시 `orderer_locale`)을 `guest_recipient.locale` 로 받아 `preferredLocale()` 이 반환합니다. 미저장 시 `app locale` 폴백.
- 렌더 3지점(`GenericNotification::toMail`/`toArray`, `NotificationDispatcher::resolveRenderedContent`)은 `BaseNotification::resolveNotifiableLocale($notifiable)` 헬퍼로 수신자 선호 로케일을 우선 해석합니다. 알림 렌더에서 `$notifiable->locale` 을 직접 참조하지 않습니다 (해당 속성은 존재하지 않아 항상 폴백됨).

> 자세한 동작은 [extension/hooks.md "사용자 컨텍스트 자동 복원"](../extension/hooks.md) 참조

---

## 수신자 설정 (Recipients)

### 개요

`notification_templates.recipients` JSON 컬럼으로 **채널별 독립 수신자**를 DB에서 설정합니다.
동일한 알림 정의라도 메일과 사이트내 알림에 서로 다른 수신자를 지정할 수 있습니다.

### 수신자 타입

| type | 설명 | value | 예시 |
|------|------|-------|------|
| `trigger_user` | 이벤트 유발자 (회원 User 또는 비회원 게스트) | - | 주문자, 가입자 |
| `related_user` | 관련 사용자 | relation 키 | 문의 작성자 |
| `role` | 역할 기반 | role identifier | admin, manager |
| `specific_users` | 특정 사용자 | user UUID 배열 | ["uuid1", "uuid2"] |
| `site_admin_email` | 사이트 관리자 이메일 (환경설정 > 일반 `general.admin_email`) | - | 운영 담당 메일함 |

> `site_admin_email`(7.2.0)은 설정의 관리자 이메일 한 곳을 **비회원 수신자**(`GuestNotifiable::fromSiteAdminEmail()`)로 만든다 — 비회원을 허용하는 채널(메일)만 받고, 사이트 알림처럼 회원 계정이 필요한 채널은 건너뛴다. 권한을 묻는 치환(관리자 화면 주소 등)은 `NotificationRecipientCapability` 가 거짓으로 판정한다. 값이 비었거나 형식이 틀리면 그 규칙은 0명이고 `Log::warning` 을 남긴다.

> `trigger_user` 는 회원/비회원을 동일 규칙으로 처리합니다. context 에 `trigger_user_id` 가 있으면 회원(User), 없고 표준 키 `guest_recipient` 가 있으면 비회원([비회원 발송](#비회원게스트-알림-발송) 참조)으로 해석됩니다.

### JSON 구조

```json
[
  {"type": "trigger_user"},
  {"type": "role", "value": "admin", "exclude_trigger_user": true},
  {"type": "related_user", "relation": "author"},
  {"type": "specific_users", "value": ["uuid1", "uuid2"]}
]
```

### 발송 흐름

`NotificationHookListener.dispatch()`에서 채널별 독립 발송:

1. `extract_data` 필터로 data/context 추출
2. definition의 **활성 templates를 순회**
3. 각 template의 `recipients`로 수신자 결정 → `NotificationRecipientResolver`
4. recipients 미설정 시 extract_data의 notifiables로 fallback (레거시 호환)
5. 채널별 독립 `GenericNotification(channel: template.channel)` 발송

### NotificationRecipientResolver

**위치**: `app/Services/NotificationRecipientResolver.php`

recipients 규칙 배열을 해석하여 `Collection<User>`를 반환합니다.

```php
// 시그니처: 순수 규칙 배열 + 컨텍스트
$resolver->resolve(array $rules, array $context): Collection
```

- `exclude_trigger_user: true` 규칙이 있으면 최종 수신자에서 이벤트 유발자를 제외
- 동일 사용자가 여러 규칙에 중복되면 자동 중복 제거
- role 타입에서 역할 사용자가 없으면 superAdmin으로 폴백

### extract_data 필터

모듈/플러그인은 `{hookPrefix}.notification.extract_data` 필터를 구현하여 알림 데이터와 컨텍스트를 제공합니다:

```php
// 반환 형태
return [
    'notifiable' => null,       // 단일 수신자 (레거시 fallback)
    'notifiables' => null,      // 수신자 배열 (레거시 fallback)
    'data' => [...],            // 알림 변수 데이터
    'context' => [              // 수신자 결정용 컨텍스트
        'trigger_user_id' => $userId,
        'trigger_user' => $user,
        'related_users' => ['author' => $author],
    ],
];
```

### {recipient_name} 플레이스홀더

자료 추출 리스너는 받는 사람의 이름을 직접 읽어 넣지 않습니다. `data` 의 이름 칸에 `{recipient_name}`(`NotificationHookListener::RECIPIENT_NAME_PLACEHOLDER`)을 넣어 두면 발송 직전에 받는 사람마다, 채널마다 그 사람의 표시 이름으로 바뀝니다.

```php
'data' => [
    'name' => NotificationHookListener::RECIPIENT_NAME_PLACEHOLDER,
    'app_name' => config('app.name'),
],
```

- 값이 `{recipient_name}` 인 칸은 키 이름과 무관하게 모두 바뀝니다(`name` 이 아닌 키에 넣어도 됩니다).
- 이름은 표시 이름 영역 `core:notification:{채널}` 로 계산합니다(7.2.0). 운영자가 환경설정의 회원 탭에서 메일과 사이트 알림을 다르게 정하면 같은 사람에게 채널마다 다른 이름이 나갑니다. 채널 설정이 없으면 알림 공통(`core:notification`), 그것도 없으면 사이트 기본을 따릅니다. 채널 목록에 없는 채널은 알림 공통 영역으로 계산합니다.
- 설정을 바꾸지 않은 사이트는 모든 영역이 「이름」이라 종전처럼 회원 이름이 나갑니다. 이름을 받지 않는 사이트의 회원은 닉네임, 아이디 가림 순서의 값이 나갑니다.
- 회원이 아닌 수신자(비회원 주문 알림 등)는 수신자가 가진 이름이 그대로 나갑니다.
- 수신자가 묶음 크기를 넘어 자식 잡으로 나뉘어도 같은 규칙으로 계산합니다.
- 뒤따르는 필터 `{hook_prefix}.notification.personalize_data` 의 인자(`$data, $notifiable, $type, $context, $args`)는 그대로입니다. 구독자는 이름이 이미 바뀐 `$data` 를 받습니다.
- 메일의 받는 사람 이름(To)도 메일 채널의 표시 이름입니다. 발송 이력에 남는 `recipient_name` 은 그 시점의 관리자 화면 영역(`core:admin`) 표시 이름입니다.

받는 사람이 아닌 다른 회원의 이름(글쓴이, 댓글 작성자 등)을 `data` 에 실을 때는 알림 공통 영역으로 계산합니다.

```php
use App\Notifications\RecipientDisplayName;

'data' => [
    'name' => NotificationHookListener::RECIPIENT_NAME_PLACEHOLDER,
    'comment_author' => app(RecipientDisplayName::class)->ofMember($comment->user, $comment->author_name),
],
```

| 메서드 | 쓰임 |
| --- | --- |
| `forChannel(object $notifiable, ?string $channel)` | 받는 사람의 그 채널 표시 이름 |
| `ofMember(?User $user, ?string $guestName = null)` | 받는 사람이 아닌 회원의 이름. 회원이 없으면 넘겨준 이름 |
| `forLog(object $notifiable)` | 발송 이력에 남길 이름 |
| `areaForChannel(?string $channel)` | 채널의 표시 이름 영역 키 |

### 회원 항목 변수 (7.2.0)

템플릿의 제목, 본문, 이동 주소에서 받는 회원의 항목 값을 변수로 쓸 수 있습니다.

| 변수 | 값 |
| --- | --- |
| `{member.display_name}` | 받는 사람의 그 채널 표시 이름 (`{recipient_name}` 자리표시자가 바뀐 값과 같습니다) |
| `{member.<키>}` | 코어와 확장이 선언한 회원 항목의 값 (예: `{member.nickname}`, `{member.mobile}`) |
| `{member.custom.<키>}` | 운영자가 환경설정의 회원 탭에서 추가한 항목의 값 |

- 템플릿이 실제로 참조한 변수만 채웁니다. 참조가 없으면 항목 값을 읽지 않습니다.
- 값은 수신자 묶음마다 한 번에 읽습니다(수신자 수만큼 조회하지 않습니다).
- 「관리자만 열람」 항목과 파일, 이미지 항목은 변수가 되지 않습니다. 템플릿에 적어도 빈 글자로 나갑니다.
- 지워졌거나 꺼진 항목의 변수도 빈 글자로 나갑니다(자리표시자가 글자 그대로 나가지 않습니다).
- 회원이 아닌 수신자는 `{member.display_name}` 에 수신자가 가진 이름이 들어가고 나머지는 빈 글자입니다.
- 값은 받는 사람의 언어로 만든 보기용 글자입니다(선택 항목은 선택지 이름).
- 알림 `data` 가 같은 키(`member.…`)를 이미 실었으면 그 값을 그대로 둡니다.
- 본인인증 알림(`identity.` 로 시작하는 종류)은 받는 사람이 회원으로 정해지기 전에 나가므로 회원 항목 변수를 쓰지 않습니다.

필터:

| 필터 | 인자 | 쓰임 |
| --- | --- | --- |
| `core.notification.filter_member_variable_keys` | `array $keys, string $type, string $channel` | 채울 변수 이름 목록(예: `member.custom.job`). 자기 문구를 바깥 서비스에 등록해 두어 코어가 템플릿을 읽지 못하는 확장 채널이 이름을 보탭니다. `member.` 로 시작하지 않는 이름은 버립니다 |
| `core.notification.filter_template_variables` | `array $variables, NotificationDefinition $definition` | 템플릿 편집 화면의 변수 목록(`[{key, description, group?}]`). 코어가 정의의 선언 변수 뒤에 회원 공통 변수(`group: member`)를 덧붙인 다음 이 필터를 태웁니다 |

```php
// 확장 채널: 이 채널의 문구가 쓰는 회원 변수를 알려 준다
HookManager::addFilter('core.notification.filter_member_variable_keys', function (array $keys, string $type, string $channel) {
    return $channel === 'vendor_push' ? [...$keys, 'member.nickname'] : $keys;
});
```

**없는 변수 경고**: 템플릿 저장(`PUT /api/admin/notification-templates/{template}`) 응답의 `data.warnings` 에 지금 없는 회원 항목 변수가 실립니다. 저장은 그대로 됩니다. 항목은 `{step: "template_variable", target: "member.custom.job", message, level: "warning"}` 모양이고 없으면 빈 배열입니다. 확장이 `core.notification.filter_template_variables` 로 더한 `member.…` 변수는 있는 것으로 봅니다.

### 언어별 변수 값 (7.2.0)

제목·본문 틀은 수신자 언어로 고르지만, 변수 값이 문자열이면 알림을 일으킨 요청의 언어 그대로 들어갑니다. 연동 이름·상품명처럼 언어마다 다른 값은 `data` 에 `{로케일: 문자열}` 배열로 넣습니다.

```php
'data' => [
    'idp_label' => ['ko' => '회사 계정', 'en' => 'Company account'],
    'count' => 3,
],
```

- 값은 수신자 언어 → 사이트 기본 언어 → 영어 → 첫 유효값 순으로 고릅니다(빈 문자열·공백은 없는 값으로 봅니다).
- 메일·사이트 알림의 제목·본문·`click_url`, 사이트 알림에 저장되는 `data`, 확장 채널 필터(`to_{채널}`)로 넘어가는 `data` 가 모두 같은 값을 씁니다.
- 키가 로케일 모양(`ko`, `en`, `ja`, `zh-CN` …)이고 값이 문자열·숫자인 배열만 언어별 값으로 봅니다. 그 밖의 배열은 치환하지 않고 `{key}` 를 그대로 둡니다.
- 문자열·숫자 변수는 종전과 같습니다.

### 메일 본문의 변수 이스케이프 (7.2.3)

메일 본문은 HTML 입니다. 7.2.2 까지는 치환이 값을 그대로 끼워 넣어, 고객이 주문자 이름·주소·문의 내용에 적은 태그(`<a href=…>`·`<img>`·`<div style=…>`)가 메일에서 링크·이미지·서식으로 해석됐습니다. 7.2.3 부터 **메일 본문**에 넣는 변수 값은 `e()` 로 이스케이프합니다 — 메일에는 고객이 친 글자가 그대로 보입니다.

- 이스케이프는 메일 본문 치환(`GenericNotification::toMail`, 발송 기록의 본문)에만 걸립니다. 제목(메일 머리글)·사이트 알림·문자·알림톡·확장 채널로 넘기는 `data` 는 HTML 이 아니라 그대로입니다.
- **일부러 HTML 을 넣는 변수**(표·링크 문단·`nl2br` 결과)는 값을 `Illuminate\Support\HtmlString` 으로 감쌉니다. 감싼 값은 이스케이프하지 않고 그대로 들어가므로, 그 안의 사용자 글은 감싸는 쪽이 `e()` 로 이스케이프해야 합니다.

```php
use Illuminate\Support\HtmlString;

'data' => [
    'customer_name' => $order->getOrdererName(),            // 글자 — 메일에서 이스케이프된다
    'message' => new HtmlString(nl2br(e($message))),         // HTML — 안의 글은 직접 e()
],
```

- `HtmlString` 값은 사이트 알림의 저장 `data`·확장 채널 `data` 로 넘어갈 때 글자(HTML 원문)로 바뀝니다(JSON 으로 저장 가능). 여러 수신자로 나눠 큐로 보낼 때도 표시가 지켜집니다(`HookArgumentSerializer`).
- 옛 코어(7.2.2 이하)는 `HtmlString` 을 글자로 바꿔 그대로 넣으므로, 확장이 감싸 두면 옛 코어와 새 코어에서 같은 메일이 됩니다. 반대로 이미 `e()` 로 이스케이프한 글자를 감싸지 않고 넘기면 7.2.3 에서 두 번 이스케이프되어 `&amp;lt;` 가 보입니다.
- 블록 HTML 자리표시자의 문단 걷기(`<p>{notice_sections}</p>`)는 `HtmlString` 값에만 일어납니다 — 이스케이프한 글자에는 블록 태그가 없습니다.

### 알림 변수의 번역 문구 (7.1.5)

알림 데이터는 그 알림을 일으킨 요청(또는 예약 작업) 안에서 한 번 만들어 모든 수신자에게 씁니다. 상태 이름 같은 번역 문구를
`__()`·`$enum->label()` 로 그때 번역해 넣으면 **그 요청의 언어**로 굳어, 다른 언어 수신자의 메일에 섞입니다(영어 메일 본문에
한국어 상태 이름). 번역 문구는 지원 언어마다 만든 묶음으로 넘깁니다 — 치환(`replaceVariables`)이 수신자 언어로 고르고, 없으면
사이트 기본 언어 → 영어 순으로 대신합니다(`LocalizedValue` 규칙).

```php
use App\Support\LocalizedValue;

$data['status_label'] = LocalizedValue::translateAll(fn () => $run->status->label()); // ['ko' => '…', 'en' => '…']
```

코어 7.1.4 이하를 함께 지원하는 확장은 `method_exists(LocalizedValue::class, 'translateAll')` 로 확인하고, 없으면 종전처럼
문자열을 넘깁니다(옛 코어의 치환은 배열 값을 받지 못합니다).

### 알림 변수의 날짜·시각

DB 와 `config('app.timezone')` 은 UTC 입니다. 알림 변수에 날짜·시각을 넣을 때 시간대를 정하지 않으면 UTC 값이 그대로
본문에 들어가, 같은 값을 보여 주는 화면(사이트 시각)과 시간대 차이만큼 어긋납니다.

- **확장(모듈·플러그인)의 알림 데이터는 사이트 기본 시간대로 만듭니다** (관리자 › 환경설정 › 일반의 시간대 =
  `config('app.default_user_timezone')`). 보는 사람 시간대(`TimezoneHelper::toUser*`)를 쓰지 않는 이유는, 알림 데이터가
  **그 알림을 일으킨 요청** 안에서 만들어지기 때문입니다. 관리자가 배송·교환을 처리하면 관리자 시간대가 고객 알림에 들어가고,
  큐·콘솔에서 만들어지면 사이트 시간대로 떨어져 같은 알림이 경로마다 달라집니다.
- **코어의 단일 수신자 알림**(비밀번호 만료 예고·휴면 예고 등)은 수신자 본인의 시간대를 씁니다 — 수신자가 정해진 뒤 만들기 때문입니다.
- 법·결제 규칙이 날짜 기준을 정하는 값(한국 법상 나이, 통신사 정산 월 등)은 그 규칙의 시간대로 고정합니다.

```php
use App\Helpers\TimezoneHelper;

// 날짜만
'collection_due_date' => TimezoneHelper::toSiteDateString($exchange->collection_due_at) ?? '',

// 날짜+시분초
'paid_at' => TimezoneHelper::toSiteDateTimeString($payment->paid_at) ?? '',

// 기존 템플릿과 형식을 맞춰야 할 때(예: Y-m-d H:i)
'deposit_due_at' => $dueAt?->copy()->setTimezone(TimezoneHelper::getSiteTimezone())->format('Y-m-d H:i') ?? '',
```

「며칠 남음·며칠 지남」처럼 날짜 경계로 세는 값도 사이트 시간대의 하루로 계산합니다(UTC 자정으로 자르면 사이트 새벽 시간대에
하루 적게 나옵니다).

### 광고성 메일과 원클릭 수신거부 (7.2.2)

마케팅 수신 동의를 받은 회원에게만 보내는 광고 메일은 알림을 보내는 도메인이 `extract_data` 반환의 `data` 에 코어 예약 키
`GenericNotification::MARKETING_KEY`(`'_marketing'`)를 `true` 로 싣습니다. 정보성 알림(주문, 배송, 정보성 쿠폰 발급 등)에는 싣지 않습니다.

```php
// 도메인의 extract_data 리스너 — 광고성으로 보내는 경우에만
if ($marketingOnly) {
    $data[GenericNotification::MARKETING_KEY] = true;
}
```

이 키가 `true` 이고 받는 사람이 회원(`User`)이면 `toMail()` 이 다음을 합니다. 비회원 수신자와 다른 채널(사이트 알림, 문자 등)에는 아무것도 하지 않습니다.

1. 필터 `core.mail.filter_unsubscribe_url`(상수 `GenericNotification::UNSUBSCRIBE_URL_FILTER`)로 수신거부 주소를 묻습니다.
   인자는 `(?array $urls, User $user, string $type, array $data)` 이고 첫 인자의 기본값은 `null` 입니다.
   돌려줄 값은 `['header' => 메일 헤더에 넣을 API 주소, 'page' => 본문 링크에 쓸 화면 주소]` 입니다.
   두 값이 모두 `http://` 또는 `https://` 로 시작하는 문자열일 때만 쓰고, 하나라도 어긋나면 둘 다 버립니다.
   주소를 주는 확장이 없으면(기본 제공 마케팅 플러그인이 꺼져 있거나 이메일 수신 채널을 쓰지 않으면) 메일은 종전과 같습니다.
2. 템플릿 변수 `{unsubscribe_url}` 에 `page` 주소를 넣고 본문을 치환합니다. 운영자는 본문 원하는 자리에 이 변수를 둘 수 있습니다.
3. 수신자 언어의 원본 본문에 `{unsubscribe_url}` 자리가 없으면 렌더된 본문 끝에 안내 문단을 붙입니다.
   문구는 `notification.unsubscribe_footer`(`:link` 자리에 `notification.unsubscribe_link_text` 링크)이고,
   HTML 은 `<p class="g7-unsubscribe-footer"><small>…</small></p>` 한 문단입니다. 인라인 style 은 넣지 않습니다.
4. `DbTemplateMail` 의 생성자 인자 `unsubscribeUrl` 에 `header` 주소를 넘깁니다. 값이 있으면 메일 헤더 두 개가 붙습니다.

| 헤더 | 값 |
| --- | --- |
| `List-Unsubscribe` | `<{header 주소}>` |
| `List-Unsubscribe-Post` | `List-Unsubscribe=One-Click` (RFC 8058) |

메일 앱의 「구독 취소」 단추는 `header` 주소로 본문 `List-Unsubscribe=One-Click` 을 실어 POST 를 보냅니다. 그 주소는 로그인 없이
한 번에 처리되어야 하므로 주소를 주는 확장이 서명으로 회원과 채널을 확인합니다(기본 제공 마케팅 플러그인의 수신거부 API).
환경설정 > 메일의 [테스트 메일 발송]은 광고가 아니므로 이 처리를 거치지 않습니다.

---

## 알림 정의 관리

### 코어 정의

전수는 `config/core.php` 의 `notification_definitions` 가 단독으로 소유한다 — 아래는 그중 인증·휴면 계열이다. 비밀번호 만료 2종은 `auth:process-password-expiry` 가 발행하며, 변경 화면 주소(`{action_url}`)가 수신자에 따라 다르다 — 관리자는 관리자 회원 수정 화면·관리자 로그인, 회원은 마이페이지 비밀번호 변경·로그인.

> 알림 변수의 화면 주소(`{action_url}`·`{site_url}`, 확장의 `{post_url}`·`{order_url}` 등)는 화면 주소 헬퍼 `ScreenUrl` 로 만든다(7.2.0+). 회원에게 가는 링크는 환경설정 「사용자 화면 URL」(비면 사이트 주소), 운영자에게 가는 링크는 사이트 주소 기준이고, 경로는 필터 `core.screen_url.filter_path` 로 바꿀 수 있다. `.env` 의 `G7_PUBLIC_LINK_URL` 을 정하면 「사이트 주소」 자리가 그 주소로 바뀐다 — 공개 주소와 다른 주소로 띄운 서버가 보내는 링크도 공개 주소를 가리키게 하는 값이다. 알림 링크는 링크 변형(`ScreenUrl::absoluteForLinks()`·`toAbsoluteForLinks()`, 회원용 `{site_url}` 은 `ScreenUrl::userLinkBase()`, 운영자용 `{site_url}` 은 `SiteUrl::forOutboundLinks()`)으로 만든다 — 기본 변형(`ScreenUrl::absolute()`·`toAbsolute()`)은 결제·본인인증 뒤 브라우저 복귀용이라 이 값을 따르지 않는다. 확장이 새 알림 변수에 화면 주소를 넣을 때도 같은 헬퍼를 쓴다 — [라우팅 「절대 URL」](routing.md), [개발자 화면 가이드 5절](../custom-development.md#5-화면-주소-키와-주소-필터).

| type | hooks | 채널 |
|------|-------|------|
| welcome | core.auth.after_register | mail, database |
| reset_password | core.auth.after_reset_password_request | mail, database |
| password_changed | core.auth.after_password_changed | mail, database |
| password_expiry_notice | core.auth.password_expiry_notice | mail, database |
| password_expired | core.auth.password_expired | mail, database |
| dormant_pre_notice | core.privacy.dormant_pre_notice | mail, database |
| dormant_converted | core.privacy.dormant_converted | mail, database |
| dormant_withdraw_notice | core.privacy.dormant_withdraw_notice | mail, database |

#### 예약 작업 실패 `schedule_failed` (7.2.0~)

스케줄 실행기(`ScheduleExecutor`)가 실패마다 발화하는 `core.schedule.run_failed`(인자 `Schedule $schedule, ?ScheduleHistory $history, string $error`)를 구독하는 운영 알림이다. 방문자 통계 집계 실패(`analytics_archive_failed`)와 같은 구조다.

| 항목 | 값 |
|------|----|
| hook_prefix · audience | `core.schedule` · `staff` |
| hooks | `core.schedule.run_failed` |
| 채널 · 수신자 | mail, database — 두 템플릿 모두 `role: admin` |
| 변수 | `schedule_label`(표시 명칭) · `schedule_name`(식별자) · `owner`(코어·확장 이름·직접 등록) · `error`(500자에서 자름) · `failed_at`(사이트 시간대 `Y-m-d H:i`) · `schedule_url`(스케줄 관리 화면, 해당 작업 검색) · `app_name` · `site_url` |
| database 알림 click_url | `{schedule_url}` |

값은 `ScheduleNotificationDataListener`(`core.schedule.notification.extract_data` 필터)가 채우고, 보낼지는 `ScheduleFailureNotifier::shouldNotify()` 가 정한다. 보내지 않을 때는 `context.skip` 으로 발송을 멈춘다.

- 스케줄의 「실패 시 알림」(`notify_on_failure`)이 꺼져 있으면 보내지 않는다.
- 관리 화면 「즉시 실행」(수동 실행) 실패는 보내지 않는다 — 운영자가 결과를 화면에서 이미 본다.
- job 유형 스케줄을 「큐로 보내기」로 실행하면 Job 을 큐에 넣는 데 성공한 시점에 스케줄 실행은 성공이므로 이 알림은 가지 않는다. Job 자체의 실패는 그 Job 의 재시도·실패 처리를 따르고, 큐 관리 화면의 실패 작업·처리 기록에서 본다.
- 같은 스케줄은 사이트 시간대 기준 **하루 1회**만 보낸다. 캐시 키 `schedule:failure_notified:{id}:{Ymd}`(TTL 86400초)로 판정하고, 캐시 장애면 보낸다(놓치는 쪽이 더 해롭다).
- 오류는 문자열로 넘긴다 — 큐로 가는 발송 리스너는 `Throwable` 을 직렬화하지 못한다.

### Board 7종

| type | hooks |
|------|-------|
| new_comment | sirsoft-board.comment.after_create |
| reply_comment | sirsoft-board.comment.after_create |
| post_reply | sirsoft-board.post.after_create |
| post_action | sirsoft-board.post.after_blind/delete/restore |
| new_post_admin | sirsoft-board.post.after_create |
| report_received_admin | sirsoft-board.report.after_create |
| report_action | sirsoft-board.report.after_action |

### 이커머스 (주문·문의 발췌)

| type | hooks | 채널 |
|------|-------|------|
| order_confirmed | sirsoft-ecommerce.order.after_confirm | mail, database |
| order_shipped | sirsoft-ecommerce.order.after_ship | mail, database |
| order_completed | sirsoft-ecommerce.order.after_complete | mail, database |
| order_cancelled | sirsoft-ecommerce.order.after_cancel | mail, database |
| order_pending_deposit | sirsoft-ecommerce.order.after_create | mail, database |
| new_order_admin | sirsoft-ecommerce.order.after_admin_notify | mail, database |
| inquiry_received | sirsoft-ecommerce.product_inquiry.after_create | mail, database |
| inquiry_replied | sirsoft-ecommerce.product_inquiry.after_reply | mail, database |

> `new_order_admin` 의 `order.after_admin_notify` 훅은 결제수단별로 발화 시점이 다르다. `OrderProcessingService` 가 무통장/비-PG/0원 주문은 주문 생성 시점에, 카드(PG) 주문은 결제완료(`completePayment`) 시점에 1회 발화한다. 카드 주문은 생성 시점이 `pending_order`(결제 전)라 그 시점 발송 시 결제 미완료/이탈 주문에 오발송된다. `order_pending_deposit` 는 무통장 한정으로 `EcommerceNotificationDataListener` 가 dbank 외 결제수단을 빈 결과로 게이팅한다.
>
> 위 표는 주문·문의 축만 담은 발췌다. 이커머스 정의의 정본은 `module.php::getNotificationDefinitions()` 이며, 여기에 마일리지 소멸 예정 1종과 클레임(교환·반품·환불) 상태별 29종이 더 있다. 클레임 29종은 유형 × 고객 가시 상태의 곱이라 표로 옮기면 곧 낡으므로 옮기지 않는다 — 목록과 훅 이름은 `ClaimStatusNotificationListener::notifiableStatuses()` 를 읽는다.

**발송**: 이커머스는 직접 `notify()` 를 부르지 않습니다. 정의의 `hooks` 를 코어 `NotificationHookListener` 가 구독해 발송하고,
`EcommerceNotificationDataListener`·`ClaimNotificationDataListener` 가 `sirsoft-ecommerce.notification.extract_data` 필터로 변수·컨텍스트를
채웁니다. 받는 사람은 템플릿의 `recipients` 규칙이 정합니다. 상태 전이는 `OrderStatusNotificationListener`·`ClaimStatusNotificationListener` 가
상태별 알림 훅으로 바꿔 발화합니다.

그 밖에 훅이 아니라 화면 조작으로 보내는 정의가 둘 있습니다 — 주문 상세 「고객에게 메일 보내기」의 `order_custom_email`(1.3.0~, 관리자가
쓴 제목·본문을 `{subject}`·`{message}` 로 끼우는 틀)과 본인인증 문구 `identity.purpose.checkout_verification` 입니다. 둘 다 `hooks` 가
비어 있고, 메일 채널이 꺼져 있으면 보내지 않습니다(주문 메일은 422 로 거절).

---

## 본인인증 알림 (category=identity)

7.1.0 부터 본인인증 메일(인증번호·인증 링크)은 일반 알림과 같은 `notification_definitions`·`notification_templates` 행입니다.
구분은 `category = 'identity'` 하나이고, 훅으로 발송하지 않으므로 `hooks` 는 비어 있습니다.

### type 규칙

| type | 뜻 | 소유 |
|---|---|---|
| `identity.default` | 공통 기본 문구 — 아래 둘이 없을 때 | 코어 |
| `identity.purpose.{purpose}` | 인증 목적별 문구 — `signup`·`password_reset`·`self_update`·`sensitive_action`·`login`(관리자 2단계 인증), 확장 목적(예: 이커머스 `checkout_verification`) | 코어·확장 |
| `identity.policy.{policy_key}` | 정책별 문구 — 운영자가 관리 화면에서 추가한다. type 이 100자를 넘으면 `identity.policy.~{sha1(policy_key) 앞 20자}` | 코어(`extension_identifier = 'admin'`) |

규칙의 SSoT 는 `App\Notifications\Identity\IdentityNotificationType` 입니다(`default()`·`forPurpose()`·`forPolicy()`·`candidates()`). type 문자열을
손으로 조립하지 않습니다 — 100자 해시 규칙이 갈립니다.

### 문구 고르기 — 3단 폴백

발송 시 `candidates($purpose, $policyKey)` 순서(정책 → 목적 → 기본)로 보고, **활성이고 `category = identity` 이며 메일 템플릿이 있는**
첫 정의를 씁니다. 운영자가 목적별 문구를 꺼 두면 공통 기본 문구로 내려갑니다. 셋 다 없으면 훅 `core.identity.message.resolve_failed` 를
발화하고 보내지 않습니다(발송 실패 → 인증 시작 502).

### 발송 경로

```text
MailIdentityProvider::dispatchMessage()
  → IdentityMessageDispatcher::dispatch()          (얇은 파사드 — 정의 고르기 + 받는 사람 고르기)
      → GenericNotification(type, data, channel=mail)->withDeliveryReport($report)
      → NotificationDispatcher (일반 알림과 같은 via() 필터: 채널 토글 · readiness · 템플릿 활성)
      → notification_logs 기록 (code·action_url 마스킹)
  ← $report->wasSent('mail')  → false 면 인증 시작 실패
```

- **받는 사람**: 컨텍스트의 `user_id` 회원 이메일이 인증 대상 주소와 같으면 그 `User`, 아니면 `GuestNotifiable`(대상 주소 + 현재 로케일)입니다.
  가입 전 인증·이메일 변경 인증처럼 회원이 아닌 주소로 보내는 경우가 후자입니다.
- **결과 판정 — `DeliveryReport`**: 라라벨 `notify()` 는 채널을 건너뛰어도 예외 없이 끝나므로, 디스패처가 채널별 결과(`sent`·`skipped`·`failed` + 사유)를
  리포트에 적고 호출자가 읽습니다. 인증 메일이 실제로 나갔는지 확인하지 않고 「발송했습니다」 응답을 내면 사용자는 오지 않는 메일을 기다립니다.
- **로그 마스킹**: `NotificationLogListener` 는 `category = identity` 발송의 제목·본문에서 `code`·`action_url` 값(HTML 이스케이프 형태 포함)을 `******` 로 바꿔 저장합니다.
  발송 로그를 볼 수 있는 운영자가 남의 인증번호로 인증을 가로채지 못하게 하기 위해서입니다. 가리는 것은 로그 기록뿐이고 **발송 훅의 컨텍스트
  원본은 그대로**입니다 — `core.notification.*` 훅을 구독해 제목·본문을 따로 저장하는 확장은 `category = identity` 일 때 `code`·`action_url`
  (`IdentityNotificationType::sensitiveVariables()`) 값을 스스로 가려야 합니다.
- **호환 훅**: `core.identity.message.before_send`·`after_send`·`send_failed`·`resolve_failed` 는 계속 발화합니다(@deprecated 7.1.0).
  새 코드는 알림 공통 훅(`core.notification.*`)을 구독합니다.

### 메일 채널 토글과 자기 잠금

본인인증 메일은 「환경설정 > 알림 설정」의 **메일 채널 토글을 따릅니다**. 메일을 끄면 회원가입·비밀번호 찾기·정보 변경 인증번호와 관리자
2단계 인증 메일이 모두 멈추고, OTP 앱(TOTP)을 등록하지 않은 관리자는 로그인할 수 없습니다(2단계 인증 메일 → 503). 관리 화면은 메일을
켜짐 → 꺼짐으로 바꿔 저장할 때 확인 창을 띄웁니다.

잠겼을 때 복구: 서버에서 `storage/app/settings/notifications.json` 의 `channels` 중 `"id": "mail"` 항목을 `"is_active": true` 로 고친 뒤
`php artisan cache:clear` 를 실행합니다(설정을 캐시해 둔 서버는 `php artisan config:clear` 도). 다음 로그인부터 인증번호 메일이 다시 나갑니다.

### 관리 화면 · API

- 화면: 「환경설정 > 알림 설정」 분류 칩 「본인인증」(`?tab=notification_definitions&category=identity`). 편집·활성 토글·기본값 복원은 일반 알림과 같고,
  수신자 규칙 영역 대신 「인증을 요청한 사람에게만」 고정 문구가 보입니다. 확장 소유 문구(예: 이커머스)는 그 확장의 설정 > 알림에 있습니다.
- 정책별 문구 추가 `POST /api/admin/notification-definitions` (`category=identity` + 운영자 정책 `policy_key`) · 삭제 `DELETE /api/admin/notification-definitions/{id}`
  (운영자가 추가한 정의만 — `abilities.can_delete`). 권한은 `core.settings.read`·`core.settings.update` 입니다.
- 7.1.0 에서 제거: `/api/admin/identity/messages/*` 11개, 권한 `core.admin.identity.messages.read`·`update`.

### 확장의 선언

확장은 본인인증 목적별 문구를 `getNotificationDefinitions()` 에 일반 알림과 나란히 선언합니다.

```php
[
    'type' => IdentityNotificationType::forPurpose('checkout_verification'), // identity.purpose.checkout_verification
    'category' => 'identity',
    'hook_prefix' => 'sirsoft-ecommerce',
    'hooks' => [],
    'channels' => ['mail'],
    'variables' => IdentityNotificationType::commonVariables(),
    'templates' => [['channel' => 'mail', 'subject' => [...], 'body' => [...]]],
],
```

예전 getter `getIdentityMessages()` 는 @deprecated 입니다. 아직 구현한 확장은 설치·업데이트 때 `IdentityMessageDeclarationConverter` 가 알림 정의
선언으로 바꿔 병합하지만(메일이 아닌 provider 의 선언은 경고 후 메일 템플릿으로 흡수, 알 수 없는 범위·다른 소유자의 type 과 겹치는 선언은 경고 후 건너뜀), 새 확장은 쓰지 않습니다.

### 업그레이드 (7.1.0)

`upgrades/data/7.1.0/migrations/07_MigrateIdentityMessagesToNotifications.php` 가 옛 테이블의 행을 위 규칙의 알림 정의로 옮깁니다 — 운영자가 고친
문구(`user_overrides`·`updated_by`)는 그대로 두고, 운영자 정책 문구는 `core`/`admin` 정의로 만들며, 메일이 아닌 provider 행은 건너뜁니다. 옮긴 건수가
맞지 않으면 옛 테이블을 지우지 않고 업그레이드를 멈춥니다. 맞으면 두 테이블과 권한 2개를 지웁니다.

---

## 알림 정의 선언 — Declarative SSoT 패턴 (7.0.0-beta.4+)

알림 정의는 **선언적 SSoT 패턴**으로 통일되었습니다 — 권한·메뉴·본인인증과 동일한 구조:

| 영역 | SSoT 위치 | 동기화 트리거 |
|------|----------|--------------|
| **코어** | `config/core.php` 의 `notification_definitions` 블록 | `NotificationDefinitionSeeder` (fresh install / migrate) |
| **모듈** | `module.php::getNotificationDefinitions()` | `ModuleManager` 가 activate / update --force / uninstall(deleteData=true) 시 자동 |
| **플러그인** | `plugin.php::getNotificationDefinitions()` | `PluginManager` 가 동일 시점에 자동 |

### 모듈/플러그인 getter

`AbstractModule::getNotificationDefinitions(): array` 를 오버라이드하여 알림 정의를 선언합니다. `extension_type`/`extension_identifier` 는 Manager 가 자동 주입하므로 반환 배열에 포함하지 않습니다.

```php
public function getNotificationDefinitions(): array
{
    return [
        [
            'type' => 'order_confirmed',
            'hook_prefix' => 'sirsoft-ecommerce',
            'name' => ['ko' => '주문 확인', 'en' => 'Order Confirmed'],
            'description' => ['ko' => '...', 'en' => '...'],
            'channels' => ['mail', 'database'],
            'hooks' => ['sirsoft-ecommerce.order.after_confirm'],
            'audience' => 'customer',          // 'customer' | 'staff' — 아래 표 참조
            'relations' => ['author'],         // 선택. 「관련 사용자」로 고를 수 있는 관계 키
            'variables' => [['key' => 'order_number', 'description' => '주문번호']],
            'templates' => [
                [
                    'channel' => 'mail',
                    'recipients' => [['type' => 'trigger_user']],
                    'subject' => ['ko' => '...', 'en' => '...'],
                    'body' => ['ko' => '...', 'en' => '...'],
                ],
            ],
        ],
    ];
}
```

#### `audience` — 이 알림이 누구를 향하는가

| 값 | 뜻 | 수신자 규칙이 따라야 하는 형태 |
| --- | --- | --- |
| `customer` | 고객이 받는 알림 | `trigger_user` · `related_user` 중심 |
| `staff` | 운영자가 받는 알림 | `role` 규칙으로 **그 권한의 주인 역할을 전부** 나열 |

DB 컬럼이 늘지 않는다 — `NotificationSyncHelper` 가 저장 필드를 화이트리스트로 고르므로 `audience` 는 **선언 계층에만** 남고, 계약 테스트가 이 값을 읽어 수신자 규칙과의 정합을 검사한다.

**`staff` 로 선언하면 역할을 빠짐없이 적어야 한다.** 권한 하나를 여러 역할이 나눠 갖는 구조라 역할 하나를 빠뜨리면 그 역할의 운영자는 **알림을 한 건도 받지 못하고**, 화면 어디에도 그 사실이 드러나지 않는다. 모듈이 권한 선언에 적어 둔 `roles` 목록을 그대로 옮긴다.

#### `relations` — 「관련 사용자」로 고를 수 있는 관계

리스너가 `context.related_users` 에 실어 주는 키 목록이다. 관리자 화면의 수신자 타입 「관련 사용자」는 **이 선언에서만** 선택지를 만든다.

- 선언이 비면 타입 드롭다운에서 「관련 사용자」 자체가 **표시되지 않는다**. 관계를 주지 않는 알림에서 그 타입을 고르면 수신자가 0명이 되고 로그도 남지 않기 때문이다.
- 서버는 저장 시 `relation` 값이 이 목록 안에 있는지 검증한다 — 오타가 발송 시점이 아니라 저장 시점에 드러난다.
- 리스너가 실제로 그 키를 공급하는지는 선언과 별개다. 선언만 하고 공급하지 않으면 같은 「조용한 0명」이 된다.
- **관계마다 이름을 언어 파일에 둔다.** 관리자 화면은 선택지와 목록에 관계 키(`post_author`) 대신 이름(「게시글 작성자」)을 보인다. 정의 응답의 `relation_labels` 가 그 이름이며, 확장 알림은 그 확장의 `{식별자}::messages.notification_relations.{관계}`, 코어 알림은 `notification.relations.{관계}` 에서 찾는다(코어 정의는 아직 관계를 두지 않아 이 그룹은 비어 있다 — 코어 알림이 관계를 선언할 때 함께 적는다). 키가 없으면 관계 키를 그대로 보인다 — 운영자에게 개발용 이름이 노출되므로 ko·en(번들 언어팩 포함)에 함께 적는다.

```php
// modules/_bundled/sirsoft-board/src/lang/ko/messages.php
'notification_relations' => [
    'post_author' => '게시글 작성자',
    'board_managers' => '게시판 관리자',
],
```

#### `variables` — 변수 설명은 언어 파일에서 찾는다 (7.1.0)

선언의 `variables[].description` 은 한국어 한 벌이고 DB 에도 그대로 저장된다. 편집 창 「사용 가능한 변수」 가 이 문자열을 그대로 보이면 영어·일본어 화면에 한국어가 섞이므로, 정의 응답(`NotificationDefinitionResource`)은 변수 설명을 **요청 언어의 언어 파일**에서 찾아 싣는다(`NotificationDefinition::variableDescription()`). 찾는 순서:

| 알림 | 1순위 | 2순위 | 없으면 |
| --- | --- | --- | --- |
| 확장 알림 | `{식별자}::messages.notification_variables.by_type.{type}.{키}` (그 알림에서만 뜻이 다른 변수) | `{식별자}::messages.notification_variables.common.{키}` | 선언 문자열 |
| 코어 알림 | `notification.variables.by_type.{type}.{키}` | `notification.variables.common.{키}` | 선언 문자열 |
| 본인인증 알림(`identity.*`) | `notification.variables.identity.{키}` (코어 공통 변수, 선언한 확장과 무관) | — | 선언 문자열 |

- ko 언어 파일 값은 선언 문자열과 **글자 단위로 같게** 둔다 — 선언 설명을 바꾸면 ko·en(번들 언어팩 포함) 키도 함께 고친다. 번들 확장은 `NotificationVariableDescriptionLocaleTest` 가 선언 전수를 ko=선언·en 한글 없음·ja 팩 키 일치로 대조한다.
- 키가 없으면 선언 문자열(대개 한국어)이 그대로 보인다 — 외부 확장도 위 경로에 ko·en 키를 두면 화면 언어로 나온다. 본인인증 알림에 공통 변수 밖의 키를 선언하면 그 키는 언어 파일 경로가 없어 선언 문자열로 보인다.

```php
// modules/_bundled/sirsoft-ecommerce/src/lang/en/messages.php
'notification_variables' => [
    'common' => ['order_number' => 'Order number'],
    'by_type' => ['new_order_admin' => ['name' => 'Recipient (administrator) name']],
],
```

### 코어 config 블록

`config/core.php`:

```php
'notification_definitions' => [
    'welcome' => [
        'hook_prefix' => 'core.auth',
        'name' => ['ko' => '회원가입 환영', 'en' => 'Welcome'],
        'description' => [...],
        'channels' => ['mail', 'database'],
        'hooks' => ['core.auth.after_register'],
        'variables' => [...],
        'templates' => [...],
    ],
    // ...
],
```

배열 키(`'welcome'`)가 `type` 으로 매핑되며, `extension_type='core'` / `extension_identifier='core'` 가 자동 주입됩니다.

### 자동 동기화 동작

| 시점 | 동작 |
|------|------|
| 모듈/플러그인 install | getter 결과를 helper 로 upsert + cleanup stale |
| 모듈/플러그인 update --force | 동일 (운영자 user_overrides 보존) |
| 모듈/플러그인 uninstall(deleteData=true) | `extension_type`/`extension_identifier` 매칭 정의 전부 정리 (FK cascade 로 템플릿 자동 정리) |
| 모듈/플러그인 uninstall(deleteData=false) | 보존 (재설치 시 user_overrides 복원) |

### 금지 사항

- 모듈/플러그인 측에 별도 `*NotificationDefinitionSeeder.php` 파일을 두면 안 됩니다. 동일 데이터를 두 곳에서 유지하면 SSoT 가 깨집니다.
- 코어는 `database/seeders/NotificationDefinitionSeeder.php` 가 fresh install 진입점으로 유지되지만, 데이터 자체는 `config/core.php` 가 SSoT 입니다 (시더는 config 를 읽기만 함).

---

## 알림 정의 동기화 (NotificationSyncHelper)

업그레이드/시더 재실행 시 알림 정의(Definition) 와 템플릿(Template) 의 정합성을 **완전 동기화** 패턴으로 유지합니다. 로직은 `NotificationSyncHelper` 에 집중되어 있고 Seeder 는 얇은 진입점입니다.

### Helper 메서드

**파일**: `app/Extension/Helpers/NotificationSyncHelper.php`

```php
public function syncDefinition(array $data): NotificationDefinition;
public function syncTemplate(int $definitionId, array $data): NotificationTemplate;
public function cleanupStaleDefinitions(string $extensionType, string $extensionIdentifier, array $currentTypes): int;
public function cleanupStaleTemplates(int $definitionId, array $currentChannels): int;
```

### 동기화 호출 패턴

코어 시더 / Manager 모두 동일한 패턴으로 helper 를 호출합니다 — SSoT 위치(config 또는 module getter)만 다릅니다.

```php
// 예: ModuleManager::syncModuleNotificationDefinitions() 와 동일한 흐름
$helper = app(\App\Extension\Helpers\NotificationSyncHelper::class);
$definedTypes = [];

foreach ($module->getNotificationDefinitions() as $data) {
    $data['extension_type'] = 'module';
    $data['extension_identifier'] = $module->getIdentifier();

    $definition = $helper->syncDefinition($data);
    $definedTypes[] = $definition->type;

    $definedChannels = [];
    foreach ($data['templates'] ?? [] as $template) {
        $helper->syncTemplate($definition->id, $template);
        $definedChannels[] = $template['channel'];
    }
    // 정의 유지 + 채널 제거 시 stale 삭제
    $helper->cleanupStaleTemplates($definition->id, $definedChannels);
}

// SSoT 에서 제거된 definition 삭제 (FK cascade 로 template 도 자동 정리)
$helper->cleanupStaleDefinitions('module', $module->getIdentifier(), $definedTypes);
```

### 동작 보장

| 상황 | 동작 |
|---|---|
| 정의 신규 추가 | 생성 |
| 정의 유지 + 사용자가 `name`/`is_active`/`channels` 수정 | user_overrides 에 등록된 필드 보존, 나머지 갱신 (`channels` 는 7.2.0 부터, 순서만 바뀐 저장은 수정으로 치지 않는다) |
| 정의 제거 (seeder 에 없음) | 삭제 + FK cascade 로 연결된 모든 template 자동 정리 |
| 템플릿 채널 재구성 | 제거된 채널의 template 만 삭제, 유지된 채널은 user_overrides 보존. 운영자가 만든 template(`is_user_created`)은 선언에 없어도 삭제하지 않는다 |
| 운영자가 만든 채널을 확장이 나중에 선언 | 그 template 이 선언 행(`is_user_created=false`)이 된다. 운영자가 고친 칸은 user_overrides 로 보존 |

### 운영자가 켠 발송 수단의 빈 템플릿 (7.2.0)

발송은 템플릿 행이 있는 채널로만 나간다(`NotificationHookListener` 가 정의의 활성 template 을 순회). 그래서 확장이 어떤 채널의 template 을 선언하지 않았으면 운영자가 그 수단을 켜도 편집할 곳도 발송도 없었다 — 예: 관리자 알림(받는 사람 `role=admin` 뿐)은 비즈뿌리오가 문자·알림톡 template 을 덧붙이지 않는다.

- **생성** — 정의 수정 API(`PUT /api/admin/notification-definitions/{id}`)가 `channels` 를 저장할 때, template 이 없는 채널마다 빈 행을 만든다: 제목 `null`, 본문 `[]`, 받는 사람 `[]`, `is_active=false`, `is_user_created=true`. 저장 버튼으로 모아 보내는 화면(gdpr·환율·소셜 로그인 알림 카드)과 스위치마다 즉시 보내는 화면(코어·게시판·이커머스 알림 탭의 「템플릿 만들기」 스위치)이 모두 이 API 를 지난다.
- **켜기 검사** — `ToggleNotificationTemplateActiveRequest` 가 운영자가 만든 꺼진 template 을 켜는 요청에서 받는 사람 규칙이 없거나, 코어 편집 칸을 쓰는 채널인데 본문이 모든 언어에서 비면 422 로 거절한다. 채널 메타 `template_editor: none` 채널(본문을 확장이 자기 저장소에서 받음)은 받는 사람만 본다. 확장이 선언한 template 은 받는 사람 없이 쓰는 선언이 있어 검사하지 않는다.
- **저장** — `template_editor: none` 채널의 template 은 `body` 를 생략하거나 빈 배열로 저장할 수 있다(그 확장의 저장 버튼이 받는 사람만 저장하려고 코어 저장 API 를 부를 때).
- **끄기와 되돌리기** — 수단을 다시 빼도 행은 남는다. 정의·template 의 [기본값으로 되돌리기]는 선언된 기본값이 없으므로 만들었을 때의 빈 상태(꺼짐)로 되돌린다.
- **화면** — template 응답에 `is_user_created` 가 실리고, 화면은 그 행이 꺼져 있으면 「빈 템플릿이 만들어졌습니다. 내용과 받는 사람을 채운 뒤 켜야 이 수단으로 발송됩니다.」 를 보인다. 켜기가 거절되면 스위치가 눌린 모양으로 남지 않도록 목록 상자를 `remount` 한다(엔진의 remount 키는 치환 전 원본 id 와 맞추므로 반복 안 동적 id 로는 다시 마운트되지 않는다 — 반복 밖 고정 id 상자를 대상으로 한다).

### 호출처

- **코어**: `database/seeders/NotificationDefinitionSeeder.php` (fresh install 진입점, `config/core.php` 에서 데이터 로드)
- **모듈**: `ModuleManager::syncModuleNotificationDefinitions()` (activate / update --force / uninstall 자동 호출)
- **플러그인**: `PluginManager::syncPluginNotificationDefinitions()` (동일)
- **확장 측 별도 Seeder 는 작성 금지** — `module.php::getNotificationDefinitions()` / `plugin.php::getNotificationDefinitions()` 만 정의

### 참고

- [data-sync-helpers.md](data-sync-helpers.md) — Helper 5종 사용 가이드
- [user-overrides.md](user-overrides.md) — 사용자 수정 보존

---

## 서비스 계층

| 서비스 | 역할 |
|--------|------|
| `NotificationDefinitionService` | 정의 조회(캐싱), 수정, 토글, 캐시 무효화 |
| `NotificationTemplateService` | 채널별 템플릿 조회(캐싱), 수정, 미리보기, 복원 |

### 캐시 전략

- 정의: `notification_definition:{type}` — 1시간
- 템플릿: `notification_template:{type}:{channel}` — 1시간
- 수정/토글 시 자동 무효화

---

## API 엔드포인트

### 사용자 알림 API

| 메서드 | URL | 권한 | 설명 |
|--------|-----|------|------|
| GET | /api/user/notifications | `core.user-notifications.read` (user) | 알림 목록 (페이지네이션) |
| GET | /api/user/notifications/unread-count | `core.user-notifications.read` (user) | 미읽음 카운트 |
| PATCH | /api/user/notifications/{id}/read | `core.user-notifications.update` (user) | 개별 읽음 처리 |
| POST | /api/user/notifications/read-batch | `core.user-notifications.update` (user) | 배치 읽음 (ID 배열) |
| POST | /api/user/notifications/read-all | `core.user-notifications.update` (user) | 전체 읽음 |
| DELETE | /api/user/notifications/all | `core.user-notifications.delete` (user) | 전체 삭제 |
| DELETE | /api/user/notifications/{id} | `core.user-notifications.delete` (user) | 개별 삭제 |

> 사용자 알림 라우트는 `permission:user,...` 미들웨어 + `core.user-notifications.*` (`type=user`) 권한을 사용합니다. 관리자용 `core.notifications.*` (`type=admin`)와는 별도 식별자입니다. 상세: [permissions.md](../extension/permissions.md#코어-권한에서-타입-지정-configcorephp)

#### 응답 필드 (UserNotificationResource)

| 필드 | 타입 | 설명 |
|------|------|------|
| id | string | 알림 UUID |
| type | string | 알림 타입 식별자 (예: `welcome`, `order_confirmed`) |
| type_label | string | 다국어 라벨 (`NotificationDefinition.name`에서 사용자 로케일 기준 해석, 정의 없으면 빈 문자열) |
| subject | string\|null | 제목 (database 채널 템플릿 기반) |
| body | string\|null | 본문 (database 채널 템플릿 기반) |
| data | object | 알림 데이터 (변수 등 원본) |
| read_at | string\|null | 읽음 시각 (사용자 타임존, `Y-m-d H:i:s`) |
| created_at | string | 생성 시각 (사용자 타임존, `Y-m-d H:i:s`) |

> `type_label`은 `UserNotificationCollection`에서 `NotificationDefinitionRepository::getLabelMap($locale)`을 한 번만 호출하여 N+1을 회피합니다. 새 알림 타입 추가는 시더만 갱신하면 자동 반영됩니다.

### 관리자 알림 API (Admin)

| 메서드 | URL | 설명 |
|--------|-----|------|
| GET | /api/admin/notifications | 관리자 본인 알림 목록 |
| GET | /api/admin/notifications/unread-count | 미읽음 카운트 |
| PATCH | /api/admin/notifications/{id}/read | 개별 읽음 |
| POST | /api/admin/notifications/read-batch | 배치 읽음 |
| POST | /api/admin/notifications/read-all | 전체 읽음 |
| DELETE | /api/admin/notifications/all | 전체 삭제 |
| DELETE | /api/admin/notifications/{id} | 개별 삭제 |

> 관리자 알림 API는 `permission:admin,core.notifications.*` 미들웨어를 사용합니다. 사용자 API와 동일한 `UserNotificationResource`/`UserNotificationCollection`을 공유합니다.

### 알림 정의/템플릿 관리 API (Admin)

| 메서드 | URL | 설명 |
|--------|-----|------|
| GET | /api/admin/notification-definitions | 알림 정의 목록 (`category` 로 분류 필터, `include_hidden=1` 로 숨긴 종류 포함 — 7.2.1) |
| POST | /api/admin/notification-definitions | 본인인증 정책별 문구 추가 (7.1.0~) |
| GET | /api/admin/notification-definitions/{id} | 알림 정의 상세 (templates 포함) |
| PUT | /api/admin/notification-definitions/{id} | 채널/훅 수정 |
| DELETE | /api/admin/notification-definitions/{id} | 운영자가 추가한 본인인증 정의 삭제 (7.1.0~) |
| PATCH | /api/admin/notification-definitions/{id}/toggle-active | 활성 토글 |
| POST | /api/admin/notification-definitions/{id}/reset | **정의 단위 일괄 기본값 복원** (소속 모든 채널 템플릿 리셋) |
| PUT | /api/admin/notification-templates/{id} | 템플릿 수정 |
| PATCH | /api/admin/notification-templates/{id}/toggle-active | 템플릿 활성 토글 |
| POST | /api/admin/notification-templates/preview | 미리보기 |
| POST | /api/admin/notification-templates/{id}/reset | 단일 템플릿 기본값 복원 |

**리셋 동작**:
- 템플릿 편집 시 `Template.is_default = false` + `Definition.is_default = false` 자동 전환
- 정의 리셋 시 모든 소속 템플릿을 `is_default = true`로 복원 + `Definition.is_default = true` 복구
- 복원 대상 기본값은 코어는 `config('core.notification_definitions')`, 확장은 `module.php::getNotificationDefinitions()` / `plugin.php::getNotificationDefinitions()` 에서 조회 (filter 훅 통합)

### 모듈/플러그인 기본 정의 기여 (Filter 훅)

코어 리셋 로직이 확장의 시더를 조회할 수 있도록 `core.notification.filter_default_definitions` 필터 훅을 노출합니다.

```php
// 모듈 Listener에서
public static function getSubscribedHooks(): array
{
    return [
        'core.notification.filter_default_definitions' => [
            'method' => 'contributeDefaultDefinitions',
            'priority' => 20,
            'type' => 'filter',
        ],
    ];
}

public function contributeDefaultDefinitions(array $definitions, array $context = []): array
{
    $seeder = new \Modules\Vendor\Module\Database\Seeders\MyNotificationDefinitionSeeder();

    return array_merge($definitions, $seeder->getDefaultDefinitions());
}
```

컨텍스트: `['type' => string, 'channel' => string]` — 필요 시 특정 타입/채널만 필터링 가능.

### 목록에서 숨길 알림 종류 (Filter 훅, 7.2.1)

확장이 자기 화면에서만 편집하는 알림 종류(예: 이커머스의 쿠폰별 발급 알림 `coupon_issued.{id}`)는 관리자 알림 정의 목록(`GET /api/admin/notification-definitions`)에서 뺄 수 있습니다. 필터 `core.notification_definition.filter_hidden_type_prefixes` 에 숨길 `type` 접두를 더합니다.

- 인자: `array $prefixes`(지금까지 모인 접두 목록, 처음은 `[]`), `array $filters`(목록 조회 조건)
- 반환: 접두 문자열 배열. `type` 이 그 접두로 시작하는 정의가 목록에서 빠집니다. 빈 문자열·문자열이 아닌 값은 무시합니다.
- 목록 조회에 `include_hidden=1` 을 주면 필터를 적용하지 않고 숨긴 종류도 돌려줍니다.
- 목록에서만 빠집니다 — 숨긴 종류도 단건 조회·수정·미리보기·기본값 복원은 그대로 됩니다.

```php
// getSubscribedHooks()
'core.notification_definition.filter_hidden_type_prefixes' => [
    'method' => 'hideCouponIssuedTypes',
    'priority' => 20,
    'type' => 'filter',
],

public function hideCouponIssuedTypes(array $prefixes = [], array $filters = []): array
{
    $prefixes[] = 'coupon_issued.';

    return array_values(array_unique($prefixes));
}
```

---

## 채널 확장

채널을 제공하는 플러그인은 **코어 훅 하나**(`core.notification.channels`)에 답해 모든 도메인의 채널
후보에 자기 채널을 더합니다. 도메인 접두사(`core.auth`·게시판·이커머스 …)를 구독하지 않습니다 —
목록에 없는 도메인에서 채널이 빠지기 때문입니다.

```php
// 채널 제공 플러그인 리스너에서
HookManager::addFilter(
    'core.notification.channels',
    function (array $channels, string $type, ?object $notifiable, string $hookPrefix) {
        $channels[] = 'fcm';
        return $channels;
    },
    priority: 20,
);
```

코어는 `NotificationChannelService::resolveChannelCandidates($hookPrefix, $channels, $type, $notifiable)` 에서
① `core.notification.channels`(채널 제공 확장) → ② `{hookPrefix}.notification.channels`(도메인이 자기 설정으로
좁히거나 더함) 순으로 후보를 거칩니다. 도메인이 활성 채널을 화면에 보여 줘야 하면 자기 훅을 직접 발화하지
말고 이 진입점을 부릅니다. 계약 표: [hooks.md — 알림 채널 후보 계약](../extension/hooks.md#알림-채널-후보-계약-710).

채널 템플릿 행(알림 설정 화면에 그려지는 채널별 제목·본문·수신자)을 정의에 미리 넣어야 하면 마찬가지로 **코어
시딩 훅 하나**(`core.notification.filter_seed_definitions`)에 답합니다 — 위 [공통 시딩 훅](#공통-시딩-훅-710) 참조.

GenericNotification의 `__call()`이 `toFcm()` 호출을 `{hookPrefix}.notification.to_fcm` Filter 훅으로 위임합니다. 이 필터가 받는 `data` 는 [언어별 변수 값](#언어별-변수-값-720)을 수신자 언어로 고른 뒤의 값입니다. 채널 드라이버가 자체 템플릿으로 본문을 만들 때도 `getData()` 대신 `$notification->getDataFor($notifiable)` 로 같은 값을 받습니다.

---

## 비회원(게스트) 알림 발송

user_id 없는 비회원(주문자 이메일/이름만 보유)도 회원과 동일한 발송 경로로 알림(이메일)을 받습니다. 7.2.3 부터는 이메일 없이 휴대폰만 있는 비회원도 수신자가 되어 문자·알림톡을 받습니다 — 아래 [휴대폰만 있는 비회원](#휴대폰만-있는-비회원-723). 비회원을 위한 별도 발송 흐름을 만들지 않고, **1급 수신자 값 객체**로 승격하여 기존 파이프라인을 그대로 탑니다.

### 핵심 구성

| 구성 | 위치 | 역할 |
|------|------|------|
| `GuestNotifiable` | `app/Notifications/GuestNotifiable.php` | 비회원 1급 수신자. Laravel `Notifiable` 트레잇 + `HasLocalePreference` 구현 (User 와 동일 계약). email/name/locale/phone 보유 — 생성자 `(?string $email, ?string $name = null, ?string $locale = null, ?string $phone = null)`, phone 은 4번째 인자(7.2.3) |
| `GuestRecipientInterface` | `app/Contracts/Notifications/GuestRecipientInterface.php` | 게스트 판별 코어 계약 (`isGuest()`). 게이트가 구체 타입(User) 검사 대신 이 계약 사용 |
| 표준 context 키 `guest_recipient` | `{email, phone, name, locale}` | resolver 의 `trigger_user` 규칙이 user_id 없을 때 이 키로 GuestNotifiable 생성. `phone` 은 7.2.3 부터 읽는다(선택) |
| 표준 data 키 `GenericNotification::RECIPIENT_PHONE_KEY` | `'_recipient_phone'` | 수신자 객체에 전화번호가 없을 때 도메인이 extract_data 의 data 에 싣는 수신 번호. 문자·알림톡 채널은 이 키만 읽는다(번호 없으면 키 생략) |
| 예약 data 키 `GenericNotification::MARKETING_KEY` | `'_marketing'` | 광고성 메일 표시(7.2.2). 회원 수신자에게만 수신거부 헤더와 본문 안내가 붙는다 — [광고성 메일과 원클릭 수신거부](#광고성-메일과-원클릭-수신거부-722) |

### 수신자 해석 (NotificationRecipientResolver)

`trigger_user` 규칙은 회원/비회원 분기 없이 동작합니다.

```php
// extract_data 필터에서 비회원 컨텍스트 제공
'context' => [
    'trigger_user_id' => null,                    // 비회원이므로 null
    'guest_recipient' => [                         // 코어 표준 키
        'email' => $ordererEmail,
        'phone' => $ordererPhone,                 // 선택 (7.2.3) — 이메일이 없어도 휴대폰이 있으면 수신자가 된다
        'name' => $ordererName,
        'locale' => $ordererLocale,               // 없으면 null → app locale 폴백
    ],
]
```

- `trigger_user_id` 가 있으면 User, 없고 `guest_recipient` 가 있으면 GuestNotifiable 을 수신자로 반환합니다.
- **삭제 회원은 폴백하지 않습니다.** `trigger_user_id` 가 있는데 그 계정이 삭제되어 없으면 `guest_recipient` 가 함께 실려 있어도 그 주소(주문서 연락처 등)로 대신 보내지 않고 0명이 되며, 발송 이력에 `notification.skipped.member_account_missing` 사유로 남습니다. 탈퇴 회원(행은 남고 연락처가 익명화됨)은 그 회원 자신으로 해석되어 알림함(`database`)은 받고 바깥 채널만 건너뜁니다(`withdrawn_recipient`). 두 판정은 `NotificationWithdrawnRecipientPolicy` 한 곳이 소유합니다 — 수신자 해석과 발송 루프가 같은 객체를 씁니다.
- 중복 제거 키는 네임스페이스 분리: 회원 `user:{id}` / 비회원 `guest:{이메일 해시}`, 이메일 없는 비회원 `guest:phone:{휴대폰 해시}` — null-id 게스트가 하나로 뭉개지지 않습니다.
- `exclude_trigger_user` 는 회원(user_id) 기준이라 게스트 수신자를 깨뜨리지 않습니다.

### 채널 메타의 화면 표시 키 (hidden_tab · tab_channels · tab_label_key · hidden_template_editor)

확장이 `core.notification.filter_available_channels` 훅으로 등록하는 채널 메타는 임의 필드를 보존해 프론트(`availableChannels` 데이터소스)까지 그대로 도달한다. 관리자 알림 설정 화면(코어 `admin_settings` · 게시판 `admin_board_settings` · 이커머스 `admin_ecommerce_settings`)은 다음 범용 키를 해석한다. 특정 확장 이름을 알지 못하며, 키가 없으면 종전과 동일하게 동작한다.

| 키 | 타입 | 효과 |
| --- | --- | --- |
| `hidden_tab` | bool | 채널 서브탭만 숨긴다. 채널 토글 카드·발송 축은 그대로 |
| `tab_channels` | string[] | 이 채널의 탭이 대표하는 채널 id 목록. 목록 중 하나라도 활성 저장이면 탭을 노출한다(여러 채널을 하나의 탭으로 묶을 때) |
| `tab_label_key` | string | 탭 라벨용 프론트 lang 키(`$t` 해석). 카드 라벨(`name_key`)과 분리 |
| `hidden_template_editor` | bool | 알림 템플릿 [편집] 모달에서 코어의 언어탭·제목·본문·클릭 URL·변수 안내·[미리보기]·코어 [저장]을 숨긴다. 그 채널의 본문 규격이 코어 템플릿과 달라 확장이 편집기와 저장을 대신할 때 선언한다. 수신자 규칙·[취소]는 남는다 |
| `template_editor` | `'rich'\|'plain'\|'none'` | 본문 편집기의 **종류**를 채널이 정한다. `rich` 는 `extension_point` `html_editor` 슬롯(CKEditor 등이 채운다, 없으면 평문으로 폴백) · `plain` 은 평문 입력 · `none` 은 `hidden_template_editor` 와 같다. 코어 기본값은 **mail=`rich` · database=`plain`** 이고 미선언 채널은 `plain` 이다 |

**`template_editor` 를 반드시 선언해야 하는 이유** — 본문이 실제로 어떻게 그려지는지는 채널마다 다르다. 사이트내 알림(database)은 사용자 알림센터가 본문을 **평문으로** 그리므로, 편집기만 서식 편집기로 열어 두면 운영자가 넣은 태그가 사용자 화면에 **글자 그대로** 보인다. 관리자 [미리보기]도 이 값을 따르므로, 값을 잘못 선언하면 운영자가 본 것과 사용자가 받는 것이 갈린다.

`hidden_template_editor: true` 는 `template_editor: 'none'` 으로 해석되어 **하위호환이 유지된다** — 기존 확장은 고치지 않아도 된다.

`none`(또는 `hidden_template_editor`)을 선언한 확장은 편집 모달의 확장 지점 두 곳에 자기 UI 를 주입한다. 이름이 공통이라 extension_point 파일 1본이 그 모달을 둔 모든 화면(코어·게시판·쇼핑몰 설정, 같은 모달을 둔 플러그인 설정 화면 — GDPR·환율)에 주입된다. 주입 UI 가 읽는 데이터소스는 화면별 오버레이가 아니라 확장 지점 조각의 `data_sources` 에 둔다 — 그래야 확장이 모르는 화면(다른 플러그인 설정)에도 함께 실린다. 같은 id 를 오버레이에서 다시 선언하지 않는다(한 레이아웃 안 id 중복).

| extension_point | 위치 | props |
| --- | --- | --- |
| `notification_template_form_sections` | 수신자 규칙 다음, 코어 언어탭 앞 | `definition` · `template` · `channel` · `modalId` · `stateKey`(면별 코어 모달 상태 키) · `saveEndpoint`(코어 채널 템플릿 PUT) · `refetchDataSourceId`(면별 알림 정의 목록) |
| `notification_template_form_footer_actions` | [취소] 와 코어 [저장] 사이 | 위와 동일 |

확장은 이 props 만으로 코어 저장 계약을 이행한다 — 코어 엔드포인트·상태 키를 리터럴로 적지 않는다. 코어 채널 템플릿의 수신자 규칙은 `_global?.[extensionPointProps.stateKey]?.recipients` 로 읽어 바뀐 경우에만 `saveEndpoint` 로 PUT 한다(매번 PUT 하면 코어가 행을 "사용자 수정" 으로 표시한다). 선례: `plugins/_bundled/sirsoft-message_bizppurio/resources/extensions/notification_template_form_*.json`. 행 하단 확장 지점 `notification_definition_row_footer`(props `definition` · `activeChannel`)는 상태 요약 같은 읽기 전용 UI 용이다.

### 정의 타입 라벨의 공급처

관리자 알림 설정 화면의 정의 목록 제목은 DB `name` 컬럼이 아니라 프론트 다국어 키
`admin.settings.notification_definitions.types.{type}` 로 렌더된다. 이 키의 공급처는 정의 소유자를 따른다.

| 정의 소유 | 라벨 위치 |
| --- | --- |
| 코어 (`config/core.php` `notification_definitions`) | admin 템플릿 `lang/partial/{ko,en}/admin.json` 의 `settings.notification_definitions.types` (ja 는 템플릿 언어팩) |
| 모듈 | 각 모듈의 알림 설정 화면과 lang 이 담당 |

키가 없으면 예외도 경고도 없이 원시 키 문자열이 화면 제목으로 그대로 노출된다. 코어 정의를
추가하는 변경은 반드시 admin 템플릿 라벨(ko·en)과 템플릿 언어팩(ja)을 함께 추가해야 하며,
코어 정의 전수 ↔ 템플릿 라벨 패리티는 테스트가 자동 대조한다.

## 채널 템플릿을 시드하는 확장의 [기본값 복원] 의무

확장이 공통 시딩 훅(`core.notification.filter_seed_definitions`)으로 자기 채널의 템플릿 행을 알림 정의에 끼워 넣으면, 같은 증강을
`core.notification.filter_default_definitions` 에도 걸어야 한다. 관리자 화면의 [기본값 복원]은
`NotificationTemplateService::getDefaultTemplateData()` 가 이 필터를 통과시킨 정의 배열에서 해당 채널의 template 을 찾아
복원하므로, 시드 출처와 복원 출처가 같은 함수가 아니면 그 채널 행의 복원은 "기본 템플릿 데이터를 찾을 수 없습니다" 로 끝난다
(시드는 되는데 복원만 안 되는 상태라 오류 로그도 남지 않는다). 모듈이 자기 정의를 이 필터에 보태는 priority(20) 뒤에서 돌아야
모듈 정의도 증강된다. 선례: `plugins/_bundled/sirsoft-message_bizppurio/src/Listeners/SeedChannelTemplatesListener.php`.

### 채널별 비회원 발송 허용 (allow_guest)

채널이 비회원 발송을 허용하는지는 `config/notification.php` 채널 메타의 `allow_guest` 로 선언합니다.

```php
['id' => 'mail',     ..., 'allow_guest' => true ],   // 비회원 가능
['id' => 'database', ..., 'allow_guest' => false],   // 비회원 불가 (사이트내 알림)
```

- **미선언 채널은 기본 차단(false)** — 비회원 개인정보(이메일 등)가 의도치 않게 새 프로바이더로 노출되는 것을 막는 opt-in 정책입니다. (확장 단위 채널 활성 `isChannelEnabledForExtension` 의 "미선언=활성" 과 반대 방향)
- 모듈/플러그인이 `core.notification.filter_available_channels` 훅으로 추가하는 신규 채널(SMS·알림톡·앱푸시 등)도 동일하게 `allow_guest` 를 명시해야 비회원 발송이 허용됩니다.
- `NotificationChannelService::isChannelGuestAllowed($channelId)` 가 단일 진입점이며, `core.notification.channel_guest_allowed` 필터 훅으로 동적 재정의 가능합니다.

### 게이트 적용 지점

`GenericNotification::via()` 의 게이트 체인에 게스트 게이트가 합류합니다 (회원은 무영향).

```text
via()
  ├→ [게스트 게이트] notifiable 이 게스트 + 채널 allow_guest=false → 제외(skipped)
  ├→ isChannelEnabledForExtension (확장 채널 토글)
  └→ ChannelReadinessChecker (채널 설정 완료)
```

게스트 + database → 게이트 제외 → 발송 안 됨. database 가 차단되므로 `notifications` morph 테이블에 null-id 행이 생기지 않습니다.

### 휴대폰만 있는 비회원 (7.2.3)

`GuestNotifiable::fromContext()` 는 이메일(형식이 맞는 것)과 휴대폰(숫자만 남겨 9~15자리, `GuestNotifiable::normalizePhone()`) 중 **하나만 있어도** 수신자를 만듭니다. 형식이 틀린 이메일은 버리고 휴대폰만으로 만듭니다. 종전에는 이메일이 없으면 수신자를 만들지 않아 문자·알림톡까지 나가지 않았습니다.

| 상황 | 결과 | 발송 이력 사유 |
| --- | --- | --- |
| 이메일 없음 + 휴대폰 있음 | 메일 채널만 건너뛰고(`routeNotificationForMail()` 이 null, `GenericNotification` 이 메일을 「건너뜀」으로 기록) 문자·알림톡은 그 휴대폰으로 보낸다 | `notification.channel_guest_email_empty` |
| 이메일·휴대폰 모두 없음 (`guest_recipient` 에 `phone` 키를 실은 경우) | 수신자 0명 — 보내지 않음 | `notification.skipped.guest_contact_empty` |
| 이메일 없음 (`phone` 키를 싣지 않는 종전 확장) | 수신자 0명 — 보내지 않음 | `notification.skipped.guest_email_empty` (종전과 같음) |

- 사유 분기는 `NotificationHookListener` 가 `guest_recipient` 에 `phone` 키가 **있는지**로 가릅니다 — 휴대폰을 싣는 확장은 둘 다 없을 때만 0명이 되므로 `guest_contact_empty`, 종전 확장은 `guest_email_empty` 를 그대로 받습니다.
- `GuestNotifiable::hasEmail()` 이 메일 채널 판정의 단일 진입점입니다. `toContext()` 는 `phone` 을 함께 돌려줍니다(큐 직렬화 복원).
- 문자·알림톡 채널 드라이버는 비회원이면 알림 data 의 `GenericNotification::RECIPIENT_PHONE_KEY` 를 먼저 읽고, 없으면 `GuestNotifiable->phone` 으로 넘어가도록 구현합니다(번들 `sirsoft-message_bizppurio`). 그래서 도메인은 `guest_recipient.phone` 만 실어도 됩니다.
- 이 경로를 처음 쓰는 도메인은 이커머스 개인결제입니다(받는 사람 휴대폰 필수·이메일 선택).

## 수신자 분할 발송과 중복 방지 (공개 #139)

수신자가 많을 때(운영자가 「역할 기반 → 전 회원」을 고른 경우 등) 발송을 훅 잡 하나 안의 동기 루프로 돌리면, 잡이 연결의 `retry_after` 를 넘겨 다시 예약되거나 재시도될 때 처음부터 다시 돌아 같은 회원에게 같은 알림이 또 간다. 그래서 두 가지를 한다.

**① 분할 발송** — `NotificationHookListener` 는 템플릿마다 수신자를 **참조**(회원 id·비회원 연락처)로만 뽑는다(`NotificationRecipientResolver::resolveRefs()` — `resolve()` 와 같은 규칙·같은 중복 제거 키). 수신자가 묶음 크기(`notification.fanout.chunk_size`, 기본 100 · env `NOTIFICATION_FANOUT_CHUNK_SIZE`)를 넘으면 묶음마다 자식 잡(`dispatchChunk`)을 띄우고, 넘지 않으면 종전처럼 그 자리에서 보낸다. 자식 잡은 묶음의 회원을 id 순으로 다시 싣는다(역할·권한은 권한 판정이 읽는 컬럼만). 사이 사라진 회원은 건너뛴다. 발송 잡의 큐 옵션은 `tries: 5`(다른 사본을 기다리는 release 도 시도 1회를 쓰므로).

**② 수신자별 중복 방지** — `NotificationDeliveryGuard` 가 기준 **누락 방지 우선(at-least-once)** 으로 판정한다.

| 단계 | 동작 |
| --- | --- |
| 보내기 전 | `notification_deliveries` 에 `sending` 행을 선점(리스). 이미 `sent`·`skipped` 면 건너뜀, 다른 사본이 리스 안에서 보내는 중이면 보류 |
| 보낸 뒤 | 채널 결과 보고서(`DeliveryReport`)로 판정 — 보냄 → `sent`, 건너뜀 → `skipped`, **실패 → 선점 삭제**(재시도가 다시 보낸다) |
| 루프 끝 | 보류한 수신자를 한 번 더 본다(끝났으면 건너뜀, 리스가 지났으면 넘겨받아 보냄). 그래도 처리 중이면 `RetryHookListenerLaterException(리스+5초)` 로 잡을 미룬다 |

- 중복 방지 키: `sha256(이벤트 ID ␟ 알림 유형 ␟ 채널 ␟ 수신자 키)`. 이벤트 ID 는 훅 리스너 잡 단위(`HookContextCapture::eventId()`)라 재시도·재예약된 사본은 같은 키, 다른 사건은 다른 키다. 수신자 키는 `user:{id}` · `guest:{hash}` · `{모델}:{id}`.
- 리스(`notification.delivery.claim_lease_seconds`, 기본 60 · env `NOTIFICATION_DELIVERY_CLAIM_LEASE`)보다 오래 걸린 발송 1건(SMTP 정체)은 다른 사본이 넘겨받아 한 번 더 갈 수 있다 — 누락 방지 우선의 대가다. SMTP 1건 최장 응답보다 길게 둔다.
- 저장소가 실패하면(업데이트 직후 표가 아직 없는 등) 경고 한 번 남기고 선점한 것으로 보고 보낸다(fail-open).
- 탈퇴 회원 건너뜀은 `skipped` 로 확정해 재실행돼도 건너뜀 로그가 한 번만 남는다.
- 기록 보관: `notification.delivery.retention_days`(기본 7) — `php artisan notification-delivery:prune {--days=}` 가 매일 04:52 에 지운다.
- `notification_logs` 를 쓰지 않는 이유: 고유 키가 없고, 실패·건너뜀 행이 섞이며, 관리자 삭제·보존기간 정리로 방지가 풀리고, 리스 상태를 둘 곳이 없다.

**personalize 구독자 계약(재명시)** — `{hook_prefix}.notification.personalize_data` 필터는 큐 워커의 자식 잡에서 돈다. 자식 잡의 `$context`·`$args` 는 큐 직렬화를 거쳐 **모델이 아닌 객체는 null** 이 되므로, 구독자는 `$context` 의 스칼라만 읽는다.

### 발송 로깅

발송 성공·실패 로그(`core.notification.after_channel_send`·`channel_send_failed` 를 구독하는 `NotificationLogListener`)는 **발송 프로세스 안에서 동기**로 기록한다(공개 #139). 큐로 돌리면 이력이 늦게 보이고, 그 로그에 자기 발송건을 잇는 확장(비즈뿌리오 등)이 발송 때 남긴 프로세스 내 표식을 워커에서 찾지 못해 연결이 늘 실패했다. `core.mail.send_skipped` 는 종전대로 큐다.

비회원 발송도 기존 `notification_logs` 에 정상 기록됩니다 (`NotificationDispatcher::buildContext`).

- 게스트는 `recipient_user_id = null` + `recipient_identifier = 이메일` 로 기록됩니다. 게스트의 합성 키(`guest:...`)는 정수 FK 컬럼에 넣지 않습니다.
- 관리자 발송 이력 조회(`GET /api/admin/notification-logs?search={이메일}`)에서 `recipient_identifier` LIKE 검색으로 비회원 발송을 찾을 수 있습니다 (전체 접근 권한 기준).

### 채널 메타데이터 다국어 규칙

채널의 이름(`name`), 설명(`description`), 출처 라벨(`source_label`)은 **`{field}_key` 패턴으로 lang key 만 선언**하고, `NotificationChannelService::getAvailableChannels()` 가 활성 locale 기준으로 string 으로 해석해 반환합니다 (registry payload `name_key` 계약, 7.0.0-beta.4+).

```php
// config/notification.php — 올바른 패턴
[
    'id' => 'mail',
    'name_key' => 'notification.channels.mail.name',
    'description_key' => 'notification.channels.mail.description',
    'source' => 'core',
    'source_label_key' => 'notification.channels.core_default',
]
```

```php
// lang/ko/notification.php — lang key 정의 (en/ja 도 동일 구조)
'channels' => [
    'core_default' => '코어 기본 채널',
    'mail' => ['name' => '메일', 'description' => '이메일로 알림 발송'],
],
```

API 응답: `name` / `description` / `source_label` 가 **이미 활성 locale 로 해석된 string** 으로 반환됩니다. (`name_key` 등 lang key 도 응답에 함께 포함되어 lang pack 보강 가능)

프론트엔드 레이아웃에서 접근:

```json
"text": "{{ch.name ?? ch.id}}"
"text": "{{ch.source_label ?? ch.source}}"
```

| 금지 | 올바른 사용 |
|------|------------|
| `$t:admin.settings.notification_definitions.source_core` | `ch.source_label` (백엔드 해석 string) |
| 번역 파일에 채널 메타데이터 하드코딩 | `config/notification.php` 의 `*_key` + `lang/{locale}/notification.php` 의 lang key |
| `ch.name?.[$locale] ?? ch.name?.ko` (다국어 객체 가정) | `ch.name` (백엔드가 이미 해석) |

---

## 채널 Readiness 검증

미설정 채널(SMTP 미구성 등)은 발송 시도 자체를 건너뜁니다.

### 아키텍처

```text
GenericNotification::via()
  ├→ definition.channels (DB)
  ├→ hook filter (플러그인 채널 추가/제거)
  ├→ ChannelReadinessService 필터 (미설정 채널 제외)
  ├→ NotificationTemplateService 필터 (활성 템플릿 없는 채널 제외)
  │   └→ skipped 채널 → notification_logs에 사유 기록
  └→ return readyChannels

NotificationDispatcher::sendToNotifiable() — 모든 채널의 공통 게이트포인트
  ├→ core.notification.before_channel_send 훅
  ├→ parent::sendToNotifiable() (실제 발송)
  ├→ 성공 → core.notification.after_channel_send 훅 → NotificationLogListener가 자동 로깅
  └→ 실패 → core.notification.channel_send_failed 훅 → 에러 로깅 + 다른 채널 계속 발송
```

### 발송 공통 훅 (NotificationDispatcher)

| 훅 | 시점 | 용도 |
|---|------|------|
| `core.notification.before_channel_send` | 발송 전 | 전처리, 필터링 |
| `core.notification.after_channel_send` | 발송 성공 | 로깅, 통계 |
| `core.notification.channel_send_failed` | 발송 실패 | 에러 로깅 |

모든 채널(mail, database, 플러그인 추가 채널)이 자동으로 이 훅을 통과합니다.
플러그인/모듈이 별도 조치 없이도 모든 채널 발송이 `notification_logs`에 자동 기록됩니다.
커스텀 로깅이 필요하면 동일 훅을 별도 리스너에서 구독하면 됩니다.
메일 발송 공통 훅 `core.mail.after_send`·`core.mail.send_failed` 는 로그 리스너가 구독하지 않습니다 — 알림 경유 메일은 위
`after_channel_send`·`channel_send_failed` 로 이미 기록되므로 둘 다 구독하면 한 건이 두 번 남습니다(알림을 거치지 않는 예외인
테스트 메일은 기록하지 않습니다).

### 코어 채널 체크 조건

| 채널 | mailer | 필수 조건 |
|------|--------|----------|
| mail | smtp | `host`, `port`, `from_address` (기본값 제외) |
| mail | mailgun | `mailgun_domain`, `mailgun_secret`, `from_address` |
| mail | ses | `ses_key`, `ses_secret`, `from_address` |
| mail | log/array | 항상 ready (개발용) |
| database | - | `notifications` 테이블 존재 |

### 플러그인 채널 확장

채널 등록 시 readiness 체커도 함께 등록해야 합니다:

```php
// 1. 채널 추가 (기존)
HookManager::addFilter('core.notification.filter_available_channels', function ($channels) {
    $channels[] = ['id' => 'fcm', 'name' => [...], ...];
    return $channels;
}, priority: 10);

// 2. readiness 체커 등록 (필수)
HookManager::addFilter('core.notification.channel_readiness', function ($result, $channelId) {
    if ($channelId !== 'fcm') return $result;
    if (empty(config('services.fcm.server_key'))) {
        return ['ready' => false, 'reason' => 'fcm.server_key_empty'];
    }
    return ['ready' => true, 'reason' => null];
}, priority: 10);
```

미등록 채널은 기본 `ready=true` (발송 시도 허용).

### 관리자 API

`GET /api/admin/notification-channels` 응답에 각 채널별 `readiness` 포함:

```json
{ "id": "mail", "readiness": { "ready": false, "reason": "notification.readiness.mail_smtp_host_empty" } }
```

---

## 기존 시스템과의 호환

- `mail_templates`, `board_mail_templates`, `ecommerce_mail_templates` 테이블 + 모델/시더/컨트롤러/Repository는 **7.0.0-beta.2 에서 일괄 제거됨**
- 코어 `mail_templates`·`mail_send_logs` 는 생성 마이그레이션이 남아 신규 설치에 빈 테이블이 생기던 것을 7.1.0 에서 정리했다 — 생성 마이그레이션을 지우고 `08_DropLegacyMailTables` 스텝이 기존 설치의 빈 테이블을 지운다
- 본인인증 메시지 테이블(`identity_message_definitions`·`identity_message_templates`)은 7.1.0 에서 알림 정의(`category=identity`)로 통합됨 — 위 「본인인증 알림」 참조
- 운영 환경 데이터는 `Upgrade_7_0_0_beta_2` (코어) + `Upgrade_1_0_0_beta_2` (보드/이커머스) 가 `notification_definitions` + `notification_templates` 로 이관
- `drop_*_mail_templates_table` 마이그레이션이 레거시 테이블을 제거 (down 시 스키마 복원)
- 다국어 헬퍼 + 변수 치환 trait 은 `NotificationContentBehavior` 로 리네임되어 NotificationTemplate 전용으로 사용됨 (구 `MailTemplateBehavior`)
