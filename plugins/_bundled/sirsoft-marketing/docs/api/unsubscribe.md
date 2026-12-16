# Unsubscribe API 레퍼런스

> **소유**: plugin `sirsoft-marketing` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 광고 메일 수신거부 엔드포인트 2개 (1.1.6) — POST 철회, GET 확인 화면으로 302
2. 인증 없음. 서명(u = 회원 uuid, c = 채널 키, sig = HMAC-SHA256 hex 64자)이 권한이다. throttle:30,1 (IP 단위)
3. 철회 대상은 이메일 수신 채널(email_subscription) 하나. 마케팅 수신 동의(전체)와 다른 채널은 그대로
4. 서명 불일치, 없는 uuid, 탈퇴 회원, 입력 형식 오류는 모두 같은 403 과 같은 문구
5. 주소는 코어 필터 core.mail.filter_unsubscribe_url 에 이 플러그인이 답해 메일 헤더(List-Unsubscribe)와 본문 링크로 나간다
```

---


### POST /api/plugins/sirsoft-marketing/unsubscribe
<!-- @generated:start:api.plugins.sirsoft-marketing.unsubscribe.store -->
- **라우트명**: `api.plugins.sirsoft-marketing.unsubscribe.store`
- **컨트롤러**: `Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribeController@store`
- **인증/권한**: 공개 (인증 불필요 — 서명 검증), `throttle:30,1`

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
