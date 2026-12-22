# Identity API 레퍼런스

> **소유**: 코어 · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Identity 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---

## 공개 본인인증 엔드포인트의 요청 제한

`/api/identity/*` 의 공개 엔드포인트는 분당 요청 횟수를 제한하며, **엔드포인트마다 자기 횟수만 셉니다**.

| 엔드포인트 | 상한 (분당) | 비고 |
| --- | --- | --- |
| `POST /api/identity/challenges` (요청) | 30 | 회원가입 흐름의 재전송·같은 NAT 아래 다수 게스트를 막지 않도록 확인보다 넉넉히 둔다 |
| `POST /api/identity/challenges/{challenge}/verify` (확인) | 10 | 인증번호 대입 방어 |
| `POST /api/identity/challenges/{challenge}/cancel` (취소) | 30 | |
| `GET /api/identity/challenges/{challenge}` (상태 조회) | 30 | 비동기 제공자 폴링 |
| `POST /api/identity/callback/{providerId}` (콜백) | 30 | |

비로그인 요청의 제한 키는 라우트별 접두사 + IP 이고, 로그인 요청은 접두사 + 회원 식별자입니다. 접두사가 없으면
Laravel 의 기본 키가 경로와 무관하게 `sha1(domain|ip)` 하나로 만들어져 다른 공개 API(`/api/user/*` 등)의 호출과
횟수를 공유하고, 화면 로드 몇 번 뒤 확인 요청이 429 로 막힙니다(7.1.0 에서 분리). 상한을 넘기면 `429` 와
`X-RateLimit-Limit` 헤더로 응답합니다.

---


### GET /api/admin/identity/checkpoints

- **라우트명**: `api.admin.identity.checkpoints.index`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController@checkpoints`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.policies.read` (정책 목록과 같다)

**요청 파라미터**

_요청 파라미터 없음._

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| checkpoints | array | `[{...}]` | 활성 확장이 `getIdentityCheckpoints()` 로 선언한 「사용자 지정」 확장 지점 목록 (키 순) |
| checkpoints[].key | string | `vendor-module.withdraw` | 지점 키 — 정책 `scope=custom` 의 `target` 에 쓰는 값 |
| checkpoints[].name | string | `회원 탈퇴` | 지점 이름 (현재 로케일) |
| checkpoints[].description | string | `탈퇴 직전 본인인증` | 지점 설명 (현재 로케일, 없으면 빈 문자열) |
| checkpoints[].source_type | string | `module` | 선언한 확장 유형 (`module`·`plugin`, 필터로 더한 항목은 그 값) |
| checkpoints[].source_identifier | string | `vendor-module` | 선언한 확장 식별자 |

**응답 예시**

```json
{
    "success": true,
    "message": "성공",
    "data": {
        "checkpoints": [
            {
                "key": "vendor-module.withdraw",
                "name": "회원 탈퇴",
                "description": "탈퇴 직전 본인인증",
                "source_type": "module",
                "source_identifier": "vendor-module"
            }
        ]
    }
}
```

**설명**

본인인증 정책 창이 「사용자 지정」 범위의 대상으로 고를 수 있는 확장 지점을 돌려준다(7.2.1). 확장은 모듈·플러그인 클래스의 `getIdentityCheckpoints()` 로 지점을 선언하고 그 자리에서 `IdentityPolicyService::enforceCheckpoint($key, $user, $context)` 를 부른다. 필터 `core.identity.filter_checkpoints`(인자: 지점 키로 색인한 배열 — 항목은 `key`·`name`·`description`·`source_type`·`source_identifier`, 필터로 더한 항목의 `source_type`·`source_identifier` 기본값은 `custom`)로 지점을 더하거나 뺄 수 있다. 필터로 뺀 지점을 확장이 `enforceCheckpoint()` 로 부르면 등록되지 않은 키와 같이 `IdentityCheckpointNotRegisteredException` 이 난다. 같은 키를 두 확장이 선언하면 먼저 선언한 확장을 둔다. 「사용자 지정」 정책을 저장할 때 대상이 이 목록에 없으면 422(`validation.identity_policy.custom_target_unregistered`)다 — 이미 저장된 정책을 고치면서 대상을 그대로 두면 지금 목록에 없어도 저장된다.

### GET /api/admin/identity/logs
<!-- @generated:start:api.admin.identity.logs.index -->
- **라우트명**: `api.admin.identity.logs.index`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityLogController@index`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.logs.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| provider_id | query | string | 아니오 | max 64 | provider 식별자 |
| purpose | query | string | 아니오 | max 64 | 인증 목적 필터 (signup/password_reset/self_update/sensitive_action/login 또는 모듈 정의 목적) |
| status | query | string | 아니오 | — | 상태 필터 (해당 상태의 항목만 조회) |
| channel | query | string | 아니오 | max 16 | 전송 채널 필터 (email 등 — 해당 채널로 시도한 이력만) |
| origin_type | query | string | 아니오 | — | 인증 트리거 출처 유형 필터 (route/hook/policy/middleware/api/custom/system — IdentityOriginType) |
| source_type | query | string | 아니오 | — | 정책 출처 필터 (core/module/plugin/admin — 어느 확장이 인증을 요구했는지, IdentityPolicySourceType) |
| source_identifier | query | string | 아니오 | max 100 | 출처 식별자 |
| provider_ids | query | array | 아니오 | — | provider 식별자 배열 |
| purposes | query | array | 아니오 | — | 인증 목적 다중선택 필터 (여러 목적 중 하나라도 일치) |
| statuses | query | array | 아니오 | — | 상태 다중선택 필터 (여러 상태 중 하나라도 일치) |
| channels | query | array | 아니오 | — | 전송 채널 다중선택 필터 (여러 채널 중 하나라도 일치) |
| origin_types | query | array | 아니오 | — | 출처 유형 다중선택 필터 (여러 origin_type 중 하나라도 일치) |
| user_id | query | integer | 아니오 | min 1 | user 식별자 |
| target_hash | query | string | 아니오 | — | 인증 대상 해시 필터 (SHA256(email\|phone), PII 원본 대신 해시로 추적) |
| search | query | string | 아니오 | max 64 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| search_type | query | string | 아니오 | `auto`, `user_id`, `target_hash`, `ip_address`, `policy_key` | 검색 유형 (검색 대상/방식 구분) |
| sort_by | query | string | 아니오 | `created_at`, `attempts` | 정렬 기준 필드명 |
| sort_order | query | string | 아니오 | `asc`, `desc` | 정렬 방향 (asc 오름차순 / desc 내림차순) |
| date_from | query | date | 아니오 | — | 조회 기간 시작일 |
| date_to | query | date | 아니오 | — | 조회 기간 종료일 |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |

**요청 예시**

```http
GET /api/admin/identity/logs?provider_id=%EC%98%88%EC%8B%9C%EA%B0%92&purpose=%EC%98%88%EC%8B%9C%EA%B0%92&status=%EC%98%88%EC%8B%9C%EA%B0%92&channel=%EC%98%88%EC%8B%9C%EA%B0%92&origin_type=%EC%98%88%EC%8B%9C%EA%B0%92&source_type=%EC%98%88%EC%8B%9C%EA%B0%92&source_identifier=example-key&provider_ids=%EC%98%88%EC%8B%9C%EA%B0%92&purposes=%EC%98%88%EC%8B%9C%EA%B0%92&statuses=%EC%98%88%EC%8B%9C%EA%B0%92&channels=%EC%98%88%EC%8B%9C%EA%B0%92&origin_types=%EC%98%88%EC%8B%9C%EA%B0%92&user_id=1&target_hash=%EC%98%88%EC%8B%9C%EA%B0%92&search=%EC%98%88%EC%8B%9C%EA%B0%92&search_type=auto&sort_by=created_at&sort_order=asc&date_from=2026-01-01&date_to=2026-01-01&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | string | `06f077b4-fc53-4dad-81ff-846cd6426a0f` | 기본 키 (내부 식별자) |
| provider_id | string | `inicis` | provider 식별자 (연관 리소스 참조) |
| purpose | string | `checkout_verification` | 인증 목적 (signup/password_reset/self_update/sensitive_action/login 또는 모듈 정의 목적) |
| channel | string | `email` | 인증에 사용된 전송 채널 (email 등 코어 채널 또는 모듈 provider 자체 식별자) |
| user_id | integer | `1209` | user 식별자 (연관 리소스 참조) |
| user | object\|null | `{"uuid":"a21d03b4-…","name":"길동이"}` | 본인인증을 한 회원 `{uuid, name, real_name?, email}`. `name` 은 관리자 화면의 표시 이름이고 `real_name` 은 회원 조회 권한이 있고 표시 이름과 다를 때만 실린다. 회원이 없으면 null |
| target_hash | string | `eebbbc80cbc838162aaa9437c7aba415dc81d…` | 인증 대상 해시 (SHA256(email\|phone) — PII 원본 저장 회피) |
| status | string | `verified` | 인증 시도 결과 상태 (requested/sent/processing/verified/failed/expired/cancelled/policy_violation_logged) |
| attempts | integer | `2` | 현재까지 누적된 검증 시도 횟수 |
| max_attempts | integer | `5` | 허용되는 최대 검증 시도 횟수 (초과 시 실패 처리) |
| ip_address | string | `203.0.113.10` | 요청/행위가 발생한 IP 주소 |
| user_agent | string | `Mozilla/5.0 (Windows NT 10.0; Win64; …` | 요청 클라이언트의 User-Agent 문자열 |
| origin_type | string | `policy` | 인증 트리거 출처 유형 (route/hook/policy/middleware/api/custom/system — IdentityOriginType) |
| origin_identifier | string | `sirsoft-ecommerce` | 실제 트리거 경로/훅명 (예: PUT /api/me/password, core.user.before_update) |
| origin_policy_key | string | `sirsoft-ecommerce.checkout.before_pay` | 정책이 인증을 강제한 경우 해당 identity_policies.key (정책 외 트리거는 null) |
| properties | object | `{"code_length":6}` | 요청 페이로드 요약 (감사용 부가 정보, 없으면 null) |
| metadata | object | `{"hint_used":"text_code"}` | 프로바이더 내부 데이터 (코드 해시·외부 인증 식별자 등, PII 원본 미포함) |
| created_at | string | `2026-07-30 21:14:43` | 생성 일시 |
| verified_at | string | `2026-07-30 21:21:16` | verified 일시 |
| expires_at | string | `2026-07-30 21:29:43` | expires 일시 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "data": [
            {
                "id": "06f077b4-fc53-4dad-81ff-846cd6426a0f",
                "provider_id": "inicis",
                "purpose": "checkout_verification",
                "channel": "email",
                "user_id": null,
                "target_hash": "eebbbc80cbc838162aaa9437c7aba415dc81d33a7c2c8ad21ef11e102d8ac16b",
                "status": "verified",
                "attempts": 2,
                "max_attempts": 5,
                "ip_address": "203.0.113.10",
                "user_agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0",
                "origin_type": "policy",
                "origin_identifier": "sirsoft-ecommerce",
                "origin_policy_key": "sirsoft-ecommerce.checkout.before_pay",
                "properties": {
                    "code_length": 6
                },
                "metadata": {
                    "hint_used": "text_code"
                },
                "created_at": "2026-07-30 21:14:43",
                "verified_at": "2026-07-30 21:21:16",
                "expires_at": "2026-07-30 21:29:43"
            },
            {
                "id": "2cd9f0a8-44da-447b-96b9-81fe2174016f",
                "provider_id": "g7:core.mail",
                "purpose": "checkout_verification",
                "channel": "email",
                "user_id": null,
                "target_hash": "08f2668d172fd18e4103d0e13de6159b3f7112f4c427918104af923c6c086790",
                "status": "verified",
                "attempts": 3,
                "max_attempts": 5,
                "ip_address": "203.0.113.10",
                "user_agent": "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36",
                "origin_type": "policy",
                "origin_identifier": "sirsoft-ecommerce",
                "origin_policy_key": "sirsoft-ecommerce.checkout.before_pay",
                "properties": {
                    "code_length": 6
                },
                "metadata": {
                    "hint_used": "text_code"
                },
                "created_at": "2026-07-30 16:58:29",
                "verified_at": "2026-07-30 16:59:06",
                "expires_at": "2026-07-30 17:13:29"
            },
            "... (총 25건 중 2건 표시)"
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 8,
            "per_page": 25,
            "total": 200,
            "from": 1,
            "to": 25,
            "has_more_pages": true
        },
        "abilities": {
            "can_purge": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.logs.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 본인인증 시도 이력(성공/실패/취소/정책위반)을 관리자 화면에서 필터·검색·정렬하여 페이지네이션 조회합니다. `auth:sanctum` + `core.admin.identity.logs.read` 관리자 권한이 필요합니다. `IdentityLogService::search` 로 프로바이더·목적·상태·채널·기간 등 다중 필터를 적용하며, 응답의 `abilities.can_purge` 로 파기 권한 보유 여부를 함께 내려 UI 버튼 노출을 제어합니다. 관리자 IDV 이력 대시보드에서 특정 사용자(`user_id`)나 대상 해시(`target_hash`)로 감사 추적할 때 사용합니다.


### POST /api/admin/identity/logs/purge
<!-- @generated:start:api.admin.identity.logs.purge -->
- **라우트명**: `api.admin.identity.logs.purge`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityLogController@purge`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.logs.purge`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| older_than_days | body | integer | 아니오 | min 1, max 3650 | 파기 기준 보관일수 (지정 일수보다 오래된 이력만 삭제, 미지정 시 기본 180일) |

**요청 예시**

```http
POST /api/admin/identity/logs/purge HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "older_than_days": 1
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| purged_count | integer | `200` | purged 개수 (집계) |
| older_than_days | integer | `1` | 기준 경과 일수 (이 일수보다 오래된 대상 필터/집계) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "purged_count": 200,
        "older_than_days": 1
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.logs.purge`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 지정한 보관주기(`older_than_days`, 기본 180일) 를 경과한 본인인증 이력을 일괄 삭제하고 삭제된 행 수를 반환합니다. `auth:sanctum` + `core.admin.identity.logs.purge` 관리자 권한이 필요합니다. `IdentityLogService::purge` 가 실제 삭제를 수행하며 되돌릴 수 없으므로, 개인정보 보관기간 정책 준수를 위해 오래된 인증 시도 로그를 정리할 때 사용합니다.


### 본인인증 메시지 API — 7.1.0 에서 제거

`/api/admin/identity/messages/*` 11개 엔드포인트와 권한 `core.admin.identity.messages.read`·`core.admin.identity.messages.update` 는
7.1.0 에서 제거되었습니다. 본인인증 메일 문구는 알림 정의(`category=identity`)가 되어 알림 API 로 다룹니다.

| 하던 일 | 7.1.0 이후 |
|---|---|
| 정의 목록 `GET …/messages/definitions` | `GET /api/admin/notification-definitions?category=identity` ([notification-definitions.md](notification-definitions.md)) |
| 정의 단건·수정·활성 토글·기본값 복원 | `GET·PUT /api/admin/notification-definitions/{definition}`, `…/toggle-active`, `…/reset` |
| 정책별 정의 추가 `POST …/messages/definitions` | `POST /api/admin/notification-definitions` (`category=identity` + `policy_key`) |
| 정의 삭제 `DELETE …/messages/definitions/{definition}` | `DELETE /api/admin/notification-definitions/{definition}` (운영자가 추가한 본인인증 정의만) |
| 템플릿 수정·복원·토글·미리보기 `…/messages/templates/*` | `…/notification-templates/*` ([notification-templates.md](notification-templates.md)) |

권한은 알림 설정과 같은 `core.settings.read`(조회)·`core.settings.update`(변경)입니다.

### GET /api/admin/identity/policies
<!-- @generated:start:api.admin.identity.policies.index -->
- **라우트명**: `api.admin.identity.policies.index`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController@index`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.policies.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| scope | query | string | 아니오 | — | 적용 시점 필터 (route / hook / custom, IdentityPolicyScope) |
| purpose | query | string | 아니오 | max 64 | 인증 목적 필터 (해당 목적을 요구하는 정책만 조회) |
| source_type | query | string | 아니오 | — | 정책 출처 필터 (core/module/plugin/admin — 선언형 vs 운영자 정책 구분, IdentityPolicySourceType) |
| source_identifier | query | string | 아니오 | max 100 | 출처 식별자 |
| applies_to | query | string | 아니오 | — | 적용 대상 사용자 필터 (self: 일반 사용자 / admin: 관리자 / both: 모두, IdentityPolicyAppliesTo) |
| fail_mode | query | string | 아니오 | — | 실패 시 동작 필터 (block: 428 차단 / log_only: 감사 로그만, IdentityPolicyFailMode) |
| enabled | query | boolean | 아니오 | — | 사용 여부 |
| search | query | string | 아니오 | max 255 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |

**요청 예시**

```http
GET /api/admin/identity/policies?scope=%EC%98%88%EC%8B%9C%EA%B0%92&purpose=%EC%98%88%EC%8B%9C%EA%B0%92&source_type=%EC%98%88%EC%8B%9C%EA%B0%92&source_identifier=example-key&applies_to=%EC%98%88%EC%8B%9C%EA%B0%92&fail_mode=%EC%98%88%EC%8B%9C%EA%B0%92&enabled=1&search=%EC%98%88%EC%8B%9C%EA%B0%92&per_page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `29` | 기본 키 (내부 식별자) |
| key | string | `core.admin.extension_uninstall` | 정책 식별자 (고유, 예: core.profile.password_change) |
| scope | string | `route` | 정책 적용 범위 (route: 라우트 패턴 / hook: Service 훅 / custom: 모듈 커스텀 키, IdentityPolicyScope) |
| target | string | `api.admin.{modules,plugins}.uninstall` | 매칭 대상 (scope 에 따라 라우트명/URI 패턴, 훅 이름, 또는 custom key) |
| purpose | string | `sensitive_action` | 이 정책이 요구하는 인증 목적 |
| provider_id | string | `nhnkcp` | provider 식별자 (연관 리소스 참조) |
| grace_minutes | integer | `0` | 재인증 유예 시간(분) — 최근 N분 이내 동일 목적 인증 성공 시 재인증 생략 (0=매번 요구) |
| enabled | boolean | `false` | 정책 사용 여부 (false 시 인증 미강제) |
| priority | integer | `100` | 정책 우선순위 (같은 대상에 활성 정책이 여럿이면 값이 큰 정책부터 검사) |
| conditions | object | `{"changed_fields":["email","phone","mobile"]}` | 추가 매칭 조건 (역할/HTTP 메서드/파라미터 매칭 조건 JSON, 없으면 빈 배열) |
| source_type | string | `core` | 정책 출처 (core/module/plugin: 선언형 / admin: 운영자 직접 등록, IdentityPolicySourceType) |
| source_identifier | string | `core` | 출처 식별자 (선언형 정책의 소유 확장 identifier) |
| applies_to | string | `admin` | 적용 대상 사용자 (self: 일반 사용자 / admin: 관리자 / both: 모두, IdentityPolicyAppliesTo) |
| fail_mode | string | `block` | 실패 시 동작 (block: HTTP 428 차단 / log_only: 감사 로그만 남기고 통과, IdentityPolicyFailMode) |
| user_overrides | array | `[]` | 운영자가 선언 기본값에서 재정의한 필드 목록 (선언형 정책만 의미, 시더 재실행 시 보존) |
| checkpoint_registered | boolean\|null | `null` | 범위가 「사용자 지정」(custom)이면 대상이 활성 확장이 선언한 확장 지점인지(아니면 어디서도 강제되지 않는다), 다른 범위면 null (7.2.1) |
| created_at | string | `2026-07-31 00:15:09` | 생성 일시 |
| updated_at | string | `2026-07-31 00:15:09` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "data": [
            {
                "id": 29,
                "key": "core.admin.extension_uninstall",
                "scope": "route",
                "target": "api.admin.{modules,plugins}.uninstall",
                "purpose": "sensitive_action",
                "provider_id": null,
                "grace_minutes": 0,
                "enabled": false,
                "priority": 100,
                "conditions": null,
                "source_type": "core",
                "source_identifier": "core",
                "applies_to": "admin",
                "fail_mode": "block",
                "user_overrides": [],
                "created_at": "2026-07-31 00:15:09",
                "updated_at": "2026-07-31 00:15:09",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            },
            {
                "id": 28,
                "key": "core.admin.user_delete",
                "scope": "hook",
                "target": "core.user.before_delete",
                "purpose": "sensitive_action",
                "provider_id": null,
                "grace_minutes": 0,
                "enabled": false,
                "priority": 100,
                "conditions": null,
                "source_type": "core",
                "source_identifier": "core",
                "applies_to": "admin",
                "fail_mode": "block",
                "user_overrides": [],
                "created_at": "2026-07-31 00:15:09",
                "updated_at": "2026-07-31 00:15:09",
                "abilities": {
                    "can_update": true,
                    "can_delete": true
                }
            },
            "... (총 21건 중 2건 표시)"
        ],
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        },
        "meta": {
            "current_page": 1,
            "per_page": 25,
            "total": 21,
            "last_page": 1
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.policies.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 본인인증 정책(어느 시점/위치에서 어떤 목적의 인증을 요구할지) 목록을 필터·검색하여 페이지네이션 조회합니다. `auth:sanctum` + `core.admin.identity.policies.read` 관리자 권한이 필요합니다. `IdentityPolicyService::search` 로 scope·purpose·source_type·enabled 등을 필터링하며, 응답의 `source_type` 으로 선언형(core/module/plugin) 정책과 운영자 정책(admin) 을 구분하고 `user_overrides` 로 운영자가 재정의한 필드를 표시합니다. 관리자 IDV 정책 DataGrid 를 구성할 때 사용합니다.


### POST /api/admin/identity/policies
<!-- @generated:start:api.admin.identity.policies.store -->
- **라우트명**: `api.admin.identity.policies.store`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController@store`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| key | body | string | 예 | max 120 | 정책 식별자 (고유, 예: core.profile.password_change) |
| scope | body | string | 예 | — | 적용 시점 (route: 경로 / hook: 서비스 훅 / custom: 확장이 직접 검사하는 키, IdentityPolicyScope) |
| target | body | string | 예 | max 255 | 매칭 대상 (scope 에 따라 라우트명/URI 패턴, 훅 이름, 또는 custom key) |
| purpose | body | string | 예 | max 64 | 이 정책이 요구하는 인증 목적. 등록된 목적만 받는다(7.1.6, 위반 시 `validation.identity_policy.purpose_unknown`) |
| provider_id | body | string | 아니오 | max 64 | **인정할 본인인증 수단**(7.1.6). 지정하면 그 수단으로 받은 인증 결과만 정책을 통과하고(정확히 일치), 비우면(null) 어떤 수단의 결과든 인정하며 인증 창은 목적의 기본 수단으로 시작한다. 등록돼 있고 `purpose` 를 지원하는 수단만 저장된다 — 미등록이면 `validation.identity_policy.provider_id_unknown`, 목적 미지원이면 `validation.identity_policy.provider_purpose_unsupported` |
| grace_minutes | body | integer | 예 | min 0, max 43200 | 재인증 유예 시간(분) — 최근 N분 이내 동일 목적 인증 성공 시 재인증 생략 (0=매번 요구) |
| enabled | body | boolean | 아니오 | — | 사용 여부 |
| priority | body | integer | 아니오 | min 0, max 65535 | 우선순위 (같은 대상에 활성 정책이 여럿이면 값이 큰 정책부터 검사, 같은 대상의 활성 정책과 같은 값이면 422) |
| conditions | body | array | 아니오 | — | 추가 매칭 조건 (역할/HTTP 메서드/파라미터 매칭 조건 JSON) |
| applies_to | body | string | 예 | — | 적용 대상 사용자 (self: 일반 사용자 / admin: 관리자 / both: 모두, IdentityPolicyAppliesTo) |
| fail_mode | body | string | 예 | — | 실패 시 동작 (block: HTTP 428 차단 / log_only: 감사 로그만 남기고 통과, IdentityPolicyFailMode) |
| source_identifier | body | string | 아니오 | max 100 | 출처 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity_policy.store_validation_rules`).

**요청 예시**

```http
POST /api/admin/identity/policies HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "key": "예시값",
    "scope": "예시값",
    "target": "예시값",
    "purpose": "예시값",
    "provider_id": "예시값",
    "grace_minutes": 1,
    "enabled": true,
    "priority": 1,
    "conditions": [
        "예시값"
    ],
    "applies_to": "예시값",
    "fail_mode": "예시값",
    "source_identifier": "example-key"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 정책을 `PolicyResource` 로 직렬화). 성공 시 HTTP 201._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `25` | 기본 키 (내부 식별자) |
| key | string | `admin.custom_action` | 정책 식별자 (고유) |
| scope | string | `route` | 정책 적용 범위 (route / hook / custom — IdentityPolicyScope) |
| target | string | `api.me.password.update` | 매칭 대상 (라우트명/URI 패턴, 훅 이름, 또는 custom key) |
| purpose | string | `sensitive_action` | 이 정책이 요구하는 인증 목적 |
| provider_id | null | `null` | 인정할 프로바이더 ID (null → 어떤 수단이든 인정, 인증 창은 목적 기본 수단으로 시작) |
| grace_minutes | integer | `30` | 재인증 유예 시간(분) — 0=매번 요구 |
| enabled | boolean | `true` | 정책 사용 여부 |
| priority | integer | `100` | 정책 우선순위 (값이 클수록 먼저 검사) |
| conditions | object | `{"changed_fields":["email"]}` | 추가 매칭 조건 JSON (미지정 시 null) |
| source_type | string | `admin` | 정책 출처 — 이 엔드포인트로 생성한 정책은 항상 `admin` |
| source_identifier | string | `null` | 출처 식별자 (요청에서 전달한 값, 미전달 시 null) |
| applies_to | string | `both` | 적용 대상 사용자 (self / admin / both) |
| fail_mode | string | `block` | 실패 시 동작 (block: HTTP 428 차단 / log_only: 감사 로그만) |
| user_overrides | array | `[]` | 운영자가 선언 기본값에서 재정의한 필드 목록 (admin 정책은 빈 배열) |
| checkpoint_registered | boolean\|null | `null` | 범위가 「사용자 지정」(custom)이면 대상이 활성 확장이 선언한 확장 지점인지(아니면 어디서도 강제되지 않는다), 다른 범위면 null (7.2.1) |
| created_at | string | `2026-07-08 10:44:35` | 생성 일시 |
| updated_at | string | `2026-07-08 10:44:35` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "생성되었습니다.",
    "data": {
        "id": 25,
        "key": "admin.custom_action",
        "scope": "route",
        "target": "api.me.password.update",
        "purpose": "sensitive_action",
        "provider_id": null,
        "grace_minutes": 30,
        "enabled": true,
        "priority": 100,
        "conditions": null,
        "source_type": "admin",
        "source_identifier": null,
        "applies_to": "both",
        "fail_mode": "block",
        "user_overrides": [],
        "created_at": "2026-07-08 10:44:35",
        "updated_at": "2026-07-08 10:44:35",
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
| 403 | Forbidden | 요구 권한(`core.admin.identity.policies.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — `key` 중복, `scope`/`applies_to`/`fail_mode` 허용값 위반 등) |

<!-- @generated:end -->



**설명** 운영자가 새 본인인증 정책을 생성합니다(`source_type='admin'` 고정). `auth:sanctum` + `core.admin.identity.policies.update` 관리자 권한이 필요합니다. `IdentityPolicyService::createAdminPolicy` 가 처리하며 `key`·`scope`·`target`·`purpose`·`grace_minutes`·`applies_to`·`fail_mode` 등을 지정합니다. 확장은 `core.identity_policy.store_validation_rules` 필터 훅으로 검증을 확장할 수 있습니다. 특정 라우트/훅 지점에 코어가 선언하지 않은 인증 요구를 관리자가 직접 추가할 때 사용하며 성공 시 201 로 응답합니다.


### DELETE /api/admin/identity/policies/{id}
<!-- @generated:start:api.admin.identity.policies.destroy -->
- **라우트명**: `api.admin.identity.policies.destroy`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity_policy.destroy_validation_rules`).

**요청 예시**

```http
DELETE /api/admin/identity/policies/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — 컨트롤러가 `$this->success('messages.deleted')` 를 인자 1개로 호출)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "삭제되었습니다."
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.policies.update`)이 없는 경우, 또는 대상 정책의 `source_type` 이 `admin` 이 아닌 선언형 정책(core/module/plugin)인 경우 (`messages.cannot_delete_system_resource`) |
| 404 | Not Found | 해당 ID 의 정책이 없는 경우 (`messages.not_found`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 삭제 처리 실패 (`messages.failed`) |

<!-- @generated:end -->



**설명** 본인인증 정책을 삭제합니다. `auth:sanctum` + `core.admin.identity.policies.update` 관리자 권한이 필요합니다. `source_type='admin'` 인 운영자 정책만 삭제할 수 있고, 선언형 정책(core/module/plugin) 은 403 을 반환하므로 삭제 대신 비활성화(update 로 `enabled=false`) 로 대체해야 합니다. 확장은 `core.identity_policy.destroy_validation_rules` 필터 훅으로 검증을 확장할 수 있습니다. 운영자가 잘못 만든 정책을 제거할 때 사용합니다.


### PUT /api/admin/identity/policies/{id}
<!-- @generated:start:api.admin.identity.policies.update -->
- **라우트명**: `api.admin.identity.policies.update`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController@update`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| enabled | body | boolean | 아니오 | — | 사용 여부 |
| grace_minutes | body | integer | 아니오 | min 0, max 43200 | 재인증 유예 시간(분) — 최근 N분 이내 동일 목적 인증 성공 시 재인증 생략 (0=매번 요구) |
| provider_id | body | string | 아니오 | max 64 | **인정할 본인인증 수단**(7.1.6 — 저장 절과 같은 의미·검증). 실효 목적(입력한 `purpose`, 없으면 현재 정책의 목적)을 지원해야 한다. 단, 현재 저장된 값과 같은 값은 수단 플러그인이 꺼졌거나 제거됐어도 받아 준다 — 그런 정책도 「끄기」 저장은 할 수 있어야 하기 때문이다 |
| fail_mode | body | string | 아니오 | — | 실패 시 동작 (block: HTTP 428 차단 / log_only: 감사 로그만 남기고 통과, IdentityPolicyFailMode) |
| key | body | string | 아니오 | max 120 | 정책 식별자 (admin 정책만 변경 가능, 선언형 정책은 확장 지점 식별자라 변경 차단) |
| scope | body | string | 아니오 | — | 적용 시점 (admin 정책만 변경 가능, 선언형 정책은 변경 차단, IdentityPolicyScope) |
| target | body | string | 아니오 | max 255 | 매칭 대상 (admin 정책만 변경 가능, 선언형 정책은 변경 차단) |
| purpose | body | string | 아니오 | max 64 | 이 정책이 요구하는 인증 목적. 등록된 목적만 받는다(7.1.6, 위반 시 `validation.identity_policy.purpose_unknown`) |
| priority | body | integer | 아니오 | min 0, max 65535 | 우선순위 (같은 대상에 활성 정책이 여럿이면 값이 큰 정책부터 검사, 같은 대상의 활성 정책과 같은 값이면 422) |
| conditions | body | array | 아니오 | — | 추가 매칭 조건 (역할/HTTP 메서드/파라미터 매칭 조건 JSON) |
| applies_to | body | string | 아니오 | — | 적용 대상 사용자 (self: 일반 사용자 / admin: 관리자 / both: 모두, IdentityPolicyAppliesTo) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity_policy.update_validation_rules`).

**요청 예시**

```http
PUT /api/admin/identity/policies/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "enabled": true,
    "grace_minutes": 1,
    "provider_id": "예시값",
    "fail_mode": "예시값",
    "key": "예시값",
    "scope": "예시값",
    "target": "예시값",
    "purpose": "예시값",
    "priority": 1,
    "conditions": [
        "예시값"
    ],
    "applies_to": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (수정 후 `refresh()` 한 정책을 `PolicyResource` 로 직렬화 — 목록 항목과 동일 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `11` | 기본 키 (내부 식별자) |
| key | string | `sirsoft-board.report.create` | 정책 식별자 (선언형 정책은 변경 불가) |
| scope | string | `hook` | 정책 적용 범위 (선언형 정책은 변경 불가) |
| target | string | `sirsoft-board.report.before_create` | 매칭 대상 (선언형 정책은 변경 불가) |
| purpose | string | `sensitive_action` | 이 정책이 요구하는 인증 목적 (수정 반영) |
| provider_id | null | `null` | 강제할 프로바이더 ID (수정 반영) |
| grace_minutes | integer | `30` | 재인증 유예 시간(분) (수정 반영) |
| enabled | boolean | `true` | 정책 사용 여부 (수정 반영) |
| priority | integer | `100` | 정책 우선순위 (수정 반영) |
| conditions | object | `null` | 추가 매칭 조건 JSON (수정 반영) |
| source_type | string | `module` | 정책 출처 (core/module/plugin/admin) |
| source_identifier | string | `sirsoft-board` | 출처 식별자 |
| applies_to | string | `self` | 적용 대상 사용자 (수정 반영) |
| fail_mode | string | `block` | 실패 시 동작 (수정 반영) |
| user_overrides | array | `["enabled","grace_minutes"]` | 이번 수정으로 append 된 운영자 재정의 필드 목록 (시더 재실행 시 보존) |
| checkpoint_registered | boolean\|null | `null` | 범위가 「사용자 지정」(custom)이면 대상이 활성 확장이 선언한 확장 지점인지(아니면 어디서도 강제되지 않는다), 다른 범위면 null (7.2.1) |
| created_at | string | `2026-07-08 10:44:35` | 생성 일시 |
| updated_at | string | `2026-07-08 12:14:36` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "수정되었습니다.",
    "data": {
        "id": 11,
        "key": "sirsoft-board.report.create",
        "scope": "hook",
        "target": "sirsoft-board.report.before_create",
        "purpose": "sensitive_action",
        "provider_id": null,
        "grace_minutes": 30,
        "enabled": true,
        "priority": 100,
        "conditions": null,
        "source_type": "module",
        "source_identifier": "sirsoft-board",
        "applies_to": "self",
        "fail_mode": "block",
        "user_overrides": [
            "enabled",
            "grace_minutes"
        ],
        "created_at": "2026-07-08 10:44:35",
        "updated_at": "2026-07-08 12:14:36",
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
| 403 | Forbidden | 요구 권한(`core.admin.identity.policies.update`)이 없는 경우 |
| 404 | Not Found | 해당 ID 의 정책이 없는 경우 (`messages.not_found`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우, 또는 선언형 정책에 화이트리스트(`enabled`/`grace_minutes`/`provider_id`/`fail_mode`/`conditions`/`purpose`/`applies_to`/`priority`) 밖 필드만 전달되어 적용할 값이 남지 않은 경우 (`validation.nothing_to_update`) |
| 500 | Internal Server Error | 수정 처리 실패 (`messages.failed`) |

<!-- @generated:end -->



**설명** 본인인증 정책을 수정합니다. `auth:sanctum` + `core.admin.identity.policies.update` 관리자 권한이 필요합니다. `source_type='admin'` 정책은 모든 필드를 편집할 수 있으나, 선언형 정책(core/module/plugin) 은 `enabled`·`grace_minutes`·`provider_id`·`fail_mode`·`conditions`·`purpose`·`applies_to`·`priority` 화이트리스트("어떻게 인증할지") 만 허용되고 `key`/`scope`/`target`("어디서 인증할지") 은 확장 지점 식별자라 변경이 차단됩니다. 편집한 필드는 `user_overrides` 에 append 되어 시더 재실행 시 보존됩니다. 허용 필드가 하나도 없으면 422(nothing_to_update) 를 반환합니다. 확장은 `core.identity_policy.update_validation_rules` 필터 훅으로 검증을 확장할 수 있습니다.


### POST /api/admin/identity/policies/{id}/reset-field
<!-- @generated:start:api.admin.identity.policies.reset-field -->
- **라우트명**: `api.admin.identity.policies.reset-field`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController@resetField`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| field | body | string | 예 | `enabled`, `grace_minutes`, `provider_id`, `fail_mode`, `conditions`, `purpose`, `applies_to`, `priority` | 기본값으로 되돌릴 대상 필드명 (해당 필드의 운영자 재정의 해제 후 선언 기본값 복원) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity_policy.reset_field_validation_rules`).

**요청 예시**

```http
POST /api/admin/identity/policies/{id}/reset-field HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "field": "enabled"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (복원 후 `fresh()` 한 정책을 `PolicyResource` 로 직렬화 — 목록 항목과 동일 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `11` | 기본 키 (내부 식별자) |
| key | string | `sirsoft-board.report.create` | 정책 식별자 |
| scope | string | `hook` | 정책 적용 범위 (route / hook / custom) |
| target | string | `sirsoft-board.report.before_create` | 매칭 대상 |
| purpose | string | `sensitive_action` | 이 정책이 요구하는 인증 목적 |
| provider_id | null | `null` | 강제할 프로바이더 ID |
| grace_minutes | integer | `0` | 재인증 유예 시간(분) — 요청한 `field` 가 이 필드였다면 선언 기본값으로 복원된 값 |
| enabled | boolean | `false` | 정책 사용 여부 — 요청한 `field` 가 이 필드였다면 선언 기본값으로 복원된 값 |
| priority | integer | `100` | 정책 우선순위 |
| conditions | object | `null` | 추가 매칭 조건 JSON |
| source_type | string | `module` | 정책 출처 (admin 이면 이 엔드포인트는 403) |
| source_identifier | string | `sirsoft-board` | 출처 식별자 |
| applies_to | string | `self` | 적용 대상 사용자 |
| fail_mode | string | `block` | 실패 시 동작 |
| user_overrides | array | `[]` | 남아 있는 운영자 재정의 필드 목록 (요청한 `field` 가 제거된 상태) |
| checkpoint_registered | boolean\|null | `null` | 범위가 「사용자 지정」(custom)이면 대상이 활성 확장이 선언한 확장 지점인지(아니면 어디서도 강제되지 않는다), 다른 범위면 null (7.2.1) |
| created_at | string | `2026-07-08 10:44:35` | 생성 일시 |
| updated_at | string | `2026-07-08 12:20:11` | 최종 수정 일시 |
| abilities | object | `{"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "id": 11,
        "key": "sirsoft-board.report.create",
        "scope": "hook",
        "target": "sirsoft-board.report.before_create",
        "purpose": "sensitive_action",
        "provider_id": null,
        "grace_minutes": 0,
        "enabled": false,
        "priority": 100,
        "conditions": null,
        "source_type": "module",
        "source_identifier": "sirsoft-board",
        "applies_to": "self",
        "fail_mode": "block",
        "user_overrides": [],
        "created_at": "2026-07-08 10:44:35",
        "updated_at": "2026-07-08 12:20:11",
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
| 403 | Forbidden | 요구 권한(`core.admin.identity.policies.update`)이 없는 경우, 또는 대상 정책의 `source_type` 이 `admin` 이라 선언 기본값이 존재하지 않는 경우 (`관리자가 직접 생성한 정책에는 선언 기본값이 없습니다.`) |
| 404 | Not Found | 해당 ID 의 정책이 없는 경우 (`messages.not_found`) |
| 422 | Unprocessable Entity | `field` 가 허용값 밖이거나 복원에 실패한 경우 (`선언 기본값 복원에 실패했습니다. 필드가 유효한지 확인하세요.`) |

<!-- @generated:end -->



**설명** 선언형 정책의 특정 필드에 대한 운영자 재정의(`user_overrides`) 를 해제하고 선언 기본값으로 즉시 복원합니다. `auth:sanctum` + `core.admin.identity.policies.update` 관리자 권한이 필요합니다. `field` 는 재정의 가능 필드(`enabled`, `grace_minutes`, `provider_id`, `fail_mode`, `conditions`, `purpose`, `applies_to`, `priority`) 중 하나여야 합니다. `source_type='admin'` 정책은 선언 기본값이 없어 403 을 반환하며 선언형 정책(core/module/plugin) 에만 의미가 있습니다. 관리자 편집 화면의 "↺ 기본값으로 되돌리기" 버튼이 호출하는 엔드포인트입니다.


### GET /api/admin/identity/providers
<!-- @generated:start:api.admin.identity.providers.index -->
- **라우트명**: `api.admin.identity.providers.index`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\Identity\AdminIdentityProviderController@index`
- **인증/권한**: `auth:sanctum` + `permission:core.admin.identity.providers.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/admin/identity/providers HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | string | `g7:core.mail` | 기본 키 (내부 식별자) |
| label | string | `이메일` | 표시용 라벨 |
| channels | array | `["email"]` | 이 프로바이더가 지원하는 전송 채널 식별자 목록 |
| channel_labels | object | `{"email":"이메일"}` | 채널 식별자 → 사람이 읽는 표시 라벨 맵 (다국어 처리, UI 표시용) |
| render_hint | string | `text_code` | 프론트 challenge 렌더 방식 힌트 (text_code: 코드 입력 UI / link: 링크 클릭 유도 / external_redirect: 외부 인증 페이지 이동) |
| is_available | boolean | `true` | available 여부 |
| abilities | object | `{"can_update":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| settings_schema | object | `{"code_length":{"label":"인증 코드 길이","type":"integer","defa…` | 관리자 설정 UI 반복 렌더용 설정 스키마 (필드별 label/type/default/options/help — 코드 길이·만료 시간 등) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": "g7:core.mail",
            "label": "이메일",
            "channels": [
                "email"
            ],
            "channel_labels": {
                "email": "이메일"
            },
            "render_hint": "text_code",
            "is_available": true,
            "abilities": {
                "can_update": true
            },
            "settings_schema": {
                "code_length": {
                    "label": "인증 코드 길이",
                    "type": "integer",
                    "default": 6,
                    "min": 4,
                    "max": 10,
                    "help": "발송되는 숫자 코드의 자릿수 (기본 6, 최소 4, 최대 10)."
                },
                "from_address": {
                    "label": "발신자 주소",
                    "type": "string",
                    "default": null,
                    "help": "비어 있으면 시스템 기본 발신자를 사용합니다."
                }
            }
        },
        {
            "id": "inicis",
            "label": "KG이니시스 본인확인",
            "channels": [
                "ipin"
            ],
            "channel_labels": {
                "ipin": "아이핀"
            },
            "render_hint": "text_code",
            "is_available": true,
            "abilities": {
                "can_update": true
            },
            "settings_schema": {
                "is_test_mode": {
                    "label": "테스트 모드",
                    "type": "boolean",
                    "default": true
                },
                "test_mid": {
                    "label": "Test MID",
                    "type": "text",
                    "default": "INIiasTest"
                },
                "test_api_key": {
                    "label": "Test API Key",
                    "type": "password",
                    "default": "TGdxb2l3enJDWFRTbTgvREU3MGYwUT09"
                },
                "live_mid": {
                    "label": "Live MID (SRB prefix)",
                    "type": "text",
                    "default": ""
                },
                "live_api_key": {
                    "label": "Live API Key",
                    "type": "password",
                    "default": ""
                },
                "duplicate_field": {
                    "label": "Duplicate Field",
                    "type": "radio",
                    "options": [
                        "di",
                        "ci"
                    ],
                    "default": "di"
                },
                "duplicate_block_enabled": {
                    "label": "중복 가입 차단",
                    "description": "활성화 시 본인인증을 통과한 사람이 이전에 다른 이메일로 가입한 적이 있으면 가입을 거부합니다. 가족 휴대폰 공유 또는 B2B 시나리오 등에서 한 사람이 여러 계정을 가입해야 한다면 비활성화하세요. 이 설정과 무관하게 동일 이메일 재가입은 항상 차단됩니다 (코어 기본 동작).",
                    "type": "toggle",
                    "default": true
                }
            }
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.providers.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->


**설명** 등록된 IDV 프로바이더 목록을 각 프로바이더의 설정 스키마(`settings_schema`) 와 함께 반환합니다. `auth:sanctum` + `core.admin.identity.providers.read` 관리자 권한이 필요합니다. 각 프로바이더의 `getSettingsSchema()` 결과를 `core.identity.settings_schema` 필터 훅으로 확장 가능하게 통과시키므로, 관리자 프로바이더 설정 카드(코드 길이·만료 시간 등)를 스키마 기반으로 반복 렌더링할 때 사용합니다. 설정 스키마가 없는 공개용 목록은 `GET /api/identity/providers` 를 사용합니다.

**권한 값(7.1.0)** 행 `abilities.can_update` 는 프로바이더 설정을 실제로 저장하는 환경설정 저장 권한(`core.settings.update`)으로 판정한다.

### POST /api/identity/callback/{providerId}
<!-- @generated:start:api.identity.callback -->
- **라우트명**: `api.identity.callback`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@callback`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| providerId | path | string | 예 | — | 대상 provider의 식별자 |
| challenge_id | body | string | 예 | max 64 | challenge 식별자 |
| code | body | string | 아니오 | max 512 | 외부 프로바이더가 콜백으로 전달한 인가 코드/인증 코드 |
| token | body | string | 아니오 | max 1024 | 인증/검증 토큰 |
| state | body | string | 아니오 | max 512 | 콜백 위변조 방지용 state 값 (요청 시 발급한 값과 대조) |
| redirect_url | body | string | 아니오 | max 2048 | 인증 완료 후 되돌아갈 URL (open redirect 방지 위해 same-origin 만 허용) |

**요청 예시**

```http
POST /api/identity/callback/{providerId} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: application/json

{
    "challenge_id": "예시값",
    "code": "예시값",
    "token": "{YOUR_TOKEN}",
    "state": "예시값",
    "redirect_url": "https://example.com"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (성공 + `return` 쿼리가 없을 때만 JSON 을 반환합니다. `return` 이 있고 same-origin 이면 302 redirect 이므로 본문이 없습니다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| challenge_id | string | `00484973-8cd3-4a1d-85f2-78361feb6f0d` | 검증이 완료된 challenge 의 식별자 |
| provider_id | string | `inicis` | 이 콜백을 처리한 프로바이더 식별자 |
| verified_at | string | `2026-05-12T18:14:19+00:00` | 검증 완료 일시 (ISO 8601, 미검증이면 null) |
| verification_token | string | `eyJ0eXAiOiJKV1QiLCJhbGciOi…` | 후속 민감 작업 요청에 제출할 본인인증 토큰 (`claims.verification_token`, 없으면 빈 문자열) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "본인 확인이 완료되었습니다.",
    "data": {
        "challenge_id": "00484973-8cd3-4a1d-85f2-78361feb6f0d",
        "provider_id": "inicis",
        "verified_at": "2026-05-12T18:14:19+00:00",
        "verification_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
    }
}
```

`return` 쿼리(사이트 주소 또는 「사용자 화면 URL」과 같은 출처) 가 있으면 JSON 대신 302 redirect 입니다. `Location` 은 상대 경로로 받은 `return` 을 사용자 화면 주소(「사용자 화면 URL」, 비어 있으면 사이트 주소) 기준 절대 URL 로 바꿔 싣습니다 (7.2.0).

```http
HTTP/1.1 302
Location: https://example.com/checkout?verification_token=eyJ0eXAiOiJKV1Qi...&challenge_id=00484973-8cd3-4a1d-85f2-78361feb6f0d
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 302 | Found (실패 redirect) | 검증 실패 + `return` 쿼리(사이트 주소 또는 「사용자 화면 URL」과 같은 출처) 존재 시 사용자 화면 주소 기준 절대 URL `{return}?identity_error={failure_code}` 로 리다이렉트 |
| 401 | Unauthenticated | Bearer 토큰을 보냈으나 만료/무효인 경우 (비회원은 헤더 생략 가능) |
| 404 | Not Found | `providerId` 에 해당하는 프로바이더가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터 검증 실패, 또는 검증 실패 + `return` 쿼리 없음 — 본문의 `error.failure_code` 에 실패 사유 코드 (`CHALLENGE_NOT_FOUND`/`EXPIRED`/`INVALID_CODE` 등, `identity.errors.*` 메시지 동반) |

<!-- @generated:end -->

**설명** 외부 IDV 프로바이더(외부 인증 SDK/OAuth-style provider) 가 사용자 브라우저를 앱으로 되돌려 보내는 redirect 콜백 진입점입니다. `auth:sanctum` 인증이 필요합니다. body/query 의 `challenge_id` 를 추출해 `IdentityVerificationService::handleProviderCallback` 에 위임하며, 클라이언트가 stash 한 `return` 쿼리 유무와 성공 여부에 따라 응답이 갈립니다 — 성공+return: 302 로 `{return}?verification_token=...&challenge_id=...`, 성공+return 없음: 200 JSON `{ verification_token }`, 실패+return: 302 로 `{return}?identity_error={failure_code}`, 실패+return 없음: 422 JSON. `return` URL 은 open redirect 방지를 위해 사이트 주소(`APP_URL`) 또는 환경설정 「사용자 화면 URL」(`general.user_screen_url`, 7.2.0)과 scheme·host·port 가 모두 같은 절대 URL 이나 `/` 로 시작하는 상대 경로만 허용합니다(`SiteUrl::isSameOrigin()`·`ScreenUrl::isUserScreenOrigin()`). protocol-relative(`//`)·`/\` 로 시작하는 경로·제어 문자·userinfo 가 섞인 주소처럼 브라우저와 서버가 다르게 해석할 수 있는 입력은 거부합니다(이때는 `return` 이 없는 것처럼 JSON 으로 응답). 허용된 상대 경로는 요청 Host 가 아니라 사용자 화면 주소(비어 있으면 사이트 주소) 기준 절대 URL 로 바꿔 리다이렉트하므로, 위조 Host 로 시작한 콜백이라도 검증 토큰이 다른 도메인으로 가지 않습니다.


### POST /api/identity/challenges
<!-- @generated:start:api.identity.challenges.request -->
- **라우트명**: `api.identity.challenges.request`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@request`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:core.identity.request`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| purpose | body | string | 예 | max 64 | 인증 목적 (signup/password_reset/self_update/sensitive_action 또는 확장이 등록한 목적). 등록된 목적만 받으며(7.1.6) `login` 은 이 공개 요청으로 시작할 수 없다(로그인 2단계는 로그인 API 가 발행) — 위반 시 422 `identity.errors.purpose_unknown` |
| target | body | array | 아니오 | — | 비로그인 게스트의 인증 대상 (target.email 또는 target.phone — 로그인 사용자는 본인으로 자동 설정) |
| target.email | body | email | 아니오 | max 255 | 이메일 주소 |
| target.phone | body | string | 아니오 | max 32 | 전화번호 |
| provider_id | body | string | 아니오 | max 64 | provider 식별자. 등록된 수단이고 `purpose` 를 지원해야 한다(7.1.6). `policy_key` 가 가리키는 정책이 수단을 지정했으면 생략 시 그 수단으로 발급되고, 다른 수단을 주면 422 `identity.errors.provider_policy_mismatch` |
| policy_key | body | string | 아니오 | max 120 | 428 응답(`verification.policy_key`)이 알려 준 정책 키. 그 정책이 있고 켜져 있으며 `purpose` 와 목적이 같을 때만 출처 정책으로 쓰여 정책별 문구로 발송되고 이력의 `origin_policy_key` 에 남는다. 그 밖의 값은 무시(목적 문구) |
| return_path | body | string | 아니오 | max 512 | 외부 화면을 거치는 수단(`render_hint=external_redirect` — 회사 계정 다시 로그인 등)이 확인을 마친 뒤 돌려보낼 이 사이트의 경로(7.2.0). 같은 출처 경로만 수단에 넘기고 그 밖은 버린다. 수단은 돌아올 때 `verification_token` 을 쿼리로 붙인다 |
| scope | body | string | 아니오 | `admin`, `user` | 인증을 시작한 화면의 범위(7.2.0). `admin` 이면 메일의 확인 링크(`identity.verify`)와 사이트 링크(`{site_url}`)를 「사용자 화면 URL」 대신 사이트 주소 기준으로 만든다(사이트 자체의 확인 화면). 없으면 `user` |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity.request_validation_rules`).

**요청 예시**

```http
POST /api/identity/challenges HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: application/json

{
    "purpose": "예시값",
    "target": [
        "예시값"
    ],
    "target.email": "user@example.com",
    "target.phone": "010-1234-5678",
    "provider_id": "예시값",
    "policy_key": "admin.board_write"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`ChallengeResource` 로 직렬화한 VerificationChallenge DTO — 민감 metadata(code_hash 등) 제외). 성공 시 HTTP 201._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | string | `00484973-8cd3-4a1d-85f2-78361feb6f0d` | 생성된 challenge 의 식별자 (이후 verify/cancel/show 에 사용) |
| provider_id | string | `g7:core.mail` | 이 challenge 를 처리하는 프로바이더 식별자 |
| purpose | string | `signup` | 인증 목적 |
| channel | string | `email` | 실제 발송에 사용된 전송 채널 |
| render_hint | string | `text_code` | 프론트 렌더 방식 힌트 (text_code / link / external_redirect) |
| redirect_url | string | `null` | external_redirect 흐름에서 사용자를 보낼 외부 인증 페이지 URL (그 외 흐름은 null) |
| expires_at | string | `2026-05-12T18:14:19+00:00` | 만료 일시 (ISO 8601) |
| public_payload | object | `{"code_length":6}` | 프론트 렌더에 필요한 공개 안전 페이로드 맵 (프로바이더별 UI 힌트 — 예: 메일 코드 방식 `code_length`, 링크 방식 `link_hint`). 없으면 빈 배열 `[]` 로 온다 |
| max_attempts | integer | `5` | 허용되는 최대 검증 시도 횟수 |
| claim_secret | string | `Gq3nY0…` | 링크 방식(`render_hint = link`)에서만 오는 일회용 값 — 시작한 화면이 `POST …/{challenge}/claim` 으로 확인 결과를 받아 갈 때 쓴다. 인증번호 방식에는 없다 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "본인인증 코드를 발송했습니다.",
    "data": {
        "id": "00484973-8cd3-4a1d-85f2-78361feb6f0d",
        "provider_id": "g7:core.mail",
        "purpose": "signup",
        "channel": "email",
        "render_hint": "text_code",
        "redirect_url": null,
        "expires_at": "2026-05-12T18:14:19+00:00",
        "public_payload": [],
        "max_attempts": 5
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | Bearer 토큰을 보냈으나 만료/무효인 경우 (비회원은 헤더 생략 가능) |
| 403 | Forbidden | 요구 권한(`core.identity.request`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터 검증 실패, 또는 비로그인 상태에서 `target.email`·`target.phone` 이 모두 비어 있는 경우 (`인증 대상(이메일·전화번호)이 필요합니다.`), 선택한 프로바이더가 해당 목적을 지원하지 않는 경우(`선택된 프로바이더는 이 목적을 지원하지 않습니다.`), 프로바이더 사용 불가(`본인인증 프로바이더를 사용할 수 없습니다.`) |
| 422 | Unprocessable Entity | (7.1.6) 등록되지 않은 `purpose`·공개 요청의 `login`(`purpose_unknown`), 미등록 수단·목적 미지원 수단(`provider_id` 필드 오류), 정책이 지정한 수단과 다른 `provider_id`(`identity.errors.provider_policy_mismatch` — `errors.provider_id`) |
| 429 | Too Many Requests | 같은 수신 이메일·같은 목적으로 60초 안에 다시 요청한 경우 (`방금 인증 메일을 보냈습니다. N초 후 다시 요청할 수 있습니다.` — `Retry-After` 헤더에 남은 초). challenge 는 만들어지지 않는다 |
| 503 | Service Unavailable | `policy_key` 정책이 지정한 수단을 지금 쓸 수 없는 경우(플러그인 꺼짐·제거 — `identity.errors.policy_provider_unavailable`, `errors.failure_code=POLICY_PROVIDER_UNAVAILABLE`, `errors.policy_key`, 7.1.6). 다른 수단으로 대신 발급하지 않는다 |
| 502 | Bad Gateway | challenge 는 만들어졌으나 **코드 전달이 실패**한 경우 (`인증 코드를 보내지 못했습니다. 잠시 후 다시 시도하시거나 다른 인증 수단을 이용해주세요.`) |

<!-- @generated:end -->



**설명** 본인인증 challenge(인증 시도) 를 시작합니다. `auth:sanctum` + `core.identity.request` 권한이 필요합니다. 로그인 사용자는 인증 대상이 자동으로 본인이 되며, 비로그인 게스트(Mode B 가입 흐름) 는 `target.email` 또는 `target.phone` 을 반드시 제공해야 하고 없으면 422(missing_target) 를 반환합니다. `provider_id` 미지정 시 목적에 매핑된 기본 프로바이더가 선택됩니다. `IdentityVerificationService::start` 가 IP·User-Agent 등 컨텍스트와 함께 challenge 를 생성하고 성공 시 201 로 challenge 리소스(render_hint 등 포함) 를 반환합니다. 확장은 `core.identity.request_validation_rules` 필터 훅으로 파라미터를 추가할 수 있습니다. 메일 프로바이더로 같은 수신 이메일·같은 목적의 인증 메일을 60초 안에 다시 요청하면 새 challenge 를 만들지 않고 429 와 남은 시간을 돌려줍니다(7.1.6 — 한 주소에 인증 메일을 계속 보내는 것 방지). 직전 발송이 실패로 끝났으면 바로 다시 요청할 수 있고, 로그인 2단계 인증·가입 직후 자동 발송처럼 서버가 직접 발행하는 경로는 이 대기의 대상이 아닙니다.

**발송 실패는 성공으로 포장하지 않습니다.** challenge 생성과 코드 전달은 다른 일이라, 전달이 실패해도 challenge 행은 남습니다. 그대로 201 을 주면 화면이 「전송된 코드를 입력하세요」와 카운트다운을 띄워 사용자가 오지 않을 코드를 기다리게 됩니다. 그래서 생성 직후 `IdentityVerificationService::getStatus()`(공개 폴링과 같은 판정)로 상태를 확인하고, `failed` 이면 **502** 와 `identity.errors.challenge_dispatch_failed` 를 반환합니다. 요청 자체는 올바르고 권한도 있으므로 4xx 가 아니라 바깥 전달 경로의 실패를 뜻하는 5xx 를 씁니다.


**가입 인증 재요청의 대상(7.2.1).** 비로그인 화면이 `purpose=signup` 과 `target.email` 만 보냈을 때 그 이메일이 가입 후 본인인증 대기(`pending_verification`) 회원이면 그 회원을 대상으로 challenge 를 만든다 — 확인하면 계정이 활성화된다(다른 브라우저·다음 날 [코드 다시 받기]). 그 밖의 이메일은 종전처럼 받은 대상 그대로이고, 응답은 어느 쪽이든 같아 계정 존재가 드러나지 않는다.

### GET /api/identity/challenges/{challenge}
<!-- @generated:start:api.identity.challenges.show -->
- **라우트명**: `api.identity.challenges.show`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| challenge | path | string | 예 | — | 대상 challenge의 식별자 |

**요청 예시**

```http
GET /api/identity/challenges/{challenge} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | string | `006209fd-1b6c-40aa-a38f-9b907f1a4bca` | 기본 키 (내부 식별자) |
| status | string | `requested` | requested\|sent\|processing\|verified\|failed\|expired\|cancelled\|policy_violation_logged |
| provider_id | string | `g7:core.mail` | 프로바이더 식별자 (예: g7:core.mail, kcp) |
| purpose | string | `sensitive_action` | 인증 목적 (signup\|password_reset\|self_update\|sensitive_action\|login\|*module-defined*) — 코어 5종은 App\Enums\IdentityVerificationPurpose enum, 모듈/플러그인은 declaredPurposes 레지스트리 |
| render_hint | string | `text_code` | 프론트 렌더 힌트 (text_code\|link\|external_redirect) |
| expires_at | string | `2026-07-20T20:11:14+00:00` | expires 일시 |
| max_attempts | integer | `5` | 허용 최대 시도 횟수 (정책 상수). 누적 시도 횟수(attempts)는 잠금 직전까지 시도 횟수를 맞춰 보는 데 쓰일 수 있어 본 응답에 포함하지 않는다 |
| public_payload | object | `{"code_length":6}` | 프론트 렌더에 필요한 공개 안전 페이로드 맵 (민감 metadata 제외, 프로바이더별 UI 힌트 — 예: 메일 코드 방식 `code_length`, 링크 방식 `link_hint`). 없으면 빈 배열 `[]` 로 온다 |
| policy_key | string | `sirsoft-board.report.create` | 이 challenge 를 연 정책 키(`origin_policy_key`, 7.1.6). 전체화면 인증의 재전송이 같은 정책·수단으로 다시 발급하는 데 쓴다. 정책 없이 연 challenge 면 null |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "id": "00bd28aa-9267-4eae-8a45-a16224d42187",
        "status": "verified",
        "provider_id": "totp",
        "purpose": "sensitive_action",
        "render_hint": "text_code",
        "expires_at": "2026-11-03T23:41:34+00:00",
        "max_attempts": 5,
        "public_payload": [],
        "policy_key": "sirsoft-board.report.create"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.logs.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** challenge 의 공개 상태를 폴링 조회합니다(engine-v1.46.0+). `auth:sanctum` 인증이 필요합니다. Stripe Identity/토스인증 push/외부 redirect 콜백 대기처럼 verify 즉시 응답을 받지 못하는 비동기 검증 흐름에서 클라이언트가 상태(verified/failed/expired 등) 를 추적하기 위한 엔드포인트입니다. `IdentityVerificationService::getStatus` 가 공개 안전 항목만 노출하며(시도 횟수 상세·코드 본체·metadata 미노출), challenge 를 찾지 못하면 404 를 반환합니다.


### POST /api/identity/challenges/{challenge}/cancel
<!-- @generated:start:api.identity.challenges.cancel -->
- **라우트명**: `api.identity.challenges.cancel`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@cancel`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:core.identity.cancel`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| challenge | path | string | 예 | — | 대상 challenge의 식별자 |

**요청 예시**

```http
POST /api/identity/challenges/{challenge}/cancel HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — 컨트롤러가 `$this->success('identity.messages.challenge_cancelled')` 를 인자 1개로 호출)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "본인인증 요청이 취소되었습니다."
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | Bearer 토큰을 보냈으나 만료/무효인 경우 (비회원은 헤더 생략 가능) |
| 403 | Forbidden | 요구 권한(`core.identity.cancel`)이 없는 경우, scope=self 가드가 본인 challenge 가 아니라고 판정한 경우, 또는 challenge 의 `purpose` 가 `login` 인 경우 (`identity.errors.purpose_not_allowed` — `errors.failure_code = PURPOSE_NOT_ALLOWED`) |
| 404 | Not Found | path 의 challenge 를 찾을 수 없거나 취소 처리에 실패한 경우 (`유효하지 않은 인증 요청입니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 진행 중인 challenge 를 취소합니다. **로그인 2단계 인증 challenge(`purpose = login`)는 이 경로로 취소할 수 없습니다** — 취소되면 그 challenge 로는 더 이상 로그인을 마칠 수 없게 되어, 사용자가 자기 로그인을 스스로 막는 상태가 됩니다(자기 DoS). 로그인 흐름은 `POST /api/auth/login/two-factor` · `.../resend` 만 사용합니다. `auth:sanctum` + `core.identity.cancel` 권한이 필요합니다. 라우트 모델 바인딩 + PermissionMiddleware 의 scope=self 가드로 로그인 사용자는 본인 challenge 만 취소할 수 있으며, 비로그인 게스트는 guest 역할 권한으로 진입합니다(모달 취소 시 audit trail 정합용). `IdentityVerificationService::cancel` 이 처리하고 대상 challenge 가 없으면 404 를 반환합니다. 사용자가 인증 모달을 닫을 때 서버 상태를 cancelled 로 남겨 이력 정합성을 맞추는 데 사용합니다.


### POST /api/identity/challenges/{challenge}/claim
<!-- @generated:start:api.identity.challenges.claim -->
- **라우트명**: `api.identity.challenges.claim`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@claim`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:core.identity.verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| challenge | path | string | 예 | — | 대상 challenge의 식별자 |
| claim_secret | body | string | 예 | max 128 | challenge 시작 응답(`POST /api/identity/challenges`)의 `claim_secret` — 링크 방식에서만 발급되는 일회용 값 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity.claim_validation_rules`).

**요청 예시**

```http
POST /api/identity/challenges/006209fd-1b6c-40aa-a38f-9b907f1a4bca/claim HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json

{
    "claim_secret": "Gq3nY0…(48자)"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| status | string | `verified` | `verified`(토큰 포함) 또는 `pending`(202, 아직 링크를 열지 않음) |
| verification_token | string | `8636271c…` | 원래 요청(428 을 받은 요청)을 다시 보낼 때 실을 본인인증 토큰. `verified` 일 때만, 한 번만 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "본인 확인이 완료되었습니다.",
    "data": {
        "status": "verified",
        "verification_token": "8636271c15d7320a9b37625baca5337a38c9f8ef3db11275901edce2f33d49d4"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 202 | Accepted | 아직 링크로 확인하지 않음 — `data.status = pending` (`메일의 링크로 본인 확인을 기다리고 있습니다.`) |
| 403 | Forbidden | `claim_secret` 이 맞지 않거나 이 challenge 에 발급된 값이 없음(인증번호 방식) — `identity.errors.claim_denied` |
| 404 | Not Found | path 파라미터에 해당하는 challenge 가 없는 경우 |
| 409 | Conflict | 이미 받아 간 결과 — `identity.errors.claim_already_used` |
| 422 | Unprocessable Entity | 만료·실패·취소로 끝난 challenge — `identity.errors.claim_unavailable`, `errors.status` 에 종료 상태 |

<!-- @generated:end -->

**설명** 링크 방식(비밀번호 재설정 목적 등) 본인인증의 확인 결과를, 인증을 시작한 화면이 받아 갑니다. 링크는 메일을 연 기기에서 확인되므로(`POST …/verify` 의 `token`) 시작 화면은 토큰을 받을 길이 없습니다. 그래서 challenge 시작 응답에만 일회용 `claim_secret` 을 주고(서버는 해시만 저장), 시작 화면이 그 값으로 이 엔드포인트를 몇 초 간격으로 물어 확인이 끝나면 `verification_token` 을 한 번 받아 원래 요청을 이어 갑니다. 누구나 부를 수 있는 상태 조회(`GET …/{challenge}`)에는 `claim_secret` 도 `verification_token` 도 싣지 않습니다. 번들 템플릿의 본인인증 처리기가 이 흐름을 씁니다.


### POST /api/identity/challenges/{challenge}/verify
<!-- @generated:start:api.identity.challenges.verify -->
- **라우트명**: `api.identity.challenges.verify`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@verify`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:core.identity.verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| challenge | path | string | 예 | — | 대상 challenge의 식별자 |
| code | body | string | 아니오 | max 16 | 사용자가 입력한 인증 코드 (text_code 흐름 — 메일/SMS 로 받은 숫자 코드) |
| token | body | string | 아니오 | max 256 | 인증/검증 토큰 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity.verify_validation_rules`).

**요청 예시**

```http
POST /api/identity/challenges/{challenge}/verify HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: application/json

{
    "code": "예시값",
    "token": "{YOUR_TOKEN}"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (컨트롤러가 VerificationResult DTO 에서 직접 조립)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| challenge_id | string | `00484973-8cd3-4a1d-85f2-78361feb6f0d` | 검증이 완료된 challenge 의 식별자 |
| provider_id | string | `g7:core.mail` | 이 challenge 를 처리한 프로바이더 식별자 |
| verified_at | string | `2026-05-12T18:14:19+00:00` | 검증 완료 일시 (ISO 8601, 없으면 null) |
| verification_token | string | `eyJ0eXAiOiJKV1QiLCJhbGciOi…` | 후속 민감 작업 요청에 제출할 본인인증 토큰 (`claims.verification_token`, 없으면 null) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "본인 확인이 완료되었습니다.",
    "data": {
        "challenge_id": "00484973-8cd3-4a1d-85f2-78361feb6f0d",
        "provider_id": "g7:core.mail",
        "verified_at": "2026-05-12T18:14:19+00:00",
        "verification_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | Bearer 토큰을 보냈으나 만료/무효인 경우 (비회원은 헤더 생략 가능) |
| 403 | Forbidden | 요구 권한(`core.identity.verify`)이 없는 경우, scope=self 가드가 본인 challenge 가 아니라고 판정한 경우, 또는 challenge 의 `purpose` 가 `login` 인 경우 (`identity.errors.purpose_not_allowed` — `errors.failure_code = PURPOSE_NOT_ALLOWED`) |
| 404 | Not Found | path 파라미터에 해당하는 challenge 가 없는 경우 |
| 422 | Unprocessable Entity | 검증 실패 — 응답 `error` 에 `failure_code`(예: `INVALID_CODE`/`EXPIRED`/`MAX_ATTEMPTS`) 와 서버 기준 `attempts`/`max_attempts` 를 함께 반환. 메시지는 `identity.errors.*` (`인증 코드가 올바르지 않습니다.` / `인증 시간이 만료되었습니다. 다시 시도해주세요.` / `시도 횟수를 초과했습니다. 다시 요청해주세요.` 등) |

<!-- @generated:end -->

**설명** challenge 를 검증(인증 완료) 합니다. **로그인 2단계 인증 challenge(`purpose = login`)는 이 경로로 검증할 수 없습니다** — 여기서 검증되면 바로 뒤의 `POST /api/auth/login/two-factor` 가 「이미 처리된 요청」으로 거절해 그 challenge 로는 영영 로그인할 수 없게 됩니다. 게이트는 상태를 전혀 바꾸지 않으므로, 거부된 뒤에도 로그인 경로로 정상 완료할 수 있습니다. `auth:sanctum` + `core.identity.verify` 권한이 필요합니다. 라우트 모델 바인딩 + PermissionMiddleware 의 scope=self 가드로 로그인 사용자는 본인 challenge 만 검증하며, 비로그인 게스트는 guest 역할 권한으로 진입합니다(Mode B 가입 흐름). `code`(text_code 흐름) 또는 `token`(link/redirect 흐름) 을 전달하고 `IdentityVerificationService::verify` 가 처리합니다. 실패 시 422 로 `failure_code` 와 서버 기준 `attempts`/`max_attempts` 를 함께 내려 클라이언트의 "남은 시도 횟수" UI 를 서버와 동기화하며, 성공 시 후속 민감 작업에 제출할 `verification_token` 을 반환합니다. 확장은 `core.identity.verify_validation_rules` 필터 훅으로 파라미터를 추가할 수 있습니다.


### POST /api/identity/claims

- **라우트명**: `api.identity.claims`
- **컨트롤러**: `\App\Http\Controllers\Api\Identity\IdentityVerificationController@claims`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근). 요청 제한은 분당 30회

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| verification_token | body | string | 예 | max 255 | 본인인증을 마치고 받은 토큰 |
| purpose | body | string | 아니오 | max 64 | 토큰을 발급받은 본인인증 목적. 생략하면 `signup` |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.identity.verified_claims_validation_rules`).

**요청 예시**

```http
POST /api/identity/claims HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json

{
    "verification_token": "8636271c15d7320a9b37625baca5337a38c9f8ef3db11275901edce2f33d49d4"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| status | string | `applied` | `applied`(인증 값을 받음), `no_claims`(토큰은 유효하지만 이 수단은 인증 값을 주지 않음), `disabled`(가입 목적인데 가입 전 본인인증 정책이 꺼져 있어 토큰을 보지 않음 — 나머지 값은 비어 있음) |
| provider_id | string\|null | `nhnkcp` | 토큰을 발급한 본인인증 수단 |
| claims | object | `{"name":"홍길동","mobile":"01012345678"}` | 인증 값. 키는 `name`, `mobile`, `birth_date`, `gender` 와 수단이 더한 키. 값이 없는 키는 오지 않습니다 |
| fields | object | `{"name":"홍길동","mobile":"01012345678"}` | 회원 항목 키별 채움값. 항목의 「본인인증 연결」로 매핑하고 항목 유형의 모양으로 맞춘 값입니다 |
| locked | array | `["name"]` | 「인증 값으로 채우고 잠금」을 켠 항목의 키. 화면은 이 칸을 읽기 전용으로 그립니다 |

**응답 예시**

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "status": "applied",
        "provider_id": "nhnkcp",
        "claims": {
            "name": "홍길동",
            "mobile": "01012345678",
            "birth_date": "1990-05-17",
            "gender": "female"
        },
        "fields": {
            "name": "홍길동",
            "mobile": "01012345678"
        },
        "locked": ["name"]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 422 | Unprocessable Entity | `verification_token` 이 없는 경우. 또는 만료됐거나 이미 쓴 토큰(`errors.status = expired`), 알 수 없는 토큰이거나 다른 회원에게 묶인 토큰(`errors.status = invalid`) — `identity.errors.invalid_verification_token` |
| 429 | Too Many Requests | 요청 제한을 넘은 경우 |

**설명** 본인인증을 마친 화면이 인증 값으로 회원 항목 칸을 채울 때 부릅니다. 자격은 토큰입니다. 회원에게 묶인 토큰(로그인 상태에서 시작한 본인인증)은 그 회원으로 로그인한 요청만 값을 받습니다. 가입 화면은 이 엔드포인트 대신 `GET /api/auth/register/fields?verification_token=…` 를 다시 불러도 같은 값을 항목의 `default`, `readonly`, `locked_reason` 으로 받습니다. 가입 요청에서 잠금 항목은 서버가 인증 값으로 덮어쓰므로 화면이 값을 고쳐 보내도 반영되지 않습니다. 본인인증 수단이 인증 값을 주는 방법은 [본인인증 정책](../identity-policies.md#53-본인인증-값을-회원-항목에-채우기-720) 문서에 있습니다.


### GET /api/identity/policies/resolve
<!-- @generated:start:api.identity.policies.resolve -->
- **라우트명**: `api.identity.policies.resolve`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@resolvePolicy`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| scope | query | string | 예 | max 32 | 적용 시점 (route / hook / custom) |
| target | query | string | 예 | max 255 | 정책 매칭 대상 (scope 와 함께 해석 — 라우트명/URI 패턴, 훅 이름, 또는 custom key) |

**요청 예시**

```http
GET /api/identity/policies/resolve?scope=%EC%98%88%EC%8B%9C%EA%B0%92&target=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (매칭·활성 정책이 없으면 `data` 는 `null`). 컨트롤러가 UI 힌트용 최소 필드만 직접 조립하며 민감 필드는 노출하지 않습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| policy_key | string | `sirsoft-board.report.create` | 매칭된 정책의 식별자 |
| scope | string | `hook` | 정책 적용 범위 (route / hook / custom) |
| target | string | `sirsoft-board.report.before_create` | 매칭 대상 |
| purpose | string | `sensitive_action` | 이 정책이 요구하는 인증 목적 |
| provider_id | null | `null` | 강제할 프로바이더 ID (미지정 시 null). 정책의 저장값을 그대로 내보내지 않고 **현재 등록된 프로바이더로 해석한 값**이다 — 저장값이 등록 목록에 있으면 그대로, 없거나 비어 있으면 인증 목적 기준 폴백 체인(환경설정 기본 프로바이더 → 목적별 지정 → 등록된 첫 프로바이더)의 결과가 실린다. 428 강제 응답의 `verification.provider_id` 와 같은 해석을 공유하므로, 삭제된 플러그인의 식별자가 이 응답에 남지 않는다 |
| grace_minutes | integer | `30` | 재인증 유예 시간(분) — 0=매번 요구 |
| applies_to | string | `self` | 적용 대상 사용자 (self / admin / both) |
| fail_mode | string | `block` | 실패 시 동작 (block: HTTP 428 차단 / log_only: 감사 로그만) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "policy_key": "sirsoft-board.report.create",
        "scope": "hook",
        "target": "sirsoft-board.report.before_create",
        "purpose": "sensitive_action",
        "provider_id": null,
        "grace_minutes": 30,
        "applies_to": "self",
        "fail_mode": "block"
    }
}
```

매칭 정책이 없거나 `enabled=false` 인 경우:

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | Bearer 토큰을 보냈으나 만료/무효인 경우 (비회원은 헤더 생략 가능) |
| 422 | Unprocessable Entity | 필수 쿼리 `scope`/`target` 누락 또는 길이 초과 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 지정한 `scope`+`target` 조합에 매칭되는 본인인증 정책 요약을 반환합니다(프론트엔드 프리페치용). `auth:sanctum` 인증이 필요합니다. `IdentityPolicyService::resolve` 로 정책을 찾아 활성(`enabled`) 정책이 없으면 `data: null` 을, 있으면 UI 힌트에 필요한 최소 필드(`policy_key`, `scope`, `target`, `purpose`, `provider_id`, `grace_minutes`, `applies_to`, `fail_mode`) 만 반환하고 민감 필드는 노출하지 않습니다. 레이아웃 마운트 시 "이 페이지에서 IDV 가 요구될 수 있는 API" 를 미리 파악해 버튼 배지("확인 필요") 같은 UI 힌트를 표시할 때 사용합니다.


### GET /api/identity/providers
<!-- @generated:start:api.identity.providers.index -->
- **라우트명**: `api.identity.providers.index`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@providers`
- **인증/권한**: 공개 (인증 불필요)

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/identity/providers HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | string | `g7:core.mail` | 기본 키 (내부 식별자) |
| label | string | `이메일` | 표시용 라벨 |
| channels | array | `["email"]` | 이 프로바이더가 지원하는 전송 채널 식별자 목록 |
| channel_labels | object | `{"email":"이메일"}` | 채널 식별자 → 사람이 읽는 표시 라벨 맵 (다국어 처리, UI 표시용) |
| render_hint | string | `text_code` | 프론트 challenge 렌더 방식 힌트 (text_code: 코드 입력 UI / link: 링크 클릭 유도 / external_redirect: 외부 인증 페이지 이동) |
| is_available | boolean | `true` | available 여부 |
| abilities | object | `{"can_update":false}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": "g7:core.mail",
            "label": "이메일",
            "channels": [
                "email"
            ],
            "channel_labels": {
                "email": "이메일"
            },
            "render_hint": "text_code",
            "is_available": true,
            "abilities": {
                "can_update": false
            }
        },
        {
            "id": "inicis",
            "label": "KG이니시스 본인확인",
            "channels": [
                "ipin"
            ],
            "channel_labels": {
                "ipin": "아이핀"
            },
            "render_hint": "text_code",
            "is_available": true,
            "abilities": {
                "can_update": false
            }
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.logs.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->


**설명** 등록된 IDV 프로바이더의 공개 메타데이터 목록을 반환합니다. 공개 엔드포인트로 인증이 필요하지 않으며, 비로그인 가입 흐름에서도 접근합니다. `IdentityVerificationManager::all()` 의 각 프로바이더를 `ProviderResource` 로 직렬화해 id·label·channels·render_hint·is_available 등만 노출하고, 관리자용과 달리 `settings_schema` 는 포함하지 않습니다. 인증 모달이 사용 가능한 프로바이더 선택지를 표시할 때 사용합니다.


### GET /api/identity/purposes
<!-- @generated:start:api.identity.purposes.index -->
- **라우트명**: `api.identity.purposes.index`
- **컨트롤러**: `App\Http\Controllers\Api\Identity\IdentityVerificationController@purposes`
- **인증/권한**: 공개 (인증 불필요)

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/identity/purposes HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | string | `signup` | 기본 키 (내부 식별자) |
| label | string | `회원가입 인증` | 표시용 라벨 |
| description | string | `신규 가입자의 이메일/전화번호 소유 확인.` | 설명 (다국어 필드는 로케일별 값 객체) |
| default_provider | string | `g7:core.mail` | 이 목적에 매핑된 기본 프로바이더 ID (요청 시 provider_id 미지정이면 이 값 사용, 미설정 시 null) |
| allowed_channels | array | `["mail","sms"]` | 이 목적에서 사용 가능한 전송 채널 목록 |
| source_type | string | `core` | 목적 출처 (core: 코어 기본 5종 / module / plugin — 어느 확장이 선언했는지) |
| source_identifier | string | `core` | 출처 식별자 (목적을 선언한 확장의 identifier) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": "signup",
            "label": "회원가입 인증",
            "description": "신규 가입자의 이메일/전화번호 소유 확인.",
            "default_provider": "g7:core.mail",
            "allowed_channels": [
                "mail",
                "sms"
            ],
            "source_type": "core",
            "source_identifier": "core"
        },
        {
            "id": "password_reset",
            "label": "비밀번호 재설정",
            "description": "비밀번호를 잊은 사용자가 본인 확인 후 재설정.",
            "default_provider": "g7:core.mail",
            "allowed_channels": [
                "mail",
                "sms"
            ],
            "source_type": "core",
            "source_identifier": "core"
        },
        {
            "id": "self_update",
            "label": "자기 정보 변경",
            "description": "로그인 사용자가 이메일/전화 등 본인 정보를 변경할 때.",
            "default_provider": "g7:core.mail",
            "allowed_channels": [
                "mail",
                "sms"
            ],
            "source_type": "core",
            "source_identifier": "core"
        },
        {
            "id": "sensitive_action",
            "label": "민감 작업",
            "description": "계정 탈퇴·관리자 작업 등 재인증이 필요한 시점.",
            "default_provider": "g7:core.mail",
            "allowed_channels": [
                "mail",
                "sms"
            ],
            "source_type": "core",
            "source_identifier": "core"
        },
        {
            "id": "login",
            "label": "로그인 2단계 인증",
            "description": "2단계 인증을 켰을 때 비밀번호 확인 뒤 한 단계를 더 요구.",
            "default_provider": null,
            "allowed_channels": [
                "email"
            ],
            "source_type": "core",
            "source_identifier": "core"
        },
        {
            "id": "checkout_verification",
            "label": "결제 시 본인 확인",
            "description": "결제 진행 전 성인/본인 확인이 필요한 경우 사용됩니다.",
            "default_provider": null,
            "allowed_channels": [
                "email",
                "sms",
                "ipin"
            ],
            "source_type": "module",
            "source_identifier": "sirsoft-ecommerce"
        },
        {
            "id": "inicis.adult_verification",
            "label": "성인인증 (KG이니시스 본인확인 전용)",
            "description": "반드시 KG이니시스 provider 로만 매핑하세요. 메일/SMS provider 는 생년월일을 반환하지 않아 성인 여부 판정이 불가능합니다. 잘못 매핑 시 비성인 사용자에게 19금 컨텐츠가 노출될 수 있습니다.",
            "default_provider": "inicis",
            "allowed_channels": [
                "ipin"
            ],
            "source_type": "plugin",
            "source_identifier": "sirsoft-verification_kginicis"
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.admin.identity.logs.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->


**설명** 등록된 인증 목적(purpose) 목록을 반환합니다. 공개 엔드포인트로 인증이 필요하지 않습니다. `IdentityVerificationManager::getAllPurposes()` 로 코어 기본 5종(signup/password_reset/self_update/sensitive_action/login) + 활성 모듈/플러그인의 `getIdentityPurposes()` 선언 + `core.identity.purposes` 필터 훅(서드파티 동적 확장) 을 병합하며, 각 항목의 label/description 은 i18n 키·다국어 배열·평문 세 형태를 현재 로케일 문자열로 정규화해 내려줍니다. 각 목적의 기본 프로바이더·허용 채널·출처(source_type/source_identifier) 를 함께 반환하므로, 인증 UI 가 목적별 선택지와 문구를 구성할 때 사용합니다.


