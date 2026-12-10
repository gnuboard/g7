<p align="center"><a href="README.md">English</a> | 한국어</p>

# 그누보드7

**개발자와 에이전트를 위한 클린 오픈소스 CMS**
엔터프라이즈급 기반을, 최소한의 토큰으로

<p align="center">
  <a href="#"><img src="https://img.shields.io/badge/version-7.2.2-blue" alt="Version"></a>
  <a href="#"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP"></a>
  <a href="#"><img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white" alt="Laravel"></a>
  <a href="#"><img src="https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black" alt="React"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-green" alt="License"></a>
  <a href="#"><img src="https://img.shields.io/badge/status-Stable-brightgreen" alt="Status"></a>
</p>

<p align="center">
  <a href="https://g7.gnuboard.com"><strong>데모 사이트</strong></a> ·
  <a href="https://g7.gnuboard.com/admin"><strong>관리자 데모</strong></a>
</p>

---

[소개](#그누보드7-소개) · [주요 기능](#주요-기능) · [기술 스택](#기술-스택) · [아키텍처](#아키텍처) · [빠른 시작](#빠른-시작) · [기본 제공 확장](#기본-제공-확장) · [비즈니스 모델](#비즈니스-모델) · [기존 사용자](#기존-그누보드-사용자) · [문서](#문서) · [기여하기](#기여하기) · [만든 사람들](#만든-사람들) · [커뮤니티](#커뮤니티) · [변경 기록](#변경-기록) · [라이선스](#라이선스)

---

## 그누보드7 소개

**그누보드7 (Gnuboard7)** 은 누구나 AI 에이전트와 함께 자신의 웹 플랫폼을 빠르게 만들 수 있도록 설계된 오픈소스 CMS입니다.

선언형 레이아웃, 코어를 건드리지 않는 확장 구조, 저장소에 내장된 에이전트 개발 규칙 덕분에 에이전트는 필요한 부분만 읽고 씁니다. 그만큼 **적은 토큰으로** 커뮤니티·쇼핑몰 서비스를 만들 수 있고, 권한·다국어·본인인증·결제 같은 엔터프라이즈급 기반은 처음부터 갖춰져 있습니다. 23년간 대한민국 웹을 지탱해 온 그누보드의 차세대 플랫폼으로, Laravel과 React 위에 새로 만들었습니다.

- **선언형 레이아웃 엔진**: React를 몰라도 HTML 유사 마크업(`.g7.html`)만으로 React 기반 UI를 선언적으로 정의. 설치 시 서버가 이를 런타임 JSON 계약으로 컴파일한다. 모듈/플러그인이 프론트엔드 빌드 없이 UI를 동적으로 주입/확장. 고도화된 UI가 필요한 경우 커스텀 React 컴포넌트를 개발하여 등록 가능
- **하나의 플랫폼, 다양한 비즈니스**: 커뮤니티, 쇼핑몰 — 비즈니스 모델에 맞게 확장
- **정교한 권한 관리**: 역할(Role) + 권한(Permission) + 스코프(Scope) 3단계 접근 제어로, 서비스 규모가 커져도 통제력 유지
- **글로벌 레디**: 다국어(i18n) 네이티브 지원, 로케일 기반 UI, 다중 통화 대응
- **확장 시스템**: 모듈 + 플러그인 + 템플릿 3중 구조로 코어 수정 없이 기능 확장

---

## 주요 기능

현대적인 웹 플랫폼에 필요한 핵심 기능을 갖추었습니다.

| 영역 | 설명 |
|------|------|
| **모듈 아키텍처** | 모듈 + 플러그인 + 템플릿 3중 확장 구조. 코어 수정 없이 독립적 모듈(게시판, 커머스 등) 개발이 가능합니다. Hook 기반 기능 주입으로 Service-Repository 패턴의 명확한 계층 분리를 유지합니다 |
| **언어팩 시스템** | 새 언어를 코어 수정 없이 ZIP 또는 GitHub URL 로 설치할 수 있습니다. 일본어 등 공식 번들 언어팩을 즉시 사용할 수 있고, 운영자가 직접 수정한 라벨은 언어팩이 덮어쓰지 않도록 sub-key 단위로 보존합니다. 모듈/플러그인/템플릿 단위로 별도 적용 가능 |
| **현지화** | 백엔드부터 프론트엔드까지 일관된 다국어 개발 환경을 제공합니다. 활성 언어팩이 알림 채널 라벨, Provider/Registry 페이로드, 환경설정 카탈로그(결제수단·통화·배송 가능 국가)까지 자동 보강되며, 모듈/플러그인이 자기 도메인 라벨을 자기 영역에서 자기설명하도록 활동 로그·메시지 영역도 분리되어 있습니다 |
| **해외 결제** | 로컬 비즈니스를 넘어 글로벌 커머스로 도약하기 위한 기반을 제공합니다. 결제 연동은 동일한 Extension Point 패턴으로 붙일 수 있으며, 해외 결제 수단은 별도 플러그인으로 제공됩니다 |
| **권한 제어** | 역할별 메뉴와 기능, 데이터 범위까지 제어할 수 있습니다. 역할(Role) + 권한(Permission) + 스코프(Scope) 3단계 접근 제어로 조직 구조에 맞는 유연한 접근 관리를 제공합니다 |
| **본인인증 (IDV)** | 회원가입·비밀번호 재설정·민감 작업 등 모든 본인인증 시점을 라우트/훅 단위 선언형 정책으로 통합 관리합니다. 코어가 메일 프로바이더를 기본 내장하고, 외부 KCP·이니시스·SMS·PortOne·Stripe Identity 등은 동일한 Provider 계약으로 붙일 수 있는 확장점을 제공합니다. 서버가 HTTP 428 응답을 반환하면 프론트엔드 인터셉터가 자동으로 인증 모달을 띄우고 인증 성공 시 원 요청을 재실행합니다 |
| **소셜·회사 계정 로그인** | 카카오·네이버·구글 등 소셜 로그인과 회사 계정 로그인(SAML·OIDC·LDAP)이 비밀번호 로그인과 같은 보안 관문(계정 잠금·2단계 인증·휴면 해제)을 거칩니다. 비밀번호 없이 외부 로그인만 쓰는 회원도 지원합니다 |
| **보안** | 입력값 자동 검증과 토큰 기반 인증, 다층 방어 구조(CSRF/XSS/SQL Injection), 로그인 시도 제한·계정 잠금(HTTP 423), 설치 후 인스톨러 자동 차단(HTTP 410)을 기본으로 갖춥니다. 2단계 인증(인증 앱 OTP 포함), 비밀번호 정책, 관리자 IP 접근 제한, 콘텐츠 보안 정책(CSP)을 켤 수 있고, 확장·코어 패키지는 서명을 확인한 뒤 설치합니다 |
| **유연한 화면 구성** | 화면 구조를 정의하면 즉시 반영할 수 있습니다. 프론트엔드 인프라 없이 마크업 소스(.g7.html)만으로 웹앱 수준의 동적 화면 구현이 가능합니다 |
| **레이아웃 편집기** | 위지윅 기반 레이아웃 편집 기능으로 화면 블록을 직접 배치하고 수정 결과를 바로 확인할 수 있습니다 |
| **검증된 기반** | Laravel + React 기반을 제공합니다. 글로벌 기업이 채택한 기술 스택으로 높은 확장성과 유연한 UI 구현이 가능합니다 |
| **공통 캐시 시스템** | `CacheInterface` 와 코어/모듈/플러그인 3종 드라이버로 키 접두사(`g7:core:`, `g7:module.{id}:`, `g7:plugin.{id}:`) 를 자동 격리합니다. 태그 기반 자동 무효화와 `g7_core_settings('cache.*_ttl')` 중앙 관리로 하드코딩 없이 운영할 수 있습니다 |
| **알림 시스템** | 알림 정의(Definition) × 템플릿(Template) × 수신자(Recipients) 3계층 구조로 메일/DB/실시간 브로드캐스트(Reverb) 다채널 독립 발송을 지원하고, 플러그인으로 문자·카카오 알림톡을 더할 수 있습니다. 작성자·역할·특정 사용자·권한 보유자 단위 타겟팅과 훅 기반 발송으로 모듈이 자체 알림을 자유롭게 등록할 수 있습니다 |
| **SEO** | `jaybizzle/crawler-detect` 기반으로 약 1,000종 봇(검색엔진·SNS unfurl·AI 검색)을 자동 감지하여 봇 요청에는 정적 HTML 을, 일반 사용자에게는 SPA 를 응답합니다. OG/Twitter 카드 메타와 모듈이 선언한 도메인 스키마(Article/Product/Offer/AggregateRating), Sitemap 자동·수동 생성, Generator 메타 태그까지 표준 SEO 표면을 코어에서 제공합니다 |
| **활동 로그** | 관리자·사용자 활동 이력을 자동으로 기록하고 조회할 수 있습니다. Monolog 기반 구조로 확장이 용이하며, 액션 라벨이 모듈/플러그인 자체 다국어 파일에서 우선 해석되어 도메인별 자기설명이 가능합니다 |
| **검색** | Laravel Scout 기반 전문 검색을 지원합니다. 상품, 게시글 등 주요 콘텐츠를 대상으로 검색 기능을 제공합니다 |
| **방문자 통계** | 외부 분석 도구 없이 방문·페이지뷰·유입 경로·기기·지역·검색어를 사이트 안에서 모으고, 관리자 화면과 주간·월간 보고서 메일로 봅니다. 수집 수준은 IP 저장·동의 연동·익명 중에서 고릅니다 |
| **개인정보 보호** | 보유기간이 지난 개인정보 파기·익명화와 휴면 계정 처리(사전 안내 → 휴면 → 자동 탈퇴)를 자동으로 돌립니다. 켜기 전에 대상 건수와 명단을 확인할 수 있습니다 |
| **쉬운 설치·업데이트** | 공유 호스팅·FTP 전용·서버 명령(SSH)이 없는 호스팅에도 설치할 수 있고, 코어 업데이트는 관리자 화면의 버튼으로 진행합니다. 업데이트가 운영자가 고친 화면을 지키며, 실패하면 백업본으로 자동으로 되돌립니다 |

---

## 기술 스택

| 구분 | 기술 |
|------|------|
| **백엔드** | PHP 8.2+, Laravel 12.x, MySQL 8.0+ / MariaDB 10.3+, Redis 6.0+ |
| **프론트엔드** | React 19, Vite, Tailwind CSS 4 (다크 모드 지원) |
| **인증** | Laravel Sanctum (Bearer 토큰) |
| **테스트** | PHPUnit 11.x, Vitest |
| **코드 품질** | Laravel Pint (PSR-12) |

---

## 아키텍처

```
Gnuboard7
├── Core (Laravel 12)
│   ├── Controller → FormRequest → Service → Repository → Model
│   ├── Hook System (Action / Filter)
│   ├── Permission (Role → Permission → Scope)
│   ├── Identity Verification (Policy × Purpose × Provider × Message)
│   ├── Language Pack (가상 보호 행 + ZIP/GitHub 설치 + sub-key 보존)
│   ├── Notification (Definition × Template × Recipients)
│   ├── Schedule & Queue (DB 기반 예약 작업 · 큐 관리 · 웹 크론)
│   ├── Package Signing (SHA-256 + Ed25519 · 신뢰 키)
│   └── SEO (Bot Detection → Static HTML → Cache → Sitemap)
│
├── Extensions
│   ├── Modules    — 게시판, 쇼핑몰, 페이지 ...
│   ├── Plugins    — 결제, 인증, 마케팅 ...
│   ├── Templates  — 관리자 UI, 사용자 UI
│   └── LanguagePacks — 일본어 등 공식/외부 언어팩
│
└── Template Engine
    ├── JSON Layout → React Components
    └── Dynamic Rendering + Data Binding
```

### 템플릿 엔진 동작 흐름

그누보드7의 템플릿 엔진은 **`.g7.html` 마크업으로 UI 구조를 선언**하면, 설치 시 서버가 이를 JSON(런타임 계약)으로 컴파일하고 엔진이 그 JSON 을 해석하여 React 컴포넌트로 렌더링합니다.

#### 제공 기능

- 마크업 소스(.g7.html)만으로 React 기반 UI 구성 — React 전문 지식 없이도 화면 개발 가능
- 모듈/플러그인이 프론트엔드 빌드 없이 UI를 동적으로 주입/확장
- 고도화된 UI가 필요한 경우 커스텀 React 컴포넌트를 개발하여 등록 가능
- 뒤로 가기 때의 스크롤 위치 복원, 저장하지 않은 변경이 있는 화면을 떠날 때의 확인(`leave_guard`), 링크처럼 새 탭으로 열 수 있는 이동을 선언만으로 제공
- UI가 코드가 아닌 데이터(JSON)로 정의되는 구조를 활용한 **위지윅 레이아웃 편집기** — 비개발자도 화면 블록을 직접 배치·편집하고 결과를 바로 확인할 수 있습니다

```mermaid
flowchart TB
    subgraph Backend ["🔧 Backend — Laravel"]
        A["📄 레이아웃 소스 .g7.html<br/>→ 설치 시 JSON 컴파일"] --> B["⚙️ LayoutService"]
        B --> |"상속 해석<br/>extends / partial"| B
        M["📦 모듈 레이아웃"] -.-> |"layout_extensions<br/>extension_point 주입"| B
        P["🔌 플러그인 레이아웃"] -.-> |"layout_extensions<br/>extension_point 주입"| B
        B --> C["🔒 권한 필터링<br/>사용자별 컴포넌트 제거"]
        C --> D["📨 병합된 JSON 응답<br/>캐싱 · 1시간 TTL"]
    end

    subgraph Frontend ["⚛️ Frontend — React"]
        D --> E["📥 LayoutLoader<br/>레이아웃 JSON 수신"]
        E --> F["💾 상태 초기화<br/>_global · _local · _computed"]
        E --> G["🌐 데이터 소스 로딩<br/>API 병렬 호출"]
        F & G --> H["🎨 DynamicRenderer"]

        H --> I{"❓ 조건 평가<br/>if 표현식"}
        I --> |"✅ true"| J["🗂️ ComponentRegistry<br/>name → React 컴포넌트"]
        I --> |"❌ false"| K["⏭️ 렌더링 스킵"]

        J --> L["🔗 데이터 바인딩<br/>표현식 → 실제 값"]
        L --> N["🖱️ 이벤트 바인딩<br/>onClick → ActionDispatcher"]
        N --> O["✨ React 렌더링"]
    end

    subgraph Actions ["👆 사용자 인터랙션"]
        O --> |"클릭 · 입력"| Q["🎯 ActionDispatcher"]
        Q --> R["🧭 navigate — 페이지 이동"]
        Q --> S["📡 apiCall — API 호출"]
        Q --> T["🔄 setState — 상태 변경"]
        Q --> U["📋 openModal — 모달 열기"]
        S --> |"onSuccess · onError"| Q
        T --> |"상태 변경 → 리렌더링"| H
    end

    style Backend fill:#dbeafe,stroke:#2563eb,stroke-width:2px,color:#1e3a5f
    style Frontend fill:#d1fae5,stroke:#059669,stroke-width:2px,color:#064e3b
    style Actions fill:#fce7f3,stroke:#db2777,stroke-width:2px,color:#831843

    style A fill:#2563eb,stroke:#1d4ed8,color:#fff
    style B fill:#2563eb,stroke:#1d4ed8,color:#fff
    style M fill:#7c3aed,stroke:#6d28d9,color:#fff
    style P fill:#7c3aed,stroke:#6d28d9,color:#fff
    style C fill:#dc2626,stroke:#b91c1c,color:#fff
    style D fill:#059669,stroke:#047857,color:#fff

    style E fill:#059669,stroke:#047857,color:#fff
    style F fill:#0891b2,stroke:#0e7490,color:#fff
    style G fill:#0891b2,stroke:#0e7490,color:#fff
    style H fill:#d97706,stroke:#b45309,color:#fff
    style I fill:#d97706,stroke:#b45309,color:#fff
    style J fill:#2563eb,stroke:#1d4ed8,color:#fff
    style K fill:#6b7280,stroke:#4b5563,color:#fff
    style L fill:#7c3aed,stroke:#6d28d9,color:#fff
    style N fill:#7c3aed,stroke:#6d28d9,color:#fff
    style O fill:#059669,stroke:#047857,color:#fff

    style Q fill:#e11d48,stroke:#be123c,color:#fff
    style R fill:#be185d,stroke:#9d174d,color:#fff
    style S fill:#be185d,stroke:#9d174d,color:#fff
    style T fill:#be185d,stroke:#9d174d,color:#fff
    style U fill:#be185d,stroke:#9d174d,color:#fff

    linkStyle default stroke:#374151,stroke-width:2px
```

**레이아웃 예시** — 마크업은 아래와 같은 `.g7.html` 마크업으로 하고, 설치 시 서버가 그 아래 JSON(런타임 계약)으로 컴파일해 실제 React UI 로 렌더링합니다:

```html
<layout name="product_list" version="1.0.0">
  <data-source id="products" endpoint="/api/modules/sirsoft-ecommerce/products" method="GET"/>
  <div>
    <h1>$t:product_list</h1>
    <div data-each="item in {{products?.data?.data}}">
      <span>{{item.name}}</span>
    </div>
    <button data-if="{{products?.data?.abilities?.can_create}}">
      <on type="click">
        <navigate path="/products/create"/>
      </on>
      $t:add
    </button>
  </div>
</layout>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "version": "1.0.0",
  "layout_name": "product_list",
  "data_sources": [
    {
      "id": "products",
      "endpoint": "/api/modules/sirsoft-ecommerce/products",
      "method": "GET"
    }
  ],
  "components": [
    {
      "type": "basic",
      "name": "Div",
      "children": [
        {
          "type": "basic",
          "name": "H1",
          "text": "$t:product_list"
        },
        {
          "type": "basic",
          "name": "Div",
          "iteration": {
            "source": "{{products?.data?.data}}",
            "item_var": "item"
          },
          "children": [
            {
              "type": "basic",
              "name": "Span",
              "text": "{{item.name}}"
            }
          ]
        },
        {
          "type": "basic",
          "name": "Button",
          "if": "{{products?.data?.abilities?.can_create}}",
          "actions": [
            {
              "type": "click",
              "handler": "navigate",
              "params": {
                "path": "/products/create"
              }
            }
          ],
          "text": "$t:add"
        }
      ]
    }
  ]
}
```

모듈/플러그인을 활성화하면 해당 UI와 컴포넌트가 자동으로 주입됩니다.
개발자는 마크업 작성만으로 UI를 추가하거나 변경할 수 있어 별도의 프론트엔드 빌드가 필요 없으며, 권한(abilities)에 따라 UI 요소가 자동으로 표시/숨김 처리됩니다.

### 핵심 시스템

플랫폼을 떠받치는 아래 시스템들이 유기적으로 동작합니다.

#### 1. 확장 시스템 — 3원칙

1. **코어 수정 최소화** — 모든 비즈니스 로직은 모듈/플러그인으로 구현
2. **동적 로딩** — `composer.json` 하드코딩 없이 디렉토리 스캔으로 자동 발견
3. **Hook 기반 확장** — 서비스 계층에서 Action/Filter 훅으로 기능 주입

#### 2. 훅 시스템 (Action / Filter)

Laravel 이벤트와 별개로 동작하는 가벼운 훅 시스템입니다. Action 은 부수 작업(로깅, 알림), Filter 는 값 변형 (기본값 주입, 권한 확장)에 사용됩니다.

```php
// Service 계층에서 훅 발행
HookManager::doAction('core.user.after_create', $user, $data);
$data = HookManager::applyFilters('core.user.filter_create_data', $data);

// 모듈 Listener 가 훅 구독 (자동 발견)
public static function getSubscribedHooks(): array
{
    return [
        'core.user.after_create' => ['method' => 'onUserCreated', 'priority' => 20],
    ];
}
```

모듈/플러그인은 `Listeners/` 디렉토리에 클래스만 두면 `HookListenerRegistrar` 가 자동으로 구독합니다. 큐 직렬화를 통한 비동기 실행도 지원하며, 워커에서도 `Auth::user()`, `request()->ip()`, `App::getLocale()` 같은 컨텍스트가 자동 복원됩니다.

#### 3. 공통 캐시 시스템

`CacheInterface` 를 기반으로 **코어 · 모듈 · 플러그인** 이 키 충돌 없이 각자의 캐시를 관리합니다.

| 드라이버 | 접두사 | 용도 |
| --- | --- | --- |
| `CoreCacheDriver` | `g7:core:{key}` | 코어 서비스 (레이아웃, SEO, 알림, 설정 등) |
| `ModuleCacheDriver` | `g7:module.{identifier}:{key}` | 모듈별 격리 캐시 (게시판 상품 리스트, 쿨다운 등) |
| `PluginCacheDriver` | `g7:plugin.{identifier}:{key}` | 플러그인별 격리 캐시 |

```php
// 모듈 서비스는 BaseModuleServiceProvider::$cacheServices 배열에 등록하면
// 생성자 타입힌트만으로 자동 주입됨 (Storage 패턴과 동일)
public function __construct(
    private BoardRepositoryInterface $repository,
    private CacheInterface $cache, // ← g7:module.sirsoft-board: 접두사 자동 적용
) {}
```

- **TTL 중앙 관리** — 모든 캐시 TTL 은 `g7_core_settings('cache.*_ttl')` 를 추종합니다. 하드코딩 금지
- **자동 무효화** — `CacheInvalidatable` 트레이트를 모델에 적용하면 `saved` / `deleted` 시점에 태그 기반으로 관련 캐시 자동 삭제
- **라이프사이클 연동** — 모듈 비활성화/삭제 시 `ModuleManager` 가 해당 모듈의 격리 캐시를 일괄 flush
- **프론트엔드 캐시 버스팅** — `ext.cache_version` 증가가 응답의 `config.json` 을 통해 전파되어 `?v=` 쿼리 파라미터 기반으로 브라우저 캐시까지 무효화

#### 4. 알림 시스템

**Definition × Template × Recipients** 3계층 모델로 멀티 채널 알림을 관리합니다.

```text
┌─────────────────────┐      ┌───────────────────────┐      ┌─────────────────────┐
│ NotificationDefini- │ 1..N │ NotificationTemplate  │      │ Recipients (JSON)   │
│ tion                ├──────┤ (채널별 독립)         ├──────┤ - trigger_user      │
│ type=order.created  │      │ channel=mail|db|...   │      │ - related_user      │
│ variables=[...]     │      │ subject, body,        │      │ - role              │
│                     │      │ click_url             │      │ - specific_users    │
└─────────────────────┘      └───────────────────────┘      └─────────────────────┘
```

- **Definition** — 알림 종류(`type`), 지원 채널, 변수 메타데이터 정의
- **Template** — 채널(`mail` / `database` / `broadcast`, 플러그인이 더한 문자·알림톡 등)마다 독립된 제목·본문·클릭 URL. 관리자가 다국어로 커스터마이징 가능. 확장이 템플릿을 준비하지 않은 채널을 켜면 꺼진 빈 템플릿이 만들어지고, 받는 사람과 본문을 채운 뒤에 켤 수 있습니다
- **Recipients** — 템플릿별로 수신자 규칙을 JSON 으로 정의. 템플릿 단위 독립이므로 "메일은 주문자에게, DB 알림은 역할 보유자에게" 같은 분기 구성 가능

```php
// 모듈 Service 에서 훅 발행만 하면 발송 파이프라인이 자동 실행
HookManager::doAction('sirsoft-ecommerce.order.after_confirm', $order);

// ↓ NotificationHookListener → NotificationDispatcher:
// 1. order.confirmed 정의 조회
// 2. 활성 템플릿 순회 (mail/database)
// 3. 템플릿의 recipients JSON 해석 → 수신자 Collection
// 4. 각 수신자에게 channel 별 발송 (GenericNotification)
// 5. notification_logs 에 발송 이력 기록
```

- 코어 기본 알림: 회원(`welcome`, `reset_password`, `password_changed`, 비밀번호 만료 안내·만료, 휴면 사전 안내·전환·탈퇴 예고), 운영(사이트맵 생성 완료·실패, 예약 작업 실패, 방문자 통계 주간·월간 보고서와 보관·한도 경고), 본인인증 메시지(목적별). 정본은 `config/core.php` 의 `notification_definitions`
- 이커머스 모듈 알림: 주문·문의 축 7종(`order_confirmed`, `order_shipped`, `order_completed`, `order_cancelled`, `new_order_admin`, `inquiry_received`, `inquiry_replied`) + 클레임(교환·반품·환불) 상태별 알림 + 마일리지 소멸 예정 알림. 정본은 `module.php::getNotificationDefinitions()`, 클레임 알림의 목록과 훅 이름은 `ClaimStatusNotificationListener::notifiableStatuses()` — 유형 × 고객 가시 상태의 곱이라 여기에 옮겨 적으면 곧 낡음
- 실시간 브로드캐스트는 Laravel Reverb (WebSocket) 기반. Reverb 미구성 환경에서는 graceful skip 으로 오류 없이 동작
- `GenericNotification` 단일 클래스가 모든 알림을 처리 — 신규 알림 타입 추가 시 개별 Notification 클래스 작성 불필요

#### 5. 언어팩 시스템

새 언어를 코어 수정 없이 추가할 수 있는 운영 도구로, 모듈/플러그인/템플릿 관리와 동일한 라이프사이클(설치 → 활성화 → 업데이트 → 제거 + 자동 백업/롤백) 을 제공합니다.

| 영역 | 동작 |
| --- | --- |
| 설치 경로 | ZIP 업로드 / GitHub URL / `lang-packs/_bundled` 번들 디렉토리 (코어 업데이트 시 일괄 동기화) |
| 적용 범위 | 코어, 모듈, 플러그인, 템플릿 별도 적용 — 모듈 언어팩은 해당 코어 언어팩이 활성일 때만 활성화 |
| 사용자 수정 보존 | 다국어 JSON 컬럼은 sub-key 단위 (`name.ko` / `name.ja`) 로 user override 기록 — 한 언어 라벨만 수정해도 그 언어만 보존, 신규 언어는 자동 동기화 |
| 활성화 시점 | 활성/비활성 시 영향받는 모듈/플러그인의 entity 시더가 자동 재실행 → 메뉴·권한·역할·매니페스트·알림 라벨 즉시 DB 반영 |
| 가상 보호 행 | 코어/번들 확장에 내장된 한국어/영어는 별도 설치 없이 항상 활성/보호 상태로 노출 (수정/제거 차단) |
| 보안 | 언어 번역 외의 PHP 실행 코드 포함 시 설치 차단 |

공식 일본어(ja) 번들 24종(코어 + 주요 모듈/플러그인/템플릿) 이 즉시 사용 가능하며, 인스톨러 4단계에서 모듈/플러그인/템플릿 선택과 종속된 언어팩 카드가 자동 연동되어 함께 설치할 수 있습니다.

> 상세: [docs/extension/language-packs.md](docs/extension/language-packs.md)

#### 6. 본인인증 (Identity Verification)

회원가입·비밀번호 재설정·민감 작업·결제 직전 등 모든 본인인증 시점을 라우트/훅 단위 선언형 정책으로 통합 관리합니다.

```text
┌────────────────────┐    ┌─────────────────────┐    ┌──────────────────────┐
│ Policy             │    │ Purpose             │    │ Provider             │
│ (강제 시점·실패 모드│    │ (인증 목적·허용 채널│    │ (메일·KCP·이니시스   │
│  ·단계·conditions) │ ◀▶ │  ·source 추적)      │ ◀▶ │  ·SMS·외부 IDV ...)  │
└────────────────────┘    └─────────────────────┘    └──────────────────────┘
            │                                                  │
            └──────────▶ 알림 정의 (정책×목적 매핑) ◀──────────┘
                                    │
                              GenericNotification
```

- **정책 SSoT** — 정책 enable 토글이 라우트 코드 수정 없이 즉시 적용. 모든 API 라우트가 정책 DB 와 자동 매칭
- **428 인터셉터** — 서버가 HTTP 428 응답을 반환하면 프론트엔드가 자동으로 인증 모달을 띄우고 인증 성공 시 원 요청을 자동 재실행
- **선언형 등록** — 모듈/플러그인은 `module.php::getIdentityPolicies()` / `getIdentityPurposes()` 와 인증 메시지용 알림 정의(`category => 'identity'`)만 선언하면 활성화/업데이트 시 자동 등록되며 운영자 편집값 보존
- **메시지 템플릿** — 인증 메일은 알림 정의로, 환경설정 > 알림 설정에서 (목적/정책)별 다국어 제목/본문을 관리. 정책 → 목적 → 기본 순서로 fallback 하며 알림 채널 켜짐/꺼짐을 따름
- **외부 Provider 슬롯** — 플러그인이 KCP·PortOne·토스인증·Stripe Identity 등을 G7 표준 Extension Point 패턴으로 자기 SDK UI 를 주입 가능
- **이력 관리** — 관리자 화면에서 인증 수단 탭, 통합 검색, 상태/목적/채널/IP 멀티 필터, 보관주기(180일) 일괄 파기 제공

> 상세: [docs/backend/identity-policies.md](docs/backend/identity-policies.md), [docs/backend/identity-providers.md](docs/backend/identity-providers.md), [docs/backend/identity-messages.md](docs/backend/identity-messages.md)

#### 7. 개인정보 보유기간 처리

보유기간이 지난 개인정보를 도메인별로 파기·익명화합니다. 코어는 수집·매일 새벽 배치·대상 건수·대상 명단·권한 검사라는 공통 절차를 맡고, 각 도메인 소유자(코어 회원, 이커머스 모듈, 게시판 모듈 …)는 무엇이 대상이고 어떻게 지우는지만 구현합니다.

- **핸들러 계약** — 모듈·플러그인이 `PrivacyRetentionHandlerInterface` 를 구현해 `core.privacy.retention_handlers` 필터로 등록하면, 매일 새벽 `privacy:process-retention` 배치·대상 건수·대상 명단 API 가 코어 수정 없이 그 도메인을 함께 다룹니다
- **기본 꺼짐** — 모든 핸들러가 자기 설정을 `false` 폴백으로 읽고, 배치는 되돌릴 수 없는 처리 직전에 토글을 다시 확인합니다
- **켜기 전에 확인** — 각 설정 화면이 기능이 꺼져 있어도 처리될 건수를 보여 주고, 「대상 보기」가 배치가 처리할 바로 그 명단을 무한 스크롤 목록으로 엽니다(설정 읽기 + 도메인 읽기 권한 필요)
- **같은 모집단** — 건수·명단·배치가 하나의 조건식을 공유하므로 화면의 숫자가 실제로 처리되는 양입니다
- **휴면 계정** — 코어 전용 생명주기(사전 안내 → 휴면 전환 → 탈퇴 예고 → 자동 탈퇴)이며 같은 건수·명단 화면을 갖습니다

> 상세: [docs/backend/privacy-retention.md](docs/backend/privacy-retention.md), [docs/backend/api/privacy.md](docs/backend/api/privacy.md)

---

## 빠른 시작

### 시스템 요구사항

- PHP 8.2+ (필수 확장 16개 포함 — `ctype`, `curl`, `dom`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip` 등. `gd`/`imagick`, `intl`, `redis`, `bcmath` 등은 해당 기능을 쓸 때만 필요하며 전체 목록은 [docs/requirements.md](docs/requirements.md) 참조. 모듈·플러그인은 자기 `composer.json` 의 `require`/`suggest` `ext-*` 로 추가 PHP 확장을 선언하며, 설치할 때 검사하고 관리자 화면에 표시한다)
- MySQL 8.0+ 또는 MariaDB 10.3+ (utf8mb4)
- Composer 2.x
- Node.js 20+ (프론트엔드 에셋을 직접 빌드할 때만 필요)
- 웹 서버(Apache·Nginx·Caddy·IIS) — 문서 루트를 `public/` 으로 지정하는 배치가 표준이며, 문서 루트를 바꿀 수 없는 호스팅·하위 주소 설치·FTP 만 쓸 수 있는 호스팅도 지원합니다([INSTALL.md](INSTALL.md) 방법 6~8)
- PHP `sodium` 확장(권장 — 확장·코어 패키지 서명 검증. 없으면 서명 없는 패키지와 같이 다룹니다)
- Redis 6.0+ (선택 — 프로덕션의 캐시·큐에 권장)

### 설치

```bash
# 1. 프로젝트 클론
git clone https://github.com/gnuboard/g7.git
cd g7

# 2. 환경 설정 파일 복사
cp .env.example .env

# 3. 웹 서버의 문서 루트를 public/ 디렉토리로 지정한 뒤
#    브라우저에서 /install 접속 → 설치 마법사 진행
```

> Composer 의존성은 설치 마법사가 운영용 구성(`--no-dev`)으로 자동 설치합니다. 직접 설치하려면 `composer install --no-dev --optimize-autoloader` 를 사용하세요. 운영 사이트에서 옵션 없는 `composer install` 은 개발용 패키지까지 받으므로 쓰지 않습니다.

설치 마법사는 애플리케이션 키 생성, 데이터베이스 연결, 마이그레이션 실행을 처리하고 설치할 모듈·플러그인·템플릿·언어팩을 고르게 합니다. 설치가 끝나면 설치 경로는 자동으로 막힙니다(HTTP 410).

브라우저 없이 서버 터미널에서도 같은 설치를 진행할 수 있습니다(대화형, 또는 옵션·환경변수만으로 끝나는 비대화형).

```bash
php g7-install                       # 대화형
php g7-install --no-interaction ...  # 자동화 — INSTALL.md 「방법 5」
```

서버 명령(SSH)을 쓸 수 없는 호스팅은 배포 ZIP 과 `g7-setup.php` 를 FTP 로 올려 브라우저에서 설치하고, 이후 업데이트도 관리자 화면에서 진행합니다.

> 상세 설치 가이드는 [INSTALL.md](INSTALL.md), 이미 운영 중인 사이트의 업데이트는 [INSTALL.md 「업그레이드」](INSTALL.md#업그레이드)와 [7.1.x → 7.2.0 업그레이드 안내](docs/upgrade/7.1.x-to-7.2.0.md)를 참조하세요.

---

## 기본 제공 확장

### 모듈

| 모듈 | 설명 |
|------|------|
| **sirsoft-board** | 게시판 — 다중 게시판, 댓글, 파일 첨부 |
| **sirsoft-ecommerce** | 쇼핑몰 — 상품, 주문, 결제, 배송, 취소/반품/교환/환불, 쿠폰, 마일리지, 상품 문의 |
| **sirsoft-page** | 페이지 — 정적 콘텐츠 관리 |

### 플러그인

| 플러그인 | 설명 |
|---------|------|
| **sirsoft-pay_kginicis** | KG이니시스 결제 연동 |
| **sirsoft-pay_nicepayments** | 나이스페이먼츠 결제 연동 (통합결제창) |
| **sirsoft-pay_nhnkcp** | NHN KCP 결제 연동 (Standard Pay) |
| **sirsoft-tosspayments** | 토스페이먼츠 결제 연동 |
| **sirsoft-verification_kginicis** | KG이니시스 본인인증 |
| **sirsoft-verification_nhnkcp** | NHN KCP 휴대폰 본인확인 |
| **sirsoft-totp** | 인증 앱 2단계 인증 (RFC 6238 TOTP) |
| **sirsoft-social_login** | 소셜 로그인 (카카오, 네이버, 구글, 페이스북, 일반 OIDC) |
| **sirsoft-sso** | 기업용 SSO (SAML 2.0, OpenID Connect, LDAP/Active Directory, SCIM 2.0 프로비저닝) |
| **sirsoft-daum_postcode** | 다음 우편번호 검색 |
| **sirsoft-marketing** | 마케팅 도구 |
| **sirsoft-koreaexim** | 수출입은행 환율 자동 갱신·갱신 이력 |
| **sirsoft-ckeditor5** | CKEditor 5 에디터 |
| **sirsoft-cdn_cloudfront** | 공개 이미지 썸네일·공개 자산의 Amazon CloudFront CDN 서빙과 캐시 무효화 |
| **sirsoft-gdpr** | 개인정보 보호(GDPR) |
| **sirsoft-popup** | 공지·프로모션 팝업 레이어 |
| **sirsoft-message_bizppurio** | 비즈뿌리오 메시지 발송 (문자·카카오 알림톡) |
| **sirsoft-hero_section** | 히어로섹션(메인 배너) 관리·사용자 화면 슬라이더 |

### 템플릿

| 템플릿 | 설명 |
|--------|------|
| **sirsoft-admin_basic** | 관리자 기본 템플릿 |
| **sirsoft-basic** | 사용자 기본 템플릿 |

### 번들 언어팩

설치 시 함께 동반 설치할 수 있는 공식 언어팩입니다. 코어 + 주요 모듈/플러그인/템플릿이 일관된 번역으로 즉시 사용 가능합니다.

| 식별자 | 설명 |
| ------ | ---- |
| **g7-core-ja** | 코어 일본어 |
| **g7-module-sirsoft-board-ja** | 게시판 모듈 일본어 |
| **g7-module-sirsoft-ecommerce-ja** | 이커머스 모듈 일본어 |
| **g7-module-sirsoft-page-ja** | 페이지 모듈 일본어 |
| **g7-plugin-sirsoft-cdn_cloudfront-ja** | CloudFront CDN 플러그인 일본어 |
| **g7-plugin-sirsoft-ckeditor5-ja** | CKEditor5 플러그인 일본어 |
| **g7-plugin-sirsoft-daum_postcode-ja** | 다음 우편번호 플러그인 일본어 |
| **g7-plugin-sirsoft-gdpr-ja** | 개인정보 보호(GDPR) 플러그인 일본어 |
| **g7-plugin-sirsoft-hero_section-ja** | 히어로섹션 플러그인 일본어 |
| **g7-plugin-sirsoft-marketing-ja** | 마케팅 플러그인 일본어 |
| **g7-plugin-sirsoft-koreaexim-ja** | 수출입은행 환율 플러그인 일본어 |
| **g7-plugin-sirsoft-message_bizppurio-ja** | 비즈뿌리오 메시지 발송 플러그인 일본어 |
| **g7-plugin-sirsoft-pay_kginicis-ja** | KG이니시스 결제 플러그인 일본어 |
| **g7-plugin-sirsoft-pay_nicepayments-ja** | 나이스페이먼츠 결제 플러그인 일본어 |
| **g7-plugin-sirsoft-pay_nhnkcp-ja** | NHN KCP 결제 플러그인 일본어 |
| **g7-plugin-sirsoft-popup-ja** | 팝업 플러그인 일본어 |
| **g7-plugin-sirsoft-social_login-ja** | 소셜 로그인 플러그인 일본어 |
| **g7-plugin-sirsoft-sso-ja** | SSO 연동 플러그인 일본어 |
| **g7-plugin-sirsoft-tosspayments-ja** | 토스페이먼츠 플러그인 일본어 |
| **g7-plugin-sirsoft-totp-ja** | 인증 앱(TOTP) 2단계 인증 플러그인 일본어 |
| **g7-plugin-sirsoft-verification_kginicis-ja** | KG이니시스 본인인증 플러그인 일본어 |
| **g7-plugin-sirsoft-verification_nhnkcp-ja** | NHN KCP 휴대폰 본인확인 플러그인 일본어 |
| **g7-template-sirsoft-admin_basic-ja** | 관리자 기본 템플릿 일본어 |
| **g7-template-sirsoft-basic-ja** | 사용자 기본 템플릿 일본어 |

> 한국어/영어는 코어/번들 확장에 내장되어 있으며 설치 없이 항상 활성 상태로 동작합니다. 새 언어는 ZIP 또는 GitHub URL 로 자유롭게 추가할 수 있습니다.

### 학습용 샘플 확장

확장 시스템 학습을 위한 최소 구현 샘플입니다. 관리자 UI 에서 "숨김 포함" 토글로 노출되며 CLI 에서는 항상 보입니다.

| 식별자 | 종류 | 설명 |
| ------ | ---- | ---- |
| **gnuboard7-hello_module** | 모듈 | Memo CRUD + 훅 발행 시연 |
| **gnuboard7-hello_plugin** | 플러그인 | Action/Filter 훅 구독 시연 |
| **gnuboard7-hello_admin_template** | Admin 템플릿 | Basic 컴포넌트 최소 셋 |
| **gnuboard7-hello_user_template** | User 템플릿 | 홈 + Memo 리스트 연동 |

> 샘플 확장마다 일본어 언어팩(`g7-module-gnuboard7-hello_module-ja` 등 4종)도 번들되어 있습니다.

---

## 비즈니스 모델

그누보드7 하나로 다양한 비즈니스를 운영할 수 있습니다.

| 모델 | 설명 | 상태 |
|------|------|------|
| **커뮤니티** | 게시판, 댓글, 회원 관리 | 정식 |
| **커머스** | 상품 등록, 주문, 결제, 배송, 취소/반품/교환/환불 관리 | 정식 |

---

## 기존 그누보드 사용자

기존 그누보드5에서 그누보드7으로 전환할 수 있도록, 회원·게시글·상품 등 주요 데이터의 **마이그레이션 툴을 제공할 예정**입니다.

---

## 문서

| 문서 | 링크 |
|------|------|
| 설치 가이드 | [INSTALL.md](INSTALL.md) |
| 전체 문서 | [docs/README.md](docs/README.md) |
| 시스템 요구사항 | [docs/requirements.md](docs/requirements.md) |
| 업그레이드 안내 | [docs/upgrade/7.1.x-to-7.2.0.md](docs/upgrade/7.1.x-to-7.2.0.md) |
| 명령어 치트시트 | [docs/cheatsheet.md](docs/cheatsheet.md) |
| 개발자 화면(custom) | [docs/custom-development.md](docs/custom-development.md) |
| 백엔드 개발 | [docs/backend/README.md](docs/backend/README.md) |
| 프론트엔드 개발 | [docs/frontend/README.md](docs/frontend/README.md) |
| 데이터베이스 | [docs/database-guide.md](docs/database-guide.md) |
| 확장 시스템 | [docs/extension/README.md](docs/extension/README.md) |
| 모듈 개발 | [docs/extension/module-basics.md](docs/extension/module-basics.md) |
| 플러그인 개발 | [docs/extension/plugin-development.md](docs/extension/plugin-development.md) |
| 템플릿 개발 | [docs/extension/template-basics.md](docs/extension/template-basics.md) |
| 테스트 | [docs/testing-guide.md](docs/testing-guide.md) |
| API 레퍼런스 | [docs/backend/api/README.md](docs/backend/api/README.md) |
| API 문서 작성 규정 | [docs/backend/api-documentation.md](docs/backend/api-documentation.md) |

---

## 기여하기

그누보드7은 오픈소스 프로젝트입니다. 모든 형태의 기여를 환영합니다.

- 버그 리포트 및 기능 제안: [GitHub Issues](https://github.com/gnuboard/g7/issues)
- 코드 스타일: Laravel Pint (PSR-12)
- 테스트: PHPUnit (백엔드) + Vitest (프론트엔드)
- AI 협업: AI 에이전트용 개발 규칙 명세(AGENTS.md)와 MCP 디버깅 도구를 내장하고 있어, AI 도구와 자연스럽게 협업할 수 있습니다

---

## 만든 사람들

**[SIRSOFT](https://sir.kr)** 에서 개발하고 있습니다.

### Core Team

<p>
  <a href="https://github.com/HeuJung"><img src="https://github.com/HeuJung.png" width="60" alt="HeuJung"></a>&nbsp;&nbsp;
  <a href="https://github.com/chym1217"><img src="https://github.com/chym1217.png" width="60" alt="chym1217"></a>&nbsp;&nbsp;
  <a href="https://github.com/thisgun"><img src="https://github.com/thisgun.png" width="60" alt="thisgun"></a>
</p>

### 커뮤니티 기여자

제보와 건의로 그누보드7을 함께 만들어 주신 분들입니다. 아래 목록은 변경 기록(CHANGELOG)에 남은 제보자 표기에서 모았습니다.

<!-- community-contributors:start -->
<p>
  <a href="https://github.com/glitter-gim" title="glitter-gim"><img src="https://github.com/glitter-gim.png" width="48" alt="glitter-gim"></a>
  <a href="https://github.com/jiwonpapa" title="jiwonpapa"><img src="https://github.com/jiwonpapa.png" width="48" alt="jiwonpapa"></a>
  <a href="https://github.com/Tuwasduliebst" title="Tuwasduliebst"><img src="https://github.com/Tuwasduliebst.png" width="48" alt="Tuwasduliebst"></a>
  <a href="https://github.com/lyg-kaban" title="lyg-kaban"><img src="https://github.com/lyg-kaban.png" width="48" alt="lyg-kaban"></a>
  <a href="https://github.com/digitalnomadxxx" title="digitalnomadxxx"><img src="https://github.com/digitalnomadxxx.png" width="48" alt="digitalnomadxxx"></a>
  <a href="https://github.com/jordy-bitree" title="jordy-bitree"><img src="https://github.com/jordy-bitree.png" width="48" alt="jordy-bitree"></a>
  <a href="https://github.com/laelbe" title="laelbe"><img src="https://github.com/laelbe.png" width="48" alt="laelbe"></a>
  <a href="https://github.com/bigmsg" title="bigmsg"><img src="https://github.com/bigmsg.png" width="48" alt="bigmsg"></a>
  <a href="https://github.com/hhkwoong" title="hhkwoong"><img src="https://github.com/hhkwoong.png" width="48" alt="hhkwoong"></a>
  <a href="https://github.com/eondcom" title="eondcom"><img src="https://github.com/eondcom.png" width="48" alt="eondcom"></a>
  <a href="https://github.com/abc101" title="abc101"><img src="https://github.com/abc101.png" width="48" alt="abc101"></a>
  <a href="https://github.com/hwaryeon1234" title="hwaryeon1234"><img src="https://github.com/hwaryeon1234.png" width="48" alt="hwaryeon1234"></a>
  <a href="https://github.com/koojunho" title="koojunho"><img src="https://github.com/koojunho.png" width="48" alt="koojunho"></a>
  <a href="https://github.com/keidichoi-gif" title="keidichoi-gif"><img src="https://github.com/keidichoi-gif.png" width="48" alt="keidichoi-gif"></a>
  <a href="https://github.com/kitrio" title="kitrio"><img src="https://github.com/kitrio.png" width="48" alt="kitrio"></a>
  <a href="https://github.com/yks118" title="yks118"><img src="https://github.com/yks118.png" width="48" alt="yks118"></a>
  <a href="https://github.com/movielee2020" title="movielee2020"><img src="https://github.com/movielee2020.png" width="48" alt="movielee2020"></a>
  <a href="https://github.com/ChoDongHyeon" title="ChoDongHyeon"><img src="https://github.com/ChoDongHyeon.png" width="48" alt="ChoDongHyeon"></a>
  <a href="https://github.com/comtylove-netizen" title="comtylove-netizen"><img src="https://github.com/comtylove-netizen.png" width="48" alt="comtylove-netizen"></a>
  <a href="https://github.com/devrhee16" title="devrhee16"><img src="https://github.com/devrhee16.png" width="48" alt="devrhee16"></a>
  <a href="https://github.com/GyusoonKim" title="GyusoonKim"><img src="https://github.com/GyusoonKim.png" width="48" alt="GyusoonKim"></a>
  <a href="https://github.com/KimTaeMoon" title="KimTaeMoon"><img src="https://github.com/KimTaeMoon.png" width="48" alt="KimTaeMoon"></a>
  <a href="https://github.com/Lastorder-DC" title="Lastorder-DC"><img src="https://github.com/Lastorder-DC.png" width="48" alt="Lastorder-DC"></a>
  <a href="https://github.com/miles44229" title="miles44229"><img src="https://github.com/miles44229.png" width="48" alt="miles44229"></a>
  <a href="https://github.com/minyho" title="minyho"><img src="https://github.com/minyho.png" width="48" alt="minyho"></a>
  <a href="https://github.com/murisu" title="murisu"><img src="https://github.com/murisu.png" width="48" alt="murisu"></a>
</p>
<!-- community-contributors:end -->

코드 기여자 목록은 [GitHub Contributors](https://github.com/gnuboard/g7/graphs/contributors)에서 확인할 수 있습니다.

---

## 커뮤니티

| 채널 | 링크 |
|------|------|
| GitHub | [github.com/gnuboard/g7](https://github.com/gnuboard/g7) |
| SIR 커뮤니티 | [sir.kr](https://sir.kr) |
| 문의 | jjh621@sir.kr |

---

## 변경 기록

최근 변경된 사항에 대한 자세한 내용은 [CHANGELOG](CHANGELOG.md)를 참고해 주세요.

---

## 보안 취약점

보안 취약점을 발견하셨다면 [SIR 문의게시판](https://sir.kr/boards/co_qa)에 비밀글로 제보해 주세요.

---

## 라이선스

그누보드7은 [MIT 라이선스](LICENSE)에 따라 배포되는 오픈소스 소프트웨어입니다.

Copyright (c) 2026 SIRSOFT

---

<p align="center">
  Made by <a href="https://sir.kr">SIRSOFT</a>
</p>
