# 플러그인 개발 가이드

> **관련 문서**: [README.md](README.md) | [extension-manager.md](extension-manager.md) | [hooks.md](hooks.md)

---

## TL;DR (5초 요약)

```text
1. 디렉토리: plugins/vendor-plugin (예: sirsoft-payment)
2. 네임스페이스: Plugins\Vendor\Plugin\
3. AbstractPlugin 상속 권장 (PluginInterface 직접 구현 가능)
4. 필수: plugin.json (메타데이터 SSoT), plugin.php, composer.json
5. getName()/getVersion()/getDescription()은 plugin.json에서 자동 파싱 (하드코딩 불필요)
```

---

## 목차

1. [플러그인 네이밍 규칙](#플러그인-네이밍-규칙)
2. [PluginInterface 구현](#plugininterface-구현)
3. [composer.json 작성법](#composerjson-작성법)
4. [플러그인 디렉토리 구조](#플러그인-디렉토리-구조)
5. [플러그인 설정 시스템](#플러그인-설정-시스템)
6. [설정 레이아웃 파일 시스템](#설정-레이아웃-파일-시스템)
7. [defaults.json과 frontend_schema](#defaultsjson을-통한-설정-기본값-및-프론트엔드-노출-제어)
8. [플러그인 원칙](#플러그인-원칙)

---

## 플러그인 네이밍 규칙

### 디렉토리명

`vendor-plugin` 형식 (GitHub 스타일)

- 소문자 사용
- 하이픈(-): vendor와 plugin 구분
- 언더스코어(_): 플러그인명 내 단어 구분 (선택적)
- 예: `sirsoft-payment`, `sirsoft-daum_postcode`, `johndoe-analytics`

### 네임스페이스

`Plugins\Vendor\Plugin\` 형식

- PascalCase 사용
- 백슬래시(\) 구분
- 예: `Plugins\Sirsoft\Payment\`, `Plugins\Sirsoft\DaumPostcode\`

### 디렉토리명 → 네임스페이스 변환 규칙

```text
필수: 변환 규칙 이해

하이픈(-) → 네임스페이스 구분자(\)
언더스코어(_) → PascalCase 결합

예시:
  sirsoft-payment      → Sirsoft\Payment
  sirsoft-daum_postcode → Sirsoft\DaumPostcode
  vendor-my_plugin_name → Vendor\MyPluginName
```

### Composer 패키지명

`plugins/vendor-plugin`

- 예: `plugins/sirsoft-payment`, `plugins/sirsoft-daum_postcode`

### 네이밍 규칙 요약

| 항목 | 형식 | 예시 |
|------|------|------|
| 디렉토리명 | `vendor-plugin` | `sirsoft-payment`, `sirsoft-daum_postcode` |
| 네임스페이스 | `Plugins\Vendor\Plugin\` | `Plugins\Sirsoft\Payment\`, `Plugins\Sirsoft\DaumPostcode\` |
| Composer | `plugins/vendor-plugin` | `plugins/sirsoft-payment`, `plugins/sirsoft-daum_postcode` |

### 식별자 검증 규칙

모듈/플러그인/템플릿 공통 식별자 검증 규칙은 [extension-manager.md](./extension-manager.md#식별자-검증-규칙-validextensionidentifier)를 참조하세요.

---

## PluginInterface 구현

### 기본 구조

**중요**: plugin.php는 **루트 레벨**에 위치 (src/ 내부 아님)

```php
<?php

namespace Plugins\Sirsoft\Payment;

use App\Contracts\Extension\PluginInterface;

class Plugin implements PluginInterface
{
    /**
     * 플러그인 고유 식별자 반환 (vendor-plugin 형식)
     */
    public function getIdentifier(): string
    {
        return 'sirsoft-payment';
    }

    /**
     * 벤더/개발자명 반환
     */
    public function getVendor(): string
    {
        return 'sirsoft';
    }

    /**
     * 플러그인명 반환 (표시용)
     */
    public function getName(): string
    {
        return 'Payment';
    }

    /**
     * 플러그인 버전 반환
     */
    public function getVersion(): string
    {
        return '1.0.0';
    }

    /**
     * 플러그인 설명 반환
     */
    public function getDescription(): string
    {
        return '결제 게이트웨이 플러그인';
    }

    /**
     * 플러그인 설치
     */
    public function install(): bool
    {
        // 설치 로직
        return true;
    }

    /**
     * 플러그인 제거
     */
    public function uninstall(): bool
    {
        // 제거 로직
        return true;
    }

    /**
     * 플러그인 활성화
     */
    public function activate(): bool
    {
        return true;
    }

    /**
     * 플러그인 비활성화
     */
    public function deactivate(): bool
    {
        return true;
    }

    /**
     * 플러그인이 의존하는 모듈/플러그인
     */
    public function getDependencies(): array
    {
        return [
            'sirsoft-ecommerce' => '>=1.0.0',  // vendor-module 형식
        ];
    }

    /**
     * 훅 리스너 목록
     */
    public function getHookListeners(): array
    {
        return [
            \Plugins\Sirsoft\Payment\Listeners\PaymentProcessListener::class,
        ];
    }
}
```

### manifest 자동 파싱 메서드 (오버라이드 불필요)

`plugin.json`에서 자동으로 값을 읽어오는 메서드입니다. 하드코딩 오버라이드가 불필요합니다.

| 메서드 | 반환 타입 | 소스 (plugin.json) | 기본값 |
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

> **`license` 필드**: `plugin.json`에 `"license": "MIT"` 등의 라이선스 정보를 포함합니다. `getLicense()` 메서드로 값을 읽으며, API 리소스의 `license` 필드로 노출됩니다. 또한 각 플러그인 루트에 `LICENSE` 파일을 포함하여 라이선스 전문을 제공해야 합니다.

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

`plugin.json` 에 `"hidden": true` 를 설정하면 관리자 UI 의 플러그인 목록에서 기본 제외됩니다. 학습용 샘플 플러그인, 내부 운영 전용 플러그인을 일반 사용자에게 감출 때 사용합니다.

- 제외 대상: 관리자 UI (`GET /api/admin/plugins` 기본 응답)
- 제외 대상 아님: artisan CLI (`plugin:list`, `plugin:install`, `plugin:activate` 등), 설치/제거/업데이트 감지
- 슈퍼관리자는 "숨김 포함" 토글로 일시 조회 가능 (`?include_hidden=1`)
- artisan CLI 에서도 기본 목록에서는 숨기고, `php artisan plugin:list --hidden` 으로 숨김 포함 목록을 조회할 수 있습니다
- 사용 사례: 학습용 샘플 플러그인(예: `gnuboard7-hello_plugin`), 내부 전용 연동 플러그인

### 자동 추론 메서드 (final - 오버라이드 불가)

| 메서드 | 반환 타입 | 설명 |
|--------|----------|------|
| `getIdentifier()` | `string` | 디렉토리명에서 자동 추론 (예: `sirsoft-payment`) |
| `getVendor()` | `string` | `plugin.json` 의 `vendor` 필드를 우선 사용. 값이 없으면 디렉토리명의 첫 단어로 폴백 (예: `sirsoft`) |

### 기본값 제공 메서드 (필요시 오버라이드)

| 메서드 | 기본값 | 설명 |
|--------|--------|------|
| `install()` | `true` | 설치 로직 |
| `uninstall()` | `true` | 제거 로직 — 데이터 보존 제거에서도 매번 불린다 ([제거 훅](#제거-훅-uninstall-과-uninstalldata-720)) |
| `uninstallData()` | 빈 동작 | 「데이터도 함께 삭제」를 고른 제거에서만 부르는 데이터 정리 (7.2.0+, [제거 훅](#제거-훅-uninstall-과-uninstalldata-720)) |
| `activate()` | `true` | 활성화 로직 |
| `deactivate()` | `true` | 비활성화 로직 |
| `getDynamicTables()` | `[]` | 런타임 동적 생성 테이블 목록 (언인스톨 시 Manager가 삭제) |
| `getDynamicPermissionIdentifiers()` | `[]` | 런타임 생성 권한 식별자 — stale cleanup 보존 대상 |
| `getDynamicRoleIdentifiers()` | `[]` | 런타임 생성 역할 식별자 — stale cleanup 보존 대상 |
| `getDependencies()` | `[]` | 의존하는 모듈/플러그인 목록 |
| `getComputedSettingKeys()` | `[]` | 매번 계산하는 설정 키 — 저장·설치 시드하지 않고 읽을 때 실시간 값 (7.1.3+, [계산값 키](#계산값-키-getcomputedsettingkeys-713)) |
| `getHookListeners()` | `[]` | 훅 리스너 클래스 목록 |
| `getMiddleware()` | `[]` | 확장 미들웨어 선언 (self-gate targets) — `{class, groups, timing?, targets}` ([middleware.md](../backend/middleware.md)) |
| `getBenchmarkProfiles()` | `[]` | 성능 계측 대상 선언 (`g7:bench` 가 수집) — 목록/화면/쓰기/배치 4축 ([benchmark.md](../backend/benchmark.md)) |
| `getAnalyticsGoals()` | `[]` | 방문자 통계 전환(목표) 선언 — 선언된 목표만 기록된다 ([analytics-extension-points.md](analytics-extension-points.md)) |
| `getAnalyticsDimensions()` | `[]` | 방문자 통계 분류 기준(dimension) 선언 — 선언된 분류 기준의 값만 원장·집계에 남는다 ([analytics-extension-points.md](analytics-extension-points.md)) |
| `upgrades()` | `[]` | 업그레이드 스텝 (`upgrades/` 디렉토리 자동 발견). **`g7_version >= 7.0.0-beta.5` 인 플러그인은 신규 step 이 `AbstractUpgradeStep` 상속 의무** ([upgrade-step-guide §13](upgrade-step-guide.md)) — 미상속 시 `PluginManager::runUpgradeSteps` 가 `RuntimeException` throw |

> **동적 식별자 보존 규칙**: `Permission::updateOrCreate()` / `Role::firstOrCreate()` 등으로 런타임에 생성한 엔티티는 업데이트 시 `cleanupStalePluginEntries` 에 의해 "정적 정의에 없는 고아 레코드" 로 판정되어 삭제될 위험이 있습니다. 이를 방지하려면 동적 식별자 목록을 위 3개 훅에서 반환하세요 — 정적 정의 + 동적 식별자가 병합된 expected 목록을 기준으로 판정되어 보존됩니다. 상세는 [extension-update-system.md](extension-update-system.md) 참조.

### 제거 훅: uninstall() 과 uninstallData() (7.2.0+)

제거는 운영자가 「데이터도 함께 삭제」를 골랐는지(`plugin:uninstall --delete-data`, 화면의 같은 옵션)에 따라 두 갈래로 나뉜다. `PluginManager` 가 부르는 순서는 다음과 같다.

| 단계 | 데이터 보존 제거 | 데이터도 함께 삭제 |
|------|------------------|--------------------|
| 1. 동적 테이블 삭제·마이그레이션 롤백 | — | ✅ (트랜잭션 밖) |
| 2. `uninstall()` | ✅ | ✅ |
| 3. 권한·역할 삭제 | — | ✅ 코어 |
| 4. 메뉴 삭제 | — | ✅ 코어 (운영자가 만든 자식 메뉴는 남긴다) |
| 5. `uninstallData()` | — | ✅ |
| 6. 본인확인 정책·항목 선언·알림 정의/템플릿·스케줄 삭제 | — | ✅ 코어 |
| 7. 레이아웃·플러그인 행 삭제 | ✅ | ✅ |

- `uninstall()` 은 **모든 제거에서** 불린다. 데이터를 남기는 제거에서도 돌기 때문에, 운영자가 다시 설치했을 때 이어 써야 할 것(메뉴, 운영자가 고친 템플릿, 코어 행에 적재한 값)을 여기서 지우면 안 된다. 다시 설치하면 되살아나는 것(캐시, 임시 파일 등)만 정리한다.
- 플러그인이 **코어 행에 더한 데이터**(예: 코어 알림 정의에 붙인 자기 채널 템플릿)와, 운영자가 「데이터도 함께 삭제」를 골랐을 때만 사라져야 하는 것은 `uninstallData()` 에서 지운다.
- 메뉴·권한·역할·본인확인 정책·항목 선언·알림 정의·스케줄은 코어가 데이터 삭제 경로에서만 지우므로 플러그인이 다시 지우지 않는다. 특히 **메뉴를 `uninstall()` 에서 지우지 않는다** — 데이터 보존 제거에서도 메뉴가 사라진다.
- `uninstallData()` 가 불릴 때는 1단계에서 플러그인 자체 테이블이 이미 롤백돼 있다. 자기 테이블을 읽어야 하는 정리는 `getDynamicTables()`·마이그레이션 `down()` 으로 옮긴다.

```php
public function uninstallData(): void
{
    // 코어 알림 정의에 더한 이 플러그인 채널(sms·alimtalk)의 템플릿과 definitions.channels 항목을 걷어낸다 —
    // 코어 행이라 마이그레이션 롤백으로 지워지지 않는다
    $this->cleanupChannelContributions();
}
```

실제 구현은 `plugins/_bundled/sirsoft-message_bizppurio/plugin.php` 의 `uninstallData()` 를 참고한다 (템플릿 삭제는 코어 `NotificationSyncHelper::cleanupStaleTemplates()` 를 쓴다).

---

## composer.json 작성법

**중요**: autoload에 `["src/", "./"]` 포함 (루트의 plugin.php 로딩을 위해)

```json
{
    "name": "plugins/sirsoft-payment",
    "description": "Payment gateway plugin for Gnuboard7 platform by sirsoft",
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
            "Plugins\\Sirsoft\\Payment\\": ["src/", "./"]
        }
    }
}
```

### autoload 설정 상세

```json
"autoload": {
    "psr-4": {
        "Plugins\\Sirsoft\\Payment\\": ["src/", "./"]
    }
}
```

- `"src/"`: src 디렉토리 내 클래스 로딩
- `"./"`: 루트의 plugin.php 로딩

### 진입 클래스와 자체 vendor (7.1.5~)

- **진입 클래스가 자기 소스 클래스를 상속해도 됩니다.** `plugin.php` 의 `Plugin` 이 `AbstractPlugin` 을 직접 상속하지 않고 자기 PSR-4 네임스페이스의 클래스를 상속·구현하는 구조(예: `final class Plugin extends \Acme\Foo\Plugin`)도 설치 마법사·명령줄·관리자 화면 설치에서 지원합니다. 코어는 설치 전 확인에서 `plugin.json` 만 읽고 `plugin.php` 를 실행하지 않습니다.
- **`plugin.php` 에서 자체 `vendor/autoload.php` 를 직접 불러오지 마세요.** 코어가 `bootstrap/cache/autoload-extensions.php` 의 `vendor_autoloads` 로 불러옵니다. 직접 부르던 플러그인도 7.1.5 부터는 「Cannot declare class ComposerAutoloaderInit…」 오류가 나지 않지만 불필요합니다.
- 설치가 중간에 끊겨 반쯤 설치된 상태(목록에는 보이지만 동작하지 않음)로 남았으면 `php artisan plugin:install {식별자} --force` 로 다시 설치합니다.

### PHP 확장 요구 선언

코어 기준 「선택」 PHP 확장(`bcmath`·`gd`·`zlib` 등)이나 코어 목록 밖 확장(`soap` 등)을 쓰면 composer.json 에 선언한다.
`composer install` 판단에서는 `ext-*` 를 무시하지만, 코어가 설치·활성화·업데이트 때 이 선언을 검사하고 관리자 화면·README 에 표시한다.

```json
{
    "require": { "php": "^8.2", "ext-openssl": "*" },
    "suggest": { "ext-soap": "모바일 결제(SmartPhone Pay) 승인키 발급에 필요" }
}
```

- `require.ext-*`: 필수 — 서버에 없으면 설치·활성화를 막는다(업데이트는 경고만).
- `suggest.ext-*`: 권장 — 일부 기능에만 필요할 때. 막지 않고 「권장 PHP 확장: 이름(미설치)」 배지만 표시한다. 값은 사유 문장이다.
- `suggest` 로 선언한 확장을 쓰는 코드는 `class_exists`·`function_exists` 로 가드하고, 없을 때 고객에게는 일반 문구를, 로그에는 원인을 남긴다.

상세: [requirements.md §1.8](../requirements.md#18-확장모듈플러그인이-요구하는-php-확장)

---

## 화면 컴포넌트 제공

플러그인도 모듈과 같은 방식으로 자기 화면 컴포넌트를 제공한다. 소스는 `resources/js/components/{basic,composite,layout}/`, 이름은 `{플러그인식별자}.{이름}`(마크업 태그에 식별자 프리픽스 필수), 등록은 플러그인 번들이 스스로 한다.

플러그인은 **다른 확장의 컴포넌트를 대체할 수 없다** — 그 권한은 템플릿 전용이다. 자기 컴포넌트의 특정 템플릿 전용 판본은 `resources/js/components/for/{템플릿식별자}/` 에 둔다.

규약 전문: **[extension-components.md](extension-components.md)**

## 플러그인 디렉토리 구조

```text
plugins/_bundled/sirsoft-payment/
├── plugin.json                  # 메타데이터 (이름, 버전, 설명 등 SSoT)
├── plugin.php                    # PluginInterface 구현 (루트)
├── LICENSE                      # 라이선스 전문 (MIT)
├── composer.json                 # PSR-4 오토로딩 + 외부 패키지 의존성 (Git 추적)
├── composer.lock                 # Composer 락 파일 (Git 추적 — vendor-bundle.json 의 composer_lock_sha256 가 이 파일을 검증)
├── vendor-bundle.json            # 번들 메타파일: SHA256, 패키지 목록 (Git 추적)
├── vendor-bundle.zip             # 압축된 vendor 디렉토리 (Git 추적)
├── vendor/                      # Composer 의존성 (자동 생성, gitignore 대상)
├── upgrades/                    # 버전 업그레이드 스텝 (AbstractUpgradeStep 상속 — g7_version >= 7.0.0-beta.5 플러그인 의무)
│   ├── Upgrade_1_1_0.php        # 1.1.0 버전 업그레이드 스텝 (extends AbstractUpgradeStep)
│   └── data/                    # 버전별 데이터 스냅샷 — 카탈로그 delta / Applier / Migration 동결
│       └── 1.1.0/
│           ├── manifest.json    # kind → delta JSON 매핑
│           ├── *.delta.json     # added/removed/renamed 시드
│           ├── appliers/        # SnapshotApplier 구현 (버전 namespace)
│           └── migrations/      # DataMigration 구현 (변환/핫픽스, 버전 namespace)
├── config/                      # 플러그인 설정
│   ├── payment.php
│   └── settings/
│       └── defaults.json        # 기본값 + frontend_schema (선택)
├── database/
│   ├── migrations/              # 마이그레이션
│   └── seeders/                 # 시더
│       └── Sample/              # 샘플(개발용) 시더
├── resources/
│   ├── lang/                    # 다국어 파일
│   │   ├── ko.json
│   │   └── en.json
│   └── layouts/                 # 레이아웃 파일
│       └── admin/               # 관리자 레이아웃 (admin 템플릿 등록)
│           ├── plugin_settings.g7.html  # 설정 페이지 레이아웃 (소스 SSoT)
│           └── plugin_settings.json     # 짝 런타임 계약 (`layout:decompile --sync` 로 굽는다 — 소스가 없을 때의 대체 경로)
├── src/
│   ├── Listeners/              # 이벤트(훅)를 처리하는 리스너
│   └── Providers/              # 서비스 컨테이너에 기능을 등록하는 프로바이더
└── tests/                       # 테스트 파일
    ├── Feature/                # 기능 테스트
    └── Unit/                   # 단위 테스트
```

### 디렉토리 설명

| 디렉토리 | 설명 |
|----------|------|
| `plugin.json` | 메타데이터 SSoT (이름, 버전, 설명, 의존성, 라이선스 등) — 버전 제약 정책은 [changelog-rules.md](changelog-rules.md#8-코어-버전-제약-정책) 참조 |
| `plugin.php` | PluginInterface 구현 파일 (루트에 위치) |
| `LICENSE` | 라이선스 전문 (MIT 등) — API 엔드포인트 `GET /api/admin/plugins/{identifier}/license`로 제공 |
| `composer.json` | PSR-4 오토로딩 + 외부 패키지 의존성 설정 |
| `vendor/` | Composer 의존성 디렉토리 (자동 생성, gitignore 대상) |
| `config/` | 플러그인 전용 설정 파일 |
| `config/settings/defaults.json` | 기본값 + frontend_schema 정의 (선택) |
| `database/migrations/` | 플러그인 마이그레이션 파일 |
| `database/seeders/` | 플러그인 시더 파일 |
| `resources/lang/` | 다국어 JSON 파일 (ko.json, en.json) |
| `resources/layouts/admin/` | 설정 페이지 레이아웃 — `plugin_settings.g7.html`(소스 SSoT) + 짝 `plugin_settings.json`(런타임 계약) |
| `src/Listeners/` | 훅 이벤트 리스너 클래스 |
| `src/Providers/` | 서비스 프로바이더 클래스 |
| `tests/` | 테스트 파일 (Feature/Unit) |

---

> 결제·본인인증처럼 외부로 콜백·웹훅 주소를 보내는 플러그인은 그 주소를 `url()`·`redirect('/x')` 가 아니라 `SiteUrl::absolute()` 로 만든다. 결제 성공·실패 화면처럼 **회원이 브라우저로 여는 결과 화면**으로 리다이렉트할 때는 `ScreenUrl::toAbsolute()`(또는 화면 키 `ScreenUrl::absolute()`)로 만든다 — 환경설정 「사용자 화면 URL」(외부 화면)을 따라야 한다(7.2.0+). [routing.md 「절대 URL 은 사이트 주소로 만든다」](../backend/routing.md#절대-url-은-사이트-주소로-만든다), [개발자 화면 가이드 5절](../custom-development.md#5-화면-주소-키와-주소-필터).

## 서비스 프로바이더 작성

모든 플러그인 ServiceProvider 는 `App\Extension\BasePluginServiceProvider` 를 상속한다. Laravel 기본 `ServiceProvider` 를 직접 상속하면 Repository / Storage / Cache 자동 바인딩과 다국어 로드를 직접 구현해야 하며, 글로벌 컨테이너 바인딩 누수 결함의 위험이 발생한다.

### 표준 구조

```php
namespace Plugins\Vendor\Foo\Providers;

use App\Extension\BasePluginServiceProvider;
use Plugins\Vendor\Foo\Repositories\FooRepository;
use Plugins\Vendor\Foo\Repositories\FooRepositoryInterface;
use Plugins\Vendor\Foo\Services\FooService;

class FooPluginServiceProvider extends BasePluginServiceProvider
{
    /** 플러그인 식별자 (manifest 와 일치) */
    protected string $pluginIdentifier = 'vendor-foo';

    /** Repository 인터페이스 ↔ 구현체 매핑 */
    protected array $repositories = [
        FooRepositoryInterface::class => FooRepository::class,
    ];

    /** CacheInterface 가 필요한 서비스 (contextual binding) */
    protected array $cacheServices = [
        FooService::class,
    ];

    /** StorageInterface 가 필요한 서비스 (contextual binding) */
    protected array $storageServices = [
        // FooFileService::class,
    ];
}
```

`register()` / `boot()` 오버라이드가 필요한 경우 `parent::register()` / `parent::boot()` 를 먼저 호출한 뒤 추가 로직을 작성한다.

### 금지 사항

- **글로벌 `CacheInterface` / `StorageInterface` 바인딩 재정의 금지** — `$this->app->singleton(CacheInterface::class, ...)` 또는 `app()->bind(StorageInterface::class, ...)` 는 코어/타 확장 도메인을 누수시킨다. 자동 검증이 자동 차단한다.
- **인라인 contextual binding 복제 금지** — `$this->app->when([X::class])->needs(StorageInterface::class)->give(...)` 패턴을 직접 작성하지 말고 `$storageServices` 배열에 등록한다.
- **Listener 의 동적 인스턴스 생성에서 `app(CacheInterface::class)` 직접 호출 금지** — `app()->makeWith(MyService::class, [...])` 로 컨테이너 해석에 위임해야 contextual binding 이 적용된다.
- **HTTP Kernel 미들웨어 그룹 직접 조작 금지** — SP `boot()` 에서 `HttpKernel::append/prepend/pushMiddlewareToGroup()` / `aliasMiddleware()`, 또는 라우트 파일에서 자기 `Http\Middleware\` FQCN 을 `->middleware(Foo::class)` 로 부착하지 않는다. 대신 `Plugin::getMiddleware()` 로 미들웨어와 부착 대상(targets)을 선언하면 코어 self-gate 게이트가 요청 시점에 실행한다. 자동 검증이 자동 차단한다. 상세: [docs/backend/middleware.md "확장 미들웨어 선언 (self-gate)"](../backend/middleware.md#확장-미들웨어-선언-self-gate).

상세: [cache-driver.md `## 확장에서 cache 바인딩`](cache-driver.md)

---

## 플러그인 설정 시스템

플러그인이 관리자 설정 UI를 제공하려면 `AbstractPlugin`을 상속하고 설정 관련 메서드를 구현합니다.

### AbstractPlugin 상속 (권장)

> **참고**: `getName()`, `getVersion()`, `getDescription()`은 `plugin.json`에서 자동 파싱되므로 오버라이드가 불필요합니다.

```php
<?php

namespace Plugins\Sirsoft\DaumPostcode;

use App\Extension\AbstractPlugin;

class Plugin extends AbstractPlugin
{
    // getName(), getVersion(), getDescription()은 plugin.json에서 자동 파싱
    // 별도 오버라이드 불필요

    /**
     * 플러그인 설정 스키마 반환
     *
     * 관리자 설정 페이지 UI를 동적으로 생성하는 데 사용됩니다.
     */
    public function getSettingsSchema(): array
    {
        return [
            'display_mode' => [
                'type' => 'enum',
                'options' => ['popup', 'layer'],
                'default' => 'layer',
                'label' => [
                    'ko' => '표시 방식',
                    'en' => 'Display Mode',
                ],
                'hint' => [
                    'ko' => '주소 검색 창을 표시하는 방식을 선택합니다.',
                    'en' => 'Select how to display the address search window.',
                ],
                'required' => false,
            ],
            'popup_width' => [
                'type' => 'integer',
                'default' => 500,
                'label' => [
                    'ko' => '팝업 너비 (px)',
                    'en' => 'Popup Width (px)',
                ],
                'required' => false,
            ],
        ];
    }

    /**
     * 플러그인 설정 기본값 반환
     */
    public function getConfigValues(): array
    {
        return [
            'display_mode' => 'layer',
            'popup_width' => 500,
        ];
    }
}
```

### 설정 스키마 필드 타입

| 타입 | 설명 | 추가 속성 |
|------|------|----------|
| `string` | 텍스트 입력 | `sensitive`: 민감 정보 마스킹 |
| `integer` | 숫자 입력 | `min`, `max` |
| `boolean` | 체크박스 | - |
| `enum` | 선택 박스 | `options`: 선택지 배열 |

### 설정 스키마 공통 속성

| 속성 | 타입 | 설명 |
|------|------|------|
| `type` | `string` | 필드 타입 (필수) |
| `default` | `mixed` | 기본값 |
| `label` | `array` | 다국어 레이블 (`ko`, `en`) |
| `hint` | `array` | 다국어 힌트 텍스트 |
| `required` | `bool` | 필수 여부 (기본: false) |
| `sensitive` | `bool` | 민감 정보 여부 (마스킹, 암호화) |
| `readonly` | `bool` | 읽기 전용 여부 |

### 설정 API 엔드포인트

플러그인 설정은 다음 API를 통해 관리됩니다:

| 메서드 | 엔드포인트 | 설명 |
|--------|-----------|------|
| GET | `/api/admin/plugins/{identifier}/settings` | 설정 조회 |
| PUT | `/api/admin/plugins/{identifier}/settings` | 설정 저장 |
| GET | `/api/admin/plugins/{identifier}/settings/layout` | 설정 UI 레이아웃 |

### defaults.json을 통한 설정 기본값 및 프론트엔드 노출 제어

플러그인도 모듈과 동일하게 `config/settings/defaults.json`을 통해 기본값을 정의하고, `frontend_schema`로 `window.G7Config.plugins`에 노출할 설정을 제어할 수 있습니다.

**파일 경로**: `plugins/{identifier}/config/settings/defaults.json`

```json
{
  "_meta": {
    "version": "1.0.0",
    "description": "플러그인 환경설정"
  },
  "defaults": {
    "display_mode": "layer",
    "popup_width": 500,
    "popup_height": 600,
    "api_secret": "sk_xxx"
  },
  "frontend_schema": {
    "display_mode": { "expose": true },
    "popup_width": { "expose": true },
    "popup_height": { "expose": true },
    "api_secret": { "expose": false }
  }
}
```

#### frontend_schema 동작 규칙

| 조건                                              | 동작                                                  |
|---------------------------------------------------|-------------------------------------------------------|
| `defaults.json`에 `frontend_schema` 있음          | 스키마 기반 필터링 (`expose: true`만 G7Config에 노출) |
| `defaults.json` 없거나 `frontend_schema` 비어있음 | 기존 동작 유지 (`sensitive: true`만 제외)             |

#### 카테고리 구조 설정에서의 필터링

카테고리 구조 설정을 사용하는 플러그인은 카테고리/필드 레벨로 제어할 수 있습니다:

```json
{
  "frontend_schema": {
    "general": {
      "expose": true,
      "fields": {
        "site_name": { "expose": true },
        "secret_key": { "expose": false }
      }
    },
    "internal": { "expose": false }
  }
}
```

- `expose: false`인 카테고리 → 해당 카테고리 전체 미노출
- `expose: true` + `fields` 정의 → 필드별 제어
- `expose: true` + `fields` 없음 → 카테고리 전체 노출

#### 설정 초기화 우선순위

플러그인 설치 시 `initializePluginSettings()`에서 다음 순서로 기본값을 결정합니다:

1. `defaults.json`의 `defaults` 섹션 (1순위)
2. `getConfigValues()` 반환값 중 **설정 스키마(`getSettingsSchema()`)에 있는 키만** (하위 호환성, 7.1.3+)
3. 어느 경로든 계산값 키(`getComputedSettingKeys()`)는 빼고 쓴다 (7.1.3+)
4. 빈 값이면 초기화 스킵

```text
하위 호환성: defaults.json이 없는 기존 플러그인은 기존 동작을 유지합니다.
✅ 권장: 새 플러그인은 defaults.json + frontend_schema를 사용하세요.
```

#### 업데이트 때 새 기본값의 유입 (코어 7.2.2~)

새 버전이 `defaults` 에 더한 항목(목록 원소·구조체 키)은 업데이트 때 코어가 운영자가 저장한 설정에 3자 병합으로 넣습니다. 운영자가 지운 항목은 되살리지 않으므로, 새 기본 항목을 업그레이드 스텝(`SettingsMigrator`)으로 끼우지 않습니다 — 스텝은 키 이름·값 모양을 바꾸는 이전에만 씁니다.

어떤 칸을 항목 단위로 합치지 않고 통째로 비교하려면 `_meta.merge` 에 `{"키": "replace"}` 를 적습니다. 플러그인은 설정이 한 묶음이라 경로가 **`키`** 입니다(모듈은 `카테고리.키`). 규칙 전체는 [모듈 환경설정 시스템](module-settings.md)의 10절 「새 버전 기본값의 유입」을 따릅니다.

> 7.1.3 전에는 `defaults` 절이 없을 때 `getConfigValues()` 전체를 설정 파일에 썼다. 설치 시점의 고정 기본값·계산값이 파일에 굳어 이후 기본값 변경·실시간 값을 덮었다. 읽기는 늘 `getConfigValues()` 위에 저장값을 병합하므로, 스키마 밖 키는 파일에 없어도 기본값으로 읽힌다.

### 계산값 키 (getComputedSettingKeys, 7.1.3+)

`getConfigValues()` 가 요청마다 계산해 돌려주는 값(다른 확장의 훅 결과, 세션 쿠키 이름처럼 환경에서 읽는 값)은 저장하면 안 된다. 이런 키를 `getComputedSettingKeys()` 로 선언한다(`AbstractPlugin`·`AbstractModule` 공통, 기본 `[]`).

```php
public function getComputedSettingKeys(): array
{
    // 도트 표기 가능
    return ['provided_keys', 'locked.cookie'];
}
```

| 시점 | 코어 동작 |
|------|----------|
| 설치 | 설정 파일에 쓰지 않는다 |
| 저장 | 저장 요청에서 빼고, 기존 파일에 남아 있던 값도 뺀다 |
| 읽기 | 파일에 값이 남아 있어도 무시하고 늘 `getConfigValues()` 의 실시간 값을 쓴다 |

선언하지 않으면 설치 시점의 값이 파일에 굳어 이후 실시간 값을 영원히 덮는다. 이미 굳은 값이 있는 사이트는 읽기에서 무시되지만, 파일을 정리하려면 업그레이드 스텝에서 해당 키를 지운다.

### 설치 시더·부분 실패 경고 (7.1.3+)

플러그인도 모듈과 같은 규칙을 따른다 — [모듈 개발 기초 — 설치 시더 규칙](module-basics.md#설치-시더-규칙-713) (프로바이더 선등록, 시더 실패 = 설치 실패·새 설치 되돌림), [부분 실패를 경고로 알리는 방법](module-basics.md#부분-실패를-경고로-알리는-방법-lifecyclewarnings-713) (`LifecycleWarnings` + `class_exists` 가드).

### 플러그인이 제공하는 훅 정의

외부 연동 플러그인은 다른 모듈/플러그인이 구독할 수 있는 훅을 정의할 수 있습니다:

```php
/**
 * 플러그인이 제공하는 훅 정보 반환
 */
public function getHooks(): array
{
    return [
        [
            'name' => 'gnuboard7-hello_plugin.log.written',
            'type' => 'action',
            'description' => [
                'ko' => 'Hello 플러그인이 로그 파일에 기록을 남긴 직후 실행되는 액션 훅',
                'en' => 'Action hook executed right after Hello Plugin writes a log entry',
            ],
            'parameters' => [
                'message' => 'string - 기록된 메시지',
                'context' => 'array - 기록 시점의 부가 컨텍스트',
            ],
        ],
    ];
}
```

---

## 설정 레이아웃 파일 시스템

플러그인 설정 UI는 레이아웃 소스(`plugin_settings.g7.html`)로 정의합니다. `AbstractPlugin`의 `getSettingsLayout()` 은 소스 `.g7.html` 을 먼저 찾고, 없으면 짝 JSON(`plugin_settings.json`)을 찾아 그 경로를 돌려줍니다 — 둘 중 하나가 있으면 자동으로 설정 UI 를 제공합니다(코어 관리자 화면 `/admin/plugins/{identifier}/settings`).

### 핵심 원칙

```text
필수: 설정 UI는 resources/layouts/admin/plugin_settings.g7.html 로 작성 (PHP 코드에 하드코딩 금지)
권장: 짝 plugin_settings.json 도 `php artisan layout:decompile <경로> --sync` 로 구워 둔다 — 편집기·검증 도구가 짝을 읽고,
      JSON 우선 설치 플래그를 켠 환경에서는 짝이 먼저 쓰인다(소스를 고쳤는데 짝을 안 구우면 낡은 화면이 나온다)
✅ 필수: 템플릿 오버라이드 우선순위 준수
```

### 레이아웃 파일 경로

소스 파일: `plugins/{identifier}/resources/layouts/admin/plugin_settings.g7.html`
런타임 계약(짝): `plugins/{identifier}/resources/layouts/admin/plugin_settings.json`

마크업 문법은 [layout-markup.md](../frontend/layout-markup.md), 산출 JSON 의 키 계약은 [layout-json.md](../frontend/layout-json.md) 를 따른다.

`getSettingsLayout()` 은 DB 설치 레이아웃과 달리 파일을 직접 읽는다. 후보 순서는 레이아웃 설치와 같은 규약(소스 `.g7.html` → 짝 `.json`)이다.

```php
// AbstractPlugin 기본 구현 (요지)
public function getSettingsLayout(): ?string
{
    $base = $this->getPluginPath().'/resources/layouts/admin/plugin_settings';

    // 소스(.g7.html) 우선, 없으면 짝(.json) — JSON 우선 설치 플래그면 순서가 바뀐다
    foreach ($this->layoutSourceCandidates($base.'.json') as $candidate) {
        if (file_exists($candidate['path'])) {
            return $candidate['path'];
        }
    }

    return null;
}

// hasSettings()는 레이아웃 파일 존재 여부로 판단
public function hasSettings(): bool
{
    return $this->getSettingsLayout() !== null;
}
```

### 플러그인 사용자 화면과 라우트

플러그인의 `resources/layouts/user/` 화면은 활성 사용자 템플릿에 등록되지만, 플러그인 라우트(플러그인 `resources/` 폴더의 `routes.json`)는 **관리자 템플릿에만** 병합됩니다. 고객이 플러그인 사용자 화면에 들어오게 하려면 공개 필터 `core.routes.filter_merged` 로 사용자 템플릿 라우트를 주입해야 합니다(필터는 병합 라우트 · 템플릿 종류 · 템플릿 식별자를 받습니다). 화면 이름은 `{플러그인 식별자}.{layout_name}` 입니다.

`php artisan layout:check-installed` 가 어느 활성 사용자 템플릿 라우트에도 연결되지 않은 플러그인 사용자 화면을 「라우트에 연결되지 않은 플러그인 사용자 화면」 으로 보여 줍니다. 모달·부분 화면으로만 쓰는 화면이면 무시해도 됩니다(종료 코드에는 반영하지 않습니다).

### 템플릿 오버라이드 우선순위

설정 레이아웃은 다음 순서로 로드됩니다:

| 우선순위 | 경로 | 설명 |
|----------|------|------|
| 1순위 | `templates/{template}/layouts/plugins/{identifier}/admin/plugin_settings.json` | 템플릿 오버라이드 |
| 2순위 | `plugins/{identifier}/resources/layouts/admin/plugin_settings.g7.html` → 없으면 짝 `plugin_settings.json` | 플러그인 기본 (소스를 먼저 찾는다) |

### 레이아웃 JSON 구조 (간소화 버전)

`schema`만 정의하면 설정 UI가 자동 생성됩니다:

```html
<meta title="$t:settings.page_title" description="$t:settings.page_description"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "version": "1.0.0",
  "meta": {
    "title": "$t:settings.page_title",
    "description": "$t:settings.page_description"
  },
  "pageConfig": {
    "notice": "$t:settings.notice",
    "guide": {
      "title": "$t:settings.guide_title",
      "items": [
        "$t:settings.guide_item_1",
        "$t:settings.guide_item_2"
      ]
    }
  },
  "schema": {
    "display_mode": {
      "type": "enum",
      "options": ["popup", "layer"],
      "default": "layer",
      "label": "$t:settings.display_mode.label",
      "hint": "$t:settings.display_mode.hint"
    },
    "popup_width": {
      "type": "integer",
      "default": 500,
      "label": "$t:settings.popup_width.label",
      "hint": "$t:settings.popup_width.hint"
    }
  }
}
```

### 레이아웃 필드 설명

| 필드 | 타입 | 설명 |
|------|------|------|
| `version` | `string` | 레이아웃 버전 |
| `meta.title` | `string` | 페이지 제목 (다국어 바인딩 지원) |
| `meta.description` | `string` | 페이지 설명 |
| `pageConfig.notice` | `string` | 상단 알림 메시지 |
| `pageConfig.guide` | `object` | 가이드 박스 설정 |
| `schema` | `object` | 설정 필드 스키마 (getSettingsSchema()와 동일 구조) |

### 다국어 바인딩

레이아웃에서 `$t:` 접두사를 사용하여 플러그인 다국어 파일을 참조합니다:

```html
<div label="$t:settings.display_mode.label"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "label": "$t:settings.display_mode.label"
}
```

다국어 파일 (`resources/lang/ko.json`):

```json
{
  "settings": {
    "page_title": "Daum 우편번호 설정",
    "display_mode": {
      "label": "표시 방식",
      "hint": "주소 검색 창을 표시하는 방식을 선택합니다."
    }
  }
}
```

### 커스텀 레이아웃 (slots 사용)

기본 UI 대신 직접 UI를 구성하려면 `slots.content`를 정의합니다:

```text
주의: slots 사용 시 Form 자동 바인딩 규칙
필수: dataKey와 trackChanges를 컨테이너에 설정
필수: Input/Select에 name prop 추가 (자동 바인딩 활성화)
주의: 수동 value 바인딩과 onChange 액션은 자동 바인딩 시 불필요
```

**자동 바인딩 패턴 (권장)**:

```html
<slot name="content">
  <div data-ref="settings_container" data-key="form" data-track-changes>
    <input name="popup_width" type="number"/>
    <select name="display_mode">
      <option value="popup">popup</option>
      <option value="layer">layer</option>
    </select>
  </div>
</slot>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "slots": {
    "content": [
      {
        "id": "settings_container",
        "type": "basic",
        "name": "Div",
        "dataKey": "form",
        "trackChanges": true,
        "children": [
          {
            "type": "basic",
            "name": "Input",
            "props": {
              "name": "popup_width",
              "type": "number"
            }
          },
          {
            "type": "basic",
            "name": "Select",
            "props": {
              "name": "display_mode"
            },
            "children": [
              { "type": "basic", "name": "Option", "props": { "value": "popup" }, "text": "popup" },
              { "type": "basic", "name": "Option", "props": { "value": "layer" }, "text": "layer" }
            ]
          }
        ]
      }
    ]
  }
}
```

**자동 바인딩 동작 원리**:

1. `dataKey: "form"` → 모든 입력이 `_local.form.{name}`에 저장
2. `trackChanges: true` → 값 변경 시 `_local.hasChanges = true` 자동 설정
3. `name: "popup_width"` → `_local.form.popup_width`에 자동 바인딩
4. 저장 버튼의 `disabled: "{{!_local.hasChanges}}"` → 변경 시 활성화

**수동 바인딩 패턴 (사용 금지)**:

```json
{
  "type": "basic",
  "name": "Input",
  "props": {
    "type": "number",
    "value": "{{_local.form?.popup_width ?? 500}}"
  },
  "actions": [
    {
      "type": "change",
      "handler": "setState",
      "params": {
        "target": "local",
        "form": "{{Object.assign({}, _local.form, { popup_width: parseInt($event.target.value) })}}"
      }
    }
  ]
}
```

**수동 바인딩의 문제점**:

- `trackChanges`가 작동하지 않음 (저장 버튼이 활성화되지 않음)
- 코드가 장황하고 유지보수 어려움
- 실수로 hasChanges 업데이트를 빠뜨릴 수 있음

### 전체 예시: Daum 우편번호 플러그인

**파일 구조:**

```text
plugins/sirsoft-daum_postcode/
├── plugin.php
├── composer.json
└── resources/
    ├── lang/
    │   ├── ko.json
    │   └── en.json
    └── layouts/
        └── admin/
            ├── plugin_settings.g7.html
            └── plugin_settings.json
```

**plugin_settings.g7.html (소스 SSoT — 아래 JSON 은 이 파일의 컴파일 결과이자 런타임 계약):**

```html
<meta title="$t:settings.page_title" description="$t:settings.page_description"/>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
  "version": "1.0.0",
  "meta": {
    "title": "$t:settings.page_title",
    "description": "$t:settings.page_description"
  },
  "pageConfig": {
    "notice": "$t:settings.notice",
    "guide": {
      "title": "$t:settings.guide_title",
      "items": [
        "$t:settings.guide_item_1",
        "$t:settings.guide_item_2",
        "$t:settings.guide_item_3"
      ]
    }
  },
  "schema": {
    "display_mode": {
      "type": "enum",
      "options": ["popup", "layer"],
      "default": "layer",
      "label": "$t:settings.display_mode.label",
      "hint": "$t:settings.display_mode.hint",
      "required": false
    },
    "popup_width": {
      "type": "integer",
      "default": 500,
      "label": "$t:settings.popup_width.label",
      "hint": "$t:settings.popup_width.hint",
      "required": false
    },
    "popup_height": {
      "type": "integer",
      "default": 600,
      "label": "$t:settings.popup_height.label",
      "hint": "$t:settings.popup_height.hint",
      "required": false
    },
    "theme_color": {
      "type": "string",
      "default": "#1976D2",
      "label": "$t:settings.theme_color.label",
      "hint": "$t:settings.theme_color.hint",
      "required": false
    }
  }
}
```

**ko.json:**

```json
{
  "name": "Daum 우편번호",
  "description": "Daum 우편번호 서비스를 통해 주소 검색 기능을 제공합니다.",
  "settings": {
    "page_title": "Daum 우편번호 설정",
    "page_description": "주소 검색 팝업 표시 방식을 설정합니다.",
    "notice": "Daum 우편번호 서비스는 API 키 없이 무료로 사용할 수 있습니다.",
    "guide_title": "사용 안내",
    "guide_item_1": "표시 방식: 팝업 또는 레이어 중 선택할 수 있습니다.",
    "guide_item_2": "팝업 크기: 팝업 방식 선택 시 너비와 높이를 지정합니다.",
    "guide_item_3": "테마 색상: 우편번호 검색 UI의 강조 색상을 지정합니다.",
    "display_mode": {
      "label": "표시 방식",
      "hint": "주소 검색 창을 표시하는 방식을 선택합니다."
    },
    "popup_width": {
      "label": "팝업 너비 (px)",
      "hint": "팝업 창의 너비를 픽셀 단위로 지정합니다."
    },
    "popup_height": {
      "label": "팝업 높이 (px)",
      "hint": "팝업 창의 높이를 픽셀 단위로 지정합니다."
    },
    "theme_color": {
      "label": "테마 색상",
      "hint": "우편번호 검색 UI의 강조 색상을 HEX 코드로 지정합니다."
    }
  }
}
```

---

## 플러그인 권한 구조

### 모듈 vs 플러그인 권한 구조 비교

플러그인도 모듈과 동일한 **3레벨 계층적 권한 구조**(`플러그인 → 카테고리 → 개별 권한`)를 사용합니다.

| 항목 | 모듈 | 플러그인 |
| ---- | ---- | ---- |
| 정의 구조 | `categories` → `permissions` | `categories` → `permissions` (동일) |
| DB 저장 구조 | 모듈 노드 → 카테고리 → 개별 권한 | 플러그인 노드 → 카테고리 → 개별 권한 |
| identifier 패턴 | `vendor-module.category.action` | `vendor-plugin.category.action` |
| 등록 메서드 | `getPermissions()` | `getPermissions()` |

### 플러그인 권한 정의 방법

`AbstractPlugin::getPermissions()`를 오버라이드합니다. 모듈과 동일한 `categories` 구조를 사용합니다:

```php
public function getPermissions(): array
{
    return [
        'name' => ['ko' => '본인인증', 'en' => 'Identity Verification'],
        'description' => ['ko' => '본인인증 권한', 'en' => 'Identity verification permissions'],
        'categories' => [
            [
                'identifier' => 'settings',
                'name' => ['ko' => '설정 관리', 'en' => 'Settings Management'],
                'description' => ['ko' => '본인인증 설정 관리', 'en' => 'Verification settings'],
                'permissions' => [
                    [
                        'action' => 'view',
                        'name' => ['ko' => '본인인증 설정 조회', 'en' => 'View Settings'],
                        'description' => ['ko' => '설정 조회 권한', 'en' => 'View settings'],
                        'type' => 'admin',       // admin 또는 user (기본값: admin)
                        'roles' => ['admin'],    // 기본 할당 역할
                    ],
                    [
                        'action' => 'update',
                        'name' => ['ko' => '본인인증 설정 수정', 'en' => 'Update Settings'],
                        'description' => ['ko' => '설정 수정 권한', 'en' => 'Update settings'],
                        'roles' => ['admin'],
                    ],
                ],
            ],
        ],
    ];
}
```

### 계층 구조 동작

`PluginManager`는 설치 시 3레벨 계층 구조를 자동 생성합니다:

1. **1레벨 (플러그인 노드)**: 플러그인 식별자로 루트 노드 생성, 이름은 `name` 필드 또는 `plugin.json`의 `name` 사용
2. **2레벨 (카테고리 노드)**: `categories` 각 항목을 플러그인 노드의 자식으로 생성
3. **3레벨 (개별 권한)**: 각 카테고리의 `permissions` 항목을 카테고리 노드의 자식으로 생성
4. **리프 노드만 역할에 할당 가능** (그룹/카테고리 노드는 UI 그룹화 전용)
5. `categories`가 없는 플러그인은 권한 노드를 생성하지 않음

권한 설정 UI에서 모듈과 동일하게 "플러그인명 → 카테고리명 → 개별 권한" 구조로 표시됩니다.

> **참고**: 모듈 권한 구조 상세는 [permissions.md](permissions.md)를 참조하세요.

---

## 플러그인 원칙

### 확장 간 협력 원칙

플러그인이 다른 모듈·플러그인과 함께 동작해야 할 때는 [코어와 확장의 책임 경계](README.md#코어와-확장의-책임-경계)를 따릅니다. 확장끼리는 **훅**으로 협력하고, 다른 확장을 **이름으로** 참조한다면 그 확장을 매니페스트에 선언합니다 — 없으면 동작할 수 없으면 `dependencies`, 있으면 연동되고 없어도 동작하면 `integrations` 입니다.

```text
✅ 협력은 훅으로 — 코어가 소유한 계약 훅, 또는 상대 확장이 소유하고 문서화한 훅 키를 구독·호출
✅ 다른 확장을 이름으로 참조(식별자·네임스페이스·API 경로·번역 키·레이아웃 조각의 target_layout)하면 dependencies 또는 integrations 에 선언
✅ PHP 로 다른 확장을 부를 때는 그 확장이 manifest public_api 로 공개한 계약(Contracts 인터페이스·DTO·Enum·공개 클래스)만 쓴다
❌ 선언하지 않은 확장의 클래스 import · API 경로 호출 · 번역 키 사용 · 그 확장 화면에 조각 끼우기
❌ 의존을 선언했더라도 public_api 밖 클래스(Model·Service·Repository) import · 소유 테이블 DB::table 조회 · 훅이 넘긴 Model 로 save/update/query
```

훅 키와 공개 계약이 확장 사이의 약속입니다. 상대 확장이 설치되지 않았거나 다른 확장으로 대체된 사이트에서도 훅은 발화하지 않을 뿐 깨지지 않습니다. 반면 선언 없이 상대의 클래스·API 경로를 직접 쓰면 그 사이트에서 플러그인이 조용히 다르게 동작합니다. 의존을 선언했어도 상대의 내부 구현(공개 API 로 선언하지 않은 클래스와 테이블)은 상대가 예고 없이 바꿀 수 있습니다 — 공개 범위는 [public_api 필드](module-basics.md#public_api-필드-선택)가 정합니다.

### 원칙

#### 1. 격리성 (Isolation)

다른 확장의 내부 구현(공개 API 로 선언하지 않은 클래스·테이블·API 경로)에 기대지 않습니다. 상대가 내보내는 훅을 구독하거나, 상대가 `public_api` 로 공개한 계약 인터페이스를 서비스 컨테이너로 주입받습니다.

```php
// ❌ DON'T: 선언하지 않은 다른 확장의 클래스·API 경로를 직접 사용
use Plugins\Vendor\SampleReport\Services\ReportService;

$response = Http::get('/api/plugins/vendor-sample_report/reports');

// ✅ DO: 상대 확장이 문서화한 훅을 구독한다
class ReportSyncListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 키 → 구독 옵션
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // 상대 확장(vendor-sample_report)이 소유·문서화한 Action 훅
            'vendor-sample_report.report.after_generate' => [
                'method' => 'handleReportGenerated',
                'priority' => 10,
            ],
        ];
    }

    /**
     * 리포트가 생성되면 이 플러그인의 요약을 갱신합니다.
     *
     * @param  mixed  ...$args  훅이 넘긴 인자 (상대 확장 문서의 페이로드 규격)
     * @return void
     */
    public function handleReportGenerated(...$args): void
    {
        // 이 플러그인 자신의 서비스로 처리
    }
}
```

#### 2. 의존성 (Dependency)

다른 확장을 이름으로 참조한다면(식별자·네임스페이스·API 경로·번역 키) 그 확장을 `plugin.json` 의 `dependencies` 에 선언합니다. 모듈과 플러그인 모두 선언할 수 있고, 선언한 확장이 활성화되어 있지 않으면 설치가 막힙니다.

```json
{
    "dependencies": {
        "modules": {
            "vendor-sample_shop": ">=1.0.0"
        },
        "plugins": {
            "vendor-sample_report": ">=2.0.0"
        }
    }
}
```

선언하지 않고 협력만 하려면 이름 대신 훅 키만 씁니다 — 상대가 없는 사이트에서는 구독한 훅이 발화하지 않을 뿐입니다.

##### 선택 연동 (`integrations`)

상대 확장이 없어도 동작하지만 있으면 기능이 이어지는 경우(예: 쇼핑몰·게시판이 있으면 그 알림 설정 화면에 탭을 끼우는 알림 플러그인,
게시판·쇼핑몰을 골라 쓰는 사용자 템플릿)는 `integrations` 에 선언합니다. 모듈(`module.json`)·플러그인(`plugin.json`)·템플릿(`template.json`)
공통 스펙이고, `dependencies` 와 같은 자리에 같은 모양으로 적습니다(코어 7.1.4 부터 설치기·생명주기가 `dependencies` 와 같은 수준으로
읽습니다 — 그 전 코어는 관리자 확장 상세와 확장 문서에 표시만 합니다).

레이아웃 조각(`resources/extensions/*`)이 다른 확장의 화면을 `target_layout` 으로 지목하는 것도 이름 참조이므로 둘 중 하나에 선언해야
합니다 — 대상 화면이 없는 설치에서 코어는 그 조각을 건너뛸 뿐 오류를 내지 않으므로, 선언이 없으면 결합을 아무도 모릅니다.

```json
{
    "dependencies": { "modules": {}, "plugins": {} },
    "integrations": {
        "modules": { "vendor-sample_shop": ">=1.2.0", "vendor-sample_board": ">=1.0.0" },
        "plugins": ["vendor-sample_postcode"],
        "templates": []
    }
}
```

| 형식 | 뜻 |
| --- | --- |
| 객체형 `{"식별자": "버전 제약"}` | 값은 `dependencies` 와 같은 버전 제약(`>=1.2.0` — 표기 규칙은 [Changelog 규칙 — 코어 버전 제약 정책](changelog-rules.md#8-코어-버전-제약-정책)). 새로 선언할 때 권장 |
| 목록형 `["식별자"]` | 버전 무관 |
| 객체형인데 값이 버전 제약이 아닌 문자열(7.1.3 이전의 설명형 `{"vendor-sample_shop": "주문 알림 탭"}`) | 버전 무관으로 받고 서버 로그에 경고를 남깁니다. 버전 제약이나 목록형으로 바꾸세요 |

**`dependencies` 와 무엇이 다른가** — 같은 자리에서 읽되, 연동은 **막지 않고 안내만** 합니다.

| 시점 | `dependencies` (필수) | `integrations` (선택 연동) |
| --- | --- | --- |
| 설치·활성화 | 대상이 없거나 꺼졌거나 버전이 모자라면 막는다 | 진행한다. 미설치·비활성·「연동 버전 미달」 대상을 결과 메시지로 안내한다 |
| 업데이트 | 의존 확장의 버전 제약 경고 | 같은 방식으로 연동 확장의 버전 미달을 안내한다 |
| 웹 설치 마법사 | 고르면 함께 선택되고 해제하면 「다음」이 막힌다 | 고른 순간 한 번 함께 체크되고 「연동」 표시가 붙는다. 해제할 수 있고, 해제한 것은 다시 체크하지 않으며 「다음」도 막지 않는다. 사용자가 직접 고른 확장의 연동만 따라간다(연동의 연동은 따라가지 않는다). 대상이 템플릿이면 안내만 한다 |
| 관리자 설치 창 | 함께 설치(권한 확인) | 「함께 쓰면 연동되는 확장(선택)」 체크 목록 — 미설치·비활성 항목이 기본 체크되고, 해제해도 본체 설치는 진행한다. 고른 연동 확장은 본체보다 먼저 설치·활성화되며, 그 설치가 실패해도 본체 설치는 계속하고 안내만 남긴다. 대상이 템플릿이면 표시만 한다 |
| 관리자 확장 상세 | 의존 목록 | 「함께 쓰면 연동되는 확장」 — 요구 버전과 「연동 버전 미달」 표시 |
| 대상을 끄거나 지울 때 | 이 확장이 의존하면 경고하거나 막는다 | 막지 않는다. 확인 창에 「연동 중인 확장」 목록을 보여 주고 진행하며, Artisan 명령도 같은 목록을 출력한다(종료 코드는 그대로) |
| 코어 업데이트의 번들 정리 | 보존 | 활성 확장이 연동으로 선언한 번들도 보존한다 |

**연동 대상이 꺼진 사이트에서의 동작은 선언한 확장이 책임집니다.** 코어는 설치를 막지 않으므로, 상대가 없을 때 죽은 메뉴·404 알림·빈 화면이
남지 않게 각 경로에서 가립니다.

- 서버(PHP): 상대 확장의 훅은 발화하지 않을 뿐이라 따로 할 일이 없습니다. 상대 화면으로 가는 링크·데이터를 응답에 싣는다면
  활성 여부(`ModuleManager::getActiveModuleIdentifiers()` 등)를 확인하고 꺼져 있으면 싣지 않습니다.
- 레이아웃: 상대 API 를 부르는 데이터소스와 링크·단추는 `_global.activeModules`/`activePlugins` 로 가립니다 —
  `{{_global.activeModules?.includes('vendor-sample_shop') ?? true}}`. 식의 모양과 규칙은
  [전역 상태 — 시스템 주입 속성](../frontend/state-management.md#시스템-주입-속성)에 있습니다.
- 사용자 템플릿의 라우트: 상대 모듈 화면을 선언한 라우트에는 `requires` 를 달아 모듈이 꺼지면 라우트를 내지 않게 합니다
  ([템플릿 라우팅 — requires](template-routing.md)).

정적 검사는 `dependencies` 에도 `integrations` 에도 없는 확장 참조를 오류로 보고, 템플릿 레이아웃의 데이터소스가 선택 연동 확장의 API 를
가드 없이 부르는 것도 오류로 봅니다(그 레이아웃을 쓰는 라우트가 모두 `requires` 로 그 확장을 거는 경우는 제외).

#### 3. 훅 계약 (Hook Contract)

다른 확장의 데이터를 바꾸거나 결과에 값을 보태야 하면 상대가 연 **필터 훅**에 답합니다. 반대로 다른 확장이 내 플러그인에 끼어들 자리가 필요하면 내가 훅을 열고 키·인자·반환값을 문서로 공개합니다. 코어가 소유한 계약 훅(`core.*`)은 어느 확장이든 선언 없이 구독할 수 있습니다.

```php
// 상대 확장이 연 필터 훅에 값을 보탠다 (Filter 훅은 'type' => 'filter' 필수)
public static function getSubscribedHooks(): array
{
    return [
        'vendor-sample_shop.order.filter_summary_rows' => [
            'method' => 'addSummaryRow',
            'priority' => 10,
            'type' => 'filter',
        ],
    ];
}

/**
 * 주문 요약에 이 플러그인의 행을 더합니다.
 *
 * @param  array<int, array<string, mixed>>  $rows  현재 요약 행
 * @return array<int, array<string, mixed>> 행을 더한 요약
 */
public function addSummaryRow(array $rows): array
{
    $rows[] = ['label' => __('vendor-sample_plugin::summary.label'), 'value' => 0];

    return $rows;
}

// 내 플러그인이 다른 확장에 협력 지점을 연다 — 키·인자·반환값을 문서에 공개한다
$rows = HookManager::applyFilters('vendor-sample_plugin.export.filter_rows', $rows, $context);
HookManager::doAction('vendor-sample_plugin.export.after_complete', $export);
```

훅 키 명명·Action/Filter 구분·리스너 등록은 [hooks.md](hooks.md) 를 참조하세요.

#### 4. Lazy Loading

필요 시에만 로딩

```php
// PluginManager가 플러그인을 필요할 때만 로딩
// 활성화된 플러그인만 메모리에 로드
```

#### 5. 캐싱 (Caching)

플러그인 목록 캐싱으로 성능 최적화

```php
// PluginManager가 플러그인 목록을 캐싱
// 변경 시에만 캐시 갱신
```

#### 6. 레이아웃 소유와 라우트 네임스페이스 (Layout Ownership)

플러그인도 자기 화면(완전한 레이아웃)을 가질 수 있습니다. 다만 그 화면의 라우트는
플러그인 네임스페이스 안에 선언해야 합니다.

```text
필수: 플러그인이 소유하는 화면의 라우트는 plugins/{identifier}/ 아래에 선언
   예) "*/admin/plugins/sirsoft-gdpr/consent-log"
필수: 다른 확장이 소유한 화면에 UI 를 끼워 넣을 때는 layout_extensions(확장 지점/Overlay) 사용
```

라우트 네임스페이스를 지키지 않으면, 같은 경로를 소유한 모듈/템플릿과 어느 쪽이 이기는지가
설치 순서에 좌우됩니다. 화면이 조용히 다른 것으로 바뀌고, 어느 확장 때문인지 화면만 봐서는
알 수 없습니다. 자동 검증이 이 위반을 차단합니다.

| 방식 | 모듈 | 플러그인 |
|------|------|---------|
| 자기 네임스페이스 화면 (`plugins/{id}/...`) | 해당 없음 | 가능 |
| 임의 경로 페이지 레이아웃 (`admin/users` 등) | 가능 | 금지 (경로 침범) |
| admin/plugin_settings.json (환경설정) | 가능 | 가능 |
| layout_extensions (확장 지점) | 가능 | 가능 |

---

### 전역 상태 공개 계약 (state_contracts)

전역 상태(`_global`)는 모든 확장과 템플릿이 함께 씁니다. 다른 확장이 **읽으라고** 내놓는 전역 값은 매니페스트 `state_contracts` 에
이름·모양·쓰기 허용 주체를 선언합니다. 선언하지 않은 전역 키는 그 확장의 내부 값이라 다른 확장이 기대면 안 됩니다.

```json
{
    "state_contracts": {
        "preferredCurrency": {
            "description": { "ko": "방문자가 고른 표시 통화 코드", "en": "Display currency chosen by the visitor" },
            "schema": { "type": "string" },
            "writers": ["@template"]
        }
    }
}
```

| 필드 | 의미 |
| --- | --- |
| `description` | 다국어 설명 |
| `schema` | 값 모양(JSON Schema 일부) |
| `writers` | 소유자 말고 쓸 수 있는 주체. `@template` 은 활성 템플릿, 빈 배열이면 소유자만 쓴다 |

- 코어가 예약한 이름(`consent`·`identityChallenge`·`currentUser`·`settings`·`plugins`·`modules`·`appConfig`)은 선언할 수 없고,
  다른 활성 확장이 이미 선언한 이름도 선언할 수 없습니다 — 설치·활성화가 막히고 메시지에 소유자가 나옵니다.
- 브라우저에서는 `G7Core.stateContracts.get(name)` · `list()` · `ownerOf(name)` 로 읽습니다(읽기 전용).
- 코어의 `plugins`·`modules` 저장소에는 **자기 식별자 하위만** 씁니다(`plugins.{내 식별자}`). 통째로 다시 쓰면 그 사이 다른 확장이 바꾼
  값을 되돌립니다.
- 정적 검사가 남의 계약 키에 허용 없이 쓰는 레이아웃을 막습니다. 남의 화면에 끼우는 조각의 전역 키
  규칙은 [레이아웃 확장 — 조각의 전역 상태 키 접두 규칙](layout-extensions.md#조각의-전역-상태-키-접두-규칙)입니다.

### 공개 PHP 표면 (public_api)

다른 확장이 이 플러그인의 PHP 클래스를 불러 써야 하면 `plugin.json` 의 `public_api` 로 공개 범위를 선언합니다(코어 7.2.0+,
`getPublicApi()`). 모양·규칙은 모듈과 같습니다 — [public_api 필드](module-basics.md#public_api-필드-선택).

반대로 이 플러그인이 다른 확장을 PHP 로 부를 때는 상대가 공개한 계약만 씁니다. 예를 들어 결제 플러그인은 이커머스
`Contracts\Payment\PaymentGatewayBridge` 를, 배너 플러그인은 게시판 `Contracts\BoardDirectory`·이커머스 `Contracts\Catalog\*` 를
생성자로 주입받습니다. 상대가 `integrations` 로만 연동되는 확장이면 그 계약이 바인딩돼 있는지(`app()->bound(...)`) 먼저 확인합니다.

### 최근 검색어 범위 (search_scopes)

검색창 「최근 검색어」는 **검색 범위**마다 따로 쌓입니다(코어 7.1.5). 코어 통합검색은 `core.site` 이고, 자기 검색창을 가진 모듈·플러그인은
매니페스트(`module.json`·`plugin.json`)에 범위를 선언합니다. 템플릿은 선언하지 않습니다.

```json
{
    "search_scopes": {
        "products": {
            "label": "sirsoft-ecommerce::messages.search_history.scope_products",
            "max_count": 10,
            "retention_days": 0
        }
    }
}
```

| 필드 | 의미 |
| --- | --- |
| 키 | 확장 안의 이름(`/^[a-z][a-z0-9_-]{0,49}$/`). 코어가 `{식별자}.` 를 붙여 범위 id(`sirsoft-ecommerce.products`)를 만든다 — 남의 범위를 주장할 수 없다 |
| `label` | 관리자 화면에 보일 범위 이름. 번역 키 문자열(`{식별자}::파일.키` — 일본어 언어팩까지 번역된다) 또는 다국어 맵(`{"ko": "…", "en": "…"}`) |
| `max_count` | 기본 보관 개수(1~50, 생략하면 10) |
| `retention_days` | 기본 보관 기한(일, 0 = 기한 없음, 생략하면 0). 0 보다 크면 설치만으로 보유기간 작업이 지우기 시작하므로 꼭 필요할 때만 적는다 |

- 형식이 틀린 항목은 버리고 설치·활성화·업데이트 결과에 경고(`search_scopes`)로 알립니다. 설치는 막지 않습니다. 경고 사유는 이유별로 나뉩니다 —
  이름 형식이 틀린 범위·선언이 객체가 아닌 범위는 통째로 버리고, `max_count`·`retention_days` 가 허용 범위 밖이거나 정수가 아니면 그 값만
  버리고 기본값을 씁니다(예: 「범위 이름 형식이 틀려 버렸습니다: Bad Name! / 보관 개수가 1~50 사이 정수가 아니라 무시하고 기본값을 씁니다:
  big(999)」). 경고 항목에는 `cause: "declaration"` 이 실려, 관리자 결과 창이 운영자에게 다시 실행할 작업이 아니라 확장 개발자가 고칠
  선언이라고 안내합니다.
- 운영자는 환경설정 > 개인정보 「최근 검색어」 카드에서 범위마다 보관 개수·보관 기한을 고칩니다(설정이 선언값보다 우선).
- 확장이 꺼지면 그 범위는 사라집니다 — 서버 API 가 그 범위의 기록을 422 로 거부하고, 엔진은 조용히 건너뜁니다. 운영자가 고친 값은 보존됩니다.
- 검색창 쪽은 [G7Core.searchHistory](../frontend/g7core-api.md#최근-검색어-g7coresearchhistory) 를 씁니다 — 레이아웃은 검색 이동 앞에
  `<record-search-keyword scope="sirsoft-ecommerce.products" keyword="{{…}}"/>`, 컴포넌트는 `G7Core.useSearchHistory(scope)`.
- PHP 에서는 `getSearchScopes()`(정규화된 선언)와 `App\Support\SearchScopes::keys()`(지금 선언된 범위 전체)로 읽습니다.

### 코어 비공개 내부를 쓰지 않는다

확장의 브라우저 코드는 코어의 **공개 API** 만 씁니다. 엔진 내부 구조는 예고 없이 바뀌고, 그때 확장은 오류 없이 조용히 다르게 동작합니다.

| 쓰지 않는다 | 대신 |
| --- | --- |
| `window.__templateApp` | `G7Core.state.get()` · `getLocal()` · `subscribe()`(해제 함수를 돌려준다), `G7Core.locale.change()` |
| `window.__g7ActionContext` · `__g7LayoutContextStack` | 핸들러가 받는 액션 컨텍스트 인자, `G7Core.state.getLocal()` |
| `localStorage.getItem('auth_token')` 후 직접 Bearer 를 붙인 `fetch('/api/…')` | `G7Core.api.get/post(url, data, config)` — 토큰 부착, 갱신, 401 처리를 코어가 맡는다 |
| `window.fetch = …` 로 남의 응답 고치기 | 서버 훅(예: 쇼핑몰 `checkout.filter_payment_methods_for_currency`)이나 레이아웃 조각의 데이터소스 |
| `history.pushState = …` 로 화면 이동 엿보기 | 레이아웃 조각, `G7Core.state.subscribe()` |
| 주소 문자열 정규식(`/^\/shop\/…/`)으로 화면 판정 | 상태 계약(예: 기본 템플릿 `_global.shopBase`) |

정적 검사가 번들 확장의 `resources/js` 와 템플릿 `src` 에서 위 패턴을 막습니다. 템플릿 자기
컴포넌트가 원본을 호출하는 래퍼처럼 정당한 예외는 같은 줄 또는 바로 위 주석 줄에
`audit:allow extension-private-core-internals reason: <사유>` 를 남깁니다.

## 플러그인 Artisan 커맨드

플러그인 관리는 모듈과 동일한 패턴의 Artisan 커맨드로 수행합니다.

### 주요 커맨드

| 커맨드 | 설명 |
|--------|------|
| `php artisan plugin:list` | 플러그인 목록 조회 |
| `php artisan plugin:install [identifier]` | 플러그인 설치 (Composer 의존성 자동 설치 포함). `--with-dependencies`(필요한 의존 확장을 함께 설치·활성화)·`--with-language-packs=none\|all\|식별자,…`(번들 언어팩 함께 설치) — 7.1.4, `--force`(활성 디렉토리를 원본으로 덮고 재설치)·`--vendor-mode`·`--layout-source` |
| `php artisan plugin:check-updates [identifier?]` | 플러그인 업데이트 확인 (GitHub 조회 실패 시 실패 표·종료 코드 1) |
| `php artisan plugin:update [identifier]` | 플러그인 업데이트. `--yes`(확인만 생략)·`--source=auto\|bundled\|github`·`--zip=`·`--signature=`·`--allow-unsigned`(패키지 서명, 7.2.0)·`--layout-strategy=overwrite\|keep`·`--dry-run [--json]`·`--decisions=<파일>`(7.2.0) — 옵션 상세는 [module-commands.md 「모듈 업데이트」](module-commands.md#모듈-업데이트)(플러그인도 같다) |
| `php artisan plugin:activate [identifier]` | 플러그인 활성화 (끌 때 함께 꺼진 언어팩도 함께 켬, `--without-language-packs` 로 생략). 필요한 의존 확장이 없거나 꺼져 있거나 버전이 모자라면 사유(미설치·비활성·버전 미달 설치 → 요구)를 출력하고 멈춘다 — `--force` 로 강제 활성화 |
| `php artisan plugin:deactivate [identifier]` | 플러그인 비활성화 |
| `php artisan plugin:uninstall [identifier]` | 플러그인 삭제 (--delete-data 시 vendor/ 삭제 포함). 확인에 답할 수 없는 실행(cron, CI, 원격 명령, `--no-interaction`)은 `--force` 가 없으면 사유를 출력하고 종료 코드 1 |
| `php artisan plugin:composer-install [identifier]` | 플러그인 Composer 의존성 설치 |
| `php artisan plugin:build [identifier]` | 플러그인 에셋 빌드 |
| `php artisan plugin:refresh-layout [identifier?]` | 플러그인 레이아웃 갱신. 기본은 운영자가 고친 화면 유지(`--layout-strategy=keep`, 7.2.0) — 파일 판으로 덮으려면 `--layout-strategy=overwrite`. `--dry-run`(식별자 필수, `--json`)으로 화면별 판정만 미리 보고, `--decisions=<파일>` 로 화면별 「새 판 적용(take-theirs)·내 수정 유지(keep-ours)」를 정해 실행한다 |
| `php artisan plugin:cache-clear [identifier?]` | 플러그인 캐시 삭제 |
| `php artisan plugin:seed [identifier]` | 플러그인 시더 실행 |

### 플러그인 에셋 빌드

```bash
php artisan plugin:build [identifier]
```

**옵션**:

- `--all`: 모든 플러그인의 에셋 빌드
- `--watch`: 파일 변경 감시 모드 (개발용)
- `--production`: 프로덕션 최적화 빌드

**수행 작업**:

- npm 의존성 설치 (node_modules 없는 경우)
- Vite를 통한 IIFE 번들 빌드
- `dist/js/plugin.iife.js` 및 `dist/css/plugin.css` 생성
- 빌드 결과 파일 크기 출력
- **extension_cache_version 증가 (프론트엔드 캐시 무효화)**
  - 주의: `--watch` 모드에서는 캐시 버전이 증가하지 않음

### 플러그인 시더 실행

```bash
php artisan plugin:seed [identifier]
```

`plugin:seed` 는 플러그인의 `Database\Seeders\DatabaseSeeder` 를 찾아 실행합니다(`--class` 를 주지 않았을 때). 설치와 업데이트는 `getSeeders()` 목록을 쓰지만, 언어팩을 켜고 끌 때 코어(`RunSeedersOnLanguagePackLifecycle`)는 이 명령으로 시더를 다시 돌려 새 언어의 시드 번역을 기존 행에 채웁니다. 다국어 행을 시딩하는 플러그인은 `database/seeders/DatabaseSeeder.php` 를 두고 `getSeeders()` 와 같은 시더를 실행해야 합니다 — 없으면 재시딩이 「시더 클래스를 찾을 수 없습니다」로 끝나 나중에 켠 언어가 기존 행에 들어가지 않습니다(설치 시험만으로는 드러나지 않습니다). 목록은 사본으로 두지 말고 `getSeeders()` 를 그대로 읽게 합니다.

**옵션**:

- `--class=SeederClass`: 특정 시더 클래스만 실행
- `--sample`: 샘플 데이터 시더도 함께 실행 (기본: 설치 시더만)
- `--count=key=value`: 시더에 카운트 옵션 전달 (반복 가능)
- `--force`: 프로덕션 환경에서 강제 실행

**예시**:

```bash
# 단일 플러그인 시더 실행 (설치 시더만)
php artisan plugin:seed sirsoft-payment

# 설치 + 샘플 시더 실행
php artisan plugin:seed sirsoft-payment --sample

# 모든 활성 플러그인 시더 실행
php artisan plugin:seed

# 특정 시더 클래스 실행
php artisan plugin:seed sirsoft-payment --class=PaymentMethodSeeder

# 프로덕션 환경에서 강제 실행
php artisan plugin:seed sirsoft-payment --force
```

**수행 작업**:

- 활성화된 플러그인만 실행 가능 (비활성 플러그인은 에러)
- `plugins/{identifier}/database/seeders/DatabaseSeeder.php` 실행
- 기본 실행 시 설치 필수 시더만 실행, `--sample` 옵션 시 Sample/ 하위 시더도 실행
- `--class` 옵션 사용 시 해당 시더만 실행

**주의사항**:

- 활성화되지 않은 플러그인은 시더 실행 불가
- 프로덕션 환경에서는 `--force` 옵션 필수
- 샘플 시더는 `database/seeders/Sample/` 하위 디렉토리에 위치

### 캐시 무효화

플러그인 활성화/비활성화/삭제 시 다음 캐시가 자동으로 무효화됩니다:

```text
✅ 템플릿 언어 캐시 (template.language.*)
✅ 템플릿 routes 캐시 (template.routes.*)
✅ extension_cache_version 증가 (프론트엔드 캐시 무효화)
✅ 플러그인 상태 캐시 무효화
```

이를 통해 플러그인 상태 변경 시 프론트엔드가 즉시 새로운 데이터를 받아올 수 있습니다.

---

## 번들 디렉토리 작업 규칙

```text
필수: 플러그인 수정/개발은 _bundled 디렉토리에서만 작업 (활성 디렉토리 직접 수정 금지)
필수: _bundled 작업 완료 후 반영/검증은 업데이트 프로세스 사용
```

### 개발 워크플로우

```text
1. plugins/_bundled/{identifier}/ 에서 코드 수정
2. plugin.json 버전 올리기
3. php artisan plugin:update {identifier} 로 활성 디렉토리에 반영
4. 테스트 실행으로 검증
```

### 왜 활성 디렉토리 직접 수정이 금지되는가?

- 활성 디렉토리는 `.gitignore` 대상 → Git에 변경 기록 불가
- 다음 업데이트 시 `_bundled` 소스로 덮어쓰기 → 직접 수정 사항 유실
- 업데이트 프로세스 미수행 시 마이그레이션/레이아웃 갱신 누락

### 예외: 초기 개발 (아직 _bundled에 미등록)

```text
✅ 허용: 신규 플러그인 초기 개발 시 활성 디렉토리에서 직접 작업
전환점: _bundled에 최초 반영한 이후부터는 반드시 _bundled에서만 작업
```

> 상세: [extension-update-system.md](./extension-update-system.md) "번들 디렉토리 개발 워크플로우" 참조

---

## 코드 변경 시 버전/업그레이드 필수

```text
필수: 플러그인 코드를 변경한 경우 버전을 올리고 필요 시 업그레이드 스텝을 작성해야 합니다.
버전 변경 없이 _bundled에 반영하면, 이미 설치된 환경에서 업데이트가 감지되지 않습니다.
```

### 필수 작업

1. **`plugin.json` 버전 올리기**: `version` 필드를 Semantic Versioning에 따라 증가
2. **`_bundled` 동기화**: `plugins/_bundled/{identifier}/` 디렉토리에 변경 사항 반영
3. **업그레이드 스텝 작성** (조건부): DB 스키마/환경설정 구조/데이터 마이그레이션이 필요한 경우

### 업그레이드 스텝 작성 기준

| 변경 유형 | 업그레이드 스텝 필요 | 비고 |
|----------|-------------------|------|
| DB 스키마 변경 | ✅ (+ 마이그레이션) | 컬럼/테이블 구조 변경 |
| 환경설정 구조 변경 | ✅ (SettingsMigrator) | 설정 키 이름/구조 변경 |
| 기존 데이터 변환 | ✅ | 데이터 형식 변환, 기본값 |
| 레이아웃 JSON 변경 | ❌ (자동 갱신) | 업데이트·refresh-layout에서 처리. `plugin:refresh-layout` 은 7.2.0 부터 운영자 수정 유지(keep)가 기본 — 덮으려면 `--layout-strategy=overwrite` |
| PHP 코드만 변경 | ❌ | 버전만 올리면 됨 |

> 상세: [extension-update-system.md](extension-update-system.md) "개발자 버전 업데이트 가이드" 참조

---

## SEO 변수 선언 (seoVariables)

플러그인이 SEO 메타 데이터(제목/설명)에 동적 변수를 제공하려면 `seoVariables()` 메서드를 오버라이드합니다. 모듈과 동일한 API입니다.

### 오버라이드 시점

- 플러그인이 SEO 대상 페이지(예: 결제 완료 페이지)를 layout_extensions로 확장하는 경우
- 플러그인 설정의 SEO 템플릿에서 `{key}` 변수 치환이 필요한 경우

### 구조

```php
public function seoVariables(): array
{
    return [
        '_common' => [
            'site_name' => ['source' => 'core_setting', 'key' => 'general.site_name'],
        ],
        'checkout' => [
            'payment_name' => ['source' => 'setting', 'key' => 'basic.payment_name'],
        ],
    ];
}
```

### 소스 타입

| source | 설명 | 자동 해석 |
|--------|------|----------|
| `setting` | 해당 플러그인의 설정 값 | ✅ |
| `core_setting` | 코어 설정 값 | ✅ |
| `query` | URL 쿼리 파라미터 | ✅ |
| `route` | URL 라우트 파라미터 | ✅ |
| `data` | 데이터소스 응답 데이터 (레이아웃 `vars`에서 매핑 필요) | ❌ |

### 레이아웃에서 사용

레이아웃 JSON의 `meta.seo.extensions`에 플러그인을 선언합니다.

```html
<meta>
  <seo page_type="checkout">
    <extensions>
      <item type="plugin" id="sirsoft-payment"/>
    </extensions>
  </seo>
</meta>
```

> 위는 소스(`.g7.html`), 아래는 그 컴파일 결과인 런타임 계약 JSON 이다.

```json
{
    "meta": {
        "seo": {
            "extensions": [{ "type": "plugin", "id": "sirsoft-payment" }],
            "page_type": "checkout"
        }
    }
}
```

- `_common` 키: 모든 page_type에 공통 적용 (page_type별 선언이 우선)
- 설치 시 `ValidatesSeoVariables` 트레이트가 변수명 고유성 검증
- `data` 소스 변수만 `vars`에서 표현식 매핑 필요, 나머지 소스는 자동 해석

> 상세: [seo-system.md](../backend/seo-system.md) "SEO 변수 시스템" 참조

---

## 폼 상태 정합성 — 이중 저장소 전제와 자동 동기화 (engine-v1.43.0+)

플러그인이 폼(Form) 내부에서 `G7Core.state.setLocal({render: false})` 패턴을 사용하는 경우, 엔진의 **이중 저장소 구조**를 이해하고 있어야 한다. 이 구조는 "단일화 실패 이력"의 결과이며 엔진 설계 전제이다.

### 이중 저장소 구조 개요

엔진은 폼 데이터를 두 저장소에 분리 관리한다:

| 저장소 | 실체 | 쓰는 곳 | 읽는 곳 |
| ------ | ---- | ------- | ------- |
| **A** | React `localDynamicState` (useState) | Form 자동바인딩 (Input/Textarea onChange) | DOM value, 부분 리렌더 |
| **B** | `globalState._local` (TemplateApp 싱글톤) | `G7Core.state.setLocal/getLocal` | apiCall body 바인딩, 플러그인 동기화 |

두 저장소는 engine-v1.43.0부터 엔진이 자동으로 동기화한다. 일반 플러그인은 이 구조를 의식할 필요가 없다.

### 왜 저장소를 하나로 통합하지 않는가

B로 단일화하면 매 keystroke마다 TemplateApp 전체 리렌더가 발생해 대형 폼에서 타이핑 지연이 생긴다. 이를 완화할 구독 기반 선택적 리렌더(`StateSubscriptionManager`)는 2026-01에 필터 체크박스 253~295ms 지연으로 롤백된 실패 경로다. 이중 저장소 전제는 엔진 설계 결과이지 개선 대상이 아니다.

### 엔진 자동 동기화 메커니즘

1. **A→B 방향**: 자동바인딩의 `performStateUpdate`가 A에 쓸 때 B에도 `setLocal({render: false})`로 동기 기록
2. **B→A 방향**: 엔진이 자동바인딩 활성 경로를 `__g7AutoBindingPaths: Map<string, number>`에 추적. 플러그인이 `setLocal({render: false})`로 그 경로를 건드리면 엔진이 **자동으로 `render: true`로 승격**하여 A 동기화 유도
3. **예외**: `selfManaged: true`를 명시한 호출은 자동 승격에서 제외 (CKEditor5 등 자체 DOM 관리 플러그인용)

### `G7Core.state.setLocal` 옵션 레퍼런스

```typescript
G7Core.state.setLocal(updates, options?: {
  scope?: 'current' | 'parent' | 'root';    // 스코프 지정
  merge?: 'replace' | 'shallow' | 'deep';   // 병합 방식 (기본 'deep')
  debounce?: number;                         // 디바운스 ms
  debounceKey?: string;                      // 디바운스 키
  render?: boolean;                          // React 리렌더 여부 (기본 true)
  selfManaged?: boolean;                     // 자동 승격 opt-out (기본 undefined/false)
});
```

### `selfManaged: true` 옵션 사용 규칙 (중요)

**역할**: 엔진의 자동 리렌더 승격 보호를 끄는 opt-out 스위치. "이 플러그인은 React 없이 자기가 DOM을 직접 관리하니 엔진은 자동 승격 오지랖을 끄고 원래 `render: false`를 유지해 달라"는 의도적 선언.

**기본값**: `undefined` (사실상 `false`). **옵션을 생략하면 엔진이 자동 승격 보호를 적용**한다.

**언제 `true`로 설정하는가**:

- 플러그인이 React 컴포넌트가 아니라 JavaScript로 직접 DOM 요소를 조작하는 독립 위젯을 쓸 때 (CKEditor5, Monaco Editor 등)
- 매 keystroke마다 전체 트리 리렌더가 성능상 허용 안 되는 경우
- 플러그인이 자체 `setData()`/`setValue()` 방식으로 UI를 직접 갱신하고 React 재렌더에 의존하지 않는 구조

**언제 생략하는가 (기본)**:

- 일반적인 모든 플러그인. 엔진이 자동으로 정합성 확보
- **초보자는 `selfManaged`를 몰라도 되고 모르는 편이 안전** (safe-by-default)

**그 값을 읽는 쪽**: `render: false` 쓰기는 화면을 다시 그리지 않으므로, 같은 값을 props(`{{_local.form.content}}` 등)로 받는 **다른 컴포넌트**(미리보기·글자 수 표시 등)는 다른 입력이 화면을 다시 그릴 때까지 옛 값에 머문다. 입력 즉시 따라가야 하는 컴포넌트는 `G7Core.state.subscribe()` 로 그 경로를 받아 그린다 — `setGlobalState` 는 다시 그리기를 건너뛰기 전에 리스너를 부른다. 받은 값은 그때의 props 위에서만 쓰고 props 가 바뀌면 props 를 정본으로 돌린다(예: 팝업 플러그인 `PopupPreview` 의 본문 미리보기).

### 플러그인 개발 체크리스트

새 플러그인이 폼 내부에서 `setLocal`을 쓰는 경우 다음을 확인:

- [ ] `setLocal({render: false})`를 호출하는가?
- [ ] 해당 경로의 React 컴포넌트(자동바인딩 대상 Input/Textarea 등)가 폼 안에 존재하는가?
- [ ] 플러그인이 React 밖에서 자체 DOM을 직접 관리하는가?
- [ ] 위 세 질문 모두 YES → `selfManaged: true` 명시 (엔진 승격 예외, 성능 보존)
- [ ] 위 중 하나라도 NO/모르겠음 → **옵션 생략** (엔진이 자동 승격으로 정합성 확보 — 안전한 기본값)
- [ ] `merge: 'replace'` 사용 시 자동바인딩 값 유실 가능성 있음 → 필요 시 `getLocal()` 후 병합하여 `merge: 'deep'` 사용
- [ ] `requires.g7_version`을 engine-v1.43.0 이상 내포 코어 버전으로 상향

### 예시

**일반 플러그인 (대다수)**:

```typescript
G7Core.state.setLocal({ "form.category": "news" });
// render 옵션 생략 → 엔진이 A↔B 동기화 자동 처리
```

**WYSIWYG 에디터 등 자체 DOM 관리 플러그인**:

```typescript
G7Core.state.setLocal(
  { "form.content": editorInstance.getData() },
  {
    debounce: 300,
    debounceKey: `editor-sync-${name}`,
    render: false,
    selfManaged: true,  // ← 자체 DOM 관리 명시. 자동 승격 제외
  }
);
```

### 절대 금지 사항

- `parentFormContext.setState`를 커스텀 핸들러에서 직접 호출하는 경로 우회 금지 — 엔진이 자동바인딩으로 호출하는 내부 API
- 자동 승격 무력화를 위해 `selfManaged: true`를 남용 금지 — 의도적으로 자체 DOM 관리하는 경우에만 사용

> 상세 배경: [`docs/frontend/state-management.md`](../frontend/state-management.md) "이중 저장소 구조" 섹션 참조

---

## 관련 문서

- [README.md](README.md) - 확장 시스템 전체 개요
- [extension-manager.md](extension-manager.md) - Composer 오토로드 관리
- [hooks.md](hooks.md) - 훅 시스템 및 리스너 구현
- [활동 로그 시스템](../backend/activity-log.md) - 활동 로그 Listener, Per-Item Bulk 로깅 규칙
- [module-basics.md](module-basics.md) - 모듈 개발 기초 (비교용)
- [extension-update-system.md](extension-update-system.md) - 확장 업데이트 시스템
- [개발자 화면 가이드](../custom-development.md) - 화면 주소 키·필터, 엔진 없는 화면이 부르는 결제·본인인증·쿠키 동의 API 순서
