# API 레퍼런스 문서 목차

> **소유**: 코어 · **생성**: `php artisan api:docgen` (실측 기반).
> 아래 표는 자동 생성됩니다. 각 문서를 열면 엔드포인트별 파라미터·응답·예시를 볼 수 있습니다.

G7 의 REST API 레퍼런스입니다. 도메인별 문서에는 엔드포인트마다 메서드·URI·인증/권한, 요청 파라미터 표,
응답 필드 표, 실제 호출로 관측한 요청·응답 예시가 실려 있습니다. 아래 공통 규약은 모든 엔드포인트에
동일하게 적용되므로 개별 문서에서 반복하지 않습니다.

문서 작성·갱신 규정은 [api-documentation.md](../api-documentation.md) 를 참고하세요.

## 공통 규약

### 인증

Laravel Sanctum 의 **Bearer 토큰 전용**입니다(세션 쿠키 인증 미사용).
`POST /api/auth/login` 또는 `POST /api/auth/admin/login` 으로 토큰을 발급받아 모든 후속 요청에 실어 보냅니다.

```http
GET /api/me HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

각 문서의 **인증/권한** 줄은 다음 네 가지 중 하나입니다.

| 표기 | 의미 |
| --- | --- |
| `공개 (인증 불필요)` | 토큰 없이 호출 가능 |
| `optional.sanctum` | 토큰이 있으면 회원, 없으면 비회원으로 처리 (둘 다 접근 가능) |
| `auth:sanctum` | 유효한 토큰 필수 (없거나 만료 시 401) |
| `auth:sanctum + admin + permission:{키}` | 토큰 + 관리자 + 해당 권한 필요 (권한 부족 시 403) |

### 로케일

응답 메시지의 언어는 ① 로그인 사용자의 `users.language` → ② `Accept-Language` 헤더 →
③ 시스템 기본값(`config('app.locale')`) 순으로 결정됩니다. 지원 언어는 `config('app.supported_locales')` 를 따릅니다.

개수가 들어가는 메시지(일괄 처리 결과·상한 안내 등)는 영어에서 개수가 1이면 단수, 0·2 이상이면 복수 문장으로
나옵니다(예: `1 notification deleted.` / `2 notifications deleted.`). 한국어·일본어는 개수와 상관없이 같은 문장입니다.
통합 검색(`GET /api/search`)의 `message` 도 같습니다 — 결과가 1 건이면 `1 result found.`, 그 밖에는 `1,234 results found.` 처럼
천 단위 구분 기호를 단 수와 복수 문장입니다. 검증 오류 문구도 개수·글자 수·용량·자릿수 제한 값으로 고릅니다
(예: `The tags field must have at least 1 item.` / `… at least 2 items.`, 설정값인 첨부 개수 상한 포함).
메시지 문구는 표시용이므로 클라이언트 로직은 `message` 대신 `data` 의 값(예: `deleted_count`)을 읽으세요.

언어 코드는 언어팩 설치 규칙과 같은 BCP 47 형식(`ko`·`fil`·`fil-PH`·`zh-Hant`·`es-419`, 최대 20자)을 받습니다(7.1.1).
`Accept-Language` 는 정확일치 → 주 언어(`fil-PH` → `fil`) → 같은 주 언어의 다른 지역 순으로 지원 언어와 맞춥니다.

다국어 값 필드(`name`·`localized_name` 등 `{"ko": …, "en": …}` 원본에서 한 언어를 골라 주는 필드)는
요청 언어 → 사이트 기본 언어(환경설정 「기본 언어」) → 영어 순으로 비어 있지 않은 값을 고르고, 셋 다 없으면
저장된 첫 값을 줍니다(`App\Support\LocalizedValue::pick`). 7.1.0 까지는 요청 언어 다음이 한국어로 고정이었습니다.

### 응답 봉투

성공·실패 모두 동일한 최상위 구조를 씁니다. 실제 페이로드는 항상 `data` 안에 들어갑니다.

```json
{
    "success": true,
    "message": "요청이 성공했습니다.",
    "data": { }
}
```

실패 시 `success` 는 `false` 이고, 검증 오류는 `errors` 에 필드별 메시지 배열로 담깁니다.

```json
{
    "success": false,
    "message": "입력값이 올바르지 않습니다.",
    "errors": {
        "email": ["이메일 형식이 올바르지 않습니다."]
    }
}
```

#### 부분 실패 경고 (`data.warnings`, 7.1.3+)

확장·언어팩의 설치·활성화·업데이트·레이아웃 갱신은 항목 하나(레이아웃 파일·시더 재실행·정리 단계 등)가 실패해도 작업을 성공으로 끝냅니다. 그런 부분 실패가 있었으면 성공 응답의 `data` 객체에 `warnings` 배열이 붙습니다. 경고가 없으면 키 자체가 없으므로(기존 응답 모양 유지) 소비처는 키 존재 여부로 판정합니다. `data` 가 목록인 응답에는 붙지 않습니다.

```json
{
    "success": true,
    "message": "모듈이 성공적으로 활성화되었습니다.",
    "data": {
        "module": { "identifier": "vendor-sample" },
        "warnings": [
            { "step": "layout_register", "target": "admin_index.g7.html", "message": "...", "level": "warning" }
        ]
    }
}
```

| 키 | 설명 |
| --- | --- |
| `step` | 실패한 단계 (예: `layout_register`, `seeder`, `cleanup`, `hook_cache`) |
| `target` | 실패한 대상 (파일명·확장 식별자·시더 클래스 등) |
| `target_name` | (선택, 7.1.4+) 대상의 사람이 읽는 이름(현재 로케일). 지금은 `dependents` 단계(강제 비활성화·강제 재설치 등으로 의존 조건이 깨진 의존 확장 안내)만 싣는다 — `target` 은 그대로 식별자다. 이름을 찾지 못해 식별자와 같으면 키가 없다. 관리자 결과 창은 이 값이 있으면 대상 칸에 식별자 대신 이름을 보인다 |
| `message` | 실패 사유 (현재 로케일). DB 예외면 접속 정보·SQL 문장을 뗀 사유만 담는다(원문은 서버 로그) |
| `level` | `warning`(반영되지 않은 실패) 또는 `notice`(실패는 아닌 안내 — 예: 압축 경로 정규화). 안내만 있으면 관리자 결과 창은 「실패」 대신 안내 제목을 쓰고, artisan 명령은 종료코드·표지를 바꾸지 않는다 |
| `cause` | (선택, 7.1.5+) `declaration` — 확장 manifest 선언(`search_scopes`·`necessary_storage`)의 형식이 틀려 그 부분을 버린 실패. 작업을 다시 실행해도 같으므로 확장 개발자가 선언을 고쳐야 한다. 관리자 결과 창은 이 항목에 「확장 개발자가 고칠 선언」 안내를 붙이고, 실패가 모두 이 항목이면 「다시 실행하세요」 대신 확장 개발자에게 알리라고 안내한다. artisan 경고 표는 사유 뒤에 같은 안내를 붙인다. 다른 항목에는 키가 없다 |

### 페이지네이션

목록 엔드포인트는 `data.data[]` 에 항목 배열을, `data.pagination` 에 페이지 정보를 담습니다.
요청은 `page` 와 `per_page` 쿼리 파라미터로 제어합니다.

```json
{
    "pagination": {
        "current_page": 1,
        "last_page": 4,
        "per_page": 25,
        "total": 87,
        "from": 1,
        "to": 25,
        "has_more_pages": true
    }
}
```

#### 총 건수 정확도 (대용량 목록)

매칭이 아주 많을 수 있는 목록(검색 등)은 총 건수를 상한까지만 셉니다. 그런 목록은 위 필드에
더해 정확도를 함께 내보내며, 세지 않은 값을 정확한 것처럼 말하지 않습니다.

| 필드 | 타입 | 의미 |
| --- | --- | --- |
| `total_relation` | string | `exact`(정확) 또는 `at_least`(그 이상) |
| `total_is_exact` | boolean | 총 건수가 정확한지 여부 |
| `result_cap` | integer\|null | 집계에 적용된 상한 (무제한이면 `null`) |

상한을 넘긴 경우 동작은 이렇습니다.

- `total` 은 상한값이며 **그 이상**이라는 뜻입니다 (화면은 "10,000건 이상" 으로 표기)
- `last_page` 는 **`null`** 입니다 — 총 건수를 알아야 계산되는 유일한 값이라 계산할 수 없습니다
- `has_more_pages` 는 그대로 정확합니다. 다음 페이지 이동은 끝까지 열려 있습니다

즉 상한에 걸려도 막히는 것은 마지막 페이지 점프 하나뿐입니다.

#### 단순형·커서형 응답

총 건수를 아예 세지 않는 목록(`simplePaginate`)은 `total` 과 `last_page` 를 **내보내지 않습니다**.
커서 방식 목록은 대신 `next_cursor` / `prev_cursor` 를 실어 보냅니다. 없는 필드를 0 이나 1 로
채우지 않으므로, 화면은 필드 존재 여부로 목록의 종류를 구분할 수 있습니다.

> 상한·커서 규약 상세: [pagination.md](../pagination.md)

일부 목록은 `data.abilities` 에 컬렉션 레벨 권한(`can_create`, `can_delete` 등)을 함께 반환합니다.
화면의 버튼 노출 여부를 이 값으로 판정하세요.

### 공통 에러 상태코드

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 엔드포인트가 요구하는 권한이 없는 경우 |
| 404 | Not Found | 대상 리소스가 없거나 접근 범위를 벗어난 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 428 | Precondition Required | 본인인증(IDV)이 선행되어야 하는 경우 |

확장(모듈·플러그인)이 제공하는 엔드포인트(`/api/modules/{id}/…`, `/api/plugins/{id}/…`)는 그 확장이
**활성 상태일 때만** 존재합니다. 비활성화·제거된 확장의 엔드포인트는 404 를 반환하며, 이는 권한
문제가 아니라 라우트가 등록되지 않은 상태입니다. 확장을 업데이트하는 동안에도 잠시 같은 상태가 됩니다.

경로의 숫자 번호 자리(`{id}`·`{historyId}`·`{version}` 등)는 라우트 제약(`whereNumber`)으로 숫자만 받습니다. 숫자가 아닌 값은 라우트가 없는 것과 같아 404 입니다 — 새 라우트도 컨트롤러가 `int` 로 받는 자리에는 제약을 둡니다(라우트 계약 시험 `tests/Feature/Routing/NonNumericRouteIdNotFoundTest.php`).

위 상태코드를 포함해 `api/*` 의 HTTP 예외(404·403·503 등)는 요청의 `Accept` 헤더와 무관하게
언제나 같은 JSON 봉투(`{ "success": false, "message": … }`)로 응답합니다 — 자산 요청처럼
`Accept: image/*` 로 오는 경우에도 HTML 오류 페이지가 아니라 JSON 이며, 예외가 지정한 응답 헤더
(`Retry-After` 등)는 그대로 승계됩니다.

428 응답은 `error_code: "identity_verification_required"` 와 함께 `verification` 객체를 반환합니다.
클라이언트는 이 값으로 본인인증 화면을 띄운 뒤 원래 요청을 재시도합니다.

```json
{
    "success": false,
    "error_code": "identity_verification_required",
    "message": "본인인증이 필요합니다.",
    "verification": { }
}
```

### 자산 URL 이중 모드

정적 파일 확장자(`.js` / `.css` / `.json`)로 끝나는 동적 엔드포인트는 **확장자 없는 형태를 함께 제공**합니다.
아래 문서에 실린 URI 는 확장자 형태를 기준으로 표기하지만, 각 엔드포인트는 대응하는 확장자 없는 형태로도
동일한 응답·동일한 권한 가드로 호출할 수 있습니다.

이유는 서버 설정입니다. nginx/Apache 의 표준적 정적 최적화 블록은 URL 마지막 확장자로 분기하며,
nginx 에서 정규식 location 은 프리픽스 location 보다 먼저 매칭되므로 `try_files ... /index.php` 폴백이
실행될 기회가 없습니다. 그런 환경에서는 확장자 붙은 동적 응답이 PHP 에 도달하지 못하고 404 가 됩니다.

```nginx
location ~* \.(js|css|json)$ { expires max; access_log off; }
```

| 확장자 형태 | 확장자 없는 형태 | 변환 규칙 |
| --- | --- | --- |
| `/api/templates/{id}/routes.json` | `/api/templates/{id}/routes` | 접미사 제거 |
| `/api/layouts/{tpl}/{layout}.json` | `/api/layouts/{tpl}/{layout}` | 접미사 제거 |
| `/api/modules/bundle.js` | `/api/modules/bundle/js` | 접미사를 경로 세그먼트로 (js/css 구분이 필요) |
| `/api/templates/assets/{id}/js/a.js` | `/api/templates/assets/{id}?file=js/a.js` | 파일 경로를 `file` 쿼리로 (경로가 곧 파일명이라 제거 불가) |
| `/api/system/public-storage/images/a.png` | `/api/system/public-storage?file=images/a.png` | 동일 — 공개 스토리지 대체 서빙 ([system.md](system.md) 참조) |

`file` 쿼리 형태가 안전한 이유는 nginx 의 location 정규식이 쿼리스트링을 제외한 경로에만 매칭되기 때문입니다.
확장자 없는 형태에도 경로 탈출 방어가 동일하게 적용되며, 확장 자산 통로(모듈·플러그인·템플릿)에는 확장자 화이트리스트도 함께 걸립니다. 공개 스토리지는 사용자가 올린 파일을 내주는 통로라 화이트리스트를 두지 않고, 확장자 표에 없는 유형은 `application/octet-stream` 으로 고정하며 점(`.`)으로 시작하는 경로 구성요소를 404 로 거부합니다.

두 형태는 **모두 영구 유지**됩니다. 확장자 형태를 제거하면 URL 을 하드코딩한 서드파티 확장이 깨집니다.

확장 아이콘 주소(`GET /api/extensions/{type}/{identifier}/icon`)는 이 표에 없습니다 —
애초에 확장자로 끝나지 않게 설계해 정적 최적화 블록과 무관하기 때문입니다. 확장자는 파일
내용에서 정해지고 응답의 `Content-Type` 으로만 알립니다. 자산 엔드포인트와 달리 인증이 없고
설치 전 동봉 확장도 대상이며 정적 게시 lane 밖입니다 — [확장 아이콘](../../extension/extension-icons.md).

#### CSS 응답의 상대 참조 치환

확장 자산 엔드포인트(`/api/{templates|modules|plugins}/assets/…`)가 **CSS 를 서빙할 때**는 본문 안의
상대 참조를 절대 자산 URL 로 바꿔 내보냅니다. 대상은 `url(...)` 과 `@import "…"` 이며, 절대 URL ·
프로토콜 상대(`//host/x`) · `data:` 같은 스킴 참조는 원문 그대로 둡니다.

브라우저는 CSS 안의 상대 참조를 그 스타일시트 URL 의 **디렉토리** 기준으로 해석합니다. 확장자 없는
형태에서는 경로의 마지막 세그먼트가 확장 식별자이고 파일 경로가 쿼리에 있으므로 기준 디렉토리가
`/api/{타입}/assets/` 로 잡히고, `url('./woff2/f.woff2')` 가 실재하지 않는 주소를 가리킵니다. 치환은
이 어긋남을 서빙 시점에 해소합니다.

치환된 본문은 두 가지 계약을 따릅니다.

- **ETag 는 내보내는 본문 기준**입니다. 자산 URL 모드가 바뀌면 본문이 달라지므로 ETag 도 함께 바뀝니다.
- **서브리소스는 CSS 가 받은 `v` 를 승계**합니다. 캐시 버전이 오르면 두 계층이 같은 시점에 무효화됩니다.

CSS 가 아닌 자산은 바이트 그대로 서빙됩니다. 정적 게시본(`/build/ext/{v}/…`)은 웹서버가 직접 경로
형태로 서빙하므로 상대 해석이 원래 정상이며 이 경로를 타지 않습니다.

어느 형태를 쓸지는 서버 환경에 따라 결정되며, 다음 프로브 엔드포인트로 판정합니다.

| 메서드 | URI | 인증/권한 | 설명 |
| --- | --- | --- | --- |
| GET | `/api/system/asset-probe.js` | 공개 (인증 불필요) | 확장자 형태 프로브 |
| GET | `/api/system/asset-probe` | 공개 (인증 불필요) | 대조군 |

두 URL 을 **브라우저에서** 쌍으로 요청합니다(서버측 loopback curl 은 vhost·프록시 체인을 우회해 오판합니다).
응답은 `application/javascript` 이며 본문에 매직 토큰 `G7_ASSET_PROBE_OK` 를 담습니다. DB 에 접근하지 않고
`Cache-Control: no-store` 로 캐시되지 않습니다.

| `asset-probe.js` | `asset-probe` | 판정 |
| --- | --- | --- |
| 성공 | 성공 | 확장자 형태 사용 가능 |
| 실패 | 성공 | 정적 블록 가로채기 확정 — 확장자 없는 형태 사용 |
| 실패 | 실패 | 모드 문제가 아님 (PHP/라우팅 장애) |

성공 판정은 상태코드가 아니라 **본문의 매직 토큰과 Content-Type** 으로 합니다. 상태코드만 보면
"404 대신 200 + 에러 HTML" 이나 catch-all 200 페이지를 반환하는 설정에서 영원히 오판합니다.

### 파일 크기 표기

파일을 싣는 응답 필드는 바이트 값(`size`)과 사람이 읽는 값(`size_formatted`)을 함께 냅니다.
`size_formatted` 는 `B`/`KB`/`MB`/`GB` 중 하나를 소수 둘째 자리까지 반올림한 문자열입니다
(예: `178.91 KB`). 변환 규칙은 리소스 기반 클래스가 소유하며, 리소스마다 다시 구현하지 않습니다 —
복제하면 같은 파일이 화면마다 다른 숫자로 보입니다.

### 보안 게이트 (KVE-2026 대응)

일부 관리 엔드포인트에는 표준 응답 외에 다음 보안 게이트가 적용됩니다(각 엔드포인트 표에는 별도 표기가 없어도 공통 적용).

- **등급 상한 (KVE-2026-1919)** — 사용자·역할 쓰기 경로:
  - `PUT /api/admin/users/{user}`, `POST /api/admin/users/{user}/unlock`: 비-슈퍼관리자 액터가 슈퍼 관리자 계정을 수정·잠금해제하려 하면 `403` (`exceptions.cannot_modify_super_admin`).
  - `PATCH /api/admin/users/bulk-status`: 비-슈퍼관리자 액터가 포함시킨 슈퍼 관리자 대상은 일괄 처리에서 제외(요청은 `200`, 슈퍼 관리자 상태 불변).
  - `POST /api/admin/roles`, `PUT /api/admin/roles/{role}`: 비-슈퍼관리자 액터가 자신이 보유하지 않았거나 자신의 범위(scope)보다 넓은 권한을 부여하려 하면 `403` (`exceptions.cannot_grant_unheld_permission`).
  - `PUT /api/admin/roles/{role}`, `PATCH /api/admin/roles/{role}/toggle-status`: 비-슈퍼관리자 액터가 코어/확장 소유 역할(예: `admin`)을 수정·토글하려 하면 `403` (`exceptions.cannot_modify_protected_role`).
  - 슈퍼 관리자 액터의 동일 작업은 정상 수행됩니다.
- **레이아웃 저장 표현식/URL 검증 (KVE-2026-1915)** — 레이아웃 생성·수정(`POST/PUT /api/admin/layouts*`)의 `content` 검증:
  - `{{...}}`·`computed`·`init_actions`/`actions` 문자열 값에 위험 토큰이 있으면 `422` (`validation.layout.dangerous_expression`). 차단 토큰은 프로토타입 체인 접근(`.constructor`/`.__proto__`/`.prototype`, `['constructor']`, 원시 `__proto__`)·`Function(`·`eval(`·`import(` 입니다.
  - `scripts[].src`·`data_sources[].endpoint` 가 same-origin path-only(`/` 시작)가 아니면 `422` (`validation.layout.external_resource_url`). 단, 활성 확장(모듈·플러그인·템플릿)이 자기 manifest 의 `trusted_script_hosts` 로 선언한 호스트는 예외로 허용됩니다 — 이 목록은 확장 배포물이 정하며 요청으로 바꿀 수 없습니다.
  - 정상 표현식(조건·계산·목록 가공·화살표 함수·템플릿 리터럴·경로 조립)은 통과합니다.

### 회원 이메일 노출 범위

응답에 실리는 회원 이메일(`author.email`, `user.email`, `reporter.email`, `board_managers[].email` 등)은
**관리자 엔드포인트 응답**과 **본인이 자기 정보를 조회할 때**만 값이 채워집니다. 그 밖의 경로에서는
필드가 그대로 있고 값만 `null` 입니다 — 필드 자체가 사라지지 않으므로 응답 구조는 변하지 않습니다.

게시글 목록·상세, 댓글 목록, 게시판 상세, 상품평 목록처럼 인증 없이 열람되는 경로가 이에 해당합니다.
회원 이메일이 필요한 화면은 관리자 엔드포인트를 사용하세요.

### 회원 이름과 실명 보조 (7.2.0)

응답에 실리는 회원 이름(`user.name`, `creator.name`, `author.name`, `member.name`, `created_by_name` 등)은 그 자리의 **표시 이름**입니다.
운영자가 환경설정의 회원 탭에서 자리(영역)마다 정한 방식으로 계산하며, 설정을 바꾸지 않은 사이트에서는 종전처럼 회원 이름입니다.
관리자 엔드포인트는 관리자 화면 영역, 그 밖의 엔드포인트는 사이트 기본 영역(또는 그 기능의 영역)을 씁니다.

실명은 별도 키 `real_name` 으로만 옵니다. 다음을 모두 만족할 때만 키가 실리고, 아니면 키 자체가 없습니다.

- 관리자 엔드포인트의 응답이다.
- 요청한 관리자에게 회원 조회 권한(`core.users.read`)이 있다. 권한 범위가 「본인」이나 「소유 역할」이면 자기 자신의 실명만 온다.
- 실명이 비어 있지 않고 표시 이름과 다르다. 탈퇴한 회원이 아니다.

이름 키가 `name` 이 아닌 응답은 같은 꼬리말의 키를 씁니다(`created_by_name` 과 `created_by_real_name`, `requester_name` 과 `requester_real_name`).
회원 자신의 정보를 다루는 응답(관리자 회원 목록과 상세, 본인 응답)의 `name`, `nickname` 은 원본 그대로이고 표시 이름은 `display_name` 으로 함께 옵니다.

## 코어 API 레퍼런스

<!-- @generated:start:api-readme-index -->
- **문서 수**: 51 · **엔드포인트 수**: 418

| 문서 | 도메인 | 엔드포인트 |
| --- | --- | --- |
| [activity-logs.md](activity-logs.md) | `activity-logs` | 3 |
| [analytics.md](analytics.md) | `analytics` | 32 |
| [attachment.md](attachment.md) | `attachment` | 1 |
| [attachments.md](attachments.md) | `attachments` | 4 |
| [auth.md](auth.md) | `auth` | 28 |
| [avatar.md](avatar.md) | `avatar` | 2 |
| [broadcasting.md](broadcasting.md) | `broadcasting` | 1 |
| [changelog.md](changelog.md) | `changelog` | 1 |
| [consent.md](consent.md) | `consent` | 1 |
| [core-update.md](core-update.md) | `core-update` | 6 |
| [csp-report.md](csp-report.md) | `csp-report` | 1 |
| [dashboard.md](dashboard.md) | `dashboard` | 6 |
| [extensions.md](extensions.md) | `extensions` | 13 |
| [extension-trust-keys.md](extension-trust-keys.md) | `extension-trust-keys` | 3 |
| [favicon.md](favicon.md) | `favicon` | 1 |
| [fields.md](fields.md) | `fields` | 3 |
| [field-sets.md](field-sets.md) | `field-sets` | 7 |
| [frontend-config.md](frontend-config.md) | `frontend-config` | 2 |
| [identity.md](identity.md) | `identity` | 18 |
| [language-packs.md](language-packs.md) | `language-packs` | 15 |
| [layouts.md](layouts.md) | `layouts` | 4 |
| [license.md](license.md) | `license` | 1 |
| [locales.md](locales.md) | `locales` | 1 |
| [me.md](me.md) | `me` | 3 |
| [member-fields.md](member-fields.md) | `member-fields` | 4 |
| [member-notifications.md](member-notifications.md) | `member-notifications` | 3 |
| [menus.md](menus.md) | `menus` | 12 |
| [modules.md](modules.md) | `modules` | 31 |
| [notification-channels.md](notification-channels.md) | `notification-channels` | 1 |
| [notification-definitions.md](notification-definitions.md) | `notification-definitions` | 7 |
| [notification-logs.md](notification-logs.md) | `notification-logs` | 3 |
| [notification-templates.md](notification-templates.md) | `notification-templates` | 4 |
| [notifications.md](notifications.md) | `notifications` | 14 |
| [password.md](password.md) | `password` | 1 |
| [permissions.md](permissions.md) | `permissions` | 1 |
| [plugins.md](plugins.md) | `plugins` | 33 |
| [privacy.md](privacy.md) | `privacy` | 6 |
| [profile.md](profile.md) | `profile` | 4 |
| [queue.md](queue.md) | `schedules/queue` | 10 |
| [required-fields.md](required-fields.md) | `required-fields` | 1 |
| [roles.md](roles.md) | `roles` | 7 |
| [schedules.md](schedules.md) | `schedules` | 15 |
| [search-history.md](search-history.md) | `search-history` | 6 |
| [search.md](search.md) | `search` | 1 |
| [seo.md](seo.md) | `seo` | 6 |
| [settings.md](settings.md) | `settings` | 30 |
| [system.md](system.md) | `system` | 5 |
| [templates.md](templates.md) | `templates` | 88 |
| [thumbnails.md](thumbnails.md) | `thumbnails` | 5 |
| [users.md](users.md) | `users` | 19 |
| [verify-password.md](verify-password.md) | `verify-password` | 1 |

<!-- @generated:end -->

## 확장 API 레퍼런스

> 각 확장이 자신의 API 문서를 소유합니다. 아래 표는 자동 생성됩니다.

<!-- @generated:start:api-readme-extensions -->
- **확장 수**: 21 · **엔드포인트 수**: 853

| 확장 | 유형 | API 문서 목차 | 문서/엔드포인트 |
| --- | --- | --- | --- |
| `gnuboard7-hello_module` | 모듈 | [docs/api/](../../../modules/_bundled/gnuboard7-hello_module/docs/api/README.md) | 1 / 7 |
| `sirsoft-board` | 모듈 | [docs/api/](../../../modules/_bundled/sirsoft-board/docs/api/README.md) | 16 / 121 |
| `sirsoft-ecommerce` | 모듈 | [docs/api/](../../../modules/_bundled/sirsoft-ecommerce/docs/api/README.md) | 49 / 406 |
| `sirsoft-page` | 모듈 | [docs/api/](../../../modules/_bundled/sirsoft-page/docs/api/README.md) | 3 / 28 |
| `sirsoft-cdn_cloudfront` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-cdn_cloudfront/docs/api/README.md) | 2 / 2 |
| `sirsoft-ckeditor5` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-ckeditor5/docs/api/README.md) | 3 / 5 |
| `sirsoft-gdpr` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-gdpr/docs/api/README.md) | 6 / 19 |
| `sirsoft-hero_section` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-hero_section/docs/api/README.md) | 7 / 19 |
| `sirsoft-koreaexim` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-koreaexim/docs/api/README.md) | 2 / 4 |
| `sirsoft-marketing` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-marketing/docs/api/README.md) | 3 / 4 |
| `sirsoft-message_bizppurio` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-message_bizppurio/docs/api/README.md) | 6 / 21 |
| `sirsoft-pay_kginicis` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-pay_kginicis/docs/api/README.md) | 6 / 37 |
| `sirsoft-pay_nhnkcp` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-pay_nhnkcp/docs/api/README.md) | 6 / 15 |
| `sirsoft-pay_nicepayments` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-pay_nicepayments/docs/api/README.md) | 6 / 14 |
| `sirsoft-popup` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-popup/docs/api/README.md) | 5 / 18 |
| `sirsoft-social_login` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-social_login/docs/api/README.md) | 15 / 49 |
| `sirsoft-sso` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-sso/docs/api/README.md) | 14 / 66 |
| `sirsoft-tosspayments` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-tosspayments/docs/api/README.md) | 3 / 6 |
| `sirsoft-totp` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-totp/docs/api/README.md) | 3 / 6 |
| `sirsoft-verification_kginicis` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-verification_kginicis/docs/api/README.md) | 2 / 3 |
| `sirsoft-verification_nhnkcp` | 플러그인 | [docs/api/](../../../plugins/_bundled/sirsoft-verification_nhnkcp/docs/api/README.md) | 2 / 3 |

<!-- @generated:end -->
