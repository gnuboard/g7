# 모듈 개발 기초

> 이 문서는 G7의 모듈 개발 기초를 다룹니다.

---

## TL;DR (5초 요약)

```text
1. 디렉토리: vendor-module (예: sirsoft-ecommerce)
2. 네임스페이스: Modules\Vendor\Module\ (예: Modules\Sirsoft\Ecommerce\)
3. AbstractModule 상속 권장 (ModuleInterface 직접 구현 가능)
4. 필수: module.json (메타데이터 SSoT), Module.php, composer.json, routes/admin.json
5. getName()/getVersion()/getDescription()은 module.json에서 자동 파싱 (하드코딩 불필요)
```

---

## 목차

- [모듈 네이밍 규칙](#모듈-네이밍-규칙)
- [AbstractModule 상속 (권장)](#abstractmodule-상속-권장)
- [ModuleInterface 직접 구현 (레거시)](#moduleinterface-직접-구현-레거시)
- [composer.json 작성법](#composerjson-모듈)
- [모듈 디렉토리 구조](#모듈-디렉토리-구조)
- [관련 문서](#관련-문서)

---

## 모듈 네이밍 규칙

### 디렉토리명

`vendor-module` 형식 (GitHub 스타일)

- 소문자 사용
- 하이픈(-): vendor와 module 구분
- 언더스코어(_): 모듈명 내 단어 구분 (선택적)
- 예: `sirsoft-ecommerce`, `sirsoft-order_management`, `johndoe-blog`

### 네임스페이스

`Modules\Vendor\Module\` 형식

- PascalCase 사용
- 백슬래시(\) 구분
- 예: `Modules\Sirsoft\Ecommerce\`, `Modules\Sirsoft\OrderManagement\`

### 디렉토리명 → 네임스페이스 변환 규칙

```text
필수: 변환 규칙 이해

하이픈(-) → 네임스페이스 구분자(\)
언더스코어(_) → PascalCase 결합

예시:
  sirsoft-ecommerce        → Sirsoft\Ecommerce
  sirsoft-order_management → Sirsoft\OrderManagement
  vendor-my_module_name    → Vendor\MyModuleName
```

### Composer 패키지명

`modules/vendor-module`

- 예: `modules/sirsoft-ecommerce`, `modules/sirsoft-order_management`

### 네이밍 요약표

| 항목 | 형식 | 예시 |
|------|------|------|
| 디렉토리명 | `vendor-module` | `sirsoft-ecommerce`, `sirsoft-order_management` |
| 네임스페이스 | `Modules\Vendor\Module\` | `Modules\Sirsoft\Ecommerce\`, `Modules\Sirsoft\OrderManagement\` |
| Composer 패키지명 | `modules/vendor-module` | `modules/sirsoft-ecommerce`, `modules/sirsoft-order_management` |

### 식별자 검증 규칙

모듈/플러그인/템플릿 공통 식별자 검증 규칙은 [extension-manager.md](./extension-manager.md#식별자-검증-규칙-validextensionidentifier)를 참조하세요.

---

## AbstractModule 상속 (권장)

모듈 개발자는 `AbstractModule`을 상속받아 필수 메서드만 구현하면 됩니다.
`getIdentifier()`와 `getVendor()`는 디렉토리명에서 자동으로 추론됩니다.

### manifest 자동 파싱 메서드 (오버라이드 불필요)

`module.json`에서 자동으로 값을 읽어오는 메서드입니다. 하드코딩 오버라이드가 불필요합니다.

| 메서드 | 반환 타입 | 소스 (module.json) | 기본값 |
|--------|----------|-------------------|--------|
| `getName()` | `string\|array` | `name` | identifier |
| `getVersion()` | `string` | `version` | `'0.0.0'` |
| `getDescription()` | `string\|array` | `description` | `''` |
| `getRequiredCoreVersion()` | `?string` | `g7_version` | `null` |
| `getLicense()` | `?string` | `license` | `null` |
| `getGithubUrl()` | `?string` | `github_url` | `null` |
| `getAssets()` | `array` | `assets` | `[]` |
| `getAssetLoadingConfig()` | `array` | `loading` | strategy: global, priority: 100 |
| `getIcon()` | `?string` | `icon` | `null` |

> **`license` 필드**: `module.json`에 `"license": "MIT"` 등의 라이선스 정보를 포함합니다. 이 값은 API 리소스의 `license` 필드로 노출됩니다. 또한 각 모듈 루트에 `LICENSE` 파일을 포함하여 라이선스 전문을 제공해야 합니다.

### icon 필드 (선택)

패키지에 아이콘을 담으면 관리자 확장 관리 화면과 설치 마법사에 그 그림이 나옵니다.
보통은 파일만 두면 되고(`assets/icon.svg`), 다른 경로를 쓸 때만 `icon` 을 적습니다.

```json
{
  "icon": "assets/brand/mark.svg"
}
```

`getIcon()` 은 **적힌 값만** 돌려줍니다 — 경로가 올바른지, 그림이 규격에 맞는지는 코어가
따로 판정합니다. 선언이 없으면 `null` 이고 파일 관례로 해석됩니다.

규격(정사각·100KB 이하·스크립트 없는 SVG)과 언어팩 합성 규칙은
[확장 아이콘](extension-icons.md)에 있습니다. 아이콘을 넣지 않아도 되며, 그때는 종류별
기본 그림으로 표시됩니다.

### hidden 필드 (선택)

`module.json` 에 `"hidden": true` 를 설정하면 관리자 UI 의 모듈 목록에서 기본 제외됩니다. 학습용 샘플 모듈, 내부 운영 전용 모듈을 일반 사용자에게 감출 때 사용합니다.

- 제외 대상: 관리자 UI (`GET /api/admin/modules` 기본 응답)
- 제외 대상 아님: artisan CLI (`module:list`, `module:install`, `module:activate` 등), 설치/제거/업데이트 감지
- 슈퍼관리자는 "숨김 포함" 토글로 일시 조회 가능 (`?include_hidden=1`)
- artisan CLI 에서도 기본 목록에서는 숨기고, `php artisan module:list --hidden` 으로 숨김 포함 목록을 조회할 수 있습니다
- 사용 사례: 학습용 샘플 모듈(예: `gnuboard7-hello_module`), 내부 전용 통합 모듈

### state_contracts · integrations 필드 (선택)

`module.json` 의 `state_contracts` 는 다른 확장이 읽으라고 내놓는 전역 상태(`_global.{이름}`)의 이름·모양·쓰기 허용 주체이고,
`integrations` 는 「있으면 연동되고 없어도 동작하는」 확장 목록입니다(`dependencies` 와 달리 설치를 막지 않음). 각각
`getStateContracts()`·`getIntegrations()` 로 자동 파싱되고, 연동 대상별 버전 제약은 `getIntegrationConstraints()`
(`{modules: {식별자: 제약}, plugins: …, templates: …}`, 목록형·설명형은 `'*'`)로 읽습니다(코어 7.1.4+). 형식과 규칙은
[전역 상태 공개 계약](plugin-development.md#전역-상태-공개-계약-state_contracts)과
[선택 연동](plugin-development.md#선택-연동-integrations)을 따릅니다.

```json
"integrations": {
    "modules": { "sirsoft-board": ">=1.2.1" },
    "plugins": []
}
```

연동 대상이 꺼진 사이트에서 이 모듈의 화면·응답이 그 대상으로 가는 링크·데이터를 내지 않게 하는 것은 이 모듈의 몫입니다 —
서버는 활성 여부를 확인하고, 레이아웃은 `_global.activeModules` 로 가립니다([선택 연동](plugin-development.md#선택-연동-integrations)).

반대 방향 — 어떤 확장을 연동으로 선언한 **활성** 확장을 찾을 때는 저장소 계약의 `findActiveByIntegration(string $type, string $identifier): Collection` 을 씁니다(코어 7.1.4+). `ModuleRepositoryInterface`·`PluginRepositoryInterface`·`TemplateRepositoryInterface` 에 같은 이름으로 있고, `$type` 은 연동 대상 유형(`module`·`plugin`·`template`), `$identifier` 는 대상 식별자입니다. 유형이 틀리면 빈 컬렉션입니다. 예: `app(PluginRepositoryInterface::class)->findActiveByIntegration('module', 'sirsoft-board')` — 게시판을 연동으로 선언한 활성 플러그인.

### public_api 필드 (선택)

다른 확장이 PHP 로 이 모듈을 부를 때 써도 되는 표면을 선언합니다(코어 7.2.0+, `getPublicApi()` 로 자동 파싱, 플러그인 `plugin.json` 도 같은 모양).
선언하지 않은 클래스(Model·Service·Repository 등)와 소유 테이블은 내부 구현이라 다른 확장이 import·생성·정적 호출·직접 조회하면
번들 확장 검수에서 위반으로 막습니다. 관리자 확장 상세 화면 「공개 API」 칸에 이 목록이 보입니다.

```json
"public_api": {
    "version": 1,
    "namespaces": ["Modules\\Vendor\\Shop\\Contracts", "Modules\\Vendor\\Shop\\Enums"],
    "classes": ["Modules\\Vendor\\Shop\\Support\\ShopPathResolver"],
    "readonly_models": ["Modules\\Vendor\\Shop\\Models\\Order"]
}
```

| 키 | 뜻 | 다른 확장이 할 수 있는 것 |
| --- | --- | --- |
| `version` | 선언 판. 지금은 `1` 만(생략하면 1) | — |
| `namespaces` | 그 네임스페이스와 하위 전체를 공개 | import·생성·정적 호출·주입 |
| `classes` | 하나씩 공개하는 클래스 | 위와 같음 |
| `readonly_models` | 훅이 인자로 넘기는 Model | 타입힌트·`instanceof`·`::class`·속성 읽기·읽기 메서드(`getKey()` 등)만. 그 Model 로 `save`·`update`·`query`·관계 호출·속성 대입은 금지 — 바꾸려면 공개 계약 메서드를 id·번호로 부른다 |

- 모든 항목은 이 모듈의 네임스페이스(`Modules\{Vendor}\{Name}`) 하위여야 합니다. 형식이 틀리거나 다른 네임스페이스를 가리키는 항목은 버립니다.
- 계약은 인터페이스 + 읽기 전용 DTO(`final readonly class`)로 만들고 `ServiceProvider` 에서 구현을 바인딩합니다. 다른 확장은 인터페이스를
  생성자 주입(`app(ShopDirectory::class)`)으로 받습니다. 인터페이스 상수 `VERSION` 으로 판을 밝히고, 메서드 추가는 마이너 호환입니다(구현은 소유 모듈만).
- 계약을 새 판에서 처음 내놓으면, 그 계약을 쓰는 확장은 `dependencies`(또는 버전 제약이 있는 `integrations`)에 그 판 이상을 적고,
  `integrations` 로만 연동할 때는 실행 중에 `app()->bound(계약::class)` 로 계약이 있는지 확인한 뒤 씁니다.
- 번들 계약 예: 이커머스 상품·카테고리 조회(`ProductDirectory`·`CategoryDirectory`), 환율 반영(`ExchangeRateGateway`), 옵션 재고 읽기·멱등 증감(`OptionStock`, 1.4.2), 게시판 조회(`BoardDirectory`). 상세는 각 모듈의 확장 지점 문서([이커머스](../../modules/_bundled/sirsoft-ecommerce/docs/extension-points.md) · [게시판](../../modules/_bundled/sirsoft-board/docs/extension-points.md)).
- 훅 인자로 내보내는 공개 DTO 는 `App\Contracts\Extension\HookPayloadInterface` 를 구현해야 큐 리스너도 객체로 받습니다(코어 7.2.2 — [hooks.md 「큐 리스너가 받는 인자」](hooks.md#큐-리스너가-받는-인자)).
- 선언이 없으면 다른 확장에 공개한 PHP 표면이 없다는 뜻입니다 — 그때는 공개 훅·API 로만 협력합니다.

### search_scopes 필드 (선택)

자기 검색창을 가진 모듈은 `module.json` 의 `search_scopes` 로 최근 검색어 범위를 선언합니다(코어 7.1.5+, `getSearchScopes()` 로 자동 파싱).
범위 id 는 `{모듈 식별자}.{이름}` 이고, 형식과 규칙은 [최근 검색어 범위](plugin-development.md#최근-검색어-범위-search_scopes)를 따릅니다.

### 자동 추론 메서드 (final - 오버라이드 불가)

| 메서드 | 반환 타입 | 설명 |
|--------|----------|------|
| `getIdentifier()` | `string` | 디렉토리명에서 자동 추론 (예: `sirsoft-ecommerce`) |
| `getVendor()` | `string` | `module.json` 의 `vendor` 필드를 우선 사용. 값이 없으면 디렉토리명의 첫 단어로 폴백 (예: `sirsoft`) |

### 기본값 제공 메서드 (필요시 오버라이드)

| 메서드 | 기본값 | 설명 |
|--------|--------|------|
| `install()` | `true` | 설치 로직 |
| `uninstall()` | `true` | 제거 로직 |
| `activate()` | `true` | 활성화 로직 |
| `deactivate()` | `true` | 비활성화 로직 |
| `getDynamicTables()` | `[]` | 런타임 동적 생성 테이블 목록 (언인스톨 시 Manager가 삭제) |
| `getRoutes()` | 자동 탐지 | `src/routes/api.php`, `src/routes/web.php` |
| `getMigrations()` | 자동 탐지 | `database/migrations` 디렉토리 |
| `getViews()` | `[]` | 뷰 파일 |
| `getPermissions()` | `[]` | 권한 목록 (resource_route_key, owner_key, roles scope_type 지원) |
| `getRoles()` | `[]` | 역할 목록 |
| `getDynamicPermissionIdentifiers()` | `[]` | 런타임 생성 권한 식별자 — stale cleanup 보존 대상 (아래 참조) |
| `getDynamicRoleIdentifiers()` | `[]` | 런타임 생성 역할 식별자 — stale cleanup 보존 대상 |
| `getDynamicMenuSlugs()` | `[]` | 런타임 생성 메뉴 slug — stale cleanup 보존 대상 |
| `getConfig()` | `[]` | 설정 |
| `getComputedSettingKeys()` | `[]` | 매번 계산하는 설정 키(도트 표기 가능) — 설치 때 설정 파일에 쓰지 않고, 저장 요청·기존 파일에서 빼고, 읽을 때 늘 `getConfigValues()` 의 실시간 값을 쓴다 (7.1.3+, [plugin-development — 계산값 키](plugin-development.md#계산값-키-getcomputedsettingkeys-713)) |
| `getAdminMenus()` | `[]` | 관리자 메뉴 |
| `getHookListeners()` | `[]` | 훅 리스너 |
| `getDependencies()` | `[]` | 의존성 |
| `getMetadata()` | `[]` | 메타데이터 |
| `getMiddleware()` | `[]` | 확장 미들웨어 선언 (self-gate targets) — `{class, groups, timing?, targets}` ([middleware.md](../backend/middleware.md)) |
| `getBenchmarkProfiles()` | `[]` | 성능 계측 대상 선언 (`g7:bench` 가 수집) — 목록/화면/쓰기/배치 4축 ([benchmark.md](../backend/benchmark.md)) |
| `getAnalyticsGoals()` | `[]` | 방문자 통계 전환(목표) 선언 — 선언된 목표만 기록된다 ([analytics-extension-points.md](analytics-extension-points.md)) |
| `getAnalyticsDimensions()` | `[]` | 방문자 통계 분류 기준(dimension) 선언 — 선언된 분류 기준의 값만 원장·집계에 남는다 ([analytics-extension-points.md](analytics-extension-points.md)) |
| `upgrades()` | `[]` | 업그레이드 스텝 (`upgrades/` 디렉토리 자동 발견). **`g7_version >= 7.0.0-beta.5` 인 모듈은 신규 step 이 `AbstractUpgradeStep` 상속 의무** ([upgrade-step-guide §13](upgrade-step-guide.md)) — 미상속 시 `ModuleManager::runUpgradeSteps` 가 `RuntimeException` throw |

#### 수명주기 훅이 실패를 알리는 방법

`install()` / `activate()` / `deactivate()` / `uninstall()` 은 bool 만 돌려주므로, 그냥 `false` 를
반환하면 **왜 거부했는지가 코어에 전달되지 않는다.** 그 결과 운영자는 원인이 빠진 실패 문구만 본다.

사유를 남기려면 `failWith()` 로 반환한다. 코어가 그 사유를 응답 문구의 원인 자리에 싣는다.

```php
public function activate(): bool
{
    if (! extension_loaded('gd')) {
        return $this->failWith(__('my-module::messages.gd_required'));
    }

    return true;
}
```

- 사유는 **이미 번역된 문장**이어야 한다 — 확장의 언어 파일 키는 코어가 해석할 수 없다.
- 사유를 남기지 않고 `false` 만 돌려주면 코어가 일반 문구로 대체한다(동작은 그대로).
- 같은 규칙이 플러그인(`AbstractPlugin`)에도 동일하게 적용된다.

#### 부분 실패를 경고로 알리는 방법 (LifecycleWarnings, 7.1.3+)

작업 전체를 실패시킬 정도는 아니지만 운영자가 알아야 하는 부분 실패(재시드 한 단계 실패, 선택 연동 실패 등)는
로그만 남기지 말고 코어의 생명주기 경고 목록 `App\Extension\Support\LifecycleWarnings` 에 추가한다. 작업은 성공으로 끝나고,
경고는 같은 요청(또는 명령) 안에서 모여 아래로 전달된다.

| 경로 | 전달 형태 |
|------|----------|
| 관리자 API (설치·활성화·업데이트·레이아웃 갱신 등) | 성공 응답의 `data.warnings` — `[{step, target, message}]`, 경고가 없으면 키 자체가 없다 |
| 관리자 화면 | 작업 결과 창에 노란 경고 목록 |
| artisan 생명주기 명령(설치·활성화·비활성화·제거·업데이트·레이아웃 갱신) | 경고 표 + `[g7-lifecycle-warnings] count=N` 표지 + 종료코드 1 (표지 없는 1 은 실패 — 명령 자체가 실패로 끝나면 경고 표만 보이고 표지는 찍지 않는다) |
| 같은 명령 — 안내(`notice` 수준)만 있을 때 | 안내 표만 — 종료코드 0, 표지 없음, 머리말은 「완료했습니다 — 확인할 안내 N건」 (실패가 아니다) |
| 코어 업데이트 명령(`core:update` 와 그 자식 명령) | 경고 표만 — 종료코드는 바꾸지 않는다(끝난 업데이트를 부모 명령·자동화 스크립트가 실패로 보지 않게) |

```php
use App\Extension\Support\LifecycleWarnings;

public function activate(): bool
{
    try {
        $this->reseedDefaults();
    } catch (\Throwable $e) {
        Log::warning('기본값 재시드 실패', ['error' => $e->getMessage()]);

        // 7.1.3 미만 코어에는 클래스가 없다 — 가드해서 옛 코어에서는 로그만 남긴다
        if (class_exists(LifecycleWarnings::class)) {
            LifecycleWarnings::current()->add('reseed', $this->getIdentifier(), $e->getMessage());
        }
    }

    return true;
}
```

- `add(string $step, string $target, string $message)` — `step` 은 실패한 단계, `target` 은 대상(확장 식별자·파일명 등), `message` 는 **이미 번역된** 사유.
- `declaration(string $step, string $target, string $message)`(7.1.5+) — 확장이 선언한 값의 형식이 틀려 그 부분을 버린 실패. 항목에 `cause: "declaration"` 이 실려 관리자 결과 창이 「다시 실행」 대신 확장 개발자가 고칠 선언이라고 안내한다. 사유에는 무엇을 왜 버렸는지 적는다. 코어가 검사하는 `search_scopes`·`necessary_storage` 가 이 방식으로 알린다.
- `notice(string $step, string $target, string $message)` — 실패가 아닌 안내(예: 압축 경로 정규화). 항목 수준이 `notice` 라 명령은 종료코드 0 으로 끝나고 관리자 결과 창은 안내 제목·파란 상자로 보인다.
- `declarationNotice(string $step, string $target, string $message)`(7.2.2+) — 확장 개발자가 고칠 선언을 **안내**로 알린다. `declaration()` 과 달리 버리거나 건너뛴 것이 없어 작업 결과가 온전할 때 쓴다(수준 `notice` + `cause: "declaration"`). 코어가 검사하는 템플릿 설정 CSS 범위(`settings_css_scope`)·미리보기 격리(`preview_isolation`)가 이 방식으로 알린다. 7.2.2 미만 코어에는 이 메서드가 없으므로 `method_exists` 로 가드한다.
- 확장의 `g7_version` 하한이 7.1.3 미만이면 `class_exists` 가드를 반드시 둔다(없으면 옛 코어에서 치명 오류).
- 작업 자체를 거부해야 하면 경고가 아니라 `failWith()`(위 절)로 실패를 반환한다.

#### 설치 시더 규칙 (7.1.3+)

설치·활성화·언어팩 시더 재실행 직전에 코어가 **확장의 서비스 프로바이더를 부팅 때와 같은 규칙으로 먼저 등록**한다. 그래서 설치 시더에서 확장 자신의 저장소 인터페이스·서비스를 해석할 수 있다(예전에는 같은 요청에서 새로 복사된 확장의 프로바이더가 등록되지 않아 `BindingResolutionException` 이 났다). 설치 전부터 `modules/` 나 `plugins/` 에 활성 폴더가 남아 있던 확장(앞 설치가 남긴 폴더 위에 다시 설치하는 경우)도 같다 — 설치가 등록하는 확장 PSR-4 매핑은 부팅 때 찾지 못한 클래스도 다시 찾는다. 반대로 업데이트의 업그레이드 단계에는 옛 버전 프로바이더만 있으므로 새 바인딩을 해석하지 않는다 — [업그레이드 스텝 작성 가이드](upgrade-step-guide.md) 원칙 5.

| 상황 | 결과 |
|------|------|
| 시더가 예외를 던지거나 0 이 아닌 종료 코드 | **설치 실패** (`ExtensionSeederFailedException`, 메시지에 시더 클래스·원인) |
| `getSeeders()` 에 선언한 시더 클래스가 없음 | **설치 실패** (원인: 클래스를 찾을 수 없음) |
| `getSeeders()` 가 비어 glob 으로 찾은 `*Seeder.php` 의 추론 클래스명이 다름 | 그 파일만 건너뛰고 생명주기 경고 |

- **새 설치가 실패하면** 이번 호출이 만든 것을 되돌린다 — 확장 행, 마이그레이션(이번에 실행한 것만), 권한·메뉴, 본인인증 정책, 알림 정의, 스토리지, 새로 만든 활성 디렉토리. 데이터 보존 제거 뒤 남아 있던 운영 데이터(이전 마이그레이션 기록·권한 등)는 지우지 않는다.
- **`--force` 재설치가 실패하면** 이미 운영 데이터가 있으므로 아무것도 지우지 않는다.
- 시더는 멱등으로 작성한다 — 실패 뒤 원인을 고쳐 다시 설치하면 처음부터 다시 돈다.

#### 동적 권한/역할/메뉴 보존 규칙

모듈이 런타임에 `Permission::updateOrCreate` / `Role::firstOrCreate` / `Menu::create` 등으로 동적 엔티티를 만드는 경우(예: sirsoft-board 의 게시판 slug 별 권한·역할·메뉴), 업데이트 시 `cleanupStale*` 로직이 **정적 정의에 없다** 는 이유로 전수 삭제되는 회귀가 발생한다. 이를 방지하려면 아래 3개 메서드를 override 해 **현재 DB 에 존재해야 하는 동적 식별자 전체** 를 반환한다.

```php
public function getDynamicPermissionIdentifiers(): array
{
    if (! Schema::hasTable('boards')) { return []; }
    $actions = array_keys((array) config('sirsoft-board.board_permission_definitions', []));
    $module = $this->getIdentifier();
    $ids = [];
    foreach (Board::query()->select('slug')->get() as $board) {
        $ids[] = "{$module}.{$board->slug}";                 // 카테고리
        foreach ($actions as $a) {
            $ids[] = "{$module}.{$board->slug}.{$a}";        // 액션
        }
    }
    return $ids;
}
```

보존 원칙:

- **업데이트 경로**: `updateModule()` → `cleanupStaleModuleEntries()` 는 정적 + 동적 식별자를 병합한 expected 목록을 기준으로 stale 판정. 동적 식별자가 정확히 반환되면 유실 없음.
- **언인스톨 경로**: `uninstallModule($deleteData=false)` 는 권한·메뉴·역할을 **보존** (재설치 시 사용자 역할 할당 복원). `deleteData=true` 일 때만 전수 삭제.
- **설치 경로**: `installModule(--force)` 는 cleanup 을 실행하지 않아 동적 엔티티 유실 없음.

### 간결한 모듈 구현 예시

> **참고**: `getName()`, `getVersion()`, `getDescription()`은 `module.json`에서 자동 파싱되므로 오버라이드가 불필요합니다.

```php
<?php

namespace Modules\Sirsoft\Ecommerce;

use App\Extension\AbstractModule;

class Module extends AbstractModule
{
    // getName(), getVersion(), getDescription()은 module.json에서 자동 파싱
    // 별도 오버라이드 불필요

    /**
     * 역할 목록 (필요시 오버라이드)
     */
    public function getRoles(): array
    {
        return [
            [
                'identifier' => 'sirsoft-ecommerce.manager',
                'name' => [
                    'ko' => '이커머스 관리자',
                    'en' => 'Ecommerce Manager',
                ],
                'description' => [
                    'ko' => '이커머스 모듈 관리 권한을 가진 역할',
                    'en' => 'Role with ecommerce module management permissions',
                ],
            ],
        ];
    }

    /**
     * 권한 목록 (필요시 오버라이드)
     *
     * - resource_route_key: 라우트 파라미터명 (scope 체크용, 소유자 개념 없으면 생략)
     * - owner_key: 모델의 소유자 식별 컬럼명 (scope 체크용, 소유자 개념 없으면 생략)
     * - roles: 문자열 배열 또는 {role, scope_type} 객체 배열
     */
    public function getPermissions(): array
    {
        return [
            [
                'identifier' => 'sirsoft-ecommerce.products.view',
                'name' => [
                    'ko' => '상품 조회',
                    'en' => 'View Products',
                ],
                'description' => [
                    'ko' => '상품 목록 및 상세 정보를 조회할 수 있습니다',
                    'en' => 'Can view product list and details',
                ],
                'resource_route_key' => 'product',   // 라우트 파라미터명
                'owner_key' => 'created_by',          // 소유자 컬럼
                // roles에 scope_type 지정 가능 (null=전체, 'self'=본인, 'role'=소유역할)
                'roles' => [
                    ['role' => 'admin', 'scope_type' => null],
                    ['role' => 'sirsoft-ecommerce.manager', 'scope_type' => 'role'],
                ],
            ],
            [
                'identifier' => 'sirsoft-ecommerce.products.create',
                'name' => [
                    'ko' => '상품 생성',
                    'en' => 'Create Products',
                ],
                'description' => [
                    'ko' => '새로운 상품을 생성할 수 있습니다',
                    'en' => 'Can create new products',
                ],
                'resource_route_key' => 'product',
                'owner_key' => 'created_by',
                'roles' => ['admin'],  // 문자열 배열도 허용 (scope_type=null 기본값)
            ],
            [
                'identifier' => 'sirsoft-ecommerce.orders.view',
                'name' => [
                    'ko' => '주문 조회',
                    'en' => 'View Orders',
                ],
                'description' => [
                    'ko' => '주문 목록 및 상세 정보를 조회할 수 있습니다',
                    'en' => 'Can view order list and details',
                ],
                'resource_route_key' => 'order',
                'owner_key' => 'user_id',
                'roles' => ['admin', 'sirsoft-ecommerce.manager'],
            ],
            [
                'identifier' => 'sirsoft-ecommerce.categories.view',
                'name' => [
                    'ko' => '카테고리 조회',
                    'en' => 'View Categories',
                ],
                'description' => [
                    'ko' => '카테고리 목록을 조회할 수 있습니다',
                    'en' => 'Can view category list',
                ],
                // resource_route_key/owner_key 생략 = 소유자 개념 없음 (scope 체크 스킵)
                'roles' => ['admin'],
            ],
        ];
    }

    /**
     * 관리자 메뉴 정의 (필요시 오버라이드)
     */
    public function getAdminMenus(): array
    {
        return [
            [
                'name' => [
                    'ko' => '이커머스',
                    'en' => 'Ecommerce',
                ],
                'slug' => 'ecommerce',
                'url' => '/admin/ecommerce',
                'icon' => 'fas fa-shopping-cart',   // 완전한 FA 클래스 — 이미지·SVG 는 메뉴 문서 「메뉴 아이콘 지정」
                'order' => 20,
                'children' => [
                    [
                        'name' => [
                            'ko' => '상품 관리',
                            'en' => 'Product Management',
                        ],
                        'slug' => 'sirsoft-ecommerce-products',
                        'url' => '/admin/ecommerce/products',
                        'icon' => 'fas fa-box',
                        'order' => 1,
                        'permission' => 'sirsoft-ecommerce.products.view',
                    ],
                    [
                        'name' => [
                            'ko' => '주문 관리',
                            'en' => 'Order Management',
                        ],
                        'slug' => 'sirsoft-ecommerce-orders',
                        'url' => '/admin/ecommerce/orders',
                        'icon' => 'fas fa-receipt',
                        'order' => 2,
                        'permission' => 'sirsoft-ecommerce.orders.view',
                    ],
                ],
            ],
        ];
    }

    /**
     * 훅 리스너 목록 (필요시 오버라이드)
     */
    public function getHookListeners(): array
    {
        return [
            \Modules\Sirsoft\Ecommerce\Listeners\ProductCacheInvalidationListener::class,
            \Modules\Sirsoft\Ecommerce\Listeners\OrderNotificationListener::class,
        ];
    }

    /**
     * 모듈 메타데이터 (필요시 오버라이드)
     */
    public function getMetadata(): array
    {
        return [
            'author' => 'sirsoft',
            'license' => 'MIT',
        ];
    }
}
```

---

## ModuleInterface 직접 구현 (레거시)

> **참고**: 특별한 경우가 아니라면 `AbstractModule` 상속을 권장합니다.

`ModuleInterface`를 직접 구현할 경우, 모든 메서드를 직접 구현해야 합니다:

```php
<?php

namespace Modules\Sirsoft\Ecommerce;

use App\Contracts\Extension\ModuleInterface;

class Module implements ModuleInterface
{
    public function getIdentifier(): string
    {
        return 'sirsoft-ecommerce';
    }

    public function getVendor(): string
    {
        return 'sirsoft';
    }

    // ... 모든 메서드 직접 구현 필요
}
```

---

## composer.json (모듈)

### 기본 구조

```json
{
    "name": "modules/sirsoft-ecommerce",
    "description": "E-commerce module for Gnuboard7 platform by sirsoft",
    "type": "library",
    "authors": [
        {
            "name": "sirsoft",
            "email": "contact@sirsoft.com"
        }
    ],
    "require": {
        "php": "^8.2"
    },
    "autoload": {
        "psr-4": {
            "Modules\\Sirsoft\\Ecommerce\\": "src/"
        }
    }
}
```

### 외부 패키지 의존성

모듈이 외부 Composer 패키지를 필요로 하는 경우, `require`에 추가합니다.

```json
{
    "name": "modules/sirsoft-ecommerce",
    "require": {
        "php": "^8.2",
        "stripe/stripe-php": "^13.0",
        "intervention/image": "^3.0"
    },
    "autoload": {
        "psr-4": {
            "Modules\\Sirsoft\\Ecommerce\\": "src/"
        }
    }
}
```

```text
주의: 루트 composer.json에 모듈 패키지 추가 금지
모듈 설치 시 자동으로 composer install 실행 (Phase 4.5)
modules/{identifier}/vendor/ 디렉토리에 독립 설치
수동 설치: php artisan module:composer-install [identifier]
```

- `php`와 `ext-*` 패키지는 composer install 판단에서는 외부 의존성으로 간주되지 않음 (composer install 트리거 안 함)
- 단 `ext-*` 는 **PHP 확장 요구로 검사**된다 — `require.ext-*` 는 필수(서버에 없으면 설치·활성화 차단, 업데이트는 경고만), `suggest.ext-*` 는 권장(값은 사유, 관리자 배지로만 알림). 코어 「선택」 확장(`bcmath`·`gd`·`zlib` 등)이나 목록 밖 확장(`soap` 등)을 쓰면 선언하거나 `function_exists`·`class_exists` 로 가드한다. 상세: [requirements.md §1.8](../requirements.md#18-확장모듈플러그인이-요구하는-php-확장)
- 설치된 패키지는 `vendor_autoloads`를 통해 런타임에 자동 로드됨
- 상세: [extension-manager.md](extension-manager.md) "Composer 의존성 관리" 참조

### Factory/Seeder 사용 시 추가 설정

```
필수: database/factories/ 또는 database/seeders/ 사용 시 autoload 등록
등록하지 않으면 테스트에서 "Class not found" 오류 발생
```

Factory 또는 Seeder를 사용하는 모듈은 **반드시** composer.json에 해당 경로를 등록해야 합니다:

```json
{
    "name": "modules/sirsoft-ecommerce",
    "description": "E-commerce module for Gnuboard7 platform by sirsoft",
    "type": "library",
    "version": "1.0.0",
    "license": "MIT",
    "autoload": {
        "psr-4": {
            "Modules\\Sirsoft\\Ecommerce\\": "src/",
            "Modules\\Sirsoft\\Ecommerce\\Database\\Seeders\\": "database/seeders/",
            "Modules\\Sirsoft\\Ecommerce\\Database\\Factories\\": "database/factories/"
        }
    },
    "require": {
        "php": "^8.2"
    }
}
```

### autoload 설정 후 갱신 (필수)

composer.json 수정 후 반드시 autoload 갱신:

```bash
php artisan extension:update-autoload
```

### 진입 클래스와 자체 vendor (7.1.5~)

- **진입 클래스가 자기 소스 클래스를 상속해도 됩니다.** `module.php` 의 `Module` 이 `AbstractModule` 을 직접 상속하지 않고 자기 PSR-4 네임스페이스의 클래스를 상속·구현하는 구조(예: `final class Module extends \Acme\Foo\Module`)도 설치 마법사·명령줄·관리자 화면 설치에서 지원합니다. 코어는 설치 전 확인에서 `module.json` 만 읽고 `module.php` 를 실행하지 않습니다.
- **`module.php` 에서 자체 `vendor/autoload.php` 를 직접 불러오지 마세요.** 코어가 `bootstrap/cache/autoload-extensions.php` 의 `vendor_autoloads` 로 불러옵니다. 직접 부르던 모듈도 7.1.5 부터는 「Cannot declare class ComposerAutoloaderInit…」 오류가 나지 않지만 불필요합니다.
- 설치가 중간에 끊겨 반쯤 설치된 상태(목록에는 보이지만 동작하지 않음)로 남았으면 `php artisan module:install {식별자} --force` 로 다시 설치합니다.

---

## 화면 컴포넌트 제공

모듈은 자기 화면 컴포넌트를 제공할 수 있다. 소스는 `resources/js/components/{basic,composite,layout}/` 에 두고, 이름은 `{모듈식별자}.{이름}` 으로 등록하며(마크업 태그는 `<sirsoft-ecommerce-product-card>` 처럼 식별자 프리픽스가 붙는다), 등록은 모듈 번들이 스스로 한다.

모듈은 **다른 확장의 컴포넌트를 대체할 수 없다** — 그 권한은 템플릿 전용이다. 자기 컴포넌트를 특정 템플릿에서만 다르게 내려면 `resources/js/components/for/{템플릿식별자}/` 를 쓴다. `resources/js/components/overrides/` 를 두면 audit 이 차단한다.

규약 전문(디렉토리·이름·등록 API·판본 선택·오버라이드 폴백): **[extension-components.md](extension-components.md)**

## 모듈 디렉토리 구조

```
modules/_bundled/sirsoft-ecommerce/
├── module.json                  # 메타데이터 (이름, 버전, 설명 등 SSoT)
├── module.php                    # ModuleInterface 구현
├── LICENSE                      # 라이선스 전문 (MIT)
├── composer.json                 # 오토로딩 + 외부 패키지 의존성 설정 (Git 추적)
├── composer.lock                 # Composer 락 파일 (Git 추적 — vendor-bundle.json 의 composer_lock_sha256 가 이 파일을 검증)
├── vendor-bundle.json            # 번들 메타파일: SHA256, 패키지 목록 (Git 추적)
├── vendor-bundle.zip             # 압축된 vendor 디렉토리 (Git 추적)
├── package.json                 # npm 패키지 정의 (에셋 모듈만)
├── vite.config.ts               # Vite 빌드 설정 (에셋 모듈만)
├── tsconfig.json                # TypeScript 설정 (에셋 모듈만)
├── vendor/                      # Composer 의존성 (자동 생성, gitignore 대상)
├── dist/                        # 프론트엔드 빌드 출력 (에셋 모듈만 — _bundled 은 Git 추적, `*.map` 만 ignore)
│   ├── js/module.iife.js
│   └── css/module.css
├── upgrades/                    # 버전 업그레이드 스텝 (AbstractUpgradeStep 상속 — g7_version >= 7.0.0-beta.5 모듈 의무)
│   ├── Upgrade_1_1_0.php        # 1.1.0 버전 업그레이드 스텝 (extends AbstractUpgradeStep)
│   └── data/                    # 버전별 데이터 스냅샷 — 카탈로그 delta / Applier / Migration 동결
│       └── 1.1.0/
│           ├── manifest.json    # kind → delta JSON 매핑
│           ├── *.delta.json     # added/removed/renamed 시드
│           ├── appliers/        # SnapshotApplier 구현 (버전 namespace)
│           └── migrations/      # DataMigration 구현 (변환/핫픽스, 버전 namespace)
├── config/
│   └── ecommerce.php            # 모듈 설정
├── database/
│   ├── factories/               # 테스트용 Factory
│   ├── migrations/              # 마이그레이션
│   └── seeders/                 # 시더
│       ├── DatabaseSeeder.php   # 메인 시더 (설치 + 조건부 샘플)
│       └── Sample/              # 샘플(개발용) 시더
├── lang/                        # 다국어 파일 (PHP 배열)
│   ├── en/
│   └── ko/
├── resources/                   # 리소스 파일
│   ├── js/                      # 프론트엔드 JS 소스 (에셋 모듈만)
│   │   ├── index.ts             # 엔트리 포인트
│   │   └── handlers/            # 커스텀 핸들러
│   ├── css/                     # CSS 소스 (에셋 모듈만)
│   │   └── main.css
│   ├── lang/                    # 프론트엔드 다국어 (JSON)
│   │   ├── ko.json             # 한국어 프론트엔드 다국어
│   │   └── en.json             # 영어 프론트엔드 다국어
│   ├── layouts/                 # 레이아웃 소스 SSoT = .g7.html 마크업 (짝 .json 은 런타임 계약)
│   │   ├── admin/               # admin 템플릿 레이아웃
│   │   └── user/                # user 템플릿 레이아웃 (선택)
│   ├── routes/                  # 프론트엔드 라우트 정의
│   │   ├── admin.json           # admin 템플릿 전용 라우트
│   │   └── user.json            # user 템플릿 전용 라우트 (선택)
│   └── views/                   # 뷰 파일 (Blade 템플릿 등)
├── src/
│   ├── Contracts/              # 인터페이스
│   ├── Http/                   # HTTP 계층
│   │   ├── Controllers/        # 컨트롤러
│   │   │   └── Api/
│   │   │       └── Admin/
│   │   ├── Requests/           # FormRequest 클래스
│   │   └── Resources/          # API 리소스
│   ├── Listeners/              # 훅 리스너
│   ├── Models/                 # 모델
│   ├── Providers/              # 프로바이더
│   ├── Repositories/           # 리포지토리
│   ├── Seo/                    # SEO Sitemap 기여자, 캐시 무효화 리스너
│   ├── routes/                 # 라우트 (src 하위)
│   │   ├── api.php
│   │   └── web.php
│   └── Services/               # 서비스
└── tests/                       # 테스트 파일
    ├── Feature/                # 기능 테스트
    └── Unit/                   # 단위 테스트
```

### 디렉토리 설명

| 디렉토리 | 설명 |
|----------|------|
| `module.json` | 메타데이터 SSoT (이름, 버전, 설명, 의존성, 라이선스 등) — 버전 제약 정책은 [changelog-rules.md](changelog-rules.md#8-코어-버전-제약-정책) 참조 |
| `module.php` | ModuleInterface 구현 (진입점) |
| `LICENSE` | 라이선스 전문 (MIT 등) — API 엔드포인트 `GET /api/admin/modules/{identifier}/license`로 제공 |
| `composer.json` | PSR-4 오토로딩 + 외부 패키지 의존성 설정 |
| `package.json` | npm 패키지 정의 (에셋 모듈만 해당) |
| `vite.config.ts` | Vite IIFE 빌드 설정 (에셋 모듈만 해당) |
| `vendor/` | Composer 의존성 디렉토리 (자동 생성, gitignore 대상) |
| `dist/` | 프론트엔드 빌드 출력 (에셋 모듈만 해당 — `_bundled` 소스는 Git 추적되는 배포 산출물, `*.map` 만 ignore. 소스 변경 시 `--production` 재빌드 산출물을 함께 커밋한다) |
| `config/` | 모듈별 설정 파일 |
| `database/factories/` | 테스트용 Factory (autoload 등록 필수) |
| `database/migrations/` | 데이터베이스 마이그레이션 |
| `database/seeders/` | 데이터베이스 시더 (autoload 등록 필수). 설치 시더는 루트, 샘플 시더는 `Sample/` 하위 |
| `lang/` | 백엔드 다국어 (PHP 배열) |
| `resources/js/` | 프론트엔드 JS/TS 소스 — 핸들러 정의 등 (에셋 모듈만 해당) |
| `resources/css/` | CSS 소스 (에셋 모듈만 해당) |
| `resources/lang/` | 프론트엔드 다국어 (JSON) |
| `resources/layouts/` | 레이아웃 소스 SSoT `.g7.html` + 짝 런타임 계약 `.json` (admin/, user/ 하위) |
| `resources/routes/admin.json` | admin 템플릿 전용 프론트엔드 라우트 |
| `resources/routes/user.json` | user 템플릿 전용 프론트엔드 라우트 (선택) |
| `src/Http/Controllers/` | 컨트롤러 |
| `src/Http/Requests/` | FormRequest 클래스 |
| `src/Http/Resources/` | API 리소스 |
| `src/Listeners/` | 훅 리스너 |
| `src/Models/` | Eloquent 모델 |
| `src/Repositories/` | 리포지토리 |
| `src/Seo/` | SEO Sitemap 기여자, 캐시 무효화 리스너 |
| `src/Services/` | 비즈니스 로직 서비스 |
| `src/routes/` | API/Web 라우트 |
| `tests/` | 테스트 파일 |

---

## 번들 디렉토리 작업 규칙

```text
필수: 모듈 수정/개발은 _bundled 디렉토리에서만 작업
필수: _bundled 작업 완료 후 반영/검증은 업데이트 프로세스 사용
```

### 개발 워크플로우

```text
1. modules/_bundled/{identifier}/ 에서 코드 수정
2. _bundled에서 직접 테스트 실행으로 검증 (활성 디렉토리 복사 불필요)
3. module.json 버전 올리기
4. php artisan module:update {identifier} 로 활성 디렉토리에 프로덕션 반영
```

### _bundled 직접 테스트 실행

_bundled에서 바로 PHPUnit/Vitest 테스트를 실행할 수 있습니다. `tests/bootstrap.php`가 _bundled 코드를 활성 디렉토리보다 우선 로드합니다.

```bash
# 백엔드 테스트 (_bundled에서 직접 실행)
php vendor/bin/phpunit modules/_bundled/{identifier}/tests
php vendor/bin/phpunit --filter=TestName modules/_bundled/{identifier}/tests

# 프론트엔드 테스트
cd modules/_bundled/{identifier}
powershell -Command "npm run test:run"   # Windows. Linux·macOS 는 npm run test:run
```

> 상세: [testing-guide.md](../testing-guide.md) "_bundled 확장 직접 테스트" 참조

### ModuleTestCase 작성 가이드 — 훅 리스너 등록 (CRITICAL)

```text
⚠️ module.php 가 getHookListeners() 를 선언한 모듈은 ModuleTestCase setUp 에서
   훅 리스너를 수동 등록해야 한다.
```

**왜 필요한가**:

- `ModuleManager::loadModules()` 는 활성 디렉토리(`modules/`) 만 스캔하고 `_bundled/` 는 메타데이터만 로드 (`loadBundledModules`)
- 테스트는 `_bundled/{identifier}/tests` 에서 직접 실행되므로 활성 디렉토리에 모듈이 설치되지 않은 환경
- 결과: `module.php::getHookListeners()` 가 선언한 리스너들이 HookManager 에 자동 등록되지 않음
- `applyFilters()` / `doAction()` 호출 시 등록된 리스너가 없어 default 빈 결과만 반환 → 알림 미발송, 캐시 무효화 누락 등 침묵 회귀 발생

**ModuleTestCase setUp 필수 패턴**:

```php
protected function setUp(): void
{
    parent::setUp();

    // 1. 오토로드 / ServiceProvider / 마이그레이션 / 역할 등 기존 로직
    $this->registerModuleAutoload();
    $this->app->register(\Modules\Vendor\YourModule\Providers\YourServiceProvider::class);
    $this->runModuleMigrationIfNeeded();
    $this->createDefaultRoles();

    // 2. _bundled 모듈 인스턴스 + 훅 리스너 수동 등록 (CRITICAL)
    $this->registerBundledModuleInstance();

    // 3. HookManager 스냅샷 (위 등록도 스냅샷에 포함되어 테스트 간 격리)
    $this->snapshotHookManager();
}

protected function registerBundledModuleInstance(): void
{
    $moduleClass = \Modules\Vendor\YourModule\Module::class;

    if (! class_exists($moduleClass)) {
        require_once $this->getModuleBasePath() . '/module.php';
    }

    $module = new $moduleClass();

    /** @var \App\Extension\ModuleManager $manager */
    $manager = $this->app->make(\App\Extension\ModuleManager::class);

    // ModuleManager.modules 메모리 맵에 인스턴스 주입
    $reflection = new \ReflectionClass($manager);
    $modulesProp = $reflection->getProperty('modules');
    $modulesProp->setAccessible(true);
    $current = $modulesProp->getValue($manager);
    if (! isset($current['vendor-your-module'])) {
        $current['vendor-your-module'] = $module;
        $modulesProp->setValue($manager, $current);
    }

    // module.php 의 getHookListeners() 가 선언한 리스너들을 HookManager 에 등록
    if (method_exists($module, 'getHookListeners')) {
        foreach ($module->getHookListeners() as $listenerClass) {
            if (! class_exists($listenerClass)) {
                continue;
            }
            if (! in_array(\App\Contracts\Extension\HookListenerInterface::class, class_implements($listenerClass), true)) {
                continue;
            }
            try {
                \App\Extension\HookListenerRegistrar::register($listenerClass, 'vendor-your-module');
            } catch (\Throwable $e) {
                // 중복 등록 등 무해한 예외는 무시
            }
        }
    }
}
```

**참조 구현**:

- `modules/_bundled/sirsoft-board/tests/ModuleTestCase.php`
- `modules/_bundled/sirsoft-page/tests/ModuleTestCase.php`

**누락 시 증상**:

- 알림 정의 기반 발송 테스트에서 `Notification::assertSentTo` 가 false 반환
- `extract_data` 필터의 `context.skip` / `related_users` / `data` 가 default 빈 결과로 받아져 정책 gate 무력화
- ActivityLog / Cache 등 리스너 의존 동작이 테스트에서만 미작동

**스냅샷/복원 패턴 필수**:

위 setUp 에서 등록한 훅도 `snapshotHookManager()` 로 캡처되어 `tearDown` 의 `restoreHookManager()` 가 테스트 간 격리를 보장한다. 테스트 본문에서 추가한 훅만 정리되고 setUp 의 훅은 보존된다.

### 왜 활성 디렉토리 직접 수정이 금지되는가?

- 활성 디렉토리는 `.gitignore` 대상 → Git에 변경 기록 불가
- 다음 업데이트 시 `_bundled` 소스로 덮어쓰기 → 직접 수정 사항 유실
- 업데이트 프로세스 미수행 시 마이그레이션/권한 동기화/레이아웃 갱신 누락

### 예외: 초기 개발 (아직 _bundled에 미등록)

```text
✅ 허용: 신규 모듈 초기 개발 시 활성 디렉토리에서 직접 작업
전환점: _bundled에 최초 반영한 이후부터는 반드시 _bundled에서만 작업
```

> 상세: [extension-update-system.md](./extension-update-system.md) "번들 디렉토리 개발 워크플로우" 참조

---

## 코드 변경 시 버전/업그레이드 필수

```text
필수: 모듈 코드를 변경한 경우 버전을 올리고 필요 시 업그레이드 스텝을 작성해야 합니다.
버전 변경 없이 _bundled에 반영하면, 이미 설치된 환경에서 업데이트가 감지되지 않습니다.
```

### 필수 작업

1. **`module.json` 버전 올리기**: `version` 필드를 Semantic Versioning에 따라 증가
2. **`_bundled` 동기화**: `modules/_bundled/{identifier}/` 디렉토리에 변경 사항 반영
3. **업그레이드 스텝 작성** (조건부): DB 스키마/환경설정 구조/데이터 마이그레이션이 필요한 경우

### 업그레이드 스텝 작성 기준

| 변경 유형 | 업그레이드 스텝 필요 | 비고 |
|----------|-------------------|------|
| DB 스키마 변경 | ✅ (+ 마이그레이션) | 컬럼/테이블 구조 변경 |
| 환경설정 구조 변경 | ✅ (SettingsMigrator) | 설정 키 이름/구조 변경 |
| 기존 데이터 변환 | ✅ | 데이터 형식 변환, 기본값 |
| 권한/역할/메뉴 추가·수정 | ❌ (자동 동기화) | Module.php에서 정의 |
| 정적 권한/메뉴 제거 | ✅ (cleanup 명시 호출) | 동적 메뉴/권한 보존 |
| 레이아웃 JSON 변경 | ❌ (자동 갱신) | 업데이트·refresh-layout에서 처리. `module:refresh-layout` 은 7.2.0 부터 운영자가 고친 화면을 유지(keep)하는 것이 기본 — 덮으려면 `--layout-strategy=overwrite`, 미리보기는 `--dry-run`, 화면별 결정은 `--decisions=<파일>` |
| PHP 코드만 변경 | ❌ | 버전만 올리면 됨 |

> 상세: [extension-update-system.md](./extension-update-system.md) "개발자 버전 업데이트 가이드" 참조

---

## SEO 변수 선언 (seoVariables)

모듈이 SEO 메타 데이터(제목/설명)에 동적 변수를 제공하려면 `seoVariables()` 메서드를 오버라이드합니다.

### 오버라이드 시점

- 모듈이 SEO 대상 페이지를 제공하는 경우 (상품 상세, 카테고리 목록 등)
- 모듈 설정의 SEO 템플릿(`seo.meta_{page_type}_title`)에서 `{key}` 변수 치환이 필요한 경우

### 구조

```php
public function seoVariables(): array
{
    return [
        // _common: 모든 page_type에 공통 적용
        '_common' => [
            'site_name' => ['source' => 'core_setting', 'key' => 'general.site_name'],
            'commerce_name' => ['source' => 'setting', 'key' => 'basic_info.shop_name'],
        ],
        // page_type별 변수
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

### 소스 타입

| source | 설명 | 자동 해석 |
|--------|------|----------|
| `setting` | 해당 모듈의 설정 값 | ✅ |
| `core_setting` | 코어 설정 값 | ✅ |
| `query` | URL 쿼리 파라미터 | ✅ |
| `route` | URL 라우트 파라미터 | ✅ |
| `data` | 데이터소스 응답 데이터 (레이아웃 `vars`에서 매핑 필요) | ❌ |

### 레이아웃에서 사용

레이아웃 JSON의 `meta.seo.extensions`에 모듈을 선언하면 `seoVariables()`가 자동 호출됩니다.

```html
<meta>
  <seo page_type="product">
    <extensions>
      <item type="module" id="sirsoft-ecommerce"/>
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
            "extensions": [{ "type": "module", "id": "sirsoft-ecommerce" }],
            "page_type": "product",
            "vars": {
                "product_name": "{{product.data.name ?? ''}}",
                "product_description": "{{product.data.short_description ?? ''}}"
            }
        }
    }
}
```

- `setting`, `core_setting`, `query`, `route` 소스는 SeoRenderer가 자동 해석
- `data` 소스 변수는 `vars`에서 표현식으로 매핑 필요
- 설치 시 `ValidatesSeoVariables` 트레이트가 변수명 고유성 검증

> 상세: [seo-system.md](../backend/seo-system.md) "SEO 변수 시스템" 참조

## 모듈 소유 화면의 SEO

모듈이 `resources/layouts/user/` 에 사용자 레이아웃을 두면 그 화면은 **모듈 소유 화면**이 됩니다. 라우트·DB·레이아웃 편집기는
이 레이아웃을 `{모듈식별자}.{레이아웃}` 전체 이름으로 다루고, 검색봇 렌더도 같은 이름으로 찾습니다(코어 7.1.4+).

- 템플릿의 공통 레이아웃(`_user_base` 등)이 SEO 를 꺼 두었으면, 화면 레이아웃의 `<meta>` 안에서 `<seo :enabled="true">` 로 덮습니다.
- 봇 본문에 데이터를 싣으려면 `<seo>` 안 `<data-sources><item>소스ID</item></data-sources>` 로 봇 렌더 때 호출할 데이터 소스를 고릅니다.
- 봇 캐시를 지울 때는 전체 이름을 씁니다: `php artisan seo:clear --layout={모듈식별자}.{레이아웃}`. 레이아웃 편집기에서 저장·복원하면 그 화면의 봇 캐시는 자동으로 지워집니다.
- 예시: 번들 Hello 모듈의 메모 목록(`/memos`, `user_memo_list`).

```html
<meta title="$t:gnuboard7-hello_module.user.memos.index.title">
  <seo :enabled="true">
    <og type="website" description="$t:gnuboard7-hello_module.user.memos.index.seo_description"/>
    <data-sources><item>memos</item></data-sources>
  </seo>
</meta>
```

> 상세: [seo-system.md](../backend/seo-system.md) "확장 레이아웃 이름 규약" 참조

---

## 관련 문서

- [README.md](./README.md) - 확장 시스템 개요
- [hooks.md](./hooks.md) - 훅 시스템
- [module-routing.md](./module-routing.md) - 모듈 라우트 규칙
- [module-layouts.md](./module-layouts.md) - 모듈 레이아웃 시스템
- [module-assets.md](./module-assets.md) - 모듈 프론트엔드 에셋 시스템
- [module-commands.md](./module-commands.md) - 모듈 Artisan 커맨드
- [module-i18n.md](./module-i18n.md) - 모듈 다국어
- [활동 로그 시스템](../backend/activity-log.md) - 활동 로그 Listener, DescriptionResolver, Per-Item Bulk 로깅 규칙
- [extension-update-system.md](./extension-update-system.md) - 확장 업데이트 시스템
- [permissions.md](./permissions.md) - 권한 시스템
- [menus.md](./menus.md) - 메뉴 시스템
