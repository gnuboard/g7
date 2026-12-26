# 그누보드7 히어로섹션 플러그인 — 에이전트 가이드

> 이 문서는 이 플러그인을 수정하는 에이전트·확장개발자를 위한 것입니다. 도입 검토·운영 관점은 [README.md](README.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 유형: 플러그인 (sirsoft-hero_section) — 사이트 첫 화면 히어로섹션(메인 배너)의 데이터·관리 화면·사용자 슬라이더 소유
2. 확장 방식: 템플릿은 확장점(`home_hero`·`shop_hero`, 동적 `board_hero`·`product_hero`·`category_hero`)을 두면 자동으로 붙고, 다른 확장은 위치 등록 필터로 위치를 더한 뒤 같은 이름의 확장점만 열면 히어로가 자리를 채우며, 디자인은 `HeroSlider` 컴포넌트 오버라이드로 바꾼다
3. 건드리면 안 되는 것: 노출 상태를 저장하거나 PHP 에서 거르기(조회 시점 SQL 판정이 SSoT) · Repository 밖 쿼리 · 템플릿 소유 화면 직접 수정
4. 작업 위치: `plugins/_bundled/sirsoft-hero_section` — 활성 디렉토리 직접 수정 금지
5. 반영: `php artisan plugin:update sirsoft-hero_section --force`
```

## 1. 이 확장은 무엇인가

<!-- @intent START -->
운영자가 개발자 도움 없이 사이트 홈·쇼핑몰 메인 상단 배너를 바꾸고 기간에 맞춰 예약 노출하게 하는 플러그인이다.

- **소유 경계**: 배너 데이터·관리 화면·사용자 슬라이더 컴포넌트는 이 플러그인이 소유한다. 사용자 템플릿은 자리(확장점)만 연다 — sirsoft-basic 은 `home_hero`(사이트 홈 상단)·`shop_hero`(쇼핑몰 메인 상단)·`board_hero`(게시판 목록)·`product_hero`(상품 상세)·`category_hero`(카테고리 목록). 같은 이름의 확장점을 둔 템플릿이면 어디서든 붙는다. 플러그인을 끄면 확장점 주입이 빠져 즉시 사라진다.
- **위치 목록**: 위치 등록 필터 `sirsoft-hero_section.position.registered_positions`(`PositionRegistry`)가 모은다(위치 키 = 확장점 이름). 히어로가 내장 위치를 먼저 넣고(게시판·이커머스 모듈이 켜져 있으면 동적 위치도), 다른 확장이 같은 필터로 더한다. 동적 위치는 배너가 대상(게시판·상품 등)마다 따로이고, 대상은 해석기(`TargetResolverInterface`)가 화면 값 → 저장 키로 푼다. 템플릿이 선언하는 방식은 쓰지 않는다.
- **등록되지 않은 위치·없는 대상(D7)**: 위치를 더한 확장을 끄거나 대상을 지워도 배너는 지우지 않는다 — 관리자에게만 보이고 사이트에는 나가지 않는다.
- **노출 상태**(노출중·예약·종료·비활성)는 저장하지 않는다. 조회 시점에 기간·사용 여부로 계산하고(cron 없음), 목록 필터·정렬과 공개 노출은 같은 SQL 조건을 쓴다. 시간은 UTC 로 저장·비교하고 사이트 시간대 변환은 입력·표시에서만 한다.
- **다국어**: 제목·설명·버튼 문구·대체 텍스트를 언어별로 저장하고, 비운 언어는 사이트 기본 언어로 대체한다.
- **미디어**: 배너마다 이미지·영상 파일(`media_type`). PC 이미지는 어느 종류든 대표 이미지로 필수다. 유튜브 등 제3자 영상 플랫폼은 받지 않는다(추후 보완 출시 — 재도입 참고는 `docs/frontend.md`). 영상 파일은 이미지 테이블의 `kind=video` 행이고 공개 응답은 범위 요청을 받는다.
- **노출·클릭 성과**: 공개 배너 응답은 방문자 공용 캐시라 서버가 노출을 셀 수 없다 — 슬라이더(`useBannerTracking`)가 실제로 보인 배너(화면 절반 이상, 마운트당 배너별 1회)와 누른 배너를 `POST /track` 으로 알리고, `BannerTrackingService` 가 봇·SEO 렌더·비활성 배너를 거른 뒤 클릭은 IP·브라우저 키로 `click_dedupe_minutes` 동안 1회로 묶어 `hero_section_banner_metrics_daily`(배너 × 사이트 날짜) 에 더한다. 관리자 조회는 `BannerMetricsService`(기간 프리셋·일/월 추이·클릭률). 배너 삭제는 성과 행을 함께 지운다. 노출은 스크립트로 부풀릴 수 있고 throttle(분당 120회/IP)로만 막는다.
- **의도적으로 하지 않는 것**: 관리자별 소유 범위, 휴지통(삭제는 영구), 이커머스 「메인배너 관리」 시안 정리(별도 이슈).
<!-- @intent END -->

## 2. 디렉토리 지도

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `plugin.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json·composer.json 동기화 |
| `plugin.php` | 진입 클래스 (선언형 표면 SSoT) | 표면 변경 시 `ext:docgen` 재실행 + 코어 최소 버전 검토 |
| `src/Http/Controllers/` | 컨트롤러 | API 표면 변경 시 `api:docgen` 재실행 |
| `src/Http/Requests/` | FormRequest (검증 SSoT) | 검증 규칙은 Service 가 아니라 여기에 둔다 |
| `src/Http/Resources/` | API 리소스 | 목록 응답은 화면이 실제로 그리는 것만 싣는다 |
| `src/Services/` | 비즈니스 로직 | Repository 인터페이스 주입 (구체 클래스 금지) |
| `src/Repositories/` | 데이터 접근 | 목록 쿼리는 컬럼 프루닝·정렬 화이트리스트 확인 |
| `src/Models/` | Eloquent 모델 | 스키마 변경 시 마이그레이션 + 업그레이드 스텝 동반 |
| `src/Listeners/` | 훅 리스너 | Repository 경유 (Model·DB 파사드 직접 접근 금지) |
| `src/Enums/` | 상태·타입·분류 | 문자열 리터럴 대신 Enum 을 SSoT 로 둔다 |
| `src/routes/` | 라우트 | 모든 라우트에 `name()` 필수 |
| `database/migrations/` | 마이그레이션 | 한국어 comment + `down()` 필수, 기설치본은 업그레이드 스텝으로 백필 |
| `resources/layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan plugin:update sirsoft-hero_section --force` (빌드 불필요) |
| `resources/routes.json` | 라우트 → 레이아웃 매핑 | `php artisan plugin:update sirsoft-hero_section --force` |
| `resources/js/` | 프론트 엔트리·핸들러 | `php artisan plugin:build` → `php artisan plugin:update sirsoft-hero_section --force` |
| `resources/extensions/` | 다른 확장 레이아웃에 주입하는 조각 | `php artisan plugin:update sirsoft-hero_section --force` |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan plugin:update sirsoft-hero_section --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `config/` | 확장 config | 설정 기본값은 settings 스키마와 어긋나지 않게 |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan plugin:update sirsoft-hero_section --force` |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan plugin:update sirsoft-hero_section --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
| `lang/` | 다국어 | 키 추가 시 ko·en 동시 반영 + 번들 ja 팩 동기화 |
<!-- @generated:directory-map END -->

## 3. 핵심 흐름

<!-- @intent START -->
배너 관리 API·공개 API·활동 로그·공개 캐시, 관리자 화면 3개(목록·등록/수정·환경설정), 사용자 슬라이더와 확장점 주입 조각(`home_hero`·`shop_hero`, 동적 `board_hero`·`product_hero`·`category_hero`)이 있다. 대표 흐름:

1. 배너 등록: `BannerController@store` → `StoreBannerRequest`(기본 언어 제목·기간·링크·PC 이미지) → `BannerService::create`(before/after 훅, 위치 맨 뒤 순서, 임시 이미지 연결) → `BannerRepositoryInterface` → `Banner`.
2. 사용자 화면 노출: 확장점 조각 data-source → `HeroController@show` → `PublicHeroService::forPosition`(캐시, 꺼낼 때 기간 재판정) → `BannerRepository` 상태 조건 → 언어 대체 후 응답.
<!-- @intent END -->

## 4. 확장점

<!-- @generated:extension-points-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 확장점 | 수 | 상세 |
|---|---|---|
| 발행 훅 | 28개 | [발행 훅](docs/extension-points.md#발행-훅) |
| 구독 훅 | 53개 | [구독 훅](docs/extension-points.md#구독-훅) |
| 훅 리스너 | 9개 | [훅 리스너](docs/extension-points.md#훅-리스너) |
| 레이아웃 확장 | 5개 | [레이아웃 확장](docs/extension-points.md#레이아웃-확장) |
| 미들웨어 | 0개 | [미들웨어](docs/extension-points.md#미들웨어) |
| 브로드캐스트 채널 | 0개 | [브로드캐스트 채널](docs/extension-points.md#브로드캐스트-채널) |
| 스케줄 | 1개 | [스케줄](docs/extension-points.md#스케줄) |
| 알림 정의 | 0개 | [알림 정의](docs/extension-points.md#알림-정의) |
<!-- @generated:extension-points-summary END -->

<!-- @intent START -->
- 템플릿: 확장점 `home_hero`·`shop_hero`(동적 `board_hero`·`product_hero`·`category_hero`)를 두면 붙는다. 디자인은 `HeroSlider` 오버라이드로 바꾼다(props 계약은 docs/extension-points.md).
- 다른 확장: 위치 등록 필터로 위치(동적이면 대상 해석기·`route_param` 까지)를 더하고 같은 이름의 확장점을 열면 히어로가 출력 조각을 붙인다(docs/extension-points.md 「위치 등록 필터」·「다른 확장이 위치를 더할 때」). 출력 조각은 내장 조각 파일이 원본이다 — 내장 조각을 바꾸면 `PositionFragment` 시험과 생성 표본(`generated_*.json`)도 함께 맞춘다.
- 다른 확장: `sirsoft-hero_section.banner.*` 훅으로 저장 전후에 끼고, `sirsoft-hero_section.hero.filter_public_banners` 로 노출 목록을 가공한다.
<!-- @intent END -->

## 5. 수정 시 동반 의무

- [ ] `_bundled` 에서만 수정하고 `php artisan plugin:update sirsoft-hero_section --force` 로 반영
- [ ] manifest version 상향 시 `package.json` · `package-lock.json` · `composer.json` 동기화 + CHANGELOG 기재
- [ ] API 표면 변경 시 `php artisan api:docgen --scope=plugin:sirsoft-hero_section` 재실행 + `docs/api/**` 갱신
- [ ] 레이아웃은 `.g7.html` 을 고치고 `php artisan layout:decompile <경로> --sync` 로 짝 `.json` 을 다시 굽는다 (짝을 굽지 않으면 화면에 반영되지 않음) — 빌드 없이 update 만, 신규 Tailwind 클래스는 빌드된 CSS 에 존재하는지 확인
- [ ] 사람이 입력한 값을 화면에 그리는 바인딩은 `{{raw:…}}` 로 적는다. 목록의 검색 입력칸도 같다 — 붙이지 않으면 값에 든 `$t:` 문구가 번역되어 친 글자와 다르게 보인다.
- [ ] 다국어 키 추가 시 ko·en 동시 반영 + 번들 ja 언어팩 증분 동기화
- [ ] 노출 상태 판정을 바꾸면 모델 접근자·Repository 조건·공개 캐시 만료 계산을 함께 고치고 경계 시각 테스트를 돌린다
- [ ] 확장점 이름(`home_hero`·`shop_hero`·`board_hero`·`product_hero`·`category_hero`)과 위치 등록 필터 계약은 다른 템플릿·확장이 쓰는 공개 계약 — 바꾸지 않는다(바꿔야 하면 새 이름 추가 + 옛 이름 유지)
- [ ] 위치 목록이 필요한 곳은 `PositionRegistry` 를 쓴다 — 위치 키를 코드에 고정하지 않는다(기본값 `PositionRegistry::DEFAULT_POSITION` 만 예외). 오래 사는 객체(서비스·컨트롤러)는 레지스트리를 생성자에서 쥐지 말고 쓸 때 꺼낸다

## 6. 금지 패턴

<!-- @intent START -->
| 금지 | 올바른 사용 | 이유 |
|---|---|---|
| 팔레트 엔트리(`editor-spec.json` 의 `componentPalette`)의 `defaultNode` 가 데이터소스를 바인딩하는데 그 소스를 `defaultDataSources` 로 **선언하지 않기** | 그 확장의 정본 조각(`resources/extensions/home_hero`)과 같은 선언을 `defaultDataSources` 에 둔다 | 선언이 없으면 운영자가 편집기에서 블록을 떨궈 놓아도 레이아웃에 그 소스가 없어 `?? []` 로 떨어지고, 노드 조건 `length > 0` 이 늘 거짓이 되어 **배너를 등록해 두어도 블록이 영구히 보이지 않는다**. 팔레트는 노드만 넣고 데이터소스를 만들지 않으므로 선언이 유일한 통로다 |
| 편집기 capability 에 스타일 컨트롤(`styleControls` 의 `width` 등)을 선언하고 컴포넌트가 `style` prop 을 받지 않기 | `style?: React.CSSProperties` 를 선언하고 시각적 루트에 내려 준다 — 루트에 이미 계산한 CSS 변수가 올라가면 그 객체에 합친다(`HeroSlider.tsx`) | `styleProp` 으로 적용되는 컨트롤은 그 prop 으로만 내려온다. 받지 않으면 운영자가 「폭」을 바꿔도 아무 일이 일어나지 않고 이유도 화면에 나오지 않는다 — 선언은 있고 동작은 없는 죽은 컨트롤이다. 가드: `templates/_bundled/sirsoft-basic/__tests__/layouts/popular-searches-widget.test.ts` 가 번들 확장 전량에서 모집단을 파생해 잰다 |
| 노출 상태를 컬럼에 저장하거나 목록을 받은 뒤 PHP 에서 상태로 거르기 | Repository 의 기간 조건 하나로 필터·정렬·공개 노출을 모두 처리 | 저장값은 cron 없이는 낡고, PHP 필터는 총건수·쪽 수를 어긋나게 한다 |
| Service·Controller 에서 `Banner::query()` | RepositoryInterface 메서드 | 계층 규칙(메인테이너 지적) |
| 공개 캐시 만료를 설정 시간으로만 잡기 | min(설정 시간, 다음 시작·종료 시각) + 꺼낼 때 기간 재판정 | 예약 배너가 시작 뒤에도 안 보이거나 종료 뒤에도 보인다 |
| 링크 검증에서 `/` 시작을 모두 내부 경로로 보기 | `//`·`/\` 시작은 거부 | 프로토콜 상대 주소는 외부 사이트로 샌다 |
| `Storage::disk()` 직접 호출 | `StorageInterface`(플러그인 스토리지 드라이버) | 확장 격리·경로 안전 규칙 |
| 운영자가 넣은 링크 주소(`link_url`)를 그대로 `href` 에 넣기 | `resources/js/apiUrl.ts` 의 `sitePath()` 로 사이트 마운트 접두사를 붙인다(멱등, `http(s)://` 바깥 주소는 그대로) | 하위 폴더 설치(`https://host/g7/`)에서 `/shop` 이 사이트 밖으로 간다. `apiUrl.ts` 는 번들 확장 공통 바이트 동일 사본이다 |
| 이미지·영상 주소(`/api/plugins/…/images/{hash}`)를 접두사 없이 조립하거나 응답 값을 그대로 `src`·`poster` 에 넣기 | 서버는 `BannerImage::publicUrl()` 이 `AssetUrl::sitePath()` 로 붙이고, `HeroSlider` 는 받은 주소를 `sitePath()` 로 한 번 더 맞춘다(멱등) | 하위 폴더 설치에서 이미지·영상이 사이트 밖을 불러 깨진다. 접두사 없이 담긴 공개 캐시도 화면에서 맞춰진다 |
| 공개 미디어 응답을 서비스가 만든 스트림·파일 응답 그대로 돌려주기 | 서비스는 서빙 정보만 주고 컨트롤러가 코어 헬퍼(`streamedFileResponseFromMeta`·`fileResponse`)로 낸다 | ETag·304 재검증·캐시 정책·nosniff 가 코어와 갈린다(`FileServingHelperSourceContractTest`) |
| `ini_get`·`glob` 처럼 호스팅이 막을 수 있는 함수를 바로 부르기 | `ExecutionEnvironment::hasFunction()` 으로 먼저 판정하고 대체 경로를 둔다(`UploadLimit::iniSettingBytes()`) | PHP 8 은 막힌 함수를 함수 표에서 지워 호출이 `Error` 다. `@` 는 가드가 아니다 |
| 배너 이미지 주소에 `?size=` 를 손으로 붙이거나, 원본보다 큰 규격을 srcset 후보로 넣기 | 사용자 슬라이더는 `support/thumbnail.ts::responsiveSrcset()`(코어 `G7Core.thumbnail.contentSrcsetWithin(…, { includeOriginal: true })` — 원본보다 작은 후보 + 원본, PC·모바일 각자. 그 함수가 없으면 srcset 없음 — 후보를 직접 거르지 않는다), 관리 목록은 확장 규격 `thumb('sirsoft-hero_section.list')` 파이프(가로 240 가로만 맞춤, `ThumbnailRegistrationListener::addPreset` 이 `core.thumbnail.filter_presets` 로 등록 — 정사각 `sm` 은 3:1 배너 가운데만 남기고 `md` 는 96px 칸에 과하다) | 서버는 원본보다 큰 규격을 키우지 않고 원본을 보내는데 브라우저는 후보 폭을 믿고 고른다. 코어 판정(같은 출처 + 등록 경로)을 건너뛰면 외부 주소에 `size` 가 붙는다 |
| 공개 이미지 썸네일 판정을 서비스 `publicServing()` 안에 넣거나 원본 존재 확인 뒤로 미루기 | 컨트롤러가 해시 조회(게이트) → `?size=` 면 원본 존재 확인 → `ThumbnailResponder::respond()` → 원본 응답 + `markBypass()` 순서로 부른다. 원본 응답은 무파라미터 주소와 같게(1년·`immutable`) 만들고, 썸네일을 요청했는데 원본을 낼 때의 캐시(`immutable` 해제, 유지 시간을 썸네일 응답과 같은 코어 `cache.layout_ttl` 로)는 `markBypass()` 가 맞춘다(컨트롤러에서 따로 줄이지 않는다) | 원본 304 판정이 컨트롤러에 있어 서비스가 썸네일을 돌려주면 원본 검증자로 다시 싸인다. 원본만 지워진 행이 남은 파생본으로 200 이 된다. 유지 시간을 1년으로 두면 규격을 바꿔도 그 `?size=` 주소가 브라우저·CDN 에 1년 동안 원본으로 남는다 |
| 이미 올린 배너 파일을 주입 스토리지(`$this->storage`)로 읽거나 지우기, 행 `disk` 를 날 `withDisk()` 에 넘기기 | 읽기·서빙·썸네일 원본·삭제·전체 정리는 `BannerImageService::storageFor()`(코어 `RowDiskStorage::resolve()`)로 행 disk 를 고른다. 주입 스토리지는 「지금 업로드가 갈 디스크」(`getStorageDiskFor('images')`)일 뿐이다 | 공개 자산 디스크를 켰다 끄면 파일이 디스크마다 흩어진다 — 주입 디스크로 읽으면 옛 행이 404, 고아 disk 로 드라이버를 만들면 무인증 공개 서빙이 500 이다(`RowStorageOrphanDiskParityTest` 가 모집단을 잠근다) |
| 직접 주소(`direct_url`)를 썸네일 기준·캔버스 색 추출·같은 출처 비교에 쓰거나, srcset 축소 후보를 직접 주소로 만들기 | 원본 한 장(`<img src>`·srcset 의 원본 후보·영상 `src`·poster)만 `mediaSrc()`·`responsiveSrcset(url, w, direct)` 로 직접 주소를 쓰고, `?size=` 후보·`sampleImage()`·관리 목록은 `url`(공개 API) | 코어 썸네일 판정은 같은 출처 + 등록 경로만 대상이라 직접 주소에 `?size=` 를 붙이면 원본이 나가고, CDN 이미지는 캔버스를 오염시켜 픽셀을 못 읽는다(제품 결정) |
<!-- @intent END -->

## 7. 테스트 실행

<!-- @generated:test-commands START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 개수 | 위치 |
|---|---|---|
| PHPUnit | 41개 | `plugins/_bundled/sirsoft-hero_section/tests` |
| Vitest | 25개 | `vitest.config.ts` |
| Playwright | 24개 | `tests/Playwright` |
| 시나리오 매니페스트 | 28개 | `tests/scenarios` |

기저 TestCase: `tests/PluginTestCase.php` — 확장 테스트는 이 클래스를 상속합니다 (`Tests\TestCase` 직접 상속 금지).

```bash
# PHPUnit (변경 범위만) (Bash)
php vendor/bin/phpunit plugins/_bundled/sirsoft-hero_section/tests --filter='<대상클래스>'

# Vitest (확장 디렉토리에서) (PowerShell)
cd plugins/_bundled/sirsoft-hero_section && powershell -Command "npm run test:run -- <대상>"

# Playwright E2E (확장 디렉토리에서) (Bash)
cd plugins/_bundled/sirsoft-hero_section && npm run test:e2e -- specs/<대상>.spec.ts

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
