# Position Settings API 레퍼런스

> **소유**: plugin `sirsoft-hero_section` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Position Settings 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/plugins/sirsoft-hero_section/admin/position-settings
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.position-settings.index -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.position-settings.index`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\PositionSettingController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read|core.plugins.read,false` (OR — 플러그인 설정 화면이 받는 조회라 「플러그인 보기」로도 읽는다)

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/position-settings HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 위치 목록·위치별 슬라이더 설정·업로드 한도._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| positions[] | array | `[{"key":"home_hero","extension_point":"home_hero","label_…` | 위치 목록 — 위치 등록 필터 순서(정적 → 동적 → 확장), 배너가 남은 등록되지 않은 위치는 끝에 `registered: false` |
| positions[].key | string | `home_hero` | 위치 키 |
| positions[].extension_point | string | `home_hero` | 템플릿 확장점 이름(위치 키와 같음) |
| positions[].label_key | string\|null | `sirsoft-hero_section.admin.position.h…` | 화면 이름 번역 키(확장이 언어별 이름을 줬으면 null) |
| positions[].label | string\|null | `null` | 확장이 준 언어별 이름을 현재 언어로 고른 값(번역 키로 받았으면 null, 등록되지 않은 위치는 위치 키) |
| positions[].registered | boolean | `true` | 지금 등록된 위치인지 |
| positions[].dynamic | boolean | `false` | 대상마다 배너를 따로 두는 동적 위치인지 |
| positions[].target | object\|null | `null` | 동적 위치의 대상 정의 `{type, label_key, label, route_param}` — `route_param` 은 화면 주소에서 대상 값을 읽는 경로 매개변수 이름(없으면 null). 정적 위치는 null |
| positions[].auto_output | boolean | `true` | 템플릿에 같은 이름의 확장점만 있으면 히어로가 사이트 자리를 직접 채우는지 — 정적 위치와 `route_param` 이 있는 동적 위치는 true, 등록되지 않은 위치는 false |
| positions[].settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"slide","width":"content"}` | `autoplay`·`interval_seconds`(3·5·7)·`effect`(`slide`·`fade`·`cube`·`flip`·`coverflow`·`creative`·`none`)·`width`(`content`·`full`)·`header_overlay`(boolean)·`pagination`(`dots`·`progress`·`tabs`·`fraction`·`pill`)·`max_height_pc`·`max_height_mobile`(px 또는 `null`), 저장 전이면 기본값 |
| upload.max_mb | integer | `5` | 플러그인 설정의 이미지 최대 용량(MB) |
| upload.server_limit_mb | integer | `2` | PHP `upload_max_filesize`·`post_max_size` 중 작은 값(MB) |
| upload.effective_mb | integer | `2` | 실제로 받을 수 있는 크기 = 둘 중 작은 값 — 업로더 `maxSize`·안내에 쓴다 |
| positions | array | `[{"key":"home_hero","extension_point":"home_hero","label_…` | 위치 목록(각 행은 위 `positions[]` 필드) — 등록 순서대로, 배너가 남은 등록되지 않은 위치는 끝에 붙는다 |
| upload | object | `{"max_mb":5,"server_limit_mb":20,"effective_mb":5,"video_…` | 업로드 한도 — 이미지 `max_mb`·`server_limit_mb`·`effective_mb`, 영상 `video_max_mb`(설정)·`video_effective_mb`(서버 한도와 비교한 실제 값) |
| editor | object | `{"timezone":"Asia\/Seoul","server_now":"2026-12-21T05:47:…` | 등록·수정 화면 메타 — 사이트 `timezone`, ISO 8601 `server_now`, `default_locale`·`locales`, 입력 범위 `focus_limits`·`text_width_limits`·`animation_delay_limits`·`max_height_limits`(저장 규칙과 같은 상수), 미리보기 틀 `preview_frame` |

**응답 예시**

<!-- @probed -->

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "노출 위치 설정을 불러왔습니다.",
    "data": {
        "positions": [
            {
                "key": "home_hero",
                "extension_point": "home_hero",
                "label_key": "sirsoft-hero_section.admin.position.home_hero",
                "label": null,
                "registered": true,
                "...": "(4개 키 생략, 총 9개)"
            },
            {
                "key": "shop_hero",
                "extension_point": "shop_hero",
                "label_key": "sirsoft-hero_section.admin.position.shop_hero",
                "label": null,
                "registered": true,
                "...": "(4개 키 생략, 총 9개)"
            },
            {
                "key": "board_hero",
                "extension_point": "board_hero",
                "label_key": "sirsoft-hero_section.admin.position.board_hero",
                "label": null,
                "registered": true,
                "...": "(4개 키 생략, 총 9개)"
            },
            {
                "key": "product_hero",
                "extension_point": "product_hero",
                "label_key": "sirsoft-hero_section.admin.position.product_hero",
                "label": null,
                "registered": true,
                "...": "(4개 키 생략, 총 9개)"
            },
            {
                "key": "category_hero",
                "extension_point": "category_hero",
                "label_key": "sirsoft-hero_section.admin.position.category_hero",
                "label": null,
                "registered": true,
                "...": "(4개 키 생략, 총 9개)"
            }
        ],
        "upload": {
            "max_mb": 5,
            "server_limit_mb": 20,
            "effective_mb": 5,
            "video_max_mb": 30,
            "video_effective_mb": 20
        },
        "editor": {
            "timezone": "Asia/Seoul",
            "server_now": "2026-12-21T05:47:15+00:00",
            "default_locale": "ko",
            "locales": [
                "ko",
                "en",
                "ja"
            ],
            "focus_limits": {
                "min": 0,
                "max": 100
            },
            "...": "(4개 키 생략, 총 9개)"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-hero_section.banners.read`·`core.plugins.read`)이 모두 없는 경우 |

<!-- @generated:end -->

**설명**

위치 목록(`key` = 확장점 이름 `home_hero`·`shop_hero`, `label_key`)과 위치별 슬라이더 설정(저장 행이 없으면 기본값 autoplay=true·5초·slide·본문 폭 content), 업로드 한도 `upload{max_mb, server_limit_mb, effective_mb}` — 플러그인 설정 API 권한이 없는 배너 담당자도 화면 안내에 쓸 수 있게 여기서 준다.

`editor.preview_frame` 은 편집 미리보기의 구좌 틀이다 — `{template, stylesheets[], positions{위치 키: {layout, path, chain[{className, responsive{키: className}}], content{className, responsive{desktop: className}} | null} | null}}`. 활성 사용자 템플릿에서 그 확장점을 가진 레이아웃(상속 병합본)을 찾아 루트부터 확장점까지의 상자 클래스(바인딩 `{{…}}` 토큰은 뺀 정적 클래스)와 반응형 덮어쓰기를 담고(덮어쓰기가 없으면 빈 배열 `[]`), `stylesheets` 는 그 템플릿의 `components.css` 주소(확장 캐시 버전 포함)다. 편집기 견본(`editor-spec.json`)은 버전이 바뀌는 주소 대신 빈 `stylesheets` 를 둔다. 확장점이 없는 위치는 null, 활성 사용자 템플릿이 없으면 `template: null`·`stylesheets: []` 이고 `positions` 의 각 위치가 null 이다. `content` 는 확장점이 넘긴 본문 상자 클래스다(속성 `contentClass` → `className`, `contentClassDesktop` → `responsive.desktop`, 바인딩 토큰은 뺀다) — 미리보기가 표시 폭이 본문 폭이면 슬라이더 바깥, 화면 전체면 문구 층에 이 상자를 쓴다. 확장점이 넘기지 않았으면 null 이다. 위치는 위치 등록 필터의 등록 위치 전부다(동적 위치도 같은 확장점을 찾는다). 결과는 템플릿 식별자·확장 캐시 버전·위치 목록별로 1시간 캐시한다 — 모듈을 켜고 꺼 위치 목록이 바뀌면 새로 찾는다. 동적 위치의 `path` 는 매개변수 주소라 null 이고, 목록의 「사이트에서 보기」는 대상 목록 API 의 `selected.site_url` 을 쓴다. `path` 는 그 레이아웃을 쓰는 활성 사용자 템플릿 라우트의 사이트 주소(모듈 주소 접두어를 푼 값)로, 목록의 「사이트에서 보기」가 쓴다 — 매개변수(`:slug`)·와일드카드가 든 주소이거나 라우트가 없으면 null 이고, 라우트 목록을 읽지 못하면 주소만 null 로 두고 오류 로그를 남긴다. 주소는 캐시 밖에서 매번 붙인다.

```json
"preview_frame": {
    "template": "sirsoft-basic",
    "stylesheets": ["/build/ext/{확장 캐시 버전}/templates/sirsoft-basic/assets/css/components.css"],
    "positions": {
        "home_hero": {
            "layout": "home",
            "path": "/",
            "chain": [
                { "className": "min-h-fit px-4", "responsive": { "desktop": "min-h-fit max-w-7xl mx-auto px-8" } }
            ]
        },
        "shop_hero": { "layout": "shop/index", "path": "/shop/products", "chain": [ … ] }
    }
}
```


### PUT /api/plugins/sirsoft-hero_section/admin/position-settings/{position}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.position-settings.update -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.position-settings.update`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\PositionSettingController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | path | string | 예 | — | 대상 position의 식별자 |
| autoplay | body | boolean | 예 | — | 자동 넘김 여부 |
| interval_seconds | body | integer | 예 | — | 자동 넘김 간격(초) `3`·`5`·`7` |
| effect | body | string | 예 | — | 전환 효과 `slide`·`fade`·`cube`·`flip`·`coverflow`·`creative`·`none` |
| width | body | string | 아니오 | — | 표시 폭 `content`(본문 폭)·`full`(화면 전체) — 빼면 지금 값 유지(처음이면 `content`) |
| header_overlay | body | boolean | 아니오 | — | 메뉴 겹치기(상단 메뉴를 배너 위에 겹침, `full` 일 때만 적용) — 빼면 지금 값 유지(처음이면 false) |
| pagination | body | string | 아니오 | — | 페이징 모양 `dots`·`progress`·`tabs`·`fraction`·`pill` — 빼면 지금 값 유지(처음이면 `dots`) |
| max_height_pc | body | integer | 아니오 | between 160,2000 | PC·태블릿 최대 높이(px) 또는 null(비율대로) — 빼면 지금 값 유지 |
| max_height_mobile | body | integer | 아니오 | between 160,2000 | 휴대폰 최대 높이(px) 또는 null(비율대로) — 빼면 지금 값 유지 |

**요청 예시**

```http
PUT /api/plugins/sirsoft-hero_section/admin/position-settings/{position} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: 저장한 위치 설정._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `home_hero` | 위치 키 |
| settings | object | `{"autoplay":true,"interval_seconds":7,"effect":"fade","width":"content"}` | 저장된 `autoplay`·`interval_seconds`·`effect`·`width`·`header_overlay`·`pagination`·`max_height_pc`·`max_height_mobile` |

**응답 예시**

```json
{
    "success": true,
    "message": "슬라이더 설정을 저장했습니다.",
    "data": {
        "position": "home_hero",
        "settings": {
            "autoplay": true,
            "interval_seconds": 7,
            "effect": "fade"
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

위치 슬라이더 설정 저장 — `autoplay`(boolean), `interval_seconds`(3·5·7), `effect`(slide·fade·cube·flip·coverflow·creative·none), `width`(선택, `content` 본문 폭·`full` 화면 전체 — 빼면 지금 값을 유지하고 처음 저장이면 `content`), `header_overlay`(선택 boolean, 메뉴 겹치기 — 빼면 지금 값을 유지하고 처음 저장이면 `false`. 사이트에는 `full` 일 때만 적용되지만 저장은 받는다), `pagination`(선택, 페이징 모양 `dots` 점·`progress` 진행 막대 점·`tabs` 배너 이름 탭·`fraction` 번호·`pill` 알약 번호 — 빼면 지금 값을 유지하고 처음 저장이면 `dots`), `max_height_pc`·`max_height_mobile`(선택, 기기별 최대 높이 160~2000 정수 px 또는 `null` — 비율대로 그리다가 이 높이에서 멈추고 넘치는 이미지는 초점 기준으로 위아래를 자른다. `null` 이면 비율대로(화면 전체 폭은 640px 에서 멈춤), 빼면 지금 값을 유지하고 처음 저장이면 `null`. PC·태블릿은 화면 폭 768px 이상, 휴대폰은 767px 이하). 처음 저장하면 행을 만든다. 등록되지 않은 위치(모르는 키·확장이 꺼진 위치)는 404. 동적 위치에서는 이 값이 그 위치의 **기본값**이다 — 대상(게시판·카테고리 등)이 따로 정하지 않은 항목은 이 값을 따르고, 대상별 재정의는 아래 `targets/{target}` 로 정한다. 그 위치(모든 대상)의 공개 캐시는 즉시 비워진다.


### GET /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target}

- **라우트명**: `api.plugins.sirsoft-hero_section.admin.target-settings.show`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\TargetSettingController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | path | string | 예 | 동적 위치 키 | 대상이 있는 위치(게시판·상품·카테고리, 외부 확장이 등록한 동적 위치) |
| target | path | string | 예 | 1~100자, `/` 제외 | 위치 해석기가 정한 정규 대상 키(게시판·카테고리 id 등). URL 인코딩한다 |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `board_hero` | 위치 키 |
| target | object | `{"key":"1","label":"공지사항","exists":true}` | 대상 키·이름·지금 있는지. 지운 대상이면 `label: null`, `exists: false` |
| position_settings | object | `{"autoplay":true,"effect":"slide",…}` | 위치 기본값(위치 행이 없으면 플러그인 기본값) |
| overrides | object | `{"effect":"fade","max_height_mobile":null}` | 이 대상이 명시한 항목만. 키가 없으면 상속, `false`·`null` 은 명시값. 없으면 `{}`(빈 객체) |
| settings | object | `{"autoplay":true,"effect":"fade",…}` | 최종 값 — 플러그인 기본값 → 위치 → 대상 재정의 순서로 덮은 결과. 공개 API 가 그 대상에 내는 값과 같다 |
| sources | object | `{"effect":"target","autoplay":"position",…}` | 항목별 출처 `default`·`position`·`target` |

**설명**

한 대상의 슬라이더 설정을 읽는다. 열기만으로 행을 만들지 않는다. 정적 위치·미등록 위치는 404. 지금 없는 대상도 조회할 수 있다(남은 재정의를 보고 지울 수 있게).

### PUT /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target}

- **라우트명**: `api.plugins.sirsoft-hero_section.admin.target-settings.update`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\TargetSettingController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 본문**

| 이름 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- |
| overrides | object | 예 | 키는 `autoplay`·`interval_seconds`·`effect`·`width`·`header_overlay`·`pagination`·`max_height_pc`·`max_height_mobile` 만 | 이 대상의 재정의 **전체**. 각 값 규칙은 위치 설정 PUT 과 같다(최대 높이는 160~2000 정수 또는 `null`) |

```http
PUT /api/plugins/sirsoft-hero_section/admin/position-settings/board_hero/targets/1 HTTP/1.1
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{"overrides": {"effect": "fade", "autoplay": false, "max_height_mobile": null}}
```

**설명**

재정의 묶음을 통째로 바꾼다 — 빠진 항목은 상속으로 돌아가고, 빈 객체(`{}`)를 보내면 행을 지워 모두 위치 기본값이 된다. 응답은 GET 과 같은 모양. 모르는 항목·잘못된 값은 422, 지금 없는 대상에 새로 저장하면 422(`validation.target.not_found`), 정적·미등록 위치는 404. 저장하면 그 대상의 공개 캐시만 비우고(위치의 다른 대상·위치 기본값은 그대로) 훅 `sirsoft-hero_section.target_setting.after_update` 를 낸다. 바뀐 것이 있으면 활동 로그 `hero_target_setting.update` 를 남긴다.

### DELETE /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target}

- **라우트명**: `api.plugins.sirsoft-hero_section.admin.target-settings.destroy`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\TargetSettingController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**설명**

이 대상의 재정의를 모두 지워 위치 기본값으로 되돌린다(배너·위치 기본값·다른 대상은 그대로). 되돌릴 것이 없어도 성공하고 같은 결과를 낸다. 지금 없는 대상의 남은 재정의도 지울 수 있다. 응답은 GET 과 같은 모양(`overrides: {}`). 훅 `sirsoft-hero_section.target_setting.after_reset` 을 내고, 지운 것이 있으면 활동 로그 `hero_target_setting.reset` 을 남긴다.


## 편집 화면 메타

관리자 위치 설정 GET 응답의 `editor`는 사이트 `timezone`, ISO 8601 `server_now`, `default_locale`, 활성 언어 코드 목록 `locales`, 최대 높이 입력 범위 `max_height_limits`(`{min, max}` px — 저장 규칙과 같은 상수, `overlay_hint` 는 메뉴 겹치기와 함께 쓸 때 문구 자리가 좁아질 수 있다고 안내하는 높이 — 안내만 하고 저장은 막지 않는다)를 제공합니다. 등록·수정 화면은 이 값을 미리보기 언어와 기간 상태 안내에 사용합니다. 플러그인 환경설정 관리 권한 없이 배너 조회 권한으로 받을 수 있습니다.
