# New (새글 모음) API 레퍼런스

> **소유**: module `sirsoft-board` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며,
> 블록 밖에 사람이 쓴 설명(설계 이유·상태 표)은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 전체 게시판의 새 글·댓글을 한 목록으로 내주는 교차 게시판 엔드포인트입니다
2. 사용자용 2개(조회·삭제) + 관리자용 2개(조회·일괄 삭제), 네 개 모두 같은 BoardNewService 를 씁니다
3. 조회는 비회원도 열립니다 — 열람 가능한 게시판 집합이 쿼리에 들어가므로 총 건수가 열람자마다 다릅니다
4. 상태(블라인드·삭제·「목록에서 제외」 비밀글)는 열람자와 무관하게 행 자체가 빠집니다
5. 권한: sirsoft-board.new.view(관리자 조회) · sirsoft-board.new.manage(삭제, 양쪽 화면 공통)
6. 응답은 캐시하지 않습니다 — 열람자의 권한 집합이 결과를 가릅니다
```

---

## 설계 — 왜 권한을 쿼리에 넣는가

권한 필터를 캐시 뒤에 걸면 `per_page=20` 요청에 0~20건이 돌아와 쪽 나눔을 만들 수 없습니다.
그래서 열람 가능한 게시판 집합(`boards.id`)과 게시판별 읽기 스코프(「본인만」·「소유 역할」)를
**쿼리 조건**으로 밀어넣습니다. 그 결과 같은 주소라도 **총 건수(`pagination.total`)가 열람자마다
다른 것이 정상**입니다.

상태 판정은 집계 테이블(`board_new`)에 복제하지 않고 원본을 `EXISTS` 로 봅니다. 그래서 다음은
**열람자와 무관하게** 목록에서 빠집니다 — 사람마다 행의 유무가 달라지면 같은 주소의 총 건수와
페이지 경계가 갈립니다.

| 상태 | 목록 노출 | 비고 |
| --- | --- | --- |
| 공개 글·댓글 | 보임 | — |
| 비밀글 (게시판 설정 `new_secret_visibility=title`) | 행은 보임 | 제목만, `content_preview` 는 빈 문자열 |
| 비밀글 (`new_secret_visibility=hidden`) | 안 보임 | 작성자 본인에게도 빠짐 |
| 블라인드 글·댓글 | 안 보임 | 관리자에게도 빠짐 |
| 삭제(휴지통) 글·댓글 | 안 보임 | 복구하면 다시 보임 |
| 부모 글이 빠진 댓글 | 안 보임 | 댓글 행은 부모 글 제목을 싣기 때문 |

열람자에 따라 달라지는 것은 「제목 보이기」 비밀글의 **본문 미리보기**뿐이고, 그 판정은
`SecretContentGate`·`PostContentGate` 한 곳을 씁니다.

---

## 사용자용

### GET /api/modules/sirsoft-board/boards/new
<!-- @generated:start:api.modules.sirsoft-board.boards.new.index -->
- **라우트명**: `api.modules.sirsoft-board.boards.new.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardNewController@index`
- **인증/권한**: `optional.sanctum` (비회원 허용)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| view | query | string | 아니오 | max 20 — `all`(기본) · `posts` · `comments` | 구분 필터. 규칙에 `in` 을 두지 않고 모르는 값은 `all` 로 떨어뜨립니다(공개 화면의 주소를 손으로 고친 방문자에게 422 를 보이지 않습니다). `posts` 는 원글과 답글을 모두 뜻합니다 |
| board | query | string | 아니오 | max 50 | 게시판 슬러그 필터. 존재·열람 가능 여부는 서비스가 판정하고, 열람 집합 밖이면 「결과 없음」으로 끝납니다(존재 여부를 응답으로 알려 주지 않습니다) |
| user | query | string(uuid) | 아니오 | uuid 형식 | 작성자 필터. 숫자 id 를 받지 않습니다 — 남의 활동을 순서대로 뒤지는 단서가 됩니다 |
| from | query | date | 아니오 | 날짜 형식 | 이 일시 이후(포함). 날짜만(`YYYY-MM-DD`) 보내면 보는 사람 시간대의 그날 0시부터 |
| to | query | date | 아니오 | 날짜 형식, `from` 이상 | 이 일시 이전(포함). 날짜만(`YYYY-MM-DD`) 보내면 보는 사람 시간대의 그날 끝까지 포함합니다 |
| page | query | integer | 아니오 | min 1 | 페이지 번호 |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 (기본 20) |

빈 문자열(`?board=`)은 검증 전에 `null` 로 정규화됩니다 — 화면이 필터를 비울 때 정상 조작이
422 가 되지 않게 하기 위한 처리입니다.

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/new?view=all&per_page=20 HTTP/1.1
Host: api.example.com
Accept: application/json
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data[].id | integer | `585` | 집계 행(`board_new`)의 ID. 관리자 목록의 선택 키이며 글·댓글의 ID 와 다릅니다 |
| data[].type | string | `comment` | 대상 종류 (`post` · `comment`) |
| data[].target_id | integer | `780` | 대상 글 또는 댓글의 ID. 삭제 요청의 `items[].id` 에 그대로 씁니다 |
| data[].board_slug | string | `sample-board` | 대상이 속한 게시판의 슬러그 |
| data[].board_name | string | `샘플 게시판` | 게시판의 현재 로케일 표시 이름(`getLocalizedName()`) |
| data[].post_id | integer | `868` | 링크가 가리키는 글의 ID (댓글 행이면 부모 글) |
| data[].title | string | `샘플 게시글` | 글 제목. 댓글 행은 **부모 글의 제목**입니다 |
| data[].url | string | `/board/sample-board/868` | 화면 링크 경로. 게시판이 사라지면 빈 문자열 |
| data[].is_secret | boolean | `false` | 비밀글 여부 (댓글 행은 부모 글의 비밀글 여부) |
| data[].is_reply | boolean | `false` | 답글 여부 (`parent_id` 가 있는 글). 댓글 행은 항상 `false` |
| data[].comment_count | integer\|null | `null` | 글 행의 댓글 수. 댓글 행은 `null` |
| data[].author.uuid | string\|null | `a35a70a2-8209-4941-8b8f-60c31977a7c1` | 작성자 회원 식별자. 비회원 작성이면 `null` |
| data[].author.name | string | `sample_user` | 작성자 표시 이름 (닉네임 → 이름 → 비회원 이름 순) |
| data[].author.is_guest | boolean | `false` | 비회원 작성 여부 |
| data[].author.email | string 또는 null | — | **관리자 주소(`admin/new`) 응답에만** 실립니다. 사용자용 주소에는 키가 없습니다 |
| data[].author.real_name | string | — | **관리자 주소 응답에만**, 회원 조회 권한이 있고 실명이 표시 이름과 다를 때만 실립니다 |
| data[].content_preview | string | `샘플 댓글입니다` | 본문 미리보기 (태그 제거 후 120자). 비밀글·블라인드로 가려지면 **빈 문자열** |
| data[].created_at | string | `2026-12-01 10:25:36` | 작성 일시 |
| data[].created_at_formatted | string | `2시간 전` | 게시판 모듈의 일시 표시 설정을 적용한 표시 문자열 |
| data[].is_new | boolean | `true` | 「새 글」 배지 여부 (게시판의 `new_display_hours`, 0 이면 항상 `false`) |
| pagination.current_page | integer | `1` | 현재 페이지 |
| pagination.per_page | integer | `20` | 페이지당 항목 수 |
| pagination.total | integer | `411` | 총 건수. **열람자의 권한 집합에 따라 달라집니다** |
| pagination.total_relation | string | `exact` | `exact` 면 정확한 수, `at_least` 면 상한에서 잘린 하한값 |
| pagination.last_page | integer\|null | `206` | 마지막 페이지. 상한에서 잘렸으면 `null`(화면이 「마지막으로」를 감춥니다) |
| pagination.has_more_pages | boolean | `true` | 다음 페이지 존재 여부 |
| pagination.from | integer 또는 null | `1` | 지금 페이지 첫 행의 순번. 행이 없으면 `null` |
| pagination.to | integer 또는 null | `20` | 지금 페이지 마지막 행의 순번. 행이 없으면 `null` |
| query.view | string | `all` | **적용된** 구분 값 (모르는 값이 무엇으로 떨어졌는지 화면이 알 수 있게 되돌려 줍니다) |
| query.board | string | `` | 적용된 게시판 슬러그 (없으면 빈 문자열) |
| query.user | string | `` | 적용된 작성자 uuid (해석되지 않으면 빈 문자열) |
| query.user_name | string 또는 null | `null` | 작성자 필터 대상 회원의 표시 이름(목록 행의 `author.name` 과 같은 규칙). 그 쪽에 행이 없어도 실립니다. 필터가 없거나 해석되지 않으면 `null` |
| query.per_page | integer | `20` | 적용된 페이지당 항목 수 |
| query.page | integer | `1` | 적용된 페이지 번호 |
| available_boards[].slug | string | `sample-board` | 이 열람자가 목록을 볼 수 있는 활성 게시판의 슬러그 (필터 선택칸용) |
| available_boards[].name | string | `샘플 게시판` | 그 게시판의 표시 이름 |
| feed_url | string 또는 null | `https://example.test/modules/sirsoft-board/rss.xml` | 통합 RSS 피드 주소. RSS 를 켠 게시판이 하나도 없으면 `null` 이고, 화면은 이 값이 있을 때만 피드 아이콘을 그린다 |
| abilities.can_manage | boolean | `false` | 「선택 삭제」 노출 여부 (`sirsoft-board.new.manage`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "새글 모음을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 585,
                "type": "comment",
                "target_id": 780,
                "board_slug": "sample-board",
                "board_name": "샘플 게시판",
                "post_id": 868,
                "title": "샘플 게시글",
                "url": "/board/sample-board/868",
                "is_secret": false,
                "is_reply": false,
                "comment_count": null,
                "author": {
                    "uuid": "a35a70a2-8209-4941-8b8f-60c31977a7c1",
                    "name": "sample_user",
                    "is_guest": false
                },
                "content_preview": "샘플 댓글입니다",
                "created_at": "2026-12-01 10:25:36",
                "created_at_formatted": "2시간 전",
                "is_new": true
            }
        ],
        "pagination": {
            "current_page": 1,
            "per_page": 20,
            "total": 411,
            "total_relation": "exact",
            "last_page": 21,
            "has_more_pages": true
        },
        "query": {
            "view": "all",
            "board": "",
            "user": "",
            "user_name": null,
            "per_page": 20,
            "page": 1
        },
        "available_boards": [
            {
                "slug": "sample-board",
                "name": "샘플 게시판"
            }
        ],
        "feed_url": null,
        "abilities": {
            "can_manage": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 422 | 검증 실패 | `user` 가 uuid 형식이 아님, `to` 가 `from` 보다 이전, `per_page` 가 1~100 밖 |
| 429 | 요청 과다 | 분당 600회 상한 초과 |
| 500 | 조회 실패 | 목록 조립 중 예외 (`board_new.fetch_failed`) |
<!-- @generated:end:api.modules.sirsoft-board.boards.new.index -->

### DELETE /api/modules/sirsoft-board/boards/new
<!-- @generated:start:api.modules.sirsoft-board.boards.new.destroy -->
- **라우트명**: `api.modules.sirsoft-board.boards.new.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardNewController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:admin,sirsoft-board.new.manage`

관리자 영역 진입 게이트(`admin` 미들웨어)는 **걸지 않습니다** — 이 호출은 사용자 화면에서
나가므로 그 게이트를 걸면 관리자가 사용자 화면에서 누른 버튼이 막힙니다. 권한 type 이 `admin`
인 것은 「관리 동작」이라는 뜻이고 호출 위치와는 다른 축입니다.

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| items | body | array | 예 | min 1, max 100 | 지울 대상 목록 |
| items[].type | body | string | 예 | `post` · `comment` | 대상 종류. 글과 댓글이 ID 를 각자 쓰므로 유형을 함께 받습니다 |
| items[].board | body | string | 예 | max 50 | 대상이 속한 게시판 슬러그 (게시판 단위 스코프 검사의 기준) |
| items[].id | body | integer | 예 | min 1 | 대상 글·댓글의 ID (목록의 `target_id`) |

`exists` 규칙을 두지 않습니다 — 목록이 살짝 낡아 이미 지워진 항목이 섞였다는 이유로 정상 항목까지
422 로 막지 않고, 건너뛰며 사유를 응답에 싣습니다(글 일괄 삭제 선례와 같은 설계).

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/boards/new HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json
Authorization: Bearer {YOUR_TOKEN}

{
    "items": [
        {"type": "post", "board": "sample-board", "id": 868},
        {"type": "comment", "board": "sample-board", "id": 780}
    ]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| affected_count | integer | `2` | 실제로 지운 건수 |
| affected_ids | array&lt;integer&gt; | `[868, 780]` | 지운 대상의 ID |
| skipped[].id | integer | `869` | 건너뛴 대상의 ID |
| skipped[].reason | string | `already_deleted` | 건너뛴 사유 (`not_found` · `already_deleted` · `error`) |
| skipped[].title | string | `샘플 게시글` | 건너뛴 대상의 제목·본문 머리 (화면이 사유별 건수와 함께 보여 줍니다) |

글을 지우면 기존 삭제 경로를 그대로 타므로 그 글의 댓글·첨부·자손 답글까지 한 트랜잭션으로
연쇄 소프트 삭제되고 훅·캐시 무효화가 발화합니다. 휴지통에서 복구할 수 있습니다.

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "선택한 항목을 삭제했습니다.",
    "data": {
        "affected_count": 2,
        "affected_ids": [868, 780],
        "skipped": []
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | 미인증 | 토큰 없음 |
| 403 | 권한·스코프 거부 | `sirsoft-board.new.manage` 없음, 또는 게시판 단위 관리 스코프 밖이 섞임 — 이 경우 **아무것도 지우지 않고 전량 거부**합니다 |
| 422 | 검증 실패 | `items` 비어 있음·100건 초과, `type` 이 `post`/`comment` 밖 |
| 500 | 삭제 실패 | 삭제 처리 중 예외 (`board_new.delete_failed`) |
<!-- @generated:end:api.modules.sirsoft-board.boards.new.destroy -->

---

## 관리자용

관리자 엔드포인트는 사용자용과 **같은 서비스**를 씁니다 — 목록 모양과 삭제 동작이 갈리면 같은
권한자가 화면에 따라 다른 결과를 봅니다. 다른 것은 권한 키와 관리자 영역 진입 게이트,
그리고 작성자 입력칸을 두는 필터 구성(사용자 화면은 작성자 이름 클릭만 허용)입니다.

교차 게시판 자원이라 게시판별 권한이 아니라 **모듈 레벨 권한**을 씁니다(스크랩 관리 선례와 같습니다).

### GET /api/modules/sirsoft-board/admin/new
<!-- @generated:start:api.modules.sirsoft-board.admin.new.index -->
- **라우트명**: `api.modules.sirsoft-board.admin.new.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardNewController@index`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-board.new.view`

**요청 파라미터**

사용자용 조회와 같습니다 (`view` · `board` · `user` · `from` · `to` · `page` · `per_page`) —
같은 `IndexBoardNewRequest` 를 씁니다.

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/new?view=posts&per_page=20 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

사용자용 조회와 같은 모양입니다. 열람자가 관리자이므로 `available_boards` 와
`pagination.total` 이 관리자가 읽을 수 있는 게시판 집합으로 넓어지고, `abilities.can_manage` 가
`sirsoft-board.new.manage` 보유 여부를 그대로 싣습니다.

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "새글 모음을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 584,
                "type": "post",
                "target_id": 868,
                "board_slug": "sample-board",
                "board_name": "샘플 게시판",
                "post_id": 868,
                "title": "샘플 게시글",
                "url": "/board/sample-board/868",
                "is_secret": false,
                "is_reply": false,
                "comment_count": 2,
                "author": {
                    "uuid": "a35a70a2-8209-4941-8b8f-60c31977a7c1",
                    "name": "sample_user",
                    "is_guest": false
                },
                "content_preview": "샘플 본문",
                "created_at": "2026-12-01 10:25:36",
                "created_at_formatted": "2시간 전",
                "is_new": true
            }
        ],
        "pagination": {
            "current_page": 1,
            "per_page": 20,
            "total": 588,
            "total_relation": "exact",
            "last_page": 30,
            "has_more_pages": true
        },
        "query": {
            "view": "posts",
            "board": "",
            "user": "",
            "user_name": null,
            "per_page": 20,
            "page": 1
        },
        "available_boards": [
            {
                "slug": "sample-board",
                "name": "샘플 게시판"
            }
        ],
        "abilities": {
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | 미인증 | 토큰 없음 |
| 403 | 권한 거부 | 관리자 영역 진입 불가, 또는 `sirsoft-board.new.view` 없음 |
| 422 | 검증 실패 | 사용자용 조회와 같음 |
| 500 | 조회 실패 | 목록 조립 중 예외 |
<!-- @generated:end:api.modules.sirsoft-board.admin.new.index -->

### DELETE /api/modules/sirsoft-board/admin/new/bulk
<!-- @generated:start:api.modules.sirsoft-board.admin.new.bulk-destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.new.bulk-destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardNewController@bulkDestroy`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-board.new.manage`

**요청 파라미터**

사용자용 삭제와 같습니다 (`items[].type` · `items[].board` · `items[].id`, 최대 100건) —
같은 `DestroyBoardNewRequest` 를 씁니다.

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/admin/new/bulk HTTP/1.1
Host: api.example.com
Accept: application/json
Content-Type: application/json
Authorization: Bearer {YOUR_TOKEN}

{
    "items": [
        {"type": "post", "board": "sample-board", "id": 868}
    ]
}
```

**응답 필드** (`data` 내부)

사용자용 삭제와 같습니다 (`affected_count` · `affected_ids` · `skipped[]`).

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "선택한 항목을 삭제했습니다.",
    "data": {
        "affected_count": 1,
        "affected_ids": [868],
        "skipped": [
            {
                "id": 869,
                "reason": "already_deleted",
                "title": "샘플 게시글"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | 미인증 | 토큰 없음 |
| 403 | 권한·스코프 거부 | 관리자 영역 진입 불가, `sirsoft-board.new.manage` 없음, 또는 게시판 단위 관리 스코프 밖이 섞임(전량 거부) |
| 422 | 검증 실패 | 사용자용 삭제와 같음 |
| 500 | 삭제 실패 | 삭제 처리 중 예외 |
<!-- @generated:end:api.modules.sirsoft-board.admin.new.bulk-destroy -->

---

## 확장점

| 훅 | 종류 | 시점 | 인자 |
| --- | --- | --- | --- |
| `sirsoft-board.post.before_new_list` | action | 목록 쿼리 직전 | `$context` (`filters` · `board_ids` · `viewer_id`) |
| `sirsoft-board.post.filter_new_list_result` | filter | 권한 필터 **뒤**, 응답 반환 직전 | `$result`, `$context` |
| `sirsoft-board.post.after_new_list` | action | 응답 반환 직전 | `$result`, `$context` |

쪽 나눔 상한 컨텍스트 이름은 `board.new` 입니다 — `core.pagination.filter_*` 로 조정할 때 이 키를
씁니다(검색 상한과 분리해, 한쪽을 조정할 때 다른 쪽이 끌려가지 않게 합니다).
