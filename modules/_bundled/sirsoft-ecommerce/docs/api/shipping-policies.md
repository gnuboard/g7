# Shipping Policies API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Shipping Policies 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(curl) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---

## 국가별 설정(`country_settings[]`)의 검증 계약

생성(`POST`)·수정(`PUT`) 요청은 같은 규칙을 공유합니다. 이 규칙들은 저장 시점에 422 로 차단되며,
목적은 "설정은 저장됐는데 계산 결과가 조용히 0원(무료배송)이 되는" 상태를 만들지 않는 것입니다.

**부과정책별 필수값**

| 부과정책 | 필수 항목 | 누락 시 |
| --- | --- | --- |
| `range_*` (금액/수량/무게/부피/부피무게) | `ranges.tiers` 최소 1개 | 422 |
| `per_*` (수량당/무게당/부피당/부피무게당/금액당) | `ranges.unit_value` | 422 |
| `conditional_free` | `free_threshold` | 422 |
| `fixed`, `conditional_free`, `per_*`, `api` | `base_fee` > 0 | 422 |
| `api` | `api_endpoint` | 422 |

`api` 정책의 `base_fee` 는 외부 API 호출이 실패했을 때 사용할 폴백 배송비입니다. 0 을 허용하면
외부 API 장애가 그대로 무료배송이 되므로 0 을 거부합니다.

배송방법이 `custom`(직접 배송)인 국가 설정은 `custom_shipping_name` 의 **사이트 기본 언어**(`app.site_locale`) 이름이
필수입니다(422 키 `country_settings.{i}.custom_shipping_name.{사이트 기본 언어}`). 요청 언어와 무관합니다 — 다른 언어로
보는 관리자도 같은 칸을 채웁니다.

**구간(`ranges.tiers[]`) 규칙**

구간의 종료값(`max`)은 **포함**입니다 — `max: 5` 인 구간은 값 5까지 그 구간입니다.
마지막 구간의 `max` 는 `null`(무제한)이어야 하고, 그 외 구간은 `max` 가 있어야 합니다.

구간을 잇는 방식은 값의 성질에 따라 다릅니다.

| 부과정책 | 다음 구간의 `min` | 예시 |
| --- | --- | --- |
| `range_quantity` (이산값) | 직전 `max` + 1 | `0~5` → `6~` |
| `range_amount` · `range_weight` · `range_volume` · `range_volume_weight` (연속값) | 직전 `max` | `0~2` → `2~` |

연속형은 소수 경계(`2.5`)를 허용하며, 비교에는 0.001 의 허용 오차를 둡니다.
`range_quantity` 의 `min`/`max` 는 정수여야 합니다.
첫 구간의 `min` 은 0 이어야 합니다.

`min` 은 화면 표시용이며 배송비 계산에는 사용되지 않습니다. 계산은 구간을 종료값 오름차순으로
정렬한 뒤 값이 종료값 이하인 첫 구간의 배송비를 채택합니다.

**구간·단위값의 단위**

상품 옵션의 무게·부피는 **g / cm³** 로 저장되고, 배송정책의 구간 경계와 `unit_value` 는
**kg / L** 로 입력합니다. 환산은 배송비 계산 시점에 한 번만 수행됩니다.

| 부과정책 | 구간/단위값 단위 |
| --- | --- |
| `range_quantity` · `per_quantity` | 개 |
| `range_weight` · `range_volume_weight` · `per_weight` · `per_volume_weight` | kg |
| `range_volume` · `per_volume` | L |
| `range_amount` · `per_amount` | 기본 통화 금액 |

부피무게는 `부피(cm³) ÷ ranges.volume_weight_divisor`(기본 6000)로 kg 을 얻고, 실무게(kg)와
비교해 큰 값을 사용합니다.

**계산 API 요청 페이로드의 단위**

`api` 정책이 외부 서버로 보내는 요청은 **저장 단위(g / cm³)를 그대로** 싣습니다. 위 kg/L 환산은
쇼핑몰이 자체 계산할 때만 적용되며, 외부 API 로는 환산 전 값이 나갑니다. 값에 단위를 나타내는
접미사나 별도 필드는 붙지 않으므로, 받는 쪽에서 g/cm³ 로 해석해야 합니다.

| 필드 | 단위 | 비고 |
| --- | --- | --- |
| `items[].weight` | g | 상품 옵션에 저장된 무게 |
| `items[].volume` | cm³ | 상품 옵션에 저장된 부피 |
| `items[].quantity` | 개 | |
| `items[].subtotal` · `group_total` | 기본 통화 금액 | |
| `total_quantity` | 개 | 배송 그룹 합계 수량 |

`api_config.field_map` 은 키 이름만 바꿉니다 — 값의 단위는 변환하지 않습니다. 외부 API 가 kg 을
요구한다면 그 변환은 받는 쪽에서 수행해야 합니다.

**도서산간 우편번호(`extra_fee_settings[].zipcode`) 형식**

다음 3가지 형식만 허용합니다. 그 외 형식은 어떤 우편번호에도 매칭되지 않아 추가배송비가
조용히 누락되므로 422 로 거부합니다.

| 형식 | 예 | 의미 |
| --- | --- | --- |
| `\d+` | `63000` | 정확일치 |
| `\d+-\d+` | `63000-63644` | 범위(양끝 포함) |
| `\d+*` | `63*` | 접두 일치 |

`extra_fee_multiply` 를 켜면 `per_*` 정책에서 추가배송비가 **기본 배송비와 같은 배송 단위 수**만큼
곱해집니다(주문 수량이 아닙니다).

---


### GET /api/modules/sirsoft-ecommerce/admin/shipping-policies
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.index -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.index`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| search | query | string | 아니오 | max 200 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| shipping_methods | query | array | 아니오 | — | 배송방법 코드로 필터 (ShippingType 코드 배열, 국가별 설정 중 하나라도 매치되는 정책만) |
| charge_policies | query | array | 아니오 | — | 배송비 부과정책으로 필터 (free/fixed/conditional_free/range_*/api/per_* 등, 국가별 설정 매치) |
| countries | query | array | 아니오 | — | 배송 국가 코드로 필터 (ISO 코드 배열, 해당 국가 설정을 가진 정책만) |
| is_active | query | string | 아니오 | ``, `true`, `false` | 활성 여부 (true 활성 / false 비활성) |
| with_country_settings | query | boolean | 아니오 | 기본 `false` | 국가별 설정을 **전체 컬럼**으로 포함할지. 기본값에서도 `country_settings` 는 내려가지만 목록 표시용 필드만 담깁니다(구간 설정·도서산간 설정·계산 API 설정 제외). 편집 폼처럼 전체 값이 필요한 호출자만 켜세요 |
| sort_by | query | string | 아니오 | `id`, `name`, `is_active`, `sort_order`, `created_at`, `updated_at` | 정렬 기준 필드명 |
| sort_order | query | string | 아니오 | `asc`, `desc` | 정렬 방향 (asc 오름차순 / desc 내림차순) |
| per_page | query | integer 또는 `all` | 아니오 | min 10, max 100, 또는 `all` | 페이지당 항목 수. `all` 이면 쪽 나눔 없이 조건에 맞는 정책 전부(`pagination` 없음) — 상품 등록·수정 화면의 배송정책 선택지가 쓴다 |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.list_validation_rules`, `sirsoft-ecommerce.shipping_policy.list_validation_messages`).

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.list_validation_rules`, `sirsoft-ecommerce.shipping_policy.list_validation_messages`).

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.list_validation_rules`, `sirsoft-ecommerce.shipping_policy.list_validation_messages`).

**목록은 경량 표현입니다.**

국가별 설정(`country_settings[]`)은 목록 화면이 그리는 필드만 담습니다 — 국가 코드, 배송방법, 부과정책, 배송비, 무료배송 기준액, 도서산간 사용 여부, 활성 여부. 구간 설정(`ranges`), 도서산간 상세(`extra_fee_settings`), 계산 API 설정(`api_*`)은 정책 하나에 국가 수만큼 곱해지는 중첩 데이터라 목록에서 제외합니다. 전체 값이 필요하면 `with_country_settings=1` 을 쓰거나 단건 조회(`GET .../admin/shipping-policies/{id}`)를 이용하세요.

비활성 국가 설정도 함께 내려갑니다(`is_active: false`) — 목록이 비활성 배지를 그리기 때문입니다. 다만 배송비 요약(`fee_summary`)과 국가 표시(`countries_display`)는 활성 설정만 세므로, 조회 경로와 무관하게 같은 값이 나옵니다.

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/shipping-policies?search=%EC%98%88%EC%8B%9C%EA%B0%92&shipping_methods=%EC%98%88%EC%8B%9C%EA%B0%92&charge_policies=%EC%98%88%EC%8B%9C%EA%B0%92&countries=KR&is_active=%2C%20&with_country_settings=1&sort_by=id&sort_order=asc&per_page=1&page=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| number | integer | `15` | 목록에서의 순번 (페이지네이션 반영 행 번호 — HasRowNumber 파생) |
| id | integer | `444` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"국내 무료배송","en":"Domestic Free Shipping"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| name_localized | string | `국내 무료배송` | `name` 의 현재 로케일 해석 값 (다국어 필드를 표시용 문자열로 해석) |
| country_settings | array | `[{"id":73,"country_code":"KR","shipping_method":"parcel",…` | 국가별 배송 설정 목록. 목록 응답은 경량 표현(`id`, `country_code`, `shipping_method`, `shipping_method_label`, `currency_code`, `charge_policy`, `charge_policy_label`, `base_fee`, `free_threshold`, `extra_fee_enabled`, `is_active` 등)이고, `with_country_settings=1` 로 부르면 전체 표현이다 |
| fee_summary | string | `KR: 무료배송` | 활성 국가별 배송비 요약. `{국가코드}: {요약}` 을 ` \| ` 로 이은 문자열 (예: `KR: 무료배송`, `KR: 배송비: 3,000원`). 활성 국가 설정이 없으면 빈 문자열 |
| countries_display | string | `🇰🇷` | 활성 국가를 국기로 나타낸 문자열. 앞의 3개국만 보이고 나머지는 ` +N` 으로 붙인다 (국기가 없는 국가는 국가 코드 그대로) |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `true` | default 여부 |
| sort_order | integer | `1` | 표시 정렬 순서 값 (작을수록 우선) |
| created_at | string | `2026-07-30 23:35:47` | 생성 일시 |
| updated_at | string | `2026-07-30 23:35:47` | 최종 수정 일시 |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| meta.has_active_default | boolean | `true` | 목록 바깥 `data.meta` — 사용 중인 기본 배송정책이 하나라도 있는지. `false` 면 정책을 고르지 않은 상품의 배송비가 0원이 된다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배송정책 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "number": 15,
                "id": 444,
                "name": {
                    "ko": "국내 무료배송",
                    "en": "Domestic Free Shipping"
                },
                "name_localized": "국내 무료배송",
                "is_active": true,
                "is_default": true,
                "sort_order": 1,
                "created_at": "2026-07-30 23:35:47",
                "updated_at": "2026-07-30 23:35:47",
                "abilities": {
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true
                }
            },
            {
                "number": 14,
                "id": 445,
                "name": {
                    "ko": "국내 택배 (고정)",
                    "en": "Domestic Parcel (Fixed)"
                },
                "name_localized": "국내 택배 (고정)",
                "is_active": true,
                "is_default": false,
                "sort_order": 2,
                "created_at": "2026-07-30 23:35:47",
                "updated_at": "2026-07-30 23:35:47",
                "abilities": {
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true
                }
            },
            "... (총 15건 중 2건 표시)"
        ],
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        },
        "statistics": {
            "total": 15,
            "active": 14,
            "inactive": 1,
            "shipping_method": {
                "direct": 2,
                "parcel": 12,
                "quick": 1
            },
            "charge_policy": {
                "api": 1,
                "conditional_free": 1,
                "fixed": 2,
                "free": 1,
                "per_amount": 1,
                "per_quantity": 1,
                "per_volume": 1,
                "per_volume_weight": 1,
                "per_weight": 1,
                "range_amount": 1,
                "range_quantity": 1,
                "range_volume": 1,
                "range_volume_weight": 1,
                "range_weight": 2
            }
        },
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 25,
            "total": 15,
            "from": 1,
            "to": 15,
            "has_more_pages": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자가 배송정책 목록을 페이지네이션으로 조회합니다. `sirsoft-ecommerce.shipping-policies.read` 권한이 필요하며, `ShippingPolicyService::getList()` 가 검색어·배송방식·부과정책·국가·활성여부 필터와 정렬을 적용하고, 함께 `getStatistics()` 로 집계 통계를 계산해 `ShippingPolicyCollection` 에 담아 반환합니다. 각 항목의 `abilities` 로 생성/수정/삭제 가능 여부가 내려옵니다. 배송정책 관리 목록 화면을 채우는 데 사용합니다.


### POST /api/modules/sirsoft-ecommerce/admin/shipping-policies
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.store -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.store`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| is_active | body | boolean | 예 | — | 활성 여부 (true 활성 / false 비활성) |
| is_default | body | boolean | 아니오 | — | 기본값 지정 여부 |
| sort_order | body | integer | 아니오 | min 0 | 표시 정렬 순서 값 (작을수록 우선) |
| country_settings | body | array | 예 | min 1 | 국가별 배송 설정 배열 (최소 1개). 각 항목에 국가코드·배송방식·부과정책(charge_policy)·배송비·구간/API/도서산간 설정을 담음 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/shipping-policies HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "is_active": true,
    "is_default": true,
    "sort_order": 1,
    "country_settings": [
        "KR"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`ShippingPolicyResource`). 생성 성공 시 HTTP 201._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"기본 배송정책","en":"Default Shipping Policy"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| name_localized | string | `기본 배송정책` | `name` 의 현재 로케일 해석 값 |
| country_settings | array | `[]` | 국가별 배송 설정 목록 (`countrySettings` 관계가 로드된 경우에만 포함) |
| fee_summary | string | `KR: 배송비: 3,000원` | 활성 국가별 설정을 종합한 배송비 요약 텍스트 (활성 설정 없으면 빈 문자열) |
| countries_display | string | `🇰🇷` | 활성 배송 국가를 국기 이모지로 표시한 문자열 (최대 3개, 초과분은 `+N` 축약) |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `false` | default 여부 |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 10:44:49` | 최종 수정 일시 |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "배송정책이 등록되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "기본 배송정책",
            "en": "Default Shipping Policy"
        },
        "name_localized": "기본 배송정책",
        "fee_summary": "KR: 배송비: 3,000원",
        "countries_display": "🇰🇷",
        "is_active": true,
        "is_default": false,
        "sort_order": 0,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 10:44:49",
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.create`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 생성 처리 중 예외 발생 (`exceptions.operation_failed`) |

<!-- @generated:end -->

**설명** 관리자가 새 배송정책을 생성합니다. `sirsoft-ecommerce.shipping-policies.create` 권한이 필요하며, `ShippingPolicyService::create()` 가 다국어 정책명(`name`), 활성여부, 기본여부, 정렬순서, 국가별 설정(`country_settings`, 최소 1개)을 저장하고 201 로 생성된 정책 리소스를 반환합니다. 국가별로 배송방식·배송비 부과정책을 담은 배송정책을 새로 등록할 때 사용합니다. 다국어 `name` 에서 사이트 기본 언어(환경설정 「기본 언어」) 값을 비우면 422 오류가 칸 이름과 언어 이름을 함께 알립니다(「배송정책명의 한국어(ko) 값은 필수입니다.」 / "The English (en) value of the Shipping Policy Name field is required.").


### GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/active
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.active -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.active`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@activeList`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/active HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| value | integer | `444` | 배송정책 ID (Select 옵션의 value) |
| label | string | `국내 무료배송` | 표시용 라벨 |
| countries_display | string | `🇰🇷` | 활성 배송 국가를 국기 이모지로 표시한 문자열 (최대 3개, 초과분 `+N`) |
| fee_summary | string | `KR: 무료배송` | 국가별 배송비 요약 텍스트 (`country_code: fee` 형태를 ` \| ` 로 결합) |
| is_default | boolean | `true` | default 여부 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "사용 중인 배송정책 목록을 조회했습니다.",
    "data": [
        {
            "value": 444,
            "label": "국내 무료배송",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 무료배송",
            "is_default": true
        },
        {
            "value": 445,
            "label": "국내 택배 (고정)",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 배송비: ¥3,000",
            "is_default": false
        },
        {
            "value": 446,
            "label": "조건부 무료배송 (5만원 이상)",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: ¥50,000 미만 ¥2,500 / ¥50,000 이상 무료",
            "is_default": false
        },
        {
            "value": 447,
            "label": "금액별 구간 배송비",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: ~10000원: ¥5,000 / 10000~30000원: ¥3,000 / 30000~50000원: ¥2,000 / 50000~100000원: ¥1,000 / 100000원~: ¥0",
            "is_default": false
        },
        {
            "value": 448,
            "label": "수량별 구간 배송비",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 1~5개: ¥3,000 / 6개~: ¥5,000",
            "is_default": false
        },
        {
            "value": 449,
            "label": "무게별 구간 배송비",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: ~2kg: ¥3,000 / 2~5kg: ¥4,000 / 5~10kg: ¥6,000 / 10kg~: ¥8,000",
            "is_default": false
        },
        {
            "value": 450,
            "label": "부피별 구간 배송비",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: ~50L: ¥5,000 / 50~100L: ¥10,000 / 100L~: ¥20,000",
            "is_default": false
        },
        {
            "value": 451,
            "label": "부피무게 구간 배송비",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: ~5kg: ¥3,500 / 5~10kg: ¥5,000 / 10~20kg: ¥8,000 / 20kg~: ¥12,000",
            "is_default": false
        },
        {
            "value": 452,
            "label": "해외배송 (DHL)",
            "countries_display": "🇨🇳🇯🇵🇺🇸",
            "fee_summary": "CN: 외부 API 연동 (실시간 계산) | JP: 외부 API 연동 (실시간 계산) | US: 외부 API 연동 (실시간 계산)",
            "is_default": false
        },
        {
            "value": 454,
            "label": "수량당 배송비 (3개당)",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 3개당 ¥3,000",
            "is_default": false
        },
        {
            "value": 455,
            "label": "무게당 배송비 (1kg당)",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 1kg당 ¥1,000",
            "is_default": false
        },
        {
            "value": 456,
            "label": "부피당 배송비 (10L당)",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 10L당 ¥2,000",
            "is_default": false
        },
        {
            "value": 457,
            "label": "국내외 복합 배송 (부피무게당)",
            "countries_display": "🇰🇷🇺🇸",
            "fee_summary": "KR: 5kg당 ¥3,000 | US: ~2kg: ¥25 / 2~5kg: ¥40 / 5kg~: ¥60",
            "is_default": false
        },
        {
            "value": 458,
            "label": "금액당 배송비 (1만원당)",
            "countries_display": "🇰🇷",
            "fee_summary": "KR: 10,000당 ¥500",
            "is_default": false
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.read`)이 없는 경우 |

<!-- @generated:end -->

**설명** 활성화된 배송정책만 Select 옵션 형태로 조회합니다. `sirsoft-ecommerce.shipping-policies.read` 권한이 필요하며, `ShippingPolicyService::getActiveList()` 결과를 `{value, label, countries_display, fee_summary, is_default}` 로 매핑해 반환합니다. 상품 등록/수정 폼 등에서 배송정책을 선택하는 드롭다운을 채우는 데 사용하며, 비활성 정책은 노출되지 않습니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/shipping-policies/bulk
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.bulk-destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.bulk-destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@bulkDestroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | query | array | 예 | min 1 | 대상 리소스 식별자 배열 (대량 작업 대상) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.bulk_delete_validation_rules`).

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/shipping-policies/bulk?ids=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| deleted_count | integer | `2` | 실제로 삭제된 배송정책 건수 (`ShippingPolicyService::bulkDelete()` 반환값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2개 배송정책이 삭제되었습니다.",
    "data": {
        "deleted_count": 2
    }
}
```

> 응답 `message` 의 `:count` 는 `deleted_count` 로 치환됩니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 일괄 삭제 처리 중 예외 발생 (`exceptions.operation_failed`) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.delete`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 선택한 여러 배송정책을 한 번에 삭제합니다. `sirsoft-ecommerce.shipping-policies.delete` 권한이 필요하며, `ShippingPolicyService::bulkDelete()` 가 `ids`(최소 1개)에 해당하는 정책들을 삭제하고 `deleted_count` 를 반환합니다. 목록 화면에서 체크박스로 다건 선택 후 일괄 삭제할 때 사용합니다.


### PATCH /api/modules/sirsoft-ecommerce/admin/shipping-policies/bulk-toggle-active
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.bulk-toggle-active -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.bulk-toggle-active`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@bulkToggleActive`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| is_active | body | boolean | 예 | — | 활성 여부 (true 활성 / false 비활성) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.bulk_toggle_active_validation_rules`).

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/shipping-policies/bulk-toggle-active HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "is_active": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| updated_count | integer | `2` | 활성 상태가 실제로 변경된 배송정책 건수 (`ShippingPolicyService::bulkToggleActive()` 반환값) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2개 배송정책의 사용여부가 변경되었습니다.",
    "data": {
        "updated_count": 2
    }
}
```

> 응답 `message` 의 `:count` 는 `updated_count` 로 치환됩니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 일괄 변경 처리 중 예외 발생 (`exceptions.operation_failed`) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.update`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 선택한 여러 배송정책의 활성 상태를 한 번에 변경합니다. `sirsoft-ecommerce.shipping-policies.update` 권한이 필요하며, `ShippingPolicyService::bulkToggleActive()` 가 `ids`(최소 1개)에 해당하는 정책들을 `is_active` 값으로 일괄 활성/비활성 처리하고 `updated_count` 를 반환합니다. 목록 화면에서 다건 선택 후 사용여부를 한꺼번에 켜거나 끌 때 사용합니다.


### POST /api/modules/sirsoft-ecommerce/admin/shipping-policies/test-api-call
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.test-api-call -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.test-api-call`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@testApiCall`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| endpoint | body | string | 예 | max 500 | 테스트로 호출할 외부 배송비 계산 API 엔드포인트 URL. 내부 네트워크 주소(사설 IP·루프백·`localhost`·`*.internal` 등)와 userinfo(`https://a@b/`) 위장 주소는 422 로 거부됩니다 — 이 주소는 쇼핑몰 서버가 대신 호출하므로 내부망 접근을 막기 위함(SSRF). 사내 배송비 계산 서버를 쓰려면 코어 환경설정의 `security.allow_internal_outbound_urls` 를 켜세요 |
| request_fields | body | array | 아니오 | — | 요청에 실어 보낼 필드명 목록 (후보 SSoT ShippingApiRequestField 5종) |
| config | body | array | 아니오 | — | API 호출 고급 설정 (HTTP 메서드·인증방식·필드 매핑·응답 형식/경로 등) |
| config.http_method | body | string | 아니오 | — | 외부 API 호출에 사용할 HTTP 메서드 (GET=query string bracket 표기, POST=JSON body. 미지정 시 POST) |
| config.auth_type | body | string | 아니오 | — | 인증 헤더 부착 방식 (none=인증 없음, bearer=`Authorization: Bearer {token}`, custom_header=커스텀 헤더명 + 값) |
| config.auth_token | body | string | 아니오 | max 1000 | 인증에 사용할 토큰/키 값 (`auth_type` 이 bearer/custom_header 일 때 헤더 값으로 전송) |
| config.auth_header_name | body | string | 아니오 | max 100 | `auth_type` 이 `custom_header` 일 때 토큰을 실어 보낼 헤더 이름 (예: `X-API-Key`. HTTP 헤더 토큰 문자만 허용) |
| config.response_type | body | string | 아니오 | — | 외부 API 응답에서 배송비를 추출하는 방식 (json=`response_path` 점표기 경로로 중첩 값 추출, text=본문에서 숫자/소수점만 추출) |
| config.response_path | body | string | 아니오 | max 200 | JSON 응답에서 배송비 값이 위치한 점표기 경로 (예: `data.shipping_fee`) |
| config.field_map | body | array | 아니오 | — | 요청 필드명 재매핑 표 (내부 필드명 → 외부 API 가 요구하는 파라미터명. 값은 영숫자/`_`/`.`/`-` 만 허용) |
| sample | body | array | 아니오 | — | 테스트 계산에 사용할 샘플 주문 데이터 (무게/금액/수량 등) |
| sample.group_total | body | number | 아니오 | min 0 | 테스트용 배송 그룹 합계 금액 (미지정 시 `10000`) |
| sample.total_quantity | body | integer | 아니오 | min 0 | 테스트용 배송 그룹 총 수량 (미지정 시 `1`) |
| sample.country_code | body | string | 아니오 | max 10 | 국가 코드 (ISO 3166-1 alpha-2. 미지정 시 `KR`) |

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/shipping-policies/test-api-call HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "endpoint": "예시값",
    "request_fields": [
        "예시값"
    ],
    "config": [
        "예시값"
    ],
    "config.http_method": "예시값",
    "config.auth_type": "예시값",
    "config.auth_token": "{YOUR_TOKEN}",
    "config.auth_header_name": "예시 이름",
    "config.response_type": "예시값",
    "config.response_path": "예시값",
    "config.field_map": [
        "예시값"
    ],
    "sample": [
        "예시값"
    ],
    "sample.group_total": 1,
    "sample.total_quantity": 1,
    "sample.country_code": "KR"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`OrderCalculationService::testApiCall()` 반환 배열). 외부 API 호출 실패도 HTTP 200 으로 내려오며 `ok=false` 로 구분합니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| ok | boolean | `true` | 테스트 호출 성공 여부 (외부 API 가 2xx 응답을 준 경우 true. 무응답/요청 실패 시 false) |
| http_ok | boolean | `true` | 외부 API 응답이 2xx 인지 여부 (응답을 받은 경우에만 포함) |
| reason | string | `no_response`, `request_failed` | 실패 사유 코드 (`ok=false` 인 경우에만 포함. no_response=응답 없음, request_failed=연결 실패/타임아웃) |
| error | string | `cURL error 28: Operation timed out` | 예외 메시지 (`reason=request_failed` 인 경우에만 포함) |
| request | object | `{"method":"POST","endpoint":"https://…","data":{…},"body":"{…}"}` | 실제로 보낸 요청 미리보기 (성공/실패 무관하게 항상 포함) |
| request.method | string | `POST` | 실제 사용된 HTTP 메서드 (`config.http_method` 대문자, 미지정 시 `POST`) |
| request.endpoint | string | `https://api.example.com/shipping/quote` | 호출한 외부 API URL |
| request.data | object | `{"country_code":"KR","group_total":10000,"total_quantity":1}` | `request_fields` + `field_map` 을 적용해 구성된 요청 파라미터 |
| request.body | string | `{\n    "country_code": "KR"\n}` | `request.data` 를 pretty-print JSON 문자열로 직렬화한 요청 본문 미리보기 |
| response | object | `{"status":200,"body":"{\"fee\":3000}"}` | 외부 API 응답 (응답을 받은 경우에만 포함) |
| response.status | integer | `200` | 외부 API 응답 HTTP 상태코드 |
| response.body | string | `{"fee":3000}` | 외부 API 응답 본문 (과대 응답 방어를 위해 앞 4096자로 잘림) |
| extracted_fee | integer\|null | `3000` | 응답에서 추출된 배송비 (`response_type`/`response_path` 로 추출 실패 시 `null`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "계산 API 테스트 호출을 완료했습니다.",
    "data": {
        "ok": true,
        "http_ok": true,
        "request": {
            "method": "POST",
            "endpoint": "https://api.example.com/shipping/quote",
            "data": {
                "country_code": "KR",
                "group_total": 10000,
                "total_quantity": 1
            },
            "body": "{\n    \"country_code\": \"KR\",\n    \"group_total\": 10000,\n    \"total_quantity\": 1\n}"
        },
        "response": {
            "status": 200,
            "body": "{\"fee\":3000}"
        },
        "extracted_fee": 3000
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 관리자가 배송정책 편집 폼에서 입력 중인 설정으로 외부 배송비 계산 API 를 1회 실호출해 미리 테스트합니다. `sirsoft-ecommerce.shipping-policies.update` 권한이 필요하며, `OrderCalculationService::testApiCall()` 이 `endpoint`·`config`·`request_fields`·`sample` 을 사용해 실제 요청을 보내고 요청 미리보기, 응답, 추출된 배송비를 반환합니다. 타임아웃과 응답 크기 제한이 적용됩니다. 실시간 계산형 배송정책을 저장하기 전에 API 연동이 올바른지 검증할 때 사용합니다.


### DELETE /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.destroy -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.destroy`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — 컨트롤러가 `ResponseHelper::moduleSuccess()` 에 데이터를 넘기지 않아 `data` 는 `null`)._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배송정책이 삭제되었습니다.",
    "data": null
}
```


**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 삭제 처리 중 예외 발생 (사용 중인 정책 등 — `exceptions.operation_failed`) |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.delete`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 배송정책 1건을 삭제합니다. `sirsoft-ecommerce.shipping-policies.delete` 권한이 필요하며, 컨트롤러가 `getDetail()` 로 정책을 조회해 없으면 404 를 반환한 뒤 `ShippingPolicyService::delete()` 로 제거합니다. 사용 중인 정책이라 삭제할 수 없는 등 실패 시 400 을 반환합니다. 더 이상 쓰지 않는 배송정책을 개별 정리할 때 사용합니다.


### GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"기본 배송정책","en":"Default Shipping Policy"}` | 정책명 (로케일별 값 객체) |
| name_localized | string | `기본 배송정책` | `name` 의 현재 로케일 해석 값 |
| country_settings | array | `[]` | 국가별 배송 설정 목록 (`countrySettings` 관계가 로드된 경우에만 포함) |
| fee_summary | string | `KR: 배송비: 3,000원` | 활성 국가별 설정을 종합한 배송비 요약 텍스트 (활성 설정 없으면 빈 문자열) |
| countries_display | string | `🇰🇷` | 활성 배송 국가를 국기 이모지로 표시한 문자열 (최대 3개, 초과분은 `+N` 축약) |
| is_active | boolean | `true` | 활성 여부 |
| is_default | boolean | `false` | 기본 배송정책 여부 |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 10:44:49` | 최종 수정 일시 |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |


**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배송정책을 조회했습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "기본 배송정책",
            "en": "Default Shipping Policy"
        },
        "name_localized": "기본 배송정책",
        "fee_summary": "KR: 배송비: 3,000원",
        "countries_display": "🇰🇷",
        "is_active": true,
        "is_default": false,
        "sort_order": 0,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 10:44:49",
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.read`)이 없거나, 대상 배송정책이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 관리자가 배송정책 1건의 상세 정보를 조회합니다. `sirsoft-ecommerce.shipping-policies.read` 권한이 필요하며, `ShippingPolicyService::getDetail()` 이 정책을 조회해 없으면 404 를 반환하고, 있으면 다국어 정책명·국가별 설정·배송비 요약 등을 담은 단건 리소스를 반환합니다. 배송정책 수정 화면 진입 시 기존 값을 불러오는 데 사용합니다.


### PUT /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| is_active | body | boolean | 예 | — | 활성 여부 (true 활성 / false 비활성) |
| is_default | body | boolean | 아니오 | — | 기본값 지정 여부 |
| sort_order | body | integer | 아니오 | min 0 | 표시 정렬 순서 값 (작을수록 우선) |
| country_settings | body | array | 예 | min 1 | 국가별 배송 설정 배열 (최소 1개). 각 항목에 국가코드·배송방식·부과정책(charge_policy)·배송비·구간/API/도서산간 설정을 담음 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-ecommerce.shipping_policy.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "is_active": true,
    "is_default": true,
    "sort_order": 1,
    "country_settings": [
        "KR"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`ShippingPolicyResource` — show 와 동일 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"기본 배송정책","en":"Default Shipping Policy"}` | 대상의 이름/명칭 (다국어 필드는 로케일별 값 객체) |
| name_localized | string | `기본 배송정책` | `name` 의 현재 로케일 해석 값 |
| country_settings | array | `[]` | 국가별 배송 설정 목록 (`countrySettings` 관계가 로드된 경우에만 포함) |
| fee_summary | string | `KR: 배송비: 3,000원` | 활성 국가별 설정을 종합한 배송비 요약 텍스트 (활성 설정 없으면 빈 문자열) |
| countries_display | string | `🇰🇷` | 활성 배송 국가를 국기 이모지로 표시한 문자열 (최대 3개, 초과분은 `+N` 축약) |
| is_active | boolean | `true` | active 여부 |
| is_default | boolean | `false` | default 여부 |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 15:00:35` | 최종 수정 일시 |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배송정책이 수정되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "기본 배송정책",
            "en": "Default Shipping Policy"
        },
        "name_localized": "기본 배송정책",
        "fee_summary": "KR: 배송비: 3,000원",
        "countries_display": "🇰🇷",
        "is_active": true,
        "is_default": false,
        "sort_order": 0,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 15:00:35",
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.update`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 수정 처리 중 예외 발생 (`exceptions.operation_failed`) |

<!-- @generated:end -->

**설명** 관리자가 기존 배송정책을 수정합니다. `sirsoft-ecommerce.shipping-policies.update` 권한이 필요하며, 컨트롤러가 `getDetail()` 로 정책을 조회해 없으면 404 를 반환한 뒤 `ShippingPolicyService::update()` 가 다국어 정책명·활성여부·기본여부·정렬순서·국가별 설정(`country_settings`, 최소 1개)을 갱신하고 수정된 리소스를 반환합니다. 배송정책의 국가별 배송비/방식을 변경할 때 사용합니다. 다국어 `name` 에서 사이트 기본 언어(환경설정 「기본 언어」) 값을 비우면 422 오류가 칸 이름과 언어 이름을 함께 알립니다(「배송정책명의 한국어(ko) 값은 필수입니다.」 / "The English (en) value of the Shipping Policy Name field is required.").


### PATCH /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/set-default
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.set-default -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.set-default`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@setDefault`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/set-default HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"기본 배송정책","en":"Default Shipping Policy"}` | 정책명 (로케일별 값 객체) |
| name_localized | string | `기본 배송정책` | `name` 의 현재 로케일 해석 값 |
| country_settings | array | `[]` | 국가별 배송 설정 목록 (`countrySettings` 관계가 로드된 경우에만 포함) |
| fee_summary | string | `KR: 배송비: 3,000원` | 활성 국가별 설정을 종합한 배송비 요약 텍스트 (활성 설정 없으면 빈 문자열) |
| countries_display | string | `🇰🇷` | 활성 배송 국가를 국기 이모지로 표시한 문자열 (최대 3개, 초과분은 `+N` 축약) |
| is_active | boolean | `true` | 활성 여부 |
| is_default | boolean | `false` | 기본 배송정책 여부 |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 10:44:49` | 최종 수정 일시 |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |


**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "기본 배송정책으로 설정되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "기본 배송정책",
            "en": "Default Shipping Policy"
        },
        "name_localized": "기본 배송정책",
        "fee_summary": "KR: 배송비: 3,000원",
        "countries_display": "🇰🇷",
        "is_active": true,
        "is_default": false,
        "sort_order": 0,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 10:44:49",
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.update`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 지정한 배송정책을 기본 배송정책으로 설정합니다. `sirsoft-ecommerce.shipping-policies.update` 권한이 필요하며, 컨트롤러가 `getDetail()` 로 정책을 조회해 없으면 404 를 반환한 뒤 `ShippingPolicyService::setDefault()` 가 해당 정책을 기본값으로 지정합니다(기존 기본 정책은 해제). 별도 정책이 매칭되지 않을 때 적용되는 기본 배송정책을 바꿀 때 사용합니다.


### PATCH /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/toggle-active
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.toggle-active -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.toggle-active`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@toggleActive`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/toggle-active HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | object | `{"ko":"기본 배송정책","en":"Default Shipping Policy"}` | 정책명 (로케일별 값 객체) |
| name_localized | string | `기본 배송정책` | `name` 의 현재 로케일 해석 값 |
| country_settings | array | `[]` | 국가별 배송 설정 목록 (`countrySettings` 관계가 로드된 경우에만 포함) |
| fee_summary | string | `KR: 배송비: 3,000원` | 활성 국가별 설정을 종합한 배송비 요약 텍스트 (활성 설정 없으면 빈 문자열) |
| countries_display | string | `🇰🇷` | 활성 배송 국가를 국기 이모지로 표시한 문자열 (최대 3개, 초과분은 `+N` 축약) |
| is_active | boolean | `true` | 활성 여부 |
| is_default | boolean | `false` | 기본 배송정책 여부 |
| sort_order | integer | `0` | 표시 정렬 순서 값 (작을수록 우선) |
| created_at | string | `2026-07-08 10:44:49` | 생성 일시 |
| updated_at | string | `2026-07-08 10:44:49` | 최종 수정 일시 |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |


**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배송정책 상태가 변경되었습니다.",
    "data": {
        "id": 1,
        "name": {
            "ko": "기본 배송정책",
            "en": "Default Shipping Policy"
        },
        "name_localized": "기본 배송정책",
        "fee_summary": "KR: 배송비: 3,000원",
        "countries_display": "🇰🇷",
        "is_active": true,
        "is_default": false,
        "sort_order": 0,
        "created_at": "2026-07-08 10:44:49",
        "updated_at": "2026-07-08 10:44:49",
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
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.update`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외(인프라 장애·코드 결함)는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 관리자가 배송정책 1건의 활성 상태를 토글합니다. `sirsoft-ecommerce.shipping-policies.update` 권한이 필요하며, 컨트롤러가 `getDetail()` 로 정책을 조회해 없으면 404 를 반환한 뒤 `ShippingPolicyService::toggleActive()` 가 현재 활성 여부를 반전시키고 갱신된 리소스를 반환합니다. 목록 화면에서 개별 정책의 사용여부 스위치를 켜고 끌 때 사용합니다.



---

### GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/claim-settings
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.claim-settings.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.claim-settings.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@claimSettings`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.read`

배송정책의 클레임 설정을 조회합니다 — 클레임 유형(교환/반품)별 **회수지** 1건씩과, 국가별
설정의 **클레임 배송비 축**(`claim_fee_mode`/`return_fixed_fee`/`exchange_fixed_fee`)입니다.
회수지는 신청 시점에 클레임 헤더의 `return_address_snapshot` 으로 복사되므로, 이후 여기서
바꿔도 이미 접수된 건의 회수지는 흔들리지 않습니다.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| id | path | integer | 예 | — | 대상 배송정책의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/admin/shipping-policies/12/claim-settings HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| addresses.exchange | object\|null | 교환 회수지 (`{id, claim_type, recipient_name, phone, zipcode, address1, address2, country_code}`) — 미등록이면 null |
| addresses.return | object\|null | 반품 회수지 — 미등록이면 null |
| country_settings[] | array | 국가별 설정 전체 표현(`ShippingPolicyCountrySettingResource`) — 클레임 축 `claim_fee_mode`(`fixed` 고정액 / `original_policy` 원 정책 재계산), `claim_fee_mode_label`, `return_fixed_fee`(편도), `exchange_fixed_fee`(왕복) 포함 |

**응답 예시 (200)**

```json
{
  "success": true,
  "message": "클레임 배송 설정을 조회했습니다.",
  "data": {
    "addresses": {
      "exchange": null,
      "return": {
        "id": 3,
        "claim_type": "return",
        "recipient_name": "반품 담당자",
        "phone": "02-1234-5678",
        "zipcode": "06236",
        "address1": "서울시 강남구 테헤란로 1",
        "address2": "3층",
        "country_code": "KR"
      }
    },
    "country_settings": [
      {
        "id": 11,
        "country_code": "KR",
        "claim_fee_mode": "fixed",
        "claim_fee_mode_label": "고정액",
        "return_fixed_fee": 3000,
        "exchange_fixed_fee": 6000
      }
    ]
  }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.read`)이 없거나, 대상 배송정책이 요청자의 **스코프 밖**인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 배송정책이 없는 경우 |

<!-- @generated:end -->

**설명** 배송정책 편집 화면의 클레임 탭이 진입 시 기존 값을 불러오는 데 사용합니다. 회수지는
정책 × 유형당 최대 1건이라 미등록 유형은 키를 유지한 채 `null` 로 내려갑니다(키 자체가 빠지지
않으므로 화면이 분기 없이 빈 폼을 그릴 수 있습니다). 국가별 설정은 상세 표현이라 클레임 축이
포함되며, 목록 표현(`toListArray`)에는 실리지 않습니다.

---

### PUT /api/modules/sirsoft-ecommerce/admin/shipping-policies/{id}/claim-settings
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.shipping-policies.claim-settings.update -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.shipping-policies.claim-settings.update`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ShippingPolicyController@updateClaimSettings`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.shipping-policies.update`

배송정책의 클레임 설정을 수정합니다. **부분 수정 계약**입니다 — 보낸 축만 반영합니다:

- `addresses.{exchange|return}`: 키가 있으면 upsert, 값이 `null` 이면 삭제, 키가 없으면 불변.
- `country_settings`: 나열된 국가만 갱신합니다. 국가 코드는 **이 정책의 국가별 설정에 실재**해야
  합니다 — 미등록 국가·다른 정책의 국가는 요청 검증 422(`errors` 동반)입니다. 본 폼 저장
  (`PUT /{id}`)과 달리 국가별 설정 행을 지우거나 만들지 않습니다.
- 국가 항목 안의 고정액 2종도 **값이 실린 축만 반영**합니다 — 키가 없거나 `null` 이면 기존 값이
  그대로 남습니다. 고정액 입력란이 비활성인 모드(`original_policy`)로 바꾸면서 두 키를 빼고
  보내도 저장해 둔 고정액이 사라지지 않습니다. `0` 은 유효값이라 그대로 반영됩니다
  (본 폼 저장의 승계 판정과 같은 기준).

본 폼 저장(`PUT /{id}`)은 국가별 설정을 삭제 후 재생성하지만, 클레임 축 3종을 보내지 않은
항목은 기존 값(동일 `country_code`)을 **승계**합니다 — 클레임 탭에서 저장한 값이 본 폼 저장
한 번에 초기화되지 않습니다. 본 폼이 클레임 축을 명시로 실으면 그 값이 쓰입니다
(`country_settings.*.claim_fee_mode` 등 — 검증 규칙은 두 경로가 동일).

승계 판정은 키 부재와 명시 `null` 을 모두 "값 없음" 으로 봅니다(`0` 은 유효값). 승계할 기존
행이 없는 경우 — 정책 **생성**(`POST /`)이나 본 폼에서 **새 국가를 추가**할 때 — 는 컬럼
기본값(`fixed` / `0` / `0`)이 적용됩니다. 세 컬럼 모두 NOT NULL 이므로 `null` 이 저장되는
경로는 없습니다.

**본문 파라미터**

| 파라미터 | 타입 | 필수 | 설명 |
| --- | --- | --- | --- |
| addresses | object | 아니오 | 회수지 묶음 (`exchange`/`return` 키 — 부분 수정) |
| addresses.{type}.recipient_name | string | 조건부 | 회수지 수취인명 (해당 유형 객체를 보내면 필수, max 100) |
| addresses.{type}.address1 | string | 조건부 | 회수지 기본주소 (해당 유형 객체를 보내면 필수, max 255) |
| addresses.{type}.phone | string | 아니오 | 회수지 연락처 (max 20) |
| addresses.{type}.zipcode | string | 아니오 | 회수지 우편번호 (max 10) |
| addresses.{type}.address2 | string | 아니오 | 회수지 상세주소 (max 255) |
| addresses.{type}.country_code | string | 아니오 | 회수지 국가코드 (기본 KR) |
| country_settings | array | 아니오 | 갱신할 국가 목록 |
| country_settings.*.country_code | string | 예 | 국가 코드 — 이 정책의 국가별 설정에 실재해야 한다 (distinct, 상위 스코프 exists) |
| country_settings.*.claim_fee_mode | string | 예 | 클레임 배송비 산정 모드 (`fixed`/`original_policy`) |
| country_settings.*.return_fixed_fee | number | 아니오 | 반품 클레임 배송비 고정액 — 편도 (min 0, 생략·null 이면 기존 값 유지) |
| country_settings.*.exchange_fixed_fee | number | 아니오 | 교환 클레임 배송비 고정액 — 왕복 (min 0, 생략·null 이면 기존 값 유지) |

**요청 예시**

```json
{
  "addresses": {
    "return": {
      "recipient_name": "반품 담당자",
      "phone": "02-1234-5678",
      "zipcode": "06236",
      "address1": "서울시 강남구 테헤란로 1",
      "address2": "3층",
      "country_code": "KR"
    }
  },
  "country_settings": [
    {"country_code": "KR", "claim_fee_mode": "fixed", "return_fixed_fee": 3000, "exchange_fixed_fee": 6000}
  ]
}
```

**응답 필드** (`data` 내부)

GET 과 같은 형태(`addresses` + `country_settings`)를 수정 반영 상태로 반환합니다 — 두 경로가
같은 조립기(`claimSettingsPayload`)를 쓰므로 필드 구성이 갈리지 않습니다.

**응답 예시 (200)**

```json
{
  "success": true,
  "message": "클레임 배송 설정이 저장되었습니다.",
  "data": {
    "addresses": {
      "exchange": null,
      "return": {
        "id": 3,
        "claim_type": "return",
        "recipient_name": "반품 담당자",
        "phone": "02-1234-5678",
        "zipcode": "06236",
        "address1": "서울시 강남구 테헤란로 1",
        "address2": "3층",
        "country_code": "KR"
      }
    },
    "country_settings": [
      {
        "id": 11,
        "country_code": "KR",
        "claim_fee_mode": "fixed",
        "claim_fee_mode_label": "고정액",
        "return_fixed_fee": 3000,
        "exchange_fixed_fee": 6000
      }
    ]
  }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.shipping-policies.update`)이 없거나, 요청자의 권한 범위(**스코프**) 밖 대상인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 배송정책이 없는 경우 |
| 422 | Unprocessable Entity | 요청 검증 실패 (`errors` 동반) — 이 정책에 없는 국가 코드, 잘못된 산정 모드, 음수 배송비, 회수지 필수 항목 누락 |
| 500 | Internal Server Error | 서버 내부 오류 — 도메인 규칙 위반이 아닌 예외는 4xx 로 뭉개지 않고 500 으로 구분한다 |

<!-- @generated:end -->

**설명** 배송정책 편집 화면의 클레임 탭(교환/반품 회수지 + 국가별 클레임 배송비)이 쓰는
전용 저장 경로입니다. 회수지는 정책 × 유형당 1건이며, 클레임 신청 시점에 스냅샷으로 동결됩니다.

본 폼 저장의 승계 판정은 "키 부재" 가 아니라 **"값 없음"**(키 부재 + 명시 `null`)입니다. 클레임
축 3종은 모두 NOT NULL 이라 `null` 은 저장 가능한 값이 아니므로, 폼이 빈 필드를 `null` 로 실어
보내도 기존 값이 살아남습니다. `0` 은 유효값이라 그대로 반영됩니다(무료로 내리는 조작이
승계에 먹히지 않습니다).
