# Board Groups API 레퍼런스

> **소유**: module `sirsoft-board` · **생성**: 손으로 작성(1.3.3) — 실측 예시는 `php artisan api:docgen --scope=module:sirsoft-board --examples-only` 로 채운다. @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 게시판 그룹(1.3.3) 관리자 API 10개 — 목록·폼 메타·만들기·순서·상세·수정·접근 명단·그룹 관리자·삭제 미리보기·삭제
2. 권한: sirsoft-board.board_groups.{read|create|update|delete}. 그룹 관리자는 read 를 「본인만」 범위로 받고 자기 그룹까지 넓혀진다
3. 접근 명단 저장(PUT /{id}/access)은 read 권한 + 그 그룹 관리 가능 여부(요청 authorize)로 연다 — 그룹 관리자가 쓰는 길이다
4. 접근 제한 켜기·제한 그룹으로 옮기기는 다른 확장 필터(sirsoft-board.group.filter_restriction_block_reason)가 사유를 주면 422
5. 공개 그룹 메인 API(GET /boards/groups/{slug})는 boards.md 에 있다
```

---

### GET /api/modules/sirsoft-board/admin/board-groups
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.index -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.index`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@index`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 쪽 번호 |
| per_page | query | integer | 아니오 | 1~200 | 쪽당 개수 (기본 50) |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| data[] | array | 그룹 행 — `id`·`slug`·`name`(현재 로케일)·`name_translations`·`description`·`display_order`·`is_active`·`use_access_restriction`·`boards_count`·`access_entries_count`·`admins_count`·`main_url`·`main_absolute_url`·`abilities` |
| pagination | object | `total`·`current_page`·`last_page`·`per_page` |
| abilities | object | `can_create`·`can_reorder`(전체 범위 수정 권한)·`can_manage_admins` |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없는 경우 |
| 403 | Forbidden | `sirsoft-board.board_groups.read` 가 없는 경우 |

<!-- @generated:end -->

**설명** 그룹 목록을 표시 순서로 돌려줍니다. 「본인만」 범위의 액터(그룹 관리자)는 자기가 관리하는 그룹만 받습니다.


### GET /api/modules/sirsoft-board/admin/board-groups/form-data
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.form-data -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.form-data`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@formData`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| mode | query | string | 아니오 | create, edit | 폼 화면 갈래 — `edit` 이면 `defaults` 를 싣지 않는다(기본 create) |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| defaults | object\|null | 새 그룹 폼 기본값 (`slug`·`name`·`description`·`is_active`·`use_access_restriction`·명단·관리자 빈 배열). `mode=edit` 이면 null — 수정 화면이 다시 받아도 폼을 덮지 않는다 |
| roles | array | 접근 명단에 고를 수 있는 사용 중 역할 (`id`·`identifier`·`name`) — 비회원 역할 제외 |
| board_options | array | 「소속 게시판」 카드 선택지 — 모든 게시판(`id`·`slug`·`name`·`is_active`·`board_group_id`·`group_name` 지금 소속 그룹 이름). 게시판의 소속 그룹을 바꿀 수 없는 액터에게는 빈 배열 |
| abilities | object | `can_manage_admins` — 그룹 관리자를 지정할 수 있는가, `can_change_boards` — 게시판의 소속 그룹을 바꿀 수 있는가(`board_groups.update` 전체 범위), `can_search_users` — 명단·관리자 칸에서 회원을 찾을 수 있는가(`core.users.read`) |

<!-- @generated:end -->


### POST /api/modules/sirsoft-board/admin/board-groups
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.store -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.store`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@store`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.create`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | body | string | 예 | `^[a-z][a-z0-9-]*$`, max 50, 그룹 간 유일 | 그룹 주소 (그룹 메인 `/boards/group/{slug}`). 만든 뒤 바꿀 수 없다 |
| name | body | object | 예 | 기본 로케일 필수, 각 max 255 | 다국어 이름 |
| description | body | object | 아니오 | 각 max 2000, HTML 불가 | 다국어 설명 |
| display_order | body | integer | 아니오 | min 0 | 표시 순서 (없으면 맨 뒤) |
| is_active | body | boolean | 아니오 | — | 사용 여부 (표시만 — 제한은 그대로) |
| use_access_restriction | body | boolean | 아니오 | — | 접근 제한 |
| access_user_uuids | body | array | 아니오 | max 500 | 명단 회원 UUID |
| access_role_ids | body | array | 아니오 | max 200, 사용 중 역할 | 명단 역할 ID |
| admin_uuids | body | array | 아니오 | max 100 | 그룹 관리자 회원 UUID — 지정 권한(`can_manage_admins`)과 권한 상한 검사 |
| board_ids | body | array | 아니오 | max 1000, 있는 게시판 ID | 소속 게시판 — 그룹 생성과 같은 트랜잭션에서 편입한다(다른 그룹 소속이면 옮겨 온다). 비어 있지 않으면 소속 변경 권한(`can_change_boards`)을 본다 |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 생성 권한이 없거나, 그룹 관리자 지정·게시판 편입이 권한 상한을 넘는 경우(편입이면 막힌 게시판 이름을 메시지에 싣는다), `board_ids` 를 보냈는데 소속 변경 권한이 없는 경우 |
| 422 | Unprocessable | 형식 위반·slug 중복, 접근 제한 그룹에 넣을 수 없는 게시판(다른 확장이 사유를 돌려준 경우 — `errors.board_ids`) |

<!-- @generated:end -->

**설명** 그룹과 그룹 관리자 역할 `sirsoft-board.groups.{slug}.admin` 을 한 트랜잭션에서 만듭니다. `board_ids` 의 편입도 같은 트랜잭션이라, 한 게시판이라도 막히면 그룹도 역할도 만들지 않습니다. 넣으려는 게시판이 글 포함 복사로 채워지는 중이면 **409** 입니다. 응답은 목록 행과 같은 모양(201)입니다.


### PUT /api/modules/sirsoft-board/admin/board-groups/order
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.order -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.order`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@reorder`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.update` (전체 범위)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| group_ids | body | array | 예 | 전체 그룹 ID 를 빠짐없이 한 번씩 | 새 순서 |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 「본인만」 범위 액터 |
| 422 | Unprocessable | 목록이 전체 그룹과 다를 때(그 사이 그룹이 생기거나 지워진 경우 포함) |

<!-- @generated:end -->


### GET /api/modules/sirsoft-board/admin/board-groups/{board_group}
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.show -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.show`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@show`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.read` (범위: 그룹)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| board_group | path | integer | 예 | — | 그룹 ID |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| (목록 행 필드) | — | 목록과 같다 |
| access_user_uuids / access_users | array | 명단 회원 (UUID 와 `uuid`·`name`·`email`) |
| access_role_ids | array | 명단 역할 ID |
| admin_uuids / admins | array | 그룹 관리자 |
| board_ids / boards | array | 소속 게시판 ID 와 (`id`·`slug`·`name`·`is_active`) |
| abilities | object | `can_update`·`can_delete`·`can_manage_access`·`can_manage_admins`·`can_change_boards` |

<!-- @generated:end -->


### PUT /api/modules/sirsoft-board/admin/board-groups/{board_group}
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.update -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.update`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@update`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.update` (범위: 그룹). `admin_uuids` 를 보내면 그룹 관리자 지정 권한도, `board_ids` 가 지금 소속과 다르면 소속 변경 권한(`board_groups.update` 전체 범위)도 본다

**요청 파라미터**

POST 와 같다(`slug` 제외, 모두 선택). 명단·관리자·소속 게시판을 함께 보내면 한 트랜잭션에서 저장한다. `board_ids` 는 그룹에 둘 게시판 전체다 — 빠진 지금 소속 게시판은 「그룹 없음」이 되고, 다른 그룹 소속 게시판은 옮겨 온다. 명단의 한쪽(회원 또는 역할)만 보내면 다른 쪽은 지금 값을 유지한다.

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 수정 권한 없음, 그룹 관리자 지정 권한 없음, 소속 변경 권한 없음(그룹 관리자·「본인만」 범위), 권한 상한 초과(편입이면 막힌 게시판 이름) |
| 422 | Unprocessable | 형식 위반, 제한을 켜거나 제한 그룹에 게시판을 넣는데 다른 확장이 사유를 돌려준 경우(`errors.board_ids` 또는 `errors.use_access_restriction`) |

<!-- @generated:end -->

**설명** 이름이 바뀌면 그룹 관리자 역할 이름도 따라 바뀝니다. 제한·명단이 바뀌면 소속 게시판마다 읽기 범위 변경 훅을 냅니다. 소속 게시판 변경은 게시판 수정의 「그룹」 칸과 같은 경로라 게시판마다 그룹 역할 주입·제거, `sirsoft-board.board.after_group_change`(활동 로그), 제한 그룹 출입이면 읽기 범위 변경 훅을 냅니다. 하나라도 막히면 정보 수정까지 모두 되돌립니다. 넣거나 빼는 게시판이 글 포함 복사로 채워지는 중이면 **409** `messages.board_group.board_copy_in_progress`(게시판 이름을 싣는다)입니다. 소속이 그대로면 저장됩니다.


### PUT /api/modules/sirsoft-board/admin/board-groups/{board_group}/access
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.access -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.access`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@updateAccess`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.read` + 요청 authorize(그 그룹의 명단을 고칠 수 있는가 — 수정 권한 또는 그 그룹의 그룹 관리자)

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| access_user_uuids | body | array | 예 | max 500 | 명단 회원 |
| access_role_ids | body | array | 예 | max 200 | 명단 역할 |
| use_access_restriction | body | boolean | 아니오 | — | 접근 제한 켜고 끔 (없으면 그대로) |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| use_access_restriction | boolean | 저장 뒤 제한 여부 |
| access_user_count / access_role_count | integer | 저장 뒤 명단 수 |

<!-- @generated:end -->

**설명** 그룹 관리자가 쓰는 길입니다. 그룹 정보·그룹 관리자는 바꾸지 못합니다.


### PUT /api/modules/sirsoft-board/admin/board-groups/{board_group}/admins
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.admins -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.admins`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@updateAdmins`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.update` + 그룹 관리자 지정 권한 + 권한 상한

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| admin_uuids | body | array | 예 | max 100 | 그룹 관리자 회원 UUID (빈 배열이면 모두 해제) |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 403 | Forbidden | 지정하는 사람이 그 그룹 게시판 권한을 모두 갖지 못한 경우(변경 없음) |

<!-- @generated:end -->


### GET /api/modules/sirsoft-board/admin/board-groups/{board_group}/delete-preview
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.delete-preview -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.delete-preview`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@deletePreview`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.delete`

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| group | object | 지울 그룹 (`id`·`name`·`use_access_restriction`) |
| boards | array | 소속 게시판 |
| targets | array | 옮길 수 있는 다른 그룹 |

<!-- @generated:end -->


### DELETE /api/modules/sirsoft-board/admin/board-groups/{board_group}
<!-- @generated:start:api.modules.sirsoft-board.admin.board-groups.destroy -->
- **라우트명**: `api.modules.sirsoft-board.admin.board-groups.destroy`
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Admin\BoardGroupController@destroy`
- **인증/권한**: `auth:sanctum` + `admin` + `permission:sirsoft-board.board_groups.delete`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| boards_action | body | string | 예 | `release`, `move` | 소속 게시판 처리 — 그룹 없음으로 / 다른 그룹으로 |
| target_group_id | body | integer | `move` 일 때 | 다른 그룹 | 옮길 그룹 |

**응답 필드** (`data` 내부)

| 필드 | 타입 | 용도/설명 |
| --- | --- | --- |
| board_ids | array | 처리한 게시판 ID |

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 422 | Unprocessable | 대상 그룹이 없거나 같은 그룹, 제한 그룹으로 옮기는데 다른 확장이 사유를 돌려준 경우 |

<!-- @generated:end -->

**설명** 게시판과 글은 지우지 않습니다. 그룹 관리자 역할과 접근 명단은 함께 지워집니다. 소속 게시판 중 글 포함 복사로 채워지는 중인 것이 있으면 **409** 이고 아무것도 지우지 않습니다.
