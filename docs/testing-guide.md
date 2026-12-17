# 그누보드7 테스트 가이드

> 이 문서는 그누보드7의 테스트 작성 및 실행 규칙을 상세히 설명합니다.

---

## TL;DR (5초 요약)

```text
1. 테스트 통과 = 작업 완료 (작성만으로 불충분!)
2. 신규 기능 = 시나리오 매니페스트(`tests/scenarios/<feature>.yaml`) 작성 + 입력 axis cross product + 후속 효과 체인 전수 검증
3. 도메인 분류(§도메인별 테스트 전략)는 파일 패턴별 위치/형식 가이드 — 단, 매니페스트 의무는 모든 신규 기능에 적용
4. 버그 수정은 "먼저 실패하는 회귀 테스트 작성 → fail 확인 → 수정 → green" 4단계 필수 (단순 UI/UX 수정 — 표시 클래스·정렬·여백·표시용 래퍼만 — 은 예외: [단순 UI/UX 수정](#단순-uiux-수정은-무거운-테스트를-돌리지-않는다))
5. 테스트 실행 중 발견한 무관 에러도 같은 세션에서 함께 처리 (stale test 수정 or 로직 수정)
6. 릴리스 전 composer test-smoke 통과 필수 (Installation 스위트)
7. 백엔드: php artisan test --filter=TestName / _bundled 확장은 _bundled에서 직접 실행
8. settings 디스크는 TestCase 가 전역 페이크 — 실제 설정 파일 오염 차단. 저장 직후 값 검증은 g7_core_settings() 말고 ConfigRepository::getCategory()
```

---

## 목차

- [실제 환경 파일 보호 (settings 디스크 격리)](#실제-환경-파일-보호-settings-디스크-격리)
- [기능 단위 시나리오 매트릭스](#기능-단위-시나리오-매트릭스)
- [도메인별 테스트 전략 매트릭스](#도메인별-테스트-전략-매트릭스)
- [Pre-release Smoke Suite](#pre-release-smoke-suite)
- [버그 수정 시 회귀 테스트 의무](#버그-수정-시-회귀-테스트-의무)
- [테스트 실행 중 발견한 무관 에러 처리](#테스트-실행-중-발견한-무관-에러-처리)
- [필수 원칙](#필수-원칙)
- [모듈/플러그인 프론트엔드 테스트 독립성](#모듈플러그인-프론트엔드-테스트-독립성)
- [DB 를 쓰지 않는 테스트의 커넥션 반납](#db-를-쓰지-않는-테스트의-커넥션-반납)
- [DDL 트랜잭션 격리 문제](#ddl-트랜잭션-격리-문제)
- [테스트 작성 패턴](#테스트-작성-패턴)
- [체크리스트](#체크리스트)

---

## 테스트 DB 스키마 재사용

```
DB 를 쓰는 테스트는 테스트 DB 스키마를 실행 사이에 재사용한다 — 마이그레이션을 다시 돌리지 않는다
마이그레이션 관련 파일이 바뀌면 다음 실행이 자동으로 한 번 처음부터 다시 만든다
처음부터 다시 만들려면: G7_TEST_FRESH_SCHEMA=1 php vendor/bin/phpunit <테스트 파일>
같은 테스트 DB 로 phpunit 을 둘 띄우면 두 번째는 사용 중인 PID 를 알리며 바로 멈춘다
```

### 원리

예전에는 PHP 프로세스마다 테스트 DB 를 코어와 모든 번들 확장 마이그레이션(300개 남짓)으로 처음부터 다시 만들어(`migrate:fresh`)
DB 테스트 1건에도 수십 초가 들었다. 이제 첫 DB 테스트가 아래를 모두 확인하고, 같으면 스키마를 그대로 쓰며 남은 행만 정리한다.

| 확인 항목 | 다르면 |
|---|---|
| 마이그레이션 지문 — 파일 이름·내용, 마이그레이션이 `use` 로 가져오는 클래스 파일, `composer.lock` | 처음부터 다시 만든다 |
| 환경 — DB 서버 판·문자셋·연결 설정 | 처음부터 다시 만든다 |
| DB `migrations` 테이블의 이름 집합 = 마이그레이션 파일 이름 집합 | 처음부터 다시 만든다(반쪽 스키마) |
| DB 실물 구조 지문(`information_schema` 의 테이블·컬럼·인덱스·제약) | 처음부터 다시 만든다 |

- 스키마는 테스트 클래스가 무엇을 선언했든 늘 코어 + 모든 번들 확장 마이그레이션으로 만든다 — 실행 순서와 무관하게 같은 테이블이 있다.
- 남은 행 정리: 비어 있지 않은 테이블을 비우고, 마이그레이션이 넣었던 기준 행을 되돌린다. 빈 테이블의 자동 증가 번호는 초기화하지 않는다 —
  테스트에서 자동 증가 id 를 숫자로 박아 단언하지 않는다.
- `migrations` 기록도 전체 재생 직후의 batch 구성으로 되돌린다 — `migrate:rollback --path` 를 쓰는 왕복 테스트가 앞 실행이 남긴 batch 를 보지 않게 한다.
- 스키마를 바꾸는 테스트는 끝에서 시작 전 구조로 되돌린다. 표를 지웠다 다시 만드는 왕복은 그 표를 고친 뒤 마이그레이션(인덱스·컬럼 추가)까지 다시 올린다 — 빠지면 다음 실행이 전체 재생으로 간다.
- 확장을 「데이터까지 삭제」로 제거하는 테스트처럼 마이그레이션의 표·기록을 지운 채 끝나면, 그 테스트가 끝날 때 빠진 마이그레이션을 다시 올린다
  (확장의 첫 마이그레이션까지 빠졌으면 그 확장 전체를 처음부터) — 다음 판정은 전체 재생 없이 재사용한다. 판정 기록에 `REPAIR` 로 남는다.
- DB 트레이트 없이 테스트 DB 에 쓰는 테스트(INSERT·UPDATE·DELETE·DDL)는 쓰기가 곧바로 커밋된다. 그래서 끝날 때 다음 DB 테스트가
  다시 판정해 남은 행을 정리하게 한다 — 같은 프로세스 뒤 테스트가 그 행과 충돌하지 않는다.
- 시드가 필요한 베이스 클래스(시더를 지정한 `migrateFreshUsing()`)는 판정 때마다 시더를 다시 돌린다.
- 시드 없이 시작해야 하는 확장 베이스(게시판·페이지·hello 모듈)는 그 프로세스에서 처음 쓸 때 시드 없이 남은 행만 정리한 상태를 받고,
  그 뒤에는 앞 테스트가 남긴 상태를 그대로 쓴다 — 예전에 첫 사용 때 스키마를 다시 만들던 것과 같은 결과다.
- 끊긴 이전 실행이 남긴 테스트 DB 연결은 같은 DB 의 잠금을 얻은 뒤, 스키마를 판정·변경하기 전에 한 번 정리한다 —
  다른 실행이 쓰는 중이면 잠금에서 먼저 멈추므로 그 실행의 연결은 건드리지 않는다.
- 기록은 `storage/framework/testing/schema-cache/<DB 이름>.json`, 판정 기록은 `storage/logs/testing-schema-cache.log`(FRESH·RESET·SKIP·REPAIR 와 사유·소요 ms).
  다시 만들기를 시작하기 전에 기록을 지우므로, 중간에 끊긴 실행의 반쪽 스키마를 다음 실행이 재사용하지 않는다.
- 강제 재생 값 `1` 은 프로세스마다 처음 한 번, 그 밖의 값은 실행 ID 로 보고 그 ID 로 아직 다시 만들지 않았을 때만 한 번 다시 만든다
  (예: `export G7_TEST_FRESH_SCHEMA=$(date +%s)` 뒤 여러 phpunit 을 순서대로 실행하면 첫 실행만 다시 만든다). `phpunit.xml` 에는 넣지 않는다.

### 스키마를 바꾸는 테스트

마이그레이션의 `down()`·`up()` 을 직접 부르거나 컬럼을 바꾸는 테스트는 끝날 때 원래 구조로 되돌린다 — 되돌리지 않으면 다음 실행이
구조 지문 불일치로 매번 처음부터 다시 만든다.

```php
$before = StructureChecksum::compute(DB::connection(), DB::connection()->getDatabaseName());
try {
    // down() → 단언 → up()
} finally {
    $migration->up(); // 단언이 실패해도 되돌린다
}
$this->assertSame($before, StructureChecksum::compute(DB::connection(), DB::connection()->getDatabaseName()));
```

`DatabaseTransactions` 테스트 안의 DDL 은 MySQL 이 트랜잭션을 암묵 커밋한다. 테스트 베이스가 이를 감지해 다음 테스트 전에 다시 판정하지만,
새 테스트에서는 DDL 을 트랜잭션 밖에서(위 패턴) 다룬다.

## 앱을 쓰지 않는 테스트 — PureTestCase

```
배열·문자열·값 객체만 다루는 테스트는 Tests\PureTestCase 를 상속한다 — 앱을 부팅하지 않는다(테스트당 약 0.2초 절약)
PureTestCase 상속 파일에서 app()·config()·파사드·DB·HTTP 테스트 호출·__() 등을 쓰면 정적 검사가 오류로 잡는다 → 원래 베이스로 되돌린다
확장 테스트도 순수 테스트면 PureTestCase 를 상속할 수 있다(그 밖에는 ModuleTestCase·PluginTestCase)
```

## _bundled 확장 직접 테스트

```
✅ _bundled 디렉토리에서 PHPUnit/Vitest 직접 실행 가능
✅ 활성 디렉토리(modules/vendor-module/)로 복사 불필요
✅ tests/bootstrap.php가 _bundled를 자동으로 우선 오토로드
프로덕션 반영은 별도로 module:update 필요 (테스트만 직접 가능)
```

### 백엔드 (PHPUnit)

```bash
# _bundled 모듈 테스트 — 바꾼 코드에 걸리는 테스트 파일 경로를 나열한다
php vendor/bin/phpunit modules/_bundled/sirsoft-ecommerce/tests/Feature/Http/Controllers/Admin/ShippingPolicyControllerTest.php

# 같은 확장의 여러 파일은 한 번에(확장마다 한 실행)
php vendor/bin/phpunit modules/_bundled/sirsoft-ecommerce/tests/Feature/A/XTest.php modules/_bundled/sirsoft-ecommerce/tests/Unit/YTest.php

# 메서드 단위로 더 좁힐 때만 --filter 를 덧붙인다
php vendor/bin/phpunit modules/_bundled/sirsoft-ecommerce/tests/Feature/Http/Controllers/Admin/ShippingPolicyControllerTest.php --filter=test_store

# _bundled 플러그인 테스트
php vendor/bin/phpunit plugins/_bundled/sirsoft-tosspayments/tests/Feature/HookPayloadSecretTest.php
```

확장 `tests` 디렉터리를 통째로 돌리거나 경로 없이 `--filter` 만 주지 않는다. `--filter` 는 스위트의 모든 테스트 파일을 읽어 들인 뒤에
고르므로 실행마다 수 초와 수백 MB 를 더 쓰고, 넓은 필터는 수천 건을 한 번에 돌려 로컬 MySQL 을 멈추게 한다.
코어와 확장 테스트는 실행을 나눈다(확장 베이스 클래스의 시드·오토로드 준비가 확장 단위다).

### 프론트엔드 (Vitest)

```bash
# _bundled 모듈 디렉토리에서 직접 실행 — 바꾼 영역의 테스트 파일·패턴을 지정한다
cd modules/_bundled/sirsoft-ecommerce
powershell -Command "npm run test:run -- ShippingPolicy"
```

**타입 검사** (7.2.0): 루트 `tsconfig.json` 은 두 설정을 잇기만 하고 직접 검사하는 파일이 없다 — 브라우저 코드는 `tsconfig.app.json`(시험 제외, Node 타입 없음), 시험 파일은 `tsconfig.test.json`(Node 타입과 Vitest 전역)이 맡는다. 둘 다 검사하려면 `npx tsc -b`, 하나만이면 `npx tsc -p tsconfig.app.json`·`npx tsc -p tsconfig.test.json` 을 쓴다(`npx tsc -p tsconfig.json` 은 아무것도 검사하지 않는다). 템플릿은 원본(`templates/_bundled`)만 검사하고 설치 사본(`templates/<식별자>`)은 넣지 않는다.

### 동작 원리

`tests/bootstrap.php`가 `_bundled` 디렉토리의 코드를 활성 디렉토리보다 먼저 등록(prepend)합니다:

1. `_bundled` module.php/plugin.php → classmap 선점 (require_once)
2. `_bundled` src/ → PSR-4 prepend 등록 (활성 디렉토리보다 우선 검색)
3. `autoload-extensions.php` → 이미 로드된 _bundled 항목은 스킵
4. Manager/RouteServiceProvider → `class_exists` 가드로 중복 선언 방지
5. 확장 `vendor/` → 제3자 composer 패키지만 골라 별도 로더로 등록

### 확장의 제3자 composer 패키지

확장이 자기 `composer.json` 으로 들여온 제3자 패키지(예: HTML 정화 라이브러리)는 `tests/bootstrap.php`
가 등록합니다. 확장별 테스트 베이스 클래스에서 같은 일을 다시 하지 않습니다 — 규칙이 두 곳으로
갈라지면 한쪽만 고쳐져 조용히 어긋납니다.

```
금지: 확장 vendor 의 autoload.php 를 그대로 require
필수: 생성된 맵에서 제3자 항목만 골라 vendorDir 없는 로더로 등록
```

그 오토로더를 그대로 쓰면 두 가지가 오류 없이 깨집니다.

1. 확장 **자신의** PSR-4 와 files 를 활성 디렉토리로 매핑하고 자신을 prepend 로 걸어, 위 2번의
   `_bundled` 등록을 이깁니다. 테스트가 `_bundled` 가 아니라 활성 디렉토리 사본을 검증하게 되어
   "`_bundled` 에서만 작업한다" 는 규율이 조용히 깨집니다.
2. Composer 로더는 `vendorDir` 를 가지면 등록 로더 목록의 맨 앞에 자신을 넣는데, 테스트용 앱
   생성이 그 첫 항목에서 base path 를 유추합니다. 이후 테스트의 앱 부팅이 확장 디렉토리에서
   `bootstrap/app.php` 를 찾다 실패합니다. (운영 진입점은 base path 를 명시 전달하므로 영향이 없습니다.)

이 결손은 그 패키지를 쓰는 코드 경로를 아무도 테스트하지 않는 동안 드러나지 않습니다. 확장에
제3자 패키지를 추가하면 그 패키지를 실제로 로드하는 테스트를 함께 두고, 로드 실패를 skip 이 아니라
단언 실패로 드러냅니다.

### 주의사항

```
_bundled 테스트 통과 ≠ 프로덕션 반영 완료
✅ 프로덕션 반영: module:update / plugin:update 커맨드 필수
_bundled 코드 변경 시 module.json 버전 올리기 필수 (업데이트 감지용)
```

---

## DB 를 쓰지 않는 테스트의 커넥션 반납

```
RefreshDatabase 를 안 쓰는 테스트가 70여 개를 넘기면 SQLSTATE[HY000] [1040] Too many connections
→ 원인은 테스트 코드가 아니라 커넥션 누수. tearDown 에서 DB::disconnect() 로 반납한다.
```

DB 를 직접 쓰지 않는 테스트라도 `__()` 다국어 조회 등으로 커넥션이 열린다. `RefreshDatabase` 를 쓰는 테스트는 트레이트가 뒷정리로 `disconnect()` 를 해 주지만, 안 쓰는 테스트는 그 경로가 없어 커넥션이 **테스트당 2개씩**(read/write 분리) 쌓인다. 한 프로세스에서 한도를 넘기는 순간, 그 뒤로 실행되는 **엉뚱한 테스트들이 무더기로** 실패한다 — 실패 지점과 원인 지점이 달라서 원인을 테스트 코드에서 찾으면 시간을 버린다.

증상 판별: 개별 실행은 통과하는데 스위트로 묶으면 `[1040] Too many connections` 가 나고, 실패 건수가 실행 순서 뒷부분에 몰린다.

조치 — 해당 테스트군의 베이스 클래스에서 커넥션을 반납한다:

```php
protected function tearDown(): void
{
    DB::disconnect();
    parent::tearDown();
}
```

`Tests\TestCase` 를 고치지 않는다. 그쪽은 `RefreshDatabase` 테스트와 공유하는데 그 커넥션에는 열린 트랜잭션이 걸려 있어, 뒷정리 순서를 건드리면 롤백이 깨진다. 실제 사례는 `tests/Unit/Support/LayoutMarkup/LayoutMarkupTestCase.php` 참조.

> 현재 `Tests\TestCase::tearDown()` 은 트랜잭션이 걸리지 않은 연결만 골라 닫는다(`purgeIdleDatabaseConnections()`) — `Tests\TestCase` 를 그대로 상속한 테스트는 따로 반납하지 않아도 된다. 위 조치는 별도 베이스 클래스를 둔 테스트군에만 해당한다. 앱을 쓰지 않는 테스트는 `Tests\PureTestCase` 를 상속하면 연결 자체가 없다.

## 확장 테스트 베이스 클래스

```
필수: 모듈 → ModuleTestCase, 플러그인 → PluginTestCase 상속 (Tests\TestCase 직접 상속 금지)
```

모듈/플러그인의 모든 테스트 클래스는 해당 확장이 제공하는 `ModuleTestCase` 또는 `PluginTestCase`를 상속해야 합니다. `Tests\TestCase`를 직접 상속하면 확장의 마이그레이션이 실행되지 않아 DB 테이블 부재 에러가 발생합니다.

### 올바른 패턴

```php
// ✅ 모듈 테스트
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

class OrderActivityLogListenerTest extends ModuleTestCase
{
    // ModuleTestCase가 마이그레이션, 오토로드, ServiceProvider 등록을 자동 처리
}

// ✅ 플러그인 테스트
use Plugins\Sirsoft\Tosspayments\Tests\PluginTestCase;

class PaymentServiceTest extends PluginTestCase
{
    // PluginTestCase가 마이그레이션, 오토로드, ServiceProvider 등록을 자동 처리
}
```

### 잘못된 패턴

```php
// ❌ Tests\TestCase 직접 상속 → 확장 마이그레이션 미실행 → DB 테이블 부재 에러
use Tests\TestCase;

class OrderActivityLogListenerTest extends TestCase
{
    // Order::whereIn() 호출 시 "Base table or view not found" 에러 발생
}
```

### ModuleTestCase/PluginTestCase가 제공하는 기능

| 기능 | 설명 |
|------|------|
| 마이그레이션 | 코어 + 확장 마이그레이션 자동 실행 |
| 오토로드 | 확장 네임스페이스 PSR-4 등록 |
| ServiceProvider | Repository 바인딩 등 확장 서비스 등록 |
| 라우트 | 확장 API 라우트 등록 |
| 기본 역할 | admin/user 역할 자동 생성 |

### 위치

| 확장 | 베이스 클래스 위치 |
|------|-------------------|
| 모듈 | `modules/_bundled/{identifier}/tests/ModuleTestCase.php` |
| 플러그인 | `plugins/_bundled/{identifier}/tests/PluginTestCase.php` |

---

## 확장 격리 (requiredExtensions)

코어 테스트는 기본적으로 확장(모듈/플러그인)이 격리된 상태로 실행됩니다.
테스트가 특정 확장을 필요로 하면 `$requiredExtensions` 프로퍼티로 명시합니다.
이 선언은 두 가지를 동시에 수행합니다:

1. **마이그레이션 로드** — `RefreshDatabase`의 `migrate:fresh` 실행 시 해당 확장의 마이그레이션도 함께 실행
2. **확장 로딩 allowlist** — testing 환경에서 명시한 확장의 ServiceProvider / route 만 등록 허용

```php
class ResourceAbilitiesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * sirsoft-marketing 플러그인이 User 리소스 훅에 개입하므로 명시
     */
    protected array $requiredExtensions = [
        'plugins/sirsoft-marketing',
    ];
}
```

### 격리 동작 (allowlist)

`$requiredExtensions` 미선언 코어 테스트는 어떤 모듈/플러그인의 ServiceProvider 도
등록되지 않습니다. 이로써 한 확장의 전역 미들웨어(예: GDPR `CookieConsentMiddleware`)가
무관한 코어 테스트에 개입하는 것을 차단합니다.

- 확장의 ServiceProvider 바인딩 / route / 전역 미들웨어가 필요한 테스트는
  그 확장을 `$requiredExtensions` 에 명시해야 합니다.
- 확장 자체 테스트(`ModuleTestCase` / `PluginTestCase` 상속)는 테스트 파일 경로로
  자기 확장을 자동 탐지(`selfExtension()`)하므로 별도 선언이 불필요합니다.
  다른 확장에 의존하는 경우(예: 이커머스 테스트가 결제 플러그인 필요)만 명시합니다.
- 격리는 testing 환경에서만 동작합니다 — 운영/개발 환경의 확장 로딩은 영향받지 않습니다.
- `ModuleManager::loadModules` / `PluginManager::loadPlugins`(hook listener / config /
  채널 등록 경로)에는 격리가 적용되지 않습니다.

### 경로 형식

프로젝트 루트 기준 상대 경로로, `database/migrations` 디렉토리가 자동 추가됩니다:

| 선언값 | 실제 로드 경로 |
|--------|---------------|
| `'plugins/sirsoft-marketing'` | `plugins/sirsoft-marketing/database/migrations` |
| `'modules/sirsoft-ecommerce'` | `modules/sirsoft-ecommerce/database/migrations` |
| `'plugins/_bundled/sirsoft-marketing'` | `plugins/_bundled/sirsoft-marketing/database/migrations` |

### 동작 원리

마이그레이션 등록과 allowlist 주입은 서로 다른 훅 시점에 일어납니다:

- **allowlist 주입** — `TestCase::setUp()` 최상단에서 `ExtensionTestAllowlist::set()` 호출.
  `parent::setUp()`의 `createApplication()`(= 모든 ServiceProvider register/boot)보다
  먼저 실행되어야 provider 가드가 올바른 시점에 적용됩니다.
- **마이그레이션 등록** — `TestCase::setUpTraits()`에서 `RefreshDatabase::refreshDatabase()`
  호출 전에 확장 마이그레이션 경로를 `migrator`에 등록:
  1. `setUpTraits()` → `loadExtensionMigrations()` (확장 경로 등록)
  2. `parent::setUpTraits()` → `RefreshDatabase::refreshDatabase()` → `migrate:fresh` (코어 + 확장 함께 실행)

### 주의사항

```
afterApplicationCreated()는 setUpTraits() 이후 실행되므로 마이그레이션 등록에 사용 불가
beforeRefreshingDatabase()는 RefreshDatabase 트레이트가 부모 클래스 메서드를 가리므로 사용 불가
✅ setUpTraits() 오버라이드가 유일하게 작동하는 훅 포인트
```

---

## 실제 환경 파일 보호 (settings 디스크 격리)

`settings` 디스크의 root 는 `storage/app/settings` — 개발/운영이 실제로 사용하는 설정 파일 그 자체다. 설정 저장 경로를 타는 테스트(설정 API 호출, `ConfigRepository::saveCategory()`)는 이 파일을 그대로 덮어쓰며, `RefreshDatabase` 는 DB 만 되돌리므로 오염이 잔류한다.

`Tests\TestCase` 가 앱 부팅 직후 `Storage::fake('settings')` 로 전역 격리한다. 테스트에서 별도 조치는 필요 없다.

```text
✅ 설정 저장 테스트 = 추가 조치 불필요 (TestCase 가 이미 격리)
❌ Storage::fake('settings') 를 테스트마다 중복 호출 — 불필요
❌ 격리를 우회해 storage/app/settings 를 직접 읽고/쓰기 — 실제 환경 오염
```

### 저장 직후 값 검증

`g7_core_settings()` / `config('g7_settings.*')` 는 **부팅 시점에 적재된 값**이라 같은 프로세스에서 저장 직후에는 갱신되지 않는다. 저장 결과를 검증하려면 저장소를 직접 읽는다.

```php
// ❌ 저장했는데 부팅 시점 값이 나온다
$this->assertSame(20000, g7_core_settings('seo.sitemap_urls_per_file'));

// ✅ 저장소 실제 값 조회
$seo = app(ConfigRepositoryInterface::class)->getCategory('seo');
$this->assertSame(20000, $seo['sitemap_urls_per_file']);
```

### 배경 (회귀 사례)

격리 도입 전에는 `Storage::fake('settings')` 를 쓰는 테스트가 1개뿐이라, 설정 저장 테스트를 돌릴 때마다 개발 환경의 실제 설정이 테스트 값으로 대체됐다. 실측 피해: `general.json` 의 사이트명이 `"Test"`, 언어가 `ja` 로 바뀌어 **개발 사이트 언어가 일본어로 전환**되어 있었고, SEO/캐시 TTL 도 테스트 값으로 덮여 운영자가 지정한 값이 사라졌다. 테스트는 계속 green 이라 조용히 누적됐다.

회귀 가드: `tests/Feature/Settings/SettingsDiskIsolationTest.php` (격리 해제 시 FAIL).

`Storage::fake()` 는 **해석된 디스크 인스턴스만 교체**하고 `config('filesystems.disks.settings.root')` 는 실경로로 남는다. 격리 여부를 판정할 때는 `Storage::disk('settings')->path('')` 를 봐야 한다.

---

## 기능 단위 시나리오 매트릭스

테스트 코드를 추가하기 전에 소유 시나리오의 입력 조건과 후속 효과를 정의·갱신한다. 기존 테스트 파일에 메서드만 추가하는 경우도 같다. `test_files`로 파일을 연결하고 각 테스트에 `@scenario` 또는 `@effects`를 붙인다. 클래스·파일 상단의 포괄적 마킹이 새 테스트의 매핑을 대신하지 않는다. 매핑 표시는 실제 단언과 대조해야 하며 작성 순서와 단언의 의미는 자동 검증만으로 증명할 수 없다.

```text
필수: 신규 기능 또는 도메인 표면 변경 시 시나리오 매니페스트 작성/갱신 (tests/scenarios/<feature>.yaml)
필수: 매니페스트의 입력 axis cross product 와 후속 효과 체인을 모두 테스트로 커버
의의: OrderCalc 수준 = 단순 분기 망라가 아니라 "기능에 영향을 주는 모든 도메인 변수 조합 + 모든 부수효과" 검증
```

### 매니페스트 의무 트리거

다음 변경 중 하나라도 있으면 매니페스트 작성/갱신:

1. 새 라우트 등록 (`routes/**`, 모듈/플러그인 `routes/`)
2. 새 Service public 메서드 (도메인 행위)
3. 새 Event 발행 / Hook 등록 / Listener 등록
4. 새 Controller action
5. 결제/배송/쿠폰/마일리지/주문/회원 등 핵심 도메인 표면 변경
6. 새 모듈/플러그인의 도메인 기능 추가

매니페스트 면제(트리거 외): 단순 리팩토링, 번역 키 추가, 렌더링/스타일 수정, DTO 필드 추가만, 테스트 코드 자체 수정.

### 커버리지 검사 면제는 축 한정으로 적는다

`test-scenario-coverage` 룰은 네 축(`cross_product` · `effects` · `sub_flows` · `test_files`)을 검사한다. 면제가 필요하면 **침묵시킬 축만** 대괄호에 적는다 — 적지 않은 축은 계속 검사된다.

```yaml
# audit:allow test-scenario-coverage[cross_product] reason: 9축 105,840 조합은 전개가 무의미하고 핵심 회귀는 test_files 가 커버
feature: ...
```

대괄호를 생략하면 **네 축 전부**가 침묵한다. 그 형태는 레거시이며 새 매니페스트에서 쓰지 않는다 — 사유에 "핵심 회귀 가드는 `test_files` 의 통과 테스트로 커버" 라고 적으면서 정작 그 `test_files` 존재 검사까지 끄는 자기무효가 되기 때문이다(전면 면제분에서 `test_files` 미존재 34건이 실측됐다). 전면 면제 뒤에 쌓인 결손은 저장소 검사가 건수를 재고 늘지 않게 잠그고 있다.

### 매니페스트 위치

| 범위 | 위치 |
|------|------|
| 코어 기능 | `tests/scenarios/<feature>.yaml` |
| 모듈 기능 | `modules/_bundled/<id>/tests/scenarios/<feature>.yaml` |
| 플러그인 기능 | `plugins/_bundled/<id>/tests/scenarios/<feature>.yaml` |

### 매니페스트 양식

```yaml
feature: order_payment_pg_toss
description: 토스 PG 를 통한 주문 결제 흐름
test_files:
  - modules/_bundled/sirsoft-ecommerce/tests/Feature/Payment/TossPgPaymentTest.php
  - plugins/_bundled/sirsoft-tosspayments/tests/Feature/WebhookTest.php

# 입력 axis — 모든 조합이 테스트로 커버되어야 함
axes:
  user_type: [member, guest]
  mileage_enabled: [true, false]
  product_options: [single, multi_option, bundle]
  shipping_region: [domestic, jeju, remote_island]
  shipping_policy: [free, fixed, range_based, conditional_free]
  coupon_applied: [none, product, category, all]
  currency: [krw, usd_with_fx]
  rounding_unit: [1, 10, 100]

# cross product 에서 의미 없는 조합 — 명시적 컷
exclusions:
  - { user_type: guest, mileage_enabled: true, reason: "비회원은 마일리지 사용 불가" }

# 후속 효과 체인 — 각 단계가 테스트에서 검증되어야 함
effects:
  - webhook_received
  - payment_approved
  - mileage_deducted
  - notification_sent_to_user
  - notification_amount_matches_total
  - vat_calculated
  - tax_free_amount_split
  - coupon_marked_used
  - inventory_decremented

# 보조 흐름 (취소/환불 등)
sub_flows:
  - id: partial_cancel
    effects: [shipping_policy_recalculated, discount_recalculated, mileage_partial_refunded]
  - id: full_cancel
    effects: [payment_voided, mileage_fully_refunded, coupon_unused, inventory_restored]
```

### 테스트 ↔ 매니페스트 매핑 규약

테스트 메서드 docblock 에 axis 값과 검증한 effects 를 표기:

```php
/**
 * @scenario user_type=member, mileage_enabled=true, product_options=single,
 *           shipping_region=jeju, shipping_policy=fixed, coupon_applied=product,
 *           currency=krw, rounding_unit=10
 * @effects payment_approved, mileage_deducted, notification_sent_to_user,
 *          notification_amount_matches_total, vat_calculated, coupon_marked_used,
 *          inventory_decremented
 */
public function test_pg_payment_member_with_mileage_to_jeju(): void { ... }
```

TypeScript 테스트는 `// @scenario` / `// @effects` 주석 동일 사용. 축 조합 없이 효과만 재는 시험은 바로 앞에 `// @effects` 한 줄만 달아도 그 시험의 효과로 읽힌다.

자동 검증이 매니페스트 cross product 와 effects 항목을 테스트 docblock 마킹과 대조하여 누락을 검출한다 (자동 차단).

마킹은 **메서드 단위**다. 두 형태는 정적 검사가 거부한다:

- **클래스/파일 docblock 전용 `@effects`** — 「이 파일 어딘가가 떠받친다」는 선언일 뿐 어느
  테스트가 그 효과를 재는지 가리키지 않는다. 그 효과를 실제로 재는 **메서드**의 docblock 에
  옮긴다(한 효과를 여러 메서드가 재면 각각). 파일/클래스 레벨 요약이 필요하면 마커 토큰을
  걷어낸 평문으로 적는다(아래 「평문 요약」 절).
- **어느 매니페스트도 선언하지 않은 axis 이름의 `@scenario`** — 선언(axes)과 마킹은 같아야
  한다(선언 = 마킹). 그런 마킹은 어떤 조합의 지문과도 맞지 않아 커버 계산에서 조용히 빠진다.
  테스트가 실제로 재는 입력 축이면 매니페스트 `axes` 에 올리고(값은 마킹에서 도출), 파일
  하나에서만 뜻이 있는 지역 구분자면 평문으로 내리고 선언된 축·소속 슬러그로 다시 마킹한다.
  한 테스트 파일을 여러 매니페스트가 공유하는 것은 정상이며, 그 파일을 선언한 매니페스트 중
  하나라도 그 이름을 선언하면 된다.

#### 항목 구분자는 쉼표뿐이다

마커 파서는 축과 effects 를 **쉼표로만** 분리한다. 요약을 적을 때 흔히 쓰는 `×`(곱)나 `+`(더하기)를 구분자로 두면 여러 항목이 **한 문자열로 뭉쳐** 등록된다.

| ❌ 금지 | 실제 등록 결과 |
| --- | --- |
| `@scenario feat a=1 × b=2` | 축 1개 `{a: "1 × b=2"}` — 실재하지 않는 조합 |
| `@effects x + y + z` | 효과 1개 `"x + y + z"` — x·y·z 는 미등록 |
| `@scenario a + b + c` (`=` 없음) | 빈 조합 `{}` — 아무것도 커버하지 않음 |

**같은 축 이름을 두 번 적으면 조합으로 전개된다.** 종전에는 뒤엣값이 앞엣값을 조용히
덮어 마킹 하나가 사라졌다 — `@scenario viewer=guest, viewer=author` 는 `viewer=author`
하나로 읽혔다. 지금은 두 조합(`viewer=guest` · `viewer=author`)으로 전개되므로 **덮는
조합이 느는** 방향이며, 그래서 이 변경이 새 미커버를 만들지 않는다.

그렇게 만들어진 마커는 **어떤 조합도 커버하지 못하는 죽은 마커**다. 게다가 cross product 대조는 "매니페스트가 요구하는 항목이 마커에 있는가" 만 보고 마커 쪽에 생긴 쓰레기 항목은 무시하므로, 구분자를 틀려도 전 게이트가 조용히 통과한다 — 실제로 33건이 그렇게 쌓였다.

#### 평문 요약(`커버 축:`)은 마커가 아니다

클래스가 여러 축 값을 걸친다는 서술은 마커로 적을 수 없다 — 파서에 그런 문법이 없어 `=[a|b]` 같은 표기는 축 값이 통째로 버려진다. 그래서 저장소는 그 서술을 **평문 한 줄**로 내린다:

```php
 * 커버 축: task_outcome done·failed_db·failed_extension / resume_point first_pending·retry_after_failure
```

이 줄은 사람이 읽는 요약이며 **어떤 도구도 해석하지 않는다.** 그래서 두 가지를 지킨다.

- 여기에 적은 이름이 매니페스트 `axes` 와 같아야 할 의무는 없다(대조되지 않는다). 다만 다르면 다음 사람이 "이 축은 이미 덮여 있다" 로 오독하므로, 매니페스트에 있는 축이면 **같은 이름**을 쓴다.
- 커버리지의 근거는 언제나 `@scenario` / `@effects` 와 매니페스트다. 평문 요약이 늘어난다고 커버리지가 늘지 않는다.

항목이 여럿이면 `, ` 로 적고, 파일/클래스 레벨의 **요약**이라면 마커 토큰을 걷어내 평문으로 내린다. 파일 레벨에 effects 목록을 몰아 적으면 그 메서드가 하나도 없어도 "언급됨" 으로 집계되어 커버리지가 부풀고, 메서드 삭제가 무증상 green 이 된다 — 마커는 test 에만 둔다.

```php
/**
 * 축 요약(마커 아님 — 평문): actor, operation, outcome.
 */
```

구분자 형식은 자동 검증이 강제한다 (자동 차단).

#### 소속 슬러그(`=` 없는 한 토큰)는 매니페스트 이름이어야 한다

`@scenario board-blinded-original-access` 처럼 `=` 없이 이름 하나만 적은 마커는 축 조합이 아니라 **이 파일이 어느 매니페스트에 속하는지**를 적는 소속 표기다. 파서는 이 토큰을 조합으로 읽지 않으므로 커버리지에 더해지지 않는다. 대신 그 이름은 반드시 실재하는 매니페스트의 파일명(확장자 뺀 이름), `feature`, `sub_flows[].id` 중 하나와 같아야 한다. 어느 매니페스트로도 해석되지 않는 이름은 자동 검증이 차단한다.

| 적고 싶은 것 | 쓰는 형태 |
| --- | --- |
| 파일이 속한 매니페스트 | `@scenario <매니페스트 파일명>` (여럿이면 `, ` 로) |
| 축 조합 | `@scenario <axis>=<value>, <axis>=<value>` |
| 케이스 이름(매니페스트와 무관한 라벨) | `케이스(마커 아님 — 평문): <이름>` |
| 여러 축 값을 걸친다는 서술 | `커버 축(마커 아님 — 평문): <axis> <값>·<값> / …` |

소속 슬러그는 테스트별 매핑이 아니다. 테스트 하나하나에는 축 조합(`axis=value`) 또는 `@effects` 가 있어야 하고, 슬러그만 단 테스트는 매핑 누락으로 차단된다. 무조건 건너뛰도록 선언한 시험(`test.skip(...)`, `it.skip(...)`, `describe.skip` 안의 시험)은 실행되지 않아 재는 효과가 없으므로 매핑 대상이 아니고, 거기 단 마킹은 커버리지에 세지 않는다. 재지 않는 효과를 적어 커버리지를 부풀리지 않는다. 다시 켤 때 매핑을 단다. 조건부 건너뜀(`skipIf`, `runIf`)은 실행될 수 있으므로 매핑 대상이다. `it.todo(...)` 는 건너뜀이 아니라 계획된 시험 골격이라 매핑 대상이다.

#### 한 docblock 은 조합 하나를 덮는다

마커 추출기는 docblock 하나에서 `@scenario` 를 **한 건만** 읽는다. 같은 docblock 에 두 번째 줄을
더하면 그 조합은 등록되지 않고, cross product 대조가 그 칸을 미커버로 낸다.

DataProvider 로 한 메서드가 여러 조합을 실제로 돌리는 경우는 그래서 다르게 적는다 — 나머지
조합은 메서드 **바깥의 라인 주석** `// @scenario …` 로 병기한다. 라인 주석 경로의 추출기는
파일 전체를 훑으므로 PHP 에서도 동작한다.

```php
// 이 DataProvider 가 함께 검증하는 24조합 (docblock 은 @scenario 를 1건만 인식하므로 라인 주석으로 병기).
// @scenario fee_mode=fixed, claim_type=return, currency=order_snapshot
// @scenario fee_mode=fixed, claim_type=return, currency=no_snapshot
// ... (행렬 전건)

/**
 * @effects claim_shipping_fee_fixed_mode_uses_the_declared_amount
 */
#[DataProvider('fixedModeCustomerAxisProvider')]
public function test_fixed_mode_charges_the_declared_amount(...): void { ... }
```

병기한 조합은 **그 DataProvider 가 실제로 도는 행**이어야 한다. 행렬과 주석이 어긋나면 커버리지는
초록인데 그 칸을 아무도 재지 않는 상태가 된다 — 라인 주석은 마커일 뿐 실행되지 않으므로, 주석을
먼저 늘리고 행을 나중에 채우는 순서는 쓰지 않는다.

#### 마커와 매니페스트는 양방향으로 맞춘다

cross product·effects 대조는 **매니페스트 → 마커** 한 방향이다. 반대 방향 — 테스트가 `@effects X` 로 회귀 핀을 걸었는데 매니페스트의 `effects` 에 `X` 가 없는 경우 — 는 어떤 검사도 잡지 않고 초록으로 남는다.

매니페스트가 커버리지의 단일 출처이므로, 그 누락은 **커버리지가 실제보다 작게 보이는** 결과를 낳는다. 매니페스트만 읽는 다음 작업자에게 그 축은 "덮이지 않은 것" 이고, 하필 빠진 것이 넓게 깨지던 결함의 회귀 핀이면 그 결함이 다시 열린 것처럼 읽힌다.

매니페스트나 그 `test_files` 를 손댄 작업은 두 수를 함께 센다 — `effects` 항목 수와, 그 파일들의 `@effects` 마커가 참조하는 이름의 수. 어긋나면 어느 쪽이 빠졌는지 확인하고 맞춘다.

### 아직 재는 테스트가 없는 효과 — `pending_effects`

효과를 선언해 두고 재는 테스트가 없는 상태를 `effects` 에 그대로 두면 「미검증」으로 막히고,
지우면 그 효과가 필요했다는 사실 자체가 사라진다. 그 중간이 `pending_effects` 다 — 미작성
효과의 **원장**이다.

```yaml
effects:
  - measured_effect_one          # 재는 테스트가 있는 것만 남긴다

# 미작성 원장 — 재는 테스트가 생기면 effects 로 승격한다 (지우지 않는다)
pending_effects:
  - effect_not_yet_measured
```

- `effects` 와 `pending_effects` 에 같은 이름이 함께 있으면 오류다 — 한 이름이 「검증됨」과
  「미작성」 두 선언을 동시에 받을 수 없다.
- `pending_effects` 의 이름이 테스트 `@effects` 에 이미 마킹돼 있으면 오류다 — 재는 테스트가
  생겼으면 `effects` 로 승격해야 한다.
- 개수는 정적 검사가 경고로 노출한다 — 원장이 조용히 쌓이지 않게 한다.

### cross product 폭발 관리

축이 많아 cross product 가 비현실적으로 커질 때:

1. `exclusions` 로 의미 없는 조합 제외 (이유 명시 필수)
2. **Pairwise (all-pairs)** 전략 허용: 매니페스트에 `coverage_strategy: pairwise` 명시 시 모든 axis 쌍의 모든 조합만 커버 (n축 → O(n²) 케이스). 단순 분기형 axis(true/false) 가 많을 때 유효
3. 그래도 폭발하면 **상위 axis 분리**: 매니페스트를 도메인별로 분할 (예: `order_payment_pg_toss_member.yaml`, `order_payment_pg_toss_guest.yaml`)

#### 여러 세션에 나눠 채우는 매니페스트

축을 늘리면 선언 셀이 곱으로 커져 한 세션에 다 채우지 못할 때가 있다. 이때 축을 **아직 선언하지
않는** 선택지는 두지 않는다 — 선언하지 않은 축은 모집단에서 빠질 뿐 검사가 울리지 않으므로,
"재지 않았다" 가 코드 어디에도 남지 않는다.

축은 전부 선언하고, 아직 차례가 오지 않은 몫을 `exclusions` 로 남긴다. 커버리지 검사에는 "미커버"
를 선언하는 필드가 없어 그것이 유일한 표현 수단이다.

```yaml
exclusions:
  # ↓ 제외가 아니라 이월이다. 실재하는 조합이고 언젠가 재어야 하며, 담당이 정해져 있다.
  - { fee_mode: original_policy, fault: seller, reason: "이월(2단계) — 원 정책 모드의 판매자 귀책 24셀. 제외가 아니라 아직 재지 않은 칸이다" }
```

검사는 **제외와 이월을 구분하지 못한다.** 둘을 가르는 것은 사유 문구뿐이므로 세 가지를 반드시 적는다 —
이월이라는 사실 · 셀 수 · 담당(후속 세션/이슈). 셋 중 하나라도 빠지면 다음 사람이 그것을 영구 제외로
읽고, 그 칸은 다시 열리지 않는다.

담당 세션은 자기 몫의 `exclusions` 줄을 지우는 것으로 착수한다. 지우는 즉시 검사가 미커버 셀을
열거하므로 몫을 따로 셀 필요가 없다. 마지막 몫까지 지워져 `exclusions` 에 이월 줄이 남지 않는 것이
그 축이 다 채워졌다는 신호다.

이월이 남아 있는 동안 그 매니페스트의 **선언 셀 수는 전체 곱이 아니라 개방된 수**다. 진척을 적을
때 둘을 섞지 않는다.

### 대규모 시나리오 축(scale)

큐/스케줄러/배치 생성처럼 데이터가 누적되면 붕괴할 수 있는 기능은 대용량(scale) 축을 매니페스트에 선언하고, 규모 의존 결함(유계 메모리·분할 정확성·전량 적재 회피 등)을 회귀 가드로 고정한다. 배경: 사이트맵 생성 잡이 1.4M 게시글을 전량 in-memory 적재해 반복 OOM 붕괴한 사례(공개 #79).

**스키마** (`scale` = block-array of flow objects — 내장 YAML fallback 파서가 flow 객체만 중첩 파싱하므로 `- { ... }` 형태):

```yaml
scale:
  - { n: 1500000, dataset: posts+products, assert: [bounded_peak_memory, child_count_correct, no_full_table_load] }
```

- `n`: 데이터셋 규모(건수). 10만 이상이어야 scale 축의 의미가 있다.
- `dataset`: 대용량 데이터셋 설명(선택).
- `assert`: 이 규모에서 검증할 단언(snake_case). 실 대용량 DB 대신 합성 iterator·계측(예: `memory_get_peak_usage`, `DB::listen`, 방송 스로틀 카운트)으로 성질을 고정해도 된다.

**테스트 마킹** — `effects` 처럼 테스트 docblock `@scale` 마킹으로 각 assert 를 커버:

```php
/**
 * @scale n=1500000 asserts=bounded_peak_memory, child_count_correct
 */
public function test_large_volume_splits_and_keeps_memory_bounded(): void { ... }
```

TypeScript 테스트는 `// @scale ...` 라인 주석 동일 사용.

**강제 룰 2종** (자동 차단):

| 규율 | 대상 | 검출 |
|----|------|------|
| 규모 축 필수 | `tests/scenarios/**/*.yaml` | batch/generation 매니페스트(test_files 에 `/Jobs/`·`Generator` 또는 tags `[batch]`/`[generation]`)인데 scale 축 없음 / n<100000 / assert 미커버 |
| 볼륨 의존 클래스의 규모 테스트 | `app/Jobs/**`·`**/*Generator.php` | 소스 변경 시 그 클래스를 언급하고 scale 축을 가진 매니페스트가 없음 |

- `*Command.php` 는 흔하고 볼륨 비의존이라 두 번째 검사 대상에서 제외한다. 배치 커맨드는 매니페스트 `tags: [batch]` + 규모 축으로 커버한다.
- 면제: 매니페스트 **머리말 주석 블록**에 `# audit:allow scenario-scale-axis-required reason: ...` / 소스 헤더 `// audit:allow job-generator-needs-scale-test <사유>`.

### 면제 표식의 유효 범위와 등급

면제 표식이 유효한 자리는 매니페스트의 **머리말 주석 블록**이다 — 파일 맨 앞에서 첫 실제
내용 줄 앞까지. 줄 수로 재지 않는 이유는 머리말이 길어지는 순간(설명 주석 한 줄만 늘어도)
표식이 조용히 창 밖으로 밀려 면제가 풀리기 때문이다. 문서 시작(`---`)·YAML 디렉티브는
블록을 끊지 않는다. 본문 뒤에 적은 같은 문자열은 면제가 아니다.

시나리오 커버리지 면제는 **세 등급**이다. 넓은 것부터 좁은 것으로 내려가며, 필요한 축만
끄는 쪽을 고른다 — 광의 면제는 그 매니페스트의 모든 대조를 함께 꺼서, 조합만 면제하려던
자리에서 후속 효과 대조까지 사라진다.

| 표식 | 끄는 축 | 언제 쓰는가 |
|------|--------|------------|
| `audit:allow test-scenario-coverage` | 그 매니페스트의 **전 축** (조합 · 효과 · 파일 존재) | 매니페스트 자체가 초안이거나 대조가 성립하지 않을 때 |
| `audit:allow test-scenario-coverage:cross-product` | 조합 전개만 | 축 곱이 상한을 넘어 전개가 무의미할 때. **효과 대조는 그대로 돈다** |
| `audit:allow test-scenario-coverage:test-files` | 매핑된 테스트 파일 존재 확인만 | 테스트가 다른 저장소·다른 형태로 존재할 때 |

조합 상한은 **전개하는 경로에만** 적용된다 — 전개하지 않기로 한 매니페스트(`:cross-product`)는
상한에 걸리지 않고, 그 뒤의 효과 대조가 정상적으로 이어진다.

표식에는 **만료 축**이 있다. 사유 없는 표식이 표식이 아니듯, 걷을 주체가 없는 표식은 영구
표식이다.

- 사유에 `issue:#N`(이 유예를 추적하는 이슈 번호)을 **반드시** 적는다 — 없으면 정적 검사가
  거부한다. `until:YYYY-MM-DD` 는 선택이며, 그 날짜가 지나면 표식을 걷거나 연장 사유와 함께
  날짜를 갱신해야 한다.
- 표식을 단 매니페스트의 **개수 원장**이 함께 관리된다. 표식이 늘면 정적 검사가 막는다 —
  새 표식을 걷거나, 늘려야 하는 사유와 함께 원장을 손으로 올린다(그 편집이 곧 「유예를
  늘린다」는 선언이라 리뷰에 걸린다). 표식을 걷었으면 안내에 따라 원장을 내려, 다음 증가가
  그 밑에서 잡히게 한다.

### 작성 절차

1. 영향 변수 카탈로그 식별
2. 후속 효과 체인 매핑 (Event::dispatch / Notification::send / DB 변이 / 외부 호출 전수 열거)
3. 의미 없는 조합 컷 (`exclusions`)
4. 매니페스트 YAML 작성
5. 매니페스트의 cross product 에 대해 테스트 메서드 작성 → `php artisan test --filter=...` green

### grandfathered

본 정책 도입 이전 작성된 테스트는 매니페스트 사후 작성 의무 없음. 단, 해당 기능을 다시 수정/확장할 때는 본 정책에 따라 매니페스트 신규 작성 의무 발생.

---

## 도메인별 테스트 전략 매트릭스

```text
필수: 테스트 작성 전 대상 파일의 도메인을 먼저 분류할 것 (테스트 위치/형식 가이드)
참고: 본 매트릭스는 테스트 파일 위치·작성 형식 가이드. 입력 조합 망라 의무는 §기능 단위 시나리오 매트릭스 참조
```

### 4개 도메인 분류

| 도메인 | 파일명 패턴 | 성격 | 필수 테스트 유형 | 참고 모범사례 |
|--------|-------------|------|------------------|---------------|
| **Pure Logic** | `*Calculator`, `*Policy`, `*Rule`, `*PricingService`, `*CalculationService` | 입력→출력 결정론 | 테이블 드리븐 + 경계값 + axis cross product (매니페스트 의무) | `modules/_bundled/sirsoft-ecommerce/tests/Unit/Services/OrderCalculationServiceTest.php` |
| **CRUD/Repository** | `*Repository`, `*Service` (CRUD 위주) | DB 상태 변이 | 마이그레이션 실행 후 Feature 테스트 1회전 (golden path + 권한 경계) | `modules/_bundled/sirsoft-board/tests/Feature/Admin/BoardManagementTest.php` |
| **Hook/Event** | `*Listener`, `*Subscriber`, Hook 발행 Service | 사이드이펙트 | Event 발행 → Listener 실행 → 관찰 가능한 상태 변화 검증 (mock 금지, 실제 훅 체인) | `modules/_bundled/sirsoft-board/tests/Unit/Listeners/CountSyncListenerTest.php` |
| **Migration** | `database/migrations/*`, 모듈/플러그인 migrations | 스키마 변이 | up → down → up 왕복 + 영향받는 Repository/Service 호출처 1회전 | `tests/Feature/Installation/BoardFreshInstallTest.php` |

### 분류 결정 순서

1. **파일명 패턴 매칭** — 위 표의 패턴과 일치하면 그 도메인으로 분류
2. **불명확한 경우** — "테스트로 검증할 불변식(invariant)"을 기준으로 판단:
   - 입력→출력 결정론 ⇒ Pure Logic
   - DB/파일 상태 변이 ⇒ CRUD/Repository
   - 이벤트/훅 기반 사이드이펙트 ⇒ Hook/Event
3. **하나의 서비스가 여러 도메인에 걸칠 때** — 메서드 단위로 분류해서 각각에 맞는 테스트 유형 적용

### 도메인별 작성 지침

**Pure Logic**:

- 모든 분기/경계값을 DataProvider로 전수 커버
- 외부 의존성 0 (DB, HTTP, 파일시스템 호출 금지)
- assert는 반환값 + 예외 타입까지 명시

**CRUD/Repository**:

- `RefreshDatabase` 트레이트 + 실제 마이그레이션 실행
- golden path 1개 + 권한 실패 1개 + 유효성 실패 1개가 최소 세트
- DB 스키마 가정을 assertion에 포함 (`assertDatabaseHas` 등)

**Hook/Event**:

- mock이 아닌 실제 이벤트 발행(`event(new XxxEvent(...))`)
- Listener 동작 후 DB/캐시/상태 변화를 직접 조회하여 검증
- 훅 체인이 끊어지면 회귀하는 카운터, 권한, 정합성 지표를 검증 대상으로

**Migration**:

- `migrate` → `migrate:rollback` → `migrate` 왕복 안전성 테스트
- 기존 스키마를 변경(drop/rename)하는 마이그레이션은 영향받는 Repository 호출 1회전 필수 포함
- 스키마 변경이 데이터 유실을 동반한다면 별도 데이터 보존 테스트 필요

---

## Pre-release Smoke Suite

```text
필수: 릴리스 태깅 전 composer test-smoke 통과 필수
목적: 마이그레이션 + 모듈 설치 + 핵심 사용자 여정 end-to-end 검증
대상: Clean install, 업그레이드 경로, 번들 모듈 핵심 시나리오
```

### 구성

```text
tests/Feature/Installation/
├── FreshInstallSmokeTest.php          # 마이그레이션 전수 실행 + 코어 헬스체크
├── BoardFreshInstallTest.php          # 게시판 create → post → comment 1회전
├── EcommerceFreshInstallTest.php      # 상품 생성 → 주문 → 결제 mock 1회전
└── UpgradeSmokeTest.php               # 이전 릴리스 시드 → 최신 마이그레이션 → 기존 데이터 접근 1회전
```

### 각 테스트 최소 요구사항

- `RefreshDatabase` + 실제 migrations 전수 실행 (mock DB 금지)
- 모듈/플러그인 install artisan 커맨드 호출
- 해당 도메인의 사용자 여정 1개를 end-to-end로 실행 (HTTP 레이어까지)
- 각 단계에 명확한 assertion (`assertTrue(true)` 같은 무의미 assert 금지)

### 실행

```bash
# 전체 스모크 스위트
composer test-smoke

# CI 모드 (첫 실패에서 중단)
composer test-smoke-ci

# 특정 스모크 테스트만
php artisan test tests/Feature/Installation/BoardFreshInstallTest.php
```

### 릴리스 전 체크리스트

- [ ] `composer test-smoke` 통과
- [ ] `config/app.php` 버전 bump와 동시에 CHANGELOG 기록
- [ ] Installation 테스트에서 새 마이그레이션 경로가 커버되는지 확인

---

## 버그 수정 시 회귀 테스트 의무

```text
필수: 버그 수정 작업은 4단계 순서 준수 (스킵 불가)
금지: 회귀 테스트 없이 로직만 수정하고 완료 선언
이유: 테스트 없는 수정은 동일 회귀를 반복 발생시킴 (beta.2 공개 #11 사례)
```

### 단순 UI/UX 수정은 무거운 테스트를 돌리지 않는다

표시 클래스(`class`/`className`)·주석·class 말고 속성이 없는 `span`·`div` 래퍼·class 만 덮어쓰는 반응형 지정만 바꾼 수정(정렬·여백·줄바꿈·줄임 표시 등)은 데이터·동작·조건·바인딩이 그대로라 단위·E2E·PHPUnit 이 잡을 회귀가 없다. 아래처럼 가볍게 확인한다.

| 하지 않는다 | 한다 |
| --- | --- |
| 실패 테스트 먼저 쓰기(4단계), 새 Vitest·E2E spec·시나리오 매니페스트 | `.g7.html` 짝 굽기·빌드·설치본 반영(`:update --force`) |
| 확장 Vitest 전수(green 원장)·PHPUnit·E2E 스위트 실행 | 바뀐 화면을 보통 길이 데이터로 브라우저 확인(측정값 또는 수정 전·후 스크린샷, 폭 2~3개) |
| Chrome MCP 매트릭스 전 축(T2~T10) | 그 클래스를 직접 단언하던 **기존** 테스트만 좁혀 실행해 결정에 맞게 고치기, CHANGELOG |

- 판정 기준: 수정 전 파일과 비교해 class 값·주석·표시용 래퍼 말고는 달라진 것이 없어야 한다. 하나라도 다르면 단순 UI 수정이 아니다.
- 데이터 바인딩·조건·반복·액션·핸들러·props·문구 식·API 를 바꾸면 단순 UI 수정이 아니다 — 이 절이 아니라 아래 4단계와 E2E 동반 규정을 따른다.

### 4단계 절차

```text
1. 재현 → 먼저 실패하는 회귀 테스트 작성 (fail 확인 필수)
2. 그 테스트가 수정 대상 파일의 도메인에 맞는 유형인지 확인 (§도메인별 테스트 전략 매트릭스)
3. 버그 수정 → 테스트 green 전환
4. 완료 보고에 "회귀 테스트 파일 경로 + 커밋 전 fail 상태 증빙" 포함
```

### 도메인별 회귀 테스트 위치

| 버그 유형 | 회귀 테스트 작성 위치 |
|----------|----------------------|
| 순수 로직 버그 | `tests/Unit/Services/*Test.php` 또는 확장의 동등 위치 |
| CRUD/API 버그 | `tests/Feature/*Test.php` |
| 훅/카운터 동기화 버그 | `tests/Unit/Listeners/*Test.php` |
| 마이그레이션–Repository 결합 버그 | `tests/Feature/Installation/*Test.php` (스모크 스위트 포함) |

### 예시 — 공개 #11 회귀 테스트 패턴

```php
// ❌ 버그 수정만 하고 끝내는 패턴 (금지)
// BoardPostService::incrementCommentCount() 수정하고 완료 선언

// ✅ 회귀 테스트 먼저 작성
#[Test]
public function comment_count_updates_after_comment_creation(): void
{
    $post = BoardPost::factory()->create(['comment_count' => 0]);

    // 댓글 생성 (실제 HTTP 호출 or Service 직접 호출)
    $this->postJson("/api/boards/{$post->board_id}/posts/{$post->id}/comments", [
        'content' => '테스트 댓글',
    ])->assertStatus(201);

    // ⚠️ 수정 전에는 이 assertion이 실패해야 함
    $this->assertSame(1, $post->fresh()->comment_count);
}
```

---

## 테스트 실행 중 발견한 무관 에러 처리

```text
필수: 테스트 실행 중 확인된 FAIL/ERROR는 현재 작업과 무관해도 같은 세션에서 함께 해결
금지: "별건이라 나중에 수정"하고 세션 종료
이유: 세션을 넘기면 휘발되는 정보. 발견 즉시 처리가 가장 효율적
```

### 의사결정 분기

```text
테스트 실행 → 실패/경고 감지
       │
       ├─ 실패 원인이 "테스트 코드가 현행 로직을 따라가지 못함"
       │  → 테스트 코드 수정 (stale test 정비)
       │  → 판정 근거: git blame + 해당 로직 변경 시점 비교
       │
       ├─ 실패 원인이 "실제 로직의 버그"
       │  → 로직 수정 + 회귀 테스트 보강 (§버그 수정 시 회귀 테스트 의무의 4단계 적용)
       │
       └─ 판별 불가
          → 별도 판단 필요 (현재 작업 단위 내 결정 의무, 다음 단위 이월 금지)
```

### 제외 범위 (함께 수정하지 않아도 되는 경우)

- 실패가 **외부 환경 의존**(네트워크 미연결, 빌드 캐시, 서버 인프라)인 경우
- 실패가 **설계 변경 진행 중**이라 의도적으로 깨진 상태
  - 단, 기존 작업 계획에 명시된 상태여야 함 (사후 정당화 금지)

### 테스트 결과 보고 필수 필드

테스트 실행 결과에서 FAIL/ERROR/RISKY가 1건 이상이면 각 항목에 대해 다음 필드를 기록:

| 필드 | 값 예시 | 설명 |
|------|---------|------|
| 연관 여부 | YES / NO / UNCLEAR | 현재 작업 스코프와의 연관성 |
| 판정 근거 | 커밋 해시, 파일 경로, 변경 시점 | git blame/log 기반 증거 |
| 조치 분기 | 테스트 수정 / 로직 수정 / 보류 | 의사결정 분기 결과 |

### 범위

- 현재 작업 디렉토리에서 실행한 테스트 스위트 내 FAIL만 대상
- 다른 모듈/디렉토리까지 강제로 확장하지 않음 (작업 부하 관리)

---

## 필수 원칙

```
필수: 테스트 통과 = 작업 완료 (작성만으로 불충분)
필수: 테스트 출력은 파일로 저장. 결과 열람만을 위한 재실행은 금지하며, 수정·새 실패·사용자 재실행 요청에 따른 재검증은 수행한다
필수: .env.testing 이 없으면 생성 필요를 먼저 알리고 기존 사용자 허가를 확인한 뒤 예시 파일에서 생성한다
필수: 백엔드 테스트 전 테스트 DB 가 개발 DB 와 다른지 확인한다 (접속 정보는 출력하지 않는다)
```

---

## 모듈/플러그인 프론트엔드 테스트 독립성

```
필수: 각 모듈/플러그인은 독립적인 vitest.config.ts를 가짐 (루트 vitest.config에 포함 금지)
필수: 테스트는 해당 모듈/플러그인 디렉토리에서 실행
```

### 원칙

모듈과 플러그인은 **독립적인 확장 단위**입니다. 프론트엔드 테스트 역시 코어 프로젝트와 분리되어야 합니다:

1. **루트 vitest.config.ts에 모듈/플러그인 경로 포함 금지**
2. **각 모듈/플러그인은 자체 테스트 환경 구성**
3. **테스트는 해당 디렉토리에서 독립 실행**

### 필수 파일 구성

모듈/플러그인에 프론트엔드 테스트가 필요한 경우 다음 파일을 구성합니다:

**1. vitest.config.ts**

```typescript
// modules/[vendor-module]/vitest.config.ts
import { defineConfig } from 'vitest/config';
import path from 'path';
import fs from 'fs';

// 프로젝트 루트를 동적으로 탐색 (artisan 파일 기준)
// _bundled와 활성 디렉토리 모두에서 동작합니다.
function findProjectRoot(startDir: string): string {
    let dir = startDir;
    while (dir !== path.dirname(dir)) {
        if (fs.existsSync(path.join(dir, 'artisan'))) return dir;
        dir = path.dirname(dir);
    }
    return path.resolve(startDir, '../../'); // fallback
}

const projectRoot = findProjectRoot(__dirname);

export default defineConfig({
    test: {
        globals: true,
        environment: 'node',
        include: ['resources/js/**/*.{test,spec}.{ts,tsx}'],
        exclude: ['node_modules/', 'dist/'],
    },
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
            '@core': path.resolve(projectRoot, 'resources/js/core'),
        },
    },
});
```

**2. package.json 테스트 스크립트**

```json
{
    "name": "@g7/[vendor-module]",
    "scripts": {
        "dev": "vite",
        "build": "vite build",
        "test": "vitest",
        "test:run": "vitest run"
    },
    "devDependencies": {
        "vitest": "^2.1.8"
    }
}
```

### 테스트 파일 위치

```
modules/[vendor-module]/
├── resources/
│   └── js/
│       ├── handlers/
│       │   ├── index.ts
│       │   ├── someHandler.ts
│       │   └── __tests__/
│       │       └── someHandler.test.ts    # ← 테스트 파일
│       └── utils/
│           ├── someUtil.ts
│           └── __tests__/
│               └── someUtil.test.ts       # ← 테스트 파일
├── package.json
└── vitest.config.ts
```

### 테스트 실행 방법

```bash
# ✅ DO: _bundled 모듈 디렉토리에서 직접 실행
cd modules/_bundled/sirsoft-ecommerce
npm install       # 최초 1회
npm run test:run  # 테스트 실행

# ✅ DO: _bundled 모듈에서도 직접 실행 가능
cd modules/_bundled/sirsoft-ecommerce
npm install       # 최초 1회
powershell -Command "npm run test:run"

# ❌ DON'T: 루트에서 모듈 테스트 실행 시도
cd /path/to/g7
npm run test:run -- modules/sirsoft-ecommerce  # 작동 안함
```

### 의존성 설치

모듈/플러그인에서 테스트를 처음 실행하기 전 의존성을 설치합니다:

```bash
cd modules/_bundled/[vendor-module]
npm install
```

### 왜 독립적이어야 하는가?

1. **확장 단위의 독립성**: 모듈/플러그인은 언제든 설치/삭제될 수 있는 독립 단위
2. **루트 설정 오염 방지**: 특정 모듈 경로가 루트 설정에 하드코딩되면 유지보수 어려움
3. **테스트 격리**: 각 모듈/플러그인의 테스트가 서로 영향을 주지 않음
4. **배포 독립성**: 모듈 배포 시 테스트 환경도 함께 배포

### 체크리스트

```
□ 모듈/플러그인에 vitest.config.ts 존재하는가?
□ package.json에 test 스크립트가 있는가?
□ devDependencies에 vitest가 있는가?
□ npm install 실행했는가?
□ 해당 디렉토리에서 테스트 실행하는가?
```

### 주의 사항

```
루트 vitest.config.ts에 modules/plugins 경로 추가 금지
모듈/플러그인 테스트는 해당 디렉토리에서만 실행
모듈/플러그인 테스트 설정은 독립적으로 구성
```

---

## 환경 격리 — Shared Settings 파일 주의

### 배경

`storage/app/settings/*.json` 파일(특히 `drivers.json`)은 dev / testing 환경이 **공유**하는 파일입니다. `SettingsServiceProvider::register()`가 부팅 시 이 파일을 읽어 `cache.default`, `session.driver`, `queue.default` 등을 runtime에 오버라이드합니다.

### 발생했던 문제

과거에는 `SettingsServiceProvider::applyDriverConfig()`가 testing 환경에서도 이 오버라이드를 적용하여, `phpunit.xml`이 지정한 `CACHE_STORE=array` 설정이 무효화되고 testing이 dev의 **Redis 인스턴스와 프리픽스를 공유**했습니다. 그 결과:

1. 테스트가 `RefreshDatabase`로 `notification_definitions` 테이블을 truncate
2. 부팅 중 `NotificationDefinitionService::getAllActive()` 호출 → 빈 컬렉션
3. 빈 컬렉션이 dev Redis에 cached
4. 이후 dev 요청이 이 stale 빈 캐시를 읽어 `NotificationHookListener::registerDynamicHooks()`가 어떤 훅도 등록하지 못함
5. **알림이 silent하게 발송 실패**

### 현재 보호 장치

`SettingsServiceProvider::applyDriverConfig()`는 `env('APP_ENV') === 'testing'`에서 cache/session/queue 드라이버 오버라이드를 **건너뜁니다**. testing 환경은 `phpunit.xml` + `.env.testing`이 지정한 드라이버를 그대로 사용합니다.

### 지침

```text
⚠️ testing 환경은 dev의 Redis/DB/file 캐시를 절대 공유하지 않아야 함

✅ phpunit.xml: CACHE_STORE=array (in-memory, per-process)
✅ .env.testing: CACHE_STORE=file 또는 array
❌ drivers.json 오버라이드는 testing에서 비활성화됨 (SettingsServiceProvider 내 가드)
```

**향후 변경 시 주의**: `SettingsServiceProvider`에 새 드라이버 오버라이드를 추가할 때, shared 파일 경로(storage/app/settings)에서 읽는다면 testing 환경 가드를 반드시 포함할 것.

---

## DDL 트랜잭션 격리 문제

### 문제 설명

모듈/플러그인/템플릿 설치 테스트에서 `Artisan::call('migrate')`가 실행되면 MySQL의 DDL(Data Definition Language) 문이 **암시적 커밋(implicit commit)**을 유발하여 RefreshDatabase 트랜잭션이 깨집니다.

```
주의: DDL(CREATE TABLE 등)은 MySQL에서 암시적 커밋을 유발
필수: DDL 테스트는 하나의 메서드로 통합 (개별 분리 시 각 12-14초 소요)
```

### 영향받는 테스트 유형

| 테스트 유형 | DDL 유발 | 해결 방법 |
|-------------|----------|----------|
| 모듈 install/activate/deactivate/uninstall | ✅ | 하나의 테스트로 통합 |
| 플러그인 install/activate/deactivate/uninstall | ✅ | 하나의 테스트로 통합 |
| 템플릿 install/activate | ✅ | 하나의 테스트로 통합 |
| 일반 CRUD 테스트 | ❌ | 개별 테스트 유지 |
| 캐시/리스트 테스트 | ❌ | 개별 테스트 유지 |

### 올바른 패턴

```php
// ❌ BAD: 개별 테스트 (각각 12-14초, 총 48초+)
public function test_install_module(): void { ... }      // 12s
public function test_activate_module(): void { ... }     // 12s
public function test_deactivate_module(): void { ... }   // 12s
public function test_uninstall_module(): void { ... }    // 12s

// ✅ GOOD: 통합 테스트 (전체 1-2초)
public function test_module_lifecycle_workflow(): void
{
    // Part 1: 미설치 상태 실패 케이스
    $this->artisan('module:activate', ['identifier' => $id])->assertExitCode(1);

    // Part 2: 설치 워크플로우
    $this->artisan('module:install', ['identifier' => $id])->assertExitCode(0);
    $this->assertDatabaseHas('modules', ['identifier' => $id]);

    // Part 3: 활성화/비활성화 워크플로우
    $this->artisan('module:activate', ['identifier' => $id])->assertExitCode(0);
    $this->artisan('module:deactivate', ['identifier' => $id])->assertExitCode(0);

    // Part 4: 삭제 워크플로우
    $this->artisan('module:uninstall', ['identifier' => $id, '--force' => true])
        ->assertExitCode(0);
}
```

### 테스트 클래스 구조

```php
class ModuleArtisanCommandsTest extends TestCase
{
    use RefreshDatabase;

    // ========================================
    // Non-DDL 테스트: 개별 메서드로 유지 (빠름)
    // ========================================

    public function test_list_command(): void { ... }           // 0.1s
    public function test_cache_clear_command(): void { ... }    // 0.1s
    public function test_nonexistent_module_fails(): void { ... } // 0.1s

    // ========================================
    // DDL 통합 테스트: 반드시 하나의 메서드로!
    // test_z_ 접두사로 마지막에 실행
    // ========================================

    /**
     * DDL 유발: 모듈 설치 시 마이그레이션 실행
     *
     * 모든 install/activate/deactivate/uninstall 시나리오를
     * 하나의 테스트에서 순차 실행
     */
    public function test_z_module_commands_full_workflow(): void
    {
        // Part 1: 미설치 상태 실패 케이스
        // Part 2: 설치 워크플로우
        // Part 3: 활성화/비활성화 워크플로우
        // Part 4: 삭제 워크플로우
        // Part 5: --force 옵션 테스트
        // Part 6: 전체 라이프사이클
    }
}
```

### 참고 자료

- [MySQL Implicit Commit](https://dev.mysql.com/doc/refman/8.0/en/implicit-commit.html)
- 예시 파일: `tests/Feature/Console/Commands/Module/ModuleArtisanCommandsTest.php`

---

## 템플릿 엔진 테스트 필수화

```
필수: 템플릿 엔진 또는 컴포넌트 수정 시 테스트 포함 (테스트 없이 작업 완료 불가)
```

### 적용 범위

다음 작업 수행 시 **반드시** 테스트 코드 작업이 포함되어야 합니다:

| 작업 유형 | 테스트 요구사항 |
|----------|----------------|
| 템플릿 엔진 버그 수정 | 해당 버그를 재현하는 테스트 케이스 추가 |
| 템플릿 엔진 기능 추가 | 새 기능에 대한 테스트 케이스 작성 |
| 컴포넌트 props 변경 | 변경된 props에 대한 테스트 수정/추가 |
| 컴포넌트 동작 변경 | 변경된 동작에 대한 테스트 수정/추가 |
| 새 컴포넌트 추가 | 해당 컴포넌트의 테스트 파일 생성 |
| Action/Handler 수정 | ActionDispatcher 등 관련 테스트 수정/추가 |

### 테스트 파일 위치

```
/resources/js/core/template-engine/
├── ActionDispatcher.ts
├── __tests__/
│   └── ActionDispatcher.test.ts    # ← 테스트 파일

/templates/sirsoft-admin_basic/
├── src/components/
│   ├── basic/
│   │   └── __tests__/              # ← basic 컴포넌트 테스트
│   ├── composite/
│   │   └── __tests__/              # ← composite 컴포넌트 테스트
│   └── layout/
│       └── __tests__/              # ← layout 컴포넌트 테스트
```

### 테스트 작성 규칙

**1. 버그 수정 시 (TDD 권장)**

```typescript
// 1. 먼저 버그를 재현하는 테스트 작성 (실패 확인)
it('should handle URL query parameters correctly', () => {
  // 버그 재현 코드
});

// 2. 버그 수정
// 3. 테스트 통과 확인
```

**2. 기능 추가 시**

```typescript
describe('NewFeature', () => {
  it('should perform expected behavior', () => {
    // 새 기능 테스트
  });

  it('should handle edge cases', () => {
    // 엣지 케이스 테스트
  });
});
```

**3. 컴포넌트 수정 시**

```typescript
// 기존 테스트가 있으면 수정
// 없으면 새로 생성
describe('ModifiedComponent', () => {
  it('should render with new props', () => {
    // 변경된 props 테스트
  });
});
```

### 테스트 실행 명령어

```text
✅ 확장(템플릿·모듈·플러그인) 테스트는 그 확장 디렉토리에서 실행
✅ 템플릿은 자체 vitest.config.ts를 가지며 루트 setup/alias 참조
✅ 코어 테스트(template-engine)는 루트에서 실행
❌ DON'T: 확장 테스트를 루트에서 --root 로 지정해 실행
❌ DON'T: --testPathPattern 옵션 사용 (Jest 전용, Vitest에서는 동작 안함)
```

**확장 테스트는 그 확장 디렉토리에서 돌린다.** 루트에서 `--root` 로 확장을 지정하면
`process.cwd()` 를 자기 확장 디렉토리로 전제하는 시험(설치 사본 경로 대조, 레이아웃 파일 읽기,
매니페스트 정합)이 엉뚱한 경로를 보고 실패한다 — **제품 결함이 아니라 실행 위치 문제다.**
2026-12-01 에 이 혼동으로 실패 8건을 결함으로 보고한 사례가 있다. 같은 시험이 그 확장
디렉토리에서는 전부 통과한다. 실패를 만나면 먼저 실행 위치를 확인한다.

### 컴포넌트 테스트

**템플릿 디렉토리에서 실행 (권장)**:

```bash
# 템플릿 디렉토리에서 해당 템플릿 테스트만 실행
cd templates/_bundled/sirsoft-admin_basic
powershell -Command "npm run test:run"                    # 전체 테스트
powershell -Command "npm run test:run -- DataGrid"        # 특정 테스트
powershell -Command "npm run test:run -- SortableMenuItem"
```

**프로젝트 루트에서 실행**:

```bash
# 모든 테스트 (코어 + 모든 템플릿)
powershell -Command "npm run test:run"

# 특정 템플릿만
powershell -Command "npm run test:run -- templates/_bundled/sirsoft-admin_basic"

# 특정 테스트 필터
powershell -Command "npm run test:run -- DataGrid"
```

**코어 템플릿 엔진 테스트 (루트에서만 실행)**:

```bash
# 템플릿 엔진 코어는 루트에서 실행
powershell -Command "npm run test:run -- template-engine"
powershell -Command "npm run test:run -- Router"
```

**잘못된 사용법**:

```bash
# ❌ DON'T: --testPathPattern 옵션 사용 (Vitest에서 지원하지 않음)
npm run test:run -- --testPathPattern=Router  # 잘못된 명령
```

**템플릿별 vitest.config.ts 구조**:

각 템플릿은 자체 `vitest.config.ts`를 가지며, 루트의 setup 파일과 alias를 참조합니다:
- `server.fs.allow`로 루트 디렉토리 접근 허용
- `setupFiles`에서 루트의 `resources/js/tests/setup.ts` 참조
- `resolve.alias`에서 `@` → 루트의 `resources/js` 매핑

### 완료 조건 체크리스트

```
□ 관련 테스트 파일이 존재하는가?
  → 없으면: 테스트 파일 생성
  → 있으면: 기존 테스트 검토

□ 변경 사항에 대한 테스트가 있는가?
  → 없으면: 테스트 케이스 추가
  → 있으면: 테스트가 변경 사항을 커버하는지 확인

□ 모든 테스트가 통과하는가?
  → 실패: 코드 수정 후 재실행
  → 통과: 작업 완료 가능
```

### 테스트 필수 원칙

```
필수: 코드 수정 시 테스트 포함 후 완료 선언
필수: 기존 테스트 유지 (삭제/skip 금지)
필수: 테스트 작성 후 실행까지 완료
```

### 테스트 커버리지 기준

코어, 모듈, 플러그인 전 영역에 걸쳐 아래 계층별 테스트가 존재해야 합니다.

**백엔드 (PHPUnit)**:

| 계층 | 테스트 대상 | 검증 항목 |
|------|-----------|----------|
| Controller (Feature) | API 엔드포인트 | 상태 코드, 응답 구조, abilities, 권한 403 |
| Resource (Unit) | 직렬화 | 필드 반환, 관계 미로드 시 null, json_encode 안전성 |
| Collection (Unit) | 목록 직렬화 | abilityMap, resolveCollectionAbilities, pagination |
| Service (Unit) | 비즈니스 로직 | CRUD, 캐싱, 예외 처리 |
| Listener (Unit) | 이벤트/훅 처리 | 훅 구독, 데이터 변환 |
| Upgrade (Unit) | 업그레이드 스텝 | 데이터 이관, 멱등성 |

**프론트엔드 (Vitest)**:

| 계층 | 테스트 대상 | 검증 항목 |
|------|-----------|----------|
| 컴포넌트 | TSX 컴포넌트 | 렌더링, props, 이벤트 |
| 레이아웃 | JSON 레이아웃 | 렌더링, 데이터 바인딩, 액션 |

**신규 기능 구현 시 최소 커버리지**:
- Controller → Feature 테스트 (정상 + 권한 부족)
- Resource → json_encode 안전성 (관계 미로드 시나리오 포함)
- Collection → abilities 반환 검증 (abilityMap 정의 시)
- Service → 핵심 메서드별 정상/예외 케이스

### 레이아웃 렌더링 테스트 (상세)

레이아웃 JSON 파일을 실제 렌더링하고 런타임 동작을 검증하는 테스트 시스템이 제공됩니다.

> 상세 문서: [frontend/layout-testing.md](frontend/layout-testing.md)

**주요 기능**:
- `createLayoutTest()`: 레이아웃 테스트 헬퍼 생성
- `mockApi()`: 데이터소스 API 응답 모킹
- `getState()` / `setState()`: 상태 관리
- `triggerAction()`: 액션 트리거
- `getToasts()` / `getModalStack()`: UI 피드백 추적

**테스트 유틸리티 위치**:
```text
resources/js/core/template-engine/__tests__/
├── utils/
│   ├── mockApiUtils.ts       # API 모킹 유틸리티
│   └── layoutTestUtils.ts    # 레이아웃 테스트 헬퍼
└── layouts/
    └── example.test.tsx      # 유틸리티 사용 예제 (코어 전용)
```

**레이아웃 렌더링 테스트 위치**:

```text
필수: 레이아웃 테스트는 해당 레이아웃이 속한 확장 디렉토리에 작성 (코어 디렉토리에 모듈/템플릿 테스트 배치 금지)
```

| 레이아웃 소속 | 테스트 파일 위치 |
|-------------|-----------------|
| 모듈 레이아웃 | `modules/_bundled/{id}/resources/js/__tests__/layouts/*.test.tsx` |
| 템플릿 레이아웃 | `templates/_bundled/{id}/__tests__/layouts/*.test.tsx` |
| 코어 레이아웃 | `resources/js/core/template-engine/__tests__/layouts/*.test.tsx` |

**실행 명령어**:
```powershell
# 모듈 레이아웃 테스트
cd modules/_bundled/sirsoft-ecommerce
powershell -Command "npm run test:run"

# 템플릿 레이아웃 테스트
cd templates/_bundled/sirsoft-admin_basic
powershell -Command "npm run test:run"

# 코어 레이아웃 테스트 (루트에서)
powershell -Command "npm run test:run -- layouts/example.test"
```

**완료 조건**:
```bash
php artisan test --filter=TargetTest

# 결과: Tests: X passed (Y assertions) - 모든 테스트 성공
```

**실패 시 대응**:
1. 에러 메시지 분석
2. 코드 수정
3. 재실행
4. 통과할 때까지 반복

### 테스트 작성 패턴

```php
<?php

namespace Tests\Feature\Modules\Sirsoft\Ecommerce;

use Tests\TestCase;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private ProductCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        // 관리자 사용자 생성
        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole('admin');

        // 카테고리 생성
        $this->category = ProductCategory::factory()->create();
    }

    /**
     * 상품 목록 조회 테스트
     */
    public function test_can_list_products(): void
    {
        // Arrange
        Product::factory()->count(5)->create([
            'category_id' => $this->category->id,
        ]);

        // Act
        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/admin/sirsoft-ecommerce/products');

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'name', 'price', 'category'],
                ],
            ]);

        $this->assertEquals(5, count($response->json('data')));
    }

    /**
     * 상품 생성 테스트
     */
    public function test_can_create_product(): void
    {
        // Arrange
        $productData = [
            'name' => '테스트 상품',
            'description' => '테스트 설명',
            'price' => 10000,
            'category_id' => $this->category->id,
            'is_active' => true,
        ];

        // Act
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/admin/sirsoft-ecommerce/products', $productData);

        // Assert
        $response->assertStatus(201)
            ->assertJsonFragment(['name' => '테스트 상품']);

        $this->assertDatabaseHas('products', [
            'name' => '테스트 상품',
            'price' => 10000,
        ]);
    }

    /**
     * 유효성 검증 테스트
     */
    public function test_validation_fails_without_required_fields(): void
    {
        // Act
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/admin/sirsoft-ecommerce/products', []);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price', 'category_id']);
    }
}
```

### 체크리스트

**테스트 전**:
- [ ] 필요한 클래스/메서드 구현 완료
- [ ] 모델 관계 정의 완료
- [ ] API 리소스에서 민감 정보 제외

**테스트 중**:
- [ ] 실패 원인 분석
- [ ] 코드 수정
- [ ] 재실행

**테스트 후**:
- [ ] 모든 테스트 통과 확인
- [ ] 실패한 테스트 0건

---

## Mockery 사용 규칙

### 인터페이스 타입힌트 필수

```text
필수: Mock 객체 생성 시 인터페이스/클래스 타입 지정
잘못된 패턴: Mockery::mock() — 타입 미지정
올바른 패턴: Mockery::mock(PluginInterface::class)
```

**문제 상황**: 타입힌트 없는 Mock 객체가 반환 타입이 지정된 메서드에서 반환될 때 TypeError 발생

```php
// ❌ 문제 코드 - TypeError 발생
$mockPlugin = Mockery::mock();
$mockPlugin->shouldReceive('getSettingsSchema')->andReturn([]);

// 에러: Return value must be of type ?PluginInterface, Mockery_3 returned
```

```php
// ✅ 올바른 코드
use App\Contracts\Extension\PluginInterface;

$mockPlugin = Mockery::mock(PluginInterface::class);
$mockPlugin->shouldReceive('getSettingsSchema')->andReturn([]);
```

### Mock 객체 생성 패턴

```php
<?php

namespace Tests\Unit\Services;

use App\Contracts\Extension\PluginInterface;
use App\Extension\PluginManager;
use Mockery;
use Tests\TestCase;

class PluginServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();  // 필수: 테스트 종료 시 Mock 정리
        parent::tearDown();
    }

    public function test_example(): void
    {
        // ✅ 인터페이스 타입 지정
        $mockPlugin = Mockery::mock(PluginInterface::class);
        $mockPlugin->shouldReceive('getIdentifier')
            ->andReturn('test-plugin');
        $mockPlugin->shouldReceive('hasSettings')
            ->andReturn(true);

        // ✅ 클래스 타입 지정
        $mockPluginManager = Mockery::mock(PluginManager::class);
        $mockPluginManager->shouldReceive('getPlugin')
            ->with('test-plugin')
            ->andReturn($mockPlugin);

        // 테스트 로직...
    }
}
```

### Mockery 체크리스트

- [ ] `Mockery::mock(Interface::class)` 형태로 타입 지정
- [ ] `tearDown()`에서 `Mockery::close()` 호출
- [ ] 반환 타입이 있는 메서드는 해당 타입의 Mock 반환

---

## PHPUnit Attributes 사용

```
주의: PHPUnit 11.x부터 doc-comment annotation은 deprecated
필수: 새 테스트 작성 시 PHP 8 Attributes 사용 (@test, @dataProvider 등 doc-comment 사용 금지)
```

### 배경

- PHPUnit 11.x에서 doc-comment 기반 메타데이터 deprecated
- PHPUnit 12에서 완전히 제거 예정
- 기존 코드는 이미 PHP 8 Attributes로 변환 완료됨

### 사용 방법

**1. 기본 use 구문**

```php
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Depends;
```

**2. 테스트 메서드 정의**

```php
// ❌ DON'T: deprecated annotation
/**
 * @test
 */
public function it_can_create_user(): void { ... }

// ✅ DO: PHP 8 Attribute
#[Test]
public function it_can_create_user(): void { ... }
```

**3. DataProvider 사용**

```php
// ❌ DON'T: deprecated annotation
/**
 * @dataProvider validDataProvider
 */
public function test_validation(string $input, bool $expected): void { ... }

// ✅ DO: PHP 8 Attribute
#[Test]
#[DataProvider('validDataProvider')]
public function it_validates_input(string $input, bool $expected): void { ... }
```

**4. Group 지정**

```php
// 메서드 레벨
#[Test]
#[Group('slow')]
public function it_processes_large_data(): void { ... }

// 클래스 레벨
#[Group('module-dependent')]
class BoardModelTest extends TestCase { ... }
```

**5. Depends 사용**

```php
#[Test]
public function it_creates_user(): User
{
    $user = User::factory()->create();
    $this->assertNotNull($user);
    return $user;
}

#[Test]
#[Depends('it_creates_user')]
public function it_updates_user(User $user): void
{
    $user->update(['name' => 'Updated']);
    $this->assertEquals('Updated', $user->fresh()->name);
}
```

### 메서드명 규칙

```
✅ DO: it_can_*, it_should_*, it_validates_* (Attribute 사용 시)
✅ DO: test_* (Attribute 없이도 자동 인식)
❌ DON'T: @test annotation과 test_ prefix 혼용
```

### 변환 도구

기존 annotation을 Attributes로 변환해야 하는 경우:

```bash
# 통계 확인
php artisan phpunit:convert-annotations --stats-only

# Dry-run (미리보기)
php artisan phpunit:convert-annotations --dry-run

# 실제 변환 (백업 포함)
php artisan phpunit:convert-annotations --backup

# 특정 경로만 변환
php artisan phpunit:convert-annotations --path=tests/Unit
```

### 체크리스트

```
□ 새 테스트 작성 시 #[Test] Attribute 사용했는가?
□ use PHPUnit\Framework\Attributes\Test; 추가했는가?
□ @test, @dataProvider 등 doc-comment annotation 사용하지 않았는가?
□ IDE에서 deprecation 경고가 없는가?
```

---

## Config 캐시와 테스트 환경

### 문제 설명

`php artisan config:cache` 실행 후 테스트를 실행하면 테스트 환경이 `testing`이 아닌 `local`로 적용됩니다.

```
주의: config 캐시가 존재하면 Laravel은 환경 변수를 무시
증상: app()->environment()가 'testing'이 아닌 'local' 반환
해결: tests/bootstrap.php에서 자동으로 config 캐시 삭제
```

### 근본 원인

1. `php artisan config:cache` 실행 시 `bootstrap/cache/config.php` 파일 생성
2. 이 캐시 파일에 `'env' => 'local'`이 하드코딩됨
3. Laravel은 **config 캐시 파일이 존재하면 환경 변수를 완전히 무시**
4. PHPUnit이 `APP_ENV=testing`을 설정해도 Laravel은 캐시에서 `local`을 읽어옴

### 검증 결과

| 상태 | `env('APP_ENV')` | `app()->environment()` |
|------|------------------|------------------------|
| 캐시 있음 | testing | **local** ← 문제 |
| 캐시 삭제 | testing | **testing** ← 정상 |

### 해결 방법

`tests/bootstrap.php`에서 PHPUnit 실행 시 자동으로 config 캐시를 삭제합니다:

```php
// tests/bootstrap.php
$configCacheFile = __DIR__.'/../bootstrap/cache/config.php';
if (file_exists($configCacheFile)) {
    unlink($configCacheFile);
}
```

시작 때 지우는 것만으로는 부족해, `tests/bootstrap.php` 는 config 캐시 경로 자체(`APP_CONFIG_CACHE`)를 테스트 전용 위치
(`storage/framework/testing/config.php`)로 돌린다 — 테스트가 도는 사이 같은 클론에서 캐시를 다시 구워도 테스트 앱은 그 파일을 읽지 않는다.
테스트 앱은 설정을 읽은 직후와 테스트 DB 스키마를 다시 만들기 직전에, 붙은 DB 이름이 테스트 전용(`testing` 포함)인지 다시 확인하고 아니면 멈춘다.

### 동작 방식

1. `php artisan config:cache` 실행 → 캐시 생성 (개발/운영 환경 성능 최적화)
2. `php artisan test` 실행 → bootstrap.php에서 캐시 자동 삭제 → testing 환경 적용
3. 다음 웹 요청 시 → 캐시 없으면 `.env` 파일에서 읽음

### 수동 해결 (참고용)

```bash
# config 캐시 삭제
php artisan config:clear
# 또는
rm bootstrap/cache/config.php

# 테스트 실행 (바꾼 코드에 걸리는 파일 경로를 지정)
php vendor/bin/phpunit tests/Feature/XTest.php
```

---

## 테스트 프로토콜
```text
기능 구현 = 테스트 코드 작성 필수
신규 기능 / 도메인 표면 변경 = 시나리오 매니페스트(tests/scenarios/<feature>.yaml) 작성 의무 — 입력 axis cross product + 후속 효과 체인 전수 커버
시나리오 마킹은 메서드 단위 — 클래스/파일 docblock 전용 @effects 금지, 매니페스트가 선언하지 않은 axis 이름 마킹 금지(선언 = 마킹). 미작성 효과는 pending_effects 원장에 보존하되 「바뀌지 않았다·이미 있다·범위 밖이다」 같은 회고 문장은 효과가 아니므로 notes 로 옮긴다. 테스트가 @effects 로 재는 효과는 어느 매니페스트의 effects/pending_effects 에 선언돼야 한다(선언 없는 이름은 정적 검사가 차단, 원장은 줄이는 방향으로만). 면제 표식 사유에는 issue:#N 필수
e2e:allow 로 대체 커버리지를 선언한 spec 은 test.describe.skip 인 채로 두지 않는다 — 파일도 표식도 있으니 정적 검사는 통과하지만 그 축의 커버리지는 0 이다(도입 시점의 스킵 spec 목록은 줄어들기만 한다. 조건부 스킵 test.skip(cond, reason) 은 대상이 아니다)
테스트 통과 = 작업 완료 (작성만으로는 완료가 아니다)
기존 테스트 있음 → 변경사항 반영하여 수정 후 실행
기능 구현 시 관련된 모든 계층(백엔드+프론트엔드+레이아웃 렌더링) 테스트 필수
주의: 모듈/플러그인 프론트엔드 테스트는 독립 vitest.config.ts 사용 (루트 config 포함 금지)
필수: 도메인 매트릭스 = 테스트 위치/형식 가이드. 입력 조합 망라 의무는 시나리오 매니페스트가 SSoT
필수: 버그 수정은 먼저 실패하는 회귀 테스트 → fail 확인 → 수정 → green 4단계 (단순 UI/UX 수정은 예외 — 화면 확인으로 대신)
필수: 테스트 중 발견한 무관 에러도 같은 작업에서 처리 (stale test 또는 로직 수정)
필수: 릴리스 전 composer test-smoke 통과
필수: 프론트엔드(레이아웃 .g7.html·.json / 컴포넌트 TSX / 엔진 TS / 핸들러 TS) 변경 = Playwright E2E spec 동반 추가/수정 + npm run test:e2e 실행 (표시 클래스·주석·표시용 래퍼만 바뀐 단순 UI 수정은 제외)
      자동 검증이 차단 / 면제는 변경 파일 헤더 `// e2e:allow <사유>`
```

> 상세: [docs/testing-guide.md](testing-guide.md) — 기능 단위 시나리오 매트릭스, 도메인 매트릭스, Pre-release Smoke Suite, 회귀 테스트 4단계, 무관 에러 처리

### 그누보드7 레이아웃 렌더링 테스트

```text
그누보드7 레이아웃 테스트는 브라우저 기반 E2E가 아니다
Vitest + createLayoutTest() 유틸리티 사용 → 추가 인프라 불필요
"인프라 부족" 을 이유로 레이아웃 테스트를 건너뛰지 않는다
레이아웃 테스트는 해당 레이아웃이 속한 확장 디렉토리에 작성
모듈 테스트: modules/_bundled/{id}/resources/js/__tests__/layouts/
템플릿 테스트: templates/_bundled/{id}/__tests__/layouts/
코어 테스트: resources/js/core/template-engine/__tests__/layouts/
```

| 특성 | 설명 |
|------|------|
| **테스트 환경** | Vitest (jsdom) - 브라우저 불필요 |
| **렌더링** | DynamicRenderer를 통한 실제 React 렌더링 |
| **유틸리티** | `createLayoutTest()` - 이미 구축됨 |
| **API 모킹** | `mockApi()` - fetch 자동 모킹 |
| **상태 관리** | `getState()`, `setState()` - 즉시 사용 가능 |
| **액션 트리거** | `triggerAction()` - 핸들러 실행 |

```typescript
import { createLayoutTest, screen } from '../utils/layoutTestUtils';

const testUtils = createLayoutTest(layoutJson);
testUtils.mockApi('products', { response: { data: [] } });
await testUtils.render();
expect(screen.getByTestId('element')).toBeInTheDocument();
testUtils.cleanup();
```

### 테스트 작성 트리거

| 수정 대상 | 테스트 파일 위치 | 테스트 유형 |
|----------|-----------------|-------------|
| `app/Models/*.php` | `tests/Unit/Models/*Test.php` | 모델 메서드, 관계, 스코프 |
| `app/Services/*.php` | `tests/Unit/Services/*Test.php` | 비즈니스 로직 |
| `app/Enums/*.php` | `tests/Unit/Enums/*Test.php` | Enum 메서드 |
| `app/Http/Controllers/**/*.php` | `tests/Feature/**/*Test.php` | API 엔드포인트 |
| `database/migrations/*.php` | 해당 모델/서비스 테스트에서 검증 | 스키마 변경 |
| `templates/**/src/components/**/*.tsx` | `templates/**/__tests__/*.test.tsx` | 컴포넌트 |
| `resources/js/core/**/*.ts` | `resources/js/core/__tests__/*.test.ts` | 템플릿 엔진 |
| `resources/layouts/**/*.{json,g7.html}` | `resources/js/core/template-engine/__tests__/layouts/*.test.tsx` | 코어 레이아웃 렌더링 |
| `modules/**/resources/layouts/**/*.{json,g7.html}` | `modules/_bundled/{id}/resources/js/__tests__/layouts/*.test.tsx` | 모듈 레이아웃 렌더링 |
| `templates/**/layouts/**/*.{json,g7.html}` | `templates/_bundled/{id}/__tests__/layouts/*.test.tsx` | 템플릿 레이아웃 렌더링 |
| `plugins/**/resources/layouts/**/*.{json,g7.html}` | `plugins/_bundled/{id}/resources/js/__tests__/layouts/*.test.tsx` | 플러그인 레이아웃 렌더링 |
| `(templates\|modules\|plugins)/_bundled/**/extensions/**/*.{json,g7.html}` | 해당 확장의 `__tests__/layouts/*.test.tsx` | 확장 주입 fragment 렌더링 |

### 기능 구현 시 전 계층 테스트

| 작업 유형 | 백엔드 (PHPUnit) | 프론트엔드 (Vitest) | 레이아웃 렌더링 (Vitest) |
| ---------- | ----------------- | ------------------- | ---------------------- |
| 새 화면 구현 | API 엔드포인트 테스트 | 컴포넌트 테스트 | 레이아웃 렌더링 테스트 (`.g7.html` 소스는 컴파일된 JSON 을 렌더 검증) |
| 기존 화면 수정 | 변경된 API 테스트 | 변경된 컴포넌트 테스트 | 레이아웃 렌더링 회귀 테스트 |
| 데이터 흐름 변경 | Service/Repository 테스트 | 상태 관리 테스트 | 데이터 바인딩 렌더링 테스트 |

### OS별 테스트 실행 규칙

| 실행 대상 | Windows | Linux · macOS |
| --- | --- | --- |
| 프론트엔드 (npm/Vitest) | PowerShell 래퍼 필수 — `powershell -Command "npm run test:run -- <패턴>"` | 직접 실행 — `npm run test:run -- <패턴>` |
| 백엔드 (PHPUnit/Laravel) | Bash 직접 실행 | Bash 직접 실행 |

이 문서의 `powershell -Command "…"` 예시는 Windows 기준입니다. Linux·macOS 에서는 따옴표 안의 명령만 그대로 실행합니다.

**프론트엔드 (템플릿 디렉토리에서 실행 권장)**:

```bash
# 템플릿 디렉토리에서 실행 (해당 템플릿만 테스트)
cd templates/sirsoft-admin_basic
powershell -Command "npm run test:run -- DataGrid"  # 바꾼 영역의 패턴 지정

# 루트에서 실행 (코어 테스트 — 패턴 지정)
powershell -Command "npm run test:run -- template-engine"
```

**백엔드** (스위트마다 테스트 파일 경로 지정 — 무필터 전체 실행 금지):

```bash
php vendor/bin/phpunit tests/Feature/XTest.php tests/Unit/YTest.php
php vendor/bin/phpunit tests/Feature/XTest.php --filter=test_메서드명
```

**_bundled 확장 테스트 (활성 디렉토리 복사 불필요)**:

```bash
# _bundled 모듈 테스트 직접 실행(파일 경로 지정)
php vendor/bin/phpunit modules/_bundled/sirsoft-ecommerce/tests/Feature/Http/Controllers/Admin/ShippingPolicyControllerTest.php

# _bundled 모듈 프론트엔드 테스트(패턴 지정)
cd modules/_bundled/sirsoft-ecommerce
powershell -Command "npm run test:run -- ShippingPolicy"
```

### 필수 준수 사항

```text
필수: 기능 구현 시 모든 계층(백엔드+프론트엔드+레이아웃) 테스트 포함
필수: 테스트 통과 확인 후 완료 선언 (기존 테스트 유지 — 삭제/skip 금지)
필수: createLayoutTest() 유틸리티 활용 (추가 인프라 불필요)
```

> 상세: [testing-guide.md](testing-guide.md) | [layout-testing.md](frontend/layout-testing.md)

## npm install 규칙
기본 `npm install`은 `package-lock.json`을 자동 수정할 수 있으므로, lock 파일 변경 의도가 없는 의존성 복구나 작업 환경 재구성에는 `npm install --package-lock=false`를 사용합니다.

| 상황 | 권장 명령어 | 비고 |
| ---- | ----------- | ---- |
| 누락 의존성 복구 / 작업 환경 재구성 | `npm install --package-lock=false` | lock 파일 변경 없이 설치 |
| clean install | `npm ci` | `package.json`과 `package-lock.json`이 동기화된 경우 |
| 의존성 신규 추가/업데이트 | `npm install <pkg>` | lock 변경이 작업 범위에 포함된 경우만 |

lock 파일 변경 의도가 없는 상황에서 `npm install` 단독 실행을 피합니다. `module.json`, `plugin.json`, `template.json`의 `version`을 바꾸면 해당 확장의 `package.json`, `package-lock.json`, `composer.json` 버전도 함께 동기화합니다. 의존성 재설치 없이 lock 파일의 version 필드만 갱신할 때는 `npm install --package-lock-only`를 사용합니다.
