# Basic — 컴포넌트

> 템플릿이 제공하는 컴포넌트 · 진입점: [AGENTS.md](../AGENTS.md)

## 제공 컴포넌트

<!-- @generated:components START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
컴포넌트 92개 (루트: `src/components`).

| 분류 | 개수 |
|---|---|
| `basic` | 40개 |
| `composite` | 45개 |
| `layout` | 5개 |
| `overrides` | 2개 |
<!-- @generated:components END -->

## 상태 의미 토큰 (`status-*`)

`Icon` 은 Font Awesome 글리프 이름 외에 **아이콘 라이브러리 중립 토큰**을 받는다. 서버(예:
쇼핑몰 모듈의 클레임·주문 상태 Enum)는 특정 아이콘 글꼴을 알지 않고 `status-request` · `status-pickup`
같은 의미 토큰만 내보내며, 그 토큰을 이 템플릿의 글리프로 바꾸는 표는
`templates/_bundled/sirsoft-basic/src/components/basic/IconTypes.ts` 의 `iconNameMap` 한 곳이다. 어휘(21종 — 클레임 15 + 주문 전용 6)와 각 토큰의 뜻은
쇼핑몰 모듈 API 문서(`modules/_bundled/sirsoft-ecommerce/docs/api/claims.md` "아이콘 의미 토큰 어휘")가 소유한다.

표에 없는 토큰은 `fa-status-…` 로 떨어져 오류 없이 빈 네모가 그려진다 — 어휘가 늘면 이 표에
먼저 더한다. 다른 아이콘 세트를 쓰는 템플릿은 같은 토큰을 자기 글리프로 해석하면 된다.

<!-- @intent START -->
세 분류는 "얼마나 조합됐는가" 로 나뉩니다 — `basic` 은 HTML 태그를 그대로 래핑한 최소 단위
(`Div`→`<div>`), `composite` 는 basic 을 조합해 UI 패턴을 캡슐화한 것(`Header` 가 로고·네비·
검색·사용자 메뉴를 감싸는 식), `layout` 은 페이지 구조(Container/Grid/Flex)입니다. 새 컴포넌트는
이 구분에 맞는 디렉토리(`src/components/{basic,composite,layout}/`)에 넣어야 `components.json`
카탈로그와 `editor-spec.json` 팔레트 분류가 어긋나지 않습니다.

**이 템플릿은 방문자 화면 전용**이라 관리자 템플릿(`sirsoft-admin_basic`)과 컴포넌트 구성이
크게 다릅니다. `DataGrid` · `AdminSidebar` · `MultilingualInput` 같은 관리 도구가 없고, 대신
`ProductCard` · `ProductImageViewer` · `QuantitySelector` · `MobileNav` 처럼
상점·게시판·인증 화면에 필요한 것들이 있습니다. **모듈이 방문자
화면을 그리지 않고 API 만 제공하는 구조**(게시판·이커머스 모두 레이아웃이 전부 `admin` 그룹)
이므로, 방문자가 보는 커머스·게시판 UI 는 사실상 이 템플릿의 컴포넌트가 전부입니다.

위 개수는 코드에서 실측되므로 시간이 지나면 달라집니다 — 이 문서에 구체적 개수를 하드코딩하지
않습니다. 정확한 전체 목록·Props 는 코어의 컴포넌트 Props 레퍼런스를 따르며, 이 문서는 "이
템플릿에서만" 유효한 것을 다룹니다.
<!-- @intent END -->

## 이관 원문 상세

> 아래는 코어 `docs/frontend/templates/sirsoft-basic/components.md` 에 있던 원문을 이 문서로
> 옮긴 것입니다. 이관 시점 그대로 보존하되, **코드가 SSoT 인 값과 어긋나는 부분에는
> 정정 주석**을 달았습니다 — 실측 총계는 위 「제공 컴포넌트」 블록이 SSoT 입니다.

### sirsoft-basic 컴포넌트

> **템플릿 식별자**: `sirsoft-basic` (type: user, v0.4.16)
> **관련 문서**: [핸들러](handlers.md) | [레이아웃](layouts.md) | [컴포넌트 Props 레퍼런스](../../../../docs/frontend/component-props.md)

> **정정**: 위 버전(v0.4.16)은 이관 시점 문서 값입니다. 현재 버전은 `template.json` 이
> SSoT 입니다.

---

### TL;DR (5초 요약)

```text
1. Basic 26개: HTML 래핑 (Div, Button, Input, Select, Form, A, H1~H4, PasswordInput 등)
2. Composite 27개: UI 패턴 캡슐화 (Header, Footer, Modal, ProductCard, Pagination 등)
3. Layout 5개: 페이지 구조 (Container, Grid, Flex, SectionLayout, ThreeColumnLayout)
   (정정: 개수는 이관 시점 값 — 실측은 위 「제공 컴포넌트」 블록이 SSoT)
4. 사용자(User) 템플릿 전용 — 모듈 레이아웃(user/ 하위)에서 사용
5. features: dark_mode, responsive, multi_language, multi_currency 지원
```

---

### 목차

1. [컴포넌트 개요](#컴포넌트-개요)
2. [Basic Components (26개)](#basic-components-26개)
3. [Composite Components (27개)](#composite-components-27개)
4. [Layout Components (5개)](#layout-components-5개)
5. [sirsoft-admin_basic과의 차이](#sirsoft-admin_basic과의-차이)

---

### 컴포넌트 개요

> **정정**: 아래 개수는 이관 시점 문서 값입니다. 코드 실측은 basic 38 · composite 36 ·
> layout 5 = **79종**이며 위 「제공 컴포넌트」 블록이 SSoT 입니다. 아래 목록에 없는 컴포넌트가
> 있습니다(basic 의 `Code` · `FileInput` · `I` · `Ol` · `Optgroup` · `Section` · `Svg` ·
> `Tbody` · `Td` · `Th` · `Thead` · `Tr`, composite 의 `BrandMark` · `NotificationCenter` ·
> `PageLoading` · `SlotContainer` 등).

| 타입 | 개수 | 설명 |
|------|------|------|
| Basic | 26 | HTML 태그 래핑 — 최소 단위 컴포넌트 |
| Composite | 27 | 기본 컴포넌트 조합 — UI 패턴 캡슐화 |
| Layout | 5 | 페이지 구조 정의 — 컨테이너/그리드/플렉스 |
| **합계** | **58** | |

**소스**: `templates/_bundled/sirsoft-basic/components.json`
**컴포넌트 소스**: `templates/_bundled/sirsoft-basic/src/components/{basic,composite,layout}/*.tsx`

---

### Basic Components (26개)

> **정정**: 제목의 개수는 이관 시점 문서 값입니다(코드 실측 38종). 목록 자체는 원문 그대로입니다.

HTML 태그를 래핑하는 최소 단위 컴포넌트입니다.

#### 텍스트/링크

| 컴포넌트 | 설명 | 주요 Props | 바인딩 |
|----------|------|-----------|--------|
| `A` | 앵커/링크 — 레이아웃 클릭 액션이 없으면 같은 출처 주소의 보통 클릭만 SPA 로 옮기고, 수정키·가운데 단추는 브라우저 기본(새 탭). `disabled` 면 href 를 빼고 `aria-disabled`, `mergeQuery` 면 현재 쿼리를 href 에 합친다. `fallbackHref` 를 주면 이 사이트 주소가 아닌 href(실행 주소·다른 사이트·`//host`)를 그 대체 주소로 바꾼다(알림 이동 주소처럼 바깥에서 정해지는 href). `target="_blank"` 면 rel 에 `noopener noreferrer` 를 합친다 | href, disabled, mergeQuery, fallbackHref, target, rel | - |
| `H1` | 제목 (h1) | - | - |
| `H2` | 제목 (h2) | - | - |
| `H3` | 제목 (h3) | - | - |
| `H4` | 제목 (h4) | - | - |
| `P` | 문단 | - | - |
| `Span` | 인라인 텍스트 | - | - |
| `Label` | 라벨 | - | - |

#### 컨테이너

| 컴포넌트 | 설명 | 주요 Props | 바인딩 |
|----------|------|-----------|--------|
| `Div` | 범용 컨테이너 | - | - |
| `Nav` | 네비게이션 래퍼 | - | - |
| `Form` | 폼 컨테이너 | - | - |
| `Header` | HTML header 래퍼 | - | - |
| `Footer` | HTML footer 래퍼 | - | - |
| `Hr` | 수평선 | - | - |

#### 폼 입력

| 컴포넌트 | 설명 | 주요 Props | 바인딩 |
|----------|------|-----------|--------|
| `Input` | 텍스트 입력 | label, error | checkable |
| `Select` | 선택 박스. 선택지의 `iconClass` 는 라벨 앞 그림(국기 등)으로 목록과 닫힌 상자에 그린다. `searchable` 이면 펼침 목록 위에 검색칸이 생기고, 검색칸 안내·화면 읽기 이름·「결과 없음」 문구는 `searchPlaceholder` 가 없으면 화면 언어(`common.search_placeholder`·`common.search`·`common.no_results`)를 따른다. `options` 로 그리는 펼침 목록은 트리거 폭을 하한으로 항목이 한 줄에 들어갈 만큼 넓어지고(상한 320px·펼치는 쪽 화면 여유), 오른쪽 여유가 좁은 트리거는 오른쪽 끝을 맞춰 왼쪽으로 펼친다 — 관리자 템플릿 Select 와 같은 계약(회귀 테스트 `Select.dropdownWidth.test.tsx`). `options` 로 그리는 목록형은 `aria-label`(또는 `aria-labelledby`)을 단추에 이어 「{이름} {현재 값}」으로 읽힌다 — `placeholder`·`title` 은 단추 이름이 되지 않는다. 목록형 키보드: 단추에서 ↓(고른 값·없으면 첫 항목)·↑(고른 값·없으면 마지막 항목)로 열고 항목에 초점, 목록 안 ↓/↑(잠긴 항목 건너뛰며 순환)·Home·End, Enter·Space 로 고름, Esc 는 목록만 닫고 단추로(바깥 창 Esc 로 번지지 않음), Tab 은 닫고 단추 다음 칸으로, 펼쳤을 때만 단추 `aria-controls` 가 목록을 가리킨다. 회귀 테스트: `src/components/basic/__tests__/Select.keyboard.test.tsx` | label, error, options, searchable, searchPlaceholder, aria-label, aria-labelledby | - |
| `Option` | Select 내부 옵션 | value, disabled | - |
| `Textarea` | 텍스트 영역 | label, error | - |
| `Checkbox` | 체크박스 | label | checked |
| `PasswordInput` | 비밀번호 입력 (보기/숨기기, 조건 검증, 확인 일치) | label, error, showToggle, showValidation, isConfirmField, confirmTarget, showRules, ... | - |
| `Button` | 버튼 | variant (`primary`\|`secondary`\|`danger`\|`success`\|`ghost`\|`outline`\|`accent` — 적으면 `btn btn-{variant}` 를 붙이고, 생략하면 className 만 쓴다. accent 는 포인트 색), size (`sm`\|`md`\|`lg` — sm 은 `btn-sm`, lg 는 `btn-lg`) | - |

#### 미디어

| 컴포넌트 | 설명 | 주요 Props | 바인딩 |
|----------|------|-----------|--------|
| `Icon` | FontAwesome 아이콘 | name | - |
| `Img` | 이미지 | src, alt, thumbPreset, loading(기본 lazy), decoding(기본 async) | - |

#### 기타

| 컴포넌트 | 설명 |
|----------|------|
| `Table` | HTML table wrapper |
| `Ul` | 순서 없는 리스트 |
| `Li` | 리스트 아이템 |

---

#### PasswordInput 검증 규칙

`enableRules` 는 「규칙:값」 목록입니다(`minLength:N`·`maxLength:N`·`hasUppercase`·`hasLowercase`·`hasNumber`·`hasSpecial`·`noSpaces`·`minTypes:N`).
`hasSpecial` 은 서버(`PasswordPolicy`·`PasswordComposition`)와 같은 유니코드 구두점·기호·공백 범주로 판정하고, `minTypes` 는 **영문(대·소문자 한 종류)·숫자·특수문자**
세 종류 중 N종 이상 섞였는지 봅니다(기본 2 — 서버 「문자 종류 조합」과 같다). 종전에는 특수문자 집합이 좁고 `minTypes` 가 대·소문자를 따로 세어 화면 체크와 서버 판정이
갈렸습니다. 비밀번호 칸에서는 규칙을 리터럴로 두지 말고 `_global.settings.security.*` 로 만든 식에 바인딩합니다(→ [layouts.md](layouts.md) 「비밀번호 규칙 바인딩」).
재사용·아이디 포함·반복·연속처럼 서버만 판정하는 규칙은 이 컴포넌트가 확인하지 않습니다.

### Composite Components (27개)

> **정정**: 제목의 개수는 이관 시점 문서 값입니다(코드 실측 36종). 목록 자체는 원문 그대로입니다.

기본 컴포넌트를 조합하여 UI 패턴을 캡슐화한 복합 컴포넌트입니다.

#### 사이트 레이아웃

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `Header` | 사이트 헤더 (로고, 네비게이션, 검색, 사용자 메뉴). 탭 줄은 `menu`(템플릿 설정 `header.menu` 를 `_user_base` 계산값 `siteMenu` 로 거른 값) 순서대로 그리고, 하위 메뉴가 있는 링크는 펼침 메뉴(Esc·바깥 누르기로 닫힘), 자동 항목 `home`·`new`·`popular`·`shop`·`coupons`(쿠폰존 — 쇼핑 주소 아래 `/coupons`, 쇼핑몰 모듈이 꺼지면 숨김, 1.4.1)·`exhibitions`(기획전 — 쇼핑 주소 아래 `/exhibitions`, 쇼핑몰 모듈이 꺼지면 숨김, 1.5.1)·`boards` 는 그 자리에서 편다. 기본 메뉴는 `home`·`new`·`popular`·`shop`·`coupons`·`exhibitions`·`boards` 순서다 | siteName, menu, boards, maxVisibleBoards, boardEnabled, shopEnabled, searchEnabled, seoMenuLinks(봇 화면 전용) |
| `Footer` | 사이트 푸터 (저작권, 링크, 소셜, 사업자 정보) — `businessInfo` 의 값 있는 항목만 「라벨: 값」 줄로, 모두 비거나 `null` 이면 블록째 숨김 | siteName, boardEnabled, pageEnabled, documentLinks, documentAvailability, businessInfo |
| `MobileNav` | 모바일 네비게이션 드로어 — 번들 레이아웃은 쓰지 않는다(모바일 서랍은 `_user_base` 레이아웃 노드). 상점 링크가 `/shop` 고정이고 모듈 활성 props 가 없다 | - |

- **모듈 활성 props(1.3.0)**: `Header` 의 `boardEnabled`(인기글·게시판 탭)·`shopEnabled`(쇼핑 탭·장바구니·회원 메뉴의 주문내역·위시리스트·비회원 주문조회)·`searchEnabled`(검색칸), `Footer` 의 `boardEnabled`(커뮤니티 묶음)·`pageEnabled`(정보·정책 묶음)는 `false` 일 때 그 항목을 그리지 않는다. 기본값은 모두 `true` 다 — `_user_base` 는 `{{_global.activeModules?.includes('sirsoft-board') ?? true}}` 식으로 넘기고(검색칸은 게시판·쇼핑몰·페이지 중 하나라도), 새 바인딩이 없는 옛 레이아웃(keep 업데이트)에서는 지금처럼 보인다. `Footer` 에 `linkGroups` 를 직접 넘기면 플래그와 무관하게 그대로 그린다. 측정용 표식: 장바구니 `data-testid="header-cart"`, 검색칸 `data-testid="header-search"`, 탭 `nav-home`·`nav-popular`·`nav-shop`·`nav-coupons`. 회귀 테스트: `__tests__/components/HeaderFooterModuleFlags.test.tsx`.

- **`Footer` 문서 링크 props(1.5.0)**: 기본 링크 그룹의 「정보」(소개, 자주 묻는 질문, 문의)와 「정책」(이용약관, 개인정보처리방침, 환불 정책) 여섯 줄의 주소와 표시 여부를 레이아웃이 넘긴다.

  | prop | 타입 | 기본값 | 뜻 |
  | --- | --- | --- | --- |
  | `documentLinks` | `{ about?, faq?, contact?, terms?, privacy?, refund? }` (값은 주소 문자열) | 없음 | 문서별 주소. 키가 없으면 기본 주소(`/page/{키}`), 빈 문자열이나 `null` 이면 그 줄을 그리지 않는다. 바깥 주소(`https://…`)는 새 탭으로 연다 |
  | `documentAvailability` | `{ [주소]: boolean }` 또는 `null` | 없음 | 페이지 모듈 가용 여부 응답의 `items`. 값이 `false` 인 주소의 줄만 그리지 않는다. 값이 없거나 그 주소가 응답에 없으면 그린다 |

  `_user_base` 는 `documentLinks` 를 템플릿 설정 「문서」(`_global.templateSettings?.documents?.{키} ?? '/page/{키}'`)에서, `documentAvailability` 를 `{{pageAvailability?.data?.items ?? null}}` 로 넘긴다. 묶음의 줄이 모두 빠지면 묶음 제목도 그리지 않는다. 두 prop 이 없는 옛 레이아웃(keep 업데이트)에서는 종전처럼 기본 주소 여섯 줄을 그리고, `linkGroups` 를 직접 넘기면 두 prop 과 무관하게 그대로 그린다. `pageEnabled=false` 가 먼저다(묶음째 뺀다). 회귀 테스트: `src/components/composite/__tests__/NavigationLinks.test.tsx`.

- **`Header` 언어 메뉴와 장바구니 단추**: 언어 단추는 `aria-haspopup="listbox"` 와 펼쳤을 때 `aria-controls` 로 목록을 가리키고, 목록은 `role="listbox"`(이름 = 언어), 항목은 `role="option"` + `aria-selected` 다. 단추에서 ↓/↑·Enter·Space 로 열면 현재 언어 항목에 초점이 가고, 목록 안에서 ↓/↑·Home·End 로 옮기며 Enter 로 고른다. Esc 는 닫고 단추로 초점을 돌리고, 고른 뒤에도 초점은 단추로 돌아온다. 아이콘만 있는 장바구니 단추의 이름은 `nav.cart_with_count`(담긴 수 포함), 좁은 폭에서 그리는 메뉴 단추의 이름은 `user.menu` 다. 회귀 테스트: `src/components/composite/__tests__/HeaderLanguageListbox.test.tsx`.
- **`MemberFieldInput` 의 `onBlur`(1.4.2)**: 한 줄 입력(글·전화·이메일·URL·숫자)은 칸을 벗어날 때 `onBlur` 를 그대로 전달한다(날짜 칸·선택류에는 붙이지 않는다). 레이아웃은 `<member-field-input …><on event="onBlur">…</on></member-field-input>` 로 배선하고, 공용 조각 `partials/member/_member_fields` 가 이것으로 닉네임·휴대폰의 실시간 중복 확인(코어 `POST /api/auth/availability`)을 부른다. 회귀 테스트: `src/components/composite/__tests__/MemberFieldInput.test.tsx`.
- **모바일 머리글(`_user_base` 레이아웃)**: 아이콘만 있는 단추는 다국어 `aria-label` 을 갖는다 — 장바구니 `nav.cart_with_count`(담긴 수), 사용자 `common.mypage`/`common.login`(로그인 여부는 `_global.currentUser?.uuid` 로 가린다 — 비회원의 `currentUser` 는 빈 값이어도 참으로 읽힌다), 메뉴 `user.menu` + `aria-expanded`(드로어 열림), 드로어 닫기 `nav.close_menu`. 드로어 언어 칩(`role="option"`)을 감싼 목록은 `role="listbox"`(이름 `common.language`)다. 회귀 테스트: `__tests__/layouts/user-base-mobile-header-a11y.test.ts`.

#### 쇼핑몰

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `GradeEmblem` | 회원등급 배지. 어느 등급이든 `size` 별로 같은 크기의 원이고 바탕은 등급 색 그대로다. 안에는 아이콘(클래스·이미지·SVG)을, 없거나 못 불러오면 이름 첫 글자를 그린다. 원은 장식이라 화면 낭독기가 읽지 않으므로 이름은 `namePlacement` 나 부르는 쪽 글자로 옆에 둔다 | name, color, iconSpec, size(xs 20·sm 28·md 40·lg 56·xl 80px), namePlacement(none·right·below) |
| `ProductCard` | 상품 카드 (이미지, 제목, 가격). 할인 배지는 화면에 보이는 두 가격의 차이다 — 취소선이 정가면 정액 할인 배지도 정가 − 할인가로 적고, 선택한 통화의 값끼리 뺀다 — `onClick` 이 없으면 카드 전체가 상세 주소 링크(`preserveListQuery` 면 현재 쿼리도 href 에). 링크 밖 형제로 장바구니·찜 단추(`showActions`, 기본 켬 — 찜은 `is_wishlisted` 가 참/거짓일 때만, 담기는 판매 중이고 옵션이 있을 때만). 라벨 뱃지도 링크 밖 형제이며, `slug` 가 있는 라벨은 라벨별 상품 목록으로 가는 링크(누르는 높이 24px)다 | product, onClick, shopBase, preserveListQuery, showActions |
| `ProductRail` | 가로 상품 줄 컨테이너 — 레이아웃이 넘긴 자식 카드를 감싸 손가락 넘김·이전/다음 단추(카드 한 장씩, 끝에서 잠김)를 맡는다. 한 화면 2·3·4장. `moreHref` 가 있으면 머리 줄 끝에 「더보기」 링크를 둔다 | title, icon, iconClassName, prevLabel, nextLabel, roleDescription, moreHref, moreLabel |
| `LabelProducts` (`overrides`) | 이커머스 모듈 「라벨 상품 진열」 블록의 이 템플릿 판본 — 격자·가로 줄은 `ProductCard`·`ProductRail`, 목록은 사진 64px 한 줄. 속성은 모듈 판본과 같다 | label, products, view, showTitle, showMore, loading, shopBase, labels, emptyText |
| `ChipRows` | 분류 칩 줄 — 자식 칩을 그대로 두고 폭을 재어 많으면 두 줄 가로 스크롤, 두 줄로도 넘치면 칩 여백·글자를 조금씩 줄인다 | ariaLabel |
| `MobileBuyBar` | 좁은 화면(768 미만) 하단 고정 구매바 — 상품 상세(`variant="product"`: 찜·장바구니·바로구매)와 장바구니(`variant="cart"`: 주문하기) | variant, priceText, wished, showWish, cartDisabled, buyDisabled, primaryLabel, primaryDisabled |
| `BottomSheet` | 좁은 화면 아래에서 올라오는 시트 — 레이아웃이 넘긴 자식(구매 옵션)을 그대로 그린다. 배경·Esc·닫기로 닫힘, 초점 가둠, 본문 스크롤 잠금 | open, title |
| `ProductImageViewer` | 상품 이미지 뷰어 (메인 + 썸네일 + 라이트박스) | images |
| `QuantitySelector` | 수량 선택기 (+/- 버튼). 범위 밖 직접 입력은 min~max 로 고쳐 올리고, 칸에는 늘 고친 값을 보인다(고친 값이 지금 값과 같아도) | value, min, max |

#### 게시판

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `ExpandableContent` | 콘텐츠 펼치기/접기 (높이 초과 시 그라데이션) | maxHeight, expandText, collapseText |

#### 인증

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|

#### 사용자

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `Avatar` | 사용자 아바타 (이미지 또는 이름 첫 글자) | name, avatar, size, text |
| `VisitorCounter` | 방문자 카운터 (오늘·어제·최대·전체·현재 접속자, 순수 표시). 값이 `null`·`undefined` 인 칸은 그리지 않고(운영자가 끈 항목), 보일 칸이 없으면 아무것도 그리지 않는다 | today, yesterday, max, total, online, layout(`row`·`column`), labels{title,today,yesterday,max,total,online}, className, id, editorAttrs |
| `AvatarUploader` | 아바타 이미지 업로드 (원형 UI, 즉시 업로드. 업로드·삭제 주소가 동일 출처일 때만 토큰을 싣는다. 성공 후 액션(`uploadSuccessActions`·`deleteSuccessActions`)이 없으면 코어 `G7Core.dataSource.refetch('user')` 로 회원 정보를 다시 읽는다. 1.4.2 부터 용량 상한은 `maxSizeKb`(KB, 기본 2048 — 사이트 설정 `member.avatar_max_size_kb` 를 넘긴다)로 받고 옛 `maxSize`(MB)도 읽는다. 넘으면 「:size 이하」 문구(512KB, 2MB 단위). `canUpload` 가 false 면(본인 응답 `can_upload_avatar`) 올리기 단추를 숨기고 지우기만 보인다) | src, fallbackText, size, uploadEndpoint, deleteEndpoint, showDeleteButton, maxSizeKb, canUpload, ... |
| `UserInfo` | 사용자 정보 표시 및 드롭다운. 1.4.2 부터 `author.profile_public === false`(작성자가 프로필 비공개)면 기본 메뉴의 [프로필 보기](`view_profile`), [작성 글](`view_posts`)을 숨기고, 남은 항목이 없으면 이름을 누를 수 없는 글로 그린다. 값이 없는 옛 응답은 공개로 본다 | name, userId, subText, subTextTitle, isGuest, isWithdrawn, showDropdown, clickable, profilePath, text, author, layout, stopPropagation, menuItems, hideMenuItems, appendMenuItems, className |

#### 에디터/콘텐츠

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `HtmlContent` | HTML 안전 렌더링 (DOMPurify XSS 방지). 코어 7.1.5+ 는 「본문 콘텐츠」 규칙(`G7Core.contentPolicy.sanitize`)으로 정화하고 외부 영상(`oembed`)을 플레이어로 바꾼다 — `purifyConfig.FORBID_TAGS` 는 규칙이 풀지 않는다. 검색엔진 정화기(`HtmlSanitizer`)와 같은 규칙을 쓴다 | content, text, isHtml, purifyConfig, imageSizes, ugcLinks |
| `HtmlEditor` | HTML/텍스트 에디터 (WYSIWYG, 미리보기) | name, value, placeholder, isHtml, showPreview, minHeight |
| `RichTextEditor` | 리치 텍스트 에디터 | value, placeholder |
| `ImageGallery` | 이미지 갤러리 (썸네일 + 메인 이미지) — 확대 창의 창 이름·단추 이름·「몇 장 중 몇 번째」 등 화면 읽기 이름은 `common.lightbox.*` 로 화면 언어를 따른다 | images |

- **회원 작성 본문 링크(`ugcLinks`)**: 켜면 모든 `a[href]` 의 rel 을 다시 정한다 — 다른 호스트의 http(s) 링크는 작성자 rel 을 덮어 `noopener noreferrer nofollow ugc`, 같은 사이트·상대 주소·`#`·`?`·`mailto:` 는 작성자 rel 을 지우고 `target="_blank"` 면 `noopener noreferrer` 만 단다(`new URL(href, location.href)` 의 host 로 판정). 게시판 글·답글·리뷰처럼 회원이 쓴 본문 자리에서만 켜고, 운영자 본문(페이지 등)은 끈 채 둔다. 본문 확장점(`html_content`)을 대체하는 조각도 이 prop 을 넘겨야 한다. 봇 화면 짝은 `HtmlSanitizer::sanitizeContent(..., ugcLinks: true)`. 회귀 테스트: `src/components/composite/__tests__/HtmlContent.ugcLinks.test.tsx`.
- **본문 이미지 srcset**: `HtmlContent` 는 서빙 경로 이미지의 `src` 를 본문 규격으로 바꾸고, img `width`(정수)를 알 때만 그 가로 **이하**의 숫자 규격 후보로 `srcset` 을 덮어쓴다. 후보 거르기는 코어 `G7Core.thumbnail.contentSrcsetWithin(src, width)` 한 곳이 하며(`src/support/contentImages.ts` → `src/support/thumbnail.ts` 어댑터), 봇 화면 `HtmlSanitizer` 와 같은 규칙이다. 그 함수가 없는 코어에서는 `srcset` 을 붙이지 않는다(원본보다 큰 후보를 싣지 않는다). 회귀 테스트: `src/components/composite/__tests__/ThumbnailComponents.test.tsx`.

#### 파일/미디어

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `FileUploader` | 파일 업로드 | accept, maxSize, multiple, enableDescription, descriptionMaxLength, descriptionPlaceholder |

- **파일 설명 칸(`enableDescription`)**: 켜면 항목마다 한 줄 설명 칸을 둔다(`descriptionMaxLength` 기본 255, `descriptionPlaceholder` 기본 `$t:attachment.description_placeholder`). 처음 값은 `initialFiles[i].description`, 결과(`uploadedAttachments`·`existingFiles`·`allFiles`)와 변경 콜백 항목에 `.description`(앞뒤 공백 제거, 비면 `null`)이 실린다. 대기 파일 설명은 업로드 뒤 그 첨부로 옮기고 업로드 요청에는 싣지 않는다. 꺼져 있으면 칸이 없고 결과 모양도 종전 그대로다. 계약 선택 키 `ui.description` 과 같다 — 코어 문서 `docs/extension/attachment-uploader.md`. 회귀 테스트: `src/components/composite/__tests__/FileUploaderDescription.test.tsx`.
- **삭제 요청 헤더(`deleteHeaders`)**: 저장된 첨부를 지우는 요청에 함께 보낼 헤더(값이 빈 헤더는 보내지 않는다). 비회원 글 수정처럼 본인 확인 토큰이 있어야 지울 수 있는 화면이 쓴다. 회귀 테스트: `src/components/composite/__tests__/FileUploaderDeleteHeaders.test.tsx`.
- **키보드 초점 자리**: 항목의 「삭제」로 항목이 사라지면 초점은 다음 항목(없으면 이전 항목, 둘 다 없으면 「추가」 타일, 목록이 비면 드롭존)의 같은 단추로 간다. 빈 드롭존이나 「추가」 타일로 파일을 고른 뒤 그 요소가 사라지면 「추가」 타일(한도가 차서 없으면 새로 추가된 첫 항목)로 간다. 삭제 확인 창을 거친 삭제도 같다. 초점이 업로더 밖으로 나간 뒤에는 끌어오지 않는다. 자리 판정은 항목 루트의 `data-uploader-item` 과 단추의 `data-uploader-action`(`pick`·`add`·`primary`·`drag`·`download`·`retry`·`remove`)으로 하므로 이 표식을 지우지 않는다. 회귀 테스트: `src/components/composite/__tests__/FileUploaderFocusRecovery.test.tsx`.
- **언어 전환 인계**: 화면 언어를 바꾸면 엔진이 같은 화면을 새로 마운트한다. 업로더는 언어 전환 중에 내려갈 때만 아직 올리지 않은 대기 파일과 끌어 놓은 순서를 `G7Core.locale.handoff` 에 맡기고(키: 경로 + collection + 업로드 시점), 새 인스턴스가 마운트 때 한 번 꺼내 이어 쓴다. 올리던 항목은 대기 상태로 되돌린다. 일반 화면 이동에서는 맡기지 않는다(engine-v1.79.0). 회귀 테스트: `src/components/composite/__tests__/FileUploaderLocaleHandoff.test.tsx`.
- **생략한 배열 속성의 기본값**: `initialFiles`·`roleIds` 를 생략하면 모듈 상수인 얼린 빈 배열을 쓴다(렌더마다 새 배열을 기본값으로 만들면 `initialFiles` 동기화 effect 가 끝없이 돈다). 훅은 같은 ID 목록이 새 배열로 들어와도 이전 참조를 쓴다. 회귀 테스트: `src/components/composite/__tests__/FileUploaderDefaultInitialFiles.test.tsx`.
- **업로드 주소(7.2.0)**: 기본 주소가 없다. `apiEndpoints.upload` 를 넘기지 않고 올리면 요청을 보내지 않고 그 파일을 실패로 두며 `onUploadError`(`attachment.upload_failed`)를 부르고 개발 모드 콘솔에 경고를 남긴다 — 종전 기본값 `/api/attachments*` 는 존재하지 않는 경로였다. `delete` 가 없으면 서버 삭제 없이 화면에서만 빼고, `reorder` 가 없거나 `null`·빈 문자열이면 정렬 요청을 보내지 않는다. 판정은 `utils.ts` 의 `resolveApiEndpoints`. 회귀 테스트: `src/components/composite/__tests__/FileUploaderNoDefaultEndpoint.test.tsx`, `FileUploaderReorderNull.test.tsx`.
- **첨부 업로더 확장점**: 레이아웃의 업로더(글쓰기 첨부, 클레임 신청·리뷰 작성 사진)는 확장점 `attachment_uploader` 의 default 안에 있고 계약 `uploader` 를 함께 넘긴다. 업로더 플러그인이 `mode="replace"` 로 바꿀 수 있다 — 코어 문서 `docs/extension/attachment-uploader.md`.
- **accept 판정**: 고른 파일이 `accept` 의 확장자(`.jpg`, 대소문자 무시), 정확한 MIME(`image/jpeg`), MIME 와일드카드(`image/*`, 주 형식을 `/` 까지 맞춤) 중 하나라도 맞으면 받고, 아니면 `attachment.file_type_not_allowed` 로 알린다. 판정 식은 `src/components/composite/FileUploader/utils.ts` 의 `isFileAccepted` 하나이고 훅과 시험이 같은 함수를 부른다. 회귀 테스트: `src/components/composite/__tests__/FileUploaderAcceptValidation.test.ts`.

#### 네비게이션/피드백

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `TabNavigation` | 탭 네비게이션 (underline/pills/enclosed) — 탭 항목에 `href` 를 주면 `<a role="tab">` 로 그려 새 탭으로 열 수 있다(보통 클릭은 onTabChange) | tabs, activeTabId, variant, onTabChange, hiddenTabIds, tabHrefMergeQuery(탭 주소에 현재 쿼리를 합침) |
| `Pagination` | 페이지네이션 — `pageHref`(`{page}` 자리표시자)를 주면 번호·이전·다음이 링크(현재 쪽 `aria-current`), `pageHrefMergeQuery` 면 현재 쿼리 합침 | currentPage, totalPages, maxVisiblePages, showFirstLast, prevText, nextText, pageHref, pageHrefMergeQuery |

> **TabNavigation 넘침 (1.4.0)**: 탭은 줄어들지 않으므로(`shrink-0`·`whitespace-nowrap`) 데스크톱 분기(기본 768px 이상)에서 탭 줄이 화면보다 넓으면 nav(`overflow-x-auto`)만 가로로 스크롤됩니다 — 페이지 전체가 밀리지 않습니다. 마운트·활성 탭 변경 때 활성 탭이 보이도록 탭 줄의 가로 위치만 옮깁니다(페이지 세로 스크롤은 그대로).

> **TabNavigation `hiddenTabIds`**: 특정 조건에서 탭을 동적으로 숨길 때 사용합니다. 탭 아이템의 `id` 배열을 전달하면 해당 탭이 렌더링에서 제외됩니다.
> ```json
> {
>   "name": "TabNavigation",
>   "props": {
>     "tabs": [...],
>     "hiddenTabIds": "{{_global.modules?.['sirsoft-ecommerce']?.inquiry?.board_slug ? [] : ['qna']}}"
>   }
> }
> ```
| `SearchBar` | 검색 바 (자동완성 지원) | name, placeholder, value, showButton, suggestions, showSuggestions |
| `RecentSearchCombobox` | 최근 검색어 펼침 목록을 가진 검색창 (1.3.1) — 머리글·모바일 서랍·통합검색 화면(`core.site`), 상품 목록·분류 화면(`sirsoft-ecommerce.products`), 게시판 목록 세 유형(`sirsoft-board.posts`) | scope(기본 `core.site`), name, value, submitEmpty(빈 제출도 `onSearch('')` — 목록 검색 조건 풀기, 기록 안 함), showClear(글자가 있을 때 × 지우기 단추·Esc 지우기 — 칸만 비우고 검색하지 않음, 게시판 목록), resultPath(주면 주소를 따라감 — 그 경로면 주소의 `name` 검색어, 다른 화면이면 빈칸. 머리글·모바일 서랍은 `/search`), placeholder, ariaLabel, showButton, buttonText, showIcon, inputClassName, buttonClassName · 이벤트 `onSearch`(`$args[0]` = 다듬은 검색어) |
| `Modal` | 모달 다이얼로그 (ESC, 포커스 트랩) | isOpen, onClose, title, icon, iconClassName, children, footer, size, width, className, style |
| `ConfirmDialog` | 확인/취소 다이얼로그 | isOpen, onClose, title, message, confirmText, cancelText, ... |
| `Toast` | 토스트 알림 | toasts, position, duration |
| `ThemeToggle` | 테마 전환 토글 (auto/light/dark) | autoText, lightText, darkText |

- `Modal` 의 `footer` 는 본문 스크롤 밖 고정 하단에 그린다. 레이아웃 편집기에서는 엔진이 준 Modal 노드 경로(`__componentContext.componentPath`)로 footer 단추마다 `{경로}.props.footer.{i}` 를 넘겨, 본문 children 과 같게 고르고 고칠 수 있다(경로가 없는 일반 화면에서는 넘기지 않음). 회귀 테스트: `src/components/composite/__tests__/Modal.footer.test.tsx`.
- `Modal` 의 `footer` 는 `components.json` 의 `skipBindingKeys` 로 선언한다 — 엔진이 Modal 노드에서 그 안의 `{{…}}` 를 미리 풀지 않고 원문 정의를 넘겨, 고정 하단 렌더러가 본문 children 과 같은 데이터 문맥(`__componentContext.parentDataContext`, 상태 범위 `__componentContext`)과 같은 격리 범위에서 평가한다. 종전에는 Modal 노드 렌더러가 미리 풀어 Modal 자신의 `isolatedState` 처럼 본문만 보는 값이 고정 하단에서 비었다. 회귀 테스트: `__tests__/layouts/modalFooterContextParity.test.tsx`
- `Modal` 의 Esc 는 **창 안에 펼친 팝업이 있으면 팝업만 닫는다**(관리자 템플릿과 같은 규칙). 펼친 팝업은 `aria-haspopup` 과 `aria-expanded="true"` 를 함께 단 요소로 판정하므로, 창 안 드롭다운·메뉴는 이 두 속성을 트리거에 달고 자기 Esc 처리로 닫아야 한다. 키를 누른 순간(캡처 단계)의 펼침 여부로 판정하고, `aria-haspopup` 없는 펼침과 창 밖 팝업은 창 닫기를 막지 않는다. 회귀 테스트: `src/components/composite/__tests__/Modal.popupEscape.test.tsx`.
- `ConfirmDialog` 의 [취소]·[확인]과 `Modal` 의 닫기 단추는 `type="button"` 이다. 폼 안에서 연 창(첨부 업로더의 삭제 확인)의 단추가 바깥 폼을 제출하지 않는다. 회귀 테스트: `src/components/composite/__tests__/ConfirmDialog.test.tsx`.
- `Toast` 는 항목의 만든 시각(`createdAt`, 엔진 toast 핸들러가 넣음)부터 표시 시간(`duration`, 항목의 `duration` 이 우선)을 센다. 화면이 바뀌어 Toast 가 새로 마운트돼도 남은 시간만 보이고, 이미 지난 항목은 그리지 않고 `_global.toasts` 에서 지운다. 떠나는 Toast 는 타이머를 거둔다. 만든 시각이 없는 항목은 처음 받은 시각부터 센다. 회귀 테스트: `src/components/composite/__tests__/Toast.lifetime.test.tsx`.
- **아이콘 단추와 상태 영역의 접근 이름**: `ThemeToggle` 단추는 `common.theme_select`(펼침 여부는 `aria-expanded`), `NotificationCenter` 항목 삭제 단추는 `common.delete_notification`, `PageSkeleton` 상태 영역은 `common.loading` 을 이름으로 단다. 번역이 없거나 엔진 밖(단위 테스트)이면 대체 문구를 쓴다. 이 이름을 영문 문자열로 되돌려 박지 않는다(한국어, 일본어 화면에서 영어로 읽힌다). 회귀 테스트: `src/components/composite/__tests__/AccessibleNameI18n.test.tsx`.
- **최근 검색어 검색창 `RecentSearchCombobox` (1.3.1)**: 빈 칸에 초점을 두면 같은 범위(`scope`)의 최근 검색어가 펼쳐진다 — 항목별 삭제(× 단추 `search.history.delete`)·전체 삭제·자동 저장 끄기/켜기, 끈 상태에서는 목록 대신 안내(`search.history.auto_save_off_notice`). 목록·기록은 코어 엔진 `G7Core.useSearchHistory(scope)`(engine-v1.87.0, 코어 7.1.5)가 맡아 같은 범위의 검색창끼리 목록을 공유하고, 회원은 서버·비회원은 브라우저에 둔다. **기록은 검색창이 맡는다** — 제출(Enter·검색 단추·항목 선택)할 때 기록을 기다리지 않고 바로 `onSearch` 를 부르므로(회원 기록은 서버 응답을 기다리기 때문) 레이아웃은 `<on event="onSearch">` 에서 이동만 적고 `<record-search-keyword>` 를 같이 두지 않는다(이중 기록). `value`(주소의 q 등)는 보이기만 하고 기록하지 않는다. 엔진이 범위를 쓸 수 없다고 답하면(기능 꺼짐·미선언 범위·옛 엔진), 레이아웃 편집 모드(`editorAttrs`)·편집기 미리보기 화면(`_global.__isPreview`)이면 펼치지 않고 기록하지 않는 평범한 검색창이다. 접근성: 입력칸 `role="combobox"`·`aria-expanded`·`aria-controls`(목록 `listbox` 가 보일 때만 — 최근 검색어 0건·자동 저장 꺼짐으로 안내 상자만 보일 때는 팝업이 없으므로 `aria-expanded=false` 이고 없는 id 를 가리키지 않는다, 안내는 `role="status"`)·`aria-activedescendant`, 목록 `listbox`/`option`(이름 = 검색어). 키보드 ↑/↓ 이동, Enter 고른 항목 또는 입력한 검색어, Esc 닫고 초점 유지, Delete 고른 항목 삭제. 항목·단추 누름 영역 44px. `Header` 는 데스크톱 검색칸을 이 컴포넌트로 그리고 범위는 `searchHistoryScope`(기본 `core.site`)로 받는다. 회귀 테스트: `src/components/composite/__tests__/RecentSearchCombobox.test.tsx`, `__tests__/components/HeaderRecentSearch.test.tsx`, `__tests__/layouts/user-base-mobile-search.test.tsx`, E2E `tests/Playwright/specs/recent-search-combobox.spec.ts`. **주소 따라가기** — 화면을 옮겨도 다시 마운트되지 않는 머리글·모바일 서랍 검색창은 `resultPath="/search"` 를 받아, 통합검색 화면이면 주소의 `q` 를 보이고 다른 화면으로 옮기면 빈칸이 된다(주소가 바뀔 때만 맞추므로 입력 중인 글자는 건드리지 않는다). 현재 경로는 `src/support/navigationLink.ts` 의 `useLocationPath` 로 구독하며, 이 값은 사이트 마운트 접두사를 벗긴 라우트 기준 경로다. 사이트를 하위 폴더(예: `/g7`)에 설치해도 `/g7/search` 가 `/search` 로 읽혀 `resultPath` 와 그대로 맞는다. 화면이 다시 그리는 통합검색 화면 검색줄은 `value="{{query?.q}}"` 로 받는다. **목록 화면 검색칸** — 상품 목록(`partials/shop/list/_search_filter_bar`)·분류(`shop/category`) 검색줄은 상품 검색 범위 `sirsoft-ecommerce.products`(`name="keyword"`), 게시판 목록 세 유형(`partials/board/types/{basic,card,gallery}/index`) 검색칸은 게시글 검색 범위 `sirsoft-board.posts`(`name="search"`)를 쓴다. 주소의 검색어를 `value` 로 보이고, `onSearch` 는 `:mergeQuery` 이동으로 다른 조건(분류·정렬·삭제글 보기·찾을 곳)을 둔 채 검색어만 바꾸고 1쪽으로 간다. `submitEmpty` 를 켜 칸을 비우고 제출하면 검색어 조건이 풀린다. 게시판 목록 검색칸은 `showClear` 로 종전 검색 입력칸의 × 를 잇는다 — 글자가 있을 때만 보이는 「검색어 지우기」(`search.clear`) 단추와 Esc 가 칸만 비우고 초점을 남기며 검색·기록하지 않는다(회귀 테스트 `RecentSearchCombobox.clear.test.tsx`). 범위를 선언한 모듈이 꺼지면 셸의 범위 목록에서 빠져 평범한 검색칸이다. 회귀 테스트 `__tests__/layouts/list-search-recent-scope.test.tsx`.
- **화면 이동은 링크로 그린다**: 머리글 메뉴·로고·장바구니·회원 메뉴, 모바일 서랍, 꼬리말 링크, 프로필로 가는 회원 이름, 상품 카드, 페이지 번호(`pageHref`), 탭(`href`)은 `<a href>` 로 그려 가운데 클릭·Ctrl+클릭·우클릭 「새 탭에서 열기」가 된다. 보통 클릭(왼쪽 단추·수정키 없음)만 지금처럼 SPA 로 옮기고 나머지는 브라우저 기본 동작이다. 판정은 엔진 `G7Core.navigation.isPlainLeftClick`·`mergeQueryIntoHref` 에 맡긴다(`src/support/navigationLink.ts`). 레이아웃에서 직접 옮기는 자리는 `<a href="…">` + 경로 없는 `<navigate/>` 로 쓴다. 회귀 테스트: `src/components/composite/__tests__/NavigationLinks.test.tsx`.
- **현재 쿼리를 합치는 링크는 주소를 구독한다 (1.2.2)**: 렌더할 때 `mergeQueryIntoHref` 로 href 를 만드는 링크(`A` 의 `mergeQuery`, `Pagination` 의 `pageHrefMergeQuery`, `ProductCard` 의 `preserveListQuery`, `TabNavigation` 의 `tabHrefMergeQuery`)는 `src/support/navigationLink.ts` 의 `useLocationSearch(enabled)` 를 부른다. 같은 화면에서 쿼리만 바꾸는 `navigate replace` 는 화면을 다시 마운트하지 않고 링크 props 도 그대로라 엔진이 그 링크를 다시 그리지 않는다 — 구독하지 않으면 가운데 클릭·새 탭·주소 복사가 바꾸기 전 쿼리로 간다. 훅은 엔진 `G7Core.navigation.subscribeLocationSearch` 를 구독하고(없는 옛 엔진은 뒤로/앞으로만), 쿼리를 합치지 않는 링크는 `enabled=false` 로 구독하지 않는다. 같은 방식의 새 링크 컴포넌트도 이 훅을 부른다. 회귀 테스트: `src/components/composite/__tests__/NavigationLinks.locationSync.test.tsx`.
- **입력칸 이름은 레이아웃이 단다**: 이 템플릿에는 칸 옆 제목을 이름으로 잇는 자동 연결이 없다. 입력칸·선택칸·체크박스는 보이는 제목의 문구 키를 `aria-label` 로 직접 달고(예: `aria-label="$t:mypage.addresses.form.recipient"`), 체크박스와 옆 글자는 `<label>` 하나로 감싼다(글자를 눌러도 체크). 목록 줄 체크박스는 `common.select_item`(`{{name}}`), 줄 안 칸은 `common.row_cell`(`{{row}}`·`{{column}}`), 제목 없는 정렬·검색 대상 선택칸은 `common.sort_order`·`common.search_field`. 회귀 테스트: `__tests__/layouts/control-accessible-names.test.ts`(레이아웃 전수 이름 없는 칸 0), `src/components/basic/__tests__/Select.accessibleName.test.tsx`.
- **꾸밈 아이콘과 아이콘만 있는 단추**: `Icon` 은 `ariaLabel` 을 받으면 `role="img"` 와 그 이름으로 읽히고, 받지 않으면 꾸밈이라 `aria-hidden="true"` 로 숨는다(글리프 이름을 이름으로 만들지 않는다). 아이콘만 담은 단추와 링크는 단추 자신에 이름(`aria-label`)을 문구 키로 단다. 레이아웃 예: 삭제 `common.delete`, 뒤로가기 `common.back`, 더보기 `common.more`, 이전과 다음 `common.prev`/`common.next`, 펼치기와 접기 `common.expand`/`common.collapse`(펼침 여부는 `aria-expanded`), 찜 `shop.product.add_to_wishlist`/`remove_from_wishlist`, 리뷰 별점 `mypage.order_detail.review_modal.rating_star`(`{{count}}`). 기본 문구도 키를 따른다: `FileInput`(`common.file_input.*`), `ThemeToggle` 메뉴(`common.theme.auto`/`light`/`dark`), `Select` 검색칸(`common.search_placeholder`, `common.search`, `common.no_results`), `AvatarUploader` 미리보기 대체 글 `mypage.profile.avatar_preview`. 번역이 없거나 엔진 밖이면 종전 영문을 쓴다. 회귀 테스트: `src/components/basic/__tests__/Icon.a11y.test.tsx`, `src/components/composite/__tests__/IconOnlyControlNames.test.tsx`(번들 레이아웃 정적 대조 포함).

#### 페이지 전환

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `PageTransitionIndicator` | 페이지 전환 로딩 인디케이터 | - |
| `PageTransitionBlur` | 페이지 전환 시 콘텐츠 블러 오버레이 | - |
| `PageSkeleton` | 동적 스켈레톤 UI 렌더러 | components, options |

---

### Layout Components (5개)

페이지 구조를 정의하는 레이아웃 컴포넌트입니다.

| 컴포넌트 | 설명 | 주요 Props |
|----------|------|-----------|
| `Container` | 레이아웃 컨테이너 | maxWidth |
| `Flex` | Flexbox 레이아웃 | direction, gap |
| `Grid` | Grid 레이아웃 | cols, responsive, gap |
| `SectionLayout` | 섹션 레이아웃 (제목, 부제목, 패딩) | title, subtitle, padding, background |
| `ThreeColumnLayout` | 3단 레이아웃 (좌/중/우) | leftWidth, centerWidth, rightWidth, gap |

**Grid 반응형 열 수**: `Grid` 의 `responsive`(`{ sm, md, lg, xl, 2xl }` 구간별 열 수)는 Tailwind 반응형 접두 클래스(`md:grid-cols-3`)를 내지 않습니다. 엔진 폭(`G7Core.useResponsive().width`, 레이아웃 편집기 미리보기에서는 기기 폭)으로 열 수를 골라 접두 없는 `grid-cols-N` 하나만 냅니다. 경계는 Tailwind 와 같고(sm 640px, md 768px, lg 1024px, xl 1280px, 2xl 1536px 이상), 폭 이상인 가장 넓은 구간 값을 씁니다. 값이 없는 구간은 아래 구간 값을 이어받고, 맞는 구간이 없으면 `cols` 를 씁니다. 예: `cols: 1, responsive: { md: 3 }` 은 767px 까지 1열, 768px 부터 3열입니다. 화면 뼈대(`PageSkeleton`)도 같은 판정으로 그립니다.

**부품 안의 폭 분기**: 이 템플릿의 부품은 자기 클래스에도 Tailwind 반응형 접두를 쓰지 않고 엔진 폭으로 접두 없는 클래스를 고릅니다. 판정은 `src/components/layout/viewportWidth.ts` 하나에 모았습니다 — `useViewportWidth()`(엔진 훅 폭, 훅이 없으면 창 폭), `pickByWidth(폭, 기본값, { sm, md, lg, xl, 2xl })`(Tailwind 와 같은 cascade), `containerPaddingClass(폭)`(본문 좌우 여백). 열 수는 `gridColumns.ts` 의 `resolveGridCols`·`gridColsClass` 를 씁니다. 고르는 클래스는 전체 이름으로 적어 CSS 스캔에 잡히게 합니다. 폭을 전혀 모를 때(엔진 훅도 창도 없을 때)는 엔진 기본 폭이자 검색 봇 렌더 폭인 1024px 로 고릅니다(`UNKNOWN_VIEWPORT_WIDTH`, `Grid`·`PageSkeleton` 도 같은 값). 브라우저에서는 엔진이 첫 렌더부터 창 폭을 주므로 깜박임이 없습니다.

| 부품 | 폭별 클래스 |
| --- | --- |
| `Header`·`Footer` 본문 칸, `PageSkeleton` 헤더·푸터 뼈대 | 640px 미만 `px-4`, 640px 이상 `px-6`, 1024px 이상 `px-8` |
| `Header` 회원 이름 | 640px 미만 `hidden`, 이상 `line-clamp-1` |
| `Pagination` 맨 앞·맨 끝 단추 | 640px 미만 `hidden`, 이상 `inline-block` |
| `FileUploader` 썸네일 격자 | 2열, 640px 이상 3열, 768px 이상 4열, 1024px 이상 5열 |
| `VisitorCounter` `row` 배치 | 768px 미만 2열(보일 칸이 1개면 1열), 이상 보이는 칸 수만큼 한 줄(최대 5열) |
| `PageSkeleton` 헤더 뼈대의 메뉴 자리 | 1024px 미만 `hidden`, 이상 `flex` |

회귀 테스트: `src/components/composite/__tests__/ResponsiveWidthClasses.test.tsx`(폭별 클래스, 접두 없음, 창 크기 변경, 편집기 미리보기 폭), `src/components/layout/__tests__/viewportWidth.test.ts`.

---

### 템플릿 설정 화면 부품

관리자 화면의 이 템플릿 설정 화면은 `src/settings/` 부품이 그린다. 본 부품 묶음과 따로 `dist/settings/*` 로 빌드해 `sirsoft-basic.TemplateSettingsScreen` 으로 등록하고, 매니페스트는 `components.settings.json` 이다(어느 관리자 템플릿에서나 뜨게 — `docs/extension/template-settings.md` §5).

| 부품 | 설명 |
| --- | --- |
| `TemplateSettingsScreen` | 머리·안내·섹션 탭·저장 결과·칸·저장 바·확인 창 |
| `TemplateSettingsFields` | 칸 종류별 입력. 첨부 칸은 이 템플릿 업로더를 관리자 첨부 API 로 쓴다 |
| `TemplateMenuField` | `menu` 칸 편집기 — 관리자 메뉴 관리와 같은 두 판: 끌어서 놓는 2단 트리(가로로 끌어 하위로·상위로) + 항목 편집 판(이름·주소·새 창·보이는 대상·사용). 트리 계산은 `templateMenuTree.ts` |
| `parts/*` | 토글·라디오·여러 언어 입력 — 설정 화면 전용 |

의미 클래스는 `templates/_bundled/sirsoft-basic/src/styles/settings-semantic.css` 에 있고 화면 뿌리 `.sirsoft-basic-settings` 안에서만 적용된다.

---

### sirsoft-admin_basic과의 차이

#### 공통 컴포넌트

두 템플릿 모두에 존재하는 컴포넌트:

| 타입 | 공통 컴포넌트 |
|------|-------------|
| Basic | A, Button, Checkbox, Div, Form, H1~H4, Icon, Img, Input, Label, Li, Nav, P, Select, Span, Table, Textarea, Ul |
| Composite | ConfirmDialog, FileUploader, HtmlContent, HtmlEditor, ImageGallery, Modal, Pagination, ProductCard, SearchBar, TabNavigation, ThemeToggle, Toast |
| Layout | Container, Flex, Grid, SectionLayout, ThreeColumnLayout |

#### sirsoft-basic 전용 컴포넌트

| 타입 | 전용 컴포넌트 | 설명 |
|------|-------------|------|
| Basic | `PasswordInput` | 비밀번호 입력 (보기/숨기기, 검증) |
| Basic | `Header`, `Footer`, `Hr` | HTML5 시맨틱 태그 |
| Composite | `Header`, `Footer` | 사이트 헤더/푸터 (composite) |
| Composite | `MobileNav` | 모바일 드로어 네비게이션 |
| Composite | `ProductImageViewer` | 상품 이미지 뷰어 |
| Composite | `QuantitySelector` | 수량 선택기 |
| Composite | `ProductRail` | 가로 상품 줄 |
| Composite | `ChipRows` | 분류 칩 두 줄 |
| Composite | `MobileBuyBar` | 좁은 화면 하단 구매바 |
| Composite | `BottomSheet` | 좁은 화면 바텀시트 |
| Composite | `Avatar`, `AvatarUploader` | 아바타 관련 |
| Composite | `VisitorCounter` | 방문자 카운터(홈 하단) |
| Composite | `UserInfo` | 사용자 정보 드롭다운 |
| Composite | `RichTextEditor` | 리치 텍스트 에디터 |
| Composite | `ExpandableContent` | 콘텐츠 접기/펼치기 |
| Composite | `PageTransitionBlur` | 전환 블러 효과 |
| Composite | `PageSkeleton` | 스켈레톤 UI |

#### sirsoft-admin_basic 전용 컴포넌트 (이 템플릿에 없음)

AdminSidebar, AdminHeader, AdminFooter, PageHeader, DataGrid, CodeEditor, DynamicFieldList, MultilingualInput, TagInput, Toggle, RadioGroup, FormField, SlotContainer, FilterGroup 등 관리자 전용 컴포넌트 39개+

> **정정**: `SlotContainer` 는 이 템플릿에도 있습니다(`src/components/composite/SlotContainer.tsx`).
> 나머지 항목은 이관 시점 그대로입니다.

---

### 관련 문서

- [sirsoft-basic 핸들러](handlers.md)
- [sirsoft-basic 레이아웃](layouts.md)
- [sirsoft-admin_basic 컴포넌트](../../sirsoft-admin_basic/docs/components.md)
- [컴포넌트 개발 규칙](../../../../docs/frontend/components.md)
- [컴포넌트 Props 레퍼런스](../../../../docs/frontend/component-props.md)
