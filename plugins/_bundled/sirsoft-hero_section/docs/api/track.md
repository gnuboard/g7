# Track API 레퍼런스

> **소유**: plugin `sirsoft-hero_section` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 사용자 화면 슬라이더가 배너 노출·클릭을 알리는 공개 경로입니다
2. 응답은 언제나 204 — 검증 실패·제외 대상도 204 (방문자 브라우저 콘솔에 오류를 남기지 않는다)
3. 한 요청에 이벤트 20건까지, IP 당 분당 120회
4. 노출은 그대로 더하고, 클릭은 같은 IP·브라우저가 click_dedupe_minutes(기본 30분) 안에 다시 누르면 한 번으로 셉니다
5. 갱신: 코드 변경 후 php artisan api:docgen 재실행
```

---


### POST /api/plugins/sirsoft-hero_section/track
<!-- @generated:start:api.plugins.sirsoft-hero_section.track.store -->
- **라우트명**: `api.plugins.sirsoft-hero_section.track.store`
- **컨트롤러**: `Plugins\Sirsoft\HeroSection\Http\Controllers\Public\BannerTrackController@store`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) · `allow.pending_required_fields` · `throttle:120,1,sirsoft-hero_section.track`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| events | body | array | 예 | min 1, max 20 | 보고할 이벤트 목록 |
| events.*.banner_id | body | integer | 예 | min 1 | 배너 ID (슬라이드 링크의 `data-banner-id`) |
| events.*.type | body | string | 예 | `impression`, `click` | 노출 또는 클릭 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-hero_section.banner.track_validation_rules`).

**요청 예시**

```http
POST /api/plugins/sirsoft-hero_section/track HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json

{
    "events": [
        { "banner_id": 3, "type": "impression" },
        { "banner_id": 3, "type": "click" }
    ]
}
```

**응답**

본문 없는 **204** — 검증 실패(이벤트 없음·21건 이상·모르는 종류)도 204 입니다.

<!-- @generated:end -->

**설명**

공개 배너 응답([hero.md](hero.md) `GET /api/plugins/sirsoft-hero_section/hero`)은 방문자 공용 캐시라 서버가 노출을 셀 수 없으므로, 슬라이더가 실제로 보인 배너와 누른 배너를 이 경로로 알립니다.

- **브라우저 쪽**: 슬라이더가 화면에 절반 이상 보이는 동안 활성 슬라이드의 배너를 마운트(페이지 진입)당 배너별 한 번 노출로 쌓아 2초마다·화면을 떠날 때(`pagehide`·탭 숨김) 보냅니다. 클릭은 누르는 순간 `keepalive` 로 바로 보냅니다(이동을 막지 않는다). 끌어 넘기고 손을 뗀 자리의 링크는 이동도 클릭 보고도 하지 않습니다. 관리자 미리보기·레이아웃 편집기는 보내지 않습니다.
- **서버 쪽**: 검색엔진 봇·SEO 렌더러 자기 호출·검수 런타임 요청은 통째로 버리고, 지금 노출 중(`active`)이 아닌 배너의 이벤트는 세지 않고 버립니다. 클릭은 `배너 ID + IP + 브라우저(User-Agent)` 키로 플러그인 설정 `click_dedupe_minutes`(1~1,440분, 기본 30분) 동안 한 번만 셉니다. 남은 이벤트는 배너 × 사이트 날짜 행(`hero_section_banner_metrics_daily`)에 더합니다.
- **알려진 한계**: 노출은 스크립트로 부풀릴 수 있고 IP 당 분당 120회 제한으로만 막습니다. 같은 사무실(NAT)의 같은 브라우저 사용자 둘은 중복 판정 시간 안 같은 배너 클릭이 한 번으로 셀 수 있습니다. 중복 판정은 「기록이 있나 확인 → 기록」 두 단계라(확장 캐시에 「없을 때만 쓰기」가 없다), 같은 방문자의 클릭 두 건이 거의 동시에 서버에 닿으면 드물게 두 번으로 셀 수 있습니다.

관리자 조회는 [banners.md](banners.md) 의 `GET …/admin/banners/{banner}/metrics` 와 목록 응답의 `metrics` 를 봅니다.
