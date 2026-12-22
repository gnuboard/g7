# Exhibition Categories API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Exhibition Categories 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


## 관리자 API

기획전 분류 관리 창의 API 입니다. 기획전 본체는 [exhibitions.md](exhibitions.md), 분류·기획전 이미지 공개 주소는 [exhibition-image.md](exhibition-image.md) 를 봅니다.

### GET /api/modules/sirsoft-ecommerce/admin/exhibition-categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.read`

응답 `data[]`: `{id, name(로케일 맵), name_localized, sort_order, is_active, exhibitions_count}` — 사용 끔 포함, 순서대로.

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/exhibition-categories HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data[]` 배열 항목의 필드 (사용 끔 포함, `sort_order`·ID 순)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `2` | 분류 ID (기본 키) |
| name | object | `{"ko":"시즌 기획","en":"Seasonal"}` | 분류 이름 (로케일 맵) |
| name_localized | string | `시즌 기획` | 분류 이름 (현재 로케일 해석 값) |
| sort_order | integer | `1` | 탭 순서 (작을수록 앞, 0부터) |
| is_active | boolean | `true` | 사용 여부 |
| exhibitions_count | integer | `3` | 이 분류에 속한 기획전 수 |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전 분류를 조회했습니다.",
    "data": []
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.read`)이 없는 경우 |

<!-- @generated:end -->

### POST /api/modules/sirsoft-ecommerce/admin/exhibition-categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

본문 `{name(기본 언어 필수, 최대 50자), is_active?}` — 맨 끝 순서로 추가. 응답(201) 분류 객체. 확장 필터 `sirsoft-ecommerce.exhibition_category.validation_rules`.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition_category.validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/exhibition-categories HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "is_active": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (만든 분류 — 맨 끝 순서)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `2` | 분류 ID (기본 키) |
| name | object | `{"ko":"시즌 기획","en":"Seasonal"}` | 분류 이름 (로케일 맵) |
| name_localized | string | `시즌 기획` | 분류 이름 (현재 로케일 해석 값) |
| sort_order | integer | `1` | 탭 순서 (작을수록 앞, 0부터) |
| is_active | boolean | `true` | 사용 여부 |
| exhibitions_count | integer | `null` | 기획전 수 — 저장 응답은 집계하지 않아 null |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "기획전 분류를 추가했습니다.",
    "data": {
        "id": 4,
        "name": {
            "ko": "브랜드 위크"
        },
        "name_localized": "브랜드 위크",
        "sort_order": 3,
        "is_active": true,
        "exhibitions_count": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

### PUT /api/modules/sirsoft-ecommerce/admin/exhibition-categories/order
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.reorder -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.reorder`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

본문 `{ids: [..]}` — 배열 순서가 탭 순서. 응답 `data[]` 저장 뒤 목록.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | max 200 | 대상 리소스 식별자 배열 (대량 작업 대상) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition_category.reorder_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/exhibition-categories/order HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_목록 응답: `data[]` 배열 항목의 필드 (저장 뒤 전체 분류 — 사용 끔 포함, 새 순서대로)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `2` | 분류 ID (기본 키) |
| name | object | `{"ko":"시즌 기획","en":"Seasonal"}` | 분류 이름 (로케일 맵) |
| name_localized | string | `시즌 기획` | 분류 이름 (현재 로케일 해석 값) |
| sort_order | integer | `1` | 탭 순서 (작을수록 앞, 0부터) |
| is_active | boolean | `true` | 사용 여부 |
| exhibitions_count | integer | `3` | 이 분류에 속한 기획전 수 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전 분류 순서를 저장했습니다.",
    "data": [
        {
            "id": 4,
            "name": {
                "ko": "브랜드 위크"
            },
            "name_localized": "브랜드 위크",
            "sort_order": 0,
            "is_active": true,
            "exhibitions_count": 0
        },
        {
            "id": 2,
            "name": {
                "ko": "시즌 기획",
                "en": "Seasonal"
            },
            "name_localized": "시즌 기획",
            "sort_order": 1,
            "is_active": true,
            "exhibitions_count": 3
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

### PUT /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

본문 `{name?, is_active?}`. 에러 404·422.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | path | integer | 예 | — | 대상 category의 식별자 |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.exhibition_category.validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "is_active": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (고친 분류)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `2` | 분류 ID (기본 키) |
| name | object | `{"ko":"시즌 기획","en":"Seasonal"}` | 분류 이름 (로케일 맵) |
| name_localized | string | `시즌 기획` | 분류 이름 (현재 로케일 해석 값) |
| sort_order | integer | `1` | 탭 순서 (작을수록 앞, 0부터) |
| is_active | boolean | `true` | 사용 여부 |
| exhibitions_count | integer | `null` | 기획전 수 — 저장 응답은 집계하지 않아 null |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전 분류를 수정했습니다.",
    "data": {
        "id": 2,
        "name": {
            "ko": "시즌 기획",
            "en": "Seasonal"
        },
        "name_localized": "시즌 기획",
        "sort_order": 1,
        "is_active": false,
        "exhibitions_count": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

### DELETE /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.exhibition-categories.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.exhibition-categories.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ExhibitionCategoryController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.exhibitions.update`

그 분류의 기획전은 분류 없음(null)이 됩니다. 에러 404.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | path | integer | 예 | — | 대상 category의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/exhibition-categories/{category} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (지운 분류의 ID 만 돌려준다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `2` | 삭제한 분류 ID (경로의 `{category}` 값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전 분류를 삭제했습니다.",
    "data": {
        "id": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.exhibitions.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

---

## 사용자 API

공개 라우트는 `optional.sanctum` + `permission:user,sirsoft-ecommerce.user-products.read` 이다.

### GET /api/modules/sirsoft-ecommerce/exhibition-categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibition-categories.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibition-categories.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionController@categories`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-ecommerce.user-products.read`

사용 중인 분류만 순서대로. `data[]` 는 관리자 분류 객체와 같은 모양.

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibition-categories HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_목록 응답: `data[]` 배열 항목의 필드 (사용 중인 분류만, `sort_order`·ID 순 — 관리자 분류 객체와 같은 모양)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `2` | 분류 ID (기본 키) |
| name | object | `{"ko":"시즌 기획","en":"Seasonal"}` | 분류 이름 (로케일 맵) |
| name_localized | string | `시즌 기획` | 분류 이름 (현재 로케일 해석 값) |
| sort_order | integer | `1` | 탭 순서 (작을수록 앞, 0부터) |
| is_active | boolean | `true` | 사용 여부 (이 목록은 늘 true) |
| exhibitions_count | integer | `3` | 이 분류에 속한 기획전 수 (노출 여부와 무관한 전체 수) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기획전 분류를 조회했습니다.",
    "data": []
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.user-products.read`)이 없는 경우 |

<!-- @generated:end -->

