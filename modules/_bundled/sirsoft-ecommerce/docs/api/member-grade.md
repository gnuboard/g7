# Member Grade API 레퍼런스 (회원)

> **소유**: module `sirsoft-ecommerce` · **작성**: 사람이 작성(1.5.0 신규). `php artisan api:docgen --check` 로 라우트 대조.

---

## TL;DR (5초 요약)

```text
1. 마이페이지 「내 등급」 화면이 쓴다 — 지금 등급·다음 등급까지 남은 실적·강등 예고·등급표·이력
2. 등급 행이 없는 회원은 가입 등급으로 읽는다
3. 비회원은 401
```

---

권한 키: `sirsoft-ecommerce.user-member-grade.read`(회원 역할 기본 부여).

### GET /api/modules/sirsoft-ecommerce/user/member-grade
- **라우트명**: `api.modules.sirsoft-ecommerce.user.member-grade.show`
- **인증/권한**: `auth:sanctum` + `permission:user,sirsoft-ecommerce.user-member-grade.read`

**응답 필드** (`data` 내부)

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| grade | object | 지금 등급(`id`·`name`·`badge_color`·`badge_icon_spec`·`benefit_text`·혜택 요약, `earn_bonus_value_formatted`(포인트 표기)·`shipping_benefit_threshold_formatted`(기본 통화 표기)) |
| metrics | object | 실적 기간·금액·횟수, `purchase_amount_formatted`(기본 통화 표기) |
| progress | object\|null | `next_grade`(없으면 null — 최고 등급)·남은 금액·남은 횟수, `remaining_amount_formatted`·`target_amount_formatted`(기본 통화 표기, 금액 조건이 꺼져 있으면 null), `requires_approval`(다음 등급이 승인제면 true — 화면 「관리자 확인 뒤 바뀌어요」) |
| demotion_forecast | object\|null | 강등 예고 `{grade, date, requires_approval}` — 정기 산정과 같은 규칙(최소 유지 기간·step 강등·고정)으로 다음 산정일에 내려가면 그 등급. 승인제면 `requires_approval: true`(운영자 승인 뒤 바뀜) |
| locked | boolean | 지금 고정 중인지(고정 끝 날짜가 지났으면 false) |
| pending | boolean | 운영자 승인을 기다리는 등급 변경이 있는지(화면 「승인 대기」 배지) |
| next_evaluation_date | string | 다음 정기 산정일(사이트 날짜 `Y-m-d`) |
| grades[] | array | 등급표(초대 전용 등급은 빼되, 본인이 속한 초대 전용 등급은 넣는다) — 행마다 `conditions`·`condition_logic`·`purchase_amount_min_formatted`(구매확정 금액 조건 하한, 기본 통화 표기) |

**에러 응답**: 401(비회원) · 403(권한 없음).

### GET /api/modules/sirsoft-ecommerce/user/member-grade/history
- **라우트명**: `api.modules.sirsoft-ecommerce.user.member-grade.history` · 권한 같음
- **요청**: `page`·`per_page`. **응답**: 이력 행(`from_grade_name`·`to_grade_name`·`reason_type`·`reason`·`created_at`(UTC 원본)·`created_at_formatted`(사용자 시간대 `Y-m-d H:i:s`)·`created_date_formatted`(사용자 시간대 `Y-m-d`))과 쪽 정보. 화면은 `*_formatted` 를 그린다 — `created_at` 을 잘라 쓰면 한국 시각 0~9시 이력이 전날로 보인다.
