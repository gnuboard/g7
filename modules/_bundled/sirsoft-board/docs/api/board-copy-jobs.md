# Board Copy Jobs API 레퍼런스

> **소유**: module `sirsoft-board` · 글 포함 게시판 복사(1.3.4)의 진행 작업 목록과 실패 띠 닫기. 사람이 작성한 문서입니다
> (작업 ID 자리는 실측 도구가 채우지 못한다 — `api:docgen --check` 의 `unresolved-path-param`).

---

## TL;DR (5초 요약)

```text
1. 글 포함 복사(POST admin/boards, copy_mode=with_posts)가 만든 큐 작업의 진척을 관리자 게시판 목록이 읽는다
2. 목록은 본인이 시작했거나 원본(없으면 복사본) 게시판을 boards.read 범위로 볼 수 있는 작업만 싣는다
3. 화면은 has_active 동안 5초마다 다시 부르고, 30분 넘게 진척이 없는 작업은 조회 때 stalled 실패로 정리한다(차례를 기다리는 작업은 다른 복사가 진행하는 동안 정리하지 않는다)
4. 실패 띠 닫기는 실패한 작업만 받는다(그 밖은 404 copy_job_not_found)
```

---

### GET /api/modules/sirsoft-board/admin/board-copy-jobs

- **라우트명**: `api.modules.sirsoft-board.admin.board-copy-jobs.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardCopyController@index`
- **인증/권한**: `auth:sanctum` · `sirsoft-board.boards.read`

**요청 파라미터**

_요청 파라미터 없음._

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| jobs | array | 진행 중인 작업과, 실패한 지 72시간이 지나지 않았고 아직 닫지 않은 실패 작업(최신순 최대 50건). 본인이 시작했거나 원본(없으면 복사본) 게시판을 `boards.read` 범위(본인만·소유역할)로 볼 수 있는 작업만 싣는다. |
| jobs[].id | integer | 작업 ID — 실패 띠 닫기에 쓴다. |
| jobs[].status | string | `queued` · `running` · `failed` — 완료(`completed`)·취소(`cancelled`)된 작업은 이 목록에 실리지 않는다 |
| jobs[].is_active | boolean | 대기·진행 중이면 true. |
| jobs[].source_board_name / target_board_name | string | 원본·복사본 게시판 이름(현재 로케일). |
| jobs[].source_board_id | integer\|null | 원본 게시판 ID. 원본이 지워져도 기록된 번호가 남는다. |
| jobs[].target_board_id / target_board_slug | integer\|null / string | 복사본 게시판. 실패해 지워졌으면 ID 는 null 이고 slug 는 기록된 값이 남는다. |
| jobs[].total_roots / processed_roots / percent | integer | 원글(답변 묶음의 뿌리) 기준 진척. 50개씩 옮긴다. |
| jobs[].counts | object | 옮긴 글·댓글·첨부 수. |
| jobs[].error_code | string\|null | `source_deleted` · `stalled` · `copy_error` · `queue_error`(큐에 넣지 못함) |
| jobs[].target_left_behind | boolean | 실패했는데 복사본 게시판을 지우지 못했으면 true — 화면이 직접 지우라고 안내한다. |
| jobs[].started_at / finished_at | string\|null | 시작·끝 시각. |
| has_active | boolean | 대기·진행 중인 작업이 하나라도 있으면 true — 화면이 5초 폴링을 이어 간다. |

**응답 예시**

```json
{
    "success": true,
    "data": {
        "jobs": [
            {
                "id": 12,
                "status": "running",
                "is_active": true,
                "source_board_id": 3,
                "source_board_name": "자유게시판",
                "target_board_name": "자유게시판 (복사본)",
                "target_board_id": 31,
                "target_board_slug": "free-copy",
                "total_roots": 300,
                "processed_roots": 150,
                "percent": 50,
                "counts": {"posts": 150, "comments": 40, "attachments": 3},
                "error_code": null,
                "target_left_behind": false,
                "started_at": "2026-12-21 21:00:00",
                "finished_at": null
            }
        ],
        "has_active": true
    }
}
```

### POST /api/modules/sirsoft-board/admin/board-copy-jobs/{copyJob}/dismiss

- **라우트명**: `api.modules.sirsoft-board.admin.board-copy-jobs.dismiss`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardCopyController@dismiss`
- **인증/권한**: `auth:sanctum` · `sirsoft-board.boards.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 용도/설명 |
| --- | --- | --- | --- | --- |
| copyJob | path | integer | 예 | 닫을 작업 ID(숫자만 — 그 밖은 404). |

**응답**

- 200 — 실패 띠를 닫았다. 이후 목록에 싣지 않는다.
- 404 `sirsoft-board::messages.boards.copy_job_not_found` — 작업이 없거나, 실패 작업이 아니거나, 목록과 같은 가시성 기준(본인 시작·원본 조회 범위) 밖이다.
