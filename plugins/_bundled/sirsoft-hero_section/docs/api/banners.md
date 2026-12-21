# Banners API 레퍼런스

> **소유**: plugin `sirsoft-hero_section` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Banners 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/plugins/sirsoft-hero_section/admin/banners
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.index -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.index`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | query | string | 예 | max 50 | 노출 위치 키(확장점 이름, 예 `home_hero`). 비우면 `home_hero`. 배너가 남은 등록되지 않은 위치도 열 수 있다 |
| target_key | query | string | 아니오 | max 100 | 동적 위치의 대상 키(게시판·상품·카테고리 id). 동적 위치에서 비우면 빈 목록(통계는 실림), 정적 위치는 무시 |
| status | query | string | 아니오 | — | 상태 필터 (해당 상태의 항목만 조회) |
| search | query | string | 아니오 | max 100 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| sort_by | query | string | 아니오 | — | 정렬 기준 필드명 |
| sort_order | query | string | 아니오 | — | 정렬 방향 (asc 오름차순 / desc 내림차순) |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| metrics_period | query | string | 아니오 | — | 행별 `metrics` 기간 프리셋 `7d`·`30d`·`90d`·`12m`·`all`(사이트 날짜 기준, 오늘까지). 기본 `30d` |
| metrics_from | query | date | 아니오 | — | 행별 `metrics` 직접 지정 기간 시작일(Y-m-d) — 주면 `metrics_period` 보다 우선, 최대 3,660일 |
| metrics_to | query | date | 아니오 | — | 행별 `metrics` 직접 지정 기간 종료일(Y-m-d, `metrics_from` 이후). 비우면 `metrics_from` 하루 |

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/banners?position=%EC%98%88%EC%8B%9C%EA%B0%92&status=%EC%98%88%EC%8B%9C%EA%B0%92&search=%EC%98%88%EC%8B%9C%EA%B0%92&sort_by=%EC%98%88%EC%8B%9C%EA%B0%92&sort_order=%EC%98%88%EC%8B%9C%EA%B0%92&page=1&per_page=1&metrics_from=2026-01-01&metrics_period=%EC%98%88%EC%8B%9C%EA%B0%92&metrics_to=2026-01-01&target_key=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data` 객체 안에 행 배열(`data`)·`abilities`·`statistics`·`pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data[] | array | `[{"id":659,"position":"home_hero","is_active":true,"statu…` | 배너 목록(쪽 단위) |
| data[].id | integer | `659` | 배너 식별자 |
| data[].position | string | `home_hero` | 노출 위치 키 — 확장점 이름과 같다(위치 등록 필터 목록) |
| data[].position_registered | boolean | `true` | 위치가 지금 등록돼 있는지 — false 면 「등록되지 않은 위치」(위치를 더한 확장이 꺼짐) |
| data[].target_key | string\|null | `null` | 동적 위치의 대상 키(게시판·상품·카테고리 id), 정적 위치는 null |
| data[].target_label | string\|null | `null` | 대상 이름(현재 언어) — 정적·등록되지 않은 위치·없는 대상은 null |
| data[].target_exists | boolean\|null | `null` | 대상이 있는지 — false 면 「없는 대상」, 정적·등록되지 않은 위치는 null |
| data[].is_active | boolean | `true` | 사용 여부 |
| data[].status | string | `active` | 지금 시각 기준 상태 `active`(노출중)·`scheduled`(예약)·`ended`(종료)·`inactive`(비활성) — 저장하지 않고 조회 때 계산 |
| data[].sort_order | integer | `0` | 위치 안 순서(0부터) |
| data[].display_period | string | `always` | `always`(상시)·`range`(기간 지정) |
| data[].starts_at_display | string\|null | `null` | 노출 시작(사이트 시간대 표시 문자열, 상시면 null) |
| data[].ends_at_display | string\|null | `null` | 노출 종료(사이트 시간대 표시 문자열, 상시면 null) |
| data[].title | object | `{"ko":"가을 신상품","en":"Autumn arrivals"}` | 언어별 제목 원본 |
| data[].title_localized | string | `Autumn arrivals` | 요청 언어로 고른 제목(없으면 기본 언어) |
| data[].title_locales | array | `["ko","en"]` | 제목이 입력된 언어 목록 |
| data[].created_at_display | string | `2026-10-26 10:20:17` | 등록일(사이트 시간대) |
| data[].thumbnail | object\|null | `{"id":717,"hash":"FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIoj…` | PC 이미지(업로드 응답과 같은 모양, 없으면 null) |
| data[].has_mobile_image | boolean | `false` | 모바일 이미지가 있는지 — 없으면 사이트가 PC 이미지를 세로 비율로 잘라 쓴다 |
| data[].button_without_link | boolean | `false` | 버튼 문구가 어느 언어에든 있는데 이동 주소가 없는지 — 그러면 사이트에 버튼이 보이지 않는다 |
| data[].abilities | object | `{"can_update":true,"can_delete":true}` | 이 배너에 대한 `can_update`·`can_delete` |
| data[].metrics | object | `{"impressions":120,"clicks":6,"ctr":5.0}` | 목록 기간(쿼리 `metrics_period`·`metrics_from`·`metrics_to`, 기본 최근 30일)의 노출·클릭 합과 클릭률(%, 소수 첫째 자리, 노출 0 이면 null) |
| data[].thumbnail.device | string | `pc` | 기기(썸네일은 늘 `pc`) |
| data[].thumbnail.url | string | `/api/plugins/sirsoft-hero_section/ima…` | 공개 이미지 주소(인증 불필요) |
| data[].thumbnail.width | integer | `1920` | 올릴 때 잰 가로(px) — 권장 크기 안내·화면 밀림 방지에 쓴다 |
| data[].thumbnail.height | integer | `640` | 올릴 때 잰 세로(px) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 목록 단추용 `can_create`·`can_update`·`can_delete` |
| statistics.positions | object | `{"home_hero":2,"shop_hero":0}` | 위치별 배너 수(탭 건수) — 배너가 있는 모든 위치 키(등록되지 않은 위치 포함), 0건 위치는 키가 없다 |
| statistics.targets | object | `{}` | 요청한 위치의 대상별 배너 수(`{"2": 3}`) — 정적 위치는 빈 객체 |
| statistics.statuses | object | `{"active":1,"scheduled":1,"ended":0,"inactive":0}` | 이 자리(위치 + 대상)의 상태별 배너 수 |
| pagination | object | `{"current_page":1,"last_page":1,"per_page":20,"total":2,"…` | `current_page`·`last_page`·`per_page`·`total`·`from`·`to`·`has_more_pages` |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배너를 불러왔습니다.",
    "data": {
        "data": [],
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        },
        "statistics": {
            "positions": [],
            "targets": [],
            "statuses": {
                "active": 0,
                "scheduled": 0,
                "ended": 0,
                "inactive": 0
            }
        },
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 25,
            "total": 0,
            "from": null,
            "to": null,
            "has_more_pages": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

관리자 목록. 쿼리 `position`(기본 `home_hero` — 등록된 위치, 또는 배너가 남은 등록되지 않은 위치)·`target_key`(동적 위치의 대상 — 비면 빈 목록이고 통계는 그대로, 정적 위치에 보내면 422)·`status`(active·scheduled·ended·inactive)·`search`(제목, 모든 번역 언어)·`sort_by`(sort_order·created_at·status)·`sort_order`·`page`·`per_page`(1~100). 상태 필터·정렬은 SQL 에서 기간 조건으로 처리해 총건수·쪽 수가 정확하다. 등록되지 않은 위치는 대상을 가리지 않고 그 위치 배너를 모두 보인다(확인·수정·삭제용). 응답에 `statistics{positions{위치: 건수}, targets{대상: 건수}, statuses{active,scheduled,ended,inactive}}` 와 목록 단추용 `abilities{can_create,can_update,can_delete}`, 행마다 `status`·`thumbnail`·`title_localized`·`title_locales`·기간 표시 문자열(사이트 시간대)·`abilities`.


### POST /api/plugins/sirsoft-hero_section/admin/banners
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.store -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.store`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | body | string | 예 | max 50 | 노출 위치 키(확장점 이름, 등록된 위치). 수정에서 바꾸면 새 위치 맨 뒤로 간다 |
| target_key | body | string | 아니오 | max 100 | 동적 위치의 대상 키(게시판·상품·카테고리 id) — 동적 위치는 필수이고 실제로 있는 대상이어야 한다, 정적 위치는 null 로 저장 |
| media_type | body | string | 아니오 | — | 미디어 종류 `image`(기본)·`video`(직접 올린 MP4·WEBM). 등록에서 빼면 이미지, 수정에서 빼면 저장된 값 |
| is_active | body | boolean | 예 | — | 활성 여부 (true 활성 / false 비활성) |
| display_period | body | string | 예 | — | 노출 기간 방식 `always`(상시)·`range`(`starts_at`·`ends_at` 사이트 시간대로 지정, UTC 로 바꿔 저장) |
| starts_at | body | date | 예 | — | starts 일시 |
| ends_at | body | date | 예 | — | ends 일시 |
| title | body | array | 예 | — | 제목 |
| eyebrow | body | array | 아니오 | — | 언어별 머리글(제목 위 짧은 한 줄, 언어별 최대 50자) |
| eyebrow_visible | body | boolean | 아니오 | — | 머리글 표시 여부 — 빼면 저장된 값(처음이면 보임) |
| eyebrow_color | body | string | 아니오 | — | 머리글 색 `#RRGGBB` — 빼면 저장된 값(처음이면 `#FFFFFF`) |
| description | body | array | 아니오 | — | 설명 |
| button_text | body | array | 아니오 | — | 언어별 버튼 문구(언어별 최대 30자). 없으면 배너 전체가 링크 |
| image_alt | body | array | 아니오 | — | 언어별 이미지 대체 텍스트(언어별 최대 200자) |
| title_visible | body | boolean | 예 | — | 제목 표시 여부 |
| title_color | body | string | 예 | — | 제목 색 `#RRGGBB` |
| title_align | body | string | 예 | — | 제목 정렬 `left`·`center`·`right` — 머리글도 이 정렬을 따른다 |
| description_visible | body | boolean | 예 | — | 설명 표시 여부 |
| description_color | body | string | 예 | — | 설명 색 `#RRGGBB` |
| description_align | body | string | 예 | — | 설명 정렬 `left`·`center`·`right` |
| link_url | body | string | 아니오 | max 2048 | 클릭 시 이동할 주소(사이트 경로 또는 http(s)). 비우면 링크 없음 |
| link_new_window | body | boolean | 예 | — | 링크를 새 창으로 열지 여부 |
| presentation | body | array | 아니오 | — | 표현 설정 객체(초점·문구 자리·효과·구성). 모르는 키는 422. 등록에서 빼거나 null 이면 기본값, 수정에서 빼면 기존 값 유지·null 이면 기본값 |
| presentation.pc_x | body | integer | 아니오 | between 0,100 | PC 이미지 초점 가로 위치(%, 기본 50) |
| presentation.pc_y | body | integer | 아니오 | between 0,100 | PC 이미지 초점 세로 위치(%, 기본 50) |
| presentation.mobile_x | body | integer | 아니오 | between 0,100 | 모바일 이미지 초점 가로 위치(%, 기본 50) |
| presentation.mobile_y | body | integer | 아니오 | between 0,100 | 모바일 이미지 초점 세로 위치(%, 기본 50) |
| presentation.text_pc_x | body | integer | 아니오 | between 0,100 | PC 문구 가로 자리(0 왼쪽 ~ 100 오른쪽, 기본 0) |
| presentation.text_pc_y | body | integer | 아니오 | between 0,100 | PC 문구 세로 자리(0 위 ~ 100 아래, 기본 100) |
| presentation.text_mobile_x | body | integer | 아니오 | between 0,100 | 모바일 문구 가로 자리(0 왼쪽 ~ 100 오른쪽, 기본 0) |
| presentation.text_mobile_y | body | integer | 아니오 | between 0,100 | 모바일 문구 세로 자리(0 위 ~ 100 아래, 기본 100) |
| presentation.overlay | body | string | 아니오 | — | 문구 뒤 그라데이션 배경 `none`(기본)·`dark`·`light` |
| presentation.text_width | body | integer | 아니오 | between 30,100 | 문구 상자 폭(%, 기본 100) — 기기별 폭이 null 일 때 쓰는 공통값 |
| presentation.animation | body | string | 아니오 | — | 문구 등장 효과 `none`(기본)·`rise`·`fade`·`left`·`right`·`zoom`·`blur`·`letters`·`sequence` |
| presentation.animation_speed | body | string | 아니오 | — | 등장 효과 속도 `slow`(1초)·`normal`(0.6초, 기본)·`fast`(0.35초) |
| presentation.animation_delay | body | number | 아니오 | between 0,2 | 첫 줄 등장 전 지연(초, 0.1초 단위, 기본 0) |
| presentation.tone | body | string | 아니오 | — | 배너 바탕 밝기 `dark`(기본)·`light` — 메뉴 겹치기 때 상단 메뉴 글자색을 정한다 |
| presentation.layout | body | string | 아니오 | — | 배너 구성 `background`(배경형, 기본)·`promo`(프로모션형: 바탕색 위에 문구 칸과 그림 칸을 나눔) |
| presentation.background_color | body | string | 아니오 | — | 띠 바탕색 `#RRGGBB` 또는 null(기본) — 프로모션형 바탕, 배경형은 이미지 받기 전 바탕 |
| presentation.text_width_pc | body | integer | 아니오 | between 30,100 | PC 문구 폭(%) — null(기본)이면 `text_width` |
| presentation.text_width_mobile | body | integer | 아니오 | between 30,100 | 모바일 문구 폭(%) — null(기본)이면 `text_width` |
| presentation.media_animation | body | string | 아니오 | — | 그림(미디어) 등장 효과 `none`(기본)·`fade`·`right` — 속도·지연은 문구 설정을 따른다 |
| temp_key | body | string | 예 | max 64 | 이 화면의 임시 업로드 묶음 키 — `POST /admin/banner-images` 로 올린 이미지·영상을 `*_image_id`·`*_video_id` 로 고를 때 쓴다 |
| pc_image_id | body | integer | 아니오 | — | pc image 식별자 |
| mobile_image_id | body | integer | 아니오 | — | mobile image 식별자 |
| pc_video_id | body | integer | 아니오 | — | pc video 식별자 |
| mobile_video_id | body | integer | 아니오 | — | mobile video 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-hero_section.banner.store_validation_rules`).

**요청 예시**

```http
POST /api/plugins/sirsoft-hero_section/admin/banners HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 만든 배너 상세(조회 응답과 같은 모양)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `659` | 배너 식별자 |
| position | string | `home_hero` | 노출 위치 키 — 확장점 이름과 같다(위치 등록 필터 목록) |
| target_key | string\|null | `null` | 동적 위치의 대상 키, 정적 위치는 null. 상세는 `target_label`·`target_exists`·`position_registered` 도 싣는다 |
| is_active | boolean | `true` | 사용 여부 |
| status | string | `active` | 지금 시각 기준 상태 `active`(노출중)·`scheduled`(예약)·`ended`(종료)·`inactive`(비활성) — 저장하지 않고 조회 때 계산 |
| sort_order | integer | `0` | 위치 안 순서(0부터) |
| display_period | string | `always` | `always`(상시)·`range`(기간 지정) |
| starts_at_display | string\|null | `null` | 노출 시작(사이트 시간대 표시 문자열, 상시면 null) |
| ends_at_display | string\|null | `null` | 노출 종료(사이트 시간대 표시 문자열, 상시면 null) |
| title | object | `{"ko":"가을 신상품","en":"Autumn arrivals"}` | 언어별 제목 원본 |
| title_localized | string | `Autumn arrivals` | 요청 언어로 고른 제목(없으면 기본 언어) |
| title_locales | array | `["ko","en"]` | 제목이 입력된 언어 목록 |
| created_at_display | string | `2026-10-26 10:20:17` | 등록일(사이트 시간대) |
| description | object\|null | `{"ko":"최대 30% 할인"}` | 언어별 설명 원본(없으면 null) |
| button_text | object\|null | `{"ko":"보러 가기"}` | 언어별 버튼 문구 원본(없으면 null — 배너 전체가 링크) |
| image_alt | object\|null | `{"ko":"가을 신상품 배너"}` | 언어별 대체 텍스트 원본(없으면 null) |
| title_visible | boolean | `true` | 제목 표시 여부 |
| title_color | string | `#FFFFFF` | 제목 색 `#RRGGBB` |
| title_align | string | `left` | 제목 정렬 `left`·`center`·`right` |
| description_visible | boolean | `true` | 설명 표시 여부 |
| description_color | string | `#E5E7EB` | 설명 색 `#RRGGBB` |
| description_align | string | `left` | 설명 정렬 |
| link_url | string\|null | `/shop` | 이동할 주소(사이트 경로 또는 http(s), 없으면 null) |
| link_new_window | boolean | `false` | 새 창 열기 |
| starts_at_local | string\|null | `null` | 노출 시작 — 수정 화면 입력값(사이트 시간대 `Y-m-d\TH:i`, 상시면 null) |
| ends_at_local | string\|null | `null` | 노출 종료 — 수정 화면 입력값 |
| images | object | `{"pc":{"id":717,"hash":"FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaow…` | `pc`·`mobile` 이미지(업로드 응답과 같은 모양, 모바일 없으면 null) |
| images.pc.id | integer | `717` | 이미지 식별자 |
| images.pc.hash | string | `FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWI…` | 공개 주소에 쓰는 64자 해시(불변) |
| images.pc.device | string | `pc` | 기기 `pc`·`mobile` |
| images.pc.url | string | `/api/plugins/sirsoft-hero_section/ima…` | 공개 이미지 주소(인증 불필요) |
| images.pc.download_url | string | `/api/plugins/sirsoft-hero_section/ima…` | 원본 한 장의 주소 — 공개 자산 디스크(public·CDN) 행이면 `direct_url`, 아니면 `url` 과 같음 |
| images.pc.preview_url | string | `/api/plugins/sirsoft-hero_section/ima…` | 썸네일 기준 공개 API 주소(`url` 과 같음) — 관리자 업로더·목록 미리보기가 `?size=` 를 붙여 받는다 |
| images.pc.direct_url | string\|null | `null` | 행 disk 의 직접 주소(공개 자산 디스크 행만, 사이트 마운트 접두사 없는 절대 주소). 아니면 null |
| images.pc.original_filename | string | `pc.jpg` | 올린 파일의 원래 이름 |
| images.pc.mime_type | string | `image/jpeg` | 파일 형식 |
| images.pc.size | integer | `19891` | 바이트 크기 |
| images.pc.size_formatted | string | `19.42 KB` | 사람이 읽는 크기 |
| images.pc.width | integer | `1920` | 올릴 때 잰 가로(px) — 권장 크기 안내·화면 밀림 방지에 쓴다 |
| images.pc.height | integer | `640` | 올릴 때 잰 세로(px) |
| images.pc.order | integer | `0` | 첨부 순서(배너당 기기별 1장이라 늘 0) |
| images.pc.is_image | boolean | `true` | 이미지 여부(늘 true) |
| abilities | object | `{"can_update":true,"can_delete":true}` | `can_update`·`can_delete` |

**응답 예시**

```json
{
    "success": true,
    "message": "배너를 등록했습니다.",
    "data": {
        "id": 659,
        "position": "home_hero",
        "is_active": true,
        "status": "active",
        "sort_order": 0,
        "display_period": "always",
        "starts_at_display": null,
        "ends_at_display": null,
        "title": {
            "ko": "가을 신상품",
            "en": "Autumn arrivals"
        },
        "title_localized": "Autumn arrivals",
        "title_locales": [
            "ko",
            "en"
        ],
        "created_at_display": "2026-10-26 10:20:17",
        "description": {
            "ko": "최대 30% 할인"
        },
        "button_text": {
            "ko": "보러 가기"
        },
        "image_alt": {
            "ko": "가을 신상품 배너"
        },
        "title_visible": true,
        "title_color": "#FFFFFF",
        "title_align": "left",
        "description_visible": true,
        "description_color": "#E5E7EB",
        "description_align": "left",
        "link_url": "/shop",
        "link_new_window": false,
        "starts_at_local": null,
        "ends_at_local": null,
        "images": {
            "pc": {
                "id": 717,
                "hash": "FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                "device": "pc",
                "url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                "download_url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                "original_filename": "pc.jpg",
                "mime_type": "image/jpeg",
                "size": 19891,
                "size_formatted": "19.42 KB",
                "width": 1920,
                "height": 640,
                "order": 0,
                "is_image": true
            },
            "mobile": {
                "id": 718,
                "hash": "KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                "device": "mobile",
                "url": "/api/plugins/sirsoft-hero_section/images/KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                "download_url": "/api/plugins/sirsoft-hero_section/images/KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                "original_filename": "m.jpg",
                "mime_type": "image/jpeg",
                "size": 12535,
                "size_formatted": "12.24 KB",
                "width": 750,
                "height": 1000,
                "order": 0,
                "is_image": true
            }
        },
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
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

배너 등록. 먼저 `POST /admin/banner-images` 로 같은 `temp_key` 에 PC 이미지(필수)·모바일 이미지(선택)를 올린 뒤 부른다. 본문: position(등록된 위치), target_key(동적 위치면 필수 — 해석기가 「있다」고 한 대상만, 정적 위치에 보내면 422), is_active, display_period(always·range), starts_at·ends_at(range 일 때 필수, 사이트 시간대 `Y-m-d\TH:i`, 종료 > 시작), title(사이트 기본 언어 필수)·description·button_text·image_alt(다국어 객체), title/description_visible·color(#RRGGBB)·align(left·center·right), link_url(`/…` 또는 http(s), `//`·`/\` 시작과 다른 스킴 거부), link_new_window, temp_key, (선택) media_type(`image` 기본·`video`, 그 밖은 422 — 유튜브 등 제3자 영상 플랫폼은 받지 않는다), pc_video_id·mobile_video_id(`video` 일 때 — 같은 묶음의 영상 ID, PC 영상 필수: 없으면 `pc_video` 422), (선택) pc_image_id·mobile_image_id — 같은 `temp_key` 묶음의 이미지 ID. PC 이미지는 어느 미디어 종류든 대표 이미지로 필수다. 보낸 기기는 그 이미지만 붙고(`mobile_image_id: null` 이면 모바일 없음), 보내지 않은 기기는 묶음의 가장 최근 이미지가 붙는다 — 기기마다 한 장. 다른 묶음·다른 기기 이미지는 422(「고른 이미지를 찾을 수 없습니다」). 붙지 않은 임시 이미지는 매일 정리 명령이 지운다. 자리(위치 + 대상) 맨 뒤 순서로 저장된다. 훅 before/after_create 발행.


### DELETE /api/plugins/sirsoft-hero_section/admin/banners/bulk
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.bulk-destroy -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.bulk-destroy`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@bulkDestroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | query | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |

**요청 예시**

```http
DELETE /api/plugins/sirsoft-hero_section/admin/banners/bulk HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 처리 건수._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `2` | 삭제한 배너 수(이미지 파일 포함) |

**응답 예시**

```json
{
    "success": true,
    "message": "배너 2개를 삭제했습니다.",
    "data": {
        "count": 2
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.delete`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

고른 배너(`ids` 1~100개)를 **영구 삭제**한다 — 배너마다 PC·모바일 이미지를 떼어 낸 뒤 배너를 지우고, 이어서 이미지 파일·행을 지운다(파일 삭제가 실패한 이미지는 임시 이미지로 남아 매일 정리 명령이 다시 지운다). 활동 로그는 배너마다 한 줄. 되돌릴 수 없으므로 잠시 내리려면 일괄 비노출을 쓴다.


### PATCH /api/plugins/sirsoft-hero_section/admin/banners/bulk-status
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.bulk-status -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.bulk-status`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@bulkStatus`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| is_active | body | boolean | 예 | — | 활성 여부 (true 활성 / false 비활성) |

**요청 예시**

```http
PATCH /api/plugins/sirsoft-hero_section/admin/banners/bulk-status HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 처리 건수._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer | `1` | 노출 여부를 바꾼 배너 수 |

**응답 예시**

```json
{
    "success": true,
    "message": "배너 1개의 노출 여부를 바꿨습니다.",
    "data": {
        "count": 1
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

고른 배너(`ids` 1~100개)의 사용 여부(`is_active`)를 바꾼다(노출·비노출). 활동 로그는 배너마다 한 줄, 관련 위치의 공개 캐시는 즉시 비워진다. 응답 `data.count` = 바뀐 건수.


### GET /api/plugins/sirsoft-hero_section/admin/banners/order
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.order -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.order`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@orderList`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | query | string | 예 | max 50 | 순서·미리보기를 볼 노출 위치 키(등록된 위치만) |
| target_key | query | string | 아니오 | max 100 | 동적 위치의 대상 키 — 동적 위치에서 비우면 빈 목록, 정적 위치는 무시 |

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/banners/order HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: [순서 변경] 창이 쓰는 위치 전체 목록._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data[] | array | `[{"id":659,"position":"home_hero","is_active":true,"statu…` | 그 위치의 배너 전부(순서대로, 쪽 나눔 없음) — 목록 행과 같은 모양 |
| data[].id | integer | `659` | 배너 식별자 |
| data[].status | string | `active` | 지금 시각 기준 상태 `active`(노출중)·`scheduled`(예약)·`ended`(종료)·`inactive`(비활성) — 저장하지 않고 조회 때 계산 |
| data[].sort_order | integer | `0` | 위치 안 순서(0부터) |
| data[].title_localized | string | `Autumn arrivals` | 요청 언어로 고른 제목(없으면 기본 언어) |
| data[].thumbnail | object\|null | `{"id":717,"hash":"FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIoj…` | PC 이미지(업로드 응답과 같은 모양, 없으면 null) |
| data[].has_mobile_image | boolean | `false` | 모바일 이미지가 있는지 — 없으면 사이트가 PC 이미지를 세로 비율로 잘라 쓴다 |
| data[].button_without_link | boolean | `false` | 버튼 문구가 어느 언어에든 있는데 이동 주소가 없는지 — 그러면 사이트에 버튼이 보이지 않는다 |

**응답 예시**

```json
{
    "success": true,
    "message": "배너를 불러왔습니다.",
    "data": {
        "data": [
            {
                "id": 659,
                "position": "home_hero",
                "is_active": true,
                "status": "active",
                "sort_order": 0,
                "display_period": "always",
                "starts_at_display": null,
                "ends_at_display": null,
                "title": {
                    "ko": "가을 신상품",
                    "en": "Autumn arrivals"
                },
                "title_localized": "Autumn arrivals",
                "title_locales": [
                    "ko",
                    "en"
                ],
                "created_at_display": "2026-10-26 10:20:17",
                "thumbnail": {
                    "id": 717,
                    "hash": "FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                    "device": "pc",
                    "url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                    "download_url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                    "original_filename": "pc.jpg",
                    "mime_type": "image/jpeg",
                    "size": 19891,
                    "size_formatted": "19.42 KB",
                    "width": 1920,
                    "height": 640,
                    "order": 0,
                    "is_image": true
                },
                "abilities": {
                    "can_update": true,
                    "can_delete": true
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
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

[순서 변경] 창용 — 쿼리 `position`(등록된 위치)·`target_key`(동적 위치의 대상, 비면 빈 목록)의 배너 **전체**를 현재 순서대로 돌려준다(썸네일·제목·상태 포함, 쪽 나눔 없음).


### PUT /api/plugins/sirsoft-hero_section/admin/banners/order
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.reorder -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.reorder`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | body | string | 예 | max 50 | 순서를 바꿀 노출 위치 키(등록된 위치만) |
| target_key | body | string | 아니오 | max 100 | 동적 위치의 대상 키 — 동적 위치는 필수, 정적 위치는 무시 |
| ids | body | array | 예 | min 1 | 대상 리소스 식별자 배열 (대량 작업 대상) |

**요청 예시**

```http
PUT /api/plugins/sirsoft-hero_section/admin/banners/order HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_본문 없음: `data` 는 `null` 이다. 성공 메시지만 돌려준다._

**응답 예시**

```json
{
    "success": true,
    "message": "배너 순서를 바꿨습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

자리의 순서를 바꾼다. 본문 `position` + `target_key`(동적 위치면 필수) + `ids`(그 자리 배너 **전체**를 새 순서로). 순서는 대상마다 따로다. 빠짐·중복·다른 자리 id 가 섞이면 422 — 일부만 보내 순서 값이 겹치는 것을 막는다. sort_order 를 0 부터 다시 매기고, 활동 로그는 위치 1건, 공개 캐시는 즉시 비워진다.


### GET /api/plugins/sirsoft-hero_section/admin/banners/preview
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.preview -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.preview`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@preview`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | query | string | 예 | max 50 | 순서·미리보기를 볼 노출 위치 키(등록된 위치만) |
| target_key | query | string | 아니오 | max 100 | 동적 위치의 대상 키 — 동적 위치에서 비우면 빈 목록, 정적 위치는 무시 |

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/banners/preview HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data` 에 노출 중 배너만._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data[] | array | `[{"id":659,"position":"home_hero","is_active":true,"statu…` | 그 위치에서 지금 노출 중인 배너(순서대로) — 목록 행과 같은 모양 |
| data[].id | integer | `659` | 배너 식별자 |
| data[].status | string | `active` | 지금 시각 기준 상태 `active`(노출중)·`scheduled`(예약)·`ended`(종료)·`inactive`(비활성) — 저장하지 않고 조회 때 계산 |
| data[].sort_order | integer | `0` | 위치 안 순서(0부터) |
| data[].title_localized | string | `Autumn arrivals` | 요청 언어로 고른 제목(없으면 기본 언어) |

**응답 예시**

```json
{
    "success": true,
    "message": "배너를 불러왔습니다.",
    "data": {
        "data": [
            {
                "id": 659,
                "position": "home_hero",
                "is_active": true,
                "status": "active",
                "sort_order": 0,
                "display_period": "always",
                "starts_at_display": null,
                "ends_at_display": null,
                "title": {
                    "ko": "가을 신상품",
                    "en": "Autumn arrivals"
                },
                "title_localized": "Autumn arrivals",
                "title_locales": [
                    "ko",
                    "en"
                ],
                "created_at_display": "2026-10-26 10:20:17",
                "description": {
                    "ko": "최대 30% 할인"
                },
                "button_text": {
                    "ko": "보러 가기"
                },
                "image_alt": {
                    "ko": "가을 신상품 배너"
                },
                "title_visible": true,
                "title_color": "#FFFFFF",
                "title_align": "left",
                "description_visible": true,
                "description_color": "#E5E7EB",
                "description_align": "left",
                "link_url": "/shop",
                "link_new_window": false,
                "starts_at_local": null,
                "ends_at_local": null,
                "images": {
                    "pc": {
                        "id": 717,
                        "hash": "FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                        "device": "pc",
                        "url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                        "download_url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                        "original_filename": "pc.jpg",
                        "mime_type": "image/jpeg",
                        "size": 19891,
                        "size_formatted": "19.42 KB",
                        "width": 1920,
                        "height": 640,
                        "order": 0,
                        "is_image": true
                    },
                    "mobile": {
                        "id": 718,
                        "hash": "KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                        "device": "mobile",
                        "url": "/api/plugins/sirsoft-hero_section/images/KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                        "download_url": "/api/plugins/sirsoft-hero_section/images/KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                        "original_filename": "m.jpg",
                        "mime_type": "image/jpeg",
                        "size": 12535,
                        "size_formatted": "12.24 KB",
                        "width": 750,
                        "height": 1000,
                        "order": 0,
                        "is_image": true
                    }
                },
                "abilities": {
                    "can_update": true,
                    "can_delete": true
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
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

목록 상단 미리보기용 — 쿼리 `position`·`target_key`(동적 위치의 대상, 비면 빈 목록)의 **지금 노출 중인** 배너를 공개 API 와 같은 판정·순서로 돌려준다(관리자 상세 모양).


### DELETE /api/plugins/sirsoft-hero_section/admin/banners/{banner}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.destroy -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.destroy`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| banner | path | integer | 예 | — | 대상 banner의 식별자 |

**요청 예시**

```http
DELETE /api/plugins/sirsoft-hero_section/admin/banners/{banner} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_본문 없음: `data` 는 `null` 이다. 배너와 PC·모바일 이미지 파일을 바로 지운다._

**응답 예시**

```json
{
    "success": true,
    "message": "배너를 삭제했습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.delete`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

배너를 **영구 삭제**한다 — PC·모바일 이미지를 떼어 낸 뒤 배너를 지우고, 이어서 이미지 파일·행을 지운다(파일 삭제가 실패한 이미지는 임시 이미지로 남아 매일 정리 명령이 다시 지운다). 그 배너의 노출·클릭 기록(일별 성과 행)도 함께 지운다(일괄 삭제도 같다). 활동 로그는 남는다. 훅 before/after_delete 발행.


### GET /api/plugins/sirsoft-hero_section/admin/banners/{banner}/metrics
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.metrics -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.metrics`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerMetricsController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| banner | path | integer | 예 | — | 배너 식별자 |
| period | query | string | 아니오 | `7d`, `30d`, `90d`, `12m`, `all` | 기간 프리셋(사이트 날짜 기준, 오늘까지). 기본 `30d`. `12m` 은 365일, `all` 은 최대 3,660일 |
| from · to | query | date | 아니오 | Y-m-d, `to` 는 `from` 이후 | 직접 지정 기간 — 주면 `period` 보다 우선(최대 3,660일) |
| from | query | date | 아니오 | — | 조회 시작 값 (기간/범위 하한) |
| to | query | date | 아니오 | — | 조회 종료 값 (기간/범위 상한) |
| unit | query | string | 아니오 | `day`, `month` | 추이 단위. 기본 `day` |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-hero_section.banner.metrics_validation_rules`).

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/banners/{banner}/metrics?period=7d&from=2026-01-01&to=2026-01-01&unit=day HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| totals | object | `{"impressions":120,"clicks":6,"ctr":5.0}` | 기간 합계와 클릭률(%, 노출 0 이면 null) |
| unit · from · to | string | `day` · `2026-10-30` · `2026-11-28` | 실제 단위와 기간 |
| points[] | array | `[{"ts":"2026-11-28","impressions":4,"clicks":1,"partial":false}]` | 기간의 모든 칸(기록 없는 날·달은 0). 월 단위에서 달 전체가 기간에 들지 않으면 `partial: true` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배너 성과를 불러왔습니다.",
    "data": {
        "totals": {
            "impressions": 120,
            "clicks": 6,
            "ctr": 5.0
        },
        "unit": "day",
        "from": "2026-11-22",
        "to": "2026-11-28",
        "points": [
            {
                "ts": "2026-11-22",
                "impressions": 0,
                "clicks": 0,
                "partial": false
            },
            {
                "ts": "2026-11-28",
                "impressions": 4,
                "clicks": 1,
                "partial": false
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.read`)이 없는 경우 |
| 404 | Not Found | 배너가 없는 경우 |
| 422 | Unprocessable Entity | 모르는 프리셋·단위, `to` 가 `from` 보다 앞섬, 직접 지정 기간이 3,660일 초과 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

배너 편집 화면의 성과 카드가 읽는다. 노출·클릭은 사용자 화면 슬라이더가 [track.md](track.md) 로 보고한 값을 배너 × 사이트 날짜로 더한 것이다. 목록 쿼리(`GET …/admin/banners`)도 같은 기간 규칙으로 `metrics_period`·`metrics_from`·`metrics_to` 를 받아 행마다 `metrics` 를 싣는다.


### GET /api/plugins/sirsoft-hero_section/admin/banners/{banner}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.show -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.show`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| banner | path | integer | 예 | — | 대상 banner의 식별자 |

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/banners/{banner} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 수정 화면용 상세(다국어 원본·이미지 2종)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `659` | 배너 식별자 |
| position | string | `home_hero` | 노출 위치 키 — 확장점 이름과 같다(위치 등록 필터 목록). `target_key`·`target_label`·`target_exists`·`position_registered` 를 함께 싣는다 |
| is_active | boolean | `true` | 사용 여부 |
| status | string | `active` | 지금 시각 기준 상태 `active`(노출중)·`scheduled`(예약)·`ended`(종료)·`inactive`(비활성) — 저장하지 않고 조회 때 계산 |
| sort_order | integer | `0` | 위치 안 순서(0부터) |
| display_period | string | `always` | `always`(상시)·`range`(기간 지정) |
| starts_at_display | string\|null | `null` | 노출 시작(사이트 시간대 표시 문자열, 상시면 null) |
| ends_at_display | string\|null | `null` | 노출 종료(사이트 시간대 표시 문자열, 상시면 null) |
| title | object | `{"ko":"가을 신상품","en":"Autumn arrivals"}` | 언어별 제목 원본 |
| title_localized | string | `Autumn arrivals` | 요청 언어로 고른 제목(없으면 기본 언어) |
| title_locales | array | `["ko","en"]` | 제목이 입력된 언어 목록 |
| created_at_display | string | `2026-10-26 10:20:17` | 등록일(사이트 시간대) |
| description | object\|null | `{"ko":"최대 30% 할인"}` | 언어별 설명 원본(없으면 null) |
| button_text | object\|null | `{"ko":"보러 가기"}` | 언어별 버튼 문구 원본(없으면 null — 배너 전체가 링크) |
| image_alt | object\|null | `{"ko":"가을 신상품 배너"}` | 언어별 대체 텍스트 원본(없으면 null) |
| title_visible | boolean | `true` | 제목 표시 여부 |
| title_color | string | `#FFFFFF` | 제목 색 `#RRGGBB` |
| title_align | string | `left` | 제목 정렬 `left`·`center`·`right` |
| description_visible | boolean | `true` | 설명 표시 여부 |
| description_color | string | `#E5E7EB` | 설명 색 `#RRGGBB` |
| description_align | string | `left` | 설명 정렬 |
| link_url | string\|null | `/shop` | 이동할 주소(사이트 경로 또는 http(s), 없으면 null) |
| link_new_window | boolean | `false` | 새 창 열기 |
| starts_at_local | string\|null | `null` | 노출 시작 — 수정 화면 입력값(사이트 시간대 `Y-m-d\TH:i`, 상시면 null) |
| ends_at_local | string\|null | `null` | 노출 종료 — 수정 화면 입력값 |
| images | object | `{"pc":{"id":717,"hash":"FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaow…` | `pc`·`mobile` 이미지(업로드 응답과 같은 모양, 모바일 없으면 null) |
| images.pc.id | integer | `717` | 이미지 식별자 |
| images.pc.hash | string | `FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWI…` | 공개 주소에 쓰는 64자 해시(불변) |
| images.pc.device | string | `pc` | 기기 `pc`·`mobile` |
| images.pc.url | string | `/api/plugins/sirsoft-hero_section/ima…` | 공개 이미지 주소(인증 불필요) |
| images.pc.download_url | string | `/api/plugins/sirsoft-hero_section/ima…` | 원본 한 장의 주소 — 공개 자산 디스크(public·CDN) 행이면 `direct_url`, 아니면 `url` 과 같음 |
| images.pc.preview_url | string | `/api/plugins/sirsoft-hero_section/ima…` | 썸네일 기준 공개 API 주소(`url` 과 같음) — 관리자 업로더·목록 미리보기가 `?size=` 를 붙여 받는다 |
| images.pc.direct_url | string\|null | `null` | 행 disk 의 직접 주소(공개 자산 디스크 행만, 사이트 마운트 접두사 없는 절대 주소). 아니면 null |
| images.pc.original_filename | string | `pc.jpg` | 올린 파일의 원래 이름 |
| images.pc.mime_type | string | `image/jpeg` | 파일 형식 |
| images.pc.size | integer | `19891` | 바이트 크기 |
| images.pc.size_formatted | string | `19.42 KB` | 사람이 읽는 크기 |
| images.pc.width | integer | `1920` | 올릴 때 잰 가로(px) — 권장 크기 안내·화면 밀림 방지에 쓴다 |
| images.pc.height | integer | `640` | 올릴 때 잰 세로(px) |
| images.pc.order | integer | `0` | 첨부 순서(배너당 기기별 1장이라 늘 0) |
| images.pc.is_image | boolean | `true` | 이미지 여부(늘 true) |
| abilities | object | `{"can_update":true,"can_delete":true}` | `can_update`·`can_delete` |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "배너를 불러왔습니다.",
    "data": {
        "id": 87,
        "position": "home_hero",
        "is_active": true,
        "status": "active",
        "sort_order": 0,
        "display_period": "always",
        "starts_at_display": null,
        "ends_at_display": null,
        "title": {
            "ko": "이미지 저장 반영 확인"
        },
        "title_localized": "이미지 저장 반영 확인",
        "title_locales": [
            "ko"
        ],
        "created_at_display": "2026-10-26 16:14:10",
        "description": {
            "ko": "수정 화면에서 이미지를 바꾸고 취소·저장을 확인하세요"
        },
        "presentation": {
            "pc_x": 50,
            "pc_y": 50,
            "mobile_x": 50,
            "mobile_y": 50,
            "overlay": "none"
        },
        "revision": 0,
        "button_text": null,
        "image_alt": null,
        "title_visible": true,
        "title_color": "#FFFFFF",
        "title_align": "left",
        "description_visible": true,
        "description_color": "#E5E7EB",
        "description_align": "left",
        "link_url": "/",
        "link_new_window": false,
        "starts_at_local": null,
        "ends_at_local": null,
        "images": {
            "pc": {
                "id": 102,
                "hash": "VL0wvz5dgQSGOtSArT8MjqCgmpHx74avhuuXZwJM2R4LThwPUzoKCGYnyg6yApRW",
                "device": "pc",
                "url": "/api/plugins/sirsoft-hero_section/images/VL0wvz5dgQSGOtSArT8MjqCgmpHx74avhuuXZwJM2R4LThwPUzoKCGYnyg6yApRW",
                "download_url": "/api/plugins/sirsoft-hero_section/images/VL0wvz5dgQSGOtSArT8MjqCgmpHx74avhuuXZwJM2R4LThwPUzoKCGYnyg6yApRW",
                "original_filename": "pc_green.png",
                "mime_type": "image/png",
                "size": 5206,
                "size_formatted": "5.08 KB",
                "width": 1920,
                "height": 640,
                "order": 0,
                "is_image": true
            },
            "mobile": null
        },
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
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

수정 화면용 상세 — 다국어 원본(title·description·button_text·image_alt), 문구 표시·색·정렬, 링크, 기간(`starts_at_local`·`ends_at_local` = 사이트 시간대 datetime-local 입력값, `*_display` = 표시 문자열), 이미지 2종(`images.pc`·`images.mobile`, 업로드 응답과 같은 모양 — 관리자 업로더 첨부 필드 + url·device·가로·세로), `abilities`. 작성자 id 는 싣지 않는다.


### PUT /api/plugins/sirsoft-hero_section/admin/banners/{banner}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.banners.update -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.banners.update`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\BannerController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| banner | path | integer | 예 | — | 대상 banner의 식별자 |
| position | body | string | 예 | max 50 | 노출 위치 키(확장점 이름, 등록된 위치). 수정에서 바꾸면 새 위치 맨 뒤로 간다 |
| target_key | body | string | 아니오 | max 100 | 동적 위치의 대상 키(게시판·상품·카테고리 id) — 동적 위치는 필수이고 실제로 있는 대상이어야 한다, 정적 위치는 null 로 저장 |
| media_type | body | string | 아니오 | — | 미디어 종류 `image`(기본)·`video`(직접 올린 MP4·WEBM). 등록에서 빼면 이미지, 수정에서 빼면 저장된 값 |
| is_active | body | boolean | 예 | — | 활성 여부 (true 활성 / false 비활성) |
| display_period | body | string | 예 | — | 노출 기간 방식 `always`(상시)·`range`(`starts_at`·`ends_at` 사이트 시간대로 지정, UTC 로 바꿔 저장) |
| starts_at | body | date | 예 | — | starts 일시 |
| ends_at | body | date | 예 | — | ends 일시 |
| title | body | array | 예 | — | 제목 |
| eyebrow | body | array | 아니오 | — | 언어별 머리글(제목 위 짧은 한 줄, 언어별 최대 50자) |
| eyebrow_visible | body | boolean | 아니오 | — | 머리글 표시 여부 — 빼면 저장된 값(처음이면 보임) |
| eyebrow_color | body | string | 아니오 | — | 머리글 색 `#RRGGBB` — 빼면 저장된 값(처음이면 `#FFFFFF`) |
| description | body | array | 아니오 | — | 설명 |
| button_text | body | array | 아니오 | — | 언어별 버튼 문구(언어별 최대 30자). 없으면 배너 전체가 링크 |
| image_alt | body | array | 아니오 | — | 언어별 이미지 대체 텍스트(언어별 최대 200자) |
| title_visible | body | boolean | 예 | — | 제목 표시 여부 |
| title_color | body | string | 예 | — | 제목 색 `#RRGGBB` |
| title_align | body | string | 예 | — | 제목 정렬 `left`·`center`·`right` — 머리글도 이 정렬을 따른다 |
| description_visible | body | boolean | 예 | — | 설명 표시 여부 |
| description_color | body | string | 예 | — | 설명 색 `#RRGGBB` |
| description_align | body | string | 예 | — | 설명 정렬 `left`·`center`·`right` |
| link_url | body | string | 아니오 | max 2048 | 클릭 시 이동할 주소(사이트 경로 또는 http(s)). 비우면 링크 없음 |
| link_new_window | body | boolean | 예 | — | 링크를 새 창으로 열지 여부 |
| presentation | body | array | 아니오 | — | 표현 설정 객체(초점·문구 자리·효과·구성). 모르는 키는 422. 등록에서 빼거나 null 이면 기본값, 수정에서 빼면 기존 값 유지·null 이면 기본값 |
| presentation.pc_x | body | integer | 아니오 | between 0,100 | PC 이미지 초점 가로 위치(%, 기본 50) |
| presentation.pc_y | body | integer | 아니오 | between 0,100 | PC 이미지 초점 세로 위치(%, 기본 50) |
| presentation.mobile_x | body | integer | 아니오 | between 0,100 | 모바일 이미지 초점 가로 위치(%, 기본 50) |
| presentation.mobile_y | body | integer | 아니오 | between 0,100 | 모바일 이미지 초점 세로 위치(%, 기본 50) |
| presentation.text_pc_x | body | integer | 아니오 | between 0,100 | PC 문구 가로 자리(0 왼쪽 ~ 100 오른쪽, 기본 0) |
| presentation.text_pc_y | body | integer | 아니오 | between 0,100 | PC 문구 세로 자리(0 위 ~ 100 아래, 기본 100) |
| presentation.text_mobile_x | body | integer | 아니오 | between 0,100 | 모바일 문구 가로 자리(0 왼쪽 ~ 100 오른쪽, 기본 0) |
| presentation.text_mobile_y | body | integer | 아니오 | between 0,100 | 모바일 문구 세로 자리(0 위 ~ 100 아래, 기본 100) |
| presentation.overlay | body | string | 아니오 | — | 문구 뒤 그라데이션 배경 `none`(기본)·`dark`·`light` |
| presentation.text_width | body | integer | 아니오 | between 30,100 | 문구 상자 폭(%, 기본 100) — 기기별 폭이 null 일 때 쓰는 공통값 |
| presentation.animation | body | string | 아니오 | — | 문구 등장 효과 `none`(기본)·`rise`·`fade`·`left`·`right`·`zoom`·`blur`·`letters`·`sequence` |
| presentation.animation_speed | body | string | 아니오 | — | 등장 효과 속도 `slow`(1초)·`normal`(0.6초, 기본)·`fast`(0.35초) |
| presentation.animation_delay | body | number | 아니오 | between 0,2 | 첫 줄 등장 전 지연(초, 0.1초 단위, 기본 0) |
| presentation.tone | body | string | 아니오 | — | 배너 바탕 밝기 `dark`(기본)·`light` — 메뉴 겹치기 때 상단 메뉴 글자색을 정한다 |
| presentation.layout | body | string | 아니오 | — | 배너 구성 `background`(배경형, 기본)·`promo`(프로모션형: 바탕색 위에 문구 칸과 그림 칸을 나눔) |
| presentation.background_color | body | string | 아니오 | — | 띠 바탕색 `#RRGGBB` 또는 null(기본) — 프로모션형 바탕, 배경형은 이미지 받기 전 바탕 |
| presentation.text_width_pc | body | integer | 아니오 | between 30,100 | PC 문구 폭(%) — null(기본)이면 `text_width` |
| presentation.text_width_mobile | body | integer | 아니오 | between 30,100 | 모바일 문구 폭(%) — null(기본)이면 `text_width` |
| presentation.media_animation | body | string | 아니오 | — | 그림(미디어) 등장 효과 `none`(기본)·`fade`·`right` — 속도·지연은 문구 설정을 따른다 |
| revision | body | integer | 아니오 | min 0 | 상세 응답의 수정 세대 값 — 다른 수정이 먼저 저장됐으면 409(수정 화면은 항상 보낸다, 생략해도 호환) |
| temp_key | body | string | 아니오 | max 64 | 이 화면의 임시 업로드 묶음 키 — `POST /admin/banner-images` 로 올린 이미지·영상을 `*_image_id`·`*_video_id` 로 고를 때 쓴다 |
| pc_image_id | body | integer | 아니오 | — | pc image 식별자 |
| mobile_image_id | body | integer | 아니오 | — | mobile image 식별자 |
| pc_video_id | body | integer | 아니오 | — | pc video 식별자 |
| mobile_video_id | body | integer | 아니오 | — | mobile video 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-hero_section.banner.update_validation_rules`).

**요청 예시**

```http
PUT /api/plugins/sirsoft-hero_section/admin/banners/{banner} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 고친 배너 상세(조회 응답과 같은 모양)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `659` | 배너 식별자 |
| position | string | `home_hero` | 노출 위치 키 — 확장점 이름과 같다(위치 등록 필터 목록). `target_key`·`target_label`·`target_exists`·`position_registered` 를 함께 싣는다 |
| is_active | boolean | `true` | 사용 여부 |
| status | string | `active` | 지금 시각 기준 상태 `active`(노출중)·`scheduled`(예약)·`ended`(종료)·`inactive`(비활성) — 저장하지 않고 조회 때 계산 |
| sort_order | integer | `0` | 위치 안 순서(0부터) |
| display_period | string | `always` | `always`(상시)·`range`(기간 지정) |
| starts_at_display | string\|null | `null` | 노출 시작(사이트 시간대 표시 문자열, 상시면 null) |
| ends_at_display | string\|null | `null` | 노출 종료(사이트 시간대 표시 문자열, 상시면 null) |
| title | object | `{"ko":"가을 신상품","en":"Autumn arrivals"}` | 언어별 제목 원본 |
| title_localized | string | `Autumn arrivals` | 요청 언어로 고른 제목(없으면 기본 언어) |
| title_locales | array | `["ko","en"]` | 제목이 입력된 언어 목록 |
| created_at_display | string | `2026-10-26 10:20:17` | 등록일(사이트 시간대) |
| description | object\|null | `{"ko":"최대 30% 할인"}` | 언어별 설명 원본(없으면 null) |
| button_text | object\|null | `{"ko":"보러 가기"}` | 언어별 버튼 문구 원본(없으면 null — 배너 전체가 링크) |
| image_alt | object\|null | `{"ko":"가을 신상품 배너"}` | 언어별 대체 텍스트 원본(없으면 null) |
| title_visible | boolean | `true` | 제목 표시 여부 |
| title_color | string | `#FFFFFF` | 제목 색 `#RRGGBB` |
| title_align | string | `left` | 제목 정렬 `left`·`center`·`right` |
| description_visible | boolean | `true` | 설명 표시 여부 |
| description_color | string | `#E5E7EB` | 설명 색 `#RRGGBB` |
| description_align | string | `left` | 설명 정렬 |
| link_url | string\|null | `/shop` | 이동할 주소(사이트 경로 또는 http(s), 없으면 null) |
| link_new_window | boolean | `false` | 새 창 열기 |
| starts_at_local | string\|null | `null` | 노출 시작 — 수정 화면 입력값(사이트 시간대 `Y-m-d\TH:i`, 상시면 null) |
| ends_at_local | string\|null | `null` | 노출 종료 — 수정 화면 입력값 |
| images | object | `{"pc":{"id":717,"hash":"FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaow…` | `pc`·`mobile` 이미지(업로드 응답과 같은 모양, 모바일 없으면 null) |
| images.pc.id | integer | `717` | 이미지 식별자 |
| images.pc.hash | string | `FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWI…` | 공개 주소에 쓰는 64자 해시(불변) |
| images.pc.device | string | `pc` | 기기 `pc`·`mobile` |
| images.pc.url | string | `/api/plugins/sirsoft-hero_section/ima…` | 공개 이미지 주소(인증 불필요) |
| images.pc.download_url | string | `/api/plugins/sirsoft-hero_section/ima…` | 원본 한 장의 주소 — 공개 자산 디스크(public·CDN) 행이면 `direct_url`, 아니면 `url` 과 같음 |
| images.pc.preview_url | string | `/api/plugins/sirsoft-hero_section/ima…` | 썸네일 기준 공개 API 주소(`url` 과 같음) — 관리자 업로더·목록 미리보기가 `?size=` 를 붙여 받는다 |
| images.pc.direct_url | string\|null | `null` | 행 disk 의 직접 주소(공개 자산 디스크 행만, 사이트 마운트 접두사 없는 절대 주소). 아니면 null |
| images.pc.original_filename | string | `pc.jpg` | 올린 파일의 원래 이름 |
| images.pc.mime_type | string | `image/jpeg` | 파일 형식 |
| images.pc.size | integer | `19891` | 바이트 크기 |
| images.pc.size_formatted | string | `19.42 KB` | 사람이 읽는 크기 |
| images.pc.width | integer | `1920` | 올릴 때 잰 가로(px) — 권장 크기 안내·화면 밀림 방지에 쓴다 |
| images.pc.height | integer | `640` | 올릴 때 잰 세로(px) |
| images.pc.order | integer | `0` | 첨부 순서(배너당 기기별 1장이라 늘 0) |
| images.pc.is_image | boolean | `true` | 이미지 여부(늘 true) |
| abilities | object | `{"can_update":true,"can_delete":true}` | `can_update`·`can_delete` |

**응답 예시**

```json
{
    "success": true,
    "message": "배너를 수정했습니다.",
    "data": {
        "id": 659,
        "position": "home_hero",
        "is_active": true,
        "status": "active",
        "sort_order": 0,
        "display_period": "always",
        "starts_at_display": null,
        "ends_at_display": null,
        "title": {
            "ko": "가을 신상품 기획전",
            "en": "Autumn Arrivals"
        },
        "title_localized": "Autumn Arrivals",
        "title_locales": [
            "ko",
            "en"
        ],
        "created_at_display": "2026-10-26 10:20:17",
        "description": {
            "ko": "최대 30% 할인"
        },
        "button_text": {
            "ko": "보러 가기"
        },
        "image_alt": {
            "ko": "가을 신상품 배너"
        },
        "title_visible": true,
        "title_color": "#FFFFFF",
        "title_align": "left",
        "description_visible": true,
        "description_color": "#E5E7EB",
        "description_align": "left",
        "link_url": "/shop",
        "link_new_window": false,
        "starts_at_local": null,
        "ends_at_local": null,
        "images": {
            "pc": {
                "id": 717,
                "hash": "FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                "device": "pc",
                "url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                "download_url": "/api/plugins/sirsoft-hero_section/images/FCm6p4tnL4qnOmwOHdqbgaoxqNZQmUaowSsWIojRq0Hbf3t9vVw7Pf9nTlEdxvDs",
                "original_filename": "pc.jpg",
                "mime_type": "image/jpeg",
                "size": 19891,
                "size_formatted": "19.42 KB",
                "width": 1920,
                "height": 640,
                "order": 0,
                "is_image": true
            },
            "mobile": {
                "id": 718,
                "hash": "KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                "device": "mobile",
                "url": "/api/plugins/sirsoft-hero_section/images/KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                "download_url": "/api/plugins/sirsoft-hero_section/images/KrjUXDR79043RZki6CwxzyVVcNhNiK0x0nZwHKc77Yn3otSpwRUUf3zdWm1A3Wkt",
                "original_filename": "m.jpg",
                "mime_type": "image/jpeg",
                "size": 12535,
                "size_formatted": "12.24 KB",
                "width": 750,
                "height": 1000,
                "order": 0,
                "is_image": true
            }
        },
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
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명**

배너 수정 — 등록과 같은 규칙에 이미지 선택을 더한다. `media_type` 을 보내지 않으면 저장된 종류 그대로다. 영상 선택(`pc_video_id`·`mobile_video_id`)을 보내지 않으면 붙은 영상을 그대로 두고, `null` 로 보내면 떼어 파일까지 지운다(관리자 화면은 종류가 영상이 아니면 둘 다 `null` 을 보낸다). 응답에 `media_type`·`videos{pc,mobile}`(업로드 응답 모양)을 더한다. 위치를 바꾸면 새 위치 맨 뒤로 가고 옛·새 위치 공개 캐시가 모두 비워진다.

이미지는 이 저장 때만 바뀐다. 수정 화면은 `POST /admin/banner-images` 로 임시 묶음(`temp_key`)에 올려 두고, 저장 때 화면에 남은 이미지 ID 를 보낸다.

| 필드 | 필수 | 설명 |
| --- | --- | --- |
| temp_key | 아니오 | 이 화면의 임시 묶음 키(최대 64자). 새로 올린 이미지를 고를 때 필요 |
| pc_image_id | 아니오 | 남길 PC 이미지 ID — 지금 배너의 PC 이미지 또는 `temp_key` 묶음에 올린 PC 이미지. 보내면 null 불가(PC 필수). 보내지 않으면 그대로 |
| mobile_image_id | 아니오 | 남길 모바일 이미지 ID — 지금 배너의 모바일 이미지 또는 `temp_key` 묶음의 모바일 이미지. `null` 이면 모바일 이미지를 뺀다. 보내지 않으면 그대로 |

다른 배너의 이미지, 다른 임시 묶음의 이미지, 기기가 다른 이미지는 422(`pc_image_id`·`mobile_image_id`, 「고른 이미지를 찾을 수 없습니다」). `pc_image_id` 를 보내지 않았는데 배너에 PC 이미지가 없으면 422(`pc_image`). 바뀐 기기마다 옛 이미지는 배너에서 떼어 파일·행을 지우고 `sirsoft-hero_section.banner_image.after_change` 를 발행한다(활동 로그 `hero_banner.image_update`·`hero_banner.image_remove`). 옛 파일 삭제가 실패해도 저장은 성공하고, 떼어 낸 이미지는 임시 이미지로 남아 매일 정리 명령(`prune-temp-images`)이 다시 지운다.


## 편집 표시 설정과 수정 충돌

등록·수정 본문에 선택적 `presentation` 객체를 보낼 수 있습니다. `pc_x`, `pc_y`, `mobile_x`, `mobile_y`는 0~100 정수 초점 좌표이며, `overlay`는 `none`, `dark`, `light`입니다. 등록 시 생략하거나 null이면 중앙 초점과 배경 없음을 사용합니다. 수정 시 생략하면 기존 설정을 유지하고 null이면 기본값으로 되돌립니다. 상세 및 공개 hero 응답에 같은 표시 설정을 돌려줍니다.

`presentation` 에는 문구 값도 들어갑니다 — `text_pc_x`·`text_pc_y`·`text_mobile_x`·`text_mobile_y`(문구 자리, 0~100 정수: 0 왼쪽·위, 100 오른쪽·아래), `text_width`(문구 상자 폭 30~100%), `animation`(`none`·`rise`·`fade`·`left`·`right`·`zoom`·`blur`·`letters`), `animation_speed`(`slow`·`normal`·`fast`), `animation_delay`(첫 줄 시작 지연 0~2초, 0.1초 단위), `tone`(배너 바탕 밝기 `dark`·`light` — 메뉴 겹치기 때 메뉴 글자색). 보내지 않은 키는 기본값(왼쪽 아래·전폭·효과 없음·보통·0·어두움 = 종전 화면)으로 응답하고, 모르는 키는 422 입니다. 문자열 숫자는 정수(지연은 소수 한 자리)로 바꿔 저장합니다.

배너 구성 키 — `layout`(`background` 배경형: 미디어가 띠 전체를 덮고 문구가 그 위 · `promo` 프로모션형: 바탕색 위에 문구 칸과 그림 칸을 나눔. PC 는 `text_pc_x` ≤ 50 이면 문구 왼쪽·그림 오른쪽, 넘으면 반대. 휴대폰은 `text_mobile_y` < 50 이면 문구 위·그림 아래, 아니면 그림 위·문구 아래), `background_color`(`#RRGGBB` 또는 `null` — 프로모션형 띠 바탕, 배경형은 이미지 받기 전 바탕), `text_width_pc`·`text_width_mobile`(기기별 문구 폭 30~100% 또는 `null` — `null` 이면 `text_width`), `media_animation`(그림 등장 `none`·`fade`·`right`, 0.8초 기준·속도 설정을 따름). `animation` 에 `sequence`(머리글 0·제목 0.3·설명 0.6초 차례로, 각 0.4초)가 더해졌다. 제목·설명의 줄바꿈은 글자 그대로 저장·응답하고 화면은 줄을 나눠 보인다(HTML 로 해석하지 않음). 새 키가 없는 기존 배너는 `layout: background`·`media_animation: none`·기기별 폭 `null` 로 응답하며 저장값을 다시 쓰지 않는다. 구성을 바꿔도 다른 표현 키는 그대로 남는다.

머리글은 `eyebrow`(제목 위 짧은 한 줄, 언어별 최대 50자, 선택)·`eyebrow_visible`(boolean)·`eyebrow_color`(#RRGGBB)로 받습니다. 보이기·색은 생략하면 저장된 값(처음이면 보임·`#FFFFFF`)을 지킵니다. 정렬은 제목(`title_align`)을 따릅니다.

수정 화면은 상세 응답의 정수 `revision`을 PUT 본문에 그대로 보냅니다. 서버는 트랜잭션 안에서 최신 부모 행을 잠그고 비교해, 다른 수정이나 일괄 상태 변경이 먼저 저장되었으면 409를 반환합니다. 충돌 응답은 기존 배너·이미지를 바꾸지 않습니다. 기존 API 호출의 revision 생략은 호환되지만, 사용자 편집 화면에서는 항상 보내야 합니다. 이미지 검증 전에 확인 가능한 오래된 세대도 먼저 409로 안내합니다.
