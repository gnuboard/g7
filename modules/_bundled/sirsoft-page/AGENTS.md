# 그누보드7 페이지 모듈 — 에이전트 가이드

> 이 문서는 이 모듈을 수정하는 에이전트·확장개발자를 위한 것입니다. 도입 검토·운영 관점은 [README.md](README.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 유형: 모듈 (sirsoft-page) — 고정 주소를 갖는 단일 문서(회사소개·약관 등). slug 가 주소이고 모든 수정이 버전으로 쌓인다. 관리자 CRUD + 공개 조회 API + 운영자가 고른 페이지를 사이트 화면의 자리에 내보내는 화면 노출(1.4.0)을 소유
2. 확장 방식: 발행 훅 21개(`page` 14 · `attachment` 7 의 before/filter/after 3단). 본문 썸네일 추출은 `page.filter_content_thumbnail`, 색인 조건은 `search.page.index_should_update`
3. 건드리면 안 되는 것: 버전 스냅샷을 남기지 않는 저장 경로, 현재 행 덮어쓰기식 버전 복원, 첨부 `preview`/`download` 중 한쪽만 거는 발행 게이트, 소프트 삭제 재도입
4. 작업 위치: `modules/_bundled/sirsoft-page` — 활성 디렉토리 직접 수정 금지
5. 반영: `php artisan module:update sirsoft-page --force`
```

## 1. 이 확장은 무엇인가

<!-- @intent START -->
회사소개·이용약관·개인정보처리방침처럼 **고정된 주소를 갖는 단일 문서**를 관리하는 모듈입니다.
게시판이 "여러 글이 목록을 이루는 것"이라면 이 모듈은 "글 하나가 곧 하나의 주소"이며, 그
차이가 설계의 대부분을 설명합니다 — 목록·댓글·신고·카테고리가 없고 대신 **slug 와 버전 이력**이
있습니다.

**소유 범위는 관리자 CRUD, 공개 조회 API, 그리고 화면 노출(1.4.0)입니다.** 레이아웃 4개가 전부 관리자 화면이며,
방문자가 보는 페이지 화면은 템플릿(`sirsoft-basic`)이 `GET /pages/{slug}` 를 호출해 그립니다.

**화면 노출(1.4.0)은 방침 전환입니다.** 1.3.x 까지 이 모듈은 다른 화면에 무엇도 주입하지 않았고, 페이지 내용을
다른 화면에 보이려면 그 화면을 가진 쪽이 공개 API 를 불러야 했습니다. 그러면 운영자가 홈에 회사 소개 한 칸을
넣는 데에도 템플릿 소스를 고쳐야 합니다. 1.4.0 부터는 **운영자가 관리자 화면에서 지정한 자리에 한해** 이 모듈이
조각을 주입합니다. 자리는 사용자 템플릿의 확장점이고, 자리 목록은 필터로 모으므로 다른 확장이 더할 수 있습니다.
콘텐츠를 어디에 내보낼지와 그 설정 화면을 콘텐츠를 가진 모듈이 함께 제공한다는 방향입니다(템플릿 설정에 스위치를
더하지 않습니다 — 그러면 모듈을 꺼도 그 칸이 남습니다).

**설계 원칙 셋**:

1. **모든 수정이 버전을 남긴다.** 저장할 때마다 `page_versions` 에 스냅샷이 쌓이고
   `current_version` 이 올라갑니다. 과거 버전으로 되돌리는 것도 **덮어쓰기가 아니라 새 버전
   생성**입니다(복원 후 `current_version` 이 또 1 증가) — 되돌린 사실 자체가 이력에 남아야
   하기 때문입니다.
2. **소프트 삭제를 쓰지 않는다.** 초기 스키마에는 있었지만 마이그레이션 두 개
   (`2026_06_29_*`)로 걷어냈습니다. slug 가 주소이므로, 지운 페이지가 보이지 않게 남아 있으면
   같은 slug 를 다시 쓸 수 없습니다. 되돌리기의 책임은 삭제가 아니라 버전 이력이 집니다.
3. **검색·SEO 는 코어에 붙는다.** 이 모듈은 자기 검색 화면을 만들지 않고 코어 통합 검색
   (`core.search.*` 훅 3종)에 페이지를 얹으며, 봇 화면 캐시도 코어 SEO 가 관리합니다.

**의도적으로 하지 않는 것**: 관리자 설정 화면(첨부 제한은 파일 설정이며 UI 가 없습니다)·
알림·브로드캐스트·미들웨어, 운영자가 지정하지 않은 자리로의 주입, 페이지를 두루 훑는 공개 목록 API,
약관·개인정보 같은 문서 자리의 공용 레지스트리(그 주소는 쓰는 쪽 — 템플릿 설정, 플러그인 설정 — 이 각자 보관합니다).
<!-- @intent END -->

## 2. 디렉토리 지도

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `module.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json·composer.json 동기화 |
| `module.php` | 진입 클래스 (선언형 표면 SSoT) | 표면 변경 시 `ext:docgen` 재실행 + 코어 최소 버전 검토 |
| `src/Http/Controllers/` | 컨트롤러 | API 표면 변경 시 `api:docgen` 재실행 |
| `src/Http/Requests/` | FormRequest (검증 SSoT) | 검증 규칙은 Service 가 아니라 여기에 둔다 |
| `src/Http/Resources/` | API 리소스 | 목록 응답은 화면이 실제로 그리는 것만 싣는다 |
| `src/Services/` | 비즈니스 로직 | Repository 인터페이스 주입 (구체 클래스 금지) |
| `src/Repositories/` | 데이터 접근 | 목록 쿼리는 컬럼 프루닝·정렬 화이트리스트 확인 |
| `src/Models/` | Eloquent 모델 | 스키마 변경 시 마이그레이션 + 업그레이드 스텝 동반 |
| `src/Listeners/` | 훅 리스너 | Repository 경유 (Model·DB 파사드 직접 접근 금지) |
| `src/Enums/` | 상태·타입·분류 | 문자열 리터럴 대신 Enum 을 SSoT 로 둔다 |
| `src/routes/` | 라우트 | 모든 라우트에 `name()` 필수 |
| `src/lang/` | 백엔드 다국어 | ko·en 동시 반영 + 번들 ja 팩 동기화 |
| `database/migrations/` | 마이그레이션 | 한국어 comment + `down()` 필수, 기설치본은 업그레이드 스텝으로 백필 |
| `database/seeders/` | 시더 | composer autoload 등록 + `extension:update-autoload` |
| `upgrades/` | 업그레이드 스텝 | DB·설정 구조 변경 시 작성 (모듈/플러그인 전용) |
| `resources/layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan module:update sirsoft-page --force` (빌드 불필요) |
| `resources/routes/` | 라우트 → 레이아웃 매핑 (분할) | `php artisan module:update sirsoft-page --force` |
| `resources/js/` | 프론트 엔트리·핸들러 | `php artisan module:build` → `php artisan module:update sirsoft-page --force` |
| `resources/extensions/` | 다른 확장 레이아웃에 주입하는 조각 | `php artisan module:update sirsoft-page --force` |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan module:update sirsoft-page --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `config/` | 확장 config | 설정 기본값은 settings 스키마와 어긋나지 않게 |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan module:update sirsoft-page --force` |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan module:update sirsoft-page --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
<!-- @generated:directory-map END -->

## 3. 핵심 흐름

<!-- @intent START -->
**페이지 저장 → 버전 적재**: `Admin\PageController` → `Store`/`UpdatePageRequest`(slug 유일성·
다국어 제목) → `PageService::create()`/`update()`(`before_*` → `filter_*_data` → `after_*`) →
`PageRepository` 로 `pages` 갱신 + **같은 트랜잭션에서 `page_versions` 스냅샷 적재 +
`current_version` 증가**. 이후는 리스너 레인입니다 — `PageActivityLogListener`(활동 로그) ·
`SeoPageCacheListener`(봇 화면 캐시 무효화)가 `after_*` 를 받아 처리합니다.

**버전 복원**: `POST /admin/pages/{page}/versions/{versionId}/restore` →
`PageService::restoreVersion()` → 그 버전의 `title`/`content`/`content_mode`/`seo_meta` 를
현재 페이지에 쓰고 **`current_version` 을 다시 +1** 한 뒤 스냅샷을 한 번 더 남깁니다. 그래서
"3번 버전으로 되돌림"은 3번이 되는 것이 아니라 3번의 내용을 담은 5번이 생기는 것입니다.

**첨부 업로드 → 공개 서빙**: `Admin\PageAttachmentController` → `UploadPageAttachmentRequest`
(설정 `attachment.max_size_mb` · `allowed_types`) → `PageAttachmentService`
(`before_upload` → `filter_upload_file` → `after_upload`, 개수 상한 `attachment.max_count`
초과 시 `AttachmentLimitExceededException`) → 저장. 공개 서빙은 `PublicPageAttachmentController`
가 **해시**로 받습니다(`/pages/attachment/{hash}`, `/preview`) — 순번 ID 를 노출하지 않기
위한 선택이며, 그래서 이 두 경로는 각각 발행 상태 게이트를 **자기 자리에서** 확인해야 합니다.

**편집기 본문 미디어**(`page_attachments.collection = content_media`): 흐름은 코어 골격
`AbstractContentMediaService` 를 상속한 `PageContentMediaFlow` 가 돌리고, 페이지 몫(행 표·게이트·제거
정책)은 어댑터 `Services/ContentMedia/PageContentMediaStore` 가 답합니다. 호출자는 진입점
`PageContentMediaService` 를 씁니다. 페이지 저장 트랜잭션 안에서 연결 → 복제 → 제거 순서로 맞추고, 본문에서
빠진 것은 **어느 버전 본문도 참조하지 않을 때만** 지웁니다 — 버전 복원이 미디어를 되살릴 수 있어야 하므로
버전이 참조하면 페이지에 붙인 채 두고 페이지 삭제 때 정리합니다. 버전 복원도 복원 본문을 정규화·동기화한 뒤
스냅샷을 남깁니다. 편집기 업로드 계약은 `GET admin/content-media/target`(표준 계약 엔드포인트)으로 냅니다.

**화면 노출(1.4.0)**: 운영자가 「페이지 › 화면 노출」 탭이나 페이지 수정 화면의 「화면 노출」 카드에서 페이지를 자리에
올립니다 → `Admin\PagePlacementController` → `Store`/`Update`/`Reorder`/`Bulk`/`SavePagePlacementsForPageRequest`
(상한·중복·미등록 자리는 `PlacementLimitRule`) → `PagePlacementService`(`placement.before_*` → 저장 → `after_*`) →
`page_placements`. 사이트 쪽은 자리 조각(`resources/extensions/home_content_top`·`home_content_bottom`)이 공개 API
`GET /placements?position=` 를 불러 `sirsoft-page.PageSection` 으로 그립니다. 공개 응답은 자리와 언어마다 60초 캐시하고,
`PlacementCacheListener` 가 배치·페이지 변경 훅에서 저장한 요청 안에(커밋 뒤) 비웁니다. 자리 목록은
`PlacementPositionRegistry` 가 필터 `sirsoft-page.placement.registered_positions` 로 모으며, 내장 2자리도
`BuiltinPlacementPositionListener` 가 같은 필터로 등록합니다. 다른 확장이 더한 자리는 `PlacementOutputListener` 가
레이아웃을 낼 때 내장 조각과 같은 출력으로 채웁니다(상세 [docs/extension-points.md](docs/extension-points.md)).

**공개 조회**: `PublicPageController::show(slug)` — `optional.sanctum` 이라 비로그인도
접근하며, 미발행 페이지는 **읽기 권한을 가진 운영자에게만 미리보기로** 열리고 그 외에는
404 입니다. 첨부 서빙 두 경로도 같은 판정을 각자 재적용합니다. 페이지를 두루 보는 목록 API 는 없습니다(페이지는
목록을 이루지 않습니다). 화면 노출 공개 API 는 운영자가 자리에 골라 올린 것만 돌려주므로 성격이 다릅니다 — 미발행
페이지는 조회 권한자에게도 내보내지 않습니다(홈은 비회원 화면이고, 미리보기는 `/page/{slug}` 상세의 몫입니다). 통합 검색 결과에 페이지가 섞이는 것은 `SearchPagesListener` 가 코어
검색 훅에 응답을 얹기 때문입니다.
<!-- @intent END -->

## 4. 확장점

<!-- @generated:extension-points-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 확장점 | 수 | 상세 |
|---|---|---|
| 발행 훅 | 38개 | [발행 훅](docs/extension-points.md#발행-훅) |
| 구독 훅 | 32개 | [구독 훅](docs/extension-points.md#구독-훅) |
| 훅 리스너 | 9개 | [훅 리스너](docs/extension-points.md#훅-리스너) |
| 레이아웃 확장 | 2개 | [레이아웃 확장](docs/extension-points.md#레이아웃-확장) |
| 미들웨어 | 0개 | [미들웨어](docs/extension-points.md#미들웨어) |
| 브로드캐스트 채널 | 0개 | [브로드캐스트 채널](docs/extension-points.md#브로드캐스트-채널) |
| 스케줄 | 1개 | [스케줄](docs/extension-points.md#스케줄) |
| 알림 정의 | 0개 | [알림 정의](docs/extension-points.md#알림-정의) |
<!-- @generated:extension-points-summary END -->

<!-- @intent START -->
발행 훅은 `page`·`attachment` 두 도메인의 3단 패턴(`before_*` → `filter_*_data` → `after_*`)과, 1.4.0 에 더한
`placement` 도메인(`before_*`·`after_*` 의 create·update·delete·reorder, 공개 항목 필터, 자리 등록 필터, 요청별
검증 규칙 필터)이 거의 전부입니다. 그 밖의 것 넷만 성격이 다릅니다:

| 훅 | 무엇을 열어 주는가 |
|---|---|
| `page.filter_content_thumbnail` | 본문에서 대표 이미지를 뽑는 규칙. 본문 형식이 특이한 사이트가 자기 방식으로 바꿀 수 있습니다 |
| `search.page.index_should_update` | 어떤 변경에 검색 색인을 다시 태울지. 색인 비용이 큰 설치가 조건을 좁히는 자리입니다 |
| `attachment.filter_upload_file` | 업로드 파일을 저장 전에 가공(리사이즈·변환) |
| `placement.registered_positions` | **공개 확장 계약** — 페이지를 내보낼 자리 목록. 다른 확장이 자리를 더합니다(`key`·`label`·`order`·`limit`). 이름과 인자 모양은 마이너에서 바꾸지 않습니다 |

**구독 방향이 이 모듈의 성격을 더 잘 보여줍니다.** 대부분은 자기 훅이고, 바깥을 향하는 것은 여섯입니다 —
코어 레이아웃 확장 적용 뒤(`core.layout_extension.after_apply`)에 등록된 자리를 채우고, 코어 검색 3종(`core.search.results` · `build_response` ·
`index_validation_rules`)에 페이지 결과를 얹고, 코어 활동 로그 1종에 설명 변수를 제공하며,
`sirsoft-ckeditor5.image.filter_reference_sources` 로 편집기가 고를 수 있는 이미지 출처에
페이지 첨부를 더합니다.

이들은 전부 **상대가 없으면 발화하지 않을 뿐**이라 manifest 의존에 없습니다. 대신 상대가 훅
이름을 바꾸면 예외 없이 조용히 끊기므로, 코어 검색이나 ckeditor5 를 손댈 때는 이 구독이 함께
확인 대상입니다.

미들웨어·브로드캐스트 채널·알림은 0개입니다. 레이아웃 확장은 화면 노출 조각 2개이며, 운영자가 자리에 올린 항목이
없으면 아무것도 그리지 않습니다.
<!-- @intent END -->

## 5. 수정 시 동반 의무

- [ ] `_bundled` 에서만 수정하고 `php artisan module:update sirsoft-page --force` 로 반영
- [ ] manifest version 상향 시 `package.json` · `package-lock.json` · `composer.json` 동기화 + CHANGELOG 기재
- [ ] 스키마 변경 시 마이그레이션(한국어 comment + `down()`) + 기설치본 백필용 업그레이드 스텝
- [ ] 발행 훅 추가·이름 변경 시 `php artisan ext:docgen` 재실행 (구독하는 확장의 계약이 바뀝니다)
- [ ] API 표면 변경 시 `php artisan api:docgen --scope=module:sirsoft-page` 재실행 + `docs/api/**` 갱신
- [ ] 레이아웃은 `.g7.html` 을 고치고 `php artisan layout:decompile <경로> --sync` 로 짝 `.json` 을 다시 굽는다 (짝을 굽지 않으면 화면에 반영되지 않음) — 클래스를 새로 쓰지 않았으면 빌드 없이 update 만, 새 클래스(`page:` 유틸리티·`page-*`)를 쓰면 `module:build` 로 자기 CSS 를 다시 만든다(「화면 클래스 규약」)
- [ ] 다국어 키 추가 시 ko·en 동시 반영 + 번들 ja 언어팩 증분 동기화
- [ ] 다국어 값(JSON 다국어 컬럼·설정)을 표시용으로 고를 때는 `App\Support\LocalizedValue::pick($value)` — 요청 언어 → 사이트 기본 언어 → 영어 순(7.1.1, 공개 #148). `['ko']`·`config('app.fallback_locale')` 고정 대체는 강제 검사(`tests/Unit/I18n/MultilingualValueFallbackGuardTest.php`)가 막는다
- [ ] 페이지 저장 경로를 추가·변경했다면 버전 스냅샷 적재와 `current_version` 증가가 같은 트랜잭션에 있는지 확인
- [ ] 첨부를 내보내는 경로를 추가하면 발행 상태 게이트를 그 자리에서 재적용 (부모에서 한 번 판정하고 끝나지 않는다)
- [ ] 코어 검색·SEO·ckeditor5 의 훅 이름이 바뀌면 이 모듈의 구독 5종이 조용히 끊기므로 함께 확인
- [ ] 첨부 제한(`attachment.*`)은 `config/settings/defaults.json` 이 SSoT — 서비스에서 리터럴로 재클램프하지 않는다
- [ ] 활동 로그 항목을 추가하면 코어 `lang/{ko,en}/activity_log.php` 의 action 라벨·description 과 번들 ja 팩까지 동반
- [ ] 화면 노출 자리 조각(`resources/extensions/home_content_top`·`home_content_bottom`)은 **두 문자열(자리 키, 데이터 소스 id `pagePlacementsTop`/`pagePlacementsBottom`)과 주석 말고는 같게** 유지 — `PlacementFragment` 가 `home_content_top` 을 원본으로 읽어 그 두 문자열만 바꿔 다른 확장의 자리 조각을 만든다. 조각 안 노드 id 는 데이터 소스 id 로 시작하고, 본문 틀 노드 이름은 `sirsoft-page.PageSection` 이어야 한다(출력 리스너가 이 이름으로 「이미 채운 자리」를 가린다)
- [ ] 배치나 페이지를 바꾸는 저장 경로를 더하면 `placement.after_*`·`page.after_*` 훅이 발화하는지 확인 — 공개 캐시(60초)는 이 훅으로만 즉시 비워진다. 훅 없이 행을 바꾸면 사이트 화면이 최대 60초 늦는다
- [ ] 페이지를 지우는 경로를 더하면 `page_placements` 도 명시적으로 지운다(DB CASCADE 는 안전망) + 캐스케이드 대장 갱신
- [ ] 레이아웃·컴포넌트·`data_source` 를 건드렸다면 [`docs/editor-spec.md`](docs/editor-spec.md) 의 동반 의무 표를 따라 `editor-spec.json` 을 함께 갱신 — 샘플이 없는 `data_source` 는 편집기 캔버스에서만 빈 화면이 되고 실제 화면은 정상이라 오류도 경고도 남지 않는다. 반영은 `php artisan module:update sirsoft-page --force`
- [ ] 사람이 입력했거나 바깥에서 받은 값(페이지 제목·작성자 이름 등)을 화면에 그리는 바인딩은 `{{raw:…}}` 로 적는다 — 붙이지 않으면 값에 든 `$t:` 문구가 번역되어 원문과 다르게 보인다. 한 글자열에 이어 쓰지 말고 한 식으로 합친다 ([데이터 바인딩과 다국어](../../../docs/frontend/data-binding-i18n.md))
- [ ] 화면 부품(TSX)에서 사이트 안 주소나 API 주소를 만들 때는 [`resources/js/apiUrl.ts`](resources/js/apiUrl.ts) 의 `sitePath`·`apiUrl` 을 쓴다 — 하위 폴더에 설치한 사이트의 폴더 이름을 붙인다. 이 파일은 게시판 모듈과 같은 사본이라 한쪽만 고치지 않는다

## 6. 금지 패턴

<!-- @intent START -->
| 금지 | 올바른 사용 | 이유 |
|---|---|---|
| 페이지를 저장하면서 버전 스냅샷 적재를 건너뛰기 | `PageService` 의 저장 경로를 거친다 (스냅샷 + `current_version` 증가가 같은 트랜잭션) | 버전이 빠진 수정은 되돌릴 수 없다. 소프트 삭제를 걷어낸 뒤로 **되돌리기 수단이 버전 이력뿐**이다 |
| 버전 복원을 현재 행 덮어쓰기로 구현 | 복원도 새 버전을 만든다 (`current_version` +1 후 스냅샷) | 되돌린 사실이 이력에서 사라지면 "누가 언제 무엇으로 되돌렸는가"를 추적할 수 없다 |
| 첨부 공개 서빙(`download`)에만 발행 상태를 확인하고 `preview` 는 그대로 노출 | 두 경로 모두 같은 게이트를 재적용 | 한쪽만 막으면 같은 파일이 형제 엔드포인트로 새어나간다 |
| 첨부 URL 을 순번 ID 로 조립 | 해시 경로(`/pages/attachment/{hash}`) | ID 노출은 다른 페이지의 첨부를 훑을 수 있는 열쇠가 된다 |
| 본문에서 빠진 본문 미디어를 버전 참조와 상관없이 지우기, 또는 버전 복원에서 본문 미디어 동기화를 건너뛰기 | 제거는 어댑터 `handleRemoved`(버전 참조가 없을 때만 골격 `$purge`), 복원은 `normalizeContent` → `syncWithContent` 뒤 스냅샷 | 이전 버전으로 복원하면 이미지가 깨진다 — 되돌리기 수단이 버전 이력뿐인 도메인이다. 다른 페이지 소유 미디어가 섞인 버전은 복원 때 복제해야 원본이 지워져도 남는다 |
| 본문 미디어 파일을 주입 저장소(지금 기본 디스크)로 직접 읽고·지우기 | 골격의 `storageFor($row)`(행에 기록된 `disk`, `RowDiskStorage`)를 거친다 | 운영자가 기본 디스크를 바꾸면 옛 행이 404·복제 실패·파일 잔존이 된다 |
| 소프트 삭제를 다시 도입 | 삭제는 실삭제, 되돌리기는 버전 이력 | 지운 페이지가 남아 있으면 같은 slug 를 다시 쓸 수 없고, slug 는 이 도메인에서 주소 그 자체다 |
| 첨부 개수·용량 상한을 서비스에 리터럴로 재클램프 | 설정(`attachment.*`) 을 읽고 검증은 FormRequest 에 둔다 | 이중 클램프가 생기면 설정을 올려도 반영되지 않는다 |
| 페이지 목록을 만들기 위해 공개 목록 API 를 추가 | 목록이 필요하면 게시판 모듈을 쓴다 | 페이지는 "주소 하나 = 문서 하나" 도메인이다. 목록을 들이면 게시판과 역할이 겹치면서 둘 다 애매해진다. **화면 노출 공개 API(`GET /placements?position=`)는 이 금지에 걸리지 않는다** — 페이지를 두루 훑지 않고 운영자가 그 자리에 골라 올린 것만 돌려준다(1.4.0) |
| 화면 노출 공개 API 에 검색·쪽나눔·「전체 자리」 조회를 더하거나, 미발행 페이지를 미리보기로 내보내기 | 자리 키 하나를 받아 그 자리의 켜진·발행된 항목만 낸다 | 조건을 넓히면 위의 공개 목록 API 가 된다. 홈은 비회원 화면이라 미리보기 분기가 캐시에 섞이면 미발행 본문이 새어 나간다 |
| 내장 자리(홈 본문 위·아래)를 레지스트리 밖에서 특별 취급(상수 목록, 전용 분기) | 내장도 `BuiltinPlacementPositionListener` 가 같은 필터로 등록한다 | 내장에 특권을 주면 다른 확장의 자리 경로가 실제로는 돌지 않게 된다 |
| 등록되지 않은 자리의 배치 행을 정리(삭제)하는 코드 | 지우지 않고 공개 응답에서만 뺀다(관리 탭 끝 「등록되지 않은 위치」에서 운영자가 확인하고 뺀다) | 자리를 더한 확장을 잠깐 껐다고 운영자가 올린 목록이 사라지면 안 된다 |
| 상한(5)을 규칙이나 화면에 숫자로 박기 | `PlacementPositionRegistry::limitFor()`(자리 정의의 `limit`, 없으면 5) | 자리마다 상한이 다를 수 있다. 박아 두면 1개만 받는 자리를 더할 때 마이그레이션 없이 못 더한다 |
| 화면 노출 설정이나 문서 주소를 템플릿 설정으로 옮기기 | 노출 설정은 이 모듈(`page_placements`)이, 문서 주소는 쓰는 쪽이 각자 보관 | 템플릿 설정은 활성 모듈을 보지 않아 모듈을 꺼도 칸이 남고 저장까지 된다 |
| 요청의 `temp_key` 를 형식 검증 없이 `temp/{temp_key}` 경로에 넣거나, 임시 첨부가 없는데도 그 디렉토리를 `deleteDirectory` | `ValidatesTempKey`(UUID 만) + 조회된 임시 첨부가 있을 때만 이동·정리 | 페이지 첨부는 basePath 없이 저장해 게시판보다 얕다 — 순회 키 한 단계로 모듈 저장소 루트에 닿는다 (게시판 KVE-2026-2349 와 같은 패턴) |
| 임시 첨부를 본경로로 옮긴 뒤 임시 디렉토리 정리(`deleteDirectory('attachments', 'temp/{temp_key}')`)의 예외를 그대로 던지게 두기 | `PageAttachmentService::linkTempAttachmentsWithMove()` 처럼 정리만 `try/catch` 로 감싸 경고 로그(`페이지 임시 첨부 디렉토리 정리 실패`)를 남기고 연결 결과는 그대로 반환 | 정리는 부수 작업이다. 막 옮긴 대용량 파일을 운영체제가 잠시 붙잡고 있으면 디렉토리 순회가 lstat 오류를 던져 페이지 저장 전체가 500 으로 되돌아가고 파일·DB 경로가 어긋난다(게시판과 같은 구조). 정리에 실패해 남는 것은 빈 임시 디렉토리뿐이다 |
<!-- @intent END -->

## 7. 테스트 실행

<!-- @generated:test-commands START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 개수 | 위치 |
|---|---|---|
| PHPUnit | 80개 | `modules/_bundled/sirsoft-page/tests` |
| Vitest | 29개 | `vitest.config.ts` |
| Playwright | 9개 | `tests/Playwright` |
| 시나리오 매니페스트 | 84개 | `tests/scenarios` |

기저 TestCase: `tests/ModuleTestCase.php` — 확장 테스트는 이 클래스를 상속합니다 (`Tests\TestCase` 직접 상속 금지).

```bash
# PHPUnit (변경 범위만) (Bash)
php vendor/bin/phpunit modules/_bundled/sirsoft-page/tests --filter='<대상클래스>'

# Vitest (확장 디렉토리에서) (PowerShell)
cd modules/_bundled/sirsoft-page && powershell -Command "npm run test:run -- <대상>"

# Playwright E2E (확장 디렉토리에서) (Bash)
cd modules/_bundled/sirsoft-page && npm run test:e2e -- specs/<대상>.spec.ts

```

무필터 전체 실행은 금지되어 있습니다 — 변경 범위에 걸리는 대상만 지정해 실행합니다.
<!-- @generated:test-commands END -->

## 8. 문서 목차

<!-- @generated:docs-index START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 문서 | 내용 | 상태 |
|---|---|---|
| [docs/README.md](docs/README.md) | 문서 통합 목차와 실측 집계 | ✅ |
| [docs/architecture.md](docs/architecture.md) | 설계 의도·계층 지도·디렉토리 맵 | ✅ |
| [docs/extension-points.md](docs/extension-points.md) | 발행/구독 훅·미들웨어·채널·스케줄 | ✅ |
| [docs/data-model.md](docs/data-model.md) | 모델·소유 테이블·마이그레이션·Enum | ✅ |
| [docs/settings.md](docs/settings.md) | 설정 스키마·권한·메뉴·라우트·의존 관계 | ✅ |
| [docs/frontend.md](docs/frontend.md) | 레이아웃·액션 핸들러·전역 진입점·에셋 | ✅ |
| [docs/editor-spec.md](docs/editor-spec.md) | 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 | ✅ |
| [docs/api/](docs/api/README.md) | API 레퍼런스 (엔드포인트별 파라미터·응답 필드) | ✅ |
| [CHANGELOG.md](CHANGELOG.md) | 변경 이력 | ✅ |
<!-- @generated:docs-index END -->

## 화면 클래스 규약 — 이 모듈이 자기 CSS 를 싣는다

관리자 레이아웃은 **템플릿 CSS 에 기대지 않는다.** 모든 클래스는 이
모듈 앞글자를 쓰고, 규칙은 이 모듈의 `dist/css/module.css` 에 실재한다(manifest `assets.css.namespace: page`).

1. **배치·색 유틸리티는 `page:` 접두 Tailwind 로 쓴다**(`page:flex page:dark:bg-gray-800`).
   Tailwind 는 이 모듈의 작성 도구일 뿐이고(preflight 없음), `resources/css/main.css` 맨 앞 생성 블록이
   `resources/{layouts,extensions,js}` 를 훑어 쓰인 클래스만 만든다. 새 클래스를 쓰면
   `php artisan module:build sirsoft-page --production` 으로 CSS 를 다시 만들고 update 한다 — 빌드하지 않으면
   그 스타일만 조용히 빠진다. 앞글자 없는 `flex` 를 쓰면 정적 검사가 막는다.
2. **템플릿 의미 클래스는 `page-*` 사본을 쓴다**(`page-btn`·`page-input`·`page-admin-card`).
   정의는 `resources/css/g7-extension.generated.css`(생성 파일, 손으로 고치지 않는다)의 가장 낮은 칸
   `@layer g7-extension` 에 있어 템플릿이 같은 이름을 덮을 수 있다. 템플릿 의미 클래스를 새로 가져오려면
   원래 이름으로 적은 뒤 `node scripts/extension-css/convert-layout-classes.mjs modules/_bundled/sirsoft-page` 를
   다시 돌린다(같은 입력이면 결과가 같다).
3. **이 모듈 고유의 호버·다크 짝과 의미 색은 손 CSS 다** — `resources/css/main.css` 의 생성 블록 아래.
   호버·다크 짝은 층 없이 두고, 의미 색 `page-tone-*` 는 `@layer g7-extension` 안에 둔다(색만 맡는다).
   템플릿 표지 `group` 대신 레이아웃은 `page:group`, 손 CSS 선택자는 `.page\:group` 을 쓴다.
4. **다크 모드는 `page:dark:` 변형이나 중립 표식(`[data-g7-color-scheme="dark"]`)으로 쓴다.** 템플릿 표지
   `.dark` 를 손 CSS 선택자에 쓰지 않는다.

정적 검사가 레이아웃·조각의 클래스 앞글자와 `dist/css` 실재를, CSS 선택자의 앞글자와 `.dark` 사용을 대조한다.
규약 전문은 `docs/extension/module-assets.md` 「확장 CSS 자기 공급 규약」이다.
