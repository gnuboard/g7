# Categories API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Categories 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(curl) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-ecommerce/admin/categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@index`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| parent_id | query | string | 아니오 | — | parent 식별자 |
| is_active | query | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| search | query | string | 아니오 | max 100 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| hierarchical | query | boolean | 아니오 | — | true 면 자식을 중첩한 트리 구조로 반환 |
| flat | query | boolean | 아니오 | — | true 면 깊이 들여쓰기를 포함한 평면 리스트로 반환 (TagInput 등에 사용) |
| max_depth | query | integer | 아니오 | min 1, max 10 | 조회할 최대 계층 깊이 제한 (1~10) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/categories?parent_id=%EC%98%88%EC%8B%9C%EA%B0%92&is_active=1&search=%EC%98%88%EC%8B%9C%EA%B0%92&hierarchical=1&flat=1&max_depth=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `29` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"의류","en":"Clothing"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object | `{"ko":"다양한 스타일의 의류 제품","en":"Various styles of clothing p…` | 설명 (다국어 필드는 로케일별 값 객체) |
| localized_name | string | `의류` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| path | string | `29` | 조상부터 자기 자신까지의 ID를 `/`로 이은 materialized path (조상 조회·하위 일괄 선택에 사용) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| is_active | boolean | `true` | active 여부 |
| slug | string | `clothing` | URL 친화 식별자 (slug) |
| seller_email | string\|null | `seller@example.test` | 판매자 이메일 (관리자 응답만 — 공개 분류 응답에는 없다) |
| default_stock_quantity | integer\|null | `10` | 새 상품 기본 재고 (관리자 응답만) |
| extra_fields | object | `{"season":"ss"}` | 분류 추가 항목 값 — 항목 키 → 값. 적은 항목만 있고 없으면 `{}`. 항목은 「환경설정 > 상품 진열」의 분류 추가 항목(상점 전체 한 벌, 집합 `sirsoft-ecommerce.category`)이다 (1.4.3) |
| extra_field_items | array | `[{"key":"season","label":"계절","value":"ss","display":"봄여름"}]` | 분류 추가 항목의 보기용 줄 — 값을 적은 항목만, 항목 순서대로. `label` 은 보는 사람 언어의 항목 이름, `display` 는 선택지 이름 등으로 바꾼 보기 글 (1.4.3) |
| manager_uuids | array | `["9f1c…"]` | 담당 회원 UUID 목록 (관리자 응답만, 1.4.3) |
| managers | array | `[{"uuid":"9f1c…","name":"홍길동","email":"manager@example.test"}]` | 담당 회원 — 「본인만」 범위 관리자가 이 분류와 하위 분류의 상품·그 상품이 든 주문을 보고 고친다 (관리자 응답만, 1.4.3) |
| url | string | `clothing` | SortableMenuItem 표시용 URL (slug 값을 그대로 사용) |
| icon | string | `folder` | 아이콘 식별자 (아이콘 클래스/이름) |
| meta_title | null | `null` | SEO 메타 제목 (검색엔진/소셜 공유 표시 제목, 미설정 시 null) |
| meta_description | null | `null` | SEO 메타 설명 (검색엔진/소셜 공유 표시 요약, 미설정 시 null) |
| created_at | string | `2026-07-30 14:35:46` | 생성 일시 |
| updated_at | string | `2026-07-30 14:35:46` | 최종 수정 일시 |
| images | array | `[]` | 카테고리 이미지 배열 (images 관계 로드 시 — id/hash/download_url(원본)/preview_url(썸네일 기준, 항상 API)/alt_text 등) |
| products_count | integer | `24` | products 개수 (집계) |
| children_count | integer | `0` | children 개수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| extra_field_form | object | `{"fields_version":"…","fields":[{"key":"season","name":"extra_fields.season","type":"choice","label":"계절","required":true}]}` | 분류 폼이 그릴 추가 항목 계약 — 상점 전체에 한 벌이라 목록에 한 번 싣는다. 항목이 없으면 `fields` 가 `[]` (1.4.3) |
| can_assign_managers | boolean | `true` | 담당 회원을 바꿀 수 있는가 (상품 수정 권한 「전체」 범위). 거짓이면 폼이 칸을 잠근다 (1.4.3) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 29,
                "name": {
                    "ko": "의류",
                    "en": "Clothing"
                },
                "description": {
                    "ko": "다양한 스타일의 의류 제품",
                    "en": "Various styles of clothing products"
                },
                "localized_name": "의류",
                "parent_id": null,
                "path": "29",
                "depth": 0,
                "sort_order": 0,
                "is_active": true,
                "slug": "clothing",
                "url": "clothing",
                "icon": "folder",
                "meta_title": null,
                "meta_description": null,
                "created_at": "2026-07-30 14:35:46",
                "updated_at": "2026-07-30 14:35:46",
                "images": [],
                "products_count": 24,
                "children_count": 0,
                "abilities": {
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true
                }
            },
            {
                "id": 38,
                "name": {
                    "ko": "전자기기",
                    "en": "Electronics"
                },
                "description": {
                    "ko": "최신 전자제품과 기기",
                    "en": "Latest electronic products and devices"
                },
                "localized_name": "전자기기",
                "parent_id": null,
                "path": "38",
                "depth": 0,
                "sort_order": 1,
                "is_active": true,
                "slug": "electronics",
                "url": "electronics",
                "icon": "folder",
                "meta_title": null,
                "meta_description": null,
                "created_at": "2026-07-30 14:35:47",
                "updated_at": "2026-07-30 14:35:47",
                "images": [],
                "products_count": 15,
                "children_count": 0,
                "abilities": {
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true
                }
            },
            "... (총 8건 중 2건 표시)"
        ],
        "abilities": {
            "can_create": true,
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자용 카테고리 목록을 조회합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.read` 권한이 필요하며, `CategoryService::getHierarchicalCategories()`가 검증된 필터(`parent_id`/`is_active`/`search`/`max_depth`)를 받아 조회합니다. `hierarchical=true`면 자식을 중첩한 트리, `flat=true`면 평면 리스트(TagInput 등에 사용), 둘 다 없으면 기본 계층 구조를 반환합니다. 각 항목에는 `products_count`·`children_count` 집계와 현재 사용자의 `abilities` 맵이 포함됩니다.


### POST /api/modules/sirsoft-ecommerce/admin/categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@store`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| parent_id | body | string | 아니오 | — | parent 식별자 |
| slug | body | string | 예 | max 200 | URL 친화 식별자 (slug) |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| seller_email | body | email | 아니오 | max 255, 메일을 실제로 보낼 수 있는 형식(이름 부분이 한글인 주소 등은 422) | 판매자 이메일. 이 분류를 대표 분류로 하는 상품에 판매자 이메일이 없을 때 쓴다 |
| default_stock_quantity | body | integer | 아니오 | min 0, max 2147483647 | 새 상품 기본 재고. 이 분류를 대표 분류로 새 상품을 등록할 때 만드는 옵션의 재고. 비우면 1 |
| extra_fields | body | object | 아니오 | 항목마다 그 항목의 유형·필수·제약 규칙(`extra_fields.{키}`) | 분류 추가 항목 값. 보낸 항목만 저장·변경하고, 빈 값은 지운다. 운영자가 만든 항목이 없으면 이 칸은 무시된다 (1.4.3) |
| manager_uuids | body | array | 아니오 | 회원 UUID, 최대 50, 중복 불가. 목록을 바꾸는 것은 상품 수정 권한을 「전체」 범위로 가진 관리자만(아니면 422) — 지금과 같은 목록은 누구나 되보낼 수 있다 | 담당 회원. 보내지 않으면 그대로, 빈 배열이면 비운다 (1.4.3) |
| meta_title | body | string | 아니오 | max 200 | SEO 메타 제목 (검색엔진/소셜 공유 표시 제목) |
| meta_description | body | string | 아니오 | — | SEO 메타 설명 (검색엔진/소셜 공유 표시 요약) |
| temp_key | body | string | 아니오 | UUID | 저장 전 임시 업로드한 이미지를 이 카테고리에 연결하기 위한 FileUploader temp_key |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.category.create_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/categories HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "description": [
        "예시 내용입니다."
    ],
    "parent_id": "예시값",
    "slug": "example-key",
    "is_active": true,
    "meta_title": "예시 제목",
    "meta_description": "예시 내용입니다.",
    "temp_key": "5f0c3a3e-1b2c-4d5e-8f90-a1b2c3d4e5f6"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CategoryResource`). 생성 직후 `fresh(['images'])` 로 재조회하므로 `images` 관계만 포함되고 `parent`/`children` 키는 나타나지 않습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"의류","en":"Clothing"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object\|null | `null` | 설명 (다국어 필드는 로케일별 값 객체, 미설정 시 null) |
| localized_name | string | `의류` | `name` 의 현재 로케일 해석 값 |
| parent_id | integer\|null | `null` | 상위 카테고리 ID (최상위면 null) |
| path | string | `1` | 조상부터 자기 자신까지의 ID를 `/`로 이은 materialized path |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위) |
| sort_order | integer | `0` | 표시 정렬 순서 값 (미지정 시 형제 마지막 순번 자동 부여) |
| is_active | boolean | `true` | 활성 여부 |
| slug | string | `clothing` | URL 친화 식별자 (slug) |
| seller_email | string\|null | `seller@example.test` | 판매자 이메일 (관리자 응답만 — 공개 분류 응답에는 없다) |
| default_stock_quantity | integer\|null | `10` | 새 상품 기본 재고 (관리자 응답만) |
| extra_fields | object | `{"season":"ss"}` | 분류 추가 항목 값 — 항목 키 → 값. 적은 항목만 있고 없으면 `{}`. 항목은 「환경설정 > 상품 진열」의 분류 추가 항목(상점 전체 한 벌, 집합 `sirsoft-ecommerce.category`)이다 (1.4.3) |
| extra_field_items | array | `[{"key":"season","label":"계절","value":"ss","display":"봄여름"}]` | 분류 추가 항목의 보기용 줄 — 값을 적은 항목만, 항목 순서대로. `label` 은 보는 사람 언어의 항목 이름, `display` 는 선택지 이름 등으로 바꾼 보기 글 (1.4.3) |
| manager_uuids | array | `["9f1c…"]` | 담당 회원 UUID 목록 (관리자 응답만, 1.4.3) |
| managers | array | `[{"uuid":"9f1c…","name":"홍길동","email":"manager@example.test"}]` | 담당 회원 — 「본인만」 범위 관리자가 이 분류와 하위 분류의 상품·그 상품이 든 주문을 보고 고친다 (관리자 응답만, 1.4.3) |
| url | string | `clothing` | SortableMenuItem 표시용 URL (slug 값을 그대로 사용) |
| icon | string | `folder` | SortableMenuList 표시용 아이콘 (리소스에서 고정값 `folder`) |
| meta_title | string\|null | `null` | SEO 메타 제목 (미설정 시 null) |
| meta_description | string\|null | `null` | SEO 메타 설명 (미설정 시 null) |
| created_at | string | `2026-07-08 01:44:49` | 생성 일시 — 보는 사람 시간대 (`Y-m-d H:i:s`) |
| updated_at | string | `2026-07-08 01:44:49` | 최종 수정 일시 — 보는 사람 시간대 (`Y-m-d H:i:s`) |
| images | array | `[]` | 카테고리 이미지 배열 (각 항목: id/hash/original_filename/mime_type/size/size_formatted/download_url(원본)/preview_url(썸네일 기준, 항상 API)/order/is_image/alt_text). `temp_key` 로 연결된 임시 이미지가 여기에 포함됨 |
| products_count | integer | `0` | 연결된 상품 개수 (집계) |
| children_count | integer | `0` | 하위 카테고리 개수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "카테고리가 등록되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "API 문서 샘플 카테고리",
            "en": "API Doc Sample Category"
        },
        "description": null,
        "localized_name": "API 문서 샘플 카테고리",
        "parent_id": null,
        "path": "1",
        "depth": 0,
        "sort_order": 0,
        "is_active": true,
        "slug": "apidoc-sample-category",
        "url": "apidoc-sample-category",
        "icon": "folder",
        "meta_title": null,
        "meta_description": null,
        "created_at": "2026-07-08 01:44:49",
        "updated_at": "2026-07-08 01:44:49",
        "images": [],
        "products_count": 0,
        "children_count": 0,
        "abilities": {
            "can_create": true,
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.create`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 새 카테고리를 생성합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.create` 권한이 필요하며, `CategoryService::createCategory()`가 검증된 데이터로 저장한 뒤 `CategoryResource`를 201로 반환합니다. `name`(다국어 배열)과 `slug`는 필수이고, `parent_id`를 지정하면 해당 카테고리의 하위로 배치되어 path/depth가 계산됩니다. `temp_key`로 사전 업로드해 둔 임시 이미지를 이 시점에 카테고리에 연결할 수 있으며, `sirsoft-ecommerce.category.create_validation_rules` 필터로 확장이 추가 파라미터를 검증에 주입할 수 있습니다. 다국어 `name` 에서 사이트 기본 언어(환경설정 「기본 언어」) 값을 비우면 422 오류가 칸 이름과 언어 이름을 함께 알립니다(「카테고리명의 한국어(ko) 값은 필수입니다.」 / "The English (en) value of the Category Name field is required.").


### POST /api/modules/sirsoft-ecommerce/admin/categories/images
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.images.upload-temp -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.images.upload-temp`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@uploadImage`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.create|sirsoft-ecommerce.categories.update,false`
- **권한 메모(1.3.0)**: 임시 업로드는 등록 화면도 쓰므로 `categories.create` 또는 `categories.update`(OR) 로 판정한다.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| file | body | file | 예 | 이미지(`jpeg`, `png`, `jpg`, `gif`, `webp`), max 10240 | 업로드 파일 (svg 는 422) |
| temp_key | body | string | 아니오 | UUID | 사전 업로드한 임시 이미지를 이 카테고리에 연결하기 위한 FileUploader temp_key |
| collection | body | string | 아니오 | max 100 | 첨부 컬렉션 그룹명 (첨부를 용도별로 묶는 키, 미지정 시 `main`) |
| alt_text | body | array | 아니오 | — | 이미지 대체 텍스트 (접근성/이미지 미표시 시 대체 문구) |
| alt_text.ko | body | string | 아니오 | max 255 | 이미지 대체 텍스트 (접근성/이미지 미표시 시 대체 문구) — `ko` 로케일 값 |
| alt_text.en | body | string | 아니오 | max 255 | 이미지 대체 텍스트 (접근성/이미지 미표시 시 대체 문구) — `en` 로케일 값 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.category-image.filter_upload_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/categories/images HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: multipart/form-data; boundary=----G7ExampleBoundary

------G7ExampleBoundary
Content-Disposition: form-data; name="file"; filename="example.pdf"
Content-Type: application/octet-stream

(바이너리 파일 내용)
------G7ExampleBoundary
Content-Disposition: form-data; name="temp_key"

5f0c3a3e-1b2c-4d5e-8f90-a1b2c3d4e5f6
------G7ExampleBoundary
Content-Disposition: form-data; name="collection"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="alt_text"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="alt_text.ko"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="alt_text.en"

예시값
------G7ExampleBoundary--
```

**응답 필드** (`data` 내부)

_단건 응답: FileUploader 컴포넌트가 `response.data?.data` 형식을 기대하므로 컨트롤러가 `data` 안에 한 번 더 `data` 객체를 감싸 반환합니다. 아래는 `data.data` 객체의 필드입니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 업로드된 카테고리 이미지의 기본 키 |
| hash | string | `9f2c1b8e4a7d` | 이미지 고유 해시 (영숫자 12자, 서빙 URL `category-image/{hash}` 식별자) |
| original_filename | string | `banner.png` | 업로드 당시의 원본 파일명 |
| mime_type | string | `image/png` | 파일 MIME 타입 |
| size | integer | `102400` | 파일 크기 (바이트) |
| size_formatted | string | `100 KB` | 사람이 읽기 쉬운 형식으로 변환한 파일 크기 |
| download_url | string | `/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d` | 원본 URL — 공개 자산 디스크면 직접 주소(CDN), 아니면 API 서빙 경로 |
| preview_url | string | `/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d` | 썸네일 기준 URL — 항상 API 서빙 경로. 업로더 미리보기가 이 주소에 규격을 붙인다 |
| order | integer | `1` | 이미지 표시 순서 (`sort_order`, 미설정 시 1) |
| is_image | boolean | `true` | MIME 타입이 `image/` 로 시작하는지 여부 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "이미지가 업로드되었습니다.",
    "data": {
        "data": {
            "id": 1,
            "hash": "9f2c1b8e4a7d",
            "original_filename": "banner.png",
            "mime_type": "image/png",
            "size": 102400,
            "size_formatted": "100 KB",
            "download_url": "/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d",
            "preview_url": "/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d",
            "order": 1,
            "is_image": true
        }
    }
}
```

> `message` 는 `sirsoft-ecommerce::messages.category_images.uploaded` 키의 번역문(「이미지가 업로드되었습니다.」)입니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 파일 저장 중 도메인 규칙 위반 (대상 카테고리 부재 등 — `exceptions.category_not_found` 같은 예외별 구체 키로 응답) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.create\|sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). `file` 은 필수이며 `jpeg,png,jpg,gif,webp` 이미지만 허용(`image` 규칙 — svg 는 422), 최대 10MB |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 카테고리에 아직 귀속되지 않은 이미지를 임시로 업로드합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.create` 또는 `sirsoft-ecommerce.categories.update` 권한(OR)이 필요하며, path에 `categoryId`가 없으므로 `CategoryImageService::upload()`가 `temp_key` 기준의 임시 이미지로 저장합니다. 카테고리 생성/수정 폼에서 저장 전에 이미지를 먼저 올릴 때 사용하며, 이후 store/update 요청에 같은 `temp_key`를 전달하면 해당 카테고리에 연결됩니다. 응답은 FileUploader 컴포넌트가 기대하는 `data.data` 형식으로 업로드 이미지의 id/hash/download_url 등을 201로 반환합니다.


### PATCH /api/modules/sirsoft-ecommerce/admin/categories/images/reorder
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.images.reorder -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.images.reorder`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@reorderImages`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| order | body | array | 예 | min 1 | 이미지 순서 배열 (각 항목 `{id, order}` — 이미지 id별 새 정렬 순서) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.category-image.filter_reorder_validation_rules`).

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/categories/images/reorder HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "order": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "이미지 순서가 변경되었습니다."
}
```

> `message` 는 `sirsoft-ecommerce::messages.category_images.reordered` 키의 번역문(「이미지 순서가 변경되었습니다.」)입니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 순서 갱신 처리 중 도메인 규칙 위반 (`exceptions.category_not_found` 같은 예외별 구체 키로 응답) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). `order` 는 1건 이상 필수이며 각 항목에 정수 `id` 와 0 이상의 정수 `order` 가 필요 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 카테고리 이미지들의 표시 순서를 일괄 변경합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.update` 권한이 필요하며, `order` 배열(각 항목 `{id, order}`)을 받아 컨트롤러가 `id => order` 맵으로 변환한 뒤 `CategoryImageService::reorder()`에 전달합니다. 여러 이미지를 등록한 카테고리에서 드래그로 순서를 재배열할 때 사용하며, `sirsoft-ecommerce.category-image.filter_reorder_validation_rules` 필터로 확장이 검증 규칙을 추가할 수 있습니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/categories/images/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.images.delete -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.images.delete`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@deleteImage`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/categories/images/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "이미지가 삭제되었습니다."
}
```

> `message` 는 `sirsoft-ecommerce::messages.category_images.deleted` 키의 번역문(「이미지가 삭제되었습니다.」)입니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 이미지 삭제 처리 중 도메인 규칙 위반 (`exceptions.category_not_found` 같은 예외별 구체 키로 응답) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 404 | Not Found | path 의 이미지 `id` 에 해당하는 카테고리 이미지가 없는 경우 (`messages.category_images.not_found`) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 카테고리 이미지 1건을 삭제합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.update` 권한이 필요하며, path의 이미지 `id`로 `CategoryImageService::delete()`를 호출해 레코드와 저장 파일을 제거합니다. 대상 이미지가 존재하지 않으면 404를 반환합니다. 카테고리 편집 화면에서 등록된 이미지나 임시 업로드 이미지를 개별 제거할 때 사용합니다.


### PUT /api/modules/sirsoft-ecommerce/admin/categories/order
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.reorder -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.reorder`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@reorder`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| parent_menus | body | array | 아니오 | — | 최상위 카테고리 순서 배열 (SortableMenuList — 각 항목 `{id, order}`, child_menus 없으면 필수) |
| child_menus | body | array | 아니오 | — | 부모 ID별 자식 카테고리 순서 맵 (`{부모id: [{id, order}, ...]}`, parent_menus 없으면 필수) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.category.reorder_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/categories/order HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "parent_menus": [
        "예시값"
    ],
    "child_menus": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "sirsoft-ecommerce::messages.categories.order_updated"
}
```

> `message` 는 `sirsoft-ecommerce::messages.categories.order_updated` 키의 번역문(「카테고리 순서가 변경되었습니다.」)입니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 순서 갱신 트랜잭션 중 도메인 규칙 위반 (순환 참조·대상 부재 등 — 예외별 구체 키로 응답) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). `parent_menus` / `child_menus` 중 최소 하나가 필요하며, 각 항목의 `id` 는 실제 존재하는 카테고리여야 하고 `order` 는 0 이상의 정수 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 카테고리 트리 전체의 배치(부모-자식 관계와 정렬 순서)를 일괄 갱신합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.update` 권한이 필요하며, SortableMenuList 컴포넌트가 보내는 `parent_menus`/`child_menus` 형식을 컨트롤러가 `{id, parent_id, sort_order}` 목록으로 변환해 `CategoryService::reorder()`(트랜잭션)에 전달합니다. `parent_id`가 바뀐 항목은 depth와 materialized path가 함께 재계산됩니다. 관리자 카테고리 관리 화면에서 드래그 앤 드롭으로 계층 구조를 재정렬할 때 사용합니다. `child_menus`의 각 항목은 지정한 부모의 조상이 될 수 없습니다 — 순환이 만들어지는 이동은 422(`child_menus.{parentId}.{index}.id`)로 거절됩니다.


### GET /api/modules/sirsoft-ecommerce/admin/categories/tree
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.tree -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.tree`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@tree`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/categories/tree HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `29` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"의류","en":"Clothing"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object | `{"ko":"다양한 스타일의 의류 제품","en":"Various styles of clothing p…` | 설명 (다국어 필드는 로케일별 값 객체) |
| localized_name | string | `의류` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| path | string | `29` | 조상부터 자기 자신까지의 ID를 `/`로 이은 materialized path (조상 조회·하위 일괄 선택에 사용) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| is_active | boolean | `true` | active 여부 |
| slug | string | `clothing` | URL 친화 식별자 (slug) |
| seller_email | string\|null | `seller@example.test` | 판매자 이메일 (관리자 응답만 — 공개 분류 응답에는 없다) |
| default_stock_quantity | integer\|null | `10` | 새 상품 기본 재고 (관리자 응답만) |
| extra_fields | object | `{"season":"ss"}` | 분류 추가 항목 값 — 항목 키 → 값. 적은 항목만 있고 없으면 `{}`. 항목은 「환경설정 > 상품 진열」의 분류 추가 항목(상점 전체 한 벌, 집합 `sirsoft-ecommerce.category`)이다 (1.4.3) |
| extra_field_items | array | `[{"key":"season","label":"계절","value":"ss","display":"봄여름"}]` | 분류 추가 항목의 보기용 줄 — 값을 적은 항목만, 항목 순서대로. `label` 은 보는 사람 언어의 항목 이름, `display` 는 선택지 이름 등으로 바꾼 보기 글 (1.4.3) |
| manager_uuids | array | `["9f1c…"]` | 담당 회원 UUID 목록 (관리자 응답만, 1.4.3) |
| managers | array | `[{"uuid":"9f1c…","name":"홍길동","email":"manager@example.test"}]` | 담당 회원 — 「본인만」 범위 관리자가 이 분류와 하위 분류의 상품·그 상품이 든 주문을 보고 고친다 (관리자 응답만, 1.4.3) |
| url | string | `clothing` | SortableMenuItem 표시용 URL (slug 값을 그대로 사용) |
| icon | string | `folder` | 아이콘 식별자 (아이콘 클래스/이름) |
| meta_title | null | `null` | SEO 메타 제목 (검색엔진/소셜 공유 표시 제목, 미설정 시 null) |
| meta_description | null | `null` | SEO 메타 설명 (검색엔진/소셜 공유 표시 요약, 미설정 시 null) |
| created_at | string | `2026-07-30 14:35:46` | 생성 일시 |
| updated_at | string | `2026-07-30 14:35:46` | 최종 수정 일시 |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| children | array | `[{"id":30,"name":{"ko":"남성","en":"Men"},"description":{"k…` | 하위 항목 배열 (계층 트리 — children 관계 파생) |
| images | array | `[]` | 카테고리 이미지 배열 (images 관계 로드 시 — id/hash/download_url(원본)/preview_url(썸네일 기준, 항상 API)/alt_text 등) |
| products_count | integer | `24` | products 개수 (집계) |
| children_count | integer | `2` | children 개수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| extra_field_form | object | `{"fields_version":"…","fields":[{"key":"season","name":"extra_fields.season","type":"choice","label":"계절","required":true}]}` | 분류 폼이 그릴 추가 항목 계약 — 상점 전체에 한 벌이라 목록에 한 번 싣는다. 항목이 없으면 `fields` 가 `[]` (1.4.3) |
| can_assign_managers | boolean | `true` | 담당 회원을 바꿀 수 있는가 (상품 수정 권한 「전체」 범위). 거짓이면 폼이 칸을 잠근다 (1.4.3) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 29,
                "name": {
                    "ko": "의류",
                    "en": "Clothing"
                },
                "description": {
                    "ko": "다양한 스타일의 의류 제품",
                    "en": "Various styles of clothing products"
                },
                "localized_name": "의류",
                "parent_id": null,
                "...": "(17개 키 생략, 총 22개)"
            },
            {
                "id": 38,
                "name": {
                    "ko": "전자기기",
                    "en": "Electronics"
                },
                "description": {
                    "ko": "최신 전자제품과 기기",
                    "en": "Latest electronic products and devices"
                },
                "localized_name": "전자기기",
                "parent_id": null,
                "...": "(17개 키 생략, 총 22개)"
            },
            "... (총 8건 중 2건 표시)"
        ],
        "abilities": {
            "can_create": true,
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.read`)이 없는 경우 |

<!-- @generated:end -->

**설명** 상품 등록 폼용 카테고리 트리를 조회합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.read` 권한이 필요하며, 별도 파라미터 없이 `CategoryService::getHierarchicalCategories(['hierarchical' => true, 'is_active' => true])`를 호출해 활성 카테고리만 자식을 중첩한 트리로 반환합니다. index 엔드포인트와 달리 필터를 받지 않고 항상 활성 트리를 반환하므로, 상품 작성/수정 시 카테고리 선택 UI를 채우는 용도로 사용됩니다.


### POST /api/modules/sirsoft-ecommerce/admin/categories/{categoryId}/images
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.images.upload -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.images.upload`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@uploadImage`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| categoryId | path | integer | 예 | — | 대상 category의 식별자 |
| file | body | file | 예 | 이미지(`jpeg`, `png`, `jpg`, `gif`, `webp`), max 10240 | 업로드 파일 (svg 는 422) |
| temp_key | body | string | 아니오 | UUID | 사전 업로드한 임시 이미지를 이 카테고리에 연결하기 위한 FileUploader temp_key |
| collection | body | string | 아니오 | max 100 | 첨부 컬렉션 그룹명 (첨부를 용도별로 묶는 키, 미지정 시 `main`) |
| alt_text | body | array | 아니오 | — | 이미지 대체 텍스트 (접근성/이미지 미표시 시 대체 문구) |
| alt_text.ko | body | string | 아니오 | max 255 | 이미지 대체 텍스트 (접근성/이미지 미표시 시 대체 문구) — `ko` 로케일 값 |
| alt_text.en | body | string | 아니오 | max 255 | 이미지 대체 텍스트 (접근성/이미지 미표시 시 대체 문구) — `en` 로케일 값 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.category-image.filter_upload_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/categories/{categoryId}/images HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: multipart/form-data; boundary=----G7ExampleBoundary

------G7ExampleBoundary
Content-Disposition: form-data; name="file"; filename="example.pdf"
Content-Type: application/octet-stream

(바이너리 파일 내용)
------G7ExampleBoundary
Content-Disposition: form-data; name="temp_key"

5f0c3a3e-1b2c-4d5e-8f90-a1b2c3d4e5f6
------G7ExampleBoundary
Content-Disposition: form-data; name="collection"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="alt_text"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="alt_text.ko"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="alt_text.en"

예시값
------G7ExampleBoundary--
```

**응답 필드** (`data` 내부)

_단건 응답: FileUploader 컴포넌트가 `response.data?.data` 형식을 기대하므로 컨트롤러가 `data` 안에 한 번 더 `data` 객체를 감싸 반환합니다. 아래는 `data.data` 객체의 필드입니다 (임시 업로드 엔드포인트와 동일 형식, 다만 이미지가 path 의 `categoryId` 에 즉시 귀속됩니다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 업로드된 카테고리 이미지의 기본 키 |
| hash | string | `9f2c1b8e4a7d` | 이미지 고유 해시 (영숫자 12자, 서빙 URL `category-image/{hash}` 식별자) |
| original_filename | string | `banner.png` | 업로드 당시의 원본 파일명 |
| mime_type | string | `image/png` | 파일 MIME 타입 |
| size | integer | `102400` | 파일 크기 (바이트) |
| size_formatted | string | `100 KB` | 사람이 읽기 쉬운 형식으로 변환한 파일 크기 |
| download_url | string | `/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d` | 원본 URL — 공개 자산 디스크면 직접 주소(CDN), 아니면 API 서빙 경로 |
| preview_url | string | `/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d` | 썸네일 기준 URL — 항상 API 서빙 경로. 업로더 미리보기가 이 주소에 규격을 붙인다 |
| order | integer | `1` | 이미지 표시 순서 (`sort_order`, 미설정 시 1) |
| is_image | boolean | `true` | MIME 타입이 `image/` 로 시작하는지 여부 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "이미지가 업로드되었습니다.",
    "data": {
        "data": {
            "id": 2,
            "hash": "9f2c1b8e4a7d",
            "original_filename": "banner.png",
            "mime_type": "image/png",
            "size": 102400,
            "size_formatted": "100 KB",
            "download_url": "/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d",
            "preview_url": "/api/modules/sirsoft-ecommerce/category-image/9f2c1b8e4a7d",
            "order": 1,
            "is_image": true
        }
    }
}
```

> `message` 는 `sirsoft-ecommerce::messages.category_images.uploaded` 키의 번역문(「이미지가 업로드되었습니다.」)입니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 파일 저장 중 도메인 규칙 위반 (대상 카테고리 부재 등 — `exceptions.category_not_found` 같은 예외별 구체 키로 응답) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 404 | Not Found | `categoryId` 가 숫자가 아니라 라우트가 맞지 않는 경우 (`where('categoryId', '[0-9]+')`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). `file` 은 필수이며 `jpeg,png,jpg,gif,webp` 이미지만 허용(`image` 규칙 — svg 는 422), 최대 10MB |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 특정 카테고리(path의 `categoryId`)에 이미지 1건을 업로드해 즉시 귀속시킵니다. `auth:sanctum` + `sirsoft-ecommerce.categories.update` 권한이 필요하며, `CategoryImageService::upload()`가 `categoryId`와 함께 파일을 저장하므로 임시 업로드와 달리 해당 카테고리에 바로 연결됩니다. 카테고리 존재를 따로 확인하지 않으므로 없는 `categoryId` 는 404 가 아니라 저장 단계(외래 키) 예외로 500 이 되고, 응답은 FileUploader가 기대하는 `data.data` 형식으로 업로드 이미지 정보를 201로 반환합니다. 이미 존재하는 카테고리를 편집하며 이미지를 추가할 때 사용합니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/categories/{category}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@destroy`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | path | integer | 예 | — | 분류 필터 (해당 분류의 항목만 조회) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/categories/{category} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 삭제 결과 요약 (`data` 객체)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| category_id | integer | `12` | 삭제된 카테고리의 기본 키 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리가 삭제되었습니다.",
    "data": {
        "category_id": 12
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.delete`)이 없는 경우 |
| 400 | Bad Request | 해당 카테고리가 없거나(`exceptions.category_not_found`), 하위 카테고리(`exceptions.category_has_children`)·연결 상품(`exceptions.category_has_products`)이 있어 삭제가 차단된 경우 |
| 404 | Not Found | path 파라미터 형식이 라우트에 매칭되지 않는 경우 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 카테고리 1건을 삭제합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.delete` 권한이 필요하며, `CategoryService::deleteCategory()`가 삭제 전 안전 검사를 수행합니다. 하위 카테고리가 있거나 연결된 상품이 존재하면 예외가 발생해 삭제가 차단되고 400 오류(사유별 구체 키)가 반환되므로, 자식과 상품을 먼저 정리해야 삭제할 수 있습니다. 대상이 없으면 400(`category_not_found`)을 반환합니다.


### PUT /api/modules/sirsoft-ecommerce/admin/categories/{category}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@update`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | path | integer | 예 | — | 분류 필터 (해당 분류의 항목만 조회) |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| parent_id | body | string | 아니오 | — | parent 식별자 |
| slug | body | string | 예 | max 200 | URL 친화 식별자 (slug) |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| seller_email | body | email | 아니오 | max 255, 메일을 실제로 보낼 수 있는 형식(이름 부분이 한글인 주소 등은 422) | 판매자 이메일. 이 분류를 대표 분류로 하는 상품에 판매자 이메일이 없을 때 쓴다 |
| default_stock_quantity | body | integer | 아니오 | min 0, max 2147483647 | 새 상품 기본 재고. 이 분류를 대표 분류로 새 상품을 등록할 때 만드는 옵션의 재고. 비우면 1 |
| extra_fields | body | object | 아니오 | 항목마다 그 항목의 유형·필수·제약 규칙(`extra_fields.{키}`) | 분류 추가 항목 값. 보낸 항목만 저장·변경하고, 빈 값은 지운다. 운영자가 만든 항목이 없으면 이 칸은 무시된다 (1.4.3) |
| manager_uuids | body | array | 아니오 | 회원 UUID, 최대 50, 중복 불가. 목록을 바꾸는 것은 상품 수정 권한을 「전체」 범위로 가진 관리자만(아니면 422) — 지금과 같은 목록은 누구나 되보낼 수 있다 | 담당 회원. 보내지 않으면 그대로, 빈 배열이면 비운다 (1.4.3) |
| meta_title | body | string | 아니오 | max 200 | SEO 메타 제목 (검색엔진/소셜 공유 표시 제목) |
| meta_description | body | string | 아니오 | — | SEO 메타 설명 (검색엔진/소셜 공유 표시 요약) |
| temp_key | body | string | 아니오 | UUID | 저장 전 임시 업로드한 이미지를 이 카테고리에 연결하기 위한 FileUploader temp_key |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.category.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/categories/{category} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "description": [
        "예시 내용입니다."
    ],
    "parent_id": "예시값",
    "slug": "example-key",
    "is_active": true,
    "meta_title": "예시 제목",
    "meta_description": "예시 내용입니다.",
    "temp_key": "5f0c3a3e-1b2c-4d5e-8f90-a1b2c3d4e5f6"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CategoryResource`). 수정 직후 `fresh(['images'])` 로 재조회하므로 `images` 관계만 포함되고 `parent`/`children` 키는 나타나지 않습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"의류","en":"Clothing"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| description | object\|null | `null` | 설명 (다국어 필드는 로케일별 값 객체, 미설정 시 null) |
| localized_name | string | `의류` | `name` 의 현재 로케일 해석 값 |
| parent_id | integer\|null | `null` | 상위 카테고리 ID (변경 시 depth/path 재계산) |
| path | string | `1` | 조상부터 자기 자신까지의 ID를 `/`로 이은 materialized path |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위) |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| is_active | boolean | `true` | 활성 여부 |
| slug | string | `clothing` | URL 친화 식별자 (slug) |
| seller_email | string\|null | `seller@example.test` | 판매자 이메일 (관리자 응답만 — 공개 분류 응답에는 없다) |
| default_stock_quantity | integer\|null | `10` | 새 상품 기본 재고 (관리자 응답만) |
| extra_fields | object | `{"season":"ss"}` | 분류 추가 항목 값 — 항목 키 → 값. 적은 항목만 있고 없으면 `{}`. 항목은 「환경설정 > 상품 진열」의 분류 추가 항목(상점 전체 한 벌, 집합 `sirsoft-ecommerce.category`)이다 (1.4.3) |
| extra_field_items | array | `[{"key":"season","label":"계절","value":"ss","display":"봄여름"}]` | 분류 추가 항목의 보기용 줄 — 값을 적은 항목만, 항목 순서대로. `label` 은 보는 사람 언어의 항목 이름, `display` 는 선택지 이름 등으로 바꾼 보기 글 (1.4.3) |
| manager_uuids | array | `["9f1c…"]` | 담당 회원 UUID 목록 (관리자 응답만, 1.4.3) |
| managers | array | `[{"uuid":"9f1c…","name":"홍길동","email":"manager@example.test"}]` | 담당 회원 — 「본인만」 범위 관리자가 이 분류와 하위 분류의 상품·그 상품이 든 주문을 보고 고친다 (관리자 응답만, 1.4.3) |
| url | string | `clothing` | SortableMenuItem 표시용 URL (slug 값을 그대로 사용) |
| icon | string | `folder` | SortableMenuList 표시용 아이콘 (리소스에서 고정값 `folder`) |
| meta_title | string\|null | `null` | SEO 메타 제목 (미설정 시 null) |
| meta_description | string\|null | `null` | SEO 메타 설명 (미설정 시 null) |
| created_at | string | `2026-07-08 01:44:49` | 생성 일시 — 보는 사람 시간대 (`Y-m-d H:i:s`) |
| updated_at | string | `2026-07-08 06:00:17` | 최종 수정 일시 — 보는 사람 시간대 (`Y-m-d H:i:s`) |
| images | array | `[]` | 카테고리 이미지 배열 (각 항목: id/hash/original_filename/mime_type/size/size_formatted/download_url(원본)/preview_url(썸네일 기준, 항상 API)/order/is_image/alt_text) |
| products_count | integer | `0` | 연결된 상품 개수 (집계) |
| children_count | integer | `0` | 하위 카테고리 개수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리가 수정되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "API 문서 샘플 카테고리",
            "en": "API Doc Sample Category"
        },
        "description": null,
        "localized_name": "API 문서 샘플 카테고리",
        "parent_id": null,
        "path": "1",
        "depth": 0,
        "sort_order": 0,
        "is_active": true,
        "slug": "apidoc-sample-category",
        "url": "apidoc-sample-category",
        "icon": "folder",
        "meta_title": null,
        "meta_description": null,
        "created_at": "2026-07-08 01:44:49",
        "updated_at": "2026-07-08 06:00:17",
        "images": [],
        "products_count": 0,
        "children_count": 0,
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 대상 카테고리가 없거나(`exceptions.category_not_found`) 수정 트랜잭션 중 도메인 규칙 위반 (예외별 구체 키로 응답) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터 형식이 라우트에 매칭되지 않는 경우 (`whereNumber('category')`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 기존 카테고리(path의 `category`)를 수정합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.update` 권한이 필요하며, `CategoryService::updateCategory()`가 검증된 데이터로 갱신한 뒤 `CategoryResource`를 반환합니다. `name`과 `slug`는 필수이고, `parent_id`를 변경하면 계층 위치(path/depth)가 재계산됩니다. `temp_key`로 임시 업로드한 이미지를 이 시점에 연결할 수 있으며, 대상이 없거나 도메인 규칙 위반이면 400(`category_not_found` 등 사유별 키), 그 밖의 예외는 500을 반환합니다. `sirsoft-ecommerce.category.update_validation_rules` 필터로 확장이 검증 규칙을 추가할 수 있습니다. `parent_id`에는 자기 자신이나 자신의 하위 카테고리를 지정할 수 없습니다 — 순환이 만들어지는 요청은 422(`parent_id`)로 거절됩니다. 다국어 `name` 에서 사이트 기본 언어(환경설정 「기본 언어」) 값을 비우면 422 오류가 칸 이름과 언어 이름을 함께 알립니다(「카테고리명의 한국어(ko) 값은 필수입니다.」 / "The English (en) value of the Category Name field is required.").


### GET /api/modules/sirsoft-ecommerce/admin/categories/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@show`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/categories/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CategoryResource`). 필드 구성은 이 문서의 **PUT /api/modules/sirsoft-ecommerce/admin/categories/{id} (카테고리 수정)** 응답 필드 표와 동일합니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리 정보를 조회했습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "API 문서 샘플 카테고리",
            "en": "API Doc Sample Category"
        },
        "description": null,
        "localized_name": "API 문서 샘플 카테고리",
        "parent_id": null,
        "path": "1",
        "depth": 0,
        "sort_order": 0,
        "is_active": true,
        "slug": "apidoc-sample-category",
        "url": "apidoc-sample-category",
        "icon": "folder",
        "meta_title": null,
        "meta_description": null,
        "created_at": "2026-07-08 01:44:49",
        "updated_at": "2026-07-08 06:00:17",
        "images": [],
        "products_count": 0,
        "children_count": 0,
        "abilities": {
            "can_create": true,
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 카테고리 1건의 상세 정보를 조회합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.read` 권한이 필요하며, path의 `id`로 `CategoryService::getCategory()`를 호출해 단건을 `CategoryResource`로 반환합니다. 응답에는 부모(`parent`)·자식(`children`)·이미지(`images`) 관계와 `products_count`·`children_count` 집계, 현재 사용자의 `abilities` 맵이 포함됩니다. 대상 카테고리가 없으면 404를 반환합니다.


### GET /api/modules/sirsoft-ecommerce/admin/categories/{category}/product-order
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.product-order.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.product-order.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@productOrder`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | path | integer | 예 | — | 대상 category의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/categories/{category}/product-order HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data[]`, 진열 순서)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| product_id | integer | 상품 ID |
| sort_order | integer | 순서(0부터) |
| product_code | string | 상품 코드 |
| name | string | 상품명(요청 언어) |
| thumbnail_url | string\|null | 대표 이미지 |
| sales_status / sales_status_label | string | 판매상태 |
| display_status | string | 전시상태 |
| is_listable | boolean | 사용자 목록에 실리는지(전시 중·판매중지 아님) |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "분류 상품 순서를 조회했습니다.",
    "data": []
}
```

**에러 응답** — 401, 403(조회 권한 없음), 404(없는 분류), 500(`exceptions.operation_failed` — 「작업 처리 중 오류가 발생했습니다.」).



<!-- @generated:end -->

**설명** 분류 화면 「기본순」에서 맨 앞에 세울 상품 순서를 조회합니다(1.4.3). 지금도 그 분류(하위 분류 포함)에 속한 상품만 돌려줍니다 — 분류를 옮긴 상품의 줄은 남아 있어도 빠집니다.

### PUT /api/modules/sirsoft-ecommerce/admin/categories/{category}/product-order
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.product-order.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.product-order.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@updateProductOrder`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| product_ids | body | array | 예(빈 배열 허용) | 최대 100, 중복 불가, 그 분류 또는 하위 분류에 속한 상품 | 진열 순서(전체 교체, 빈 배열이면 순서 지정 해제) |

> 확장 필터: `sirsoft-ecommerce.category.product_order_validation_rules`. 훅: `sirsoft-ecommerce.category.before_update_product_order` · `after_update_product_order`(분류, 저장 뒤 ID 순서, 저장 전 ID 순서).

**응답** — 조회와 같은 `data[]`.

**에러 응답** — 403, 404, 422(`product_ids` 101개 이상, `product_ids.N` 범위 밖·없는 상품·중복), 500(`messages.categories.product_order_failed` — 「분류 상품 순서를 저장하지 못했습니다.」).
<!-- @generated:end -->

**설명** 저장하면 분류·쇼핑몰 목록 화면의 검색봇 캐시를 비우고 활동 로그(`category.update_product_order`)를 남깁니다. 상품·분류를 지우면 그 줄도 지웁니다.

### PATCH /api/modules/sirsoft-ecommerce/admin/categories/{id}/toggle-status
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.categories.toggle-status -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.categories.toggle-status`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\CategoryController@toggleStatus`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-ecommerce.categories.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/categories/{id}/toggle-status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CategoryResource`). 필드 구성은 이 문서의 **PUT /api/modules/sirsoft-ecommerce/admin/categories/{id} (카테고리 수정)** 응답 필드 표와 동일합니다._ `is_active` 가 반전된 상태로 반환됩니다.

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리 상태가 변경되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "API 문서 샘플 카테고리",
            "en": "API Doc Sample Category"
        },
        "description": null,
        "localized_name": "API 문서 샘플 카테고리",
        "parent_id": null,
        "path": "1",
        "depth": 0,
        "sort_order": 0,
        "is_active": true,
        "slug": "apidoc-sample-category",
        "url": "apidoc-sample-category",
        "icon": "folder",
        "meta_title": null,
        "meta_description": null,
        "created_at": "2026-07-08 01:44:49",
        "updated_at": "2026-07-08 06:00:17",
        "images": [],
        "products_count": 0,
        "children_count": 0,
        "abilities": {
            "can_create": true,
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.categories.update`)이 없는 경우 |
| 400 | Bad Request | 해당 카테고리가 없는 경우(`exceptions.category_not_found`) 또는 토글 처리 중 도메인 규칙 위반 |
| 404 | Not Found | path 파라미터 형식이 라우트에 매칭되지 않는 경우 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 카테고리의 활성 상태를 토글합니다. `auth:sanctum` + `sirsoft-ecommerce.categories.update` 권한이 필요하며, path의 `id`로 `CategoryService::toggleStatus()`를 호출해 현재 `is_active` 값을 반전시킨 뒤 갱신된 `CategoryResource`를 반환합니다. 관리자 목록에서 노출/비노출을 빠르게 전환할 때 사용하며, 대상이 없으면 400(`category_not_found`), 도메인 규칙 위반 시 사유별 구체 키의 400 을 반환합니다.


### GET /api/modules/sirsoft-ecommerce/categories
<!-- @generated:start:api.modules.sirsoft-ecommerce.categories.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.categories.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CategoryController@index`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/categories HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `29` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"의류","en":"Clothing"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| name_localized | string | `의류` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| slug | string | `clothing` | URL 친화 식별자 (slug) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| products_count | integer | `24` | products 개수 (집계) |
| extra_fields | object | `{"season":"ss"}` | 분류 추가 항목 값 — 항목 키 → 값. 적은 항목만 있고 없으면 `{}`. 항목은 「환경설정 > 상품 진열」의 분류 추가 항목(상점 전체 한 벌, 집합 `sirsoft-ecommerce.category`)이다 — 사용자 응답에도 실린다 (1.4.3) |
| extra_field_items | array | `[{"key":"season","label":"계절","value":"ss","display":"봄여름"}]` | 분류 추가 항목의 보기용 줄 — 값을 적은 항목만, 항목 순서대로. `label` 은 보는 사람 언어의 항목 이름, `display` 는 선택지 이름 등으로 바꾼 보기 글 (1.4.3) |
| children | array | `[{"id":30,"name":{"ko":"남성","en":"Men"},"name_localized":…` | 하위 항목 배열 (계층 트리 — children 관계 파생) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리 목록을 조회했습니다.",
    "data": [
        {
            "id": 29,
            "name": {
                "ko": "의류",
                "en": "Clothing"
            },
            "name_localized": "의류",
            "slug": "clothing",
            "depth": 0,
            "...": "(3개 키 생략, 총 8개)"
        },
        {
            "id": 38,
            "name": {
                "ko": "전자기기",
                "en": "Electronics"
            },
            "name_localized": "전자기기",
            "slug": "electronics",
            "depth": 0,
            "...": "(3개 키 생략, 총 8개)"
        },
        {
            "id": 46,
            "name": {
                "ko": "가구",
                "en": "Furniture"
            },
            "name_localized": "가구",
            "slug": "furniture",
            "depth": 0,
            "...": "(3개 키 생략, 총 8개)"
        },
        {
            "id": 51,
            "name": {
                "ko": "식품",
                "en": "Food"
            },
            "name_localized": "식품",
            "slug": "food",
            "depth": 0,
            "...": "(3개 키 생략, 총 8개)"
        },
        {
            "id": 56,
            "name": {
                "ko": "스포츠",
                "en": "Sports"
            },
            "name_localized": "스포츠",
            "slug": "sports",
            "depth": 0,
            "...": "(3개 키 생략, 총 8개)"
        },
        "... (총 8건 중 5건 표시)"
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 500 | Internal Server Error | 카테고리 트리 조회 중 예외가 발생한 경우 (컨트롤러가 예외를 잡아 `messages.categories.fetch_failed` 로 응답) |

<!-- @generated:end -->

**설명** 공개 카테고리 트리를 조회합니다. 인증이 필요 없는 공개 엔드포인트이며, 1.5.0 부터 로그인 토큰을 실으면 그 회원 등급이 볼 수 있는 등급 전용 상품까지 세어 `products_count` 를 줍니다. `Public\CategoryController@index`가 `CategoryService::getPublicCategoryTree()`를 호출해 활성 카테고리만 자식을 중첩한 트리로 반환합니다. 각 항목에는 로컬라이즈된 이름(`name_localized`)과 공개 상품 수(`products_count`)가 포함됩니다 — 공개 상품 목록과 같은 기준으로 전시 중(`display_status=visible`)이고 판매중지(`sales_status=suspended`)가 아닌 상품만 세며(1.4.3부터 판매중지 제외), 숨김·판매중지 상품은 세지 않습니다(관리자 트리는 연결된 상품 전부를 셉니다). 스토어프론트의 카테고리 내비게이션/메뉴를 렌더링하는 데 사용하며, 조회 실패 시 500을 반환합니다. 1.4.3 부터 각 항목에 분류 추가 항목 값(`extra_fields`)과 보기용 줄(`extra_field_items`)이 실립니다(값은 트리 전체를 한 번에 읽는다).


### GET /api/modules/sirsoft-ecommerce/categories/{slug}
<!-- @generated:start:api.modules.sirsoft-ecommerce.categories.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.categories.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\CategoryController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/categories/{slug} HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`PublicCategoryDetailResource` — 관리자용 `CategoryResource` 와 다른 공개 전용 모양이다. `path`·`sort_order`·`is_active`·`seller_email`·`managers`·`abilities` 등 관리자 칸은 없다)._ 공개 API 는 비활성 카테고리를 노출하지 않습니다.

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 |
| name | object | `{"ko":"의류","en":"Clothing"}` | 이름 (로케일별 값 객체) |
| name_localized | string | `의류` | `name` 의 현재 로케일 해석 값 |
| description | object\|null | `null` | 설명 (로케일별 값 객체) |
| description_localized | string\|null | `null` | `description` 의 현재 로케일 해석 값 |
| slug | string | `clothing` | URL 친화 식별자 |
| extra_fields | object | `{"season":"ss"}` | 분류 추가 항목 값 (1.4.3) |
| extra_field_items | array | `[]` | 분류 추가 항목의 보기용 줄 (1.4.3) |
| depth | integer | `0` | 계층 깊이 (0 = 최상위) |
| parent_id | integer\|null | `null` | 상위 카테고리 ID |
| products_count | integer | `24` | 공개 상품 수 (없으면 0) |
| breadcrumb | array | `[{"id":1,"name":"의류","slug":"clothing"}]` | 최상위부터 자신까지의 경로 — 항목별 `id`, `name`(현재 로케일 문자열), `slug` |
| thumbnail_url | string\|null | `null` | 첫 이미지의 `preview_url` (이미지가 없으면 `null`, 1.2.0) |
| images | array | `[]` | 카테고리 이미지 — 항목별 `id`, `hash`, `original_filename`, `download_url`, `preview_url`, `alt_text` |
| children | array | `[]` | 활성 직계 자식 — 항목별 `id`, `name`, `name_localized`, `slug`, `depth`, `products_count` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "카테고리 목록을 조회했습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "API 문서 샘플 카테고리",
            "en": "API Doc Sample Category"
        },
        "name_localized": "API 문서 샘플 카테고리",
        "description": null,
        "description_localized": null,
        "slug": "apidoc-sample-category",
        "extra_fields": {},
        "extra_field_items": [],
        "depth": 0,
        "parent_id": null,
        "products_count": 0,
        "breadcrumb": [
            {
                "id": 1,
                "name": "API 문서 샘플 카테고리",
                "slug": "apidoc-sample-category"
            }
        ],
        "thumbnail_url": null,
        "images": [],
        "children": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 404 | Not Found | 해당 slug 의 활성 카테고리가 없거나(`messages.categories.not_found`), slug 가 `[a-z0-9-]+` 형식이 아니라 라우트가 맞지 않는 경우 |
| 500 | Internal Server Error | 조회 중 예외 발생 (`messages.categories.fetch_failed`) |

<!-- @generated:end -->

**설명** slug로 단일 공개 카테고리와 직계 자식을 조회합니다. 인증이 필요 없는 공개 엔드포인트이며, 로그인 토큰을 실으면 그 회원 등급 기준으로 상품 수를 셉니다(1.5.0). `Public\CategoryController@show`가 `CategoryService::getPublicCategoryBySlug()`를 호출해 활성 자식(`activeChildren`)과 이미지를 함께 로드합니다. 조회된 카테고리가 비활성(`is_active=false`)이면 없는 것으로 간주해 404를 반환하며, 응답에는 상위 경로를 나타내는 `breadcrumb` 배열과 `products_count` 집계(자신·자식 모두 전시 중이고 판매중지가 아닌 상품만 — 1.4.3부터 판매중지 제외)가 포함됩니다. 스토어프론트 카테고리 상세/목록 페이지 진입 시 사용합니다. 1.2.0 부터 `thumbnail_url` 필드(로드된 카테고리 이미지 첫 건의 URL, 없으면 `null`)가 추가되어 카테고리 페이지의 공유 미리보기 이미지(og:image)에 사용됩니다. 1.4.0 부터 이 값은 첫 이미지의 `preview_url`(항상 API 서빙 경로)이라 공개 자산 디스크(CDN) 이미지여도 공유 카드에 `?size=og` 썸네일이 붙고, 각 이미지 항목은 원본 `download_url`(직접 주소일 수 있음)과 썸네일 기준 `preview_url` 을 함께 냅니다. 1.4.3 부터 분류 추가 항목 값(`extra_fields`)과 보기용 줄(`extra_field_items`)도 실립니다.


