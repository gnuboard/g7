# Target Settings API 레퍼런스

> **소유**: plugin `sirsoft-hero_section` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Target Settings 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### DELETE /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.target-settings.destroy -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.target-settings.destroy`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\TargetSettingController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | path | string | 예 | — | 대상 position의 식별자 |
| target | path | string | 예 | — | 대상 target의 식별자 |

**요청 예시**

```http
DELETE /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `board_hero` | 위치 키 |
| target | object | `{"key":"1","label":"공지사항","exists":true}` | 대상 키·이름·지금 있는지 — 지운 대상이면 `label` 은 null, `exists` 는 false |
| position_settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"slide",…}` | 위치 기본값(위치 행이 없으면 플러그인 기본값) |
| overrides | object | `{"effect":"fade"}` | 이 대상이 명시한 재정의 항목만 — 키가 없으면 상속, `false`·`null` 은 명시값. 재정의가 없으면 `{}` |
| settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"fade",…}` | 최종 값 — 플러그인 기본값 → 위치 → 대상 재정의 순서로 덮은 결과(공개 API 가 이 대상에 내는 값) |
| sources | object | `{"autoplay":"position","effect":"target",…}` | 항목별 출처 `default`·`position`·`target` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "이 대상을 위치 기본값으로 되돌렸습니다.",
    "data": {
        "position": "board_hero",
        "target": {
            "key": "1",
            "label": "공지사항",
            "exists": true
        },
        "position_settings": {
            "autoplay": true,
            "interval_seconds": 5,
            "effect": "slide",
            "width": "content",
            "header_overlay": false,
            "pagination": "dots",
            "max_height_pc": null,
            "max_height_mobile": null
        },
        "overrides": {},
        "settings": {
            "autoplay": true,
            "interval_seconds": 5,
            "effect": "slide",
            "width": "content",
            "header_overlay": false,
            "pagination": "dots",
            "max_height_pc": null,
            "max_height_mobile": null
        },
        "sources": {
            "autoplay": "position",
            "interval_seconds": "position",
            "effect": "position",
            "width": "position",
            "header_overlay": "position",
            "pagination": "position",
            "max_height_pc": "position",
            "max_height_mobile": "position"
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

<!-- @generated:end -->

**설명** 동적 위치 한 대상의 재정의를 모두 지워 위치 기본값으로 되돌린다(배너·위치 기본값·다른 대상은 그대로). 되돌릴 것이 없어도 성공하고, 지금 없는 대상(지워진 게시판 등)의 남은 재정의도 지울 수 있다. 정적·등록되지 않은 위치는 404. 응답은 GET 과 같은 모양(`overrides: {}`)이며 훅 `sirsoft-hero_section.target_setting.after_reset` 을 낸다.


### GET /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.target-settings.show -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.target-settings.show`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\TargetSettingController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | path | string | 예 | — | 대상 position의 식별자 |
| target | path | string | 예 | — | 대상 target의 식별자 |

**요청 예시**

```http
GET /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `board_hero` | 위치 키 |
| target | object | `{"key":"1","label":"공지사항","exists":true}` | 대상 키·이름·지금 있는지 — 지운 대상이면 `label` 은 null, `exists` 는 false |
| position_settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"slide",…}` | 위치 기본값(위치 행이 없으면 플러그인 기본값) |
| overrides | object | `{"effect":"fade"}` | 이 대상이 명시한 재정의 항목만 — 키가 없으면 상속, `false`·`null` 은 명시값. 재정의가 없으면 `{}` |
| settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"fade",…}` | 최종 값 — 플러그인 기본값 → 위치 → 대상 재정의 순서로 덮은 결과(공개 API 가 이 대상에 내는 값) |
| sources | object | `{"autoplay":"position","effect":"target",…}` | 항목별 출처 `default`·`position`·`target` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "대상 슬라이더 설정을 불러왔습니다.",
    "data": {
        "position": "board_hero",
        "target": {
            "key": "1",
            "label": "공지사항",
            "exists": true
        },
        "position_settings": {
            "autoplay": true,
            "interval_seconds": 5,
            "effect": "slide",
            "width": "content",
            "header_overlay": false,
            "pagination": "dots",
            "max_height_pc": null,
            "max_height_mobile": null
        },
        "overrides": {
            "effect": "fade"
        },
        "settings": {
            "autoplay": true,
            "interval_seconds": 5,
            "effect": "fade",
            "width": "content",
            "header_overlay": false,
            "pagination": "dots",
            "max_height_pc": null,
            "max_height_mobile": null
        },
        "sources": {
            "autoplay": "position",
            "interval_seconds": "position",
            "effect": "target",
            "width": "position",
            "header_overlay": "position",
            "pagination": "position",
            "max_height_pc": "position",
            "max_height_mobile": "position"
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

**설명** 동적 위치 한 대상의 슬라이더 설정(위치 기본값·재정의·최종 값·출처)을 읽는다. 관리자 배너 목록·편집 화면이 대상을 고르면 부른다. 열기만으로 행을 만들지 않고, 지금 없는 대상도 조회할 수 있다(남은 재정의를 보고 지울 수 있게). 정적·등록되지 않은 위치는 404.


### PUT /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target}
<!-- @generated:start:api.plugins.sirsoft-hero_section.admin.target-settings.update -->
- **라우트명**: `api.plugins.sirsoft-hero_section.admin.target-settings.update`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Admin\TargetSettingController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-hero_section.banners.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| position | path | string | 예 | — | 대상 position의 식별자 |
| target | path | string | 예 | — | 대상 target의 식별자 |
| overrides | body | array | 아니오 | — | 이 대상의 재정의 전체(키가 있는 항목만 재정의, 빠진 항목은 위치 기본값 상속). 빈 객체면 모두 위치 기본값. 모르는 키는 422 |
| overrides.autoplay | body | boolean | 아니오 | — | 대상 재정의 — 자동 넘김 여부 |
| overrides.interval_seconds | body | integer | 아니오 | — | 대상 재정의 — 자동 넘김 간격(초) `3`·`5`·`7` |
| overrides.effect | body | string | 아니오 | — | 대상 재정의 — 전환 효과 `slide`·`fade`·`cube`·`flip`·`coverflow`·`creative`·`none` |
| overrides.width | body | string | 아니오 | — | 대상 재정의 — 표시 폭 `content`(본문 폭)·`full`(화면 전체) |
| overrides.header_overlay | body | boolean | 아니오 | — | 대상 재정의 — 메뉴 겹치기(상단 메뉴를 배너 위에 겹침, `full` 일 때만 적용) |
| overrides.pagination | body | string | 아니오 | — | 대상 재정의 — 페이징 모양 `dots`·`progress`·`tabs`·`fraction`·`pill` |
| overrides.max_height_pc | body | integer | 아니오 | between 160,2000 | 대상 재정의 — PC·태블릿 최대 높이(px) 또는 null(비율대로) |
| overrides.max_height_mobile | body | integer | 아니오 | between 160,2000 | 대상 재정의 — 휴대폰 최대 높이(px) 또는 null(비율대로) |

**요청 예시**

```http
PUT /api/plugins/sirsoft-hero_section/admin/position-settings/{position}/targets/{target} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "overrides": [
        "예시값"
    ],
    "overrides.autoplay": true,
    "overrides.interval_seconds": 1,
    "overrides.effect": "예시값",
    "overrides.width": "예시값",
    "overrides.header_overlay": true,
    "overrides.pagination": "예시값",
    "overrides.max_height_pc": 1,
    "overrides.max_height_mobile": 1
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| position | string | `board_hero` | 위치 키 |
| target | object | `{"key":"1","label":"공지사항","exists":true}` | 대상 키·이름·지금 있는지 — 지운 대상이면 `label` 은 null, `exists` 는 false |
| position_settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"slide",…}` | 위치 기본값(위치 행이 없으면 플러그인 기본값) |
| overrides | object | `{"effect":"fade"}` | 이 대상이 명시한 재정의 항목만 — 키가 없으면 상속, `false`·`null` 은 명시값. 재정의가 없으면 `{}` |
| settings | object | `{"autoplay":true,"interval_seconds":5,"effect":"fade",…}` | 최종 값 — 플러그인 기본값 → 위치 → 대상 재정의 순서로 덮은 결과(공개 API 가 이 대상에 내는 값) |
| sources | object | `{"autoplay":"position","effect":"target",…}` | 항목별 출처 `default`·`position`·`target` |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "이 대상의 슬라이더 설정을 저장했습니다.",
    "data": {
        "position": "board_hero",
        "target": {
            "key": "1",
            "label": "공지사항",
            "exists": true
        },
        "position_settings": {
            "autoplay": true,
            "interval_seconds": 5,
            "effect": "slide",
            "width": "content",
            "header_overlay": false,
            "pagination": "dots",
            "max_height_pc": null,
            "max_height_mobile": null
        },
        "overrides": {
            "effect": "fade"
        },
        "settings": {
            "autoplay": true,
            "interval_seconds": 5,
            "effect": "fade",
            "width": "content",
            "header_overlay": false,
            "pagination": "dots",
            "max_height_pc": null,
            "max_height_mobile": null
        },
        "sources": {
            "autoplay": "position",
            "interval_seconds": "position",
            "effect": "target",
            "width": "position",
            "header_overlay": "position",
            "pagination": "position",
            "max_height_pc": "position",
            "max_height_mobile": "position"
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
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 한 대상의 재정의 묶음을 통째로 바꾼다 — 빠진 항목은 위치 기본값 상속으로 돌아가고, 빈 객체(`{}`)를 보내면 모두 위치 기본값이 된다. 지금 없는 대상에 새로 저장하면 422(`target`, 「고른 대상을 찾을 수 없습니다」), 정적·등록되지 않은 위치는 404. 저장하면 그 대상의 공개 캐시만 비우고 훅 `sirsoft-hero_section.target_setting.after_update` 를 낸다. 응답은 GET 과 같은 모양.

