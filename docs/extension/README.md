# 그누보드7 확장 시스템 개발 가이드

> 이 문서는 그누보드7의 확장 시스템 전체 개요와 각 상세 문서에 대한 링크를 제공합니다.

---

## 핵심 원칙

```text
필수: /modules, /plugins 디렉토리 스캔으로 자동 발견 (composer.json 하드코딩 금지)
필수: 모든 확장 작업은 Artisan 커맨드로 수행
✅ 필수: 훅 시스템을 통한 코어 수정 최소화
```

---

## 코어와 확장의 책임 경계

코어는 **계약**(훅·필터·코어 API·매니페스트 선언 항목)을 소유하고, 확장은 그 계약에 **답한다**. 코어가 특정 확장을 이름으로 알면 그 확장이 없거나 다른 확장으로 대체된 설치에서 코어가 조용히 다르게 동작한다.

| ❌ 금지 | ✅ 올바른 사용 |
|--------|---------------|
| 코어(`app`·`config`·`routes`·`database`·`resources/js/core`)가 확장 식별자·네임스페이스·API 경로·훅 키·소유 테이블·이벤트 이름을 직접 적음 | 코어가 훅·필터·API 를 정의하고, 답하는 확장이 있는지는 그 계약으로 판정 |
| 확장이 매니페스트 `dependencies` 에 선언하지 않은 다른 확장의 식별자·API 경로·번역 키·클래스를 사용 | 의존하는 확장은 `dependencies` 에 선언한다. 선언 없이 협력할 때는 상대가 내보내는 **훅 키**를 구독·호출한다 |
| 의존을 선언한 확장이라도 그 확장의 내부 PHP 클래스(Model·Service·Repository)를 import·생성·정적 호출하거나 소유 테이블을 직접 조회·갱신 | 다른 확장은 그 확장이 manifest `public_api` 로 공개한 계약(인터페이스·DTO·Enum·공개 클래스)과 공개 훅·API 만 쓴다. 훅이 넘긴 `readonly_models` 는 타입힌트·속성 읽기만 한다 ([public_api 필드](module-basics.md#public_api-필드-선택)) |
| 설치·런타임 경로가 `_bundled/`(동봉 원본)를 읽거나 활성본이 없을 때 `_bundled` 로 폴백 | 설치본(활성 디렉토리)과 설치 기록만 읽는다. `_bundled` 는 설치·업데이트 원본과 개발 도구만 읽는다 |
| 코어가 특정 템플릿 식별자를 골라 기본값·문맥으로 사용 | 템플릿은 설치 기록·활성 상태·템플릿이 선언한 매니페스트로 결정한다 |

템플릿의 `extensions/{확장 식별자}/` 오버라이드와 컴포넌트의 템플릿별 판본(`components.json` 의 `for`, `forTemplate`)은 경로·선언으로 대상을 밝히는 계약이라 허용된다 — 대상이 없으면 쓰이지 않을 뿐 깨지지 않는다.

---

## 확장 시스템 개요

G7은 **동적 로딩** 기반의 확장 시스템을 제공합니다:

- **모듈**: 독립적인 비즈니스 기능 단위 (예: 이커머스, 블로그)
- **플러그인**: 특정 기능 확장 (예: 결제, 배송)
- **템플릿**: UI 렌더링 및 레이아웃 정의 (Admin, User)
- **훅 시스템**: 코어 수정 없이 로직 확장

---

## 문서 구조

### 훅 시스템

| 문서 | 설명 |
|------|------|
| [hooks.md](hooks.md) | Action/Filter Hook, 리스너 구현, 우선순위 |
| [hook-catalog.md](hook-catalog.md) | 공개 훅 목록 — 코어가 발화하는 훅 이름·유형·인자 개수 (자동 생성). 기본 제공 확장 훅은 각 확장 문서로 링크 |
| [analytics-extension-points.md](analytics-extension-points.md) | 방문자 통계에 전환·커스텀 차원 선언, 판정·개인정보·출력 훅 |
| [consent-provider.md](consent-provider.md) | 동의 제공자 계약 — 동의 관리 확장 구현, 서버·브라우저에서 동의 확인, fail-closed 소비 규칙 |

### 모듈 개발

| 문서 | 설명 |
|------|------|
| [module-basics.md](module-basics.md) | AbstractModule, 디렉토리 구조, 네이밍 규칙 |
| [module-routing.md](module-routing.md) | API/Web 라우트, 자동 Prefix, routes.json |
| [module-layouts.md](module-layouts.md) | 레이아웃 등록, 오버라이드, 상속 |
| [module-commands.md](module-commands.md) | Artisan 커맨드 (install, activate, uninstall) |
| [module-i18n.md](module-i18n.md) | 백엔드/프론트엔드 다국어 분리 |
| [module-schedules.md](module-schedules.md) | 확장 스케줄 선언 `getSchedules()` — 항목 키, `schedules` 표 동기화, 옛 형식 호환 (코어 7.2.0~) |
| [module-settings.md](module-settings.md) | 모듈 환경설정 — defaults.json, SettingsService, 설정 화면 |
| [module-assets.md](module-assets.md) | 프론트엔드 에셋(js·css)과 빌드, 핸들러 등록 규칙, 확장 CSS 자기 공급 규약(`assets.css.namespace`) |
| [extension-components.md](extension-components.md) | 확장 컴포넌트 등록 — `{확장식별자}.{이름}`, 템플릿 전용 판본, 대체 권한은 템플릿 전용 |
| [storage-driver.md](storage-driver.md) | 파일 저장 `StorageInterface` — 카테고리·경로, 비공개 첨부 저장소, 저장 파일명 확장자, 트랜잭션 파일 보상 |
| [cache-driver.md](cache-driver.md) | 캐시 `CacheInterface` — 키 접두 격리, TTL 중앙 관리, 쓰기 실패 fail-soft |
| [module-identity-settings.md](module-identity-settings.md) | 모듈·플러그인 본인인증 정책·목적 선언과 설정 탭, 도메인 액션 가드 |

### 레이아웃 확장

| 문서 | 설명 |
|------|------|
| [layout-extensions.md](layout-extensions.md) | 동적 UI 주입 (Overlay, Extension Point), 템플릿 오버라이드 |
| [attachment-uploader.md](attachment-uploader.md) | 첨부 업로더 확장점 `attachment_uploader` — 업로더 계약, 업로더 플러그인 규약, 놓인 자리와 제외 대상 |
| [content-media.md](content-media.md) | 본문 미디어 업로드 계약 — 편집기 본문의 이미지·동영상·오디오를 확장이 자기 저장소·권한·정책으로 받는 계약(`ContentMediaRegistrar`·어댑터 `ContentMediaStore`) |

### 플러그인 개발

| 문서 | 설명 |
|------|------|
| [plugin-development.md](plugin-development.md) | PluginInterface, 격리성, 의존성 원칙 |

### 확장 관리자

| 문서 | 설명 |
|------|------|
| [extension-manager.md](extension-manager.md) | Composer 오토로드, 서비스 등록, hidden 필터링 |
| [extension-update-system.md](extension-update-system.md) | 업데이트 감지·실행·롤백, `_bundled`/`_pending`, GitHub·`--zip` 업데이트 |
| [upgrade-step-guide.md](upgrade-step-guide.md) | 업그레이드 스텝 작성 — 실행 경로(A·B·C), 로그, 핸드오프 |
| [vendor-bundle.md](vendor-bundle.md) | Composer 를 쓸 수 없는 환경용 vendor 묶음 — 빌드·검증 명령, VendorMode |
| [language-packs.md](language-packs.md) | 언어팩 — 보호 행, 설치·활성화 규칙, 업데이트 출처, 패키지 서명 |
| [package-signing.md](package-signing.md) | 패키지 서명과 무결성 검증 — 서명 파일 형식, 제작자 서명 절차, 운영자 신뢰 키·미서명 정책, 검증 상태·오류 응답 |
| [extension-icons.md](extension-icons.md) | 확장 아이콘 — 파일 관례·manifest icon 필드·규격·언어팩 합성 |

### 학습용 샘플

| 문서 | 설명 |
|------|------|
| [sample-extensions.md](sample-extensions.md) | 학습용 최소 샘플 확장 4종 (gnuboard7-hello_*) — 계층 1:1 비교 레퍼런스 |
| [admin-template-contract.md](admin-template-contract.md) | 관리자 템플릿 교체 계약 — 번들 확장 관리자 화면이 기대는 컴포넌트·공용 문구 키·조각 앵커, 선택 계약 확장 CSS 덮기 |
| [user-template-contract.md](user-template-contract.md) | 사용자 템플릿 계약: 가입, 내 정보 화면의 앵커 5종, 회원 항목 확장점, 항목 그리기(공용 조각, 동의 구획, 추가 정보 입력 유도) |

### 템플릿 시스템

| 문서 | 설명 |
|------|------|
| [template-basics.md](template-basics.md) | Admin/User 템플릿, 메타데이터, 버전 히스토리 |
| [template-routing.md](template-routing.md) | 라우트 정의, 언어 파일 경로 규칙 |
| [template-settings.md](template-settings.md) | 템플릿 환경설정(defaults.json·설정 화면)·파비콘 우선순위 |
| [template-security.md](template-security.md) | API 서빙, 파일 확장자 화이트리스트 |
| [template-caching.md](template-caching.md) | 캐시 계층, 무효화 전략 |
| [template-commands.md](template-commands.md) | Artisan 커맨드 (install, activate, 호환성 점검 check-compat) |
| [template-workflow.md](template-workflow.md) | 템플릿 개발 순서 — 필수 파일, 빌드 설정, 검증 순서, 설치 명령 |
| [template-idv-bootstrap.md](template-idv-bootstrap.md) | 템플릿 본인인증 launcher 등록(`G7Core.identity.setLauncher`)과 모달 파셜 |
| [editor-spec.md](editor-spec.md) | 레이아웃 편집기 스펙 `editor-spec.json` — 팔레트·스타일 컨트롤·레시피, 편집기 확장점 |

### 권한 및 메뉴 시스템

| 문서 | 설명 |
|------|------|
| [permissions.md](permissions.md) | Role, Permission, 자동 관리 |
| [display-name.md](display-name.md) | 표시 이름: 종류, 영역, 계산기, 검색과 정렬, 확장 등록 |
| [field-sets.md](field-sets.md) | 항목 집합과 항목 선언: 집합, 항목, 유형, 핸들러 저장, 동기화, 기존 회원 입력 요구, 본인인증 값 연결 |
| [menus.md](menus.md) | 메뉴 권한, 시더 |

### 확장 문서화

| 문서 | 설명 |
|------|------|
| [extension-documentation.md](extension-documentation.md) | AGENTS.md/README.md/docs 역할 경계, 자동 생성 블록 규약, `ext:docgen` |
| [changelog-rules.md](changelog-rules.md) | 버전 상향 시 CHANGELOG 기재 의무 |

---

## 확장 타입별 네이밍 규칙

| 타입 | 디렉토리명 | 네임스페이스 | Composer 경로 |
|------|-----------|-------------|---------------|
| 모듈 | `vendor-module` | `Modules\Vendor\Module\` | `modules/vendor-module` |
| 플러그인 | `vendor-plugin` | `Plugins\Vendor\Plugin\` | `plugins/vendor-plugin` |
| 템플릿 | `vendor-template` | - | `templates/vendor-template` |

**예시**:
- 모듈: `sirsoft-ecommerce` → `Modules\Sirsoft\Ecommerce\`
- 플러그인: `sirsoft-payment` → `Plugins\Sirsoft\Payment\`
- 템플릿: `sirsoft-admin_basic`

---

## 훅 네이밍 규칙

```
[vendor-module].[entity].[action]_[timing]
```

**타이밍 접미사**:
- `before_*`: 작업 실행 전
- `after_*`: 작업 실행 후
- `on_*`: 특정 이벤트 발생 시
- `filter_*`: 데이터 필터링

**예시**:
```
sirsoft-ecommerce.product.before_create
sirsoft-ecommerce.product.after_update
sirsoft-ecommerce.product.filter_create_data
sirsoft-ecommerce.order.on_payment_success
```

---

## 주요 Artisan 커맨드

### 모듈 관련

```bash
php artisan module:list                    # 모듈 목록 조회
php artisan module:install [identifier]    # 모듈 설치
php artisan module:activate [identifier]   # 모듈 활성화
php artisan module:deactivate [identifier] # 모듈 비활성화
php artisan module:uninstall [identifier]  # 모듈 제거
php artisan module:cache-clear             # 모듈 캐시 정리
```

### 템플릿 관련

```bash
php artisan template:list                    # 템플릿 목록 조회
php artisan template:install [identifier]    # 템플릿 설치
php artisan template:activate [identifier]   # 템플릿 활성화
php artisan template:deactivate [identifier] # 템플릿 비활성화
php artisan template:uninstall [identifier]  # 템플릿 제거
php artisan template:cache-clear             # 템플릿 캐시 정리
```

### 확장 관리자

```bash
php artisan extension:update-autoload   # Composer 오토로드 업데이트
```

### 패키지 서명 (7.2.0)

```bash
php artisan extension:keygen --label=acme                 # 제작자 서명 키 만들기 (비밀키 파일 0600)
php artisan extension:sign ./acme-shop --key=<키 파일>     # 결정적 ZIP + .sig.json 만들기 (ZIP 을 주면 서명만)
php artisan extension:trust-key add <공개키> --label=acme --vendor=acme   # 운영자: 제작자 키 신뢰 등록
php artisan extension:trust-key list                      # 내장 키·제작자 키 목록
```

상세: [package-signing.md](package-signing.md)

---

## 빠른 시작 가이드

### 새 모듈 개발 시

1. [module-basics.md](module-basics.md) - 기본 구조 이해
2. [module-routing.md](module-routing.md) - 라우트 설정
3. [module-i18n.md](module-i18n.md) - 다국어 지원
4. [module-layouts.md](module-layouts.md) - 레이아웃 등록 (필요시)
5. [hooks.md](hooks.md) - 훅 리스너 구현 (필요시)

### 새 플러그인 개발 시

1. [plugin-development.md](plugin-development.md) - 플러그인 구조 이해
2. [hooks.md](hooks.md) - 훅 리스너 구현

### 템플릿 커스터마이징 시

1. [template-basics.md](template-basics.md) - 템플릿 타입 이해
2. [template-routing.md](template-routing.md) - 라우트/언어 파일
3. [template-security.md](template-security.md) - 보안 규칙

---

## 관련 문서

- [AGENTS.md](../../AGENTS.md) - 프로젝트 개발 가이드
- [backend/](../backend/) - 백엔드 개발 가이드
- [frontend/](../frontend/) - 프론트엔드 개발 가이드
- [database-guide.md](../database-guide.md) - 데이터베이스 가이드
