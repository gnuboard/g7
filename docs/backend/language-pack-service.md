# LanguagePackService (백엔드 Service 레이어)

## TL;DR (5초 요약)

```text
1. LanguagePackService 가 install/activate/deactivate/uninstall 도메인 로직 단일 진입점 — 컨트롤러는 Service 만 주입
2. 슬롯(scope, target_identifier, locale) 당 active 1개는 application-level 트랜잭션이 보장 (functional unique index 미사용)
3. ZIP/GitHub/URL 3가지 설치 소스 — 모두 finalizeInstall() 로 합류 (manifest 검증 → 보안 검사 → 의존성 → 디렉토리 이동 → DB 등록)
4. 활성/비활성 시 HookManager::doAction('core.language_packs.activated' / 'deactivated', $pack) 발행 — Listener 가 DB JSON 컬럼 동기화
5. 보안: backend/ 외 PHP 차단 + eval/include/exec 정적 분석 거부 + 다운그레이드 차단 + 체크섬 검증 (URL 설치)
```

## 위치 및 의존성

- **Service**: `app/Services/LanguagePackService.php`
- **Repository**: `app/Repositories/LanguagePackRepository.php` (인터페이스: `app/Contracts/Repositories/LanguagePackRepositoryInterface.php`)
- **Validator**: `app/Services/LanguagePack/LanguagePackManifestValidator.php`
- **Registry**: `app/Services/LanguagePack/LanguagePackRegistry.php` (런타임 싱글톤)
- **SeedInjector**: `app/Services/LanguagePack/LanguagePackSeedInjector.php` (HookManager 필터 리스너)
- **Translator**: `app/Services/LanguagePack/LanguagePackTranslator.php` (Laravel Translator override)
- **BundledRegistrar**: `app/Services/LanguagePack/LanguagePackBundledRegistrar.php` (확장 내장 가상 등록)

## 공개 API

```php
class LanguagePackService
{
    // 조회 — list() 는 DB 행 + 가상 보호 행(코어·설치된 확장 설치본의 lang/{ko,en}) + 미설치 번들 가상 행을 병합하며,
    //         각 행에 드리프트 파생 플래그 files_missing(active 인데 설치본 부재) 을 부여
    public function list(array $filters = [], int $perPage = 20): LengthAwarePaginator;
    public function find(int $id): ?LanguagePack;
    public function getUninstalledBundledPacks(array $filters = []): Collection;   // lang-packs/_bundled/ 미설치 번들 가상 행
    public function getDriftedInstalledPacks(array $filters = []): Collection;     // 설치 행 존재 + 설치본 파일 부재 (복구 대상)
    public function bundledInstallBlockedReason(string $bundledIdentifier): ?string; // 번들 팩의 설치 차단 사유를 지금 다시 판정

    // 설치 (4가지 소스)
    public function installFromBundled(string $identifier, bool $autoActivate = false, ?int $installedBy = null, bool $force = false): LanguagePack;
    public function installFromFile(UploadedFile $file, bool $autoActivate = true, ?int $installedBy = null): LanguagePack;
    public function installFromGithub(string $githubUrl, bool $autoActivate = true, ?int $installedBy = null): LanguagePack;
    public function installFromUrl(string $url, ?string $checksum, bool $autoActivate = true, ?int $installedBy = null): LanguagePack;

    // 상태 전환
    public function activate(LanguagePack $pack): LanguagePack;
    public function deactivate(LanguagePack $pack): LanguagePack;
    public function uninstall(LanguagePack $pack, bool $cascade = false): void;
}
```

`installFromUrl()` 은 받기 단계의 실패(HTTP 오류 응답, 연결 실패 — 이름 해석·연결 거부·시간 초과)를 모두 `LanguagePackOperationException('language_packs.errors.download_failed', [url, error])` 로 바꿔 컨트롤러가 422 와 사유 문구로 답한다. 컨트롤러의 마지막 `catch (Throwable)` 는 500 으로 답하기 전에 `report($e)` 로 원인을 로그에 남긴다(운영 모드 응답에는 사유를 싣지 않으므로).

## 설치 흐름 (finalizeInstall)

```
ZIP/GitHub/URL → _pending/{tmp-uuid}/ 추출
  ↓
ZipInstallHelper::findManifest('language-pack.json')
  ↓
LanguagePackManifestValidator::validate($manifest, $packageRoot)
  ↓
assertSecurityRules($packageRoot, $manifest)
  - backend/ 외의 .php 파일 → RuntimeException
  - eval/include/require/exec/system/popen/proc_open 패턴 발견 → RuntimeException
  ↓
assertDependencies($manifest)
  - scope=core 면 통과
  - scope ∈ {module, plugin, template} + requires.depends_on_core_locale=true (기본)
    → registry->hasActiveCoreLocale($manifest['locale']) 확인 → false 면 거부
  ↓
assertTargetExtensionExists($manifest, allowInactiveTarget: true)
  - scope ∈ {module, plugin, template}
    → modules/plugins/templates 테이블에서 target_identifier 존재 확인 (미설치·버전 미달은 거부)
    → 설치돼 있으나 꺼진 대상은 허용 — 꺼진 채(installed) 설치한다. 활성화(activate)는 여전히 대상 활성을 요구
  ↓
assertNotDowngrade($existing, $manifest)
  - identifier 가 이미 설치되어 있으면 version_compare 로 다운그레이드 차단
  ↓
checkTargetVersionMismatch($manifest)
  - target_version_constraint vs 대상 확장의 현재 version semver 비교
  - 불일치 시 target_version_mismatch=true 플래그만 저장 (차단하지 않음, 경고만)
  ↓
File::moveDirectory($packageRoot, lang-packs/{identifier}/)
  ↓
DB::transaction:
  - 슬롯 비어있고 autoActivate=true → 신규 레코드 status=active + activated_at=now
  - autoActivate=true 인데 대상 확장이 꺼져 있음 → status=installed + deactivated_reason=awaiting_host
    (대상 확장을 켤 때 함께 켜진다 — 아래 「대상 켜짐 대기」)
  - 그 외 → status=installed
  - Repository::create or update
  ↓
LanguagePackRegistry::invalidate()
  ↓
HookManager::doAction('core.language_packs.activated', $pack)  (active 진입한 경우만)
```

## 업데이트 흐름 (performUpdate, 7.2.3)

`performUpdate($pack, $force, $integrity, $source)` 는 **바꾸기 전에 판정할 수 있는 것을 먼저** 한다.

1. 소스 결정(번들·GitHub, `$source` 고정) · 같은 팩 작업 잠금(`ExtensionOperationLock`)
2. GitHub 소스면 패키지 받기 + 서명 검증(`acquireGithubPackage`) + 공간 검사(`DiskSpaceGuard::assertForZip` — 해제 크기 + 지금 팩 폴더 + ZIP)
3. 상태 → `updating`(검수 서버는 쓰지 않음) → 백업 → 설치(`finalizeInstall`) → 상태 복원

2 에서 멈추면(미서명 확인 409·불일치 422·릴리스 없음·공간 부족) 백업도 상태 변경도 없다 — 7.2.2 까지는 백업·`updating` 기록 뒤에 던져 되돌리기 경로를 탔다.
실패 뒤 상태는 `lastUpdateOutcome()` 이 돌려준다: `unchanged`(설치 착수 전 — 새 판 받기·공간 검사 실패 포함, 서명 거절은 컨트롤러가 따로 받아 판정하지 않는다) · `restored`(백업으로 되돌림) · `restore_failed`(백업은 있으나 되돌리기 실패) · `null`(판정 못 함 또는 실패 없음). 컨트롤러는 이 값으로 실패 응답의 `outcome`·`retry_command` 를 만든다(`ExtensionUpdateReport::retryCommand('lang_pack', …)` — `restore_failed` 면 `--force`, PHP 경로는 `PhpBinaryResolver::artisanCommand()`).

공간 부족은 어느 단계에서 나도 `InsufficientDiskSpaceException` 그대로 올라간다 — 사전 검사(ZIP·GitHub·URL·번들 설치·업데이트·ZIP 미리보기)와, 그 검사를 지나 활성 폴더로 옮기는 복사(`placeInstallDirectory`)에서 공간이 찬 경우 모두. 컨트롤러는 설치·업데이트·미리보기 전부에서 이 예외를 받아 코어 업데이트와 같은 문장(`common.errors.disk_space_insufficient`, 422, `errors.disk`)으로 답한다. 배치 복사의 그 밖 실패만 `install_directory_replace_failed` 다.

## 프로비저닝 커맨드 (`language-pack:provision`)

fresh install · 복구 · 시더가 공유하는 멱등 프로비저닝 SSoT 입니다.

```bash
php artisan language-pack:provision                # supported_locales 의 비-base 로케일 대상
php artisan language-pack:provision --locale=ja     # 특정 로케일 한정
php artisan language-pack:provision --scope=core    # 스코프 한정
php artisan language-pack:provision --no-activate   # 설치만, 자동 활성화 생략
```

- 대상 로케일 = `--locale` 지정값, 미지정 시 `config('app.supported_locales')` ∖ base locale(ko/en).
- 대상 후보는 두 갈래입니다 — `getUninstalledBundledPacks()` (신규 프로비저닝) + `getDriftedInstalledPacks()` (수동 복구). 각각 `installFromBundled($id, autoActivate: true)` 를 호출하며, 정상 설치된 팩은 두 집합 어디에도 속하지 않으므로 **재실행 시 신규 설치 0 건으로 수렴(멱등)**.
- 드리프트 팩은 슬롯이 점유돼 있어 미설치 목록에 잡히지 않습니다. 이 커맨드가 복구까지 겸하지 않으면 드리프트는 화면에서 보이기만 하고 CLI 로는 고칠 수 없습니다. 재설치는 `finalizeInstall` 의 update 경로를 타므로 동일 버전 재설치도 다운그레이드로 차단되지 않습니다.
- 코어 범위 팩을 먼저 처리합니다(그 안과 나머지는 원래 순서). 확장 팩은 같은 로케일의 코어 팩이 활성이어야 설치되므로, 이번 실행에서 앞선 팩이 설치됐으면 미리 계산된 `core_locale_missing` 을 그 팩 차례에 `bundledInstallBlockedReason()` 으로 다시 판정합니다 — 새 로케일도 한 번 실행으로 코어 팩과 확장 팩이 함께 설치됩니다.
- 설치 차단 사유(`install_blocked_reason`: 코어 로케일 미활성·대상 확장 미설치·버전 미달)가 있는 팩은 skip + 경고(best-effort). 대상 확장이 설치돼 있으나 꺼진 팩은 꺼진 채 설치되고 「대상 켜짐 대기」로 남아 그 확장을 켤 때 켜집니다. 신규 도메인 로직 없이 기존 Service 메서드만 조합합니다.

## 드리프트 표면화 (files_missing / bundled_source_available)

`list()` 와 `getPacksForExtension()` 은 각 팩에 파생 플래그 두 개를 부여합니다.

| 플래그 | 판정 | 용도 |
| --- | --- | --- |
| `files_missing` | 실제 DB 설치 행(`exists=true`) + `status=active` 인데 설치본 디렉토리(`resolveDirectory()`) 부재 | 드리프트 발견 — 가상 보호 행/미설치 가상 행은 대상 아님 |
| `bundled_source_available` | `lang-packs/_bundled/{identifier}` 실재 | 복구 가능 여부 — 재설치 버튼 노출 판정 |

`bundled_source_available` 은 설치 경로(`source_type`)가 아니라 **번들 소스의 실재 여부**로 판정합니다. 판정을 `source_type` 에 걸면 zip/url 로 설치된 팩이 드리프트됐을 때 배지만 뜨고 복구 수단이 없는 상태로 남습니다. 반대로 번들 소스가 없는 서드파티 팩에는 재설치 버튼이 뜨지 않습니다 — 복구할 소스 자체가 없기 때문입니다.

이 플래그로 `language-pack:list` 는 `active (파일 없음)` 을 표기하고, 관리자 화면은 배지 + 원클릭 재설치를 노출합니다.

## 슬롯 스위칭 (activate / deactivate)

**activate**: 동일 슬롯의 기존 active 팩을 inactive 로 강등 + 대상 팩을 active 로 승격. 단일 트랜잭션 내에서 원자적으로 수행. application-level 보장이므로 DB functional unique index 불필요.

```php
DB::transaction(function () use ($pack) {
    $current = repository->findActiveForSlot($pack->scope, $pack->target_identifier, $pack->locale);

    if ($current && $current->id !== $pack->id) {
        repository->update($current, ['status' => 'inactive']);
        HookManager::doAction('core.language_packs.deactivated', $current);
    }

    repository->update($pack, ['status' => 'active', 'activated_at' => now()]);
});

registry->invalidate();
HookManager::doAction('core.language_packs.activated', $pack);
```

**deactivate**: 비활성화 후 슬롯에 다른 후보(`inactive`/`installed`)가 있으면 자동 active 로 승격(`promoteSlotSuccessor`). 보호된 팩(번들 ko/en 등 `is_protected=true`)은 비활성화 거부.

**시드 재실행**: 코어 언어팩이 켜지거나 꺼지면 `RunSeedersOnLanguagePackLifecycle` 이 코어 엔티티 시더(권한·역할·메뉴·알림 정의 등)를 다시 실행해 로케일 키를 붙이거나 뗍니다. 7.2.0 부터 이 목록에 `CoreScheduleSeeder` 가 포함됩니다 — 코어 카탈로그 스케줄의 `label`·`description` 이 `lang-packs/_bundled/g7-core-ja/seed/schedules.json` 으로 채워지고, 운영자가 화면에서 고친 로케일 값은 `user_overrides` 로 보존됩니다. 확장 언어팩의 스케줄 명칭은 확장 선언 동기화 때 `seed.{확장}.schedules.translations` 필터로 채워집니다([language-packs.md](../extension/language-packs.md#시더-통합-hookmanager-필터)).

## 우회 불가 규칙

| 규칙 | 위반 시 |
|---|---|
| backend/ 외에 .php 파일 포함 | 설치 거부 (`RuntimeException`) |
| backend/*.php 에 `eval/include/require/exec/system/popen/proc_open` 패턴 | 설치 거부 |
| ZIP 경로 이탈 (`..` 포함) | manifest validator 가 거부 (`contents.*` 체크) |
| 의존성 미충족 (모듈/플러그인/템플릿 + 코어 언어팩 없음) | 설치 거부 |
| 대상 확장 미설치 | 설치 거부 |
| 대상 확장 비활성 | 설치는 허용(꺼진 채), 활성화 거부 (`target_inactive`) |
| 다운그레이드 시도 | 설치 거부 |
| protected 팩 비활성화/제거 | `RuntimeException` |
| 슬롯당 active 2개 이상 | application 트랜잭션이 자동으로 기존 active 강등 |
| 같은 팩에 다른 작업 진행 중 (7.1.5+) | 설치·업데이트·활성화·비활성화·제거가 같은 작업 잠금(`extension-update:language_pack:{identifier}`)을 쓴다 — 겹치면 409(`operation_in_progress`), 잠금 저장소 오류면 503(`operation_lock_unavailable`). 업데이트가 부르는 설치는 그 잠금에 합류한다 |
| 업데이트 소스 고정 (7.2.1) | `performUpdate($pack, $force, $integrity, $source)` 의 `$source` 가 `bundled` 면 번들만, `github` 이면 GitHub 만 쓴다 — 그 소스가 없으면 다른 소스로 넘어가지 않고 멈춘다(`update_source_bundled_unavailable`·`update_source_github_unavailable` — 어느 소스가 없는지 알린다. 둘 다 없으면 `update_no_source`). null·`auto` 는 종전 판정(force·확인 결과로 번들/GitHub). 터미널 `language-pack:update --source`·관리자 업데이트 요청 `source` 가 이 인자로 닿는다 |

## 이벤트 (HookManager 액션 훅)

| 액션 이름 | 페이로드 | 발행 시점 |
|---|---|---|
| `core.language_packs.installed` | `LanguagePack $pack` | 새 팩 설치 기록 직후 (활성화 전) |
| `core.language_packs.updated` | `LanguagePack $pack` | 이미 있던 팩을 다시 설치(업데이트)한 기록 직후 (활성화 전) |
| `core.language_packs.activated` | `LanguagePack $pack` | 활성 진입 직후 (activate, 설치 시 자동 활성 포함) |
| `core.language_packs.deactivated` | `LanguagePack $pack` | 비활성 진입 직후 (deactivate + 슬롯 스위칭 시 강등) |
| `core.language_packs.uninstalled` | `LanguagePack $pack` | 제거 직후 |

확장은 `HookManager::addAction('core.language_packs.activated', fn ($pack) => ...)` 로 자유롭게 구독 가능.

## 가상 등록 (LanguagePackBundledRegistrar)

확장(modules/plugins/templates) install/uninstall/update 후크에 자동 연결되어 확장의 `lang/` 또는 `resources/lang/` 디렉토리를 스캔, 발견된 locale 별로 `bundled_with_extension` 가상 레코드를 `language_packs` 테이블에 등록합니다.

| 후크 | 동작 |
|---|---|
| `core.modules.after_install` / `after_update` | `syncFromExtension('module', identifier, vendor, version, langDir)` |
| `core.modules.after_uninstall` | `cleanupForExtension('module', identifier)` — 가상 레코드 삭제 + 외부 벤더 레코드는 `error` 상태 전환 |
| (plugin 동일 패턴) | `core.plugins.after_install` / `after_update` / `after_uninstall` |
| 템플릿 | `core.templates.after_install` / **`after_version_update`** / `after_uninstall` — `after_update` 는 템플릿 **레코드 수정** 훅이라 버전 업데이트에 반응하지 않는다 |
| `core.{modules,plugins}.after_deactivate` / `core.templates.after_deactivate` | `deactivateForExtension` — 켜져 있던 종속 언어팩을 끄고 `deactivated_reason=host_deactivated` 로 표시(「언어팩 다시 켜기」 창·CLI activate 의 후보) |
| `core.{modules,plugins}.after_activate` / `core.templates.after_activate`(정보 배열) | `activateAwaitingForExtension` — 「대상 켜짐 대기」 언어팩을 켠다 |

### 호스트와 함께 꺼짐 (`deactivated_reason = host_deactivated`)

대상 확장(호스트)을 끌 때 `deactivateForExtension()` 이 켜져 있던 팩을 `deactivate(cascadeFromHost: true)` 로 끄면 `status=inactive` +
`deactivated_reason=host_deactivated` + `deactivated_at` 이 남는다. 운영자가 직접 끈 팩은 사유 없이(`null`) 시각만 남는다.

- 호스트를 다시 켤 때 `getPendingForReactivation(scope, target)` 이 이 표시가 있는 inactive 팩을 돌려준다. 관리자 화면은 활성화 응답의
  `pending_language_packs` 로 「언어팩 다시 켜기」 창을 띄우고, `module:activate`·`plugin:activate`·`template:activate` 는 기본으로 함께
  켠다(`--without-language-packs` 면 켜지 않고 목록만 출력).
- 표시는 DB 에 있으므로 캐시를 비워도 사라지지 않고, 팩을 켤 때(`activate()`) 사유·시각이 지워진다 — 창을 닫으면 다음 활성화 때 다시 묻는다.
- 7.1.0 이하는 후보 목록을 캐시(`language-pack:reactivation:{scope}:{target}`)에만 두었다. 업데이트 전에 남은 목록은 같은 조회가 한 번 합쳐 읽고 지운다.

### 대상 켜짐 대기 (`deactivated_reason = awaiting_host`)

켜 달라는 요청(`autoActivate=true` — 확장 설치 창의 함께 설치, `language-pack:install`, `language-pack:provision`)으로
설치했지만 그때 대상 확장이 꺼져 있던 언어팩은 `status=installed` + `deactivated_reason=awaiting_host` 로 남고, 대상 확장을 켤 때
`activateAwaitingForExtension()` 이 `activate()`(force 없이)로 켠다. 켜지면 사유가 지워진다.

- 켜지 않는 것: 켜 달라고 하지 않고 설치한 팩(언어팩 관리 화면의 개별 설치 — installed, 사유 없음), 사용자가 끈 팩(inactive),
  확장을 끌 때 함께 꺼진 팩(inactive — 「언어팩 다시 켜기」 창이 따로 묻는다), 같은 언어 자리를 이미 다른 팩이 쓰는 경우(밀어내지 않음).
- 실패(코어 로케일 미활성 등)는 확장 활성화를 막지 않고 경고 로그만 남기며, 사유는 그대로 두어 다음 활성화 때 다시 시도한다.
- 이 대기 표시는 설치 요청마다 다시 정해진다 — 켜 달라고 하지 않은 재설치는 이전 대기 표시를 지운다.

> 가상 등록은 레코드를 바로 `installed`/`active` 로 만들며 `core.language_packs.installed`·`activated` 훅을 **발화하지 않는다**(설계 결정 2026-09-29).
> 이 두 훅의 구독자는 DB 번역 동기화·시더 재실행뿐인데, 확장 설치 과정에서 그 확장의 시더가 이미 돌므로 발화하면
> 로케일마다 같은 작업을 되풀이한다. 동봉 언어팩의 설치를 알아야 하는 확장은 확장 생명주기 훅(`core.{modules,plugins,templates}.after_install`)을 구독한다.
> 반대로 확장 비활성화 때의 연쇄 비활성화(`deactivateForExtension`)와 재활성화 모달은 `LanguagePackService` 를 거치므로 훅이 발화한다.

> 이 후크들은 Manager 가 발화하므로 어드민 UI 뿐 아니라 Artisan 커맨드(`module:install`·`template:update` 등)로 설치·업데이트해도
> 동기화된다. 언어팩 버전은 후크가 넘기는 확장 정보의 `version` 을 쓴다(없으면 `1.0.0`).

## 캐시 무효화

`LanguagePackRegistry::invalidate()` 호출 시점:
- `installFromFile` / `Github` / `Url` 의 finalizeInstall 종료 직전
- `activate` / `deactivate` / `uninstall` 트랜잭션 종료 직후
- `BundledRegistrar::syncFromExtension` / `cleanupForExtension` 종료 직후

invalidate 가 무효화하는 캐시:
- `activePacksCache` (활성 언어팩 컬렉션)
- `activeCoreLocalesCache` (코어 활성 locale 배열)

`LanguagePackService::getActiveLocales()` 는 DB 를 따로 조회하지 않고 레지스트리의 `getActivePacks('core')` 결과에서 locale 을 뽑습니다(7.1.5) — 같은 요청에서 레지스트리가 이미 읽어 둔 목록을 다시 쓰고, 무효화도 위 `invalidate()` 하나로 함께 따라갑니다.

## 트러블슈팅

**Q. 활성화 후에도 trans() 가 새 locale 키를 못 찾습니다.**
- A. `LanguagePackTranslator` 의 `addCoreFallbackPath` 가 호출되었는지 확인. `LanguagePackServiceProvider::boot()` 가 부팅 시 1회 등록. install/activate 후 폴백 경로가 추가되도록 ServiceProvider 부팅을 다시 실행해야 함 (다음 요청부터 자동 반영).

**Q. 동일 슬롯에 active 2개가 동시에 존재합니다.**
- A. application 트랜잭션 외부에서 직접 DB 조작한 경우. `LanguagePackService::activate` / `deactivate` 외 경로로 status 변경 금지. 복구: `php artisan tinker` 에서 `LanguagePackRepository::getPacksForSlot()` 호출 후 1개만 active 유지.

**Q. 사용자가 직접 수정한 다국어 키를 언어팩이 덮어썼습니다.**
- A. `HasUserOverrides` trait 미사용 모델일 가능성. `Permission` 등은 trait 미적용 → 본 보존 정책은 `Role/Menu/NotificationDefinition/NotificationTemplate/Module/Plugin/Template` 만 적용됩니다. `language_pack` 채널의 감사 로그에서 `action: skipped/preserved` 기록 확인.

**Q. 활성 언어팩 ja 가 설치돼 있는데 비인증 API(로그인 실패 등) 응답만 영문으로 옵니다.**
- A. 응답 메시지 생성 경로가 `App::getLocale()` 을 신뢰하는지 점검. SetLocale 미들웨어가 `config('app.supported_locales')` 동적 화이트리스트(활성 코어 언어팩 포함)로 이미 정확히 set 했으므로, 모든 응답 헬퍼/미들웨어/예외 핸들러는 그 결과만 사용해야 합니다. 자체 화이트리스트(`['ko', 'en']` 등)로 ja 를 거부하면 fallback 으로 떨어져 영문이 노출됩니다. 점검 위치: `ResponseHelper::getUserLocale()`, `EnsureTokenIsValid::handle()`, `MaintenanceModePage::handle()`, FormRequest `failedValidation()` 오버라이드, 플러그인의 `__()` 직접 호출 분기.

**Q. 메인터넌스 모드(503) 응답이 활성 언어팩 로케일로 안 나옵니다.**
- A. `MaintenanceModePage` 는 SetLocale 미들웨어보다 먼저(prepend) 실행되므로 자체 `detectLocale()` 후 `app()->setLocale()` 을 호출해야 합니다. API 분기와 HTML 분기 모두 `setLocale()` 이 `__()` 호출보다 앞서야 합니다.

## 관련 문서

- 시스템 개요: `docs/extension/language-packs.md`
- 데이터 동기화 헬퍼: `docs/backend/data-sync-helpers.md`
- 사용자 수정 보존: `docs/backend/user-overrides.md`
- 알림 시스템 (3-tier): `docs/backend/notification-system.md`
