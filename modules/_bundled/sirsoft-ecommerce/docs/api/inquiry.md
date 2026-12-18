# Inquiry API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Inquiry 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(curl) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### POST /api/modules/sirsoft-ecommerce/admin/inquiry/ensure-board
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.inquiry.ensure-board -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.inquiry.ensure-board`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\EcommerceSettingsController@ensureInquiryBoard`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-ecommerce.settings.update`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
POST /api/modules/sirsoft-ecommerce/admin/inquiry/ensure-board HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| board_slug | string | `product-inquiry` | 상품 문의에 연결된 게시판의 주소 이름 |

**응답 예시**

```json
{
    "success": true,
    "message": "문의 게시판을 연결했습니다.",
    "data": {
        "board_slug": "product-inquiry"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-ecommerce.settings.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 게시판 모듈이 꺼져 있거나 게시판을 만들지 못한 경우 |

<!-- @generated:end -->

**설명** 상품 문의 게시판을 준비해 설정(`inquiry.board_slug`)에 연결합니다. 이미 연결된 게시판이 있으면 아무것도 바꾸지 않고 그 이름을 돌려줍니다. 비어 있으면 필터 훅 `sirsoft-ecommerce.inquiry.ensure_board` 로 게시판을 요청합니다 — 게시판 모듈이 답하며, 주소 이름 `product-inquiry` 게시판이 있으면 그것을, 없으면 비밀글 전용 문의 게시판을 새로 만들어 줍니다. 환경설정 「기본정보」 탭의 「1:1 문의게시판 설정」에 있는 [문의 게시판 만들기]가 씁니다.
