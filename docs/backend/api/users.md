# Users API 레퍼런스

> **소유**: 코어 · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Users 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/admin/users
<!-- @generated:start:api.admin.users.index -->
- **라우트명**: `api.admin.users.index`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@index`
- **인증/권한**: `auth:sanctum` + `permission:core.users.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| filters | query | array | 아니오 | max 10 | 검색어 조건 목록 — `filters[N][field]`(`all`·`name`·`nickname`·`email`·`contact`·`identifier`·`admin_memo`, 그리고 운영자가 「회원 검색」을 켠 추가 항목은 `custom:{키}`. 고를 수 있는 값은 응답 `member_fields.search_fields` 가 준다. 켜지 않은 항목의 키를 보내면 422) / `filters[N][value]`(max 255) / `filters[N][operator]`(`like`·`eq`·`starts_with`·`ends_with`) |
| status[] | query | array | 아니오 | `active`, `inactive`, `blocked`, `withdrawn`, `pending_verification`, `dormant` | 계정 상태 (여럿이면 OR, 여섯 전부는 조건 없음) |
| role_ids[] | query | array\<integer\> | 아니오 | 존재하는 역할 id | 권한 그룹 — 고른 역할 중 하나라도 가진 회원 |
| admin_scope | query | string | 아니오 | `all`, `admin`, `member` | 관리자 여부 (admin = 슈퍼관리자 또는 관리자 권한이 든 역할 보유) |
| lock_state | query | string | 아니오 | `all`, `locked`, `unlocked` | 계정 잠금 (locked = 영구 잠금 또는 해제 시각이 미래) |
| start_date | query | date | 아니오 | — | 가입일 시작 (그날 0시부터) |
| end_date | query | date | 아니오 | ≥ start_date | 가입일 종료 (그날 끝까지 포함) |
| date_filter | query | string | 아니오 | `all`, `week`, `month`, `custom` | 가입 기간 프리셋 (all: 전체, week: 이번 주, month: 이번 달, custom: start_date/end_date 로 직접 지정). week 는 보는 사람 시간대의 이번 주 월요일 ~ 오늘, month 는 이번 달 1일 ~ 오늘(달력 기준) |
| last_login_start | query | date | 아니오 | — | 최근 로그인 시작 |
| last_login_end | query | date | 아니오 | ≥ last_login_start | 최근 로그인 종료 |
| never_logged_in | query | boolean | 아니오 | `true`, `false`, `1`, `0` | 로그인 이력이 없는 회원만 (참이면 최근 로그인 기간은 무시) |
| dormant_start | query | date | 아니오 | — | 휴면 전환일 시작 |
| dormant_end | query | date | 아니오 | ≥ dormant_start | 휴면 전환일 종료 |
| status_changed_type | query | string | 아니오 | `withdrawn`, `blocked` | 상태 변경 종류 (탈퇴일/차단일). 날짜 없이 주면 그 일이 있었던 회원 전부 |
| status_changed_start | query | date | 아니오 | — | 상태 변경일 시작 (status_changed_type 과 함께) |
| status_changed_end | query | date | 아니오 | ≥ status_changed_start | 상태 변경일 종료 |
| language | query | string | 아니오 | `ko`, `en`, `ja` | 회원 표시 언어 |
| country | query | string | 아니오 | 영문 2자리 | 국가 코드 (대소문자 무관) |
| email_verified | query | string | 아니오 | `all`, `verified`, `unverified` | 이메일 인증 여부 |
| identity_verified | query | string | 아니오 | `all`, `verified`, `unverified` | 본인인증 완료 여부 |
| nickname_duplicate | query | boolean | 아니오 | `true`, `false`, `1`, `0` | 닉네임이 다른 회원과 겹치는 회원만 (전각과 반각, 대문자와 소문자, 공백 차이는 같은 닉네임으로 본다) |
| required_missing | query | boolean | 아니오 | `true`, `false`, `1`, `0` | 필수 항목이 비어 있는 회원만. 요구하는 필수 항목이 없으면 결과는 0건이다 |
| ext_filters[] | query | array\<string\> | 아니오 | max 20, 원소 `{확장id}.{키}={값}` | 모듈·플러그인이 더한 필터 값 채널 — 서버가 `ext.{확장id}.{키}` 로 펴고 확장이 규칙·조건을 건다 |
| ext | query | array | 아니오 | — | 서버가 `ext_filters[]` 를 펴서 만드는 `ext.{확장id}.{키}` 중첩 값 — 요청이 `ext[...]` 를 직접 보내도 버린다(`ext_filters[]` 로 보낸다) |
| sort_by | query | string | 아니오 | `created_at`, `name`, `email`, `last_login_at`, `status`, `language`, `country` | 정렬 기준 필드명 |
| sort_order | query | string | 아니오 | `asc`, `desc` | 정렬 방향 (asc 오름차순 / desc 내림차순) |
| ext.sirsoft-ecommerce.mileage_min | query | number | 아니오 | min 0 | 상점 기본 통화 마일리지 잔액 하한 (잔액 행이 없는 회원은 0 으로 본다). 마일리지 열람 권한이 없으면 조건을 걸지 않는다 |
| ext.sirsoft-ecommerce.mileage_max | query | number | 아니오 | min 0 | 상점 기본 통화 마일리지 잔액 상한 (하한이 있으면 하한 이상이어야 한다). 마일리지 열람 권한이 없으면 조건을 걸지 않는다 |
| ext.sirsoft-ecommerce.grade_ids | query | string | 아니오 | max 200 | grade 식별자 배열 |
| ext.sirsoft-ecommerce.grade_locked | query | string | 아니오 | `1` | `1` 이면 지금 등급이 고정된 회원만 (등급 선택과 AND) |
| ext.sirsoft-ecommerce.shipping_country | query | string | 아니오 | — | 배송지 국가 코드(영문 2자리) — 그 나라 배송지를 하나라도 가진 회원. 배송지 열람 권한이 없으면 조건을 걸지 않는다 |
| ext.sirsoft-ecommerce.has_address | query | string | 아니오 | `0`, `1` | 배송지 등록 여부 (1: 있음, 0: 없음 — 0 이 국가 조건보다 우선). 배송지 열람 권한이 없으면 조건을 걸지 않는다 |
| ext.sirsoft-social_login.provider | query | string | 아니오 | max 50 | 소셜 로그인 제공자 키 — 그 제공자 연결이 있는 회원. 회원 연결 열람 권한이 없으면 조건을 걸지 않는다 |
| ext.sirsoft-sso.idp | query | string | 아니오 | — | SSO IdP 키 — 그 IdP 와 연결된 회원. 회원 연결 열람 권한이 없으면 조건을 걸지 않는다 |
| ext.sirsoft-sso.unlinked | query | boolean | 아니오 | — | 참이면 회사 계정(SSO) 연결이 하나도 없는 회원만 (idp 를 주면 무시) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 — 검증 규칙 `core.user.list_validation_rules`, 항목명 `core.user.list_validation_attributes`, 파라미터 정규화 `core.user.filter_list_params`, 쿼리 조건 `core.user.list_query_extensions`. 값은 `ext_filters[]` 로 받는다.

**요청 예시**

```http
GET /api/admin/users?page=1&per_page=1&filters=%EC%98%88%EC%8B%9C%EA%B0%92&start_date=2026-01-01&end_date=2026-01-01&date_filter=all&sort_by=created_at&sort_order=asc&ext=%EC%98%88%EC%8B%9C%EA%B0%92&ext_filters=%EC%98%88%EC%8B%9C%EA%B0%92&role_ids=%EC%98%88%EC%8B%9C%EA%B0%92&status=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

`data.member_fields` 는 목록 화면이 운영자 추가 항목으로 그릴 열과 검색 대상이다: `columns[]`(`key`, `field` 는 행에서 값을 읽는 경로 `custom_fields.{키}`, `header` 는 항목 이름)와 `search_fields[]`(`value` 는 검색 대상 값 `custom:{키}`, `label` 은 항목 이름).

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| number | integer | `82` | 목록에서의 순번 (페이지네이션 반영 행 번호 — HasRowNumber 파생) |
| uuid | string | `a26b99a4-5a47-4233-ba2e-41d2b7e9d2c9` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `설규산` | 사용자 이름 |
| nickname | string | `예준100` | 닉네임 |
| email | string | `gunho.choi@example.com` | 이메일 주소 |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: 영어) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (user.language.{code} 번역) |
| country | string | `FR` | 국가 코드 (ISO 3166-1 alpha-2) |
| country_flag | string | `🇫🇷` | 국가 코드의 국기 이모지 (country 값에서 파생) |
| country_name | string | `프랑스` | 국가 코드의 현지화 국가명 (country 값에서 파생) |
| status | string | `active` | 계정 상태 (active: 활성, inactive: 비활성, blocked: 차단, withdrawn: 탈퇴, dormant: 휴면) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (상태 Enum variant() 산물 — UI 배지용) |
| mobile | string | `010-1234-5678` | 휴대폰 번호 |
| roles | array | `[{"id":1,"identifier":"admin","name":"관리자"},{"id":892,"id…` | 사용자에게 부여된 역할 목록 (원소: id/identifier/name — 역할 관계 파생) |
| email_verified_at | string | `2026-08-04 16:57:08` | email verified 일시 |
| identity_verified_at | null | `null` | 최종 본인인증 성공 일시 (열 선택기의 「본인인증일」) |
| custom_fields | object | `{"job":"직장인"}` | 운영자가 「회원 목록 열」로 켠 추가 항목의 보기용 글자 (`항목 키: 글자`). 켠 항목이 없으면 이 키가 없다 |
| pending_required_fields | array | `[{"key":"job","label":"직업"}]` | 비어 있는 필수 항목 (`key`, `label`). 없으면 빈 배열. 「기존 회원에게도 입력 요구」를 켠 필수 항목이 대상이고, 필수 항목을 건너뛰고 만들어진 회원은 필수 항목 전부가 대상이다 |
| display_name | string\|null | `길동이` | 사이트 기본 영역에서 보이는 이름 (「보이는 이름」 열) |
| last_login_at | string | `2026-12-02 16:20:10` | last login 일시 |
| created_at | string | `2026-08-04` | 생성 일시 |
| is_owner | boolean | `false` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| ecommerce_grade | object | `{"id":1,"name":"일반","color":"#6B7280","locked":false}` | 이커머스 회원 등급 (`id`, `name`, `color` 배지 색, `locked` 등급 고정 여부). 등급 행이 없는 회원은 가입 등급. 등급 배정 열람 권한이 없으면 키가 없다 |
| social_providers | array | `[]` | 연결된 소셜 로그인 제공자 목록 (`key`, `label`, `brand`). 연결이 없으면 빈 배열, 회원 연결 열람 권한이 없으면 키가 없다 |
| sso_department | null | `null` | SSO 추가 속성의 부서. 값이 없으면 null, 회원 연결 열람 권한이 없으면 키가 없다 |
| sso_title | null | `null` | SSO 추가 속성의 직급. 값이 없으면 null, 회원 연결 열람 권한이 없으면 키가 없다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자 정보를 성공적으로 가져왔습니다.",
    "data": {
        "data": [
            {
                "number": 82,
                "uuid": "a26b99a4-5a47-4233-ba2e-41d2b7e9d2c9",
                "name": "설규산",
                "nickname": null,
                "email": "gunho.choi@example.com",
                "language": "ko",
                "language_label": "한국어",
                "country": null,
                "country_flag": null,
                "country_name": null,
                "status": "active",
                "status_label": "활성",
                "status_variant": "success",
                "mobile": null,
                "roles": [
                    {
                        "id": 1,
                        "identifier": "admin",
                        "name": "관리자"
                    },
                    {
                        "id": 892,
                        "identifier": "playwright_test_6a719b554d5f5",
                        "name": "Playwright 테스트 관리자"
                    }
                ],
                "email_verified_at": "2026-08-04 16:57:08",
                "last_login_at": null,
                "created_at": "2026-08-04",
                "is_owner": false,
                "abilities": {
                    "can_read": true,
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true,
                    "can_assign_roles": true
                }
            },
            {
                "number": 81,
                "uuid": "a26b999a-d541-4865-b170-da2eba823996",
                "name": "채하은",
                "nickname": null,
                "email": "eahn@example.com",
                "language": "ko",
                "language_label": "한국어",
                "country": null,
                "country_flag": null,
                "country_name": null,
                "status": "active",
                "status_label": "활성",
                "status_variant": "success",
                "mobile": null,
                "roles": [
                    {
                        "id": 1,
                        "identifier": "admin",
                        "name": "관리자"
                    },
                    {
                        "id": 891,
                        "identifier": "playwright_test_6a719b4eed13d",
                        "name": "Playwright 테스트 관리자"
                    }
                ],
                "email_verified_at": "2026-08-04 16:57:02",
                "last_login_at": null,
                "created_at": "2026-08-04",
                "is_owner": false,
                "abilities": {
                    "can_read": true,
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true,
                    "can_assign_roles": true
                }
            },
            "... (총 25건 중 2건 표시)"
        ],
        "statistics": {
            "total_users": 82,
            "users_this_week": 82,
            "users_this_month": 82,
            "users_today": 70,
            "active_users_this_week": 3,
            "periods": {
                "today": {"start_date": "2026-11-28", "end_date": "2026-11-28"},
                "week": {"start_date": "2026-11-23", "end_date": "2026-11-28"},
                "month": {"start_date": "2026-11-01", "end_date": "2026-11-28"}
            }
        },
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true,
            "can_assign_roles": true
        },
        "pagination": {
            "current_page": 1,
            "last_page": 4,
            "per_page": 25,
            "total": 82,
            "from": 1,
            "to": 25,
            "has_more_pages": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명**

관리자 사용자 관리 화면(`admin_user_list.g7.html`)의 목록을 제공합니다. `filters` 로 검색어 다중 검색(대상 7종, operator: like, eq, starts_with, ends_with — `contact` 는 휴대폰·전화 OR, `identifier` 는 숫자면 회원번호·UUID 면 고유ID 정확 일치, `admin_memo` 는 연산자와 무관하게 포함 검색, 「전체」는 이름·닉네임·이메일·휴대폰·전화 + 회원번호/고유ID 정확 일치이며 관리자 메모는 제외; LIKE 검색어의 `%`·`_` 는 글자 그대로 찾는다), 필터 12축(위 표), `date_filter`(all/week/month/custom)와 `start_date`/`end_date` 로 가입 기간 필터, `sort_by`/`sort_order` 로 정렬한다. 필터끼리는 AND, 다중선택 값끼리는 OR 이다. 날짜 경계는 시작일 0시 ~ 종료일 하루 끝까지다. 확장 필터(`ext_filters[]`)는 코어 조건을 다 건 뒤에 적용되어 결과를 더 좁히기만 한다. 응답은 `data.data[]`(항목별 순번 `number` + 요약 필드)와 `data.pagination`(페이지 정보)에 더해 `data.statistics`(통계)와 `data.abilities`(컬렉션 레벨 권한)를 함께 반환한다. 기본값은 `per_page=15`, `page=1`, `sort_by=created_at`, `sort_order=desc`, `date_filter=all` 이다.


### POST /api/admin/users
<!-- @generated:start:api.admin.users.store -->
- **라우트명**: `api.admin.users.store`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@store`
- **인증/권한**: `auth:sanctum` + `permission:core.users.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | string | 항목 설정에 따름 (기본값 예) | max 255 | 이름. 회원 항목이라 운영자가 환경설정 > 회원에서 사용과 필수를 정한다. 기본 설정은 사용, 필수다 |
| nickname | body | string | 항목 설정에 따름 (기본값 아니오) | max 50 | 닉네임. 닉네임 정책(중복 금지, 금지어)에 걸리면 422. 관리자 저장은 변경 주기의 제한을 받지 않는다 |
| custom_fields.{키} | body | 항목 유형에 따름 | 항목 설정에 따름 | 항목 설정에 따름 | 운영자가 추가한 회원 항목의 값. 범위가 관리자만 수정, 관리자만 열람인 항목도 받는다. 파일, 이미지 항목은 이 본문이 아니라 항목 파일 API 로 올린다. 폼 경로와 오류 키는 폼 항목 API 의 `fields[].name` 이다 |
| email | body | email | 예 | max 255 | 이메일 주소. 항목이 아닌 고정 칸이라 늘 필수다 |
| create_without_password | body | boolean | 아니오 | — | 비밀번호 없이 만들기(7.2.0 — 외부 인증 전용 회원). 참이면 `password` 를 보내면 422(`prohibited`), 회원은 `has_password=false` 로 만들어진다 |
| password | body | string | `create_without_password` 가 거짓이면 예 | 보안 설정의 작성 규칙 | 비밀번호 — 관리자가 정해 준 비밀번호라 재사용 검사를 하지 않고, 회원은 다음 로그인 때 바꿔야 한다 |
| password_expiry_policy | body | string | 아니오 | `inherit`, `apply`, `exempt` | 비밀번호 만료 개별 설정 (따름·적용·제외, 미지정 시 따름) |
| language | body | string | 아니오 | `ko`, `en` | 언어 코드 |
| country | body | string | 아니오 | min 2, max 2 | 국가 코드 (ISO 3166-1 alpha-2) |
| timezone | body | string | 아니오 | max 64 | 타임존 식별자 |
| status | body | string | 아니오 | `active`, `inactive`, `blocked`, `withdrawn`, `dormant` | 계정 상태 (미지정 시 active) |
| homepage | body | string | 아니오 | max 255 | 홈페이지 URL |
| mobile | body | string | 아니오 | max 20 | 휴대전화 번호 |
| phone | body | string | 아니오 | max 20 | 전화번호 |
| zipcode | body | string | 아니오 | max 10 | 우편번호 |
| address | body | string | 아니오 | max 255 | 기본 주소 |
| address_detail | body | string | 아니오 | max 255 | 상세 주소 |
| signature | body | string | 아니오 | max 1000 | 서명 |
| bio | body | string | 아니오 | max 5000 | 자기소개 |
| admin_memo | body | string | 아니오 | max 5000 | 관리자 전용 메모 (해당 사용자에 대한 내부 기록, 사용자에게 노출 안 됨) |
| roles | body | array | 아니오 | min 1 | 부여할 역할 객체 배열 `[{id}]` (role_ids 와 병용 시 role_ids 우선) |
| role_ids | body | array | 아니오 | min 1 | role 식별자 배열 |
| notify_post_complete | body | boolean | 아니오 | — | 게시글 작성 완료 알림 수신 여부 (게시판 모듈 알림 설정) |
| notify_post_reply | body | boolean | 아니오 | — | 내 게시글에 답글이 달릴 때 알림 수신 여부 |
| notify_comment | body | boolean | 아니오 | — | 내 게시글에 댓글이 달릴 때 알림 수신 여부 |
| notify_reply_comment | body | boolean | 아니오 | — | 내 댓글에 대댓글이 달릴 때 알림 수신 여부 |
| email_subscription | body | boolean | 아니오 | — | 광고성 이메일 수신 동의 여부 (marketing 플러그인 채널 동의, marketing_consents 테이블에 저장) |
| marketing_consent | body | boolean | 아니오 | — | 마케팅 정보 수신 전체 동의 마스터 키 (marketing 플러그인이 검증 규칙 주입, 상세는 user-consent-injection.md) |
| third_party_consent | body | boolean | 아니오 | — | 제3자 정보 제공 동의 여부 (marketing 플러그인 법적 동의 항목) |
| info_disclosure | body | boolean | 아니오 | — | 개인정보 이용 안내 동의 여부 (marketing 플러그인 법적 동의 항목) |

> 이름, 닉네임, 언어, 국가, 시간대, 연락처, 주소, 서명, 자기소개와 운영자 추가 항목은 회원 항목입니다. 받는 키와 필수 여부는 운영자의 회원 항목 설정에서 오고, 이 표의 필수 칸은 기본 설정 기준입니다. 지금 사이트가 받는 항목은 `GET /api/admin/users/form-fields` 가 알려 줍니다. 회원 항목을 그리는 관리자 화면은 항목 응답의 `fields_version` 을 이 요청에 싣습니다(회원 항목을 아는 화면이라는 표식이고, 버전을 대조하지 않아 409 를 내지 않습니다). 싣지 않은 요청은 회원 항목을 모르는 옛 관리자 화면(7.1.x 템플릿)으로 보고, 운영자 추가 항목과 확장이 선언한 항목의 필수 규칙을 값을 보냈을 때만 겁니다. 그렇게 필수 항목을 건너뛰고 만든 회원에게도 추가 정보 입력 대기 표시를 남기지 않습니다(빈 항목은 템플릿을 7.2.0 으로 올린 뒤 운영자가 채웁니다). 형식 규칙과 기본 항목 규칙은 그대로입니다(7.1.x 관리자 폼은 기본 항목을 모두 그렸습니다).
>
> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.create_validation_rules`).

**요청 예시**

```http
POST /api/admin/users HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": "예시 이름",
    "nickname": "예시 이름",
    "email": "user@example.com",
    "password": "Password123!",
    "language": "ko",
    "country": "KR",
    "timezone": "Asia/Seoul",
    "status": "active",
    "homepage": "https://example.com",
    "mobile": "010-1234-5678",
    "phone": "010-1234-5678",
    "zipcode": "06234",
    "address": "서울특별시 강남구 테헤란로 1",
    "address_detail": "서울특별시 강남구 테헤란로 1",
    "signature": "예시값",
    "bio": "예시 내용입니다.",
    "admin_memo": "예시값",
    "roles": [
        "예시값"
    ],
    "role_ids": [
        "예시값"
    ],
    "notify_post_complete": true,
    "notify_post_reply": true,
    "notify_comment": true,
    "notify_reply_comment": true,
    "email_subscription": true,
    "marketing_consent": true,
    "third_party_consent": true,
    "info_disclosure": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 사용자 — `UserResource::toArray()`, 관계 미로드이므로 modules/plugins/menus/roles/permissions/consents 키는 응답에 포함되지 않음)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `API 문서 샘플 사용자` | 사용자 이름 |
| nickname | string\|null | `null` | 닉네임 |
| email | string | `apidoc-sample-user@example.com` | 이메일 주소 |
| avatar | string\|null | `null` | 프로필 아바타 이미지 URL (미설정 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: English) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (`user.language.{code}` 번역) |
| country | string\|null | `KR` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 계정 상태 (UserStatus Enum: active/inactive/blocked/withdrawn/dormant) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (UserStatus::label()) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (UserStatus::variant() — UI 배지용) |
| is_admin | boolean | `false` | 관리자 역할 보유 여부 (User::isAdmin()) |
| homepage | string\|null | `null` | 홈페이지 URL |
| mobile | string\|null | `null` | 휴대폰 번호 |
| phone | string\|null | `null` | 전화번호 |
| zipcode | string\|null | `null` | 우편번호 |
| address | string\|null | `null` | 기본 주소 |
| address_detail | string\|null | `null` | 상세 주소 |
| signature | string\|null | `null` | 서명 |
| bio | string\|null | `null` | 자기소개 |
| last_login_at | string\|null | `null` | 마지막 로그인 일시 (신규 생성 시 null) |
| email_verified_at | string\|null | `null` | 이메일 인증 일시 (미인증 시 null) |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked` |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string\|null | `Asia/Seoul` | 사용자 시간대 |
| created_at | string | `2026-07-08 10:41:24` | 생성 일시 |
| updated_at | string | `2026-07-08 10:41:24` | 최종 수정 일시 |
| is_owner | boolean | `false` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can_delete":true,"can_assign_roles":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (슈퍼관리자 대상은 can_delete=false 강제) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "사용자가 성공적으로 생성되었습니다.",
    "data": {
        "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "name": "예시 이름",
        "nickname": null,
        "email": "user@example.com",
        "avatar": null,
        "language": "ko",
        "language_label": "한국어",
        "country": "KR",
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": false,
        "homepage": null,
        "mobile": "010-1234-5678",
        "phone": null,
        "zipcode": null,
        "address": null,
        "address_detail": null,
        "signature": null,
        "bio": null,
        "last_login_at": null,
        "email_verified_at": null,
        "timezone": "Asia/Seoul",
        "created_at": "2026-07-08 10:41:24",
        "updated_at": "2026-07-08 10:41:24",
        "is_owner": false,
        "abilities": {
            "can_read": true,
            "can_create": true,
            "can_update": true,
            "can_delete": true,
            "can_assign_roles": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.create`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 사용자 생성 중 예외 발생 (`user.create_failed`, `errors.error` 에 예외 메시지) |

<!-- @generated:end -->



**설명**

관리자가 새 사용자를 생성합니다. 고정 필수는 `email` 과 `password`(보안 설정의 작성 규칙, `password_confirmation` 확인 필수. `create_without_password` 를 켜면 받지 않는다)다. `name` 은 회원 항목이라 운영자의 항목 설정을 따르고 기본 설정이 필수다. 운영자가 이름의 필수를 풀거나 사용을 끄면 이름 없이 만들 수 있다. 역할은 `roles`(객체 배열 `[{id}]`) 또는 `role_ids`(id 배열) 중 하나로 지정하며 둘 다 보내면 `role_ids` 가 우선하고, 생략하거나 비워 보내면 기본 역할(`user`)이 배정된다. `language`(미지정 시 `ko`), `status`(미지정 시 `active`)와 연락처, 주소, 자기소개 같은 그 밖의 회원 항목도 항목 설정의 사용 여부와 필수 여부를 따른다. 운영자 추가 항목은 `custom_fields.{키}` 로 보내고, 파일 항목은 회원을 만든 뒤 항목 파일 API 로 올린다. 성공 시 201 과 함께 생성된 사용자를 `UserResource` 형태로 반환한다. `notify_*`/`marketing_consent`/`third_party_consent`/`info_disclosure`/`email_subscription` 파라미터는 확장(sirsoft-marketing)이 검증 규칙을 주입한 필드로, 상세는 해당 확장 문서를 참조한다.


### PATCH /api/admin/users/bulk-status
<!-- @generated:start:api.admin.users.bulk-status -->
- **라우트명**: `api.admin.users.bulk-status`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@bulkUpdateStatus`
- **인증/권한**: `auth:sanctum` + `permission:core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| status | body | string | 예 | — | 일괄 적용할 계정 상태 (UserStatus Enum 값: active/inactive/blocked/withdrawn/pending_verification/dormant) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.bulk_update_status_validation_rules`).

**요청 예시**

```http
PATCH /api/admin/users/bulk-status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "status": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (UserService::bulkUpdateStatus() 반환값)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| updated_count | integer | `3` | 실제로 상태가 변경된 사용자 수 (요청자 본인 제외 규칙 적용 후 갱신된 행 수) |
| failed_count | integer | `1` | 처리하지 못한 사용자 수 (탈퇴 전환에서 관리자·수퍼관리자 등 차단 대상이 섞인 경우). 탈퇴 외 상태 전환은 항상 `0` |
| failed_reasons | array\<string\> | `["관리자 계정은 탈퇴할 수 없습니다."]` | 처리하지 못한 사유 (중복 제거). 탈퇴 외 상태 전환은 항상 `[]` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": ":count명의 사용자 상태가 변경되었습니다.",
    "data": {
        "updated_count": 3,
        "failed_count": 0,
        "failed_reasons": []
    }
}
```

> `user.bulk_status_updated` 메시지는 `:count` 치환자를 갖지만 컨트롤러가 messageParams 를 넘기지 않으므로 응답 message 에는 치환되지 않은 원문이 그대로 담긴다. 실제 변경 건수는 `data.updated_count` 로 판단한다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — 예: 요청자 본인 UUID 포함 시 `ExcludeCurrentUser` 위반) |
| 500 | Internal Server Error | 일괄 변경 중 예외 발생 (`user.bulk_update_status_failed`) |

<!-- @generated:end -->



**설명**

여러 사용자의 계정 상태를 한 번에 변경합니다. `ids` 는 대상 사용자 UUID 배열이며, `status` 는 `active`/`inactive`/`blocked`/`withdrawn`/`pending_verification`/`dormant`(UserStatus Enum 값) 중 하나이다. `ExcludeCurrentUser` 규칙으로 요청자 본인은 대상에서 제외된다. 목록 화면의 다중 선택 후 일괄 상태 변경에 사용한다.

`status=withdrawn` 요청은 상태 컬럼만 바꾸지 않고 **건별로 정식 탈퇴 처리**를 수행한다 (익명화 + 연계 데이터 정리 + 탈퇴 훅). 회원이 직접 탈퇴한 경우와 결과가 같다. 관리자 역할을 가진 대상은 건너뛰고 `failed_count` 로 집계되며, 나머지 대상의 처리는 계속된다.

전건이 차단되어도 응답은 200 이다. 소비자는 `updated_count` 와 `failed_count` 를 함께 읽어 결과를 판정해야 한다 — 200 만 보고 성공으로 안내하면 아무 일도 일어나지 않은 요청이 처리된 것으로 표시된다. 사유는 `failed_reasons` 로 전달되므로 그대로 노출하면 된다.


### PATCH /api/admin/users/bulk-roles
<!-- @generated:start:api.admin.users.bulk-roles -->
- **라우트명**: `api.admin.users.bulk-roles`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@bulkUpdateRoles`
- **인증/권한**: `auth:sanctum` + `permission:core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| uuids | body | array\<string\> | 예 | min 1, max 500, 존재하는 회원 UUID | 역할을 더하거나 뺄 회원 |
| role_ids | body | array\<integer\> | 예 | min 1, 존재하는 역할 ID | 더하거나 뺄 역할 ID 목록 |
| mode | body | string | 예 | `add`, `remove` | 추가 또는 제거 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.bulk_update_roles_validation_rules`).

**요청 예시**

```http
PATCH /api/admin/users/bulk-roles HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "uuids": ["b89e33f8-0000-0000-0000-000000000001", "65fbba33-0000-0000-0000-000000000002"],
    "role_ids": [7],
    "mode": "add"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| updated_count | integer | `1` | 역할 구성이 실제로 바뀐 회원 수 (이미 같은 상태인 회원은 제외) |
| skipped_count | integer | `2` | 건너뛴 회원 수 |
| skipped | array | `[{"uuid":"…","reason":"grade"},{"uuid":"…","reason":"scope"}]` | 건너뛴 회원과 사유 — `grade`(최고관리자 등 등급 상한), `scope`(권한 범위 밖), `last_admin`(마지막 관리자인 본인에게서 관리자 역할 제거), `self_admin`(다른 관리자가 있어도 본인에게서 관리자 역할 제거), `last_role`(빼고 나면 역할이 하나도 남지 않는 회원) |
| unchanged_count | integer | `1` | 이미 원하는 상태라 바뀌지 않은 회원 수 (변경·제외 어디에도 들지 않는다 — 고른 회원 수 = 변경 + 제외 + 변경 없음) |
| unchanged | array | `[{"uuid":"…","reason":"already_assigned"}]` | 바뀌지 않은 회원과 사유 — `already_assigned`(추가할 역할을 이미 가짐), `not_assigned`(뺄 역할을 가지지 않음) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "1명의 역할을 변경했습니다. (제외 2명)",
    "data": {
        "updated_count": 1,
        "skipped_count": 2,
        "skipped": [
            { "uuid": "f672c40a-0000-0000-0000-000000000003", "reason": "grade" },
            { "uuid": "9d1d7a07-0000-0000-0000-000000000004", "reason": "scope" }
        ],
        "unchanged_count": 0,
        "unchanged": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.update`)이 없거나, 요청자가 가지지 않은 권한이 담긴 역할이 하나라도 섞인 경우 (`user.bulk_roles_ceiling`, 요청 전체 거부) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 일괄 변경 중 예외 발생 (`user.bulk_roles_failed`) |

<!-- @generated:end -->

**설명**

회원 목록의 선택 일괄 작업 「역할 추가」「역할 제거」. 일괄 상태 변경과 같은 두 축으로 판정한다 — ① 권한 상승 상한: 고른 역할 중 하나라도 요청자가 부여할 수 없으면 아무것도 바꾸지 않고 403, ② 대상 필터: 등급 가드(최고관리자) → 권한 범위(scope) 순으로 걸러진 회원은 `skipped` 에 사유와 함께 돌려준다. 제거 모드에서 이번 요청으로 관리자가 한 명도 남지 않게 되면 요청자 본인은 `last_admin` 으로, 다른 관리자가 남더라도 요청자 본인의 관리자 역할은 `self_admin` 으로 건너뛰고(스스로 관리자 화면에서 빠지지 않게), 빼고 나면 역할이 하나도 남지 않는 회원은 `last_role` 로 건너뛴다(회원 수정의 「역할을 하나 이상 선택」 규칙과 같다). 추가한 역할에는 `assigned_by`(요청자)·`assigned_at` 이 기록되고, 바뀐 회원마다 권한 캐시를 비우며 활동 로그 `user.bulk_roles` 를 남긴다. 요청 앞뒤로 `core.user.before_bulk_update_roles`·`core.user.after_bulk_update_roles` 가 발화한다. 같은 요청을 다시 보내도 행이 겹치지 않는다(`updated_count` 0). 제외가 있어도 응답은 200 이므로 `skipped_count` 를 함께 읽어야 한다.


### POST /api/admin/users/check-email
<!-- @generated:start:api.admin.users.check-email -->
- **라우트명**: `api.admin.users.check-email`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@checkEmail`
- **인증/권한**: `auth:sanctum` + `permission:core.users.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| email | body | email | 예 | max 255 | 이메일 주소 |
| exclude_user_id | body | uuid | 아니오 | — | exclude user 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.check_email_validation_rules`).

**요청 예시**

```http
POST /api/admin/users/check-email HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "email": "user@example.com",
    "exclude_user_id": "9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| available | boolean | `true` | 해당 이메일의 사용 가능 여부 (true: 사용 가능, false: 이미 사용 중). `exclude_user_id` 로 지정한 사용자가 소유한 이메일이면 true 로 판정 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용 가능한 이메일입니다.",
    "data": {
        "available": true
    }
}
```

> 이미 사용 중인 이메일이면 동일한 200 응답에 `message` 가 `이미 사용 중인 이메일입니다.` (`user.email_unavailable`), `data.available` 이 `false` 로 반환된다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — 이메일 형식/필수, exclude_user_id UUID 형식·존재 여부) |
| 500 | Internal Server Error | 중복 확인 중 예외 발생 (`user.email_check_failed`) |

<!-- @generated:end -->



**설명**

이메일 주소의 사용 가능 여부(중복 아님)를 확인합니다. `email` 은 필수, `exclude_user_id`(UUID)를 주면 해당 사용자를 중복 검사에서 제외한다 — 사용자 수정 화면에서 자기 자신의 이메일을 유지할 때 사용한다. 응답 `data.available` 이 true 면 사용 가능, false 면 이미 사용 중이다. 사용자 생성/수정 폼의 이메일 실시간 중복 확인에 쓰인다.


### PATCH /api/admin/users/me/language
<!-- @generated:start:api.admin.users.me.language -->
- **라우트명**: `api.admin.users.me.language`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@updateMyLanguage`
- **인증/권한**: `auth:sanctum`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| language | body | string | 예 | `ko`, `en`, `ja` | 언어 코드 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.update_language_validation_rules`).

**요청 예시**

```http
PATCH /api/admin/users/me/language HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "language": "ko"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a26219fc-94a0-4f63-9404-04c2a6ac99e4` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `최고관리자` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| nickname | string | `최고관리자` | 닉네임 |
| email | string | `admin@example.com` | 이메일 주소 |
| avatar | null | `null` | 아바타 이미지 URL (미등록 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: 영어) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (user.language.{code} 번역) |
| country | null | `null` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (상태 Enum variant() 산물 — UI 배지용) |
| is_admin | boolean | `true` | 관리자 역할 보유 여부 (User::isAdmin() — 역할 관계 기반 파생) |
| homepage | string | `https://example.com` | 홈페이지 URL |
| mobile | null | `null` | 휴대폰 번호 |
| phone | null | `null` | 전화번호 |
| zipcode | null | `null` | 우편번호 |
| address | null | `null` | 기본 주소 |
| address_detail | null | `null` | 상세 주소 |
| signature | null | `null` | 서명 |
| bio | null | `null` | 자기소개 |
| last_login_at | string | `2026-08-04 19:00:10` | last login 일시 |
| email_verified_at | string | `2026-07-30 23:37:44` | email verified 일시 |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked` |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string | `Asia/Seoul` | 사용자 시간대 (예: Asia/Seoul, UTC) |
| created_at | string | `2026-07-30 23:37:44` | 생성 일시 |
| updated_at | string | `2026-08-04 19:00:10` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "언어 설정이 성공적으로 변경되었습니다.",
    "data": {
        "uuid": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
        "name": "최고관리자",
        "nickname": "최고관리자",
        "email": "admin@example.com",
        "avatar": null,
        "language": "ko",
        "language_label": "한국어",
        "country": null,
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": true,
        "homepage": null,
        "mobile": null,
        "phone": null,
        "zipcode": null,
        "address": null,
        "address_detail": null,
        "signature": null,
        "bio": null,
        "last_login_at": "2026-08-04 19:00:10",
        "email_verified_at": "2026-07-30 23:37:44",
        "timezone": "Asia/Seoul",
        "created_at": "2026-07-30 23:37:44",
        "updated_at": "2026-08-04 19:00:10",
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_create": true,
            "can_update": true,
            "can_delete": false,
            "can_assign_roles": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명**

현재 로그인한 사용자 본인의 언어 설정을 변경합니다. 별도 권한 없이 `auth:sanctum` 인증만 요구하며(다른 사용자를 대상으로 하지 않음), `language` 는 `config('app.supported_locales')`(예: ko, en, fr, ja) 중 하나여야 한다. 성공 시 갱신된 사용자를 `UserResource` 로 반환하며, 관리자 UI 의 언어 전환에 사용한다.


### GET /api/admin/users/recent
<!-- @generated:start:api.admin.users.recent -->
- **라우트명**: `api.admin.users.recent`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@recent`
- **인증/권한**: `auth:sanctum` + `permission:core.users.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/admin/users/recent HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a26b99a4-5a47-4233-ba2e-41d2b7e9d2c9` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `설규산` | 사용자 이름 |
| nickname | string | `John92` | 닉네임 |
| display_name | string | `조주희` | 사이트 기본 영역에서 다른 회원에게 보이는 이름 (표시 이름 규칙으로 계산) |
| email | string | `gunho.choi@example.com` | 이메일 주소 |
| avatar | null | `null` | 프로필 아바타 이미지 URL (미설정 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: 영어) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (user.language.{code} 번역) |
| country | string | `GB` | 국가 코드 (ISO 3166-1 alpha-2) |
| country_name | string | `영국` | 국가 코드의 현지화 국가명 (country 값에서 파생) |
| status | string | `active` | 계정 상태 (active: 활성, inactive: 비활성, blocked: 차단, withdrawn: 탈퇴, dormant: 휴면) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (상태 Enum variant() 산물 — UI 배지용) |
| is_admin | boolean | `true` | 관리자 역할 보유 여부 (User::isAdmin() — 역할 관계 기반 파생) |
| homepage | null | `null` | 홈페이지 URL |
| mobile | string | `010-1234-5678` | 휴대폰 번호 |
| phone | null | `null` | 전화번호 |
| zipcode | null | `null` | 우편번호 |
| address | null | `null` | 기본 주소 |
| address_detail | null | `null` | 상세 주소 |
| signature | null | `null` | 서명 |
| bio | string | `커피와 코딩을 좋아합니다.` | 자기소개 |
| last_login_at | string | `2026-11-30 16:20:10` | last login 일시 |
| email_verified_at | string | `2026-08-04 16:57:08` | email verified 일시 |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked` |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string | `Asia/Seoul` | 사용자 시간대 (예: Asia/Seoul, UTC) |
| created_at | string | `2026-08-04 16:57:09` | 생성 일시 |
| updated_at | string | `2026-08-04 16:57:09` | 최종 수정 일시 |
| is_owner | boolean | `false` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자 정보를 성공적으로 가져왔습니다.",
    "data": [
        {
            "uuid": "a26b99a4-5a47-4233-ba2e-41d2b7e9d2c9",
            "name": "설규산",
            "nickname": null,
            "email": "gunho.choi@example.com",
            "avatar": null,
            "...": "(22개 키 생략, 총 27개)"
        },
        {
            "uuid": "a26b999a-d541-4865-b170-da2eba823996",
            "name": "채하은",
            "nickname": null,
            "email": "eahn@example.com",
            "avatar": null,
            "...": "(22개 키 생략, 총 27개)"
        },
        {
            "uuid": "a26b999a-d1c1-4157-a72f-0a1fc9f95c26",
            "name": "기종훈",
            "nickname": null,
            "email": "uno@example.com",
            "avatar": null,
            "...": "(22개 키 생략, 총 27개)"
        },
        {
            "uuid": "a26b999a-78a7-4565-a24f-9b9b49d3b47a",
            "name": "추나은",
            "nickname": null,
            "email": "jihoo.lee@example.org",
            "avatar": null,
            "...": "(22개 키 생략, 총 27개)"
        },
        {
            "uuid": "a26b999a-7521-4c6c-a03d-68eb72702c22",
            "name": "주영호",
            "nickname": null,
            "email": "doyoun93@example.net",
            "avatar": null,
            "...": "(22개 키 생략, 총 27개)"
        },
        "... (총 10건 중 5건 표시)"
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->


**설명**

최근 가입한 사용자 10명을 최신순으로 반환합니다. 파라미터는 없으며, `UserResource` 전체 필드(관계형 데이터는 미로드)를 담은 컬렉션을 반환한다. 관리자 대시보드의 최근 가입자 위젯이 소비한다.


### GET /api/admin/users/search
<!-- @generated:start:api.admin.users.search -->
- **라우트명**: `api.admin.users.search`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@search`
- **인증/권한**: `auth:sanctum` + `permission:core.users.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| keyword | query | string | 아니오 | max 255 | 검색 키워드 (부분 일치) |
| uuid | query | uuid | 아니오 | — | 특정 사용자 UUID 로 단건 조회 (지정 시 keyword 무시하고 해당 UUID 사용자만 반환) |
| exclude_withdrawn | query | boolean | 아니오 | `1`·`0`·`true`·`false` | 키워드 검색에서 탈퇴 회원(`withdrawn_at` 있음 또는 상태 `withdrawn`)을 뺀다. 차단·비활성·휴면 회원은 빼지 않는다. uuid 단건 조회에는 적용하지 않는다 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.search_validation_rules`).

**`exclude_withdrawn` 을 실어야 하는 자리** — 회원을 「고르는」 창. 관리자 알림 문안 편집 창(코어 환경설정·게시판·이커머스·GDPR·수출입은행 플러그인)의
「특정 회원」 수신자 검색이 이 값을 싣는다(7.1.1). 탈퇴 회원은 연락처가 익명화되고 바깥 채널 발송이 막혀 수신자로 골라도
받지 못한다. 반대로 활동 로그·주문·쿠폰·배송지 목록의 「회원」 필터처럼 **기록을 찾는** 자리는 싣지 않는다 — 탈퇴 회원의
기록도 찾아야 하기 때문이다(기본값은 종전처럼 탈퇴 회원 포함).

**응답 메타 — `meta.keyword`**

응답은 `data` 와 나란히 **그 목록을 만든 키워드**를 싣습니다. `uuid`·`id` 로 한 건을 집은
조회는 키워드가 없어 `null` 입니다(빈 문자열로 내려보내면 「검색어가 비었을 때」와 구분되지
않습니다).

| 필드 | 타입 | 예시 | 용도 |
| --- | --- | --- | --- |
| meta.keyword | string\|null | `MEAS599T-S2` | 이 목록을 만든 검색어. uuid·id 조회는 `null` |

화면의 회원 자동완성이 **「지금 그리는 목록이 지금 입력값의 것인가」를 판정하는 유일한
근거**입니다. 자동완성은 글자마다 요청을 내고 응답의 도착 순서는 보장되지 않는데, 화면이
응답 도착 시점의 입력칸을 다시 읽어 도장을 찍으면 한 글자가 부른 가장 큰 응답(전체 회원)이
가장 늦게 와서 현재 키워드의 것으로 둔갑합니다 — 2026-09-22 실측에서 `MEAS599T-S2` 를 친
관리자 마일리지 수동 지급 모달에 전체 회원 83행이 떴고, 그 목록에서 고르면 **엉뚱한 회원에게
돈이 지급됩니다**.

**요청 예시**

```http
GET /api/admin/users/search?keyword=%EC%98%88%EC%8B%9C%EA%B0%92&uuid=9f8b2c1a-4d3e-4a2b-8c1d-0e1f2a3b4c5d HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data[]` 배열 항목의 필드 (페이지네이션 없는 단순 컬렉션 — `UserResource::collection()`, 관계 미로드이므로 modules/plugins/menus/roles/permissions/consents 키는 포함되지 않음). 일치하는 사용자가 없으면 `data` 는 빈 배열._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `API 문서 샘플 사용자` | 사용자 이름 |
| nickname | string\|null | `null` | 닉네임 |
| email | string | `apidoc-sample-user@example.com` | 이메일 주소 |
| avatar | string\|null | `null` | 프로필 아바타 이미지 URL (미설정 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: English) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (`user.language.{code}` 번역) |
| country | string\|null | `KR` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 계정 상태 (UserStatus Enum: active/inactive/blocked/withdrawn/dormant) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (UserStatus::label()) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (UserStatus::variant() — UI 배지용) |
| is_admin | boolean | `true` | 관리자 역할 보유 여부 (User::isAdmin()) |
| homepage | string\|null | `null` | 홈페이지 URL |
| mobile | string\|null | `null` | 휴대폰 번호 |
| phone | string\|null | `null` | 전화번호 |
| zipcode | string\|null | `null` | 우편번호 |
| address | string\|null | `null` | 기본 주소 |
| address_detail | string\|null | `null` | 상세 주소 |
| signature | string\|null | `null` | 서명 |
| bio | string\|null | `null` | 자기소개 |
| last_login_at | string\|null | `2026-07-07 10:41:24` | 마지막 로그인 일시 (미로그인 시 null) |
| email_verified_at | string\|null | `2026-07-08 10:41:24` | 이메일 인증 일시 (미인증 시 null) |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked` |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string\|null | `Asia/Seoul` | 사용자 시간대 |
| created_at | string | `2026-07-08 10:41:24` | 생성 일시 |
| updated_at | string | `2026-07-08 10:41:24` | 최종 수정 일시 |
| is_owner | boolean | `false` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can_delete":true,"can_assign_roles":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자 검색을 성공적으로 완료했습니다.",
    "data": [
        {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "nickname": null,
            "email": "apidoc-sample-user@example.com",
            "avatar": null,
            "language": "ko",
            "language_label": "한국어",
            "country": "KR",
            "status": "active",
            "status_label": "활성",
            "status_variant": "success",
            "is_admin": true,
            "homepage": null,
            "mobile": null,
            "phone": null,
            "zipcode": null,
            "address": null,
            "address_detail": null,
            "signature": null,
            "bio": null,
            "last_login_at": "2026-07-07 10:41:24",
            "email_verified_at": "2026-07-08 10:41:24",
            "timezone": "Asia/Seoul",
            "created_at": "2026-07-08 10:41:24",
            "updated_at": "2026-07-08 10:41:24",
            "is_owner": true,
            "abilities": {
                "can_read": true,
                "can_create": true,
                "can_update": true,
                "can_delete": true,
                "can_assign_roles": true
            }
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — `keyword`/`uuid` 를 모두 생략한 경우 포함) |
| 500 | Internal Server Error | 검색 중 예외 발생 (`user.search_failed`) |

<!-- @generated:end -->



**설명**

사용자를 검색해 `UserResource` 컬렉션으로 반환합니다. `uuid` 를 주면 해당 UUID 의 단일 사용자(존재 시 1건, 없으면 빈 배열)를, 없으면 `keyword` 로 이름·닉네임·이메일을 부분 일치 검색한다(`keyword` 와 `uuid` 중 하나는 필수). 알림 템플릿 수신자 지정이나 활동 로그 필터의 사용자 선택 UI 에서 사용한다.


### GET /api/admin/users/statistics
<!-- @generated:start:api.admin.users.statistics -->
- **라우트명**: `api.admin.users.statistics`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@statistics`
- **인증/권한**: `auth:sanctum` + `permission:core.users.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/admin/users/statistics HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| total_users | integer | `82` | 전체 사용자 수 (통계 객체는 count/추이 포함) |
| users_this_week | integer | `82` | 이번 주 신규 가입자 수 — 사이트 표준시 이번 주 월요일 0시부터 |
| users_this_month | integer | `82` | 이번 달 신규 가입자 수 — 사이트 표준시 이번 달 1일 0시부터 |
| users_today | integer | `70` | 오늘 신규 가입자 수 (보는 사람의 시간대로 오늘) |
| active_users_this_week | integer | `3` | 이번 주 활동(로그인) 사용자 수 — 사이트 표준시 이번 주 월요일 0시부터 |
| periods | object | `{"today":{"start_date":"2026-11-28","end_date":"2026-11-28"},…}` | 위 수가 가리키는 기간을 회원 목록 필터 값(Y-m-d)으로 — `today`(보는 사람의 오늘)·`week`(사이트 표준시 이번 주 월요일 ~ 오늘)·`month`(이번 달 1일 ~ 오늘). 화면 요약 칸을 누르면 이 값으로 `start_date`/`end_date`·`last_login_start`/`last_login_end` 를 건다 |
| language_distribution | object | `{"ko":82}` | 언어별 사용자 분포 (언어 코드 => 사용자 수) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자 통계를 성공적으로 가져왔습니다.",
    "data": {
        "total_users": 82,
        "users_this_week": 82,
        "users_this_month": 82,
        "users_today": 70,
        "active_users_this_week": 3,
        "periods": {
            "today": {"start_date": "2026-11-28", "end_date": "2026-11-28"},
            "week": {"start_date": "2026-11-23", "end_date": "2026-11-28"},
            "month": {"start_date": "2026-11-01", "end_date": "2026-11-28"}
        },
        "language_distribution": {
            "ko": 82
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명** 관리자 대시보드의 사용자 통계 위젯이 소비하는 집계 API. 캐시 없이 실시간 집계.


### DELETE /api/admin/users/{user}
<!-- @generated:start:api.admin.users.destroy -->
- **라우트명**: `api.admin.users.destroy`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:core.users.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | — | 대상 user의 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.delete_validation_rules`).

**요청 예시**

```http
DELETE /api/admin/users/{user} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — `data` 는 `null`)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자가 성공적으로 삭제되었습니다.",
    "data": null
}
```

> 슈퍼 관리자 계정을 대상으로 하면 삭제되지 않고 `422`(`exceptions.cannot_delete_super_admin`)로 거부된다. 삭제는 CASCADE 에 의존하지 않고 연관 데이터를 명시적으로 정리한 뒤 수행되며, 정리 단계에서 실패하면 `422` 와 함께 `errors.general[0]` 에 상세 사유가 담긴다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.delete`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명**

지정한 사용자(경로 파라미터는 UUID 로 바인딩)를 삭제합니다. 슈퍼관리자 계정은 삭제할 수 없으며 시도 시 422(`exceptions.cannot_delete_super_admin`)를 반환한다. 그 외 삭제 실패 시에는 실패 상세 사유가 담긴 422 를, 나머지 오류는 500 을 반환한다. 삭제는 Service 계층에서 관련 데이터 정리와 훅을 거쳐 처리된다.

삭제는 원자적으로 처리된다 — 역할 연결 해제·약관 동의 이력 삭제·토큰 삭제·계정 삭제가 하나의 트랜잭션이며, 마지막 삭제가 외래키 제약 등으로 실패하면 앞 단계도 전부 취소된다(연결만 끊긴 활성 계정이 남지 않는다). 아바타 파일 삭제는 커밋 후에 수행된다.

**본인 삭제(7.1.0)** 요청한 운영자 본인 계정은 관리자 화면에서 삭제할 수 없다 — 422(`exceptions.cannot_delete_self`). 탈퇴는 마이페이지 경로로만 한다. 목록·상세 응답의 본인 행 `abilities.can_delete` 도 false 다.

### GET /api/admin/users/{user}
<!-- @generated:start:api.admin.users.show -->
- **라우트명**: `api.admin.users.show`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@show`
- **인증/권한**: `auth:sanctum` + `permission:core.users.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | — | 대상 user의 식별자 |

**요청 예시**

```http
GET /api/admin/users/{user} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a26219fc-94a0-4f63-9404-04c2a6ac99e4` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `최고관리자` | 사용자 이름 |
| nickname | string | `최고관리자` | 닉네임 |
| display_name | string\|null | `길동이` | 다른 회원에게 보이는 이름(사이트 기본 영역). `name`, `nickname` 은 원본 그대로이고 이 값이 더해진다 |
| display_name_kind | string\|null | `nickname` | 회원이 고른 표시 이름 종류. 고르지 않았으면 null (회원 기본 종류로 보인다) |
| can_choose_display_name | boolean | `true` | 표시 이름 종류를 직접 고를 수 있는지 (권한 `core.profile.display_name.choose` 가 있고 운영자가 허용한 종류가 둘 이상) |
| profile_public | boolean | `true` | 회원이 고른 프로필 공개 여부(7.2.2). false 면 다른 사람에게 공개 프로필과 작성 글 모아보기가 가려진다. 관리자 회원 상세에서는 읽기 전용이다 |
| profile_public_next_changeable_at | string\|null | `null` | 공개 여부를 다시 바꿀 수 있는 시각(ISO 8601). 재변경 기간(환경설정 > 회원 > 프로필 공개) 안이면 그 시각, 지금 바꿀 수 있으면 null |
| can_upload_avatar | boolean | `true` | 프로필 이미지를 올릴 수 있는지 (역할 권한 `core.profile.avatar.upload`, 7.2.2). false 여도 지우기는 된다 |
| email | string | `admin@example.com` | 이메일 주소 |
| avatar | null | `null` | 프로필 아바타 이미지 URL (미설정 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: 영어) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (user.language.{code} 번역) |
| country | null | `null` | 국가 코드 (ISO 3166-1 alpha-2) |
| country_name | string | `대한민국` | 국가 코드의 현지화 국가명 (country 값에서 파생, 없으면 null) |
| status | string | `active` | 계정 상태 (active: 활성, inactive: 비활성, blocked: 차단, withdrawn: 탈퇴, dormant: 휴면) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (상태 Enum variant() 산물 — UI 배지용) |
| is_admin | boolean | `true` | 관리자 역할 보유 여부 (User::isAdmin() — 역할 관계 기반 파생) |
| homepage | string | `https://example.com` | 홈페이지 URL |
| mobile | null | `null` | 휴대폰 번호 |
| phone | null | `null` | 전화번호 |
| zipcode | null | `null` | 우편번호 |
| address | null | `null` | 기본 주소 |
| address_detail | null | `null` | 상세 주소 |
| signature | null | `null` | 서명 |
| bio | null | `null` | 자기소개 |
| last_login_at | string | `2026-08-04 19:00:10` | last login 일시 |
| email_verified_at | string | `2026-07-30 23:37:44` | email verified 일시 |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked`. 상세 응답에만 싣는다 — 관리자 회원 목록 행에는 없다(행마다 필터를 부르지 않게) |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string | `Asia/Seoul` | 사용자 시간대 (예: Asia/Seoul, UTC) |
| modules_count | integer | `0` | modules 개수 (집계) |
| plugins_count | integer | `0` | plugins 개수 (집계) |
| menus_count | integer | `0` | menus 개수 (집계) |
| modules | array | `[]` | 이 사용자가 접근 권한을 가진 모듈 목록 (역할 경유 권한 관계 파생) |
| plugins | array | `[]` | 이 사용자가 접근 권한을 가진 플러그인 목록 (역할 경유 권한 관계 파생) |
| menus | array | `[]` | 이 사용자가 접근 가능한 관리자 메뉴 목록 (원소: id/title/url — 역할 경유 메뉴 관계 파생) |
| roles | array | `[{"id":1,"identifier":"admin","name":"관리자"}]` | 사용자에게 부여된 역할 목록 (원소: id/identifier/name — 역할 관계 파생) |
| permissions | array | `[]` | 연결된 권한 목록 (id/identifier/name — 역할 경유 권한 관계 파생) |
| consents | array | `[]` | 사용자가 동의한 약관 동의 레코드 목록 (약관 관계 파생) |
| terms_consent | null | `null` | 이용약관 동의 정보 (동의 시각 등, 미동의 시 null) |
| privacy_consent | null | `null` | 개인정보 처리방침 동의 정보 (동의 시각 등, 미동의 시 null) |
| created_at | string | `2026-07-30 23:37:44` | 생성 일시 |
| updated_at | string | `2026-08-04 19:00:10` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| admin_memo | null | `null` | 관리자 메모 |
| ip_address | null | `null` | 마지막 접속 IP 주소 |
| withdrawn_at | null | `null` | withdrawn 일시 |
| blocked_at | null | `null` | blocked 일시 |
| dormant_at | null | `null` | 휴면 전환 일시 (해제 시 NULL. 관리자 전용 필드) |
| notifications_summary | object | `{"total":6,"unread":0}` | 회원 알림함 요약 (`total` 전체 알림 수, `unread` 읽지 않은 수) — 회원 상세 「알림함」 탭이 읽는다. 상세 응답에만 실린다 |
| failed_login_attempts | integer | `0` | 연속 로그인 실패 횟수 |
| locked_permanently | boolean | `false` | 영구 잠금 여부. true 면 `locked_until` 과 무관하게 잠금이 유지되며, 해제는 성공 로그인 또는 관리자의 잠금 해제로만 이뤄진다 (잠금 시간 설정이 `0`= 무기한일 때 세워진다) |
| locked_until | null | `null` | 계정 잠금 해제 시각 (NULL = 잠금 없음) |
| is_locked | boolean | `false` | locked 여부 |
| password_expiry_policy | string | `inherit` | 비밀번호 만료 개별 설정 (`inherit` 따름 · `apply` 적용 · `exempt` 제외) |
| password_status | object | `{"applies":true, …}` | 비밀번호 상태 — 상세 응답에만 실린다(목록은 회원마다 역할 판정이 들어 제외) |
| password_status.has_password | boolean | `true` | 비밀번호가 있는지 — false 면 만료 정책 대상이 아니고 나머지 만료 값은 비어 있다 |
| password_status.can_set | boolean | `true` | 이 화면을 보는 관리자가 이 회원의 비밀번호를 정할 수 있는지 — 비밀번호 인증 정책(남의 회원은 `admin_set_password`, 자기 계정은 `set_password`)이 막으면 false. 저장 403 `auth.password_auth_disabled` 와 같은 판정 (7.2.0) |
| password_status.set_blocked_message | string\|null | `null` | `can_set` 이 false 일 때 보일 안내 문구 — 저장 403 의 문구와 같다 (7.2.0) |
| password_status.changed_at | string\|null | `2026-07-01 10:20:00` | 마지막 변경 일시 (사용자 시간대) |
| password_status.expires_at | string\|null | `2026-09-29 10:20:00` | 만료 예정 일시 (적용되지 않으면 null) |
| password_status.expired | boolean | `false` | 만료됐는지 |
| password_status.applies | boolean | `true` | 만료가 이 회원에게 적용되는지 (회원 개별 > 역할 > 사이트 범위 판정) |
| password_status.policy | string | `inherit` | 회원 개별 설정 |
| password_status.change_required | boolean | `false` | 다음 로그인 때 비밀번호를 바꿔야 하는지 (관리자가 정해 준 비밀번호) |
| password_status.postponed_until | string\|null | `null` | '다음에 변경' 연기 종료 일시 (연기 중일 때만) |
| password_status.days_left | integer\|null | `3` | 만료까지 남은 날수 (적용되지 않으면 null) |
| search_history | object | `{"enabled":true, …}` | 최근 검색어 — 상세 응답에만 실린다(목록은 회원마다 범위 조회가 들어 제외, 코어 7.1.5) |
| search_history.enabled | boolean | `true` | 사이트가 최근 검색어 기능을 쓰는지 (`privacy.search_history_enabled`). 꺼도 저장된 검색어는 아래에 실린다 |
| search_history.auto_save | boolean | `true` | 회원의 검색어 자동 저장 여부 (꺼도 저장된 검색어는 지우지 않는다) |
| search_history.scopes | object | `{"core.site": {…}}` | 범위 id → 그 범위의 검색어. **지금 선언된 범위만**(코어 `core.site` + 활성 모듈·플러그인 선언). 확장을 끄면 그 범위는 빠진다(행은 남음). 코어 화면은 `core.site`, 확장 탭은 자기 범위를 키로 꺼내 그린다 |
| search_history.scopes.*.owner | string | `core` | 범위 소유자 (`core` · `module:{id}` · `plugin:{id}`) |
| search_history.scopes.*.label | string | `통합 검색` | 범위 이름 (지금 언어) |
| search_history.scopes.*.items | array | `[{"keyword":"등산화","searched_at":"2026-11-04 19:00:00"}]` | 검색어와 마지막 검색 일시(사용자 시간대), 최신순, 범위마다 최대 50건 |
| notify_post_complete | boolean | `false` | 게시글 작성 완료 알림 수신 여부 (게시판 모듈 알림 설정) |
| notify_post_reply | boolean | `false` | 내 게시글 답글 알림 수신 여부 |
| notify_comment | boolean | `false` | 내 게시글 댓글 알림 수신 여부 |
| notify_reply_comment | boolean | `false` | 내 댓글 대댓글 알림 수신 여부 |
| email_subscription | boolean | `false` | 광고성 이메일 수신 동의 여부 (marketing 플러그인 채널 동의) |
| email_subscription_at | null | `null` | email subscription 일시 |
| marketing_consent | boolean | `false` | 마케팅 정보 수신 전체 동의 여부 (marketing 플러그인 마스터 키, 미동의 시 false) |
| marketing_consent_at | null | `null` | marketing consent 일시 |
| third_party_consent | boolean | `false` | 제3자 정보 제공 동의 여부 (marketing 플러그인 법적 동의 항목) |
| third_party_consent_at | null | `null` | third party consent 일시 |
| info_disclosure | boolean | `false` | 개인정보 이용 안내 동의 여부 (marketing 플러그인 법적 동의 항목) |
| info_disclosure_at | null | `null` | info disclosure 일시 |
| marketing_consent_enabled | boolean | `true` | 마케팅 동의 UI 노출 여부 (marketing 플러그인 활성화 플래그, 기본 true) |
| marketing_consent_terms_slug | string | `marketing-terms` | 마케팅 약관 slug (연결된 약관 페이지 식별자, 미설정 시 null) |
| marketing_consent_terms_slug_set | boolean | `true` | 마케팅 약관 연결 존재 여부 (프론트 약관 링크 표시 판정용) |
| third_party_consent_enabled | boolean | `true` | 제3자 제공 동의 항목 노출 여부 (marketing 플러그인 활성화 플래그) |
| third_party_consent_terms_slug | null | `null` | 제3자 제공 약관 slug (미설정 시 null) |
| third_party_consent_terms_slug_set | boolean | `false` | 제3자 제공 약관 연결 존재 여부 |
| info_disclosure_enabled | boolean | `true` | 정보 이용 안내 동의 항목 노출 여부 (marketing 플러그인 활성화 플래그) |
| info_disclosure_terms_slug | null | `null` | 정보 이용 안내 약관 slug (미설정 시 null) |
| info_disclosure_terms_slug_set | boolean | `false` | 정보 이용 안내 약관 연결 존재 여부 |
| email_subscription_enabled | boolean | `true` | 이메일 수신 채널 노출 여부 (marketing 플러그인 활성화 플래그) |
| email_subscription_terms_slug | null | `null` | 이메일 수신 약관 slug (미설정 시 null) |
| email_subscription_terms_slug_set | boolean | `false` | 이메일 수신 약관 연결 존재 여부 |
| ecommerce_member_grade | object | `{"id":1,"name":"일반","color":"#6B7280"}` | 이커머스 현재 회원 등급 (`id`, `name`, `color` 배지 색). 등급이 없으면 null, 등급 배정 열람 권한이 없으면 키가 없다 (sirsoft-ecommerce 모듈 주입) |
| ecommerce_data | object | `{"wishlist_count":0,"cart_count":20,"address_count":0,"in…` | 쇼핑 데이터 요약 — 찜·장바구니·배송지·상품문의 건수(`wishlist_count`, `cart_count`, `address_count`, `inquiry_count`, `inquiry_pending_count`)와 배송지 앞 몇 건(`addresses`). 집계가 실패하면 0·빈 배열 (sirsoft-ecommerce 모듈 주입, 관리자 응답에만) |
| channels | array | `[{"key":"email_subscription","label":"광고성 이메일 수신","enable…` | 관리자 정의 전체 마케팅 채널 목록 (원소: key/label/enabled/terms_slug — marketing 플러그인 주입, iteration 렌더링용) |
| ecommerce_currency_can_manage | boolean | `true` | 보는 관리자가 이 회원의 결제 통화를 바꿀 수 있는지 (`sirsoft-ecommerce.user-currency.manage` 권한 — false 면 결제 통화 칸을 잠근다) |
| consent_histories | array | `[]` | 사용자 동의 변경 이력 (원소: channel_key/action/source/created_at — marketing 플러그인 주입) |
| ecommerce_mileage | object | `{"enabled":false}` | 이커머스 마일리지 정보 (enabled 및 잔액 등 — sirsoft-ecommerce 모듈 주입) |
| ecommerce_shipping_country_can_manage | boolean | `true` | 보는 관리자가 이 회원의 배송 국가를 바꿀 수 있는지 (`sirsoft-ecommerce.user-shipping-country.manage` 권한) |
| board_scraps | object | `{"count":1,"latest_scrapped_at":"12-17"}` | 게시판 스크랩 요약 (`count` 건수, `latest_scrapped_at` 최근 스크랩 시각 — 게시판 날짜 표시 형식, 없으면 null). 스크랩 조회 권한이 없으면 키가 없다 (sirsoft-board 모듈 주입, 관리자 응답에만) |
| board_reactions | object | `{"count":6,"post_count":5,"comment_count":1,"latest_react…` | 게시판 반응 요약 (`count` 전체, `post_count` 게시글, `comment_count` 댓글, `latest_reacted_at` 최근 반응 시각 — 없으면 null). 반응 조회 권한이 없으면 키가 없다 (sirsoft-board 모듈 주입, 관리자 응답에만) |
| totp_enrollment | object | `{"enrolled":false,"enrolled_at":null}` | 인증 앱(TOTP) 등록 여부 (`enrolled` 확인 코드까지 마친 등록이 있는지, `enrolled_at` 등록 확인 시각 — 미등록이면 null). 해제 권한(`sirsoft-totp.credentials.delete`)을 가진 관리자에게만 실린다 (sirsoft-totp 플러그인 주입) |
| social_providers | array | `[]` | 연결된 소셜 로그인 제공자 목록 (`key`, `label`, `brand`). 연결이 없으면 빈 배열 (sirsoft-social_login 플러그인 주입) |
| sso | object | `{"accounts":[],"attributes":[],"mapped_roles":[]}` | 회원 상세 「SSO」 탭 데이터 — 연결된 IdP 계정(`accounts`), IdP 추가 속성(`attributes`), 매핑으로 붙은 역할 식별자(`mapped_roles`). 회원 연결 열람 권한(`sirsoft-sso.accounts.view`)이 없으면 키가 없다 (sirsoft-sso 플러그인 주입) |
| ecommerce_preferred_currency | string | `KRW` | 선호 결제 통화 (sirsoft-ecommerce 모듈 주입, 미설정 시 null) |
| ecommerce_preferred_shipping_country | null | `null` | 선호 배송 국가 코드 (sirsoft-ecommerce 모듈 주입, 미설정 시 null) |
| locked_reasons | object | `{}` | 잠긴 칸마다의 잠금 사유 (`칸 이름: 사유` — 예: 회사 계정 연동 `sso`, 본인인증 `identity`, 사유가 없으면 `locked`). 잠긴 칸이 없으면 빈 값 |
| ecommerce_preferred_shipping_country_name | null | `null` | 선호 배송 국가명 (배송 국가 코드에서 파생, sirsoft-ecommerce 모듈 주입) |
| custom_fields | object | `{"{항목 키}":"값"}` | 운영자 추가 항목의 값 맵 (`항목 키: 값` — 관리자만 열람 항목 포함, 요청 키 `custom_fields.{키}` 와 같은 모양). 추가 항목이 없으면 빈 배열 `[]` 로 온다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자 정보를 성공적으로 가져왔습니다.",
    "data": {
        "uuid": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
        "name": "최고관리자",
        "nickname": "최고관리자",
        "email": "admin@example.com",
        "avatar": null,
        "language": "ko",
        "language_label": "한국어",
        "country": null,
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": true,
        "homepage": null,
        "mobile": null,
        "phone": null,
        "zipcode": null,
        "address": null,
        "address_detail": null,
        "signature": null,
        "bio": null,
        "last_login_at": "2026-08-04 19:00:10",
        "email_verified_at": "2026-07-30 23:37:44",
        "timezone": "Asia/Seoul",
        "modules_count": 0,
        "plugins_count": 0,
        "menus_count": 0,
        "modules": [],
        "plugins": [],
        "menus": [],
        "roles": [
            {
                "id": 1,
                "identifier": "admin",
                "name": "관리자"
            }
        ],
        "permissions": [],
        "consents": [],
        "terms_consent": null,
        "privacy_consent": null,
        "created_at": "2026-07-30 23:37:44",
        "updated_at": "2026-08-04 19:00:10",
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_create": true,
            "can_update": true,
            "can_delete": false,
            "can_assign_roles": true
        },
        "admin_memo": null,
        "ip_address": null,
        "withdrawn_at": null,
        "blocked_at": null,
        "failed_login_attempts": 0,
        "locked_permanently": false,
        "locked_until": null,
        "is_locked": false,
        "notify_post_complete": false,
        "notify_post_reply": false,
        "notify_comment": false,
        "notify_reply_comment": false,
        "email_subscription": false,
        "email_subscription_at": null,
        "marketing_consent": false,
        "marketing_consent_at": null,
        "third_party_consent": false,
        "third_party_consent_at": null,
        "info_disclosure": false,
        "info_disclosure_at": null,
        "marketing_consent_enabled": true,
        "marketing_consent_terms_slug": "marketing-terms",
        "marketing_consent_terms_slug_set": true,
        "third_party_consent_enabled": true,
        "third_party_consent_terms_slug": null,
        "third_party_consent_terms_slug_set": false,
        "info_disclosure_enabled": true,
        "info_disclosure_terms_slug": null,
        "info_disclosure_terms_slug_set": false,
        "email_subscription_enabled": true,
        "email_subscription_terms_slug": null,
        "email_subscription_terms_slug_set": false,
        "channels": [
            {
                "key": "email_subscription",
                "label": "광고성 이메일 수신",
                "enabled": true,
                "terms_slug": null,
                "terms_slug_set": false
            }
        ],
        "consent_histories": [],
        "ecommerce_mileage": {
            "enabled": false
        },
        "ecommerce_preferred_currency": null,
        "ecommerce_preferred_shipping_country": null,
        "ecommerce_preferred_shipping_country_name": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명**

특정 사용자의 상세 정보를 조회합니다(경로 파라미터는 UUID 로 바인딩). `withAdminInfo()` 를 통해 기본 필드에 더해 관리자 전용 필드(admin_memo, ip_address, withdrawn_at, blocked_at)와 관계형 데이터(modules, plugins, menus, roles, permissions, consents 및 개수 필드)를 함께 반환한다. `core.user.filter_resource_data` 필터로 확장이 자신의 필드(sirsoft-marketing 의 알림/동의 설정, sirsoft-ecommerce 의 마일리지/선호 통화·배송국 등)를 병합한다. 관리자 사용자 상세/수정 화면(`admin_user_detail.g7.html`/`admin_user_form.g7.html`)이 소비한다.


### PUT /api/admin/users/{user}
<!-- @generated:start:api.admin.users.update -->
- **라우트명**: `api.admin.users.update`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@update`
- **인증/권한**: `auth:sanctum` + `permission:core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | — | 대상 user의 식별자 |
| name | body | string | 항목 설정에 따름 (기본값 예) | max 255 | 이름. 회원 항목이라 운영자가 환경설정 > 회원에서 사용과 필수를 정한다. 기본 설정은 사용, 필수다 |
| nickname | body | string | 항목 설정에 따름 (기본값 아니오) | max 50 | 닉네임. 닉네임 정책(중복 금지, 금지어)에 걸리면 422. 관리자 저장은 변경 주기의 제한을 받지 않는다 |
| custom_fields.{키} | body | 항목 유형에 따름 | 항목 설정에 따름 | 항목 설정에 따름 | 운영자가 추가한 회원 항목의 값. 범위가 관리자만 수정, 관리자만 열람인 항목도 받는다. 파일, 이미지 항목은 이 본문이 아니라 항목 파일 API 로 올린다. 폼 경로와 오류 키는 폼 항목 API 의 `fields[].name` 이다 |
| email | body | email | 예 | max 255 | 이메일 주소. 항목이 아닌 고정 칸이라 늘 필수다 |
| password | body | string | 아니오 | 보안 설정의 작성 규칙 | 비밀번호 — **다른 회원**이면 재사용 검사 없이 정하고 그 회원은 다음 로그인 때 바꿔야 하며 모든 기기가 로그아웃된다. **본인**이면 재사용 금지가 걸리고 현재 기기만 남는다 |
| current_password | body | string | 본인 계정에 password 를 보낼 때 | — | 현재 비밀번호 — 수정 대상이 요청자 본인일 때만 요구한다. 본인에게 비밀번호가 없으면(외부 인증 전용) 대조할 값이 없어 버린다. 이때 값을 채워 보내고(옛 화면) `verification_token` 이 없으면 422 대신 **428** 본인인증 요구(목적 `sensitive_action`, `return_request` = 이 요청)로 답한다(7.2.0) |
| verification_token | body | string | 비밀번호 없는 본인 계정에 password 를 보낼 때 | 최대 128자 | 비밀번호가 없는 관리자가 자기 비밀번호를 처음 정할 때의 본인 확인 — 코어 본인인증(`purpose: sensitive_action`)으로 확인해 받은 토큰(본인 것·1회, 검증을 모두 통과하면 소비) (7.2.0) |
| password_expiry_policy | body | string | 아니오 | `inherit`, `apply`, `exempt` | 비밀번호 만료 개별 설정 (따름·적용·제외, 미지정 시 따름) |
| language | body | string | 아니오 | `ko`, `en` | 언어 코드 |
| country | body | string | 아니오 | min 2, max 2 | 국가 코드 (ISO 3166-1 alpha-2) |
| timezone | body | string | 아니오 | max 64 | 타임존 식별자 |
| status | body | string | 아니오 | `active`, `inactive`, `blocked`, `withdrawn`, `dormant` | 계정 상태 (미지정 시 active) |
| homepage | body | string | 아니오 | max 255 | 홈페이지 URL |
| mobile | body | string | 아니오 | max 20 | 휴대전화 번호 |
| phone | body | string | 아니오 | max 20 | 전화번호 |
| zipcode | body | string | 아니오 | max 10 | 우편번호 |
| address | body | string | 아니오 | max 255 | 기본 주소 |
| address_detail | body | string | 아니오 | max 255 | 상세 주소 |
| signature | body | string | 아니오 | max 1000 | 서명 |
| bio | body | string | 아니오 | max 5000 | 자기소개 |
| admin_memo | body | string | 아니오 | max 5000 | 관리자 전용 메모 (해당 사용자에 대한 내부 기록, 사용자에게 노출 안 됨) |
| roles | body | array | 아니오 | min 1 | 부여할 역할 객체 배열 `[{id}]` (role_ids 와 병용 시 role_ids 우선) |
| role_ids | body | array | 아니오 | min 1 | role 식별자 배열 |
| notify_post_complete | body | boolean | 아니오 | — | 게시글 작성 완료 알림 수신 여부 (게시판 모듈 알림 설정) |
| notify_post_reply | body | boolean | 아니오 | — | 내 게시글에 답글이 달릴 때 알림 수신 여부 |
| notify_comment | body | boolean | 아니오 | — | 내 게시글에 댓글이 달릴 때 알림 수신 여부 |
| notify_reply_comment | body | boolean | 아니오 | — | 내 댓글에 대댓글이 달릴 때 알림 수신 여부 |
| ecommerce_preferred_currency | body | string | 아니오 | — | 결제 통화 코드 — 회원의 영속 결제 통화(상점에 등록된 통화). 값을 바꿀 때만 `sirsoft-ecommerce.user-currency.manage` 권한이 필요하다 (sirsoft-ecommerce 모듈이 주입한 항목) |
| email_subscription | body | boolean | 아니오 | — | 광고성 이메일 수신 동의 여부 (marketing 플러그인 채널 동의, marketing_consents 테이블에 저장) |
| marketing_consent | body | boolean | 아니오 | — | 마케팅 정보 수신 전체 동의 마스터 키 (marketing 플러그인이 검증 규칙 주입, 상세는 user-consent-injection.md) |
| third_party_consent | body | boolean | 아니오 | — | 제3자 정보 제공 동의 여부 (marketing 플러그인 법적 동의 항목) |
| info_disclosure | body | boolean | 아니오 | — | 개인정보 이용 안내 동의 여부 (marketing 플러그인 법적 동의 항목) |

> 이름, 닉네임, 언어, 국가, 시간대, 연락처, 주소, 서명, 자기소개와 운영자 추가 항목은 회원 항목입니다. 받는 키와 필수 여부는 운영자의 회원 항목 설정에서 오고, 이 표의 필수 칸은 기본 설정 기준입니다. 지금 사이트가 받는 항목은 `GET /api/admin/users/{user}/form-fields` 가 알려 줍니다. 그 회원에게 지금 비어 있는 필수 항목은 이 요청에서 필수로 보지 않습니다. 이 요청은 `display_name_kind` 를 받지 않고 409 를 내지 않습니다. 회원 항목을 그리는 관리자 화면은 항목 응답의 `fields_version` 을 싣습니다(표식일 뿐 버전을 대조하지 않습니다). 싣지 않은 요청은 옛 관리자 화면(7.1.x 템플릿)으로 보고, 운영자 추가 항목과 확장이 선언한 항목의 필수 규칙을 값을 보냈을 때만 겁니다. 보내지 않은 항목은 저장된 값이 그대로 남습니다.
>
> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.update_validation_rules`).

**요청 예시**

```http
PUT /api/admin/users/{user} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": "예시 이름",
    "nickname": "예시 이름",
    "email": "user@example.com",
    "password": "Password123!",
    "language": "ko",
    "country": "KR",
    "timezone": "Asia/Seoul",
    "status": "active",
    "homepage": "https://example.com",
    "mobile": "010-1234-5678",
    "phone": "010-1234-5678",
    "zipcode": "06234",
    "address": "서울특별시 강남구 테헤란로 1",
    "address_detail": "서울특별시 강남구 테헤란로 1",
    "signature": "예시값",
    "bio": "예시 내용입니다.",
    "admin_memo": "예시값",
    "roles": [
        "예시값"
    ],
    "role_ids": [
        "예시값"
    ],
    "notify_post_complete": true,
    "notify_post_reply": true,
    "notify_comment": true,
    "notify_reply_comment": true,
    "email_subscription": true,
    "marketing_consent": true,
    "third_party_consent": true,
    "info_disclosure": true,
    "ecommerce_preferred_currency": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (수정된 사용자 — `UserResource::toArray()`, 관계 미로드이므로 modules/plugins/menus/roles/permissions/consents 키는 응답에 포함되지 않음)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `API 문서 샘플 사용자` | 사용자 이름 |
| nickname | string\|null | `null` | 닉네임 |
| email | string | `apidoc-sample-user@example.com` | 이메일 주소 |
| avatar | string\|null | `null` | 프로필 아바타 이미지 URL (미설정 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: English) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (`user.language.{code}` 번역) |
| country | string\|null | `KR` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 계정 상태 (UserStatus Enum: active/inactive/blocked/withdrawn/dormant) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (UserStatus::label()) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (UserStatus::variant() — UI 배지용) |
| is_admin | boolean | `true` | 관리자 역할 보유 여부 (User::isAdmin()) |
| homepage | string\|null | `https://example.com` | 홈페이지 URL |
| mobile | string\|null | `010-1234-5678` | 휴대폰 번호 |
| phone | string\|null | `null` | 전화번호 |
| zipcode | string\|null | `null` | 우편번호 |
| address | string\|null | `null` | 기본 주소 |
| address_detail | string\|null | `null` | 상세 주소 |
| signature | string\|null | `null` | 서명 |
| bio | string\|null | `null` | 자기소개 |
| last_login_at | string\|null | `2026-07-07 10:41:24` | 마지막 로그인 일시 (미로그인 시 null) |
| email_verified_at | string\|null | `2026-07-08 10:41:24` | 이메일 인증 일시 (미인증 시 null) |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked` |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string\|null | `Asia/Seoul` | 사용자 시간대 |
| created_at | string | `2026-07-08 10:41:24` | 생성 일시 |
| updated_at | string | `2026-07-08 11:02:07` | 최종 수정 일시 |
| is_owner | boolean | `false` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can_delete":true,"can_assign_roles":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (슈퍼관리자 대상은 can_delete=false 강제) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용자 정보가 성공적으로 업데이트되었습니다.",
    "data": {
        "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "name": "예시 이름",
        "nickname": null,
        "email": "user@example.com",
        "avatar": null,
        "language": "ko",
        "language_label": "한국어",
        "country": "KR",
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": false,
        "homepage": "https://example.com",
        "mobile": "010-1234-5678",
        "phone": null,
        "zipcode": null,
        "address": null,
        "address_detail": null,
        "signature": null,
        "bio": null,
        "last_login_at": null,
        "email_verified_at": null,
        "timezone": "Asia/Seoul",
        "created_at": "2026-07-08 10:41:24",
        "updated_at": "2026-07-08 11:02:07",
        "is_owner": false,
        "abilities": {
            "can_read": true,
            "can_create": true,
            "can_update": true,
            "can_delete": true,
            "can_assign_roles": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — 마지막 관리자 본인의 admin 역할 제거 시도 시 `user.last_admin_role_cannot_remove` 포함) |
| 428 | Precondition Required | 비밀번호가 없는 관리자가 본인 계정에 `password` 와 채운 `current_password` 를 보내고 `verification_token` 이 없는 경우(옛 화면) — 다른 검증을 모두 통과한 뒤에만. 확인 뒤 `?verification_token=` 을 붙여 같은 요청을 다시 보낸다 (7.2.0) |
| 500 | Internal Server Error | 수정 중 예외 발생 (`user.update_failed`, `errors.error` 에 예외 메시지) |

<!-- @generated:end -->



**설명**

기존 사용자 정보를 수정합니다(경로 파라미터는 UUID 로 바인딩). `email` 은 고정 필수이며 해당 사용자를 제외한 고유성 검사를 거친다. `name` 은 회원 항목이라 운영자의 항목 설정을 따른다(기본 설정이 필수). 필수 항목이라도 그 회원의 현재 값이 비어 있으면 이 요청에서는 요구하지 않는다(새로 필수가 된 항목 때문에 다른 칸을 못 고치는 일을 막는다). 운영자 추가 항목은 `custom_fields.{키}` 로 보낸다. 외부(회사 계정 연동 등)가 관리하는 칸은 현재 값과 다른 값을 보내면 422 다. `password` 는 선택이며 값을 주면 보안 설정의 작성 규칙·`password_confirmation` 확인을 요구한다(미전송 시 기존 비밀번호 유지). 역할은 `roles` 또는 `role_ids` 중 하나로 지정하고 둘 다 오면 `role_ids` 가 우선한다. 성공 시 갱신된 사용자를 `UserResource` 로 반환한다. `notify_*`/`marketing_consent`/`third_party_consent`/`info_disclosure`/`email_subscription` 파라미터는 확장(sirsoft-marketing)이 검증 규칙을 주입한 필드로, 상세는 해당 확장 문서를 참조한다. `ecommerce_preferred_currency`(결제 통화)·`ecommerce_preferred_shipping_country`(배송국가)는 sirsoft-ecommerce 가 같은 방식으로 주입한 필드로, 관리자 회원 수정 화면이 이 요청 한 번에 함께 보낸다 — 이커머스가 검증(등록 통화·활성 국가, 값이 바뀔 때만 이커머스 관리 권한)과 저장을 같은 요청 안에서 처리하고, 오류는 그 필드 이름 키로 돌아온다.


### POST /api/admin/users/{user}/sessions/revoke
<!-- @generated:start:api.admin.users.sessions.revoke -->
- **라우트명**: `api.admin.users.sessions.revoke`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@revokeSessions`
- **인증/권한**: `auth:sanctum` + `permission:core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | — | 대상 user 의 UUID |

**요청 예시**

```http
POST /api/admin/users/a26219fc-94a0-4f63-9404-04c2a6ac99e4/sessions/revoke HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| revoked_count | integer | `3` | 지운 인증 토큰 수 (그 회원이 로그인해 있던 기기·세션 수) |

**응답 예시**

```json
{
    "success": true,
    "message": "그 회원을 모든 기기에서 로그아웃시켰습니다.",
    "data": {
        "revoked_count": 3
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthorized | 인증 토큰 없음·무효 |
| 403 | Forbidden | 권한 없음, 또는 하위 관리자가 최고관리자를 대상으로 함(등급 검사) |
| 404 | Not Found | 회원 없음 |

<!-- @generated:end -->

**설명**

회원 상세 「모든 기기에서 로그아웃」(7.2.0). 그 회원의 토큰을 전부 지운다 — 대상의 다음 API 요청은 401 이고, 같은 서버 개발자 화면의 웹 세션도 짝 토큰이 사라져 다음 요청에서 무효가 된다. 액션 `core.user.after_sessions_revoked`, 활동 로그 `user.sessions_revoked`.

### POST /api/admin/users/{user}/unlock
<!-- @generated:start:api.admin.users.unlock -->
- **라우트명**: `api.admin.users.unlock`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@unlock`
- **인증/권한**: `auth:sanctum` + `permission:core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | — | 대상 user 의 UUID |

**요청 예시**

```http
POST /api/admin/users/{user}/unlock HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a26219fc-94a0-4f63-9404-04c2a6ac99e4` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `최고관리자` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| nickname | string | `최고관리자` | 닉네임 |
| email | string | `admin@example.com` | 이메일 주소 |
| avatar | null | `null` | 아바타 이미지 URL (미등록 시 null) |
| language | string | `ko` | 사용자 언어 설정 (ko: 한국어, en: 영어) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (user.language.{code} 번역) |
| country | null | `null` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| status_variant | string | `success` | 상태 표시 색상/스타일 변형 키 (상태 Enum variant() 산물 — UI 배지용) |
| is_admin | boolean | `true` | 관리자 역할 보유 여부 (User::isAdmin() — 역할 관계 기반 파생) |
| homepage | string | `https://example.com` | 홈페이지 URL |
| mobile | null | `null` | 휴대폰 번호 |
| phone | null | `null` | 전화번호 |
| zipcode | null | `null` | 우편번호 |
| address | null | `null` | 기본 주소 |
| address_detail | null | `null` | 상세 주소 |
| signature | null | `null` | 서명 |
| bio | null | `null` | 자기소개 |
| last_login_at | string | `2026-08-04 19:00:10` | last login 일시 |
| email_verified_at | string | `2026-07-30 23:37:44` | email verified 일시 |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| locked_fields | array | `[]` | 외부 인증 확장이 관리하는 칸 이름(7.2.0 — `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 이 칸을 다른 값으로 보내면 422 `user.field_locked` |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string | `Asia/Seoul` | 사용자 시간대 (예: Asia/Seoul, UTC) |
| created_at | string | `2026-07-30 23:37:44` | 생성 일시 |
| updated_at | string | `2026-08-04 19:00:10` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_create":true,"can_update":true,"can…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "계정 잠금이 해제되었습니다.",
    "data": {
        "uuid": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
        "name": "최고관리자",
        "nickname": "최고관리자",
        "email": "admin@example.com",
        "avatar": null,
        "language": "ko",
        "language_label": "한국어",
        "country": null,
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": true,
        "homepage": null,
        "mobile": null,
        "phone": null,
        "zipcode": null,
        "address": null,
        "address_detail": null,
        "signature": null,
        "bio": null,
        "last_login_at": "2026-08-04 19:00:10",
        "email_verified_at": "2026-07-30 23:37:44",
        "timezone": "Asia/Seoul",
        "created_at": "2026-07-30 23:37:44",
        "updated_at": "2026-08-04 19:00:10",
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_create": true,
            "can_update": true,
            "can_delete": false,
            "can_assign_roles": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.update`)이 없는 경우 |
| 404 | Not Found | 해당 UUID 의 사용자가 없는 경우 |

<!-- @generated:end -->



**설명**

로그인 실패 누적으로 잠긴 계정의 잠금을 관리자가 수동으로 해제합니다. 로그인 시도 추적 값
(`failed_login_attempts` / `locked_until` / `locked_permanently`)을 모두 초기화합니다.

보안 환경설정의 잠금 시간(`security.login_lockout_time`)을 `0`(무한대)으로 두면 계정이 무기한
잠기며, 이 경우 자동 해제도 성공 로그인도 불가능하므로 **이 엔드포인트가 유일한 복구 경로**입니다.
해제는 활동 로그(`auth.account_unlocked`)에 기록됩니다.


### GET /api/users/{user}/profile
<!-- @generated:start:api.public.users.profile -->
- **라우트명**: `api.public.users.profile`
- **컨트롤러**: `App\Http\Controllers\Api\Public\PublicProfileController@show`
- **인증/권한**: 공개 (인증 불필요, `optional.sanctum` — Bearer 토큰이 있으면 보는 사람을 판정한다)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | — | 대상 user의 식별자 |

**요청 예시**

```http
GET /api/users/{user}/profile HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a26219fc-94a0-4f63-9404-04c2a6ac99e4` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string\|null | `최고관리자` | 다른 회원에게 보이는 이름(사이트 기본 영역의 표시 이름). 실명은 이 응답에 실리지 않는다. 탈퇴 회원은 「탈퇴한 사용자」 문구 |
| status | string | `active` | 계정 상태 (active: 활성, inactive: 비활성, blocked: 차단, withdrawn: 탈퇴, dormant: 휴면) |
| status_label | string | `활성` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| avatar | null | `null` | 프로필 아바타 이미지 URL (미설정 시 null) |
| bio | null | `null` | 자기소개 |
| created_at | string | `2026-07-30` | 생성 일시 |
| is_withdrawn | boolean | `false` | withdrawn 여부 |
| is_private | boolean | `false` | 회원이 프로필을 비공개로 골랐고 보는 사람이 본인이 아니면 true(7.2.2). 이때 `avatar`, `bio`, `created_at` 은 null, `fields` 는 빈 배열이고 이름, uuid, 상태만 보인다. 관리자도 이 공개 경로에서는 남과 같이 본다. 탈퇴 회원은 false |
| fields | array | `[{"key":"job","label":"직업","type":"text","value_display":"개발자"}]` | 공개 회원 항목(7.2.2). 운영자가 「공개 프로필 노출」을 켠 사용 중인 항목 가운데 관리자 전용이 아닌 항목만, 항목 순서대로, 값이 빈 항목은 빼고 싣는다. 원소는 `key`(항목 키), `label`(항목 이름, 요청 언어), `type`(항목 유형), `value_display`(유형의 보기용 문자열). 이미지 항목(`type` 이 `image`)은 `files` 를 더 싣는다 — 원소는 `name`(파일 이름), `url`(누구나 열 수 있는 첨부 주소), `mime_type`, `size`(바이트), `is_image`(화면에 이미지로 그려도 되는지). 파일 항목(`file`)은 남이 내려받을 수 없어 `files` 없이 파일 이름 글자만 싣는다. 비공개, 탈퇴, 소개를 가리는 상태(inactive, blocked)이면 빈 배열 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "프로필 정보를 성공적으로 가져왔습니다.",
    "data": {
        "uuid": "a26219fc-94a0-4f63-9404-04c2a6ac99e4",
        "name": "최고관리자",
        "status": "active",
        "status_label": "활성",
        "avatar": null,
        "bio": null,
        "created_at": "2026-07-30",
        "is_withdrawn": false,
        "is_private": false,
        "fields": [
            {
                "key": "job",
                "label": "직업",
                "type": "text",
                "value_display": "개발자"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.users.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->



**설명**

타인의 공개 프로필을 인증 없이 조회합니다(경로 파라미터는 UUID 로 바인딩, `users/show.g7.html` 이 소비). 사용자 상태에 따라 노출 필드가 달라진다 — active 는 name/avatar/bio/created_at 전체, inactive 는 bio 를 제외, blocked 는 avatar/bio/created_at 를 모두 제외한다. withdrawn 사용자는 이름을 익명 표기로 대체하고 `is_withdrawn=true` 로 반환하며, 미존재 사용자는 404(`user.not_found`)를 반환한다. 게시글 통계는 게시판 모듈 API 로 별도 조회한다.

7.2.2 부터 회원이 내 정보 수정에서 프로필 공개를 끌 수 있다(`users.profile_public`). 비공개 회원을 본인이 아닌 사람이 조회하면 200 으로 이름, uuid, 상태만 주고 `avatar`, `bio`, `created_at` 은 null, `fields` 는 빈 배열, `is_private` 은 true 다. 라우트에 `optional.sanctum` 이 붙어 있어 본인이 토큰을 실어 보내면 비공개여도 전부 보인다(`User::isProfileVisibleTo()` 판정). 공개 회원이면 운영자가 「공개 프로필 노출」을 켠 회원 항목 값이 `fields` 로 실린다. 이미지 항목은 `fields[].files[].url` 로 이미지를 바로 그릴 수 있다(이 주소의 열람 판정이 공개 프로필과 같아, 회원이 비공개로 바꾸면 주소를 알아도 남에게 열리지 않는다). 같은 판정이 게시판의 작성 글 모아보기(비공개면 403 `profile_private`), 공개 회원 항목 이미지 내려받기, 미리 그린 공개 프로필 화면(공개 여부가 바뀌면 캐시를 지운다)에도 걸린다.


### POST /api/admin/users/{user}/fields/{key}/file
<!-- @generated:start:api.admin.users.fields.file.store -->
- **라우트명**: `api.admin.users.fields.file.store`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserFieldFileController@store`
- **인증/권한**: `auth:sanctum`, `admin`, `permission:admin,core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | 회원 UUID | 대상 회원 |
| key | path | string | 예 | 항목 키 | 파일·이미지 항목의 키 |
| file | body (multipart) | file | 예 | 항목이 정한 확장자와 크기 | 올릴 파일 1개 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.field_file_upload_validation_rules`).

**요청 예시**

```http
POST /api/admin/users/9f1c2d3e-0000-4000-8000-000000000001/fields/t490_doc/file HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: multipart/form-data; boundary=----g7

------g7
Content-Disposition: form-data; name="file"; filename="biz.pdf"
Content-Type: application/pdf

(파일 내용)
------g7--
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| file.id | integer | `812` | 첨부파일 ID (삭제 요청의 `attachment_id`) |
| file.hash | string | `a1b2c3d4e5f6` | 내려받기 주소에 쓰는 해시 |
| file.name | string | `biz.pdf` | 올린 파일 이름 |
| file.size | integer | `122880` | 크기(바이트) |
| file.mime_type | string | `application/pdf` | MIME 유형 |
| file.url | string | `/api/attachment/a1b2c3d4e5f6` | 내려받기 주소 |
| files[] | array | — | 그 항목에 지금 올라가 있는 파일 전체(같은 모양) |

**응답 예시**

```json
{
    "success": true,
    "message": "파일을 올렸습니다.",
    "data": {
        "file": {
            "id": 812,
            "hash": "a1b2c3d4e5f6",
            "name": "biz.pdf",
            "size": 122880,
            "mime_type": "application/pdf",
            "url": "/api/attachment/a1b2c3d4e5f6"
        },
        "files": [
            {
                "id": 812,
                "hash": "a1b2c3d4e5f6",
                "name": "biz.pdf",
                "size": 122880,
                "mime_type": "application/pdf",
                "url": "/api/attachment/a1b2c3d4e5f6"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 회원 수정 권한이 없는 경우 |
| 404 | Not Found | 회원이 없거나, 그 키의 항목이 없거나, 파일 항목이 아니거나, 꺼져 있는 경우 |
| 422 | Unprocessable Entity | 확장자나 크기가 항목의 제한에 맞지 않거나, 이미 최대 개수만큼 올라가 있는 경우(`errors.file`) |

<!-- @generated:end -->

**설명** 관리자 회원 폼이 회원의 파일 항목에 파일을 올릴 때 부릅니다. 사용 중인 파일 항목이면 범위(본인 수정, 관리자만 수정, 관리자만 열람)와 무관하게 올릴 수 있습니다. 제한과 응답은 본인용 API 와 같습니다.


### DELETE /api/admin/users/{user}/fields/{key}/file
<!-- @generated:start:api.admin.users.fields.file.destroy -->
- **라우트명**: `api.admin.users.fields.file.destroy`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserFieldFileController@destroy`
- **인증/권한**: `auth:sanctum`, `admin`, `permission:admin,core.users.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | 회원 UUID | 대상 회원 |
| key | path | string | 예 | 항목 키 | 파일·이미지 항목의 키 |
| attachment_id | body | integer | 예 | 1 이상 | 지울 첨부파일 ID |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.field_file_delete_validation_rules`).

**요청 예시**

```http
DELETE /api/admin/users/9f1c2d3e-0000-4000-8000-000000000001/fields/t490_doc/file HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{ "attachment_id": 812 }
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| files[] | array | `[]` | 지운 뒤 그 항목에 남은 파일 |

**응답 예시**

```json
{
    "success": true,
    "message": "파일을 삭제했습니다.",
    "data": {
        "files": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 회원 수정 권한이 없는 경우 |
| 404 | Not Found | 회원이나 항목이 없거나, 그 첨부파일이 그 회원의 그 항목에 올린 파일이 아닌 경우 |
| 422 | Unprocessable Entity | `attachment_id` 가 없거나 숫자가 아닌 경우 |

<!-- @generated:end -->

**설명** 그 회원의 그 항목에 올라가 있는 파일만 지울 수 있습니다.


### GET /api/admin/users/form-fields
<!-- @generated:start:api.admin.users.form-fields -->
- **라우트명**: `api.admin.users.form-fields`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@formFields`
- **인증/권한**: `auth:sanctum`, `admin`, `permission:admin,core.users.create`

**요청 파라미터**

없음.

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 — 검증 규칙 `core.user.admin_form_fields_validation_rules`.

**요청 예시**

```http
GET /api/admin/users/form-fields HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| fields[] | array | 아래 표 | 사용 중인 회원 항목 전부(관리자만 수정, 관리자만 열람 항목 포함)의 항목 계약. 표시 순서대로 |
| fields | array | `[{"key":"name","name":"name","type":"text","renderer":"bu…` | `fields[]` 와 같은 값 — 항목 계약 배열 (원소는 아래 표) |
| fields_version | string | `8a94cf438e2c` | 항목 정의 버전 |
| member | null | `null` | 회원 추가 화면용이라 null |

`fields[]` 원소:

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| key | string | `nickname` | 항목 키 |
| name | string | `nickname` | 폼 경로이자 검증 오류 키. 운영자 추가 항목은 `custom_fields.{키}` |
| type | string | `text` | 입력 유형 |
| renderer | string | `builtin` | 그리는 방식 (`builtin`, `address`, `file`, `extension`) |
| owner | string | `core` | 소유자 (`core`, `custom`, 확장 식별자) |
| owner_type | string | `core` | 출처 (`core`, `module`, `plugin`, `custom`) |
| source_label | string\|null | `null` | 항목을 선언한 확장의 이름. 화면이 「확장 항목」 구획의 묶음 제목으로 쓴다. 코어 항목과 운영자 추가 항목은 null |
| label | string | `닉네임` | 항목 이름 |
| placeholder | string\|null | `닉네임을 입력하세요` | 예시 글 |
| help | string\|null | `null` | 안내 문구 |
| required | boolean | `false` | 필수 여부. 수정 화면에서는 지금 비어 있는 필수 항목을 false 로 준다(관리자 수정은 다른 칸을 고칠 때 그 항목을 요구하지 않는다) |
| readonly | boolean | `false` | 이 요청자가 바꿀 수 없는 칸 (외부가 관리하는 칸, 확장이 자기 권한이 없는 관리자에게 잠근 칸) |
| locked_reason | string\|null | `null` | 잠근 사유. `sso` 등 외부가 관리하는 칸의 사유, `permission`(확장이 선언한 항목을 바꿀 확장 권한이 요청자에게 없음. sirsoft-ecommerce 의 결제 통화와 배송국가) |
| deferred | boolean | `false` | 지금 화면에서 받지 않는 항목. 회원 추가 화면의 파일 항목이 true 다(저장한 뒤 올린다) |
| options[] | array | `[]` | 선택지 (`value`, `label`, 확장이 그림을 실은 선택지는 `iconClass`) |
| constraints | object | `{"max_length":50}` | 입력 제한과 표시 옵션 |
| default | mixed | `null` | 기본값 |
| ui | object | `{"group":"basic"}` | 화면 배치 |
| parts | object\|null | `null` | 주소 항목의 부분 폼 경로 (`zipcode`, `address`, `address_detail`) |
| display_value | string\|null | `null` | 현재 값의 보기용 글자 (회원이 있을 때) |
| display_country | string\|null | `null` | 국가 항목의 값(대문자 두 글자). 국기를 그릴 때 쓴다 |
| display_icon_class | string\|null | `null` | 고른 선택지의 그림 클래스. 선택지에 그림이 없으면 null |
| files[] | array\|null | `null` | 파일 항목에 올라가 있는 파일 (`id`, `name`, `url`) |
| file_rules | object\|null | `null` | 파일 항목의 업로드 제한 (`extensions`, `max_count`, `max_size_mb`) |
| edit_scope | string | `self` | 범위 (`self` 본인 수정, `admin_edit` 관리자만 수정, `admin_only` 관리자만 열람) |

**응답 예시**

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "fields": [
            {
                "key": "nickname",
                "name": "nickname",
                "type": "text",
                "renderer": "builtin",
                "owner": "core",
                "owner_type": "core",
                "label": "닉네임",
                "placeholder": "닉네임을 입력하세요",
                "help": null,
                "required": false,
                "readonly": false,
                "locked_reason": null,
                "deferred": false,
                "options": [],
                "constraints": { "max_length": 50 },
                "default": null,
                "ui": { "group": "basic" },
                "parts": null,
                "display_value": null,
                "files": null,
                "file_rules": null,
                "edit_scope": "self"
            }
        ],
        "fields_version": "8a94cf438e2c",
        "member": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 회원 조회 권한이 없는 경우 |

<!-- @generated:end -->

**설명** 관리자 회원 추가 화면이 그릴 회원 항목을 줍니다. 어떤 항목을 받고 무엇이 필수인지는 환경설정 > 회원이 정합니다.


### GET /api/admin/users/{user}/form-fields
<!-- @generated:start:api.admin.users.form-fields.show -->
- **라우트명**: `api.admin.users.form-fields.show`
- **컨트롤러**: `App\Http\Controllers\Api\Admin\UserController@formFields`
- **인증/권한**: `auth:sanctum`, `admin`, `permission:admin,core.users.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| user | path | string | 예 | 회원 UUID | 대상 회원 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.admin_form_fields_validation_rules`).

**요청 예시**

```http
GET /api/admin/users/9f1c2d3e-0000-4000-8000-000000000001/form-fields HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| fields[] | array | 위 엔드포인트의 `fields[]` 와 같은 모양 | 그 회원의 현재 값(`display_value`, `files`)과 잠금(`readonly`, `locked_reason`)이 실린 항목 계약 |
| fields | array | `[{"key":"name","name":"name","type":"text","renderer":"bu…` | `fields[]` 와 같은 값 — 그 회원의 값·잠금이 실린 항목 계약 배열 |
| fields_version | string | `8a94cf438e2c` | 항목 정의 버전 |
| member.nickname_changed_at | string\|null | `2026-11-11 22:38` | 닉네임을 마지막으로 바꾼 시각 |
| member.nickname_next_changeable_at | string\|null | `2026-12-11 22:38` | 회원 본인이 닉네임을 다시 바꿀 수 있는 시각 (변경 주기가 없거나 지났으면 null). 관리자 수정은 주기의 제한을 받지 않는다 |
| member.required_fields_deferred_at | string\|null | `null` | 필수 항목을 건너뛰고 만들어진 시각 |
| member.pending_required_fields[] | array | `[{"key":"job","label":"직업"}]` | 비어 있는 필수 항목 (`key`, `label`) |
| member.display_name_kind | string\|null | `nickname` | 회원이 고른 표시 이름 종류 (읽기 전용. 관리자는 바꾸지 못한다) |
| member.display_name_kind_label | string\|null | `닉네임` | 고른 종류의 이름 |
| member.display_name_kind_unavailable | boolean | `false` | 고른 종류가 지금 허용에서 빠져 있는지 |
| member.display_name_effective_kind | string | `nickname` | 지금 이 회원에게 적용되는 종류 |
| member.display_name_effective_kind_label | string | `닉네임` | 적용되는 종류의 이름 |
| member.display_name | string\|null | `길동이` | 사이트 기본 영역에서 보이는 이름 |
| member.display_name_admin | string\|null | `홍길동` | 관리자 화면 영역에서 보이는 이름 |
| member | object | `{"nickname_changed_at":null,"nickname_next_changeable_at"…` | 그 회원의 회원 항목 부가 정보 객체 (하위 키는 위 `member.*` 행) |

**응답 예시**

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "fields": [],
        "fields_version": "8a94cf438e2c",
        "member": {
            "nickname_changed_at": "2026-11-11 22:38",
            "nickname_next_changeable_at": "2026-12-11 22:38",
            "required_fields_deferred_at": null,
            "pending_required_fields": [
                { "key": "job", "label": "직업" }
            ]
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 회원 조회 권한이 없는 경우 |
| 404 | Not Found | 회원이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자 회원 수정 화면과 회원 상세 화면이 그릴 회원 항목을 줍니다. 값 자체는 회원 상세 응답(`GET /api/admin/users/{user}`)이 주고, 이 응답은 항목 계약과 보기용 글자, 파일, 회원의 항목 상태를 줍니다.
