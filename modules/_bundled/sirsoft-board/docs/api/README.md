# API 레퍼런스 문서 목차

> **소유**: 모듈 `sirsoft-board` · **생성**: `php artisan api:docgen` (실측 기반).
> 아래 표는 자동 생성됩니다. 각 문서를 열면 엔드포인트별 파라미터·응답·예시를 볼 수 있습니다.
>
> **응답 문구**: `message` 의 언어와 개수에 따른 단수·복수(영어에서 1이면 단수, 0·2 이상이면 복수) 규칙은 코어와 같습니다 — [코어 API 안내 「로케일」](../../../../../docs/backend/api/README.md#로케일). 검증 오류(`errors`)·예외 문구 중 상한이 설정값인 것(첨부·이미지 개수 상한 등)도 그 값으로 고릅니다.
>
> **없는 게시판(`{slug}`)**: 게시판별 하위 경로(`boards/{slug}/posts/**`·`boards/{slug}/posts/{postId}/comments/**`·
> `boards/{slug}/attachments/**`·`boards/{slug}/attachment/{hash}`·`boards/{slug}/comments/{commentId}/verify-password`·
> 신고 접수(`boards/{slug}/posts/{postId}/reports`·`…/comments/{commentId}/reports`), 관리자
> `admin/board/{slug}/posts/**`·`…/attachments/**`·`…/posts/{postId}/comments/**`)는 권한 검사보다 먼저 게시판
> 존재를 확인해 없으면 **404** 로 끝냅니다. 게시판별 권한 식별자는 게시판이 있어야 생기므로, 종전에는 없는 게시판이
> 비회원 401·회원/관리자 403 으로 보였습니다. 일부 엔드포인트 절의 오류 응답 표에는 이 404 가 따로 적혀 있지 않으므로 이 안내를 함께 보세요.

> **숫자 번호 자리**: 경로의 번호 자리(`{id}`·`{postId}`·`{commentId}`·`{report}` 등)는 숫자만 받습니다. 숫자가 아닌 값(예: `…/attachments/abc`)은 라우트가 없는 것과 같아 **404** 입니다(7.1.6 까지는 일부 경로가 500 서버 오류였습니다).

<!-- @generated:start:api-readme-index -->
- **문서 수**: 17 · **엔드포인트 수**: 148

| 문서 | 도메인 | 엔드포인트 |
| --- | --- | --- |
| [activity-stats.md](activity-stats.md) | `activity-stats` | 1 |
| [board.md](board.md) | `board` | 26 |
| [board-activities.md](board-activities.md) | `board-activities` | 1 |
| [board-copy-jobs.md](board-copy-jobs.md) | `board-copy-jobs` | 2 |
| [board-groups.md](board-groups.md) | `board-groups` | 10 |
| [board-types.md](board-types.md) | `board-types` | 4 |
| [boards.md](boards.md) | `boards` | 57 |
| [dashboard.md](dashboard.md) | `dashboard` | 4 |
| [identity-policies.md](identity-policies.md) | `identity-policies` | 4 |
| [my-comments.md](my-comments.md) | `my-comments` | 1 |
| [new.md](new.md) | `new` | 4 |
| [reaction-types.md](reaction-types.md) | `reaction-types` | 3 |
| [reactions.md](reactions.md) | `reactions` | 6 |
| [reports.md](reports.md) | `reports` | 9 |
| [rss.md](rss.md) | `rss` | 4 |
| [scraps.md](scraps.md) | `scraps` | 6 |
| [settings.md](settings.md) | `settings` | 6 |
| [users.md](users.md) | `users` | 2 |

<!-- @generated:end -->

## 목차 표에 없는 안내 문서

아래 두 문서는 생성 블록이 없는 짧은 위치 안내라 자동 목차에 잡히지 않습니다. 엔드포인트 설명은 목차의 다른 문서에 있는 생성 절이 담습니다.

- [reaction.md](reaction.md): 게시글 반응과 댓글 반응, 관리자 반응 유형 목록의 요약과 위치. 생성 절은 [boards.md](boards.md)(게시글 반응, 댓글 반응)와 [reaction-types.md](reaction-types.md)(유형 목록)에 있습니다.
- [scrap.md](scrap.md): 회원용 스크랩 토글, 목록, 개별 삭제, 선택 해제의 요약과 위치. 생성 절은 [boards.md](boards.md)(토글)와 [scraps.md](scraps.md)(목록, 해제)에 있습니다.

## 회원 이메일 노출 범위

응답에 실리는 회원 이메일(`author.email`, `user.email`, `reporter.email` 등)은 **관리자
엔드포인트 응답**과 **본인이 자기 정보를 조회할 때**만 값이 채워집니다. 그 밖의 경로에서는
필드가 그대로 있고 값만 `null` 이므로 응답 구조는 변하지 않습니다.

인증 없이 열람되는 목록·상세 응답에 회원 이메일을 실으면, 화면이 그 값을 그리지 않더라도
응답 본문에서 회원 주소록을 수집할 수 있기 때문입니다. 이메일이 필요한 화면은 관리자
엔드포인트를 사용하세요.

예외로 인기글 목록(`GET boards/popular`)은 호출자와 무관하게 캐시에서 제공되므로 작성자 이메일을 담지 않습니다 — 관리자·본인이 불러도 `author.email` 은 `null` 입니다. 회원 작성자의 `author.uuid` 와 `author.profile_public`(코어 7.2.2)은 캐시에서 꺼낸 뒤 응답 시점에 채웁니다 — 최근글(`posts/recent`)도 같습니다.

공통 규약: [코어 API 레퍼런스 진입점](../../../../../docs/backend/api/README.md#회원-이메일-노출-범위)

## 공통 요청 헤더

### `X-Board-Secret-View-Token`

비밀글에 딸린 하위 콘텐츠를 만드는 요청(댓글 작성, 대댓글 작성, 답글 작성, 게시글·댓글 신고)은
부모 게시글의 원문 열람 권한을 다시 확인합니다. 작성자 본인·게시판 관리자·비밀글 읽기 권한자는
그대로 통과하지만, **비밀번호를 입력해 원문을 연 사용자**는 그 사실이 검증 응답 하나에만
남기 때문에 이 헤더로 넘겨야 합니다.

- 발급: `POST /boards/{slug}/posts/{id}/verify-password` 응답 최상위 `secret_view_token`
- 사용: 이후 그 게시글 관련 요청의 `X-Board-Secret-View-Token` 헤더
- 범위: 발급받은 게시글에만 유효하며 다른 글에는 통하지 않습니다
- 수명: 소비되지 않고 `secret_view_expires_at` 까지 여러 번 쓸 수 있습니다
- 미제시: 위 경로에서 `422` 와 함께 "열람 권한이 없는 비밀글" 문구가 반환됩니다.
  비밀글이 아닌 게시글에서는 이 헤더가 평가되지 않습니다.

