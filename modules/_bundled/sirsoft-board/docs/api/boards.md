# Boards API 레퍼런스

> **소유**: module `sirsoft-board` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Boards 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---

## 게시판 권한 분리·글 포함 복사 (1.3.4)

- **권한 키**: 「게시글 조회」가 목록 보기(`sirsoft-board.{slug}.posts.list`)와 글 읽기(`…posts.read`)로 나뉘고,
  답변글 작성(`…posts.write-reply`)·HTML 사용(`…posts.use-html`)이 더해졌다. 업그레이드는 기존 역할·범위를
  `posts.list ← posts.read`, `posts.write-reply ← posts.write`, `posts.use-html ← posts.write` 로 옮긴다.
- **목록 행 능력**: 관리자 목록(`GET admin/boards`)의 각 행 `abilities.can_copy_with_posts` — 글까지 복사할 수 있는지
  (`boards.create` + 원본 `boards.read` 범위 + 원본 `admin.posts.read` 전체 범위).
- **공개 게시판 응답**: `user_abilities.can_list`·`can_read`·`can_write_reply`·`can_use_html`.

### POST /api/modules/sirsoft-board/admin/boards — `copy_mode`

- 요청 필드 `copy_mode`: `settings`(기본, 설정만) | `with_posts`(설정과 글 데이터). 원본은 `copy_from_board_id` 로 준다.
- 원본이 액터의 `boards.read` 범위 밖이면 **403** `auth.scope_denied`. `with_posts` 인데 글 복사 권한이 없으면
  **403** `sirsoft-board::messages.boards.copy_with_posts_denied`.
- `with_posts` 는 복사본을 비활성으로 만들고 큐 작업(`CopyBoardPostsJob`)이 원글 묶음 50개씩 옮긴다. 끝나면 요청한
  활성 상태로 돌린다. 원본이 사라지거나 예외가 나면 복사본을 지우고 작업을 `failed` 로 남긴다.
- 큐에 작업을 넣지 못하면 복사본을 지우고 작업을 `failed`(`queue_error`)로 남긴다.
- **복사 중 잠금**: 복사로 채워지는 중인 게시판의 수정·삭제·사용 전환·복사와 글쓰기 양식 저장·썸네일 비우기는 **409** 다.
  일괄 적용과 관리자·스텝 일괄 지정은 그 게시판을 직접 고르면 **409** 이고, 「전체」·「그룹」 대상이면 사유 `copying` 으로 건너뛴다.
  그룹 저장(`board_ids` 로 넣기·빼기)과 그룹 삭제로 소속이 바뀌는 것도 **409** 다. 글 추가 항목 정의를 바꾸는 요청은 **404** 다.
- 큐가 sync 라 복사가 이 요청 안에서 돌다가 실패하면 응답은 201 이 아니라 **500**
  `sirsoft-board::messages.boards.copy_failed`(「{원본 이름}」 복사에 실패했습니다: {사유} …)이고 `errors.copy_failed` 에
  사유 코드(`source_deleted`·`stalled`·`copy_error`·`queue_error`)를 싣는다. 복사본 게시판은 이미 지워졌다. 지우지 못했으면
  문구가 `messages.boards.copy_failed_left_behind`(목록에서 직접 삭제하세요)로 바뀐다.
- 복사 폼 자료(`GET admin/boards/form-data?copy_id=`)의 `copy_source.used_categories` 는 원본의 글이 실제로 쓰는 분류 이름이다.
  새 게시판에서 뺀 분류의 글은 분류 없이 복사되므로 화면이 저장 전에 알린다.

### GET /api/modules/sirsoft-board/admin/boards/{board}/copy-summary

- 권한: `sirsoft-board.boards.create` (원본이 `boards.read` 범위 밖이면 403)
- 응답 `data`: `posts`·`roots`·`comments`·`attachments`·`attachments_size`·`attachments_size_formatted`·
  `queue_sync`(큐가 sync 면 true — 화면이 저장이 오래 걸릴 수 있으니 큐 작업자를 켜 두라는 안내를 띄운다)·`can_copy_with_posts`.

### 복사 작업 목록·실패 띠 닫기

- `GET admin/board-copy-jobs`·`POST admin/board-copy-jobs/{copyJob}/dismiss` 는 [board-copy-jobs.md](board-copy-jobs.md) 를 본다.

## 글 링크·첨부 설명·다운로드 수 (1.3.2)

게시판 설정 「링크 사용」·「파일 설명 사용」·「다운로드 횟수 표시」가 켜진 게시판에서 다음 값이 오갑니다. 설정 의미는
[settings.md](../settings.md) 「글 링크·첨부 표시」 절을 보세요.

- **글 상세**(`GET /boards/{slug}/posts/{id}`): `links` — `[{id, url, title, display_text, click_count}]`(`display_text` = 표시 이름, 비면 주소).
  게시판 링크가 꺼졌거나 본문을 볼 수 없는 요청(잠긴 비밀글·블라인드·삭제 글)이면 `[]` 입니다. 첨부 항목마다 `description`(설명 사용이 꺼지면 `null`)과
  `download_count`(표시가 꺼지면 `null`)가 실립니다. 글 응답의 `board` 에 `use_link`·`link_count`·`show_download_count`·`use_file_description` 이 실립니다.
  목록·최근 글·인기 글·스크랩·검색 결과에는 링크를 싣지 않습니다.
- **글 작성·수정**(`POST /boards/{slug}/posts`, `PUT …/posts/{id}`): `links` — `[{id?, url, title?}]`, 최대 개수는 게시판 `link_count`
  (수정이면 그 글에 저장된 개수와 큰 쪽). 주소는 `http`·`https` 만(스킴이 없으면 `https://` 를 붙임, 최대 2048자), 이름 최대 100자, 빈 주소 칸은 버립니다.
  보낸 목록이 저장된 링크를 대신합니다 — 같은 `id` 는 갱신(주소가 바뀌면 클릭 수 0), 빠진 기존 링크는 삭제, `id` 없는 항목은 추가.
  `links` 키를 보내지 않으면 저장된 링크를 그대로 둡니다. 링크가 꺼진 게시판이거나 「링크 입력」 권한이 없으면 보낸 `links` 는 오류 없이 무시합니다.
  `attachment_descriptions` — `{첨부 ID: 설명|null}`(설명 최대 255자). 그 글에 묶인 첨부만 바꾸고 다른 ID 는 건너뜁니다.
  파일 설명이 꺼졌거나 첨부 업로드 권한이 없으면 무시합니다. 업로드 요청에는 설명을 싣지 않습니다.
- **글쓰기 메타·수정 폼**: `form-meta` 의 `board.user_abilities.can_write_link`, 수정 폼(`form-data`)의 `links` — `[{id, url, title}]`.
- **다운로드 수**는 사용자 첨부 내려받기(`GET /boards/{slug}/attachment/{hash}`)가 200·304 로 끝날 때 오릅니다. 같은 사람의 반복은
  중복 방지 시간(기본 30분) 안에서 한 번만 셉니다. 봇·검색엔진용 화면 렌더 요청은 세지 않습니다.

### POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/links/{linkId}/click
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.links.click -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.links.click`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostLinkController@click`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| linkId | path | integer | 예 | — | 대상 link의 식별자 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/links/{linkId}/click HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| counted | boolean | `true` | 이번 요청이 클릭 수를 올렸는지 여부. 중복 방지 시간 안의 재클릭이거나 봇·검색엔진 렌더 요청이면 false |
| click_count | integer | `15` | 처리 후 그 링크의 클릭 수 (counted=false 면 지금 수 그대로) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "링크 클릭을 기록했습니다.",
    "data": {
        "counted": true,
        "click_count": 15
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명**

글 링크 클릭을 셉니다. 이동은 화면의 `<a href>` 가 하고 이 요청은 세기만 합니다 — 서버 리다이렉트 주소는 없습니다.

- 권한: 글 읽기(`sirsoft-board.{slug}.posts.read`, 비회원 가능 — 1.3.4 부터 목록 보기와 나뉜 「글 읽기」). 비밀번호로 연 비회원 비밀글은 비밀글 열람 토큰 헤더를 함께 보냅니다.
- 제한: 분당 120회. 같은 사람·같은 링크는 중복 방지 시간(`spam_security.link_download_dedupe_minutes`, 기본 30분) 안에서 한 번만 셉니다.
- 응답 `200`: `{ data: { counted: bool, click_count: int } }` — 중복이거나 봇·검색엔진 렌더 요청이면 `counted: false` 와 지금 수.
- `404`: 게시판이 없거나 꺼졌거나 링크 사용이 꺼졌을 때, 링크가 그 글 소속이 아닐 때. `403`: 읽기 범위 밖이거나 본문을 볼 수 없는 글(잠긴 비밀글·블라인드·삭제 글).

## 공개 게시판 정보 응답 모양 (1.3.2)

`GET /boards/{slug}` 와 글쓰기 메타(`GET /boards/{slug}/posts/form-meta`)의 `board` 는 화면이 쓰는 공개 키만 싣습니다 —
`id`·`name`·`slug`·`description`·`type`·`categories`·목록 설정(`per_page`·`per_page_mobile`·`order_by`·`order_direction`·`show_view_count`)·
비밀글·답변·댓글·신고·스크랩·반응 설정·글자 수 한계·첨부 설정(`use_file_upload`·`max_file_size`·`max_file_count`·`allowed_extensions`·
`show_download_count`·`use_file_description`)·`use_link`·`link_count`·`new_display_hours`·`posts_count`·`category_post_counts`·`user_abilities`(요청 시)·`abilities`.
1.3.2 에서 게시판 설정 소항목 7개가 더해졌습니다 — `content_tail`(현 언어 글자)·`use_list_view`·`reply_order`·`comment_lock_modify_count`·
`comment_lock_delete_count`·`use_signature`·`allow_post_template_choice`. IP 표시 설정(`use_ip_view`·`ip_view_mask_octets`·`ip_view_targets`)과
`use_search` 는 **싣지 않습니다** — 서버가 응답의 `ip_address`·검색 대상 목록을 이미 판정해 내리므로 화면이 읽을 일이 없습니다.

1.3.1 까지 실리던 관리용 키 `permissions`·`board_managers`·`board_steps`·`board_manager_ids`·`board_step_ids`·`blocked_keywords`·
`notify_author`·`notify_admin_on_post`·`active_reaction_types`·`is_active`·`display_order`·`add_to_menu`·`content_media_policy`·
`content_media_policy_fallback`·`created_at`·`updated_at` 는 더 싣지 않습니다. 이 키를 읽던 사용자 화면(제3자 템플릿)은 관리자 API 를 쓰세요.

## 조회수와 비밀글 검색 (1.3.2)

- 글 상세의 조회수는 본문을 볼 수 있을 때만 오릅니다 — 잠긴 비밀글·블라인드·삭제 글 안내는 세지 않고, 비밀번호 확인(`verify-password`)이
  성공하면 셉니다. 봇 요청은 세지 않습니다. 관리자 글 상세는 읽기 범위 검사를 지난 뒤에 셉니다.
- 목록 검색에서 비밀글은 제목으로만 걸립니다. 본문으로도 걸리는 것은 내가 쓴 비밀글, 그리고 게시판 전체 범위의 비밀글 열람 권한이나
  게시판 관리 권한이 있을 때입니다.
- 블라인드 글도 제목으로만 걸립니다(1.3.3). 본문으로도 걸리는 것은 내가 쓴 글과 게시판 관리자(`manager`)뿐이고, 비밀글 열람 권한은
  인정하지 않습니다. 마이페이지 「스크랩」·「내 반응」 검색도 같은 기준입니다.
- 관리자 글 목록(`GET /admin/board/{slug}/posts`)과 관리자 스크랩·반응 목록의 본문 검색도 그 관리자가 글 상세에서 볼 수 있는
  본문으로만 걸립니다(1.3.3). 비밀글은 전체 범위의 `admin.posts.read-secret` 또는 `admin.manage`, 블라인드·삭제된 글은
  `admin.manage` 가 그 게시판에 있어야 하고, 없으면 제목으로만 걸립니다. 답글 본문으로 원글을 찾는 검색도 같습니다.

## 게시판 설정 소항목이 글 응답에 더한 키 (1.3.2)

글 상세(`GET /boards/{slug}/posts/{id}`)에서 게시판 설정 소항목이 더한 키는 둘로 나뉩니다.

- **작성자 묶음**: `author.signature` — 글쓴이가 회원 항목에 적어 둔 서명(줄바꿈만 있는 평문). 네 조건을 **모두** 만족할 때만 실리고,
  하나라도 어긋나면 `null` 이 아니라 **키 자체를 싣지 않습니다** — ① 게시판 설정 「글쓴이 서명 보이기」가 켜짐 ② 회원 항목 `signature`
  가 켜짐(사이트 전체 설정이 상위입니다) ③ 회원 글(비회원 글에는 서명이 없습니다) ④ 본문을 볼 수 있는 요청(잠긴 비밀글·블라인드·삭제
  글이면 서명도 가립니다). 답변글 응답에도 같은 조건으로 실리지만 기본 템플릿은 답변글 모음에 서명을 그리지 않습니다.
- **게시판 묶음**(상세 응답의 `board` 직속): `comment_lock_modify_count`·`comment_lock_delete_count`(0 = 제한 없음 — 화면이 수정·삭제
  버튼을 감추고 안내를 그릴 조건)·`use_list_view`·`per_page`·`per_page_mobile`(아래 목록이 한 쪽 건수를 알아야 하므로 함께 싣습니다).
  나머지 소항목은 이 묶음에 싣지 않습니다 — 서명·IP·답변 순서·통합검색 제외는 서버가 응답 값을 이미 판정해 내리고, 하단 내용·양식 고르기는
  목록·글쓰기 응답이 각각 들고 있습니다.

`ip_address` 의 노출 판정은 글·답변글·댓글 세 응답 모두 같습니다 — 아래 각 응답 필드 표의 `ip_address` 행을 보세요.

---


### GET /api/modules/sirsoft-board/admin/boards
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.index -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |
| per_page | query | integer | 아니오 | min 1, max 999 | 페이지당 항목 수 (게시판은 운영자 등록 설정성 테이블 — 전체 목록 셀렉트 소비처의 전량 조회를 수용) |
| type | query | string | 아니오 | max 50 | 게시판 타입 슬러그 필터 (basic, gallery 등) |
| search | query | string | 아니오 | max 100 | 검색어 (게시판명/슬러그 부분 일치) |
| sort_by | query | string | 아니오 | `id`, `display_order`, `slug`, `type`, `is_active`, `posts_count`, `comments_count`, `created_at`, `updated_at` | 정렬 기준 컬럼 (닫힌 집합 — `name` 은 다국어 JSON 컬럼이라 정렬 대상에서 제외). 생략하면 표시 순서(`display_order` 오름차순, 같은 순서는 만든 순서·id) |
| sort_order | query | string | 아니오 | `asc`, `desc` | 정렬 방향 (대문자 `ASC`/`DESC` 로 보내도 검증 전 소문자로 정규화되어 수용) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/boards HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

> **목록은 경량 표현이다.** 관리자 게시판 목록 화면이 쓰는 행 필드는 `id`/`name`/`slug`/`type`/`is_active`/`categories`/`abilities`/`posts_count` 뿐이다. 종전에는 행마다 매니저·스텝 역할에 속한 **모든 사용자(uuid·이름·이메일)** 까지 함께 직렬화하면서 행 수만큼 역할 조회가 추가로 나갔다. 역할/사용자 정보는 게시판 수정 화면(단건 조회 `GET .../admin/boards/{slug}`)이 공급한다.

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (현재 로케일로 해석된 문자열) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명) |
| description | string | `` | 게시판 설명 (현재 로케일로 해석된 문자열) |
| posts_count | integer | `0` | 게시글 수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| is_active | boolean | `true` | 활성 여부 |
| display_order | integer | `0` | 표시 순서 (작을수록 앞, 0 은 미지정 — 만든 순서로 뒤따름) |
| categories | array | `[]` | 분류 목록 (배열) |
| is_owner | boolean | `false` | 현재 인증 사용자가 이 게시판의 소유자인지 여부 |
| created_at | string | `2026-08-06 16:18:25` | 생성 일시 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 12,
                "name": "API 문서 샘플 게시판",
                "slug": "apidoc-sample-board",
                "description": "",
                "posts_count": 0,
                "type": "basic",
                "is_active": true,
                "categories": [],
                "is_owner": false,
                "abilities": {
                    "can_create": true,
                    "can_update": true,
                    "can_delete": true
                }
            },
            "... (총 3건 중 1건 표시)"
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 20,
            "total": 3
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.read`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) — `sort_by` 가 허용 컬럼 목록 밖이거나, `sort_order` 가 `asc`/`desc` 가 아니거나, `per_page` 가 1~999 범위를 벗어난 경우 등 (`IndexBoardRequest` 검증) |

<!-- @generated:end -->

**설명** 관리자 화면의 게시판 관리 목록을 조회합니다. `auth:sanctum` + `sirsoft-board.boards.read` 권한이 필요하며, `IndexBoardRequest` 로 검증된 필터/정렬/페이징 파라미터만 서비스에 넘겨 전체 게시판을 페이지네이션합니다. 정렬 컬럼(`sort_by`)과 페이지 크기(`per_page` 1~999)는 닫힌 집합으로 제한되어 허용값 밖 요청은 422 로 거부됩니다. 각 항목은 `BoardCollection::withPermissions()` 로 감싸져 현재 관리자의 생성/수정/삭제 가능 여부(`abilities`)를 함께 반환합니다. 목록 단위 `data.abilities.can_reorder` 는 게시판 조회·수정 권한을 모두 범위 제한(본인만·소유역할) 없이 가졌을 때만 `true` 이며, 화면의 「순서 변경」 단추가 이 값을 본다. 정렬을 지정하지 않으면 관리자가 정한 표시 순서다.


### POST /api/modules/sirsoft-board/admin/boards
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.store -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | array | 예 | — | 대상의 이름/명칭 |
| slug | body | string | 예 | max 50 | URL 친화 식별자 (slug) |
| description | body | array | 아니오 | — | 설명 |
| content_tail | body | array | 아니오 | — | 게시판 하단 내용 (다국어 객체, 로캘별 500자 이하). 목록 맨 아래(쪽 번호 밑)에 표시되며 줄바꿈만 반영됩니다 |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| type | body | string | 예 | max 50 | 게시판 타입 슬러그 (basic, gallery, card 등 — 등록된 board_types 값 중 하나) |
| add_to_menu | body | boolean | 아니오 | — | 저장 시 이 게시판을 관리자 메뉴에 자동 등록할지 여부 (DB 컬럼 아님 — 메뉴 등록 처리에만 사용) |
| per_page | body | integer | 예 | min 5, max 100 | 페이지당 항목 수 |
| per_page_mobile | body | integer | 예 | min 5, max 100 | 모바일 화면에서 페이지당 표시할 게시글 수 |
| order_by | body | string | 예 | `created_at`, `view_count`, `title`, `author` | 정렬 기준 필드명 |
| order_field_key | body | string | 아니오 | max 50 | `order_by=field` 일 때 정렬 기준이 되는 글 추가 항목 키 (`order_by=field` 면 필수, 그 게시판의 정렬 가능 항목 중 하나). 다른 정렬 기준이면 서버가 null 로 비웁니다 |
| order_direction | body | string | 예 | `ASC`, `DESC` | 게시글 목록 정렬 방향 (ASC 오름차순 / DESC 내림차순) |
| categories | body | array | 아니오 | max 50 | 게시글 분류(카테고리) 이름 목록 (최대 50개, 빈/공백 이름 불가) |
| show_view_count | body | boolean | 예 | — | 게시글 목록/상세에 조회수를 노출할지 여부 |
| secret_mode | body | string | 예 | `disabled`, `enabled`, `always` | 비밀글 설정 (disabled 사용 안 함 / enabled 작성자 선택 가능 / always 전 글 비밀글 강제) |
| use_comment | body | boolean | 예 | — | 댓글 기능 사용 여부 |
| use_reply | body | boolean | 예 | — | 게시글 답변(원글에 대한 답글) 기능 사용 여부 |
| use_report | body | boolean | 예 | — | 게시글/댓글 신고 기능 사용 여부 |
| use_scrap | body | boolean | 아니오 | — | 게시글 스크랩(북마크) 기능 사용 여부 |
| use_reaction | body | boolean | 예 | — | 게시글 반응(추천/비추천) 기능 사용 여부 |
| use_comment_reaction | body | boolean | 아니오 | `true` | 댓글 반응 사용 여부. `use_reaction` 의 하위 토글이라 상위가 꺼져 있으면 함께 꺼집니다. |
| active_reaction_types | body | array | 아니오 | — | 이 게시판에서 켠 반응 유형 code 목록 (문자열 배열, 예: `["like","dislike"]`) |
| comment_order | body | string | 예 | `ASC`, `DESC` | 댓글 정렬 순서 (ASC 오름차순 / DESC 내림차순) |
| new_display_hours | body | integer | 아니오 | min 0, max 720 | 신규(NEW) 표시를 유지할 기간 (시간 단위, 최대 720시간=30일). `0` 은 NEW 배지를 표시하지 않음 — 아카이브형 게시판이 쓰는 정상 값이며 시더가 실제로 넣는다 |
| min_title_length | body | integer | 아니오 | min 0, max 200 | 게시글 제목 최소 글자 수 |
| max_title_length | body | integer | 아니오 | min 1, max 1000 | 게시글 제목 최대 글자 수 |
| min_content_length | body | integer | 아니오 | min 0, max 10000 | 게시글 본문 최소 글자 수 |
| max_content_length | body | integer | 아니오 | min 1, max 100000 | 게시글 본문 최대 글자 수 |
| min_comment_length | body | integer | 아니오 | min 0, max 1000 | 댓글 최소 글자 수 |
| max_comment_length | body | integer | 아니오 | min 1, max 10000 | 댓글 최대 글자 수 |
| use_file_upload | body | boolean | 예 | — | 파일 첨부 기능 사용 여부 (true일 때 allowed_extensions 최소 1개 필수) |
| max_file_size | body | integer | 아니오 | min 1, max 200 | 첨부파일 1개당 최대 크기 (MB 단위) |
| max_file_count | body | integer | 아니오 | min 1, max 20 | 게시글 1건당 첨부할 수 있는 최대 파일 개수 |
| allowed_extensions | body | array | 조건부 | min 1 | 업로드 허용 확장자 목록 (예: jpg, png, pdf). `use_file_upload=true` 일 때만 필수이며 최소 1개가 있어야 한다. `use_file_upload=false` 이면 검증에서 제외되어 빈 배열·`null` 도 허용된다 |
| show_download_count | body | boolean | 아니오 | — | 글 보기에 첨부 파일 다운로드 횟수를 표시할지 여부 |
| use_file_description | body | boolean | 아니오 | — | 첨부 파일마다 설명을 입력할 수 있게 할지 여부 |
| use_link | body | boolean | 아니오 | — | 글쓰기에 링크 입력 칸을 둘지 여부. 꺼도 `link_count` 값은 저장되어 다시 켤 때 그대로 쓰입니다 |
| link_count | body | integer | 아니오 | min 1, max 5 | 글 하나에 넣을 수 있는 링크 수 (기본 2) |
| board_manager_ids | body | array | 예 | min 1 | board manager 식별자 배열 |
| board_step_ids | body | array | 아니오 | — | board step 식별자 배열 |
| permissions | body | array | 아니오 | — | 게시판별 세부 권한 매트릭스 (권한 키별 mode/roles — 미지정 시 Service가 Manager/Step 역할을 주입) |
| max_reply_depth | body | integer | 아니오 | min 1, max 10 | 답변글 최대 중첩 깊이 |
| reply_delete_policy | body | string | 예 | `block`, `cascade` | 답글 달린 글의 삭제 정책 (block 답글이 살아 있으면 원글 삭제 차단 / cascade 원글 삭제 시 답글도 함께 소프트 삭제). 미전송 시 검증 전 기본값 `cascade` 로 채워지며, 허용값 밖이면 422 |
| secret_reply_visibility | body | string | 아니오 | `thread_path`, `descendants_only`, `per_post` | 비밀 답변 열람 범위 (thread_path 원글을 볼 수 있는 사람은 하위 답변을, 답변 작성자는 자기 답변의 원글까지 / descendants_only 하위만 / per_post 답변마다 따로). 생략하면 환경설정 기본값(`basic_defaults.secret_reply_visibility`, 그것도 없으면 `thread_path`)을 씁니다 |
| new_secret_visibility | body | string | 아니오 | — | 새글 모음에서 비밀글 표시 방식 (`title` 제목 보이기 — 자물쇠·제목만 보이고 본문 미리보기는 가림 / `hidden` 목록에서 제외 — 작성자 본인에게도 행을 뺌) |
| use_rss | body | boolean | 아니오 | — | 게시판 RSS 피드 사용 여부. 비회원이 읽을 수 없는 게시판은 켜도 피드가 열리지 않습니다 |
| rss_include_content | body | boolean | 아니오 | — | RSS 항목에 본문을 실을지 여부 (끄면 제목과 링크만) |
| rss_item_count | body | integer | 아니오 | min 1, max 100 | 게시판 RSS 피드에 싣는 항목 수 (1~100, 기본 30) |
| rss_content_length | body | integer | 아니오 | min 0, max 5000 | RSS 항목에 싣는 본문 길이(글자 수). 0 이면 전문 (기본 1000) |
| max_comment_depth | body | integer | 아니오 | min 0, max 10 | 대댓글 최대 중첩 깊이 |
| notify_admin_on_post | body | boolean | 예 | — | 게시글 등록 시 관리자에게 이메일 알림 발송 여부 |
| notify_author | body | boolean | 예 | — | 댓글·대댓글·답변글·관리자 처리 발생 시 작성자에게 이메일 알림 발송 여부 |
| blocked_keywords | body | array | 아니오 | — | 게시글/댓글 작성 시 차단할 금지어 목록 (각 항목 최대 100자, 쉼표 구분 문자열도 허용) |
| content_media_policy | body | array | 아니오 | — | 본문 미디어(이미지·동영상·오디오) 정책. 비우거나 `use_custom` 이 꺼져 있으면 null 로 저장되어 그 게시판의 첨부 정책을 따릅니다 |
| content_media_policy.use_custom | body | boolean | 아니오 | — | 「직접 정하기」 스위치. 꺼져 있으면 정책 값 전체가 null(첨부 정책을 따름)로 저장됩니다 |
| content_media_policy.max_per_document | body | integer | 아니오 | min 1, max 200 | 글 한 편 본문에 넣을 수 있는 미디어 최대 개수 (첨부 개수와 따로 셈, 기본 30) |
| content_media_policy.image | body | array | 아니오 | — | 이미지 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}` |
| content_media_policy.image.enabled | body | boolean | 아니오 | — | 사용 여부 |
| content_media_policy.image.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 이미지 파일 하나의 최대 크기 (MB, 1~2048) |
| content_media_policy.image.extensions | body | array | 아니오 | — | 이미지 업로드 허용 확장자 목록 (코어가 정한 이미지 후보 확장자 안에서만 허용) |
| content_media_policy.video | body | array | 아니오 | — | 동영상 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}` |
| content_media_policy.video.enabled | body | boolean | 아니오 | — | 사용 여부 |
| content_media_policy.video.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 동영상 파일 하나의 최대 크기 (MB, 1~2048) |
| content_media_policy.video.extensions | body | array | 아니오 | — | 동영상 업로드 허용 확장자 목록 (코어가 정한 동영상 후보 확장자 안에서만 허용) |
| content_media_policy.audio | body | array | 아니오 | — | 오디오 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}` |
| content_media_policy.audio.enabled | body | boolean | 아니오 | — | 사용 여부 |
| content_media_policy.audio.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 오디오 파일 하나의 최대 크기 (MB, 1~2048) |
| content_media_policy.audio.extensions | body | array | 아니오 | — | 오디오 업로드 허용 확장자 목록 (코어가 정한 오디오 후보 확장자 안에서만 허용) |
| display_name_setting | body | array | 아니오 | — | 작성자 표시 이름 설정 `{mode, kind}` — 이 게시판의 글·댓글에서 회원 작성자를 어떤 이름으로 보일지 정합니다 |
| display_name_setting.mode | body | string | 아니오 | — | 표시 이름 방식 (`inherit` 사이트 기본값 따름 / `fixed` 특정 종류 고정 / `member` 회원이 고른 값) |
| display_name_setting.kind | body | string | 아니오 | max 100 | 고정할 표시 이름 종류 키. `mode=fixed` 일 때 필수이며 등록된 표시 이름 종류여야 합니다 |
| guest_author_fields | body | array | 아니오 | — | 비회원 작성자 항목별 사용·필수 맵 (`{항목 키: {post: {enabled, required}, comment: {enabled, required}}}`). 이름과 비밀번호는 항상 받습니다 |
| comment_lock_modify_count | body | integer | 아니오 | min 0, max 1000 | 댓글이 이 수 이상 달린 글은 작성자가 수정할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다 |
| comment_lock_delete_count | body | integer | 아니오 | min 0, max 1000 | 댓글이 이 수 이상 달린 글은 작성자가 삭제할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다 |
| reply_order | body | string | 아니오 | — | 같은 원글에 달린 형제 답변글의 순서 (`oldest` 오래된 답변 먼저 — 기본 / `newest` 최근 답변이 원글 바로 아래) |
| use_list_view | body | boolean | 아니오 | — | 글 보기 아래에 같은 게시판 목록을 한 쪽 건수만큼 표시할지 여부 |
| use_signature | body | boolean | 아니오 | — | 회원 글 본문 아래에 작성자 서명을 표시할지 여부 (회원 항목에서 서명을 끈 사이트에서는 표시되지 않음) |
| use_ip_view | body | boolean | 아니오 | — | 글쓴이 IP 를 일반 사용자에게도 가려서 표시할지 여부. 끄면 관리 권한자에게만 보입니다 |
| ip_view_mask_octets | body | integer | 아니오 | min 1, max 3 | 일반 사용자에게 보일 IP 에서 뒤부터 가릴 자리 수 (1~3, 기본 2 — 예: `203.0.*.*`) |
| ip_view_targets | body | array | 아니오 | — | IP 를 보여 줄 자리 목록 (`post` 글 / `reply` 답변글 / `comment` 댓글, 중복 불가). null 이면 셋 다 켠 것으로 봅니다 |
| use_search | body | boolean | 아니오 | — | 사이트 통합검색 대상에 포함할지 여부 (기본 true). 끄면 통합검색 결과와 게시판 선택 목록에서 빠지며 게시판 안 검색은 그대로 동작합니다 |
| show_relocation_history | body | boolean | 아니오 | — | 옮겨지거나 복사된 글의 글 보기에 이동·복사 기록(어디서·언제·누가)을 방문자에게도 표시할지 여부. 꺼도 게시판 관리 권한자에게는 보입니다 |
| allow_post_template_choice | body | boolean | 아니오 | — | 회원 글쓰기에서 글 양식을 고를 수 있게 할지 여부. 꺼도 기본 양식은 적용되며 운영자는 항상 고를 수 있습니다 |
| copy_from_board_id | body | integer | 아니오 | — | copy from board 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.board.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/boards HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "slug": "example-key",
    "description": [
        "예시 내용입니다."
    ],
    "is_active": true,
    "type": "예시값",
    "add_to_menu": true,
    "per_page": 1,
    "per_page_mobile": 1,
    "order_by": "created_at",
    "order_direction": "ASC",
    "categories": [
        "예시값"
    ],
    "show_view_count": true,
    "secret_mode": "disabled",
    "use_comment": true,
    "use_reply": true,
    "use_report": true,
    "comment_order": "ASC",
    "new_display_hours": 1,
    "min_title_length": 1,
    "max_title_length": 1,
    "min_content_length": 1,
    "max_content_length": 1,
    "min_comment_length": 1,
    "max_comment_length": 1,
    "use_file_upload": true,
    "max_file_size": 1,
    "max_file_count": 1,
    "allowed_extensions": [
        "예시값"
    ],
    "board_manager_ids": [
        "예시값"
    ],
    "board_step_ids": [
        "예시값"
    ],
    "permissions": [
        "예시값"
    ],
    "max_reply_depth": 1,
    "reply_delete_policy": "cascade",
    "max_comment_depth": 1,
    "notify_admin_on_post": true,
    "notify_author": true,
    "blocked_keywords": [
        "예시값"
    ],
    "allow_post_template_choice": true,
    "comment_lock_delete_count": 1,
    "comment_lock_modify_count": 1,
    "content_media_policy": [
        "예시 내용입니다."
    ],
    "content_tail": [
        "예시 내용입니다."
    ],
    "copy_from_board_id": 1,
    "display_name_setting": [
        "예시 이름"
    ],
    "guest_author_fields": [
        "예시값"
    ],
    "ip_view_mask_octets": 1,
    "ip_view_targets": [
        "예시값"
    ],
    "link_count": 1,
    "new_secret_visibility": "예시값",
    "order_field_key": "예시값",
    "reply_order": "예시값",
    "rss_content_length": 1,
    "rss_include_content": true,
    "rss_item_count": 1,
    "show_download_count": true,
    "show_relocation_history": true,
    "use_file_description": true,
    "use_ip_view": true,
    "use_link": true,
    "use_list_view": true,
    "use_rss": true,
    "use_search": true,
    "use_signature": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 게시판 = `BoardResource`, 상세 조회(`GET /admin/boards/{board}`)와 동일 스키마)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명 — 생성 후 변경 불가) |
| is_active | boolean | `true` | active 여부 |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| description | string | `` | 게시판 설명 (다국어 JSON) |
| per_page | integer | `20` | 페이지당 게시글 수 (PC) |
| per_page_mobile | integer | `15` | 페이지당 게시글 수 (Mobile) |
| order_by | string | `created_at` | 정렬 기준 (created_at, view_count, title, author) |
| order_direction | string | `DESC` | 정렬 방향 (ASC, DESC) |
| categories | array | `[]` | 분류 목록 (배열) |
| show_view_count | boolean | `true` | 조회수 노출 |
| secret_mode | string | `disabled` | 비밀글 설정 (disabled: 사용안함, enabled: 사용함, always: 고정) |
| use_comment | boolean | `true` | 댓글 기능 사용 |
| use_reply | boolean | `true` | 게시글 답변 기능 사용 (댓글에 대한 답글 아님) |
| max_reply_depth | integer | `5` | 답변글 최대 깊이 |
| reply_delete_policy | string | `cascade` | 답글 달린 글의 삭제 정책 (block: 답글이 살아 있으면 원글 삭제 차단, cascade: 원글 삭제 시 답글도 함께 소프트 삭제) |
| use_report | boolean | `true` | 게시글/댓글 신고 기능 사용 |
| comment_order | string | `ASC` | 댓글 정렬 순서 (ASC: 오름차순, DESC: 내림차순) |
| max_comment_depth | integer | `10` | 대댓글 최대 깊이 |
| min_title_length | integer | `2` | 최소 제목 글자 수 |
| max_title_length | integer | `200` | 최대 제목 글자 수 |
| min_content_length | integer | `10` | 최소 게시글 글자 수 |
| max_content_length | integer | `10000` | 최대 게시글 글자 수 |
| min_comment_length | integer | `2` | 최소 댓글 글자 수 |
| max_comment_length | integer | `1000` | 최대 댓글 글자 수 |
| blocked_keywords | array | `[]` | 금지어 목록 (배열) |
| use_file_upload | boolean | `true` | 파일 업로드 사용 |
| max_file_size | integer | `10` | 최대 파일 크기 (MB) |
| max_file_count | integer | `5` | 게시글 1건당 최대 첨부 개수 |
| allowed_extensions | array | `["jpg","png","pdf"]` | 허용 확장자 배열 |
| add_to_menu | null | `null` | 관리자 메뉴 등록 여부 (폼 요청에서만 채워지는 토글 초기값 — 조회 응답에서는 항상 null) |
| new_display_hours | integer | `24` | 신규 게시글 표시 기간 (시간 단위) |
| board_managers | array | `[]` | 게시판 관리자로 지정된 사용자 목록 (uuid/name/email — 역할 기반 파생) |
| board_steps | array | `[]` | 게시판 승인/처리 담당자(스텝) 사용자 목록 (uuid/name/email — 역할 기반 파생) |
| board_manager_ids | array | `[]` | board manager 식별자(uuid) 배열 |
| board_step_ids | array | `[]` | board step 식별자(uuid) 배열 |
| notify_author | boolean | `true` | 작성자 이메일 알림 (댓글, 대댓글, 답변글, 관리자 처리 시) |
| notify_admin_on_post | boolean | `true` | 관리자 이메일 알림 (게시글 등록 시) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| updated_at | string | `2026-07-07 09:34:50` | 최종 수정 일시 |
| permissions | object \| null | `null` | 게시판별 권한 매트릭스 (`include_permissions` 요청 시에만 채워지며, 미포함 시 null) |
| category_post_counts | null | `null` | 분류별 게시글 개수 맵 (요청 시 조건부로만 채워지며, 미포함 시 null) |
| posts_count | integer | `0` | 게시글 수 (집계 — 생성 직후 0) |
| user_abilities | null | `null` | 현재 사용자의 게시판별 세부 권한 맵 (`include_user_abilities` 요청 시에만 채워지며 미포함 시 null) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "게시판이 생성되었습니다.",
    "data": {
        "id": 12,
        "name": "API 문서 샘플 게시판",
        "slug": "apidoc-sample-board",
        "is_active": true,
        "type": "basic",
        "description": "",
        "per_page": 20,
        "per_page_mobile": 15,
        "order_by": "created_at",
        "order_direction": "DESC",
        "categories": [],
        "show_view_count": true,
        "secret_mode": "disabled",
        "use_comment": true,
        "use_reply": true,
        "max_reply_depth": 5,
        "reply_delete_policy": "cascade",
        "use_report": true,
        "comment_order": "ASC",
        "max_comment_depth": 10,
        "min_title_length": 2,
        "max_title_length": 200,
        "min_content_length": 10,
        "max_content_length": 10000,
        "min_comment_length": 2,
        "max_comment_length": 1000,
        "blocked_keywords": [],
        "use_file_upload": true,
        "max_file_size": 10,
        "max_file_count": 5,
        "allowed_extensions": [
            "jpg",
            "png",
            "pdf"
        ],
        "add_to_menu": null,
        "new_display_hours": 24,
        "board_managers": [],
        "board_steps": [],
        "board_manager_ids": [],
        "board_step_ids": [],
        "notify_author": true,
        "notify_admin_on_post": true,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 10:41:34",
        "permissions": null,
        "category_post_counts": null,
        "posts_count": 0,
        "user_abilities": null,
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.create`)이 없는 경우 |
| 403 | Forbidden | 권한 부여 상한 위반 (`본인이 보유하지 않았거나 더 넓은 범위의 권한은 부여할 수 없습니다.`) — 설정 기본값(기본 ACL)에 없는 역할을 `permissions` 로 더 얹거나, 새 게시판의 기본 ACL 로 게시판 권한을 받지 못하는 액터가 `board_manager_ids` 에 본인 말고 다른 회원을 넣거나 `board_step_ids` 를 지정한 경우(관리자 명단이 생성자 본인 한 명뿐이면 허용 — 새로 만드는 게시판의 관리자가 되는 것은 상승이 아니다). 게시판·역할·권한은 하나도 만들어지지 않는다 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 게시판 전용 테이블 생성 실패 등 생성 처리 중 예외 (`게시판 생성에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 새 게시판을 생성합니다. `auth:sanctum` + `sirsoft-board.boards.create` 권한이 필요하며, `StoreBoardRequest` 로 검증된 이름/슬러그/타입/권한/제한값 등을 받아 게시판과 전용 데이터를 초기화합니다. 슬러그는 게시글 테이블명·권한 키·URL의 기준이 되므로 생성 후 변경할 수 없다는 점에 주의하고, 성공 시 생성된 게시판 리소스를 201로 반환합니다.


### POST /api/modules/sirsoft-board/admin/boards/bulk-members
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.bulk-members -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.bulk-members`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@bulkMembers`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| apply_all | body | boolean | 예 | — | `true` 면 전체 게시판, `false` 면 `board_ids` 의 게시판만 |
| board_ids | body | array\<integer\> | `apply_all=false` 일 때 예 | min 1, 존재하는 게시판 ID | 대상 게시판 (`apply_all=true` 면 무시) |
| user_uuids | body | array\<string\> | 예 | min 1, max 100, 존재하는 회원 UUID | 지정하거나 뺄 회원 |
| member_type | body | string | 예 | `manager`, `step` | 게시판 관리자 또는 스텝 |
| mode | body | string | 예 | `add`, `remove` | 추가 또는 제거 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.board.bulk_members_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/boards/bulk-members HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "apply_all": false,
    "board_ids": [3, 5],
    "user_uuids": ["b89e33f8-0000-0000-0000-000000000001"],
    "member_type": "manager",
    "mode": "add"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| updated_count | integer | `2` | 명단이 실제로 바뀐 게시판 수 |
| skipped_count | integer | `1` | 건너뛴 게시판 수 |
| unchanged_count | integer | `3` | 바꿀 것이 없던 게시판 수(「제거」 인데 그 회원이 없거나 「추가」 인데 이미 있는 게시판) — 변경·제외·변화 없음의 합이 대상 게시판 수 |
| skipped | array | `[{"board_id":5,"reason":"last_manager","board_name":"자유게시판"}]` | 건너뛴 게시판과 사유 — `scope`(권한 범위 밖 게시판), `last_manager`(제거하면 관리자가 0명이 되는 게시판), `not_grantable`(`apply_all=true` 일 때 액터가 그 게시판 역할을 줄 수 없는 게시판 — 권한 부여 상한 위반을 그 게시판만 건너뛴다. 고른 게시판(`apply_all=false`)은 종전처럼 403 이고 모두 되돌린다), `role_missing`(게시판의 관리자·스텝 역할 행이 없어 명단을 바꿀 수 없는 게시판 — 데이터 손상). `board_name` 은 요청 언어의 게시판 이름(범위 밖 게시판은 화면 선택지에 없어 이름을 함께 싣는다) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판 2개의 명단을 변경했습니다. (제외 1개, 변화 없음 3개)",
    "data": {
        "updated_count": 2,
        "skipped_count": 1,
        "unchanged_count": 3,
        "skipped": [
            { "board_id": 5, "reason": "last_manager", "board_name": "자유게시판" }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없거나, 요청자가 가지지 않은 권한을 부여하게 되는 경우 (`exceptions.cannot_grant_unheld_permission`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 일괄 처리 중 예외 발생 (`sirsoft-board::messages.boards.bulk_members_failed`) |

<!-- @generated:end -->

**설명**

게시판 환경설정 「게시판 설정」 탭의 「관리자·스텝 일괄 지정」. 한 회원(또는 여러 회원)을 전체 또는 고른 게시판들의 관리자·스텝으로 한 번에 지정하거나 뺀다. 게시판 폼에서 관리자·스텝을 저장할 때와 같은 경로(게시판별 역할 동기화)를 쓰므로 회원의 게시판 역할·권한 캐시가 같은 방식으로 갱신된다. 권한 범위 밖 게시판과, 관리자를 빼면 0명이 되는 게시판은 건너뛰고 `skipped` 에 사유를 돌려준다(게시판 폼의 「관리자 최소 1명」 규칙과 같다). 바꿀 것이 없던 게시판은 `unchanged_count` 로 따로 세어 화면 결과 줄에 「변화 없음 N개」 로 보인다. 한 트랜잭션으로 처리하며 앞뒤로 `sirsoft-board.board.before_bulk_members`·`sirsoft-board.board.after_bulk_members` 가 발화한다. 제외가 있어도 응답은 200 이다.


### PUT /api/modules/sirsoft-board/admin/boards/order
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.order -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.order`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update` (범위 제한 없는 수정 권한 — 서비스가 추가 판정)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| board_ids | body | array\<integer\> | 예 | min 1, 중복 없음, **현재 전체 게시판 id 집합과 같아야 함**(활성·비활성 전부) | 새 표시 순서대로 나열한 게시판 id |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.board.reorder_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-board/admin/boards/order HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "board_ids": [5, 4, 8, 6, 7]
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| boards | array | `[{"id":4,"display_order":2},{"id":5,"display_order":1}]` | 저장된 표시 순서(게시판 id 오름차순). 받은 순서대로 1..N 으로 다시 매긴다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판 순서를 저장했습니다.",
    "data": {
        "boards": [
            { "id": 4, "display_order": 2 },
            { "id": 5, "display_order": 1 },
            { "id": 6, "display_order": 4 },
            { "id": 7, "display_order": 5 },
            { "id": 8, "display_order": 3 }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없거나, 그 권한의 범위가 「본인만」·「소유역할」로 제한된 경우 (`auth.scope_denied`) |
| 422 | Unprocessable Entity | 목록이 비었거나 중복·정수 아님, 또는 현재 게시판 집합과 다른 경우 — 그 사이 다른 관리자가 게시판을 만들거나 지웠으면 `errors.board_ids` 에 「게시판 목록이 바뀌었습니다. 순서 변경 창을 닫고 다시 열어 주세요.」 (`sirsoft-board::validation.boards.reorder_stale`) |
| 500 | Internal Server Error | 저장 중 예외 발생 (`sirsoft-board::messages.boards.reorder_failed`) |

<!-- @generated:end -->

**설명**

관리자 게시판 목록의 「순서 변경」. 사용자 메뉴(`boards/board-menu`)·게시판 목록 화면(`boards`)·관리자 게시판 목록 기본 정렬·통합검색 게시판 선택칸이 이 순서를 따른다(인기 게시판·최근글·인기글·사이트맵은 자체 기준). 전체 게시판 id 목록을 받아 한 번의 UPDATE 로 1..N 을 매기고 게시판 캐시(메뉴·목록·인기 게시판)를 비운다. 앞뒤로 `sirsoft-board.board.before_reorder`·`sirsoft-board.board.after_reorder`(커밋 뒤)가 발화하고, 활동 로그 `board.reorder` 한 건이 남는다. 검증 규칙은 `sirsoft-board.board.reorder_validation_rules` 필터로 늘릴 수 있다. 새로 만들거나 복사한 게시판은 맨 끝(현재 최댓값 + 1)에 붙는다.

### GET /api/modules/sirsoft-board/admin/boards/form-data
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.form-data -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.form-data`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@getFormData`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/boards/form-data HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| per_page | integer | `20` | 페이지당 게시글 수 (PC) |
| per_page_mobile | integer | `15` | 페이지당 게시글 수 (Mobile) |
| order_by | string | `created_at` | 정렬 기준 (created_at, view_count, title, author) |
| order_direction | string | `DESC` | 정렬 방향 (ASC, DESC) |
| secret_mode | string | `disabled` | 비밀글 설정 (disabled: 사용안함, enabled: 사용함, always: 고정) |
| use_comment | boolean | `true` | 댓글 기능 사용 |
| use_reply | boolean | `true` | 게시글 답변 기능 사용 (댓글에 대한 답글 아님) |
| max_reply_depth | integer | `5` | 답변글 최대 깊이 (1~10) |
| reply_delete_policy | string | `cascade` | 답글 달린 글의 삭제 정책 기본값 (block: 답글이 살아 있으면 원글 삭제 차단, cascade: 원글 삭제 시 답글도 함께 소프트 삭제) |
| secret_reply_visibility | string | `{MASKED}` | 비밀 답변 열람 범위 (thread_path 원글을 볼 수 있는 사람은 하위 답변을, 답변 작성자는 자기 답변의 원글까지 / descendants_only 하위만 / per_post 답변마다 따로). 생성 모드에서는 환경설정 기본값이 채워짐 |
| max_comment_depth | integer | `10` | 대댓글 최대 깊이 (1~10) |
| comment_order | string | `ASC` | 댓글 정렬 순서 (ASC: 오름차순, DESC: 내림차순) |
| show_view_count | boolean | `true` | 조회수 노출 |
| use_report | boolean | `false` | 게시글/댓글 신고 기능 사용 |
| use_scrap | boolean | `true` | 게시글 스크랩(북마크) 기능 사용 여부 |
| use_reaction | boolean | `true` | 게시글 반응(추천/비추천) 기능 사용 |
| use_comment_reaction | boolean | `true` | 댓글 반응 사용. `use_reaction` 이 꺼져 있으면 값과 무관하게 댓글 반응은 동작하지 않음 |
| min_title_length | integer | `2` | 최소 제목 글자 수 |
| max_title_length | integer | `200` | 최대 제목 글자 수 |
| min_content_length | integer | `2` | 최소 게시글 글자 수 |
| max_content_length | integer | `10000` | 최대 게시글 글자 수 |
| min_comment_length | integer | `2` | 최소 댓글 글자 수 |
| max_comment_length | integer | `1000` | 최대 댓글 글자 수 |
| use_file_upload | boolean | `false` | 파일 업로드 사용 |
| max_file_size | integer | `10` | 최대 파일 크기 (MB) |
| max_file_count | integer | `5` | max file 개수 (집계) |
| show_download_count | boolean | `false` | 글 보기에 첨부 파일 다운로드 횟수를 표시할지 여부 |
| use_file_description | boolean | `false` | 첨부 파일마다 설명을 입력할 수 있게 할지 여부 |
| use_link | boolean | `false` | 글쓰기에 링크 입력 칸을 둘지 여부 |
| link_count | integer | `2` | link 개수 (집계) |
| content_media_policy | null | `null` | 본문 미디어 정책. null 이면 첨부 정책을 따르고, 값이 있으면 `use_custom: true` 와 종류별(image·video·audio) 정책·`max_per_document` 를 싣습니다 |
| notify_admin_on_post | boolean | `true` | 관리자 이메일 알림 (게시글 등록 시) |
| notify_author | boolean | `true` | 작성자 이메일 알림 (댓글, 대댓글, 답변글, 관리자 처리 시) |
| new_display_hours | integer | `24` | 신규 게시글 표시 기간 (시간 단위) |
| new_secret_visibility | string | `{MASKED}` | 새글 모음에서 비밀글 표시 방식 (`title` 제목 보이기 / `hidden` 목록에서 제외) |
| new_retention_days | integer | `90` | 새글 모음 보존 기간(일, 0 이면 영구). 게시판 컬럼이 아닌 모듈 전역 값으로, 생성 모드에서 환경설정 기본값(`basic_defaults`)이 함께 실립니다 |
| use_rss | boolean | `false` | 게시판 RSS 피드 사용 여부 |
| rss_include_content | boolean | `false` | RSS 항목에 본문을 실을지 여부 (false 면 제목과 링크만) |
| rss_item_count | integer | `30` | rss item 개수 (집계) |
| rss_content_length | integer | `1000` | RSS 항목에 싣는 본문 길이(글자 수). 0 이면 전문 |
| rss_cache_ttl | integer | `600` | RSS 피드 응답 캐시 수명(초). 게시판 컬럼이 아닌 모듈 전역 값으로, 생성 모드에서 환경설정 기본값이 함께 실립니다 |
| rss_feed_limit_total | integer | `50` | 전체 통합 RSS 피드 최대 항목 수. 게시판 컬럼이 아닌 모듈 전역 값으로, 생성 모드에서 환경설정 기본값이 함께 실립니다 |
| comment_lock_modify_count | integer | `0` | comment lock modify 개수 (집계) |
| comment_lock_delete_count | integer | `0` | comment lock delete 개수 (집계) |
| reply_order | string | `oldest` | 형제 답변글 순서 (`oldest` 오래된 답변 먼저 / `newest` 최근 답변 먼저) |
| use_list_view | boolean | `false` | 글 보기 아래에 같은 게시판 목록을 표시할지 여부 |
| use_signature | boolean | `false` | 회원 글 본문 아래에 작성자 서명을 표시할지 여부 |
| content_tail | object | `{"ko":""}` | 게시판 하단 내용 (폼 요청이라 다국어 객체 그대로). 목록 맨 아래에 표시됩니다 |
| use_ip_view | boolean | `false` | 글쓴이 IP 를 일반 사용자에게도 가려서 표시할지 여부 (false 면 관리 권한자에게만) |
| ip_view_mask_octets | integer | `2` | 일반 사용자에게 보일 IP 에서 뒤부터 가릴 자리 수 (예: 2 → `203.0.*.*`) |
| use_search | boolean | `true` | 사이트 통합검색 대상에 포함할지 여부 |
| show_relocation_history | boolean | `false` | 이동·복사 기록을 방문자에게도 표시할지 여부 (관리 권한자에게는 항상 보임) |
| allow_post_template_choice | boolean | `false` | 회원 글쓰기에서 글 양식을 고를 수 있게 할지 여부 |
| id | null | `null` | 기본 키 (내부 식별자) |
| slug | null | `null` | 게시판 슬러그 (URL/테이블명) |
| is_active | boolean | `true` | active 여부 |
| add_to_menu | boolean | `false` | 관리자 메뉴 등록 여부 폼 토글 초기값 (수정 모드에서 해당 게시판이 이미 관리자 메뉴에 등록돼 있으면 true) |
| board_managers | array | `[{"uuid":"a231747f-e82e-4cf2-9ae1-a261849dce40","name":"A…` | 게시판 관리자로 지정된 사용자 목록 (생성 모드에서는 현재 로그인 관리자가 기본값으로 채워짐 — uuid/name/email) |
| board_steps | array | `[]` | 게시판 승인/처리 담당자(스텝)로 지정된 사용자 목록 (step 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_manager_ids | array | `["a231747f-e82e-4cf2-9ae1-a261849dce40"]` | board manager 식별자 배열 (연관 리소스 참조) |
| board_step_ids | array | `[]` | board step 식별자 배열 (연관 리소스 참조) |
| created_at | null | `null` | 생성 일시 |
| updated_at | null | `null` | 최종 수정 일시 |
| name | object | `{"ko":""}` | 게시판명 (다국어 JSON) |
| description | object | `{"ko":""}` | 게시판 설명 (다국어 JSON) |
| categories | array | `[]` | 분류 목록 (배열) |
| blocked_keywords | array | `[]` | 금지어 목록 (배열) |
| allowed_extensions | array | `["jpg","jpeg","png","gif","webp","pdf","doc","docx","xls"…` | 허용 확장자 배열 |
| active_reaction_types | array | `["like","dislike"]` | 이 게시판에서 켠 반응 유형 code 목록. 생성 모드에서는 환경설정 기본값(`basic_defaults.active_reaction_types`)이 채워짐 |
| ip_view_targets | array | `["post","reply","comment"]` | IP 를 보여 줄 자리 목록 (`post`·`reply`·`comment`) |
| permissions | object | `{"admin_posts_read":{"_key":"admin_posts_read","name":"ad…` | 연결된 권한 목록 (id/identifier/name — 역할 경유 권한 관계 파생) |
| abilities | object | `{"can_create":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |
| board_types | array | `[{"id":1,"slug":"basic","name":{"ko":"기본형","en":"Basic Li…` | 선택 가능한 게시판 타입 목록 (타입 선택 UI 렌더링용 — id/slug/name 등) |
| display_name_setting | object | `{"mode":"inherit","kind":null}` | 작성자 표시 이름 설정 `{mode, kind}` (mode: `inherit` 사이트 기본값 따름 / `fixed` 특정 종류 고정 / `member` 회원이 고른 값, kind 는 fixed 일 때만 값이 있음) |
| display_name_options | object | `{"kinds":[{"value":"name","label":"이름","requires_nickname…` | 표시 이름 선택지 `{kinds: [{value, label, requires_nickname}], inherited: {mode, kind, kind_label}}` — 종류 셀렉트와 「지금 적용되는 값」 안내용 |
| guest_author_fields | object | `{"email":{"post":{"enabled":false,"required":false},"comm…` | 비회원 작성자 항목별 사용·필수 맵 `{항목 키: {post: {enabled, required}, comment: {enabled, required}}}` (고정 항목 제외, 폼이 그대로 다시 보냄) |
| guest_author_field_rows | array | `[{"key":"author_name","label":"작성자명","type":"text","fixed…` | 비회원 작성자 항목 표의 행 (고정 항목 이름·비밀번호와 잠금·출처 포함). 화면 표시용이며 저장되지 않습니다 |
| post_field_set | null | `null` | 글 추가 항목 집합의 식별자. 생성·복사 모드는 null (게시판을 저장해야 집합이 생김) |
| post_field_sort_options | array | `[]` | 기본 정렬로 고를 수 있는 글 추가 항목 `[{key, label}]` (복사 모드는 원본 게시판의 항목, 생성 모드는 빈 배열) |
| post_field_copy_count | integer | `0` | post field copy 개수 (집계) |
| _meta | object | `{"limits":{"per_page_min":5,"per_page_max":100,"min_title…` | 폼 입력 한계값 메타 (config('sirsoft-board.limits') — 페이지당 수·제목/본문/댓글 길이 등 min/max 범위) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판 폼 데이터를 조회했습니다.",
    "data": {
        "type": "basic",
        "per_page": 20,
        "per_page_mobile": 15,
        "order_by": "created_at",
        "order_direction": "DESC",
        "secret_mode": "{MASKED}",
        "use_comment": true,
        "use_reply": true,
        "max_reply_depth": 5,
        "reply_delete_policy": "cascade",
        "max_comment_depth": 10,
        "comment_order": "ASC",
        "show_view_count": true,
        "use_report": false,
        "min_title_length": 2,
        "max_title_length": 200,
        "min_content_length": 2,
        "max_content_length": 10000,
        "min_comment_length": 2,
        "max_comment_length": 1000,
        "use_file_upload": false,
        "max_file_size": 10,
        "max_file_count": 5,
        "notify_admin_on_post": true,
        "notify_author": true,
        "new_display_hours": 24,
        "id": null,
        "slug": null,
        "is_active": true,
        "add_to_menu": false,
        "board_managers": [
            {
                "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
                "name": "API 문서 샘플 사용자",
                "email": "apidoc-sample-user@example.com"
            }
        ],
        "board_steps": [],
        "board_manager_ids": [
            "a234c2b1-cde8-437f-b28b-23323be2b98d"
        ],
        "board_step_ids": [],
        "created_at": null,
        "updated_at": null,
        "name": {
            "ko": ""
        },
        "description": {
            "ko": ""
        },
        "categories": [],
        "blocked_keywords": [],
        "allowed_extensions": [
            "jpg",
            "jpeg",
            "png",
            "gif",
            "webp",
            "pdf",
            "doc",
            "docx",
            "xls",
            "xlsx",
            "ppt",
            "pptx",
            "hwp",
            "txt",
            "zip"
        ],
        "permissions": {
            "admin_posts_read": {
                "_key": "admin_posts_read",
                "name": "admin.posts.read",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_posts_write": {
                "_key": "admin_posts_write",
                "name": "admin.posts.write",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_posts_read-secret": {
                "_key": "admin_posts_read-secret",
                "name": "admin.posts.read-secret",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_comments_read": {
                "_key": "admin_comments_read",
                "name": "admin.comments.read",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_comments_write": {
                "_key": "admin_comments_write",
                "name": "admin.comments.write",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_attachments_upload": {
                "_key": "admin_attachments_upload",
                "name": "admin.attachments.upload",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_attachments_download": {
                "_key": "admin_attachments_download",
                "name": "admin.attachments.download",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_manage": {
                "_key": "admin_manage",
                "name": "admin.manage",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "posts_read": {
                "_key": "posts_read",
                "name": "posts.read",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "posts_write": {
                "_key": "posts_write",
                "name": "posts.write",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "posts_read-secret": {
                "_key": "posts_read-secret",
                "name": "posts.read-secret",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "comments_read": {
                "_key": "comments_read",
                "name": "comments.read",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "comments_write": {
                "_key": "comments_write",
                "name": "comments.write",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "attachments_upload": {
                "_key": "attachments_upload",
                "name": "attachments.upload",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "attachments_download": {
                "_key": "attachments_download",
                "name": "attachments.download",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "manager": {
                "_key": "manager",
                "name": "manager",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            }
        },
        "board_types": [
            {
                "id": 2,
                "slug": "basic",
                "name": {
                    "ko": "기본형",
                    "en": "Basic List"
                }
            },
            {
                "id": 3,
                "slug": "gallery",
                "name": {
                    "ko": "갤러리형",
                    "en": "Gallery"
                }
            },
            {
                "id": 4,
                "slug": "card",
                "name": {
                    "ko": "카드형",
                    "en": "Card"
                }
            }
        ],
        "_meta": {
            "limits": {
                "per_page_min": 5,
                "per_page_max": 100,
                "min_title_length_min": 0,
                "min_title_length_max": 200,
                "max_title_length_min": 1,
                "max_title_length_max": 1000,
                "min_content_length_min": 0,
                "min_content_length_max": 10000,
                "max_content_length_min": 1,
                "max_content_length_max": 100000,
                "min_comment_length_min": 0,
                "min_comment_length_max": 1000,
                "max_comment_length_min": 1,
                "max_comment_length_max": 10000,
                "max_file_size_min": 1,
                "max_file_size_max": 200,
                "max_file_count_min": 1,
                "max_file_count_max": 20,
                "category_max": 50,
                "max_reply_depth_min": 1,
                "max_reply_depth_max": 10,
                "max_comment_depth_min": 0,
                "max_comment_depth_max": 10
            }
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.read`)이 없는 경우 |

<!-- @generated:end -->

**설명** 게시판 생성/수정 폼을 렌더링하는 데 필요한 초기 데이터를 반환합니다. `auth:sanctum` + `sirsoft-board.boards.read` 권한이 필요하며, 쿼리 파라미터로 모드가 분기됩니다: `board_id` 가 있으면 기존 게시판 값(수정 모드), `copy_id` 가 있으면 복사 원본 값(복사 모드), 둘 다 없으면 모듈 기본 설정 기반 기본값(생성 모드)을 채웁니다. 생성 모드에서는 로그인한 관리자가 게시판 관리자 기본값으로 지정되며, 응답에는 선택 가능한 게시판 타입 목록(`board_types`)과 입력 한계값(`_meta.limits`)이 함께 포함됩니다. 새 게시판의 기본 ACL(복사 모드는 원본 ACL)로 게시판 권한을 모두 받지 못하는 위임 관리자도 새 게시판에는 본인 한 명을 관리자로 둘 수 있어, 생성 모드는 본인을 채우고 복사 모드는 원본의 관리자·스텝 명단 대신 본인 한 명을 관리자로 채우며 스텝을 비운다. 다른 담당자는 지정할 수 없으므로 `_meta.can_assign_board_members` 를 `false` 로 준다(화면은 두 명단 칸을 잠그고 이유를 안내). 슈퍼관리자와 기본 ACL 에 역할이 있는 관리자는 `true`, 수정 모드는 `null` 이다. 생성·복사 모드 응답에도 `abilities.can_create`(게시판 생성 권한 — 저장 POST 와 같은 판정)를 싣고, 모든 모드의 `_meta.can_manage_reaction_types`(게시판 환경설정 수정 권한)를 함께 싣습니다 — 화면이 폼을 읽기 전용으로 잠그거나 「사용 반응 유형」 [관리] 를 잠그는 근거입니다(7.1.0). 수정 모드 응답의 `copy_in_progress`(1.3.4)는 그 게시판이 글 포함 복사의 복사본으로 채워지는 중이면 `true` 다 — 화면은 복사가 끝날 때까지 폼을 읽기 전용으로 잠그고, 저장(PUT)은 409 로 거부된다. 복사 모드는 쿼리 `copy_mode`(`settings` | `with_posts`, 1.3.4)를 함께 받아 응답 `copy_mode` 로 돌려주고(글까지 복사할 수 없거나 다른 값이면 `settings`), 원본 정보를 `copy_source`(`id`·`name`·`can_copy_with_posts`)로 싣는다 — 화면은 `can_copy_with_posts` 가 `false` 면 「설정과 글 데이터」를 잠근다.


### GET /api/modules/sirsoft-board/admin/boards/slug/{slug}
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.show-by-slug -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.show-by-slug`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@showBySlug`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/boards/slug/{slug} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명) |
| is_active | boolean | `true` | active 여부 |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| description | string | `` | 게시판 설명 (다국어 JSON) |
| per_page | integer | `20` | 페이지당 게시글 수 (PC) |
| per_page_mobile | integer | `15` | 페이지당 게시글 수 (Mobile) |
| order_by | string | `created_at` | 정렬 기준 (created_at, view_count, title, author) |
| order_direction | string | `DESC` | 정렬 방향 (ASC, DESC) |
| categories | array | `[]` | 분류 목록 (배열) |
| show_view_count | boolean | `true` | 조회수 노출 |
| secret_mode | string | `disabled` | 비밀글 설정 (disabled: 사용안함, enabled: 사용함, always: 고정) |
| use_comment | boolean | `true` | 댓글 기능 사용 |
| use_reply | boolean | `true` | 게시글 답변 기능 사용 (댓글에 대한 답글 아님) |
| max_reply_depth | integer | `5` | 답변글 최대 깊이 (1~10) |
| reply_delete_policy | string | `cascade` | 답글 달린 글의 삭제 정책 (block: 답글이 살아 있으면 원글 삭제 차단, cascade: 원글 삭제 시 답글도 함께 소프트 삭제) |
| use_report | boolean | `true` | 게시글/댓글 신고 기능 사용 |
| comment_order | string | `ASC` | 댓글 정렬 순서 (ASC: 오름차순, DESC: 내림차순) |
| max_comment_depth | integer | `10` | 대댓글 최대 깊이 (1~10) |
| min_title_length | integer | `2` | 최소 제목 글자 수 |
| max_title_length | integer | `200` | 최대 제목 글자 수 |
| min_content_length | integer | `10` | 최소 게시글 글자 수 |
| max_content_length | integer | `10000` | 최대 게시글 글자 수 |
| min_comment_length | integer | `2` | 최소 댓글 글자 수 |
| max_comment_length | integer | `1000` | 최대 댓글 글자 수 |
| blocked_keywords | array | `[]` | 금지어 목록 (배열) |
| use_file_upload | boolean | `true` | 파일 업로드 사용 |
| max_file_size | integer | `10` | 최대 파일 크기 (MB) |
| max_file_count | integer | `5` | max file 개수 (집계) |
| allowed_extensions | array | `["jpg","jpeg","png","gif","pdf","zip"]` | 허용 확장자 배열 |
| add_to_menu | null | `null` | 관리자 메뉴 등록 여부 (폼 요청에서만 채워지는 토글 초기값 — 조회 응답에서는 항상 null) |
| new_display_hours | integer | `24` | 신규 게시글 표시 기간 (시간 단위) |
| board_managers | array | `[]` | 게시판 관리자로 지정된 사용자 목록 (manager 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_steps | array | `[]` | 게시판 승인/처리 담당자(스텝)로 지정된 사용자 목록 (step 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_manager_ids | array | `[]` | board manager 식별자 배열 (연관 리소스 참조) |
| board_step_ids | array | `[]` | board step 식별자 배열 (연관 리소스 참조) |
| notify_author | boolean | `true` | 작성자 이메일 알림 (댓글, 대댓글, 답변글, 관리자 처리 시) |
| notify_admin_on_post | boolean | `true` | 관리자 이메일 알림 (게시글 등록 시) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| updated_at | string | `2026-07-07 09:34:50` | 최종 수정 일시 |
| permissions | null | `null` | 연결된 권한 목록 (id/identifier/name — 역할 경유 권한 관계 파생) |
| category_post_counts | null | `null` | 분류별 게시글 개수 맵 (요청 시 조건부로만 채워지며, 미포함 시 null) |
| posts_count | integer | `0` | posts 개수 (집계) |
| user_abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":true,…` | 현재 사용자의 게시판별 세부 권한 맵 (can_read/can_write/can_read_secret/can_read_comments/can_write_comments/can_upload/can_download/can_manage — 관리자 라우트에서는 항상 포함) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판 정보를 조회했습니다.",
    "data": {
        "id": 1,
        "name": "API 문서 샘플 게시판",
        "slug": "apidoc-sample-board",
        "is_active": true,
        "type": "basic",
        "description": "",
        "per_page": 20,
        "per_page_mobile": 15,
        "order_by": "created_at",
        "order_direction": "DESC",
        "categories": [],
        "show_view_count": true,
        "secret_mode": "{MASKED}",
        "use_comment": true,
        "use_reply": true,
        "max_reply_depth": 5,
        "reply_delete_policy": "cascade",
        "use_report": true,
        "comment_order": "ASC",
        "max_comment_depth": 10,
        "min_title_length": 2,
        "max_title_length": 200,
        "min_content_length": 10,
        "max_content_length": 10000,
        "min_comment_length": 2,
        "max_comment_length": 1000,
        "blocked_keywords": [],
        "use_file_upload": true,
        "max_file_size": 10,
        "max_file_count": 5,
        "allowed_extensions": [
            "jpg",
            "jpeg",
            "png",
            "gif",
            "pdf",
            "zip"
        ],
        "add_to_menu": null,
        "new_display_hours": 24,
        "board_managers": [],
        "board_steps": [],
        "board_manager_ids": [],
        "board_step_ids": [],
        "notify_author": true,
        "notify_admin_on_post": true,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 10:41:34",
        "permissions": null,
        "category_post_counts": null,
        "posts_count": 0,
        "user_abilities": {
            "can_read": true,
            "can_write": true,
            "can_read_secret": "{MASKED}",
            "can_read_comments": true,
            "can_write_comments": true,
            "can_upload": true,
            "can_download": true,
            "can_manage": true
        },
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 슬러그로 게시판 상세를 조회합니다(관리자용). `auth:sanctum` + `sirsoft-board.boards.read` 권한이 필요하며, ID 대신 슬러그로 접근하는 화면(게시글 관리·글쓰기 진입 등)에서 사용합니다. 관리자 라우트이므로 항상 사용자 권한 맵(`user_abilities`)을 포함하며, `parent_id` 쿼리 파라미터가 있으면 답변글 작성을 위해 원글 정보와 기본 제목(`RE: ...`)을 `parent_post` 로 함께 반환합니다.


### DELETE /api/modules/sirsoft-board/admin/boards/{board}
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| board | path | string | 예 | — | 대상 board의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/admin/boards/{board} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만). 컨트롤러가 `success('...boards.delete_success')` 를 데이터 없이 호출하므로 `data` 는 항상 `null` 입니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판이 삭제되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.delete`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 게시판을 삭제합니다. `auth:sanctum` + `sirsoft-board.boards.delete` 권한이 필요하며, 요청의 `force_delete` 불리언 플래그로 삭제 방식을 결정합니다. 게시판 삭제는 소속 게시글·댓글·첨부·권한까지 연쇄 정리를 수반하므로 되돌릴 수 없다는 점에 주의해야 합니다.


### GET /api/modules/sirsoft-board/admin/boards/{board}
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.show -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| board | path | string | 예 | — | 대상 board의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/boards/{board} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명) |
| is_active | boolean | `true` | active 여부 |
| display_order | integer | `0` | 사용자 메뉴·게시판 목록 표시 순서 (작을수록 앞, 0 은 미지정 — 생성 순으로 뒤따름) |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| description | string | `` | 게시판 설명 (다국어 JSON) |
| content_tail | string | `` | 게시판 하단 내용 (다국어 JSON) |
| per_page | integer | `20` | 페이지당 게시글 수 (PC) |
| per_page_mobile | integer | `15` | 페이지당 게시글 수 (Mobile) |
| order_by | string | `created_at` | 정렬 기준 (created_at, view_count, title, author) |
| order_direction | string | `DESC` | 정렬 방향 (ASC, DESC) |
| order_field_key | null | `null` | 기본 정렬에 쓰는 글 추가 항목 키 (order_by=field 일 때) |
| use_list_view | boolean | `false` | 글 보기 아래 목록 표시 여부 (true: 표시, false: 숨김) |
| reply_order | string | `oldest` | 답변글 정렬 (oldest: 등록순, newest: 최신순) |
| comment_lock_modify_count | integer | `0` | comment lock modify 개수 (집계) |
| comment_lock_delete_count | integer | `0` | comment lock delete 개수 (집계) |
| use_signature | boolean | `false` | 글쓴이 서명 표시 여부 (true: 표시, false: 숨김) |
| use_ip_view | boolean | `false` | 글쓴이 IP 표시 여부 (true: 표시, false: 숨김) |
| ip_view_mask_octets | integer | `2` | IP 가릴 자리 수 (1~3) |
| ip_view_targets | array | `["post","reply","comment"]` | IP 를 보일 자리 목록 JSON (post, reply, comment) |
| use_search | boolean | `true` | 사이트 통합검색 포함 여부 (true: 포함, false: 제외) |
| show_relocation_history | boolean | `false` | 이동·복사 기록을 방문자에게 표시할지 여부 (true: 표시, false: 관리 권한자에게만) |
| allow_post_template_choice | boolean | `false` | 회원 글쓰기에서 양식 고르기 허용 여부 (true: 허용, false: 미허용) |
| categories | array | `[]` | 분류 목록 (배열) |
| show_view_count | boolean | `true` | 조회수 노출 |
| secret_mode | string | `disabled` | 비밀글 설정 (disabled: 사용안함, enabled: 사용함, always: 고정) |
| use_comment | boolean | `true` | 댓글 기능 사용 |
| use_reply | boolean | `true` | 게시글 답변 기능 사용 (댓글에 대한 답글 아님) |
| max_reply_depth | integer | `5` | 답변글 최대 깊이 (1~10) |
| reply_delete_policy | string | `cascade` | 답글 달린 글의 삭제 정책 (block: 답글이 살아 있으면 원글 삭제 차단, cascade: 원글 삭제 시 답글도 함께 소프트 삭제) |
| secret_reply_visibility | string | `{MASKED}` | 비밀 답변 열람 범위 (thread_path: 경로 규칙, descendants_only: 하위만, per_post: 답변마다 따로) |
| new_secret_visibility | string | `{MASKED}` | 새글 모음의 비밀글 표시 (title: 제목 보이기, hidden: 목록에서 제외) |
| use_rss | boolean | `false` | RSS 피드 사용 여부 |
| rss_include_content | boolean | `false` | RSS 피드에 본문까지 싣는지 (꺼지면 제목과 링크만) |
| rss_item_count | integer | `30` | rss item 개수 (집계) |
| rss_content_length | integer | `1000` | RSS 피드 본문 길이 상한(글자). 0 이면 제한 없음 |
| rss_url | null | `null` | rss URL |
| use_report | boolean | `true` | 게시글/댓글 신고 기능 사용 |
| use_scrap | boolean | `true` | 게시글 스크랩(북마크) 기능 사용 (1: 사용, 0: 미사용) |
| use_reaction | boolean | `true` | 반응(추천/비추천) 사용 여부 |
| use_comment_reaction | boolean | `true` | 댓글 반응 사용 여부 (use_reaction 하위 토글) |
| active_reaction_types | array | `["like"]` | 활성화된 반응 유형 code 목록 JSON 배열 (예: ["like","dislike"]) |
| reaction_type_options | array | `[{"id":1,"code":"like","name":"추천","icon":"fas fa-thumbs-…` | 이 게시판이 켠 반응 유형의 표시 정보 목록 (`id`, `code`, `name`(현재 로케일), `icon`, `icon_name`, `icon_url`). 반응을 껐거나 켠 유형이 없으면 빈 배열 |
| comment_order | string | `ASC` | 댓글 정렬 순서 (ASC: 오름차순, DESC: 내림차순) |
| max_comment_depth | integer | `10` | 대댓글 최대 깊이 (1~10) |
| min_title_length | integer | `2` | 최소 제목 글자 수 |
| max_title_length | integer | `200` | 최대 제목 글자 수 |
| min_content_length | integer | `10` | 최소 게시글 글자 수 |
| max_content_length | integer | `10000` | 최대 게시글 글자 수 |
| min_comment_length | integer | `2` | 최소 댓글 글자 수 |
| max_comment_length | integer | `1000` | 최대 댓글 글자 수 |
| blocked_keywords | array | `[]` | 금지어 목록 (배열) |
| use_file_upload | boolean | `true` | 파일 업로드 사용 |
| max_file_size | integer | `10` | 최대 파일 크기 (MB) |
| max_file_count | integer | `5` | max file 개수 (집계) |
| allowed_extensions | array | `["jpg","jpeg","png","gif","pdf","zip"]` | 허용 확장자 배열 |
| show_download_count | boolean | `false` | 첨부 다운로드 횟수 표시 여부 (true: 표시, false: 숨김) |
| use_file_description | boolean | `false` | 첨부 파일 설명 사용 여부 (true: 사용, false: 미사용) |
| use_link | boolean | `false` | 링크 사용 여부 (true: 사용, false: 미사용) |
| link_count | integer | `2` | link 개수 (집계) |
| content_media_policy | null | `null` | 본문 미디어 정책 (null: 게시판 첨부 정책을 따름) |
| content_media_policy_fallback | null | `null` | 게시판 수정 폼 요청일 때 지금 첨부 설정으로 만든 대체 본문 미디어 정책(화면이 「따르는 값」으로 표시). 폼 요청이 아니면 null |
| add_to_menu | null | `null` | 관리자 메뉴 등록 여부 (폼 요청에서만 채워지는 토글 초기값 — 조회 응답에서는 항상 null) |
| new_display_hours | integer | `24` | 신규 게시글 표시 기간 (시간 단위) |
| board_managers | array | `[]` | 게시판 관리자로 지정된 사용자 목록 (manager 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_steps | array | `[]` | 게시판 승인/처리 담당자(스텝)로 지정된 사용자 목록 (step 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_manager_ids | array | `[]` | board manager 식별자 배열 (연관 리소스 참조) |
| board_step_ids | array | `[]` | board step 식별자 배열 (연관 리소스 참조) |
| notify_author | boolean | `true` | 작성자 이메일 알림 (댓글, 대댓글, 답변글, 관리자 처리 시) |
| notify_admin_on_post | boolean | `true` | 관리자 이메일 알림 (게시글 등록 시) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| updated_at | string | `2026-07-07 09:34:50` | 최종 수정 일시 |
| permissions | object | `{"admin_posts_read":{"_key":"admin_posts_read","name":"ad…` | 연결된 권한 목록 (id/identifier/name — 역할 경유 권한 관계 파생) |
| category_post_counts | null | `null` | 분류별 게시글 개수 맵 (요청 시 조건부로만 채워지며, 미포함 시 null) |
| posts_count | integer | `0` | posts 개수 (집계) |
| user_abilities | null | `null` | 현재 사용자의 게시판별 세부 권한 맵 (can_read/can_write/can_read_secret/can_manage 등 — include_user_abilities 요청 시에만 채워지며 미포함 시 null) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판 정보를 조회했습니다.",
    "data": {
        "id": 1,
        "name": "API 문서 샘플 게시판",
        "slug": "apidoc-sample-board",
        "is_active": true,
        "type": "basic",
        "description": "",
        "per_page": 20,
        "per_page_mobile": 15,
        "order_by": "created_at",
        "order_direction": "DESC",
        "categories": [],
        "show_view_count": true,
        "secret_mode": "{MASKED}",
        "use_comment": true,
        "use_reply": true,
        "max_reply_depth": 5,
        "reply_delete_policy": "cascade",
        "use_report": true,
        "comment_order": "ASC",
        "max_comment_depth": 10,
        "min_title_length": 2,
        "max_title_length": 200,
        "min_content_length": 10,
        "max_content_length": 10000,
        "min_comment_length": 2,
        "max_comment_length": 1000,
        "blocked_keywords": [],
        "use_file_upload": true,
        "max_file_size": 10,
        "max_file_count": 5,
        "allowed_extensions": [
            "jpg",
            "jpeg",
            "png",
            "gif",
            "pdf",
            "zip"
        ],
        "add_to_menu": null,
        "new_display_hours": 24,
        "board_managers": [],
        "board_steps": [],
        "board_manager_ids": [],
        "board_step_ids": [],
        "notify_author": true,
        "notify_admin_on_post": true,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 10:41:34",
        "permissions": {
            "admin_posts_read": {
                "_key": "admin_posts_read",
                "name": "admin.posts.read",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_posts_write": {
                "_key": "admin_posts_write",
                "name": "admin.posts.write",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_posts_read-secret": {
                "_key": "admin_posts_read-secret",
                "name": "admin.posts.read-secret",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_comments_read": {
                "_key": "admin_comments_read",
                "name": "admin.comments.read",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_comments_write": {
                "_key": "admin_comments_write",
                "name": "admin.comments.write",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_attachments_upload": {
                "_key": "admin_attachments_upload",
                "name": "admin.attachments.upload",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_attachments_download": {
                "_key": "admin_attachments_download",
                "name": "admin.attachments.download",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_manage": {
                "_key": "admin_manage",
                "name": "admin.manage",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "posts_read": {
                "_key": "posts_read",
                "name": "posts.read",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "posts_write": {
                "_key": "posts_write",
                "name": "posts.write",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "posts_read-secret": {
                "_key": "posts_read-secret",
                "name": "posts.read-secret",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "comments_read": {
                "_key": "comments_read",
                "name": "comments.read",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "comments_write": {
                "_key": "comments_write",
                "name": "comments.write",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "attachments_upload": {
                "_key": "attachments_upload",
                "name": "attachments.upload",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "attachments_download": {
                "_key": "attachments_download",
                "name": "attachments.download",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "manager": {
                "_key": "manager",
                "name": "manager",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            }
        },
        "category_post_counts": null,
        "posts_count": 0,
        "user_abilities": null,
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** ID로 게시판 상세를 조회합니다(관리자용). `auth:sanctum` + `sirsoft-board.boards.read` 권한이 필요하며, 게시판 설정 편집·상세 확인 화면에서 사용합니다. 게시판 권한 매트릭스(`permissions`)를 포함한 전체 설정 필드를 반환합니다.


### PUT /api/modules/sirsoft-board/admin/boards/{board}
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.update -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| board | path | string | 예 | — | 대상 board의 식별자 |
| name | body | array | 아니오 | — | 대상의 이름/명칭 |
| description | body | array | 아니오 | — | 설명 |
| content_tail | body | array | 아니오 | — | 게시판 하단 내용 (다국어 객체, 로캘별 500자 이하). 목록 맨 아래(쪽 번호 밑)에 표시되며 줄바꿈만 반영됩니다 |
| is_active | body | boolean | 아니오 | — | 활성 여부 (true 활성 / false 비활성) |
| type | body | string | 아니오 | max 50 | 게시판 타입 슬러그 (basic, gallery, card 등 — 등록된 board_types 값 중 하나) |
| add_to_menu | body | boolean | 아니오 | — | 저장 시 이 게시판을 관리자 메뉴에 자동 등록할지 여부 (DB 컬럼 아님 — 메뉴 등록 처리에만 사용) |
| per_page | body | integer | 아니오 | min 5, max 100 | 페이지당 항목 수 |
| per_page_mobile | body | integer | 아니오 | min 5, max 100 | 모바일 화면에서 페이지당 표시할 게시글 수 |
| order_by | body | string | 아니오 | `created_at`, `view_count`, `title`, `author` | 정렬 기준 필드명 |
| order_field_key | body | string | 아니오 | max 50 | `order_by=field` 일 때 정렬 기준이 되는 글 추가 항목 키 (`order_by=field` 면 필수, 그 게시판의 정렬 가능 항목 중 하나). 다른 정렬 기준이면 서버가 null 로 비웁니다 |
| order_direction | body | string | 아니오 | `ASC`, `DESC` | 게시글 목록 정렬 방향 (ASC 오름차순 / DESC 내림차순) |
| categories | body | array | 아니오 | max 50 | 게시글 분류(카테고리) 이름 목록 (최대 50개, 빈/공백 이름 불가) |
| show_view_count | body | boolean | 아니오 | — | 게시글 목록/상세에 조회수를 노출할지 여부 |
| secret_mode | body | string | 아니오 | `disabled`, `enabled`, `always` | 비밀글 설정 (disabled 사용 안 함 / enabled 작성자 선택 가능 / always 전 글 비밀글 강제) |
| use_comment | body | boolean | 아니오 | — | 댓글 기능 사용 여부 |
| use_reply | body | boolean | 아니오 | — | 게시글 답변(원글에 대한 답글) 기능 사용 여부 |
| use_report | body | boolean | 아니오 | — | 게시글/댓글 신고 기능 사용 여부 |
| use_scrap | body | boolean | 아니오 | — | 게시글 스크랩(북마크) 기능 사용 여부 (보낼 때는 값이 있어야 합니다) |
| use_reaction | body | boolean | 아니오 | — | 게시글 반응(추천/비추천) 기능 사용 여부 |
| use_comment_reaction | body | boolean | 아니오 | `true` | 댓글 반응 사용 여부. `use_reaction` 의 하위 토글이라 상위가 꺼져 있으면 함께 꺼집니다. |
| active_reaction_types | body | array | 아니오 | — | 이 게시판에서 켠 반응 유형 code 목록 (문자열 배열, 예: `["like","dislike"]`) |
| comment_order | body | string | 아니오 | `ASC`, `DESC` | 댓글 정렬 순서 (ASC 오름차순 / DESC 내림차순) |
| new_display_hours | body | integer | 아니오 | min 0, max 720 | 신규(NEW) 표시를 유지할 기간 (시간 단위, 최대 720시간=30일). `0` 은 NEW 배지를 표시하지 않음 — 아카이브형 게시판이 쓰는 정상 값이며 시더가 실제로 넣는다 |
| min_title_length | body | integer | 아니오 | min 0, max 200 | 게시글 제목 최소 글자 수 |
| max_title_length | body | integer | 아니오 | min 1, max 1000 | 게시글 제목 최대 글자 수 |
| min_content_length | body | integer | 아니오 | min 0, max 10000 | 게시글 본문 최소 글자 수 |
| max_content_length | body | integer | 아니오 | min 1, max 100000 | 게시글 본문 최대 글자 수 |
| min_comment_length | body | integer | 아니오 | min 0, max 1000 | 댓글 최소 글자 수 |
| max_comment_length | body | integer | 아니오 | min 1, max 10000 | 댓글 최대 글자 수 |
| use_file_upload | body | boolean | 아니오 | — | 파일 첨부 기능 사용 여부 (true일 때 allowed_extensions 최소 1개 필수) |
| max_file_size | body | integer | 아니오 | min 1, max 200 | 첨부파일 1개당 최대 크기 (MB 단위) |
| max_file_count | body | integer | 아니오 | min 1, max 20 | 게시글 1건당 첨부할 수 있는 최대 파일 개수 |
| allowed_extensions | body | array | 조건부 | min 1 | 업로드 허용 확장자 목록 (예: jpg, png, pdf). `use_file_upload=true` 일 때만 필수이며 최소 1개가 있어야 한다. `use_file_upload=false` 이면 검증에서 제외되어 빈 배열·`null` 도 허용된다. **`allowed_extensions` 만 보내고 `use_file_upload` 를 생략하면 저장된 게시판의 값을 기준으로 판정한다** — 첨부를 쓰지 않는 게시판은 빈 배열도 통과하고, 첨부를 쓰는 게시판은 그대로 차단된다 |
| show_download_count | body | boolean | 아니오 | — | 글 보기에 첨부 파일 다운로드 횟수를 표시할지 여부 |
| use_file_description | body | boolean | 아니오 | — | 첨부 파일마다 설명을 입력할 수 있게 할지 여부 |
| use_link | body | boolean | 아니오 | — | 글쓰기에 링크 입력 칸을 둘지 여부. 꺼도 `link_count` 값은 저장되어 다시 켤 때 그대로 쓰입니다 |
| link_count | body | integer | 아니오 | min 1, max 5 | 글 하나에 넣을 수 있는 링크 수 (기본 2) |
| board_manager_ids | body | array | 아니오 | min 1 | board manager 식별자 배열 |
| board_step_ids | body | array | 아니오 | — | board step 식별자 배열 |
| permissions | body | array | 아니오 | — | 게시판별 세부 권한 매트릭스 (권한 키별 mode/roles — 각 권한을 all 또는 특정 역할에 부여) |
| max_reply_depth | body | integer | 아니오 | min 1, max 10 | 답변글 최대 중첩 깊이 |
| reply_delete_policy | body | string | 아니오 | `block`, `cascade` | 답글 달린 글의 삭제 정책 (block 답글이 살아 있으면 원글 삭제 차단 / cascade 원글 삭제 시 답글도 함께 소프트 삭제). 미전송 시 기존값 유지, 허용값 밖이면 422 |
| secret_reply_visibility | body | string | 아니오 | `thread_path`, `descendants_only`, `per_post` | 비밀 답변 열람 범위 (thread_path 원글을 볼 수 있는 사람은 하위 답변을, 답변 작성자는 자기 답변의 원글까지 / descendants_only 하위만 / per_post 답변마다 따로). 미전송 시 기존값 유지 |
| new_secret_visibility | body | string | 아니오 | — | 새글 모음에서 비밀글 표시 방식 (`title` 제목 보이기 — 자물쇠·제목만 보이고 본문 미리보기는 가림 / `hidden` 목록에서 제외 — 작성자 본인에게도 행을 뺌) |
| use_rss | body | boolean | 아니오 | — | 게시판 RSS 피드 사용 여부. 비회원이 읽을 수 없는 게시판은 켜도 피드가 열리지 않습니다 |
| rss_include_content | body | boolean | 아니오 | — | RSS 항목에 본문을 실을지 여부 (끄면 제목과 링크만) |
| rss_item_count | body | integer | 아니오 | min 1, max 100 | 게시판 RSS 피드에 싣는 항목 수 (1~100, 기본 30) |
| rss_content_length | body | integer | 아니오 | min 0, max 5000 | RSS 항목에 싣는 본문 길이(글자 수). 0 이면 전문 (기본 1000) |
| max_comment_depth | body | integer | 아니오 | min 0, max 10 | 대댓글 최대 중첩 깊이 |
| notify_admin_on_post | body | boolean | 아니오 | — | 게시글 등록 시 관리자에게 이메일 알림 발송 여부 |
| notify_author | body | boolean | 아니오 | — | 댓글·대댓글·답변글·관리자 처리 발생 시 작성자에게 이메일 알림 발송 여부 |
| blocked_keywords | body | array | 아니오 | — | 게시글/댓글 작성 시 차단할 금지어 목록 (각 항목 최대 100자, 쉼표 구분 문자열도 허용) |
| content_media_policy | body | array | 아니오 | — | 본문 미디어(이미지·동영상·오디오) 정책. 비우거나 `use_custom` 이 꺼져 있으면 null 로 저장되어 그 게시판의 첨부 정책을 따릅니다 |
| content_media_policy.use_custom | body | boolean | 아니오 | — | 「직접 정하기」 스위치. 꺼져 있으면 정책 값 전체가 null(첨부 정책을 따름)로 저장됩니다 |
| content_media_policy.max_per_document | body | integer | 아니오 | min 1, max 200 | 글 한 편 본문에 넣을 수 있는 미디어 최대 개수 (첨부 개수와 따로 셈, 기본 30) |
| content_media_policy.image | body | array | 아니오 | — | 이미지 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}` |
| content_media_policy.image.enabled | body | boolean | 아니오 | — | 사용 여부 |
| content_media_policy.image.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 이미지 파일 하나의 최대 크기 (MB, 1~2048) |
| content_media_policy.image.extensions | body | array | 아니오 | — | 이미지 업로드 허용 확장자 목록 (코어가 정한 이미지 후보 확장자 안에서만 허용) |
| content_media_policy.video | body | array | 아니오 | — | 동영상 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}` |
| content_media_policy.video.enabled | body | boolean | 아니오 | — | 사용 여부 |
| content_media_policy.video.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 동영상 파일 하나의 최대 크기 (MB, 1~2048) |
| content_media_policy.video.extensions | body | array | 아니오 | — | 동영상 업로드 허용 확장자 목록 (코어가 정한 동영상 후보 확장자 안에서만 허용) |
| content_media_policy.audio | body | array | 아니오 | — | 오디오 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}` |
| content_media_policy.audio.enabled | body | boolean | 아니오 | — | 사용 여부 |
| content_media_policy.audio.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 오디오 파일 하나의 최대 크기 (MB, 1~2048) |
| content_media_policy.audio.extensions | body | array | 아니오 | — | 오디오 업로드 허용 확장자 목록 (코어가 정한 오디오 후보 확장자 안에서만 허용) |
| display_name_setting | body | array | 아니오 | — | 작성자 표시 이름 설정 `{mode, kind}` — 이 게시판의 글·댓글에서 회원 작성자를 어떤 이름으로 보일지 정합니다 |
| display_name_setting.mode | body | string | 아니오 | — | 표시 이름 방식 (`inherit` 사이트 기본값 따름 / `fixed` 특정 종류 고정 / `member` 회원이 고른 값) |
| display_name_setting.kind | body | string | 아니오 | max 100 | 고정할 표시 이름 종류 키. `mode=fixed` 일 때 필수이며 등록된 표시 이름 종류여야 합니다 |
| guest_author_fields | body | array | 아니오 | — | 비회원 작성자 항목별 사용·필수 맵 (`{항목 키: {post: {enabled, required}, comment: {enabled, required}}}`). 이름과 비밀번호는 항상 받습니다 |
| comment_lock_modify_count | body | integer | 아니오 | min 0, max 1000 | 댓글이 이 수 이상 달린 글은 작성자가 수정할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다 |
| comment_lock_delete_count | body | integer | 아니오 | min 0, max 1000 | 댓글이 이 수 이상 달린 글은 작성자가 삭제할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다 |
| reply_order | body | string | 아니오 | — | 같은 원글에 달린 형제 답변글의 순서 (`oldest` 오래된 답변 먼저 — 기본 / `newest` 최근 답변이 원글 바로 아래) |
| use_list_view | body | boolean | 아니오 | — | 글 보기 아래에 같은 게시판 목록을 한 쪽 건수만큼 표시할지 여부 |
| use_signature | body | boolean | 아니오 | — | 회원 글 본문 아래에 작성자 서명을 표시할지 여부 (회원 항목에서 서명을 끈 사이트에서는 표시되지 않음) |
| use_ip_view | body | boolean | 아니오 | — | 글쓴이 IP 를 일반 사용자에게도 가려서 표시할지 여부. 끄면 관리 권한자에게만 보입니다 |
| ip_view_mask_octets | body | integer | 아니오 | min 1, max 3 | 일반 사용자에게 보일 IP 에서 뒤부터 가릴 자리 수 (1~3, 기본 2 — 예: `203.0.*.*`) |
| ip_view_targets | body | array | 아니오 | — | IP 를 보여 줄 자리 목록 (`post` 글 / `reply` 답변글 / `comment` 댓글, 중복 불가). null 이면 셋 다 켠 것으로 봅니다 |
| use_search | body | boolean | 아니오 | — | 사이트 통합검색 대상에 포함할지 여부 (기본 true). 끄면 통합검색 결과와 게시판 선택 목록에서 빠지며 게시판 안 검색은 그대로 동작합니다 |
| show_relocation_history | body | boolean | 아니오 | — | 옮겨지거나 복사된 글의 글 보기에 이동·복사 기록(어디서·언제·누가)을 방문자에게도 표시할지 여부. 꺼도 게시판 관리 권한자에게는 보입니다 |
| allow_post_template_choice | body | boolean | 아니오 | — | 회원 글쓰기에서 글 양식을 고를 수 있게 할지 여부. 꺼도 기본 양식은 적용되며 운영자는 항상 고를 수 있습니다 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.board.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-board/admin/boards/{board} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": [
        "예시 이름"
    ],
    "description": [
        "예시 내용입니다."
    ],
    "is_active": true,
    "type": "예시값",
    "add_to_menu": true,
    "per_page": 1,
    "per_page_mobile": 1,
    "order_by": "created_at",
    "order_direction": "ASC",
    "categories": [
        "예시값"
    ],
    "show_view_count": true,
    "secret_mode": "disabled",
    "use_comment": true,
    "use_reply": true,
    "use_report": true,
    "comment_order": "ASC",
    "new_display_hours": 1,
    "min_title_length": 1,
    "max_title_length": 1,
    "min_content_length": 1,
    "max_content_length": 1,
    "min_comment_length": 1,
    "max_comment_length": 1,
    "use_file_upload": true,
    "max_file_size": 1,
    "max_file_count": 1,
    "allowed_extensions": [
        "예시값"
    ],
    "board_manager_ids": [
        "예시값"
    ],
    "board_step_ids": [
        "예시값"
    ],
    "permissions": [
        "예시값"
    ],
    "max_reply_depth": 1,
    "reply_delete_policy": "block",
    "max_comment_depth": 1,
    "notify_admin_on_post": true,
    "notify_author": true,
    "blocked_keywords": [
        "예시값"
    ],
    "allow_post_template_choice": true,
    "comment_lock_delete_count": 1,
    "comment_lock_modify_count": 1,
    "content_media_policy": [
        "예시 내용입니다."
    ],
    "content_tail": [
        "예시 내용입니다."
    ],
    "display_name_setting": [
        "예시 이름"
    ],
    "guest_author_fields": [
        "예시값"
    ],
    "ip_view_mask_octets": 1,
    "ip_view_targets": [
        "예시값"
    ],
    "link_count": 1,
    "new_secret_visibility": "예시값",
    "order_field_key": "예시값",
    "reply_order": "예시값",
    "rss_content_length": 1,
    "rss_include_content": true,
    "rss_item_count": 1,
    "show_download_count": true,
    "show_relocation_history": true,
    "use_file_description": true,
    "use_ip_view": true,
    "use_link": true,
    "use_list_view": true,
    "use_rss": true,
    "use_search": true,
    "use_signature": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (수정된 게시판 = `BoardResource`, 상세 조회(`GET /admin/boards/{board}`)와 동일 스키마)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (생성 시 고정 — 수정 대상 아님) |
| is_active | boolean | `true` | active 여부 |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| description | string | `` | 게시판 설명 (다국어 JSON) |
| per_page | integer | `20` | 페이지당 게시글 수 (PC) |
| per_page_mobile | integer | `15` | 페이지당 게시글 수 (Mobile) |
| order_by | string | `created_at` | 정렬 기준 (created_at, view_count, title, author) |
| order_direction | string | `DESC` | 정렬 방향 (ASC, DESC) |
| categories | array | `[]` | 분류 목록 (배열) |
| show_view_count | boolean | `true` | 조회수 노출 |
| secret_mode | string | `disabled` | 비밀글 설정 (disabled/enabled/always) |
| use_comment | boolean | `true` | 댓글 기능 사용 |
| use_reply | boolean | `true` | 게시글 답변 기능 사용 |
| max_reply_depth | integer | `5` | 답변글 최대 깊이 |
| reply_delete_policy | string | `cascade` | 답글 달린 글의 삭제 정책 (block: 답글이 살아 있으면 원글 삭제 차단, cascade: 원글 삭제 시 답글도 함께 소프트 삭제) |
| use_report | boolean | `true` | 게시글/댓글 신고 기능 사용 |
| comment_order | string | `ASC` | 댓글 정렬 순서 (ASC, DESC) |
| max_comment_depth | integer | `10` | 대댓글 최대 깊이 |
| min_title_length | integer | `2` | 최소 제목 글자 수 |
| max_title_length | integer | `200` | 최대 제목 글자 수 |
| min_content_length | integer | `10` | 최소 게시글 글자 수 |
| max_content_length | integer | `10000` | 최대 게시글 글자 수 |
| min_comment_length | integer | `2` | 최소 댓글 글자 수 |
| max_comment_length | integer | `1000` | 최대 댓글 글자 수 |
| blocked_keywords | array | `[]` | 금지어 목록 (배열) |
| use_file_upload | boolean | `true` | 파일 업로드 사용 |
| max_file_size | integer | `10` | 최대 파일 크기 (MB) |
| max_file_count | integer | `5` | 게시글 1건당 최대 첨부 개수 |
| allowed_extensions | array | `["jpg","png","pdf"]` | 허용 확장자 배열 |
| add_to_menu | null | `null` | 관리자 메뉴 등록 여부 (폼 요청 전용 토글 초기값 — 조회 응답에서는 항상 null) |
| new_display_hours | integer | `24` | 신규 게시글 표시 기간 (시간 단위) |
| board_managers | array | `[]` | 게시판 관리자 사용자 목록 (uuid/name/email) |
| board_steps | array | `[]` | 게시판 승인/처리 담당자(스텝) 사용자 목록 (uuid/name/email) |
| board_manager_ids | array | `[]` | board manager 식별자(uuid) 배열 |
| board_step_ids | array | `[]` | board step 식별자(uuid) 배열 |
| notify_author | boolean | `true` | 작성자 이메일 알림 |
| notify_admin_on_post | boolean | `true` | 관리자 이메일 알림 (게시글 등록 시) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| updated_at | string | `2026-07-08 11:02:10` | 최종 수정 일시 (수정 후 갱신됨) |
| permissions | object \| null | `null` | 게시판별 권한 매트릭스 (`include_permissions` 요청 시에만 채워짐) |
| category_post_counts | null | `null` | 분류별 게시글 개수 맵 (조건부) |
| posts_count | integer | `0` | 게시글 수 (집계) |
| user_abilities | null | `null` | 현재 사용자의 게시판별 세부 권한 맵 (`include_user_abilities` 요청 시에만 채워짐) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시판이 수정되었습니다.",
    "data": {
        "id": 12,
        "name": "API 문서 샘플 게시판",
        "slug": "apidoc-sample-board",
        "is_active": true,
        "type": "basic",
        "description": "",
        "per_page": 20,
        "per_page_mobile": 15,
        "order_by": "created_at",
        "order_direction": "DESC",
        "categories": [],
        "show_view_count": true,
        "secret_mode": "disabled",
        "use_comment": true,
        "use_reply": true,
        "max_reply_depth": 5,
        "reply_delete_policy": "cascade",
        "use_report": true,
        "comment_order": "ASC",
        "max_comment_depth": 10,
        "min_title_length": 2,
        "max_title_length": 200,
        "min_content_length": 10,
        "max_content_length": 10000,
        "min_comment_length": 2,
        "max_comment_length": 1000,
        "blocked_keywords": [],
        "use_file_upload": true,
        "max_file_size": 10,
        "max_file_count": 5,
        "allowed_extensions": [
            "jpg",
            "png",
            "pdf"
        ],
        "add_to_menu": null,
        "new_display_hours": 24,
        "board_managers": [],
        "board_steps": [],
        "board_manager_ids": [],
        "board_step_ids": [],
        "notify_author": true,
        "notify_admin_on_post": true,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 11:02:10",
        "permissions": null,
        "category_post_counts": null,
        "posts_count": 0,
        "user_abilities": null,
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없는 경우 |
| 403 | Forbidden | 권한 부여 상한 위반 (`본인이 보유하지 않았거나 더 넓은 범위의 권한은 부여할 수 없습니다.`) — `permissions` 로 역할이 바뀌는 게시판 권한을 요청자가 전체 범위로 갖지 않았거나, `board_manager_ids`·`board_step_ids` 명단이 바뀌는데 그 역할이 담은 게시판 권한을 요청자가 모두 갖지 않은 경우. 같은 요청의 다른 변경(이름·설정)도 저장되지 않는다. 역할·명단을 그대로 다시 보내는 저장은 검사하지 않는다 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 수정 처리 중 예외 (`게시판 수정에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 설정을 수정합니다. `auth:sanctum` + `sirsoft-board.boards.update` 권한이 필요하며, `UpdateBoardRequest` 로 검증된 값으로 이름/설명/제한값/권한 매트릭스 등을 갱신합니다. 슬러그와 타입은 생성 시 고정되므로 이 요청으로는 변경 대상이 아니며, 성공 시 갱신된 게시판 리소스를 반환합니다. 글 포함 복사로 채워지는 중인 복사본 게시판(1.3.4)은 복사가 끝날 때까지 수정할 수 없어 409 `sirsoft-board::messages.boards.copy_in_progress`(「글 데이터를 복사하는 중인 게시판입니다. 복사가 끝날 때까지 수정할 수 없습니다.」)로 응답합니다 — 반쯤 복사된 게시판이 `is_active` 로 공개되지 않게 하는 잠금이며, 수정 화면은 폼 데이터의 `copy_in_progress: true` 로 읽기 전용이 됩니다.


### POST /api/modules/sirsoft-board/admin/boards/{slug}/thumbnails/purge
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.thumbnails.purge -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.thumbnails.purge`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardThumbnailController@purge`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]+` | 게시판 슬러그 |
| cursor | body | string | 아니오 | `{디스크 순번 0·1}:{base64url}`, 최대 2048자 | 직전 응답의 `next_cursor`. 처음이면 생략 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.board.thumbnail_purge_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/boards/{slug}/thumbnails/purge HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "cursor": "예시값"
}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| deleted | integer | `12` | 이번 호출에서 지운 썸네일 파일 수(화면이 호출마다 더한다) |
| next_cursor | string \| null | `null` | 다음 호출에 넘길 커서. null 이면 끝 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "썸네일을 비웠습니다.",
    "data": {
        "deleted": 12,
        "next_cursor": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없는 경우 |
| 404 | Not Found | 게시판이 없는 경우 |
| 422 | Unprocessable Entity | 형식이 틀린 커서 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 이 게시판 첨부 이미지의 썸네일 파생본만 지웁니다(원본 첨부는 그대로, 다음에 열 때 다시 만들어집니다). 코어 원천별 비우기(`POST /api/admin/thumbnails/purge` 의 `source=sirsoft-board.attachment`, `scope={slug}`)와 같은 동작을 게시판 수정 권한으로 엽니다 — 환경설정 권한이 없는 게시판 관리자도 자기 게시판을 비울 수 있게. 시간 예산만큼만 걷고 `next_cursor` 를 돌려주므로 화면은 null 이 될 때까지 다시 부릅니다.


### GET /api/modules/sirsoft-board/admin/boards/{slug}/thumbnails/estimate
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.thumbnails.estimate -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.thumbnails.estimate`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardThumbnailController@estimate`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]+` | 게시판 슬러그 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/boards/{slug}/thumbnails/estimate HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| count | integer \| null | `12` | 지워질 썸네일 파일 수. 원격 저장소면 null |
| bytes | integer \| null | `524288` | 지워질 용량(바이트). 원격 저장소면 null |
| remote | boolean | `false` | 원격 저장소라 세지 않았으면 true |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "지울 썸네일 개수를 셌습니다.",
    "data": {
        "count": 12,
        "bytes": 524288,
        "remote": false
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.read`)이 없는 경우 |
| 404 | Not Found | 게시판이 없는 경우 |

<!-- @generated:end -->

**설명** 게시판 설정 › 게시글 탭의 「이 게시판 썸네일 비우기」 확인 창이 [비우기] 전에 부릅니다.


### GET /api/modules/sirsoft-board/admin/boards/{slug}/post-templates
- **라우트명**: `api.modules.sirsoft-board.admin.boards.post-templates.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostTemplateController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]+` | 게시판 슬러그 |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| items | array | `[{...}]` | 양식 목록. `sort_order` → `id` 오름차순(관리자 표와 글쓰기 드롭다운이 같은 순서를 본다) |
| items[].id | integer | `3` | 양식 ID |
| items[].board_id | integer | `7` | 게시판 ID |
| items[].name | object | `{"ko":"상품 문의","en":"Product Inquiry"}` | 다국어 원본. 관리자 양식 창의 언어 탭이 그대로 읽는다 |
| items[].localized_name | string | `상품 문의` | 요청 언어로 고른 이름(표의 「이름」 칸) |
| items[].content | string | `- 상품명:\n- 주문번호:` | 양식 본문 |
| items[].content_mode | string | `text` | `text` 또는 `html` |
| items[].is_default | boolean | `true` | 기본 양식 여부(게시판당 최대 1개) |
| items[].is_active | boolean | `true` | 사용 여부. 꺼진 양식은 사용자 응답에서 빠진다 |
| items[].sort_order | integer | `1` | 표시 순서 |
| items[].created_at | string | `2026-12-03 14:20` | 생성 시각(보는 사람의 표준시) |
| items[].updated_at | string | `2026-12-03 14:33` | 수정 시각 |
| max | integer | `20` | 게시판당 개수 상한(`config('sirsoft-board.limits.post_template_max')`) |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.read`)이 없거나 그 게시판이 읽기 범위 밖인 경우 |
| 404 | Not Found | 게시판이 없는 경우 |

**설명** 게시판 수정 화면 「양식」 탭의 표를 채웁니다. 꺼진 양식도 함께 싣습니다 — 운영자는 끈 양식을 보고 다시 켤 수 있어야 합니다(사용자 글쓰기 응답은 활성 양식만 받습니다). 양식은 게시판 설정의 일부라 새 권한 키를 만들지 않고 게시판 읽기 권한으로 엽니다(썸네일 비우기와 같은 선례).


### POST /api/modules/sirsoft-board/admin/boards/{slug}/post-templates
- **라우트명**: `api.modules.sirsoft-board.admin.boards.post-templates.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostTemplateController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]+` | 게시판 슬러그 |
| name | body | object | 예 | 로케일별 문자열, 각 100자 이하. 사이트 기본 언어 값은 필수 | 양식 이름(다국어) |
| content | body | string | 예 | 1~65535자 | 양식 본문 |
| content_mode | body | string | 아니오 | `text` \| `html` (기본 `text`) | 본문 형태 |
| is_default | body | boolean | 아니오 | 기본 `false` | 기본 양식으로 지정 |
| is_active | body | boolean | 아니오 | 기본 `true` | 사용 여부 |
| sort_order | body | integer | 아니오 | 0~65535 (기본 0) | 표시 순서 |

**응답 필드** (`data` 내부) — `index` 의 `items[]` 항목과 같은 모양 (201 Created)

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없거나 그 게시판이 수정 범위 밖인 경우 |
| 404 | Not Found | 게시판이 없는 경우 |
| 422 | Unprocessable Entity | 이름이 비었거나 100자 초과, 본문이 비었거나 65535자 초과, `content_mode` 가 화이트리스트 밖, **또는 게시판당 상한(기본 20개) 초과**(`errors.name` 에 상한 문구) |

**설명** `is_default` 를 참으로 보내면 같은 게시판의 다른 기본 양식이 같은 트랜잭션에서 꺼집니다 — 기본 양식은 게시판당 1개이고, DB 유니크 제약이 아니라 서비스가 보장합니다. `content_mode` 가 `html` 이면 본문이 저장 전에 코어 「본문 콘텐츠」 저장 규칙으로 걸러집니다(스크립트·폼 류 태그는 내용째 제거, 이벤트·`javascript:` 속성 제거) — 양식 본문은 그 게시판에 글을 쓰는 모든 사람의 글쓰기 화면에 깔리기 때문입니다. `text` 양식은 적은 그대로 저장되고 화면이 글자로 그립니다.


### PUT /api/modules/sirsoft-board/admin/boards/{slug}/post-templates/{postTemplate}
- **라우트명**: `api.modules.sirsoft-board.admin.boards.post-templates.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostTemplateController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]+` | 게시판 슬러그 |
| postTemplate | path | integer | 예 | 숫자 | 양식 ID |
| name | body | object | 아니오 | 보내면 등록과 같은 규칙 | 양식 이름(다국어) |
| content | body | string | 아니오 | 보내면 1~65535자 | 양식 본문 |
| content_mode | body | string | 아니오 | `text` \| `html` | 본문 형태 |
| is_default | body | boolean | 아니오 | — | 기본 양식으로 지정 |
| is_active | body | boolean | 아니오 | — | 사용 여부 |
| sort_order | body | integer | 아니오 | 0~65535 | 표시 순서 |

**응답 필드** (`data` 내부) — `index` 의 `items[]` 항목과 같은 모양

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없거나 그 게시판이 수정 범위 밖인 경우 |
| 404 | Not Found | 게시판이 없거나, **그 양식이 이 게시판의 것이 아닌 경우** |
| 422 | Unprocessable Entity | 보낸 칸이 등록과 같은 규칙을 어긴 경우 |

**설명** 보내지 않은 칸은 바꾸지 않습니다(부분 수정). 규칙은 등록 요청과 대칭이라, 수정 경로로 등록이 막는 값이 들어오지 않습니다. 양식 번호만으로 다른 게시판의 양식을 고치지 못하도록 slug 와 양식의 `board_id` 를 함께 봅니다 — 다른 게시판 것이면 404 입니다(글 첨부 업로드에서 같은 구멍이 있었던 선례). 본문을 함께 보내면 「이번에 저장되는 모드」로 걸러집니다.


### DELETE /api/modules/sirsoft-board/admin/boards/{slug}/post-templates/{postTemplate}
- **라우트명**: `api.modules.sirsoft-board.admin.boards.post-templates.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostTemplateController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]+` | 게시판 슬러그 |
| postTemplate | path | integer | 예 | 숫자 | 양식 ID |

**응답 필드** — `data` 없음. 성공 메시지(`sirsoft-board::messages.post_templates.delete_success`)만 돌아갑니다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없거나 그 게시판이 수정 범위 밖인 경우 |
| 404 | Not Found | 게시판이 없거나, 그 양식이 이 게시판의 것이 아닌 경우 |

**설명** 소프트 삭제가 없습니다 — 양식은 글·댓글과 달리 이력을 남길 대상이 아니라 설정의 일부입니다. 기본 양식을 지우면 그 게시판에 기본 양식이 없는 상태가 되고(허용), 그 뒤 글쓰기 본문은 종전처럼 빈 값입니다. 게시판을 지우면 그 게시판의 양식도 함께 지워집니다(`BoardService::deleteBoard` 가 명시로 지웁니다 — 마이그레이션의 FK CASCADE 는 안전망입니다).


### POST /api/modules/sirsoft-board/admin/boards/{board}/add-to-menu
<!-- @generated:start:api.modules.sirsoft-board.admin.boards.add-to-menu -->
- **라우트명**: `api.modules.sirsoft-board.admin.boards.add-to-menu`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardController@addToAdminMenu`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.boards.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| board | path | string | 예 | — | 대상 board의 식별자 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/boards/{board}/add-to-menu HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| menu | object | `{"name":{"ko":"API 문서 샘플 게시판 게시판","en":"API Doc Sample Bo…` | 이 게시판용으로 새로 생성된 관리자 사이드바 메뉴 항목 (name/slug/url/icon/parent_id/order 등 Menu 레코드 전체) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "관리자 메뉴에 추가되었습니다.",
    "data": {
        "menu": {
            "name": {
                "ko": "API 문서 샘플 게시판 게시판",
                "en": "API Doc Sample Board Board"
            },
            "slug": "board-apidoc-sample-board",
            "url": "/admin/board/apidoc-sample-board",
            "icon": "fas fa-clipboard-list",
            "parent_id": 15,
            "is_active": true,
            "extension_type": "module",
            "extension_identifier": "sirsoft-board",
            "order": 4,
            "updated_at": "2026-07-08T06:01:45.000000Z",
            "created_at": "2026-07-08T06:01:45.000000Z",
            "id": 27
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.boards.update`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 해당 게시판을 관리자 메뉴에 등록합니다. `auth:sanctum` + `sirsoft-board.boards.update` 권한이 필요하며, 관리자 사이드바에서 게시판별 관리 메뉴를 바로 진입할 수 있도록 메뉴 항목을 생성합니다. 이미 등록된 게시판이면 `MenuAlreadyExistsException` 이 발생해 중복 등록을 막습니다.


### GET /api/modules/sirsoft-board/boards
<!-- @generated:start:api.modules.sirsoft-board.boards.index -->
- **라우트명**: `api.modules.sirsoft-board.boards.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@index`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| limit | query | integer | 아니오 | min 0 | 게시판마다 함께 실을 최신글 개수 (기본 0 은 최신글 미포함, 10 을 넘으면 10 으로 맞춥니다) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명) |
| description | string | `` | 게시판 설명 (다국어 JSON) |
| posts_count | integer | `0` | posts 개수 (집계) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": 1,
            "name": "API 문서 샘플 게시판",
            "slug": "apidoc-sample-board",
            "description": "",
            "posts_count": 0,
            "abilities": {
                "can_create": true,
                "can_update": true,
                "can_delete": true
            }
        }
    ]
}
```

**에러 응답**

_에러 없음 (공개 조회 — 컨트롤러가 캐시된 조회 결과를 그대로 반환하며 인증·권한·검증 실패 외 도메인 특이 에러를 던지지 않습니다)._

<!-- @generated:end -->

**1.3.4 게시판 그룹** 응답 `data.boards[]` 마다 `group`(`id`·`slug`·`name`, 그룹 없으면 `null`)이 붙고, 요청자가 볼 수 있는 그룹이 하나라도 있으면 `meta.groups`(그룹 순서대로 `id`·`slug`·`name`·`description`·`main_url`)가 붙습니다. 그룹이 없거나 볼 그룹이 없으면 `meta` 는 전과 같습니다. 접근 제한 그룹의 게시판은 명단과 목록 보기 권한을 모두 만족하는 사람에게만 나옵니다.

**설명** 사용자 화면용 활성 게시판 목록을 경량으로 조회합니다. 전체 게시판 목록 페이지에서 사용하며, `id`/`name`/`slug`/`description`/`posts_count` 만 반환합니다. 호출자가 목록을 볼 수 있는(`sirsoft-board.{slug}.posts.list`, 1.3.4 전에는 `posts.read`) 게시판만 관리자가 정한 표시 순서(같은 순서는 만든 순서)로 돌려준다. 확장은 `sirsoft-board.board.filter_public_list_result` 로 결과를 바꿀 수 있다. `limit` 파라미터(0~10, 기본 0)를 주면 게시판별 최신글도 함께 담아주며(답변글·삭제·블라인드 제외), 활성화된 게시판만 노출됩니다.


### GET /api/modules/sirsoft-board/boards/board-menu
<!-- @generated:start:api.modules.sirsoft-board.boards.board-menu -->
- **라우트명**: `api.modules.sirsoft-board.boards.board-menu`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@boardMenu`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/board-menu HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| name | string | `테스트 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `test` | 게시판 슬러그 (URL/테이블명) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": 1,
            "name": "API 문서 샘플 게시판",
            "slug": "apidoc-sample-board"
        }
    ]
}
```

**에러 응답**

_에러 없음 (공개 조회 — 컨트롤러가 캐시된 조회 결과를 그대로 반환하며 인증·권한·검증 실패 외 도메인 특이 에러를 던지지 않습니다)._

<!-- @generated:end -->

**설명** 헤더/네비게이션 메뉴에 노출할 게시판 목록을 최소 필드(`id`/`name`/`slug`)로 반환합니다. 활성 게시판을 관리자가 정한 표시 순서(같은 순서는 만든 순서·id)로 캐시에서 꺼낸 뒤, 호출자가 목록을 볼 수 있는 게시판만 남깁니다(게시판 목록 `boards` 와 같은 기준 — 비회원에게 회원전용 게시판은 나오지 않습니다). 확장은 `sirsoft-board.board.filter_menu_list_result` 로 결과를 바꿀 수 있고, 리스너가 바꾼 값은 공용 캐시에 남지 않습니다.


### GET /api/modules/sirsoft-board/boards/popular
<!-- @generated:start:api.modules.sirsoft-board.boards.popular -->
- **라우트명**: `api.modules.sirsoft-board.boards.popular`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@popular`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| period | query | string | 아니오 | `today`, `week`, `month`, `year` | 집계 기간 (기본 `week`). `all` 은 `year` 로 처리하고, 그 밖의 값도 `year` 로 처리합니다 |
| limit | query | integer | 아니오 | min 0 | 반환할 게시글 수 (기본 20, 50 을 넘으면 50 으로 맞춥니다) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/popular HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| board_slug | string | `gallery` | 이 게시글이 속한 게시판의 slug (게시판 URL 식별자) |
| board_name | string | `갤러리` | 이 게시글이 속한 게시판의 이름 (현재 로케일로 해석된 표시명) |
| title | string | `일반 게시글 (이미지 있음)` | 제목 |
| excerpt | string | `이미지가 첨부된 일반 게시글입니다. 정상적으로 표시됩니다.` | 본문 요약 발췌 (HTML 태그 제거 후 앞 100자) |
| author | object | `{"id":1,"name":"관리자","email":null,"is_guest":false,…}` | 작성자 사용자 객체 (id/name/avatar/status — `email` 은 키만 두고 항상 `null`) |
| view_count | integer | `258` | view 개수 (집계) |
| comment_count | integer | `2` | comment 개수 (집계) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| created_at_formatted | string | `07-10` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| is_new | boolean | `false` | new 여부 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": 1,
            "board_slug": "apidoc-sample-board",
            "board_name": "API 문서 샘플 게시판",
            "title": "API 문서 샘플 게시글",
            "excerpt": "API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.",
            "author": {
                "id": 6,
                "name": "API 문서 샘플 사용자",
                "email": null,
                "is_guest": false,
                "avatar": null,
                "status": "active",
                "status_label": "활성"
            },
            "view_count": 44,
            "comment_count": 0,
            "created_at": "2026-07-08 10:41:34",
            "created_at_formatted": "4시간 전"
        }
    ]
}
```

**에러 응답**

_에러 없음 (공개 조회 — 컨트롤러가 캐시된 조회 결과를 그대로 반환하며 인증·권한·검증 실패 외 도메인 특이 에러를 던지지 않습니다)._

<!-- @generated:end -->

**설명** 조회수가 많은 인기 게시글 목록을 반환합니다. 홈/사이드바 위젯용 경량 조회로, `period`(today·week·month·year, 기본 week; `all` 은 하위 호환으로 year 로 매핑)로 기간을, `limit`(기본 20, 최대 50)으로 개수를 조절합니다. 결과는 캐시에서 제공됩니다. 이 캐시는 호출자 권한과 무관하게 채워져 모든 요청이 같은 값을 받으므로 작성자 이메일은 관리자·본인 여부와 관계없이 담지 않습니다(`author.email` 은 항상 `null`). 권한 범위가 「본인만」·「소유역할」이면 그 범위의 글(항목)만 담깁니다(1.2.1+).


### GET /api/modules/sirsoft-board/boards/popular-boards
<!-- @generated:start:api.modules.sirsoft-board.boards.popular-boards -->
- **라우트명**: `api.modules.sirsoft-board.boards.popular-boards`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@popularBoards`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| limit | query | integer | 아니오 | min 0 | 반환할 게시판 수 (기본 4, 20 을 넘으면 20 으로 맞춥니다) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/popular-boards HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `6` | 기본 키 (내부 식별자) |
| name | string | `Q&A` | 게시판명 (다국어 JSON) |
| slug | string | `qna` | 게시판 슬러그 (URL/테이블명) |
| description | string | `궁금한 점을 질문하고 답변을 받으세요` | 게시판 설명 (다국어 JSON) |
| posts_count | integer | `40` | posts 개수 (집계) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": 1,
            "name": "API 문서 샘플 게시판",
            "slug": "apidoc-sample-board",
            "description": "",
            "posts_count": 0
        }
    ]
}
```

**에러 응답**

_에러 없음 (공개 조회 — 컨트롤러가 캐시된 조회 결과를 그대로 반환하며 인증·권한·검증 실패 외 도메인 특이 에러를 던지지 않습니다)._

<!-- @generated:end -->

**설명** 게시글 수가 많은 인기 게시판 목록을 반환합니다. 홈 화면 등에서 활발한 게시판을 노출하는 데 사용하며, `limit`(기본 4, 최대 20)으로 개수를 조절합니다. 결과는 캐시에서 제공됩니다.


### GET /api/modules/sirsoft-board/boards/posts/recent
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.recent -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.recent`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@recentPosts`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| limit | query | integer | 아니오 | min 1 | 반환할 게시글 수 (기본 5, 1 보다 작으면 422, 50 을 넘으면 50 으로 맞춥니다). 빈 값(`?limit=`)은 지정하지 않은 것과 같게 기본 5 로 읽습니다 — 레이아웃 데이터소스의 개수 칸을 비워 둔 경우입니다. `group=true` 면 게시판마다 이 수 |
| boards | query | array\|string | 아니오 | 최대 20개, 항목마다 최대 255자, 중복 불가 | 조회할 게시판 슬러그. 배열(`boards[]=free`) 또는 쉼표로 이은 문자열(`boards=free,notice`). 지정하지 않으면 활성 게시판 전체. 없는 슬러그는 무시하고, 전부 없으면 빈 목록 |
| group | query | boolean | 아니오 | `true`/`false`/`1`/`0` | `true` 면 게시판별 묶음 구조로 반환 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/posts/recent?limit=10&boards=free,notice&group=true HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 기본 키 (내부 식별자) |
| board_slug | string | `apidoc-sample-board` | 게시글이 속한 게시판의 슬러그 (게시글 URL 구성용) |
| board_name | string | `API 문서 샘플 게시판` | 게시글이 속한 게시판의 다국어 이름 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| author_name | string | `API 문서 샘플 사용자` | 작성자 표시 이름 (회원은 회원명, 비회원은 입력한 이름) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| created_at_formatted | string | `방금 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| view_count | integer | `42` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reaction_total | integer | `0` | 게시판이 켠 활성 반응 유형의 반응 수 합계. 게시판이 반응을 껐거나 켠 유형이 없으면 이 키가 실리지 않습니다 |
| is_secret | boolean | `false` | secret 여부 |
| is_new | boolean | `true` | new 여부 |
| thumbnail_url | string\|null | `/api/modules/sirsoft-board/boards/free/attachment/GphsdhFwYiCG/preview` | 대표 이미지 주소. 이미지 첨부가 본문 첫 이미지보다 앞서고, 이미지가 없으면 `null`. 비밀글은 항상 `null` |

`group=true` 면 `data` 는 게시판별 묶음 배열입니다 — 항목마다 `board`(`slug`·`name`)와 `posts`(위 필드 구조)를 담고, 게시판 표시 순서대로 옵니다. **묶음 수는 요청한 게시판 수와 같지 않을 수 있습니다** — 호출자가 목록을 볼 수 없는 게시판(`posts.list` 없음)과 보일 글이 없는 게시판은 묶음 자체가 빠집니다(게시판 이름·slug 도 나가지 않습니다).

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "id": 1,
            "board_slug": "apidoc-sample-board",
            "board_name": "API 문서 샘플 게시판",
            "title": "API 문서 샘플 게시글",
            "author_name": "API 문서 샘플 사용자",
            "created_at": "2026-07-08 10:41:34",
            "created_at_formatted": "4시간 전",
            "view_count": 44,
            "comment_count": 0,
            "is_secret": "{MASKED}",
            "is_new": true,
            "thumbnail_url": null
        }
    ]
}
```

`group=true` 응답 예시:

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": [
        {
            "board": { "slug": "notice", "name": "공지사항" },
            "posts": [
                { "id": 3854, "board_slug": "notice", "title": "공지 제목", "thumbnail_url": null }
            ]
        },
        {
            "board": { "slug": "free", "name": "자유게시판" },
            "posts": [
                { "id": 3853, "board_slug": "free", "title": "자유 제목", "thumbnail_url": null }
            ]
        }
    ]
}
```

**에러 응답**

| 상태 | 조건 |
| --- | --- |
| 422 | `boards` 가 21개 이상, 항목이 문자열이 아니거나 255자를 넘음, 중복, `group` 이 불리언으로 해석되지 않음 |

<!-- @generated:end -->

**설명** 여러 게시판을 통합한 최근 게시글 목록을 반환합니다. 홈 화면의 최신글 위젯과 레이아웃 편집기의 「최신글」 블록이 사용하며, `limit`(기본 5, 최대 50)으로 개수를, `boards` 로 대상 게시판을, `group` 으로 응답 모양을 정합니다. 각 항목에는 게시판 슬러그/이름과 상대 시간(`created_at_formatted`), 신규 여부(`is_new`), 대표 이미지(`thumbnail_url`)가 함께 담깁니다.

결과는 캐시에서 제공되지만 **열람 권한은 캐시 밖에서 적용합니다** — 캐시에는 호출자와 무관한 안전집합만 담고, 꺼낸 뒤 게시판별 목록 보기 권한(`posts.list`)과 범위를 봅니다. 그래서 권한 범위가 「본인만」·「소유역할」이면 그 범위의 글만 담깁니다(1.2.1+). 그 필터로 결과가 요청 개수보다 적어지지 않도록 요청 개수보다 많이 조회해 두고, 필터를 적용한 뒤 개수를 맞춥니다. 권한 없는 게시판의 글만 최근에 몰려 있으면 요청 개수보다 적게 돌아올 수 있습니다.

대표 이미지 주소도 캐시에 담지 않고 응답 시점에 조립합니다 — 보호 글의 미리보기 주소는 한시 서명 주소이므로 공용 캐시에 담으면 만료되고 비열람자에게도 노출됩니다.


### GET /api/modules/sirsoft-board/boards/stats
<!-- @generated:start:api.modules.sirsoft-board.boards.stats -->
- **라우트명**: `api.modules.sirsoft-board.boards.stats`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@stats`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/stats HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| users | integer | `156` | 전체 회원 수 |
| boards | integer | `10` | 활성 게시판 수 |
| posts | integer | `116` | 전체 게시글 수 |
| comments | integer | `321` | 전체 댓글 수 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "users": 2,
        "boards": 1,
        "posts": 0,
        "comments": 0
    }
}
```

**에러 응답**

_에러 없음 (공개 조회 — 컨트롤러가 캐시된 조회 결과를 그대로 반환하며 인증·권한·검증 실패 외 도메인 특이 에러를 던지지 않습니다)._

<!-- @generated:end -->

**설명** 게시판 관련 집계 통계를 반환합니다. 홈 화면의 통계 카드 등에 사용하며, 회원 수·활성 게시판 수·전체 게시글 수·전체 댓글 수를 담아 캐시에서 제공하는 경량 조회 API입니다.


### GET /api/modules/sirsoft-board/boards/{slug}
<!-- @generated:start:api.modules.sirsoft-board.boards.show -->
- **라우트명**: `api.modules.sirsoft-board.boards.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `12` | 기본 키 (내부 식별자) |
| name | string | `API 문서 샘플 게시판` | 게시판명 (다국어 JSON) |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명) |
| is_active | boolean | `true` | active 여부 |
| type | string | `basic` | 게시판 타입 (basic, gallery, card 등) |
| description | string | `` | 게시판 설명 (다국어 JSON) |
| per_page | integer | `20` | 페이지당 게시글 수 (PC) |
| per_page_mobile | integer | `15` | 페이지당 게시글 수 (Mobile) |
| order_by | string | `created_at` | 정렬 기준 (created_at, view_count, title, author) |
| order_direction | string | `DESC` | 정렬 방향 (ASC, DESC) |
| categories | array | `[]` | 분류 목록 (배열) |
| show_view_count | boolean | `true` | 조회수 노출 |
| secret_mode | string | `disabled` | 비밀글 설정 (disabled: 사용안함, enabled: 사용함, always: 고정) |
| use_comment | boolean | `true` | 댓글 기능 사용 |
| use_reply | boolean | `true` | 게시글 답변 기능 사용 (댓글에 대한 답글 아님) |
| max_reply_depth | integer | `5` | 답변글 최대 깊이 (1~10) |
| reply_delete_policy | string | `cascade` | 답글 달린 글의 삭제 정책 (block: 답글이 살아 있으면 원글 삭제 차단, cascade: 원글 삭제 시 답글도 함께 소프트 삭제) |
| use_report | boolean | `true` | 게시글/댓글 신고 기능 사용 |
| comment_order | string | `ASC` | 댓글 정렬 순서 (ASC: 오름차순, DESC: 내림차순) |
| max_comment_depth | integer | `10` | 대댓글 최대 깊이 (1~10) |
| min_title_length | integer | `2` | 최소 제목 글자 수 |
| max_title_length | integer | `200` | 최대 제목 글자 수 |
| min_content_length | integer | `10` | 최소 게시글 글자 수 |
| max_content_length | integer | `10000` | 최대 게시글 글자 수 |
| min_comment_length | integer | `2` | 최소 댓글 글자 수 |
| max_comment_length | integer | `1000` | 최대 댓글 글자 수 |
| blocked_keywords | array | `[]` | 금지어 목록 (배열) |
| use_file_upload | boolean | `true` | 파일 업로드 사용 |
| max_file_size | integer | `10` | 최대 파일 크기 (MB) |
| max_file_count | integer | `5` | max file 개수 (집계) |
| allowed_extensions | array | `["jpg","jpeg","png","gif","pdf","zip"]` | 허용 확장자 배열 |
| add_to_menu | null | `null` | 관리자 메뉴 등록 여부 (폼 요청에서만 채워지는 토글 초기값 — 조회 응답에서는 항상 null) |
| new_display_hours | integer | `24` | 신규 게시글 표시 기간 (시간 단위) |
| board_managers | array | `[]` | 게시판 관리자로 지정된 사용자 목록 (manager 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_steps | array | `[]` | 게시판 승인/처리 담당자(스텝)로 지정된 사용자 목록 (step 역할 사용자의 uuid/name/email — 역할 기반 파생) |
| board_manager_ids | array | `[]` | board manager 식별자 배열 (연관 리소스 참조) |
| board_step_ids | array | `[]` | board step 식별자 배열 (연관 리소스 참조) |
| notify_author | boolean | `true` | 작성자 이메일 알림 (댓글, 대댓글, 답변글, 관리자 처리 시) |
| notify_admin_on_post | boolean | `true` | 관리자 이메일 알림 (게시글 등록 시) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| updated_at | string | `2026-07-07 09:34:50` | 최종 수정 일시 |
| permissions | object | `{"admin_posts_read":{"_key":"admin_posts_read","name":"ad…` | 연결된 권한 목록 (id/identifier/name — 역할 경유 권한 관계 파생) |
| category_post_counts | null | `null` | 분류별 게시글 개수 맵 (요청 시 조건부로만 채워지며, 미포함 시 null) |
| posts_count | integer | `0` | posts 개수 (집계) |
| user_abilities | null | `null` | 현재 사용자의 게시판별 세부 권한 맵 (can_read/can_write/can_read_secret/can_manage 등 — include_user_abilities 요청 시에만 채워지며 미포함 시 null) |
| abilities | object | `{"can_create":true,"can_update":true,"can_delete":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "성공적으로 처리되었습니다.",
    "data": {
        "id": 1,
        "name": "API 문서 샘플 게시판",
        "slug": "apidoc-sample-board",
        "is_active": true,
        "type": "basic",
        "description": "",
        "per_page": 20,
        "per_page_mobile": 15,
        "order_by": "created_at",
        "order_direction": "DESC",
        "categories": [],
        "show_view_count": true,
        "secret_mode": "{MASKED}",
        "use_comment": true,
        "use_reply": true,
        "max_reply_depth": 5,
        "reply_delete_policy": "cascade",
        "use_report": true,
        "comment_order": "ASC",
        "max_comment_depth": 10,
        "min_title_length": 2,
        "max_title_length": 200,
        "min_content_length": 10,
        "max_content_length": 10000,
        "min_comment_length": 2,
        "max_comment_length": 1000,
        "blocked_keywords": [],
        "use_file_upload": true,
        "max_file_size": 10,
        "max_file_count": 5,
        "allowed_extensions": [
            "jpg",
            "jpeg",
            "png",
            "gif",
            "pdf",
            "zip"
        ],
        "add_to_menu": null,
        "new_display_hours": 24,
        "board_managers": [],
        "board_steps": [],
        "board_manager_ids": [],
        "board_step_ids": [],
        "notify_author": true,
        "notify_admin_on_post": true,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 10:41:34",
        "permissions": {
            "admin_posts_read": {
                "_key": "admin_posts_read",
                "name": "admin.posts.read",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_posts_write": {
                "_key": "admin_posts_write",
                "name": "admin.posts.write",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_posts_read-secret": {
                "_key": "admin_posts_read-secret",
                "name": "admin.posts.read-secret",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_comments_read": {
                "_key": "admin_comments_read",
                "name": "admin.comments.read",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_comments_write": {
                "_key": "admin_comments_write",
                "name": "admin.comments.write",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_attachments_upload": {
                "_key": "admin_attachments_upload",
                "name": "admin.attachments.upload",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_attachments_download": {
                "_key": "admin_attachments_download",
                "name": "admin.attachments.download",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "admin_manage": {
                "_key": "admin_manage",
                "name": "admin.manage",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "posts_read": {
                "_key": "posts_read",
                "name": "posts.read",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "posts_write": {
                "_key": "posts_write",
                "name": "posts.write",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "posts_read-secret": {
                "_key": "posts_read-secret",
                "name": "posts.read-secret",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            },
            "comments_read": {
                "_key": "comments_read",
                "name": "comments.read",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "comments_write": {
                "_key": "comments_write",
                "name": "comments.write",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "attachments_upload": {
                "_key": "attachments_upload",
                "name": "attachments.upload",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user"
                ]
            },
            "attachments_download": {
                "_key": "attachments_download",
                "name": "attachments.download",
                "mode": "roles",
                "roles": [
                    "admin",
                    "user",
                    "guest"
                ]
            },
            "manager": {
                "_key": "manager",
                "name": "manager",
                "mode": "roles",
                "roles": [
                    "admin"
                ]
            }
        },
        "category_post_counts": null,
        "posts_count": 0,
        "user_abilities": null,
        "abilities": {
            "can_create": true,
            "can_update": true,
            "can_delete": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 사용자 화면에서 특정 게시판의 상세 설정을 조회합니다. 게시판 목록/글쓰기 진입 시 게시판 헤더와 규칙(제목/본문 길이, 파일 업로드, 댓글 설정 등)을 렌더링하는 데 사용합니다. 스코프 권한 검사 없이 조회하되, 게시판이 없거나 비활성 상태면 존재 여부를 숨기기 위해 404를 반환합니다.


### GET /api/modules/sirsoft-board/boards/{slug}/attachment/{hash}
<!-- @generated:start:api.modules.sirsoft-board.boards.attachment.download -->
- **라우트명**: `api.modules.sirsoft-board.boards.attachment.download`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\AttachmentController@download`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read` + `permission:sirsoft-board.{slug}.attachments.download`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| hash | path | string | 예 | — | 대상 리소스의 해시 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/attachment/{hash} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 JSON `data` 를 반환하지 않습니다. 성공 시 파일 바이너리를 `StreamedResponse` 로 스트리밍하며(`Content-Disposition: attachment`), JSON 봉투는 실패 시(404/403/500)에만 사용됩니다._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: application/octet-stream
Content-Disposition: attachment; filename="example.pdf"

(파일 바이너리 스트림)
```

실패 시(첨부 미존재):

```json
{
    "success": false,
    "message": "파일을 찾을 수 없습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`·`sirsoft-board.{slug}.attachments.download`)이 없거나 삭제글 첨부 등 접근이 차단된 경우 (`auth.scope_denied`) |
| 404 | Not Found | 게시판 슬러그 또는 해시에 해당하는 첨부가 없는 경우 (`파일을 찾을 수 없습니다.` / `게시판을 찾을 수 없습니다.`) |
| 500 | Internal Server Error | 파일 스트리밍 중 예외 (`파일 다운로드에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 해시로 지정한 첨부파일을 다운로드로 제공합니다(`Content-Disposition: attachment`). `sirsoft-board.{slug}.posts.read` 와 `sirsoft-board.{slug}.attachments.download` 권한이 모두 필요하며, 이미지 포함 모든 파일을 다운로드 방식으로 스트리밍합니다. 이미지의 인라인 미리보기는 별도의 preview 엔드포인트를 사용하고, 삭제글 첨부 등 접근 차단 시 403을 반환합니다.

**캐시**: 글 상태와 무관하게 항상 `Cache-Control: private` 로 냅니다(공유 캐시 저장 금지 — 운영 환경 `private, max-age={TTL}`, 그 외 `private, no-cache`). 다운로드 권한은 요청자마다 갈리므로(비회원을 권한에서 뺄 수 있다) 앞단 CDN 이나 프록시가 사본을 저장하면 권한 없는 방문자가 그 사본을 받고 다운로드 기록도 남지 않습니다. 검증자(`ETag`, `Last-Modified`)와 304 재검증은 그대로입니다. 미리보기 엔드포인트의 캐시 판정(비밀글, 삭제글, 블라인드 글만 `private`)은 바뀌지 않습니다. 판정은 서비스(`AttachmentService::getDownloadInfo()` 가 돌려주는 `private`)가 소유하고 컨트롤러는 그 값을 그대로 씁니다(값이 없으면 `private`).


### GET /api/modules/sirsoft-board/boards/{slug}/attachment/{hash}/preview
<!-- @generated:start:api.modules.sirsoft-board.boards.attachment.preview -->
- **라우트명**: `api.modules.sirsoft-board.boards.attachment.preview`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\AttachmentController@preview`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| hash | path | string | 예 | — | 대상 리소스의 해시 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/attachment/{hash}/preview HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 JSON `data` 를 반환하지 않습니다. 성공 시 이미지 바이너리를 원본 MIME 타입으로 인라인 응답하며, 레이아웃 캐시 TTL(`cache.layout_ttl`, 기본 86400초) 기반 캐싱 헤더가 포함됩니다. JSON 봉투는 실패 시(400/403/404/500)에만 사용됩니다._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: image/png
Cache-Control: public, max-age=86400

(이미지 바이너리)
```

실패 시(이미지가 아닌 파일 요청):

```json
{
    "success": false,
    "message": "이미지 파일만 미리보기가 가능합니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 대상 첨부가 래스터 이미지가 아닌 경우 — SVG 포함 (`이미지 파일만 미리보기가 가능합니다.`) |
| 403 | Forbidden | 삭제글 첨부 등 접근이 차단된 경우 (`auth.scope_denied`) |
| 404 | Not Found | 게시판 슬러그 또는 해시에 해당하는 첨부가 없는 경우 (`파일을 찾을 수 없습니다.` / `게시판을 찾을 수 없습니다.`) |
| 500 | Internal Server Error | 미리보기 처리 중 예외 (`이미지 미리보기에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 해시로 지정한 이미지 첨부파일을 인라인 미리보기로 제공합니다. 게시글 본문 내 이미지 표시용이라 비회원도 접근할 수 있으며(권한 체크 없음), 래스터 이미지(JPEG·PNG·GIF·WebP 등)가 아닌 파일(SVG 포함) 요청 시 400을 반환합니다(KVE-2026-2366). 응답에는 `X-Content-Type-Options: nosniff` 가 붙습니다. 응답에는 레이아웃 캐시 TTL(기본 24시간) 기반 캐싱 헤더가 포함되고, 삭제글·비밀글 첨부 등 차단 대상은 403을 반환합니다.

브라우저 `<img src>` 는 Authorization 헤더를 실을 수 없으므로, 비밀글·삭제글의 열람 권한자에게 직렬화되는 상세 응답의 `preview_url` 에는 `expires`·`signature` 쿼리가 붙은 **한시 서명 URL** 이 실리며, 이 엔드포인트는 유효한 서명을 열람 권한과 동등한 자격으로 허용합니다. 서명이 변조·만료된 요청은 종전과 동일하게 403 으로 차단됩니다. 정상글의 `preview_url` 은 무서명 공개 경로입니다. 사이트를 하위 폴더(예: `/g7`)에 설치하면 이 서명 URL 은 설치 폴더 접두사를 실은 경로(`/g7/api/…`)로 내려간다 — 서명은 접두사를 뺀 경로에 걸리고 검증도 접두사를 뺀 요청 경로로 하므로, 그 주소 그대로 열면 서명이 유효하다.

**캐시**: 비밀글·삭제글·블라인드 글의 첨부와 서명으로 연 원본은 `Cache-Control: private` 로 냅니다(공유 캐시 저장 금지 — 운영 환경 `private, max-age={TTL}`, 그 외 `private, no-cache`). 정상글 원본은 종전과 같습니다.

**썸네일 (코어 7.2.0+)**: 쿼리에 규격을 붙이면 콘텐츠 상태 게이트를 지난 뒤 환경설정 > 업로드 「썸네일 규격」 크기로 줄인 이미지를 냅니다. 둘 다 없으면 원본입니다. 게시판 첨부는 권한이 걸린 원본이라 썸네일은 항상 `Cache-Control: private` 이고, 게이트에 막히는 요청은 썸네일을 붙여도 원본과 같은 403 입니다. 서명은 `size`·`w` 를 빼고 검증하므로 서명 주소 뒤에 `size` 를 덧붙여도 유효합니다(변조·만료는 그대로 403).

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| size | query | string | 아니오 | 규격 이름 (`xs`·`sm`·`md`·`lg`·`xl`·`og`·확장·운영자 규격) | 그 규격으로 줄인 이미지. `w` 보다 우선 |
| w | query | integer | 아니오 | 1~10000 | 「숫자 요청 대상」 규격 중 가로가 이 값 이상인 가장 작은 규격(없으면 가장 큰 규격) |

| 응답 헤더 | 값 | 의미 |
| --- | --- | --- |
| `X-G7-Thumbnail` | `hit` · `miss` | 썸네일을 냄 — 이미 있던 파일(`hit`) 또는 이번에 만든 파일(`miss`) |
| `X-G7-Thumbnail` | `bypass:{사유}` | 썸네일을 요청했지만 원본을 냄. 사유: `disabled`·`no-engine`·`not-raster`·`animated`·`unknown-preset`(미정의 규격·배열 파라미터·같은 키 두 번)·`smaller-than-preset`·`rate-limited`·`too-large`·`error` |

`size`·`w` 를 붙이지 않은 요청에는 이 헤더가 없습니다. 자세한 규약은 [이미지 썸네일](../../../../../docs/backend/image-thumbnails.md) 문서를 봅니다.


### POST /api/modules/sirsoft-board/boards/{slug}/attachments
<!-- @generated:start:api.modules.sirsoft-board.boards.attachments.upload -->
- **라우트명**: `api.modules.sirsoft-board.boards.attachments.upload`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\AttachmentController@upload`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.attachments.upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| file | body | file | 예 | 게시판 허용 확장자 · 최대 용량 | 업로드 파일. **파일 이름의 확장자와 내용으로 추론한 형식이 모두** 게시판 허용 확장자에 들어야 한다(md·log·csv·tsv 처럼 원래 일반 텍스트인 형식은 허용 목록에 있으면 통과). 이름이 허용 밖이면 「허용되지 않은 파일 형식입니다」, 내용이 맞지 않으면(예: SVG 내용의 `x.png`) 「파일 내용이 허용된 형식과 일치하지 않습니다」, 0바이트면 「빈 파일(0바이트)은 올릴 수 없습니다」로 422 |
| post_id | body | integer | 아니오 | min 1 | post 식별자 |
| collection | body | string | 아니오 | max 100, `content_media` 제외 | 첨부 컬렉션 그룹명 (첨부를 용도별로 묶는 키, 미지정 시 default). 예약 컬렉션 `content_media`(본문 미디어)는 422 — 전용 업로드로만 올린다 |
| temp_key | body | string | 아니오 | UUID 또는 `temp_<숫자>_<36진수 소문자>`(7.0.x 화면 꼴) · max 64 | 게시글 저장 전 임시 업로드를 묶는 키 (`post_id` 와 함께 생략하면 서버가 UUID 를 발급. post_id가 없을 때 첨부를 임시로 그룹핑, 저장 시 게시글에 연결) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.attachment.upload_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/attachments HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: multipart/form-data; boundary=----G7ExampleBoundary

------G7ExampleBoundary
Content-Disposition: form-data; name="file"; filename="example.pdf"
Content-Type: application/octet-stream

(바이너리 파일 내용)
------G7ExampleBoundary
Content-Disposition: form-data; name="post_id"

1
------G7ExampleBoundary
Content-Disposition: form-data; name="collection"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="temp_key"

5f0c3a3e-1b2c-4d5e-8f90-a1b2c3d4e5f6
------G7ExampleBoundary--
```

**응답 필드** (`data` 내부)

_단건 응답: FileUploader 컴포넌트가 `response.data?.data` 형식을 기대하므로, 업로드된 첨부 객체는 `data.data` 한 단계 더 안쪽에 담깁니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data.id | integer | `155` | 첨부파일 기본 키 (내부 식별자) |
| data.hash | string | `apidocsmpl1` | 첨부파일 해시 (다운로드/미리보기 URL의 식별자) |
| data.original_filename | string | `example.pdf` | 업로드 당시의 원본 파일명 |
| data.stored_filename | string | `20260708_ab12cd34.pdf` | 스토리지에 저장된 실제 파일명 |
| data.mime_type | string | `application/pdf` | 파일 MIME 타입 |
| data.size | integer | `102400` | 파일 크기 (바이트) |
| data.url | string | `/api/modules/sirsoft-board/boards/{slug}/attachment/{hash}` | 첨부 접근 URL (AttachmentService::getUrl 산출) |
| data.order | integer | `0` | 첨부 표시 순서 (reorder 로 갱신) |
| data.created_at | string | `2026-07-08 10:41:34` | 업로드 일시 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "파일이 업로드되었습니다.",
    "data": {
        "data": {
            "id": 155,
            "hash": "apidocsmpl1",
            "original_filename": "example.pdf",
            "stored_filename": "20260708_ab12cd34.pdf",
            "mime_type": "application/pdf",
            "size": 102400,
            "url": "/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1",
            "order": 0,
            "created_at": "2026-07-08 10:41:34"
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.attachments.upload`)이 없거나, 게시판의 파일 업로드 설정이 꺼진 경우 (`이 게시판에서는 파일 업로드가 비활성화되어 있습니다.`) |
| 404 | Not Found | 게시판 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 글 번호(`post_id`)와 비밀번호(`password`)를 함께 실어 보낸 요청이 같은 IP 에서 분당 10회를 넘은 경우 — 비밀번호 확인 요청과 합산한다. 비밀번호가 없는 요청은 세지 않는다 (`Retry-After` 헤더에 남은 초, 1.2.4) |
| 500 | Internal Server Error | 파일 저장 중 예외 (`파일 업로드에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글 작성/수정 폼에서 단일 파일을 업로드합니다. `optional.sanctum` + `sirsoft-board.{slug}.attachments.upload` 권한이 필요하며(비회원 권한이 있으면 비회원도 올린다), 게시판의 파일 업로드 설정이 꺼져 있으면 403을 반환합니다. 파일 1개당 용량 상한은 게시판의 `max_file_size`, 비어 있으면 게시판 환경설정 기본값, 그것도 없으면 10MB 순으로 정해지며(게시글 저장 검증과 같은 기준) 초과 시 422를 반환합니다. 게시글 저장 전 임시 업로드를 위해 `temp_key` 로 묶어두거나 `post_id` 로 기존 글에 바로 연결할 수 있고, 성공 시 FileUploader 컴포넌트가 기대하는 `data.data` 형식으로 첨부 메타(해시·URL·순서 등)를 201로 반환합니다.

**소유 규칙 (1.2.3+)**

- `post_id` 로 기존 글에 붙이면 그 글이 **이 게시판 글**이어야 하고(아니면 404 「게시글을 찾을 수 없습니다」), 글 수정과 같은 판정을 통과해야 한다(아니면 403 「수정 권한이 없습니다」) — 게시판 관리자·회원 글 작성자 본인·비회원 글은 비밀번호 확인 뒤 받은 검증 토큰(`X-Board-Post-Verify-Token` 헤더 또는 `verification_token`, 업로드가 소비하지 않음) 또는 `password`.
- 응답 `data.data.temp_key` 는 올린 사람에게만 주는 임시 키다(키 없이 올렸으면 서버가 만든 키, `post_id` 업로드는 null). 비회원은 글 저장에서 첨부 번호(`attachment_ids`)로 이을 때 이 키를 `temp_key` 로 함께 보내야 한다 — 번호만으로는 잇지 않는다.
- 임시 첨부를 글에 잇는 것은 이 게시판에 올린 임시 첨부(`{slug}/temp/…`)뿐이고, 회원은 본인 업로드, 비회원은 비회원 업로드만 잇는다.
- 첨부 개수 상한은 예약 컬렉션(`content_media`)을 뺀 모든 컬렉션을 센다.


### PATCH /api/modules/sirsoft-board/boards/{slug}/attachments/reorder
<!-- @generated:start:api.modules.sirsoft-board.boards.attachments.reorder -->
- **라우트명**: `api.modules.sirsoft-board.boards.attachments.reorder`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\AttachmentController@reorder`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.attachments.upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| order | body | array | 예 | min 1 | 첨부 순서 항목 배열 (각 항목은 {id, order} — 첨부 ID별 새 순서 값) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.attachment.reorder_validation_rules`).

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/boards/{slug}/attachments/reorder HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: application/json

{
    "order": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만). 컨트롤러가 `success('...attachment.reorder_success')` 를 데이터 없이 호출합니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "첨부파일 순서가 변경되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.attachments.upload`)이 없는 경우 |
| 404 | Not Found | 게시판 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 순서 갱신 실패 또는 처리 중 예외 (`첨부파일 순서 변경에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글에 첨부된 파일들의 표시 순서를 재정렬합니다. `auth:sanctum` + `sirsoft-board.{slug}.attachments.upload` 권한이 필요하며, FileUploader 가 보낸 `[{id, order}]` 배열을 받아 각 첨부의 순서 값을 갱신합니다. 자기가 올린 첨부만 순서를 바꿀 수 있고, 다른 사람의 첨부나 다른 게시판의 첨부가 하나라도 섞이면 요청 전체를 403 으로 거부합니다. 아직 글에 붙지 않은 임시 첨부(저장이 실패한 글쓰기 화면에 남은 첨부)도 그 게시판에서 올린 것이면 대상이며, 임시 첨부는 올린 사람만 다룰 수 있습니다(남의 임시 첨부는 403).


### DELETE /api/modules/sirsoft-board/boards/{slug}/attachments/{id}
<!-- @generated:start:api.modules.sirsoft-board.boards.attachments.destroy -->
- **라우트명**: `api.modules.sirsoft-board.boards.attachments.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\AttachmentController@destroy`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.attachments.upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/boards/{slug}/attachments/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만). 컨트롤러가 `success('...attachment.delete_success')` 를 데이터 없이 호출합니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "파일이 삭제되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.attachments.upload`)이 없거나, 해당 첨부의 삭제 권한(소유자/관리자)이 없는 경우 (`파일 삭제 권한이 없습니다.`) |
| 404 | Not Found | 게시판 또는 첨부파일이 없는 경우 (`파일을 찾을 수 없습니다.`) |
| 500 | Internal Server Error | 삭제 처리 중 예외 (`파일 삭제에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 첨부파일을 삭제합니다. `auth:sanctum` + `sirsoft-board.{slug}.attachments.upload` 권한이 필요하며, 서비스의 `canDelete` 로 현재 사용자가 해당 첨부의 소유자(작성자)인지 확인한 뒤 삭제합니다. 권한이 없으면 403을 반환합니다. 아직 글에 붙지 않은 임시 첨부(저장이 실패한 글쓰기 화면에 남은 첨부)도 그 게시판에서 올린 것이면 대상이며, 임시 첨부는 올린 사람만 다룰 수 있습니다(남의 임시 첨부는 403). 글 추가 항목의 파일은 비회원 글쓴이도 비밀번호 확인 토큰(`X-Board-Post-Verify-Token` 헤더)으로 지울 수 있습니다.


### POST /api/modules/sirsoft-board/boards/{slug}/comments/{commentId}/react
<!-- @generated:start:api.modules.sirsoft-board.boards.comments.react -->
- **라우트명**: `api.modules.sirsoft-board.boards.comments.react`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ReactionController@reactToComment`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.posts.read|sirsoft-board.{slug}.comments.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| commentId | path | integer | 예 | — | 대상 comment의 식별자 |
| reaction_type_id | body | integer | 예 | 존재하는 활성 유형이면서 게시판이 켠(`active_reaction_types`) 유형 | 반응 유형 ID. 지금 내 반응과 같은 유형이면 해제, 다른 유형이면 전환합니다 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/comments/{commentId}/react HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reaction_type_id": 1
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| action | string | `add` | 수행된 동작. `add`(새 반응), `change`(다른 유형으로 전환), `remove`(같은 유형 재요청으로 해제) |
| my_reaction_type_id | integer | `1` | 처리 후 내 반응 유형 ID. 해제(`remove`)했으면 `null` |
| reaction_counts | object | `{"1":18,"2":2}` | 처리 직후 대상의 유형별 반응 수. 키는 유형 ID 문자열이며, 한 번 집계에 나타난 유형은 0건이 되어도 키가 남습니다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "반응을 남겼습니다.",
    "data": {
        "action": "add",
        "my_reaction_type_id": 1,
        "reaction_counts": {
            "1": 18,
            "2": 2
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read|sirsoft-board.{slug}.comments.read`)이 없는 경우 (둘 다 있어야 합니다) |
| 403 | Forbidden | 댓글 또는 부모 글이 조회 권한 범위(「본인만」 또는 「소유역할」) 밖인 경우 (`auth.scope_denied`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없거나 (`게시판을 찾을 수 없습니다: {slug}`), 댓글이 그 게시판 소속이 아니거나 없거나 (`댓글을 찾을 수 없습니다.`), 부모 글이 없는 경우 (`게시글을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | `reaction_type_id` 가 없거나 정수가 아니거나 게시판이 켜지 않은 유형인 경우 (`errors` 에 필드별 메시지) |
| 422 | Unprocessable Entity | 반응 또는 댓글 반응이 꺼진 게시판 (`이 게시판은 반응 기능이 비활성화되어 있습니다.`), 삭제되었거나 블라인드된 댓글 (`삭제되었거나 숨김 처리된 대상에는 반응할 수 없습니다.`), 본인 댓글 (`본인 댓글에는 반응할 수 없습니다.`), 열람할 수 없는 비밀글의 댓글이나 비밀 댓글 (`열람 권한이 없는 비밀글에는 반응할 수 없습니다.`). `errors.code` 는 `reaction_not_allowed` |
| 500 | Internal Server Error | 처리 실패 (`반응 처리에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 댓글에 반응을 남깁니다. 등록, 전환, 해제를 이 엔드포인트 하나가 처리하며 규칙과 응답 모양은 게시글 반응과 같습니다. 게시판이 `use_reaction` 과 `use_comment_reaction` 을 둘 다 켰을 때만 동작하고, 7.1.0 부터 그 게시판의 글 읽기 권한과 댓글 읽기 권한(`posts.read`, `comments.read`)이 모두 있어야 합니다. 삭제되었거나 블라인드된 댓글과 본인 댓글에는 반응할 수 없습니다. 비회원이 단 댓글(`user_id` 가 없음)은 본인 판정을 하지 않으므로 반응할 수 있습니다. 비밀글의 댓글은 글 본문을, 비밀 댓글은 그 댓글 본문을 열람할 수 있어야 하며, 판정은 댓글 목록과 같은 `SecretContentGate` 가 합니다. 쓸 수 있는 유형은 게시글 반응과 같은 게시판의 `active_reaction_types` 를 공유합니다. 카운트는 댓글 테이블(`board_comments`)의 `reaction_counts` 에 유형 ID 키로 다시 집계됩니다. 반응 기능 전반의 안내는 [reaction.md](reaction.md) 에 있습니다.


### POST /api/modules/sirsoft-board/boards/{slug}/comments/{commentId}/reports
<!-- @generated:start:api.modules.sirsoft-board.boards.comments.reports.store -->
- **라우트명**: `api.modules.sirsoft-board.boards.comments.reports.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ReportController@storeCommentReport`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.posts.read|sirsoft-board.{slug}.comments.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| commentId | path | integer | 예 | — | 대상 comment의 식별자 |
| reason_type | body | string | 예 | — | 신고 사유 유형 (ReportReasonType Enum 값 중 하나 — 스팸/욕설 등) |
| reason_detail | body | string | 예 | min 1, max 1000 | 신고 사유 상세 설명 (1~1000자) |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/comments/{commentId}/reports HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason_type": "예시값",
    "reason_detail": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (접수된 신고 케이스 = `ReportResource`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 신고 케이스 기본 키 (boards_reports 1행 = 1케이스) |
| board_id | integer | `1` | 신고가 접수된 게시판 식별자 |
| board | object | `{"id":1,"name":"API 문서 샘플 게시판","slug":"apidoc-sample-board","title":null,"current_status":null,"deleted_at":null}` | 게시판 정보 (id/name/slug + 신고 대상 제목·현재 상태·삭제 일시) |
| target_type | string | `comment` | 신고 대상 유형 (`post` 게시글 / `comment` 댓글 — ReportType Enum 값) |
| target_type_label | string | `댓글` | 신고 대상 유형의 표시 라벨 |
| target_id | integer | `760` | 신고 대상(댓글) 식별자 |
| post_id | integer | `237` | 신고 대상 댓글이 속한 게시글 식별자 |
| content | null | `null` | 신고 대상 본문 (상세 조회 라우트에서만 채워지며, 접수 응답에서는 null) |
| content_mode | string | `text` | 신고 대상 본문 편집 모드 (html / text) |
| content_preview | string | `API 문서 샘플 댓글입니다.` | 신고 대상 본문 미리보기 (앞 100자 — 목록/접수 응답용) |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자","email":"apidoc-sample-user@example.com","is_guest":false}` | 신고 대상의 작성자 (비회원이면 `is_guest: true`, name 은 `비회원`) |
| reporter | object \| null | `{"uuid":"…","name":"신고자","email":"reporter@example.com","is_guest":false}` | 최초 신고자 (첫 번째 신고 로그 기준) |
| reason_type | string | `spam` | 대표 신고 사유 유형 (abuse, hate_speech, spam, copyright, privacy, misinformation, sexual, violence, other) |
| reason_type_label | string | `스팸/광고` | 대표 신고 사유의 표시 라벨 |
| status | string | `pending` | 신고 케이스 처리 상태 (ReportStatus Enum 값 — 접수 직후 `pending`) |
| status_label | string | `대기` | 처리 상태의 표시 라벨 |
| status_variant | string | `warning` | 처리 상태의 UI 배지 변형값 |
| processor | null | `null` | 처리 관리자 (uuid/name — 미처리 시 null) |
| processed_at | null | `null` | 처리 일시 (미처리 시 null) |
| metadata | null | `null` | 신고 메타(IP/User-Agent) — 상세 조회 라우트에서만 노출, 접수 응답에서는 null |
| report_count | null | `null` | 케이스 누적 신고 건수 (목록 그룹 조회에서만 채워짐) |
| last_reported_at | string | `2026-07-08 10:41:34` | 마지막 신고 일시 — 이 케이스에 들어온 가장 늦은 신고 시각(추가 신고·재접수 때마다 갱신). 목록 정렬·기간 거르개 기준 |
| is_reactivated | boolean | `false` | 반려/중단 후 재접수된 케이스인지 여부 |
| target_status | null | `null` | 신고 대상의 현재 상태 (목록 그룹 조회에서만 채워짐) |
| target_trigger_type | null | `null` | 신고 대상 상태 변경 주체 (목록 그룹 조회에서만 채워짐) |
| target_status_label | null | `null` | 신고 대상 상태 표시 라벨 (목록 그룹 조회에서만 채워짐) |
| created_at | string | `2026-07-08 10:41:34` | 신고 케이스 생성 일시 |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 신고의 신고자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_view":false,"can_manage":false}` | 현재 사용자의 신고 조회/관리 권한 맵 (`sirsoft-board.reports.view` / `.manage`) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "신고가 접수되었습니다.",
    "data": {
        "id": 1,
        "board_id": 1,
        "board": {
            "id": 1,
            "name": "API 문서 샘플 게시판",
            "slug": "apidoc-sample-board",
            "title": null,
            "current_status": null,
            "deleted_at": null
        },
        "target_type": "comment",
        "target_type_label": "댓글",
        "target_id": 1,
        "post_id": 1,
        "content": null,
        "content_mode": "text",
        "content_preview": "API 문서 샘플 댓글입니다.",
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "is_guest": false
        },
        "reporter": null,
        "reason_type": null,
        "reason_type_label": null,
        "status": "pending",
        "status_label": "대기",
        "status_variant": "warning",
        "processor": null,
        "processed_at": null,
        "metadata": null,
        "report_count": null,
        "last_reported_at": "2026-07-08 10:41:34",
        "is_reactivated": false,
        "target_status": null,
        "target_trigger_type": null,
        "target_status_label": null,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 10:41:34",
        "is_owner": true,
        "abilities": {
            "can_view": false,
            "can_manage": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 게시판의 신고 기능이 꺼진 경우(`이 게시판은 신고 기능이 비활성화되어 있습니다.`), 본인이 작성한 댓글 신고(`본인이 작성한 글은 신고할 수 없습니다.`), 블라인드/삭제된 대상 신고(`신고할 수 없는 대상입니다.`) |
| 403 | Forbidden | 댓글 조회 또는 부모 글 조회 권한 범위 밖 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | 게시판 슬러그에 해당하는 게시판이 없는 경우 |
| 409 | Conflict | 동일 대상에 이미 신고한 이력이 있는 경우 (`이미 신고한 내역이 있습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 신고 접수 중 예외 (`신고 접수에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 특정 댓글을 신고합니다. 신고는 회원 전용이라 컨트롤러가 `AuthBaseController` 를 상속해 로그인 사용자만 호출할 수 있으며, 게시판의 신고 기능이 꺼져 있으면 403을 반환합니다. 본인 댓글 신고, 블라인드/삭제된 대상 신고, 내용을 볼 수 없는 댓글(남의 비밀 댓글, 볼 수 없는 글에 달린 댓글) 신고(1.3.3)는 403으로 차단되고, 이미 신고한 대상이면 409(중복)로 응답합니다. 신고 사유 유형(`reason_type`)과 상세(`reason_detail`)를 받아 신고를 접수하며 사용자 활동 로그를 남깁니다. 7.1.0 부터 그 게시판의 글·댓글 읽기 권한(`posts.read` + `comments.read`)이 모두 있어야 합니다(없으면 403).

**응답 본문** 댓글 신고 생성 응답에도 대상 댓글 본문(`content` · `content_preview`)이 실리지 않습니다(`null`). 본문 미리보기는 관리자 신고 목록·상세에서만 제공합니다.

### POST /api/modules/sirsoft-board/boards/{slug}/comments/{commentId}/verify-password
<!-- @generated:start:api.modules.sirsoft-board.boards.comments.verify-password -->
- **라우트명**: `api.modules.sirsoft-board.boards.comments.verify-password`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\CommentController@verifyPassword`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.comments.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| commentId | path | integer | 예 | — | 대상 comment의 식별자 |
| password | body | string | 예 | — | 비회원 댓글 작성 시 입력한 비밀번호 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/comments/{commentId}/verify-password HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| verified | boolean | `true` | 비밀번호 검증 성공 여부 (성공 응답에서는 항상 true) |
| comment_id | integer | `760` | 검증 대상 댓글 식별자 |
| verification_token | string | `G7xk3mQ8pRt1vZ...` (32자 랜덤 문자열) | 이후 수정/삭제 요청에서 비밀번호 대신 사용하는 임시 검증 토큰 |
| expires_at | string | `2026-07-08T11:41:34+09:00` | 검증 토큰 만료 시각 (ISO 8601 — 발급 후 1시간) |

> 참고: 이 엔드포인트는 요청 본문에 `password`(문자열, 필수)를 함께 받습니다 (컨트롤러의 인라인 검증).

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "비밀번호가 확인되었습니다.",
    "data": {
        "verified": true,
        "comment_id": 1,
        "verification_token": "G7xk3mQ8pRt1vZaB4cD6eF8gH0iJ2kL4",
        "expires_at": "2026-07-08T11:41:34+09:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 대상이 비회원 댓글이 아닌 경우 (회원 댓글은 비밀번호 검증 대상 아님) |
| 401 | Unauthorized | 비밀번호가 일치하지 않는 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.comments.write`)이 없는 경우 |
| 404 | Not Found | 댓글이 없는 경우 (`댓글을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | `password` 누락 등 검증 실패 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 같은 IP 에서 비밀번호 확인 요청이 분당 10회를 넘은 경우 — 비밀글·스레드·글 수정용·댓글 비밀번호 확인을 합산한다 (`Retry-After` 헤더에 남은 초) |
| 500 | Internal Server Error | 검증 처리 중 예외 |

<!-- @generated:end -->

**설명** 비회원이 작성한 댓글의 수정/삭제 권한을 확인하기 위해 비밀번호를 검증합니다. `auth:sanctum` + `sirsoft-board.{slug}.comments.write` 권한이 필요하며, 대상이 비회원 댓글이 아니면 400, 비밀번호가 틀리면 401을 반환합니다. 검증 성공 시 1시간 유효한 임시 토큰(`verification_token`)을 발급해 이후 수정/삭제 요청에서 비밀번호 재입력 없이 사용하도록 합니다.


### POST /api/modules/sirsoft-board/boards/{slug}/content-media
<!-- @generated:start:api.modules.sirsoft-board.boards.content-media.upload -->
- **라우트명**: `api.modules.sirsoft-board.boards.content-media.upload`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ContentMediaController@upload`
- **인증/권한**: `optional.sanctum` + `permission:user,sirsoft-board.{slug}.attachments.upload` (비회원 포함) · `throttle:60,1,sirsoft-board.content-media`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 게시판 slug |
| file | body | file | 예 | 게시판 본문 미디어 정책의 종류·확장자·파일당 크기 | 본문에 넣을 이미지·동영상·오디오. 형식은 파일 내용으로 판정한다(이름만 바꾼 파일은 거부) |
| temp_key | body | string | 예 | UUID | 글쓰기 화면의 임시 키. 글 저장 때 같은 키를 보내야 본문이 참조한 미디어가 글에 이어진다 |
| post_id | body | integer | 아니오 | min 1 | 기존 글 편집 중이면 그 글 번호 — 그 글을 고칠 수 있는지 본다(아니면 403, 다른 게시판 글이면 404) |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/content-media HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: multipart/form-data; boundary=----G7ExampleBoundary

------G7ExampleBoundary
Content-Disposition: form-data; name="file"; filename="example.pdf"
Content-Type: application/octet-stream

(바이너리 파일 내용)
------G7ExampleBoundary
Content-Disposition: form-data; name="temp_key"

예시값
------G7ExampleBoundary
Content-Disposition: form-data; name="post_id"

1
------G7ExampleBoundary--
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data.id | integer | `812` | 본문 미디어 행 번호 |
| data.hash | string | `"Xk2pQ9rT0aLm"` | 서빙 주소의 12자 해시 |
| data.kind | string | `"image"` | `image`·`video`·`audio` |
| data.url | string | `"/api/modules/sirsoft-board/boards/free/content-media/Xk2pQ9rT0aLm?expires=…&signature=…"` | 서명된 서빙 주소(편집 중 미리보기). 글 저장 때 서명 쿼리는 떼어 정식 주소로 저장한다 |

- 상태: `201` 성공 · `401/403` 업로드 권한 없음 · `403` `post_id` 의 글을 고칠 수 없음 · `404` 게시판·글 없음 · `422` 정책 밖 파일(`errors.file`)·임시 키 없음·같은 임시 키 업로드가 문서당 최대 개수의 2배 초과(`errors.code = content_media_limit_exceeded`)
- `post_id` 와 함께 비회원 글 비밀번호(`password`)를 실어 보낸 요청은 비밀번호 확인 요청과 합산해 같은 IP 분당 10회까지만 받는다(초과 시 `429`, 1.2.4). 비밀번호가 없는 업로드는 세지 않는다.
- 비회원 응답에는 소유 쿠키 `g7_board_guest_upload`(경로 `/api/modules/sirsoft-board`, httpOnly)가 붙는다 — 첨부 업로드와 같은 쿠키다.
- 「파일 첨부 사용」(`use_file_upload`)은 보지 않는다. 정책은 게시판 `content_media_policy`, 비어 있으면 그 게시판 첨부 정책(동영상·오디오는 코어 「본문 콘텐츠」 스위치를 따름).
- 코어 공용 훅 `core.content_media.before_upload` → `filter_upload_file` → `after_upload` 가 발화한다(1.2.3, 코어 7.1.5). 필터가 돌려준 파일이 정책 밖이면 `422`. 게시판 첨부 훅(`sirsoft-board.attachment.*`)은 발화하지 않는다.

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "본문 미디어를 올렸습니다.",
    "data": {
        "id": 812,
        "hash": "Xk2pQ9rT0aLm",
        "kind": "image",
        "url": "/api/modules/sirsoft-board/boards/free/content-media/Xk2pQ9rT0aLm?expires=1798000000&signature=0123abcd"
    }
}
```

<!-- @generated:end -->

---

### GET /api/modules/sirsoft-board/boards/{slug}/content-media/target
<!-- @generated:start:api.modules.sirsoft-board.boards.content-media.target -->
- **라우트명**: `api.modules.sirsoft-board.boards.content-media.target`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ContentMediaController@target`
- **인증/권한**: `optional.sanctum` + `permission:user,sirsoft-board.{slug}.attachments.upload` (비회원 포함) · `throttle:60,1,sirsoft-board.content-media`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 게시판 slug |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/content-media/target HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부 — 받는 종류가 없으면 `data: null`)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data.version | integer | `1` | 계약 판 |
| data.endpoint | string | `"/api/modules/sirsoft-board/boards/free/content-media"` | 업로드 주소(같은 출처 상대 경로) |
| data.fileField | string | `"file"` | 파일 필드 이름 |
| data.fields | object | `{}` | 함께 보낼 폼 필드 — 화면이 `temp_key`(글쓰기 임시 키)를 더한다 |
| data.headers | object | `{}` | 함께 보낼 헤더(허용 목록만) |
| data.response | object | `{"urlPath":"data.url","idPath":"data.id","kindPath":"data.kind"}` | 업로드 응답에서 값을 읽을 경로 |
| data.mediaUrlPattern | string | `"/api/modules/sirsoft-board/boards/free/content-media/(?<hash>[A-Za-z0-9]{12})"` | 본문 미디어 서빙 주소 정규식(편집기 개수 판정) |
| data.policy | object | `{"image":{"enabled":true,"maxSizeMb":10,…},"maxPerDocument":30}` | 종류별(image·video·audio) 허용 여부·파일당 최대 크기(`maxSizeMb`, 서버 업로드 한도로 깎음)·확장자·MIME 형식과 글 한 편 최대 개수(`maxPerDocument`) |

- 상태: `200` · `401` 비회원에게 업로드 권한 없음 · `403` 회원에게 업로드 권한 없음 · `404` 게시판 없음
- 값은 그 게시판 본문 미디어 정책이고, 코어는 동영상·오디오 업로드 허용 스위치로만 관여한다. 형식은 코어 `docs/extension/content-media.md` 「표준 계약 엔드포인트」.
- 글쓰기 폼 메타(`GET boards/{slug}/posts/form-meta`)의 `data.content_media` 는 같은 값을 계속 싣는다(호환, 폐기 예정).

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "본문 미디어 업로드 조건을 조회했습니다.",
    "data": {
        "version": 1,
        "endpoint": "/api/modules/sirsoft-board/boards/free/content-media",
        "fileField": "file",
        "fields": {},
        "headers": {},
        "response": {
            "urlPath": "data.url",
            "idPath": "data.id",
            "kindPath": "data.kind"
        },
        "mediaUrlPattern": "/api/modules/sirsoft-board/boards/free/content-media/(?<hash>[A-Za-z0-9]{12})",
        "policy": {
            "image": {
                "enabled": true,
                "maxSizeMb": 10,
                "extensions": ["jpg", "jpeg", "png", "gif", "webp"],
                "mimeTypes": ["image/jpeg", "image/png", "image/gif", "image/webp"]
            },
            "video": {
                "enabled": false,
                "maxSizeMb": 100,
                "extensions": ["mp4", "webm"],
                "mimeTypes": ["video/mp4", "video/webm"]
            },
            "audio": {
                "enabled": false,
                "maxSizeMb": 20,
                "extensions": ["mp3", "m4a"],
                "mimeTypes": ["audio/mpeg", "audio/mp4", "audio/x-m4a"]
            },
            "maxPerDocument": 30
        }
    }
}
```

<!-- @generated:end -->

**설명** 사용자 글쓰기 편집기의 본문 미디어 업로드 계약을 내는 표준 계약 엔드포인트입니다(1.2.3). 판정은 본문 미디어 업로드와 같은 `attachments.upload` 권한(비회원 포함)이고 「파일 첨부 사용」은 보지 않습니다. 글쓰기 화면은 이 응답을 데이터소스 `content_media_target` 으로 받아 편집기 `mediaUpload` 에 넘기며, 실패(권한 없음 포함)는 조용히 넘겨 업로드 없이 편집기를 세웁니다.

---

### GET /api/modules/sirsoft-board/boards/{slug}/content-media/{hash}
<!-- @generated:start:api.modules.sirsoft-board.boards.content-media.show -->
- **라우트명**: `api.modules.sirsoft-board.boards.content-media.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ContentMediaController@show`
- **인증/권한**: `optional.sanctum` · `throttle:600,1` — 권한 미들웨어 없음(`<img>`·`<video>` 요청에는 Bearer 가 실리지 않음). 게이트는 아래와 같다

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 게시판 slug |
| hash | path | string | 예 | `[A-Za-z0-9]{12}` | 본문 미디어 해시 |
| expires·signature | query | string | 아니오 | — | 글 응답·업로드 응답이 준 한시 서명(유효 시간은 환경설정 「본문 콘텐츠」 미디어 주소 유효 시간, 기본 240분) |
| Range | header | string | 아니오 | `bytes=a-b` 한 구간 | 동영상 탐색. 여러 구간은 200 전량 |

**게이트**

- 서명이 유효하면 통과(글에 잇기 전 임시 행 포함 — 편집 중 미리보기).
- 서명이 없으면 임시 행은 403. 글에 이어진 행은 요청자의 **글 읽기 권한**(`posts.read`, 게시판 관리자 포함)과 삭제·비밀·블라인드 게이트(첨부 미리보기와 같은 기준).

**응답**: 파일 본문. 래스터 이미지는 `inline`, 동영상·오디오는 게시판 정책과 코어 후보가 모두 켜졌을 때 `inline` + `Content-Security-Policy: default-src 'none'; media-src 'self'; sandbox`, 그 밖에는 다운로드. 언제나 `X-Content-Type-Options: nosniff`·`Cache-Control: private`. 로컬·원격 디스크 모두 `Accept-Ranges: bytes`·`206`·`416` 을 지원한다.

- 상태: `200`·`206` · `403` 게이트 · `404` 해시·게시판 없음 · `416` 구간 충족 불가
<!-- @generated:end -->

**썸네일 (코어 7.2.0+)**: 래스터 이미지 주소에 아래 쿼리를 붙이면 위 게이트를 지난 뒤 환경설정 > 업로드 「썸네일 규격」 크기로 줄인 이미지를 냅니다. 둘 다 없으면 원본입니다. 동영상, 오디오와 `Range` 요청은 썸네일로 바꾸지 않습니다. 본문 미디어는 글의 공개 여부가 바뀔 수 있어 썸네일을 항상 `Cache-Control: private` 로 내고, 게이트에 막히는 요청은 규격을 붙여도 원본과 같은 403 입니다.

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| size | query | string | 아니오 | 사용 중인 썸네일 규격 이름 | 그 규격으로 줄인 이미지. `w` 보다 우선 |
| w | query | integer | 아니오 | 1~10000 | 「숫자 요청 대상」 규격 중 가로가 이 값 이상인 가장 작은 규격(없으면 가장 큰 규격) |

서명은 `size` 와 `w` 를 빼고 검증하므로 서명 주소 뒤에 이 둘을 덧붙여도 서명이 유효합니다. 그 밖의 쿼리를 덧붙이면 서명이 무효가 되어, 서명으로만 열리는 요청(임시 행, 읽기 권한이 없는 글)은 403 입니다.

`size` 나 `w` 를 보낸 요청에는 응답 헤더 `X-G7-Thumbnail` 이 붙습니다. `hit` 는 이미 있던 썸네일, `miss` 는 이번 요청에 만든 썸네일, `bypass:{사유}` 는 썸네일을 낼 수 없어 원본을 낸 경우입니다. 사유 목록과 규격 규약은 [이미지 썸네일](../../../../../docs/backend/image-thumbnails.md) 문서를 봅니다.

---

### GET /api/modules/sirsoft-board/boards/{slug}/posts
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.index -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@index`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.list`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| search_field | query | string | 아니오 | `all`, `title_content`, `title`, `content`, `author` | 검색 대상. 목록 밖의 값은 422 없이 `title_content` 로 바꾸고, 보내지 않으면 `all` 입니다 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 이름 (분류 미사용 게시판이거나 미지정 시 null) |
| author | object | `{"uuid":"a231747f-e82e-4cf2-9ae1-a261849dce40","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드 (html: WYSIWYG/HTML, text: 일반 텍스트) |
| is_new | boolean | `true` | new 여부 |
| status | string | `published` | 게시 상태 (published 게시됨 / blinded 블라인드 처리 / deleted 삭제됨 — PostStatus Enum 값) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `43` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계) |
| has_attachment | boolean | `false` | attachment 여부 |
| thumbnail | string | `/api/modules/sirsoft-board/boards/api…` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null` |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| is_reply | boolean | `false` | reply 여부 |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| is_author | boolean | `true` | author 여부 |
| is_guest_post | boolean | `false` | guest post 여부 |
| slug | string | `apidoc-sample-board` | 게시판 슬러그 (URL/테이블명) |
| title | string | `API 문서 샘플 게시글` | 제목 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| content_preview | string | `API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.` | 목록용 본문 요약 (평문 앞 150자, 블라인드/비밀글은 원문 유출 방지를 위해 빈 문자열) |
| row_type | string | `normal` | 목록 행 유형 (notice 공지 / reply 답변글 / normal 일반글 — 표시 스타일·순번 처리 구분) |
| number | integer | `1` | 목록에서의 순번 (페이지네이션 반영 행 번호 — HasRowNumber 파생) |
| show_category | boolean | `false` | 게시판에 분류가 설정돼 있어 목록에 분류 컬럼을 노출할지 여부 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글 목록을 조회했습니다.",
    "data": {
        "data": [
            {
                "id": 1,
                "category": null,
                "author": {
                    "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
                    "name": "API 문서 샘플 사용자",
                    "email": "apidoc-sample-user@example.com",
                    "avatar": null,
                    "status": "active",
                    "status_label": "활성",
                    "is_guest": false
                },
                "is_notice": false,
                "is_secret": "{MASKED}",
                "content_mode": "html",
                "is_new": true,
                "status": "published",
                "status_label": "게시됨",
                "view_count": 44,
                "comment_count": 0,
                "reply_count": 0,
                "attachment_count": 0,
                "has_attachment": false,
                "thumbnail": "/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1/preview",
                "parent_id": null,
                "depth": 0,
                "is_reply": false,
                "created_at": "2026-07-08 10:41:34",
                "created_at_formatted": "4시간 전",
                "is_author": true,
                "is_guest_post": false,
                "slug": "apidoc-sample-board",
                "title": "API 문서 샘플 게시글",
                "deleted_at": null,
                "content_preview": "API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.",
                "row_type": "normal",
                "number": 1,
                "show_category": false
            }
        ],
        "pagination": {
            "total": 1,
            "all_total": 1,
            "count": 1,
            "per_page": 25,
            "current_page": 1,
            "last_page": 1,
            "from": 1,
            "to": 1,
            "has_more_pages": false
        },
        "board": {
            "slug": "apidoc-sample-board",
            "name": "API 문서 샘플 게시판",
            "description": "",
            "type": "basic",
            "categories": [],
            "show_category": false,
            "settings": {
                "use_file_upload": true,
                "use_comment": true,
                "use_reply": true,
                "use_report": true,
                "secret_mode": "{MASKED}",
                "show_view_count": true,
                "per_page": 20,
                "posts_per_page": 20,
                "posts_per_page_mobile": 15,
                "new_display_hours": 24,
                "order_by": "created_at",
                "order_direction": "DESC"
            }
        },
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_read_secret": "{MASKED}",
            "can_read_comments": true,
            "can_write_comments": true,
            "can_upload": true,
            "can_download": true,
            "can_manage": true,
            "can_view_deleted": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.list`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 게시판의 게시글 목록을 조회합니다. `auth:sanctum` + `sirsoft-board.{slug}.posts.list` 권한이 필요하며(공개 게시판은 게스트에게도 이 권한이 부여될 수 있음), 검색/카테고리/정렬 등 필터와 페이지네이션을 지원합니다. 성능을 위해 simplePaginate 로 조회하되 일반 게시글 총 건수는 캐시에서 별도로 채우며, manager 권한 보유자가 `del=1` 을 주면 삭제된 게시글까지 포함합니다.


### POST /api/modules/sirsoft-board/boards/{slug}/posts
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.store -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@store`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + 새 글은 `permission:sirsoft-board.{slug}.posts.write`, 답변글(`parent_id`)은 `permission:sirsoft-board.{slug}.posts.write-reply` 또는 회원인 원글 작성자

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| is_secret | body | boolean | 아니오 | — | 비밀글 여부. 문자열 `"true"`/`"false"`/`"1"`/`"0"` 도 수용해 boolean 으로 정규화한다 (해석 불가값은 422) |
| is_notice | body | boolean | 아니오 | — | 공지 여부. `true` 는 게시판 관리 권한(`admin.manage`/`manager`) 또는 공지 등록 권한(`sirsoft-board.{slug}.posts.write-notice`) 보유자만 보낼 수 있다 — 없으면 403(`게시글을 공지로 지정할 권한이 없습니다.`). 비회원이 `true` 를 보내면 422 |
| status | body | string | 아니오 | `published` | 게시 상태. 사용자 경로는 `published` 만 허용한다 — `blinded`/`deleted` 는 422 |
| author_name | body | string | 비회원 예 | — | 비회원 작성자명 (최대 50자). 회원이 보내면 저장하지 않는다 — 회원 글의 작성자명은 계정 이름 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.user_post.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 게시글 = `PostResource`, 상세 조회(`GET /boards/{slug}/posts/{id}`)와 동일 스키마)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 생성된 게시글 기본 키 |
| category | null | `null` | 게시글 분류(카테고리) 이름 (미지정 시 null) |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자","email":"…","avatar":null,"status":"active","status_label":"활성","is_guest":false}` | 작성자 정보 (비회원이면 `is_guest: true`) |
| is_notice | boolean | `false` | 공지 게시글 여부 |
| is_secret | boolean | `false` | 비밀글 여부 (게시판 `secret_mode` 가 always 이면 강제 true) |
| content_mode | string | `html` | 본문 편집 모드 (html: WYSIWYG/HTML, text: 일반 텍스트) |
| is_new | boolean | `true` | 신규(NEW) 표시 대상 여부 (게시판 `new_display_hours` 기준) |
| status | string | `published` | 게시 상태 (published / blinded / deleted — PostStatus Enum) |
| status_label | string | `게시됨` | 게시 상태 표시 라벨 |
| view_count | integer | `0` | 조회수 (생성 직후 0) |
| comment_count | integer | `0` | 댓글 수 (집계) |
| reply_count | integer | `0` | 답변글 수 (집계) |
| attachment_count | integer | `0` | 첨부 수 (집계) |
| has_attachment | boolean | `false` | 첨부 보유 여부 |
| thumbnail | null | `null` | 썸네일 이미지 URL — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null` |
| parent_id | null | `null` | 답변글의 원글 식별자 (원글이면 null) |
| depth | integer | `0` | 계층 트리 깊이 (0 = 원글) |
| is_reply | boolean | `false` | 답변글 여부 |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `방금 전` | `created_at` 의 표시용 포맷 문자열 |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 |
| is_guest_post | boolean | `false` | 비회원 작성 게시글 여부 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>` | 본문 내용 |
| user_id | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 작성자 UUID (비회원이면 null) |
| trigger_type | string \| null | `null` | 상태 변경/삭제를 유발한 주체 (user/admin/report/system/auto_hide/cascade — TriggerType Enum, 생성 직후 null) |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| ip_address | string \| null | `null` | 작성 IP (관리 권한자는 원본. 게시판 설정 「글쓴이 IP 보이기」가 켜지고 그 대상(글·답변글·댓글)에 들어가면 일반 사용자에게 `203.0.*.*` 처럼 뒤 자리를 가린 값, 둘 중 하나라도 아니면 null) |
| action_logs | array \| null | `null` | 블라인드/복원/삭제 등 운영 처리 이력 (admin.manage 권한 보유자만) |
| board | object | `{"id":1,"slug":"apidoc-sample-board","name":"API 문서 샘플 게시판","type":"basic", …}` | 게시글이 속한 게시판 정보 + 댓글/답변/신고/조회수 설정 및 신고 유형 목록 |
| navigation | null | `null` | 이전/다음 글 정보 (별도 navigation 엔드포인트로 비동기 로딩) |
| parent | null | `null` | 답변글의 원글 객체 (원글이면 null) |
| comments | null | `null` | 댓글 목록 (생성 응답에서는 관계 미로드 → null) |
| attachments | null | `null` | 첨부파일 목록 (생성 응답에서는 관계 미로드 → null) |
| replies | null | `null` | 답변글 목록 (관계 미로드 시 null) |
| is_already_reported | boolean | `false` | 현재 사용자가 이 게시글을 이미 신고했는지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":false,"can_read_comments":true,"can_write_comments":true,"can_upload":true,"can_download":true,"can_manage":false,"can_access_admin":false}` | 현재 사용자의 게시판별 세부 권한 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "게시글이 등록되었습니다.",
    "data": {
        "id": 1,
        "category": null,
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "avatar": null,
            "status": "active",
            "status_label": "활성",
            "is_guest": false
        },
        "is_notice": false,
        "is_secret": false,
        "content_mode": "html",
        "is_new": true,
        "status": "published",
        "status_label": "게시됨",
        "view_count": 0,
        "comment_count": 0,
        "reply_count": 0,
        "attachment_count": 0,
        "has_attachment": false,
        "thumbnail": null,
        "parent_id": null,
        "depth": 0,
        "is_reply": false,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "방금 전",
        "is_author": true,
        "is_guest_post": false,
        "title": "API 문서 샘플 게시글",
        "content": "<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>",
        "user_id": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "trigger_type": null,
        "updated_at": "2026-07-08 10:41:34",
        "deleted_at": null,
        "ip_address": null,
        "action_logs": null,
        "board": {
            "id": 1,
            "slug": "apidoc-sample-board",
            "name": "API 문서 샘플 게시판",
            "type": "basic",
            "use_comment": true,
            "use_reply": true,
            "use_report": true,
            "show_view_count": true,
            "max_reply_depth": 5,
            "max_comment_depth": 10,
            "report_types": [
                { "value": "abuse", "label": "욕설/비방" },
                { "value": "spam", "label": "스팸/광고" }
            ]
        },
        "navigation": null,
        "parent": null,
        "comments": null,
        "attachments": null,
        "replies": null,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_read_secret": false,
            "can_read_comments": true,
            "can_write_comments": true,
            "can_upload": true,
            "can_download": true,
            "can_manage": false,
            "can_access_admin": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(새 글 `sirsoft-board.{slug}.posts.write`, 답변글 `sirsoft-board.{slug}.posts.write-reply`)이 없는 경우, 게시판이 파일 업로드를 허용하지 않는데 파일을 첨부한 경우(`이 게시판은 파일 업로드가 허용되지 않습니다.`), 첨부 업로드 권한이 없는 경우, 비밀글 기능이 꺼진 게시판에 `is_secret=true` 로 요청한 경우, 공지 지정 권한 없이 `is_notice=true` 로 요청한 경우(`게시글을 공지로 지정할 권한이 없습니다.`) |
| 404 | Not Found | 게시판 슬러그에 해당하는 활성 게시판이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — 제목/본문 길이, 금지어, 작성 쿨다운 등) |
| 500 | Internal Server Error | 게시글 저장 중 예외 (`게시글 등록에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글을 작성합니다. 새 글은 `sirsoft-board.{slug}.posts.write`, 답변글(`parent_id` 있음)은 `sirsoft-board.{slug}.posts.write-reply` 권한(회원인 원글 작성자는 없어도 됨)이 필요하며, `StorePostRequest` 로 검증된 제목/본문/카테고리 등을 받아 현재 로그인 사용자를 작성자로 저장합니다. 파일이 첨부되면 게시판의 업로드 허용 여부와 첨부 업로드 권한을 함께 확인하고, 게시판 `secret_mode` 에 따라 비밀글 설정을 강제(always)하거나 거부(disabled)합니다. 공지 지정(`is_notice=true`)은 게시판 관리 권한 또는 공지 등록 권한(`posts.write-notice`) 보유자만 할 수 있으며 — 화면의 공지 옵션 은닉은 UI 일 뿐이라 서버가 판정한다 — 회원이 보낸 `author_name` 은 저장하지 않습니다. 스팸 방지 쿨다운이 설정되어 있으면 작성 성공 후 쿨다운을 기록합니다.


### GET /api/modules/sirsoft-board/boards/{slug}/posts/form-data
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.form-data -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.form-data`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@getFormData`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + 새 글은 `permission:sirsoft-board.{slug}.posts.write`, 답변글(`parent_id`)은 `permission:sirsoft-board.{slug}.posts.write-reply` 또는 회원인 원글 작성자

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts/form-data HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| title | string | `` | 제목 |
| content | string | `` | 본문 내용 |
| content_mode | string | `text` | 본문 편집 모드 (html: WYSIWYG/HTML, text: 일반 텍스트) |
| category | null | `null` | 게시글 분류(카테고리) 이름 (분류 미사용 게시판이거나 미지정 시 null) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글 폼 데이터를 조회했습니다.",
    "data": {
        "title": "",
        "content": "",
        "content_mode": "text",
        "category": null,
        "is_notice": false,
        "is_secret": "{MASKED}",
        "parent_id": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(새 글 `sirsoft-board.{slug}.posts.write`, 답변글 `sirsoft-board.{slug}.posts.write-reply`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 429 | Too Many Requests | 글 번호(`post_id`)와 비밀번호(`password`)를 함께 실어 보낸 요청이 같은 IP 에서 분당 10회를 넘은 경우 — 비밀번호 확인 요청과 합산한다. 비밀번호가 없는 요청은 세지 않는다 (`Retry-After` 헤더에 남은 초, 1.2.4) |

<!-- @generated:end -->

**설명** 게시글 작성/수정 폼의 초기 입력값을 반환합니다. 새 글은 `sirsoft-board.{slug}.posts.write`, 답변글(`parent_id` 있음)은 `sirsoft-board.{slug}.posts.write-reply` 권한(회원인 원글 작성자는 없어도 됨)이 필요하며, 쿼리 파라미터로 모드가 분기됩니다: `post_id` 가 있으면 기존 글 값(수정 모드), `parent_id` 가 있으면 원글 제목을 기반으로 한 답변글 초기값(답변 모드), 둘 다 없으면 빈 기본값(생성 모드)입니다. 수정/답변 모드에서는 본인·관리자 여부와 비회원 글의 비밀번호/토큰 검증을 확인하며, 답변 대상이 블라인드/삭제 상태면 진입을 차단합니다.

비회원 글의 본인 확인 값(`verification_token`)은 요청 헤더 `X-Board-Post-Verify-Token` 으로 보냅니다 — 자격증명을 쿼리 문자열에 실으면 웹서버 접근 기록과 `Referer` 에 그대로 남기 때문입니다. 호환을 위해 본문/쿼리의 `verification_token` 도 계속 받으며, 헤더가 있으면 헤더를 먼저 사용합니다. 이 값은 조회 단계에서 소비되지 않고 확인만 하며, 저장·삭제 요청에서 한 번 사용되면 폐기됩니다.

**비밀글 원문** 수정 모드의 `content` 는 상세 조회와 같은 비밀 게이트를 거칩니다. 비밀글이면 작성자 본인 · 비밀번호(`password`)나 수정 확인 토큰을 맞힌 비회원 · 비밀글 읽기 권한자 · 게시판 관리 권한자(`admin.manage` / `manager`)만 원문을 받고, 그 밖에는 빈 문자열입니다. 답변 모드는 원글이 열람할 수 없는 비밀글이면 404 로 막습니다.

**게시판 양식** (1.3.2) 생성·답변 모드의 `content` 는 그 게시판의 기본 양식(`is_default` + `is_active`)이 있으면 그 본문이고, 없으면 빈 문자열입니다. `content_mode` 는 그 양식의 형태(`text` / `html`)를 따릅니다. 수정 모드에는 양식을 깔지 않습니다.

응답에 `post_templates` 배열이 함께 실립니다 — 항목은 `id` · `name`(현재 언어) · `content` · `content_mode` 입니다. 게시판 설정 `allow_post_template_choice` 가 **켜진 생성·답변 모드에서만** 활성 양식 전량이 실리고, 꺼져 있거나 수정 모드이면 **빈 배열**입니다(꺼 둔 게시판의 양식 글자가 사용자 응답으로 새지 않습니다 — 기본 양식은 `content` 에 이미 들어 있습니다). 관리자 폼 데이터는 이 설정과 무관하게 언제나 활성 양식 전량을 싣습니다.

### GET /api/modules/sirsoft-board/boards/{slug}/posts/form-meta
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.form-meta -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.form-meta`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@getFormMeta`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + 새 글은 `permission:sirsoft-board.{slug}.posts.write`, 답변글(`parent_id`)은 `permission:sirsoft-board.{slug}.posts.write-reply` 또는 회원인 원글 작성자

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts/form-meta HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| board | object | `{"id":12,"name":"API 문서 샘플 게시판","slug":"apidoc-sample-boa…` | 글쓰기/수정 폼 렌더링용 게시판 메타 (id/name/slug/type + 게시판 설정과 현재 사용자 권한(user_abilities) 등) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글 폼 메타 데이터를 조회했습니다.",
    "data": {
        "board": {
            "id": 1,
            "name": "API 문서 샘플 게시판",
            "slug": "apidoc-sample-board",
            "is_active": true,
            "type": "basic",
            "description": "",
            "per_page": 20,
            "per_page_mobile": 15,
            "order_by": "created_at",
            "order_direction": "DESC",
            "categories": [],
            "show_view_count": true,
            "secret_mode": "{MASKED}",
            "use_comment": true,
            "use_reply": true,
            "max_reply_depth": 5,
            "use_report": true,
            "comment_order": "ASC",
            "max_comment_depth": 10,
            "min_title_length": 2,
            "max_title_length": 200,
            "min_content_length": 10,
            "max_content_length": 10000,
            "min_comment_length": 2,
            "max_comment_length": 1000,
            "blocked_keywords": [],
            "use_file_upload": true,
            "max_file_size": 10,
            "max_file_count": 5,
            "allowed_extensions": [
                "jpg",
                "jpeg",
                "png",
                "gif",
                "pdf",
                "zip"
            ],
            "add_to_menu": null,
            "new_display_hours": 24,
            "board_managers": [],
            "board_steps": [],
            "board_manager_ids": [],
            "board_step_ids": [],
            "notify_author": true,
            "notify_admin_on_post": true,
            "created_at": "2026-07-08 10:41:34",
            "updated_at": "2026-07-08 10:41:34",
            "permissions": null,
            "category_post_counts": null,
            "posts_count": 0,
            "user_abilities": {
                "can_read": true,
                "can_write": true,
                "can_read_secret": "{MASKED}",
                "can_read_comments": true,
                "can_write_comments": true,
                "can_upload": true,
                "can_download": true,
                "can_manage": true,
                "can_write_notice": true,
                "can_access_admin": true
            },
            "abilities": {
                "can_create": true,
                "can_update": true,
                "can_delete": true
            }
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(새 글 `sirsoft-board.{slug}.posts.write`, 답변글 `sirsoft-board.{slug}.posts.write-reply`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

> **본문 미디어 업로드 계약 `data.content_media`** (1.2.3) — 이 게시판 `attachments.upload` 권한이 있고 정책이 받는 종류가 있으면 편집기 확장점 `html_editor` 의 `mediaUpload` 로 넘길 계약 객체(`version`·`endpoint`·`fileField`·`fields`·`headers`·`response`·`mediaUrlPattern`·`policy`), 없으면 `null`. 화면은 `fields.temp_key` 에 글쓰기 임시 키를 더해 넘긴다. 형식은 코어 `docs/extension/content-media.md`. 표준 계약 엔드포인트 `GET boards/{slug}/content-media/target` 과 같은 값이며, 옛 화면 호환으로 계속 싣는다(폐기 예정 — 새 화면은 표준 엔드포인트를 쓴다).

<!-- @generated:end -->

**설명** 게시글 작성/수정 폼 렌더링에 필요한 게시판 메타 정보를 반환합니다. 새 글은 `sirsoft-board.{slug}.posts.write`, 답변글(`parent_id` 있음)은 `sirsoft-board.{slug}.posts.write-reply` 권한(회원인 원글 작성자는 없어도 됨)이 필요하며, 게시판 설정과 사용자 권한(`user_abilities`)을 담습니다. `user_abilities.can_write_notice` 는 공지 등록 권한(`sirsoft-board.{slug}.posts.write-notice`) 보유 여부로, 화면은 `can_manage` 또는 이 값이 참일 때 공지 옵션을 보여 준다(서버의 공지 지정 판정과 같은 기준 — 게시판이 권한 행을 갖지 않으면 키가 빠진다). 비회원은 서버가 공지 지정에 로그인을 요구하므로 guest 역할에 공지 등록 권한이 있어도 `can_write_notice` 가 false 로 내려갑니다. `board.max_file_size` 는 게시판 값이 비어 있으면(기본값 따름) 게시판 환경설정 기본값, 그것도 없으면 10(MB)으로 채워 첨부 업로드 검증의 용량 상한과 같은 값을 내려 줍니다. `post_id` 가 있으면 수정 모드로 작성자/작성일/첨부 목록을 포함하되 회원 글은 본인 또는 관리자만, 비회원 글은 비밀번호/검증 토큰 확인을 요구합니다. `parent_id` 가 있으면 답변 모드로 원글 정보를 포함하며, 답변 기능이 꺼져 있거나 원글이 블라인드/삭제 상태면 차단합니다. 요청자가 이 게시판의 목록에서 원글을 볼 수 없으면(목록 보기 권한이 없거나 범위 밖) `parent_post` 의 `title`·`author`·`category`·`created_at`·`created_at_formatted` 가 `null` 이고 `title_hidden: true` 가 실립니다 — 관리자와 자기 글 묶음은 그대로 봅니다.

비회원 글의 본인 확인 값(`verification_token`)은 요청 헤더 `X-Board-Post-Verify-Token` 으로 보냅니다 — 자격증명을 쿼리 문자열에 실으면 웹서버 접근 기록과 `Referer` 에 그대로 남기 때문입니다. 호환을 위해 본문/쿼리의 `verification_token` 도 계속 받으며, 헤더가 있으면 헤더를 먼저 사용합니다. 이 값은 조회 단계에서 소비되지 않고 확인만 하며, 저장·삭제 요청에서 한 번 사용되면 폐기됩니다.

**비밀글 원문** 답글 모드(`parent_id`)는 원글이 비밀글이고 요청자가 그 원문을 열 수 없으면 존재를 숨긴 404 를 돌려줍니다(제출 단계 검증과 같은 판정). `parent_post.content` 와 수정 모드의 원글 정보도 같은 비밀 게이트를 거쳐, 권한이 없으면 `null` 입니다. 수정 모드의 `attachments` 도 같은 판정이라, 비회원 비밀글을 비밀번호(수정 확인 토큰) 없이 열면 빈 배열입니다 — 토큰을 실어 다시 부르면 작성자는 첨부 목록을 받습니다.

### POST /api/modules/sirsoft-board/boards/{slug}/posts/relocate
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.relocate -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.relocate`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostRelocationController@store`
- **인증/권한**: `auth:sanctum` (권한은 서비스에서 판정 — `sirsoft-board.{slug}.manager` 또는 `sirsoft-board.{slug}.admin.manage`)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 원 게시판 식별자 (slug) |
| action | body | string | 예 | `move`, `copy` | 처리 종류 |
| ids | body | array | 예 | min 1, max 100 | 고른 글 번호 목록 |
| ids.* | body | integer | 예 | distinct | 글 번호. 없는 번호는 422 가 아니라 `skipped` 의 `not_found` 로 돌아옵니다 |
| targets | body | array | 예 | 이동 1개, 복사 1~5개 | 대상 게시판 목록 |
| targets.*.board_id | body | integer | 예 | distinct | 대상 게시판 번호. 원 게시판은 고를 수 없습니다 |
| targets.*.missing_category | body | string | 아니오 | max 50 | 대상 게시판에 없는 분류 대신 쓸 분류. 대상 게시판에 있는 분류여야 합니다. 비우면 「분류 없음」 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/relocate HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "action": "move",
    "ids": [12, 19],
    "targets": [{ "board_id": 4, "missing_category": null }]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| targets | array | — | 대상 게시판마다 한 덩어리 |
| targets[].board | object | `{"id":4,"slug":"notice","name":"공지사항"}` | 대상 게시판 |
| targets[].affected_count | integer | `1` | 처리한 원글 수(답변글은 세지 않습니다) |
| targets[].affected_ids | array | `[12]` | 이동은 옮긴 원글 번호, 복사는 새로 생긴 복사본 원글 번호 |
| targets[].bundled_ids | array | `[]` | 원글과 함께 골라서 묶음으로 처리된 답변글 번호. 건너뛴 것이 아닙니다 |
| targets[].skipped | array | `[{"id":19,"reason":"reply_only",…}]` | 건너뛴 글. `id`·`reason`·`reason_label`(요청 언어)·`title`(찾지 못했으면 `null`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "1개의 게시글을 옮겼습니다. (건너뜀 1개)",
    "data": {
        "targets": [
            {
                "board": { "id": 4, "slug": "notice", "name": "공지사항" },
                "affected_count": 1,
                "affected_ids": [12],
                "bundled_ids": [],
                "skipped": [
                    {
                        "id": 19,
                        "reason": "reply_only",
                        "reason_label": "답변글만 따로 옮기거나 복사할 수 없음 (원글을 함께 고르세요)",
                        "title": "문의 답변"
                    }
                ]
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 원 게시판이나 대상 게시판 중 하나라도 관리 권한이 없는 경우, 없는 대상 게시판인 경우(둘을 구분해 알리지 않습니다). 아무 글도 처리하지 않습니다 |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | `ids` 가 비었거나 100개를 넘은 경우, 대상 수가 처리 종류의 상한을 넘은 경우, 원 게시판을 대상으로 고른 경우, `missing_category` 가 대상 게시판에 없는 분류인 경우 |
| 428 | Identity Verification Required | 본인인증 정책(`sirsoft-board.post.relocate`)이 켜져 있고 미충족인 경우. 아무 글도 처리하지 않습니다 |

<!-- @generated:end -->

**설명** 고른 글을 대상 게시판으로 옮기거나 복사합니다. 사용자 화면의 글 목록에서 게시판 관리 권한자가 쓰는 이동·복사 창의 API 입니다. 관리자 API 와 요청·응답이 같고 권한 판정만 다릅니다 — 관리 권한이 없으면 로그인했어도 403 입니다. 원글 하나와 답변글 전부가 한 묶음이고 묶음마다 트랜잭션 하나입니다 — 한 묶음이 실패하면 그 묶음의 행과 파일만 되돌리고 `error` 로 건너뜁니다. 건너뛰는 사유는 `not_found`·`reply_only`·`secret_not_allowed`·`deleted`(복사만)·`blocked`(다른 확장이 막음)·`error` 입니다. 이동과 복사가 무엇을 가져가는지는 모듈 README 의 「게시물 이동·복사」 표, 훅은 [확장점 문서](../extension-points.md#게시물-이동복사-133)에 있습니다.

### POST /api/modules/sirsoft-board/boards/{slug}/posts/relocate-preflight
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.relocate-preflight -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.relocate-preflight`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostRelocationController@preflight`
- **인증/권한**: `auth:sanctum` (권한은 서비스에서 판정 — `sirsoft-board.{slug}.manager` 또는 `sirsoft-board.{slug}.admin.manage`)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 원 게시판 식별자 (slug) |
| action | body | string | 예 | `move`, `copy` | 처리 종류 |
| ids | body | array | 예 | min 1, max 100 | 고른 글 번호 목록 |
| ids.* | body | integer | 예 | distinct | 글 번호 |
| target_board_ids | body | array | 예 | 이동 1개, 복사 1~5개 | 대상 게시판 번호 목록 |
| target_board_ids.* | body | integer | 예 | distinct | 대상 게시판 번호. 원 게시판은 고를 수 없습니다 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/relocate-preflight HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "action": "move",
    "ids": [12, 15],
    "target_board_ids": [4]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| targets | array | — | 대상 게시판마다 한 덩어리 |
| targets[].board | object | `{"id":4,"slug":"notice","name":"공지사항"}` | 대상 게시판 |
| targets[].processable_count | integer | `2` | 처리될 원글 수 |
| targets[].bundle | object | `{"replies":2,"comments":1,"attachments":4}` | 함께 처리될 답변글·댓글·첨부(본문 이미지 포함) 수 |
| targets[].skipped | array | `[]` | 건너뛸 글과 사유. 모양은 실행 응답과 같습니다 |
| targets[].warnings | array | `[{"code":"attachment_count_exceeded",…}]` | 대상 게시판 설정과 맞지 않는 점. `code`·`label`·`count`(해당 글 수). 알리기만 하고 그대로 처리합니다 |
| targets[].missing_categories | array | `["질문"]` | 고른 글이 쓰지만 대상 게시판에 없는 분류 |
| targets[].target_categories | array | `["잡담"]` | 대상 게시판의 분류(대신 쓸 분류를 고르는 칸) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "이동·복사 결과를 미리 점검했습니다.",
    "data": {
        "targets": [
            {
                "board": { "id": 4, "slug": "notice", "name": "공지사항" },
                "processable_count": 2,
                "bundle": { "replies": 2, "comments": 1, "attachments": 4 },
                "skipped": [],
                "warnings": [
                    {
                        "code": "attachment_count_exceeded",
                        "label": "첨부 개수 제한(1개)을 넘는 글 — 그대로 처리됩니다",
                        "count": 1
                    }
                ],
                "missing_categories": ["질문"],
                "target_categories": ["잡담"]
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 원 게시판이나 대상 게시판 중 하나라도 관리 권한이 없는 경우, 없는 대상 게시판인 경우(둘을 구분해 알리지 않습니다). 아무 글도 처리하지 않습니다 |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | `ids`·`target_board_ids` 의 규칙을 어긴 경우 |

<!-- @generated:end -->

**설명** 이동·복사를 실행하기 전에 결과를 미리 봅니다. 아무것도 바꾸지 않습니다. 사용자 화면의 글 목록에서 게시판 관리 권한자가 쓰는 이동·복사 창의 API 입니다. 관리자 API 와 요청·응답이 같고 권한 판정만 다릅니다 — 관리 권한이 없으면 로그인했어도 403 입니다. 실행 사이에 글이나 게시판이 바뀔 수 있으므로 실행 API 가 같은 판정을 다시 합니다.

### GET /api/modules/sirsoft-board/boards/{slug}/posts/relocate-targets
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.relocate-targets -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.relocate-targets`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostRelocationController@targets`
- **인증/권한**: `auth:sanctum` (권한은 서비스에서 판정 — `sirsoft-board.{slug}.manager` 또는 `sirsoft-board.{slug}.admin.manage`)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 원 게시판 식별자 (slug) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts/relocate-targets HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| boards | array | — | 고를 수 있는 대상 게시판. 요청자가 관리 권한을 가진 게시판만 있고 원 게시판은 없습니다 |
| boards[].id | integer | `4` | 게시판 번호 |
| boards[].slug | string | `"notice"` | 게시판 식별자 |
| boards[].name | string | `"공지사항"` | 게시판 이름(요청 언어) |
| boards[].categories | array | `["잡담"]` | 분류 이름 목록 |
| boards[].secret_mode | string | `"enabled"` | 비밀글 사용 방식(`disabled`·`enabled`·`always`) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "대상 게시판 목록을 조회했습니다.",
    "data": {
        "boards": [
            { "id": 4, "slug": "notice", "name": "공지사항", "categories": ["잡담"], "secret_mode": "disabled" }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 원 게시판의 관리 권한이 없거나 권한의 범위 밖 게시판인 경우 |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |

<!-- @generated:end -->

**설명** 글을 옮기거나 복사할 수 있는 대상 게시판 목록을 조회합니다. 사용자 화면의 글 목록에서 게시판 관리 권한자가 쓰는 이동·복사 창의 API 입니다. 관리자 API 와 요청·응답이 같고 권한 판정만 다릅니다 — 관리 권한이 없으면 로그인했어도 403 입니다.

### DELETE /api/modules/sirsoft-board/boards/{slug}/posts/{id}
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.destroy -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@destroy`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.write|sirsoft-board.{slug}.manager` + `throttle:sirsoft-board.secret-password-verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |
| password | body | string | 아니오 | min 4 | 비회원 게시글 삭제 시 소유권 확인용 비밀번호. 형식(문자열, 4자 이상)은 `DestroyPostRequest` 가 검증하며, 배열 주입(`password[]=x`) 등 형식 위반은 422. 소유권 판정 자체는 컨트롤러(`canModifyPost`)가 수행 |
| verification_token | body | string | 아니오 | max 255 | 비회원 게시글 삭제 시 소유권 확인용 검증 토큰 (비밀번호 검증 후 발급). 문자열 형식 위반 시 422 |
| force_delete | body | boolean | 아니오 | — | 불리언 플래그 (형식 검증만 수행 — 불리언으로 해석 불가한 값은 422) |
| password | query | string | 아니오 | min 4 | 위 본문 `password` 와 같은 값을 쿼리 문자열로 보낼 때의 자리. 서버는 본문과 쿼리를 합쳐 한 번에 검증합니다 |
| verification_token | query | string | 아니오 | max 255 | 위 본문 `verification_token` 과 같은 값을 쿼리 문자열로 보낼 때의 자리. 자격증명이 주소에 남지 않도록 `X-Board-Post-Verify-Token` 헤더나 본문을 권장합니다 |
| force_delete | query | boolean | 아니오 | — | 형식만 검증하며 이 엔드포인트는 값을 쓰지 않습니다 (언제나 소프트 삭제) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/boards/{slug}/posts/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만). 컨트롤러가 `success('...posts.delete_success')` 를 데이터 없이 호출하며, 삭제는 소프트 삭제입니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글이 삭제되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.write\|sirsoft-board.{slug}.manager`)이 없거나, 작성자 본인·게시판 관리자·비회원 글 검증(토큰/비밀번호) 중 어느 조건도 만족하지 않는 경우 (`게시글 삭제 권한이 없습니다.`) |
| 404 | Not Found | 활성 게시판 또는 게시글이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터(`password`/`verification_token`/`force_delete`)가 형식 검증을 위반한 경우 (`errors` 에 필드별 메시지) / 게시판의 답글 삭제 정책(`reply_delete_policy`)이 `block` 이고 살아 있는 답글이 있는 경우 (`답글이 달린 글은 삭제할 수 없습니다. 답글을 먼저 삭제해 주세요.` — `sirsoft-board::validation.post.delete.has_replies`) |
| 429 | Too Many Requests | 비밀번호(`password`)를 실어 보낸 요청이 같은 IP 에서 분당 10회를 넘은 경우 — 비밀번호 확인 요청과 합산한다. 비밀번호가 없는 요청은 세지 않는다 (`auth.too_many_attempts`, `Retry-After` 헤더에 남은 초, 1.2.4+) |
| 500 | Internal Server Error | 삭제 처리 중 예외 (`게시글 삭제에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글을 삭제(소프트 삭제)합니다. `auth:sanctum` + `sirsoft-board.{slug}.posts.write` 또는 게시판 manager 권한이 필요합니다. 작성자 본인, 게시판 관리자(admin.manage/manager), 또는 비회원 글의 경우 검증 토큰·비밀번호 확인 중 하나를 만족해야 삭제할 수 있으며, 조건 미충족 시 403을 반환합니다. 삭제 동작은 게시판의 답글 삭제 정책(`reply_delete_policy`)을 따릅니다 — `cascade`(기본)에서는 원글 삭제 시 살아 있는 답글 트리(및 그 답글들의 댓글·첨부)가 함께 소프트 삭제되고 이후 원글을 복원하면 연쇄 삭제분이 함께 복원되며, `block` 에서는 살아 있는 답글이 있으면 어떤 부수효과도 없이 422 로 삭제가 차단됩니다.


### GET /api/modules/sirsoft-board/boards/{slug}/posts/{id}
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.show -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 이름 (분류 미사용 게시판이거나 미지정 시 null) |
| author | object | `{"uuid":"a231747f-e82e-4cf2-9ae1-a261849dce40","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드 (html: WYSIWYG/HTML, text: 일반 텍스트) |
| is_new | boolean | `true` | new 여부 |
| status | string | `published` | 게시 상태 (published 게시됨 / blinded 블라인드 처리 / deleted 삭제됨 — PostStatus Enum 값) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `43` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계) |
| has_attachment | boolean | `false` | attachment 여부 |
| thumbnail | string | `/api/modules/sirsoft-board/boards/api…` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null` |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| is_reply | boolean | `false` | reply 여부 |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| is_author | boolean | `true` | author 여부 |
| is_guest_post | boolean | `false` | guest post 여부 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>` | 본문 내용. HTML 본문의 본문 미디어 주소 가운데 **이 글 소유** 미디어만 한시 서명 주소로 나간다(1.2.3). 다른 글 소유 주소는 서명 없이 나가 원래 글의 열람 권한을 따른다(남의 비밀글 미디어 주소를 넣어도 서명되지 않음) |
| user_id | string | `a231747f-e82e-4cf2-9ae1-a261849dce40` | user 식별자 (연관 리소스 참조) |
| trigger_type | string | `user` | 상태 변경/삭제를 유발한 주체 (user 사용자 / admin 관리자 / report 신고 / system 시스템 / auto_hide 자동 블라인드 / cascade 연쇄 삭제 — TriggerType Enum) |
| updated_at | string | `2026-07-07 09:39:03` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| ip_address | string\|null | `127.0.0.1` | 요청/행위가 발생한 IP 주소 (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[]` | 블라인드/복원/삭제 등 운영 처리 이력 (admin.manage 권한 보유자에게만 노출, action/reason/admin_name/created_at — 비권한자는 빈 배열/null) |
| board | object | `{"slug":"apidoc-sample-board","name":"API 문서 샘플 게시판","typ…` | 게시글이 속한 게시판 정보 (slug/name/type + 댓글·답변·신고·조회수 노출·깊이 등 렌더링에 필요한 설정과 신고 유형 목록) |
| navigation | null | `null` | 이전/다음 글 정보 (상세 API에서는 기본 null — 별도 navigation 엔드포인트로 비동기 로딩) |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| comments | array | `[{"id":760,"post_id":237,"parent_id":null,"content":"API …` | 이 게시글의 댓글 목록 (CommentResource 배열 — 대댓글 계층 포함) |
| attachments | array | `[{"id":155,"hash":"apidocsmpl1","original_filename":"apid…` | 이 게시글의 첨부파일 목록 (비밀글/삭제글은 권한에 따라 빈 배열 또는 cascade 항목만 노출). 각 항목의 `meta` 는 이미지면 `{"width":…,"height":…}`, 정보가 없으면 `null`, 비어 있으면 `{}` 다 — 코어 첨부 응답과 같은 모양 |
| replies | array | `[]` | 이 게시글에 달린 답변글 목록 (PostResource 배열 — use_reply 게시판에서만 로드) |
| thread_password_available | boolean | `false` | 본문이 가려진 비밀 답변을 스레드 조상(비회원·비밀번호가 있는 글)의 비밀번호로 열 수 있는지. true 면 화면이 원글 비밀번호 폼을 보여 주고 `POST …/verify-thread-password` 를 부른다. 어떤 조상인지는 싣지 않는다 |
| reply_locked_by_secret_ancestor | boolean | `false` | 이 글에 하위 글은 쓸 수 있지만 위쪽 비밀글을 지금 볼 수 없어 답변은 막히는지. true 면 답변 버튼을 숨긴다(직접 호출 시 답변 폼 404, 제출 422 `parent_id`) |
| is_already_reported | boolean | `false` | already reported 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":true,…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글 목록을 조회했습니다.",
    "data": {
        "id": 1,
        "category": null,
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "avatar": null,
            "status": "active",
            "status_label": "활성",
            "is_guest": false
        },
        "is_notice": false,
        "is_secret": "{MASKED}",
        "content_mode": "html",
        "is_new": true,
        "status": "published",
        "status_label": "게시됨",
        "view_count": 44,
        "comment_count": 0,
        "reply_count": 0,
        "attachment_count": 0,
        "has_attachment": false,
        "thumbnail": "/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1/preview",
        "parent_id": null,
        "depth": 0,
        "is_reply": false,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "4시간 전",
        "is_author": true,
        "is_guest_post": false,
        "title": "API 문서 샘플 게시글",
        "content": "<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>",
        "user_id": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "trigger_type": "user",
        "updated_at": "2026-07-08 15:01:44",
        "deleted_at": null,
        "ip_address": "127.0.0.1",
        "action_logs": [],
        "board": {
            "slug": "apidoc-sample-board",
            "name": "API 문서 샘플 게시판",
            "type": "basic",
            "use_comment": true,
            "use_reply": true,
            "use_report": true,
            "show_view_count": true,
            "max_reply_depth": 5,
            "max_comment_depth": 10,
            "report_types": [
                {
                    "value": "abuse",
                    "label": "욕설/비방"
                },
                {
                    "value": "hate_speech",
                    "label": "혐오 발언"
                },
                {
                    "value": "spam",
                    "label": "스팸/광고"
                },
                {
                    "value": "copyright",
                    "label": "저작권 침해"
                },
                {
                    "value": "privacy",
                    "label": "개인정보 노출"
                },
                {
                    "value": "misinformation",
                    "label": "허위정보"
                },
                {
                    "value": "sexual",
                    "label": "성적인 콘텐츠"
                },
                {
                    "value": "violence",
                    "label": "폭력적인 콘텐츠"
                },
                {
                    "value": "other",
                    "label": "기타"
                }
            ]
        },
        "navigation": null,
        "parent": null,
        "comments": [
            {
                "id": 1,
                "post_id": 1,
                "parent_id": null,
                "content": "API 문서 샘플 댓글입니다.",
                "author": {
                    "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
                    "name": "API 문서 샘플 사용자",
                    "email": "apidoc-sample-user@example.com",
                    "avatar": null,
                    "status": "active",
                    "status_label": "활성",
                    "is_guest": false
                },
                "is_secret": "{MASKED}",
                "status": "published",
                "status_label": "게시됨",
                "depth": 0,
                "replies_count": 0,
                "created_at": "2026-07-08 10:41:34",
                "created_at_formatted": "4시간 전",
                "updated_at": "2026-07-08 10:41:34",
                "deleted_at": null,
                "is_cascade_deleted": false,
                "ip_address": null,
                "action_logs": [],
                "is_author": true,
                "is_guest_comment": false,
                "is_already_reported": false,
                "is_owner": true,
                "abilities": {
                    "can_write": true
                }
            }
        ],
        "attachments": [
            {
                "id": 1,
                "hash": "apidocsmpl1",
                "original_filename": "apidoc-sample.png",
                "mime_type": "image/png",
                "size": 2048,
                "size_formatted": "2 KB",
                "collection": "default",
                "order": 0,
                "download_url": "/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1",
                "preview_url": "/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1/preview",
                "is_image": true,
                "meta": null
            }
        ],
        "replies": [],
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_read_secret": "{MASKED}",
            "can_read_comments": true,
            "can_write_comments": true,
            "can_upload": true,
            "can_download": true,
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**옮겨진 글(1.3.3)** 다른 게시판으로 옮겨진 글의 옛 주소면 404 응답에 `errors.redirect_to`(새 화면 주소, `/` 로 시작)가 실립니다. 여러 번 옮긴 글은 지금 있는 게시판을 가리킵니다. 새 게시판을 읽을 수 없는 요청자에게는 싣지 않아 없는 글과 같은 응답입니다. 글 응답의 `relocation_history`(`[{action, from_board_name, from_board_slug, actor_name, created_at, created_at_formatted}]`)는 게시판이 「이동·복사 기록 표시」를 켰거나 요청자가 게시판 관리 권한자일 때만 값이 있습니다.

**설명** 게시글 상세를 조회합니다. `auth:sanctum` + `sirsoft-board.{slug}.posts.read` 권한이 필요하며, 댓글/첨부/답글을 함께 로드하고 조회수를 (중복 방지 캐시로) 1회 증가시킵니다 — 로그인 회원은 회원 번호, 비로그인은 IP 로 한 번만 세고, SEO 렌더러가 서버 자신에게 보내는 내부 호출(앱 키로 서명한 `X-G7-Seo-Render` 헤더)은 세지 않습니다(글 작성 직후 조회수 0). 삭제된 게시글은 manager 권한이 있어야 열람 가능하고, 비밀글의 본문 노출 여부와 신고 이력 표시는 로그인 사용자 기준으로 결정됩니다(비로그인은 신고 불가로 모두 false). manager 가 `del_cmt=1` 을 주면 삭제된 댓글도 포함합니다. 댓글 열람 권한(`comments.read`)이 없으면 `comments` 는 빈 배열로 내려가며 댓글 원문을 싣지 않습니다(`comment_page` 페이지 단위 조회 포함, 7.1.0). 관리자 진입 링크용 `abilities.can_access_admin` 은 그 게시판 관리 권한과 관리자 게시판 화면 진입 권한(`sirsoft-board.boards.read`)을 모두 가질 때만 true 입니다.

비밀글 본문은 작성자·비밀번호 확인(열람 토큰에 그 글의 grant)·비밀글 조회 권한(역할 범위 적용 — 「본인만」·「소유역할」이면 그 범위의 회원 글만, 비회원 글은 닫힘)·게시판 관리자에게 열리고, 답변형 게시판에서는 게시판 설정 `secret_reply_visibility` 에 따라 스레드 경로로도 열립니다 — `thread_path`(기본)는 열 수 있는 글의 하위 전체와 자기 글의 조상 경로, `descendants_only` 는 하위만, `per_post` 는 경로 없이 글마다 따로입니다. 응답의 `replies[]`·`parent` 도 같은 판정으로 본문을 채우거나 null 로 가립니다(1.2.1+).


### PUT /api/modules/sirsoft-board/boards/{slug}/posts/{id}
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.update -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@update`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.write|sirsoft-board.{slug}.manager` + `throttle:sirsoft-board.secret-password-verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |
| attachment_ids | body | integer[] | 아니오 | — | 미리 업로드해 둔 첨부 ID 목록. 게시글에 연결된다 (관리자 수정 경로와 동일) |
| temp_key | body | string | 아니오 | UUID 또는 `temp_<숫자>_<36진수 소문자>`(7.0.x 화면 꼴) | 임시 업로드 묶음 키. 해당 묶음의 첨부가 게시글로 이동·연결된다 |
| is_secret | body | boolean | 아니오 | — | 비밀글 여부. 문자열 `"true"`/`"false"`/`"1"`/`"0"` 도 수용해 boolean 으로 정규화한다 (해석 불가값은 422) |
| is_notice | body | boolean | 아니오 | — | 공지 여부. 현재 값과 **다르게** 보내면(등록·해제 모두) 게시판 관리 권한 또는 공지 등록 권한(`posts.write-notice`)이 있어야 한다 — 없으면 403. 수정 폼이 기존 값을 그대로 되돌려 보내는 것은 판정하지 않는다 |
| status | body | string | 아니오 | `published` | 게시 상태. 사용자 경로는 `published` 만 허용 |
| password | body | string | 아니오 | min 4 | 비회원 게시글 수정 시 소유권 확인용 비밀번호. 형식(문자열, 4자 이상)만 여기서 검증하며 배열 주입 등 형식 위반은 422. 소유권 판정은 컨트롤러(`canModifyPost`)가 수행 |
| verification_token | body | string | 아니오 | max 255 | 비회원 게시글 수정 시 소유권 확인용 검증 토큰 (비밀번호 검증 후 발급). 문자열 형식 위반 시 422 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.user_post.update_validation_rules`).

`attachment_ids` 는 **연결 대상**이며, 목록에서 뺀 기존 첨부를 삭제하지는 않습니다. 첨부 개수 상한은 이미 연결된 첨부까지 합산해 판정하므로 상한을 넘기면 `422`(`errors.code = attachment_limit_exceeded`)로 거부됩니다.

**요청 예시**

```http
PUT /api/modules/sirsoft-board/boards/{slug}/posts/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글이 속한 분류(카테고리) 이름 (분류 미지정 시 null) |
| author | object | `{"uuid":"a234c2b1-cde8-437f-b28b-23323be2b98d","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드 (html: HTML 에디터 / text: 일반 텍스트 — 미지정 시 text) |
| is_new | boolean | `true` | new 여부 |
| status | string | `published` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `44` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계) |
| has_attachment | boolean | `false` | attachment 여부 |
| thumbnail | null | `null` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null` |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| is_reply | boolean | `false` | reply 여부 |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| is_author | boolean | `true` | author 여부 |
| is_guest_post | boolean | `false` | guest post 여부 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>` | 본문 내용 |
| user_id | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | user 식별자 (연관 리소스 참조) |
| trigger_type | string | `user` | 동작을 유발한 방식/주체 구분 값 |
| updated_at | string | `2026-07-08 15:01:44` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| ip_address | string\|null | `127.0.0.1` | 요청/행위가 발생한 IP 주소 (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[]` | 게시글 블라인드/복원/삭제 등 운영 처리 이력 (action/reason/admin_name/created_at — admin.manage 권한 보유자에게만 노출, 비권한자는 null) |
| board | object | `{"slug":"apidoc-sample-board","name":"API 문서 샘플 게시판","typ…` | 소속 게시판 요약 정보 (slug/name/type/댓글·답변·신고 사용 여부·최대 깊이·신고 유형 목록 등 — board 관계 로드 시에만 채워지며 미로드 시 null) |
| navigation | null | `null` | 이전/다음 글 이동 정보 (별도 navigation 조회로 채워지며, 이 응답에는 기본적으로 미포함되어 null) |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| comments | null | `null` | 게시글 댓글 목록 (comments 관계 로드 시 CommentResource 컬렉션으로 채워지며, 미로드 시 null) |
| attachments | null | `null` | 게시글 첨부파일 목록 (attachments 관계 로드 시 권한·비밀글·삭제 정책에 따라 필터링된 AttachmentResource 컬렉션, 미로드 시 null) |
| replies | null | `null` | 이 게시글에 달린 답변글 목록 (replies 관계 로드 시 동일 PostResource 컬렉션으로 채워지며, 미로드 시 null) |
| is_already_reported | boolean | `false` | already reported 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":true,…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글이 수정되었습니다.",
    "data": {
        "id": 1,
        "category": null,
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "avatar": null,
            "status": "active",
            "status_label": "활성",
            "is_guest": false
        },
        "is_notice": false,
        "is_secret": "{MASKED}",
        "content_mode": "html",
        "is_new": true,
        "status": "published",
        "status_label": "게시됨",
        "view_count": 44,
        "comment_count": 0,
        "reply_count": 0,
        "attachment_count": 0,
        "has_attachment": false,
        "thumbnail": null,
        "parent_id": null,
        "depth": 0,
        "is_reply": false,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "4시간 전",
        "is_author": true,
        "is_guest_post": false,
        "title": "API 문서 샘플 게시글",
        "content": "<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>",
        "user_id": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "trigger_type": "user",
        "updated_at": "2026-07-08 15:01:44",
        "deleted_at": null,
        "ip_address": "127.0.0.1",
        "action_logs": [],
        "board": {
            "slug": "apidoc-sample-board",
            "name": "API 문서 샘플 게시판",
            "type": "basic",
            "use_comment": true,
            "use_reply": true,
            "use_report": true,
            "show_view_count": true,
            "max_reply_depth": 5,
            "max_comment_depth": 10,
            "report_types": [
                {
                    "value": "abuse",
                    "label": "욕설/비방"
                },
                {
                    "value": "hate_speech",
                    "label": "혐오 발언"
                },
                {
                    "value": "spam",
                    "label": "스팸/광고"
                },
                {
                    "value": "copyright",
                    "label": "저작권 침해"
                },
                {
                    "value": "privacy",
                    "label": "개인정보 노출"
                },
                {
                    "value": "misinformation",
                    "label": "허위정보"
                },
                {
                    "value": "sexual",
                    "label": "성적인 콘텐츠"
                },
                {
                    "value": "violence",
                    "label": "폭력적인 콘텐츠"
                },
                {
                    "value": "other",
                    "label": "기타"
                }
            ]
        },
        "navigation": null,
        "parent": null,
        "comments": null,
        "attachments": null,
        "replies": null,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_read_secret": "{MASKED}",
            "can_read_comments": true,
            "can_write_comments": true,
            "can_upload": true,
            "can_download": true,
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.write\|sirsoft-board.{slug}.manager`)이 없는 경우, 수정 권한(작성자·관리자·비회원 검증)이 없는 경우(`게시글 수정 권한이 없습니다.`), 공지 지정 권한 없이 공지 여부를 바꾸려는 경우(`게시글을 공지로 지정할 권한이 없습니다.`), 비밀글 기능이 꺼진 게시판에서 일반글을 비밀글로 바꾸려는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 비밀번호(`password`)를 실어 보낸 요청이 같은 IP 에서 분당 10회를 넘은 경우 — 비밀번호 확인 요청과 합산한다. 비밀번호가 없는 요청은 세지 않는다 (`auth.too_many_attempts`, `Retry-After` 헤더에 남은 초, 1.2.4+) |

<!-- @generated:end -->

**설명** 게시글을 수정합니다. `auth:sanctum` + `sirsoft-board.{slug}.posts.write` 또는 게시판 manager 권한이 필요하며, `UpdatePostRequest` 로 검증된 값으로 갱신합니다. 작성자 본인, 게시판 관리자, 또는 비회원 글의 검증 토큰·비밀번호 확인 중 하나를 만족해야 수정할 수 있고, 조건 미충족 시 403을 반환합니다. 작성 경로와 같은 권한·설정 규칙을 적용합니다 — 공지 여부를 바꾸려면 게시판 관리 권한 또는 공지 등록 권한이 필요하고, 비밀글 기능이 꺼진 게시판에서는 일반글을 비밀글로 바꿀 수 없으며(기능을 끄기 전의 비밀글은 그대로 수정 가능), 비밀글 필수 게시판에서는 `is_secret` 을 보내면 항상 비밀글로 저장됩니다.

`password` 와 `verification_token` 은 **본인 확인용 자격증명이며 저장되지 않습니다.** 게시글 비밀번호는 작성 시점에 설정된 값이 그대로 유지되며, 이 엔드포인트로 변경할 수 없습니다(수정 요청에 실린 값을 저장하면 저장된 해시가 평문으로 덮여 이후 본인 확인이 불가능해집니다). 같은 규칙이 댓글 수정 엔드포인트에도 적용됩니다.


### GET /api/modules/sirsoft-board/boards/{slug}/posts/{id}/navigation
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.navigation -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.navigation`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@navigation`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts/{id}/navigation HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| prev | null | `null` | 정렬 기준상 이전 글 정보 (없거나 공지·답글·조회 실패 시 null) |
| next | null | `null` | 정렬 기준상 다음 글 정보 (없거나 공지·답글·조회 실패 시 null) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글 목록을 조회했습니다.",
    "data": {
        "prev": null,
        "next": null
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 게시글 상세 화면의 이전/다음 글 정보를 조회합니다(상세 API에서 분리한 비동기 로딩용). `auth:sanctum` + `sirsoft-board.{slug}.posts.read` 권한이 필요하며, 게시판 정렬 설정과 현재 글의 카테고리를 기준으로 인접 글을 계산합니다. 목록 보기(`sirsoft-board.{slug}.posts.list`)가 없거나(1.3.4) 공지글·답글·존재하지 않는 글이거나 내부 조회 실패 시에도 403·500 대신 `{prev: null, next: null}` 로 안전하게 응답하며, manager 가 `del=1` 을 주면 삭제된 글까지 후보에 포함합니다. 권한 범위가 「본인만」·「소유역할」이면 그 범위의 글(항목)만 담깁니다(1.2.1+).


### POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/verify-password
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.verify-password -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.verify-password`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@verifyPassword`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |
| password | body | string | 예 | — | 비밀번호 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/verify-password HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: application/json

{
    "password": "Password123!"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드. 검증 성공 시 `password_verified` 플래그가 설정되어 게시글 상세(`PostResource`)를 그대로 반환합니다 — 즉 `GET /boards/{slug}/posts/{id}` 와 동일 스키마이며, 차이는 비밀글이라도 `content` 와 `attachments` 가 채워진다는 점입니다._

_이 응답은 `data` 밖 최상위에 다음 두 필드를 함께 싣습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| secret_view_token | string | `k3Jd…40자` | 열람 토큰. 이후 요청에 `X-Board-Secret-View-Token` 헤더로 실어 보내면 비밀번호를 맞힌 사실이 인정됩니다(댓글·답글·신고·반응·답변 열람). 토큰은 브라우저에 하나이고 서버가 글별 인증(grant)을 기록합니다 — 이미 받은 토큰을 헤더로 보내며 다른 글을 인증하면 새 토큰을 만들지 않고 같은 토큰에 그 글의 grant 만 더합니다(발급 당시와 같은 신원일 때만). grant 는 그 글에만 유효하고 소비되지 않습니다(1.2.1+). |
| secret_view_expires_at | string | `2026-09-04T20:55:42+09:00` | 토큰의 만료 시각 (ISO 8601) — 가장 늦게 끝나는 grant 의 만료. grant 마다 기간은 코어 설정 `cache.post_verify_token_ttl` 을 따릅니다. |

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 게시글 기본 키 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>비밀글 본문입니다.</p>` | 본문 내용 (비밀번호 검증 성공으로 노출됨) |
| content_mode | string | `html` | 본문 편집 모드 (html / text) |
| category | null | `null` | 게시글 분류 |
| author | object | `{"uuid":null,"name":"비회원 작성자","email":null,"avatar":null,"status":null,"status_label":null,"is_guest":true}` | 작성자 정보 |
| is_secret | boolean | `true` | 비밀글 여부 |
| is_notice | boolean | `false` | 공지 여부 |
| status | string | `published` | 게시 상태 (PostStatus Enum 값) |
| status_label | string | `게시됨` | 게시 상태 표시 라벨 |
| view_count | integer | `43` | 조회수 |
| comment_count | integer | `0` | 댓글 수 (집계) |
| reply_count | integer | `0` | 답변글 수 (집계) |
| attachment_count | integer | `1` | 첨부 수 (집계) |
| has_attachment | boolean | `true` | 첨부 보유 여부 |
| attachments | array | `[{"id":155,"hash":"apidocsmpl1","original_filename":"apidoc.pdf", …}]` | 첨부파일 목록 (검증 성공으로 노출됨) |
| comments | array | `[]` | 댓글 목록 (관계 로드 시) |
| parent_id | null | `null` | 답변글의 원글 식별자 |
| depth | integer | `0` | 계층 트리 깊이 |
| is_reply | boolean | `false` | 답변글 여부 |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | 표시용 일시 포맷 |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 |
| is_author | boolean | `false` | 현재 사용자가 작성자인지 여부 |
| is_guest_post | boolean | `true` | 비회원 작성 게시글 여부 |
| is_owner | boolean | `false` | 현재 인증 사용자가 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":false, …}` | 현재 사용자의 게시판별 세부 권한 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "비밀번호가 확인되었습니다.",
    "data": {
        "id": 1,
        "title": "API 문서 샘플 비밀글",
        "content": "<p>비밀글 본문입니다.</p>",
        "content_mode": "html",
        "category": null,
        "author": {
            "uuid": null,
            "name": "비회원 작성자",
            "email": null,
            "avatar": null,
            "status": null,
            "status_label": null,
            "is_guest": true
        },
        "is_secret": true,
        "is_notice": false,
        "status": "published",
        "status_label": "게시됨",
        "view_count": 43,
        "comment_count": 0,
        "reply_count": 0,
        "attachment_count": 1,
        "has_attachment": true,
        "attachments": [
            {
                "id": 155,
                "hash": "apidocsmpl1",
                "original_filename": "apidoc.pdf",
                "mime_type": "application/pdf",
                "size": 102400,
                "size_formatted": "100 KB",
                "collection": "attachments",
                "order": 0,
                "download_url": "/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1",
                "preview_url": null,
                "is_image": false,
                "meta": null
            }
        ],
        "comments": [],
        "parent_id": null,
        "depth": 0,
        "is_reply": false,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "4시간 전",
        "updated_at": "2026-07-08 10:41:34",
        "deleted_at": null,
        "is_author": false,
        "is_guest_post": true,
        "is_owner": false,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_read_secret": false,
            "can_read_comments": true,
            "can_write_comments": true,
            "can_upload": true,
            "can_download": true,
            "can_manage": false,
            "can_access_admin": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 회원 글이거나 비밀번호가 없는 글 (`password_verify_not_allowed`·`no_password_set`) |
| 403 | Forbidden | 비밀번호가 일치하지 않는 경우 (`비밀번호가 일치하지 않습니다.`), 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없는 경우, 게시글 조회 권한 범위 밖 글 (`auth.scope_denied`) |
| 404 | Not Found | 활성 게시판 또는 게시글이 없는 경우 |
| 422 | Unprocessable Entity | `password` 누락 등 검증 실패 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 글 비밀번호·원글 비밀번호 확인을 합쳐 IP 당 분당 10회를 넘은 경우 (`auth.too_many_attempts`, 1.2.1+) |
| 500 | Internal Server Error | 검증 처리 중 예외 (`비밀번호 검증에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 비밀글 열람을 위해 비밀번호를 검증합니다. `auth:sanctum` + `sirsoft-board.{slug}.posts.read` 권한이 필요하며, 주로 비회원 비밀글의 내용을 확인할 때 사용합니다. 검증에 성공하면 `password_verified` 플래그가 설정되어 게시글 본문과 첨부파일을 포함한 상세를 반환하고, 실패 시 서비스가 지정한 에러 키/코드로 응답합니다.


### POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/verify-thread-password
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.verify-thread-password -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.verify-thread-password`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@verifyThreadPassword`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read` + `throttle:sirsoft-board.secret-password-verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 열려는 답변 게시글의 식별자 |
| password | body | string | 예 | — | 스레드 조상(비회원 글)의 비밀번호 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/verify-thread-password HTTP/1.1
Host: api.example.com
Accept: application/json
X-Board-Secret-View-Token: {이미 받은 열람 토큰 — 있으면}
Content-Type: application/json

{
    "password": "Password123!"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `GET /boards/{slug}/posts/{id}` 와 같은 게시글 상세(`PostResource`)이며, 맞힌 조상의 grant 로 판정되어 답변 본문·첨부가 채워집니다. `data` 밖 최상위에 `secret_view_token`·`secret_view_expires_at` 을 함께 싣습니다(verify-password 와 같은 의미). 어느 조상이 맞았는지(조상 ID)는 싣지 않습니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| secret_view_token | string | `k3Jd…40자` | 열람 토큰 (최상위). 요청이 같은 신원의 살아 있는 토큰을 보냈으면 그 토큰에 grant 를 더해 같은 값을 돌려줍니다 |
| secret_view_expires_at | string | `2026-10-15T20:55:42+09:00` | 토큰 만료 시각 (최상위, ISO 8601) |
| content | string | `<p>답변 본문입니다.</p>` | 답변 본문 (검증 성공으로 노출됨) |
| thread_password_available | boolean | `false` | 이미 열렸으므로 false |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "원글 비밀번호가 확인되었습니다.",
    "data": {
        "id": 2,
        "title": "Re: 문의드립니다",
        "content": "<p>답변 본문입니다.</p>",
        "is_secret": true,
        "parent_id": 1,
        "thread_password_available": false,
        "reply_locked_by_secret_ancestor": false
    },
    "secret_view_token": "k3Jd...",
    "secret_view_expires_at": "2026-10-15T20:55:42+09:00"
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 400 | Bad Request | 원글(루트)이거나 공개 답변이거나, 비회원·비밀번호가 있는 살아 있는 조상이 없거나, 게시판 설정이 답변마다 따로(`per_post`)인 경우 (`sirsoft-board::messages.posts.thread_password_not_applicable`) |
| 403 | Forbidden | 비밀번호가 어느 후보 조상과도 일치하지 않는 경우 (`sirsoft-board::messages.posts.password_incorrect`, 토큰 미발급), 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없거나 게시글 조회 권한 범위 밖 글 (`auth.scope_denied`) |
| 404 | Not Found | 활성 게시판 또는 게시글이 없는 경우 (삭제된 글은 manager 만) |
| 422 | Unprocessable Entity | `password` 누락 등 검증 실패 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 글 비밀번호·원글 비밀번호 확인을 합쳐 IP 당 분당 10회를 넘은 경우 (`auth.too_many_attempts`) |
| 500 | Internal Server Error | 검증 처리 중 예외 (`비밀번호 검증에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 답변 화면으로 바로 들어온 비회원이 원글 비밀번호로 비밀 답변을 엽니다(1.2.1+). 후보는 가까운 조상부터 「비회원이 쓴·비밀번호가 있는·삭제되지 않은 글」 최대 10개이며 비밀 여부는 따지지 않습니다 — 비회원이 공개로 쓴 질문의 비밀 답변도 질문 비밀번호로 엽니다. 처음 일치한 조상에 열람 토큰 grant 를 더하므로, 이후 그 조상의 하위 답변은 경로 규칙으로 열립니다. 상세 응답의 `thread_password_available` 이 true 일 때만 화면이 이 폼을 보여 줍니다.


### POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/verify-password-for-modify
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.verify-password-for-modify -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.verify-password-for-modify`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostController@verifyPasswordForModify`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |
| password | body | string | 예 | — | 비밀번호 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/verify-password-for-modify HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
Content-Type: application/json

{
    "password": "Password123!"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| verified | boolean | `true` | 비밀번호 검증 성공 여부 (성공 응답에서는 항상 true) |
| post_id | integer | `237` | 검증 대상 게시글 식별자 |
| verification_token | string | `G7xk3mQ8pRt1vZ...` (32자 랜덤 문자열) | 이후 수정/삭제 요청에서 비밀번호 대신 사용하는 임시 검증 토큰 (캐시에 저장, 1회 소비) |
| expires_at | string | `2026-07-08T11:41:34+09:00` | 검증 토큰 만료 시각 (PostService::storeDeleteVerifyToken 산출) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "비밀번호가 확인되었습니다.",
    "data": {
        "verified": true,
        "post_id": 1,
        "verification_token": "G7xk3mQ8pRt1vZaB4cD6eF8gH0iJ2kL4",
        "expires_at": "2026-07-08T11:41:34+09:00"
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthorized | 비밀번호가 일치하지 않는 경우 (Service 의 verifyPassword 가 반환한 에러 키/코드) |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.write`)이 없는 경우 |
| 404 | Not Found | 활성 게시판 또는 게시글이 없는 경우 |
| 422 | Unprocessable Entity | `password` 누락 등 검증 실패 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 같은 IP 에서 비밀번호 확인 요청이 분당 10회를 넘은 경우 — 비밀글·스레드·글 수정용·댓글 비밀번호 확인을 합산한다 (`Retry-After` 헤더에 남은 초) |
| 500 | Internal Server Error | 검증 처리 중 예외 (`비밀번호 검증에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글 수정/삭제 전 권한 확인을 위해 비밀번호를 검증합니다. `auth:sanctum` + `sirsoft-board.{slug}.posts.write` 권한이 필요하며, 주로 비회원 글의 소유 확인에 사용합니다. 검증 성공 시 32자 임시 토큰(`verification_token`)과 만료 시각을 발급하여, 이후 수정/삭제 요청에서 비밀번호를 다시 보내지 않고 토큰으로 권한을 증명하게 합니다.


### GET /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.comments.index -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.comments.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\CommentController@index`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.posts.read` + `permission:sirsoft-board.{slug}.comments.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `760` | 기본 키 (내부 식별자) |
| post_id | integer | `237` | post 식별자 (연관 리소스 참조) |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| content | string | `API 문서 샘플 댓글입니다.` | 본문 내용 |
| author | object | `{"uuid":"a231747f-e82e-4cf2-9ae1-a261849dce40","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_secret | boolean | `false` | secret 여부 |
| status | string | `published` | 게시 상태 (published 게시됨 / blinded 블라인드 처리 / deleted 삭제됨 — PostStatus Enum 값) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| replies_count | integer | `0` | replies 개수 (집계) |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| updated_at | string | `2026-07-07 09:34:50` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| is_cascade_deleted | boolean | `false` | cascade deleted 여부 |
| ip_address | null | `null` | 요청/행위가 발생한 IP 주소 |
| action_logs | array | `[]` | 블라인드/복원/삭제 등 운영 처리 이력 (admin.manage 권한 보유자에게만 노출, action/reason/admin_name/created_at — 비권한자는 빈 배열/null) |
| is_author | boolean | `true` | author 여부 |
| is_guest_comment | boolean | `false` | guest comment 여부 |
| is_already_reported | boolean | `false` | already reported 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_write":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "sirsoft-board::messages.comments.index_success",
    "data": [
        {
            "id": 1,
            "post_id": 1,
            "parent_id": null,
            "content": "API 문서 샘플 댓글입니다.",
            "author": {
                "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
                "name": "API 문서 샘플 사용자",
                "email": "apidoc-sample-user@example.com",
                "avatar": null,
                "status": "active",
                "status_label": "활성",
                "is_guest": false
            },
            "is_secret": "{MASKED}",
            "status": "published",
            "status_label": "게시됨",
            "depth": 0,
            "replies_count": 0,
            "created_at": "2026-07-08 10:41:34",
            "created_at_formatted": "4시간 전",
            "updated_at": "2026-07-08 10:41:34",
            "deleted_at": null,
            "is_cascade_deleted": false,
            "ip_address": null,
            "action_logs": [],
            "is_author": true,
            "is_guest_comment": false,
            "is_already_reported": false,
            "is_owner": true,
            "abilities": {
                "can_write": true
            }
        }
    ]
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`·`sirsoft-board.{slug}.comments.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 게시글의 댓글 목록을 조회합니다. `sirsoft-board.{slug}.posts.read` 와 `sirsoft-board.{slug}.comments.read` 권한이 모두 필요하며, 게시판의 댓글 기능이 꺼져 있으면 403을 반환합니다. 조회 범위는 사용자 문맥(`sirsoft-board.{slug}.comments.read` 의 범위 식별자)으로 판정해 글 상세에 실리는 댓글과 같습니다 — 「본인 댓글만」 범위의 회원에게 남의 댓글이 나가지 않습니다. 없는 게시판(`slug`)이면 권한 검사보다 먼저 404 를 반환합니다. 대댓글 계층(`depth`, `replies_count`)을 포함하며, 각 항목에 현재 사용자의 작성자 여부·소유 여부·신고 이력 등이 메타로 담깁니다.

**비밀 댓글** `is_secret=true` 인 댓글의 `content` 는 댓글 작성자 · 대댓글이면 부모 댓글 작성자 · 원글을 열 수 있는 사람(원글 작성자 · 비밀번호를 맞혀 `X-Board-Secret-View-Token` 을 받은 사람 · 비밀글 읽기 권한자 · 게시판 관리자)에게만 실립니다. 그 밖에는 `content=null` 이고 `is_secret` 은 그대로 내려가 화면이 "비밀 댓글입니다" 를 표시합니다. 게시글 상세 응답의 `comments` 도 같은 규칙입니다.

### POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.comments.store -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.comments.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\CommentController@store`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.comments.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| status | body | string | 아니오 | `published` | 댓글 상태. 요청으로 지정할 수 있는 값은 `published` 뿐이다 — `blinded`/`deleted` 는 422 (블라인드·복구는 관리자 전용 엔드포인트) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.comment.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (생성된 댓글 = `CommentResource`, 댓글 목록(`GET .../comments`) 항목과 동일 스키마)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `760` | 생성된 댓글 기본 키 |
| post_id | integer | `237` | 댓글이 속한 게시글 식별자 |
| parent_id | integer \| null | `null` | 대댓글의 상위 댓글 식별자 (최상위 댓글이면 null) |
| content | string | `API 문서 샘플 댓글입니다.` | 댓글 본문 |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자","email":"…","avatar":null,"status":"active","status_label":"활성","is_guest":false}` | 작성자 정보 (비회원이면 `is_guest: true`) |
| is_secret | boolean | `false` | 비밀 댓글 여부 |
| status | string | `published` | 게시 상태 (published / blinded / deleted — PostStatus Enum 값) |
| status_label | string | `게시됨` | 게시 상태 표시 라벨 |
| depth | integer | `0` | 대댓글 계층 깊이 (0 = 최상위) |
| replies_count | integer | `0` | 이 댓글에 달린 대댓글 수 (생성 직후 0) |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `방금 전` | 표시용 일시 포맷 |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| is_cascade_deleted | boolean | `false` | 게시글 삭제로 함께 숨겨진(cascade) 댓글인지 여부 |
| ip_address | string \| null | `null` | 작성 IP (관리 권한자는 원본. 게시판 설정 「글쓴이 IP 보이기」가 켜지고 그 대상(글·답변글·댓글)에 들어가면 일반 사용자에게 `203.0.*.*` 처럼 뒤 자리를 가린 값, 둘 중 하나라도 아니면 null) |
| action_logs | array \| null | `null` | 블라인드/복원/삭제 등 운영 처리 이력 (admin.manage 권한 보유자만) |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 |
| is_guest_comment | boolean | `false` | 비회원 작성 댓글 여부 |
| is_already_reported | boolean | `false` | 현재 사용자가 이 댓글을 이미 신고했는지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_write":true}` | 현재 사용자의 댓글 작성 권한 맵 (사용자 라우트는 `can_write` 만 노출) |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "댓글이 등록되었습니다.",
    "data": {
        "id": 1,
        "post_id": 1,
        "parent_id": null,
        "content": "API 문서 샘플 댓글입니다.",
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "avatar": null,
            "status": "active",
            "status_label": "활성",
            "is_guest": false
        },
        "is_secret": false,
        "status": "published",
        "status_label": "게시됨",
        "depth": 0,
        "replies_count": 0,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "방금 전",
        "updated_at": "2026-07-08 10:41:34",
        "deleted_at": null,
        "is_cascade_deleted": false,
        "ip_address": null,
        "action_logs": null,
        "is_author": true,
        "is_guest_comment": false,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_write": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.comments.write`)이 없거나, 게시판의 댓글 기능이 꺼진 경우 (`이 게시판은 댓글 기능이 비활성화되어 있습니다.`) |
| 404 | Not Found | 게시판 슬러그에 해당하는 게시판이 없는 경우 (`게시판을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지 — 댓글 길이, 금지어, 작성 쿨다운, `published` 가 아닌 `status` 등) |
| 500 | Internal Server Error | 댓글 저장 중 예외 (`댓글 등록에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글에 댓글(또는 대댓글)을 작성합니다. `auth:sanctum` + `sirsoft-board.{slug}.comments.write` 권한이 필요하며, 게시판의 댓글 기능이 꺼져 있으면 403을 반환합니다. 현재 로그인 사용자를 작성자로 저장하고 요청 IP를 기록하며, 스팸 방지 쿨다운이 설정되어 있으면 작성 성공 후 쿨다운을 기록합니다. `parent_id`는 경로의 `{postId}`에 속한 댓글이어야 하며, 다른 게시글의 댓글을 지정하면 422를 반환합니다. 저장되는 `depth`는 부모 댓글 `depth + 1`이고, 게시판 설정 `max_comment_depth`를 넘는 답글은 422로 거절됩니다.


### DELETE /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments/{commentId}
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.comments.destroy -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.comments.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\CommentController@destroy`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.comments.write|sirsoft-board.{slug}.manager` + `throttle:sirsoft-board.secret-password-verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| commentId | path | integer | 예 | — | 대상 comment의 식별자 |
| password | body | string | 아니오 | min 4, max 20 | 비회원 댓글 삭제 시 소유권 확인용 비밀번호. 형식(문자열, 4~20자)은 `DestroyCommentRequest` 가 검증하며, 배열 주입 등 형식 위반은 422. 소유권 판정 자체는 서비스(`canDelete`)가 수행 |
| verification_token | body | string | 아니오 | max 255 | 비회원 댓글 삭제 시 비밀번호 재입력을 대체하는 임시 검증 토큰 (verify-password 로 발급, 1회 소비). 문자열 형식 위반(배열 주입 등)은 422 |
| password | query | string | 아니오 | min 4, max 20 | 위 본문 `password` 와 같은 값을 쿼리 문자열로 보낼 때의 자리. 서버는 본문과 쿼리를 합쳐 한 번에 검증합니다 |
| verification_token | query | string | 아니오 | max 255 | 위 본문 `verification_token` 과 같은 값을 쿼리 문자열로 보낼 때의 자리 (1회 소비) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments/{commentId} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만). 컨트롤러가 `success('...comment.delete_success')` 를 데이터 없이 호출하며, 삭제는 소프트 삭제입니다._

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "댓글이 삭제되었습니다.",
    "data": null
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.comments.write\|sirsoft-board.{slug}.manager`)이 없거나, 게시판의 댓글 기능이 꺼진 경우, 또는 작성자 본인·게시판 관리자·비회원 댓글 비밀번호 확인 중 어느 조건도 만족하지 않는 경우 (`댓글 삭제 권한이 없습니다.`) |
| 404 | Not Found | 게시판 또는 댓글이 없는 경우 (`댓글을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | `password` 가 형식 검증(문자열, 4~20자)을 위반한 경우 (`errors.password` — 배열 주입 차단), `status` 가 `published` 가 아닌 경우 (`errors.status`) |
| 429 | Too Many Requests | 비밀번호(`password`)를 실어 보낸 요청이 같은 IP 에서 분당 10회를 넘은 경우 — 비밀번호 확인 요청과 합산한다. 비밀번호가 없는 요청은 세지 않는다 (`auth.too_many_attempts`, `Retry-After` 헤더에 남은 초, 1.2.4+) |
| 500 | Internal Server Error | 삭제 처리 중 예외 (`댓글 삭제에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 댓글을 삭제합니다. `auth:sanctum` + `sirsoft-board.{slug}.comments.write` 또는 게시판 manager 권한이 필요하며, 게시판의 댓글 기능이 꺼져 있으면 403을 반환합니다. 서비스의 `canDelete` 가 작성자 본인·게시판 관리자·비회원 댓글의 비밀번호 확인 여부를 판정하며, 조건 미충족 시 403을 반환합니다. 경로의 `{postId}`에 속한 댓글만 대상이 됩니다 — 다른 게시글의 댓글 ID를 지정하면 404를 반환하며 해당 댓글은 변경되지 않습니다.


### PUT /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments/{commentId}
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.comments.update -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.comments.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\CommentController@update`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근) + `permission:sirsoft-board.{slug}.comments.write|sirsoft-board.{slug}.manager` + `throttle:sirsoft-board.secret-password-verify`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| commentId | path | integer | 예 | — | 대상 comment의 식별자 |
| content | body | string | 예 | 게시판 설정의 min/max 길이 | 수정할 댓글 본문 (금지 키워드 검사 포함) |
| password | body | string | 조건부 | min 4, max 20 | 비회원 댓글 수정 시 소유권 확인용 비밀번호 (검증 토큰이 있으면 생략 가능) |
| verification_token | body | string | 아니오 | max 255 | 비회원 댓글 수정 시 비밀번호 재입력을 대체하는 임시 검증 토큰 (verify-password 로 발급, 1회 소비) |
| status | body | string | 아니오 | `published` | 댓글 상태. 요청으로 지정할 수 있는 값은 `published` 뿐이다 — `blinded`/`deleted` 는 422 (블라인드·복구는 관리자 전용 엔드포인트) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.comment.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/comments/{commentId} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}   (optional.sanctum: 비회원은 헤더 생략 가능)
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (수정된 댓글 = `CommentResource`, 댓글 목록 항목과 동일 스키마)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `760` | 댓글 기본 키 |
| post_id | integer | `237` | 댓글이 속한 게시글 식별자 |
| parent_id | integer \| null | `null` | 대댓글의 상위 댓글 식별자 |
| content | string | `수정된 댓글 본문입니다.` | 수정된 댓글 본문 |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자","email":"…","avatar":null,"status":"active","status_label":"활성","is_guest":false}` | 작성자 정보 |
| is_secret | boolean | `false` | 비밀 댓글 여부 |
| status | string | `published` | 게시 상태 (PostStatus Enum 값) |
| status_label | string | `게시됨` | 게시 상태 표시 라벨 |
| depth | integer | `0` | 대댓글 계층 깊이 |
| replies_count | integer | `0` | 대댓글 수 (집계) |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | 표시용 일시 포맷 |
| updated_at | string | `2026-07-08 11:02:10` | 최종 수정 일시 (수정 후 갱신됨) |
| deleted_at | null | `null` | 소프트 삭제 일시 |
| is_cascade_deleted | boolean | `false` | 게시글 삭제로 함께 숨겨진(cascade) 댓글인지 여부 |
| ip_address | string \| null | `null` | 작성 IP (관리 권한자는 원본. 게시판 설정 「글쓴이 IP 보이기」가 켜지고 그 대상(글·답변글·댓글)에 들어가면 일반 사용자에게 `203.0.*.*` 처럼 뒤 자리를 가린 값, 둘 중 하나라도 아니면 null) |
| action_logs | array \| null | `null` | 운영 처리 이력 (admin.manage 권한 보유자만) |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 |
| is_guest_comment | boolean | `false` | 비회원 작성 댓글 여부 |
| is_already_reported | boolean | `false` | 현재 사용자가 이 댓글을 이미 신고했는지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_write":true}` | 현재 사용자의 댓글 작성 권한 맵 |

> 참고: 비회원 댓글 수정 시 함께 보내는 `password` 는 소유 검증용으로만 사용되며 저장 대상에서 제외됩니다.

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "댓글이 수정되었습니다.",
    "data": {
        "id": 1,
        "post_id": 1,
        "parent_id": null,
        "content": "수정된 댓글 본문입니다.",
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "avatar": null,
            "status": "active",
            "status_label": "활성",
            "is_guest": false
        },
        "is_secret": false,
        "status": "published",
        "status_label": "게시됨",
        "depth": 0,
        "replies_count": 0,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "4시간 전",
        "updated_at": "2026-07-08 11:02:10",
        "deleted_at": null,
        "is_cascade_deleted": false,
        "ip_address": null,
        "action_logs": null,
        "is_author": true,
        "is_guest_comment": false,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_write": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.comments.write\|sirsoft-board.{slug}.manager`)이 없거나, 게시판의 댓글 기능이 꺼진 경우, 또는 작성자 본인·게시판 관리자·비회원 댓글 비밀번호 확인 중 어느 조건도 만족하지 않는 경우 (`댓글 수정 권한이 없습니다.`) |
| 404 | Not Found | 게시판 또는 댓글이 없는 경우 (`댓글을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 429 | Too Many Requests | 비밀번호(`password`)를 실어 보낸 요청이 같은 IP 에서 분당 10회를 넘은 경우 — 비밀번호 확인 요청과 합산한다. 비밀번호가 없는 요청은 세지 않는다 (`auth.too_many_attempts`, `Retry-After` 헤더에 남은 초, 1.2.4+) |
| 500 | Internal Server Error | 수정 처리 중 예외 (`댓글 수정에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 댓글을 수정합니다. `auth:sanctum` + `sirsoft-board.{slug}.comments.write` 또는 게시판 manager 권한이 필요하며, 게시판의 댓글 기능이 꺼져 있으면 403을 반환합니다. 서비스의 `canUpdate` 가 작성자 본인·게시판 관리자·비회원 댓글의 비밀번호 확인 여부를 판정하며, 검증용 `password` 는 저장에서 제외됩니다. 경로의 `{postId}`에 속한 댓글만 대상이 됩니다 — 다른 게시글의 댓글 ID를 지정하면 404를 반환하며 해당 댓글은 변경되지 않습니다. 요청 본문에서는 `content`·`is_secret`·`status`만 반영되며, `post_id`·`parent_id`·`depth` 등 그 밖의 필드를 함께 보내도 무시됩니다.


### POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/react
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.react -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.react`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ReactionController@react`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| reaction_type_id | body | integer | 예 | 존재하는 활성 유형이면서 게시판이 켠(`active_reaction_types`) 유형 | 반응 유형 ID. 지금 내 반응과 같은 유형이면 해제, 다른 유형이면 전환합니다 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/react HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reaction_type_id": 1
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| action | string | `add` | 수행된 동작. `add`(새 반응), `change`(다른 유형으로 전환), `remove`(같은 유형 재요청으로 해제) |
| my_reaction_type_id | integer | `1` | 처리 후 내 반응 유형 ID. 해제(`remove`)했으면 `null` |
| reaction_counts | object | `{"1":18,"2":2}` | 처리 직후 대상의 유형별 반응 수. 키는 유형 ID 문자열이며, 한 번 집계에 나타난 유형은 0건이 되어도 키가 남습니다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "반응을 남겼습니다.",
    "data": {
        "action": "add",
        "my_reaction_type_id": 1,
        "reaction_counts": {
            "1": 18,
            "2": 2
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없는 경우 |
| 403 | Forbidden | 게시글 조회 권한 범위(「본인만」 또는 「소유역할」) 밖 글 (`auth.scope_denied`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없거나 (`게시판을 찾을 수 없습니다: {slug}`), 게시글이 그 게시판 소속이 아니거나 없는 경우 (`게시글을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | `reaction_type_id` 가 없거나 정수가 아니거나 게시판이 켜지 않은 유형인 경우 (`errors` 에 필드별 메시지) |
| 422 | Unprocessable Entity | 반응 기능이 꺼진 게시판 (`이 게시판은 반응 기능이 비활성화되어 있습니다.`), 본인 글 (`본인 글에는 반응할 수 없습니다.`), 열람할 수 없는 비밀글 (`열람 권한이 없는 비밀글에는 반응할 수 없습니다.`). `errors.code` 는 `reaction_not_allowed` |
| 500 | Internal Server Error | 처리 실패 (`반응 처리에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글에 반응(추천/비추천 등)을 남깁니다. 기존 반응이 없으면 `add`, 다른 유형이면 `change`(이전 유형 -1, 새 유형 +1), 같은 유형을 다시 보내면 `remove`(반응 행 삭제)로 처리합니다. 대상 단위로 잠금을 잡은 트랜잭션 안에서 판단하고 카운트를 실제 반응 행 수로 다시 집계하므로, 연달아 보낸 요청의 도착 순서가 바뀌어도 카운트가 어긋나지 않습니다. 회원 전용(`auth:sanctum`)이고 7.1.0 부터 그 게시판의 글 읽기 권한(`sirsoft-board.{slug}.posts.read`)이 필요합니다. 반응 기능이 꺼진 게시판, 본인 글, 게시판이 켜지 않은 유형은 422 입니다. 비밀글은 본문을 열람할 수 있는 사람만 반응할 수 있으며, 판정은 댓글과 신고가 쓰는 `SecretContentGate` 와 같습니다. 반응 기능 전반의 안내는 [reaction.md](reaction.md) 에 있습니다.

**동작**

| 상황 | 결과 (`data.action`) | 카운트 변화 |
| --- | --- | --- |
| 기존 반응 없음 | `add` | 해당 유형 +1 |
| 기존 반응이 다른 유형 | `change` | 이전 유형 -1, 신규 유형 +1 |
| 기존 반응이 같은 유형 | `remove` | 해당 유형 -1 (반응 행 삭제) |

글당 반응은 1개입니다. 반응은 로그인 회원만 남길 수 있고 본인 글에는 남길 수 없습니다. 비밀글은 그 글 본문을 볼 수 있는 사람만 반응할 수 있습니다. 작성자는 본인 글 금지로 막히고, 비밀번호를 확인한 사람(열람 토큰), 답변 경로 규칙으로 원글이 열린 사람, 비밀글 조회 권한자(역할 범위 적용), 게시판 관리자는 통과합니다. 본문이 가려진 사람은 422 입니다(1.2.1+).


### POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/reports
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.reports.store -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.reports.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\ReportController@storePostReport`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| reason_type | body | string | 예 | — | 신고 사유 유형 (ReportReasonType Enum 값 중 하나 — 스팸/욕설 등) |
| reason_detail | body | string | 예 | min 1, max 1000 | 신고 사유 상세 설명 (1~1000자) |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/reports HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason_type": "예시값",
    "reason_detail": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (접수된 신고 케이스 = `ReportResource` — 댓글 신고 응답과 동일 스키마이며 `target_type` 만 `post` 로 다릅니다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 신고 케이스 기본 키 |
| board_id | integer | `1` | 신고가 접수된 게시판 식별자 |
| board | object | `{"id":1,"name":"API 문서 샘플 게시판","slug":"apidoc-sample-board","title":"API 문서 샘플 게시글","current_status":null,"deleted_at":null}` | 게시판 정보 + 신고 대상 제목/현재 상태 |
| target_type | string | `post` | 신고 대상 유형 (`post` 게시글 — ReportType Enum 값) |
| target_type_label | string | `게시글` | 신고 대상 유형 표시 라벨 |
| target_id | integer | `237` | 신고 대상(게시글) 식별자 |
| post_id | integer | `237` | 신고 대상 게시글 식별자 (게시글 신고에서는 `target_id` 와 동일) |
| content | null | `null` | 신고 대상 본문 (상세 조회 라우트에서만 채워짐) |
| content_mode | string | `html` | 신고 대상 본문 편집 모드 (html / text) |
| content_preview | string | `API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.` | 신고 대상 본문 미리보기 (앞 100자) |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자","email":"…","is_guest":false}` | 신고 대상 게시글의 작성자 |
| reporter | object \| null | `{"uuid":"…","name":"신고자","email":"reporter@example.com","is_guest":false}` | 최초 신고자 (첫 번째 신고 로그 기준) |
| reason_type | string | `spam` | 대표 신고 사유 유형 (abuse, hate_speech, spam, copyright, privacy, misinformation, sexual, violence, other) |
| reason_type_label | string | `스팸/광고` | 대표 신고 사유 표시 라벨 |
| status | string | `pending` | 신고 케이스 처리 상태 (접수 직후 `pending`) |
| status_label | string | `대기` | 처리 상태 표시 라벨 |
| status_variant | string | `warning` | 처리 상태 UI 배지 변형값 |
| processor | null | `null` | 처리 관리자 (uuid/name — 미처리 시 null) |
| processed_at | null | `null` | 처리 일시 (미처리 시 null) |
| metadata | null | `null` | 신고 메타(IP/User-Agent) — 상세 조회 라우트에서만 노출 |
| report_count | null | `null` | 케이스 누적 신고 건수 (목록 그룹 조회에서만 채워짐) |
| last_reported_at | string | `2026-07-08 10:41:34` | 마지막 신고 일시 — 이 케이스에 들어온 가장 늦은 신고 시각(추가 신고·재접수 때마다 갱신). 목록 정렬·기간 거르개 기준 |
| is_reactivated | boolean | `false` | 반려/중단 후 재접수된 케이스인지 여부 |
| target_status | null | `null` | 신고 대상 현재 상태 (목록 그룹 조회에서만 채워짐) |
| target_trigger_type | null | `null` | 신고 대상 상태 변경 주체 (목록 그룹 조회에서만 채워짐) |
| target_status_label | null | `null` | 신고 대상 상태 표시 라벨 (목록 그룹 조회에서만 채워짐) |
| created_at | string | `2026-07-08 10:41:34` | 신고 케이스 생성 일시 |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 신고의 신고자인지 여부 |
| abilities | object | `{"can_view":false,"can_manage":false}` | 현재 사용자의 신고 조회/관리 권한 맵 |

**응답 예시**

```http
HTTP/1.1 201
```

```json
{
    "success": true,
    "message": "신고가 접수되었습니다.",
    "data": {
        "id": 1,
        "board_id": 1,
        "board": {
            "id": 1,
            "name": "API 문서 샘플 게시판",
            "slug": "apidoc-sample-board",
            "title": "API 문서 샘플 게시글",
            "current_status": null,
            "deleted_at": null
        },
        "target_type": "post",
        "target_type_label": "게시글",
        "target_id": 1,
        "post_id": 1,
        "content": null,
        "content_mode": "html",
        "content_preview": "API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.",
        "author": {
            "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
            "name": "API 문서 샘플 사용자",
            "email": "apidoc-sample-user@example.com",
            "is_guest": false
        },
        "reporter": null,
        "reason_type": null,
        "reason_type_label": null,
        "status": "pending",
        "status_label": "대기",
        "status_variant": "warning",
        "processor": null,
        "processed_at": null,
        "metadata": null,
        "report_count": null,
        "last_reported_at": "2026-07-08 10:41:34",
        "is_reactivated": false,
        "target_status": null,
        "target_trigger_type": null,
        "target_status_label": null,
        "created_at": "2026-07-08 10:41:34",
        "updated_at": "2026-07-08 10:41:34",
        "is_owner": true,
        "abilities": {
            "can_view": false,
            "can_manage": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 게시판의 신고 기능이 꺼진 경우(`이 게시판은 신고 기능이 비활성화되어 있습니다.`), 본인이 작성한 글 신고(`본인이 작성한 글은 신고할 수 없습니다.`), 블라인드/삭제된 대상 신고(`신고할 수 없는 대상입니다.`) |
| 403 | Forbidden | 게시글 조회 권한 범위(「본인만」·「소유역할」) 밖 글 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | 게시판 슬러그에 해당하는 게시판이 없는 경우 |
| 409 | Conflict | 동일 대상에 이미 신고한 이력이 있는 경우 (`이미 신고한 내역이 있습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 신고 접수 중 예외 (`신고 접수에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 특정 게시글을 신고합니다. 신고는 회원 전용이라 컨트롤러가 `AuthBaseController` 를 상속해 로그인 사용자만 호출할 수 있으며, 게시판의 신고 기능이 꺼져 있으면 403을 반환합니다. 본인 글 신고, 블라인드/삭제된 대상 신고는 차단되고, 이미 신고한 대상이면 409(중복)로 응답합니다. 신고 사유 유형(`reason_type`)과 상세(`reason_detail`)를 받아 신고를 접수하며 사용자 활동 로그를 남깁니다. 7.1.0 부터 그 게시판의 글 읽기 권한(`sirsoft-board.{slug}.posts.read`)이 없으면 403 입니다.

**응답 본문** 신고 생성 응답에는 대상 본문(`content` · `content_preview`)이 실리지 않습니다(`null`). 대상 본문 미리보기는 관리자 신고 목록·상세에서만 제공합니다. 열람할 수 없는 비밀글은 신고 자체가 403 입니다.

### POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/scrap/toggle
<!-- @generated:start:api.modules.sirsoft-board.boards.posts.scrap.toggle -->
- **라우트명**: `api.modules.sirsoft-board.boards.posts.scrap.toggle`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\PostScrapController@toggle`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/boards/{slug}/posts/{postId}/scrap/toggle HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| added | boolean | `true` | `true` 면 스크랩을 등록했고, `false` 면 기존 스크랩을 해제했습니다 |
| scrap_count | integer | `13` | 토글 직후의 게시글 스크랩 수. 화면은 이 값으로 수치를 바로 고칩니다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글을 스크랩했습니다.",
    "data": {
        "added": true,
        "scrap_count": 13
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.posts.read`)이 없는 경우 |
| 403 | Forbidden | 게시판의 스크랩 기능(`use_scrap`)이 꺼진 경우 (`이 게시판은 스크랩 기능이 비활성화되어 있습니다.`) |
| 403 | Forbidden | 본문을 볼 수 없는 글(잠긴 비밀글·남의 블라인드 글)을 새로 등록하는 경우 (`본문을 볼 수 없는 글은 스크랩할 수 없습니다.`, 1.3.3+) |
| 403 | Forbidden | 게시글 조회 권한 범위(「본인만」 또는 「소유역할」) 밖 글 (`auth.scope_denied`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없거나, 게시글이 그 게시판 소속이 아니거나 없는 경우 (`게시글을 찾을 수 없습니다.`) |
| 500 | Internal Server Error | 처리 실패 (`스크랩 처리에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시글 상세의 스크랩 버튼이 쓰는 토글입니다(찜 기능과 같은 토글 방식). 이미 스크랩한 글이면 해제하고 아니면 등록하며, `added` 로 결과를 구분해 상세 버튼의 「스크랩」과 「스크랩됨」 상태를 바꿉니다. 스크랩 레코드 변경과 `board_posts.scrap_count` 의 원자적 증감을 한 트랜잭션으로 묶고, 화면은 응답의 `scrap_count` 로 수치를 다시 조회하지 않고 바로 고칩니다. 요청 본문은 없습니다. 회원 전용(`auth:sanctum`)이고 7.1.0 부터 그 게시판의 글 읽기 권한(`sirsoft-board.{slug}.posts.read`)이 필요합니다. 게시판의 `use_scrap` 이 꺼져 있으면 403, `postId` 가 그 게시판 소속이 아니면 404 입니다(다른 게시판 글을 스크랩하는 교차 접근 차단). 본인 글도 스크랩할 수 있습니다(개인 북마크). 1.3.3 부터 본문을 볼 수 없는 글은 등록할 수 없고(403), 그 전에 담아 둔 글의 해제는 그대로 됩니다 — 비밀번호로 연 비밀글은 열람 토큰(`X-Board-Secret-View-Token`)을 함께 보내야 등록됩니다. 처리 전후로 `sirsoft-board.scrap.before_toggle`, `sirsoft-board.scrap.after_toggle` 훅이 발화합니다. 마이페이지 목록과 해제는 [scraps.md](scraps.md), 회원용 스크랩 안내는 [scrap.md](scrap.md) 에 있습니다.


### GET /api/modules/sirsoft-board/boards/groups/{groupSlug}
<!-- @generated:start:api.modules.sirsoft-board.boards.groups.show -->
- **라우트명**: `api.modules.sirsoft-board.boards.groups.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\User\BoardGroupController@show`
- **인증/권한**: `optional.sanctum` (선택적 인증: 회원/비회원 모두 접근)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| groupSlug | path | string | 예 | — | 그룹 주소 |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| id / slug / name / description | — | 그룹 정보 (현재 로케일) |
| main_url | string | 그룹 메인 주소 `/boards/group/{slug}` |
| boards | array | 그 그룹에서 요청자가 목록을 볼 수 있는 게시판 (`id`·`slug`·`name`·`description`·`recent_included`), 게시판 순서대로. `recent_included` 가 false 면 최근 글 묶음 상한(`limits.group_main_boards_max`)을 넘어 최근 글 응답에 들지 않는다 |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 접근 제한 그룹에 비회원이 들어온 경우 |
| 403 | Forbidden | 접근 제한 그룹의 명단 밖 회원 |
| 404 | Not Found | 없는 그룹, 또는 「사용 안 함」 그룹(관리자 제외) |

<!-- @generated:end -->

**설명** 1.3.4 에서 더한 그룹 메인 화면(`/boards/group/{slug}`)의 자료입니다. 각 게시판의 최근 글은 `GET /boards/posts/recent?board_group={slug}` 로 한 번에 받습니다(그 요청에 `boards` 를 함께 주면 422). 그룹 메인이 한 번에 묶는 게시판 수는 `config/board.php` 의 `limits.group_main_boards_max`(기본 30)까지입니다.
