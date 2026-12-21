# Settings API 레퍼런스

> **소유**: module `sirsoft-board` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Settings 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/modules/sirsoft-board/admin/settings
<!-- @generated:start:api.modules.sirsoft-board.admin.settings.index -->
- **라우트명**: `api.modules.sirsoft-board.admin.settings.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardSettingsController@index`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.settings.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/settings HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| basic_defaults | object | `{"type":"basic","per_page":20,"per_page_mobile":15,"order…` | 게시판 생성 시 적용되는 기본 설정 카테고리. 게시판 타입, 페이지당 글 수(PC/모바일), 정렬 기준/방향, 댓글·답글 사용 여부와 깊이, 답글 삭제 방식(reply_delete_policy: block/cascade), 비밀 답변 열람 범위(secret_reply_visibility: thread_path/descendants_only/per_post, 기본 thread_path), 제목·내용·댓글 길이 제한, 파일 업로드 허용/용량/개수/확장자, 새 글 표시 시간, 게시판 기본 권한(default_board_permissions) 등을 포함합니다. |
| report_policy | object | `{"auto_hide_threshold":5,"auto_hide_target":"both","daily…` | 신고 정책 카테고리. 자동 숨김 임계치(auto_hide_threshold)와 대상(auto_hide_target: post/comment/both), 사용자별 일일 신고 한도, 신고 거부 누적 제한(횟수/기간), 관리자·작성자 신고 알림 발송 여부를 포함합니다(발송 수단은 알림 템플릿이 정한다). |
| spam_security | object | `{"post_cooldown_seconds":0,"comment_cooldown_seconds":0,"…` | 스팸·보안 카테고리. 글·댓글·신고 작성 사이의 도배 방지 쿨다운 시간(초)과 조회수 캐시 TTL을 포함합니다. |
| display | object | `{"date_display_format":"standard"}` | 표시 설정 카테고리. 날짜 표시 형식(date_display_format: standard 절대 표기 / relative 상대 표기)을 포함합니다. |
| seo | object | `{"meta_boards_title":"{site_name}","meta_boards_descripti…` | SEO 메타 태그 설정 카테고리. 게시판 목록/개별 게시판/글 상세 페이지의 메타 제목·설명 템플릿과 각 페이지의 SEO 생성 활성화 여부(seo_boards, seo_board, seo_post_detail)를 포함합니다. |
| notifications | object | `{"channels":[{"id":"mail","is_active":true,"sort_order":0…` | 알림 채널 설정 카테고리. 각 채널(mail, database 등)의 식별자, 활성화 여부(is_active), 정렬 순서(sort_order)를 담은 channels 배열을 포함합니다. |
| attachment_settings | object | `{"purge_enabled":false,"purge_retention_days":30}` | 첨부 정리 정책 카테고리. 삭제 첨부 영구 정리 사용 여부(`purge_enabled`, 기본 false)와 삭제 첨부 보존기간(`purge_retention_days`, 일, 기본 30) |
| privacy_retention | object | `{"enabled":false,"ip_retention_days":365,"guest_retention_days":0,"guest_mode":"anonymize"}` | 개인정보 보유기간 카테고리. 자동 파기 사용 여부(enabled, 기본 false), 작성 IP 보유기간(ip_retention_days, 일), 비회원 작성자 정보 보유기간(guest_retention_days, 일 — 0 은 미적용), 비회원 글 처리 방식(guest_mode: anonymize/delete)을 포함합니다. |
| report_permissions | object | `{"view_roles":["admin","manager"],"manage_roles":["admin"]}` | 신고 관리 권한 역할. 신고 내역을 조회할 수 있는 역할(view_roles)과 신고를 처리·관리할 수 있는 역할(manage_roles)의 식별자 배열이며, 설정값이 아닌 DB 권한 데이터로 관리됩니다. |
| abilities | object | `{"can_update":true,"can_bulk_apply":true,"can_manage_board_types":true,"can_clear_seo_cache":true}` | 현재 사용자가 할 수 있는 작업 — `can_update`(settings.update), `can_bulk_apply`(settings.update + boards.update, 일괄 적용 라우트와 같은 두 권한), `can_manage_board_types`(boards.create, 게시판 유형 쓰기 라우트), `can_clear_seo_cache`(core.settings.update, 코어 SEO 캐시 초기화) |
| _meta | object | `{"limits":{"per_page_min":5,"per_page_max":100,"min_title…` | 편집 UI 보조 메타데이터. `limits`에 `config('sirsoft-board.limits')` 기반 입력 제한값(페이지당 글 수·답글/댓글 깊이의 최소·최대 등)이 담겨 프론트 입력 검증 범위로 사용됩니다. |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.fetch_success",
    "data": {
        "basic_defaults": {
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
            "secret_reply_visibility": "thread_path",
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
            "notify_admin_on_post": true,
            "notify_author": true,
            "new_display_hours": 24,
            "blocked_keywords": [
                "시발",
                "씨발",
                "ㅅㅂ",
                "ㅆㅂ",
                "좆",
                "ㅈㄴ",
                "존나",
                "씹",
                "지랄",
                "ㅈㄹ",
                "개새끼",
                "새끼",
                "ㅅㄲ",
                "개자식",
                "병신",
                "ㅂㅅ",
                "미친놈",
                "미친년",
                "느금마",
                "니애미",
                "느금",
                "엠창",
                "엠뒤",
                "빡대가리",
                "개같은",
                "개년",
                "개놈",
                "개돼지",
                "개씹",
                "개쓰레기",
                "닥쳐",
                "꺼져",
                "죽어",
                "자살해",
                "뒤져",
                "저능아",
                "정신병자",
                "썅",
                "쌍놈",
                "쌍년",
                "쉬발",
                "쒸발",
                "시팔",
                "씨팔",
                "한남",
                "한녀",
                "김치녀",
                "된장녀",
                "맘충",
                "틀딱",
                "느개비",
                "장애인놈",
                "병신새끼",
                "흑형",
                "짱깨",
                "쪽바리",
                "왜놈",
                "튀기",
                "똥남아",
                "야동",
                "포르노",
                "섹스",
                "야사",
                "음란",
                "성인사이트",
                "조건만남",
                "원나잇",
                "섹파",
                "오피",
                "키스방",
                "매춘",
                "성매매",
                "몸파는"
            ],
            "default_board_permissions": {
                "admin.posts.read": [
                    "admin"
                ],
                "admin.posts.write": [
                    "admin"
                ],
                "admin.posts.read-secret": [
                    "admin"
                ],
                "admin.comments.read": [
                    "admin"
                ],
                "admin.comments.write": [
                    "admin"
                ],
                "admin.attachments.upload": [
                    "admin"
                ],
                "admin.attachments.download": [
                    "admin"
                ],
                "admin.manage": [
                    "admin"
                ],
                "posts.read": [
                    "admin",
                    "user",
                    "guest"
                ],
                "posts.write": [
                    "admin",
                    "user"
                ],
                "posts.read-secret": [
                    "admin"
                ],
                "comments.read": [
                    "admin",
                    "user",
                    "guest"
                ],
                "comments.write": [
                    "admin",
                    "user"
                ],
                "attachments.upload": [
                    "admin",
                    "user"
                ],
                "attachments.download": [
                    "admin",
                    "user",
                    "guest"
                ],
                "manager": [
                    "admin"
                ]
            }
        },
        "report_policy": {
            "auto_hide_threshold": 5,
            "auto_hide_target": "both",
            "daily_report_limit": 10,
            "rejection_limit_count": 5,
            "rejection_limit_days": 30,
            "notify_admin_on_report": true,
            "notify_admin_on_report_scope": "per_case",
            "notify_author_on_report_action": true
        },
        "spam_security": {
            "post_cooldown_seconds": 0,
            "comment_cooldown_seconds": 0,
            "report_cooldown_seconds": 60,
            "view_count_cache_ttl": 86400
        },
        "display": {
            "date_display_format": "standard"
        },
        "seo": {
            "meta_boards_title": "{site_name}",
            "meta_boards_description": "",
            "meta_board_title": "{board_name}",
            "meta_board_description": "{board_description}",
            "meta_board_group_title": "{group_name}",
            "meta_board_group_description": "{group_description}",
            "meta_post_title": "{board_name} - {post_title}",
            "meta_post_description": "",
            "seo_boards": true,
            "seo_board": true,
            "seo_post_detail": true
        },
        "notifications": {
            "channels": [
                {
                    "id": "mail",
                    "is_active": true,
                    "sort_order": 0
                },
                {
                    "id": "database",
                    "is_active": true,
                    "sort_order": 1
                }
            ]
        },
        "report_permissions": {
            "view_roles": [
                "admin",
                "apidoc-sample-role"
            ],
            "manage_roles": [
                "admin",
                "apidoc-sample-role"
            ]
        },
        "abilities": {
            "can_update": true
        },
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
| 403 | Forbidden | 요구 권한(`sirsoft-board.settings.read`)이 없는 경우 |

<!-- @generated:end -->

**설명** 게시판 모듈의 전체 환경설정을 조회합니다. `auth:sanctum` 인증과 `sirsoft-board.settings.read` 권한이 필요합니다. 기본값(basic_defaults)/신고정책(report_policy)/스팸·보안(spam_security)/표시(display)/SEO/알림(notifications) 등 모든 카테고리 설정과 신고 권한 역할(report_permissions)을 함께 반환하며, 현재 사용자의 수정 가능 여부(abilities)와 입력 제한값(`_meta.limits`, `config('sirsoft-board.limits')`)을 포함합니다. abilities 의 `can_bulk_apply`·`can_manage_board_types`·`can_clear_seo_cache` 는 화면이 일괄 적용 영역·게시판 유형 관리·SEO 캐시 초기화를 잠그는 근거입니다(7.1.0).


### PUT /api/modules/sirsoft-board/admin/settings
<!-- @generated:start:api.modules.sirsoft-board.admin.settings.store -->
- **라우트명**: `api.modules.sirsoft-board.admin.settings.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardSettingsController@store`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.settings.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| _tab | body | string | 아니오 | `basic_defaults`, `report_policy`, `spam_security`, `general`, `seo`, `notifications`, `notification_definitions`, `privacy_retention` | 현재 편집 중인 탭을 나타내는 메타 값. 탭 단위 부분 저장의 컨텍스트를 식별하는 용도이며 설정값으로는 저장되지 않습니다. |
| notifications | body | array | 아니오 | — | 알림 채널 설정. `channels` 배열의 각 항목에 채널 식별자(id), 활성화 여부(is_active), 정렬 순서(sort_order)를 담아 저장합니다. |
| notifications.channels | body | array | 아니오 | — | 알림 채널 목록. 항목마다 `id`(50자 이하), `is_active`(불리언)가 필수이고 `sort_order`(0 이상 정수)는 선택입니다 |
| basic_defaults | body | array | 아니오 | — | 기본 설정 카테고리 값. 게시판 타입·페이지당 글 수·정렬·댓글/답글·길이 제한·파일 업로드·기본 권한 등 basic_defaults 하위 키를 저장합니다. `basic_defaults.allowed_extensions` 는 `basic_defaults.use_file_upload` 가 `true` 일 때만 최소 1개가 필수이며, `false`/`null` 이면 검증에서 제외되어 빈 배열도 허용됩니다. `min_title_length`·`min_comment_length`·`new_display_hours` 의 하한은 `config('sirsoft-board.limits')` 선언을 따르며 `0` 을 허용합니다. |
| basic_defaults.type | body | string | 아니오 | max 50 | 게시판 생성 시 적용될 기본값: 게시판 타입 슬러그 (등록된 게시판 유형 중 하나). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.per_page | body | integer | 아니오 | min 5, max 100 | 페이지당 항목 수 |
| basic_defaults.per_page_mobile | body | integer | 아니오 | min 5, max 100 | 게시판 생성 시 적용될 기본값: 모바일 화면에서 페이지당 표시할 게시글 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.order_by | body | string | 아니오 | `created_at`, `view_count`, `title`, `author` | 정렬 기준 필드명 |
| basic_defaults.order_direction | body | string | 아니오 | `ASC`, `DESC` | 게시판 생성 시 적용될 기본값: 게시글 목록 정렬 방향 (ASC 오름차순 / DESC 내림차순). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.secret_mode | body | string | 아니오 | `disabled`, `enabled`, `always` | 게시판 생성 시 적용될 기본값: 비밀글 설정 (disabled 사용 안 함 / enabled 작성자 선택 가능 / always 전 글 비밀글 강제). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_comment | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 댓글 기능 사용 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_reply | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글 답변(원글에 대한 답글) 기능 사용 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.max_reply_depth | body | integer | 아니오 | min 1, max 10 | 게시판 생성 시 적용될 기본값: 답변글 최대 중첩 깊이. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.reply_delete_policy | body | string | 아니오 | `block`, `cascade` | 게시판 생성 시 적용될 답글 삭제 정책 기본값 (block 답글이 살아 있으면 원글 삭제 차단 / cascade 원글 삭제 시 답글도 함께 소프트 삭제). 허용값 밖이면 422 |
| basic_defaults.secret_reply_visibility | body | string | 아니오 | `thread_path`, `descendants_only`, `per_post` | 게시판 생성 시 적용될 비밀 답변 열람 범위 기본값 (thread_path 원글을 볼 수 있는 사람은 하위 답변을, 답변 작성자는 자기 답변의 원글까지 / descendants_only 하위만 / per_post 답변마다 따로). 미지정 시 thread_path, 허용값 밖이면 422 (1.2.1+) |
| basic_defaults.new_secret_visibility | body | string | 아니오 | — | 게시판 생성 시 적용될 기본값: 새글 모음에서 비밀글 표시 방식 (`title` 제목 보이기 — 자물쇠·제목만 보이고 본문 미리보기는 가림 / `hidden` 목록에서 제외 — 작성자 본인에게도 행을 뺌). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.new_retention_days | body | integer | 아니오 | min 0, max 3650 | 새글 모음 보존 기간(일). 0 이면 영구 보존으로 정리 스케줄이 아무것도 지우지 않습니다. 게시판별로 나누지 않는 모듈 전역 값입니다 (기본 90) |
| basic_defaults.use_rss | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시판 RSS 피드 사용 여부. 비회원이 읽을 수 없는 게시판은 켜도 피드가 열리지 않습니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.rss_include_content | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: RSS 항목에 본문을 실을지 여부 (끄면 제목과 링크만). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.rss_item_count | body | integer | 아니오 | min 1, max 100 | 게시판 생성 시 적용될 기본값: 게시판 RSS 피드에 싣는 항목 수 (1~100, 기본 30). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.rss_content_length | body | integer | 아니오 | min 0, max 5000 | 게시판 생성 시 적용될 기본값: RSS 항목에 싣는 본문 길이(글자 수). 0 이면 전문 (기본 1000). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.rss_cache_ttl | body | integer | 아니오 | min 0, max 86400 | RSS 피드 응답에 싣는 캐시 수명(초). 리더와 중간 캐시가 이 시간만큼 같은 응답을 재사용하며 0 이면 매번 다시 확인합니다 (모듈 전역 값, 기본 600) |
| basic_defaults.rss_feed_limit_total | body | integer | 아니오 | min 1, max 200 | 전체 통합 RSS 피드가 싣는 최대 항목 수 (게시판별 `rss_item_count` 와 별개인 모듈 전역 값, 기본 50) |
| basic_defaults.comment_lock_modify_count | body | integer | 아니오 | min 0, max 1000 | 게시판 생성 시 적용될 기본값: 댓글이 이 수 이상 달린 글은 작성자가 수정할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.comment_lock_delete_count | body | integer | 아니오 | min 0, max 1000 | 게시판 생성 시 적용될 기본값: 댓글이 이 수 이상 달린 글은 작성자가 삭제할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.reply_order | body | string | 아니오 | — | 게시판 생성 시 적용될 기본값: 같은 원글에 달린 형제 답변글의 순서 (`oldest` 오래된 답변 먼저 — 기본 / `newest` 최근 답변이 원글 바로 아래). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_list_view | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 글 보기 아래에 같은 게시판 목록을 한 쪽 건수만큼 표시할지 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_signature | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 회원 글 본문 아래에 작성자 서명을 표시할지 여부 (회원 항목에서 서명을 끈 사이트에서는 표시되지 않음). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_ip_view | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 글쓴이 IP 를 일반 사용자에게도 가려서 표시할지 여부. 끄면 관리 권한자에게만 보입니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.ip_view_mask_octets | body | integer | 아니오 | min 1, max 3 | 게시판 생성 시 적용될 기본값: 일반 사용자에게 보일 IP 에서 뒤부터 가릴 자리 수 (1~3, 기본 2 — 예: `203.0.*.*`). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.ip_view_targets | body | array | 아니오 | — | 게시판 생성 시 적용될 기본값: IP 를 보여 줄 자리 목록 (`post` 글 / `reply` 답변글 / `comment` 댓글, 중복 불가). null 이면 셋 다 켠 것으로 봅니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_search | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 사이트 통합검색 대상에 포함할지 여부 (기본 true). 끄면 통합검색 결과와 게시판 선택 목록에서 빠지며 게시판 안 검색은 그대로 동작합니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.show_relocation_history | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 옮겨지거나 복사된 글의 글 보기에 이동·복사 기록(어디서·언제·누가)을 방문자에게도 표시할지 여부. 꺼도 게시판 관리 권한자에게는 보입니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.allow_post_template_choice | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 회원 글쓰기에서 글 양식을 고를 수 있게 할지 여부. 꺼도 기본 양식은 적용되며 운영자는 항상 고를 수 있습니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.content_tail | body | array | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시판 하단 내용 (다국어 객체, 로캘별 500자 이하). 목록 맨 아래(쪽 번호 밑)에 표시되며 줄바꿈만 반영됩니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.max_comment_depth | body | integer | 아니오 | min 0, max 10 | 게시판 생성 시 적용될 기본값: 대댓글 최대 중첩 깊이. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.comment_order | body | string | 아니오 | `ASC`, `DESC` | 게시판 생성 시 적용될 기본값: 댓글 정렬 순서 (ASC 오름차순 / DESC 내림차순). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.show_view_count | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글 목록과 상세에 조회수를 노출할지 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_report | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글과 댓글 신고 기능 사용 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_scrap | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글 스크랩(북마크) 기능 사용 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_reaction | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글 반응(추천/비추천) 기능 사용 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_comment_reaction | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 댓글 반응 사용 여부. `use_reaction` 의 하위 토글입니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.active_reaction_types | body | array | 아니오 | — | 게시판 생성 시 적용될 기본값: 켤 반응 유형 code 목록 (문자열 배열, 각 50자 이하, 예: `["like","dislike"]`). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.reaction_types | body | array | 아니오 | max 50 | 반응 유형 편집 행 배열 (최대 50행, 항목은 `id`, `code`, `name`, `icon_attachment_id`, `display_order`, `is_active`). 배열 순서가 곧 `display_order` 이고, 설정 JSON 에는 저장하지 않고 반응 유형 테이블에 반영합니다. 동기화 규칙은 [reaction-types.md](reaction-types.md) 에 있습니다 |
| basic_defaults.min_title_length | body | integer | 아니오 | min 0, max 200 | 게시판 생성 시 적용될 기본값: 게시글 제목 최소 글자 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.max_title_length | body | integer | 아니오 | min 1, max 1000 | 게시판 생성 시 적용될 기본값: 게시글 제목 최대 글자 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.min_content_length | body | integer | 아니오 | min 0, max 10000 | 게시판 생성 시 적용될 기본값: 게시글 본문 최소 글자 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.max_content_length | body | integer | 아니오 | min 1, max 100000 | 게시판 생성 시 적용될 기본값: 게시글 본문 최대 글자 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.min_comment_length | body | integer | 아니오 | min 0, max 1000 | 게시판 생성 시 적용될 기본값: 댓글 최소 글자 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.max_comment_length | body | integer | 아니오 | min 1, max 10000 | 게시판 생성 시 적용될 기본값: 댓글 최대 글자 수. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_file_upload | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 파일 첨부 기능 사용 여부 (true 이면 `allowed_extensions` 최소 1개 필수). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.max_file_size | body | integer | 아니오 | min 1, max 200 | 업로드 허용 최대 파일 크기 |
| basic_defaults.max_file_count | body | integer | 아니오 | min 1, max 20 | 업로드 허용 최대 파일 개수 |
| basic_defaults.blocked_keywords | body | array | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글과 댓글 작성 시 차단할 금지어 목록 (각 항목 100자 이하). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.allowed_extensions | body | array | 아니오 | min 1 | 업로드 허용 확장자 목록 |
| basic_defaults.show_download_count | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 글 보기에 첨부 파일 다운로드 횟수를 표시할지 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_file_description | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 첨부 파일마다 설명을 입력할 수 있게 할지 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.use_link | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 글쓰기에 링크 입력 칸을 둘지 여부. 꺼도 `link_count` 값은 저장되어 다시 켤 때 그대로 쓰입니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.link_count | body | integer | 아니오 | min 1, max 5 | 게시판 생성 시 적용될 기본값: 글 하나에 넣을 수 있는 링크 수 (기본 2). 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.notify_admin_on_post | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 게시글 등록 시 관리자에게 알림을 보낼지 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.notify_author | body | boolean | 아니오 | — | 게시판 생성 시 적용될 기본값: 댓글, 대댓글, 답변글, 관리자 처리가 생겼을 때 작성자에게 알림을 보낼지 여부. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.new_display_hours | body | integer | 아니오 | min 0, max 720 | 게시판 생성 시 적용될 기본값: 신규(NEW) 표시를 유지할 시간 (시간 단위, 최대 720). `0` 이면 NEW 배지를 붙이지 않습니다. 새 게시판의 초기값으로 들어갑니다 |
| basic_defaults.default_board_permissions | body | array | 아니오 | — | 게시판 생성 시 적용될 기본 권한 맵. 권한 키를 그대로 키로 쓰는 평면 구조(예: `{"posts.read": ["admin","user"], "manager": ["admin"]}`)라 하위 키는 개별 검증하지 않습니다 |
| basic_defaults.guest_author_fields | body | array | 아니오 | — | 게시판 생성 시 적용될 기본값: 비회원 작성자 항목별 사용·필수 맵 (`{항목 키: {post: {enabled, required}, comment: {enabled, required}}}`). 새 게시판의 비회원 작성자 항목 설정으로 복사되며 이미 만든 게시판은 바뀌지 않습니다 |
| basic_defaults.guest_author_field_rows | body | array | 아니오 | — | 설정 화면이 조회 응답으로 받은 비회원 작성자 항목 표의 행을 되돌려 보내는 화면용 값입니다. 배열인지만 검증하고 서버가 저장 전에 버립니다 |
| report_policy | body | array | 아니오 | — | 신고 정책 카테고리 값. 자동 숨김 임계치/대상, 일일 신고 한도, 거부 누적 제한, 관리자·작성자 신고 알림 설정을 저장합니다. |
| report_policy.auto_hide_threshold | body | integer | 아니오 | min 0, max 100 | 자동 숨김 신고 수 (이 횟수 이상 신고되면 자동 숨김 처리) |
| report_policy.auto_hide_target | body | string | 아니오 | `post`, `comment`, `both` | 자동 숨김 대상 (게시글 / 댓글 / 둘 다) |
| report_policy.daily_report_limit | body | integer | 아니오 | min 0, max 100 | 사용자별 일일 신고 한도 — 「하루」는 신고하는 회원의 시간대 기준 |
| report_policy.rejection_limit_count | body | integer | 아니오 | min 0, max 50 | 신고 기각 한도 (누적 기각 횟수 제한) |
| report_policy.rejection_limit_days | body | integer | 아니오 | min 1, max 365 | 신고 기각 한도 산정 기간(일) |
| report_policy.notify_admin_on_report | body | boolean | 아니오 | — | 신고 접수 시 관리자 알림 발송 여부 |
| report_policy.notify_admin_on_report_scope | body | string | 아니오 | `per_case`, `per_report` | 관리자 신고 알림 발송 단위 (신고 대상 건별 / 개별 신고마다) |
| report_policy.notify_author_on_report_action | body | boolean | 아니오 | — | 신고 처리 결과를 작성자에게 알릴지 여부 |
| report_permissions | body | array | 아니오 | — | 신고 관리 권한 역할. `view_roles`(조회 역할)와 `manage_roles`(관리 역할)의 역할 식별자 배열이며, 포함 시 설정 저장과 별개로 DB 권한 역할이 동기화됩니다. |
| report_permissions.view_roles | body | array | 아니오 | min 1 | 신고 조회 권한 역할 목록 (`report_permissions` 포함 시 필수, 최소 1개) |
| report_permissions.manage_roles | body | array | 아니오 | min 1 | 신고 처리 권한 역할 목록 (`report_permissions` 포함 시 필수, 최소 1개) |
| display | body | array | 아니오 | — | 표시 설정 카테고리 값. 날짜 표시 형식(date_display_format: standard/relative) 등을 저장합니다. |
| display.date_display_format | body | string | 아니오 | `standard`, `relative` | 날짜 표시 형식 (standard: 절대 표기 / relative: "3분 전" 형태의 상대 표기) |
| spam_security | body | array | 아니오 | — | 스팸·보안 카테고리 값. 글·댓글·신고 작성 쿨다운 시간(초)과 조회수 캐시 TTL을 저장합니다. |
| spam_security.post_cooldown_seconds | body | integer | 아니오 | min 0, max 3600 | 게시글 작성 쿨다운(초). 도배 방지를 위한 연속 작성 대기 시간 (0이면 제한 없음) |
| spam_security.comment_cooldown_seconds | body | integer | 아니오 | min 0, max 3600 | 댓글 작성 쿨다운(초) |
| spam_security.report_cooldown_seconds | body | integer | 아니오 | min 0, max 3600 | 신고 쿨다운(초) |
| spam_security.view_count_cache_ttl | body | integer | 아니오 | min 60, max 604800 | 조회수 캐시 유효시간(초). 동일 사용자의 중복 조회수 증가를 막는 기간 |
| spam_security.link_download_dedupe_minutes | body | integer | 아니오 | min 1, max 1440 | 링크 클릭·첨부 다운로드 중복 방지 시간(분). 같은 사람이 같은 링크나 첨부를 이 시간 안에 다시 눌러도 한 번만 셉니다 (기본 30, 조회수 기준과 별개) |
| seo | body | array | 아니오 | — | SEO 설정 카테고리 값. 게시판 목록/개별/글 상세 페이지의 메타 제목·설명 템플릿과 각 페이지 SEO 활성화 여부를 저장합니다. |
| seo.meta_boards_title | body | string | 아니오 | max 500 | 게시판 목록 페이지의 메타 제목 템플릿 (예: `{site_name}`) |
| seo.meta_boards_description | body | string | 아니오 | max 1000 | 게시판 목록 페이지의 메타 설명 템플릿 |
| seo.meta_board_title | body | string | 아니오 | max 500 | 개별 게시판 페이지의 메타 제목 템플릿 (예: `{board_name}`) |
| seo.meta_board_description | body | string | 아니오 | max 1000 | 개별 게시판 페이지의 메타 설명 템플릿 (예: `{board_description}`) |
| seo.meta_board_group_title | body | string | 아니오 | max 500 | 게시판 그룹 메인 페이지의 메타 제목 템플릿 (예: `{group_name}`) |
| seo.meta_board_group_description | body | string | 아니오 | max 1000 | 게시판 그룹 메인 페이지의 메타 설명 템플릿 (예: `{group_description}`) |
| seo.meta_post_title | body | string | 아니오 | max 500 | 게시글 상세 페이지의 메타 제목 템플릿 (예: `{board_name} - {post_title}`) |
| seo.meta_post_description | body | string | 아니오 | max 1000 | 게시글 상세 페이지의 메타 설명 템플릿 |
| seo.seo_boards | body | boolean | 아니오 | — | 게시판 목록 페이지의 SEO 페이지 생성 활성화 여부 |
| seo.seo_board | body | boolean | 아니오 | — | 개별 게시판 페이지의 SEO 페이지 생성 활성화 여부 |
| seo.seo_post_detail | body | boolean | 아니오 | — | 게시글 상세 페이지의 SEO 페이지 생성 활성화 여부 |
| attachment_settings | body | array | 아니오 | — | 첨부 정리 정책 카테고리 값. 삭제된 첨부의 물리 파일을 언제 파기할지 정합니다. |
| attachment_settings.purge_enabled | body | boolean | 아니오 | — | 삭제 첨부 영구 정리 활성화 여부. **기본 false** — 사용자 파일을 실제로 파기하므로 운영자가 직접 켜야 동작합니다. 예약 작업(`sirsoft-board:prune-attachments --scheduled`)이 이 값을 false 폴백으로 재확인합니다. |
| attachment_settings.purge_retention_days | body | integer | 아니오 | min 1, max 3650 | 삭제 첨부 보존기간(일, 기본 30). 게시글을 휴지통에서 복원하면 이 기간 안의 첨부는 함께 복원되므로, 휴지통 복원 가능 기간과 같게 유지해야 합니다. 하한·상한은 `config('sirsoft-board.limits')` 가 정하며 화면 입력도 같은 값을 읽습니다. |
| privacy_retention | body | array | 아니오 | — | 개인정보 보유기간 카테고리 값. 「개인정보 보유기간」 탭 저장이 `_tab=privacy_retention` 과 함께 보냅니다. 코어 보유기간 커맨드(`privacy:process-retention`)가 게시판 핸들러 두 개(`sirsoft-board.ip`·`sirsoft-board.guest`)를 통해 이 값을 읽어 실행합니다. |
| privacy_retention.enabled | body | boolean | 아니오 | — | 보유기간 자동 파기 사용 여부. **기본 false** — 되돌릴 수 없는 파기라 운영자가 직접 켜야 동작하고, 각 핸들러가 실행 시점에 이 값을 false 폴백으로 다시 읽습니다. |
| privacy_retention.ip_retention_days | body | integer | 아니오 | min 1, max 3650 | 작성 IP 보유기간(일, 기본 365). 회원 글을 포함한 모든 게시글·댓글(휴지통 포함)의 `ip_address` 를 작성 후 이 기간이 지나면 NULL 로 지웁니다. 판독부 바닥값도 1일입니다. |
| privacy_retention.guest_retention_days | body | integer | 아니오 | min 0, max 3650 | 비회원 작성자 정보 보유기간(일, 기본 0). 0 이면 비회원 축을 쓰지 않으며 `enabled` 가 켜져 있어도 그 축은 「꺼짐」으로 보고됩니다. |
| privacy_retention.guest_mode | body | string | 아니오 | `anonymize`, `delete` | 비회원 글 처리 방식(기본 `anonymize`). `anonymize` 는 작성자명만 고정 치환값(`***`)으로 바꿉니다. `delete` 는 게시판 삭제 경로로 지운 뒤(답글·댓글 연쇄 삭제, 알림 없음) 행에 남은 작성자명·비밀번호·IP·제목·본문을 파기하고 첨부는 파일째 즉시 지웁니다. 두 방식 모두 신고 로그 스냅샷의 사본도 함께 덮습니다. |

**요청 예시**

```http
PUT /api/modules/sirsoft-board/admin/settings HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "_tab": "basic_defaults",
    "notifications": [
        "예시값"
    ],
    "notifications.channels": [
        "예시값"
    ],
    "basic_defaults": [
        "예시값"
    ],
    "basic_defaults.type": "예시값",
    "basic_defaults.per_page": 1,
    "basic_defaults.per_page_mobile": 1,
    "basic_defaults.order_by": "created_at",
    "basic_defaults.order_direction": "ASC",
    "basic_defaults.secret_mode": "disabled",
    "basic_defaults.use_comment": true,
    "basic_defaults.use_reply": true,
    "basic_defaults.max_reply_depth": 1,
    "basic_defaults.reply_delete_policy": "cascade",
    "basic_defaults.secret_reply_visibility": "thread_path",
    "basic_defaults.max_comment_depth": 1,
    "basic_defaults.comment_order": "ASC",
    "basic_defaults.show_view_count": true,
    "basic_defaults.use_report": true,
    "basic_defaults.min_title_length": 1,
    "basic_defaults.max_title_length": 1,
    "basic_defaults.min_content_length": 1,
    "basic_defaults.max_content_length": 1,
    "basic_defaults.min_comment_length": 1,
    "basic_defaults.max_comment_length": 1,
    "basic_defaults.use_file_upload": true,
    "basic_defaults.max_file_size": 1,
    "basic_defaults.max_file_count": 1,
    "basic_defaults.blocked_keywords": [
        "예시값"
    ],
    "basic_defaults.allowed_extensions": [
        "예시값"
    ],
    "basic_defaults.notify_admin_on_post": true,
    "basic_defaults.notify_author": true,
    "basic_defaults.new_display_hours": 1,
    "basic_defaults.default_board_permissions": [
        "예시값"
    ],
    "report_policy": [
        "예시값"
    ],
    "report_policy.auto_hide_threshold": 1,
    "report_policy.auto_hide_target": "post",
    "report_policy.daily_report_limit": 1,
    "report_policy.rejection_limit_count": 1,
    "report_policy.rejection_limit_days": 1,
    "report_policy.notify_admin_on_report": true,
    "report_policy.notify_admin_on_report_scope": "per_case",
    "report_policy.notify_author_on_report_action": true,
    "report_permissions": [
        "예시값"
    ],
    "report_permissions.view_roles": [
        "예시값"
    ],
    "report_permissions.manage_roles": [
        "예시값"
    ],
    "display": [
        "예시값"
    ],
    "display.date_display_format": "standard",
    "spam_security": [
        "예시값"
    ],
    "spam_security.post_cooldown_seconds": 1,
    "spam_security.comment_cooldown_seconds": 1,
    "spam_security.report_cooldown_seconds": 1,
    "spam_security.view_count_cache_ttl": 1,
    "seo": [
        "예시값"
    ],
    "seo.meta_boards_title": "예시 제목",
    "seo.meta_boards_description": "예시 내용입니다.",
    "seo.meta_board_title": "예시 제목",
    "seo.meta_board_description": "예시 내용입니다.",
    "seo.meta_post_title": "예시 제목",
    "seo.meta_post_description": "예시 내용입니다.",
    "seo.seo_boards": true,
    "seo.seo_board": true,
    "seo.seo_post_detail": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| basic_defaults | object | `{"type":"basic","per_page":20,"per_page_mobile":15,"order…` | 저장 후 갱신된 기본 설정 카테고리. 게시판 타입, 페이지당 글 수(PC/모바일), 정렬 기준/방향, 댓글·답글 사용 여부와 깊이, 답글 삭제 방식(reply_delete_policy: block/cascade), 비밀 답변 열람 범위(secret_reply_visibility: thread_path/descendants_only/per_post, 기본 thread_path), 제목·내용·댓글 길이 제한, 파일 업로드 허용/용량/개수/확장자, 새 글 표시 시간, 게시판 기본 권한(default_board_permissions) 등을 포함합니다. |
| report_policy | object | `{"auto_hide_threshold":5,"auto_hide_target":"both","daily…` | 저장 후 갱신된 신고 정책 카테고리. 자동 숨김 임계치(auto_hide_threshold)와 대상(auto_hide_target: post/comment/both), 사용자별 일일 신고 한도, 신고 거부 누적 제한(횟수/기간), 관리자·작성자 신고 알림 발송 여부를 포함합니다(발송 수단은 알림 템플릿이 정한다). |
| spam_security | object | `{"post_cooldown_seconds":0,"comment_cooldown_seconds":0,"…` | 저장 후 갱신된 스팸·보안 카테고리. 글·댓글·신고 작성 사이의 도배 방지 쿨다운 시간(초)과 조회수 캐시 TTL을 포함합니다. |
| display | object | `{"date_display_format":"standard"}` | 저장 후 갱신된 표시 설정 카테고리. 날짜 표시 형식(date_display_format: standard 절대 표기 / relative 상대 표기)을 포함합니다. |
| seo | object | `{"meta_boards_title":"{site_name}","meta_boards_descripti…` | 저장 후 갱신된 SEO 메타 태그 설정 카테고리. 게시판 목록/개별 게시판/글 상세 페이지의 메타 제목·설명 템플릿과 각 페이지의 SEO 생성 활성화 여부(seo_boards, seo_board, seo_post_detail)를 포함합니다. |
| notifications | object | `{"channels":[{"id":"mail","is_active":true,"sort_order":0…` | 저장 후 갱신된 알림 채널 설정 카테고리. 각 채널(mail, database 등)의 식별자, 활성화 여부(is_active), 정렬 순서(sort_order)를 담은 channels 배열을 포함합니다. |
| attachment_settings | object | `{"purge_enabled":false,"purge_retention_days":30}` | 저장 후 갱신된 첨부 정리 정책 카테고리. 삭제 첨부 영구 정리 사용 여부(`purge_enabled`, 기본 false)와 삭제 첨부 보존기간(`purge_retention_days`, 일, 기본 30) |
| privacy_retention | object | `{"enabled":false,"ip_retention_days":365,"guest_retention…` | 저장 후 갱신된 개인정보 보유기간 카테고리. 자동 파기 사용 여부(`enabled`, 기본 false), 작성 IP 보유기간(`ip_retention_days`, 일, 기본 365), 비회원 작성자 정보 보유기간(`guest_retention_days`, 일, 기본 0), 비회원 글 처리 방식(`guest_mode`, 기본 `anonymize`) |
| report_permissions | object | `{"view_roles":[],"manage_roles":[]}` | 저장 후 동기화된 신고 관리 권한 역할. 신고 내역을 조회할 수 있는 역할(view_roles)과 신고를 처리·관리할 수 있는 역할(manage_roles)의 식별자 배열이며, 요청에 포함된 경우 DB 권한 역할로 동기화되어 반환됩니다. |

**응답 예시**

```http
HTTP/1.1 200
```

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.save_success",
    "data": {
        "basic_defaults": {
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
            "secret_reply_visibility": "thread_path",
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
            "notify_admin_on_post": true,
            "notify_author": true,
            "new_display_hours": 24,
            "blocked_keywords": [
                "시발",
                "씨발",
                "ㅅㅂ",
                "ㅆㅂ",
                "좆",
                "ㅈㄴ",
                "존나",
                "씹",
                "지랄",
                "ㅈㄹ",
                "개새끼",
                "새끼",
                "ㅅㄲ",
                "개자식",
                "병신",
                "ㅂㅅ",
                "미친놈",
                "미친년",
                "느금마",
                "니애미",
                "느금",
                "엠창",
                "엠뒤",
                "빡대가리",
                "개같은",
                "개년",
                "개놈",
                "개돼지",
                "개씹",
                "개쓰레기",
                "닥쳐",
                "꺼져",
                "죽어",
                "자살해",
                "뒤져",
                "저능아",
                "정신병자",
                "썅",
                "쌍놈",
                "쌍년",
                "쉬발",
                "쒸발",
                "시팔",
                "씨팔",
                "한남",
                "한녀",
                "김치녀",
                "된장녀",
                "맘충",
                "틀딱",
                "느개비",
                "장애인놈",
                "병신새끼",
                "흑형",
                "짱깨",
                "쪽바리",
                "왜놈",
                "튀기",
                "똥남아",
                "야동",
                "포르노",
                "섹스",
                "야사",
                "음란",
                "성인사이트",
                "조건만남",
                "원나잇",
                "섹파",
                "오피",
                "키스방",
                "매춘",
                "성매매",
                "몸파는"
            ],
            "default_board_permissions": {
                "admin.posts.read": [
                    "admin"
                ],
                "admin.posts.write": [
                    "admin"
                ],
                "admin.posts.read-secret": [
                    "admin"
                ],
                "admin.comments.read": [
                    "admin"
                ],
                "admin.comments.write": [
                    "admin"
                ],
                "admin.attachments.upload": [
                    "admin"
                ],
                "admin.attachments.download": [
                    "admin"
                ],
                "admin.manage": [
                    "admin"
                ],
                "posts.read": [
                    "admin",
                    "user",
                    "guest"
                ],
                "posts.write": [
                    "admin",
                    "user"
                ],
                "posts.read-secret": [
                    "admin"
                ],
                "comments.read": [
                    "admin",
                    "user",
                    "guest"
                ],
                "comments.write": [
                    "admin",
                    "user"
                ],
                "attachments.upload": [
                    "admin",
                    "user"
                ],
                "attachments.download": [
                    "admin",
                    "user",
                    "guest"
                ],
                "manager": [
                    "admin"
                ]
            }
        },
        "report_policy": {
            "auto_hide_threshold": 5,
            "auto_hide_target": "both",
            "daily_report_limit": 10,
            "rejection_limit_count": 5,
            "rejection_limit_days": 30,
            "notify_admin_on_report": true,
            "notify_admin_on_report_scope": "per_case",
            "notify_author_on_report_action": true
        },
        "spam_security": {
            "post_cooldown_seconds": 0,
            "comment_cooldown_seconds": 0,
            "report_cooldown_seconds": 60,
            "view_count_cache_ttl": 86400
        },
        "display": {
            "date_display_format": "standard"
        },
        "seo": {
            "meta_boards_title": "{site_name}",
            "meta_boards_description": "",
            "meta_board_title": "{board_name}",
            "meta_board_description": "{board_description}",
            "meta_board_group_title": "{group_name}",
            "meta_board_group_description": "{group_description}",
            "meta_post_title": "{board_name} - {post_title}",
            "meta_post_description": "",
            "seo_boards": true,
            "seo_board": true,
            "seo_post_detail": true
        },
        "notifications": {
            "channels": [
                {
                    "id": "mail",
                    "is_active": true,
                    "sort_order": 0
                },
                {
                    "id": "database",
                    "is_active": true,
                    "sort_order": 1
                }
            ]
        },
        "report_permissions": {
            "view_roles": [],
            "manage_roles": []
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.settings.update`)이 없는 경우 |
| 403 | Forbidden | 권한 부여 상한 위반 (`본인이 보유하지 않았거나 더 넓은 범위의 권한은 부여할 수 없습니다.`) — `report_permissions` 로 역할이 바뀌는 신고 관리 권한(`sirsoft-board.reports.view`·`reports.manage`)을 요청자가 전체 범위로 갖지 않았거나, `basic_defaults.default_board_permissions` 에서 역할이 바뀌는 권한 키를 요청자가 기존 모든 게시판에서 전체 범위로 갖지 않은 경우(게시판이 하나도 없으면 최고관리자만 변경 가능). 설정 파일을 쓰기 전에 거부하므로 다른 설정도 저장되지 않는다 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지) |

<!-- @generated:end -->

**설명** 게시판 모듈의 환경설정을 저장합니다. `auth:sanctum` 인증과 `sirsoft-board.settings.update` 권한이 필요합니다. `_tab`으로 지정한 탭 단위로 검증된 설정을 저장하며, `report_permissions`가 포함된 경우 신고 권한 역할도 함께 동기화합니다. 저장 성공 시 갱신된 전체 설정과 신고 권한 역할을 반환합니다.

카테고리 안에서 **보내지 않은 boolean 키는 `false` 로 저장**됩니다 — 관리자 화면이 탭의 폼 전체를 보내는 것을 전제로, 꺼진 스위치를 빠진 키로 받아도 끄기 위해서입니다. API 로 일부 값만 바꿀 때도 `GET` 으로 받은 해당 카테고리 전체에 바꿀 키만 덮어 보냅니다. `basic_defaults` 에 `default_board_permissions` 만 담아 보내면 `use_comment`·`use_reply` 같은 기본값 스위치가 모두 꺼집니다.

저장이 성공하면 코어 모듈 설정 저장 훅(`core.module_settings.after_save`)이 `('sirsoft-board', 저장한 카테고리 배열, true)` 페이로드로 발화합니다. 이 훅을 구독하는 리스너가 게시판 SEO 미리 생성 캐시를 무효화하고 설정 변경을 활동 로그에 남기므로, 확장도 같은 훅으로 저장 완료 시점에 개입할 수 있습니다. 검증 실패(422)나 저장 실패 시에는 발화하지 않습니다.


### POST /api/modules/sirsoft-board/admin/settings/bulk-apply
<!-- @generated:start:api.modules.sirsoft-board.admin.settings.bulk-apply -->
- **라우트명**: `api.modules.sirsoft-board.admin.settings.bulk-apply`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardSettingsController@bulkApply`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.settings.update|sirsoft-board.boards.update` (둘 다 필요)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| fields | body | array | 예 | min 1 | 대상 게시판에 일괄 적용할 필드 목록(최소 1개). boards 테이블 컬럼(type, per_page, use_comment, allowed_extensions 등)이나 권한 필드(default_board_permissions, manager), 점(.)을 포함한 개별 권한 키(예: `posts.read`)를 허용합니다. |
| apply_all | body | boolean | 예 | — | 전체 게시판 적용 여부. true면 모든 게시판에 적용하고, false면 `board_ids`로 지정한 게시판에만 적용합니다(false 시 board_ids 필수). |
| board_ids | body | array | 아니오 | — | board 식별자 배열 |
| override_values | body | array | 아니오 | — | 환경설정 기본값 대신 사용할 재정의 값 맵. 지정한 필드에 대해 기본값이 아닌 임의의 값으로 일괄 적용할 때 사용합니다. 각 키는 게시판 생성/수정과 동일한 제한값으로 검증됩니다 (범위 밖 값은 422). |
| override_values.per_page | body | integer | 아니오 | min 5, max 100 | 페이지당 항목 수 |
| override_values.per_page_mobile | body | integer | 아니오 | min 5, max 100 | 일괄 적용할 재정의 값: 모바일 화면에서 페이지당 표시할 게시글 수. `fields` 에 `per_page_mobile` 를 포함해 함께 사용합니다 |
| override_values.max_reply_depth | body | integer | 아니오 | min 1, max 10 | 일괄 적용할 재정의 값: 답변글 최대 중첩 깊이. `fields` 에 `max_reply_depth` 를 포함해 함께 사용합니다 |
| override_values.reply_delete_policy | body | string | 아니오 | `block`, `cascade` | 답글 삭제 정책을 일괄 적용할 때의 재정의 값 (block 답글이 살아 있으면 원글 삭제 차단 / cascade 원글 삭제 시 답글도 함께 소프트 삭제). `fields` 에 `reply_delete_policy` 를 포함해 함께 사용하며, 허용값 밖이면 422 |
| override_values.secret_reply_visibility | body | string | 아니오 | `thread_path`, `descendants_only`, `per_post` | 비밀 답변 열람 범위를 일괄 적용할 때의 재정의 값. `fields` 에 `secret_reply_visibility` 를 포함해 함께 사용하며, 허용값 밖이면 422 (1.2.1+) |
| override_values.new_secret_visibility | body | string | 아니오 | — | 일괄 적용할 재정의 값: 새글 모음에서 비밀글 표시 방식 (`title` 제목 보이기 — 자물쇠·제목만 보이고 본문 미리보기는 가림 / `hidden` 목록에서 제외 — 작성자 본인에게도 행을 뺌). `fields` 에 `new_secret_visibility` 를 포함해 함께 사용합니다 |
| override_values.use_rss | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 게시판 RSS 피드 사용 여부. 비회원이 읽을 수 없는 게시판은 켜도 피드가 열리지 않습니다. `fields` 에 `use_rss` 를 포함해 함께 사용합니다 |
| override_values.rss_include_content | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: RSS 항목에 본문을 실을지 여부 (끄면 제목과 링크만). `fields` 에 `rss_include_content` 를 포함해 함께 사용합니다 |
| override_values.rss_item_count | body | integer | 아니오 | min 1, max 100 | 일괄 적용할 재정의 값: 게시판 RSS 피드에 싣는 항목 수 (1~100, 기본 30). `fields` 에 `rss_item_count` 를 포함해 함께 사용합니다 |
| override_values.rss_content_length | body | integer | 아니오 | min 0, max 5000 | 일괄 적용할 재정의 값: RSS 항목에 싣는 본문 길이(글자 수). 0 이면 전문 (기본 1000). `fields` 에 `rss_content_length` 를 포함해 함께 사용합니다 |
| override_values.max_comment_depth | body | integer | 아니오 | min 0, max 10 | 일괄 적용할 재정의 값: 대댓글 최대 중첩 깊이. `fields` 에 `max_comment_depth` 를 포함해 함께 사용합니다 |
| override_values.min_title_length | body | integer | 아니오 | min 0, max 200 | 일괄 적용할 재정의 값: 게시글 제목 최소 글자 수. `fields` 에 `min_title_length` 를 포함해 함께 사용합니다 |
| override_values.max_title_length | body | integer | 아니오 | min 1, max 1000 | 일괄 적용할 재정의 값: 게시글 제목 최대 글자 수. `fields` 에 `max_title_length` 를 포함해 함께 사용합니다 |
| override_values.min_content_length | body | integer | 아니오 | min 0, max 10000 | 일괄 적용할 재정의 값: 게시글 본문 최소 글자 수. `fields` 에 `min_content_length` 를 포함해 함께 사용합니다 |
| override_values.max_content_length | body | integer | 아니오 | min 1, max 100000 | 일괄 적용할 재정의 값: 게시글 본문 최대 글자 수. `fields` 에 `max_content_length` 를 포함해 함께 사용합니다 |
| override_values.min_comment_length | body | integer | 아니오 | min 0, max 1000 | 일괄 적용할 재정의 값: 댓글 최소 글자 수. `fields` 에 `min_comment_length` 를 포함해 함께 사용합니다 |
| override_values.max_comment_length | body | integer | 아니오 | min 1, max 10000 | 일괄 적용할 재정의 값: 댓글 최대 글자 수. `fields` 에 `max_comment_length` 를 포함해 함께 사용합니다 |
| override_values.max_file_size | body | integer | 아니오 | min 1, max 200 | 업로드 허용 최대 파일 크기 |
| override_values.max_file_count | body | integer | 아니오 | min 1, max 20 | 업로드 허용 최대 파일 개수 |
| override_values.new_display_hours | body | integer | 아니오 | min 0, max 720 | 일괄 적용할 재정의 값: 신규(NEW) 표시를 유지할 시간 (시간 단위, 최대 720). `0` 이면 NEW 배지를 붙이지 않습니다. `fields` 에 `new_display_hours` 를 포함해 함께 사용합니다 |
| override_values.link_count | body | integer | 아니오 | min 1, max 5 | 일괄 적용할 재정의 값: 글 하나에 넣을 수 있는 링크 수 (기본 2). `fields` 에 `link_count` 를 포함해 함께 사용합니다 |
| override_values.use_link | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 글쓰기에 링크 입력 칸을 둘지 여부. 꺼도 `link_count` 값은 저장되어 다시 켤 때 그대로 쓰입니다. `fields` 에 `use_link` 를 포함해 함께 사용합니다 |
| override_values.show_download_count | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 글 보기에 첨부 파일 다운로드 횟수를 표시할지 여부. `fields` 에 `show_download_count` 를 포함해 함께 사용합니다 |
| override_values.use_file_description | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 첨부 파일마다 설명을 입력할 수 있게 할지 여부. `fields` 에 `use_file_description` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy | body | array | 아니오 | — | 일괄 적용할 재정의 값: 본문 미디어(이미지·동영상·오디오) 정책. 비우거나 `use_custom` 이 꺼져 있으면 null 로 저장되어 그 게시판의 첨부 정책을 따릅니다. `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.use_custom | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 「직접 정하기」 스위치. 꺼져 있으면 정책 값 전체가 null(첨부 정책을 따름)로 저장됩니다. `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.max_per_document | body | integer | 아니오 | min 1, max 200 | 일괄 적용할 재정의 값: 글 한 편 본문에 넣을 수 있는 미디어 최대 개수 (첨부 개수와 따로 셈, 기본 30). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.image | body | array | 아니오 | — | 일괄 적용할 재정의 값: 이미지 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}`. `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.image.enabled | body | boolean | 아니오 | — | 사용 여부 |
| override_values.content_media_policy.image.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 일괄 적용할 재정의 값: 이미지 파일 하나의 최대 크기 (MB, 1~2048). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.image.extensions | body | array | 아니오 | — | 일괄 적용할 재정의 값: 이미지 업로드 허용 확장자 목록 (코어가 정한 이미지 후보 확장자 안에서만 허용). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.video | body | array | 아니오 | — | 일괄 적용할 재정의 값: 동영상 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}`. `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.video.enabled | body | boolean | 아니오 | — | 사용 여부 |
| override_values.content_media_policy.video.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 일괄 적용할 재정의 값: 동영상 파일 하나의 최대 크기 (MB, 1~2048). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.video.extensions | body | array | 아니오 | — | 일괄 적용할 재정의 값: 동영상 업로드 허용 확장자 목록 (코어가 정한 동영상 후보 확장자 안에서만 허용). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.audio | body | array | 아니오 | — | 일괄 적용할 재정의 값: 오디오 종류 본문 미디어 정책 `{enabled, max_size_mb, extensions}`. `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.audio.enabled | body | boolean | 아니오 | — | 사용 여부 |
| override_values.content_media_policy.audio.max_size_mb | body | integer | 아니오 | min 1, max 2048 | 일괄 적용할 재정의 값: 오디오 파일 하나의 최대 크기 (MB, 1~2048). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.content_media_policy.audio.extensions | body | array | 아니오 | — | 일괄 적용할 재정의 값: 오디오 업로드 허용 확장자 목록 (코어가 정한 오디오 후보 확장자 안에서만 허용). `fields` 에 `content_media_policy` 를 포함해 함께 사용합니다 |
| override_values.comment_lock_modify_count | body | integer | 아니오 | min 0, max 1000 | 일괄 적용할 재정의 값: 댓글이 이 수 이상 달린 글은 작성자가 수정할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다. `fields` 에 `comment_lock_modify_count` 를 포함해 함께 사용합니다 |
| override_values.comment_lock_delete_count | body | integer | 아니오 | min 0, max 1000 | 일괄 적용할 재정의 값: 댓글이 이 수 이상 달린 글은 작성자가 삭제할 수 없게 잠급니다. 0 은 제한 없음, 관리 권한자는 제한을 받지 않습니다. `fields` 에 `comment_lock_delete_count` 를 포함해 함께 사용합니다 |
| override_values.reply_order | body | string | 아니오 | — | 일괄 적용할 재정의 값: 같은 원글에 달린 형제 답변글의 순서 (`oldest` 오래된 답변 먼저 — 기본 / `newest` 최근 답변이 원글 바로 아래). `fields` 에 `reply_order` 를 포함해 함께 사용합니다 |
| override_values.use_list_view | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 글 보기 아래에 같은 게시판 목록을 한 쪽 건수만큼 표시할지 여부. `fields` 에 `use_list_view` 를 포함해 함께 사용합니다 |
| override_values.use_signature | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 회원 글 본문 아래에 작성자 서명을 표시할지 여부 (회원 항목에서 서명을 끈 사이트에서는 표시되지 않음). `fields` 에 `use_signature` 를 포함해 함께 사용합니다 |
| override_values.use_ip_view | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 글쓴이 IP 를 일반 사용자에게도 가려서 표시할지 여부. 끄면 관리 권한자에게만 보입니다. `fields` 에 `use_ip_view` 를 포함해 함께 사용합니다 |
| override_values.ip_view_mask_octets | body | integer | 아니오 | min 1, max 3 | 일괄 적용할 재정의 값: 일반 사용자에게 보일 IP 에서 뒤부터 가릴 자리 수 (1~3, 기본 2 — 예: `203.0.*.*`). `fields` 에 `ip_view_mask_octets` 를 포함해 함께 사용합니다 |
| override_values.ip_view_targets | body | array | 아니오 | — | 일괄 적용할 재정의 값: IP 를 보여 줄 자리 목록 (`post` 글 / `reply` 답변글 / `comment` 댓글, 중복 불가). null 이면 셋 다 켠 것으로 봅니다. `fields` 에 `ip_view_targets` 를 포함해 함께 사용합니다 |
| override_values.use_search | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 사이트 통합검색 대상에 포함할지 여부 (기본 true). 끄면 통합검색 결과와 게시판 선택 목록에서 빠지며 게시판 안 검색은 그대로 동작합니다. `fields` 에 `use_search` 를 포함해 함께 사용합니다 |
| override_values.show_relocation_history | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 옮겨지거나 복사된 글의 글 보기에 이동·복사 기록(어디서·언제·누가)을 방문자에게도 표시할지 여부. 꺼도 게시판 관리 권한자에게는 보입니다. `fields` 에 `show_relocation_history` 를 포함해 함께 사용합니다 |
| override_values.allow_post_template_choice | body | boolean | 아니오 | — | 일괄 적용할 재정의 값: 회원 글쓰기에서 글 양식을 고를 수 있게 할지 여부. 꺼도 기본 양식은 적용되며 운영자는 항상 고를 수 있습니다. `fields` 에 `allow_post_template_choice` 를 포함해 함께 사용합니다 |
| override_values.content_tail | body | array | 아니오 | — | 일괄 적용할 재정의 값: 게시판 하단 내용 (다국어 객체, 로캘별 500자 이하). 목록 맨 아래(쪽 번호 밑)에 표시되며 줄바꿈만 반영됩니다. `fields` 에 `content_tail` 를 포함해 함께 사용합니다 |

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/settings/bulk-apply HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "fields": [
        "예시값"
    ],
    "apply_all": true,
    "board_ids": [
        "예시값"
    ],
    "override_values": [
        "예시값"
    ]
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드. 성공(전체 적용 완료) 시와 중단(전체 롤백) 시의 필드 구성이 다릅니다 — 두 경우 모두 HTTP 200 입니다._

성공 시 (`rolled_back: false`)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| updated_count | integer | `3` | 실제로 설정이 적용된 게시판 수 (`BoardService::bulkApplySettings()` 반환값) |
| rolled_back | boolean | `false` | 롤백 발생 여부. 성공 시 항상 `false` |

중단·롤백 시 (`rolled_back: true`, `BulkApplyAbortedException`)

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| rolled_back | boolean | `true` | 적용 도중 실패해 전체 변경이 롤백되었음을 나타냅니다 |
| board | object\|null | `{"board_id":12,"slug":"notice","name":"공지사항"}` | 실패한 게시판 정보(`board_id`, `slug`, `name`). 컬럼 일괄 업데이트(단일 쿼리) 실패 시 게시판 특정이 불가하므로 `null` |
| board.board_id | integer | `12` | 실패한 게시판 ID |
| board.slug | string | `notice` | 실패한 게시판 슬러그 |
| board.name | string | `공지사항` | 실패한 게시판의 현재 로케일 이름 |
| failed_at | integer\|null | `2` | 실패 순번(1-base). 컬럼 업데이트 실패 시 `null` |
| total | integer | `5` | 일괄 적용 대상 게시판 총 수 |

**응답 예시**

성공 시

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.bulk_apply_success",
    "data": {
        "updated_count": 3,
        "rolled_back": false
    }
}
```

중단·롤백 시 (HTTP 200)

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.bulk_apply_aborted",
    "data": {
        "rolled_back": true,
        "board": {
            "board_id": 12,
            "slug": "notice",
            "name": "공지사항"
        },
        "failed_at": 2,
        "total": 5
    }
}
```

> `message` 는 컨트롤러가 넘기는 다국어 키(`sirsoft-board::messages.settings.*`)이며, 현재 모듈 `lang/ko/messages.php` 에 `settings` 그룹이 정의되어 있지 않아 키 문자열이 그대로 노출됩니다(다른 엔드포인트 실측 응답과 동일).

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.settings.update`, `sirsoft-board.boards.update`) 중 하나라도 없는 경우 |
| 403 | Forbidden | 권한 부여 상한 위반 (`본인이 보유하지 않았거나 더 넓은 범위의 권한은 부여할 수 없습니다.`) — 적용할 기본 권한이 대상 게시판의 역할 매핑을 바꾸는데 요청자가 그 게시판 권한을 전체 범위로 갖지 않은 경우. 전체 변경이 되돌려지며 `rolled_back` 200 응답이 아니라 403 으로 끝난다 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지). `fields` 누락/빈 배열, 허용되지 않은 필드명, `apply_all=false` 인데 `board_ids` 미지정, 존재하지 않는 `board_ids` 항목 등 |
| 500 | Internal Server Error | 일괄 적용 처리 중 롤백 예외 외의 오류가 발생한 경우 (`messages.settings.bulk_apply_failed`) |

<!-- @generated:end -->

**설명** 환경설정의 기본값을 기존 게시판들에 일괄 적용합니다. `auth:sanctum` 인증과 `sirsoft-board.settings.update` 권한이 필요합니다. `fields`(적용할 필드, 최소 1개)와 `apply_all`(전체 적용 여부)을 받으며, `apply_all`이 false이면 `board_ids`로 대상을 지정하고 `override_values`로 값을 재정의할 수 있습니다. 적용 도중 실패하면 전체가 롤백되며, 이 경우에도 HTTP 200으로 `rolled_back: true`와 실패 지점 정보를 반환하여 프론트에서 안내 처리합니다. 7.1.0 부터 기존 게시판 설정을 덮어쓰는 작업이라 게시판 수정 권한(`sirsoft-board.boards.update`)도 함께 요구합니다.


### GET /api/modules/sirsoft-board/admin/settings/privacy-retention-preview
<!-- @generated:start:api.modules.sirsoft-board.admin.settings.privacy-retention-preview -->
- **라우트명**: `api.modules.sirsoft-board.admin.settings.privacy-retention-preview`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardSettingsController@privacyRetentionPreview`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.settings.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/settings/privacy-retention-preview HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| ip | integer | `128` | 작성 IP 축의 처리 대상 건수(게시글 + 댓글, 휴지통 포함). **꺼져 있어도 센다** |
| guest | integer | `12` | 비회원 작성자 정보 축의 처리 대상 건수(게시글 + 댓글). 꺼져 있어도 세며, 비회원 보유기간이 0(미적용)이면 `0` |
| ip_enabled | boolean | `false` | 작성 IP 축이 켜져 있는지 |
| guest_enabled | boolean | `false` | 비회원 축이 켜져 있는지(기능 켜짐 + 보유기간 1일 이상) |
| guest_mode | string | `anonymize` | 저장된 비회원 글 처리 방식(`anonymize`/`delete`). 알 수 없는 값은 `anonymize` 로 떨어집니다 |
| can_view_targets | boolean | `true` | 요청 관리자가 「더보기」 명단을 볼 권한(`sirsoft-board.settings.read` + `sirsoft-board.boards.read`)이 있는지. 명단은 코어 `GET /api/admin/privacy/retention-targets/sirsoft-board.ip`·`sirsoft-board.guest` |

**응답 예시**

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.fetch_success",
    "data": {
        "ip": 128,
        "guest": 12,
        "ip_enabled": false,
        "guest_enabled": false,
        "guest_mode": "anonymize",
        "can_view_targets": true
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.settings.read`)이 없는 경우 |
| 500 | Internal Server Error | 건수 조회 중 오류가 발생한 경우 (`messages.settings.fetch_failed`) |

<!-- @generated:end -->

**설명** 개인정보 보유기간 처리 대상 건수를 미리 조회합니다. 「개인정보 보유기간」 탭 대상 행의 건수 뱃지가 쓰는 값이며, 코어 보유기간 커맨드의 `--dry-run` 과 **같은 조건식**(각 핸들러의 `preview()`)을 지나므로 화면 숫자와 실제 처리 건수가 같습니다. **저장된 설정 기준**이라 화면에서 값을 바꾼 뒤 저장하기 전에는 이전 설정의 건수입니다. **꺼진 축도 건수를 셉니다** — 켜기 전에 규모를 확인하는 자리입니다. 「꺼짐」과 「대상 0건」은 `ip_enabled`·`guest_enabled` 로 구분합니다. 명단은 코어의 공통 대상 목록 API 가 두 핸들러(`sirsoft-board.ip`·`sirsoft-board.guest`)를 식별자로 찾아 내려주며, 게시판 관리 읽기 권한이 없으면 403 입니다.


### POST /api/modules/sirsoft-board/admin/settings/clear-cache
<!-- @generated:start:api.modules.sirsoft-board.admin.settings.clear-cache -->
- **라우트명**: `api.modules.sirsoft-board.admin.settings.clear-cache`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardSettingsController@clearCache`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.settings.update`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
POST /api/modules/sirsoft-board/admin/settings/clear-cache HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| cleared | boolean | `true` | 캐시 초기화 수행 여부. 성공 시 항상 `true` (ModuleSettings 캐시 + 게시판 캐시 전체 초기화) |

**응답 예시**

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.clear_cache_success",
    "data": {
        "cleared": true
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.settings.update`)이 없는 경우 |
| 500 | Internal Server Error | 캐시 초기화 중 오류가 발생한 경우 (`messages.settings.clear_cache_error`) |

<!-- @generated:end -->

**설명** 게시판 모듈 설정 캐시를 초기화합니다. `auth:sanctum` 인증과 `sirsoft-board.settings.update` 권한이 필요합니다. ModuleSettings 캐시와 게시판 캐시를 모두 초기화하며, 응답으로 `cleared: true`를 반환합니다.


### GET /api/modules/sirsoft-board/admin/settings/{category}
<!-- @generated:start:api.modules.sirsoft-board.admin.settings.show -->
- **라우트명**: `api.modules.sirsoft-board.admin.settings.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardSettingsController@show`
- **인증/권한**: `auth:sanctum` + `permission:sirsoft-board.settings.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| category | path | string | 예 | — | 분류 필터 (해당 분류의 항목만 조회) |

**요청 예시**

```http
GET /api/modules/sirsoft-board/admin/settings/{category} HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| category | string | `spam_security` | 요청 경로에서 전달된 카테고리명 (그대로 반환) |
| settings | object | `{"post_cooldown_seconds":0,"comment_cooldown_seconds":0,"report_cooldown_seconds":60,"view_count_cache_ttl":86400}` | 해당 카테고리의 설정값 맵 (기본값 + 저장값 병합 결과). 정의되지 않은 카테고리명이면 빈 객체 `{}` |
| abilities | object | `{"can_update":true}` | 현재 사용자가 이 리소스에 수행 가능한 작업 불리언 맵 (`can_update` — `sirsoft-board.settings.update` 권한 보유 여부) |

**응답 예시**

```json
{
    "success": true,
    "message": "sirsoft-board::messages.settings.fetch_success",
    "data": {
        "category": "spam_security",
        "settings": {
            "post_cooldown_seconds": 0,
            "comment_cooldown_seconds": 0,
            "report_cooldown_seconds": 60,
            "view_count_cache_ttl": 86400
        },
        "abilities": {
            "can_update": true
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`sirsoft-board.settings.read`)이 없는 경우 |
| 404 | Not Found | path 파라미터에 해당하는 리소스가 없는 경우 |
| 500 | Internal Server Error | 설정 조회 중 오류가 발생한 경우 (`messages.settings.fetch_failed`) |

<!-- @generated:end -->

**설명** 특정 카테고리의 설정만 조회합니다. `auth:sanctum` 인증과 `sirsoft-board.settings.read` 권한이 필요합니다. 경로의 `category`에 해당하는 설정만 반환하며, 응답에는 카테고리명(category), 설정값(settings), 현재 사용자의 수정 가능 여부(abilities)가 포함됩니다.


