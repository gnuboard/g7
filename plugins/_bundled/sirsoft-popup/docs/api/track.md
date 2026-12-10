# Track API 레퍼런스

> **소유**: plugin `sirsoft-popup` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 사용자 화면 팝업 레이어가 팝업 노출·클릭을 알리는 공개 경로입니다
2. 응답은 언제나 204 — 검증 실패·제외 대상도 204 (방문자 브라우저 콘솔에 오류를 남기지 않는다)
3. 한 요청에 이벤트 20건까지, IP 당 분당 120회
4. 노출은 그대로 더하고, 클릭은 같은 IP·브라우저가 click_dedupe_minutes(기본 30분) 안에 다시 누르면 한 번으로 셉니다
5. 갱신: 코드 변경 후 php artisan api:docgen 재실행
```

---


### POST /api/plugins/sirsoft-popup/track
<!-- @generated:start:api.plugins.sirsoft-popup.track.store -->
- **라우트명**: `api.plugins.sirsoft-popup.track.store`
- **컨트롤러**: `Plugins\Sirsoft\Popup\Http\Controllers\Public\PopupTrackController@store`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) · `allow.pending_required_fields` · `throttle:120,1,sirsoft-popup.track`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| events | body | array | 예 | min 1, max 20 | 보고할 이벤트 목록 |
| events.*.popup_id | body | integer | 예 | min 1 | 팝업 ID |
| events.*.type | body | string | 예 | `impression`, `click` | 노출 또는 클릭 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-popup.popup.track_validation_rules`).

**요청 예시**

```http
POST /api/plugins/sirsoft-popup/track HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json

{
    "events": [
        { "popup_id": 7, "type": "impression" },
        { "popup_id": 7, "type": "click" }
    ]
}
```

**응답**

본문 없는 **204** — 검증 실패(이벤트 없음·21건 이상·모르는 종류)도 204 입니다.

<!-- @generated:end -->

**설명**

공개 팝업 응답([popups.md](popups.md) `GET /api/plugins/sirsoft-popup/popups`)은 방문자 공용 캐시라 서버가 노출을 셀 수 없으므로, 레이어가 실제로 보인 팝업과 누른 링크를 이 경로로 알립니다.

- **브라우저 쪽**: 레이어가 열려 지금 보이는 팝업(「보지 않기」·닫기로 걸러진 뒤 남은 팝업 중 현재 장)을 마운트(페이지 진입)당 팝업별 한 번 노출로 쌓아 2초마다·화면을 떠날 때 보냅니다. 여러 장이면 넘겨 실제로 보인 팝업마다 세고, 자동 넘김이 여러 바퀴 돌아도 팝업별 한 번입니다. 팝업 안 링크를 누르면 그 순간 `keepalive` 로 바로 보냅니다(새 창·가운데 버튼 포함). 관리자 미리보기·레이아웃 편집기는 보내지 않습니다.
- **서버 쪽**: 검색엔진 봇·SEO 렌더러 자기 호출·검수 런타임 요청은 통째로 버리고, 지금 노출 중(`active`)이 아닌 팝업의 이벤트는 세지 않고 버립니다. 클릭은 `팝업 ID + IP + 브라우저(User-Agent)` 키로 플러그인 설정 `click_dedupe_minutes`(1~1,440분, 기본 30분) 동안 한 번만 셉니다. 남은 이벤트는 팝업 × 사이트 날짜 행(`popup_metrics_daily`)에 더합니다.
- **알려진 한계**: 노출은 스크립트로 부풀릴 수 있고 IP 당 분당 120회 제한으로만 막습니다. 같은 사무실(NAT)의 같은 브라우저 사용자 둘은 중복 판정 시간 안 같은 팝업 클릭이 한 번으로 셀 수 있습니다. 중복 판정은 「기록이 있나 확인 → 기록」 두 단계라(확장 캐시에 「없을 때만 쓰기」가 없다), 같은 방문자의 클릭 두 건이 거의 동시에 서버에 닿으면 드물게 두 번으로 셀 수 있습니다.

관리자 조회는 [popups.md](popups.md) 의 `GET …/admin/popups/{popup}/metrics` 와 목록 응답의 `metrics` 를 봅니다.
