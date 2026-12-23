# 그누보드7 Basic 템플릿 — 에이전트 가이드

> 이 문서는 이 템플릿을 수정하는 에이전트·확장개발자를 위한 것입니다. 도입 검토·운영 관점은 [README.md](README.md) 를 보세요.

## TL;DR (5초 요약)

```text
1. 유형: 템플릿 (sirsoft-basic, type=user) — 방문자가 보는 사이트 전체 화면 166개. 게시판·이커머스 모듈은 방문자 화면을 갖지 않으므로 상점·게시판 UI 는 여기가 소유한다. 서버 코드 0줄
2. 확장 방식: 훅 0/0 — 확장점은 화면 구조다. 다른 확장이 `layout_extensions` 로 조각을 끼우고, `extensions/{확장}/` 오버라이드로 원본 조각을 대체한다
3. 건드리면 안 되는 것: `extends` 없는 독립 레이아웃에서 toast/modal 사용, 상점 경로 하드코딩(표현식 유지), 목록 이동의 `mergeQuery` 누락, 비회원 주문 토큰 진입 정리 제거, 공통 화면의 모듈 API·링크를 가드 없이 두기(게시판·쇼핑몰·페이지·우편번호는 선택 연동)
4. 작업 위치: `templates/_bundled/sirsoft-basic` — 활성 디렉토리 직접 수정 금지
5. 반영: `php artisan template:update sirsoft-basic --force`
```

## 1. 이 확장은 무엇인가

<!-- @intent START -->
방문자가 보는 **사이트 전체 화면**을 소유하는 사용자(User) 템플릿입니다. 홈·게시판·상점·
마이페이지·인증·오류 화면 166개가 여기 있습니다.

**이것이 왜 템플릿에 있는가**가 이 확장을 이해하는 열쇠입니다. 게시판 모듈도 이커머스 모듈도
레이아웃이 전부 `admin` 그룹이고 방문자 화면을 갖지 않습니다 — 두 모듈은 관리자 CRUD 와 공개
API 까지만 소유하고, 그 API 를 소비해 실제로 그리는 것은 이 템플릿입니다. 상점 디자인을 바꾸는
작업은 이커머스 모듈이 아니라 **여기**입니다.

**설계 원칙 넷**:

1. **모든 화면이 `_user_base` 를 상속한다.** 헤더·푸터·모바일 네비와 토스트·모달 호스트가
   거기 있습니다. `extends` 없이 독립 레이아웃을 만들면 `toast`·`openModal` 이 성공으로
   기록되지만 화면에는 아무것도 나타나지 않습니다.
2. **화면은 조각으로 나눈다.** 166개 중 124개가 partial 입니다. 조각은 여러 화면이 공유하며,
   화면 하나를 고칠 때는 그 화면 이름의 partials 디렉토리를 함께 엽니다.
3. **모듈 설정이 라우트에 스며든다.** 상점 경로 9개가 표현식이라 운영자가 이커머스 설정에서
   상점 경로를 바꾸거나 루트에 두면 라우트가 그에 맞춰 바뀝니다.
4. **다른 확장의 조각을 갈아 끼울 수 있다.** `extensions/{확장}/` 오버라이드가 그 장치이며,
   지금은 주소 검색 조각 하나가 있습니다.

**의도적으로 하지 않는 것**: 서버 코드 일체(PHP 0줄 · 모델 0 · 라우트 파일 없음 · 훅 발행 0).
데이터는 전부 모듈·코어의 공개 API 에서 옵니다. 그래서 이 템플릿을 다른 것으로 바꿔도 데이터는
그대로입니다. 게시판·이커머스·페이지 모듈과 주소 검색 플러그인은 필수 의존이 아니라 **선택 연동**
(`template.json` 의 `integrations`)입니다 — 게시판만, 쇼핑몰만, 또는 코어만 켠 사이트에서도 화면이 서고,
꺼진 모듈의 화면·메뉴·API 호출은 아래 「모듈 결합 가드 규칙」으로 빠집니다(1.3.0, 코어 7.1.4+).

1.1.3 부터 마이페이지에 '취소·반품·교환'(클레임) 화면이 있습니다 — 목록·상세·신청서 작성/수정과,
비회원 주문 조회의 같은 화면 세트. 회원과 비회원이 **같은 partial** 을 쓰고, 인증 차이는
셸(데이터소스 endpoint 와 헤더)이 흡수합니다.
<!-- @intent END -->

## 2. 디렉토리 지도

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `template.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json 동기화 |
| `routes.json` | 라우트 → 레이아웃 매핑 | `php artisan template:update sirsoft-basic --force` |
| `layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan template:update sirsoft-basic --force` (빌드 불필요) |
| `extensions/` | 다른 확장 화면에 주입하는 레이아웃 조각 | `php artisan template:update sirsoft-basic --force` (빌드 불필요) |
| `seo-config.json` | SEO 렌더 설정 | `php artisan template:update sirsoft-basic --force` |
| `src/components/` | React 컴포넌트 | `php artisan template:build` → `php artisan template:update sirsoft-basic --force` |
| `src/handlers/` | 템플릿 전용 액션 핸들러 | `php artisan template:build` → `php artisan template:update sirsoft-basic --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan template:update sirsoft-basic --force` |
| `editor-spec/` | 분할 편집기 스펙 | `php artisan template:update sirsoft-basic --force` |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan template:update sirsoft-basic --force` |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan template:update sirsoft-basic --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
| `lang/` | 다국어 | 키 추가 시 ko·en 동시 반영 + 번들 ja 팩 동기화 |
<!-- @generated:directory-map END -->

## 3. 핵심 흐름

<!-- @intent START -->
서버 코드가 없으므로 흐름은 전부 **라우트 → 레이아웃 → 데이터소스 → 컴포넌트**입니다.

**화면 렌더**: 브라우저가 경로 진입 → `routes.json` 이 그 경로에 대응하는 레이아웃을 지목 →
레이아웃이 `_user_base` 를 상속해 헤더·푸터를 얻고 콘텐츠 슬롯을 채움 → `data_sources` 가
모듈·코어의 공개 API 를 호출 → 응답을 컴포넌트에 바인딩. 상점 경로는 이 첫 단계에서
**표현식이 평가**되어 운영자가 지정한 경로가 됩니다.

**장바구니(비회원 포함)**: 진입 시 `initCartKey` 가 localStorage 의 장바구니 키를 확인하고
없으면 API 로 발급받습니다 → 담기·수량 변경·옵션 변경은 `setCartOption` ·
`recalculateCart` 등이 이커머스 API 를 호출하고 결과로 상태를 갱신 → 로그인하면 코어
`auth.after_login` 을 구독하는 이커머스 리스너가 비회원 장바구니를 회원 장바구니로 병합합니다
(그 병합은 서버 쪽 일이며 이 템플릿은 키만 넘깁니다).

**비회원 주문 조회**: 주문 완료 시 서버가 발급한 토큰을 `saveGuestOrderToken` 이 보관 →
조회 화면이 그 토큰으로 API 를 호출하면 서버의 `VerifyGuestOrderToken` 미들웨어가 신원을
확인합니다. **토큰이 곧 신원**이므로 `clearGuestTokenOnEntry` 가 진입 시점에 남은 토큰을
정리합니다 — 공용 PC 에서 다음 사용자가 남의 주문을 열지 못하게 하는 방어입니다.

PG 결제는 결제창을 **열기 전에** 토큰을 확보해 둡니다(체크아웃 `_checkout_summary`). 결제창을 닫으면
PG 플러그인의 닫힘 보고(close-report)가 이 토큰으로 주문 소유자를 증명하기 때문입니다 — 주문자
연락처는 제3자도 알 수 있어 증명이 되지 못합니다(KVE-2026-2434). 1순위는 주문 생성 응답의
`guest_order_token` 을 그대로 저장, 응답에 토큰이 없을 때(이전 이커머스 모듈)만 전화번호+조회 비밀번호로
`guest/orders/verify` 를 부릅니다. 이 순서를 뒤집거나 verify 만 남기면, 전화번호 형식이 달라 verify 가
실패한 비회원은 결제창을 닫아도 취소가 기록되지 않습니다.

**본인인증(IDV)**: 어떤 API 가 428 을 돌려주면 코어 인터셉터가 그것을 잡아, 부트스트랩에서
등록한 launcher 로 인증 화면을 엽니다. 인증을 마치면 원래 액션이 재개됩니다 — 각 화면이
428 을 개별 처리하지 않습니다.

**클레임(취소·반품·교환·환불)**: 주문 상세의 신청 버튼 → `mypage/claims/apply`(`:type` 이 교환·
반품·환불을 가르고, 취소·환불의 자동 분기는 서버 `claimable-options` 응답의 `resolved_type` 이
정합니다) → 품목·수량·사유·첨부·재발송지·환불 계좌를 입력하면 `POST claims/preview` 가 배송비·
차액·청구/환불액을 계산해 요약을 그립니다(화면은 계산하지 않습니다) → 접수. 청구가 있으면 주문
결제와 같은 4키 응답(`requires_pg_payment` 등)으로 결제창에 넘어가고, 돌아오는 곳은 주문 상세가
아니라 **그 신청서 상세**입니다. 목록·상세·수정·철회는 `mypage/claims` 클러스터이고, 비회원은
`shop/guest_claim_*` 셸이 같은 partial 을 주문 조회 토큰으로 엽니다. 첨부는 작성 중인(아직 신청서에
붙지 않은) 사진만 바로 지우고, 수정 화면의 기존 사진은 **고객이 올린 것만**(`removable`) 삭제 목록에
담아 저장 때 `remove_image_ids` 로 넘깁니다 — 운영자가 올린 사진은 삭제 버튼 대신 업로더 표시만
그립니다(서버도 `claim_image_not_removable` 로 거절).
<!-- @intent END -->

### 모듈 결합 가드 규칙 (1.3.0)

공통 화면(상속원·홈·검색·인증·마이페이지 탭·회원 프로필)이 선택 연동 모듈을 쓰는 자리는 셋 중 하나로 가린다.

| 자리 | 가드 | 예 |
|---|---|---|
| 그 모듈 전용 화면 | `routes.json` 라우트의 `"requires": {"modules": ["<id>"]}` — 모두 활성일 때만 공개 라우트·사이트맵·검색봇·정적 사본에 실린다(코어가 거른다) | 게시판·상점·`/page/:slug`·쇼핑 마이페이지 |
| 공통 화면의 데이터소스·노드·액션 | `if`/`data-if` 에 **한 모양만**: `{{_global.activeModules?.includes('<id>') ?? true}}`(플러그인은 `activePlugins`), 부정은 `{{!(_global.activeModules?.includes('<id>') ?? true)}}`. 다른 조건과 묶을 때는 이 식을 괄호로 감싸 `&&`·`\|\|` 로 잇는다 | `_user_base` 의 `boards`·`cart`·`initCartKey`, 홈 카드, 검색 탭 |
| 컴포넌트 안의 링크 | props(`Header` 의 `boardEnabled`·`shopEnabled`·`searchEnabled`, `Footer` 의 `boardEnabled`·`pageEnabled`)를 위 식으로 넘긴다. 기본값은 `true` | 상단 탭·장바구니, 하단 링크 묶음 |

- 공통 화면에서 `/api/modules/<id>/` 를 부르는 데이터소스에는 `if` 가드와 함께 404 삼킴(`<error-handling><on-code code="404"><suppress/></on-code></error-handling>`)을 단다 — 활성 목록이 없는 옛 코어에서는 가드가 늘 참이라 꺼진 모듈로 요청이 나간다.
- `?? true` 를 빼지 않는다 — 옛 코어(키 없음)에서 모든 메뉴가 사라진다. 컴포넌트 props 기본값도 `true` 로 둔다(레이아웃을 편집기로 고쳐 keep 으로 업데이트한 사이트에는 새 바인딩이 없다).
- `seo-config.json` 의 `if` 는 늘 값이 있는 prop 을 대체로 붙인다 — 머리글 `{boardEnabled|maxVisibleBoards}`, 꼬리말 `{pageEnabled|copyrightText}`. props 가 `false` 면 빈 값이라 숨고, props 가 아예 없는(keep 된 옛 레이아웃) 경우에는 대체 prop 으로 넘어가 보인다(사이트명은 빈 값일 수 있어 대체로 쓰지 않는다). 상점 링크 `href` 는 섞인 패턴(`{shopBase}/products`) 대신 완성된 주소 prop `{shopProductsHref}` 하나를 쓴다 — 옛 코어(7.1.3 이하)의 봇 렌더는 섞인 attrs 패턴을 치환하지 못해 중괄호째 내보낸다.
- 타임세일 시작 알림 메일(쇼핑몰 모듈)은 타임세일 화면의 진행 중 탭으로 보내고 단추 이름을 글로 적는다 — `shop.sale.notify_subscribed` 문구나 `layouts/shop/time_sales.g7.html` 의 취소 단추를 바꾸면 모듈 메일 문구(ko·en)와 ja 언어팩도 함께 바꾼다. 회귀 가드: `__tests__/layouts/sale-user-screens-notify-cart-confirm-statement.test.ts`.
- `SaleCountdown` 을 쓰는 자리에는 `serverTime`(응답의 `server_time`)을 넘긴다 — 없으면 고객 기기 시계로 세어 세일 중에 「끝났다」고 보일 수 있다.
- 판매가 할인 가격을 보이는 자리를 더하면 `seo-config.json` 의 `product_card_view` 도 맞춘다 — 검색봇 카드만 할인 전 가격으로 남는다.
- 회귀 가드: `__tests__/layouts/standalone-module-guards.test.ts`(공통 화면 전수 + 라우트가 보장하지 않는 모듈 API 데이터소스 모집단), `routes-requires.test.ts`, `address-readonly-postcode.test.ts`.

## 4. 확장점

<!-- @generated:extension-points-summary START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 확장점 | 수 | 상세 |
|---|---|---|
| 제공 컴포넌트 | 92개 | [제공 컴포넌트](docs/components.md#제공-컴포넌트) |
| 레이아웃 | 257개 | [레이아웃 목록](docs/layouts.md#레이아웃-목록) |
| 전용 핸들러 | 46개 | [템플릿 전용 핸들러](docs/handlers.md#템플릿-전용-핸들러) |
| 확장 오버라이드 | 3개 | [확장 오버라이드](docs/layouts.md#확장-오버라이드) |
<!-- @generated:extension-points-summary END -->

<!-- @intent START -->
이 템플릿은 훅을 **발행하지도 구독하지도 않습니다**(0/0). 템플릿의 확장점은 훅이 아니라
**화면 구조** 자체입니다.

| 확장점 | 어떻게 쓰는가 |
|---|---|
| 레이아웃 166개 | 다른 확장이 `layout_extensions` 로 자기 조각을 끼워 넣습니다 — 이커머스의 헤더 통화 선택기·마이페이지 마일리지 카드, 마케팅의 회원가입 동의 항목이 그 예입니다 |
| 게시판 확장 자리 5종 | 글 목록 행·글 상세 제목·댓글·글쓰기 맨 위/아래에 연 이름 고정 확장점(`board_post_row_badges` 등, 1.2.1+)입니다. 같은 조각이 유형별 갈래 세 곳에 include 되는 화면이라 overlay 는 basic 에만 닿으므로 이 자리를 씁니다 — [게시판 확장 자리](docs/layouts.md#게시판-확장-자리-121) |
| 제공 컴포넌트 79개 | 조각을 만드는 확장이 이 컴포넌트로 화면을 구성합니다. **여기 없는 컴포넌트를 쓰면 그 조각은 이 템플릿에서 렌더되지 않습니다** |
| 전용 핸들러 33개 | 조각의 액션에서 부를 수 있습니다. 네임스페이스가 붙은 11개(`sirsoft-basic.*`)는 전체 이름으로, 나머지는 이름만으로 부릅니다 |
| 확장 오버라이드 | `extensions/{확장}/` 에 같은 이름의 조각을 두면 그 확장이 제공한 원본을 대체합니다 |

**다른 확장이 이 템플릿에 화면을 얹는 방향이 정상**입니다. 반대로 이 템플릿이 모듈의 관리자
화면에 개입하지는 않습니다.

`seo-config.json` 도 확장점입니다 — 봇 요청에 서버가 화면을 렌더할 때 어떤 속성을 HTML 로
내보낼지 이 파일이 정합니다. 새 컴포넌트가 텍스트를 담는 새 prop 을 쓰면 `text_props` 에
추가해야 봇 화면에 그 글자가 나타납니다.

`template.json` 의 `necessary_storage`(코어 7.1.3+)는 이 템플릿 화면이 쿠키 동의와 무관하게 쓰는 브라우저 저장
키(`g7_color_scheme`)를 선언합니다 — 개인정보 동의 플러그인이 이 선언을 「확장 제공 항목」에 합쳐 동의 전에도
지우지 않습니다. 화면이 새 필수 키를 쓰게 되면 여기에 추가합니다(선언하지 않은 키는 동의 전에 지워질 수 있다).

`template.json` 의 `scroll_restoration`(코어 엔진 engine-v1.85.0+)은 뒤로/앞으로 가기·새로고침 스크롤 복원의 배포
초깃값입니다(엔진 기본값과 같은 값을 명시). 화면 안 영역에서 스크롤되는 화면이 생기면 그 화면 meta 의 `containers` 에,
더보기 진행 상태(다음 쪽 번호)는 `snapshot.state` 에 적습니다 — `docs/frontend/scroll-restoration.md`.
<!-- @intent END -->

## 5. 수정 시 동반 의무

- [ ] `_bundled` 에서만 수정하고 `php artisan template:update sirsoft-basic --force` 로 반영
- [ ] 회원이 쓴 본문(게시판 글·답글·부모 글·검색 결과·카드 미리보기·리뷰)을 그리는 새 `HtmlContent`·본문 확장점(`html_content`) 자리를 만들면 `ugcLinks` 를 켠다 — 켠 자리만 외부 링크에 `nofollow ugc` 가 붙고 작성자 rel 이 무시된다. 운영자 본문(페이지 등)은 끈 채 둔다
- [ ] 사용자 화면(봇이 그리는 화면)의 반복(`data-each`) source 식은 `{{ }}` 로 감싼다 — 봇 화면은 `{{ }}` 식과 단순 점 경로만 읽어, 중괄호 없는 식은 봇 화면에서 행이 비어 나온다
- [ ] manifest version 상향 시 `package.json` · `package-lock.json` 동기화 + CHANGELOG 기재
- [ ] 레이아웃은 `.g7.html` 을 고치고 `php artisan layout:decompile <경로> --sync` 로 짝 `.json` 을 다시 굽는다 (짝을 굽지 않으면 화면에 반영되지 않음) — 빌드 없이 update 만, 신규 Tailwind 클래스는 빌드된 CSS 에 존재하는지 확인
- [ ] 직접 쓴 `<table>` 에는 휴대폰용 카드를 붙인다 — `<responsive on="mobile" class-merge="table-cards"/>` 와 칸마다 머리글과 같은 `data-label`. DataGrid 의 `responsiveBreakpoint` 를 0 으로 두지 않는다 ([표를 휴대폰에서 카드로](../../../docs/frontend/semantic-classes.md#표를-휴대폰에서-카드로))
- [ ] TSX/TS 변경 시 `--production` 재빌드 후 `dist/` 커밋 (sourceMappingURL 잔존 금지)
- [ ] 다국어 키 추가 시 ko·en 동시 반영 + 번들 ja 언어팩 증분 동기화
- [ ] 화면에서 다국어 값을 고를 때는 레이아웃 `$localized(x)` · 핸들러 `G7Core.locale.pick(x)`(요청 언어 → 사이트 기본 언어 → 영어, engine-v1.81.0). `?.ko ??` 고정 대체는 강제 검사가 막는다. 언어 이름은 대문자 코드가 아니라 언어팩 이름(`appConfig.localeNames`)으로 보인다(공개 #148)
- [ ] 새 화면을 추가했다면 `_user_base` 를 상속하는지, `routes.json` 에 경로가 등록됐는지 확인
- [ ] 상점 관련 경로·링크는 표현식(`route_path` · `no_route`)을 유지 — 문자열로 굳히지 않는다
- [ ] 목록 클러스터(목록 → 상세 → 형제 상세 → 폼 → 복귀) 이동 전 leg 에 `mergeQuery: true`
- [ ] 텍스트를 담는 새 컴포넌트 prop 을 도입했다면 `seo-config.json` 의 `text_props` 에 추가 (봇 화면에서만 글자가 사라진다)
- [ ] 연동 모듈(게시판·이커머스·페이지)의 공개 API 응답 형태가 바뀌면 이 템플릿의 화면이 조용히 빈다 — 그 모듈을 올릴 때 함께 확인
- [ ] 모듈 화면을 새로 추가하면 `routes.json` 에 `requires` 를, 공통 화면에 모듈 API·링크를 추가하면 [모듈 결합 가드 규칙](#모듈-결합-가드-규칙-130) 의 `if` 식(+ 404 삼킴)을 단다 — `standalone-module-guards.test.ts` 가 데이터소스 누락을 잡는다
- [ ] `extensions/sirsoft-daum_postcode/` 오버라이드는 원본이 바뀌어도 따라가지 않는다 — 그 플러그인 업그레이드 후 확인
- [ ] 모듈·플러그인 화면 클래스는 `safelist.txt` 에 넣지 않는다 — 확장은 자기 CSS(`{letters}:`·`{namespace}-`)로 모양을 싣는다(공개 문서 「확장 CSS 자기 공급 규약」). 다크 방식을 바꾸면 `template.json` 의 `features.color_scheme` 도 함께 바꾼다(확장 CSS 가 보는 중립 다크 표식의 근거). className 을 Tailwind 이름으로 해석하는 컴포넌트(`PageSkeleton` 등)는 `G7Core.style.splitExtensionClassPrefix` 로 확장 앞글자를 떼고 읽는다
- [ ] TSX/TS 를 고쳤다면 `template:build --production` 후 `dist/` 동반 커밋 (`sourceMappingURL` 잔존 금지)
- [ ] 프론트엔드 변경은 Playwright spec 동반 — 단위 테스트만으로는 화면 회귀가 드러나지 않는다
- [ ] 사용자·운영자가 입력한 글(사이트·게시판·상품·회원 이름, 제목·본문·댓글, 알림)을 그리는 노드는 넘침 규칙을 따른다 — 상단 바 이름은 감싼 칸 `min-w-0 flex-1` + `truncate` + 옆 단추 `shrink-0`, 블록 글은 `break-words`, 단추·배지와 같은 flex 줄의 글은 `min-w-0 wrap-anywhere`(`break-words` 는 flex 최소 폭을 줄이지 못한다), 배지·메뉴 라벨 같은 좁은 칸은 `truncate` + 폭 상한(줄지 않는 배지 `max-w-32`), 표의 긴 칸은 `w-full max-w-0` + `block truncate`(자동 표 배치는 칸을 글 폭만큼 늘린다). 공백 없는 긴 글(`https://example.com/aaaa…`)로 297px·1280px 를 재고, 레이아웃 클래스는 `@source` 로 스캔되지 않으므로 새 클래스는 `safelist.txt` 에 있어야 한다 (공개 #143)
- [ ] 새 `.g7.html` 을 만들었다면 저작 트랙 종료 게이트(`LayoutMarkup` PHPUnit 스위트)의 코퍼스 목록에 등재하고, 파일 헤더·데이터소스·모달·액션 블록 주석(S21, `docs/frontend/layout-markup.md` §10.5)을 채운다 — 굽기·왕복이 초록이어도 이 스위트만 미등재·미주석을 잡는다(2026-09-17 마이페이지 반응·신고·스크랩 13건이 미등재·앵커 40 으로 red)
- [ ] 레이아웃·컴포넌트·`data_source` 를 건드렸다면 [`docs/editor-spec.md`](docs/editor-spec.md) 의 동반 의무 표를 따라 `editor-spec/` 블록을 함께 갱신 — 컴포넌트는 팔레트·역량·중첩 **넷 다** 손대야 편집기에서 온전히 동작하고, 하나만 빠지면 절반만 동작한다. 반영은 `php artisan template:update sirsoft-basic --force` (편집기는 활성 디렉토리만 읽는다)
- [ ] 로그인 화면의 2단계 인증·비밀번호 변경 단계를 고쳤다면 세 단계 `if` 의 상보성과 `login`/`loginTwoFactor`/`loginPasswordChange` 의 상호배타 `if` 를 함께 확인 — 한쪽이 빠지면 인증번호·변경 단계에서 Enter 가 새 challenge 를 발급한다
- [ ] 사람이 입력했거나 바깥에서 받은 값(회원 이름·글 제목·댓글·주소 등)을 화면에 그리는 바인딩은 `{{raw:…}}` 로 적는다 — 붙이지 않으면 값에 든 `$t:` 문구가 번역되어 원문과 다르게 보인다. 한 글자열에 이어 쓰지 말고 한 식으로 합친다 ([데이터 바인딩과 다국어](../../../docs/frontend/data-binding-i18n.md))

## 6. 금지 패턴

<!-- @intent START -->
| 금지 | 올바른 사용 | 이유 |
|---|---|---|
| 회원/비회원 분기를 `{{!_global.currentUser?.uuid}}` 만으로, 받은 뒤에만 뜻이 있는 안내를 `!ds?.data?.x`·`(ds?.data ?? []).length === 0` 만으로 판정 | 비회원 분기는 `{{_global.currentUser !== undefined && !_global.currentUser?.uuid}}`, 안내는 `{{ds !== undefined && (…)}}`, `?? 0` 숫자는 `blur_until_loaded` 아래. 헤더는 `userLoading` 을 넘긴다 | 화면이 먼저 그려진 뒤 받는 데이터는 받기 전 `undefined` 다 — 비회원(엔진이 `[]` 를 넣음)·「없음」으로 읽으면 회원에게 로그인 버튼·비회원 입력란이, 데이터가 있는데 「없습니다」·「0」이 먼저 보인다(`__tests__/layouts/loadingNegativeState.test.tsx` 가 전수로 잠근다) |
| 링크 컴포넌트에 주소 구독 훅·내부 링크 판정·새 창 rel 규칙을 따로 구현 | `G7Core.navigation.useLocationSearch`·`resolveInternalHref`·`mergeRelForTarget` 를 부르고(engine-v1.83.0), 그 API 가 없는 옛 코어에만 짧은 대체를 둔다(내부 링크는 `/` 경로와 경로가 `//` 로 시작하지 않는 같은 출처 `http(s)://` 주소 — 7.1.2 템플릿과 같은 결과라 알림·메뉴의 전체 주소가 새 탭으로 열리지 않는다) | 템플릿마다 사본이 갈라져 엔진 수정을 템플릿마다 옮겨야 했고, 같은 출처 `//다른호스트` 주소를 내부 링크로 본 사본이 생겼다(7.1.3) |
| 첨부 그림·다운로드 주소를 `isCrossOriginAssetUrl` 로만 판정 | `isDirectAssetUrl`(교차 출처 + `data:`·`blob:`) | `data:`·`blob:` 미리보기 주소를 인증 XHR 로 보내 `/api/data:…` 404 가 난다(7.1.3, sirsoft-admin_basic 판정 이식) |
| `extends` 없는 독립 레이아웃에서 `toast`·`openModal` 사용 | `_user_base` 를 상속하거나, 독립 레이아웃이라면 `Toast`·모달 호스트 컴포넌트를 직접 마운트 | 호스트가 없으면 핸들러는 성공으로 기록되는데 화면에는 아무것도 나타나지 않는다 |
| 공통 화면(상속원·홈·검색·인증·마이페이지 탭·회원 프로필)에 모듈 API 데이터소스·모듈 화면 링크를 가드 없이 두기 | `{{_global.activeModules?.includes('<id>') ?? true}}` 한 모양으로 `if` 를 달고, 데이터소스에는 404 삼킴도 단다 | 그 모듈이 꺼진 사이트에서 매 화면 404 요청·토스트와 갈 곳 없는 메뉴가 생긴다(게시판만 켠 사이트의 장바구니 수 요청 등) |
| 문서 링크(소개, 자주 묻는 질문, 문의, 이용약관, 개인정보처리방침, 환불 정책)를 `/page/about` 같은 고정 주소로 적거나, 약관 본문을 고정 약어(`…/pages/terms`)로 조회 | 주소는 템플릿 설정 「문서」(`_global.templateSettings?.documents?.{키} ?? '/page/{키}'`)에서 읽고, 표시 조건에 `pageAvailability?.data?.items?.[주소] !== false` 를 잇는다. 본문 조회는 그 주소에서 약어를 뗀다([문서 링크와 가용 여부](docs/layouts.md#문서-링크와-가용-여부-150)) | 운영자가 그 약어의 페이지를 만들지 않았거나 다른 약어로 만들면 링크가 빈 「페이지를 찾을 수 없습니다」 화면으로 가고, 가입 화면의 약관 창은 문서가 있는데도 「내용이 없습니다」 를 띄운다(1.5.0). 가용 여부를 `=== true` 로 판정하지 않는다 — 가용 여부 API 가 없는 옛 페이지 모듈에서 링크가 전부 사라진다 |
| 상점 경로를 `/shop/...` 로 하드코딩 | `routes.json` 의 표현식 유지 (`route_path` · `no_route` 반영) | 운영자가 경로를 바꾸거나 루트에 두면 하드코딩한 링크만 조용히 깨진다 |
| 목록 → 상세 → 목록 이동에서 `mergeQuery` 누락 | 목록 클러스터 내 모든 이동에 `"mergeQuery": true` | 검색어·페이지·필터가 사라져 사용자가 처음부터 다시 찾아야 한다 |
| 비회원 주문 토큰을 진입 시점에 정리하지 않음 | `clearGuestTokenOnEntry` 유지 | 토큰이 곧 신원이다 — 공용 PC 에서 다음 사용자가 남의 주문을 연다 |
| `401` 오류 레이아웃에서 로그인으로 직접 리다이렉트 | 코어 `TemplateApp.showRouteError` 가드에 위임 | 이중 리다이렉트가 되고, 돌아올 위치를 코어가 이미 관리한다 |
| 모듈·플러그인에서 `AuthManager.updateConfig()` 호출 | 템플릿 부트스트랩에서만 | 여러 확장이 로그인 경로를 다투면 어느 값이 이기는지 설치 순서에 좌우된다 |
| 새 컴포넌트가 텍스트를 담는 prop 을 추가하면서 `seo-config.json` 을 그대로 두기 | `text_props` 에 그 prop 추가 | 봇 화면에서만 그 글자가 사라진다 — 사람 눈에는 정상이라 검색 노출이 줄어든 뒤에야 드러난다 |
| 레이아웃 JSON 에 빌드된 CSS 에 없는 Tailwind 클래스 사용 | 기존 레이아웃에 쓰인 클래스이거나 빌드 산출물에 존재하는지 확인 | 그 스타일만 조용히 빠져 화면이 어긋난다 |
| `dist/` 재빌드 없이 `src/` 만 고치고 커밋 | `template:build --production` 후 `dist/` 동반 커밋 | 브라우저가 받는 것은 커밋된 `dist/` 다 — 소스 수정이 사문화된다 |
| 클레임 공유 partial 에서 `_global.currentUser` 참조 | 인증 차이는 셸(데이터소스 endpoint·헤더)이 흡수하고, partial 은 `claim`·`claims`·`claimable`·`estimate` 컨텍스트만 읽는다 | 회원·비회원이 같은 조각을 쓰므로 한쪽에서만 값이 비어 조용히 깨진다 |
| 신청서 요약 금액을 화면에서 계산 | 서버 `POST claims/preview` 응답(`estimate`)을 표시만 | 배송비·차액·청구 방식 규칙은 서버가 소유한다 — 화면 계산은 접수 시 서버 값과 어긋난다 |
| `onSuccess`·시퀀스 안에서 방금 저장한 상태(`_global.*`/`_local.*`)를 형제 액션의 `if`·값으로 재독 | 그 자리에서는 `{{response.*}}` 만 읽는다 | 그 시점 컨텍스트는 아직 갱신 전이라 stale 값으로 조용히 분기한다 |
| 컴포넌트·핸들러가 `fetch` 로 직접 요청하며 대상 출처를 보지 않고 토큰(Bearer·XSRF)을 싣기 | `src/support/sameOriginRequest.ts` 의 `isSameOriginRequest(url)` 이 true 일 때만 토큰을 싣는다 | 주소가 레이아웃 prop·응답 본문이면 레이아웃 편집 권한만으로 회원 토큰을 외부로 보낼 수 있다(KVE-2026-2350) |
| 첨부 임시 키(`tempKey`)를 `'temp_' + Date.now() + …` 같은 임의 문자열로 만들기 | `{{$uuid()}}` 로 발급 | 게시판·페이지·이커머스 모듈은 UUID 형식의 임시 키만 받는다 — 그 밖의 값은 422 로 거부되어 첨부 업로드와 글 저장이 실패한다 (임시 키가 저장 경로에 들어가 경로 조작에 쓰였던 결함의 재발 방지) |
| 사용자 화면에서 변환표(`IconTypes.ts` 의 `iconNameMap`)에 없는 Lucide 식 이름(`log-out`·`alert-circle`·`loader-2` 등) | Font Awesome 6.4.0 이름(`right-from-bracket`·`circle-exclamation`·`spinner`) 또는 변환표에 있는 별칭 | 변환표에 없는 이름은 `fa-{이름}` 로 그대로 붙어 **빈칸**으로 그려진다. 관리자 화면에 들어가는 조각은 변환표가 없다. 가드: `tests/Unit/Extension/FontIconNameTest.php` |
| `extension_point` 의 콜백 액션을 `props` 에 선언 | 형제 키 `callbacks` 에 둔다 (`"callbacks": { "onAddressSelect": { … } }`) | 엔진은 `props` 를 **평가해** `extensionPointProps` 로, `callbacks` 를 **그대로** `extensionPointCallbacks` 로 넘기는데 주입된 컴포넌트가 읽는 자리는 후자다. `props` 에 두면 액션이 도달하지 않고, 도달해도 `{{$event.*}}` 가 `$event` 이전에 평가돼 빈 값으로 굳는다 — 확장점 버튼은 정상으로 보이고 자기 일까지 하는데 고른 값만 폼에 안 돌아와, 그 필드가 필수면 저장에 영영 도달하지 못한다 |
| 색 배경 유틸(`bg-blue-500` 등)을 `dark:` 짝 없이 쓰기 | 한 단계 밝은 짝을 함께 둔다(`bg-blue-600 dark:bg-blue-500`, `bg-blue-500 dark:bg-blue-400`) | 다크 모드에서 밝은 화면 색이 그대로 떠 배지·아바타 원만 튄다. 가드: audit `darkmode-class-pair` |
| 동시에 여럿 그려질 수 있는 컴포넌트(`Modal` 등)에 고정 id(`id="modal-title"`)를 두고 `aria-labelledby` 로 잇기 | `useId()` 로 만든 id 를 쓴다(스타일·E2E 선택자는 클래스 `.modal-title`) | 창 위에 창이 열리면 id 가 겹쳐 위 창이 아래 창 제목으로 읽힌다. 가드: `Modal.nestedEscape.test.tsx` |
| 메뉴·목록·제목 단추(`<button>`)에 `w-full`·`flex-1` 로 폭을 주면서 가로 정렬을 지정하지 않기 | 왼쪽에 둘 단추는 `justify-start` 를 함께 둔다(`text-left` 만으로는 부족) | 기본 `Button` 이 `inline-flex items-center justify-center` 를 병합해 넣어, 넓어진 단추의 글·아이콘이 가운데로 간다 — 모바일 헤더 이름·서랍 로그아웃·댓글 메뉴가 이렇게 가운데로 갔다 |
| 창 안에서 고르는 카드·행(저장 배송지 등)을 클릭만 받는 `<div>` 로 그리기 | 카드를 `<button type="button" aria-pressed="{{고른 조건}}">` 로 그리고 안 블록은 `<span class="block">` 으로 — 카드 안에 다른 단추(수정·삭제)가 있으면 정보 영역만 자기 동작 없는 단추로 두어 클릭이 카드의 고르기 동작으로 올라가게 한다 | Tab 이 닿지 않아 키보드 사용자는 고를 수 없고, 고르지 않으면 잠기는 확인 단추 때문에 진행이 막힌다(배송지 변경·배송지 관리 창). 가드: `address-select-keyboard.test.tsx` |
| 누르면 무언가 하는 자리(접기 머리·내려받기 카드·사진 썸네일)를 `<on type="click">` 만 단 `<div>`·`<span>`·`<img>` 로 그리기 | `<button type="button">` 으로 그린다 — 펼침은 `aria-expanded`, 사진·아이콘만 있으면 다국어 `aria-label`, 제목이면 `<h3><button>…</button></h3>`, 화면 이동이면 `<a href>`(비회원 조회 토큰처럼 새 탭에서 깨지는 이동은 단추). 마우스 전용 덮개(`fixed inset-0`)는 같은 상태를 닫는 단추·Esc 가 따로 있을 때만 둔다 | Tab 이 닿지 않아 키보드로 열거나 받을 수 없다(7.1.1 — 게시글 첨부·금액 줄 펼침·후기 사진·클레임 번호). 가드: `click-only-keyboard.test.tsx`(basic 레이아웃 전체) |
| 인기검색어(`PopularSearches`)의 `count` 를 「방문 수」로 적거나 그렇게 읽기 | **검색 횟수**(집계의 `hits`)다. 라벨·주석·문서를 그 뜻으로 맞춘다 | 같은 집계 행에 방문 수와 조회 수가 함께 있고 공개 API 는 **조회 수로 정렬해 조회 수를 싣는다**. 방문 수로 읽으면 같은 방문에서 다섯 번 찾은 말이 「1」로 보여 순위가 뒤섞인 것으로 오인된다 — 정렬을 방문 수로 두었다가 횟수 5·4·3·2·1 이 전부 1 로 나온 전례가 있고, 주석 한 줄이 반대 뜻으로 남아 있던 것도 뒤늦게 드러났다 |
| 팔레트 엔트리(`componentPalette.json`)의 기본 데이터소스·`defaultNode` 를 같은 소스의 레이아웃 선언과 다르게 두기 — 설정 게이트(`if`)를 빼거나 실패용 기본값(`fallback`)을 남기거나 문구 props 를 비우거나 **레이아웃이 서버 설정에 맡긴 파라미터를 `params` 에 박기** | 레이아웃 선언을 정본으로 삼아 넷을 맞춘다 — 설정으로 갈리는 소스면 **노드에도** 같은 조건을 걸고(데이터소스 게이트만으로는 목록만 비고 상자는 그대로 선다), 조건에 쓴 설정 키를 `sampleGlobal.json` 에 켠 값으로 선언하고, 빈 문구·라벨은 `$t:` 키로 묶는다 | 운영자가 블록을 떨궈 놓는 경로는 레이아웃과 별개 선언이다. 실패용 기본값이 남아 있으면 꺼진 사이트에서 404 를 삼킨 빈 목록이 「응답이 도착했는가」 판정을 통과해 제목만 든 빈 상자가 서고, 문구 키를 비우면 컴포넌트 안 영문 기본값으로 떨어져 한국어 사이트에서 그 블록만 영문으로 뜬다. 표본 전역에 설정 키가 없으면 반대로 캔버스에서 블록이 사라진다. 개수처럼 서버가 운영자 설정으로 정하는 값을 여기 박으면, 운영자가 그 설정을 고쳐도 팔레트로 놓은 블록만 바뀌지 않아 같은 위젯이 놓인 자리에 따라 다르게 보이고 운영자는 왜 안 듣는지 화면에서 알 수 없다 — 블록마다 다른 값을 원하는 운영자는 속성 패널의 데이터소스 > 파라미터 칸에서 직접 더한다. 가드: `__tests__/layouts/popular-searches-widget.test.ts` |
| 팔레트 선언을 재는 가드의 모집단을 **이 템플릿의 팔레트 파일 하나**로 두기 | 선언 파일을 `{modules,plugins,templates}/_bundled/*` 에서 파생해 모듈·플러그인이 올린 팔레트도 담고, 레이아웃에 짝이 없는 엔트리도 자기 계약(환경으로 갈리는 소스는 노드에도 같은 조건 · 실패용 기본값 금지)을 지키는지 잰다 | 모듈·플러그인도 팔레트 엔트리와 기본 데이터소스를 올린다. 모집단을 이 템플릿으로 한정하면 그 선언은 파일 자체가 검사 밖이고, 레이아웃과 데이터소스 id 가 다르면(홈은 `recent_posts`, 모듈 팔레트는 `latest_posts`) 짝 대조에서도 탈락해 같은 결함이 그대로 남는다 |
| 편집기 capability 에 스타일 컨트롤을 선언하고 컴포넌트가 `style` prop 을 받지 않기 | `style?: React.CSSProperties` 를 선언하고 루트에 `style={style}` 로 내려 준다(`PopularSearches.tsx`, `src/components/overrides/sirsoft-board/LatestPosts.tsx`) | `styleProp` 으로 적용되는 컨트롤은 그 prop 으로만 내려온다 — 받지 않으면 운영자가 「폭」을 바꿔도 화면이 바뀌지 않고 이유도 나오지 않는다. 여백은 클래스로 적용돼 영향이 없어 더 알기 어렵다 |
<!-- @intent END -->

## 7. 테스트 실행

<!-- @generated:test-commands START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 개수 | 위치 |
|---|---|---|
| PHPUnit | 0개 | — |
| Vitest | 544개 | `vitest.config.ts` |
| Playwright | 43개 | `tests/Playwright` |
| 시나리오 매니페스트 | 297개 | `tests/scenarios` |

```bash
# Vitest (확장 디렉토리에서) (PowerShell)
cd templates/_bundled/sirsoft-basic && powershell -Command "npm run test:run -- <대상>"

# Playwright E2E (확장 디렉토리에서) (Bash)
cd templates/_bundled/sirsoft-basic && npm run test:e2e -- specs/<대상>.spec.ts

```

무필터 전체 실행은 금지되어 있습니다 — 변경 범위에 걸리는 대상만 지정해 실행합니다.
<!-- @generated:test-commands END -->

## 8. 문서 목차

<!-- @generated:docs-index START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 문서 | 내용 | 상태 |
|---|---|---|
| [docs/README.md](docs/README.md) | 문서 통합 목차와 실측 집계 | ✅ |
| [docs/architecture.md](docs/architecture.md) | 설계 의도·계층 지도·디렉토리 맵 | ✅ |
| [docs/components.md](docs/components.md) | 템플릿이 제공하는 컴포넌트 | ✅ |
| [docs/layouts.md](docs/layouts.md) | 레이아웃 목록과 라우트 매핑 | ✅ |
| [docs/handlers.md](docs/handlers.md) | 템플릿 전용 핸들러와 부트스트랩 | ✅ |
| [docs/editor-spec.md](docs/editor-spec.md) | 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 | ✅ |
| [CHANGELOG.md](CHANGELOG.md) | 변경 이력 | ✅ |
<!-- @generated:docs-index END -->
