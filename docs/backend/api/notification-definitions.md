# Notification Definitions API 레퍼런스

> **소유**: 코어 · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Notification Definitions 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/admin/notification-definitions
<!-- @generated:start:api.admin.notification-definitions.index -->
- **라우트명**: `api.admin.notification-definitions.index`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@index`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| search | query | string | 아니오 | max 255 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| extension_type | query | string | 아니오 | `core`, `module`, `plugin` | 확장 유형 (core/module/plugin/template) |
| extension_identifier | query | string | 아니오 | max 100 | 확장 식별자 |
| include_hidden | query | boolean | 아니오 | — | 확장이 숨긴 알림 종류(필터 `core.notification_definition.filter_hidden_type_prefixes`)도 함께 받기 (7.2.1) |
| category | query | string | 아니오 | `general`, `identity` | 분류 필터 — `identity` 는 본인인증 메일 문구(7.1.0~), `general` 은 그 밖의 알림(분류 값이 비어 있는 정의 포함). 생략하면 전체 |
| channel | query | string | 아니오 | max 50 | 채널 필터 — 활성 채널(`channels`) 배열에 이 채널을 포함하는 정의만 조회 (mail, database 등) |
| template_channel | query | string | 아니오 | max 50 | 목록에 실을 템플릿을 한 채널로 좁힙니다. `channel` 과 달리 정의 행은 그대로 두고 각 행의 `templates` 만 좁힙니다. **지정하지 않으면 `templates` 키 자체가 응답에 없습니다** — 정의 하나당 채널 × 로케일만큼의 제목·본문이 실리는 것을 막기 위한 기본값입니다. `all` 을 주면 좁히지 않고 전 채널 템플릿을 싣습니다. 켠 채널을 한 목록에 함께 그리는 화면(확장 설정 등)을 위한 값이며, 응답이 커지므로 정의를 좁혀 부르는 호출자만 쓰세요. 정의 한 건의 전 채널 템플릿만 필요하면 단건 조회가 더 낫습니다 |
| is_active | query | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| sort_by | query | string | 아니오 | `id`, `type`, `extension_type`, `is_active`, `created_at`, `updated_at` | 정렬 기준 필드명 |
| sort_order | query | string | 아니오 | `asc`, `desc` | 정렬 방향 (asc 오름차순 / desc 내림차순) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.notification_definition.index_validation_rules`, `core.identity.message_definition.index_validation_rules`).

**요청 예시**

```http
GET /api/admin/notification-definitions?search=%EC%98%88%EC%8B%9C%EA%B0%92&extension_type=core&extension_identifier=example-key&category=identity&channel=%EC%98%88%EC%8B%9C%EA%B0%92&template_channel=%EC%98%88%EC%8B%9C%EA%B0%92&is_active=1&per_page=1&sort_by=id&sort_order=asc HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| number | integer | `1` | 목록에서의 순번 (페이지네이션 반영 행 번호 — HasRowNumber 파생) |
| id | integer | `1` | 기본 키 (내부 식별자) |
| type | string | `new_comment` | 알림 타입 (welcome, order_confirmed 등) |
| hook_prefix | string | `sirsoft-board` | 훅 접두사 (core.auth, sirsoft-ecommerce 등) |
| extension_type | string | `module` | 확장 타입: core, module, plugin |
| extension_identifier | string | `sirsoft-board` | 확장 식별자: core, sirsoft-board 등. 운영자가 추가한 본인인증 정책별 문구는 `core` 유형의 `admin` |
| category | string\|null | `identity` | 분류 — `identity`(본인인증 메일 문구) 또는 null(일반 알림) |
| policy_key | string\|null | `admin.withdraw_confirm` | 본인인증 정책별 문구(`identity.policy.*`)가 붙은 정책 키. 100자를 넘어 type 이 해시(`identity.policy.~…`)로 줄어도 원래 키를 싣는다 — 화면의 「이미 문구가 있는 정책」 판정용. 그 밖의 정의는 null |
| name | object | `{"ko":"새 댓글 알림","en":"New Comment Notification"}` | 다국어 이름 ({"ko": "회원가입 환영", "en": "Welcome"}) |
| description | object | `{"ko":"게시글에 새 댓글이 작성되면 게시글 작성자에게 발송","en":"Sent to post a…` | 다국어 설명 |
| variables | array | `[{"key":"name","description":"수신자 이름"},{"key":"app_name",…` | 사용 가능 변수 메타데이터 ([{key, description}]) — `description` 은 요청 언어로 싣는다(언어 파일 `notification.variables.*`·`{확장}::messages.notification_variables.*`, 키가 없으면 선언 문자열). 본인인증 알림이 아니면 선언한 변수 뒤에 회원 공통 변수(`member.display_name`, `member.<키>`, `member.custom.<키>`)가 `group: "member"` 와 함께 덧붙는다(7.2.0) |
| channels | array | `["mail","database"]` | 활성 채널 (["mail", "database"]) |
| hooks | array | `["sirsoft-board.comment.after_create"]` | 트리거 훅 목록 (["core.auth.after_register"]). 본인인증 정의는 훅으로 발송하지 않으므로 빈 배열 |
| relations | array | `[]` | 「관련 사용자」 수신자로 고를 수 있는 관계 키 목록 (정의 선언 `relations`). 비면 화면이 수신자 타입 「관련 사용자」를 감추고, 템플릿 저장 때 `relation` 값이 이 목록 안에 있는지 검증한다 |
| relation_labels | object | `{"seller":"판매자"}` | 관계 키 → 운영자가 읽을 이름 맵 (`relations` 의 각 키). 확장 알림은 `{식별자}::messages.notification_relations.{관계}`, 코어는 `notification.relations.{관계}` 에서 찾고, 이름이 없으면 키를 그대로 싣는다. 관계가 없으면 빈 배열 관계가 없으면 빈 배열 `[]` 로 온다. |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `true` | default 여부 |
| has_customized_templates | boolean | `false` | 기본값에서 수정된 템플릿이 하나라도 있는지. `template_channel` 로 좁혀도 **모든 채널**을 기준으로 판정하므로, 지금 보고 있지 않은 채널만 수정된 경우에도 true 다 (되돌리기 버튼 노출 조건) |
| created_at | string | `2026-07-30 18:45:11` | 생성 일시 |
| updated_at | string | `2026-07-30 18:45:11` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":false}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵. `can_delete` 는 권한(`core.settings.update`)에 더해 **운영자가 추가한 본인인증 정의**(`category=identity` · `extension_identifier=admin` · 기본 아님)일 때만 true — 목록 행과 상세가 같은 값을 준다(목록 행이 늘 false 이던 결함 수정, 7.1.0) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "알림 정의 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "number": 1,
                "id": 1,
                "type": "new_comment",
                "hook_prefix": "sirsoft-board",
                "extension_type": "module",
                "...": "(13개 키 생략, 총 18개)"
            },
            {
                "number": 2,
                "id": 2,
                "type": "reply_comment",
                "hook_prefix": "sirsoft-board",
                "extension_type": "module",
                "...": "(13개 키 생략, 총 18개)"
            },
            "... (총 23건 중 2건 표시)"
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 25,
            "total": 23,
            "from": 1,
            "...": "(2개 키 생략, 총 7개)"
        },
        "abilities": {
            "can_update": true,
            "can_create": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 등록된 알림 정의 목록을 페이지네이션으로 조회합니다. 인증(`auth:sanctum`)과 `core.settings.read` 권한이 필요합니다. `search`, `extension_type`, `extension_identifier`, `category`, `channel`, `is_active` 로 필터링하고 `sort_by`/`sort_order` 로 정렬하며, 확장이 `core.notification_definition.index_validation_rules` 훅으로 필터를 추가할 수 있습니다. 확장이 자기 화면에서만 다루는 알림 종류(예: 쇼핑몰 쿠폰별 발급 알림 `coupon_issued.{id}`)는 `core.notification_definition.filter_hidden_type_prefixes`(인자: 접두 문자열 배열 — 처음엔 빈 배열, 목록 조회 조건 배열)가 돌려준 접두로 시작하는 종류(`type`)가 목록에서 빠지고, `include_hidden=1` 이면 함께 받습니다(7.2.1). 숨긴 종류도 단건 조회·수정·미리보기·기본값 복원은 그대로 됩니다. 관리자 알림 정의 관리 목록 화면을 렌더링할 때 사용합니다.


### POST /api/admin/notification-definitions
<!-- @generated:start:api.admin.notification-definitions.store -->
- **라우트명**: `api.admin.notification-definitions.store`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@store`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | body | string | 예 | `identity` | 분류 — 지금은 본인인증 정책별 문구만 추가할 수 있습니다 |
| policy_key | body | string | 예 | max 120 | 문구를 붙일 **운영자 추가** 본인인증 정책 키(`identity_policies.source_type=admin`). 같은 정책에 이미 문구가 있으면 422 |
| name | body | object | 예 | 로케일별 max 200 | 다국어 이름 (`{"ko": "...", "en": "..."}`, 기본 로케일 필수) |
| description | body | object | 아니오 | 로케일별 max 1000 | 다국어 설명 |
| templates | body | object | 예 | — | 채널별 템플릿 — 지금은 `mail` 만 |
| templates.mail | body | array | 예 | — | 메일 템플릿 묶음 — `subject`·`body` 를 담는 객체 (본인인증 문구는 메일 수단만 지원) |
| templates.mail.subject | body | object | 예 | 로케일별 max 500 | 메일 제목 |
| templates.mail.body | body | object | 예 | 로케일별 max 65535 | 메일 본문(HTML). 변수 `{code}`·`{action_url}`·`{expire_minutes}`·`{purpose_label}`·`{app_name}`·`{site_url}`·`{recipient_email}` |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.notification_definition.store_validation_rules`, `core.identity.message_definition.store_validation_rules`).

**요청 예시**

```http
POST /api/admin/notification-definitions HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json
Authorization: Bearer {YOUR_TOKEN}

{
    "category": "identity",
    "policy_key": "admin.withdraw_confirm",
    "name": {"ko": "탈퇴 확인 인증", "en": "Withdrawal Confirmation"},
    "templates": {
        "mail": {
            "subject": {"ko": "[{app_name}] 탈퇴 확인 인증번호", "en": "[{app_name}] Withdrawal Verification Code"},
            "body": {"ko": "<p>인증번호: <strong>{code}</strong></p>", "en": "<p>Code: <strong>{code}</strong></p>"}
        }
    }
}
```

**응답 필드** (`data` 내부)

단건 조회(`GET /api/admin/notification-definitions/{definition}`)와 같은 형태입니다. `type` 은 `identity.policy.{policy_key}`
(100자를 넘으면 `identity.policy.~{sha1 앞 20자}`), `extension_type=core`, `extension_identifier=admin`, `category=identity`,
`channels=["mail"]`, `hooks=[]`, `is_default=false` 로 만들어집니다.

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "본인인증 정책별 문구가 추가되었습니다.",
    "data": {
        "id": 57,
        "type": "identity.policy.admin.withdraw_confirm",
        "hook_prefix": "core.identity",
        "extension_type": "core",
        "extension_identifier": "admin",
        "category": "identity",
        "policy_key": "admin.withdraw_confirm",
        "name": {"ko": "탈퇴 확인 인증", "en": "Withdrawal Confirmation"},
        "description": null,
        "variables": [
            {"key": "code", "description": "인증 코드 (text_code 흐름)"},
            {"key": "action_url", "description": "검증 링크 URL (link 흐름)"},
            {"key": "expire_minutes", "description": "만료까지 남은 분"},
            {"key": "purpose_label", "description": "인증 목적 라벨 (다국어)"},
            {"key": "app_name", "description": "사이트명"},
            {"key": "site_url", "description": "사이트 URL"},
            {"key": "recipient_email", "description": "수신자 이메일"}
        ],
        "channels": ["mail"],
        "hooks": [],
        "relations": [],
        "relation_labels": [],
        "is_active": true,
        "is_default": false,
        "templates": [
            {
                "id": 133,
                "definition_id": 57,
                "channel": "mail",
                "subject": {"ko": "[{app_name}] 탈퇴 확인 인증번호", "en": "[{app_name}] Withdrawal Verification Code"},
                "body": {"ko": "<p>인증번호: <strong>{code}</strong></p>", "en": "<p>Code: <strong>{code}</strong></p>"},
                "click_url": null,
                "recipients": null,
                "is_active": true,
                "is_default": false,
                "user_overrides": null,
                "updated_by": 1,
                "created_at": "2026-12-21 10:00:00",
                "updated_at": "2026-12-21 10:00:00",
                "abilities": {"can_update": true, "can_delete": true}
            }
        ],
        "created_at": "2026-12-21 10:00:00",
        "updated_at": "2026-12-21 10:00:00",
        "abilities": {"can_update": true, "can_delete": true}
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 검증 실패 — 운영자 정책이 아닌 키(`validation.identity_notification.policy_key_not_admin_policy`), 이미 문구가 있는 정책(`validation.identity_notification.definition_already_exists`) 등 |
| 500 | Internal Server Error | 저장 실패 (`notification.definition_create_failed`) |

<!-- @generated:end -->

**설명** 운영자가 등록한 본인인증 정책에 전용 메일 문구를 붙입니다(201). 인증(`auth:sanctum`)과 `core.settings.update` 권한이 필요합니다. 붙인 문구는 그 정책으로 인증할 때 인증 목적별 문구·공통 기본 문구보다 먼저 쓰입니다(3단 폴백 — `docs/backend/notification-system.md` 「본인인증 알림」). 훅 `core.notification_definition.before_create`·`filter_create_data`·`after_create` 가 발화합니다.


### GET /api/admin/notification-definitions/{definition}
<!-- @generated:start:api.admin.notification-definitions.show -->
- **라우트명**: `api.admin.notification-definitions.show`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@show`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| definition | path | string | 예 | — | 대상 definition의 식별자 |

**요청 예시**

```http
GET /api/admin/notification-definitions/{definition} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| type | string | `new_comment` | 알림 타입 (welcome, order_confirmed 등) |
| hook_prefix | string | `sirsoft-board` | 훅 접두사 (core.auth, sirsoft-ecommerce 등) |
| extension_type | string | `module` | 확장 타입: core, module, plugin |
| extension_identifier | string | `sirsoft-board` | 확장 식별자: core, sirsoft-board 등 |
| category | null | `null` | 알림 분류 (identity = 본인인증 알림, null = 일반 알림) |
| policy_key | null | `null` | 본인인증 정책별 문구(`identity.policy.*`)가 붙은 정책 키. 100자를 넘어 type 이 해시로 줄어도 원래 키를 싣는다. 정책별 문구가 아니면 null |
| name | object | `{"ko":"새 댓글 알림","en":"New Comment Notification"}` | 다국어 이름 ({"ko": "회원가입 환영", "en": "Welcome"}) |
| description | object | `{"ko":"게시글에 새 댓글이 작성되면 게시글 작성자에게 발송","en":"Sent to post a…` | 다국어 설명 |
| variables | array | `[{"key":"name","description":"수신자 이름"},{"key":"app_name",…` | 사용 가능 변수 메타데이터 ([{key, description}]) — `description` 은 요청 언어로 싣는다(언어 파일 `notification.variables.*`·`{확장}::messages.notification_variables.*`, 키가 없으면 선언 문자열). 본인인증 알림이 아니면 선언한 변수 뒤에 회원 공통 변수(`member.display_name`, `member.<키>`, `member.custom.<키>`)가 `group: "member"` 와 함께 덧붙는다(7.2.0) |
| channels | array | `["mail","database"]` | 활성 채널 (["mail", "database"]) |
| hooks | array | `["sirsoft-board.comment.after_create"]` | 트리거 훅 목록 (["core.auth.after_register"]) |
| relations | array | `[]` | 이 정의가 지원하는 관련 사용자 relation 키 목록 (선언이 없으면 화면이 「관련 사용자」를 감춘다) |
| relation_labels | object | `{"seller":"판매자"}` | 관계 키 → 운영자가 읽을 이름 맵 (`relations` 의 각 키). 확장 알림은 `{식별자}::messages.notification_relations.{관계}`, 코어는 `notification.relations.{관계}` 에서 찾고, 이름이 없으면 키를 그대로 싣는다. 관계가 없으면 빈 배열 관계가 없으면 빈 배열 `[]` 로 온다. |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `true` | default 여부 |
| templates | array | `[{"id":2,"definition_id":1,"channel":"database","subject"…` | 채널별 알림 템플릿 목록 (templates 관계 로드 시 NotificationTemplateResource 배열, 미로드 시 null) |
| created_at | string | `2026-07-30 18:45:11` | 생성 일시 |
| updated_at | string | `2026-07-30 18:45:11` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "알림 정의를 조회했습니다.",
    "data": {
        "id": 1,
        "type": "new_comment",
        "hook_prefix": "sirsoft-board",
        "extension_type": "module",
        "extension_identifier": "sirsoft-board",
        "name": {
            "ko": "새 댓글 알림",
            "en": "New Comment Notification"
        },
        "description": {
            "ko": "게시글에 새 댓글이 작성되면 게시글 작성자에게 발송",
            "en": "Sent to post author when a new comment is posted"
        },
        "variables": [
            {
                "key": "name",
                "description": "수신자 이름"
            },
            {
                "key": "app_name",
                "description": "사이트명"
            },
            {
                "key": "board_name",
                "description": "게시판 이름"
            },
            {
                "key": "post_title",
                "description": "게시글 제목"
            },
            {
                "key": "comment_author",
                "description": "댓글 작성자"
            },
            {
                "key": "comment_content",
                "description": "댓글 내용 (200자)"
            },
            {
                "key": "post_url",
                "description": "게시글 URL"
            },
            {
                "key": "site_url",
                "description": "사이트 URL"
            }
        ],
        "channels": [
            "mail",
            "database"
        ],
        "hooks": [
            "sirsoft-board.comment.after_create"
        ],
        "is_active": true,
        "is_default": true,
        "templates": [
            {
                "id": 2,
                "definition_id": 1,
                "channel": "database",
                "subject": {
                    "ko": "게시글에 새 댓글이 달렸습니다",
                    "en": "New comment on your post"
                },
                "body": {
                    "ko": "{comment_author}님이 '{board_name}' 게시글 '{post_title}'에 댓글을 남겼습니다.",
                    "en": "{comment_author} commented on your post '{post_title}' in '{board_name}'."
                },
                "click_url": "{post_url}",
                "recipients": [
                    {
                        "type": "related_user",
                        "relation": "post_author",
                        "exclude_trigger_user": true
                    }
                ],
                "is_active": true,
                "is_default": true,
                "user_overrides": null,
                "updated_by": null,
                "created_at": "2026-07-30 18:45:11",
                "updated_at": "2026-07-30 18:45:11",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            },
            {
                "id": 1,
                "definition_id": 1,
                "channel": "mail",
                "subject": {
                    "ko": "[{board_name}] 게시글에 새 댓글이 등록되었습니다",
                    "en": "[{board_name}] New comment on your post"
                },
                "body": {
                    "ko": "<h1>{name}님, 안녕하세요.</h1><p><strong>{board_name}</strong> 게시판의 게시글에 <strong>{comment_author}</strong>님이 댓글을 남겼습니다.</p><blockquote style=\"border-left: 3px solid #cbd5e0; padding-left: 12px; color: #718096;\">{comment_content}</blockquote><table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin: 24px 0;\"><tr><td align=\"center\"><a href=\"{post_url}\" style=\"display: inline-block; padding: 12px 32px; background-color: #2d3748; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: 600; font-size: 14px;\">게시글 보기</a></td></tr></table><p>감사합니다,<br><a href=\"{site_url}\">{app_name}</a></p>",
                    "en": "<h1>Hello, {name}.</h1><p><strong>{comment_author}</strong> commented on your post in <strong>{board_name}</strong>.</p><blockquote style=\"border-left: 3px solid #cbd5e0; padding-left: 12px; color: #718096;\">{comment_content}</blockquote><table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin: 24px 0;\"><tr><td align=\"center\"><a href=\"{post_url}\" style=\"display: inline-block; padding: 12px 32px; background-color: #2d3748; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: 600; font-size: 14px;\">View Post</a></td></tr></table><p>Thank you,<br><a href=\"{site_url}\">{app_name}</a></p>"
                },
                "click_url": null,
                "recipients": [
                    {
                        "type": "related_user",
                        "relation": "post_author",
                        "exclude_trigger_user": true
                    }
                ],
                "is_active": true,
                "is_default": true,
                "user_overrides": null,
                "updated_by": null,
                "created_at": "2026-07-30 18:45:11",
                "updated_at": "2026-07-30 18:45:11",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            }
        ],
        "created_at": "2026-07-30 18:45:11",
        "updated_at": "2026-07-30 18:45:11",
        "abilities": {
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 단일 알림 정의의 상세 정보를 조회하며, 응답에 소속 템플릿(`templates`)을 함께 로드합니다. 인증(`auth:sanctum`)과 `core.settings.read` 권한이 필요합니다. `definition` 경로 파라미터로 대상을 지정하며, 정의 편집 화면 진입 시 채널별 템플릿을 포함한 전체 구성을 불러올 때 사용합니다.


### PUT /api/admin/notification-definitions/{definition}
<!-- @generated:start:api.admin.notification-definitions.update -->
- **라우트명**: `api.admin.notification-definitions.update`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@update`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| definition | path | string | 예 | — | 대상 definition의 식별자 |
| channels | body | array | 아니오 | min 1 | 활성 채널 목록 — 이 정의가 발송에 사용할 채널 배열 (각 원소 최대 50자, mail·database 등). 지정 시 최소 1개 필요. 허용 채널은 `config('notification.default_channels')` 에 `core.notification.filter_available_channels` 훅으로 확장이 추가한 채널을 더해 런타임에 결정된다. 목록에 없는 채널은 거부되지만, 해당 정의에 이미 저장되어 있던 채널은 통과한다(채널 제공 확장을 비활성화해도 기존 레코드 수정이 막히지 않도록) |
| hooks | body | array | 아니오 | — | 트리거 훅 목록 — 이 알림을 발송시키는 훅 이름 배열 (각 원소 최대 255자, core.auth.after_register 등) |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.notification_definition.update_validation_rules`, `core.identity.message_definition.update_validation_rules`).

**요청 예시**

```http
PUT /api/admin/notification-definitions/{definition} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "channels": [
        "예시값"
    ],
    "hooks": [
        "예시값"
    ],
    "is_active": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드. 수정된 알림 정의를 `templates` 관계와 함께 반환합니다 (`NotificationDefinitionResource`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| type | string | `apidoc-sample.event` | 알림 타입 (welcome, order_confirmed 등) |
| hook_prefix | string | `core` | 훅 접두사 (core.auth, sirsoft-ecommerce 등) |
| extension_type | string | `core` | 이 정의를 소유한 확장의 타입 (core/module/plugin) |
| extension_identifier | string | `` | 이 정의를 소유한 확장의 식별자 (코어는 빈 문자열) |
| name | object | `{"ko":"API 문서 샘플 알림","en":"API Doc Sample Notification"}` | 다국어 이름 (로케일별 값 객체) |
| description | object | `{"ko":"문서 실측용 알림 정의","en":"Sample notification"}` | 다국어 설명 (로케일별 값 객체) |
| variables | array | `[]` | 사용 가능 변수 메타데이터 ([{key, description}]) — `description` 은 요청 언어로 싣는다(언어 파일 `notification.variables.*`·`{확장}::messages.notification_variables.*`, 키가 없으면 선언 문자열). 본인인증 알림이 아니면 선언한 변수 뒤에 회원 공통 변수(`member.display_name`, `member.<키>`, `member.custom.<키>`)가 `group: "member"` 와 함께 덧붙는다(7.2.0) |
| channels | array | `["database","mail"]` | 수정 후의 활성 채널 (["mail", "database"]) |
| hooks | array | `[]` | 수정 후의 트리거 훅 목록 (["core.auth.after_register"]) |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `false` | default 여부 (사용자 수정 시 false) |
| templates | array | `[{"id":1,"definition_id":1,"channel":"mail", ...}]` | 채널별 알림 템플릿 목록 (`templates` 관계를 로드해 반환 — NotificationTemplateResource 배열) |
| created_at | string | `2026-07-08 10:41:24` | 생성 일시 |
| updated_at | string | `2026-07-08 12:14:43` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update/can_delete — 모두 `core.settings.update` 기준) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "알림 정의가 수정되었습니다.",
    "data": {
        "id": 1,
        "type": "apidoc-sample.event",
        "hook_prefix": "core",
        "extension_type": "core",
        "extension_identifier": "",
        "name": {
            "ko": "API 문서 샘플 알림",
            "en": "API Doc Sample Notification"
        },
        "description": {
            "ko": "문서 실측용 알림 정의",
            "en": "Sample notification"
        },
        "variables": [],
        "channels": [
            "database",
            "mail"
        ],
        "hooks": [],
        "is_active": true,
        "is_default": false,
        "templates": [
            {
                "id": 1,
                "definition_id": 1,
                "channel": "mail",
                "subject": "API 문서 샘플 템플릿 제목",
                "body": "안녕하세요 {{name}} 님, 문서 실측용 본문입니다.",
                "click_url": "/admin/apidoc-sample",
                "recipients": [
                    {
                        "type": "role",
                        "value": "admin",
                        "display_name": "관리자"
                    }
                ],
                "is_active": true,
                "is_default": false,
                "user_overrides": null,
                "updated_by": "a234c2b1-cde8-437f-b28b-23323be2b98d",
                "created_at": "2026-07-08 10:41:24",
                "updated_at": "2026-07-08 10:41:24",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            }
        ],
        "created_at": "2026-07-08 10:41:24",
        "updated_at": "2026-07-08 12:14:43",
        "abilities": {
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 알림 정의의 활성 채널(`channels`), 트리거 훅(`hooks`), 활성 상태(`is_active`)를 수정합니다. 인증(`auth:sanctum`)과 `core.settings.update` 권한이 필요합니다. Service 계층에서 수정 후 템플릿을 다시 로드해 반환하며, 확장이 `core.notification_definition.update_validation_rules` 훅으로 추가 파라미터를 검증에 넣을 수 있습니다. 발송 채널 구성이나 훅 연결을 변경할 때 사용합니다.

**템플릿이 없는 수단(7.2.0)** 저장한 `channels` 가운데 그 정의에 템플릿 행이 없는 수단이 있으면, 같은 트랜잭션에서 빈 템플릿을 만든다 — 제목 `null`, 본문 `[]`, 받는 사람 `[]`, `is_active=false`, `is_user_created=true`. 발송은 템플릿 행이 있는 채널로만 나가므로, 확장이 그 수단의 템플릿을 선언하지 않았어도 운영자가 수단을 켜면 바로 편집할 곳이 생긴다. 이미 템플릿이 있는 수단은 건드리지 않고, 수단을 다시 빼도 만든 행은 지우지 않는다(다시 켜면 써 둔 내용이 그대로다). 응답의 `templates` 에 새 행이 함께 실린다.

**수정 보존** `channels` 는 운영자 수정 추적 대상이다(`user_overrides` 에 `channels`). 확장을 업데이트해도 운영자가 바꾼 발송 수단 목록이 선언값으로 덮이지 않는다. 순서만 바꾼 저장은 수정으로 치지 않는다.


### DELETE /api/admin/notification-definitions/{definition}
<!-- @generated:start:api.admin.notification-definitions.destroy -->
- **라우트명**: `api.admin.notification-definitions.destroy`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| definition | path | integer | 예 | — | 삭제할 알림 정의 ID |

**요청 예시**

```http
DELETE /api/admin/notification-definitions/42 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — `notification.definition_deleted`)._

**응답 필드** (`data` 내부)

_`data` 는 `null` 입니다 — 성공 메시지만 반환합니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "본인인증 정책별 문구가 삭제되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.update`)이 없는 경우, 또는 대상이 운영자가 추가한 본인인증 정의가 아닌 경우 — 코어·확장 선언 정의와 일반 알림은 지울 수 없습니다 (`notification.definition_delete_forbidden`) |
| 404 | Not Found | 해당 ID 의 정의가 없는 경우 |
| 500 | Internal Server Error | 삭제 실패 (`notification.definition_delete_failed`) |

<!-- @generated:end -->

**설명** 운영자가 추가한 본인인증 정책별 문구를 지웁니다(200). 템플릿이 함께 지워지고, 그 정책의 인증 메일은 다음 발송부터 인증 목적별 문구 → 공통 기본 문구로 돌아갑니다. 지울 수 있는지는 응답 항목의 `abilities.can_delete` 와 같은 기준입니다.


### POST /api/admin/notification-definitions/{definition}/reset
<!-- @generated:start:api.admin.notification-definitions.reset -->
- **라우트명**: `api.admin.notification-definitions.reset`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@reset`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| definition | path | string | 예 | — | 대상 definition의 식별자 |

**요청 예시**

```http
POST /api/admin/notification-definitions/{definition}/reset HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| type | string | `new_comment` | 알림 타입 (welcome, order_confirmed 등) |
| hook_prefix | string | `sirsoft-board` | 훅 접두사 (core.auth, sirsoft-ecommerce 등) |
| extension_type | string | `module` | 이 리소스를 소유한 확장의 타입 (core/module/plugin/template) |
| extension_identifier | string | `sirsoft-board` | 이 리소스를 소유한 확장의 식별자 |
| name | object | `{"ko":"새 댓글 알림","en":"New Comment Notification"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object | `{"ko":"게시글에 새 댓글이 작성되면 게시글 작성자에게 발송","en":"Sent to post a…` | 설명 (다국어 필드는 로케일별 값 객체) |
| variables | array | `[{"key":"name","description":"수신자 이름"},{"key":"app_name",…` | 사용 가능 변수 메타데이터 ([{key, description}]) — `description` 은 요청 언어로 싣는다(언어 파일 `notification.variables.*`·`{확장}::messages.notification_variables.*`, 키가 없으면 선언 문자열). 본인인증 알림이 아니면 선언한 변수 뒤에 회원 공통 변수(`member.display_name`, `member.<키>`, `member.custom.<키>`)가 `group: "member"` 와 함께 덧붙는다(7.2.0) |
| channels | array | `["mail","database"]` | 활성 채널 (["mail", "database"]) |
| hooks | array | `["sirsoft-board.comment.after_create"]` | 트리거 훅 목록 (["core.auth.after_register"]) |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `true` | default 여부 |
| templates | array | `[{"id":2,"definition_id":1,"channel":"database","subject"…` | 템플릿 목록 (각 원소 identifier/name 등 — 템플릿 관계 파생) |
| created_at | string | `2026-07-30 18:45:11` | 생성 일시 |
| updated_at | string | `2026-07-30 18:45:11` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "알림 정의의 모든 템플릿이 기본값으로 복원되었습니다.",
    "data": {
        "id": 1,
        "type": "new_comment",
        "hook_prefix": "sirsoft-board",
        "extension_type": "module",
        "extension_identifier": "sirsoft-board",
        "name": {
            "ko": "새 댓글 알림",
            "en": "New Comment Notification"
        },
        "description": {
            "ko": "게시글에 새 댓글이 작성되면 게시글 작성자에게 발송",
            "en": "Sent to post author when a new comment is posted"
        },
        "variables": [
            {
                "key": "name",
                "description": "수신자 이름"
            },
            {
                "key": "app_name",
                "description": "사이트명"
            },
            {
                "key": "board_name",
                "description": "게시판 이름"
            },
            {
                "key": "post_title",
                "description": "게시글 제목"
            },
            {
                "key": "comment_author",
                "description": "댓글 작성자"
            },
            {
                "key": "comment_content",
                "description": "댓글 내용 (200자)"
            },
            {
                "key": "post_url",
                "description": "게시글 URL"
            },
            {
                "key": "site_url",
                "description": "사이트 URL"
            }
        ],
        "channels": [
            "mail",
            "database"
        ],
        "hooks": [
            "sirsoft-board.comment.after_create"
        ],
        "is_active": true,
        "is_default": true,
        "templates": [
            {
                "id": 2,
                "definition_id": 1,
                "channel": "database",
                "subject": {
                    "ko": "게시글에 새 댓글이 달렸습니다",
                    "en": "New comment on your post"
                },
                "body": {
                    "ko": "{comment_author}님이 '{board_name}' 게시글 '{post_title}'에 댓글을 남겼습니다.",
                    "en": "{comment_author} commented on your post '{post_title}' in '{board_name}'."
                },
                "click_url": "{post_url}",
                "recipients": [
                    {
                        "type": "related_user",
                        "relation": "post_author",
                        "exclude_trigger_user": true
                    }
                ],
                "is_active": true,
                "is_default": true,
                "user_overrides": null,
                "updated_by": null,
                "created_at": "2026-07-30 18:45:11",
                "updated_at": "2026-07-30 18:45:11",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            },
            {
                "id": 1,
                "definition_id": 1,
                "channel": "mail",
                "subject": {
                    "ko": "[{board_name}] 게시글에 새 댓글이 등록되었습니다",
                    "en": "[{board_name}] New comment on your post"
                },
                "body": {
                    "ko": "<h1>{name}님, 안녕하세요.</h1><p><strong>{board_name}</strong> 게시판의 게시글에 <strong>{comment_author}</strong>님이 댓글을 남겼습니다.</p><blockquote style=\"border-left: 3px solid #cbd5e0; padding-left: 12px; color: #718096;\">{comment_content}</blockquote><table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin: 24px 0;\"><tr><td align=\"center\"><a href=\"{post_url}\" style=\"display: inline-block; padding: 12px 32px; background-color: #2d3748; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: 600; font-size: 14px;\">게시글 보기</a></td></tr></table><p>감사합니다,<br><a href=\"{site_url}\">{app_name}</a></p>",
                    "en": "<h1>Hello, {name}.</h1><p><strong>{comment_author}</strong> commented on your post in <strong>{board_name}</strong>.</p><blockquote style=\"border-left: 3px solid #cbd5e0; padding-left: 12px; color: #718096;\">{comment_content}</blockquote><table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin: 24px 0;\"><tr><td align=\"center\"><a href=\"{post_url}\" style=\"display: inline-block; padding: 12px 32px; background-color: #2d3748; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: 600; font-size: 14px;\">View Post</a></td></tr></table><p>Thank you,<br><a href=\"{site_url}\">{app_name}</a></p>"
                },
                "click_url": null,
                "recipients": [
                    {
                        "type": "related_user",
                        "relation": "post_author",
                        "exclude_trigger_user": true
                    }
                ],
                "is_active": true,
                "is_default": true,
                "user_overrides": null,
                "updated_by": null,
                "created_at": "2026-07-30 18:45:11",
                "updated_at": "2026-07-30 18:45:11",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            }
        ],
        "created_at": "2026-07-30 18:45:11",
        "updated_at": "2026-07-30 18:45:11",
        "abilities": {
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 알림 정의에 속한 모든 채널 템플릿을 기본값(default) 데이터로 일괄 복원하고, 정의 자체를 default 상태로 표시합니다. 인증(`auth:sanctum`)과 `core.settings.update` 권한이 필요합니다. 각 템플릿의 제목·본문을 기본값으로 덮어쓰는 파괴적 작업이므로 사용자 편집분이 사라집니다. 관리자가 커스터마이징한 알림 문구를 초기 상태로 되돌릴 때 사용합니다.


### PATCH /api/admin/notification-definitions/{definition}/toggle-active
<!-- @generated:start:api.admin.notification-definitions.toggle-active -->
- **라우트명**: `api.admin.notification-definitions.toggle-active`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\NotificationDefinitionController@toggleActive`
- **인증/권한**: `auth:sanctum` + `permission:core.settings.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| definition | path | string | 예 | — | 대상 definition의 식별자 |

**요청 예시**

```http
PATCH /api/admin/notification-definitions/{definition}/toggle-active HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| type | string | `new_comment` | 알림 타입 (welcome, order_confirmed 등) |
| hook_prefix | string | `sirsoft-board` | 훅 접두사 (core.auth, sirsoft-ecommerce 등) |
| extension_type | string | `module` | 이 리소스를 소유한 확장의 타입 (core/module/plugin/template) |
| extension_identifier | string | `sirsoft-board` | 이 리소스를 소유한 확장의 식별자 |
| name | object | `{"ko":"새 댓글 알림","en":"New Comment Notification"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object | `{"ko":"게시글에 새 댓글이 작성되면 게시글 작성자에게 발송","en":"Sent to post a…` | 설명 (다국어 필드는 로케일별 값 객체) |
| variables | array | `[{"key":"name","description":"수신자 이름"},{"key":"app_name",…` | 사용 가능 변수 메타데이터 ([{key, description}]) — `description` 은 요청 언어로 싣는다(언어 파일 `notification.variables.*`·`{확장}::messages.notification_variables.*`, 키가 없으면 선언 문자열). 본인인증 알림이 아니면 선언한 변수 뒤에 회원 공통 변수(`member.display_name`, `member.<키>`, `member.custom.<키>`)가 `group: "member"` 와 함께 덧붙는다(7.2.0) |
| channels | array | `["mail","database"]` | 활성 채널 (["mail", "database"]) |
| hooks | array | `["sirsoft-board.comment.after_create"]` | 트리거 훅 목록 (["core.auth.after_register"]) |
| is_active | boolean | `false` | active 여부 |
| is_default | boolean | `true` | default 여부 |
| created_at | string | `2026-07-30 18:45:11` | 생성 일시 |
| updated_at | string | `2026-08-04 21:53:43` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "알림 정의 활성 상태가 변경되었습니다.",
    "data": {
        "id": 1,
        "type": "new_comment",
        "hook_prefix": "sirsoft-board",
        "extension_type": "module",
        "extension_identifier": "sirsoft-board",
        "name": {
            "ko": "새 댓글 알림",
            "en": "New Comment Notification"
        },
        "description": {
            "ko": "게시글에 새 댓글이 작성되면 게시글 작성자에게 발송",
            "en": "Sent to post author when a new comment is posted"
        },
        "variables": [
            {
                "key": "name",
                "description": "수신자 이름"
            },
            {
                "key": "app_name",
                "description": "사이트명"
            },
            {
                "key": "board_name",
                "description": "게시판 이름"
            },
            {
                "key": "post_title",
                "description": "게시글 제목"
            },
            {
                "key": "comment_author",
                "description": "댓글 작성자"
            },
            {
                "key": "comment_content",
                "description": "댓글 내용 (200자)"
            },
            {
                "key": "post_url",
                "description": "게시글 URL"
            },
            {
                "key": "site_url",
                "description": "사이트 URL"
            }
        ],
        "channels": [
            "mail",
            "database"
        ],
        "hooks": [
            "sirsoft-board.comment.after_create"
        ],
        "is_active": false,
        "is_default": true,
        "created_at": "2026-07-30 18:45:11",
        "updated_at": "2026-08-04 21:53:43",
        "abilities": {
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.settings.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 알림 정의의 활성 상태(`is_active`)를 현재 값의 반대로 토글합니다. 인증(`auth:sanctum`)과 `core.settings.update` 권한이 필요합니다. 비활성 정의는 해당 알림 발송이 중단되므로, 관리자가 목록에서 특정 알림을 켜거나 끄는 스위치 조작에 사용합니다.


