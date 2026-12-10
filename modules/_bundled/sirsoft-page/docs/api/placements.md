# Placements API 레퍼런스

> **소유**: module `sirsoft-page` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Placements(화면 노출) 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-page/admin/placements
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.index -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.index`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | query | string | 아니오 | max 50 | 자리 키. 없으면 첫 자리. 등록되지 않은 자리 키도 받는다(남은 항목 확인용) |
| page_id | query | integer | 아니오 | min 1 | 주면 자리 대신 그 페이지가 올라가 있는 항목을 돌려준다(페이지 수정 화면용) |

**요청 예시**

```http
GET /api/modules/sirsoft-page/admin/placements?position=home_content_top HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드. `items[]` 항목의 필드는 아래 설명에 적는다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `home_content_top` | 조회한 자리 키 |
| items | array | `[{"id":2,"position":"home_content_top","page_id":77,"page…` | 그 자리에 올린 항목 (순서대로, 본문은 싣지 않는다) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "화면 노출 정보를 조회했습니다.",
    "data": {
        "position": "home_content_top",
        "items": [
            {
                "id": 2,
                "position": "home_content_top",
                "page_id": 77,
                "page": {
                    "id": 77,
                    "slug": "m985-long",
                    "title": "실측 m985-long",
                    "published": true,
                    "url": "/page/m985-long"
                },
                "sort_order": 1,
                "is_active": true,
                "show_title": true,
                "show_more_link": true,
                "max_height": 240,
                "empty_locale": "hide",
                "abilities": {
                    "can_update": true
                }
            },
            {
                "id": 5,
                "position": "home_content_top",
                "page_id": 81,
                "page": {
                    "id": 81,
                    "slug": "m985-script",
                    "title": "실측 m985-script",
                    "published": true,
                    "url": "/page/m985-script"
                },
                "sort_order": 2,
                "is_active": true,
                "show_title": false,
                "show_more_link": false,
                "max_height": null,
                "empty_locale": "hide",
                "abilities": {
                    "can_update": true
                }
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-page.pages.read`)이 없는 경우 |
| 404 | Not Found | `page_id` 의 페이지가 없는 경우 |
| 500 | Internal Server Error | 조회 중 예외 (`화면 노출 정보 조회에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 자리에 올린 항목을 운영자가 정한 순서대로 돌려줍니다. 관리자 「페이지 › 화면 노출」 탭의 목록이 씁니다. `page_id` 를 주면 응답이 `{ page_id, items }` 로 바뀌어 그 페이지가 올라가 있는 자리들을 돌려주며, 페이지 수정 화면의 「화면 노출」 카드가 씁니다. 항목 필드: `id` 배치 ID / `position` 자리 키 (사용자 템플릿 확장점 이름) / `page_id` 올린 페이지 ID / `page` 올린 페이지 요약 (id, slug, title 현재 언어, published, url). 페이지가 이미 없으면 null / `sort_order` 자리 안 순서 (작을수록 앞) / `is_active` 노출 여부 (운영자 스위치) / `show_title` 제목 보이기 / `show_more_link` 「더 보기」 링크 보이기 / `max_height` 접는 높이(px). null 이면 제한 없음 / `empty_locale` 현재 언어 본문이 빌 때 처리 (`hide` 숨김, `fallback` 사이트 기본 언어로 대신) / `abilities` 현재 사용자가 이 항목에 할 수 있는 일 (`can_update` — 페이지 수정 권한과 그 페이지의 소유 범위까지 본 값).


### GET /api/modules/sirsoft-page/admin/placements/positions
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.positions -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.positions`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@positions`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-page/admin/placements/positions HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| positions | array | `[{"key":"home_content_top","label_key":"sirsoft-page.admi…` | 자리 목록 — `key` 자리 키 / `label_key` 이름의 화면 문구 키(없으면 null) / `label` 확장이 언어별로 준 이름을 현재 언어로 고른 값(문구 키로 받았으면 null) / `registered` 등록 여부 / `limit` 올릴 수 있는 항목 수 / `count` 올린 항목 수 / `active_count` 켜진 항목 수 / `in_template` 활성 사용자 템플릿 레이아웃에 그 이름의 확장점이 있는지 |
| abilities | object | `{"can_update":true}` | `can_update` — 현재 사용자가 화면 노출을 저장할 수 있는지(페이지 수정 권한) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "노출 자리 목록을 조회했습니다.",
    "data": {
        "positions": [
            {
                "key": "home_content_top",
                "label_key": "sirsoft-page.admin.placement.position.home_content_top",
                "label": null,
                "registered": true,
                "limit": 5,
                "count": 5,
                "active_count": 5,
                "in_template": true
            },
            {
                "key": "home_content_bottom",
                "label_key": "sirsoft-page.admin.placement.position.home_content_bottom",
                "label": null,
                "registered": true,
                "limit": 5,
                "count": 2,
                "active_count": 2,
                "in_template": true
            }
        ],
        "abilities": {
            "can_update": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-page.pages.read`)이 없는 경우 |
| 500 | Internal Server Error | 조회 중 예외 |

<!-- @generated:end -->

**설명** 관리 탭의 자리 탭 줄이 쓰는 목록입니다. 등록된 자리를 탭 순서(`order`)대로 내고, 자리를 더한 확장이 꺼져 등록에서 빠졌지만 항목이 남은 자리를 `registered: false`(이름은 자리 키, `limit` 0)로 뒤에 붙입니다. 자리 목록은 필터 `sirsoft-page.placement.registered_positions` 로 모으므로 다른 확장을 켜고 끄면 바로 달라집니다.


### POST /api/modules/sirsoft-page/admin/placements
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.store -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.store`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page_id | body | integer | 예 | 존재하는 페이지 | 올릴 페이지 ID |
| position | body | string | 예 | 등록된 자리 키 | 올릴 자리 |
| is_active | body | boolean | 아니오 | — | 노출 여부 |
| show_title | body | boolean | 아니오 | — | 제목 보이기 |
| show_more_link | body | boolean | 아니오 | — | 「더 보기」 링크 보이기 |
| max_height | body | integer\|null | 아니오 | min 80, max 4000 | 접는 높이(px). null 이면 제한 없음 |
| empty_locale | body | string | 아니오 | `hide`, `fallback` | 현재 언어 본문이 빌 때 처리 |

**요청 예시**

```http
POST /api/modules/sirsoft-page/admin/placements HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "page_id": 78,
    "position": "home_content_bottom",
    "show_title": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `8` | 배치 ID |
| position | string | `home_content_bottom` | 자리 키 (사용자 템플릿 확장점 이름) |
| page_id | integer | `78` | 올린 페이지 ID |
| page | object | `{"id":78,"slug":"m985-text","title":"실측 m985-text","publi…` | 올린 페이지 요약 (id, slug, title 현재 언어, published, url). 페이지가 이미 없으면 null |
| sort_order | integer | `3` | 자리 안 순서 (작을수록 앞) |
| is_active | boolean | `true` | 노출 여부 (운영자 스위치) |
| show_title | boolean | `true` | 제목 보이기 |
| show_more_link | boolean | `false` | 「더 보기」 링크 보이기 |
| max_height | null | `null` | 접는 높이(px). null 이면 제한 없음 |
| empty_locale | string | `hide` | 현재 언어 본문이 빌 때 처리 (`hide` 숨김, `fallback` 사이트 기본 언어로 대신) |
| abilities | object | `{"can_update":true}` | 현재 사용자가 이 항목에 할 수 있는 일 (`can_update` — 페이지 수정 권한과 그 페이지의 소유 범위까지 본 값) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "페이지를 화면에 올렸습니다.",
    "data": {
        "id": 8,
        "position": "home_content_bottom",
        "page_id": 78,
        "page": {
            "id": 78,
            "slug": "m985-text",
            "title": "실측 m985-text",
            "published": true,
            "url": "/page/m985-text"
        },
        "sort_order": 3,
        "is_active": true,
        "show_title": true,
        "show_more_link": false,
        "max_height": null,
        "empty_locale": "hide",
        "abilities": {
            "can_update": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-page.pages.update`)이 없거나 그 페이지가 수정 권한의 소유 범위 밖인 경우 |
| 404 | Not Found | `page_id` 의 페이지를 조회 범위에서 찾지 못한 경우 |
| 422 | Unprocessable Entity | `error.errors` 에 필드별 메시지. 대표 케이스: 그 자리가 상한에 닿음(`position` — 「이 자리에는 :limit개까지만 올릴 수 있습니다.」), 같은 페이지가 이미 그 자리에 있음, 등록되지 않은 자리, `max_height` 가 80~4000 밖 |
| 500 | Internal Server Error | 저장 중 예외 |

<!-- @generated:end -->

**설명** 페이지를 자리의 맨 뒤에 올립니다. 표시 설정을 보내지 않으면 켜짐, 제목 숨김, 「더 보기」 숨김, 높이 제한 없음, 빈 번역은 숨김입니다(본문만 보임). 상한은 자리 정의의 `limit`(없으면 5)이고 꺼 둔 항목도 셉니다. 미발행 페이지도 올릴 수 있지만 사이트에는 발행된 뒤에 보입니다. 저장하면 그 자리의 공개 응답 캐시가 곧바로 비워집니다.


### PUT /api/modules/sirsoft-page/admin/placements/{placement}
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.update -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.update`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| placement | path | integer | 예 | 숫자 | 배치 ID |
| is_active | body | boolean | 아니오 | — | 노출 여부 |
| show_title | body | boolean | 아니오 | — | 제목 보이기 |
| show_more_link | body | boolean | 아니오 | — | 「더 보기」 링크 보이기 |
| max_height | body | integer\|null | 아니오 | min 80, max 4000 | 접는 높이(px). null 이면 제한 없음 |
| empty_locale | body | string | 아니오 | `hide`, `fallback` | 현재 언어 본문이 빌 때 처리 |

**요청 예시**

```http
PUT /api/modules/sirsoft-page/admin/placements/8 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "show_more_link": true,
    "max_height": 320,
    "empty_locale": "fallback"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `8` | 배치 ID |
| position | string | `home_content_bottom` | 자리 키 (사용자 템플릿 확장점 이름) |
| page_id | integer | `78` | 올린 페이지 ID |
| page | object | `{"id":78,"slug":"m985-text","title":"실측 m985-text","publi…` | 올린 페이지 요약 (id, slug, title 현재 언어, published, url). 페이지가 이미 없으면 null |
| sort_order | integer | `3` | 자리 안 순서 (작을수록 앞) |
| is_active | boolean | `true` | 노출 여부 (운영자 스위치) |
| show_title | boolean | `true` | 제목 보이기 |
| show_more_link | boolean | `true` | 「더 보기」 링크 보이기 |
| max_height | integer | `320` | 접는 높이(px). null 이면 제한 없음 |
| empty_locale | string | `fallback` | 현재 언어 본문이 빌 때 처리 (`hide` 숨김, `fallback` 사이트 기본 언어로 대신) |
| abilities | object | `{"can_update":true}` | 현재 사용자가 이 항목에 할 수 있는 일 (`can_update` — 페이지 수정 권한과 그 페이지의 소유 범위까지 본 값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "화면 노출 설정을 저장했습니다.",
    "data": {
        "id": 8,
        "position": "home_content_bottom",
        "page_id": 78,
        "page": {
            "id": 78,
            "slug": "m985-text",
            "title": "실측 m985-text",
            "published": true,
            "url": "/page/m985-text"
        },
        "sort_order": 3,
        "is_active": true,
        "show_title": true,
        "show_more_link": true,
        "max_height": 320,
        "empty_locale": "fallback",
        "abilities": {
            "can_update": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한이 없거나 그 항목의 페이지가 소유 범위 밖인 경우 |
| 404 | Not Found | 배치가 없는 경우 (`화면 노출 항목을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | `max_height` 가 80~4000 밖이거나 `empty_locale` 이 허용값이 아닌 경우 |
| 500 | Internal Server Error | 저장 중 예외 |

<!-- @generated:end -->

**설명** 항목의 표시 설정만 고칩니다. 자리와 페이지, 순서는 바뀌지 않습니다. 보낸 필드만 바뀌고 `max_height: null` 은 높이 제한을 없앱니다. 등록되지 않은 자리의 항목도 고칠 수 있지만 사이트에는 나가지 않습니다.


### PATCH /api/modules/sirsoft-page/admin/placements/reorder
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.reorder -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.reorder`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | body | string | 예 | 등록된 자리 키 | 순서를 바꿀 자리 |
| ids | body | array | 예 | min 1, 그 자리의 배치 ID, 중복 없음 | 새 순서의 배치 ID 목록 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-page/admin/placements/reorder HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "position": "home_content_bottom",
    "ids": [
        8,
        6,
        7
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드. `items[]` 항목 필드는 목록 조회와 같다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `home_content_bottom` | 순서를 바꾼 자리 키 |
| items | array | `[{"id":8,"position":"home_content_bottom","page_id":78,"p…` | 바뀐 순서의 항목 목록 (`sort_order` 가 1부터 다시 매겨진다) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "화면 노출 순서를 바꿨습니다.",
    "data": {
        "position": "home_content_bottom",
        "items": [
            {
                "id": 8,
                "position": "home_content_bottom",
                "page_id": 78,
                "page": {
                    "id": 78,
                    "slug": "m985-text",
                    "title": "실측 m985-text",
                    "published": true,
                    "url": "/page/m985-text"
                },
                "sort_order": 1,
                "is_active": true,
                "show_title": true,
                "show_more_link": true,
                "max_height": 320,
                "empty_locale": "fallback",
                "abilities": {
                    "can_update": true
                }
            },
            {
                "id": 6,
                "position": "home_content_bottom",
                "page_id": 76,
                "page": {
                    "id": 76,
                    "slug": "m985-short",
                    "title": "실측 m985-short",
                    "published": true,
                    "url": "/page/m985-short"
                },
                "sort_order": 2,
                "is_active": true,
                "show_title": true,
                "show_more_link": false,
                "max_height": null,
                "empty_locale": "hide",
                "abilities": {
                    "can_update": true
                }
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-page.pages.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 등록되지 않은 자리이거나, `ids` 에 그 자리에 없는 배치 ID 또는 겹친 ID 가 있는 경우 |
| 500 | Internal Server Error | 저장 중 예외 |

<!-- @generated:end -->

**설명** 자리 안 순서를 받은 순서대로 다시 매깁니다. `ids` 에 빠진 항목은 그 뒤에 원래 순서대로 놓입니다. 순서는 자리 전체의 배열이라 페이지별 소유 범위는 보지 않고 수정 권한만 봅니다.


### PATCH /api/modules/sirsoft-page/admin/placements
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.bulk -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.bulk`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@bulk`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1, max 200, 존재하는 배치 ID, 중복 없음 | 고른 배치 ID 목록 |
| action | body | string | 예 | `activate`, `deactivate`, `detach` | 켜기, 끄기, 빼기 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-page/admin/placements HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        8
    ],
    "action": "deactivate"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `1` | 바꾼 항목 수 (메시지의 `:count` 에도 같은 값) |
| action | string | `deactivate` | 실행한 동작 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "1개 항목을 변경했습니다.",
    "data": {
        "count": 1,
        "action": "deactivate"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한이 없거나 고른 항목 가운데 소유 범위 밖 페이지가 섞인 경우(전체가 되돌아간다) |
| 422 | Unprocessable Entity | `ids` 가 비었거나 없는 배치 ID 가 섞였거나 `action` 이 허용값이 아닌 경우 — 아무것도 바뀌지 않는다 |
| 500 | Internal Server Error | 저장 중 예외 |

<!-- @generated:end -->

**설명** 고른 항목을 한 번에 켜거나 끄거나 뺍니다. 관리 탭의 일괄 변경 줄이 씁니다. 고르지 않은 항목과 다른 자리의 항목은 건드리지 않습니다. 항목마다 수정과 빼기 훅이 발화하므로 활동 로그도 항목마다 남습니다. 등록되지 않은 자리에 남은 항목에도 쓸 수 있습니다.


### DELETE /api/modules/sirsoft-page/admin/placements/{placement}
<!-- @generated:start:api.modules.sirsoft-page.admin.placements.destroy -->
- **라우트명**: `api.modules.sirsoft-page.admin.placements.destroy`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-page.pages.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| placement | path | integer | 예 | 숫자 | 배치 ID |

**요청 예시**

```http
DELETE /api/modules/sirsoft-page/admin/placements/8 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_`data` 없음._

_`data` 없음 (메시지만 반환)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "페이지를 화면에서 뺐습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한이 없거나 그 항목의 페이지가 소유 범위 밖인 경우 |
| 404 | Not Found | 배치가 없는 경우 |
| 500 | Internal Server Error | 삭제 중 예외 |

<!-- @generated:end -->

**설명** 항목을 자리에서 뺍니다. 페이지는 지워지지 않습니다. 등록되지 않은 자리에 남은 항목도 뺄 수 있습니다.


### GET /api/modules/sirsoft-page/placements
<!-- @generated:start:api.modules.sirsoft-page.placements.index -->
- **라우트명**: `api.modules.sirsoft-page.placements.index`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\User\PublicPagePlacementController@index`
- **인증/권한**: `optional.sanctum` (비로그인 접근 가능)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | query | string | 예 | max 50 | 자리 키 |

**요청 예시**

```http
GET /api/modules/sirsoft-page/placements?position=home_content_top HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `home_content_top` | 조회한 자리 키 |
| items | array | `[{"id":2,"slug":"m985-long","title":"실측 m985-long","conte…` | 그 자리에 내보낼 항목 — `id` 배치 ID / `slug` / `title` 현재 언어 제목 / `content` 현재 언어 본문(빈 번역 처리를 거친 값. 화면이 정화해 그린다) / `content_mode` `html` 또는 `text` / `show_title` / `show_more_link` / `max_height` / `url` 페이지 화면 주소 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "화면 노출 정보를 조회했습니다.",
    "data": {
        "position": "home_content_top",
        "items": [
            {
                "id": 2,
                "slug": "m985-long",
                "title": "실측 m985-long",
                "content": "<p>긴 본문 문단 1 — 높이 제한 실측용 문장입니다.</p><p>긴 본문 문단 2 — 높이 제한 실측용 문장입니다.</p><p>긴 본문 문단 3 — 높이 제한 실측용 문장입니다.</p><p>긴 본문 문단 4…",
                "content_mode": "html",
                "show_title": true,
                "show_more_link": true,
                "max_height": 240,
                "url": "/page/m985-long"
            },
            {
                "id": 5,
                "slug": "m985-script",
                "title": "실측 m985-script",
                "content": "<p>스크립트 주입</p><script>window.__m985_xss=1</script><img src=x onerror=\"window.__m985_xss=2\">",
                "content_mode": "html",
                "show_title": false,
                "show_more_link": false,
                "max_height": null,
                "url": "/page/m985-script"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 422 | Unprocessable Entity | `position` 을 보내지 않은 경우 |
| 500 | Internal Server Error | 조회 중 예외 |

<!-- @generated:end -->

**설명** 운영자가 그 자리에 올린 항목 가운데 **켜져 있고 발행된 페이지만** 순서대로 돌려줍니다. 페이지를 두루 훑는 목록이 아닙니다 — 검색과 쪽나눔이 없고, 미발행 페이지는 조회 권한자에게도 내지 않습니다(미리보기는 `/page/{slug}` 상세의 몫). 현재 언어 본문이 비면 항목 설정대로 그 항목을 빼거나(`hide`) 사이트 기본 언어 본문으로 대신합니다(`fallback`, 그것도 비면 뺌). 등록되지 않은 자리 키는 오류가 아니라 빈 목록입니다. 응답은 자리와 언어마다 60초 캐시하고 배치나 페이지가 바뀌면 곧바로 비웁니다. 사이트의 자리 조각(`home_content_top`, `home_content_bottom`, 다른 확장이 더한 자리)이 씁니다.

### GET /api/modules/sirsoft-page/placements/availability
<!-- @generated:start:api.modules.sirsoft-page.placements.availability -->
- **라우트명**: `api.modules.sirsoft-page.placements.availability`
- **컨트롤러**: `Modules\Sirsoft\Page\Http\Controllers\User\PublicPagePlacementController@availability`
- **인증/권한**: `optional.sanctum` (비로그인 접근 가능)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| paths | query | string | 예 | 쉼표로 이은 주소, 최대 20개 | 열람 가능 여부를 물을 주소 목록 |

**요청 예시**

```http
GET /api/modules/sirsoft-page/placements/availability?paths=%2Fpage%2Fabout%2C%2Fpage%2Ffaq HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| items | object | `{"/page/about":true,"/page/m985-draft":false,"https://exa…` | 주소 → 열람 가능 여부. 키는 요청한 주소 문자열 그대로 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "주소의 열람 가능 여부를 조회했습니다.",
    "data": {
        "items": {
            "/page/about": true,
            "/page/m985-draft": false,
            "https://example.com/terms": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 422 | Unprocessable Entity | `paths` 를 보내지 않았거나 20개를 넘긴 경우 |
| 500 | Internal Server Error | 조회 중 예외 |

<!-- @generated:end -->

**설명** 주소 목록이 지금 열람 가능한지 한 번에 답합니다. 사이트 안 페이지 주소(`/page/{slug}`)만 발행 여부로 판정하고, 외부 주소와 그 밖의 화면 주소는 늘 `true` 입니다(이 API 가 판정할 수 없는 주소의 링크를 숨기지 않기 위함). 템플릿이 푸터와 모바일 메뉴의 문서 링크, 홈 환영 카드의 「더 알아보기」가 없는 페이지를 가리킬 때 그 줄을 그리지 않는 근거로 씁니다. 이 경로는 `GET /pages/{slug}` 보다 먼저 등록돼 있습니다.
