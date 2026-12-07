# 페이지 — 레이아웃 편집기 스펙

> 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 · 진입점: [AGENTS.md](../AGENTS.md)

## 선언 요약

<!-- @generated:editor-spec-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| manifest | `modules/_bundled/sirsoft-page/editor-spec.json` |
| 형태 | 단일 파일 (인라인) |
| 스펙 버전 | `1.0.0` |
| 스타일 시스템 | - |
| 다크 모드 전략 | - |

> 단일 파일 · 팔레트 1 · 편집 역량 1 · 프리뷰 샘플 14 · 엔드포인트 샘플 4 · 페이지 상태 15
<!-- @generated:editor-spec-summary END -->

<!-- @intent START -->
페이지 모듈의 스펙은 도메인 데이터(`sampleData`, `states`)와, 1.4.0 에 더한 컴포넌트 하나의 팔레트 등재
(`componentPalette`, `componentCapabilities`)입니다. 화면이 "목록 · 편집 · 공개 보기 · 화면 노출" 로 단순하고,
운영자가 편집기에서 손대는 대상이 페이지 **내용**이 아니라 그것을 감싸는 레이아웃이기 때문입니다.

`sampleGlobal` 을 두지 않은 것은 누락이 아닙니다 — 페이지 도메인은 `_global` 키를
자기 것으로 쓰지 않습니다. 필요 없는 블록을 빈 값으로라도 선언해 두면 다음 사람이 그
빈 값을 채워야 할 자리로 오해합니다.
<!-- @intent END -->

## 선언 블록

<!-- @generated:editor-spec-blocks START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 블록 | 역할 | 항목 수 | 출처 |
|---|---|---|---|
| `componentPalette.entries` | 편집기 "요소 추가" 팔레트에 나타나는 항목 | 1 | `editor-spec.json (인라인)` |
| `componentPalette.groups` | 팔레트 좌측 목록의 묶음 | 1 | `editor-spec.json (인라인)` |
| `componentCapabilities` | 컴포넌트별 편집 역량(어떤 속성을 편집기가 다루는가) | 1 | `editor-spec.json (인라인)` |
| `sampleData.byDataSourceId` | 레이아웃 `data_sources` ID 로 붙는 프리뷰 응답 | 14 | `editor-spec.json (인라인)` |
| `sampleData.byEndpointPattern` | 엔드포인트 패턴으로 붙는 프리뷰 응답 | 4 | `editor-spec.json (인라인)` |
| `states.groups` | 상태 변종을 적용할 범위(라우트·베이스 레이아웃) | 15 | `editor-spec.json (인라인)` |
<!-- @generated:editor-spec-blocks END -->

<!-- @intent START -->
`byDataSourceId` 6종 중 `termsContent`·`privacyContent` 는 다른 넷과 성격이 다릅니다.
약관·개인정보 페이지는 슬러그가 고정된 특수 페이지라 편집기에서 그 자리에 무엇이 들어갈지
미리 보여 줘야 합니다. `byEndpointPattern` 3종도 같은 이유로 이 둘을 따로 덮습니다.

`states.groups` 는 공개 페이지와 관리자 화면, 확인 창을 하나씩 맡습니다. 페이지는 상태
변종이 적은 도메인이라 이 수가 늘어난다면 화면이 복잡해지고 있다는 신호입니다.

1.4.0 에 더한 것:

- `byDataSourceId` — 홈 자리 조각의 `pagePlacementsTop`, `pagePlacementsBottom`(공개 응답 모양 그대로: 본문, 표시 설정,
  주소), 관리 화면의 `placementPositions`, `placements`, 수정 화면 카드의 `pagePlacementItems`.
- `byEndpointPattern` — `/api/modules/sirsoft-page/placements*`. 다른 확장이 더한 자리의 조각은 데이터 소스 id 가
  `pagePlacements_{자리 키}` 로 정해지지 않으므로 주소 패턴으로 표본을 붙입니다.
- `states.groups` — 홈(`/`)의 자리 조각 세 갈래 「항목 있음 / 올린 항목 0건 / 본문 빔」, 관리 화면(`*/admin/pages/placements`)의
  네 갈래 「올린 항목 있음 / 없음 / 상한에 닿음 / 등록되지 않은 위치」, 그리고 창 셋(페이지 올리기, 항목 설정, 빼기 확인).
  0건과 본문 빔은 캔버스에 **아무것도 보이지 않는 것이 맞는 결과**입니다.
<!-- @intent END -->

## 컴포넌트 팔레트

<!-- @generated:editor-spec-palette START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 그룹 | 종류 | 컴포넌트 수 |
|---|---|---|
| $t:sirsoft-page.editor.palette.group | `content` | 1 |
<!-- @generated:editor-spec-palette END -->

<!-- @intent START -->
팔레트에 올린 것은 이 모듈이 제공하는 컴포넌트 하나, **페이지 본문 블록**(`sirsoft-page.PageSection`)입니다(1.4.0).
운영자가 「페이지 › 화면 노출」의 스위치로 정해진 자리에 올리는 것으로 충분하지 않을 때 — 홈의 셋째 줄처럼 원하는 줄에
직접 놓고 싶을 때 — 편집기에서 이 블록을 꺼내 놓고 속성에서 페이지 주소 이름(`slug`)을 적습니다.

- 기본 노드는 `slug` 를 비워 둡니다. 캔버스에는 「보여 줄 페이지를 고르세요」 자리 표시가 보이고, `slug` 를 적으면 블록이 공개
  조회 API 로 그 페이지를 스스로 받아 그립니다. 데이터 소스를 함께 만들 필요가 없어 `defaultDataSources` 를 두지 않았습니다.
- 속성 창 [속성] 탭의 칸(페이지 주소 이름, 제목 보이기, 더 보기 링크, 접는 높이)은 `componentCapabilities` 의
  `propControls`(`pgSlug`·`pgShowTitle`·`pgShowMore`·`pgMaxHeight`)가 가리키는 **템플릿 `controls` 키**에서 생깁니다.
  `controls` 는 템플릿 소유라 이 모듈은 키 이름만 적고, 키 선언은 템플릿 `templates/_bundled/sirsoft-basic/editor-spec/controls.json` 같은 템플릿 controls 가 합니다(sirsoft-basic 은
  선언해 둠). 그 키를 선언하지 않은 템플릿에서는 속성 창에 `id` 칸만 떠 블록에 페이지를 고를 수 없으니, 그 템플릿도 같은 네
  키를 `propValue` 로 선언해야 합니다. 기본 노드에 prop 을 더하면 이 목록과 템플릿 컨트롤을 함께 늘립니다
  (`templates/_bundled/sirsoft-basic/__tests__/editor-spec/page-section-prop-controls.test.ts` 가 잠급니다).
- `components.json` 의 props 선언은 빌드가 `PageSectionProps` 인터페이스에서 뽑습니다. prop 을 더하면 인터페이스에 주석과
  함께 적고 다시 빌드합니다.
- 편집기로 놓은 블록은 관리 화면의 목록에 나오지 않고(레이아웃에 들어 있습니다), 본문 서식이 자리 조각과 조금 다를 수
  있습니다 — 자리 조각은 편집기 플러그인의 본문 서식을, 이 블록은 모듈 기본 서식을 씁니다([frontend.md](frontend.md) 「화면 노출」).
- 확장 컴포넌트는 `Div` 를 받는 자리에만 놓입니다. 목록(`Ul`)이나 글자(`Span`) 안에는 놓이지 않습니다.

확장 스펙이 팔레트에 담을 수 있는 이름은 **자기 식별자가 앞에 붙은 것뿐**입니다. 템플릿이 제공하는 컴포넌트의 팔레트 항목을
여기에 선언하면 템플릿 선언과 같은 자리를 두고 다투게 되고, 어느 쪽이 이기는지가 합본 순서에 좌우됩니다.
`controls`, `nesting` 은 선언하지 않습니다 — 쓰는 스타일 컨트롤(`marginAll`, `width`)과 속성 컨트롤(`pg*`)은 템플릿 스펙의 것을 참조합니다.
<!-- @intent END -->

## 샘플 데이터와 페이지 상태

<!-- @generated:editor-spec-samples START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 자리 | 역할 | 개수 | ID |
|---|---|---|---|
| `sampleData.byDataSourceId` | 레이아웃 `data_sources` ID 로 붙는 프리뷰 응답 | 14 | `attachmentSettings` · `contentMediaTarget` · `createAbility` · `pages` · `page` · `pageData` · `versions` · `termsContent` · `privacyContent` · `pagePlacementsTop` · `pagePlacementsBottom` · `placementPositions` … 외 2개 |
| `sampleData.byEndpointPattern` | 엔드포인트 패턴으로 붙는 프리뷰 응답 | 4 | `/api/modules/sirsoft-page/pages/terms` · `/api/modules/sirsoft-page/pages/privacy` · `/api/modules/sirsoft-page/pages/*` · `/api/modules/sirsoft-page/placements*` |
| `states.groups` | 상태 변종을 적용할 범위(라우트·베이스 레이아웃) | 15 | `/page/:slug` · `*/admin/pages/:id/edit` · `*/admin/pages/:id` · `*/admin/pages` · `bulk_publish_modal` · `bulk_unpublish_modal` · `delete_confirm_modal` · `deletePageModal` · `restoreVersionModal` · `versionPreviewModal` · `/` · `*/admin/pages/placements` … 외 3개 |

_이 확장 레이아웃의 `data_source` 는 전부 프리뷰 샘플이 붙습니다 (이 확장 또는 번들 템플릿 스펙이 커버)._
<!-- @generated:editor-spec-samples END -->

<!-- @intent START -->
페이지 모듈에서 주의할 것은 `/p/:slug` 처럼 **슬러그가 열려 있는 라우트**입니다.
편집기는 특정 슬러그 하나를 골라 프리뷰를 그리므로, 그 샘플이 실제 운영 페이지 중
가장 단순한 것을 닮아 있으면 복잡한 페이지에서 레이아웃이 깨지는 것을 편집기에서
미리 볼 수 없습니다.

샘플을 고를 때는 가장 짧은 페이지가 아니라 **가장 많은 요소를 가진 페이지**를 기준으로
삼습니다.

제목·본문처럼 언어별로 저장되는 값은 화면이 `title?.[언어]` 로 읽으므로, 상태 표본에도
문자열이 아니라 언어별 맵(`{ "ko": …, "en": … }`)으로 담습니다. 문자열로 담으면 오류 없이
미리보기에서 빈 칸으로 그려집니다(7.1.0 실측: 버전 미리보기 창의 제목·내용). 코어 가드
`stateModalSeedCarriesRenderedFields` 가 이 모양을 잡습니다.

첨부 이미지의 미리보기 주소(`preview_url`·`thumbnail`)는 서버에 실제로 있는 파일이 아니므로 표본에 서버 경로를
적지 않고 인라인 그림(`data:image/svg+xml,…`)을 씁니다. 서버 경로를 적으면 편집기에서 깨진 그림으로 보입니다
(7.1.0 실측). 코어 가드 `BundledStaticImagePathsExist` 가 잡습니다.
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
php artisan module:update sirsoft-page --force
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
<!-- @intent END -->
