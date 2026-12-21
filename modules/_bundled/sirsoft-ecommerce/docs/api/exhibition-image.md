# Exhibition Image API 레퍼런스

> **소유**: module `sirsoft-ecommerce` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Exhibition Image 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-ecommerce/exhibition-image/{hash}
<!-- @generated:start:api.modules.sirsoft-ecommerce.exhibition-image.download -->
- **라우트명**: `api.modules.sirsoft-ecommerce.exhibition-image.download`
- **컨트롤러**: `Modules\Sirsoft\Ecommerce\Http\Controllers\Public\ExhibitionImageController@download`
- **인증/권한**: 공개 (인증 불필요)

분류 이미지와 같은 해시 주소 공개 서빙입니다(`?size=`·`?w=` 썸네일, 304·ETag). 에러 404(`messages.exhibitions.image_not_found`), 500(파일 서빙 중 예외 — 같은 메시지 키 `messages.exhibitions.image_not_found` 로 500 을 낸다).

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| hash | path | string | 예 | — | 대상 리소스의 해시 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-ecommerce/exhibition-image/{hash} HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

_JSON 봉투가 아닌 이미지 파일 본문을 낸다: `Content-Type` 은 저장된 MIME 유형, `ETag`·`Last-Modified`·`Expires`·`X-Content-Type-Options: nosniff` 를 싣고, `Cache-Control` 은 운영 환경에서 `public, max-age=31536000, must-revalidate`(그 밖은 `no-cache`). `If-None-Match`·`If-Modified-Since` 가 맞으면 본문 없는 304. 래스터 이미지가 아니면 `Content-Disposition: attachment` + CSP 로 격리하고, `?size=`·`?w=` 는 썸네일로 응답한다. 없는 해시는 JSON 404._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: image/jpeg
ETag: "5d41402abc4b2a76b9719d911017c592"
Last-Modified: Sat, 20 Jun 2026 05:05:11 GMT
Expires: Mon, 21 Dec 2027 03:00:00 GMT
Cache-Control: public, max-age=31536000, must-revalidate
X-Content-Type-Options: nosniff

(이미지 바이너리)
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->
