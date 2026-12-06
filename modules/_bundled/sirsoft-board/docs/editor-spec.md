# 게시판 — 레이아웃 편집기 스펙

> 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 · 진입점: [AGENTS.md](../AGENTS.md)

## 선언 요약

<!-- @generated:editor-spec-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| manifest | `modules/_bundled/sirsoft-board/editor-spec.json` |
| 형태 | 단일 파일 (인라인) |
| 스펙 버전 | `1.0.0` |
| 스타일 시스템 | - |
| 다크 모드 전략 | - |

> 단일 파일 · 팔레트 1 · 편집 역량 1 · 프리뷰 샘플 34 · 엔드포인트 샘플 4 · 페이지 상태 39
<!-- @generated:editor-spec-summary END -->

<!-- @intent START -->
단일 파일로 둔 것은 분량 때문입니다. 게시판 스펙은 도메인 데이터 4블록뿐이라 분할할
이유가 없습니다 — 분할은 템플릿 스펙처럼 한 파일이 만 줄 단위로 커질 때의 장치입니다.

`스타일 시스템`·`다크 모드 전략` 이 비어 있는 것도 의도입니다. 그 둘은 화면을 **그리는**
쪽의 결정이라 템플릿 스펙이 소유합니다. 게시판이 여기에 값을 넣으면 어떤 템플릿을 깔든
게시판이 스타일 체계를 강제하는 셈이 됩니다.
<!-- @intent END -->

## 선언 블록

<!-- @generated:editor-spec-blocks START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 블록 | 역할 | 항목 수 | 출처 |
|---|---|---|---|
| `componentPalette.entries` | 편집기 "요소 추가" 팔레트에 나타나는 항목 | 1 | `editor-spec.json (인라인)` |
| `componentPalette.groups` | 팔레트 좌측 목록의 묶음 | 1 | `editor-spec.json (인라인)` |
| `componentCapabilities` | 컴포넌트별 편집 역량(어떤 속성을 편집기가 다루는가) | 1 | `editor-spec.json (인라인)` |
| `sampleData.byDataSourceId` | 레이아웃 `data_sources` ID 로 붙는 프리뷰 응답 | 34 | `editor-spec.json (인라인)` |
| `sampleData.byEndpointPattern` | 엔드포인트 패턴으로 붙는 프리뷰 응답 | 4 | `editor-spec.json (인라인)` |
| `sampleGlobal` | `_global.*` 프리뷰 baseline 시드 | 1 | `editor-spec.json (인라인)` |
| `states.groups` | 상태 변종을 적용할 범위(라우트·베이스 레이아웃) | 41 | `editor-spec.json (인라인)` |
<!-- @generated:editor-spec-blocks END -->

<!-- @intent START -->
이 네 블록은 "편집기가 게시판 화면을 실제 API 없이 그리려면 무엇이 필요한가" 에서
그대로 나옵니다. `byDataSourceId` 23종은 admin 레이아웃의 `data_source` ID 를 전수
스캔해 맞춘 것이고, `byEndpointPattern` 4종은 사용자 게시판 페이지처럼 ID 가 아니라
호출 주소로 붙는 자리를 덮습니다.

여기에 없는 것이 무엇인지가 더 중요합니다 — `roles`·`availableChannels`·
`identityProviders` 같은 공용 인프라 ID 는 게시판이 쓰지만 게시판이 선언하지 않습니다.
그것들은 admin 템플릿 스펙과 코어 프리셋이 채웁니다. 여기에 같이 넣으면 같은 ID 의
샘플이 두 곳에 생기고, 둘이 갈라져도 아무 오류가 나지 않습니다.
<!-- @intent END -->

## 컴포넌트 팔레트

<!-- @generated:editor-spec-palette START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 그룹 | 종류 | 컴포넌트 수 |
|---|---|---|
| $t:sirsoft-board.editor.palette.group | `content` | 1 |
<!-- @generated:editor-spec-palette END -->

<!-- @intent START -->
이 모듈은 팔레트 컴포넌트 **하나**를 올립니다 — 최신글 위젯(`sirsoft-board.LatestPosts`).
게시판 글은 이 모듈의 데이터이므로 그 데이터를 그리는 블록도 이 모듈이 소유합니다. 그래서
운영자는 게시판 모듈을 쓰는 **어느 템플릿에서도** 편집기 「요소 추가」에서 최신글을 꺼내
원하는 자리에 놓을 수 있습니다. 위젯이 받는 것은 게시판 지정·개수·묶음 여부(데이터소스)와
형태·제목 길이·게시판 이름/날짜/댓글 수 표시(속성)입니다.

**받는 중 여부(`loading`)는 레이아웃이 넘깁니다.** 「아직 못 받았다」와 「받았는데 0건이다」는
다른 상태인데, 위젯은 받은 목록만 보므로 스스로 가를 수 없습니다. 레이아웃이 데이터소스가
`undefined` 인 동안을 넘기지 않으면 목록이 닿기 전까지 「아직 글이 없습니다」가 먼저 떠서,
글이 있는 사이트의 첫 화면이 빈 게시판처럼 보입니다. 배선은 한 줄입니다 —
`loading="{{소스이름 === undefined}}"`. 이미 받은 글이 있으면 다시 받는 중에도 그 글을
계속 보이므로 화면이 깜빡이지 않습니다.

> 2026-12-02 이전 이 절은 「모듈은 팔레트에 올릴 것이 없고, 올릴 것이 있으면 활성 템플릿
> 스펙으로 가야 한다」고 적혀 있었습니다. 최신글 위젯이 그 전제를 깼습니다 — 그 서술을 믿고
> 선언을 템플릿으로 옮기면 그 템플릿에서만 위젯이 보이고 다른 템플릿에서는 사라집니다.

**모듈이 선언하는 것과 하지 않는 것이 갈립니다.**

| 자리 | 소유 | 왜 |
|---|---|---|
| `componentPalette`(그룹·엔트리·기본 데이터소스) | **이 모듈** | 그리는 데이터가 이 모듈 것이고, 어느 템플릿에서도 꺼낼 수 있어야 한다 |
| `componentCapabilities`(`dataProps`·`propControls`·`styleControls`) | **이 모듈** | 어떤 prop 이 데이터인지·어떤 컨트롤에 걸리는지는 컴포넌트가 안다. 컨트롤 **키 이름**은 템플릿 어휘를 참조한다 |
| `controls`(컨트롤 정의) | 활성 템플릿 | 컨트롤의 생김새·위젯 종류는 템플릿 디자인이다. 모듈이 정의하면 감사 규칙이 막는다 |
| `nesting`(끌어 놓을 자리) | 활성 템플릿 | 손으로 등재하지 않는다 — 엔진이 확장 팔레트 항목을 「블록 하나」로 보아 템플릿이 `Div` 를 받는 자리에 자동으로 더한다 |
| 런타임 문구·팔레트 라벨 | **이 모듈** 언어팩 | 확장은 코어·템플릿 어휘를 침범하지 않는다. 템플릿이 소유한 컨트롤 라벨만 템플릿 `editor.json` 에 둔다 |

팔레트 묶음의 `kind` 는 선례(`content`)에 맞춥니다. 겹치는 `kind` 가 여럿이어도 엔진이 탭 키를
유일화하므로 묶음마다 자기 탭을 갖습니다(engine-v1.100.0 이전에는 뒤 묶음이 앞 묶음 탭에
가려졌습니다).

캔버스 표본은 `sampleData.byDataSourceId.latest_posts` 가 받칩니다. 표본을 빠뜨리면 **편집기에서만**
빈 자리가 되고 오류·경고·로그가 하나도 남지 않습니다. 항목은 평탄 목록용 글 필드와 묶음용
`board`·`posts` 를 함께 싣습니다 — 두 데이터 prop(`posts`·`groups`)이 같은 데이터소스 하나로
해소되므로, 한 모양만 담으면 「게시판별 묶기」를 켠 캔버스가 빕니다.
<!-- @intent END -->

## 샘플 데이터와 페이지 상태

<!-- @generated:editor-spec-samples START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 자리 | 역할 | 개수 | ID |
|---|---|---|---|
| `sampleData.byDataSourceId` | 레이아웃 `data_sources` ID 로 붙는 프리뷰 응답 | 34 | `latest_posts` · `identityCheckpoints` · `reactionTypes` · `scraps` · `posts` · `post` · `reports` · `report_detail` · `reporters_list` · `boards` · `boards_list` · `board_types` … 외 22개 |
| `sampleData.byEndpointPattern` | 엔드포인트 패턴으로 붙는 프리뷰 응답 | 4 | `/api/modules/sirsoft-board/boards/*/posts*` · `/api/modules/sirsoft-board/boards/popular*` · `/api/modules/sirsoft-board/me/*` · `/api/modules/sirsoft-board/users/*/posts*` |
| `states.groups` | 상태 변종을 적용할 범위(라우트·베이스 레이아웃) | 41 | `/board/:slug/:id` · `/board/:slug` · `/boards` · `/board/:slug/write` · `*/admin/boards/:slug/edit` · `*/admin/board/:slug/:id/edit` · `*/admin/boards/settings` · `*/admin/board/:slug/post/:id` · `admin_reaction_bulk_delete_modal` · `board_thumbnail_purge_modal` · `admin_reaction_delete_modal` · `blind_modal` … 외 29개 |

_이 확장 레이아웃의 `data_source` 는 전부 프리뷰 샘플이 붙습니다 (이 확장 또는 번들 템플릿 스펙이 커버)._
<!-- @generated:editor-spec-samples END -->

<!-- @intent START -->
`states.groups` 8종은 게시판 화면 중 **상태에 따라 다르게 보이는 것**만 골랐습니다.
비밀글 잠금(`/board/:slug/:id`), 목록의 빈 상태(`/board/:slug`), 작성 폼 등입니다. 상태
변종이 없는 화면은 기본 샘플 하나로 충분하므로 등록하지 않습니다.

게시판 레이아웃에 `data_source` 를 새로 붙일 때는 그 ID 가 공용 인프라인지 게시판
도메인인지 먼저 가릅니다. 도메인이면 이 스펙의 `byDataSourceId` 에, 공용이면 템플릿
스펙에 갑니다. 잘못 판단해도 편집기 화면만 비므로 실행 중에는 드러나지 않습니다.
<!-- @intent END -->

## 수정 시 동반 의무

<!-- @generated:editor-spec-obligations START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 이런 변경을 했다면 | 편집기 스펙에서 함께 할 일 |
|---|---|
| 컴포넌트를 새로 만들었다 | `componentPalette` 에 항목 추가 · `componentCapabilities` 에 편집 역량 선언 · `nesting` 에 담길 자리 규정 |
| 레이아웃에 `data_sources` 를 추가했다 | `sampleData` 에 같은 ID 로 프리뷰 응답 추가 (없으면 편집기 캔버스만 빈 화면) |
| `_global.*` 을 새로 읽는다 | `sampleGlobal` 에 baseline 값 추가 |
| 빈 목록·오류 같은 화면 변종을 추가했다 | `states` 에 변종 추가 · `stateLabels` 에 친화 명칭 |
| 새 액션·조건 패턴을 도입했다 | `actionRecipes` / `conditionRecipes` 에 친화 명칭 등록 |

편집기 스펙은 JSON 이므로 빌드가 필요 없습니다. 다만 편집기 서빙은 **활성 디렉토리만** 읽으므로(`_bundled` 폴백 없음) 편집 후 반드시 반영합니다:

```bash
php artisan module:update sirsoft-board --force
```
<!-- @generated:editor-spec-obligations END -->

<!-- @intent START -->
위 표는 "무엇을 함께 고치는가" 만 말합니다. 실제로 놓치는 자리는 **반영 절차**입니다 —
편집기가 읽는 것은 활성 디렉토리이고 `_bundled` 폴백이 없으므로, `_bundled` 에서 스펙을
고치고 update 커맨드를 돌리지 않으면 편집기에는 **직전 내용이 그대로 보입니다.** 파일은
고쳤는데 화면이 안 바뀌었다면 거의 이 경우입니다.

또 하나는 검증 시점입니다. 편집기 스펙은 스키마 검증을 통과해도 "레이아웃이 실제로 쓰는
ID 와 맞는가" 는 확인해 주지 않습니다. 그 어긋남은 편집기 캔버스에서만 빈 화면으로
나타나고 실제 화면은 정상이므로, 위 "샘플 데이터와 페이지 상태" 절의 미커버 목록이 유일한
통로입니다.

게시판은 관리자 화면과 사용자 화면을 모두 갖습니다. 관리자 쪽 `data_source` 는
`byDataSourceId` 로 붙지만 사용자 게시판 페이지는 템플릿이 렌더하므로 ID 가 아니라
`byEndpointPattern` 으로 붙습니다 — 사용자 화면을 건드렸는데 관리자 쪽 자리만 고치면
그 화면은 편집기에서 계속 빈 채로 남습니다.
<!-- @intent END -->
