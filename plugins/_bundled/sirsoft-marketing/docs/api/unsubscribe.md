# Unsubscribe API 레퍼런스

> **소유**: plugin `sirsoft-marketing` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 광고 메일 수신거부 엔드포인트 2개 (1.1.6) — POST 철회, GET 확인 화면으로 302
2. 인증 없음. 서명(u = 회원 uuid, c = 채널 키, sig = HMAC-SHA256 hex 64자)이 권한이다. throttle:30,1 (IP 단위, 다른 화면의 요청과 횟수를 나누지 않는다)
3. 철회 대상은 이메일 수신 채널(email_subscription) 하나. 마케팅 수신 동의(전체)와 다른 채널은 그대로
4. 서명 불일치, 없는 uuid, 탈퇴 회원, 입력 형식 오류는 모두 같은 403 과 같은 문구
5. 주소는 코어 필터 core.mail.filter_unsubscribe_url 에 이 플러그인이 답해 메일 헤더(List-Unsubscribe)와 본문 링크로 나간다
```

---


### POST /api/plugins/sirsoft-marketing/unsubscribe
<!-- @generated:start:api.plugins.sirsoft-marketing.unsubscribe.store -->
- **라우트명**: `api.plugins.sirsoft-marketing.unsubscribe.store`
- **컨트롤러**: `Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribeController@store`
- **인증/권한**: 공개 (인증 불필요 — 서명 검증), `throttle:30,1,sirsoft-marketing.unsubscribe`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 규칙 | 설명 |
| --- | --- | --- | --- | --- | --- |
| u | query 또는 body | string | 예 | uuid | 회원 uuid |
| c | query 또는 body | string | 예 | in:email_subscription | 철회할 채널 키 |
| sig | query 또는 body | string | 예 | hex 64자 | 서명 `hash_hmac('sha256', u + '|' + c, 파생 키)` |
| List-Unsubscribe | body (form) | string | 아니오 | — | RFC 8058 원클릭 본문 `One-Click`. 있어도 없어도 된다 |

**요청 예시** (메일 앱의 헤더 원클릭)

```http
POST /api/plugins/sirsoft-marketing/unsubscribe?u=0b9f3c2e-5d1a-4e8b-9c7d-2f6a1e4b8c90&c=email_subscription&sig=3f1c…(64자) HTTP/1.1
Host: api.example.com
Content-Type: application/x-www-form-urlencoded

List-Unsubscribe=One-Click
```

**요청 예시** (사용자 화면 확인 버튼)

```http
POST /api/plugins/sirsoft-marketing/unsubscribe HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json

{"u":"0b9f3c2e-5d1a-4e8b-9c7d-2f6a1e4b8c90","c":"email_subscription","sig":"3f1c…(64자)"}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| already | boolean | `false` | `false` = 이번 요청으로 철회했다(이력 1행, 출처 `unsubscribe_link`). `true` = 이미 거부한 상태라 아무것도 바꾸지 않았다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "수신거부되었습니다.",
    "data": {
        "already": false
    }
}
```

**에러 응답**

| 상태 | 언제 | 본문 |
| --- | --- | --- |
| 403 | 서명 불일치, 없는 uuid, 탈퇴 회원, 입력 형식 오류(누락 포함) — 모두 같은 본문 | `{"success": false, "message": "유효하지 않거나 만료된 링크입니다."}` |
| 429 | 같은 IP 에서 1분에 30번을 넘김 | 코어 속도 제한 응답 |

<!-- @generated:end -->

**설명**

- 서명 키는 `hash_hmac('sha256', 'sirsoft-marketing.unsubscribe', config('app.key'))` 로 파생한다. 만료가 없다 — 광고 메일은 몇 주 뒤에도 열리므로 기한으로 수신거부가 실패하면 법정 수신거부 수단이 사라진다. `APP_KEY` 를 바꾸면 이미 보낸 메일의 링크가 모두 403 이 된다(회원은 로그인 뒤 내 정보 수정에서 철회한다).
- 철회는 `MarketingConsentService::updateConsent($id, 'email_subscription', false, 'unsubscribe_link')` 를 거친다 — 상태 갱신과 이력 적재가 한 트랜잭션이고 `sirsoft-marketing.user.unsubscribed`, `user.consent_changed` 훅이 커밋 뒤에 나간다.
- 활동 로그에는 남기지 않는다. 법적 기록은 동의 이력 테이블이다.
- 차단, 휴면 회원도 철회할 수 있다. 탈퇴 회원만 403 이다.

### GET /plugins/sirsoft-marketing/unsubscribe
<!-- @generated:start:web.plugins.sirsoft-marketing.unsubscribe.show -->
- **라우트명**: `web.plugins.sirsoft-marketing.unsubscribe.show`
- **컨트롤러**: `Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribePageController@show`
- **인증/권한**: 공개 (인증 불필요)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| u | query | string | 예 | — | 회원 uuid — 메일 링크에 실린 값 |
| c | query | string | 예 | `email_subscription` | 철회할 채널 키(`email_subscription` 만) |
| sig | query | string | 예 | — | 서명 `hash_hmac('sha256', u + '|' + c, 파생 키)` hex 64자 — 로그인 대신 권한 |

**요청 예시**

```http
GET /plugins/sirsoft-marketing/unsubscribe?u=%EC%98%88%EC%8B%9C%EA%B0%92&c=email_subscription&sig=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

_본문 없음 — JSON 이 아닌 HTML 화면(확인·이미 처리됨·잘못된 링크)을 낸다._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: text/html; charset=UTF-8
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 서명 불일치, 없는 uuid, 탈퇴 회원, 입력 형식 오류(누락 포함) — 모두 같은 「잘못된 링크」 HTML 화면 (검증 실패도 422 가 아니라 이 화면) |
| 429 | Too Many Requests | 같은 IP 에서 1분에 30번을 넘김 |

<!-- @generated:end -->

**설명** 광고 메일 수신거부 단독 확인 화면(1.1.7) — 사이트 템플릿에 `/unsubscribe` 화면이 없을 때 메일 링크가 여기로 온다. 여는 것만으로는 아무것도 바뀌지 않는다(메일 보안 스캐너가 미리 열어도 안전). 서명이 맞고 아직 수신 중이면 가린 받는 주소와 [수신거부] 폼을, 이미 거부했으면 「이미 처리됨」 화면을 보인다. 서명 불일치·없는 uuid·탈퇴 회원·형식 오류(누락 포함)는 422 JSON 이 아니라 모두 같은 「잘못된 링크」 HTML 화면 403 이다. 요청 제한은 전용 이름(`throttle:30,1`, IP 단위)으로 센다.


### POST /plugins/sirsoft-marketing/unsubscribe
<!-- @generated:start:web.plugins.sirsoft-marketing.unsubscribe.store -->
- **라우트명**: `web.plugins.sirsoft-marketing.unsubscribe.store`
- **컨트롤러**: `Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribePageController@store`
- **인증/권한**: 공개 (인증 불필요)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| u | body | string | 예 | — | 회원 uuid — 확인 화면 폼의 숨은 값 |
| c | body | string | 예 | `email_subscription` | 철회할 채널 키(`email_subscription` 만) — 확인 화면 폼의 숨은 값 |
| sig | body | string | 예 | — | 서명 hex 64자 — 확인 화면 폼의 숨은 값(폼에는 CSRF `_token` 도 실린다) |

**요청 예시**

```http
POST /plugins/sirsoft-marketing/unsubscribe HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json

{
    "u": "예시값",
    "c": "email_subscription",
    "sig": "예시값"
}
```

**응답 필드** (`data` 내부)

_본문 없음 — JSON 이 아닌 HTML 화면(완료·이미 처리됨·잘못된 링크)을 낸다._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: text/html; charset=UTF-8
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 서명 불일치, 없는 uuid, 탈퇴 회원, 입력 형식 오류(누락 포함) — 모두 같은 「잘못된 링크」 HTML 화면 (검증 실패도 422 가 아니라 이 화면) |
| 419 | Page Expired | 화면 폼의 CSRF 토큰이 없거나 만료됨 (웹 미들웨어 그룹) |
| 429 | Too Many Requests | 같은 IP 에서 1분에 30번을 넘김 |

<!-- @generated:end -->

**설명** 단독 확인 화면의 [수신거부] 폼이 보내는 철회 요청 — API `POST /api/plugins/sirsoft-marketing/unsubscribe` 와 같은 서비스로 이메일 수신 채널(`email_subscription`)만 철회하고 결과 HTML 화면(완료·이미 처리됨)을 낸다. web 미들웨어라 폼의 CSRF `_token` 이 필요하다. 서명 불일치·없는 uuid·탈퇴 회원·형식 오류는 422 JSON 이 아니라 「잘못된 링크」 HTML 화면 403 이다.


### GET /api/plugins/sirsoft-marketing/unsubscribe
<!-- @generated:start:api.plugins.sirsoft-marketing.unsubscribe.redirect -->
- **라우트명**: `api.plugins.sirsoft-marketing.unsubscribe.redirect`
- **컨트롤러**: `Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribeController@redirect`
- **인증/권한**: 공개 (인증 불필요), `throttle:30,1`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 규칙 | 설명 |
| --- | --- | --- | --- | --- | --- |
| u | query | string | 아니오 | — | 그대로 확인 화면에 넘긴다 |
| c | query | string | 아니오 | — | 그대로 확인 화면에 넘긴다 |
| sig | query | string | 아니오 | — | 그대로 확인 화면에 넘긴다 |

**요청 예시**

```http
GET /api/plugins/sirsoft-marketing/unsubscribe?u=0b9f3c2e-5d1a-4e8b-9c7d-2f6a1e4b8c90&c=email_subscription&sig=3f1c…(64자) HTTP/1.1
Host: api.example.com
```

**응답 필드** (`data` 내부)

_본문 없음 — 302 리다이렉트(`Location` 이 확인 화면 주소)._

**응답 예시**

```http
HTTP/1.1 302
Location: https://example.com/unsubscribe?u=0b9f3c2e-5d1a-4e8b-9c7d-2f6a1e4b8c90&c=email_subscription&sig=3f1c…(64자)
```

**에러 응답**

| 상태 | 언제 |
| --- | --- |
| 429 | 같은 IP 에서 1분에 30번을 넘김 |

<!-- @generated:end -->

**설명**

상태를 바꾸지 않는다. 헤더 주소를 GET 으로 여는 오래된 메일 앱과 링크를 미리 여는 메일 보안 스캐너용이다. 이동 주소는 화면 주소 키 `marketing.unsubscribe`(기본 경로 `/unsubscribe?u={u}&c={c}&sig={sig}`)로 만들므로 필터 `core.screen_url.filter_path` 로 외부 화면 주소로 바꿀 수 있다. 기본 경로를 그대로 쓰는데 활성 사용자 템플릿에 `/unsubscribe` 화면이 없으면 이 플러그인의 단독 화면 `/plugins/sirsoft-marketing/unsubscribe`(같은 쿼리)로 보낸다(1.1.7). 확인 화면에서 [수신거부] 를 눌러야 철회된다.
