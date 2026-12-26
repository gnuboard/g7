# Content Media API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 상품 설명·상품 공통 정보 편집기 본문에 넣는 이미지·동영상·오디오(본문 미디어) 엔드포인트입니다 (1.3.4)
2. 편집기는 업로드 계약(GET admin/content-media/target)을 받아 그 주소로 올립니다 — 응답 url 은 서명 주소
3. 저장 때 본문이 참조한 것만 상품·공통 정보에 이어지고, 빠진 것은 지워집니다(파일은 빠진 지 보존기간 2일 뒤 정리 명령이 지움). 행은 이 모듈 범용 첨부 표 ecommerce_attachments(collection = content_media)
4. 서빙(GET content-media/{hash}): 상품은 「전시 중 또는 관리자 또는 서명」, 공통 정보는 공개. Range 지원. 캐시는 전시 중 상품·공통 정보만 public, 미공개 상품·임시 행은 private
5. 계약 형식은 코어 문서 docs/extension/content-media.md
```

---

### GET /api/modules/sirsoft-ecommerce/admin/content-media/target
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.content-media.target -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.content-media.target`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ContentMediaController@target`
- **인증/권한**: `auth:sanctum` + `admin` + 상품·공통 정보 등록·수정 중 하나(OR). 소유 종류별 권한은 어댑터가 다시 본다(아니면 403 `auth.scope_denied`)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| owner_type | query | string | 예 | `product`·`common_info` | 계약을 받을 편집기 (상품 설명·공통 정보) |

**응답**: `data` = 업로드 계약(`version`·`endpoint`·`fileField`·`fields.owner_type`·`headers`·`response`·`mediaUrlPattern`·`policy`), 받는 종류가 없으면 `null`. 코어 표준 계약 엔드포인트(`RespondsWithContentMediaTarget`)와 같은 응답 모양이다 — 게시판·페이지·플러그인의 `…/content-media/target` 과 같다.
<!-- @generated:end -->

---

### POST /api/modules/sirsoft-ecommerce/admin/content-media
<!-- @generated:start:api.modules.sirsoft-ecommerce.admin.content-media.upload -->
- **라우트명**: `api.modules.sirsoft-ecommerce.admin.content-media.upload`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\ContentMediaController@upload`
- **인증/권한**: `auth:sanctum` + `admin` + 상품·공통 정보 등록·수정 중 하나(OR), 소유 종류별 재판정 · `throttle:60,1,sirsoft-ecommerce.content-media-upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| owner_type | body | string | 예 | `product`·`common_info` | 소유 종류 |
| file | body | file | 예 | 본문 미디어 정책 | 본문에 넣을 파일. 형식은 파일 내용으로 판정 |
| temp_key | body | string | 예 | UUID | 편집 화면 임시 키 — 저장 요청의 `content_media_temp_key` 와 같아야 이어진다 |

**응답 필드** (`data` 내부): `data.id` · `data.hash`(12자) · `data.kind`(`image`·`video`·`audio`) · `data.url`(서명된 서빙 주소)

**훅**: 업로드 1건마다 코어 공용 훅 `core.content_media.before_upload`·`filter_upload_file`·`after_upload` 가 발화한다(문맥 `ContentMediaContext` — `extension = sirsoft-ecommerce`, `document_type = product|common_info`). 이 모듈의 다른 첨부 훅은 발화하지 않는다.

- 상태: `201` · `403` 소유 종류 권한 없음(`auth.scope_denied`) · `422` 정책 밖 파일·임시 키 없음·같은 임시 키 업로드가 문서당 최대 × 2 초과(`errors.code = content_media_limit_exceeded`) · `500` 저장 실패(`messages.content_media.upload_failed` — 「본문 미디어를 올리지 못했습니다.」, `errors` 에 예외 메시지 문자열)
<!-- @generated:end -->

---

### GET /api/modules/sirsoft-ecommerce/content-media/{hash}
<!-- @generated:start:api.modules.sirsoft-ecommerce.content-media.show -->
- **라우트명**: `api.modules.sirsoft-ecommerce.content-media.show`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ContentMediaController@show`
- **인증/권한**: `optional.sanctum` · `throttle:600,1` — 권한 미들웨어 없음(`<img>`·`<video>` 는 Bearer 없음)

**요청 파라미터**: `hash`(path, `[A-Za-z0-9]{12}`) · `expires`·`signature`(query, 선택) · `Range`(header, 한 구간)

**게이트**: 서명이 유효하면 통과. 서명이 없으면 임시 행 403, 상품은 전시 중(visible)이거나 상품 읽기 권한 관리자면 통과, 공통 정보는 공개.

**응답**: 파일 본문. 래스터 이미지는 inline, 동영상·오디오는 정책·코어 후보가 켜졌을 때 inline + `media-src 'self'` CSP, 그 밖에는 다운로드. `nosniff`·`Accept-Ranges: bytes`. `Cache-Control` 은 서명 없이 아무나 볼 수 있는 행(전시 중 상품·공통 정보)만 `public, max-age=300`, 미공개 상품(서명 주소·관리자 열람 포함)·임시 행은 `private, max-age=300`.

- 상태: `200`·`206` · `403`(서빙 게이트를 통과하지 못함 — `auth.scope_denied`) · `404` · `416`
<!-- @generated:end -->

**썸네일 (코어 7.2.0+)**: 래스터 이미지 주소에 아래 쿼리를 붙이면 위 게이트를 지난 뒤 환경설정 > 업로드 「썸네일 규격」 크기로 줄인 이미지를 냅니다. 둘 다 없으면 원본입니다. 동영상, 오디오와 `Range` 요청은 썸네일로 바꾸지 않습니다. 본문 미디어는 상품 전시가 중단될 수 있어 썸네일을 전시 중 상품과 공통 정보에서도 항상 `Cache-Control: private` 로 내고, 게이트에 막히는 요청은 규격을 붙여도 원본과 같은 403 입니다.

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| size | query | string | 아니오 | 사용 중인 썸네일 규격 이름 | 그 규격으로 줄인 이미지. `w` 보다 우선 |
| w | query | integer | 아니오 | 1~10000 | 「숫자 요청 대상」 규격 중 가로가 이 값 이상인 가장 작은 규격(없으면 가장 큰 규격) |

서명은 `size` 와 `w` 를 빼고 검증하므로 서명 주소 뒤에 이 둘을 덧붙여도 서명이 유효합니다. 그 밖의 쿼리를 덧붙이면 서명이 무효가 되어, 서명으로만 열리는 요청(임시 행, 관리자가 아닌 요청자의 미공개 상품)은 403 입니다.

`size` 나 `w` 를 보낸 요청에는 응답 헤더 `X-G7-Thumbnail` 이 붙습니다. `hit` 는 이미 있던 썸네일, `miss` 는 이번 요청에 만든 썸네일, `bypass:{사유}` 는 썸네일을 낼 수 없어 원본을 낸 경우입니다. 사유 목록과 규격 규약은 [이미지 썸네일](../../../../../docs/backend/image-thumbnails.md) 문서를 봅니다.
