# Board API 레퍼런스

> **소유**: module `sirsoft-board` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Board 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---

## 목록 보기·글 읽기 분리와 답변·HTML 권한 (1.3.4)

| 경로 | 요구 권한 |
|---|---|
| `GET boards/{slug}/posts` (목록·검색) | `posts.list`. 글 읽기가 없으면 행의 `content_preview`·`thumbnail`·`extra_fields` 가 비고, 검색은 제목과 작성자만 본다 |
| `GET boards/{slug}/posts/{id}`·`navigation`·`verify-password` | `posts.read` |
| `GET boards/{slug}/posts/{postId}/comments` | `posts.read` **그리고** `comments.read` |
| `GET boards/{slug}/attachment/{hash}` | `posts.read` **그리고** `attachments.download` |
| `POST boards/{slug}/posts` (`parent_id` 없음) | `posts.write` |
| `PUT`·`DELETE boards/{slug}/posts/{id}` | `posts.write` 또는 게시판 관리(`manager`). 답변은 `posts.write-reply` 나 회원 원글 작성자로도 열린다. 자기 글이 아니면 게시판 관리만 된다 |
| `POST boards/{slug}/posts` (`parent_id` 있음)·`form-data?parent_id=` | `posts.write-reply`. 회원인 원글 작성자는 없어도 자기 글 묶음에 답변할 수 있다 |
| `content_mode=html` 저장 (사용자·관리자·비회원) | `posts.use-html`(관리자 화면은 `admin.manage` 로도 통과). 없으면 **422** `content_mode`(`validation.post.content_mode.html_denied`). 수정은 요청의 `content_mode` 를 먼저 보고, 보내지 않으면 저장된 글의 모드로 판정한다 |

- **상세 403 문구**: 회원이 글 읽기 없이 상세를 열면 `message` 가 「글을 읽을 권한이 없습니다」이고, 목록 보기는 있을 때만
  `errors.list_only: true` 를 싣는다(화면이 [목록] 안내를 덧붙인다). 비회원은 401. 글 읽기는 있고 범위(본인 글만 등)에서 막힌
  회원에게는 싣지 않는다 — 자기 글은 읽을 수 있다.
- **읽기 범위 밖**: 글 읽기 범위 밖의 글로 `form-data`·`form-meta`(`post_id`·`parent_id`)·`verify-password`·
  `verify-password-for-modify` 를 부르면 **403**(`auth.scope_denied`)이다. 다만 회원이 **자기 글 묶음**의 글에 답변하는
  요청(`parent_id`)은 범위 밖 글이어도 연다 — 원글 작성자가 운영자 답변에 다시 답변할 수 있다.
- **답변 폼 차단**: 답변할 수 없는 글(공지·깊이 한도·답변 사용 꺼짐)에 `form-data`·`form-meta` 의 `parent_id` 로 부르면
  저장 검증과 같은 사유 문구로 **403** 이다.
- **볼 수 없는 글의 폼 메타**: 블라인드·삭제 글로 `form-meta?post_id=` 를 부르면 **404** 다(게시판 관리 권한이 있으면 열린다).
- **꺼진 게시판**: 사용 안 함 게시판의 댓글 목록·댓글 비밀번호 확인·첨부 내려받기는 목록·상세와 같이 **404** 다(첨부는 관리자 내려받기 권한이 있으면 열린다).
  이미지 미리보기 주소는 권한을 보지 않는 공개 주소라 게시판을 꺼도 열린다.
- **글 응답 능력**: `abilities.can_modify`(수정·삭제 단추를 보일지 — 답변은 답변글 작성 권한이나 원글 작성자로도 참),
  `abilities.can_open`(이 사람이 상세를 열 수 있는지).
- **폼 데이터 강등**: HTML 권한이 없는 작성자가 html 글을 고치면 `form-data` 가 본문을 글자로 바꿔 `content_mode=text`·
  `html_downgraded: true` 를 싣는다.
- **HTML 정화**: html 본문은 저장 때 script·`on*` 속성·`javascript:` 주소를 걷어 낸다(서식 묶음은 남긴다).
- 글 응답 `abilities.can_write_reply`·`can_use_html`, 게시판 응답 `user_abilities.can_list`·`can_read`(글쓰기 폼 메타도 같은 자리).

## 비밀글 서버측 게이팅 (KVE-2026-1914)

비밀글(`is_secret`)의 원문은 작성자 본인 또는 게시판 관리 권한(`posts.read-secret`/`manager`)을 가진 요청에만 제공됩니다. 판정은 `SecretContentGate`(SSoT)가 담당하며 게시글 상세 외 다음 경로에도 동일하게 적용됩니다.

- **댓글 목록**(`GET .../posts/{postId}/comments`): 부모 게시글이 비밀글이고 열람 권한이 없으면 빈 목록(`200`)을 반환합니다.
- **첨부 서빙**(`GET .../attachment/{hash}`, `.../attachment/{hash}/preview`): 부모 게시글이 비밀글이고 열람 권한이 없으면 `403`. 첨부 요청은 상세와 분리된 요청이라 비밀번호 검증(`password_verified`)은 적용되지 않으며 작성자/관리 권한만 인정합니다.
- **상세/목록 응답**: 비열람자에게 `content`·`title`·`reply`·`attachments`가 마스킹됩니다.
- **첨부 서빙 응답 헤더**: 두 통로 모두 행 메타에서 만든 `ETag`·`Last-Modified`·`Content-Length` 를
  싣고 `If-None-Match`·`If-Modified-Since` 에 `304` 로 답합니다. `304` 는 `200` 이 실었을
  캐시 헤더를 함께 싣고, 클라이언트가 보유한 표현의 검증자를 그대로 돌려줍니다. 파일 이름
  선언(`Content-Disposition`)은 스토리지 계층이 만들며, 서빙 디스크는 각 첨부 행의 `disk` 를
  따릅니다.

---

## 작성자 이름과 비회원 작성자 항목 (1.3.0)

**작성자 이름**

- 응답의 작성자 이름 키(`author.name`, `author_name`, 관리자 화면의 `member.name`, `reporter.name`, `processor.name`)에는 그 화면의 표시 이름이 실립니다. 사용자 화면은 게시판의 「작성자 표시 이름」 설정을, 관리자 화면은 관리자 화면 영역의 설정을 따릅니다. 설정을 바꾸지 않은 사이트는 회원 이름이 그대로 실립니다.
- 비회원 글과 댓글은 입력한 이름이, 탈퇴한 회원은 「탈퇴한 사용자」 문구가 실립니다. 계정이 남지 않은 회원의 글은 이름이 `null` 일 수 있습니다.
- 사용자 화면의 이름은 코어 환경설정 > 회원 > 표시 이름의 「최대 글자 수」(코어 7.2.2)를 넘으면 잘리고 뒤에 `…` 가 붙습니다. 1.3.2 부터 비회원과 계정이 지워진 회원의 이름도 표시 이름 계산기의 비회원 경로를 거쳐 회원 이름과 같게 잘립니다. 탈퇴 문구와 관리자 화면 이름은 자르지 않습니다.
- 사용자 화면의 글, 댓글 작성자 블록(`author`)에는 1.3.2 부터 `profile_public`(boolean)이 실립니다. 회원이 프로필을 공개했으면 `true`, 비공개로 골랐거나 비회원, 탈퇴, 계정이 지워진 회원이면 `false` 입니다. 화면은 이 값이 `false` 면 이름 메뉴의 [프로필 보기], [작성 글]을 숨깁니다. 이름 자체는 공개 여부와 상관없이 그대로 보입니다.
- 관리자 화면 응답에는 실명 보조 값이 더해집니다. 요청한 관리자에게 회원 조회 권한이 있고 실명이 표시 이름과 다를 때만 `real_name`(평평한 `author_name` 옆에는 `author_real_name`) 키가 실리고, 그 밖에는 키 자체가 없습니다. 사용자 화면 응답에는 실리지 않습니다.
- 글 목록의 `sort_by=author` 는 화면에 보이는 이름 순서입니다. `search_field=author` 는 사용자 화면에서는 그 게시판에서 보이는 종류의 값만, 관리자 화면에서는 이름과 닉네임(과 이메일)을 찾습니다.

**글쓰기 화면용 값** — `GET /api/modules/sirsoft-board/boards/{slug}/posts/form-meta`

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| `data.author_display_name` | string 또는 null | 로그인한 회원이 이 게시판에서 보이는 이름. 비회원이면 null |
| `data.author_display_kind` | string 또는 null | 그 이름의 종류 키(`name`, `nickname`, `masked_name`, `masked_id`, `name_nickname`, `field:{항목 키}`) |
| `data.author_display_kind_label` | string 또는 null | 종류의 화면용 이름 |
| `data.board.guest_fields.fixed` | object | 고정 항목의 필수 여부. `{author_name: {required}, password: {required}}` |
| `data.board.guest_fields.post` | array | 비회원 글쓰기에서 받을 항목 계약 목록(게시판이 켠 것만) |
| `data.board.guest_fields.comment` | array | 비회원 댓글 쓰기에서 받을 항목 계약 목록 |

- 항목 계약은 회원 항목과 같은 모양입니다(`key`, `name`, `type`, `label`, `placeholder`, `help`, `required`, `options`, `constraints`, `default` 등). `name` 이 폼 경로이자 검증 오류 키입니다(예: `guest_fields.email`).
- 글 상세(`GET boards/{slug}/posts/{id}`)의 `data.board.guest_fields` 는 비회원 요청에만 같은 모양으로 실립니다. 로그인한 요청에는 `null` 입니다.

**비회원 작성 요청** — `POST boards/{slug}/posts`, `POST boards/{slug}/posts/{postId}/comments`

| 이름 | 타입 | 필수 | 설명 |
| --- | --- | --- | --- |
| `guest_fields` | object | 아니오 | 비회원 작성자 항목 값. `{항목 키: 값}` |
| `guest_fields.{항목 키}` | 항목 유형에 따름 | 게시판 설정에 따름 | 게시판이 그 표면(글 또는 댓글)에서 켠 항목만 받습니다. 필수로 정한 항목이 비면 `422`(오류 키 `guest_fields.{항목 키}`) |

- 꺼진 항목의 값과 회원 요청이 보낸 값은 조용히 무시됩니다. 이름(`author_name`)과 비밀번호(`password`)의 규칙은 종전과 같습니다.
- 로그인한 회원에게 비어 있는 필수 회원 항목이 있으면 글, 댓글, 신고, 반응, 스크랩 쓰기는 `403`(`error_code: required_fields_pending`)입니다. 비밀번호 확인 요청 4종(`…/verify-password`, `…/verify-password-for-modify`, `…/verify-thread-password`, 댓글의 `…/verify-password`)은 거부하지 않습니다.

**게시판 설정** — `GET admin/boards/form-data`, `POST admin/boards`, `PUT admin/boards/{board}`

| 키 | 방향 | 모양 |
| --- | --- | --- |
| `display_name_setting` | 응답, 요청 | `{mode: inherit 또는 fixed 또는 member, kind}`. `fixed` 면 `kind` 필수이고 지금 쓸 수 있는 종류여야 합니다(아니면 `422`, 오류 키 `display_name_setting.kind`) |
| `display_name_options` | 응답 | `{kinds: [{value, label, requires_nickname}], inherited: {mode, kind, kind_label}}`. `inherited` 는 「따름」일 때 적용되는 값 |
| `guest_author_fields` | 응답, 요청 | `{항목 키: {post: {enabled, required}, comment: {enabled, required}}}`. 값은 불리언. 사용이 꺼진 표면의 필수는 저장되지 않습니다 |
| `guest_author_field_rows` | 응답 | 표의 행. `key`, `label`, `type`, `fixed`, `available`, `source_type`, `source_label`, 표면별 `enabled`, `required`, `enabled_locked`, `required_locked`, `lock_reason`. 항목 엔진의 행은 `id` 와 `is_custom`(운영자가 만든 항목이면 true. 그 행만 지울 수 있다)도 싣는다 |

- 생성 요청(`POST admin/boards`)에 `guest_author_fields` 가 없으면 모듈 기본값(아래 「게시판 기본 설정」)을 그대로 컬럼에 담습니다. 나중에 기본값을 바꿔도 이미 만든 게시판은 따라가지 않습니다.
- 운영자 항목은 코어 공용 항목 API 로 만들고 지웁니다: `POST /api/admin/field-sets/sirsoft-board.guest_author/fields`, `DELETE /api/admin/field-sets/sirsoft-board.guest_author/fields/{id}`(권한 `sirsoft-board.boards.update`). 항목은 집합 전체(모든 게시판)에 생기고 지워지며, 지우면 받은 값도 함께 지워집니다. 관리자 게시판 수정 화면은 새 항목을 꺼진 채(`enabled: false`)로 만듭니다.

**게시판 기본 설정** — `GET admin/settings`, `GET admin/settings/basic_defaults`, `PUT admin/settings`

| 키 | 방향 | 모양 |
| --- | --- | --- |
| `basic_defaults.guest_author_fields` | 응답, 요청 | 새 게시판이 물려받는 비회원 작성자 항목 설정. 모양은 게시판별 설정과 같습니다. 저장하지 않았으면 응답은 항목 선언의 값입니다. 이 집합에 없는 항목은 버리고, 사용이 꺼진 표면의 필수는 저장되지 않습니다 |
| `basic_defaults.guest_author_field_rows` | 응답 | 기본값 표의 행(게시판 설정의 `guest_author_field_rows` 와 같은 모양). 요청에 실려 와도 저장하지 않습니다 |

**관리자 글 상세** — `GET admin/board/{slug}/posts/{id}`

| 키 | 모양 |
| --- | --- |
| `data.guest_field_values` | 비회원 글의 작성자가 낸 항목 값. `[{key, label, value, display_value}]`(값이 있는 항목만). 게시판 관리 권한(`sirsoft-board.{slug}.admin.manage`)이 없으면 `null`. 회원 글은 빈 배열 |
| `data.comments[].guest_field_values` | 비회원 댓글의 같은 값. 같은 권한 기준 |

사용자 화면의 글 상세(`GET boards/{slug}/posts/{id}`)에는 이 키가 `null` 입니다.

---

## 글 추가 항목 (1.3.3)

게시판마다 운영자가 만드는 글 입력 항목입니다. 뜻과 제한은 [설정 문서](../settings.md#글-추가-항목-133)에 있습니다.

**항목 관리** — 코어 공용 항목 API 를 그 게시판의 집합 이름 `sirsoft-board.post_fields.{게시판 ID}` 로 부릅니다.

| 요청 | 권한 |
| --- | --- |
| `GET /api/admin/field-sets/sirsoft-board.post_fields.{ID}/fields` | `sirsoft-board.boards.read` |
| `POST …/fields`, `PUT …/fields/{id}`, `PUT …/fields/order`, `DELETE …/fields/{id}` | `sirsoft-board.boards.update` |

- 없는 게시판과, 권한 범위가 제한된 관리자의 범위 밖 게시판은 `404` 입니다.
- 게시판마다 20개를 넘으면 `422`(`key`), 「목록 표시」가 3개를 넘으면 `422`(`admin_list_column`)입니다. 중복 금지(`constraints.unique`)는 받지 않습니다.

**글쓰기·수정 요청** — `POST·PUT boards/{slug}/posts…`, `POST·PUT admin/board/{slug}/posts…`

| 이름 | 타입 | 필수 | 설명 |
| --- | --- | --- | --- |
| `post_fields` | object | 아니오 | 글 추가 항목 값. `{항목 키: 값}` |
| `post_fields.{항목 키}` | 항목 유형에 따름 | 항목 설정에 따름 | 사용 중인 항목만 받고 나머지 키는 무시합니다. 오류는 `422`(오류 키 `post_fields.{항목 키}`)입니다. 수정에서 보내지 않은 항목은 저장된 값을 두고, `null` 이나 빈 값을 보내면 지웁니다 |

**파일·이미지 항목** — 값은 저장 본문에 싣지 않습니다. 첨부 업로드 `POST boards/{slug}/attachments`(관리자는 `admin/board/{slug}/attachments`)에 `file`, `temp_key`, `field_key`(항목 키)를 실어 먼저 올리고,
같은 `temp_key` 로 글을 저장하면 이어집니다. 확장자·크기·개수는 항목의 제한을 따릅니다(`422`, 오류 키 `file`). 파일 항목이 아니면 `422`(`field_key`)입니다. 저장할 때 필수인데 파일이 없거나 개수를 넘으면 오류 키는 `post_fields.{항목 키}` 입니다. 지우기는 첨부 삭제 API 를 씁니다. 비회원 글에 저장된 항목 파일은 `verify-password-for-modify` 가 준 토큰을 `X-Board-Post-Verify-Token` 헤더로 실어야 지울 수 있고, 일반 첨부는 이 토큰으로도 지울 수 없습니다(`403`).

**응답**

| 어디 | 키 | 모양 |
| --- | --- | --- |
| 글 상세(사용자·관리자) | `extra_fields` | `[{key, label, type, value, display_value}]`. 값이 있는 항목만, 항목 순서대로. 본문을 볼 수 없으면 빈 배열. 파일·이미지의 `value` 는 첨부 응답과 같은 모양의 목록 |
| 글 목록(사용자·관리자) | `extra_fields` | `[{key, label, display_value}]`. 「목록 표시」 항목만 |
| 글쓰기 폼 데이터 `posts/form-data` | `post_field_values` | `{항목 키: 저장값}`. 본문을 볼 수 없으면 빈 객체 |
| 게시판 정보(글쓰기 폼 메타, 글 상세의 `board`, 공개 게시판 조회) | `post_fields` | 입력 칸의 항목 계약 목록(회원 항목과 같은 모양, `name` 은 `post_fields.{키}`) |
| 게시판 정보, 목록의 `board.settings` | `post_field_list`, `post_field_search` | 목록에 보일 항목 `[{key, label, type}]`, 검색 대상 항목 `[{key, label}]` |
| 관리자 목록의 `board.settings` | `post_field_sort` | 정렬 기준으로 고를 수 있는 항목 `[{key, label}]` |
| 게시판 설정(`admin/boards…`)과 게시판 정보 | `order_field_key` | `order_by` 가 `field` 일 때의 항목 키. 그 밖에는 `null` |

**검색과 정렬**

| 화면 | 검색 | 정렬 |
| --- | --- | --- |
| 사용자 목록 | `search_field=field:{항목 키}&search=…` | `sort_by=field:{항목 키}&sort_order=asc\|desc` |
| 관리자 목록 | `filters[0][field]=field:{항목 키}&filters[0][value]=…` | 같음 |

- 「검색 대상」이 아니거나 없는 항목이면 사용자 목록은 제목+내용 검색, 관리자 목록은 전체 검색으로 처리합니다. 정렬할 수 없는 항목이면 기본 순서입니다.
- 선택 항목과 예/아니오는 화면에 보이는 이름으로 찾습니다. 숫자는 쉼표를 넣어도 됩니다.
- 본문을 볼 수 없는 글은 값으로 걸리지 않고, 정렬에서는 값 없는 글과 같은 자리에 놓입니다.

**비회원의 글·댓글 수정** — 비밀번호로 본인임을 확인한 비회원은 수정 요청에 `guest_fields` 를 실어 작성자 항목을 고칠 수 있습니다.
저장값은 글쓰기 폼 데이터의 `guest_field_values` 와 댓글 비밀번호 확인 응답의 `guest_field_values`(`{항목 키: 값}`)로 나갑니다.
확인하지 않은 요청, 회원, 게시판 관리자에게는 싣지 않으며(`null`), 그들이 보낸 `guest_fields` 는 무시합니다.

---

## 목록·검색의 총 건수와 답변·댓글 상한

게시판 목록에 `search` 를 얹으면 내부 검색이 수행됩니다. 매칭이 아주 많을 수 있으므로 총
건수는 상한까지만 세며, 상한을 넘으면 응답의 `pagination` 에 정확도가 함께 실립니다
(`total_relation` / `total_is_exact` / `result_cap`). 이때 `last_page` 는 `null` 이고
`has_more_pages` 는 그대로 정확하므로, 마지막 페이지 점프만 감춰지고 다음 페이지 이동은
끝까지 열려 있습니다. 상세 규약은 [pagination.md](../../../../../docs/backend/pagination.md) 를 참고하세요.

검색어에 `+` `-` `*` `"` `<` `>` 같은 문자가 들어와도 오류가 나지 않습니다. 코어 정제기가
FULLTEXT 연산자를 제거한 뒤 검색하며, 연산자만 입력한 경우에는 오류 대신 빈 결과를 돌려줍니다.

게시글 상세 응답의 답변 트리와 댓글 목록에도 같은 상한이 적용됩니다. 한 글에 답변·댓글이
극단적으로 많은 경우 그 지점에서 끊기며, 총 건수는 목록 응답의 집계로 확인할 수 있습니다.

---

## 글 링크·첨부 설명·다운로드 수 (1.3.2)

관리자 글 작성·수정(`POST …/admin/board/{slug}/posts`, `PUT …/posts/{id}`)도 사용자 경로와 같은 `links`·`attachment_descriptions` 를 받습니다
(형식은 [boards.md](boards.md) 「글 링크·첨부 설명·다운로드 수」). 관리자 경로는 「링크 입력」 권한을 보지 않고 게시판 「링크 사용」만 봅니다.
관리자 글 상세·수정 폼에는 `links` 가 실리고, 첨부의 `download_count` 는 게시판 표시 설정과 무관하게 늘 숫자이고, 첨부의 `description` 도 게시판 「파일 설명 사용」과 무관하게 저장값을 그대로 싣습니다 — 설정을 끈 뒤에도 운영자가 예전에 적힌 설명을 확인할 수 있게 하기 위해서입니다(사용자 경로는 꺼지면 `null`).
관리자 첨부 내려받기(`GET …/admin/board/{slug}/attachments/download/{hash}`)는 다운로드 수를 올리지 않습니다.

---


### POST /api/modules/sirsoft-board/admin/board/{slug}/attachments
<!-- @generated:start:api.modules.sirsoft-board.admin.board.attachments.upload -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.attachments.upload`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\AttachmentController@upload`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.attachments.upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| file | body | file | 예 | — | 업로드 파일 |
| post_id | body | integer | 아니오 | min 1 | post 식별자 |
| collection | body | string | 아니오 | max 100 | 첨부 컬렉션 그룹명 (첨부를 용도별로 묶는 키, 미지정 시 default) |
| temp_key | body | string | 아니오 | UUID 또는 `temp_<숫자>_<36진수 소문자>`(7.0.x 화면 꼴) · max 64 | 게시글 작성 전 임시 업로드 세션 키(화면이 `$uuid()` 로 발급, `post_id` 와 함께 생략하면 서버가 UUID 를 발급). `post_id`가 없을 때 이 키로 첨부를 임시 보관했다가 게시글 저장 시점에 연결합니다 (쿼리스트링으로 보내면 body로 병합). |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.attachment.upload_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/board/{slug}/attachments HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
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

_단건 응답: `data` 객체의 필드. FileUploader 컴포넌트 호환을 위해 파일 메타는 `data.data` 로 한 번 더 감싸집니다._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| data | object | `{"id":1,"hash":"apidocsmpl1", ...}` | 업로드된 첨부파일 메타 객체 (아래 하위 필드) |
| data.id | integer | `1` | 첨부파일 기본 키 (게시판별 첨부 테이블의 내부 식별자) |
| data.hash | string | `apidocsmpl1` | 첨부파일 해시 식별자 (다운로드/미리보기 URL 에 사용) |
| data.original_filename | string | `apidoc-sample.png` | 사용자가 업로드한 원본 파일명 |
| data.stored_filename | string | `—` | 스토리지에 실제 저장된 파일명 (충돌 방지용 내부 파일명) |
| data.mime_type | string | `image/png` | 업로드 파일의 MIME 타입 |
| data.size | integer | `2048` | 파일 크기 (바이트) |
| data.url | string | `/api/modules/sirsoft-board/boards/apidoc-sample-board/attachment/apidocsmpl1` | 첨부파일 접근 URL (`AttachmentService::getUrl()` 산물 — 비밀글·삭제글 게이트가 걸린 다운로드 서빙 URL. 공개 자산 디스크를 켜도 직접 URL 로 바뀌지 않는다, 7.0.11+) |
| data.order | integer | `0` | 첨부파일 표시 순서 (0 부터 오름차순) |
| data.created_at | string | `2026-07-08 10:41:34` | 업로드(생성) 일시 |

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
            "id": 1,
            "hash": "apidocsmpl1",
            "original_filename": "apidoc-sample.png",
            "stored_filename": "apidocsmpl1.png",
            "mime_type": "image/png",
            "size": 2048,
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.attachments.upload`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 (슬러그에 해당하는 게시판 없음 — `게시판을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 업로드 처리 실패 (`파일 업로드에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 게시글 첨부파일 1건을 업로드합니다. `auth:sanctum` + admin + 게시판별 `attachments.upload` 권한이 필요하며, `AttachmentService::upload()`가 게시판별 동적 첨부 테이블에 저장합니다. 파일 1개당 용량 상한은 게시판의 `max_file_size`, 비어 있으면 게시판 환경설정 기본값, 그것도 없으면 10MB 순으로 정해지며 게시글 저장 검증과 같은 기준입니다. `post_id`가 있으면 해당 게시글에 즉시 귀속되고, 없으면 `temp_key`로 임시 업로드되어 게시글 작성/수정 저장 시점에 연결됩니다. 응답은 FileUploader 컴포넌트 호환을 위해 `data.data`로 한 번 더 감싸 파일 메타(hash·url·order 등)를 반환합니다.

첨부 개수는 게시판 설정 `max_file_count` 를 기준으로 **직접 업로드 · 미리 올려 둔 파일 연결(`attachment_ids`) · 임시 업로드 연결(`temp_key`) · 이미 연결된 첨부** 를 모두 합산해 판정합니다. 상한을 넘으면 `422`(`errors.code = attachment_limit_exceeded`)를 반환하며, 이 판정은 업로드 엔드포인트뿐 아니라 게시글 생성·수정 저장 시점에도 동일하게 적용됩니다. `max_file_count` 가 0 이면 개수를 제한하지 않습니다.


### GET /api/modules/sirsoft-board/admin/board/{slug}/attachments/download/{hash}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.attachments.download -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.attachments.download`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\AttachmentController@download`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.attachments.download`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| hash | path | string | 예 | — | 대상 리소스의 해시 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/attachments/download/{hash} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 JSON 봉투를 반환하지 않습니다. 성공 시 파일 본문을 그대로 내려주는 `StreamedResponse`(바이너리 스트림)이며, `data` 구조가 없습니다. 실패 시에만 JSON 에러 봉투가 반환됩니다._

**응답 예시**

```http
HTTP/1.1 200
Content-Type: image/png
Content-Disposition: attachment; filename="apidoc-sample.png"

(바이너리 파일 내용)
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.attachments.download`)이 없는 경우 |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없거나(`게시판을 찾을 수 없습니다.`), 해시에 해당하는 첨부가 없거나(`파일을 찾을 수 없습니다.`), 실제 파일이 스토리지에 없는 경우 |
| 500 | Internal Server Error | 다운로드 처리 실패 (`파일 다운로드에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 첨부파일을 해시로 조회해 다운로드합니다. `auth:sanctum` + admin + 게시판별 `attachments.download` 권한이 필요하며, `AttachmentService::getByHash()`로 대상을 찾은 뒤 `download()`가 파일 스트림 응답을 생성합니다. 해시에 해당하는 첨부가 없거나 실제 파일이 없으면 404를 반환하고, JSON이 아닌 `StreamedResponse`로 파일 본문을 직접 전송합니다.

**캐시**: 관리자 권한을 지난 응답이라 글 상태와 무관하게 항상 `Cache-Control: private` 입니다(사용자 다운로드 엔드포인트와 같은 판정).


### POST /api/modules/sirsoft-board/admin/board/{slug}/content-media
<!-- @generated:start:api.modules.sirsoft-board.admin.board.content-media.upload -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.content-media.upload`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\ContentMediaController@upload`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.{slug}.admin.attachments.upload` · `throttle:60,1,sirsoft-board.admin-content-media`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 게시판 slug |
| file | body | file | 예 | 게시판 본문 미디어 정책 | 본문에 넣을 이미지·동영상·오디오 |
| temp_key | body | string | 예 | UUID | 글쓰기 화면의 임시 키 |
| post_id | body | integer | 아니오 | min 1 | 기존 글 편집 중이면 그 글 번호 — 관리자 글 수정과 같은 스코프 권한을 본다 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/board/{slug}/content-media HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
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

**응답 필드**: 사용자 업로드(`POST boards/{slug}/content-media`)와 같다(`data.id`·`data.hash`·`data.kind`·`data.url`). 서빙은 사용자 경로 `GET boards/{slug}/content-media/{hash}` 를 함께 쓴다.

- 상태: `201` · `403` 스코프 밖 글 · `404` · `422` 정책 밖 파일·임시 키 없음·업로드 상한 초과·업로드 파일 필터가 돌려준 파일이 정책 밖
- 코어 공용 훅 `core.content_media.before_upload` → `filter_upload_file` → `after_upload` 가 발화한다(1.2.3, 코어 7.1.5). 게시판 첨부 훅(`sirsoft-board.attachment.*`)은 발화하지 않는다.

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

### GET /api/modules/sirsoft-board/admin/board/{slug}/content-media/target
<!-- @generated:start:api.modules.sirsoft-board.admin.board.content-media.target -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.content-media.target`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\ContentMediaController@target`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.{slug}.admin.attachments.upload` · `throttle:60,1,sirsoft-board.admin-content-media`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 게시판 slug |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/content-media/target HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드**: 사용자 계약(`GET boards/{slug}/content-media/target`)과 같은 모양이고 `data.endpoint` 가 관리자 업로드 주소(`/api/modules/sirsoft-board/admin/board/{slug}/content-media`)다. 받는 종류가 없으면 `data: null`.

- 상태: `200` · `401` 미인증 · `403` 관리자 업로드 권한 없음 · `404` 게시판 없음
- 관리자 글쓰기 폼 메타(`GET admin/board/{slug}/posts/form-meta`)의 `data.content_media` 는 같은 값을 계속 싣는다(호환, 폐기 예정).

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
        "endpoint": "/api/modules/sirsoft-board/admin/board/free/content-media",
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

**설명** 관리자 글쓰기 편집기의 본문 미디어 업로드 계약을 내는 표준 계약 엔드포인트입니다(1.2.3). 판정은 관리자 본문 미디어 업로드와 같은 `admin.attachments.upload` 권한이고, 값은 그 게시판 본문 미디어 정책입니다. 관리자 글쓰기 화면은 이 응답을 데이터소스 `content_media_target` 으로 받아 편집기 `mediaUpload` 에 넘깁니다.

---

### PATCH /api/modules/sirsoft-board/admin/board/{slug}/attachments/reorder
<!-- @generated:start:api.modules.sirsoft-board.admin.board.attachments.reorder -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.attachments.reorder`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\AttachmentController@reorder`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.attachments.upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| order | body | array | 예 | min 1 | 첨부파일 순서 배열. FileUploader가 보내는 `[{id, order}]` 형태로, 각 원소의 `id`(첨부 ID)와 `order`(0 이상 정수)를 담아 표시 순서를 지정합니다. |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.attachment.reorder_validation_rules`).

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/attachments/reorder HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "order": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — `data` 는 `null`)._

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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.attachments.upload`)이 없는 경우 |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 (`게시판을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 순서 변경 처리 실패 (`첨부파일 순서 변경에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 게시글 첨부파일들의 표시 순서를 일괄 변경합니다. `auth:sanctum` + admin + 게시판별 `attachments.upload` 권한이 필요하며, FileUploader가 보낸 `[{id, order}]` 배열을 `[ID => order]` 매핑으로 변환해 `AttachmentService::reorder()`가 게시판별 첨부 테이블의 order 값을 갱신합니다. 대상 첨부를 하나씩 찾아 담당 범위를 확인하고, 범위 밖 첨부가 하나라도 섞이면 요청 전체를 403 으로 거부합니다. 아직 글에 붙지 않은 임시 첨부(저장이 실패한 글쓰기 화면에 남은 첨부)도 그 게시판에서 올린 것이면 대상이며, 임시 첨부는 올린 사람만 다룰 수 있습니다(남의 임시 첨부는 403).


### DELETE /api/modules/sirsoft-board/admin/board/{slug}/attachments/{id}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.attachments.destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.attachments.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\AttachmentController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.attachments.upload`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/admin/board/{slug}/attachments/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — `data` 는 `null`)._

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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.attachments.upload`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**설명** 게시판 관리자가 첨부파일 1건을 삭제합니다. `auth:sanctum` + admin + 게시판별 `attachments.upload` 권한이 필요하며, `AttachmentService::getById()`로 대상 존재를 확인한 뒤 `delete()`가 게시판별 첨부 테이블 레코드와 실제 파일을 함께 제거합니다. 첨부가 없으면 404, 삭제 실패 시 500을 반환합니다. 아직 글에 붙지 않은 임시 첨부(저장이 실패한 글쓰기 화면에 남은 첨부)도 그 게시판에서 올린 것이면 대상이며, 임시 첨부는 올린 사람만 다룰 수 있습니다(남의 임시 첨부는 403). 실제 파일은 지우지 않고 소프트 삭제합니다.


### GET /api/modules/sirsoft-board/admin/board/{slug}/posts
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.index -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| page | query | integer | 아니오 | min 1 | 조회할 페이지 번호 (1부터 시작) |
| per_page | query | integer | 아니오 | min 1, max 100 | 페이지당 항목 수 |
| search | query | string | 아니오 | max 255 | 검색어 (지정한 검색 대상 필드에서 부분 일치) |
| user_id | query | integer | 아니오 | min 1 | 작성자 회원 번호로 거르기 |
| user_uuid | query | string | 아니오 | uuid | 작성자 회원 UUID 로 거르기. 화면의 「이 회원으로 검색」이 쓰는 값이다 — 표시 이름은 겹칠 수 있고 회원 번호는 목록 응답에 싣지 않는다. `user_id` 가 함께 오면 번호가 이긴다. 그런 회원이 없으면 **빈 목록**이다(필터를 무시하고 전체를 돌려주지 않는다). |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/posts?page=1&per_page=1&search=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_목록 응답: `data.data[]` 배열 항목의 필드 + `data.pagination`._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
| author | object | `{"uuid":"a231747f-e82e-4cf2-9ae1-a261849dce40","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문)이며, 요약·썸네일 추출과 렌더링 방식을 결정합니다. 미지정 시 `text`. |
| is_new | boolean | `true` | new 여부 |
| status | string | `published` | 게시글 상태 코드. `published`(게시됨) / `blinded`(블라인드) / `deleted`(삭제됨) 중 하나이며, `status_label`이 사람이 읽는 라벨입니다. |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `43` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` (첨부 목록·서빙과 같은 기준) |
| reaction_total | integer | `5` | 게시판이 켠 활성 반응 유형의 개수 합계 (1.2.0+). 관리자 목록의 「반응」 열이 읽는다. 게시판이 반응을 껐거나 활성 유형이 없으면 **키 자체가 실리지 않는다** |
| has_attachment | boolean | `false` | attachment 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | string | `/api/modules/sirsoft-board/boards/api…` | 썸네일 이미지 URL/경로 — `/api/modules/sirsoft-board/boards/{slug}/attachment/{hash}/preview` 형식 (첫 이미지 첨부의 미리보기 서빙 URL). 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null` 로 내려간다(첨부 해시·본문 이미지 URL 노출 차단 — 필드 자체는 유지). 블라인드 글도 작성자·게시판 관리자가 아니면 `null`. 비밀글·블라인드 글을 볼 수 있는 사람에게는 `<img>` 요청에 토큰이 실리지 않으므로 한시 서명 주소(`?expires=…&signature=…`)로 내려간다 |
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
| content_preview | string | `API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.` | 목록용 본문 요약(태그 제거 후 앞 150자). 블라인드·비밀글은 원문 유출 방지를 위해 권한과 무관하게 빈 문자열을 반환합니다. |
| row_type | string | `normal` | 목록 행 유형. `notice`(공지) / `reply`(답변글) / `normal`(일반) 중 하나로, 목록 렌더링 시 행 스타일과 순번 표시를 분기합니다. |
| number | integer | `1` | 목록에서의 순번 (페이지네이션 반영 행 번호 — HasRowNumber 파생) |
| show_category | boolean | `false` | 목록에 카테고리 열을 노출할지 여부. 게시판 설정(`show_category`)에서 파생되어 각 행에 부여됩니다. |
| board.rss_url | string 또는 null | `null` | 그 게시판의 RSS 피드 주소. RSS 를 끄면 `null` 이고, 화면은 이 값이 있을 때만 RSS 아이콘을 그립니다. |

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
                "view_count": 43,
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
            "type": "basic",
            "categories": [],
            "show_category": false,
            "rss_url": null,
            "settings": {
                "use_file_upload": true,
                "use_comment": true,
                "use_reply": true,
                "use_report": true,
                "use_scrap": true,
                "secret_mode": "{MASKED}",
                "per_page": 20,
                "per_page_mobile": 15,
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
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 게시판 관리자가 특정 게시판의 게시글 목록을 조회합니다. `auth:sanctum` + admin + 게시판별 `posts.read` 권한이 필요하며, 요청 파라미터로 검색·상태·정렬·페이지네이션이 적용됩니다(`PostService::buildListParams`). 추가로 `admin.manage` 권한이 있으면 소프트 삭제된 게시글까지 포함해 조회하며, 응답에는 공지 고정 처리 후의 일반 게시글 총 건수(캐시 기반)와 관리자용 게시판 정보(`boardInfo`)가 함께 담깁니다. 검색(`filters[0][field]`·`filters[0][value]`)은 원글뿐 아니라 답글의 제목·내용·작성자도 찾습니다. 목록은 원글 한 줄 아래 그 답글 줄을 이어 그리고 페이지·총 건수를 원글 단위로 세므로, 답글이 걸리면 그 답글이 달린 맨 위 원글이 결과가 되고 원글 아래 답글 줄(걸린 답글 포함)이 함께 옵니다. 총 건수와 페이지는 같은 원글 기준으로 셉니다(공개 목록은 종전처럼 원글만 검색).


### POST /api/modules/sirsoft-board/admin/board/{slug}/posts
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.store -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.post.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/board/{slug}/posts HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`PostResource` — 게시글 수정(PUT) 응답과 동일한 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자"}` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | 공지 게시글 여부 |
| is_secret | boolean | `false` | 비밀글 여부 |
| content_mode | string | `html` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문). |
| is_new | boolean | `true` | 신규(NEW) 표시 대상 여부 (게시판 `new_display_hours` 기준) |
| status | string | `published` | 게시글 상태 코드. `published` / `blinded` / `deleted` 중 하나. |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `0` | 조회수 (집계) |
| comment_count | integer | `0` | 댓글 수 (집계) |
| reply_count | integer | `0` | 답변글 수 (집계) |
| attachment_count | integer | `0` | 첨부파일 수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` |
| has_attachment | boolean | `false` | 첨부파일 보유 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | null | `null` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null`(블라인드 글은 작성자·게시판 관리자가 아니면 `null`). 볼 수 있는 사람에게는 한시 서명 주소 |
| parent_id | null | `null` | 원글 ID (답변글일 때만 값 존재) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위) |
| is_reply | boolean | `false` | 답변글 여부 |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `방금 전` | `created_at` 값의 표시용 포맷 문자열 |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 |
| is_guest_post | boolean | `false` | 비회원 작성 게시글 여부 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>` | 본문 내용 |
| user_id | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 작성자 사용자 식별자 |
| trigger_type | string | `user` | 상태 변경을 유발한 주체 (`report`/`admin`/`system`/`auto_hide`/`user`/`cascade`) |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| ip_address | string\|null | `127.0.0.1` | 작성 요청이 발생한 IP 주소 (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[]` | 블라인드/복원/삭제 처리 이력 목록(항목별 created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출. |
| board | null | `null` | 소속 게시판 정보 객체. board 관계 미로드 시 null. |
| navigation | null | `null` | 이전/다음 게시글 이동 정보. 쓰기 응답에서는 계산하지 않아 null. |
| parent | null | `null` | 원글 객체 (parent 관계 파생) |
| comments | null | `null` | 댓글 목록. comments 관계 미로드 시 null. |
| attachments | null | `null` | 첨부파일 목록. attachments 관계 미로드 시 null. |
| replies | null | `null` | 답변글 목록. replies 관계 미로드 시 null. |
| is_already_reported | boolean | `false` | 현재 사용자가 이미 신고한 게시글인지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,…}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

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
        "trigger_type": "user",
        "updated_at": "2026-07-08 10:41:34",
        "deleted_at": null,
        "ip_address": "127.0.0.1",
        "action_logs": [],
        "board": null,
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
            "can_read_secret": true,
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.write`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). 제목/본문 길이, 금지 키워드, 작성 쿨다운, 원글(`parent_id`) 유효성 위반 포함 |
| 500 | Internal Server Error | 게시글 생성 처리 실패 (`게시글 등록에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 새 게시글을 작성합니다. `auth:sanctum` + admin + 게시판별 `posts.write` 권한이 필요하며, `StorePostRequest` 검증을 거친 값에 작성자(`Auth::id()`)와 요청 IP가 자동으로 채워집니다. 업로드 파일과 첨부파일 ID 배열은 본문에서 분리되어 `PostService::createPost()`로 전달되고, 성공 시 생성된 게시글 리소스를 201로 반환합니다. `is_notice=true` 는 게시판 관리 권한(`admin.manage`/`manager`) 또는 공지 등록 권한(`posts.write-notice`)이 있어야 합니다(사용자 글쓰기 경로와 같은 판정) — 없으면 403(`messages.permission.notice_denied`, 7.1.0).


### DELETE /api/modules/sirsoft-board/admin/board/{slug}/posts/bulk
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.bulk-destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.bulk-destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@bulkDestroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| ids | query | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| reason | query | string | 아니오 | max 1000 | 사유. 삭제 동작은 이 값을 쓰지 않습니다 (블라인드와 복구만 처리 이력에 남깁니다) |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/admin/board/{slug}/posts/bulk?ids=%EC%98%88%EC%8B%9C%EA%B0%92&reason=%EC%98%88%EC%8B%9C%EA%B0%92 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| affected_count | integer | `2` | 실제로 처리된 게시글 수 |
| affected_ids | array | `[12,15]` | 처리된 게시글 ID 목록 |
| skipped | array | `[{"id":19,"reason":"has_replies",…}]` | 건너뛴 항목 목록. 항목마다 `id`(게시글 ID), `reason`(사유 코드), `reason_label`(요청 언어로 번역한 사유), `title`(글 제목, 글을 찾지 못했으면 `null`)을 담습니다. 사유 코드는 아래 「관리자 게시글 일괄 처리」 절의 「건너뛰는 사유」 표에 있습니다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2개의 게시글을 삭제했습니다. (건너뜀 1개)",
    "data": {
        "affected_count": 2,
        "affected_ids": [
            12,
            15
        ],
        "skipped": [
            {
                "id": 19,
                "reason": "has_replies",
                "reason_label": "답글이 달린 글 (답글 삭제 정책상 삭제할 수 없음)",
                "title": "답글이 달린 공지"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위 밖 게시판. 아무 글도 처리하지 않고 전량 거부합니다 (`auth.scope_denied`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | `ids` 가 비었거나 100개를 넘거나, 정수가 아니거나 중복된 값이 있는 경우, `reason` 이 1000자를 넘는 경우 (`errors` 에 필드별 메시지) |
| 428 | Identity Verification Required | 본인인증 정책(`sirsoft-board.post.bulk_action`)이 켜져 있고 미충족인 경우. 아무 글도 처리하지 않습니다 |
| 500 | Internal Server Error | 일괄 처리 실패 (`게시글 일괄 처리에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 선택한 게시글을 한 번에 삭제합니다. `auth:sanctum` + admin + 게시판별 `admin.manage` 권한이 필요하며, 단건 삭제와 달리 본인 글이라는 이유로 `posts.write` 만으로 열리지 않습니다(한 요청에 남의 글이 섞일 수 있기 때문입니다). `BulkPostActionRequest` 가 `ids`(1~100개, 정수, 중복 불가)를 검증하되 `exists` 를 두지 않으므로, 이 게시판에 없는 ID 는 422 가 아니라 `skipped` 의 `not_found` 로 돌아옵니다. `PostService::bulkAction()` 은 `sirsoft-board.post.before_bulk_action` 훅을 항목 처리 전에 한 번만 발화한 뒤 글마다 삭제하고, 이미 삭제된 글(`already_deleted`)과 답글 삭제 정책이 `block` 인데 살아 있는 답글이 있는 글(`has_replies`)은 건너뜁니다. 한 건의 처리 실패는 나머지를 막지 않고 `error` 사유로 남습니다. 성공 메시지는 처리 건수와 건너뛴 건수를 함께 알립니다. `ids` 는 본문 JSON 으로 보내도 됩니다. 건너뛰는 사유 전체와 훅, 본인인증 동작은 아래 「관리자 게시글 일괄 처리」 절에 있습니다.


### PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/bulk-blind
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.bulk-blind -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.bulk-blind`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@bulkBlind`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| ids | body | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| reason | body | string | 아니오 | max 1000 | 블라인드 사유. 처리된 각 글의 처리 이력(`action_logs`)에 남습니다 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/bulk-blind HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| affected_count | integer | `2` | 실제로 처리된 게시글 수 |
| affected_ids | array | `[12,15]` | 처리된 게시글 ID 목록 |
| skipped | array | `[{"id":19,"reason":"has_replies",…}]` | 건너뛴 항목 목록. 항목마다 `id`(게시글 ID), `reason`(사유 코드), `reason_label`(요청 언어로 번역한 사유), `title`(글 제목, 글을 찾지 못했으면 `null`)을 담습니다. 사유 코드는 아래 「관리자 게시글 일괄 처리」 절의 「건너뛰는 사유」 표에 있습니다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2개의 게시글을 블라인드 처리했습니다. (건너뜀 1개)",
    "data": {
        "affected_count": 2,
        "affected_ids": [
            12,
            15
        ],
        "skipped": [
            {
                "id": 19,
                "reason": "already_blinded",
                "reason_label": "이미 블라인드된 글",
                "title": "이미 가린 글"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위 밖 게시판. 아무 글도 처리하지 않고 전량 거부합니다 (`auth.scope_denied`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | `ids` 가 비었거나 100개를 넘거나, 정수가 아니거나 중복된 값이 있는 경우, `reason` 이 1000자를 넘는 경우 (`errors` 에 필드별 메시지) |
| 428 | Identity Verification Required | 본인인증 정책(`sirsoft-board.post.bulk_action`)이 켜져 있고 미충족인 경우. 아무 글도 처리하지 않습니다 |
| 500 | Internal Server Error | 일괄 처리 실패 (`게시글 일괄 처리에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 선택한 게시글을 한 번에 블라인드 처리합니다. 권한과 요청 검증, 훅 발화, 항목별 실패 격리, 응답 모양은 일괄 삭제와 같습니다. `reason` 은 처리된 각 글의 블라인드 이력에 사유로 남고, 비우면 빈 사유로 기록됩니다. 이미 블라인드된 글은 `already_blinded` 로 건너뜁니다. 삭제 상태이거나 소프트 삭제된 글은 블라인드하면 삭제가 풀리므로 `already_deleted` 로 건너뜁니다(단건 블라인드와 같은 판정). 먼저 복구한 뒤 블라인드합니다.


### PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/bulk-restore
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.bulk-restore -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.bulk-restore`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@bulkRestore`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | URL 친화 식별자 (slug) |
| ids | body | array | 예 | min 1, max 100 | 대상 리소스 식별자 배열 (대량 작업 대상) |
| reason | body | string | 아니오 | max 1000 | 복구 사유. 처리된 각 글의 처리 이력(`action_logs`)에 남습니다 |

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/bulk-restore HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "ids": [
        "예시값"
    ],
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| affected_count | integer | `2` | 실제로 처리된 게시글 수 |
| affected_ids | array | `[12,15]` | 처리된 게시글 ID 목록 |
| skipped | array | `[{"id":19,"reason":"has_replies",…}]` | 건너뛴 항목 목록. 항목마다 `id`(게시글 ID), `reason`(사유 코드), `reason_label`(요청 언어로 번역한 사유), `title`(글 제목, 글을 찾지 못했으면 `null`)을 담습니다. 사유 코드는 아래 「관리자 게시글 일괄 처리」 절의 「건너뛰는 사유」 표에 있습니다 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "2개의 게시글을 복구했습니다. (건너뜀 1개)",
    "data": {
        "affected_count": 2,
        "affected_ids": [
            12,
            15
        ],
        "skipped": [
            {
                "id": 19,
                "reason": "already_published",
                "reason_label": "이미 게시 상태인 글",
                "title": "정상 게시 중인 글"
            }
        ]
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위 밖 게시판. 아무 글도 처리하지 않고 전량 거부합니다 (`auth.scope_denied`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | `ids` 가 비었거나 100개를 넘거나, 정수가 아니거나 중복된 값이 있는 경우, `reason` 이 1000자를 넘는 경우 (`errors` 에 필드별 메시지) |
| 428 | Identity Verification Required | 본인인증 정책(`sirsoft-board.post.bulk_action`)이 켜져 있고 미충족인 경우. 아무 글도 처리하지 않습니다 |
| 500 | Internal Server Error | 일괄 처리 실패 (`게시글 일괄 처리에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 블라인드되었거나 삭제된 게시글을 한 번에 복구합니다. 권한과 요청 검증, 훅 발화, 항목별 실패 격리, 응답 모양은 일괄 삭제와 같습니다. `reason` 은 처리된 각 글의 복구 이력에 사유로 남습니다. 이미 정상 게시 중인 글(상태가 `published` 이고 소프트 삭제되지 않은 글)은 `already_published` 로 건너뜁니다.


### GET /api/modules/sirsoft-board/admin/board/{slug}/posts/form-data
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.form-data -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.form-data`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@getFormData`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| post_id | query | integer | 아니오 | min 1 | post 식별자 |
| parent_id | query | integer | 아니오 | min 1 | parent 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/posts/form-data?post_id=1&parent_id=1 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| title | string | `` | 제목 |
| content | string | `` | 본문 내용 |
| content_mode | string | `text` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문)이며, 폼 초기값은 `text`입니다. |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.write`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). 제목/본문 길이, 금지 키워드, 작성 쿨다운, 원글(`parent_id`) 유효성 위반 포함 |

<!-- @generated:end -->

**설명** 게시글 작성/수정/답변글 폼에 미리 채울 입력 데이터를 반환합니다. `auth:sanctum` + admin + 게시판별 `posts.write` 권한이 필요하며, 쿼리 파라미터에 따라 분기합니다. `post_id`가 있으면 기존 게시글 데이터(수정 모드), `parent_id`가 있으면 제목에 `Re:`를 붙이고 원글 카테고리·비밀글 여부를 물려받은 답변글 기본값(답글 허용 게시판만, 아니면 404), 둘 다 없으면 빈 폼(게시판 `secret_mode`가 `always`면 비밀글 기본값)을 돌려줍니다.

**게시판 양식** (1.3.2) 생성·답변 모드의 `content` 는 그 게시판의 기본 양식(`is_default` + `is_active`)이 있으면 그 본문이고, 없으면 빈 문자열입니다. `content_mode` 는 그 양식의 형태(`text` / `html`)를 따릅니다. 수정 모드에는 양식을 깔지 않습니다.

응답에 `post_templates` 배열이 함께 실립니다 — 항목은 `id` · `name`(현재 언어) · `content` · `content_mode` 입니다. 관리자 폼 데이터는 게시판 설정 `allow_post_template_choice` 와 **무관하게** 생성·답변 모드에서 활성 양식 전량을 싣습니다(운영자는 회원 선택을 꺼 둔 게시판에서도 양식을 고를 수 있습니다). 수정 모드에서는 빈 배열입니다.


### GET /api/modules/sirsoft-board/admin/board/{slug}/posts/form-meta
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.form-meta -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.form-meta`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@getFormMeta`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/posts/form-meta HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| board | object | `{"id":12,"name":"API 문서 샘플 게시판","slug":"apidoc-sample-boa…` | 폼 화면 표시에 필요한 게시판 정보 객체(이름·슬러그·댓글/답글/비밀글 설정 등). 사용자 권한(abilities)과 함께 항상 포함됩니다. |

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
            "use_scrap": true,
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
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.write`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

> **본문 미디어 업로드 계약 `data.content_media`** (1.2.3) — 관리자 업로드 권한(`admin.attachments.upload`)이 있으면 관리자 업로드 주소(`admin/board/{slug}/content-media`)를 담은 계약, 없으면 `null`. 형식은 사용자 폼 메타와 같다. 표준 계약 엔드포인트 `GET admin/board/{slug}/content-media/target` 과 같은 값이며, 옛 화면 호환으로 계속 싣는다(폐기 예정 — 새 화면은 표준 엔드포인트를 쓴다).

<!-- @generated:end -->

**설명** 게시글 폼 화면 표시용 메타 데이터(읽기 전용)를 반환합니다. `auth:sanctum` + admin + 게시판별 `posts.write` 권한이 필요하며, 게시판 정보와 사용자 권한(abilities)을 항상 포함합니다. `board.max_file_size` 는 게시판 값이 비어 있으면(기본값 따름) 게시판 환경설정 기본값, 그것도 없으면 10(MB)으로 채워 첨부 업로드 검증의 용량 상한과 같은 값을 내려 줍니다. `post_id`가 있으면 작성자·작성일·첨부파일과 원글 정보를 덧붙이고(수정 모드), `parent_id`가 있으면 원글 정보를 포함하되 블라인드/삭제된 원글에는 답글 작성이 차단됩니다(각각 403). 수정 모드(`post_id`)에서는 `can_modify` 를 싣습니다 — 저장(PUT)과 같은 판정(관리 권한이거나 글쓰기 권한 + 본인 글)으로, false 면 화면이 폼을 읽기 전용으로 엽니다(7.1.0). `board.user_abilities.can_write_notice` 는 글 등록·수정 API 의 공지 판정(게시판 관리 권한 `admin.manage`/`manager` 또는 공지 등록 권한 `posts.write-notice`)과 같은 값으로, 화면의 공지 체크박스가 이 값으로 잠깁니다.


### DELETE /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.write|sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/admin/board/{slug}/posts/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
| author | object | `{"uuid":"a234c2b1-cde8-437f-b28b-23323be2b98d","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문)이며, 요약·썸네일 추출과 렌더링 방식을 결정합니다. 미지정 시 `text`. |
| is_new | boolean | `true` | new 여부 |
| status | string | `deleted` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `삭제됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `43` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` (첨부 목록·서빙과 같은 기준) |
| has_attachment | boolean | `false` | attachment 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | null | `null` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null`(블라인드 글은 작성자·게시판 관리자가 아니면 `null`). 볼 수 있는 사람에게는 한시 서명 주소 |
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
| trigger_type | string | `admin` | 동작을 유발한 방식/주체 구분 값 |
| updated_at | string | `2026-07-08 15:01:43` | 최종 수정 일시 |
| deleted_at | string | `2026-07-08 15:01:43` | 소프트 삭제 일시 (미삭제 시 null) |
| ip_address | string\|null | `127.0.0.1` | 요청/행위가 발생한 IP 주소 (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[{"action":"delete","reason":null,"admin_name":"API 문서 샘플…` | 블라인드/복원/삭제 등 처리 이력 목록(항목별 action·reason·admin_name·created_at — created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출되며, 민감 필드(admin_id·ip_address)는 제외됩니다. 비권한자에게는 null. |
| board | null | `null` | 소속 게시판 정보 객체(슬러그·이름·유형·댓글/답글/신고 사용 여부·조회수 표시·최대 답글/댓글 깊이·신고 사유 목록). board 관계가 로드된 경우에만 채워지며, 아니면 null. |
| navigation | null | `null` | 이전/다음 게시글 이동 정보(`prev`·`next`). 상세 로드 시 계산되며, 쓰기 응답처럼 인접 게시글을 계산하지 않은 경우 null. |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| comments | null | `null` | 게시글에 달린 댓글 목록(CommentResource 컬렉션). comments 관계가 로드된 경우에만 채워지며, 아니면 null. |
| attachments | null | `null` | 게시글 첨부파일 목록(AttachmentResource 컬렉션). attachments 관계가 로드된 경우에만 채워지며, 아니면 null(비밀글·삭제글은 권한에 따라 빈 배열 또는 연쇄 삭제분만 노출). |
| replies | null | `null` | 이 게시글에 달린 답변글 목록(PostResource 컬렉션, 재귀). replies 관계가 로드된 경우에만 채워지며, 아니면 null. |
| is_already_reported | boolean | `false` | already reported 여부 |
| reaction_counts | object | `{"1":18,"2":2}` | 게시판이 켠 활성 반응 유형별 개수 맵(JSON 객체). 키는 유형 ID 문자열, 개수 0인 유형도 포함됩니다. board 관계 미로드 시 빈 객체(`{}`). |
| my_reaction_type_id | integer\|null | `1` | 현재 로그인 사용자가 이 게시글에 남긴 반응 유형 ID. 반응이 없으면 null. |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":true,…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글이 삭제되었습니다.",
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
        "status": "deleted",
        "status_label": "삭제됨",
        "view_count": 43,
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
        "trigger_type": "admin",
        "updated_at": "2026-07-08 15:01:43",
        "deleted_at": "2026-07-08 15:01:43",
        "ip_address": "127.0.0.1",
        "action_logs": [
            {
                "action": "delete",
                "reason": null,
                "admin_name": "API 문서 샘플 사용자",
                "created_at": "2026-07-08 06:01:43"
            }
        ],
        "board": null,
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.write\|sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 게시판의 답글 삭제 정책(`reply_delete_policy`)이 `block` 이고 대상 글에 살아 있는 답글이 있는 경우 (`답글이 달린 글은 삭제할 수 없습니다. 답글을 먼저 삭제해 주세요.` — `sirsoft-board::validation.post.delete.has_replies`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 게시글 1건을 소프트 삭제합니다. `auth:sanctum` + admin 인증이 필요하며, 라우트 권한은 `posts.write` 또는 `manage`입니다. 컨트롤러가 대상 게시글을 조회한 뒤 세분화된 권한 분기를 적용합니다: `admin.manage`는 모든 글(비회원 글 포함)을, `admin.posts.write`는 본인 글만 삭제할 수 있으며 이미 삭제된 글의 재처리는 `admin.manage`가 필요합니다. `PostService::deletePost()`가 'admin' 컨텍스트로 소프트 삭제를 수행합니다. 삭제 동작은 게시판의 답글 삭제 정책(`reply_delete_policy`)을 따릅니다 — `cascade`(기본)에서는 원글 삭제 시 살아 있는 답글 트리(및 그 답글들의 댓글·첨부)가 함께 소프트 삭제되고 이후 원글을 복원하면 연쇄 삭제분(`trigger_type='cascade'`)만 선택 복원되며, `block` 에서는 살아 있는 직계 답글이 있으면 `before_delete` 훅 발화 전에 차단되어(부수효과 없음) 422 를 반환합니다.


### POST /api/modules/sirsoft-board/admin/board/{slug}/posts/relocate
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.relocate -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.relocate`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostRelocationController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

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
POST /api/modules/sirsoft-board/admin/board/{slug}/posts/relocate HTTP/1.1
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

**설명** 고른 글을 대상 게시판으로 옮기거나 복사합니다. 관리자 화면의 게시물 이동·복사 창이 씁니다. 원글 하나와 답변글 전부가 한 묶음이고 묶음마다 트랜잭션 하나입니다 — 한 묶음이 실패하면 그 묶음의 행과 파일만 되돌리고 `error` 로 건너뜁니다. 건너뛰는 사유는 `not_found`·`reply_only`·`secret_not_allowed`·`deleted`(복사만)·`blocked`(다른 확장이 막음)·`error` 입니다. 이동과 복사가 무엇을 가져가는지는 모듈 README 의 「게시물 이동·복사」 표, 훅은 [확장점 문서](../extension-points.md#게시물-이동복사-133)에 있습니다.

### POST /api/modules/sirsoft-board/admin/board/{slug}/posts/relocate-preflight
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.relocate-preflight -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.relocate-preflight`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostRelocationController@preflight`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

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
POST /api/modules/sirsoft-board/admin/board/{slug}/posts/relocate-preflight HTTP/1.1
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

**설명** 이동·복사를 실행하기 전에 결과를 미리 봅니다. 아무것도 바꾸지 않습니다. 관리자 화면의 게시물 이동·복사 창이 씁니다. 실행 사이에 글이나 게시판이 바뀔 수 있으므로 실행 API 가 같은 판정을 다시 합니다.

### GET /api/modules/sirsoft-board/admin/board/{slug}/posts/relocate-targets
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.relocate-targets -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.relocate-targets`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostRelocationController@targets`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 원 게시판 식별자 (slug) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/posts/relocate-targets HTTP/1.1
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

**설명** 글을 옮기거나 복사할 수 있는 대상 게시판 목록을 조회합니다. 관리자 화면의 게시물 이동·복사 창이 씁니다.

### GET /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.show -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/board/{slug}/posts/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `237` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
| author | object | `{"uuid":"a231747f-e82e-4cf2-9ae1-a261849dce40","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문)이며, 요약·썸네일 추출과 렌더링 방식을 결정합니다. 미지정 시 `text`. |
| is_new | boolean | `true` | new 여부 |
| status | string | `published` | 게시글 상태 코드. `published`(게시됨) / `blinded`(블라인드) / `deleted`(삭제됨) 중 하나이며, `status_label`이 사람이 읽는 라벨입니다. |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `43` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` (첨부 목록·서빙과 같은 기준) |
| has_attachment | boolean | `false` | attachment 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | string | `/api/modules/sirsoft-board/boards/api…` | 썸네일 이미지 URL/경로 — `/api/modules/sirsoft-board/boards/{slug}/attachment/{hash}/preview` 형식 (첫 이미지 첨부의 미리보기 서빙 URL). 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null` 로 내려간다(첨부 해시·본문 이미지 URL 노출 차단 — 필드 자체는 유지). 블라인드 글도 작성자·게시판 관리자가 아니면 `null`. 비밀글·블라인드 글을 볼 수 있는 사람에게는 `<img>` 요청에 토큰이 실리지 않으므로 한시 서명 주소(`?expires=…&signature=…`)로 내려간다 |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| is_reply | boolean | `false` | reply 여부 |
| created_at | string | `2026-07-07 09:34:50` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| is_author | boolean | `true` | author 여부 |
| is_guest_post | boolean | `false` | guest post 여부 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>` | 본문 내용. HTML 본문의 본문 미디어 주소 가운데 **이 글 소유** 미디어만 한시 서명 주소로 나간다(1.2.3). 다른 글 소유 주소는 서명 없이 나가 원래 글의 열람 권한을 따른다 |
| user_id | string | `a231747f-e82e-4cf2-9ae1-a261849dce40` | user 식별자 (연관 리소스 참조) |
| trigger_type | string | `user` | 상태 변경(삭제/블라인드 등)을 유발한 주체. `report`(신고) / `admin`(관리자 직권) / `system`(시스템) / `auto_hide`(신고 누적 자동 블라인드) / `user`(사용자 직접) / `cascade`(상위 삭제 연쇄) 중 하나입니다. |
| updated_at | string | `2026-07-07 09:39:03` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| ip_address | string\|null | `127.0.0.1` | 요청/행위가 발생한 IP 주소 (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[]` | 블라인드/복원/삭제 등 처리 이력 목록(항목별 action·reason·admin_name·created_at — created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출되며, 민감 필드(admin_id·ip_address)는 제외됩니다. 비권한자에게는 null. |
| board | object | `{"slug":"apidoc-sample-board","name":"API 문서 샘플 게시판","typ…` | 소속 게시판 정보 객체(슬러그·이름·유형·댓글/답글/신고 사용 여부·조회수 표시·최대 답글/댓글 깊이·신고 사유 목록). board 관계가 로드된 경우에만 채워지며, 아니면 null. |
| navigation | object | `{"prev":null,"next":null}` | 이전/다음 게시글 이동 정보. `prev`·`next` 키에 인접 게시글 요약(없으면 null)이 담기며, 상세 로드 시 함께 계산됩니다. |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| comments | array | `[{"id":760,"post_id":237,"parent_id":null,"content":"API …` | 게시글에 달린 댓글 목록(CommentResource 컬렉션). comments 관계가 로드된 경우에만 채워지며, 각 항목에 신고 여부가 사전 로드되어 담깁니다. |
| comments_truncated | boolean | `false` | 댓글 목록이 상한에서 끊겼는지 여부. `true` 면 `comments` 에 실린 것이 전부가 아닙니다 |
| comments_total | integer\|null | `12` | 댓글 총 건수. 끊기지 않았으면 `comments` 길이와 같고, 끊겼으면 상한값(그 이상)입니다 |
| comments_total_is_exact | boolean | `true` | 위 총 건수가 정확한지 여부. `false` 면 "N건 이상" 으로 표기합니다 |
| attachments | array | `[{"id":155,"hash":"apidocsmpl1","original_filename":"apid…` | 게시글 첨부파일 목록(AttachmentResource 컬렉션). 비밀글은 열람 권한이 없으면 빈 배열, 삭제된 게시글은 관리 권한이 없으면 연쇄 삭제된 첨부만 노출됩니다. 각 항목의 `meta` 는 이미지면 `{"width":…,"height":…}`, 정보가 없으면 `null`, 비어 있으면 `{}` 입니다(코어 첨부 응답과 같은 모양). |
| replies | array | `[]` | 이 게시글에 달린 답변글 목록(PostResource 컬렉션, 재귀). replies 관계가 로드된 경우에만 채워지며, 아니면 null. |
| is_already_reported | boolean | `false` | already reported 여부 |
| reaction_counts | object | `{"1":18,"2":2}` | 게시판이 켠 활성 반응 유형별 개수 맵(JSON 객체). 키는 유형 ID 문자열, 개수 0인 유형도 포함됩니다. board 관계 미로드 시 빈 객체(`{}`). |
| my_reaction_type_id | integer\|null | `1` | 현재 로그인 사용자가 이 게시글에 남긴 반응 유형 ID. 반응이 없으면 null. |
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
            "use_scrap": true,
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
        "navigation": {
            "prev": null,
            "next": null
        },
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
                    "can_read": true,
                    "can_write": true,
                    "can_manage": true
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |

<!-- @generated:end -->

**옮겨진 글(1.3.3)** 다른 게시판으로 옮겨진 글의 옛 주소면 404 응답에 `errors.redirect_to`(새 화면 주소, `/` 로 시작)가 실립니다. 여러 번 옮긴 글은 지금 있는 게시판을 가리킵니다. 새 게시판을 읽을 수 없는 요청자에게는 싣지 않아 없는 글과 같은 응답입니다. 글 응답의 `relocation_history`(`[{action, from_board_name, from_board_slug, actor_name, created_at, created_at_formatted}]`)는 게시판이 「이동·복사 기록 표시」를 켰거나 요청자가 게시판 관리 권한자일 때만 값이 있습니다.

**설명** 게시판 관리자가 게시글 상세를 조회합니다. `auth:sanctum` + admin + 게시판별 `posts.read` 권한이 필요하며, 삭제된 게시글은 `admin.manage` 권한이 있어야 열람할 수 있습니다(없으면 403). `PostService::loadPostDetail()`이 조회수 증가·댓글·이전/다음 게시글까지 로드하며, 응답에는 댓글별 신고 여부를 N+1 없이 일괄 사전 로드해 담습니다.


### PUT /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.update -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.posts.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.post.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-board/admin/board/{slug}/posts/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
| author | object | `{"uuid":"a234c2b1-cde8-437f-b28b-23323be2b98d","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문)이며, 요약·썸네일 추출과 렌더링 방식을 결정합니다. 미지정 시 `text`. |
| is_new | boolean | `true` | new 여부 |
| status | string | `published` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `44` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` (첨부 목록·서빙과 같은 기준) |
| has_attachment | boolean | `false` | attachment 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | null | `null` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null`(블라인드 글은 작성자·게시판 관리자가 아니면 `null`). 볼 수 있는 사람에게는 한시 서명 주소 |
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
| action_logs | array | `[]` | 블라인드/복원/삭제 등 처리 이력 목록(항목별 action·reason·admin_name·created_at — created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출되며, 민감 필드(admin_id·ip_address)는 제외됩니다. 비권한자에게는 null. |
| board | null | `null` | 소속 게시판 정보 객체(슬러그·이름·유형·댓글/답글/신고 사용 여부·조회수 표시·최대 답글/댓글 깊이·신고 사유 목록). board 관계가 로드된 경우에만 채워지며, 아니면 null. |
| navigation | null | `null` | 이전/다음 게시글 이동 정보(`prev`·`next`). 상세 로드 시 계산되며, 쓰기 응답처럼 인접 게시글을 계산하지 않은 경우 null. |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| comments | null | `null` | 게시글에 달린 댓글 목록(CommentResource 컬렉션). comments 관계가 로드된 경우에만 채워지며, 아니면 null. |
| attachments | null | `null` | 게시글 첨부파일 목록(AttachmentResource 컬렉션). attachments 관계가 로드된 경우에만 채워지며, 아니면 null(비밀글·삭제글은 권한에 따라 빈 배열 또는 연쇄 삭제분만 노출). |
| replies | null | `null` | 이 게시글에 달린 답변글 목록(PostResource 컬렉션, 재귀). replies 관계가 로드된 경우에만 채워지며, 아니면 null. |
| is_already_reported | boolean | `false` | already reported 여부 |
| reaction_counts | object | `{"1":18,"2":2}` | 게시판이 켠 활성 반응 유형별 개수 맵(JSON 객체). 키는 유형 ID 문자열, 개수 0인 유형도 포함됩니다. board 관계 미로드 시 빈 객체(`{}`). |
| my_reaction_type_id | integer\|null | `1` | 현재 로그인 사용자가 이 게시글에 남긴 반응 유형 ID. 반응이 없으면 null. |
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
        "board": null,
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.posts.write`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 게시판 관리자가 게시글을 수정합니다. `auth:sanctum` + admin + 게시판별 `posts.write` 권한이 필요하며, 컨트롤러가 대상 게시글을 조회한 뒤 세분화된 권한을 적용합니다: 일반 글은 `admin.manage`(타인 글) 또는 `admin.write`(본인 글), 이미 삭제된 글은 `admin.manage`가 필요합니다. `UpdatePostRequest` 검증 값에서 첨부파일 ID 배열을 분리해 `PostService::updatePost()`로 전달하고, 갱신된 게시글 리소스를 반환합니다. 공지 여부를 바꾸는 요청(`is_notice` 가 현재 값과 다름)은 게시판 관리 권한(`admin.manage`/`manager`) 또는 공지 등록 권한(`posts.write-notice`)이 있어야 합니다 — 없으면 403. 같은 값의 재전송은 막지 않습니다(7.1.0).


### PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}/blind
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.blind -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.blind`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@blind`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |
| reason | body | string | 아니오 | max 1000 | 블라인드 처리 사유(최대 1000자). 처리 이력(action_logs)에 기록되며, 미지정 시 빈 문자열로 저장됩니다. |

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}/blind HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열. 게시판이 카테고리를 쓰지 않거나 미지정 시 null (최대 50자). |
| author | object | `{"uuid":"a234c2b1-cde8-437f-b28b-23323be2b98d","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | notice 여부 |
| is_secret | boolean | `false` | secret 여부 |
| content_mode | string | `html` | 본문 편집 모드. `html`(위지윅/HTML) 또는 `text`(평문)이며, 요약·썸네일 추출과 렌더링 방식을 결정합니다. 미지정 시 `text`. |
| is_new | boolean | `true` | new 여부 |
| status | string | `blinded` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `블라인드` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| view_count | integer | `44` | view 개수 (집계) |
| comment_count | integer | `0` | comment 개수 (집계) |
| reply_count | integer | `0` | reply 개수 (집계) |
| attachment_count | integer | `0` | attachment 개수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` (첨부 목록·서빙과 같은 기준) |
| has_attachment | boolean | `false` | attachment 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | null | `null` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null`(블라인드 글은 작성자·게시판 관리자가 아니면 `null`). 볼 수 있는 사람에게는 한시 서명 주소 |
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
| action_logs | array | `[{"action":"blind","reason":"실측 예시값","admin_name":"API 문서…` | 블라인드/복원/삭제 등 처리 이력 목록(항목별 action·reason·admin_name·created_at — created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출되며, 민감 필드(admin_id·ip_address)는 제외됩니다. 비권한자에게는 null. |
| board | null | `null` | 소속 게시판 정보 객체(슬러그·이름·유형·댓글/답글/신고 사용 여부·조회수 표시·최대 답글/댓글 깊이·신고 사유 목록). board 관계가 로드된 경우에만 채워지며, 아니면 null. |
| navigation | null | `null` | 이전/다음 게시글 이동 정보(`prev`·`next`). 상세 로드 시 계산되며, 쓰기 응답처럼 인접 게시글을 계산하지 않은 경우 null. |
| parent | null | `null` | 상위 항목 객체 (parent 관계 파생) |
| comments | null | `null` | 게시글에 달린 댓글 목록(CommentResource 컬렉션). comments 관계가 로드된 경우에만 채워지며, 아니면 null. |
| attachments | null | `null` | 게시글 첨부파일 목록(AttachmentResource 컬렉션). attachments 관계가 로드된 경우에만 채워지며, 아니면 null(비밀글·삭제글은 권한에 따라 빈 배열 또는 연쇄 삭제분만 노출). |
| replies | null | `null` | 이 게시글에 달린 답변글 목록(PostResource 컬렉션, 재귀). replies 관계가 로드된 경우에만 채워지며, 아니면 null. |
| is_already_reported | boolean | `false` | already reported 여부 |
| reaction_counts | object | `{"1":18,"2":2}` | 게시판이 켠 활성 반응 유형별 개수 맵(JSON 객체). 키는 유형 ID 문자열, 개수 0인 유형도 포함됩니다. board 관계 미로드 시 빈 객체(`{}`). |
| my_reaction_type_id | integer\|null | `1` | 현재 로그인 사용자가 이 게시글에 남긴 반응 유형 ID. 반응이 없으면 null. |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_read_secret":true,…` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글이 블라인드 처리되었습니다.",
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
        "status": "blinded",
        "status_label": "블라인드",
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
        "action_logs": [
            {
                "action": "blind",
                "reason": "실측 예시값",
                "admin_name": "API 문서 샘플 사용자",
                "created_at": "2026-07-08 06:01:44"
            }
        ],
        "board": null,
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위(「본인이 만든 게시판만」·「소유역할」) 밖 게시판 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 게시판 관리자가 게시글을 블라인드 처리합니다. `auth:sanctum` + admin + 게시판별 `admin.manage` 권한이 필요하며, 선택적 `reason`(최대 1000자)을 사유로 받아 `PostService::blindPost()`가 게시글 상태를 블라인드로 전환합니다. 소프트 삭제와 달리 게시글을 숨기되 관리 목적으로 보존하는 처리이며, 복원(restore)으로 되돌릴 수 있습니다. 삭제된 게시글은 블라인드하지 않고 **409** 와 「먼저 복구한 뒤 블라인드」 안내(`sirsoft-board::messages.posts.blind_deleted_not_allowed`)로 거절합니다 — 블라인드가 삭제를 풀지 않게 하기 위해서이며, 게시글 상태는 바뀌지 않습니다(1.2.0+).


### PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}/restore
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.restore -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.restore`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\PostController@restore`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| id | path | string | 예 | — | 대상 리소스의 식별자 |
| reason | body | string | 아니오 | max 1000 | 블라인드 복원 사유(최대 1000자). 처리 이력(action_logs)에 기록되며, 미지정 시 null로 전달됩니다. |

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{id}/restore HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`PostResource` — 복원된 게시글. 게시글 수정(PUT) 응답과 동일한 구조이며, `status` 가 `published` 로 되돌아가고 `action_logs` 에 `restore` 이력이 1건 추가됩니다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| category | null | `null` | 게시글 분류(카테고리) 문자열 (미지정 시 null) |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자"}` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_notice | boolean | `false` | 공지 게시글 여부 |
| is_secret | boolean | `false` | 비밀글 여부 |
| content_mode | string | `html` | 본문 편집 모드 (`html` / `text`) |
| is_new | boolean | `true` | 신규(NEW) 표시 대상 여부 |
| status | string | `published` | 복원 후 게시글 상태 (`published` 로 되돌아감) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 |
| view_count | integer | `44` | 조회수 (집계) |
| comment_count | integer | `0` | 댓글 수 (집계) |
| reply_count | integer | `0` | 답변글 수 (집계) |
| attachment_count | integer | `0` | 첨부파일 수 (집계). 블라인드 글은 작성자·게시판 관리자가 아니면 `0` |
| has_attachment | boolean | `false` | 첨부파일 보유 여부. 블라인드 글은 작성자·게시판 관리자가 아니면 `false` |
| thumbnail | null | `null` | 썸네일 이미지 URL/경로 — 첫 이미지 첨부의 미리보기 서빙 URL. 이미지 첨부가 없으면 본문 첫 내부 이미지 URL 로 폴백한다(외부 주소 이미지는 제외 — 1.1.0+). 비밀글은 열람 권한이 없으면 `null`(블라인드 글은 작성자·게시판 관리자가 아니면 `null`). 볼 수 있는 사람에게는 한시 서명 주소 |
| parent_id | null | `null` | 원글 ID (답변글일 때만 값 존재) |
| depth | integer | `0` | 계층 트리에서의 깊이 |
| is_reply | boolean | `false` | 답변글 여부 |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 |
| is_guest_post | boolean | `false` | 비회원 작성 게시글 여부 |
| title | string | `API 문서 샘플 게시글` | 제목 |
| content | string | `<p>API 레퍼런스 실측용 완전 샘플 게시글 본문입니다.</p>` | 본문 내용 |
| user_id | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 작성자 사용자 식별자 |
| trigger_type | string | `admin` | 상태 변경을 유발한 주체 (복원은 관리자 직권이므로 `admin`) |
| updated_at | string | `2026-07-08 15:01:45` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (복원 후 null) |
| ip_address | string\|null | `127.0.0.1` | 작성 요청이 발생한 IP 주소 (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[{"action":"restore","reason":null,"admin_name":"API 문서 샘플 사용자","created_at":"2026-07-08 06:01:45"}]` | 블라인드/복원/삭제 처리 이력 목록(항목별 created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출. |
| board | null | `null` | 소속 게시판 정보 객체 (관계 미로드 시 null) |
| navigation | null | `null` | 이전/다음 게시글 이동 정보 (쓰기 응답은 미계산 → null) |
| parent | null | `null` | 원글 객체 (parent 관계 파생) |
| comments | null | `null` | 댓글 목록 (관계 미로드 시 null) |
| attachments | null | `null` | 첨부파일 목록 (관계 미로드 시 null) |
| replies | null | `null` | 답변글 목록 (관계 미로드 시 null) |
| is_already_reported | boolean | `false` | 현재 사용자가 이미 신고한 게시글인지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 |
| abilities | object | `{"can_read":true,"can_write":true,…}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "게시글이 복원되었습니다.",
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
        "trigger_type": "admin",
        "updated_at": "2026-07-08 15:01:45",
        "deleted_at": null,
        "ip_address": "127.0.0.1",
        "action_logs": [
            {
                "action": "restore",
                "reason": null,
                "admin_name": "API 문서 샘플 사용자",
                "created_at": "2026-07-08 06:01:45"
            }
        ],
        "board": null,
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
            "can_read_secret": true,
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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위(「본인이 만든 게시판만」·「소유역할」) 밖 게시판 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | 슬러그에 해당하는 게시판 또는 ID 에 해당하는 게시글이 없는 경우 (`존재하지 않는 게시글입니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`reason` 이 1000자를 초과하는 등) |
| 500 | Internal Server Error | 복원 처리 실패 (`게시글 복원에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 블라인드 처리된 게시글을 복원합니다. `auth:sanctum` + admin + 게시판별 `admin.manage` 권한이 필요하며, 선택적 `reason`(최대 1000자)을 사유로 받아 `PostService::restorePost()`가 블라인드 상태를 해제해 게시글을 다시 노출합니다.


### POST /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.comments.store -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.comments.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\CommentController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.comments.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |

> `status` 는 요청으로 `published` 만 지정할 수 있습니다(사용자 경로와 같은 검증 규칙 공유) — 블라인드·복구는 전용 `/blind`·`/restore` 엔드포인트를 씁니다.

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.comment.store_validation_rules`).

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CommentResource`)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 댓글 기본 키 (내부 식별자) |
| post_id | integer | `1` | 댓글이 속한 게시글 식별자 |
| parent_id | null | `null` | 상위 댓글 식별자 (대댓글일 때만 값 존재) |
| content | string | `API 문서 샘플 댓글입니다.` | 댓글 본문 내용 |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자"}` | 작성자 사용자 객체 (author 관계 파생) |
| is_secret | boolean | `false` | 비밀 댓글 여부 |
| status | string | `published` | 댓글 상태 코드 (`published` / `blinded` / `deleted`) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| depth | integer | `0` | 댓글 계층 깊이 (0 = 최상위 댓글, 서비스에서 자동 계산) |
| replies_count | integer | `0` | 이 댓글에 달린 대댓글 수 (집계) |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `방금 전` | `created_at` 값의 표시용 포맷 문자열 |
| updated_at | string | `2026-07-08 10:41:34` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| is_cascade_deleted | boolean | `false` | 상위 게시글/댓글 삭제로 연쇄 삭제된 댓글인지 여부 |
| ip_address | string\|null | `127.0.0.1` | 작성 요청이 발생한 IP 주소 (권한자에게만 노출) (보유기간이 지나 파기되면 null — 게시판 개인정보 보유기간) |
| action_logs | array | `[]` | 블라인드/복원/삭제 처리 이력 목록(항목별 created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출. |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 — 회원 댓글만 판정한다(비회원 댓글은 누가 보든 `false`, 로그인하지 않은 방문자도 비회원 댓글의 작성자가 아니다) |
| is_guest_comment | boolean | `false` | 비회원 작성 댓글 여부 |
| is_already_reported | boolean | `false` | 현재 사용자가 이미 신고한 댓글인지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_manage":true}` | 현재 사용자가 이 댓글에 수행 가능한 작업 불리언 맵 |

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
        "ip_address": "127.0.0.1",
        "action_logs": [],
        "is_author": true,
        "is_guest_comment": false,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.comments.write`)이 없거나, 게시판의 댓글 기능이 꺼진 경우 (`이 게시판은 댓글 기능이 비활성화되어 있습니다.`) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 (`게시판을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). 댓글 길이, 금지 키워드, 작성 쿨다운, 대상 게시글·상위 댓글 유효성 위반 포함 |
| 500 | Internal Server Error | 댓글 생성 처리 실패 (`댓글 등록에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 특정 게시글에 댓글을 작성합니다. `auth:sanctum` + admin + 게시판별 `comments.write` 권한이 필요하며, 게시판의 `use_comment`가 꺼져 있으면 403으로 차단됩니다. 검증된 값에 게시글 ID·작성자(`Auth::id()`)·요청 IP가 자동으로 채워져 `CommentService::createComment()`로 전달되고, 성공 시 생성된 댓글 리소스를 201로 반환합니다.


### DELETE /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.comments.destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.comments.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\CommentController@destroy`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.comments.write|sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

**요청 예시**

```http
DELETE /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_이 엔드포인트는 `data` 를 반환하지 않습니다 (성공 메시지만 — `data` 는 `null`)._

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
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.comments.write\|sirsoft-board.{slug}.admin.manage`)이 없거나, 타인/비회원 댓글을 `admin.manage` 없이 삭제하려는 경우(`접근 권한이 없습니다.`), 게시판의 댓글 기능이 꺼진 경우(`이 게시판은 댓글 기능이 비활성화되어 있습니다.`) |
| 404 | Not Found | ID 에 해당하는 댓글 또는 슬러그에 해당하는 게시판이 없는 경우 (`댓글을 찾을 수 없습니다.`) |
| 500 | Internal Server Error | 삭제 처리 실패 (`댓글 삭제에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 댓글 1건을 삭제합니다. `auth:sanctum` + admin 인증이 필요하며, 라우트 권한은 `comments.write` 또는 `manage`입니다. 컨트롤러가 댓글을 조회한 뒤 권한을 적용합니다: `admin.manage`는 모든 댓글(비회원 댓글 포함), `admin.write`는 본인 댓글만 삭제할 수 있습니다. 게시판의 `use_comment`가 꺼져 있으면 403이며, `CommentService::deleteComment()`가 'admin' 컨텍스트로 삭제를 수행합니다. 경로의 `{postId}`에 속한 댓글만 대상이 됩니다 — 다른 게시글의 댓글 ID를 지정하면 404를 반환하며 해당 댓글은 변경되지 않습니다.


### PUT /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id}
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.comments.update -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.comments.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\CommentController@update`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.comments.write`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |

> `status` 는 요청으로 `published` 만 지정할 수 있습니다(사용자 경로와 같은 검증 규칙 공유) — 블라인드·복구는 전용 `/blind`·`/restore` 엔드포인트를 씁니다.

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`sirsoft-board.comment.update_validation_rules`).

**요청 예시**

```http
PUT /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CommentResource` — 댓글 생성/블라인드 응답과 동일한 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 댓글 기본 키 (내부 식별자) |
| post_id | integer | `1` | 댓글이 속한 게시글 식별자 |
| parent_id | null | `null` | 상위 댓글 식별자 (대댓글일 때만 값 존재) |
| content | string | `API 문서 샘플 댓글입니다. (수정)` | 수정된 댓글 본문 내용 |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자"}` | 작성자 사용자 객체 (author 관계 파생) |
| is_secret | boolean | `false` | 비밀 댓글 여부 |
| status | string | `published` | 댓글 상태 코드 (`published` / `blinded` / `deleted`) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 |
| depth | integer | `0` | 댓글 계층 깊이 (0 = 최상위 댓글) |
| replies_count | integer | `0` | 이 댓글에 달린 대댓글 수 (집계) |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 |
| updated_at | string | `2026-07-08 15:01:45` | 최종 수정 일시 (수정 시각으로 갱신) |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| is_cascade_deleted | boolean | `false` | 상위 게시글/댓글 삭제로 연쇄 삭제된 댓글인지 여부 |
| ip_address | null | `null` | 작성 요청이 발생한 IP 주소 (권한자에게만 노출) |
| action_logs | array | `[]` | 블라인드/복원/삭제 처리 이력 목록(항목별 created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출. |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 — 회원 댓글만 판정한다(비회원 댓글은 누가 보든 `false`, 로그인하지 않은 방문자도 비회원 댓글의 작성자가 아니다) |
| is_guest_comment | boolean | `false` | 비회원 작성 댓글 여부 |
| is_already_reported | boolean | `false` | 현재 사용자가 이미 신고한 댓글인지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 |
| abilities | object | `{"can_read":true,"can_write":true,"can_manage":true}` | 현재 사용자가 이 댓글에 수행 가능한 작업 불리언 맵 |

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
        "content": "API 문서 샘플 댓글입니다. (수정)",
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
        "updated_at": "2026-07-08 15:01:45",
        "deleted_at": null,
        "is_cascade_deleted": false,
        "ip_address": null,
        "action_logs": [],
        "is_author": true,
        "is_guest_comment": false,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.comments.write`)이 없거나, 타인/비회원 댓글을 `admin.manage` 없이 수정하려는 경우(`접근 권한이 없습니다.`), 게시판의 댓글 기능이 꺼진 경우(`이 게시판은 댓글 기능이 비활성화되어 있습니다.`) |
| 404 | Not Found | ID 에 해당하는 댓글 또는 슬러그에 해당하는 게시판이 없는 경우 (`댓글을 찾을 수 없습니다.`) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 수정 처리 실패 (`댓글 수정에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 댓글 1건을 수정합니다. `auth:sanctum` + admin + 게시판별 `comments.write` 권한이 필요하며, 컨트롤러가 댓글을 조회한 뒤 권한을 적용합니다: `admin.manage`는 모든 댓글, `admin.write`는 본인 댓글만 수정할 수 있습니다. 게시판의 `use_comment`가 꺼져 있으면 403이며, `UpdateCommentRequest` 검증 값으로 `CommentService::updateComment()`가 갱신을 수행합니다. 경로의 `{postId}`에 속한 댓글만 대상이 됩니다 — 다른 게시글의 댓글 ID를 지정하면 404를 반환하며 해당 댓글은 변경되지 않습니다. 작성자 본인 판정은 댓글 쓰기 권한(`admin.comments.write`)으로 합니다 — 관리 권한이 없어도 본인 댓글은 수정할 수 있습니다(7.1.0 정정).


### PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id}/blind
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.comments.blind -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.comments.blind`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\CommentController@blind`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| reason | body | string | 아니오 | max 1000 | 댓글 블라인드 처리 사유(최대 1000자). 처리 이력에 기록되며, 미지정 시 빈 문자열로 저장됩니다. |

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id}/blind HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 기본 키 (내부 식별자) |
| post_id | integer | `1` | post 식별자 (연관 리소스 참조) |
| parent_id | null | `null` | parent 식별자 (연관 리소스 참조) |
| content | string | `API 문서 샘플 댓글입니다.` | 본문 내용 |
| author | object | `{"uuid":"a234c2b1-cde8-437f-b28b-23323be2b98d","name":"AP…` | 작성자 사용자 객체 (uuid/name — author 관계 파생) |
| is_secret | boolean | `false` | secret 여부 |
| status | string | `blinded` | 상태 값 (도메인별 상태 집합 — 사람이 읽는 라벨은 status_label, UI 변형은 status_variant 참조) |
| status_label | string | `블라인드` | 상태의 사람이 읽는 라벨 (상태 Enum label() 산물) |
| depth | integer | `0` | 계층 트리에서의 깊이 (0 = 최상위, 하위로 갈수록 증가) |
| replies_count | integer | `0` | replies 개수 (집계) |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 (통화/용량/일시 등 로케일·단위 포맷) |
| updated_at | string | `2026-07-08 15:01:44` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| is_cascade_deleted | boolean | `false` | cascade deleted 여부 |
| ip_address | null | `null` | 요청/행위가 발생한 IP 주소 |
| action_logs | array | `[{"action":"blind","reason":"실측 예시값","admin_name":"API 문서…` | 블라인드/복원/삭제 등 처리 이력 목록(항목별 action·reason·admin_name·created_at — created_at 은 보는 사람 시간대 `Y-m-d H:i:s`). `admin.manage` 권한 보유자에게만 노출되며, 민감 필드(admin_id·ip_address)는 제외됩니다. 비권한자에게는 null. |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 — 회원 댓글만 판정한다(비회원 댓글은 누가 보든 `false`, 로그인하지 않은 방문자도 비회원 댓글의 작성자가 아니다) |
| is_guest_comment | boolean | `false` | guest comment 여부 |
| is_already_reported | boolean | `false` | already reported 여부 |
| reaction_counts | object | `{"1":18,"2":2}` | 게시판이 켠 활성 반응 유형별 개수 맵(JSON 객체). 키는 유형 ID 문자열, 개수 0인 유형도 포함됩니다. board 관계 미로드 시 빈 객체(`{}`). |
| my_reaction_type_id | integer\|null | `1` | 현재 로그인 사용자가 이 게시글에 남긴 반응 유형 ID. 반응이 없으면 null. |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 (BaseApiResource 표준 메타) |
| abilities | object | `{"can_read":true,"can_write":true,"can_manage":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (can_update, can_delete 등 — 권한 맵 기반) |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "댓글이 블라인드 처리되었습니다.",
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
        "is_secret": "{MASKED}",
        "status": "blinded",
        "status_label": "블라인드",
        "depth": 0,
        "replies_count": 0,
        "created_at": "2026-07-08 10:41:34",
        "created_at_formatted": "4시간 전",
        "updated_at": "2026-07-08 15:01:44",
        "deleted_at": null,
        "is_cascade_deleted": false,
        "ip_address": null,
        "action_logs": [
            {
                "action": "blind",
                "reason": "실측 예시값",
                "admin_name": "API 문서 샘플 사용자",
                "created_at": "2026-07-08 06:01:44"
            }
        ],
        "is_author": true,
        "is_guest_comment": false,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위(「본인이 만든 게시판만」·「소유역할」) 밖 게시판 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 게시판 관리자가 댓글을 블라인드 처리합니다. `auth:sanctum` + admin + 게시판별 `admin.manage` 권한이 필요하며, 게시판의 `use_comment`가 꺼져 있으면 403으로 차단됩니다. 선택적 `reason`(최대 1000자)을 사유로 받아 `CommentService::blindComment()`가 댓글을 숨김 처리하되 관리 목적으로 보존하며, 복원(restore)으로 되돌릴 수 있습니다. 경로의 `{postId}`에 속한 댓글만 대상이 됩니다 — 다른 게시글의 댓글 ID를 지정하면 404를 반환하며 해당 댓글은 변경되지 않습니다. 삭제된 댓글은 블라인드하지 않고 **409** 와 「먼저 복구한 뒤 블라인드」 안내(`sirsoft-board::messages.comment.blind_deleted_not_allowed`)로 거절합니다(1.2.0+).


### PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id}/restore
<!-- @generated:start:api.modules.sirsoft-board.admin.board.posts.comments.restore -->
- **라우트명**: `api.modules.sirsoft-board.admin.board.posts.comments.restore`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\CommentController@restore`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.{slug}.admin.manage`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | — | 대상 리소스의 slug (URL 친화 식별자) |
| postId | path | integer | 예 | — | 대상 post의 식별자 |
| id | path | integer | 예 | — | 대상 리소스의 식별자 |
| reason | body | string | 아니오 | max 1000 | 댓글 블라인드 처리 사유(최대 1000자). 처리 이력에 기록되며, 미지정 시 빈 문자열로 저장됩니다. |

**요청 예시**

```http
PATCH /api/modules/sirsoft-board/admin/board/{slug}/posts/{postId}/comments/{id}/restore HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "reason": "예시값"
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`CommentResource` — 복원된 댓글. 블라인드 응답과 동일한 구조이며, `status` 가 `published` 로 되돌아가고 `action_logs` 에 `restore` 이력이 1건 추가됩니다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| id | integer | `1` | 댓글 기본 키 (내부 식별자) |
| post_id | integer | `1` | 댓글이 속한 게시글 식별자 |
| parent_id | null | `null` | 상위 댓글 식별자 (대댓글일 때만 값 존재) |
| content | string | `API 문서 샘플 댓글입니다.` | 댓글 본문 내용 (복원되어 원문이 다시 노출됨) |
| author | object | `{"uuid":"a234c2b1-…","name":"API 문서 샘플 사용자"}` | 작성자 사용자 객체 (author 관계 파생) |
| is_secret | boolean | `false` | 비밀 댓글 여부 |
| status | string | `published` | 복원 후 댓글 상태 (`published` 로 되돌아감) |
| status_label | string | `게시됨` | 상태의 사람이 읽는 라벨 |
| depth | integer | `0` | 댓글 계층 깊이 (0 = 최상위 댓글) |
| replies_count | integer | `0` | 이 댓글에 달린 대댓글 수 (집계) |
| created_at | string | `2026-07-08 10:41:34` | 생성 일시 |
| created_at_formatted | string | `4시간 전` | `created_at` 값의 표시용 포맷 문자열 |
| updated_at | string | `2026-07-08 15:01:45` | 최종 수정 일시 |
| deleted_at | null | `null` | 소프트 삭제 일시 (미삭제 시 null) |
| is_cascade_deleted | boolean | `false` | 상위 게시글/댓글 삭제로 연쇄 삭제된 댓글인지 여부 |
| ip_address | null | `null` | 작성 요청이 발생한 IP 주소 (권한자에게만 노출) |
| action_logs | array | `[{"action":"blind","reason":"실측 예시값",…},{"action":"restore","reason":null,…}]` | 블라인드/복원/삭제 처리 이력 목록 (복원 이력이 추가됨). `admin.manage` 권한 보유자에게만 노출. |
| is_author | boolean | `true` | 현재 사용자가 작성자인지 여부 — 회원 댓글만 판정한다(비회원 댓글은 누가 보든 `false`, 로그인하지 않은 방문자도 비회원 댓글의 작성자가 아니다) |
| is_guest_comment | boolean | `false` | 비회원 작성 댓글 여부 |
| is_already_reported | boolean | `false` | 현재 사용자가 이미 신고한 댓글인지 여부 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 |
| abilities | object | `{"can_read":true,"can_write":true,"can_manage":true}` | 현재 사용자가 이 댓글에 수행 가능한 작업 불리언 맵 |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "댓글이 복원되었습니다.",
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
        "created_at_formatted": "4시간 전",
        "updated_at": "2026-07-08 15:01:45",
        "deleted_at": null,
        "is_cascade_deleted": false,
        "ip_address": null,
        "action_logs": [
            {
                "action": "blind",
                "reason": "실측 예시값",
                "admin_name": "API 문서 샘플 사용자",
                "created_at": "2026-07-08 06:01:44"
            },
            {
                "action": "restore",
                "reason": null,
                "admin_name": "API 문서 샘플 사용자",
                "created_at": "2026-07-08 06:01:45"
            }
        ],
        "is_author": true,
        "is_guest_comment": false,
        "is_already_reported": false,
        "is_owner": true,
        "abilities": {
            "can_read": true,
            "can_write": true,
            "can_manage": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.{slug}.admin.manage`)이 없거나, 게시판의 댓글 기능이 꺼진 경우 (`이 게시판은 댓글 기능이 비활성화되어 있습니다.`) |
| 403 | Forbidden | 게시판 관리 권한의 범위(「본인이 만든 게시판만」·「소유역할」) 밖 게시판 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | ID 에 해당하는 댓글 또는 슬러그에 해당하는 게시판이 없는 경우 (`댓글을 찾을 수 없습니다.`) |
| 409 | Conflict | 원글이 삭제된 상태에서 댓글만 복구하려 한 경우 (`원글이 삭제된 상태라 댓글만 복구할 수 없습니다. 원글을 먼저 복구해 주세요.`) — 원글을 복구하면 함께 지워진 댓글도 돌아온다(1.2.0+) |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |
| 500 | Internal Server Error | 복원 처리 실패 (`댓글 복원에 실패했습니다.`) |

<!-- @generated:end -->

**설명** 게시판 관리자가 블라인드 처리된 댓글을 복원합니다. `auth:sanctum` + admin + 게시판별 `admin.manage` 권한이 필요하며, 게시판의 `use_comment`가 꺼져 있으면 403으로 차단됩니다. 요청 본문의 선택적 `reason`을 사유로 받아 `CommentService::restoreComment()`가 블라인드 상태를 해제해 댓글을 다시 노출합니다. 경로의 `{postId}`에 속한 댓글만 대상이 됩니다 — 다른 게시글의 댓글 ID를 지정하면 404를 반환하며 해당 댓글은 변경되지 않습니다. 원글이 삭제된 상태면 댓글만 살리지 않고 **409** 와 「원글을 먼저 복구」 안내(`sirsoft-board::messages.comment.restore_parent_deleted`)로 거절합니다 — 보이지 않는 글 아래 댓글만 살아나지 않게 하기 위해서이며, 댓글 상태는 바뀌지 않습니다(1.2.0+).



---

## 관리자 게시글 일괄 처리 (삭제 · 블라인드 · 복구)

> 이 절은 세 엔드포인트의 공통 동작을 모은 손 작성 안내입니다. 엔드포인트별 생성 절은 위쪽
> `DELETE …/posts/bulk`, `PATCH …/posts/bulk-blind`, `PATCH …/posts/bulk-restore` 에 있습니다. 값은 코드에서
> 옮겼고 근거 위치를 각 항목에 적었습니다.

세 엔드포인트는 같은 요청 형태·같은 응답 형태·같은 권한을 쓰고 동작만 다릅니다.

| 메서드 | 경로 | 라우트명 | 동작 |
| --- | --- | --- | --- |
| DELETE | `/api/modules/sirsoft-board/admin/board/{slug}/posts/bulk` | `…admin.board.posts.bulk-destroy` | 선택한 글을 삭제 |
| PATCH | `/api/modules/sirsoft-board/admin/board/{slug}/posts/bulk-blind` | `…admin.board.posts.bulk-blind` | 선택한 글을 블라인드 |
| PATCH | `/api/modules/sirsoft-board/admin/board/{slug}/posts/bulk-restore` | `…admin.board.posts.bulk-restore` | 블라인드·삭제된 글을 복구 |

- **컨트롤러**: `Admin\PostController@bulkDestroy` / `@bulkBlind` / `@bulkRestore` (`src/Http/Controllers/Admin/PostController.php:674,686,698`)
- **미들웨어**: `auth:sanctum` + `admin` + `permission:admin,sirsoft-board.{slug}.admin.manage`
  셋 다 `admin.manage` 를 요구합니다 — 단건 삭제의 「본인 글이면 `posts.write`」 완화를 일괄에 적용하면
  한 요청에 남의 글이 섞여 들어갈 수 있기 때문입니다 (`src/routes/api.php:416-429`).
- **선언 순서**: 세 라우트는 `/{id}` 계열보다 **먼저** 선언됩니다. 뒤에 두면 `bulk` 가 `{id}` 로 잡힙니다.

### 요청 파라미터

`BulkPostActionRequest` (`src/Http/Requests/Admin/BulkPostActionRequest.php:36-38`)

| 이름 | 위치 | 타입 | 필수 | 제한 | 설명 |
| --- | --- | --- | --- | --- | --- |
| ids | body | array | 예 | 1~100개 | 대상 게시글 ID 목록 |
| ids.* | body | integer | 예 | distinct | `exists` 를 두지 않습니다 — 없는 ID·다른 게시판의 ID 는 `skipped` 로만 드러나고 422 가 되지 않습니다 |
| reason | body | string | 아니오 | 최대 1000자 | 사유. 블라인드·복구 이력에 남습니다(삭제는 사용하지 않음) |

`DELETE /bulk` 도 **본문 JSON** 으로 `ids` 를 받습니다. 레이아웃 엔진은 GET 이 아닌 모든 메서드에 본문을
실어 보냅니다(`resources/js/core/template-engine/ActionDispatcher.ts`) — 스크랩 일괄 해제와 같은 방식입니다.

### 응답

```json
{
    "success": true,
    "message": "2개의 게시글을 삭제했습니다. (건너뜀 1개)",
    "data": {
        "affected_count": 2,
        "affected_ids": [12, 15],
        "skipped": [
            {
                "id": 19,
                "reason": "has_replies",
                "reason_label": "답글이 달린 글 (답글 삭제 정책상 삭제할 수 없음)",
                "title": "답글이 달린 공지"
            }
        ]
    }
}
```

| 필드 | 타입 | 설명 |
| --- | --- | --- |
| affected_count | integer | 실제로 처리된 건수 |
| affected_ids | array | 처리된 게시글 ID 목록 |
| skipped | array | 건너뛴 항목 목록. 항목마다 `id`(게시글 ID)·`reason`(사유 코드, 아래 표)·`reason_label`(요청 언어로 번역된 사유 — 1.2.0+)·`title`(글 제목, 조회 전에 실패했으면 `null` — 1.2.0+). 관리자 목록 화면은 건너뛴 글이 있으면 이 두 값으로 「건너뛴 게시글」 창을 연다 |

메시지 키는 `sirsoft-board::messages.posts_bulk.{delete,blind,restore}_success` 이며 `:count`·`:skipped`
를 치환합니다 (`src/lang/{ko,en}/messages.php:370-385`).

### 건너뛰는 사유 (`skipped[].reason`)

`PostService::resolveBulkSkipReason()` (`src/Services/PostService.php:843-875`)

| reason | 동작 | 조건 |
| --- | --- | --- |
| `already_deleted` | delete, blind | 이미 삭제 상태이거나 소프트 삭제된 글. 블라인드하면 삭제가 풀리므로 블라인드에서도 건너뜁니다(1.2.0+) — 먼저 복구한 뒤 블라인드합니다 |
| `has_replies` | delete | 게시판의 답글 삭제 정책이 `block` 인데 살아 있는 답글이 있는 글 — 단건 삭제와 같은 판정이라 일괄에서만 규칙이 느슨해지지 않습니다 |
| `already_blinded` | blind | 이미 블라인드된 글 |
| `already_published` | restore | 이미 정상 게시 중인 글 |
| `not_found` | 공통 | 이 게시판에 없는 글(다른 게시판의 글이거나 없는 번호, 1.2.0+). 종전에는 `error` 로 묶였습니다 |
| `unknown_action` | 공통 | 정의되지 않은 처리 종류 (라우트가 세 갈래만 열어 두어 화면에서는 나오지 않음) |
| `error` | 공통 | 항목 처리 중 예외. **한 건의 실패가 나머지를 막지 않습니다** — 사유만 남기고 계속합니다 |

사유 문구는 `sirsoft-board::messages.posts_bulk.skip_reasons.{reason}` 에서 읽습니다.

### 훅과 본인인증(IDV)

- `sirsoft-board.post.before_bulk_action($slug, $action, $ids, $reason)` — **루프에 들어가기 전 1회**만
  발화합니다 (`PostService.php:762`). 항목마다 `before_delete`·`before_blind` 를 태우지 않으므로,
  본인인증이 필요한 상황에서 428 이 루프 **중간**에 터져 일부만 처리되는 일이 없습니다(부수효과 0).
- `sirsoft-board.post.after_bulk_action($slug, $action, $affectedIds, $skipped)` — 처리 뒤 1회 (`:802`).
- 본인인증 정책 `sirsoft-board.post.bulk_action` 이 위 `before_bulk_action` 을 대상으로 선언돼 있습니다
  (`module.php:962-971`, 기본 `enabled=false`). 켜면 미충족 시 **HTTP 428** 과 함께
  `verification.return_request` 가 내려가고, 프론트 인터셉터가 인증 모달을 연 뒤 원요청을 재전송합니다.
  컨트롤러는 `catch (\Exception)` 만 잡습니다 — 428 을 일으키는 예외는 `\Error` 를 상속하므로 삼켜지지 않습니다.

### 에러 응답

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | `sirsoft-board.{slug}.admin.manage` 권한이 없는 경우 |
| 403 | Forbidden | 게시판 관리 권한의 범위 밖 게시판 — 아무 글도 처리하지 않고 전량 거부 (`auth.scope_denied`, 1.2.1+) |
| 404 | Not Found | 슬러그에 해당하는 게시판이 없는 경우 |
| 422 | Unprocessable Entity | `ids` 가 비었거나 100개를 넘거나 정수가 아닌 경우 |
| 428 | Identity Verification Required | 본인인증 정책이 켜져 있고 미충족인 경우 (아무 항목도 처리되지 않음) |
| 500 | Internal Server Error | 일괄 처리 실패 (`sirsoft-board::messages.posts_bulk.action_failed`) |
