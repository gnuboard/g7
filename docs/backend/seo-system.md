# SEO 페이지 생성기 시스템 (SEO Page Generator)

> 그누보드7 SEO 시스템의 전체 규정 문서 (SSoT)

## TL;DR (5초 요약)

```text
1. SeoMiddleware: 봇 요청 감지 → ?locale= 파라미터 해석 → SeoRenderer가 정적 HTML 생성 (캐시 우선)
2. 봇 감지: jaybizzle/crawler-detect 라이브러리(약 1,000종) + G7 보강 패턴(미커버 3종) + 운영자 커스텀 패턴 + core.seo.resolve_is_bot 훅 — 4-레이어 체인
3. 다국어 SEO: ?locale=en 쿼리 기반 + hreflang 태그 + 다국어 sitemap (supported_locales 2개 이상 시 자동)
4. meta.seo: 레이아웃 JSON에서 SEO 렌더링 대상 선언 (enabled, og, structured_data, vars, page_type, toggle_setting)
5. seo-config.json: 텍스트 추출(text_props), 속성 매핑(attr_map), 허용 속성(allowed_attrs), 컴포넌트→HTML 매핑 — 모두 템플릿 선언
6. 훅 시스템: core.seo.filter_context/filter_og_data/filter_twitter_data/filter_structured_data/filter_meta/filter_view_data + 봇 감지 훅 core.seo.resolve_is_bot
7. 도메인 ownership: 모듈/플러그인이 `seoOgDefaults`/`seoTwitterDefaults`/`seoStructuredData` 메서드로 자기 도메인 OG/Twitter/JSON-LD 를 owned (이커머스 Product, 게시판 Article 등)
8. Sitemap: 스트리밍 writer(유계 메모리)로 비공개 디스크에 분할 커밋(sitemapindex + sitemap-{n}.xml) 후 서빙 — 요청 스레드 생성 없음, 미스 시 잡 디스패치 + stale/503. 증분 저장소(sitemap_urls) + 재생성 모드(SitemapGenerationMode full/auto/incremental) + 진행상황(SitemapProgress, Reverb 실시간/OFF 폴링)
9. Artisan: seo:warmup, seo:clear, seo:stats, seo:generate-sitemap(--rebuild/--mode)
10. Host 비신뢰: 봇 화면의 절대 URL·데이터소스 호출 주소는 요청 Host 가 아니라 APP_URL(SeoUrl) 기준. 동시 미스 렌더는 사이트 전체 상한(max_concurrent_renders) 안에서만
```

> 개발자 화면(`routes/custom.php`, 7.2.0+)은 catch-all 을 거치지 않으므로 SEO 렌더를 받지 않는다 — 개발자 HTML 이 곧 봇이 보는 HTML 이다. 봇 판정 표식(`BotDetector::markBotRequest()`)과 방문 통계는 같이 받는다. sitemap 의 `loc` 은 「사용자 화면 URL」(비면 사이트 주소) 기준(`ScreenUrl::toAbsolute()`)이다. [개발자 화면 가이드](../custom-development.md#8-개발자-화면이-잃는-것)

## 아키텍처 개요

```
Request → web.php catch-all → SeoMiddleware (봇 감지)
                                  │
                    ┌─────────────┴─────────────┐
                    │                           │
              [검색 봇]                    [일반 사용자]
                    │                           │
              [캐시 확인]                  기존 SPA 응답
               /        \                (app.blade.php)
            HIT         MISS
             │            │
       캐시 HTML      SeoRenderer 실행
        반환          1. TemplateRouteResolver (URL→레이아웃)
                      2. LayoutService.getLayout() (병합된 JSON)
                      3. DataSourceResolver (API 호출)
                     ─── 훅: core.seo.filter_context ───
                      4. ExpressionEvaluator (바인딩 평가)
                      5. SeoMetaResolver.resolve (배열 형태 og/twitter/structured_data)
                      6. 모듈/플러그인 declaration cascade
                         (seoOgDefaults / seoTwitterDefaults / seoStructuredData)
                     ─── 훅: core.seo.filter_og_data / filter_twitter_data / filter_structured_data ───
                      7. HTML/JSON 재렌더 (renderOgHtml / renderTwitterHtml / renderStructuredJson)
                     ─── 훅: core.seo.filter_meta (통합) ───
                      8. ComponentHtmlMapper (컴포넌트→HTML)
                     ─── 훅: core.seo.filter_view_data ───
                      9. seo.blade.php (최종 HTML — og + twitter + jsonLd 슬롯)
                     10. SeoCacheManager (결과 캐시)
```

## 코어 클래스 및 인터페이스

### Contracts (`app/Seo/Contracts/`)

| 인터페이스 | 용도 |
|-----------|------|
| SeoRendererInterface | SEO HTML 렌더링 |
| SeoCacheManagerInterface | 캐시 저장/조회/무효화 |
| SitemapContributorInterface | 확장별 Sitemap URL 기여 |

> `SeoRendererInterface` 구현과 `SeoCacheRegenerator` 는 요청·큐 작업 단위(`scoped`)로 바인딩된다(7.1.5). 렌더러가 플러그인 설정 서비스를 생성자로 받으므로, 싱글톤이면 큐 워커가 첫 작업의 플러그인 설정을 재시작 전까지 SEO HTML 에 쓴다. 다른 SEO 클래스는 싱글톤이다.

### 코어 클래스 (`app/Seo/`)

| 클래스 | 역할 |
|--------|------|
| SeoRenderer | 전체 렌더링 파이프라인 오케스트레이션 |
| SeoCacheManager | 캐시 관리 (file/redis) |
| BotDetector | User-Agent 기반 봇 감지 |
| ExpressionEvaluator | `{{}}` 바인딩 표현식 평가 |
| ComponentHtmlMapper | 컴포넌트→HTML 태그 매핑 (반복 source 는 `{{ }}` 식이거나 단순 점 경로만 읽는다 — 연산자가 든 식을 중괄호 없이 적으면 행이 나오지 않는다) |
| HtmlSanitizer | 본문 HTML 정화. `sanitizeContent(..., ugcLinks: true)` 면 회원 작성 본문의 링크 rel 을 다시 정한다 — 일반 화면 HtmlContent `ugcLinks` 의 짝(다른 호스트 http(s) → `nofollow ugc`). 같은 사이트 기준은 `app.url` 의 호스트(포트 포함)다 |
| DataSourceResolver | 내부 HTTP API 호출 (주소는 APP_URL 고정, 서명한 렌더 표식 헤더 동봉) |
| SeoRenderRequest | 내부 호출 표식 헤더(`X-G7-Seo-Render`, 앱 키 서명) 생성·판정 — 받는 쪽이 열람 집계에서 뺀다 |
| SeoUrl | 봇 화면 절대 URL·캐시 키 origin 의 단일 출처 (요청 Host 비의존). 계산은 코어 `App\Support\SiteUrl` 에 위임 — [routing.md](routing.md#절대-url-은-사이트-주소로-만든다) |
| TemplateRouteResolver | URL→레이아웃 매핑 |
| SeoMetaResolver | 3계층 캐스케이드 메타 해석 |
| SeoMiddleware | 미들웨어 (봇 감지 → 렌더링) |
| SeoServiceProvider | DI 바인딩 |
| SitemapGenerator | Sitemap 수집기 (정적 화면 → contributor 드레인 → writer 스트리밍, 같은 주소 1회) |
| SeoToggleEvaluator | 레이아웃 `meta.seo.toggle_setting` 판정 — 봇 화면(SeoRenderer)과 사이트맵 정적 화면이 공용 |
| SitemapManager | Sitemap 재생성 오케스트레이션 (모드 분기 + 진행상황 + 훅) |
| SitemapWriter | 자식파일당 in-memory 버퍼 flush + 분할 + atomic commit |
| SitemapFileStore | 디스크 세트 읽기/서빙 (manifest·index·child 응답) |
| SitemapXmlRenderer | XML escape/`<url>` 블록/hreflang 단일 출처 |
| SitemapIndexer | 리소스→sitemap_urls index/deindex (리스너 경유) |
| SitemapProgress | 진행상황 스토어 (phase 기반 + 방송) |
| AbstractSitemapContributor | contributor 브리지 base (getUrls↔getUrlsLazy) |
| SeoInvalidationRegistry | 무효화 규칙 레지스트리 |
| SeoDeclarationCollector | 레이아웃 SEO 선언 수집 |
| SeoCacheStatsService | 캐시 통계 집계 |

### Admin API (`app/Http/Controllers/Api/Admin/SeoCacheController.php`)

| URL | 메서드 | 라우트명 | 설명 |
|-----|--------|---------|------|
| /api/admin/seo/stats | GET | api.admin.seo.stats | 캐시 통계 |
| /api/admin/seo/clear-cache | POST | api.admin.seo.clear-cache | 캐시 삭제 |
| /api/admin/seo/warmup | POST | api.admin.seo.warmup | 워밍업 |
| /api/admin/seo/cached-urls | GET | api.admin.seo.cached-urls | 캐시 URL 목록 |
| /api/admin/seo/sitemap/regenerate | POST | api.admin.seo.sitemap.regenerate | Sitemap 전체 재생성 (큐 예약, mode=full) |
| /api/admin/seo/sitemap/status | GET | api.admin.seo.sitemap.status | Sitemap 생성 진행상황 + realtime_enabled |

## SeoMiddleware 동작 규칙

| 항목 | 값 |
|------|-----|
| 클래스 | `App\Seo\SeoMiddleware` |
| 별칭 | `seo` |
| 등록 위치 | User catch-all 라우트 그룹에만 |
| 금지 | 전역 등록 / Admin 라우트 부착 |

- 봇 감지: `BotDetector` 4-레이어 체인 (아래 "봇 감지 구조" 섹션 참조)
- 렌더링 실패 시: SPA fallback (기존 응답 통과)
- 캐시 키: 사이트 origin(APP_URL) + 경로 + **정규화된** 쿼리(`locale`·`_escaped_fragment_` 제외, 키 순서 정렬, 개수·길이 상한)
- 미스 렌더는 IP 당 분당 상한 안에서만 — 초과분은 SPA + `X-SEO-Cache: BYPASS`(오류가 아니다). 렌더러가 "그릴 게 없음"(null)으로 돌아온 요청은 차감을 되돌린다
- 동시에 진행하는 미스 렌더는 사이트 전체 상한(`max_concurrent_renders`) 안에서만 — 초과분도 SPA + `BYPASS`
- 기본 로케일을 `?locale=` 로 명시한 요청의 301 `Location` 은 요청 Host 가 아니라 APP_URL 기준
- 저장 상한: 경로·언어당 쿼리 변종 수 · 캐시 인덱스 전체 항목 수
- 캐시 HIT/MISS 를 통계에 기록 (IP 당 분당 상한). HIT 의 레이아웃명은 캐시 항목에 함께 저장된 값으로 귀속한다. 모듈 화면이면 모듈 식별자도 함께 기록한다(MISS 는 렌더러가 남긴 값, HIT 는 캐시 항목의 레이아웃 이름에서 되살린 값)

### 없는 문서와 옮겨진 문서

봇 화면은 데이터 API 가 실패해도 대체값으로 그립니다. 그래서 지워진 글의 주소도 200 으로 나가고 캐시에 저장되던 것을 7.2.3 에서 고쳤습니다.

| 데이터 소스 응답 | 선언 | 봇 응답 |
|------|-----|-----|
| 404 | `errorHandling` 의 404 가 오류 화면(`showErrorPage`)을 연다 | **404**. 본문은 그린 화면 그대로, 캐시에 저장하지 않는다 |
| 404 + `errors.redirect_to` | 위와 같음 | **301** + `Location`. 사이트 안 주소일 때만 따르고, 밖의 주소면 404 |
| 404 | 선언 없음 | 종전대로 200 (없어도 되는 조각으로 본다) |
| 403·401·5xx | — | 종전대로 |

- 판정은 `DataSourceResolver::missingContent()` 가 내고 `SeoMiddleware` 가 응답을 정합니다. 캐시 재생성(`SeoCacheRegenerator`)도 같은 판정으로 저장을 건너뜁니다.
- 선언은 조건 분기 안에 있어도 됩니다. 일부 사람에게만 다른 안내를 보이려면 404 처리를 `conditions` 로 나누고 나머지 갈래에서 오류 화면을 엽니다(예: 안내 페이지 `page/show` 는 페이지를 만들 수 있는 관리자에게 「페이지 생성」 안내를, 나머지에게 오류 화면을 보인다). 봇은 비로그인이므로 오류 화면 갈래로 판정됩니다.
- 문서가 옮겨질 수 있는 확장은 상세 API 의 404 응답에 `errors.redirect_to`(`/` 로 시작하는 경로)를 싣고, 화면 레이아웃의 404 처리에서 같은 값으로 `redirect` 하면 사람과 봇이 같은 곳으로 갑니다. 새 위치를 볼 수 없는 사람에게는 싣지 않습니다.

## 확장 레이아웃 이름 규약

모듈·플러그인이 제공하는 레이아웃은 라우트(`routes.json` 의 `layout`)·DB(`template_layouts.name`)·레이아웃 편집기에서
`{확장식별자}.{레이아웃}` **전체 이름**으로 다룹니다(예: `gnuboard7-hello_module.user_memo_list`). 봇 렌더도 이 이름을 씁니다.

| 쓰임 | 이름 |
|------|------|
| 레이아웃 조회(봇 렌더) | 전체 이름 |
| 봇 캐시 항목·캐시 통계의 레이아웃 이름 | 전체 이름 — `seo:clear --layout=`·관리자 캐시 비우기도 이 이름으로 지운다 |
| 훅 컨텍스트 `layoutName` | 확장 식별자를 뗀 이름(기존 값 유지) |
| 훅 컨텍스트 `storedLayoutName` | 전체 이름 |
| 템플릿 레이아웃(점 없는 이름) | 두 이름이 같다 |

- 뗀 이름으로 레이아웃을 찾으면 모듈 화면은 「레이아웃 없음」이 되고, 뗀 이름이 템플릿 레이아웃과 같으면(모듈 `vendor-x.home` → `home`) 템플릿 화면이 그 주소로 렌더됩니다. 그래서 조회와 캐시 이름은 전체 이름입니다.
- 소속 판별 순서: 설치된 모듈 → 설치된 플러그인 → 둘 다 아니면 모듈로 간주.
- 봇 렌더가 레이아웃을 찾지 못하면 `[SEO] Layout load failed` 를 **error** 로 남기고 SPA 로 응답합니다. 로그에는 `url`·`template`·`layout`(전체 이름)·`route_layout_name`(뗀 이름)·`module`·`plugin`·`error` 가 실립니다.
- 플러그인 라우트는 **관리자 템플릿에만 병합**됩니다. 그래서 플러그인이 소유한 사용자 화면은 지금 구조로는 없고, 플러그인 레이아웃의 봇 렌더는 템플릿 `routes.json` 이 점 붙은 플러그인 레이아웃을 직접 지정할 때만 일어납니다(이름 규약은 모듈과 같습니다).
- 모듈 화면 SEO 예시: 번들 Hello 모듈의 `/memos`(`user_memo_list`)가 `meta.seo` 를 선언해 템플릿 `_user_base` 의 기본값(SEO 끔)을 덮습니다.

## 봇 감지 구조

`BotDetector::isBot()` 는 다음 체인을 순서대로 평가합니다 — 어느 레이어에서든 결정이 나면 즉시 반환:

| # | 레이어 | 동작 | 비고 |
| - | ----- | ---- | ---- |
| 1 | `seo.bot_detection_enabled` | false 면 즉시 false | 전역 비활성 |
| 2 | UA 빈 문자열 | false | UA 없는 요청 |
| 3 | `core.seo.resolve_is_bot` 훅 | 결과가 non-null 이면 즉시 결정 | 확장 슬롯 |
| 4 | `seo.bot_detection_library_enabled` (기본 true) | jaybizzle/crawler-detect + G7 보강 + 사용자 패턴을 단일 정규식으로 평가 | 주 경로 |
| 5 | 라이브러리 비활성 시 | `seo.bot_user_agents` stripos 매칭만 | 레거시 모드 |

`?_escaped_fragment_` 쿼리는 봇 신호가 아닙니다. 구글이 2015년에 폐기한 AJAX 크롤링 스킴이라 현대 크롤러는 보내지 않는데, 쿼리 글자 하나로 User-Agent 와 무관하게 누구나 봇 렌더 경로를 태울 수 있는 통로였습니다(KVE-2026-2333/2334/2335 공통 진입점). 봇 화면을 확인하려면 검색엔진 User-Agent 로 요청합니다 — 예: `curl -A 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' https://<사이트>/<경로>`.

### jaybizzle/crawler-detect 통합

- 라이브러리: `jaybizzle/crawler-detect` ^1.3.9 — MIT, 약 1,000종의 검색·링크 미리보기·AI 봇 패턴 + 76종 정상 브라우저 Exclusions
- 유지보수: `composer update`로 상류 패치 흡수 (월 단위 릴리스)
- 확장 지점: `App\Seo\BotDetectorCustomProvider` 가 `CrawlerDetect` 를 서브클래싱하여 `Crawlers` fixture 의 `$data` 배열에 G7 보강 패턴(미커버 3종) + 사용자 입력 패턴(`preg_quote()` 리터럴 이스케이프)을 병합
- G7 보강 패턴 (jaybizzle 미커버, 상류 PR 후 단계적 제거 예정):
  - `kakaotalk-scrap` — 카카오톡 링크 미리보기
  - `Meta-ExternalAgent` — Meta(Facebook) 학습 크롤러
  - `ChatGPT-User` — ChatGPT 브라우징

### `seo.bot_user_agents` 의 역할

운영자가 "추가 봇 패턴" UI 에 입력하는 값. 라이브러리가 놓치는 조직별 봇만 등록. UA 부분 문자열로 처리되며, 라이브러리 정규식 배열에 `preg_quote()` 로 이스케이프 후 병합되므로 정규식 메타문자(`.`, `+`, `?` 등)는 리터럴로 취급.

### 라이브러리 비활성화 (레거시)

`seo.bot_detection_library_enabled = false` 설정 시 라이브러리 경로를 우회하고 `seo.bot_user_agents` stripos 매칭만 수행. 잘 알려진 봇이라도 사용자 목록에 없으면 감지하지 못함.

### 확장 훅 `core.seo.resolve_is_bot`

플러그인이 IP 범위 검증·역방향 DNS·Cloudflare 봇 점수 등을 주입할 수 있는 슬롯:

```php
HookManager::addFilter('core.seo.resolve_is_bot', function ($prev, array $ctx) {
    /** @var \Illuminate\Http\Request $request */
    $request = $ctx['request'];
    $userAgent = $ctx['userAgent'];

    if (ipInGoogleRange($request->ip())) {
        return true;  // 즉시 봇 결정
    }

    return $prev;  // null 반환 시 다음 레이어로 fallthrough
});
```

반환 규약:

- `true` / `false` → 즉시 봇 결정 (체인 종료)
- `null` → 다음 레이어로 진행 (jaybizzle 라이브러리 평가)
- 여러 리스너가 등록되면 `applyFilters` 우선순위 순으로 평가, 마지막 non-null 값이 채택됨

## SeoRenderer `_global` 컨텍스트 주입

SEO 렌더링 시 `_global` 컨텍스트에 프론트엔드 설정 데이터를 주입합니다. Header/Footer 등 공통 영역이 `_global` 경로의 데이터(사이트명, 네비게이션 등)를 참조할 수 있도록 합니다.

### 자동 주입 데이터

| 키 | 소스 | 설명 |
|----|------|------|
| `_global.settings` | `SettingsService` | 코어 프론트엔드 설정 (사이트명, 로고 등) |
| `_global.modules` | `SettingsService` | 활성 모듈 목록 |
| `_global.pluginSettings` | `PluginSettingsService` | 플러그인 설정 데이터 |
| `_global.site_name` | `general.site_name` | 사이트 이름. `resolveLocalizedValue` 통과 (다국어 array 안전) |
| `_global.site_url` | `general.site_url` | 사이트 URL |
| `_global.activeModules` | `ModuleManager::getActiveModules()` | 활성 모듈 식별자 배열 — 사용자 화면의 같은 키와 같은 출처 (코어 7.1.4+). 목록을 못 구하면 키를 싣지 않는다 |
| `_global.activePlugins` | `PluginManager::getActivePlugins()` | 활성 플러그인 식별자 배열 (코어 7.1.4+) |
| `_global.seoDegradedSources` | `SeoRenderer` (데이터소스 호출 결과) | 일시 장애로 받지 못한 데이터 소스 id 배열 (코어 7.2.2+, 모두 받았으면 빈 배열). 레이아웃이 「받지 못함」을 「없음」과 구분하는 데 쓴다 — 받은 응답으로 링크를 거르는 화면은 받지 못했을 때 그 링크를 내지 않는다. 봇 화면에만 있고 사람 화면에는 이 키가 없다 |

레이아웃 가드 `{{_global.activeModules?.includes('id') ?? true}}`(부정 `{{!(… ?? true)}}`)는 봇 화면에서도 브라우저와 같은 값(켜짐 true · 꺼짐 false · 키 없음 true)이 나온다. 이 `_global` 은 데이터소스 `if` 평가에도 쓰여, 꺼진 모듈의 API 는 봇 렌더에서 부르지 않는다. 라우트 자체는 routes.json `requires` 로 거른 결과(공개 routes 응답과 같은 필터)를 쓴다 — [template-routing.md](../extension/template-routing.md#requires--모듈이-꺼지면-라우트-숨기기).

봇 화면 평가기는 `+` 를 JS 와 같게 처리한다 — 한쪽이 문자열이면 잇고 둘 다 수면 더한다(`'/' + (route_path ?? 'shop')` → `/shop`). 값 자리의 `??` 는 null(없는 값)일 때만 오른쪽으로 넘어간다(빈 문자열은 값). 코어 7.1.4+.

seo-config 의 `fields` 모드 항목은 `"if": "{prop}"` 로 props 값이 거짓(`false`·빈 값·`0`)이면 빠지고, `attrs` 는 `"{shopBase}/products"` 처럼 값과 글자를 섞어 쓸 수 있다(코어 7.1.4+).

### site_name SSoT 체인 (다국어 일관성)

`general.site_name` 은 사이트 식별 기준값(SSoT)이며, 다음 경로에서 사용된다. 운영자가 다국어 JSON array 로 저장할 수 있으므로 **모든 경로가 현재 로케일 string 으로 정규화**해야 한다 (array 를 그대로 `(string)`/Blade `e()` 캐스팅하면 "Array to string conversion" TypeError 발생).

| 경로 | 출처 | 정규화 |
|------|------|--------|
| OG `og:site_name` | `seo.og_default_site_name ?? general.site_name` (`SeoMetaResolver`) | `resolveLocalizedValue` ✅ |
| JSON-LD `WebSite.name` / `{site_name}` 치환 | `_global.site_name` ← `general.site_name` (`SeoRenderer::buildGlobalContext`) | `resolveLocalizedValue` ✅ |
| SPA 첫 응답 `<title>` | `config('app.name')` ← `general.site_name` (`SettingsServiceProvider::applyAppConfig`) — 화면이 뜨면 엔진이 제목 규칙으로 바꾼다 | `localizeSettingValue` ✅ |
| 제목 접미사 기본값·탭 제목 | `G7Config.seoTitle.site_name` ← `general.site_name` (`SeoTitleRuleExporter`) | 엔진 `pickLocalized` · 서버 `LocalizedValue::pick` ✅ |
| canonical | URL 기반, site_name 미사용 (`seo.blade.php`) | N/A (무관) |

> **OG 직접입력은 의도된 override**: `seo.og_default_site_name` 에 값을 입력하면 그 값이 우선하고, 비우면 `general.site_name` 을 따른다. admin SEO 탭의 OG 입력칸 라벨/안내가 이 "선택 재정의" 위상을 명시한다. 자동 동기화/칸 제거는 하지 않는다 (drift 는 명시적 override 로 허용).
>
> `resolveLocalizedValue` 의 SSoT 는 `app/Seo/Concerns/LocalizesSeoValues` 트레이트. `SettingsServiceProvider` 는 `register()` 단계(DI 전)라 트레이트 대신 동일 의미의 `localizeSettingValue` 를 인라인한다.

### initGlobal 매핑

데이터소스의 `initGlobal` 설정에 따라 API 응답 데이터를 `_global` 경로에 매핑합니다.

```html
<json key="id">"boards"</json>
<json key="endpoint">"/api/modules/sirsoft-board/boards"</json>
<json key="initGlobal">"boards"</json>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
// 레이아웃 data_source 예시
{
    "id": "boards",
    "endpoint": "/api/modules/sirsoft-board/boards",
    "initGlobal": "boards"
}
```

위 설정은 `boards` API 응답의 `data` 키를 `_global.boards`에 매핑합니다.

| initGlobal 값 | 동작 |
|---------------|------|
| 문자열 (`"boards"`) | API 응답 `data` 키 전체를 `_global.{값}`에 매핑 |
| 객체 (`{ "settingsAbilities": "data.abilities" }`) | API 응답의 특정 경로를 `_global.{키}`에 개별 매핑 |

## 레이아웃 JSON meta.seo 스키마

| 필드 | 타입 | 필수 | 설명 |
|------|------|------|------|
| seo.enabled | boolean | X | SEO 렌더링 활성화 (기본: false) |
| seo.data_sources | string[] | X | SEO 시 사전 로드할 data_sources ID |
| seo.page_type | string | X | 모듈 설정 템플릿 키 결정 (예: `"product"` → `seo.meta_product_title`) |
| seo.toggle_setting | string | X | SEO 활성화 토글 설정 경로 (예: `"$module_settings:seo.seo_product_detail"`) |
| seo.vars | object | X | SEO 변수 선언 — 모듈 설정 title/description 템플릿의 `{key}` 치환용 |
| seo.priority | number | X | sitemap priority (0.0~1.0). 정적 화면 사이트맵 항목에 쓰임 — 범위 밖·숫자가 아니면 0.5 |
| seo.changefreq | string | X | sitemap changefreq (daily/weekly 등). 정적 화면 사이트맵 항목에 쓰임 — 비표준 값이면 weekly |
| seo.og | object | X | Open Graph 메타태그 |
| seo.structured_data | object | X | JSON-LD 구조화 데이터 |

### structured_data 빈 객체 자동 제거

`structured_data`에서 `@type`이 있는 하위 객체 중 **하나라도 빈 값(`""` 또는 `null`)인 필드가 있으면** 해당 객체 전체가 JSON-LD에서 제거됩니다. Google 구조화 데이터 검증기가 필수 필드 누락을 에러로 처리하기 때문입니다.

```json
// 리뷰가 없는 상품 → aggregateRating 자동 제거
"structured_data": {
    "@type": "Product",
    "name": "{{product.data.name}}",
    "aggregateRating": {
        "@type": "AggregateRating",
        "ratingValue": "{{reviews.data.rating_stats.avg ?? ''}}",
        "reviewCount": "{{reviews.data.reviews.total ?? ''}}",
        "bestRating": "5",
        "worstRating": "1"
    }
}
// ratingValue="" → aggregateRating 블록 전체 제거됨
```

- `@type`이 없는 일반 객체는 제거 대상 아님
- 모든 필드가 채워진 경우 정상 출력

### 상속 규칙

| 키 유형 | 병합 전략 | 예시 |
|---------|----------|------|
| 스칼라 (enabled, priority, changefreq, page_type) | 자식 우선 오버라이드 | 부모 `0.5` + 자식 `0.8` → `0.8` |
| 연관 배열 (og, vars, structured_data) | deep merge (array_replace_recursive) | 부모 `og.type` + 자식 `og.title` → 양쪽 보존 |
| data_sources (숫자 배열) | 합집합 + 중복 제거 (permissions와 동일) | 부모 `["stats"]` + 자식 `["product"]` → `["stats", "product"]` |

- 부모 base 레이아웃에서 공통 SEO 기본값 정의 가능 (`enabled: false` + `og.type: "website"`)
- 자식이 `enabled: true`로 오버라이드하여 SEO 활성화
- 3단계 이상 상속 시 각 레벨의 data_sources가 누적됨
- Partial에 meta.seo 정의 금지 (무시됨)
- meta.seo 추가/변경 시 `UpdateLayoutContentRequest` 검증 규칙 동기화 필수

## 화면 제목 규칙 (봇 `<title>` · 사람 브라우저 탭 공통)

검색엔진(봇) `<title>` 과 사람 방문자의 브라우저 탭 제목(`document.title`)은 **한 규칙**으로 정합니다(코어 7.1.5, 템플릿 엔진 engine-v1.86.0).
서버 원본은 `App\Seo\SeoTitleRule`(순수 함수 — `SeoMetaResolver`·`SeoRenderer` 가 사용), 화면 짝은 `resources/js/core/routing/DocumentTitle.ts`
이고, 두 구현은 판정 사례 파일 `tests/Fixtures/seo/title-rule-cases.json` 하나로 같은 답을 잠급니다(서버 `SeoTitleRuleParityTest` · 엔진
`DocumentTitle.parity.test.ts`). 한쪽만 고치지 않습니다.

```
제목 후보 (앞에서부터 처음으로 비어 있지 않고 사이트 이름만이 아닌 값):
1. 리소스 meta_title            — meta.seo.data_sources 소스의 data.meta_title (레이아웃 data_sources 순서)
2. 페이지 seo_meta.title        — data.seo_meta.title
3. meta.seo.title              — 레이아웃 편집기 페이지 설정 「검색 제목」 (식·다국어 허용, 7.1.5)
4. 확장 제목 틀                 — _seo.{page_type}.title (extensions 의 seoVariables + seo.meta_{page_type}_title 치환)
                                   · extensions 미선언이면 라우트 레이아웃 소속 확장의 같은 틀(하위호환)
5. meta.seo.og.title            — 레이아웃 식 평가 결과 ($t: 키·{{식}} 허용)
6. 라우트 meta.title            — routes.json
+ 접미사: 코어 seo.meta_title_suffix (비면 " - {site_name}", {site_name} 은 현재 언어 사이트 이름)
```

| 규칙 | 내용 |
|------|------|
| 사이트 이름뿐인 후보 | 사이트 이름(`general.site_name`)이나 접미사에서 구분자를 뗀 이름과 같은 후보는 건너뜁니다(게시판 목록 기본 틀 `{site_name}` 등). 어느 단계든 같습니다 |
| 접미사 중복 방지 | 제목이 이미 접미사로 끝나거나 「` - `·` \| `·` · `·` – `·` — ` + 사이트 이름」으로 끝나면 다시 붙이지 않습니다(옮겨 온 상품 meta_title 「상품명 - 사이트명」 등 — 데이터를 고치지 않아도 됨) |
| 접미사 공백 | 저장값의 앞 공백이 지워졌어도(TrimStrings) 공백 하나를 복원해 잇습니다 |
| 사이트 첫 화면(`/`) | 사이트 이름만(레이아웃 OG 제목·라우트 제목을 쓰지 않음) |
| 후보가 모두 빔 | 접미사의 구분자를 뗀 값 = 사이트 이름. 사이트 이름도 접미사도 없으면 빈 값 |
| 정리 | 각 후보는 태그 제거·HTML 엔티티 해제·공백 한 칸으로 정리합니다 |
| `og:title` | 레이아웃 `og.title` → 고른 제목 → (제목이 비면) 사이트 이름 |
| 편집기 「검색 제목·설명」 | 레이아웃 편집기 → 페이지 설정 → 검색엔진의 「제목」「설명」(`meta.seo.title`·`meta.seo.description`)은 그 화면의 기본 제목·설명입니다. 상품·게시글·페이지 자체 값이 있으면 그것이 앞서고, 확장 제목·설명 틀과 소셜 공유(og) 값보다는 앞섭니다. 설명 순서는 리소스 `meta_description` → 페이지 `seo_meta.description` → `meta.seo.description` → 확장 설명 틀 → `og.description` → 코어 설명 |
| 확장 제목 틀 | 사이트 이름을 넣지 않습니다(접미사가 붙임). 다국어 값(`{ko, en, …}`)이면 현재 로케일 → 사이트 기본 언어 → 영어 |
| 필수 변수가 빈 확장 제목 틀 | 확장 변수 선언의 `required: true` 변수(상품명·카테고리명)가 비면 그 확장 제목 틀은 후보가 아닙니다(`SeoTitleRule::hasMissingRequired` · 엔진 `hasMissingRequiredSeoVar`). 틀의 고정 글자만 남은 제목(`{product_name} 특가` → 「특가」)을 쓰지 않고 다음 후보로 갑니다 — 화면은 데이터를 받는 동안 라우트 제목입니다. 설명 틀은 그대로 씁니다 |
| 레이아웃 후보 식 | `vars`·`og` 식에서 `$localized(…)` 를 이어 쓸 때는 `??` 가 아니라 `\|\|` 로 잇습니다. 화면 `$localized` 는 빈 값을 빈 글자로 돌려줘 `??` 가 다음 후보로 넘어가지 않습니다(서버는 null 을 그대로 돌려줘 넘어감) — 두 구현이 다른 제목을 냅니다 |

| 페이지 | 기본 제목 (접미사 기본값일 때) |
|--------|------|
| 상품 상세 | 상품 `meta_title` → `{product_name}` → … 예: 「후드 티 - 사이트 이름」 |
| 카테고리 / 검색 결과 / 쇼핑몰 메인 | `{category_name}` / `{keyword_name}` / `{commerce_name}` + 접미사 |
| 게시판 목록 / 글 | `{board_name}` / `{board_name} - {post_title}` + 접미사 (게시판 모음 `{site_name}` 은 건너뛰어 라우트 제목) |
| 페이지 | 페이지 `seo_meta.title` → OG 제목(페이지 제목) + 접미사 |
| SEO 선언 없음·꺼짐 (장바구니·주문서·마이페이지·로그인 등) | 라우트 `meta.title` + 접미사 (봇은 SEO 화면을 받지 않음, 사람 탭만) |

### 사람 브라우저 탭 제목 (엔진)

- 서버는 첫 응답 `<title>` 을 종전처럼 사이트 이름으로 둡니다(`app.blade.php`). 엔진이 화면을 그리며 바꿉니다.
- 엔진은 이동마다 서버에 묻지 않습니다. 부팅 값 `window.G7Config.seoTitle`(`App\Seo\SeoTitleRuleExporter` — 코어 접미사·사이트 이름, 활성 확장의
  `seoVariables()`·`seo.meta_{page_type}_{title|description}` 틀·`source: setting/core_setting` 변수 값만)과 화면 데이터로 계산합니다.
  확장 공개 설정(`frontend_schema` expose)은 넓히지 않습니다.
- 갱신 시점: 이동 시작 즉시 라우트 제목(+접미사) → 새 화면을 그린 뒤 그 레이아웃에 연결해 계산 → 데이터가 올 때마다 **연결한 레이아웃 객체일 때만**
  다시 계산(앞 화면의 늦은 데이터가 덮지 않음) → 언어 전환 재진입에서 다시 계산. 404 는 템플릿 `/404` 라우트 제목.
- 위 규칙은 사용자 템플릿에 적용합니다. 레이아웃 편집기(`/admin/layout-editor/*`)·편집기 미리보기(`__preview__`)는 탭 제목을 바꾸지 않습니다.
- 관리자 템플릿(engine-v1.88.0)은 검색엔진 규칙을 쓰지 않고 「{화면 제목} - {사이트 이름} 관리자」입니다. 화면 제목은 관리자 레이아웃의
  `meta.title`(식·`$t:` 허용), 없으면 라우트 제목입니다. 관리자 셸(`admin.blade.php`)이 `G7Config.seoTitle` 로 사이트 이름과 언어별 접미사
  (`SeoTitleRuleExporter::exportForAdmin` — 코어 문구 `seo.admin_title_suffix`, 지원 언어 전부의 맵)를 넘깁니다. 갱신 시점·앞 화면 늦은 데이터
  무시는 사용자 화면과 같습니다. 값이 없는 옛 서버에서는 셸 제목(`{앱 이름} - Admin`)을 그대로 둡니다.
- `toggle_setting`(확장별 봇 SEO 토글)은 사람 탭 제목에 쓰지 않습니다 — 토글이 꺼져도 탭 제목은 같은 규칙입니다.

- 편집기 봇 미리보기(`renderFromResolved` 직접 호출)는 URL 매핑을 거치지 않습니다. 대신 편집기가 보낸 레이아웃 전체 이름(`layout_name`)으로 그 레이아웃을 쓰는 라우트를 찾아 같은 라우트 제목 대체를 적용합니다(사이트 첫 화면 제외). 레이아웃 이름이 없는 편집(베이스·모달)은 라우트 제목 대체가 없습니다.

## 레이아웃 meta.seo 선언적 설정

SEO 엔진은 특정 모듈/템플릿 지식을 갖지 않습니다. 모든 SEO 변수, 페이지 유형, 토글 설정은 **레이아웃 JSON이 `meta.seo`에 선언**합니다.

### vars — SEO 변수 선언

모듈 설정 title/description 템플릿의 `{key}` 플레이스홀더를 치환할 변수를 선언합니다.

```json
"seo": {
    "vars": {
        "product_name": "{{product.data.name ?? ''}}",
        "product_description": "{{product.data.short_description ?? product.data.description ?? ''}}",
        "commerce_name": "$module_settings:basic_info.shop_name",
        "site_name": "$core_settings:general.site_name",
        "keyword_name": "$query:q"
    }
}
```

#### vars 접두사 문법

| 접두사 | 의미 | 예시 |
|--------|------|------|
| `{{expr}}` | 표현식 (context 데이터) | `"{{product.data.name ?? ''}}"` |
| `$module_settings:` | 모듈 설정 값 (컨텍스트 모듈) | `"$module_settings:basic_info.shop_name"` |
| `$module_settings:ID:` | 모듈 설정 값 (명시적 모듈 ID) | `"$module_settings:sirsoft-ecommerce:basic_info.shop_name"` |
| `$plugin_settings:` | 플러그인 설정 값 (컨텍스트 플러그인) | `"$plugin_settings:basic.payment_name"` |
| `$plugin_settings:ID:` | 플러그인 설정 값 (명시적 플러그인 ID) | `"$plugin_settings:sirsoft-payment:basic.payment_name"` |
| `$core_settings:` | 코어 설정 값 | `"$core_settings:general.site_name"` |
| `$query:` | 쿼리 파라미터 | `"$query:q"` |

- `vars` 미선언 시: 치환 없이 원본 템플릿 반환 (빈 문자열)
- 다국어 객체 반환 시: 현재 로케일 값 자동 해석
- 명시적 확장 ID (`$module_settings:MODULE_ID:key`): `moduleIdentifier`가 null인 템플릿 레벨 레이아웃에서도 특정 모듈 설정 참조 가능

### page_type — 확장 설정 키 결정

모듈/플러그인 설정에서 어떤 meta title/description 템플릿을 사용할지 결정합니다.

```json
"seo": {
    "page_type": "product"
}
```

| page_type | 모듈/플러그인 설정 키 |
|-----------|----------------------|
| `product` | `seo.meta_product_title`, `seo.meta_product_description` |
| `category` | `seo.meta_category_title`, `seo.meta_category_description` |
| `search` | `seo.meta_search_title`, `seo.meta_search_description` |
| `checkout` | `seo.meta_checkout_title`, `seo.meta_checkout_description` (플러그인 예시) |

- `page_type` 미선언 시: Tier 2 (확장 설정 템플릿) 스킵, Tier 1 (코어) fallback 사용
- 모듈 레이아웃 → `g7_module_settings()`, 플러그인 레이아웃 → `g7_plugin_settings()` 사용

### toggle_setting — 확장별 SEO 토글

확장(모듈/플러그인) 관리자 설정에서 특정 페이지의 SEO를 비활성화할 수 있습니다.

```json
// 모듈 레이아웃 예시
"seo": {
    "toggle_setting": "$module_settings:seo.seo_product_detail"
}

// 플러그인 레이아웃 예시
"seo": {
    "toggle_setting": "$plugin_settings:seo.enabled"
}
```

- 설정값이 `false` → SEO 렌더링 건너뜀 (null 반환)
- `toggle_setting` 미선언 → 무조건 활성
- `$module_settings:` / `$plugin_settings:` / `$core_settings:` 접두사 지원
- 명시적 모듈 ID도 지원: `"$module_settings:sirsoft-ecommerce:seo.seo_index"` (템플릿 레벨 레이아웃용)

### 레이아웃 예시

```json
{
    "meta": {
        "seo": {
            "enabled": true,
            "data_sources": ["product"],
            "page_type": "product",
            "toggle_setting": "$module_settings:seo.seo_product_detail",
            "vars": {
                "product_name": "{{product.data.name ?? ''}}",
                "commerce_name": "$module_settings:basic_info.shop_name",
                "site_name": "$core_settings:general.site_name"
            },
            "og": { ... },
            "structured_data": { ... }
        }
    }
}
```

## SEO 렌더러 훅 시스템

확장(모듈/플러그인)이 SEO 렌더링 파이프라인에 개입할 수 있는 Filter 훅 3종.
선언적 커스터마이징(`seo-config.json`, `meta.seo`)으로 불가능한 **런타임 데이터 변환**이 필요한 경우에만 사용.

### 훅 목록

| 훅 이름 | 타입 | 필터 대상 | 위치 |
|---------|------|----------|------|
| `core.seo.filter_context` | Filter | 데이터 컨텍스트 전체 | DataSource 해석 후, 메타 해석 전 |
| `core.seo.filter_og_data` | Filter | OG 데이터 배열 (분기별) | resolveOgData + 모듈 declaration 후 |
| `core.seo.filter_twitter_data` | Filter | Twitter 카드 배열 (분기별) | resolveTwitterData + 모듈 declaration 후 |
| `core.seo.filter_structured_data` | Filter | JSON-LD 배열 (분기별) | resolveStructuredDataArray + 모듈 declaration 후 |
| `core.seo.filter_meta` | Filter | 메타 태그 통합 배열 | 모든 분기 결합 후 |
| `core.seo.filter_view_data` | Filter | View 변수 배열 | View::make() 직전 |

**확장 변경 슬롯 선택 가이드**:

- OG 만 손대고 싶다 → `filter_og_data`
- Twitter 카드만 → `filter_twitter_data`
- JSON-LD review 배열 추가 등 → `filter_structured_data`
- 통합 결과를 한 번에 → `filter_meta` (마지막 단계)

### core.seo.filter_context

**위치**: `SeoRenderer.render()` — DataSource + initGlobal + _local 초기화 완료 후, vars 해석 전

```php
$context = HookManager::applyFilters('core.seo.filter_context', $context, [
    'layoutName' => $layoutName,             // 확장 식별자를 뗀 이름 (기존 값)
    'storedLayoutName' => $storedLayoutName, // 전체 이름 (DB·편집기·봇 캐시)
    'moduleIdentifier' => $moduleIdentifier,
    'pluginIdentifier' => $pluginIdentifier,
    'routeParams' => $routeParams,
    'locale' => $locale,
]);
```

- **필터 대상**: `$context` — 전체 데이터 컨텍스트 (`_global`, `_local`, DataSource 결과, `route`, `query`)
- **추가 인수**: 메타 정보 (읽기 전용 참고용)
- **유즈케이스**: 리뷰 플러그인이 `$context['reviews_aggregate']` 추가, 쿠폰 플러그인이 상품 데이터에 `priceValidUntil` 보강

### core.seo.filter_meta

**위치**: `SeoRenderer.render()` — SeoMetaResolver.resolve() 직후

```php
$meta = HookManager::applyFilters('core.seo.filter_meta', $meta, [
    'layoutName' => $layoutName,             // 확장 식별자를 뗀 이름 (기존 값)
    'storedLayoutName' => $storedLayoutName, // 전체 이름 (DB·편집기·봇 캐시)
    'moduleIdentifier' => $moduleIdentifier,
    'pluginIdentifier' => $pluginIdentifier,
    'context' => $context,
    'locale' => $locale,
]);
```

- **필터 대상**: `$meta` — `title`, `titleSuffix`, `description`, `keywords`, `og` (배열), `twitter` (배열), `structured_data` (배열|null), `extraMetaTags` (배열), `ogTags`/`twitterTags`/`jsonLd` (HTML/JSON 직렬화 결과), `googleAnalyticsId` 등
- **`extraMetaTags`**: 구조화 태그 목록 `[['tag' => 'meta', 'attrs' => ['name' => '…', 'content' => '…']], ['tag' => 'link', 'attrs' => ['rel' => '…', 'href' => '…']]]`. 셸 head 슬롯(`core.shell.filter_head_tags`)과 같은 허용 규칙(meta·link 만, link rel 허용 목록, `http-equiv`·script·style·`rel=stylesheet` 거부, 값 이스케이프)으로 걸러 `extraHeadTags` 앞에 출력한다 — 규칙은 [hooks.md 「셸 head 훅」](../extension/hooks.md#셸-head-훅-coreshellfilter_head_tags)
- **유즈케이스**: SEO 플러그인이 title suffix 변경, 리뷰 플러그인이 JSON-LD에 review 배열 주입
- **재렌더 규칙**: 청취자가 `og`/`twitter`/`structured_data` 배열을 수정하면 SeoRenderer 가 `ogTags`/`twitterTags`/`jsonLd` 를 자동 재렌더 (수정한 키만 보면 됨)

### core.seo.filter_og_data / filter_twitter_data / filter_structured_data

**위치**: `SeoRenderer.render()` — 모듈/플러그인 `seoOgDefaults`/`seoTwitterDefaults`/`seoStructuredData` cascade 후, `filter_meta` 전

```php
$meta['og'] = HookManager::applyFilters('core.seo.filter_og_data', $meta['og'], [
    'layoutName' => $layoutName,             // 확장 식별자를 뗀 이름 (기존 값)
    'storedLayoutName' => $storedLayoutName, // 전체 이름 (DB·편집기·봇 캐시)
    'moduleIdentifier' => $moduleIdentifier,
    'pluginIdentifier' => $pluginIdentifier,
    'context' => $context,
    'locale' => $locale,
    'pageType' => $pageType,
]);
// 동일 페이로드 + ctx 로 filter_twitter_data, filter_structured_data 호출
```

**`$og` 배열 스키마**:

| 키 | 타입 | 설명 |
|----|-----|-----|
| `type` | string | og:type (product/article/website 등) |
| `title` / `description` | string | 텍스트 |
| `image` | string (절대 URL) | og:image — 조립은 `SiteUrl::absolute()` (아래 참조) |
| `image_secure_url` | string | og:image:secure_url (HTTPS) |
| `image_width` / `image_height` | int\|null | 픽셀 크기 |
| `image_type` | string | image/jpeg 등 MIME |
| `image_alt` | string | og:image:alt |
| `site_name` | string | og:site_name |
| `locale` | string | og:locale — 기본값은 현재 언어의 `언어_지역` 형식(`ko`→`ko_KR`, `en`→`en_US`, `ja`→`ja_JP`). 지역은 언어 코드의 지역(`fil-PH`→`fil_PH`) → `config('app.locale_country_fallback')` 순이고, 둘 다 없으면 언어 코드 그대로(`vi`). 레이아웃 `og.locale` 선언(편집기 「언어」 칸)이 있으면 그 값. 이 필터·`filter_meta` 로 바꾼 값이 그대로 출력된다(`<html lang>` 은 바뀌지 않는다) |
| `locale_alternate` | string[] | og:locale:alternate (반복 출력) — 기본값은 `supported_locales` 중 현재 언어를 뺀 나머지의 같은 형식 목록. 비우면 출력하지 않는다 |
| `extra` | array<{property,content}> | 자유 og:* 메타태그 (예: product:price:amount) |

**`$twitter` 배열 스키마**:

| 키 | 타입 | 설명 |
|----|-----|-----|
| `card` | string | summary / summary_large_image / app / player |
| `site` / `creator` | string | @핸들 |
| `title` / `description` / `image` / `image_alt` | string | OG fallback |
| `extra` | array<{name,content}> | 자유 twitter:* |

**`$structured_data`**: Schema.org JSON-LD 배열 (`@type` 필수). 청취자가 자유롭게 키 추가/수정 가능. SeoRenderer 가 `@context: https://schema.org` 자동 prepend.

### 절대 주소의 오리진과 마운트 접두사

봇은 페이지 주소를 모른 채 색인하므로 `og:image` · `twitter:image` · `schema.image` · 봇 화면의 `src`/`href` 는 **오리진까지 붙은 절대 주소**여야 한다. 오리진은 요청이 아니라 사이트 주소(`APP_URL`)에서 온다 — 서버가 만드는 절대 주소는 `App\Support\SiteUrl` 이 단일 출처이고(봇 화면의 `SeoUrl` 도 여기에 위임한다), 요청 Host 로 폴백하지 않는다(아래 [「요청 Host 를 믿지 않습니다」](#요청-host-를-믿지-않습니다-seourl--데이터소스-호출-주소)). 회원이 브라우저로 여는 사용자 화면 주소는 `ScreenUrl` 로 만든다([routing.md 「절대 URL 은 사이트 주소로 만든다」](routing.md#절대-url-은-사이트-주소로-만든다)).

하위 폴더 설치(`https://host/g7/`)에서는 그 조립에 함정이 둘 더 있고, 방향이 서로 반대라 한쪽만 막으면 다른 쪽이 남는다.

| ❌ 금지 | 무슨 일이 벌어지나 |
|--------|------------------|
| `url($path)` | 그 값의 생산자(`Attachment::previewUrlForSlug()` 등)가 **이미 마운트 접두사를 실었다** — `url()` 이 한 번 더 실어 `/g7/g7/…` 로 404 |
| `str_starts_with($v, 'http') ? $v : AssetUrl::absolute($v)` | 프로토콜 상대(`//cdn.x/y.png`)·상대 경로(`img.png`)·`data:` 를 오리진에 그대로 이어 붙인다. 루트 상대(`/images/logo.png`)에는 반대로 **접두사를 채우지 않는다** |

`SiteUrl::absolute()` 가 그 단일 지점이다 — 하위 폴더 설치에서 이미 접두사가 붙은 경로(`/g7/…`)를 넘겨도 접두사를 다시 붙이지 않고, 이미 절대 주소인 값은 그대로 돌려준다. `AssetUrl::siteAbsolute()` 는 `SiteUrl::absolute()` 에 위임하는 호환용 이름이다. 오리진 없이 같은 사이트 안의 상대 경로만 필요하면 `AssetUrl::sitePath()`.

**정본 주소(canonical · `og:url` · `hreflang` · 사이트맵 `<loc>`)도 같은 규칙이다.** 같은 페이지의 `og:image` 와 정본 주소가 서로 다른 오리진을 가리키면, TLS 를 앞단에서 끝내는 프록시(요청은 `http` 로 도착)나 내부 호스트명으로 도착하는 크롤러 요청에서 **한 페이지 안의 두 절대 주소가 서로 다른 오리진**을 가리키고, 사이트맵은 콘솔(`seo:generate-sitemap`)이 만들었는지 웹 요청이 만들었는지에 따라 오리진이 달라진다. 크롤러는 그것을 오류 없이 다른 사이트로 색인한다. `SeoRenderer`(canonical·og:url·hreflang)와 `SitemapGenerator`(정적 라우트·기여자 `url` → `loc`)는 사이트 주소 기준으로 만들며, 입력은 접두사 없는 요청 경로(`$request->getPathInfo()`)라 접두사는 한 번만 실린다. 기여자가 `loc` 을 직접 만들 때도 `url()` 이 아니라 `SiteUrl::absolute()` 를 쓴다 (아래 유즈케이스).

정본 주소의 끝 슬래시는 화면 주소 규칙을 따른다 — 하위 폴더 설치의 **마운트 루트만** 끝 슬래시 형태(`https://host/g7/`, 로케일이면 `https://host/g7/?locale=en`)이고, 그 밖의 화면은 끝 슬래시가 없다. 웹서버가 폴더 주소 `…/g7` 을 `…/g7/` 로 301 하므로 접힌 형태를 정본으로 알리면 검색엔진이 그 주소마다 이동을 거치고, 엔진이 주소창에 두는 정본과도 갈린다. 루트 설치의 홈은 `https://host`(끝 슬래시 없음) 그대로다. `SeoRenderer` 는 `SeoUrl::canonical()`, `SitemapGenerator` 의 정적 라우트는 `SiteUrl::canonicalScreenForm()` 으로 이 형태를 만든다. `_global.site_url` 은 경로를 이어 붙이는 기준값이라 끝 슬래시 없는 사이트 주소 그대로다.

같은 규칙을 지나는 서버측 절대 주소가 넷 더 있다 — 어느 하나라도 `url()` 이면 그 주소만 요청 호스트를 싣고, 접두사를 이미 품은 값에는 접두사가 한 번 더 실린다.

| 지점 | 주소 | 어긋나면 |
|------|------|---------|
| `SitemapFileStore::childUrl()` | 사이트맵 **색인**의 자식 `<loc>` | 부모(색인)와 자식(항목)의 오리진이 한 사이트맵 안에서 갈린다 — 콘솔 생성이면 `http://localhost` |
| `SitemapIndexer` → `SitemapGenerator::entryLoc()` | 증분 색인(리스너 경유)의 `url` → `loc` | 같은 리소스의 `<loc>` 이 전체 재생성과 증분에서 다르다. 규칙은 `entryLoc()` 하나가 소유한다 |
| `DataSourceResolver` | 봇 렌더가 부르는 내부 API 주소 | `/g7/api/…` 를 품은 데이터소스가 `/g7/g7/api/…` 가 되어 봇 화면에서만 데이터가 빈다(fallback 이 오류를 흡수한다) |
| `SeoRenderer` `_global.site_url` 폴백 | `general.site_url` 이 빈 사이트의 JSON-LD `WebSite.url` 등 | 같은 화면의 canonical 은 설정 오리진, `site_url` 은 요청 호스트 |

알림·메일·비밀번호 재설정 링크와 결제·본인인증의 복귀·통보 주소도 같다(`SiteUrl`, 회원이 여는 화면은 `ScreenUrl`) — `config('app.url').'/path'` 는 `APP_URL` 의 후행 슬래시를 그대로 실어 `https://host/g7//login` 을 만들고, `url()` 은 요청 호스트를 싣는다. 저장 쪽에서는 `general.site_url` 이 후행 슬래시 없이 저장된다(요청 정규화).

정적 검사는 봇 렌더러의 속성 조립 루프를 **도출**해 그 루프가 `src`/`href` 를 이 헬퍼로 처리하는지 판정한다 — 「`'src'` 리터럴이 있는 줄」을 모집단으로 삼으면 그 이름을 적지 않는 방출 지점이 구조적으로 보이지 않아, 실제로 네 번째 지점이 그렇게 누락된 적이 있다.

**유즈케이스**:

```php
HookManager::addFilter('core.seo.filter_og_data', function (array $og, array $ctx) {
    if ($ctx['pageType'] === 'product') {
        $og['extra'][] = ['property' => 'product:availability', 'content' => 'in stock'];
    }
    return $og;
}, 10, 2);
```

### core.seo.filter_view_data

**위치**: `SeoRenderer.render()` — View::make() 직전

```php
$viewData = HookManager::applyFilters('core.seo.filter_view_data', $viewData, [
    'layoutName' => $layoutName,             // 확장 식별자를 뗀 이름 (기존 값)
    'storedLayoutName' => $storedLayoutName, // 전체 이름 (DB·편집기·봇 캐시)
    'moduleIdentifier' => $moduleIdentifier,
    'pluginIdentifier' => $pluginIdentifier,
]);
```

- **필터 대상**: View 변수 배열 전체 (`locale`, `title`, `bodyHtml`, `ogLocale`, `ogLocaleAlternates`, `faviconTags`, `generatorTag`, `colorScheme`, `stylesheets`, `extensionStylesheets`, `extraMetaTags`, `extraHeadTags`, `extraBodyEnd` 등)
- **`locale` 과 `ogLocale`**: `locale` 은 `<html lang>` 이고, `og:locale` 은 `ogLocale`(문자열)·`og:locale:alternate` 는 `ogLocaleAlternates`(문자열 배열)로 출력한다. og:locale 만 바꾸려면 `ogLocale` 을 바꾼다 — `locale` 을 바꾸면 문서 언어까지 바뀐다. 두 값은 `og.locale`·`og.locale_alternate` 필터 결과에서 오므로, `filter_og_data` 로 바꿔도 된다
- **유즈케이스**: Analytics 플러그인이 `extraHeadTags`에 추적 스크립트 삽입, PWA 플러그인이 manifest 링크 주입

### seo.blade.php 확장 슬롯

| 변수명 | 위치 | 용도 |
|--------|------|------|
| `extraMetaTags` | `extraHeadTags` 앞 | `filter_meta` 의 `extraMetaTags` 를 허용 규칙으로 걸러 렌더한 HTML (meta·link 만) |
| `extraHeadTags` | `</head>` 직전 | 커스텀 메타 태그, 스크립트, 스타일 |
| `extraBodyEnd` | `</body>` 직전 | 추적 스크립트, 위젯 |

### 역할 분담

| 커스터마이징 | 방법 |
|------------|------|
| 컴포넌트 HTML 매핑, 렌더 모드, 속성, 스타일 | **seo-config.json** (선언적) |
| 페이지별 title/description/OG/JSON-LD 스키마 | **meta.seo** in 레이아웃 JSON (선언적) |
| Sitemap URL 기여 | **SitemapContributorInterface** (인터페이스) |
| DataSource 결과 보강/컨텍스트 데이터 주입 | **core.seo.filter_context** (훅) |
| 메타 태그 동적 수정 | **core.seo.filter_meta** (훅) |
| View 변수 추가 (스크립트, 스타일 등) | **core.seo.filter_view_data** (훅) |

### 성능 영향

- **캐시 HIT**: 훅 비용 = 0 (렌더링 자체 스킵)
- **캐시 MISS**: 이미 DataSource API 호출(네트워크) + 레이아웃 로드(디스크) 수행 중. `applyFilters()` 수 회 추가는 무시 가능
- **리스너 미등록**: HookManager는 등록된 리스너 없으면 즉시 원본 반환 (오버헤드 ~0)

## 모듈 SEO 기여 패턴

### 도메인 스키마 ownership — seoOgDefaults / seoTwitterDefaults / seoStructuredData

모듈/플러그인은 `AbstractModule` / `AbstractPlugin` 의 다음 메서드를 오버라이드하여 자기 도메인의 OG/Twitter/JSON-LD 를 owned 한다. 레이아웃 JSON 직접 선언은 페이지별 override 가 꼭 필요할 때만 사용 (도메인 스키마는 모듈로 이전 — 정적 검사가 자동 차단).

```php
class EcommerceModule extends AbstractModule
{
    public function seoOgDefaults(string $pageType, array $context, array $routeParams = []): array
    {
        if ($pageType === 'product') {
            $product = data_get($context, 'product.data', []);
            return [
                'type' => 'product',
                'image' => $product['thumbnail_url'] ?? '',
                'image_width' => (int) ($product['thumbnail_width'] ?? 0) ?: null,
                'image_height' => (int) ($product['thumbnail_height'] ?? 0) ?: null,
                'image_alt' => $product['name'] ?? '',
                'extra' => [
                    ['property' => 'product:price:amount', 'content' => (string) $product['selling_price']],
                    ['property' => 'product:price:currency', 'content' => 'KRW'],
                ],
            ];
        }
        return [];
    }

    public function seoStructuredData(string $pageType, array $context, array $routeParams = []): array
    {
        if ($pageType !== 'product') return [];
        $product = data_get($context, 'product.data', []);
        return [
            '@type' => 'Product',
            'name' => $product['name'] ?? '',
            'image' => $product['thumbnail_url'] ?? '',
            'offers' => [
                '@type' => 'Offer',
                'price' => (string) ($product['selling_price'] ?? ''),
                'priceCurrency' => 'KRW',
            ],
        ];
    }
}
```

**캐스케이드 우선순위 (낮음 → 높음)**:

1. 코어 설정 (`seo.og_default_site_name`, `og_image_default_width` 등)
2. 모듈/플러그인 declaration (`seoOgDefaults` / `seoTwitterDefaults` / `seoStructuredData`)
3. 레이아웃 `meta.seo.og` / `meta.seo.twitter` / `meta.seo.structured_data` (페이지별 override)
4. `core.seo.filter_og_data` / `filter_twitter_data` / `filter_structured_data` 훅 (런타임)
5. `core.seo.filter_meta` 훅 (통합 최종)

**레이아웃 활성화 조건**: 모듈 declaration 이 호출되려면 레이아웃 `meta.seo.extensions` 에 `[{ "type": "module", "id": "sirsoft-ecommerce" }]` 선언 + `meta.seo.page_type` 명시 필요.

### SitemapContributorInterface 구현 (지연 스트리밍 권장)

대용량 도메인은 `AbstractSitemapContributor` 를 상속해 `getUrlsLazy()`(제너레이터)를 구현합니다. base 가 `getUrls()↔getUrlsLazy()` 를 양방향 브리지하므로 둘 중 하나만 구현하면 됩니다. 인터페이스 자체는 변경되지 않아 base 를 상속하지 않은 제3자 raw 구현체(`implements SitemapContributorInterface` + `getUrls()`)도 그대로 동작합니다.

```php
// modules/_bundled/[module]/src/Seo/[Module]SitemapContributor.php
class EcommerceSitemapContributor extends AbstractSitemapContributor
{
    public function getIdentifier(): string { return 'sirsoft-ecommerce'; }

    // 한 건씩 yield — 1.4M 배열을 메모리에 만들지 않음. 쿼리는 Repository 의
    // stream*ForSitemap() 위임(lazyById — Service 직접 데이터 접근 금지 규율).
    // 리소스 단위 증분(SitemapIndexer) 매칭을 위해 resource_type/resource_id 를 함께 emit.
    public function getUrlsLazy(): iterable
    {
        foreach ($this->products->streamVisibleForSitemap() as $p) {
            yield ['loc' => SiteUrl::absolute("/shop/{$p->id}"), 'lastmod' => $p->updated_at?->toW3cString(),
                   'resource_type' => 'product', 'resource_id' => (string) $p->id];
        }
    }
}
```

`SitemapGenerator::drain()` 이 `instanceof AbstractSitemapContributor || method_exists($c, 'getUrlsLazy')` 로 capability 를 감지해 지연 경로를 우선합니다.

#### changefreq 는 `App\Enums\SitemapChangeFreq` (폐쇄 어휘)

entry 의 `changefreq` 는 sitemaps.org 의 폐쇄 어휘(`always`/`hourly`/`daily`/`weekly`/`monthly`/`yearly`/`never`)로, `App\Enums\SitemapChangeFreq` 가 SSoT 입니다. 기여자·리스너·정적 URL 은 리터럴 문자열 대신 `SitemapChangeFreq::Weekly->value` 처럼 case 값을 사용해 오타를 작성 시점에 잡습니다. 규격에 없는 값은 저장 경계(`SitemapIndexer`)와 렌더 경계(`SitemapXmlRenderer`)에서 `SitemapChangeFreq::normalize()` 로 정규화되어 `null` 로 떨어지므로 사이트맵 XML 에 비표준 값이 출력되지 않습니다(대소문자·앞뒤 공백은 흡수). 제3자 raw 구현체가 임의 문자열을 emit 해도 이 두 경계에서 안전하게 걸러집니다.

### ServiceProvider 등록

```php
// ServiceProvider::boot()
if (app()->bound(\App\Seo\SitemapGenerator::class)) {
    app(\App\Seo\SitemapGenerator::class)
        ->registerContributor(new EcommerceSitemapContributor());
}
```

### SEO 캐시 무효화 리스너

#### 콘텐츠 변경 리스너 (모듈별)

| 훅 | 무효화 대상 |
|----|-----------|
| `[module].product.after_create/update/delete` | 해당 URL + 목록/카테고리 |
| `[module].post.after_create/update/delete` | 게시글 상세 + 그 게시판 목록과 쪽 변종(`/board/{slug}?*`) |
| `[module].board.after_update` | 그 게시판 목록·쪽 변종·글 상세(`/board/{slug}/*` — 게시판 이름을 렌더) + 게시판 인덱스·홈·검색. 다른 게시판은 유지 |
| `[module].page.after_create/update/delete` | 페이지 + 홈 |

`invalidateByUrl()` 패턴은 캐시 URL 전체와 일치해야 한다. **와일드카드는 `*` 하나뿐이고 `?`·`.` 은 글자 그대로**다 —
쿼리 변종은 `/board/free?*`, 하위 경로는 `/board/free/*` 처럼 따로 적는다(정규식으로 해석하던 동안 `/boards?*` 가
모든 `/board*` 캐시를 지웠다). 캐시 키의 경로는 끝·연속 슬래시를 정리한 정규형이므로(`/x` 와 `/x/` 는 같은 키)
패턴도 정규형으로 적는다.

#### 확장 라이프사이클 리스너 (코어)

| 훅 | 무효화 대상 | 사유 |
|----|-----------|------|
| `core.modules.after_{install,activate,deactivate,update,uninstall}` | 전체 SEO 캐시 + sitemap | 레이아웃 등록/변경·제거 |
| `core.plugins.after_{install,activate,deactivate,update,uninstall}` | 전체 SEO 캐시 + sitemap | layout_extensions 변경·제거 |
| `core.templates.after_{install,activate,deactivate,version_update,uninstall}` | 전체 SEO 캐시 + sitemap + SEO config 병합 캐시 | seo-config.json/컴포넌트 맵 변경 |
| `core.settings.after_save`(탭 `seo`·`content`) · `core.settings.after_set`(키 `seo.*`·`content.*`) | 전체 SEO 캐시 + sitemap | SEO 설정 또는 본문 표시 규칙(그림 캡션·외부 영상·추가 태그) 변경 — 봇 화면은 본문 규칙으로 정화되므로 「본문 콘텐츠」 저장도 캐시를 비운다(`SeoSettingsCacheListener`) |

> 구독은 정규 생명주기 훅 15개이고(`SeoExtensionCacheListener`), Manager 가 어드민 UI·CLI 공통으로 한 번 발화한다.
> **비활성화·제거도 구독한다** — `SeoMiddleware` 는 캐시 적중 시 확장 활성 여부를 보지 않으므로, 끈 확장의 페이지가
> 캐시에 남으면 검색 봇에게 계속 나간다. 모든 구독은 `sync` 다 — 캐시 정리는 즉시 반영돼야 하고, 큐로 가면 워커가
> 없는 사이트에서 영영 비워지지 않는다([hooks.md](../extension/hooks.md)).

> 확장 라이프사이클은 드문 이벤트이므로 전체 캐시 클리어(`clearAll()`)로 안전하게 처리합니다.

캐시 무효화 시 `app(CacheInterface::class)->forget('seo.sitemap')` + `SeoConfigMerger::clearCache()` 도 함께 호출 (드라이버가 `g7:core:` 접두사 자동 적용)

#### 레이아웃 변경 리스너 (코어)

| 훅 | 무효화 대상 | 사유 |
|----|-----------|------|
| `core.layout.after_cache_clear` | 그 레이아웃 이름의 봇 캐시(`invalidateByLayout`) | 레이아웃 저장·버전 복원·파일 생성/이름 변경/삭제·레이아웃 확장(오버레이) 변경 |

- 위 작업은 모두 레이아웃 캐시 정리(`LayoutService::clearDependentLayoutsCache()`)를 거치고, 그 정리는 자기 자신과 `extends` 로 물려받는 자식 레이아웃마다 이 훅을 발화합니다. 그래서 공통 레이아웃(`_user_base`)을 고치면 그것을 물려받는 화면의 봇 캐시도 함께 지워집니다.
- **활성 사용자 템플릿**의 레이아웃만 지웁니다. 관리자 템플릿·꺼진 사용자 템플릿의 레이아웃은 검색봇이 받는 화면이 아닙니다.
- 실패는 경고로 남기고 저장 흐름을 막지 않습니다. 구독은 `sync` 입니다(`SeoLayoutCacheListener`).

## Artisan 커맨드

```bash
php artisan seo:warmup              # SEO 캐시 워밍업
php artisan seo:warmup --layout=shop/show  # 특정 레이아웃만
php artisan seo:clear               # 전체 SEO 캐시 삭제
php artisan seo:clear --layout=home # 특정 레이아웃만 (템플릿 화면)
php artisan seo:clear --layout=gnuboard7-hello_module.user_memo_list  # 모듈 화면 — 편집기에 보이는 전체 이름
php artisan seo:stats               # 캐시 통계 출력 (미들웨어가 HIT/MISS 를 기록 — IP 당 분당 상한)
php artisan seo:generate-sitemap    # Sitemap 생성 (큐 디스패치, mode=auto)
php artisan seo:generate-sitemap --sync  # Sitemap 동기 생성
php artisan seo:generate-sitemap --rebuild            # 전체 재생성 (mode=full 상당)
php artisan seo:generate-sitemap --mode=full|auto|incremental  # 재생성 모드 지정
```

- `--mode=full`: 도메인 전량을 다시 읽어 `sitemap_urls` 를 전면 replace 후 파일 재작성(자식 균등 재분배).
- `--mode=incremental`: 도메인 재쿼리 없이 `sitemap_urls` 스트림만으로 파일 재작성(리스너가 반영한 델타 그대로).
- `--mode=auto`(기본): 저장소가 비어 있으면 full, 채워져 있으면 incremental.
- `--rebuild` 은 `--mode=full` 의 별칭입니다.

## Sitemap 분할 생성과 서빙

Sitemap 은 비공개 디스크(StorageInterface, `cache` 카테고리)에 분할 파일로 커밋되고, 컨트롤러가 스트리밍으로 서빙합니다. `public/storage` 심볼릭 링크에 의존하지 않으며 자식 파일을 메모리에 적재하지 않습니다.

**디스크 레이아웃** (SSoT: `SitemapFileStore` 상수):

```text
sitemap/manifest.json      커밋 마커 + 자식 목록 메타 (이 파일 존재 = 서빙 가능)
sitemap/sitemap.xml        sitemapindex (항상 비압축)
sitemap/sitemap-{n}.xml    자식 sitemap (gzip 시 .xml.gz)
sitemap/_tmp/              생성 중 임시 디렉토리 (커밋 시 정리)
```

**라우트**: `/sitemap.xml`(인덱스) · `/sitemap-{n}.xml`, `/sitemap-{n}.xml.gz`(자식). 자식 경로는 `SitemapFileStore::childUrl()` 이 인덱스 `<loc>` 에 기록하는 값과 일치해야 합니다. gzip 여부는 manifest 가 결정하므로 두 경로를 같은 액션이 처리합니다.

**서빙 시맨틱** (요청 스레드에서 생성하지 않음):

| 상태 | 동작 |
|------|------|
| 메타 캐시 신선 + 세트 존재 | 디스크 세트 스트리밍 |
| 메타 캐시 만료 | `GenerateSitemapJob` 디스패치 후 기존 세트 서빙 (`sitemap_serve_stale_on_miss=true`) |
| 메타 캐시 만료 + stale 서빙 off | 잡 디스패치 후 503 + `Retry-After: 120` |
| 세트 전무 (신규 설치) | 잡 디스패치 후 503 + `Retry-After: 120` |

봇 요청 스레드에서 동기 생성하면 대용량(수백만 URL)에서 메모리 초과·타임아웃이 발생하므로 생성은 항상 큐가 담당합니다. 잡은 유니크 락(`seo-sitemap`)을 쓰므로 캐시 미스가 몰려도 동시에 여러 건이 실행되지 않습니다.

**전용 큐(`GenerateSitemapJob::QUEUE = 'sitemap'`)**: 사이트맵 생성 잡은 `sitemap` 전용 큐로 라우팅됩니다. 배포 시 이 큐 워커를 별도로 띄우되 **워커를 1개만** 배치해야 합니다(`php artisan queue:work --queue=sitemap --memory=512` — supervisor 프로그램을 기본 큐와 분리해 등록). 이유: ①긴 생성 작업이 기본(`default`) 큐의 방송·알림을 막지 않아 진행상황이 실시간으로 흐르고, ②워커가 1개뿐이라 잡이 동시에 두 번 실행되지 않습니다(큐 `retry_after` 가 잡 실행보다 짧아도 단일 워커라 재예약 중복 실행이 발생하지 않음). `sitemap` 큐 워커가 없으면 재생성 잡이 처리되지 않으니 주의합니다. 「큐 워커」 등록(환경설정 → 드라이버)에 `sitemap` 큐를 넣어 두면 화면에서 대기 건수·워커 신호를 볼 수 있습니다.

재시도는 `tries` 3·`backoff` 120초로 끝이 정해지고 `retryUntil` 은 두지 않습니다(공개 #139) — 라라벨은 `retryUntil` 이 있으면 `tries` 를 무시하며, 종전 마감 30분이 timeout 30분과 같아 시간 초과 뒤 재시도할 수 없었고 큐에서 30분 넘게 기다리면 한 번도 돌지 못한 채 실패했습니다. 중복 방지 잠금 `uniqueFor` 는 재시도 전체 기간 `1800×3 + 120×2 + 1800 = 7440` 초(약 2시간)를 덮습니다 — 워커가 강제 종료되면 최대 그 시간 동안 재생성이 막히는 것은 감수합니다. 사이트맵 잡은 긴 작업 큐(`long`)로 옮기지 않습니다 — 전용 큐·단일 워커가 이미 재예약 중복을 막습니다.

**완료/실패 알림**: 관리자 수동 재생성(위 API)은 실행한 관리자 ID 를 잡에 실어, 완료 시 `sitemap_regenerated`, **최종 실패(재시도 소진, `Job::failed()`) 시** `sitemap_regenerate_failed` 알림을 그 관리자에게 발송합니다(기본 채널: 앱 내 알림). 매 시도 실패마다 발화하는 `core.seo.sitemap.after_regenerate_failed` 훅이 아니라 최종 실패 시 1회만 발화하는 `core.seo.sitemap.regenerate_failed_final` 훅에 알림이 연결되어, 재시도 중 실패가 반복되거나 결국 성공해도 실패 알림이 중복/오발송되지 않습니다. 스케줄러·증분·봇 재생성은 실행 관리자가 없어 알림을 보내지 않습니다.

**분할 기준**: `sitemap_urls_per_file`(기본 50000) 또는 파일 크기 임계(`SitemapWriter::MAX_FILE_BYTES`, 45MB) 중 먼저 도달하는 쪽. 둘 다 sitemaps.org 프로토콜 제한(50,000 URL / 50MB)을 지키기 위한 것입니다.

**관리자 수동 재생성**: `POST /api/admin/seo/sitemap/regenerate` 는 큐에 `mode=full` 로 예약만 하고 즉시 진행상황(`getStatus()`)을 응답합니다. 완료 여부는 진행상황(아래) 또는 `sitemap_last_updated_at` 갱신으로 확인합니다. 잡의 유니크 잠금을 먼저 잡은 뒤 **발행 전에** `queued` 를 기록하므로, 다른 생성이 진행 중이거나 이전 작업의 잠금이 남아 있으면 진행 상태를 덮어쓰지 않고 409 로 거부합니다. 큐 연결이 즉시 실행(`sync`)이면 요청 안에서 생성이 끝나 `completed` 와 「완료」 메시지를 돌려줍니다 — 이때 관리자 요청 안에서 전체 생성이 돌므로 대용량 사이트는 비동기 큐를 권장합니다(상세: [api/seo.md](api/seo.md)).

**정적 화면 포함 조건**: 사용자 템플릿 라우트 중 아래를 모두 만족하는 화면만 사이트맵에 정적 항목으로 싣습니다. 봇 화면(SEO HTML)을 내는 기준과 같습니다.

- 로그인 필요(`auth_required`)·비로그인 전용(`guest_only`) 화면이 아니고 레이아웃이 지정돼 있다.
- 코어가 모든 템플릿에 덧붙이는 시스템 라우트(`meta.is_system_route: true`, 예: 미리보기 `*/preview/:token` 의 `__preview__`)가 아니다. 시스템 라우트는 저장된 레이아웃이 없어 SEO 선언 수집과 봇 렌더가 레이아웃을 읽기 전에 거른다(`TemplateRouteResolver::isSystemRoute()`). 경로 존재 판정(404)에는 그대로 남는다.
- 경로에 동적 파라미터(`:id`)나 템플릿 표현식(`{{...}}`)이 없다. 앞의 `*/`(언어 접두사 자리)는 떼고, 끝·연속 슬래시는 정리한 정규형(`*/board//free/` → `/board/free`)으로 싣는다 — 끝·연속 슬래시 주소는 정규형으로 301 이동하기 때문이다.
- 병합 레이아웃(부모 `extends` 반영)의 `meta.seo.enabled` 가 `true` 다. SEO 블록이 없는 화면(오류 화면·본인인증 화면처럼 `_user_base` 의 기본값을 그대로 쓰는 화면 포함)은 싣지 않는다.
- `meta.seo.toggle_setting` 이 켜져 있다(예: 쇼핑몰 「검색 결과 SEO」를 끄면 `/search` 가 빠진다).
- `priority`·`changefreq` 는 레이아웃 `meta.seo` 값을 쓴다(위 스키마 표).

같은 주소는 한 번만 적습니다 — 정적 화면이 먼저 적히고, 기여자나 사이트맵 저장소가 같은 loc 를 내면 건너뜁니다. 비교할 때만 스킴·호스트를 소문자로, 빈 경로를 `/` 로 보므로 `https://사이트` 와 `https://사이트/` 는 같은 홈이고, 다른 경로의 끝 `/` 와 쿼리는 그대로 다른 주소로 남습니다. 비교 집합에는 정적 화면 주소만 담으므로 대용량 스트리밍의 메모리 상한은 그대로입니다.

사이트맵 생성 경로(기여자 실패·확장 상태 조회 실패·정적 화면 수집 실패·레이아웃 로드 실패)의 예외는 경고 대신 `report()` 로 오류 로그에 올리고, 나머지 URL 생성은 계속합니다.

## 증분 저장소 (sitemap_urls)

리소스 단위 공개/비공개/삭제를 사이트맵에 반영하기 위해 URL 을 `sitemap_urls` 테이블에 지속합니다(주안점 1·3). 전체 재생성 없이 바뀐 리소스 행만 upsert/remove 합니다.

- **테이블**: `resource_type`/`resource_id`/`loc`/`loc_hash`(=`sha256(loc)`)/`lastmod`/`changefreq`/`priority`/`contributor`/`is_visible`. unique 는 `(resource_type, resource_id, loc_hash)` — `loc string(2048)` utf8mb4 는 InnoDB 키 길이(3072 byte)를 초과하므로 ascii 64 해시로 identity 를 유지합니다(상세: docs/database-guide.md).
- **Repository**: `SitemapUrlRepositoryInterface`(`upsertForResource`=delete-후-insert 멱등 / `removeForResource` / `streamVisible`(lazyById) / `countVisible` / `replaceAllForContributor`). `SeoServiceProvider` 가 singleton 바인딩.
- **인덱서**: `SitemapIndexer::indexResource($type,$model,$entries)` / `deindexResource($type,$model)` — 리스너가 직접 모델/DB 를 만지지 않고 이 서비스를 경유합니다(Service 직접 데이터 접근 금지 규율). 제3자 확장은 filter 훅 `sitemap.index.collect_for_resource` 로 리소스→entries 를 가공/추가할 수 있습니다(docs/extension/hooks.md). 부모 리소스가 비공개·삭제·재공개되어 자식 수만 건을 한꺼번에 바꿀 때는 `deindexResources($type, $ids)` / `indexResources($type, $contributor, [$id => $entries])` 를 씁니다 — 리소스마다 부르면 큐 작업 시간 제한(기본 60초)을 넘길 수 있습니다(게시글 27,000건 실측: 건별 255초 / 묶음 7초). 묶음 색인도 filter 훅은 리소스마다 호출하고, 저장만 1,000건 단위 삭제·삽입으로 처리합니다.
- **리스너**: 모듈 SEO 리스너가 `after_create/update/delete` 에서 공개상태를 판정해 index/deindex 하고 `GenerateSitemapJob::dispatch()`(유니크 락 디바운스)를 겁니다. 리소스 단위 증분에서 자식 파일 URL 수가 임계 미만으로 줄어드는 것(5000→4999)은 감안하며, 균등 재분배(리밸런싱)는 full 재생성 때만 합니다.

## 재생성 모드 (SitemapGenerationMode)

`App\Enums\SitemapGenerationMode`(Backed Enum: `full`/`auto`/`incremental`)가 재생성 정책을 캡슐화합니다. `resolve(int $visibleCount)` 가 `auto` 를 저장소 상태로 full/incremental 판정합니다.

| 트리거 | 모드 | 동작 |
|--------|------|------|
| 관리자 수동 재생성 | 항상 `full` | 도메인 전량 → 테이블 replace → 파일 전량 재작성 |
| 스케줄러 | `auto` | 테이블 비었으면 full, 아니면 incremental |
| 리소스 변경(리스너) | 해당 리소스만 | 행 upsert/remove 후 잡 디스패치 |

`Command → GenerateSitemapJob → SitemapManager::regenerate(SitemapGenerationMode)` 전 경로가 enum 시그니처를 공유합니다(잡 직렬화는 enum 프로퍼티 그대로).

## 진행상황 가시화 (Reverb 실시간 / OFF 폴링)

`SitemapProgress`(캐시 키 `seo.sitemap.progress`, TTL 3600)가 phase 기반 진행상황을 기록합니다: `queued → running(기여자별 phase + 누적 URL) → writing → completed/failed`. 사전 count 쿼리 없이 스트림 누적치를 표기합니다(1.4M 에서 count 자체가 부담).

- **상태 API**: `GET /api/admin/seo/sitemap/status`(`core.settings.read`)가 `{last_updated_at, progress, realtime_enabled}` 를 반환합니다. `realtime_enabled = drivers.websocket_enabled 설정 && config('broadcasting.default') !== 'null'`(설정 SSoT + 실제 적용 config 양쪽 확인).
- **방송**: `SitemapProgress` 가 `core.admin.seo.sitemap` 채널로 `sitemap.progress.updated` 를 방송합니다(payload 는 상태 API `data` 와 동형). Reverb OFF 면 `HookManager::broadcast` 가 자동 skip 하고 캐시만 기록되어 폴링 폴백이 성립합니다. 방송은 N URL(5000) 간격으로 스로틀합니다.
- **채널 인증**: `routes/channels.php` 에 `core.admin.seo.sitemap` → `core.settings.read`(docs/backend/broadcasting.md).
- **잡 실패**: `GenerateSitemapJob::failed()` 가 `SitemapProgress::fail()` 을 호출해 무한 running 을 방지합니다(TTL 만료 시 idle 복귀).
- **프론트**: SEO 탭이 상태 API 초기 로드 후 `realtime_enabled` 로 분기합니다 — true 면 websocket 데이터소스(`target_source`)로 갱신, false 면 `startInterval`/`stopInterval` 로 3초 폴링(진행 중 `queued`/`running`/`writing` 이 아니게 되면 중단 — 상태 캐시가 만료돼 진행상황이 비어도 멈춘다).

## 설정값 (코어 seo.*)

| 키 | 타입 | 기본값 | 설명 |
|----|------|-------|------|
| bot_user_agents | array | [...] | 봇 UA 패턴 목록 |
| bot_detection_enabled | boolean | true | 봇 감지 ON/OFF |
| cache_enabled | boolean | true | SEO 캐시 ON/OFF |
| cache_ttl | integer | 7200 | 캐시 TTL (초) |
| sitemap_enabled | boolean | true | sitemap.xml 생성 ON/OFF |
| sitemap_cache_ttl | integer\|null | null | Sitemap 캐시 TTL 오버라이드 (초). null=고급 탭 `cache.seo_sitemap_ttl` 을 따름 |
| sitemap_urls_per_file | integer | 50000 | 자식 파일당 URL 수 (분할 기준). 1000~50000, 상한은 sitemaps.org 프로토콜 제한 |
| sitemap_gzip | boolean | false | 자식 파일 gzip 압축. 인덱스 파일은 항상 비압축 |
| sitemap_serve_stale_on_miss | boolean | true | 신선도 만료 시 기존 세트를 그대로 서빙(true) / 503 반환(false) |
| sitemap_max_urls_per_contributor | integer | 0 | 수집기당 URL 상한 (0=무제한). 초과 시 경고 로그 + truncate |
| sitemap_hreflang_enabled | boolean | true | 다국어 alternate(hreflang) 링크 출력 ON/OFF. 로케일 수가 `SitemapXmlRenderer::MAX_HREFLANG`(50) 초과 시 alternate 생략 |
| og_default_site_name | string | "" | og:site_name 기본값. 비면 `general.site_name` fallback |
| og_image_default_width | integer | 1200 | og:image:width 기본값 (픽셀) |
| og_image_default_height | integer | 630 | og:image:height 기본값 (픽셀) |
| twitter_default_card | string | "summary_large_image" | twitter:card 기본 (summary/summary_large_image/app/player) |
| twitter_default_site | string | "" | twitter:site 핸들 (예: @gnuboard). 비면 출력 생략 |

`og_image_default_width/height` 는 이미지 썸네일의 코어 규격 `og`(자르기) 크기이기도 하다. `og:image`·`og:image:secure_url`·`twitter:image` 는 렌더 마지막(`SeoMetaResolver::renderOgHtml`·`renderTwitterHtml`)에서 등록된 서빙 경로의 주소면 `?size=og` 가 붙는다 — 선언한 `og:image:width/height` 와 실제 이미지 크기가 맞는다. 레이아웃이 `og.image_width`·`image_height` 를 직접 선언했으면 바꾸지 않고, 외부·정적 주소도 그대로다. 봇 화면의 본문 이미지(`HtmlSanitizer`)와 `Img` 의 `thumbPreset` 도 같은 규칙으로 `srcset`·`sizes`·`loading` 을 싣는다. 업로드 탭의 썸네일 설정을 바꾸거나 확장을 켜고 끄면 SEO 캐시를 비운다(봇 첫 요청이 잠시 느려진다). 자세한 계약은 [이미지 썸네일](image-thumbnails.md).

### 사이트맵 생성 주기 (7.2.0~)

사이트맵 정기 생성 주기·시각은 SEO 설정이 아니라 **관리자 > 스케줄 관리**의 코어 행 `sitemap-generate` 가 정합니다([scheduling.md](scheduling.md)). 7.1.x 의 `seo.sitemap_schedule`(hourly/daily/weekly)·`seo.sitemap_schedule_time`(HH:mm)은 더 이상 예약에 쓰이지 않습니다.

| 항목 | 값 |
| --- | --- |
| 기본 일정 | `0 2 * * *` (매일 02:00, 사이트 설정 시간대) |
| 유형 | job `App\Jobs\GenerateSitemapJob` — 큐로 보내기(전용 `sitemap` 큐, Job 의 재시도·중복 방지 그대로) |
| 실행 조건 | `seo.sitemap_enabled` 가 켜져 있을 때만 (기본 true). 끄면 예약 생성을 건너뛴다 |
| 중복 방지 | 30분 |
| 생성 모드 | `auto` (위 「재생성 모드」 표의 스케줄러 행) |

- 운영자가 스케줄 관리에서 바꾼 주기는 코어 업데이트가 덮지 않습니다.
- 7.2.0 업그레이드는 저장된 주기가 기본(매일 02:00)과 다르면 그 값을 `sitemap-generate` 행의 cron 으로 옮기고(hourly → `0 * * * *`, daily → `분 시 * * *`, weekly → `분 시 * * 0`) 두 설정 키를 지웁니다.
- 큐로 보낸 사이트맵 Job 의 결과는 스케줄 실행 이력이 아니라 스케줄 관리 「큐」 탭의 처리 기록에서 봅니다. 최종 실패 알림은 위 「완료/실패 알림」 규칙(관리자 수동 재생성만)을 따르고, 스케줄 실패 알림(`schedule_failed`)은 보내지 않습니다.

## 캐시 상한 (config/core.php `seo_cache_limits`)

봇 판정은 User-Agent 문자열뿐이라 위장이 가능하고, 캐시 키에 쿼리가 들어가므로 물음표 뒤 값만 바꾼 반복 요청이 매번 미스가 됩니다. 미스 1건은 레이아웃 병합 · 표현식 평가 · 자기 API 루프백 호출을 유발하고 그 결과가 캐시에 쌓이므로, 요청 하나가 워커 여러 개를 묶고 저장소를 계속 키울 수 있습니다.

아래 상한이 그 증식을 막습니다. 관리자 화면에는 노출하지 않고 서버 설정으로만 조정합니다.

| 키 | env | 기본값 | 설명 |
|----|-----|-------|------|
| max_query_params | `G7_SEO_CACHE_MAX_QUERY_PARAMS` | 10 | 캐시 키에 허용하는 쿼리 파라미터 수. 초과 시 캐시·렌더 안 함 |
| max_query_length | `G7_SEO_CACHE_MAX_QUERY_LENGTH` | 512 | 정규화된 쿼리 문자열 길이 상한(바이트) |
| max_variants_per_path | `G7_SEO_CACHE_MAX_VARIANTS_PER_PATH` | 50 | 같은 경로·언어에 저장하는 쿼리 변종 수 (언어별로 따로 센다) |
| max_entries | `G7_SEO_CACHE_MAX_ENTRIES` | 20000 | 캐시 인덱스 전체 항목 수 |
| render_misses_per_minute | `G7_SEO_RENDER_MISSES_PER_MINUTE` | 60 | IP 당 분당 미스 렌더 수. 렌더러가 그릴 게 없다고 돌아온 요청(미라우트 404·SEO 비활성 화면)은 세지 않는다 |
| stats_records_per_minute | `G7_SEO_STATS_RECORDS_PER_MINUTE` | 300 | IP 당 분당 통계 기록 수 |
| max_concurrent_renders | `G7_SEO_MAX_CONCURRENT_RENDERS` | 4 | 사이트 전체에서 동시에 진행하는 미스 렌더 수. 0 이면 제한 없음 |

데이터소스 호출 1건의 제한 시간은 `config/core.php` 의 `seo_datasource.timeout`(`G7_SEO_DATASOURCE_TIMEOUT`, 기본 2초)입니다. 넘기면 그 데이터소스는 `fallback` 으로 채워집니다. 시간 초과·연결 오류·5xx 로 `fallback` 을 쓴 렌더는 그 봇에게만 보내고 캐시에 넣지 않습니다(미들웨어·캐시 재생성 모두, 로그 `[SEO] Degraded render not cached`) — 넣으면 데이터 없는 화면(상품명 없는 제목·본문)이 캐시 수명 동안 나갑니다. 다음 미스가 다시 그립니다. 4xx(없는 상품 등)는 다시 불러도 같은 결과라 그대로 캐시합니다.

상한을 넘긴 요청은 **차단되지 않고** 일반 SPA 응답을 받습니다. 봇에게 오류를 돌려주면 그 URL 이 색인에서 빠지므로 차단이 곧 손해입니다. 판정 결과는 응답 헤더 `X-SEO-Cache`(`HIT`/`MISS`/`BYPASS`)로 드러나며, 그것이 운영 진단의 통로입니다.

이미 캐시에 있는 키의 **갱신**은 저장 규모를 늘리지 않으므로 상한과 무관하게 수행됩니다.

### IP 단위 상한은 프록시 신뢰 설정에 의존합니다

`render_misses_per_minute` 와 `stats_records_per_minute` 는 요청 IP 를 기준으로 셉니다. TLS 가 앞단에서 종단되는 구성(리버스 프록시, CDN, 로드밸런서)에서 신뢰할 프록시를 지정하지 않으면 모든 요청의 IP 가 프록시 IP 하나로 보이므로, 그 분당 예산을 사이트 전체 봇 트래픽이 함께 쓰게 됩니다. 예산을 넘긴 시점부터 정상 검색엔진 봇도 SEO HTML 대신 SPA 를 받아 색인 품질이 떨어지고, 응답은 200 이라 서버 로그에 흔적이 남지 않습니다.

프록시 뒤에 두는 설치본은 `TRUSTED_PROXIES` 를 반드시 지정합니다 — 설정 방법과 진단은 [리버스 프록시 환경](reverse-proxy.md)에 있습니다. 진단이 어려우면 응답 헤더 `X-SEO-Cache` 가 `BYPASS` 로 몰리는지를 먼저 봅니다.

### 동시 렌더 상한은 IP 예산이 막지 못하는 몰아치기를 막습니다

IP 당 예산은 요청이 끝나야 차감이 보이므로, 한꺼번에 몰아친 요청은 모두 차감 전의 값을 보고 통과합니다(동시 15건 전량 렌더 실측). 미스 렌더 1건은 자기 워커와 순차 내부 API 호출 1건으로 워커 2개를 잡으므로, 그런 몰아치기는 곧바로 PHP 워커 고갈로 이어집니다. 그래서 사이트 전체에 동시 렌더 슬롯(`max_concurrent_renders`, 캐시 잠금)을 두고, 빈 슬롯이 없으면 SPA + `BYPASS` 로 돌려보냅니다. 슬롯은 렌더가 끝나는 즉시(예외 포함) 반환하고, 워커가 죽어 반환하지 못한 슬롯은 60초 뒤 저절로 풀립니다. PHP 워커 수(php-fpm `pm.max_children` / Apache `MaxRequestWorkers`)의 절반보다 작게 둡니다.

IP 당 예산의 판정과 차감도 같은 IP 의 잠금 안에서 한 번에 합니다. 파일 캐시의 카운터 증가는 읽고-쓰기라 동시 요청끼리 서로의 증가를 덮어써 실제보다 적게 셌습니다. 캐시 저장소가 잠금을 제공하지 못하면 두 판정 모두 종전 방식(잠금 없음)으로 동작합니다.

### 경로당 변종 상한은 언어별로 셉니다

캐시 인덱스 항목은 URL 과 로케일의 조합마다 하나입니다. 경로만 보고 변종을 합산하면 언어 수만큼 실효 상한이 줄어, 언어가 셋인 사이트는 한 경로에 언어당 16개만 저장되고 목록 17페이지부터는 봇이 올 때마다 새로 그리되 저장하지 않게 됩니다. 그래서 상한은 경로와 언어의 조합 단위로 판정합니다.

### 그릴 게 없는 요청은 렌더 예산을 쓰지 않습니다

렌더 예산은 새로 그리기 직전에 1을 차감합니다. 그런데 미라우트 주소(404)나 SEO 를 끈 화면은 렌더러가 "그릴 게 없음"으로 바로 돌아오고 캐시에도 남지 않아, 올 때마다 다시 차감됩니다. 봇은 예전에 있던 죽은 주소를 오래 다시 긁으므로 그 요청까지 세면 정상 페이지의 예산이 죽은 주소에 소진됩니다. 렌더러가 null 을 돌려주면 그 차감을 되돌리고, 렌더 도중 예외는 비용을 이미 치른 것이라 되돌리지 않습니다.

### 캐시 항목은 레이아웃명을 함께 담습니다

페이지 캐시 값은 HTML 과 레이아웃명의 쌍입니다. 캐시 적중(HIT) 경로는 렌더러를 거치지 않아 요청 속성에 레이아웃명이 없으므로, 통계를 화면별로 귀속하려면 캐시 항목이 그것을 알아야 합니다. `SeoCacheManagerInterface::get()` 은 종전대로 HTML 만 돌려주고, 코어 구현 `SeoCacheManager::getEntry()` 가 쌍 전체를 돌려줍니다. 미들웨어는 코어 구현일 때만 쌍을 읽고, 다른 구현이 바인딩된 경우에는 레이아웃명 없이 기록합니다. 이전 버전이 문자열로만 저장한 항목은 레이아웃명 없이 그대로 읽힙니다 — 배포 직후 살아 있는 캐시를 버리지 않습니다.

통계 테이블(`seo_cache_stats`)의 `url` 컬럼은 캐시 키 URL 상한(경로 + 정규화 쿼리 최대 512바이트)을 담도록 768자입니다. 컬럼이 짧으면 긴 주소의 기록이 엄격 모드에서 실패하고, 통계 서비스는 그 예외를 삼키므로 흔적이 남지 않습니다.

### 인덱스는 잠금 안에서 고칩니다 (7.1.5+)

캐시된 URL 목록(인덱스)은 항목 하나에 전체 배열을 담아 저장마다 통째로 다시 쓴다. 두 요청이 같은 인덱스를 읽고 각자 덮어쓰면 한쪽 항목이 사라져, 그 페이지는 무효화(글 수정 등)에서 빠지고 TTL 동안 낡은 화면이 남았다. 이제 인덱스 읽기·상한 판정·페이지 저장·인덱스 쓰기를 한 잠금(인덱스 키 + `:lock`, 10초, 최대 2초 대기) 안에서 한다.

- 잠금을 잡지 못하면(대기 초과·저장소 오류) 이번 페이지를 **저장하지 않는다** — 성능 캐시라 쓰지 않는 쪽이 안전하다.
- 무효화(`invalidateByUrl`·`invalidateByLayout`)의 페이지 삭제는 잠금 밖에서 항상 하고, 인덱스 재구성만 잠금 안에서 한다(못 잡으면 다음 재구성이 정리한다).
- 전체 비우기(`clearAll`)는 잠금을 못 잡아도 인덱스를 지운다.
- 잠금을 제공하지 않는 스토어는 종전처럼 잠금 없이 고친다.

### 저장 상한이 세는 것은 살아 있는 항목입니다

캐시 인덱스 항목은 페이지보다 오래 삽니다(기본 30일 vs 2시간). 그래서 저장 상한에 닿으면 **먼저 만료된 항목을 인덱스에서 걷어내고 다시 판정**합니다. 그러지 않으면 상한이 "지금 저장된 양"이 아니라 "과거에 저장한 적이 있는 양"을 재게 되어, 한 번 상한에 닿은 경로는 실제 캐시가 비어 있어도 다시는 저장되지 않습니다.

이 정리는 인덱스 전체를 훑으므로 **최소 60초 간격**으로만 수행합니다. 살아 있는 항목만으로 상한에 닿은 경우에는 정리해도 자리가 나지 않는데, 그 상태에서 저장 시도마다 훑으면 비용만 반복되기 때문입니다. 따라서 항목이 만료된 뒤 저장이 다시 열리기까지 최대 그 간격만큼 늦어질 수 있습니다.

### 상한은 봇 요청만이 아니라 모든 저장 경로에 걸립니다

저장 상한은 `SeoCacheManagerInterface` 의 저장 메서드(`put`·`putWithLayout`)에 공통으로 걸립니다. 봇 요청의 미스 렌더뿐 아니라, 게시글·상품을 저장할 때 도는 단건 재생성(`SeoCacheRegenerator`)도 같은 판정을 거칩니다 — 한쪽만 상한 밖이면 그쪽이 증식 우회로가 되기 때문입니다.

상한에 닿아 저장하지 않은 경우 재생성 호출은 **예외를 던지지 않고** 흔적을 `Log::debug` 로만 남깁니다. 콘텐츠 페이지는 서로 다른 경로라 경로당 변종 상한(`max_variants_per_path`)과는 무관하고, 전체 항목 상한(`max_entries`)은 만료 항목을 걷어낸 뒤 판정하므로 실제로는 페이지 TTL 안에 살아 있는 항목만 셉니다. 그래도 대규모 사이트에서 이 상한에 닿는다면 저장이 조용히 넘어가므로, `seo:stats` 의 미스 비율이 지속적으로 오르는지를 신호로 삼고 `G7_SEO_CACHE_MAX_ENTRIES` 를 올립니다.

## SEO Config 동적 확장 시스템

SEO 엔진은 컴포넌트 지식을 갖지 않습니다. 모든 컴포넌트→HTML 매핑, 렌더 모드, 셀프 클로징 태그, 외부 스타일시트는 `seo-config.json`으로 제공됩니다.

### 다중 소스 병합 (`SeoConfigMerger`)

`SeoConfigMerger`가 활성 모듈/플러그인/템플릿의 `seo-config.json`을 수집·병합합니다.

**파일 위치**:
- 모듈: `modules/{identifier}/resources/seo-config.json`
- 플러그인: `plugins/{identifier}/resources/seo-config.json`
- 템플릿: `templates/{identifier}/seo-config.json`

**우선순위** (나중이 우선): 모듈 → 플러그인 → 템플릿

동일 우선순위 내에서는 식별자 알파벳순 정렬 (결정론적 병합).

### 병합 전략

| 키 | 병합 방식 | 설명 |
|----|----------|------|
| `component_map` | deep merge (키 단위, 후순위 우선) | 모듈이 추가, 템플릿이 오버라이드 |
| `render_modes` | deep merge (키 단위, 후순위 우선) | 동일 |
| `attr_map` | shallow merge (후순위 우선) | 충돌 드묾 |
| `text_props` | array union (중복 제거) | 누적 |
| `allowed_attrs` | array union (중복 제거) | 누적 |
| `self_closing` | array union (중복 제거) | 누적 |
| `stylesheets` | array append (중복 제거) | 순서 유지 |
| `seo_overrides` | shallow merge (후순위 우선) | - |

### 캐싱

- 병합 결과는 24시간 TTL로 캐시 (`seo:config:merged:{templateIdentifier}`)
- 확장 설치/활성화/비활성화/업데이트/제거 시 `SeoExtensionCacheListener`가 자동 무효화

### 모듈/플러그인 seo-config.json 예시

```json
{
    "component_map": {
        "CustomWidget": {
            "tag": "section",
            "render": "iterate"
        }
    },
    "render_modes": {
        "custom_view": {
            "fields": ["title", "description"]
        }
    }
}
```

모듈/플러그인의 config는 프래그먼트입니다. 모든 키가 선택적이며, 필요한 항목만 선언합니다.

## 템플릿 seo-config.json (컴포넌트→HTML 매핑)

**위치**: `templates/{identifier}/seo-config.json`

템플릿의 `seo-config.json`은 최종 우선순위로 병합됩니다. 모듈/플러그인이 추가한 매핑을 오버라이드할 수 있습니다.

### 스키마

| 필드 | 타입 | 설명 |
|------|------|------|
| `text_props` | string[] | 텍스트 추출 우선순위 (예: `["text", "label", "value", "title"]`) |
| `attr_map` | object | props→HTML 속성 매핑 (예: `{"className": "class", "htmlFor": "for"}`) |
| `allowed_attrs` | string[] | 허용 HTML 속성 목록 (목록에 없는 속성은 출력 안됨) |
| `stylesheets` | string[] | 추가 CSS URL |
| `self_closing` | string[] | 셀프 클로징 태그 목록 (예: `["img", "input", "hr", "br"]`) |
| `component_map` | object | 컴포넌트명 → HTML 태그 매핑 |
| `render_modes` | object | 렌더 모드 정의 |
| `seo_overrides` | object | SEO 렌더링 시 `_local`/`_global` 상태 오버라이드 (접혀있는 콘텐츠 강제 펼침 등) |

### component_map 엔트리

| 키 | 타입 | 설명 |
|----|------|------|
| `tag` | string (필수) | HTML 태그명. 빈 문자열(`""`)이면 Fragment (래퍼 없이 children만 렌더링) |
| `skip` | boolean | `true`이면 렌더링 생략 |
| `render` | string | `render_modes`에 정의된 모드명 참조 |
| `props_source` | string | 렌더 모드에서 데이터를 가져올 props 키 |
| `format` | string | format 모드에서 사용할 포맷 문자열 |
| `defaults` | object | format 모드에서 사용할 기본값 |

`text_props`/`attr_map`/`allowed_attrs` 미선언 시 엔진 내장 기본값(범용 HTML/React 매핑)이 사용됩니다. 빈 배열로 **명시**하면 해당 기능이 비활성화됩니다.

config에 없는 컴포넌트는 `<div>` fallback으로 렌더링됩니다.

### ExpressionEvaluator — 가상 프로퍼티 해석

표현식 경로에서 PHP 배열/문자열에 존재하지 않는 JavaScript 가상 프로퍼티(예: `.length`)를 타입 기반으로 동적 해석합니다.

| 부모 타입 | 프로퍼티 | 해석 |
|-----------|----------|------|
| array | `length` | `count($array)` |
| string | `length` | UTF-16 단위 길이 — 이모지 하나는 2 (브라우저와 같음) |

7.2.3 부터 글자 길이를 브라우저처럼 UTF-16 단위로 셉니다. 7.2.2 까지는 코드포인트(`mb_strlen`)로 세어 이모지가 든 글자에서 브라우저와 달랐습니다.

새 프로퍼티 추가 시 `resolveVirtualProperty()` 메서드의 `match` 문에 케이스를 추가합니다.

### ExpressionEvaluator — JavaScript 메서드 호출 평가

`{{expr.method(args)}}` 형태의 JavaScript 메서드 호출을 PHP로 평가합니다. 메서드 체이닝(`expr.method1().method2()`)과 메서드 결과에 대한 프로퍼티 접근(`expr.method().length`·`expr.method()?.name`)도 지원합니다. 7.2.3 부터 글자 경로도 `?.이름` 을 받습니다 — 이전에는 값 경로(`data-if`)만 받아, `(목록 ?? []).find(c => c.is_primary)?.slug` 가 조건에서는 참인데 링크(`href`)에서는 빈 글자였습니다.

#### 정적 메서드

| 클래스 | 메서드 | 설명 |
|--------|--------|------|
| `Object` | `keys`, `values`, `entries`, `assign` | 객체 키/값/엔트리/병합 |
| `Math` | `min`, `max`, `floor`, `ceil`, `round`, `abs`, `random` | 수학 함수 |
| `Array` | `isArray`, `from` | 배열 판별/생성 |
| `JSON` | `stringify`, `parse` | JSON 직렬화/역직렬화 |
| `Number` | `isNaN`, `isFinite`, `parseInt`, `parseFloat` | 숫자 판별/변환 |

#### 전역 함수

`Number()`, `String()`, `Boolean()`, `parseInt()`, `parseFloat()`, `isNaN()`, `isFinite()`, `encodeURIComponent()`, `decodeURIComponent()`

7.2.3 부터 형 변환은 자바스크립트 규칙과 같습니다. 7.2.2 까지는 PHP 관례를 따라 `String(목록)` 이 오류를 내 봇 본문 전체가 비었고, `String(true)` 가 `1`, `Number('12px')` 가 `0`, `Boolean('0')` 이 거짓이었습니다.

| 함수 | 인자 → 결과 |
|------|-------------|
| `String(x)` | 목록 `['a','b']` → `a,b` · 객체 → `[object Object]` · 참거짓 → `true`/`false` · 값이 null 인 키 → `null` · 없는 키 → `undefined` · 수 → 자바스크립트 표기(`0.1 + 0.2` → `0.30000000000000004`, `1e21` → `1e+21`) |
| `Number(x)` | 수 그대로 · 참거짓 1·0 · null 0 · 없는 키 NaN · 글자는 앞뒤 공백을 떼고 빈 글자 0, 10진·지수·`0x`·`0b`·`0o`·`Infinity` 를 읽고 그 밖 NaN · 목록은 원소 0개 0, 1개면 그 원소 · 객체 NaN |
| `Boolean(x)` | `null`·없는 키·`false`·`0`·NaN·빈 글자만 거짓 — 글자 `'0'`·`'false'`, 빈 목록·빈 객체는 참 |
| `parseInt(x, 진법?)` | 앞 공백을 떼고 부호와 그 진법 숫자 앞부분만 읽음(`'12px'` → 12, `'1e3'` → 1). 진법이 없으면 `0x` 는 16 · 숫자가 없으면 NaN |
| `parseFloat(x)` | 앞부분의 10진 실수(지수·`Infinity` 포함)만 읽음(`'3.5kg'` → 3.5) · 없으면 NaN |
| `isNaN(x)` · `isFinite(x)` | `Number(x)` 로 바꾼 뒤 판정 — `isNaN('')` 은 거짓, `isNaN('abc')` 는 참 |
| `Number.isNaN(x)` · `Number.isFinite(x)` | 형 변환 없음 — 수가 아닌 인자는 늘 거짓(`Number.isFinite('5')` 는 거짓) |
| `encodeURIComponent(x)` | 인자를 `String(x)` 규칙으로 바꾼 뒤 인코딩(`!*'()` 는 남김) |

NaN 은 글자로 `NaN`, 무한은 `Infinity` 로 그립니다. `decodeURIComponent()` 는 브라우저 평가기가 노출하지 않는 함수라 같은 결과를 보장하는 대상이 아닙니다(봇 화면은 종전 지원을 유지).

#### 배열 인스턴스 메서드

| 메서드 | 콜백 | 설명 |
|--------|------|------|
| `join(sep)` | - | 구분자로 결합 |
| `slice(start, end)` | - | 부분 배열 (끝 인덱스 기반) |
| `includes(val)` | - | 포함 여부 |
| `indexOf(val)` | - | 인덱스 검색 |
| `flat(depth)` | - | 중첩 배열 평탄화 |
| `reverse()` | - | 역순 |
| `concat(arr)` | - | 배열 병합 |
| `at(idx)` | - | 음수 인덱스 지원 접근 |
| `map(cb)` | ✓ | 변환 |
| `filter(cb)` | ✓ | 조건 필터 |
| `find(cb)` | ✓ | 첫 매칭 요소 |
| `findIndex(cb)` | ✓ | 첫 매칭 인덱스 |
| `some(cb)` | ✓ | 하나라도 충족 |
| `every(cb)` | ✓ | 모두 충족 |
| `flatMap(cb)` | ✓ | map + flat |
| `reduce(cb, init)` | ✓ | 누적 |
| `sort(cb?)` | 선택 | 정렬 |

콜백 지원 형태: `item => item.prop`, `(item, idx) => body`

7.2.3 에서 브라우저와 같게 맞춘 계산: `includes`·`indexOf` 는 엄격 비교(`['5'].includes(5)` 는 거짓), `join` 은 원소를 자바스크립트 글자로 바꿔 잇고(객체 원소 `[object Object]`, null 원소 빈 글자), 목록·객체의 `toString()` 은 `String(x)` 와 같으며, 콜백의 참거짓(`filter`·`find`·`some`·`every`)은 아래 「참거짓 판정」 규칙을 따릅니다.

#### 문자열 인스턴스 메서드

`split`, `trim`, `trimStart/End`, `toLowerCase`, `toUpperCase`, `substring`, `substr`, `slice`, `includes`, `indexOf`, `lastIndexOf`, `startsWith`, `endsWith`, `replace`, `replaceAll`, `repeat`, `padStart/End`, `charAt`, `charCodeAt`, `at`, `concat`, `toString`

인자는 자바스크립트 글자 변환으로 읽습니다(목록 인자도 예외 없이 `a,b`). 7.2.3 에서 브라우저와 같게 맞춘 계산: `substring` 은 음수·NaN 을 0 으로 보고 시작이 끝보다 크면 둘을 바꿈(`'hello'.substring(3, 1)` → `el`), `split('')` 은 글자 목록·`split()` 은 원문 하나짜리 목록, `padStart`·`padEnd` 의 채움 글자가 빈 글자면 원문 그대로, `charCodeAt` 의 범위 밖은 NaN, `repeat` 의 음수·무한 횟수는 브라우저처럼 오류(그 값만 빈다 — 아래 「식 계산 오류의 격리와 진단」).

#### 숫자 인스턴스 메서드

| 메서드 | 설명 |
|--------|------|
| `toLocaleString()` | 천 단위 구분, 소수 0~3자리(끝의 0 은 뗌) — `64000` → `64,000`, `1234.5` → `1,234.5`, `1.23456` → `1.235` (7.2.3 전에는 소수가 있으면 2자리 고정) |
| `toFixed(digits)` | 소수점 고정 (예: `3.14159` → `3.14`) |
| `toString(base)` | 진수 변환 (예: `255.toString(16)` → `ff`) |

### ExpressionEvaluator — 산술 연산

`{{expr + N}}`, `{{expr - N}}` 형태의 정수 산술 연산을 지원합니다. 페이지네이션 링크 생성 등에 사용됩니다.

| 표현식 | 결과 | 설명 |
|--------|------|------|
| `{{query.page + 1}}` | `3` (page=2) | 다음 페이지 계산 |
| `{{query.page - 1}}` | `1` (page=2) | 이전 페이지 계산 |
| `{{query.page ?? 1 + 1}}` | `2` (page 없음) | null coalescing + 산술 |

- 우측 피연산자: 정수 리터럴만 지원 (`+ 1`, `- 10`)
- 좌측 결과가 숫자가 아니면(빈 문자열 등): 산술 없이 원본 반환
- 소수점 지원: `{{price + 0.5}}`

### ExpressionEvaluator — evaluateRaw `??` null coalescing

`evaluateRaw()`는 표현식 결과를 원본 타입(배열/객체)으로 반환합니다. 단일 `{{expr ?? fallback}}` 패턴에서 `??` 연산자를 감지하여 null coalescing을 수행합니다.

| 표현식 | 좌측 값 | 결과 |
|--------|--------|------|
| `{{boards ?? []}}` | `[{name: "자유"}]` | `[{name: "자유"}]` (배열 타입 유지) |
| `{{boards ?? []}}` | `null` / 미존재 | `[]` (fallback) |
| `{{settings.site_name ?? 'G7'}}` | `"My Site"` | `"My Site"` |

- 좌측이 `null`/빈 문자열이면 우측 fallback 반환
- 좌측이 배열/객체면 원본 타입 유지 (문자열 변환 없음)
- 복합 표현식 (`&&`, `||` 포함) 시에는 일반 `evaluate()` 위임

### ExpressionEvaluator — `||` / `&&` 논리 연산자

일반 화면과 동일하게 **값을 반환**합니다. `true` / `false` 라는 글자로 바뀌지 않습니다.

| 표현식 | 좌측 값 | 결과 |
|--------|--------|------|
| `{{query.q \|\| ''}}` | `"검색어"` | `"검색어"` |
| `{{query.q \|\| ''}}` | 빈 값 | `""` |
| `{{a \|\| b}}` | `a` 가 빈 값 | `b` 의 값 |
| `{{a && b}}` | `a` 가 빈 값 | `a` 의 값 |
| `{{a && b}}` | `a` 가 값 있음 | `b` 의 값 |

- 참거짓은 원래 값으로 판정합니다 — 아래 「참거짓 판정」. 7.2.2 까지는 결과를 글자로 바꿔 `''`·`'false'`·`'0'` 을 거짓으로 봤습니다.
- 이 규칙은 데이터소스 엔드포인트 보간(`?q={{query?.q \|\| ''}}`)에서도 그대로 적용됩니다. 값 대신 `true` 가 들어가면 봇이 엉뚱한 목록을 받게 됩니다.

### ExpressionEvaluator — 삼항 연산자

`condition ? trueExpr : falseExpr` 형태의 삼항 연산자를 지원합니다. JS 우선순위에 맞게 `||`/`&&`보다 먼저 분리됩니다.

| 표현식 | 결과 | 설명 |
|--------|------|------|
| `{{status === 'active' ? '활성' : '비활성'}}` | `활성` | 비교 조건 |
| `{{count > 99 ? '99+' : count}}` | `99+` | 숫자 비교 |
| `{{a ? b : c ? d : e}}` | 우측 결합 | `a ? b : (c ? d : e)` |
| `{{user?.name ? user.name : '비회원'}}` | `?.` 구분 | optional chaining과 구분 |

- `?.` (optional chaining)와 `?` (삼항) 자동 구분
- 중첩 삼항은 우측 결합(right-associative)
- `evaluateRaw()`에서도 원본 타입 유지 지원
- 조건은 원래 값의 참거짓으로 판정합니다 — 아래 「참거짓 판정」 (7.2.2 까지는 글자 `'0'`·`'false'`·`'null'` 을 거짓으로 봐 `?open=false` 같은 주소 값에서 브라우저와 반대 가지가 나갔다)

### ExpressionEvaluator — 참거짓 판정

삼항 조건·`||`·`&&`·`!`·배열 콜백·`Boolean()` 이 모두 하나의 규칙을 씁니다(7.2.3). 거짓은 `null`·없는 키·`false`·`0`·NaN·빈 글자뿐이고, 글자 `'0'`·`'false'`·`'null'`, 빈 목록·빈 객체는 참입니다 — 브라우저 자바스크립트와 같습니다.

### ExpressionEvaluator — 묶음 뒤 접근과 백틱 문자열

괄호 묶음·배열 리터럴·백틱 문자열 뒤에 이어지는 접근 사슬(`.이름`·`?.이름`·`[식]`·`?.[식]`)을 값 경로(`evaluateRaw()`)와 문자열 경로(`evaluate()`)가 같은 규칙으로 풉니다(7.2.3).

| 표현식 | 결과 |
|--------|------|
| `{{(items ?? []).length}}` | 3 (수) |
| `{{(boards.data ?? [])[0]?.name}}` | 첫 항목의 이름 — 레이아웃 편집기 「자동 계산 → n번째 항목」이 만드는 식 |
| `{{(a ?? []).length + (b ?? []).length > 0}}` | 참/거짓 |
| `{{[1,2].length}}` · `{{[1,2][1]}}` | 2 · 2 |
| `{{boards?.data?.[0]?.name}}` | 첫 항목의 이름 |
| ``{{`${items.length}건`}}`` | `3건` |

- 사슬 중간 값이 없으면 `?.` 가 아니어도 빈 값으로 끝냅니다(브라우저는 오류지만 봇 화면은 그 값만 비운다).
- 7.2.2 까지 값 경로는 「괄호 묶음 + 접근」을 몰라 null 을 돌려줬습니다 — `computed`·`$all_props` props·단독 바인딩 글자 노드처럼 값 경로를 쓰는 자리에서 브라우저에는 숫자가 나오는데 봇 화면은 비었고, 기본 템플릿의 모바일 메뉴 「정보·정책」 묶음 조건이 늘 거짓이었습니다.
- 백틱 문자열은 `${식}` 을 원래 값으로 풀어 자바스크립트 글자 변환으로 잇습니다(`${목록}` → `a,b`, `${없는키}` → `undefined`). 이스케이프 `\``·`\$`·`\\`·`\n`·`\t` 를 풀고, 안에 또 백틱 문자열이 와도 됩니다. 백틱 안의 `|`·`>`·`?`·`}}` 는 파이프·연산자·바인딩 끝으로 보지 않습니다. 닫히지 않은 백틱은 빈 값입니다.

### ExpressionEvaluator — 식 계산 오류의 격리와 진단

봇 화면의 식 하나가 계산 중 오류를 내도 **그 값만 비고 나머지 화면은 정상으로 나갑니다**(7.2.3). 경계는 평가기의 공개 진입점 한 곳 — `evaluate()` 의 바인딩 하나, `evaluateRaw()` 의 단일 바인딩, 번역 패스 — 에 있어, 호출하는 자리가 늘어도 새지 않습니다. 오류가 나면 문자열 경로는 빈 글자, 값 경로는 null 을 돌려주고 진단 한 건을 남깁니다.

| 구분 | 내용 |
|------|------|
| 서버 로그 | `warning` — `[SEO] Expression evaluation failed` `{layout, source, expression, error, exception_class}`. 같은 요청에서 같은 자리·식은 한 번만 |
| 자리 이름표(`source`) | `computed.{키}` · `vars.{이름}` · `title` · `description` · `keywords` · `og.{키}` · `twitter.{키}` · `structured_data.{점 경로}` · `init.{키}` · `data_sources.{id}.{endpoint\|params.키\|if}`. 본문 부품은 이름표 없이 식만 |
| 편집기 봇 미리보기 | 응답 `data.warnings: [{source, expression, message}]`(없으면 빈 배열). `message` 는 요청 언어 문장(`seo.preview.expression_failed`). 편집기는 미리보기 아래 경고 줄로 보여 준다 |
| OG 미리보기 | 같은 경계를 지나므로 오류 식이 있어도 200 (응답 모양 불변) |

7.2.2 까지는 예외가 `computed` 에서만 잡혔습니다. `meta.seo` 의 변수·구조화 데이터에서 나면 편집기 봇 미리보기가 HTTP 500 이었고 실제 봇 요청은 봇 화면 전체를 포기했으며, 본문 부품에서 나면 본문 전체가 비었습니다. 페이지 단위 그물(`SeoMiddleware`)과 본문 렌더 그물은 평가기 밖의 예외를 위해 남아 있습니다.

평가기 밖에서 식 결과를 글자로 내보내는 자리(매퍼의 필드 패턴 값·배지·format 모드의 `{키}` 자리에 온 글자가 아닌 prop, 메타 해석기, 데이터소스 인자, OG 미리보기)도 PHP `(string)` 대신 브라우저 글자 규칙(`ExpressionEvaluator::stringify()` — null 빈 글자, 목록·객체 JSON, 참거짓 `true`/`false`)을 거칩니다. 배열 값에서 예외가 나지 않습니다.

### 브라우저와 같은 결과를 잠그는 공용 사례

`tests/Fixtures/seo/expression-parity-cases.json` 하나를 서버 시험(`ExpressionEvaluatorJsParityTest`)과 브라우저 평가기 시험(`SafeExpressionEvaluator.parity.test.ts`)이 함께 읽습니다. 기대값의 정본은 브라우저 평가기의 실행 결과입니다 — 사례를 더할 때는 브라우저 시험으로 기대값을 먼저 확정하고 서버를 맞춥니다. 한쪽만 고치지 않습니다.

### ExpressionEvaluator — $t() / $localized() 전역 함수

| 함수 | 설명 | 예시 |
|------|------|------|
| `$t('key')` | 번역 키 해석 (`$t:key`와 동일) | `{{$t('shop.product.sold_out')}}` |
| `$t('key', {이름: 값})` | 인자 치환 (engine-v1.80.1 과 같은 규칙) | `{{$t('common.row_n', {n: i + 1})}}` |
| `$localized(expr)` | 다국어 객체 → 현재 로케일 값 | `{{$localized(product.name)}}` |

- `$t()`: 기존 `$t:key` prefix 방식의 함수 호출 구문. 삼항 내부에서 사용 가능. 두 번째 인수가 객체면 값(산술·`||`·삼항 식 포함)을 글자로 풀어 치환하고, 객체가 아니면 인자 없는 호출과 같다. 비어 있는 값은 빈 글자
- 인자 치환은 `$t:키|…`·`$t()` 모두 한 번에(`strtr`) 한다 — 앞 인자 값에 든 뒤 인자 자리표시자(`{{column}}`)를 다시 치환하지 않는다
- 자리표시자는 `{{이름}}`·`{이름}`·`:이름` 세 형식을 모두 채운다(7.2.2). 일반 화면 `TranslationEngine.replaceParams` 가 `{{이름}}`·`{이름}` 을 채우고, 레이아웃 편집기가 인라인 편집으로 만드는 사용자 번역(`custom.<레이아웃>.<n>`)은 `{p0}` 처럼 단일 중괄호로 저장한다. 7.2.1 까지 봇 화면은 단일 중괄호를 채우지 않아 그 자리에 `{p0}` 글자가 나갔다
- `$localized()`: `{ko: "상품", en: "Product"}` → 현재 로케일(`ko`) → `"상품"`. fallback: 사이트 기본 언어(`app.site_locale`) → en → 첫 번째 값, 빈 문자열은 건너뜀(`App\Support\LocalizedValue::pick()` — 화면 `$localized` 와 같은 규칙)

### ExpressionEvaluator — 빈 바인딩 뒤 남은 부호 정리

봇 화면이 풀지 못한 식(`+{{미지원함수()}}`)이 빈 글자가 되면 앞뒤 부호만 남으므로, `evaluate()` 는 **빈 바인딩이 있었을 때만** 결과가 2글자 이하의 부호(`+`·`-`·`/`·`*`)뿐이면 빈 글자로 바꿉니다.

- 바인딩이 없는 글자(`/`·`-`)와 비지 않은 바인딩 값(`{{home}}` → `/`)은 그대로 둡니다 — 일반 화면과 같은 값. 7.1.1 이전에는 이것까지 지워 홈 링크(`href="/"`)가 봇 화면에서 href 없는 `<a>` 로 나갔습니다.
- URL 자리(`href`·`src`·`fallbackHref`·이동 액션 `path`)는 세 번째 인자 `dropOrphanOperators: false` 로 평가해 정리하지 않습니다 — `/{{빈값}}` 도 일반 화면처럼 `/` 입니다.

### ExpressionEvaluator — 객체 리터럴 / 스프레드 연산자

객체 리터럴 `{key: value}` 및 스프레드 연산자 `{...obj}` / `[...arr]`를 지원합니다.

**객체 리터럴**:

| 표현식 | 결과 | 설명 |
|--------|------|------|
| `{status: 'active', count: 3}` | `['status' => 'active', 'count' => 3]` | 기본 |
| `{...defaults, size: 'sm'}` | 스프레드 + 오버라이드 | 객체 병합 |
| `{[item.id]: 'value'}` | 동적 키 | computed key |

**배열 스프레드**:

| 표현식 | 결과 | 설명 |
|--------|------|------|
| `[...items, 'new']` | 기존 배열 + 새 요소 | 배열 확장 |
| `[...arr1, ...arr2]` | 두 배열 병합 | 다중 스프레드 |

### SeoRenderer — computed 속성

레이아웃 JSON의 `computed` 섹션을 평가하여 `_computed` / `$computed`에 저장합니다.

7.2.3 부터 템플릿 번역 사전과 파이프 로케일을 화면 초기 상태·`computed` 를 풀기 **전에** 싣습니다 — 그 안의 `$t('키')` 가 번역 문구로 풀립니다. 이전에는 사전을 나중에 실어 `computed` 안 `$t()` 가 빈 글자였습니다(기본 템플릿 모바일 서랍의 문서 링크 글자).

**문자열 표현식**:
```html
<computed name="totalPrice">{{product.data.price * 2}}</computed>
<computed name="label">static text</computed>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "computed": {
    "totalPrice": "{{product.data.price * 2}}",
    "label": "static text"
  }
}
```

**$switch 형식**:
```json
{
  "computed": {
    "badgeClass": {
      "$switch": "{{product.data.status}}",
      "$cases": {
        "active": "bg-green-100 text-green-800",
        "sold_out": "bg-red-100 text-red-800"
      },
      "$default": "bg-gray-100 text-gray-600"
    }
  }
}
```

- 순차 평가: 후속 computed에서 `_computed.xxx`로 이전 결과 참조 가능
- `_computed`와 `$computed`는 동일 (별칭)
- 평가 실패 시 null 설정 후 렌더링 계속 — 식 계산 오류는 평가기가 그 키에 가두고 서버 로그 `warning`(`source: computed.{키}`)을 남깁니다. 평가기 밖의 오류도 같은 열쇠의 `warning` 입니다(7.2.2 까지는 `debug` 라 기본 로그 수준에서 흔적이 없었다)

### ComponentHtmlMapper — classMap (조건부 CSS)

`classMap` 속성으로 조건부 CSS 클래스를 선언적으로 적용합니다.

```json
{
  "classMap": {
    "base": "px-2 py-1 rounded-full text-xs",
    "variants": {
      "active": "bg-green-100 text-green-800",
      "inactive": "bg-gray-100 text-gray-600"
    },
    "key": "{{product.status}}",
    "default": "bg-gray-100"
  }
}
```

- `base`: 항상 적용되는 기본 클래스
- `variants`: key 값에 따라 선택되는 클래스
- `key`: 평가할 표현식
- `default`: 매칭 없을 때 기본 클래스
- 기존 `className`과 병합 가능
- 데스크톱 구간(`responsive.desktop` 등)에 `classMap` 이 있으면 기본 `classMap` 대신 그것을 쓴다(7.2.1). 구간 `classMerge` 는 classMap 까지 해석한 className 에 덧붙인다

### ComponentHtmlMapper — Extension Point props 해석

레이아웃의 `extension_point` 노드를 확장이 교체(또는 추가)하면, 호스트가 선언한 `props` 가 주입 컴포넌트의 최상위 키 `extensionPointProps` 로 전달됩니다. 주입 컴포넌트는 `{{extensionPointProps.content}}` 형태로 그 값을 참조합니다.

SEO 렌더링은 `renderComponent()` 진입 시점에 이 값을 해석해 데이터 컨텍스트의 `extensionPointProps` 에 넣습니다.

- 해석 시점: `responsive` 병합·`if` 판정·`iteration` 전개보다 **먼저** — 조건식과 반복 소스도 이 값을 참조할 수 있어야 하기 때문입니다.
- 적용 범위: 해당 노드와 **자손 전체**. 형제 노드에는 전달되지 않습니다.
- 반복 내부: 반복 항목마다 재해석하지 않고 바깥 컨텍스트 기준으로 한 번만 해석한 뒤 상속합니다.
- 값 해석: 문자열 표현식은 원본 타입을 유지한 채 해석됩니다(불리언·숫자·배열 보존). 중첩 객체는 재귀 해석합니다.

`extensionPointCallbacks` 는 **의도적으로 해석하지 않습니다**. SEO 파이프라인에는 액션 실행기가 없고, 액션 정의 배열을 컨텍스트에 넣으면 HTML 에 직렬화 파편이 노출될 수 있습니다. 봇에게 보여야 할 내용을 콜백 경유로 만들지 마세요.

미해석 시 증상: 확장이 교체한 본문 영역이 내용 없는 빈 요소(`<div></div>`)로 출력되고, 메타 태그에는 본문이 들어가 **메타와 화면 본문이 어긋납니다**.

호스트가 넘기는 판정 값(예: `isHtml`)은 비교식으로 쓰이는 경우가 많습니다(`{{(post.data?.content_mode ?? 'text') === 'html'}}`). 비교·논리 연산의 결과는 참/거짓 값으로 해석되므로 주입 컴포넌트의 `{{extensionPointProps.isHtml ?? true}}` 같은 기본값 폴백이 의도대로 동작합니다.

### 봇 화면의 HTML 정화

사용자가 작성한 본문(게시글·답변글·페이지·상품 설명)은 **일반 화면과 같은 강도로 정화한 뒤** 봇 화면에 넣습니다. 정화를 생략하면 봇 화면에서만 저장된 스크립트가 살아남아, 주소에 봇 파라미터를 붙이는 것만으로 실행됩니다.

판정 규칙은 일반 화면의 `HtmlContent` 컴포지트와 같습니다.

| `isHtml` | 봇 화면 출력 | 일반 화면 |
|---|---|---|
| `false` | 전체 이스케이프 — 태그가 글자로 보입니다 | 동일 (평문 렌더링) |
| `true` 또는 미지정 | 위험 요소를 제거한 뒤 HTML 로 출력 | 동일 (DOMPurify) |

정화 규칙 (`app/Seo/HtmlSanitizer.php`)

- 스크립트 실행·외부 콘텐츠 삽입·문서 구조 조작 태그는 제거합니다. 본문 텍스트를 품을 수 있는 태그는 요소만 벗기고 글자는 남깁니다.
- `on*` 이벤트 핸들러 속성은 전부 제거합니다(목록에 없는 신규 이벤트 포함).
- `href`/`src` 등 URL 속성은 허용 스킴만 남깁니다. `javascript:` 는 제어문자를 끼워 넣은 우회 형태까지 차단하고, `data:` 는 이미지 형식만 허용합니다.
- 외부 링크에는 `rel="noopener noreferrer"` 를 보강합니다.
- 파싱에 실패하면 정화되지 않은 HTML 을 내보내지 않고 전체를 이스케이프합니다.
- 코어 환경설정 「본문 콘텐츠」에서 켠 후보 태그(그림 설명 `figcaption`, 업로드 `video`·`audio`·`source`, 외부 영상 `oembed`)와 운영자 추가 태그는
  제거·벗김 목록에서 빠집니다(`App\Support\Content\ContentHtmlPolicy`, 7.1.5). 정화 뒤 `finalize('bot')` 이 후보 태그의 속성을 정해진 것만 남기고,
  미디어 `src`·`poster` 는 서빙 주소 패턴에 맞을 때만 남기며, `<oembed url>` 은 원래 주소의 `nofollow` 링크로 바꿉니다(http(s) 가 아니면 지움).
  봇 화면에는 iframe 을 내보내지 않습니다.
- 서빙 주소 패턴은 확장이 등록한 실제 본문 미디어 서빙 라우트에서 만들어집니다(`App\Support\Content\MediaSourceRoutes`, 7.1.5). 꺼진 확장의
  라우트는 빠지므로 그 확장의 미디어 요소는 봇 화면에서 지워지고, 경로 모양만 흉내 낸 주소도 지워집니다. 사람 화면(`render_policy.media_src_patterns`)과
  같은 목록입니다.
- 「그림 캡션」을 끄면 `finalize('bot')` 이 `figcaption` 을 내용째 지우고 그림은 남깁니다 — 사람 화면(`render_policy.drop_tags`)과 같습니다.
  「외부 영상 삽입」을 끄면 `<oembed url>` 은 늘 원래 주소 링크입니다(사람 화면도 같은 링크).

차단 목록의 기준은 일반 화면 컴포넌트의 DOMPurify 설정입니다(`templates/_bundled/sirsoft-basic/src/components/composite/HtmlContent.tsx`). **한쪽만 바꾸면 두 화면의 정화 강도가 어긋나므로 함께 갱신**하세요. 계약은 `tests/Unit/Seo/HtmlSanitizerTest.php` 와 `tests/Unit/Seo/ExtensionPointPropsRenderingTest.php` 가 잠급니다.

`purifyConfig` prop(일반 화면의 DOMPurify 설정 오버라이드)은 봇 화면에서 해석하지 않습니다 — 기본 정화 규칙만 적용됩니다.

### 데이터소스 화이트리스트

봇 렌더링은 `meta.seo.data_sources` 에 적힌 id 만 미리 조회합니다. **화면이 쓰는 데이터소스는 빠짐없이 선언**하세요. 빠지면 그 값은 늘 비어 있고, 그 값을 조건으로 삼는 블록이 통째로 사라져 머리말과 꼬리말만 있는 화면이 색인됩니다.

봇에게 의미가 없어 일부러 제외하는 경우(브라우저 저장값이 필요한 목록, 로그인 사용자 전용 데이터 등)는 `tests/Unit/Seo/SeoLayoutDataSourceDeclarationTest.php` 의 면제 목록에 사유와 함께 등록합니다. 그 테스트가 번들 템플릿 레이아웃을 전수 순회해 미선언 참조를 차단합니다.

### SEO 렌더러 지원 노드 키 (SSoT)

일반 화면(React)과 봇 화면(PHP)은 같은 레이아웃 JSON 을 각각 렌더합니다. 한쪽에만 기능을 추가하면 봇 화면에서 그 부분이 조용히 사라지므로, 지원 범위를 아래 표로 고정합니다. 이 표가 두 렌더러 지원 범위의 단일 기준(SSoT)입니다.

"봇 화면 처리 위치" 는 파일 경로 + 메서드로 적습니다. 줄 번호는 리팩터링마다 어긋나 오히려 잘못된 근거가 되므로 넣지 않습니다 — 메서드명으로 찾으세요.

| 노드 키 | 일반 화면 | 봇 화면 | 봇 화면 처리 위치 | 비고 |
|---------|----------|--------|------------------|------|
| `name` / `type` / `props` / `children` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::renderComponent` / `renderTag` / `renderChildren` | |
| `text` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::resolveNodeText` | `children` 보다 우선 (양쪽 동일). 키가 있으면 값이 비어도 `children` 으로 폴백하지 않음. `true`/`false`/`null` 로 평가되면 아무것도 출력하지 않음 (JSX 시맨틱). 단, 자체 렌더링을 가진 집합 컴포넌트(아래 `render` 모드)에서는 컴포넌트 출력이 먼저다 — 일반 화면에서도 `Select` 는 `options` 로 스스로 그리고 `text` 를 쓰지 않는다 |
| children 배열 내 문자열 | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::render` | 이스케이프만 하고 리터럴 출력 — 표현식·번역 미해석 (React 동일) |
| `if` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::evaluateBooleanExpression` | 거짓 판정: `''`, `false`, `0`, `null`, `undefined` (대소문자·공백 무시) |
| `condition` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::shouldRender` | `if` 의 별칭 |
| `conditions` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::evaluateConditions` | 문자열 / `{and:[]}` / `{or:[]}` / `[{if:…}]` 체인. 빈 AND=참, 빈 OR=거짓. 어느 형식도 아니면 **렌더링**(양쪽 동일 — 숨기면 봇 화면에서만 사라짐) |
| `iteration` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::renderIteration` | `item_var` / `index_var` 별칭 포함. 자동 변수 `{item_var}_index` 도 양쪽 동일 주입 (engine-v1.56.0 패리티) |
| `type: "iterator"` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::normalizeIteratorNode` | `data`/`itemName`/`indexName` → `iteration` 변환 |
| `classMap` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::resolveClassMap` | |
| `responsive` | 전체 브레이크포인트 | 데스크톱 폭만 | `app/Seo/ComponentHtmlMapper.php::applyResponsiveOverrides` / `matchingBreakpointKey` | 봇=데스크톱 고정. `props`/`if`/`text`/`children`/`iteration`/`classMap`/`classMerge` 오버라이드 반영. 매칭 키가 여럿이면 **하나만** 적용 — 커스텀 범위 > 프리셋, 좁은 범위 > 넓은 범위 (양쪽 동일) |
| `responsive.*.classMap` | ✅ | ✅ (데스크톱 구간) | `app/Seo/ComponentHtmlMapper.php::applyResponsiveOverrides` → `resolveClassMap` | 구간 classMap 이 기본 classMap 을 대신한다(양쪽 동일). 7.2.1 전에는 양쪽 모두 무시해 그 구간의 classMap 클래스가 빠졌다. 일반 화면의 셀과 반복 항목 렌더도 7.2.1 부터 같은 순서로 적용한다 |
| `responsive.*.classMerge` | ✅ | ✅ (데스크톱 구간) | `app/Seo/ComponentHtmlMapper.php::applyResponsiveClassMerge` / `app/Support/Style/ClassMerger.php::applyResponsive` | 7.2.1(engine-v1.98.0). 바인딩과 classMap 을 해석한 className 에 구간에서 바뀐 토큰만 덧붙인다. 교체 규칙(같은 축, 같은 변형, 확장 CSS 앞글자를 떼고 판정, 같은 토큰 한 번)은 엔진 `applyResponsiveClassMerge` 와 같다. 단계 숫자가 없는 색 이름(`bg-white` 등)은 양쪽 모두 교체하지 않는다([반응형 레이아웃](../frontend/responsive-layout.md#바뀐-클래스만-덧붙이기-class-merge)) |
| `extensionPointProps` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::injectExtensionPointContext` | 자손 상속 |
| `default` (extension_point 호스트) | ✅ | ✅ | 렌더 전 단계에서 처리 | 확장이 꺼져 있을 때 쓰는 기본 children — 주입 단계에서 교체·전개되어 렌더러에는 남지 않음 |
| `callbacks` (extension_point 호스트) | ✅ | ❌ (의도) | 미처리 | 주입 단계에서 `extensionPointCallbacks` 로 부착 — 봇 화면에는 액션 실행기가 없음 |
| `type: "extension_point"` 호스트 (반복 항목 안 포함) | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::renderComponent` → `renderTag` (`div` 폴백) | 주입된 children 을 감싸는 래퍼. `iteration` 항목 안에서도 같은 경로로 그 항목의 컨텍스트로 그린다 — React 는 engine-v1.73.0 에서 `renderItemChildren` 분기를 더해 이 동작에 맞췄다. 호스트 속성은 양쪽 모두 허용 목록만 싣고, `layout`/`columns`/`gap` 을 컨테이너 클래스로 접는 것은 React 만 한다(봇 화면의 내용에는 영향 없음) |
| `date` / `datetime` 파이프 | 브라우저 시간대 | 보는 사람 시간대(오프셋 입력만) | `app/Seo/PipeRegistry.php::toCarbon` | 숫자 타임스탬프·오프셋이 붙은 값(`Z`/`+hh:mm`)은 보는 사람 시간대(`user_timezone` → 사이트 기본)로 옮겨 찍고, 오프셋 없는 문자열은 이미 표시용 벽시계 값(`*_formatted`)으로 보고 그대로 찍는다. 봇 HTML 에는 서버가 만든 `*_formatted` 를 바인딩하는 것이 가장 안전하다(브라우저 화면의 파이프 시간대 처리는 후속 과제) |
| `computed` / `extends` / 파셜 | ✅ | ✅ | `app/Seo/SeoRenderer.php::resolveComputed` / `app/Services/LayoutService.php::getLayout` | 레이아웃 병합·설치 시점에 처리 |
| `$t:` / `$t:defer:` | ✅ | ✅ | `app/Seo/ExpressionEvaluator.php::resolveTranslation` · 공용 번역 패스 `ExpressionEvaluator::resolveTranslationsDeep`(일반 화면 `DynamicRenderer.resolveTranslationsDeep` 의 짝 — `ComponentHtmlMapper` 가 값 생산 지점과 렌더 모드 진입점에서 호출) | 봇 화면은 지연 개념이 없어 동일 키로 해석. 면제는 `{{raw:…}}` 결과·JSON 모양 문자열·액션 정의 객체(일반 화면과 같음). 인자 값의 `{{…}}`(파이프·`\|\|` 포함)는 인자를 나눈 뒤 푼다(engine-v1.80.1). **빈 인자 값(`이름=`·`{{없는.경로}}`)은 빈 글자로 치환한다** — 일반 화면은 그 인자를 빼서 자리표시자(`{{name}}`)가 남지만(빈 인자 진단 단서), 봇 화면은 없는 키를 빈 글자로 내는 것과 같은 이유로 색인 HTML 에 자리표시자를 싣지 않는다(의도된 차이). 값이 빌 수 있는 줄은 레이아웃에서 `if` 로 숨기거나 대체 문구를 준다 |
| `$t(키, 인자)` 식 안 인자 | ✅ | ✅ | `app/Seo/ExpressionEvaluator.php::evaluateTranslationFunction` / `translateKey` | engine-v1.80.1 — 객체 인자 치환, 값은 글자 그대로 |
| `$t:키\|count=N` 복수형 변형(`키_one` 등) | ✅ | ✅ | `app/Seo/ExpressionEvaluator.php::pluralVariant` | engine-v1.78.7 — 현재 로케일 CLDR 범주로 `키_{범주}` 를 먼저, 없거나 other 면 기본 키. intl 이 없으면 ko·ja·zh 등 other, 나머지 1 → one 근사([다국어 처리](../frontend/data-binding-i18n.md#수에-따른-단수복수-engine-v1787)) |
| `actions` | ✅ | 링크만 | `app/Seo/ComponentHtmlMapper.php::extractLinkAction` | 페이지 이동/새 창 열기 액션만 `<a href>` 로 승격 — sequence·parallel·conditions·switch·중첩 sequence 안까지, 최상위 `target` 경로 포함(7.1.3) |
| 정적 링크(`a`)의 `target`·`rel`·`fallbackHref`·`disabled` | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::presetAnchorAttributes` | 템플릿 `A` 컴포넌트와 같은 규칙(7.1.1) — `target="_blank"` 면 `rel` 에 `noopener noreferrer` 를 합치고(받은 토큰 유지), `fallbackHref` 가 있으면 이 사이트 주소가 아닌 href(다른 사이트·`//host`·`https://이 사이트//다른호스트`·`#`·실행 스킴)를 그 주소로, `disabled` 가 참이면 href 를 빼고 `role="link"`. 대체 주소가 없는 href 는 양쪽 모두 그대로(실행 스킴만 `#`) — 같은 출처 전체 주소·외부 주소를 경로로 바꾸지 않는다. `mergeQuery` 는 봇 화면이 합치지 않는다(이동 액션의 `mergeQuery` 와 같음) |
| `extensionPointCallbacks` | ✅ | ❌ (의도) | 미처리 | 액션 실행기 부재 |
| `lifecycle` / `dataKey` / `trackChanges` | ✅ | ❌ (무해) | 미처리 | 입력·생명주기 전용 |
| `slot` / `slotOrder` | ✅ | ❌ (무해) | `app/Services/LayoutService.php::replaceSlots` 에서 선처리 | 레이아웃 병합 단계에서 제거 |
| `sortable` / `itemTemplate` / `expandChildren` / `component_layout` | ✅ | ❌ (무해) | 미처리 | 조작 후 노출되는 화면 |
| `isolatedState` / `$parent` / `_isolated` | ✅ | ❌ (무해) | 미처리 | 격리·모달 부모 컨텍스트 |
| `blur_until_loaded` / 노드 최상위 `style` | ✅ | ❌ (무해) | 미처리 | 표현 전용 |
| 노드 최상위에 잘못 놓인 컴포넌트 prop (`size` 등) | ❌ | ❌ | 미처리 | 양쪽 모두 `props` 객체만 읽으므로 무시됨 — 값을 적용하려면 `props` 안으로 옮겨야 함 |
| `comment` / `_comment` 접두 계열 (`_comment_id` 등) | ❌ | ❌ | 미처리 | 개발자 주석 메타 — 양쪽 렌더러 모두 무시. `_comment` 는 접두사 계열로 판정한다 (`SeoNodeKeyParityTest::isCommentKey`) |
| `props.isHtml` (콘텐츠 노드) | ✅ | ✅ | `app/Seo/ComponentHtmlMapper.php::renderRawMode` | 거짓이면 이스케이프, 참(기본)이면 정화 후 HTML — "봇 화면의 HTML 정화" 참조 |
| `props.value` (폼 제어) | 속성 | 속성 | `app/Seo/ComponentHtmlMapper.php::resolveTextContent` | `select`/`option`/`input`/`textarea` 등에서는 글자로 승계하지 않음 — 선택 목록은 `options` 로 항목 라벨을 그림 |
| `props.purifyConfig` | ✅ | ❌ (의도) | 미처리 | 봇 화면은 기본 정화 규칙만 적용 |
| `modals` | ✅ | ❌ (무해) | `SeoRenderer` 가 `components` 만 렌더 | 봇 화면은 모달을 렌더하지 않음 |
| 레이아웃 최상위 `state` / `initLocal` / `initGlobal` | ✅ | ✅ | `app/Seo/SeoRenderer.php::resolveInitStateBlock` / `resolveInitActionState` | `init_actions` 의 상태 설정(로컬/전역)도 반영. 최상위 블록은 식을 풀지 않는 정적 기본값(브라우저와 같음, 7.2.3) |
| **데이터소스 레벨** `initLocal` 옵션 | ✅ | ❌ (의도) | 미처리 | 봇 화면 미지원 확정 (2026-08-25) — 이 옵션을 쓰는 화면(장바구니·주문서·프로필 수정·게시판 작성 폼 등)은 인증·인터랙션 화면이라 봇 렌더 가치가 없다. 봇 노출이 필요한 상태 시드는 레이아웃 최상위 `initLocal`/`state` 를 사용한다 |

이 표는 `tests/Unit/Seo/SeoNodeKeyParityTest.php` 의 분류 목록과 동기 유지합니다. 표를 바꾸면 그 테스트의 목록도 함께 바꿔야 합니다. 반대로 레이아웃에 새 노드 키가 등장하면 그 테스트가 실패하므로, 봇 화면에서 해석이 필요한지 판단한 뒤 양쪽을 갱신하세요.

확장 포인트 쪽 서술은 [layout-extensions.md "Extension Point 데이터 전달"](../extension/layout-extensions.md), 레이아웃 작성자 관점 요약은 [layout-json.md](../frontend/layout-json.md) 를 참조하세요.

### 요청 Host 를 믿지 않습니다 (SeoUrl · 데이터소스 호출 주소)

Host 헤더는 방문자가 마음대로 적어 보낼 수 있습니다. 예전에는 봇 화면이 Laravel `url()`(요청 Host 기준)로 절대 URL 을 만들어 두 가지 결함이 있었습니다(KVE-2026-2333/2334).

- **캐시 오염** — canonical·og:url·hreflang·이미지 주소에 위조 Host 가 박힌 화면이 캐시에 남아 이후 정상 방문자에게 나갔습니다.
- **요청 위조(SSRF)** — 데이터소스를 부르는 내부 API 주소도 요청 Host 로 만들어, 서버가 공격자가 고른 호스트·포트로 요청을 보내고 그 응답을 봇 화면에 실었습니다. TLS 검증까지 꺼져 있었습니다.

지금은 봇 화면이 쓰는 절대 URL 을 모두 `App\Seo\SeoUrl` 로 만듭니다 — 기준은 요청이 아니라 `APP_URL` 입니다. 같은 사이트를 여러 도메인으로 서빙해도 canonical 은 APP_URL 하나로 모입니다. **`APP_URL` 이 실제 사이트 주소와 다르면 canonical·og:url 과 데이터소스 호출이 틀어지므로 반드시 맞춥니다**(비어 있으면 상대 경로가 나갑니다).

데이터소스 호출은 다음 규칙을 따릅니다.

- 호출 주소 = `APP_URL` + 엔드포인트 경로. 엔드포인트 표현식(`{{query.*}}` 등)이 `https://다른곳/…` 을 만들어도 경로 조각이 될 뿐이고, 조립 결과를 `OutboundUrlValidator::isHostAllowed()` 로 한 번 더 확인합니다(scheme·userinfo·host·port 가 APP_URL 과 같아야 통과). 레이아웃 엔드포인트에 외부 절대 URL 을 적는 것은 지원하지 않습니다.
- 리다이렉트는 APP_URL 안에서만 따릅니다(http→https 같은 정상 전환은 통과, 최대 3회).
- TLS 검증은 켜 둡니다. 단 APP_URL 호스트가 **루프백(127.0.0.0/8·::1)으로 풀리는 서버**(자기 도메인을 hosts 로 127.0.0.1 에 묶은 구성, 자가서명 인증서를 쓰는 로컬 개발)에서는 연결을 가로챌 경로가 없어 검증을 생략하고, 판정한 주소로 연결을 고정(CURLOPT_RESOLVE)합니다. APP_URL 이 외부 IP 로 풀리는데 인증서를 PHP 가 검증하지 못하면(자가서명·CA 번들 없음) 데이터소스가 fallback 으로 채워지고 `[SEO] DataSource API error` 경고가 남습니다.

마지막 겹으로 전역 `TrustHosts` 미들웨어가 APP_URL 의 도메인·하위 도메인·www 쌍(`www.` 를 붙이거나 뗀 주소)과 `TRUSTED_HOSTS` 가 아닌 Host 로 온 요청을 받지 않습니다(운영 환경·설치 완료 후, `config/trustedhosts.php`). 이 검사는 포트를 보지 않으므로 코드 쪽 방어를 대신하지 않습니다.

### DataSourceResolver — 내부 호출 표식 헤더

SEO 렌더러는 화면을 만들려고 데이터 소스 API 를 서버 자신에게 HTTP 로 부릅니다(봇 방문 렌더, 글 작성·수정 직후 캐시 재생성). 이 호출은 사람의 열람이 아니므로, `DataSourceResolver` 는 모든 내부 호출에 `X-G7-Seo-Render` 헤더를 붙입니다. 값은 앱 키로 만든 HMAC 서명이라 바깥 요청이 흉내 낼 수 없습니다.

받는 쪽은 `App\Seo\SeoRenderRequest::matches($request)` 로 판정해 조회수 같은 열람 집계에서 뺍니다(서명이 틀린 헤더는 일반 요청으로 취급). 예: 게시판 상세 API 는 이 요청을 조회수로 세지 않습니다 — 세면 글을 쓰자마자 조회수가 1 이 되고, 서버 IP 로 잡힌 1회 판정 키가 같은 IP 의 비로그인 방문을 막습니다.

```php
use App\Seo\SeoRenderRequest;

if (SeoRenderRequest::matches(request())) {
    return false; // 서버 자신의 렌더 호출 — 열람으로 세지 않는다
}
```

### DataSourceResolver — params 쿼리 파라미터 해석

data_source 정의에 `params` 필드가 있으면 해당 값을 해석하여 API 호출 시 쿼리 파라미터로 전달합니다.

```html
<json key="id">"products"</json>
<json key="endpoint">"/api/modules/sirsoft-ecommerce/products"</json>
<json key="method">"GET"</json>
<json key="params">{"page":"{{query.page ?? 1}}","per_page":12,"sort":"{{query.sort ?? 'latest'}}","category_slug":"{{route.slug}}"}</json>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
    "id": "products",
    "endpoint": "/api/modules/sirsoft-ecommerce/products",
    "method": "GET",
    "params": {
        "page": "{{query.page ?? 1}}",
        "per_page": 12,
        "sort": "{{query.sort ?? 'latest'}}",
        "category_slug": "{{route.slug}}"
    }
}
```

| params 값 유형 | 동작 |
|---------------|------|
| `{{query.xxx}}` | URL 쿼리 파라미터에서 해석 |
| `{{route.xxx}}` | 라우트 파라미터에서 해석 |
| 숫자 리터럴 | 그대로 전달 |
| `{{query.xxx ?? 'default'}}` | null coalescing 지원 |

- 빈 문자열로 해석된 값은 전달하지 않음 (선택적 파라미터)
- `params`가 빈 배열이면 쿼리 파라미터 미추가

### iteration — 레이아웃 스키마 호환

`iteration` 속성의 데이터 경로 키는 레이아웃 JSON 스키마 규격인 `source`를 사용합니다. `data` 키는 레거시 호환 fallback입니다.

```json
"iteration": { "source": "{{path.to.array}}", "item_var": "item" }
```

### render_modes — 5가지 렌더 타입

엔진은 5가지 **범용 렌더 타입**을 지원합니다. 렌더 모드 이름(image_gallery 등)은 템플릿이 자유롭게 정의합니다.

| 타입 | 역할 | 설명 |
|------|------|------|
| `iterate` | 배열 데이터 순회 → 아이템별 HTML 생성 | `item_tag`, `item_attrs`, `item_content`, `badge_field`. `item_attrs` 와 `item_content` 를 함께 선언하면 속성과 라벨을 모두 그립니다(`<option value="…">라벨</option>`) |
| `format` | 포맷 문자열 `{key}` 플레이스홀더 치환 | `format`, `defaults` (component_map 엔트리에서 정의) |
| `raw` | 사용자 작성 콘텐츠 출력 | `source`. `isHtml` prop 판정에 따라 이스케이프 또는 정화 후 출력 — "봇 화면의 HTML 정화" 참조 |
| `fields` | 객체 prop에서 필드 추출 → 개별 HTML 생성 | `fields` (컴포지트 컴포넌트 SEO 렌더링용) |
| `pagination` | 페이지네이션 링크 생성 | `max_links` (기본 10), 현재 페이지 `<span>` + 나머지 `<a href="?page=N">` |

#### format 타입 상세

포맷 문자열의 `{key}` 플레이스홀더를 **3단계 우선순위**로 치환합니다:

1. **컴포넌트 props** — 레이아웃 JSON에서 명시적으로 전달한 값 (최우선)
2. **seoVars** — `meta.seo.vars`에서 해석된 값 (사이트명 등 동적 설정값)
3. **defaults** — seo-config.json의 component_map 엔트리에 정의된 기본값 (최종 폴백)

```json
// component_map 예시
"Header": {
    "tag": "header",
    "render": "text_format",
    "format": "{siteName}",
    "defaults": { "siteName": "G7" }
}

// 레이아웃 meta.seo.vars 예시
"vars": {
    "siteName": "$core_settings:general.site_name"
}
```

위 설정에서 Header 렌더링 결과:
- `site_name` 설정값이 `"My Store"`이면 → `<header>My Store</header>`
- `site_name` 설정값이 비어있으면 → `<header>G7</header>` (defaults 폴백)

#### fields 타입 상세

컴포지트 컴포넌트(ProductCard 등)가 받는 객체 prop에서 필드를 추출하여 SEO용 HTML을 생성합니다.

**source 옵션**:

| source 값 | 동작 | 사용 예시 |
|-----------|------|----------|
| `$props_source` | `component_map`의 `props_source` 키에 해당하는 단일 prop을 데이터로 사용 | ProductCard (`props_source: "product"`) |
| `$all_props` | 모든 props 표현식을 해석하여 데이터 객체로 사용 | Header/Footer (siteName, boards 등 다수 props) |

`$all_props`는 컴포넌트의 모든 props를 재귀적으로 해석하여 하나의 데이터 객체로 조합합니다. `{{expression}}` prop 은 식을 평가하고, `{{ }}` 없이 적은 문자열 prop(예: `"$t:footer.about"`)도 그대로 싣습니다. 그 다음 일반 화면과 같이 **리프 값까지 번역 패스**(`$t:` 해석)를 통과시키므로, 어느 prop 에 적은 `$t:` 든 봇 화면에서도 번역된 문구로 나갑니다(아래 「`$t:` 번역 키 지원」). 컴포지트 컴포넌트가 여러 개의 독립적인 데이터를 props로 받는 경우에 적합합니다.

```json
"product_card_view": {
    "type": "fields",
    "source": "$props_source",
    "link": {
        "href": "/products/{product_code|id}",
        "base_url": "$prop:shopBase"
    },
    "fields": [
        { "tag": "img", "thumbPreset": "md", "attrs": { "src": "{thumbnail_url}", "alt": "{name_localized|name}", "loading": "lazy" } },
        { "tag": "h3", "content": "{name_localized|name}" },
        {
            "tag": "p",
            "children": [
                { "tag": "span", "content": "{primary_category}", "if": "{primary_category}" },
                { "tag": "span", "content": "{brand_name}", "if": "{brand_name}" }
            ]
        },
        {
            "tag": "p",
            "children": [
                { "tag": "span", "content": "{selling_price_formatted}" },
                { "tag": "del", "content": "{list_price_formatted}", "if": "{discount_rate}" },
                { "tag": "span", "content": "{discount_rate}%", "if": "{discount_rate}" }
            ]
        },
        { "tag": "p", "iterate": "labels", "item_tag": "span", "item_content": "{name}" },
        { "tag": "span", "content": "{sales_status_label}", "if": "{sales_status}" }
    ]
}
```

**렌더 모드 속성**:

| 키 | 타입 | 설명 |
|----|------|------|
| `link` | object | 모든 필드를 `<a>` 태그로 래핑 |
| `link.href` | string | 링크 URL 패턴 — `{field}` 플레이스홀더 사용 (미해석 시 링크 미생성) |
| `link.base_url` | string | URL 접두사. `$prop:name` — 그 컴포넌트가 받은 prop 을 화면처럼 평가한 값(빈 문자열도 값 — 상점을 루트에 붙인 사이트). `$global:key` — 렌더 문맥 `_global.key`, 없으면 globalResolver(모듈·플러그인 설정 식). `$var:name` — 그 화면 `meta.seo.vars` 값. 그 밖은 글자 그대로 |

**필드 속성**:

| 필드 키 | 타입 | 설명 |
|---------|------|------|
| `tag` | string | HTML 태그 |
| `content` | string | `{field\|alt}` 패턴으로 값 추출 (리터럴 혼합 가능: `{discount_rate}%`) |
| `attrs` | object | 속성 기반 렌더링 (img 등) — `{field}` 패턴 |
| `thumbPreset` | string | `tag: "img"` 항목의 썸네일 규격 — 템플릿 Img 의 `thumbPreset` 과 같은 계약. src 가 `?size=` 주소, srcset 이 2배 밀도 후보가 된다(같은 출처 + 등록된 서빙 경로만, `attrs.srcset` 을 적으면 그 값 유지). 속성으로는 나가지 않는다 |
| `children` | array | 중첩 필드 그룹 — 자식 필드를 재귀 렌더링, 모든 자식이 빈 결과면 래퍼 태그 미출력 |
| `if` | string | 조건부 렌더링 — `{field}` 값이 비어있으면 스킵 |
| `class` | string | CSS class 속성 |
| `iterate` | string | 배열 필드명 — 순회하여 `item_tag`/`item_content`로 렌더링 |
| `item_tag` | string | iterate 내 아이템 태그 (기본: `span`) |
| `item_content` | string | iterate 내 아이템 콘텐츠 패턴 |
| `item_attrs` | object | iterate 내 아이템별 동적 HTML 속성 — `{field}` 패턴 (예: `{ "href": "/board/{slug}" }`) |

**기대 출력** (위 설정 기준):
```html
<article>
  <a href="/shop/products/P123">
    <img src="https://example.com/api/modules/sirsoft-ecommerce/product-image/abc?size=md" srcset="https://example.com/api/modules/sirsoft-ecommerce/product-image/abc?size=md 1x, https://example.com/api/modules/sirsoft-ecommerce/product-image/abc?size=lg 2x" alt="상품명" loading="lazy">
    <h3>상품명</h3>
    <p><span>의류</span><span>나이키</span></p>
    <p><span>10,000원</span><del>15,000원</del><span>33%</span></p>
    <p><span>베스트</span><span>무료배송</span></p>
    <span>판매중</span>
  </a>
</article>
```

**`$t:` 번역 키 지원**:

봇 화면은 `$t:key` 를 **두 축**에서 번역합니다. 일반 화면이 props 를 ①바인딩 → ②번역 순으로 푸는 것과 같은 결과를 내기 위해서입니다.

| 축 | 어디에 적은 `$t:` 인가 | 언제 번역되는가 |
| --- | --- | --- |
| 설정 축 | `seo-config.json` 패턴에 직접 적은 토큰 — `content`·`item_content`·`item_attrs`·`attrs`·`format`·`defaults` 등 렌더 모드 전부 | 렌더 모드에 들어갈 때 한 번 |
| 데이터 축 | 레이아웃이 컴포넌트에 넘긴 값 — `$all_props` 의 prop(중첩 객체·`$switch` 분기 값 포함), `$props_source` 객체, `iterate` 항목 값(문자열 배열 포함), `format` 의 `{key}`·`{key.sub}` 치환 값, `meta.seo.vars` 값 | 바인딩을 해석한 직후, 마크업으로 내보내기 전 |

- **`$t:defer:` 도 같은 키로 즉시 해석합니다.** 봇 화면에는 지연 개념이 없습니다.
- **번역하지 않는 값(면제) 3종** — 일반 화면과 같은 규칙입니다.
  - 번역 면제 바인딩(`{{raw:식}}`)의 결과 — `raw:` 를 붙인 목록·객체 prop 도 종전처럼 그리되 항목 값을 번역하지 않습니다. 한 글자에 다른 문구와 섞여 있으면(`{{raw:이름}}$t:키`) raw 값만 빼고 번역합니다(7.2.3, 종전에는 옆의 `$t:키` 가 키 그대로 나갔습니다)
  - 반복(`iteration`)의 목록 — 목록을 미리 번역하지 않고 항목을 그리는 자리에서 번역합니다. 그래서 항목 자리의 `{{raw:…}}` 도 일반 화면처럼 원문으로 나옵니다
  - 중괄호(`{…}`) 또는 대괄호(`[…]`)로 감싸인 JSON 모양 문자열 — 데이터의 일부로 봅니다
  - 액션 정의 객체(`handler` + `params`·`actions` 등, 또는 `actionRef`) — 액션 안의 `$t:` 는 실행 시점에 번역됩니다
- **없는 키는 빈 글자가 됩니다.** 일반 화면은 키 글자를 보이지만, 봇 화면은 색인 HTML 에 키 글자를 싣지 않습니다(의도된 차이). 그래서 필드 값이 비면 `if` 게이트처럼 **그 줄이 출력되지 않습니다.**
- **인자 식은 원문에 적힌 것만 계산합니다.** `$t:키|이름={{식}}` 의 식은 레이아웃·`seo-config.json` 에 그대로 적힌 것만 계산하고, 데이터(글 제목·이름 등)에 든 식은 글자로 둡니다(engine-v1.103.0 과 같은 규칙). `iterate` 항목 값도 식으로 다시 평가하지 않습니다.
- **설정 패턴의 번역 인자는 바깥 문맥으로 풀립니다.** `item_content` 에 적은 `$t:키|이름={{…}}` 의 인자가 반복 항목 값을 가리키면 빈 글자가 됩니다 — 항목 값을 번역 인자로 쓰려면 레이아웃에서 번역된 값을 데이터로 넘기세요.
- **대체 필드 패턴(`{a|b}`) 안에 `$t:` 를 섞지 않습니다.** 그 문자열은 JSON 모양으로 보여 번역되지 않습니다. 대체 문구가 필요하면 필드 하나를 더 두고 `if` 로 가르세요.

설정 축의 대표 용도는 정적 네비게이션 링크 등 하드코딩 텍스트 대신 다국어 키를 쓰는 것입니다.

```json
"header_nav": {
    "type": "fields",
    "source": "$all_props",
    "fields": [
        { "tag": "a", "attrs": { "href": "/" }, "content": "{siteName}" },
        {
            "tag": "nav",
            "children": [
                { "tag": "a", "attrs": { "href": "/" }, "content": "$t:nav.home" },
                { "tag": "a", "attrs": { "href": "/boards/popular" }, "content": "$t:nav.popular" },
                { "tag": "a", "attrs": { "href": "/shop/products" }, "content": "$t:nav.shop" }
            ]
        },
        {
            "tag": "nav",
            "iterate": "boards",
            "item_tag": "a",
            "item_content": "{name}",
            "item_attrs": { "href": "/board/{slug}" }
        }
    ]
}
```

위 설정에서 `$t:nav.home`은 번역 파일(`lang/partial/ko/nav.json`)의 `home` 키 값("홈")으로 치환됩니다.

**`$all_props` + `item_attrs` 사용 예시**:

`iterate` 필드에 `item_attrs`를 지정하면 각 아이템에 `{field}` 패턴으로 동적 속성을 렌더링합니다:

```html
<!-- iterate: "boards", item_attrs: { "href": "/board/{slug}" } -->
<nav>
  <a href="/board/free">자유게시판</a>
  <a href="/board/notice">공지사항</a>
</nav>
```

### seo_overrides — 접혀있는 콘텐츠 강제 펼침

프론트엔드에서 의도적으로 접혀있는(collapsed) 콘텐츠를 SEO 렌더링 시 펼쳐서 표시하기 위한 설정입니다. `_local`/`_global` 상태 경로에 대해 와일드카드(`*`) 기본값을 선언할 수 있습니다.

#### 구조

```json
"seo_overrides": {
    "_local": {
        "collapsedReplies": { "*": false }
    },
    "_global": {
        "expandedSections": { "*": true }
    }
}
```

#### 동작 원리

| 오버라이드 타입 | 구문 | 예시 |
|----------------|------|------|
| 와일드카드 | `{ "*": value }` | `_local.collapsedReplies[모든키]` → `value` 반환 |
| 배열 다중 값 | `[value1, value2, ...]` | `_local.activeTab === 'reviews'` → 배열 내 값과 매칭 시 `true` |
| 정확 매칭 | `value` (비배열) | `_local.showAllComments` → `value` 반환 |

**와일드카드 매칭 시점**:
1. **브래킷 키 해석 불가** — `$computed`/`_local` 등 SEO에서 미존재하는 경로가 브래킷 내부에 있을 때, prefix 경로에 대한 와일드카드 확인
2. **키 해석 후 값 미존재** — 브래킷 키는 정상 해석되었으나 해당 값이 없을 때, 와일드카드로 폴백

**우선순위**:

- **배열 다중 값 오버라이드**: 컨텍스트 값보다 항상 우선 (모든 조건을 동시에 충족시키기 위함)
- **와일드카드 오버라이드**: 컨텍스트 값이 없을 때만 적용 (null 폴백)
- **정확 매칭**: 컨텍스트 값보다 항상 우선

#### 사용 예시 1: 댓글 대댓글 표시 (와일드카드)

프론트엔드에서 대댓글은 기본적으로 접혀있고 (`_local.collapsedReplies[rootId] === false`일 때만 표시), SEO에서는 모두 펼쳐야 합니다:

```json
// seo-config.json
"seo_overrides": {
    "_local": {
        "collapsedReplies": { "*": false }
    }
}
```

이 설정으로 `_local.collapsedReplies?.[$computed.commentRootMap?.[comment?.id]] === false` 조건이 SEO에서 항상 `true`가 됩니다.

#### 사용 예시 2: 탭 콘텐츠 전체 표시 (배열 다중 값)

프론트엔드에서 탭 UI는 `_local.activeTab === 'reviews'` 조건으로 하나의 탭만 표시하지만, SEO에서는 모든 탭 콘텐츠를 동시에 표시해야 합니다:

```json
// seo-config.json
"seo_overrides": {
    "_local": {
        "activeTab": ["info", "reviews", "qna"]
    }
}
```

**동작 원리**: 배열 오버라이드가 설정된 경로에 대해 `===` 비교 시 `in_array` 매칭을 수행합니다:

- `_local.activeTab === 'reviews'` → `in_array('reviews', ["info", "reviews", "qna"])` → `true`
- `_local.activeTab === 'info'` → `true`
- `_local.activeTab === 'qna'` → `true`
- `_local.activeTab === 'unknown'` → `false`

`!==` 비교는 반대로 동작합니다:

- `_local.activeTab !== 'reviews'` → `false` (매칭되므로)

**null coalescing과의 조합**: `(_local.activeTab ?? 'info') === 'reviews'` 패턴에서도 배열 타입이 보존되어 정상 동작합니다. `evaluateComparisonOperand`가 비교 피연산자의 원본 타입(배열)을 유지합니다.

### init_actions → _local 상태 초기화

SEO 렌더링 시 레이아웃의 `init_actions`에서 `setState` 핸들러를 해석하여 `_local` 상태를 초기화합니다. 탭 UI, 접힘/펼침 등 `_local` 상태에 의존하는 조건부 렌더링이 SEO에서도 정상 동작하도록 합니다.

#### 동작 원리

1. `init_actions` 배열에서 `handler: "setState"` 항목만 추출 — `handler: "sequence"`·`"parallel"` 항목은 `actions`(없으면 `params.actions`) 안으로 내려가 같은 규칙으로 읽는다(깊이 상한 10, 엔진이 `<init>` 의 sequence 를 실행하게 된 engine-v1.80.0 짝)
2. `target: "global"`인 항목은 스킵 (SEO `_global`은 별도 주입)
3. `params`의 메타 키(`target`, `handler`, `comment`)를 제외한 나머지를 `_local`에 매핑
4. `{{expression}}` 값은 현재 컨텍스트(`query`, `route` 등)로 평가 — 식 하나로만 된 값은 원래 형(목록·수·참거짓)으로, 글자가 섞인 값은 글자로 넣습니다(7.2.3, 브라우저 `setState` 와 같음). 7.2.2 까지는 모두 글자로 풀어 목록이 JSON 글자 한 덩어리, `false` 가 글자 `'false'` 가 됐습니다

레이아웃 최상위 `initLocal`·`state`·`initGlobal` 블록은 **정적 기본값**입니다 — 브라우저처럼 값을 식으로 풀지 않고 그대로 씁니다(7.2.3). 7.2.2 까지 봇 화면만 `{{…}}` 를 글자로 풀어 두 화면이 갈렸습니다. 초기값을 식으로 정하려면 `init_actions` 의 `setState` 를 씁니다.

#### 지원 패턴

| params 값 유형 | 동작 | 예시 |
|---------------|------|------|
| 정적 문자열 | 그대로 `_local`에 설정 | `"activeTab": "info"` |
| `{{expression}}` | 컨텍스트 기반 평가 | `"activeTab": "{{query.tab ?? 'info'}}"` |
| 중첩 배열/객체 | 재귀적으로 `{{}}` 평가 | `{ "filters": { "sort": "{{query.sort ?? 'latest'}}" } }` |

#### 레이아웃 예시

```html
<init>
  <!-- 탭 초기 상태 -->
  <set-state target="local" activeTab="{{query.tab ?? 'info'}}"/>
</init>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
    "init_actions": [
        {
            "handler": "setState",
            "comment": "탭 초기 상태",
            "params": {
                "target": "local",
                "activeTab": "{{query.tab ?? 'info'}}"
            }
        }
    ]
}
```

위 설정으로 `?tab=reviews` 요청 시 `_local.activeTab = "reviews"`로 초기화되어, 리뷰 탭의 `if: "{{_local.activeTab === 'reviews'}}"` 조건이 SEO에서도 `true`로 평가됩니다.

#### 처리되지 않는 핸들러

| 핸들러 | 사유 |
|--------|------|
| `loadFromLocalStorage` | 서버 사이드에서 localStorage 미존재 |
| `closeModal` | SEO에서 모달 상태 불필요 |
| `navigate` | SEO 렌더링은 단일 페이지 |
| `conditions` · `switch` | 봇 렌더러는 분기를 평가하지 않는다 — 분기 안의 setState 는 반영하지 않는다(`if` 도 지금처럼 무시) |
| `actionRef`(`<action-ref>`) | 봇 렌더러는 `named_actions` 를 따라가지 않는다 — 참조한 named action 안의 setState 는 반영하지 않는다. 봇 화면 초기값이 필요하면 init 최상위나 `sequence` 안에 직접 적는다 |
| 기타 비-setState | _local 초기화와 무관 |

### 파이프라인 흐름

```
SeoRenderer.render()
  └─ seoConfigMerger.getMergedConfig(templateIdentifier)
       └─ 모듈 resources/seo-config.json 수집 (활성만, 알파벳순)
       └─ 플러그인 resources/seo-config.json 수집 (활성만, 알파벳순)
       └─ 템플릿 seo-config.json 로드 (최종 우선)
       └─ 병합 결과 캐시 (24h TTL)
  └─ htmlMapper.setComponentMap(config.component_map)
  └─ htmlMapper.setRenderModes(config.render_modes)
  └─ htmlMapper.setSelfClosing(config.self_closing)
  └─ htmlMapper.setTextProps(config.text_props)
  └─ htmlMapper.setAttrMap(config.attr_map)
  └─ htmlMapper.setAllowedAttrs(config.allowed_attrs)
  └─ evaluator.setSeoOverrides(config.seo_overrides)  ← _local/_global 상태 오버라이드
  └─ htmlMapper.setGlobalResolver(closure)  ← _global 표현식 해석
  └─ resolveSeoVars(seoConfig.vars) → $core_settings:, $module_settings:, $plugin_settings: 해석
  └─ htmlMapper.setSeoVars(resolvedVars)  ← format 모드 변수 주입
  └─ toggleEvaluator.isEnabled(seoConfig.toggle_setting) → false면 null 반환 (SeoToggleEvaluator — 사이트맵 정적 화면과 공용)
  └─ metaResolver.resolve(seoConfig, context, moduleId, pluginId, routeParams) → vars 치환
  └─ View::make('seo', [..., 'stylesheets' => config.stylesheets])
```

봇 화면의 `<link>` 에는 활성 사용자 템플릿의 `template.json` `assets.css` 도 실린다. 그 선언은
**파일이 실재할 때만** 링크한다 — 선언은 있는데 산출물이 없는 경로를 그대로 실으면 봇 화면에서만
404 가 나고 일반 화면에는 흔적이 없다. 서버 로그에도 남지 않으므로 운영자가 알 방법이 없다.
내용이 비어 있는 파일(0바이트)은 실재하므로 링크한다.

### navigate 핸들러 링크 자동 생성

SEO 렌더링 시 `navigate`/`openWindow` 핸들러가 정의된 컴포넌트에 `<a href="...">` 하이퍼링크를 자동 생성합니다. 검색 엔진 봇이 내부 페이지를 발견할 수 있도록 링크 구조를 자동 형성합니다.

#### 지원 핸들러

| 핸들러 | 변환 결과 | 비고 |
|--------|----------|------|
| `navigate` | `<a href="...">` | 내부 페이지 이동 |
| `openWindow` | `<a href="..." target="_blank" rel="noopener noreferrer">` | 새 탭/외부 링크 (`target: "_self"` 는 `navigate` 와 같이 같은 탭 링크) |

#### 지원 패턴

- **정적 경로**: `"path": "/login"` → `<a href="/login">`
- **동적 경로**: `"path": "/posts/{{post.slug}}"` → 데이터소스 컨텍스트에서 해석
- **_global 참조**: `"path": "{{_global.shopBase}}/products"` → globalResolver로 `g7_module_settings()`/`g7_plugin_settings()` 해석
- **query params**: `"query": { "q": "test" }` → `?q=test` 쿼리스트링 빌드
- **중첩 액션 내부 (7.1.3+)**: 엔진이 실행하는 중첩 키를 모두 따라 내려가 첫 navigate/openWindow 를 추출 — `sequence`·`parallel` 의 `actions`(또는 `params.actions`), `conditions` 의 `then`, `switch` 의 `cases`, 그리고 sequence 안의 sequence 같은 중첩(깊이 상한 8). 7.1.2 까지는 sequence 한 단계만 봐서 parallel·conditions·switch·중첩 sequence 안의 링크가 봇 HTML 에서 빠졌다
- **최상위 `target` 경로 (7.1.3+)**: `params.path` 가 없고 액션 최상위 `target` 에 경로가 있으면 그것을 path 로 쓴다 — 엔진과 같은 해석

#### skip 조건

| 조건 | 이유 |
|------|------|
| `replace: true` | 필터/페이지네이션 — 중복 콘텐츠 방지 |
| click 외 이벤트 (`keydown`, `change` 등) | 크롤러가 발생시킬 수 없는 이벤트 |
| 미해석 `{{}}` 잔존 | `_local.*`, `$event.*` 등 런타임 전용 값 |
| `_global` 참조 + globalResolver 미설정/실패 | SEO 컨텍스트에서 해석 불가 |
| Fragment (빈 태그) | 래퍼 없어 링크 적용 불가 |
| 실행 스킴(`javascript:`·`vbscript:`·`data:`) | 클라이언트 이동 판정과 같음 |
| 같은 탭 이동의 다른 출처(`https://다른 사이트`·`//host`·`/\host`·사용자 정보 포함) | 클라이언트가 이동하지 않는 값 — 쿼리 유래 주소의 외부 링크 주입 방지 |
| 새 창의 https 아닌 외부 주소 | 클라이언트 `openWindow` 가 열지 않는 값 |

navigate 의 대체 경로 `fallbackPath` 도 클라이언트와 같습니다 — path 가 비었거나 거부되면 `fallbackPath` 로 링크하고, 그것도 거부되면 링크를 만들지 않습니다. path 가 봇이 모르는 실행 시점 값(`_local`·`_isolated`·`$event`·`$args`)이면 대체 경로로도 링크하지 않습니다. 정적 경로는 식 평가를 거치지 않습니다(첫 화면 `/` 가 평가기의 남은 연산자 정리에 지워지지 않게).

같은 출처 판정은 사이트 주소(`app.url`) 또는 이 요청의 주소와 스킴·호스트·포트(기본 포트 정규화)를 비교합니다. 같은 출처 전체 주소(`https://이 사이트/board/free?page=2`)는 경로(`/board/free?page=2`)로 바꿔 링크에 씁니다.

#### 태그별 변환 전략

| 원본 태그 | 전략 | 예시 |
|-----------|------|------|
| `button` (Button) | `<a>`로 변환 (class 보존) | `<a href="/page" class="btn">텍스트</a>` |
| `a` (A) + href 없음 | href 주입 | `<a href="/page" class="link">텍스트</a>` |
| `a` (A) + href 있음 | 스킵 (명시적 href 우선) | 변경 없음 |
| `div`, `section` 등 | `<a>`로 래핑 | `<a href="/page"><div>...</div></a>` |
| self-closing (`img`) | `<a>`로 래핑 | `<a href="/page"><img src="..."></a>` |
| Fragment (빈 태그) | 스킵 | 변경 없음 |

### 검증 (TemplateManager)

`TemplateManager.validateSeoConfig()`가 설치/업데이트 시 자동 검증:

| 검증 항목 | 실패 시 |
|----------|---------|
| JSON 파싱 | 설치/업데이트 차단 |
| `component_map.*.tag` 필수 + string | 설치/업데이트 차단 |
| `component_map.*.render` → `render_modes`에 정의 존재 | 설치/업데이트 차단 |
| `render_modes.*.type` ∈ {iterate, format, raw, fields, pagination} | 설치/업데이트 차단 |
| `stylesheets` 배열 여부 | 설치/업데이트 차단 |
| `self_closing` 배열 여부 | 설치/업데이트 차단 |
| `seo_overrides` 객체 + `_local`/`_global` 키만 허용 | 설치/업데이트 차단 |
| 파일 미존재 | 경고만 (설치 허용, div fallback) |

### 확장 식별자 판별 (모듈 vs 플러그인)

레이아웃명에 dot notation(`identifier.layout`)이 사용되면 `TemplateRouteResolver`와 `SeoDeclarationCollector`가 확장 타입을 자동 판별합니다.

**판별 순서**:
1. `ModuleManagerInterface::getModule($id)` — 모듈이면 `moduleIdentifier` 설정
2. `PluginManagerInterface::getPlugin($id)` — 플러그인이면 `pluginIdentifier` 설정
3. fallback — 알 수 없는 확장은 `moduleIdentifier`로 간주 (기존 동작 유지)

**영향 범위**:

| 클래스 | 플러그인 지원 내용 |
|--------|-------------------|
| `TemplateRouteResolver` | `pluginIdentifier` 키 반환 |
| `SeoDeclarationCollector` | `pluginIdentifier` 키 포함 + 그룹핑 지원 |
| `SeoRenderer` | `$plugin_settings:` vars/toggle, globalResolver 플러그인 패턴 |
| `SeoMetaResolver` | `resolvePluginTemplate()`, `$plugin_settings:` 변수 해석 |

**globalResolver 패턴**:

| 패턴 | 해석 |
|------|------|
| `_global.modules?.['id']?.key ?? 'default'` | `g7_module_settings()` (기본값 포함) |
| `_global.modules?.['id']?.key` | `g7_module_settings()` (기본값 없음) |
| `_global.plugins?.['id']?.key ?? 'default'` | `g7_plugin_settings()` (기본값 포함) |
| `_global.plugins?.['id']?.key` | `g7_plugin_settings()` (기본값 없음) |

## 다국어 SEO 지원

### 개요

검색 봇(Googlebot 등)에게 모든 언어 버전의 페이지를 제공하기 위해 `?locale=` 쿼리 파라미터 기반의 다국어 SEO를 지원합니다. Google이 공식 지원하는 3가지 다국어 URL 전략(서브디렉토리, 쿼리 파라미터, 서브도메인) 중 쿼리 파라미터 방식을 채택했습니다.

### URL 규칙

| 로케일 | URL 형식 | 비고 |
|--------|---------|------|
| 기본 (ko) | `https://example.com/products/123` | 파라미터 없는 clean URL |
| 비기본 (en) | `https://example.com/products/123?locale=en` | `?locale=xx` 포함 |
| 기본을 명시 | `?locale=ko` → 301 리다이렉트 | 중복 URL 방지 |
| 미지원 | `?locale=ja` → 기본 로케일 폴백 | `supported_locales` 검증 |

### SeoMiddleware 동작

1. 봇 확인 후 `?locale=` 쿼리 파라미터 해석 (`resolveSeoLocale()`)
2. `config('app.supported_locales')` 검증 → 유효하면 사용, 아니면 기본 로케일
3. `?locale=ko` (기본 로케일 명시) → `?locale` 없는 URL로 301 리다이렉트
4. `app()->setLocale($locale)` 호출로 SEO 렌더링 로케일 설정
5. 기본 로케일을 `seo_default_locale` request attribute로 SeoRenderer에 전달

`?locale=` 처리는 SeoMiddleware에서만 수행 (SetLocale에 추가하면 SPA 사용자 요청에 부작용)

### hreflang 태그

`supported_locales`가 2개 이상일 때 자동 생성됩니다.

```html
<link rel="alternate" hreflang="ko" href="https://example.com/products/123">
<link rel="alternate" hreflang="en" href="https://example.com/products/123?locale=en">
<link rel="alternate" hreflang="x-default" href="https://example.com/products/123">
```

- `x-default`: 기본 로케일 URL (파라미터 없음) — 언어 감지 불가 시 기본 버전으로 안내
- 주소의 사이트 부분은 요청 Host 가 아니라 APP_URL 입니다(`SeoUrl::absolute()`)
- 단일 로케일 시: hreflang 태그 미생성

### 다국어 Sitemap

`supported_locales`가 2개 이상일 때 자동으로 다국어 sitemap을 생성합니다.

```xml
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:xhtml="http://www.w3.org/1999/xhtml">
  <url>
    <loc>https://example.com/products/123</loc>
    <xhtml:link rel="alternate" hreflang="ko" href="https://example.com/products/123"/>
    <xhtml:link rel="alternate" hreflang="en" href="https://example.com/products/123?locale=en"/>
    <xhtml:link rel="alternate" hreflang="x-default" href="https://example.com/products/123"/>
  </url>
  <url>
    <loc>https://example.com/products/123?locale=en</loc>
    <xhtml:link rel="alternate" hreflang="ko" href="https://example.com/products/123"/>
    <xhtml:link rel="alternate" hreflang="en" href="https://example.com/products/123?locale=en"/>
    <xhtml:link rel="alternate" hreflang="x-default" href="https://example.com/products/123"/>
  </url>
</urlset>
```

- `SitemapContributorInterface` 변경 없음: contributor는 기본 URL만 반환, SitemapGenerator가 자동으로 다국어 URL 확장
- 단일 로케일 시: 기존 형식 유지 (xhtml 네임스페이스 없음)

### 설정

| 키 | 위치 | 설명 |
|----|------|------|
| `app.locale` | `config/app.php` | 기본 로케일 (예: `ko`) |
| `app.supported_locales` | `config/app.php` | 지원 로케일 배열 (예: `['ko', 'en']`) |

### 캐시

SeoCacheManager는 사이트 origin + URL + locale 기반 캐시 키(`md5(SeoUrl::origin().'|'.$cacheUrl.'|'.$locale)`)를 사용하므로 다국어 캐시가 자동 분리됩니다. origin 은 요청이 아니라 APP_URL 에서 뽑습니다 — 요청 origin 으로 가르면 포트만 바꾼 요청이 경로당 변종 상한을 채워 정상 저장을 막을 수 있습니다.

SeoMiddleware의 `buildCacheUrl()`이 캐시 키용 URL을 구성합니다:

- **경로 + 정규화된 쿼리 파라미터**: `/shop/products?page=2&sort=price` → 페이지별 독립 캐시
- **시스템 파라미터 제외**: `locale` 은 캐시 키의 두 번째 차원(`$locale`)으로 별도 관리하고, 옛 크롤러가 붙여 오는 `_escaped_fragment_` 는(더 이상 봇 신호는 아니지만) 내용에 영향이 없어 키에서 뺍니다(남기면 같은 페이지가 두 벌 저장됩니다)
- **쿼리 파라미터 정렬**: `ksort()` — 동일 파라미터 조합 = 동일 캐시 키 보장
- **상한 초과 시 캐시 불가**: 파라미터 수·길이가 상한을 넘으면 색인 대상이 아니라고 보고 캐시도 렌더도 하지 않습니다(위 "캐시 상한" 절)

## SEO 변수 시스템

확장(모듈/플러그인)이 `seoVariables()` 메서드를 통해 SEO 변수를 선언하면, SeoRenderer가 자동으로 해석하여 설정 템플릿의 `{key}` 플레이스홀더를 치환합니다.

### seoVariables() API

`AbstractModule` / `AbstractPlugin`에서 오버라이드하여 페이지 유형별 SEO 변수를 선언합니다.

```php
public function seoVariables(): array
{
    return [
        '_common' => [
            'site_name' => ['source' => 'core_setting', 'key' => 'general.site_name'],
            'commerce_name' => ['source' => 'setting', 'key' => 'basic_info.shop_name'],
        ],
        'product' => [
            'product_name' => ['source' => 'data', 'key' => 'product.data.name'],
            'product_description' => ['source' => 'data', 'key' => 'product.data.short_description'],
        ],
        'category' => [
            'category_name' => ['source' => 'data', 'key' => 'category.data.name'],
        ],
        'search' => [
            'keyword_name' => ['source' => 'query', 'key' => 'q'],
        ],
    ];
}
```

### _common 키

`_common`에 선언된 변수는 **모든 page_type에 공통 적용**됩니다. 런타임에 page_type별 변수와 병합되며, 동일 키가 있으면 page_type별 선언이 우선합니다.

```text
최종 변수 = _common 변수 + page_type별 변수 (page_type 우선)
```

### 변수 소스 타입

| source | 설명 | 자동 해석 | 예시 |
|--------|------|----------|------|
| `setting` | 해당 확장(모듈/플러그인)의 설정 값 | ✅ | `{ "source": "setting", "key": "basic_info.shop_name" }` |
| `core_setting` | 코어 설정 값 | ✅ | `{ "source": "core_setting", "key": "general.site_name" }` |
| `query` | URL 쿼리 파라미터 | ✅ | `{ "source": "query", "key": "q" }` |
| `route` | URL 라우트 파라미터 | ✅ | `{ "source": "route", "key": "slug" }` |
| `data` | 데이터소스 응답 데이터 | ❌ (레이아웃 `vars`에서 매핑 필요) | `{ "source": "data", "key": "product.data.name" }` |

- `setting`, `core_setting`, `query`, `route` 소스는 SeoRenderer가 **자동으로 해석**합니다.
- `data` 소스는 레이아웃 JSON의 `meta.seo.vars`에서 표현식으로 매핑해야 합니다.

#### source 타입과 값 공급 주체

변수의 `source` 타입이 "값을 누가 채우는지"를 결정합니다. 같은 변수명을 모듈과 레이아웃이 동시에 선언해도, 값의 주인은 `source`가 정합니다.

| source | 값의 주인 | 레이아웃 `vars`로 덮어쓰기 |
|--------|----------|---------------------------|
| `setting` | 모듈/플러그인 설정 | 불가 (출처가 강제) |
| `core_setting` | 코어 설정 | 불가 |
| `query` | URL 쿼리 | 불가 |
| `route` | 라우트 파라미터 | 불가 |
| `data` | 레이아웃 `vars` | 유일하게 레이아웃이 값 공급 |

`source: data` 변수만 레이아웃 `vars`가 값을 공급하고, 나머지 타입은 각 출처(모듈 설정/코어 설정/URL/라우트)가 값을 강제하므로 레이아웃 `vars`로 덮을 수 없습니다.

> 주의: `source: core_setting` 변수도 **정의 주체는 모듈/플러그인**입니다 (코어는 `seoVariables()` 같은 정의 인프라를 갖지 않음). 코어 설정은 그 변수의 "값이 저장된 창고"일 뿐, 변수를 정의하지 않습니다.

#### required 플래그

변수 정의에 `required: true`를 지정하면, 해석 결과가 빈 문자열일 때 경고 로그를 남깁니다.

```php
'product_name' => ['source' => 'data', 'required' => true],
```

- 값이 비면 `Log::warning('[SEO] Required variable not resolved', ...)` 기록 (SeoRenderer)
- 그 확장의 **제목 틀은 쓰지 않음** — `_seo.{page_type}.title` 이 빈 값이라 다음 제목 후보(og·라우트 제목)로 넘어갑니다. 설명 틀은 그대로 씁니다. 사람 탭 제목도 같은 규칙입니다(데이터를 받기 전 고정 글자만 남은 제목 방지)
- 렌더링을 **중단하지 않음** — 빈 값으로 계속 진행 (부분 누락 허용)
- 기본값 주입/예외 발생 없음 — 누락을 감지하는 진단용 표시

SEO 렌더링은 변수 하나가 비어도 나머지 메타태그를 정상 출력해야 하므로, `required`는 강제력 없이 경고만 수행합니다.

### meta.seo.extensions — 확장 변수 로드 선언

레이아웃 JSON에서 SEO 변수를 제공하는 확장을 선언합니다.

```html
<meta>
  <seo :enabled="true" page_type="product">
    <extensions>
      <item type="module" id="sirsoft-ecommerce"/>
      <item type="plugin" id="sirsoft-payment"/>
    </extensions>
    <vars product_name="{{product.data.name ?? ''}}" product_description="{{product.data.short_description ?? ''}}"/>
  </seo>
</meta>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
    "meta": {
        "seo": {
            "enabled": true,
            "extensions": [
                { "type": "module", "id": "sirsoft-ecommerce" },
                { "type": "plugin", "id": "sirsoft-payment" }
            ],
            "page_type": "product",
            "vars": {
                "product_name": "{{product.data.name ?? ''}}",
                "product_description": "{{product.data.short_description ?? ''}}"
            }
        }
    }
}
```

`extensions` 배열에 선언된 확장의 `seoVariables()`가 호출되어, 해당 page_type의 변수가 자동 해석됩니다. `vars`에는 `data` 소스 변수만 표현식으로 매핑하면 됩니다.

### 처리 흐름

```text
1. SeoRenderer: 레이아웃 meta.seo.extensions 확인
2. 각 확장의 seoVariables() 호출 → _common + page_type별 변수 병합
3. 자동 해석 소스(setting, core_setting, query, route) 즉시 해석
4. data 소스 → 레이아웃 vars에서 표현식 매핑 값 적용
5. 확장 설정 title/description 템플릿의 {key} 치환
6. 결과를 _seo.{page_type}.title / _seo.{page_type}.description 컨텍스트에 주입
```

### _seo 컨텍스트 주입

SeoRenderer가 설정 템플릿을 해석한 후 결과를 `_seo` 네임스페이스에 주입합니다.

```text
_seo.{page_type}.title       — 해석된 SEO 제목
_seo.{page_type}.description — 해석된 SEO 설명
```

레이아웃 JSON에서 다음과 같이 참조할 수 있습니다:

```json
"og": {
    "title": "{{_seo.product.title ?? product.data.name ?? ''}}",
    "description": "{{_seo.product.description ?? product.data.short_description ?? ''}}"
}
```

### 변수명 유효성 검증 (ValidatesSeoVariables)

모듈/플러그인 설치 시 `ValidatesSeoVariables` 트레이트가 변수명 고유성을 검증합니다.

- 동일 page_type 내에서 변수명 중복 시 설치 실패
- `_common` 변수와 page_type별 변수 간 중복도 검증 대상
- 서로 다른 확장 간 동일 page_type의 변수명 충돌 시 경고 발생

### vars의 두 출처와 소비처

vars는 "정의 주체"에 따라 두 갈래로 나뉘며, 소비처도 분리됩니다. 두 소비처는 **서로 다른 변수 풀**을 봅니다.

| 정의 주체 | 처리 경로 | 소비처 |
|-----------|----------|--------|
| 모듈/플러그인 `seoVariables()` | `resolveSeoContext` | 확장 SEO 설정 탭의 제목/설명 템플릿 `{key}` 치환 |
| 레이아웃 `meta.seo.vars` | `resolveSeoVars` → `htmlMapper->setSeoVars` | seo-config.json의 `format`/`fields` 렌더 모드 컴포넌트 |

- **확장 SEO 설정 탭** ← 모듈 `seoVariables()` 기준. 운영자가 입력한 `meta_{page_type}_title` 등의 `{key}` 빈칸을 채움 (`data` 소스 변수가 여기로)
- **seo-config.json** ← 레이아웃 `meta.seo.vars` 기준. `format` 모드 `{key}` 치환(ComponentHtmlMapper)과 `fields` 모드 link `base_url`(`$var:xxx`)에 사용. 화면 컴포넌트가 prop 으로 받는 값(상품 카드의 `shopBase`)은 `$prop:xxx` 로 읽어 화면마다 vars 를 두지 않는다

겹치는 경우는 같은 변수를 **양쪽에 모두 선언**했을 때뿐입니다. 모듈이 정의한 변수는 레이아웃 `vars`에도 적지 않는 한 seo-config.json에서 쓸 수 없고, 레이아웃 임의 변수는 확장 SEO 탭에서 쓸 수 없습니다.

> 죽은 변수 주의: 레이아웃 `meta.seo.vars`에 선언만 하고 어느 소비처(확장 제목 템플릿 / seo-config.json 컴포넌트)에서도 참조하지 않으면, 해석은 되지만 출력 어디에도 반영되지 않습니다. 헤더/푸터 등 공통 컴포넌트 변수(`siteName`, `shopBase` 등)는 보통 베이스 레이아웃(`_user_base`)에서 소비되므로, 개별 페이지 레이아웃에 중복 선언된 동일 변수는 해당 페이지에서 미사용 상태로 남을 수 있습니다.

### og / twitter / structured_data 캐스케이드 경합

세 항목 모두 우선순위 서열은 `코어 < 모듈/플러그인 declaration < 레이아웃 override < 훅`이지만, 합쳐지는 단위가 다릅니다.

| 항목 | 코어 fallback | 모듈+플러그인 동시 제공 | 레이아웃 부분 재정의 | 병합 단위 |
|------|--------------|------------------------|---------------------|----------|
| `og` / `twitter` | 일부 키 제공 (site_name, image_width, type / card, site) | 키 단위 병합 (공존) | 가능 (키 단위) | 키 (`fillEmptyKeys`) |
| `structured_data` | 없음 | 마지막 확장 하나가 통째로 (extensions 배열 순서) | 불가 (통째로 전체 작성) | 문서 전체 (`=== null`일 때만 모듈) |

- **og/twitter**: `resolveOgData`가 (코어 fallback + 레이아웃 og)를 먼저 합치고, 모듈 declaration은 `fillEmptyKeys`로 **비어있는 키만** 채웁니다. 따라서 코어가 이미 채운 키(site_name, image_width, type)는 모듈이 못 덮고, 코어가 비워둔 키(image, image_alt, extra)만 모듈이 채웁니다. 레이아웃에 명시한 키는 항상 우선합니다.
- **structured_data**: 코어 fallback이 없습니다. 모듈/플러그인이 둘 다 제공하면 `meta.seo.extensions` 배열에서 **마지막에 선언된 확장**이 통째로 이깁니다(병합 아님). 레이아웃이 `meta.seo.structured_data`를 선언하면 모듈/플러그인 declaration은 전부 무시되며, 부분 재정의가 불가하므로 완성된 전체 구조를 작성해야 합니다.
- 세 항목 모두 마지막에 `core.seo.filter_og_data` / `filter_twitter_data` / `filter_structured_data` 훅이 제약 없이 통째로 덮을 수 있습니다 (이미 채워진 키도 변경 가능).

`og.type` 함정: 모듈 `seoOgDefaults`가 `type => 'product'`를 반환해도, 레이아웃에 `og.type`이 없으면 `resolveOgData`가 코어 기본값 `'website'`를 먼저 채워 모듈 값이 무시됩니다. 도메인 og:type이 필요한 레이아웃은 `og.type`을 직접 명시해야 합니다.

### meta.seo 표현식에서 참조 가능한 컨텍스트

SeoRenderer가 `$context`에 주입하는 데이터를 `og`/`structured_data`/`vars` 표현식에서 참조할 수 있습니다.

| 참조 경로 | 내용 |
|-----------|------|
| data_source ID (`product`, `reviews` 등) | `meta.seo.data_sources`로 로드한 API 응답 |
| `route` | 라우트 파라미터 + `route.path`(현재 URL 경로) |
| `query` | URL 쿼리스트링 |
| `_global` | 코어 설정(`settings`)·모듈(`modules`)·플러그인 설정 + `initGlobal` 매핑 데이터 |
| `_local` | init_actions의 `setState(target: local)` 평가 결과 |
| `_computed` / `$computed` | `computed` 섹션 평가 결과 |
| `_seo.{page_type}` | 엔진이 해석한 SEO 제목/설명 (`extensions` + vars + 운영자 템플릿 결과물) |

- `_seo`는 직접 작성하지 않고 SeoRenderer가 자동 주입합니다. 런타임에는 레이아웃이 선언한 `page_type` 하나만 채워집니다 (`_seo.product` 등). `og.title`에서 `{{_seo.{page_type}.title ?? <fallback>}}` 패턴으로 참조하는 것이 표준입니다.
- `_seo.{page_type}`의 가능한 page_type 목록은 코어 고정값이 아니라, 각 모듈/플러그인의 `seoVariables()` 키 + 설정의 `meta_{page_type}_title` 키에서 도출됩니다 (확장마다 다름).

## 개발 체크리스트

```
□ meta.seo 추가 시 UpdateLayoutContentRequest 검증 규칙 확인했는가?
□ SitemapContributor 구현 시 ServiceProvider에서 등록했는가?
□ 캐시 무효화 리스너에서 `app(CacheInterface::class)->forget('seo.sitemap')` 도 무효화했는가?
□ 봇 감지 패턴 변경 시 BotDetectorTest 통과하는가?
□ 레이아웃 meta.seo.enabled 변경 시 SeoDeclarationCollectorTest 통과하는가?
□ 다국어 SEO 변경 시 SeoMiddlewareTest/SeoRendererTest/SitemapGeneratorTest 통과하는가?
□ 확장 라이프사이클 훅 추가 시 SeoExtensionCacheListener 구독 목록 업데이트했는가?
□ seoVariables() 선언 시 변수명이 기존 확장과 중복되지 않는가?
□ meta.seo.extensions에 변수 제공 확장을 선언했는가?
□ data 소스 변수는 vars에서 표현식 매핑이 완료되었는가?
```
