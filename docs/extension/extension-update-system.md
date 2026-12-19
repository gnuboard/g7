# 확장 업데이트 시스템 (Extension Update System)

> 모듈, 플러그인, 템플릿의 버전 업데이트 감지, 실행, 롤백을 관리하는 시스템

## TL;DR (5초 요약)

```text
1. 업데이트 감지: GitHub·_bundled 중 높은 버전(같으면 GitHub, GitHub 실패 시 _bundled) — --source=bundled 는 GitHub 안 봄, github 는 _bundled 폴백 없음 (_pending 미참여)
2. _bundled = Git 추적 선탑재 소스, _pending = 설치 시 임시 스테이징만
3. 상태 가드: StuckUpdateRecovery::assertNotInProgress() → ExtensionStatusGuard (10분 넘게 멈춘 updating 은 활성화·--force 업데이트가 정리)
4. 업그레이드 콜백: upgrades/ 디렉토리에 Upgrade_X_Y_Z.php (UpgradeStepInterface 구현)
5. 역할/권한/메뉴 동기화: user_overrides로 사용자 커스터마이징 보존 (개별 식별자 보호)
6. 확장 수정/개발은 _bundled 에서만 (활성 디렉토리 직접 수정 금지 → {type}:update 로 반영)
7. DB/설정 구조 변경 시 업그레이드 스텝 작성 필수 (필요 판단은 "업그레이드 스텝이 필요한 경우" 표)
8. 파일만 교체했으면: 훅·오토로드 캐시는 자동 감지(7.1.3+), 레이아웃·config·라우트·정적 게시·캐시는 명령 실행 ("파일만 교체했을 때" 표)
9. GitHub·--zip 업데이트는 패키지 서명을 검증(7.2.0) — 미서명은 확인 후 계속(답할 수 없는 실행은 --allow-unsigned), 불일치·미신뢰 키는 차단. GitHub 는 태그 릴리스만 받음 (package-signing.md)
```

---

## 목차

1. [_bundled vs _pending 디렉토리](#1-_bundled-vs-_pending-디렉토리)
2. [업데이트 감지](#2-업데이트-감지)
3. [업데이트 실행 흐름](#3-업데이트-실행-흐름)
4. [ExtensionStatusGuard](#4-extensionstatusguard)
5. [ExtensionBackupHelper](#5-extensionbackuphelper)
6. [ExtensionPendingHelper](#6-extensionpendinghelper)
7. [UpgradeStepInterface + UpgradeContext](#7-upgradestepinterface--upgradecontext)
8. [번들 디렉토리 개발 워크플로우](#8-번들-디렉토리-개발-워크플로우)
9. [개발자 버전 업데이트 가이드](#9-개발자-버전-업데이트-가이드)
10. [레이아웃 충돌 전략 (3종 공통)](#10-레이아웃-충돌-전략-3종-공통)
11. [Artisan 커맨드](#11-artisan-커맨드)
12. [API 엔드포인트](#12-api-엔드포인트)
13. [역할/권한/메뉴 동기화](#13-역할권한메뉴-동기화)
14. [SettingsMigrator](#14-settingsmigrator)
15. [큐 워커 재시작 + 스케줄 등록](#15-큐-워커-재시작--스케줄-등록)

---

## 1. _bundled vs _pending 디렉토리

| 속성 | `_bundled/` | `_pending/` |
|------|------------|-------------|
| **용도** | 선탑재 확장 소스 (배포 포함) | 외부 다운로드/업로드 스테이징 |
| **Git 추적** | O (추적됨) | X (`.gitignore` 제외) |
| **수명** | 항상 존재 | 설치 완료 후 삭제 가능 |
| **업데이트 감지** | **참여** (GitHub 공개 최신과 버전 비교 — 높은 쪽, 같으면 GitHub) | **미참여** |
| **사용 시점** | 설치 + 업데이트 소스 | 설치 시 스테이징만 |
| **디렉토리 구조** | `modules/_bundled/vendor-module/` | `modules/_pending/vendor-module/` |

### 디렉토리 자동 제외

`_`로 시작하는 디렉토리는 ExtensionManager에서 활성 확장으로 인식하지 않습니다:

```php
// str_starts_with($name, '_') → skip
// _bundled, _pending 모두 자동 제외
```

---

## 2. 업데이트 감지

### 우선순위 (2단계)

```
1. GitHub (github_url이 설정된 경우) → GitHub API로 최신 버전 조회
2. _bundled (선탑재 소스) → _bundled/{identifier}/manifest.json에서 버전 비교
```

> **주의**: `_pending` 디렉토리는 업데이트 감지에 **참여하지 않습니다**.
>
> GitHub API 호출은 `GithubHelper` (Laravel Http 파사드 기반)로 일원화되어 있습니다. `file_get_contents` + `stream_context_create` 직접 사용 금지 — `allow_url_fopen=Off` 공유 호스팅 환경 대응.

### 감지 결과

```php
[
    'update_available' => true,
    'update_source'    => 'github' | 'bundled',  // pending 없음
    'latest_version'   => '1.2.0',
    'current_version'  => '1.0.0',
    // 업데이트 대상 버전의 코어 호환
    'required_core_version' => '>=7.2.0',  // 번들 출처: _bundled 매니페스트 g7_version / GitHub 출처: 활성 매니페스트 g7_version
    'is_compatible'         => false,
    'current_core_version'  => '7.1.0',
]
```

목록 API(모듈·플러그인·템플릿)의 설치된 행도 **업데이트가 있을 때만** 같은 규칙으로 `required_core_version`·`is_compatible`·`current_core_version` 을 싣는다(`ResolvesUpdateCoreCompatibility`). GitHub 출처는 원격 매니페스트를 받지 않는 추정값이고, 정확한 판정은 업데이트 스테이징 단계에서 한다. 관리자 화면은 이 값으로 업데이트 창에 코어 호환 경고와 「강제 업데이트」 체크를 띄우며, 목록의 업데이트 버튼은 잠그지 않는다. 설치본 자체의 호환은 별도 필드 `core_compatible` 이 맡는다.

같은 행은 업데이트할 새 버전이 요구하는 확장 중 지금 미설치·꺼짐·버전 미달인 것도 싣는다(7.1.5) — 필수 의존은 `update_dependency_warnings`, 함께 쓰면 연동되는 확장(`integrations`)은 `update_integration_notices`. 판정은 업데이트가 끝난 뒤 결과의 `dependency_warnings`·`integration_notices`(완료 문구에 덧붙는 안내)와 같은 함수(`DependencyVersionWarnings::forManifest()`·`IntegrationNotices::forManifest()`)이고, 대조 대상은 번들 출처면 `_bundled` 매니페스트, GitHub 출처면 `_bundled` 판이 업데이트 대상 버전과 같을 때만 그 매니페스트다(아니면 `null` — 원격 매니페스트를 받지 않는다). 관리자 업데이트 창은 이 목록을 실행 버튼 위에 경고로 보이지만 업데이트를 막지 않는다 — 업데이트 뒤 안내와 같이 알리기만 한다(코어 업데이트 뒤 번들 일괄 업데이트처럼 의존·연동 확장이 같은 흐름에서 곧 따라 올라오는 경우가 정상 경로다). 그래서 연동 요구 버전을 올린 확장을 먼저 올리려는 운영자가 연동이 꺼진다는 것을 업데이트 전에 알 수 있다.

### 소스 강제 경로 (sourceOverride)

기본 판정(GitHub·`_bundled` 중 높은 버전)을 우회해 특정 소스 단독으로 업데이트를 실행하는 경로입니다.

#### 감지

- 일반: `Manager::checkAll{Type}ForUpdates()` — GitHub·`_bundled` 중 높은 버전(같으면 GitHub, GitHub 조회 실패·URL 없음이면 `_bundled`)을 업데이트 소스로 삼는다. 공개 릴리스가 코어 출시보다 늦어 GitHub 최신이 번들보다 낮을 때도 코어와 함께 배포된 번들 판이 후보로 잡힌다
- 번들 강제: `CoreUpdateService::collectBundledExtensionUpdates()` — DB 현재 버전 vs `_bundled/{id}/{manifest}.json` 직접 비교

#### 실행

- 일반: `Manager::update{Type}($id, $force, ...)` — `update_source` 자동 결정
- 번들 강제: `sourceOverride='bundled'` — GitHub 응답과 무관하게 `_bundled` 버전 설치
- GitHub 강제: `sourceOverride='github'` — `_bundled` 폴백 차단, `github_url` 미설정 시 `force_update_no_source` 오류로 명확히 차단

이유: GitHub 릴리즈가 `_bundled` 보다 구(舊) 버전이거나 일시적으로 API 가 실패해도 코어와 함께 배포된 `_bundled` 버전이 코어와의 호환성 보증 기준이 되어야 하기 때문. 반대로 GitHub 에서 핫픽스 태그를 먼저 받아야 하는 운영 상황에서는 `github` 강제가 필요합니다.

`sourceOverride` 파라미터는 `updateModule` / `updatePlugin` / `updateTemplate` 의 마지막 파라미터이며, 지정하지 않으면 위 기본 판정(GitHub·`_bundled` 중 높은 버전)이 적용됩니다.

#### CLI 옵션

`module:update` / `plugin:update` / `template:update` 에 `--source=auto|bundled|github` 옵션이 제공됩니다.

| 값 | 동작 |
| --- | --- |
| `auto` (기본) | GitHub·`_bundled` 중 높은 버전(같으면 GitHub, GitHub 조회 실패·URL 없음이면 `_bundled`) |
| `bundled` | `_bundled` manifest 단독 사용 (GitHub 전면 우회) |
| `github` | GitHub 단독 사용 (`_bundled` 폴백 차단) |

사용 예: GitHub 에 임시 장애가 있거나 잘못된 태그가 퍼블리시되어 자동 경로가 실패할 때 `--source=bundled` 로 강제 설치, 반대로 긴급 핫픽스를 GitHub 태그로만 배포한 경우 `--source=github` 로 번들 폴백을 차단합니다.

#### GitHub 조회 실패 (`check_error`, 7.2.0)

비대화형 실행(cron·스크립트)이 「확인했더니 최신」과 「확인하지 못함」을 가를 수 있도록, 업데이트 확인(`checkModuleUpdate` / `checkPluginUpdate` / `checkTemplateUpdate`)은 GitHub 조회에 실패하면 응답에 `check_error`(사유 문자열)를 더합니다. 예외를 던지지 않으므로 관리자 화면 호출부는 그대로 동작합니다.

| 조회 결과 | `check_error` |
| --- | --- |
| 판을 받음 | 없음 |
| 릴리스가 아직 없음 (HTTP 404) | 없음 (「업데이트 없음」과 같다) |
| 연결 실패·404 가 아닌 실패 응답(403 요청 한도 초과·5xx 등)·저장소 주소 해석 실패 | 사유 문자열 |

명령별 처리:

| 명령 | `check_error` 가 있을 때 |
| --- | --- |
| `{type}:update --source=github` (`--dry-run` 포함) | 사유를 출력하고 **종료 코드 1** — 번들로 대체하지 않는다 |
| `{type}:update` (소스 자동) | 번들 기준 판정은 그대로 두고 「GitHub 조회 실패, 번들 기준으로 판정」 경고 한 줄 |
| `{type}:check-updates [identifier]` | 실패 표(식별자·사유)를 출력하고 **종료 코드 1**. 그 확장의 DB `update_available`·`latest_version`·`update_source` 는 갱신하지 않는다 — 번들에 더 새 판이 있어도 번들 판은 출력에만 보인다 |

`checkAll{Type}ForUpdates()` 결과에는 조회에 실패한 확장 목록 `failures`(`identifier`·`reason`)가 함께 실린다. 업데이트 미리보기(API `…/update/preview`, CLI `--dry-run --json`)는 같은 사유를 `check_error`(없으면 `null`)로 싣는다. 미리보기가 GitHub 새 판을 받아 두었으면 그 서명 판정을 `integrity`(`status`·`backend`, 7.2.3 — 없으면 `null`)로 함께 싣는다. 결과 창 표시용이며 미서명 확인·차단은 실제 업데이트가 다시 적용한다. GitHub 요청 한도(비인증 시간당 60회)에 걸리면 `.env` 의 `G7_UPDATE_GITHUB_TOKEN` 을 설정한다.

확장이 `GithubHelper::fetchLatestRelease($owner, $repo, $token)` 를 직접 부르면 반환 배열의 `status`(7.2.0)로 같은 구분을 한다 — 응답을 받았을 때의 HTTP 상태 코드이고 연결 실패면 `null` 이다. `version` 이 `null` 일 때 `status` 가 404 면 「릴리스가 아직 없음」, 그 밖의 상태(403 요청 한도 초과·5xx 등)나 `null`(연결 실패, `error` 에 사유)은 조회 실패로 다룬다.

`module:update` / `plugin:update` / `template:update` 는 실행 전에 확인을 묻습니다. cron, CI, 원격 명령, `--no-interaction` 처럼 확인에 답할 수 없는 실행에서 `--yes`·`--force` 가 없으면 업데이트를 시작하지 않은 사유와 안내를 출력하고 **종료 코드 1** 로 끝나므로(아무것도 바뀌지 않음, 7.1.6 부터 — 종전에는 종료 코드 0 이라 실행되지 않은 것을 알 수 없었습니다) 자동 실행에는 `--yes`(`-y`, 7.1.6)를 붙입니다 — 확인에만 「예」로 답하고 버전 비교는 그대로 합니다. 터미널에서 직접 「아니오」를 답한 취소는 종료 코드 0 입니다. 제거 명령(`module:uninstall` / `plugin:uninstall` / `template:uninstall` / `language-pack:uninstall`)도 같은 규칙입니다. `--force` 는 확인 생략에 더해 같은 판 재적용·다운그레이드 허용·코어 호환 검사 생략·같은 판 업그레이드 스텝 재실행·멈춘 업데이트 정리를 함께 켜므로, 그 효과가 필요한 경우에만 붙입니다. 언어팩 명령(`language-pack:update`)은 확인을 묻지 않지만, 확장 일괄 갱신 스크립트를 같은 형태로 돌릴 수 있도록 `--yes` 를 받습니다(효과 없음). `--yes` 를 가진 명령은 모두 `-y` 축약도 받습니다.

**미서명 패키지 확인 (7.2.0~)**: GitHub·`--zip` 소스가 서명되지 않은 패키지(또는 이 서버에서 서명을 확인할 수 없는 패키지 — 7.2.3 부터는 sodium 확장이 없어도 순수 PHP 로 확인하므로 `.env` `G7_SIGNATURE_BACKEND=none`·`native` 인데 확장 없음일 때만)면 업데이트 확인과 별도로 계속할지 한 번 더 묻습니다. 답할 수 없는 실행은 `--allow-unsigned` 가 없으면 아무것도 바꾸지 않고 **종료 코드 1** 로 끝나며, `--force`·`--yes` 는 이 확인을 대신하지 않습니다(`--yes` 를 준 대화형 실행도 이 확인은 묻습니다). 그래서 미서명 판을 받을 수 있는 자동 실행에는 `--force` 와 함께 `--allow-unsigned` 를 명시합니다. 환경설정 > 보안 「미서명 패키지 차단」이 켜져 있으면 `--allow-unsigned` 도 무시되고, 서명 불일치·신뢰하지 않는 키는 어떤 옵션으로도 진행하지 않습니다. `--source=bundled` 는 코어와 함께 배포된 원본이라 이 확인이 없습니다(기록 `bundled`). 상세: [패키지 서명](package-signing.md)

**활성 디렉토리만 사라진 확장의 복구 (7.2.0~)**: DB 에는 설치(활성 포함) 행이 남았는데 `modules/{id}`·`plugins/{id}`·`templates/{id}` 활성 디렉토리만 없으면, 번들 소스 업데이트(`{type}:update {id} --force --source=bundled`)와 기본 소스 업데이트가 `_pending`·`_bundled` 원본을 활성 디렉토리로 복사한 뒤 업데이트를 이어 갑니다. 활성 상태는 그대로입니다. 종전에는 업데이트는 「찾을 수 없습니다」, 설치는 「이미 설치되어 있습니다」로 막혀 되돌릴 길이 없었습니다. GitHub·ZIP 소스와 원본이 없는 확장은 종전처럼 실패합니다.

#### 외부 ZIP 직접 지정 (`--zip`)

`module:update` / `plugin:update` / `template:update` 에 `--zip={path}` 옵션이 제공됩니다. GitHub 우회 + 번들 우회 경로로, 오프라인 환경·사설 레지스트리·긴급 수동 배포 용도입니다.

| 값 | 동작 |
| --- | --- |
| `--zip=/path/to/ext.zip` | 지정 ZIP 을 추출하여 소스로 사용. `manifest.json`(module.json / plugin.json / template.json)의 `identifier` 가 대상 확장과 일치해야 하며, `version` 은 manifest 기준으로 자동 결정 |
| `--signature=/path/to/ext.zip.sig.json` | `--zip` 의 서명 파일 (7.2.0). 생략하면 ZIP 옆 `<zip>.sig.json`, 없으면 `{base}.sig.json`(7.2.1+)을 자동으로 쓰고, 그것도 없으면 미서명. 지정한 파일이 없으면 시작 전에 실패 |
| `--allow-unsigned` | 미서명·검증 불가 ZIP 을 확인 없이 계속 (7.2.0, 위 「미서명 패키지 확인」) |

동작 요약:

0. ZIP 을 풀기 전에 서명 파일로 종류·식별자·크기·SHA-256·키 신뢰·서명을 검증하고, 백업 전에 멈춘다 (7.2.0 — [검증 순서](package-signing.md#검증-순서))
1. `extractFromZip()` 이 ZIP 을 임시 디렉토리에 추출 (GitHub zipball 의 `owner-repo-hash/` 래퍼든 평탄 루트든 자동 감지)
2. `prepareZipSource()` 가 manifest 존재·JSON 해석·identifier 일치·version 존재를 검증
3. manifest 의 `version` 을 `$toVersion` 으로 채택하고 staging → 적용 → 마이그레이션 → upgrade step 순 진행

제약:

- `--zip` 은 `--source` 와 **동시에 지정할 수 없습니다** (커맨드 시작 전 FAILURE 종료)
- ZIP 파일이 존재하지 않거나 파일이 아닌 경로인 경우 FAILURE 종료
- `--zip` 사용 시 `checkModuleUpdate` / `checkPluginUpdate` / `checkTemplateUpdate` 의 `update_available` 판정은 우회합니다 (사용자가 명시적으로 ZIP 을 제공한 것이 업데이트 의도의 확인으로 간주)

프로그래매틱 호출 시 `updateModule` / `updatePlugin` / `updateTemplate` 의 **마지막** 파라미터 `$zipPath` 로 절대 경로를 전달합니다.

### check-updates API 흐름

1. Service 레이어에서 훅 발행: `core.{type}.before_check_updates`
2. Manager의 `checkAll{Type}ForUpdates()` 호출
3. 각 확장별 `check{Type}Update($identifier)` 실행
4. DB에 `update_available`, `latest_version`, `update_source`, `github_changelog_url` 갱신 — GitHub 조회에 실패한 확장(`check_error`)은 갱신하지 않고(번들 대체 판정은 결과의 `details` 에만 싣는다) 결과의 `failures` 에 담는다
5. 훅 발행: `core.{type}.after_check_updates`

### GitHub 아카이브 다운로드 및 해석

GitHub 소스 업데이트 시 아카이브 URL 해석 → 다운로드 → 압축 해제 과정을 거칩니다:

**태그 릴리스와 서명 자산 (7.2.0~)**: 받을 판의 태그 릴리스에 `{identifier}-{version}.zip` 과 서명 파일 `{identifier}-{version}.sig.json`(7.2.1 이후 올리는 이름. 옛 이름 `{identifier}-{version}.zip.sig.json` 도 읽지만 7.2.0 업데이터가 그 짝에서 실패하므로 올리지 않는다)이 짝으로 있으면 그 자산을 받아 풀기 전에 검증합니다. 짝이 없으면 아래 태그 zipball 을 미서명으로 받는데, 미서명 정책이 허락하지 않으면 **받기 전에** 멈춥니다(관리자 화면은 409 경고 창, 명령은 확인 질문). 릴리스·태그가 없으면 `main`·`master` 브랜치로 물러서지 않고 실패합니다. 상세: [패키지 서명 — GitHub 설치는 태그 릴리스만](package-signing.md#github-설치는-태그-릴리스만)

**v접두사 자동 감지 및 태그 실재 검증** (`resolveGithubArchiveUrl`):

```text
1. "v{version}" 태그 실재 검증 — GET git/refs/tags/v{version} (200=존재, 404=부재)
2. 실패 시 "{version}" 태그 실재 검증 — GET git/refs/tags/{version}
3. 200 응답한 태그의 zipball URL 반환
4. 모두 404 → null 반환 (업데이트 소스 없음 — "force_update_no_source" 안내)
```

> **주의**: `zipball/{ref}` 엔드포인트는 태그 존재 여부와 무관하게 항상 302로 codeload 에 리다이렉트하기 때문에, 302 수신만으로는 태그 유효성을 판정할 수 없습니다. 반드시 `git/refs/tags/{tag}` 로 실재를 먼저 검증해야 합니다.

**아카이브 추출** (`SafeArchiveExtractor`, 7.1.3+):

| 항목 | 동작 |
| ---------- | ---------- |
| 추출 방식 | `ZipArchive` (PHP zip 확장) **필수** — 없으면 추출 실패. `unzip` 명령 폴백 없음(7.1.3 에서 제거) |
| 경로 정규화 | 항목 이름의 `\` 를 `/` 로 바꾼 뒤 판정 (Windows 에서 만든 zip 의 `dir\file.php` 항목 대응) |
| 거부 항목 | `..` 로 압축 밖을 가리키는 경로, 절대 경로, 드라이브 문자(`C:`), UNC 경로, 널 문자, 심볼릭 링크 — **하나라도 있으면 아무것도 풀지 않고 전체 거부** |
| 건너뛰는 항목 | `__MACOSX/` 와 그 아래 항목(macOS Finder 로 압축할 때 생기는 부산물)은 풀지 않음 (7.2.1+) |

**GitHub 아카이브 디렉토리 구조**: GitHub zipball은 `owner-repo-hash/` 형태의 루트 디렉토리를 포함합니다. `ZipInstallHelper::findAndValidateManifest()`가 1단계 하위 디렉토리까지 자동 검색하여 매니페스트 파일을 찾습니다. GitHub 소스로 받은 업데이트는 풀린 결과가 폴더 하나뿐이고 파일이 없을 때 그 폴더를 루트로 씁니다 — macOS 부산물 폴더나 이름순으로 앞선 다른 폴더를 루트로 잘못 고르지 않습니다 (7.2.1+).

---

## 3. 업데이트 실행 흐름

### 모듈/플러그인 업데이트 (10단계)

```
1. [가드] StuckUpdateRecovery::assertNotInProgress() — --force 면 멈춘 updating 을 먼저 정리 (→ 4. 멈춘 업데이트 정리)
   + [공간] GitHub·--zip 소스는 받은 ZIP 을 풀기·백업 전에 DiskSpaceGuard::assertForZip() (7.2.3)
     필요량 = 풀린 크기 + 지금 확장 폴더(백업 몫) + ZIP. 모자라면 아무것도 바꾸지 않고 실패
2. [백업] ExtensionBackupHelper::createBackup()
   + [진행 기록] ExtensionUpdateJournal::begin() — 시작 판·목표 판 기록 (끝나지 않은 앞선 기록이 있으면 이어받음)
3. [상태] status → Updating
4. [파일] 소스에서 활성 디렉토리로 복사 (복사 직전 진행 기록에 「파일을 건드림」 표시)
   - github: 다운로드 후 복사
   - bundled: ExtensionPendingHelper::copyToActive()
5. [마이그레이션] runMigrations()
6. [DB 트랜잭션] 버전/메타데이터 갱신
   - Roles, Permissions, Menus 동기화 (→ [13. 역할/권한/메뉴 동기화](#13-역할권한메뉴-동기화))
7. [레이아웃] 활성 상태였으면 레이아웃 갱신
   - registerModuleLayouts() + registerLayoutExtensions() + refreshModuleLayouts()
8. [오토로드] Composer autoload 갱신
9. [업그레이드] runUpgradeSteps($module, $fromVersion, $toVersion, …, $journal) — 스텝마다 끝나면 진행 기록에 적음
10. [마무리] 이전 상태 복원 + 백업 삭제(진행 기록도 삭제) + 캐시 무효화
```

**공간 부족 (7.2.3)**: 위 사전 검사의 실패와, 풀기·복사 중 쓰기·폴더 만들기 실패 가운데 공간 부족으로 판정된 것(`DiskSpaceGuard::isSpaceError()`, 폴더 만들기는 `DiskSpaceGuard::ensureDirectory()`)은 `common.errors.disk_space_insufficient` — 「공간이 부족합니다 — 필요 약 …, 여유 …. 정리할 수 있는 임시 파일: …. 먼저 확인: `<PHP> artisan storage:prune-leftovers --dry-run --days=0`」로 알린다. 다른 쓰기 실패는 `zip_write_failed`·`file_write_failed` 로 구분한다. `.env` `G7_UPDATE_DISK_BUDGET`(MB)이 있으면 디스크 여유 대신 「한도 − 사이트 사용량」을 여유로 본다. 같은 검사가 언어팩 설치·업데이트, vendor 번들 설치, 코어 업데이트에도 걸린다.

### 진행 기록 (ExtensionUpdateJournal)

> 파일: `app/Extension/Helpers/ExtensionUpdateJournal.php` · 저장: `ExtensionUpdateJournalRepositoryInterface`(파일 기반, `storage/app/extension_update_journal/{type}/{identifier}.json`)

업데이트는 DB 판을 새 판으로 적은 **뒤** 업그레이드 스텝을 돈다. 프로세스가 스텝 도중 죽으면(메모리 초과·시간 초과·강제 종료) catch 가 돌지 않으므로, 여러 판을 건너뛴 업데이트(예: 1.1.0 → 1.1.4)의 중간 판 스텝을 다시 돌 길이 없었다. 진행 기록이 이를 잇는다.

| 기록 칸 | 뜻 |
|---|---|
| `from_version` / `to_version` | 이 업데이트의 시작 판 / 목표 판. 끝나지 않은 앞선 기록을 이어받으면 시작 판은 둘 중 낮은 판 |
| `files_touched` | 활성 디렉토리 파일 교체를 시작했는지 |
| `completed_steps` | 끝낸 업그레이드 스텝 판 목록 |

- **이어 돌기**: 기록이 남아 있으면 다음 업데이트는 기록의 시작 판부터 스텝을 고르고, **끝낸 스텝은 건너뛴다** — 못 끝낸 스텝만 판 순서대로 한 번씩 돈다.
- **지우는 시점**: 백업을 지울 때(파일·DB 판·스텝이 되돌릴 수 없게 끝났을 때).
- **예외로 실패했을 때**: 파일을 백업으로 되돌렸고 끝낸 스텝이 없으면 지운다. 끝낸 스텝이 있으면 남긴다(다음 시도가 그 스텝을 건너뜀). 파일을 되돌리지 못했으면 남긴다.
- **되돌리지 않는 것**: 실패 처리는 파일만 백업으로 되돌린다. 이미 적용된 마이그레이션과 끝낸 스텝의 데이터 변경은 되돌리지 않는다 — 되돌리기보다 고친 판으로 다시 업데이트해 **앞으로 고친다**(코어와 같은 원칙, [core-update-system.md](../backend/core-update-system.md) 「되돌리지 않는 것 — 적용된 마이그레이션」).
- 기록을 읽거나 쓰지 못해도 업데이트는 막지 않는다 — 기록 없는 종전 동작으로 돌아가고 경고 로그를 남긴다.
- 템플릿도 기록을 남긴다(스텝은 없으므로 파일 교체와 판 기록까지가 판 전환이다).

### 템플릿 업데이트 (차이점)

- **마이그레이션**: 없음 (템플릿은 DB 스키마 미사용)
- **업그레이드 스텝**: 없음
- **판 기록 시점**: 이전 상태 복원 → 레이아웃 갱신(활성일 때, 확장 조각 재등록 포함) → DB 판·메타데이터 기록 → 백업 삭제(진행 기록 삭제) 순서다. 새 판은 레이아웃 갱신을 마친 **뒤**에 적는다 — 레이아웃 갱신 도중 프로세스가 죽어도(catch 가 돌지 않는다) DB 판이 옛 판으로 남아 「업데이트 확인」이 같은 업데이트를 다시 잡고, 다음 업데이트가 진행 기록을 이어받아 레이아웃을 다시 갱신한다. 판을 먼저 적으면 판은 새 판인데 레이아웃은 옛 판으로 남고, 상태도 이미 복원된 뒤라 멈춘 업데이트 정리 대상도 아니어서 드러나지 않는다
- **레이아웃 전략**: `layout_strategy` 파라미터로 충돌 처리 (→ [10. 레이아웃 충돌 전략](#10-레이아웃-충돌-전략-3종-공통))
- **Roles/Permissions/Menus**: 없음

### 에러 발생 시

```
1. ExtensionBackupHelper::restoreFromBackup() → 파일 원복
2. status → 이전 상태 복원
3. 에러 로깅 (upgrade 채널)
```

### 업데이트 진행 플래그 (`G7_UPDATE_IN_PROGRESS`)

코어 업데이트는 파일 교체 / manifest 교체 / `.env` `APP_VERSION` 갱신이 서로 다른 단계에 수행되어, 중간 시점에 부팅되는 spawn 프로세스에서 코어·확장 버전이 일시적으로 불일치합니다. 이 상태에서 `CoreServiceProvider::validateAndDeactivateIncompatibleExtensions` / `validateAndDeactivateIncompatibleTemplates` 가 실행되면 호환성 판정이 부정확해 활성 확장이 자동 비활성화되고, 이어서 `updateModule` 이 `previousStatus='inactive'` 를 캡처해 영구 비활성 상태로 복원되는 회귀가 발생합니다.

방지 규약:

1. `CoreUpdateCommand::handle()` 진입 즉시 `G7_UPDATE_IN_PROGRESS=1` 을 `$_ENV / $_SERVER / putenv` 3 경로에 기록.
2. 모든 spawn 호출(`proc_open`) 이 **`array_merge(getenv(), $_ENV, ['G7_UPDATE_IN_PROGRESS' => '1', ...])`** 패턴으로 `$env` 를 구성 → 플래그가 자식에 확실히 전파.
3. `CoreServiceProvider::validateAndDeactivate*` 는 진입 직후 `isCoreUpdateInProgress()` 체크 → 플래그 감지 시 즉시 `return`.
4. 업데이트 종료 → 부모 프로세스 종료 → env 소멸 → 다음 요청부터 정상 호환성 체크 복원.

#### proc_open `$env` 구성 주의 (CRITICAL)

`$_ENV` 만으로 spawn 자식에 전달하면 **플래그가 누락될 수 있습니다**.

원인: `$_ENV` 는 PHP `variables_order` ini 설정에 `E` 가 포함되어야 populate 됩니다 (기본 CLI `"EGPCS"`, 일부 호스팅 `"GPCS"` — E 없음). `E` 가 없는 환경에서는:

- `$_ENV['G7_UPDATE_IN_PROGRESS'] = '1'` 할당은 superglobal 에만 적용되고 프로세스 environ 에는 미반영
- `putenv('G7_UPDATE_IN_PROGRESS=1')` 는 프로세스 environ 에 기록되지만 `$_ENV` 와 별개
- `array_merge($_ENV, [...])` 결과는 플래그 누락 — 자식이 플래그 없이 boot → validateAndDeactivate 발동 → 확장 자동 비활성화

**올바른 패턴**:

```php
// getenv() (인자 없이 호출, PHP 7.1+) 은 프로세스 environ 테이블을 직접 반환 →
// putenv 로 설정된 값까지 확실히 포함. $_ENV 가 비어있어도 안전.
$env = array_merge(getenv(), $_ENV, [
    'G7_UPDATE_IN_PROGRESS' => '1',
    // 필요한 추가 env ...
]);
$process = proc_open($cmd, $descriptors, $pipes, $cwd, $env);
```

`isCoreUpdateInProgress()` 는 env 외에 `$argv[1]` 이 `core:update` / `core:execute-upgrade-steps` 인 경우도 true 판정 — env 전파 실패 극단 상황 방어용. 하지만 `php -r '...'` 로 기동되는 spawn (inline 스크립트) 은 argv 판정이 되지 않으므로 env 전파가 유일한 수단입니다.

argv 판정은 명령줄 SAPI(`cli`·`phpdbg`)에서만 유효합니다. 웹 요청의 `$_SERVER['argv']` 는 `register_argc_argv` 설정에 따라 쿼리스트링에서 채워지므로 신뢰하지 않으며, 웹 요청 안에서 업데이트 흐름을 시작하는 코드는 env 플래그를 프로세스 안에서 세워 판정을 받습니다.

#### 판정의 단일 출처와 이 플래그가 게이트하는 것

`CoreServiceProvider::isCoreUpdateInProgress()` 는 `App\Support\CoreUpdateContext::isInProgress()` 위임입니다. 같은 플래그가 서로 다른 계층에서 셋을 게이트하므로 판정이 갈라지면 그중 한 경로만 조용히 다르게 동작합니다.

| 게이트 대상 | 위치 | 플래그가 없으면 |
|-------------|------|-----------------|
| 확장·템플릿 자동 비활성화 스킵 | `CoreServiceProvider::validateAndDeactivate*` | 일시적 버전 불일치로 활성 확장이 꺼진다 |
| 코어 버전의 env `APP_VERSION` 우선 판독 | `CoreVersionChecker::getCoreVersion()` | 캐시된 config 의 fromVersion 으로 판정한다 (반대로, 트리 밖에서 env 를 우선하면 상주 프로세스가 옛 버전을 물고 확장을 끈다) |
| 패키지 매니페스트 자가 치유 | `bootstrap/app.php` | 이전 설치본의 `packages.php` 로 부팅하다 "Class ... not found" 로 죽는다 |

`bootstrap/app.php` 의 자가 치유 블록은 부팅 전이라 `App\` 클래스를 참조할 수 없어 같은 판정을 순수 PHP 로 복제합니다 — 조건을 바꾸면 양쪽을 함께 고쳐야 합니다.

### 동적 엔티티 보존 (Permission / Role / Menu)

모듈·플러그인이 런타임에 동적으로 생성한 Permission/Role/Menu 는 정적 정의(`getPermissions()`, `getRoles()`, `getAdminMenus()`)에 포함되지 않으므로, 업데이트 시 `cleanupStaleModuleEntries()` / `cleanupStalePluginEntries()` 가 stale 로 오판하지 않도록 모듈 측에서 아래 hook 을 override 해 현재 식별자 전체를 반환한다.

확장 측 override hook:

- `getDynamicPermissionIdentifiers()` — 런타임 생성 권한 식별자 (Module · Plugin)
- `getDynamicRoleIdentifiers()` — 런타임 생성 역할 식별자 (Module · Plugin)
- `getDynamicMenuSlugs()` — 런타임 생성 메뉴 slug (Module)

cleanup 로직은 정적 + 동적 식별자를 병합한 expected 목록을 기준으로 stale 판정한다. 상세 override 예시는 [module-basics.md "동적 권한/역할/메뉴 보존 규칙"](module-basics.md#동적-권한역할메뉴-보존-규칙) 참조.

### 언인스톨 시 권한/메뉴/역할 보존 정책

`uninstallModule() / uninstallPlugin()` 은 `$deleteData` 파라미터로 데이터 삭제 범위를 분기한다:

- `$deleteData=false` (기본): 권한·메뉴·역할 **보존** (재설치 시 사용자 역할 할당 복원 가능). 테이블/vendor/storage 도 보존.
- `$deleteData=true`: 권한·메뉴·역할 + 테이블 + vendor + storage 전수 삭제. 그 확장이 소유한 역할은 다른 확장이 붙인 권한(`roles: ['*']` 등)·메뉴·회원 연결이 남아 있어도 떼고 지운다(7.2.0).

동적 권한/역할/메뉴가 있는 모듈은 이 정책이 특히 중요하다. 사용자가 의도적으로 "데이터도 함께 삭제" 를 체크하지 않는 한 동적 엔티티는 유지된다.

---

## 4. ExtensionStatusGuard

> 파일: `app/Extension/Helpers/ExtensionStatusGuard.php`

### 시그니처

```php
public static function assertNotInProgress(ExtensionStatus $status, string $identifier): void
```

### 차단 매트릭스

| 현재 상태 | 설치 | 삭제 | 활성화 | 비활성화 | 업데이트 |
|----------|------|------|--------|---------|---------|
| Active | - | O | - | O | O |
| Inactive | - | O | O | - | O |
| **Installing** | **차단** | **차단** | **차단** | **차단** | **차단** |
| **Uninstalling** | **차단** | **차단** | **차단** | **차단** | **차단** |
| **Updating** | **차단** | **차단** | **차단** | **차단** | **차단** |
| Uninstalled | O | - | - | - | - |

- `Installing`, `Uninstalling`, `Updating` 상태에서는 모든 작업이 `\RuntimeException`으로 차단됩니다.
- 예외: 도중에 멈춘 `Updating`(아래 「멈춘 업데이트 정리」)은 활성화와 `--force` 업데이트가 정리한 뒤 진행합니다.

### 멈춘 업데이트 정리 (StuckUpdateRecovery)

> 파일: `app/Extension/Helpers/StuckUpdateRecovery.php`

업데이트 프로세스가 죽으면 행이 `Updating` 으로 남고 위 가드가 시간 조건 없이 막아 빠져나올 수 없었다. 진입점은 상태 가드 앞에서 `StuckUpdateRecovery` 를 거친다.

| 항목 | 규칙 |
|---|---|
| 고착 판정 | `Updating` 이고 마지막 갱신이 작업 잠금 유지 시간(`ExtensionOperationLock::LOCK_SECONDS`, 10분)보다 오래됐으며, 작업 잠금이 비어 있다(그 업데이트를 하는 프로세스가 없다). 진행 중인 업데이트는 단계마다 잠금을 늘리고 행 `updated_at` 을 갱신하므로(하트비트) 10분 넘게 걸려도 고착이 아니다. 잠금 저장소가 오류를 내 비었는지 알 수 없으면 고착으로 보지 않는다(정리하지 않는다) |
| 정리하는 진입점 | 활성화(`{type}:activate`·관리자 활성화) — 정리 뒤 그대로 활성화한다. `--force` 업데이트 — 정리 뒤 업데이트를 이어 한다 |
| 정리하지 않는 경우 | `--force` 없는 업데이트는 업데이트 확인(「업데이트 없음」)보다 먼저 멈춘 상태를 안내하고 실패로 끝낸다. 10분이 지나지 않았거나 잠금이 잡혀 있으면 종전처럼 「진행 중」으로 거절한다. 자동으로 풀지 않는다 |
| 정리 결과 | 직전 상태를 따로 남기지 않으므로 `Inactive` 로 되돌린다. 업데이트 명령은 다시 켜는 명령(`php artisan {type}:activate {identifier}`)을 함께 안내한다 |
| 끝나지 않은 판 전환 | 진행 기록이 남아 있고 파일을 건드렸거나 끝낸 스텝이 있으면, DB 판을 기록의 시작 판으로 되돌리고 「업데이트 있음」(`latest_version`·`update_available`)으로 표시한다. 파일은 옛 판으로 되돌리지 않는다. 다음 업데이트(`--force` 없이도)가 못 끝낸 스텝만 이어 돈다 — 활성화 명령과 실패한 업데이트는 업데이트를 다시 실행하라고 안내한다 |
| 아무 일도 없던 경우 | 파일을 건드리기 전에 멈췄고 끝낸 스텝도 없으면 진행 기록을 지우고 상태만 되돌린다 |

관리자 확장 목록 응답의 `stuck_update` 칸이 이 판정(10분 경과·진행 프로세스 없음)을 싣는다. 잠금 저장소 장애 중에는 `false` 다(목록은 정상 응답).

### 작업 잠금 (ExtensionOperationLock)

> 파일: `app/Extension/Helpers/ExtensionOperationLock.php`

같은 대상의 작업을 한 번에 하나만 수행하게 하는 원자적 잠금이다. Manager 진입점 첫 줄(직전 훅보다 앞)에서 잡으므로 CLI·관리자 화면·일괄 업데이트가 같은 잠금을 공유한다.

| 항목 | 규칙 |
|---|---|
| 대상 동작 | 모듈·플러그인·템플릿의 설치·활성화·비활성화·제거·업데이트, ZIP·GitHub 설치(`_pending` 이동부터 설치까지), 언어팩의 설치·업데이트·활성화·비활성화·제거, `core:update` |
| 키 | `extension-update:{type}:{identifier}` (`type` = `module`·`plugin`·`template`·`language_pack`), 코어는 `core-update` |
| 겹침 | 다른 프로세스가 같은 키를 잡고 있으면 409 — 응답 `errors.operation_in_progress: true`, 업데이트는 「업데이트가 이미 진행 중」, 그 밖의 작업은 「다른 작업이 진행 중」 문구. 명령줄은 같은 문구로 실패 종료 |
| 잠금 저장소 오류 | 작업을 시작하지 않는다 — 503, 응답 `errors.operation_lock_unavailable: true` 와 번역 문구만 싣고 원본 오류(경로 포함)는 `Log::error` 에만 남긴다. 7.1.4 까지는 잠금 없이 진행했다 |
| 재진입 | 같은 프로세스가 이미 잡은 키를 다시 잡으면 합류한다(Service 바깥 잠금 → 안쪽 Manager, 언어팩 업데이트 → 설치). 가장 바깥 핸들이 풀릴 때 실제로 풀린다 |
| 유지·연장 | 기본 600초(코어 1800초). 업데이트 진행 콜백이 30초 간격으로 잠금을 늘리고, 업그레이드 스텝 경계·캐시 비우기 직후에는 바로 늘린다. 잠금을 잃었으면(만료·캐시 비우기) 같은 소유자로 다시 잡고, 그래도 못 잡으면 오류 로그만 남기고 계속한다 |
| 일괄 업데이트 | 번들 일괄 업데이트는 잠금 저장소 오류를 만나면 첫 항목에서 멈추고 「남은 N건 건너뜀」을 한 번 알린 뒤 실패로 끝난다. 진행 중(409) 항목은 실패 1건으로 세고 다음 항목으로 간다 |
| `cache:clear` | file 캐시는 잠금을 `storage/framework/cache/locks` 에 따로 두어 캐시를 비워도 잡힌 잠금이 남는다. redis·memcached 는 `flush` 가 잠금까지 지우므로 다음 연장 때 다시 잡는다(그 사이 최대 30초는 배제가 약해진다) |
| 다중 서버 | 서버 사이 배제는 공유 캐시 스토어(redis·memcached·database)에서만 성립한다. file 스토어는 서버마다 따로다 |
| 치명 종료 (7.2.2+) | 메모리 고갈·실행 시간 초과는 소멸자도 `finally` 도 돌지 않는다. 잡은 잠금을 `FatalSafeLockRegistry` 에 등록해 두면 종료 함수가 **소유자가 일치할 때만** 푼다(그새 다른 요청이 잡은 잠금은 건드리지 않는다). 정상 종료·정상 해제에서는 아무것도 하지 않는다 |
| 강제 종료 (7.2.2+) | OS 가 프로세스를 신호로 죽이면 종료 함수도 돌지 않는다. 잠글 때 하트비트 파일 `storage/app/operation-locks/{sha1}.json`(소유자·PID·호스트·작업)을 남기고, 거절당한 다음 요청이 **같은 호스트에서 그 PID 가 사라졌으면** 바로 회수한다. PID 가 살아 있거나 확인할 수 없으면(다른 호스트·`getmypid`/`gethostname` 차단·프로세스 조회 불가) 회수하지 않고 유지 시간 만료를 기다린다 — 설치·켜기도 하트비트 없이 수 분씩 걸려(실측 최장 1,298초) 시간만으로 빼앗으면 살아 있는 작업과 겹친다. 하트비트는 파일이라 `cache:clear` 뒤에도 남는다 |
| 캐시 굽기 합치기 (7.2.2+) | 코어 업데이트가 아닌 잠금이 잡혀 있는 동안의 라우트·config 굽기 요청은 잠금을 풀기 직전 한 번으로 합친다([extension-assets.md](../rules/extension-assets.md)) |

#### 유지 시간이 긴 잠금의 공용 규약 (7.2.2+)

`Cache::lock()` 으로 유지 시간이 긴(300초 이상) 잠금을 잡는 코드는 잡은 직후 `FatalSafeLockRegistry::trackLock($lock, $key)` 로 등록하고, 정상 해제(`finally`) 뒤 `FatalSafeLockRegistry::untrack($key)` 로 지운다. 등록하지 않으면 메모리 고갈 한 번에 그 잠금이 유지 시간 내내 남아 같은 작업이 모두 거절된다. 짧은(60초 이하) 잠금은 저절로 곧 풀리므로 대상이 아니다.

잠금 객체를 손에 쥘 수 없는 잠금(큐 작업의 `ShouldBeUnique` 잠금처럼 프레임워크가 잡아 소유 토큰을 내주지 않는 것)은 `FatalSafeLockRegistry::trackUnowned($key)` 로 등록한다. 치명 종료 때 소유자 확인 없이 그 키를 풀므로, **그 잠금을 지금 이 프로세스가 쥐고 있다는 것이 확실한 자리에서만** 쓴다 — 코어는 요청 안에서 바로 실행된(sync) 사이트맵 생성 작업에만 쓰고, 큐 워커가 실행한 작업에는 쓰지 않는다(워커 재시도와 겹친다). 같은 키가 이미 소유자와 함께 등록돼 있으면 덮어쓰지 않는다.

```php
$lock = Cache::lock($key, 3600);
if (! $lock->get()) {
    return;
}
FatalSafeLockRegistry::trackLock($lock, $key);

try {
    // 작업
} finally {
    $lock->release();
    FatalSafeLockRegistry::untrack($key);
}
```

코어 적용처: 확장 작업 잠금, 휴면 계정·비밀번호 만료·개인정보 보유기간·개인정보 직권 실행·방문자 통계 일 집계·사이트맵 생성·확장 정적 자산 발행, 스케줄 중복 방지 잠금. 번들 플러그인의 같은 모양 잠금(환율 갱신 등 900초)은 후속으로 옮긴다.

알려진 한계: 종료 함수는 Laravel 오류 처리기보다 늦게 등록된다. 치명 오류를 화면에 그리는 단계에서 메모리가 다시 바닥나면 이 함수까지 가지 못하고, php-fpm 에서는 워커 PID 가 살아 있어 강제 종료 회수도 일어나지 않으므로 유지 시간 만료로 돌아간다.

관리자 화면의 켜기/끄기·템플릿 활성화는 409 를 「의존 확장 있음(강제 창)」·「같은 자리에 다른 언어팩(칸 충돌 창)」으로 써 왔으므로, `errors.operation_in_progress` 가 있으면 창을 열지 않고 안내 토스트를 띄운다(관리자 템플릿 sirsoft-admin_basic 1.1.5).

---

## 5. ExtensionBackupHelper

> 파일: `app/Extension/Helpers/ExtensionBackupHelper.php`

### 메서드

```php
// 백업 생성 → storage/app/extension_backups/{type}/{identifier}_{timestamp}/
public static function createBackup(string $type, string $identifier): string

// 백업에서 복원 (copyToActive의 원자적 교체 사용)
public static function restoreFromBackup(string $type, string $identifier, string $backupPath): void

// 백업 삭제 (경로 미존재 시 무시)
public static function deleteBackup(string $backupPath): void
```

- `$type`: `'modules'`, `'plugins'`, `'templates'`
- 타임스탬프 형식: `Ymd_His` (예: `20260224_143052`)
- 파일 작업: `Illuminate\Support\Facades\File` 사용

---

## 6. ExtensionPendingHelper

> 파일: `app/Extension/Helpers/ExtensionPendingHelper.php`

### 메서드 (8개)

```php
// _pending 확장 목록 로드
public static function loadPendingExtensions(string $basePath, string $manifestName): array

// _bundled 확장 목록 로드
public static function loadBundledExtensions(string $basePath, string $manifestName): array

// _pending/_bundled → 활성 디렉토리로 원자적 교체 (rename→rename→delete 패턴)
public static function copyToActive(string $sourcePath, string $targetPath): void

// 확장 디렉토리 삭제 (경로 미존재 시 무시)
public static function deleteExtensionDirectory(string $basePath, string $identifier): void

// _pending 디렉토리에 존재 여부
public static function isPending(string $basePath, string $identifier): bool

// _bundled 디렉토리에 존재 여부
public static function isBundled(string $basePath, string $identifier): bool

// _pending 경로 반환
public static function getPendingPath(string $basePath, string $identifier): string

// _bundled 경로 반환
public static function getBundledPath(string $basePath, string $identifier): string
```

- `$basePath`: `base_path('modules')`, `base_path('plugins')`, `base_path('templates')`
- `$manifestName`: `'module.json'`, `'plugin.json'`, `'template.json'`

### copyToActive 원자적 교체 패턴

`copyToActive()`는 기존 대상 디렉토리가 있을 때 **rename→rename→delete** 패턴으로 원자적 교체를 수행합니다.
임시 디렉토리(`_updating_*`, `_old_*`)는 **`_pending/` 하위**에 생성되므로, 잔존 시에도 오토로드에 포함되지 않습니다:

```text
1. source → _pending/{id}_updating_{uid} (File::copyDirectory)  # _pending/ 하위 임시 경로에 복사
2. target → _pending/{id}_old_{uid}      (File::moveDirectory)  # 기존을 _pending/ 하위 _old로 rename
3. _pending/{id}_updating_{uid} → target (File::moveDirectory)  # 임시를 활성으로 rename
4. _pending/{id}_old_{uid} 삭제          (File::deleteDirectory) # 이전 버전 삭제 (실패해도 무해)
```

| 실패 시점 | 결과 |
| --------- | ---- |
| 1단계 실패 (복사) | 기존 디렉토리 **온전히 보존**, `_pending/` 내 임시 디렉토리 정리 후 예외 |
| 2단계 실패 (rename) | **파일 단위 제자리 동기화로 폴백** — 새 버전 파일을 활성 디렉토리에 직접 덮어쓰고, 새 버전에 없는 잔존 파일 제거 |
| 3단계 실패 (rename) | **파일 단위 복사로 폴백** — 스테이징 내용을 활성 경로에 파일별 복사. 복사까지 실패하면 _old 를 원래 위치로 **롤백**, 예외 |

> **Windows 참고**: `deleteDirectory` 직후 같은 이름으로 `rename`이 실패하는 타이밍 이슈가 있어, delete→copy 대신 rename→rename→delete 패턴을 사용합니다.
> **오토로드 안전성**: 임시 디렉토리가 `_pending/` 하위에 생성되므로, IDE 잠금 등으로 잔존하더라도 `str_starts_with($name, '_')` 필터에 의해 오토로드에서 자동 제외됩니다.

#### Windows 파일 잠금 폴백 (rename 차단 시)

Windows 에서 디렉토리 rename 은 하위 트리에 열린 핸들(파일 워처의 디렉토리 핸들, 편집기·개발 도구가 열어 둔 파일 등)이 하나라도 있으면 실패한다. 잠금 프로세스의 식별·종료는 신뢰할 수 없고(디렉토리 핸들은 Restart Manager API 로 감지되지 않는다) 사용자의 도구를 예고 없이 종료시키는 부작용이 있으므로, **rename 이 차단되면 프로세스를 종료하는 대신 파일 단위 연산으로 폴백**한다:

- 파일 생성·덮어쓰기·읽기는 디렉토리 핸들 잠금의 영향을 받지 않는다 (Windows 의 일반적인 파일 열기 모드는 읽기/쓰기 공유를 허용).
- 덮어쓰기가 막힌 개별 파일은 삭제 후 재생성 → 옆으로 치우기(rename) 순으로 단계적 재시도한다.
- 새 버전 파일을 심지 못하면 예외로 전파해 호출자(매니저)가 백업 복원으로 수습하고, 잔존 파일 삭제 실패는 로그만 남기고 진행한다 (업데이트 전체 실패보다 잔존이 낫다).
- 폴백 경로는 원자적이지 않다 — 파일별로 순차 교체되므로 교체 도중의 요청은 신·구 파일이 섞인 상태를 볼 수 있다. 프로덕션(Linux)에서는 rename 이 차단되지 않아 항상 원자적 fast path 를 탄다.
- 잠금으로 삭제하지 못한 `_updating_*`/`_old_*` 임시 디렉토리는 다음 교체 시작 시 자동으로 재정리된다.

이 메서드는 다음 위치에서 공통으로 사용됩니다:

- `ExtensionBackupHelper::restoreFromBackup()` — 백업 복원
- `ModuleManager::downloadModuleUpdate()` — GitHub 다운로드 교체
- `PluginManager::downloadPluginUpdate()` — 동일
- `TemplateManager::downloadTemplateUpdate()` — 동일

---

## 7. UpgradeStepInterface + UpgradeContext

### UpgradeStepInterface

> 파일: `app/Contracts/Extension/UpgradeStepInterface.php`

```php
interface UpgradeStepInterface
{
    public function run(UpgradeContext $context): void;
}
```

### UpgradeContext

> 파일: `app/Extension/UpgradeContext.php`

```php
// readonly 속성
public readonly LoggerInterface $logger;    // upgrade 로그 채널
public readonly string $fromVersion;        // 업그레이드 시작 버전
public readonly string $toVersion;          // 업그레이드 목표 버전
public readonly string $currentStep;        // 현재 실행 중인 스텝 버전

// 메서드
public function table(string $table): string                // DB 프리픽스 적용 (raw SQL용)
public function withCurrentStep(string $stepVersion): self  // 불변 복제
```

> **raw SQL에서 테이블명 사용 시 `$context->table()` 필수**
> - `Schema::hasColumn('users', ...)`, `DB::table('users')` → 프리픽스 자동 적용 (불필요)
> - `DB::selectOne("SHOW COLUMNS FROM ...")` 등 raw SQL → **`$context->table('users')` 필수**

### 업그레이드 스텝 작성 예시

```php
// modules/vendor-module/upgrades/Upgrade_1_1_0.php
namespace Modules\Vendor\Module\Upgrades;

use App\Contracts\Extension\UpgradeStepInterface;
use App\Extension\UpgradeContext;

class Upgrade_1_1_0 implements UpgradeStepInterface
{
    public function run(UpgradeContext $context): void
    {
        $context->logger->info("Upgrading from {$context->fromVersion} to {$context->toVersion}");

        // 데이터 마이그레이션 등 버전 특화 작업
    }
}
```

### 정적 메뉴/권한 제거 시 cleanup 사용 예시

확장이 새 버전에서 기존 정적 메뉴/권한을 제거해야 하는 경우, UpgradeStep에서 cleanup helper를 명시적으로 호출합니다.

> **주의**: `cleanupStaleMenus()`/`cleanupStalePermissions()`는 정적 정의 기반으로만 판단하므로, 확장이 런타임에 동적으로 생성한 메뉴/권한도 삭제됩니다. 동적 메뉴/권한이 있는 확장에서는 삭제 대상을 직접 특정하는 것이 안전합니다.

```php
// upgrades/Upgrade_2_0_0.php — 정적 메뉴 정리 예시
use App\Extension\Helpers\ExtensionMenuSyncHelper;
use App\Enums\ExtensionOwnerType;

class Upgrade_2_0_0 implements UpgradeStepInterface
{
    public function run(UpgradeContext $context): void
    {
        $menuHelper = app(ExtensionMenuSyncHelper::class);
        $menuHelper->cleanupStaleMenus(
            ExtensionOwnerType::Module,
            'vendor-module',
            ['menu-slug-1', 'menu-slug-2'], // 유지할 slug 목록
        );
    }
}
```

### 멱등성 방어 로직 (필수)

업그레이드 스텝은 재실행될 수 있다 (롤백 후 재시도, `--force` 등). 모든 DB 조작은 이미 완료된 상태에서 재실행해도 안전해야 한다.

진행 기록([3. 업데이트 실행 흐름](#진행-기록-extensionupdatejournal))은 **끝낸** 스텝만 건너뛴다. 스텝 도중에 프로세스가 죽거나 예외로 실패한 스텝은 끝냈다고 적히지 않으므로 다음 업데이트에서 처음부터 다시 돈다 — 그래서 멱등성 규정은 그대로 필요하다.

| 조작 유형 | 방어 패턴 |
|----------|----------|
| 레코드 삽입 | `firstOrCreate` 또는 `updateOrCreate` |
| 대량 데이터 이관 | 이관 완료 마커 확인 후 스킵 |
| 식별자 rename (unique 컬럼) | 신규 존재 여부 확인 후 분기 |
| 코드/상태값 변환 | WHERE 조건이 이미 변환된 건을 자동 제외 |

> 상세: [core-update-system.md](../backend/core-update-system.md) "멱등성 방어 로직" 참조

### 자동 발견 규칙

- 디렉토리: `{extensionPath}/upgrades/`
- 파일 패턴: `Upgrade_X_Y_Z.php` (언더스코어 → 점으로 변환: `1_1_0` → `1.1.0`)
- 실행 순서: `fromVersion < stepVersion <= toVersion` 범위의 스텝만 자연 정렬 순 실행 — 끝나지 않은 진행 기록이 있으면 `fromVersion` 은 기록의 시작 판이고, 기록에 끝냈다고 적힌 스텝은 빠진다

---

## 8. 번들 디렉토리 개발 워크플로우

### 핵심 원칙

```text
필수: 확장(모듈/플러그인/템플릿) 수정/개발은 _bundled 디렉토리에서만 작업
필수: _bundled 작업 완료 후 반영/검증은 업데이트 프로세스(update 커맨드) 사용
이유: 활성 디렉토리 직접 수정 시 _bundled와 불일치 → 업데이트 시 변경 유실
이유: 업데이트 프로세스를 통해야 마이그레이션, 권한/메뉴 동기화, 레이아웃 갱신 등이 정상 수행됨
```

### 개발 워크플로우 (필수 절차)

```text
┌─────────────────────────────────────────────────────────────────┐
│  1. _bundled 디렉토리에서 코드 수정/개발                         │
│     예: modules/_bundled/sirsoft-ecommerce/src/Services/...     │
│                                                                   │
│  2. manifest 버전 올리기 (module.json / plugin.json / template.json) │
│     예: "version": "1.0.0" → "1.1.0"                           │
│                                                                   │
│  3. 업그레이드 스텝 작성 (조건부 - DB/설정 변경 시)                │
│     예: upgrades/Upgrade_1_1_0.php                              │
│                                                                   │
│  4. 업데이트 커맨드로 활성 디렉토리에 반영                        │
│     php artisan module:update sirsoft-ecommerce                 │
│     php artisan plugin:update sirsoft-payment                   │
│     php artisan template:update sirsoft-admin_basic              │
│                                                                   │
│  5. 업데이트 결과 검증 (테스트 실행)                              │
│     php artisan test --filter=관련테스트                         │
│     npm run test:run -- 관련테스트 (Windows: PowerShell 래퍼)    │
└─────────────────────────────────────────────────────────────────┘
```

### 왜 활성 디렉토리 직접 수정이 금지되는가?

| 문제 | 설명 |
|------|------|
| **변경 유실** | 다음 업데이트 시 _bundled 소스로 덮어쓰기되어 활성 디렉토리의 직접 수정 사항이 사라짐 |
| **동기화 누락** | 권한/역할/메뉴 동기화, 레이아웃 갱신, 마이그레이션 실행 등 업데이트 프로세스의 후처리가 수행되지 않음 |
| **Git 추적 불가** | 활성 디렉토리는 .gitignore 대상이므로 변경 사항이 Git에 기록되지 않음 |
| **환경 불일치** | _bundled(Git 추적)와 활성 디렉토리(Git 미추적)가 불일치하여 다른 환경에서 재현 불가 |
| **업데이트 감지 불가** | 활성 디렉토리만 수정하고 _bundled를 미갱신하면 check-updates에서 변경을 감지하지 못함 |

### 확장 타입별 업데이트 커맨드

| 확장 타입 | 업데이트 확인 | 업데이트 실행 | 강제 재설치 |
| -------- | ----------- | ----------- | ---------- |
| 모듈 | `php artisan module:check-updates sirsoft-ecommerce` | `php artisan module:update sirsoft-ecommerce` | `php artisan module:update sirsoft-ecommerce --force` |
| 플러그인 | `php artisan plugin:check-updates sirsoft-payment` | `php artisan plugin:update sirsoft-payment` | `php artisan plugin:update sirsoft-payment --force` |
| 템플릿 | `php artisan template:check-updates sirsoft-admin_basic` | `php artisan template:update sirsoft-admin_basic` | `php artisan template:update sirsoft-admin_basic --force` |

### 같은 판인데 파일만 다를 때 — `extension:reset-files-from-bundled` (7.2.0)

판 번호를 올리지 않은 번들 변경이나 DB 를 함께 쓰는 두 번째 서버에서는 활성 폴더가 옛 파일에 머문다. 이때 `--force` 업데이트는
같은 판 업그레이드 스텝 재실행·코어 호환 검사 생략까지 함께 켜므로, 파일만 맞추려면 다음 명령을 쓴다. 방향은 늘 번들 폴더 →
활성 폴더이며(운영자 `custom/` 은 보존) 활성 폴더를 직접 고친 내용은 사라진다. 확인 질문이 없으므로 사람이 읽는 출력은 바꾸기 전에
방향과 교체 대상 수를 먼저 알린다(`--json` 출력에는 섞지 않는다). 예전 이름 `extension:sync-files` 도 같은 동작으로 남아 있다
(명령 목록에서 숨김, 사람이 읽는 출력에 새 이름 안내).

```bash
php artisan extension:reset-files-from-bundled [identifier] [--type=module|plugin|template|language-pack] [--migrate] [--dry-run] [--json]
```

| 항목 | 동작 |
| --- | --- |
| 대상 | 설치된 확장(모듈·플러그인·템플릿·언어팩) 중 DB 판 = 번들 판이고 내용 해시가 다른 것. 해시는 상대경로 정렬 + 파일 sha256 합성이며 `vendor/`·`node_modules/`·`.git`·`custom/` 은 빼고 `dist/` 는 넣는다 |
| 언어팩 | `lang-packs/_bundled/<id>` → `lang-packs/<id>`. 판 번호·DB 상태는 그대로이고, 교체 뒤 opcache·번역 레지스트리·번역기를 비우고 `ext.cache_version` 을 올려 화면 언어 파일을 새로 받게 한다. 판이 다르면 `language-pack:update` 를 안내한다 |
| 레이아웃 병합 기준 | 모듈·플러그인·템플릿은 교체 직전 활성 폴더(이전 판)의 레이아웃·조각을 컴파일해, 병합 기준(`original_content`)이 비어 있고 원본 해시가 맞는 행에만 기준을 채운다 — 이어지는 keep 레이아웃 갱신이 운영자 수정본에 새 판을 병합할 수 있게(DB 를 함께 쓰는 서버에서는 다른 서버의 업데이트 백업이 이 서버 표의 기준을 채우지 않는다). 실패해도 파일 교체는 계속한다 |
| 설정 병합 (코어 7.2.2~) | 모듈·플러그인·템플릿은 교체 뒤 새 판 기본값을 저장된 설정에 3자 병합한다(업데이트와 같은 규칙 — [module-settings.md](module-settings.md) §10.1). 기준은 기준 사본, 없으면 교체 직전 활성 폴더의 선언이다. 결과는 행마다 `settings_sync`(JSON)·요약 한 줄(표)로 남는다. 검수 서버에서 돌리면 병합하지 않고 `deferred_to_live` 를 남긴다. 실패해도 파일 교체는 끝난 그대로다 |
| 판이 다름 | 대상이 아니다 — 업데이트 명령을 안내하고, 확장을 지정했으면 종료 코드 1 |
| 순서 | 작업 잠금 → 교체 전 설정 선언 보관 → `ExtensionPendingHelper::copyToActive()` 원자 교체(`custom/` 보존) → 오토로드·훅·config 캐시 → 라우트 캐시 → opcache → `ext.cache_version` 증가 → 설정 병합 |
| `--migrate` | 그 확장의 미실행 마이그레이션만 실행 |
| 건드리지 않는 것 | 판 번호·업그레이드 스텝·레이아웃 본문(본문·원본 해시·잠금 판은 그대로 — 비어 있는 병합 기준만 위 규칙으로 채운다). 설정은 위 「설정 병합」 규칙으로만 바뀐다 |
| 종료 코드 | 교체 실패·잠금 경합·지정 확장이 대상 아님이면 1, 알 수 없는 `--type` 이면 2 |

DB·캐시를 함께 쓰는 검수 서버가 먼저 업데이트한 판을 운영 서버에서 마무리할 때는 이 명령을 단독으로 부르지 말고
`php artisan stage:apply-to-live` 를 쓴다 — 파일 맞추기 → 레이아웃 갱신(keep) → 미뤄 둔 정리 실행을 차례로 하고 실패한 단계에서 멈춘다.
순서와 옵션은 [runtime-role.md](../backend/runtime-role.md) 「운영 서버 배포 순서」.

### 설치 상태를 스크립트로 읽을 때 — `extension:list` (7.2.0)

스크립트가 「이 확장이 설치·활성인가, 판은 몇인가」를 알려고 `*:install`·`*:activate` 를 먼저 쳐 보고 종료 코드로 상태를 추측하지 않도록, 읽기 전용 조회 명령을 둔다. `*:check-updates` 는 조회처럼 보이지만 DB 를 갱신하므로 상태 확인에 쓰지 않는다.

```bash
php artisan extension:list [--type=all|module|plugin|template|language-pack] [--json]
```

| 항목 | 동작 |
| --- | --- |
| 쓰기 | 없음 — DB·캐시·파일을 바꾸지 않고 GitHub 도 조회하지 않는다 |
| 대상 | 설치된 확장(DB 행) + 번들(`_bundled`)에만 있고 설치되지 않은 확장(`status: not_installed`). 종류 → 식별자 순 |
| `--json` 없음 | 같은 내용을 표로 출력 |
| 종료 코드 | 0 성공 · 1 설치 전(확장 테이블 없음, `--json` 이면 `{"schema":1,"error":"not_installed",…}`) · 2 알 수 없는 `--type` |

`--json` 형식(`schema: 1` 고정 — 키를 바꾸거나 빼면 `schema` 를 올린다):

| 키 | 뜻 |
| --- | --- |
| `schema` | 형식 번호 (지금 1) |
| `core_version` | 실행 중인 코어 판 (`config('app.version')`) |
| `core_version_on_disk` | 디스크 `config/app.php` 의 기본값 — 실행 중인 값과 다르면 `.env` 의 `APP_VERSION`·config 캐시가 옛 판이다 |
| `items[].identifier` · `type` | 식별자 · `module`·`plugin`·`template`·`language-pack` |
| `items[].template_type` | 템플릿이면 `admin`·`user`, 그 밖은 `null` |
| `items[].status` | DB 상태(`active`·`inactive`·`updating`·`installing`·`uninstalling`·`uninstalled`, 언어팩은 `installed`·`active` 등), 설치되지 않은 번들은 `not_installed` |
| `items[].version` | DB 판 (설치 전이면 `null`) |
| `items[].active_dir_version` | 활성 폴더 매니페스트 판 (폴더가 없으면 `null`) — DB 판과 다르면 파일만 바뀐 상태다 |
| `items[].bundled_version` | `_bundled` 매니페스트 판 (없으면 `null`) |
| `items[].update_available` | DB 에 저장된 값 그대로(다시 확인하지 않음). 언어팩은 저장된 `latest_version` 이 설치 판보다 높은지. 설치 전이면 `null` |
| `items[].vendor_mode` | 모듈·플러그인의 Vendor 설치 모드, 그 밖은 `null` |
| `items[].layout_modified_count` | 템플릿만 — 운영자가 고친 레이아웃 수, 그 밖은 `null` |

```json
{"schema":1,"core_version":"7.2.0","core_version_on_disk":"7.2.0","items":[
  {"identifier":"sirsoft-board","type":"module","template_type":null,"status":"active","version":"1.3.0","active_dir_version":"1.3.0","bundled_version":"1.3.0","update_available":false,"vendor_mode":"auto","layout_modified_count":null},
  {"identifier":"sirsoft-admin_basic","type":"template","template_type":"admin","status":"active","version":"1.2.0","active_dir_version":"1.2.0","bundled_version":"1.2.0","update_available":false,"vendor_mode":null,"layout_modified_count":0}
]}
```

### 예외: 초기 개발 (아직 _bundled에 미등록)

신규 확장을 처음 개발할 때는 활성 디렉토리에서 직접 작업할 수 있습니다. 단, **최초 개발 완료 후 _bundled에 반영하는 시점부터** 이 규칙이 적용됩니다.

```text
허용: 신규 확장 초기 개발 시 활성 디렉토리에서 직접 작업
전환점: _bundled에 최초 반영한 이후부터는 반드시 _bundled에서만 작업
전환 후: 활성 디렉토리 직접 수정 금지 → 업데이트 프로세스만 사용
```

### 파일만 교체했을 때 (업데이트 명령 없이)

배포 도구·FTP 로 활성 디렉토리의 파일만 바꿨거나 `_bundled` 를 고친 뒤 업데이트 명령을 거치지 않으면 생명주기 후처리가 돌지 않는다. 캐시별로 자동 감지 여부가 다르다.

| 대상 | 자동 감지 | 실행할 명령 |
| ---------- | ---------- | ---------- |
| 훅 캐시 (`bootstrap/cache/hooks.php`) | O (7.1.3+) — 활성 확장의 매니페스트·진입 파일(`module.php`/`plugin.php`)·`composer.json` 수정 시각 지문이 다르면 스캔으로 동작하고 다시 만든다 | 필요 시 `php artisan hooks:cache` |
| 확장 오토로드 캐시 (`bootstrap/cache/autoload-extensions.php`) | O (7.1.3+) — 같은 지문으로 감지해 다시 만들고, 사라진 파일의 classmap 항목은 등록하지 않는다 | `php artisan extension:update-autoload` (**명시 실행 권장**) |
| 레이아웃 (DB) | X | `php artisan module:refresh-layout {id}` · `plugin:refresh-layout {id}` · `template:refresh-layout {id}` |
| config 캐시 | X | `php artisan config:clear` |
| 라우트 캐시 | X | `php artisan route:clear` (라우트를 캐시해 운영하면 이어서 `php artisan route:cache`) |
| 정적 게시 리소스 | X | `php artisan ext-static:publish` |
| 애플리케이션 캐시 (설정·목록 등) | X | `php artisan cache:clear` |

- 지문은 위 세 파일의 수정 시각만 본다. 이 세 파일을 건드리지 않은 변경(예: `src/` 아래 클래스 파일만 추가)은 감지하지 못하므로 `extension:update-autoload` 를 직접 실행한다.
- 훅 캐시는 확장 활성화·비활성화 때도 다시 만든다(7.1.3+).
- 마이그레이션·권한/메뉴 동기화·업그레이드 스텝은 위 명령으로 대신할 수 없다 — 버전을 올리고 `{type}:update` 로 반영하는 것이 원칙이다.

---

## 9. 개발자 버전 업데이트 가이드

### 코드 변경 시 버전/업그레이드 필수 규칙

```text
필수: 확장(모듈/플러그인/템플릿)의 코드를 변경한 경우 아래 절차를 수행해야 합니다.
버전 변경 없이 코드만 수정하면, 이미 설치된 환경에서 업데이트가 감지되지 않습니다.
```

#### 필수 체크리스트

| # | 항목 | 모듈 | 플러그인 | 템플릿 |
|---|------|------|---------|--------|
| 1 | manifest 버전 올리기 (`module.json` / `plugin.json` / `template.json`) | ✅ 필수 | ✅ 필수 | ✅ 필수 |
| 2 | `_bundled` 디렉토리 동기화 (활성 디렉토리와 동일하게) | ✅ 필수 | ✅ 필수 | ✅ 필수 |
| 3 | 업그레이드 스텝 작성 (`upgrades/Upgrade_X_Y_Z.php`) | 조건부 | 조건부 | 해당 없음 |
| 4 | DB 마이그레이션 추가 (`database/migrations/`) | 조건부 | 조건부 | 해당 없음 |

#### 업그레이드 스텝이 필요한 경우 (모듈/플러그인만)

다음 중 하나라도 해당하면 `upgrades/Upgrade_X_Y_Z.php`를 작성해야 합니다:

| 변경 유형 | 업그레이드 스텝 필요 | 예시 |
|----------|-------------------|------|
| DB 스키마 변경 | ✅ (+ 마이그레이션) | 컬럼 추가/삭제, 테이블 구조 변경 |
| 환경설정 구조 변경 | ✅ (SettingsMigrator 사용) | 설정 키 이름 변경, 새 카테고리 추가 |
| 기존 데이터 마이그레이션 | ✅ | 데이터 형식 변환, 기본값 채우기 |
| 권한/역할/메뉴 추가·수정 | ❌ (자동 동기화) | 새 권한 추가, 메뉴 순서 변경 |
| 정적 권한/메뉴 제거 | ✅ (cleanup 명시 호출) | 기존 메뉴/권한 삭제 |
| 레이아웃 JSON 변경 | ❌ (자동 갱신) | 레이아웃 UI 수정, 새 레이아웃 추가 |
| PHP 코드만 변경 (API 호환) | ❌ | 버그 수정, 성능 개선 |

#### 버전 올리기 않아도 되는 경우

- `_bundled` 디렉토리에 아직 반영되지 않은 개발 중 변경 (활성 디렉토리에서만 작업)
- 테스트 파일만 변경
- 규정 문서만 변경

### 새 버전 배포 절차

1. **manifest 버전 수정**: `module.json` / `plugin.json` / `template.json`의 `version` 필드 변경
2. **업그레이드 스텝 작성** (필요 시): `upgrades/Upgrade_X_Y_Z.php` 생성
3. **_bundled 업데이트**: Git 저장소의 `_bundled/{identifier}/` 디렉토리 갱신
4. **GitHub 릴리스** (선택): `github_url` 설정 시 GitHub releases로 자동 감지

### manifest 수정 항목

```json
{
    "version": "1.2.0",
    "github_changelog_url": "https://github.com/vendor/module/releases/tag/engine-v1.2.0"
}
```

---

## 10. 레이아웃 충돌 전략 (3종 공통)

템플릿/모듈/플러그인 업데이트 시 관리자가 UI 에서 수정한 레이아웃·확장 조각이 있으면 새 버전과 겹칠 수 있습니다. 3종 모두 동일한 전략과 API 구조를 공유합니다.

### 사전 확인 API

```
GET /api/admin/templates/{templateName}/check-modified-layouts
GET /api/admin/modules/{moduleName}/check-modified-layouts
GET /api/admin/plugins/{pluginName}/check-modified-layouts
```

응답:
```json
{
    "has_modified_layouts": true,
    "modified_count": 2,
    "modified_layouts": [
        { "id": 1, "kind": "layout", "name": "sirsoft-board.admin_post_list", "updated_at": "2026-04-19 10:00:00", "size_diff": 128 },
        { "id": 7, "kind": "extension", "name": "확장 조각 admin_user_detail (board_tab)", "updated_at": "2026-04-19 10:05:00", "size_diff": 40 }
    ]
}
```

`kind` — `layout`(레이아웃·템플릿 오버라이드) 또는 `extension`(그 확장의 확장 조각). 프론트 목록은 `name`·`updated_at` 만 쓴다.

### 충돌 해결 전략

| 전략 | 동작 |
|------|------|
| `overwrite` (기본값) | 새 버전의 레이아웃으로 덮어쓰기 (관리자 수정 사항 유실) |
| `keep` | 운영자가 고친 레이아웃·확장 조각에 새 버전을 **3자 병합** — 고친 부분은 운영자 것, 손대지 않은 부분은 새 버전. 운영자가 고치지 않은 레이아웃은 새 버전으로 교체 |

업데이트 API에 `layout_strategy` 파라미터로 전달:

```
POST /api/admin/{modules|plugins|templates}/{identifier}/update
Body: { "layout_strategy": "keep" }
```

### keep — 조각 단위 3자 병합

`keep` 은 레이아웃을 통째로 두지 않는다. 세 판을 비교한다:

| 판 | 출처 |
|----|------|
| 기준(base) | 설치·지난 업데이트 때 파일을 컴파일한 원본 — `template_layouts.original_content` / `template_layout_extensions.original_content` |
| 운영자(ours) | 지금 DB `content` (편집기로 고친 판) |
| 새 버전(theirs) | 새 파일을 컴파일한 판 |

**병합 단위** — ① partial 파일(컴파일 때 `original_content` 에만 `__partial_origin` 표식을 남긴다 — 레이아웃 루트 기준 경로, 확장자 제외) ② 최상위 키(`meta`·`slots` 등, 단위는 `key:<이름>`) ③ `data_sources` 항목 id(`item:data_sources/<id>`, id 없는 항목은 목록 전체를 한 단위로).

| 기준 대비 운영자 | 기준 대비 새 버전 | 결과 |
|---|---|---|
| 같음 | 바뀜 | 새 버전 반영 (`applied`) |
| 바뀜 | 같음 | 운영자 것 유지 |
| 바뀜 | 바뀜(서로 다름) | **충돌** — 운영자 것 유지 (`conflicts[].reason = both_changed`) |
| 같음 | 삭제 | 삭제 |
| 바뀜 | 삭제 | 충돌 — 운영자 것 유지 (`removed_in_new_version`) |
| 운영자가 삭제 | 바뀜 | 충돌 — 삭제 유지 (`removed_by_operator`) |
| 없음 | 추가 | 추가 (부모를 운영자 것으로 유지했으면 `added_but_parent_kept` 로 보고) |

- 운영자가 조각을 옮겼어도 같은 내용의 조각을 찾아 그 자리에 새 판을 붙인다(투영). 같은 조각을 여러 번 쓰는 레이아웃에서 개수가 바뀌었고 그중 하나를 고쳤으면 `instance_count_changed` 충돌.
- 운영자가 고친 자식을 품은 부모를 새 버전이 통째로 바꿨으면 자식이 사라지지 않게 부모도 운영자 것으로 둔다(`child_kept_parent_changed`).
- 운영자가 편집기로 확장 자리(`extension_point`)를 옮겼고 새 버전이 같은 자리를 다른 조각으로 옮겨, 조립 결과에 같은 이름의 확장점이 운영자 판·새 판 어느 쪽보다 많아지면 그 결과는 쓰지 않는다 — 확장 내용은 이름이 같은 확장점마다 주입되어 두 번 보이기 때문이다. 운영자 판을 그대로 둔 **충돌**(`extension_point_duplicated`)로 끝내고 원본은 새 버전으로 옮겨, 다음 업데이트는 새 기준으로 병합한다(같은 충돌을 되풀이하지 않는다).
- `comment`·`version`·`layout_name` 은 새 버전을 따르되 반영 수에 세지 않는다.
- 비교는 표기 차이(키 순서, 빈 map, 편집기 왕복 정규화)를 수정으로 보지 않는다. 목록 순서는 의미로 본다.

**행 단위 결과(`verdict`)**

| verdict | 뜻 |
|---|---|
| `merged` | 새 버전 변경 일부 반영 |
| `conflict` | 겹친 곳이 있어 그곳은 운영자 것 유지 (나머지는 반영) |
| `kept` | 운영자 것 유지 (새 버전 변경 없음) |
| `kept_no_base` | 기준을 못 찾음 — 통째 유지 (아래 「기준 찾기」) |
| `kept_removed` | 새 버전에서 빠진 화면이지만 운영자 수정본이라 남김 (모듈·플러그인도 삭제하지 않는다) |
| `kept_invalid` | 병합 결과가 레이아웃 검증을 통과하지 못해 운영자 것 통째 유지 |
| `kept_deleted_by_operator` | 운영자가 지운 화면 — 되살리지 않음 |
| `kept_name_collision` | 운영자가 만든 같은 이름 화면이 있어 새 버전 화면을 넣지 않음 |

운영자가 고치지 않은 레이아웃은 `updated`/`unchanged`/`created`/`deleted` 로 처리되고 보고에 나오지 않는다.

**기준 찾기** — ① `original_content`(해시가 `original_content_hash` 와 맞을 때) ② 업데이트 직전 백업 디렉토리의 옛 파일을 컴파일해 해시가 맞으면 사용 ③ 현재 활성 파일(해시가 맞을 때) ④ 모두 실패하면 `kept_no_base`. 7.1.0 이전에 설치돼 `original_content` 가 비어 있는 행은 ②로 기준을 찾고, 한 번 병합되면 그 뒤로는 ①이 채워진다. 템플릿 오버라이드(`layouts/overrides/**`) 행은 7.1.0 이전에 원본 해시조차 없이 등록돼 운영자가 만든 화면(`kept_name_collision`)처럼 보이므로, 7.1.0 업그레이드 스텝이 활성 디렉토리의 오버라이드 파일로 원본 본문·해시를 채운다(파일과 이름이 맞는 행만 — 편집기에서 만든 화면은 그대로).

**충돌 뒤 기준 이동** — 충돌이 난 행도 `original_content` 를 새 버전 원본으로 옮긴다. 겹친 새 버전 변경은 **한 번만 알린다** — 그 변경을 받으려면 그 화면만 「레이아웃 갱신」(덮어쓰기)하거나 갱신 창에서 그 화면에 「새 판 적용」을 고른다.

**lock_version·버전 이력** — 병합으로 `content` 가 바뀌면 `lock_version` 을 +1 한다(편집기에 옛 판을 열어 둔 운영자의 저장은 409). 버전 이력에는 병합 직전 판(기준선)과 병합 판 두 행을 남기고, 병합 행의 `changes_summary.source = extension_update`. 겹친 곳만 있어 본문이 그대로인 충돌은 되돌릴 판이 없으므로 버전 행을 남기지 않는다 — 충돌은 업데이트 결과와 활동 로그(`conflict_count`)로 알린다.

**화면별 결정 값** — 관리자 [레이아웃 갱신]·업데이트 창의 화면별 선택과 API `decisions`·CLI `--decisions=<파일>` 은 `{ "<entries[].key>": "<값>" }` 꼴이다.
값은 git 용어를 빌렸지만 방향은 고정이다 — `ours` = 지금 DB 의 운영자 판, `theirs` = 확장 파일의 새 판.

| 값 | 화면 문구 | 동작 |
| --- | --- | --- |
| (키 없음) | 겹치지 않는 곳만 반영 (권장) | 기본 병합 — 겹친 곳은 운영자 판, 겹치지 않은 새 판 변경은 반영 |
| `keep-ours` | 운영자 판 유지 | 그 화면을 운영자 판 그대로 둔다(새 판 변경 0) |
| `take-theirs` | 새 판 적용 | 그 화면만 새 판으로 덮는다 — 덮기 직전 운영자 판은 버전 기록에 남는다 |

### 활성화·템플릿 전환도 운영자 수정을 보존한다

모듈·플러그인·템플릿을 **켜거나**, 사용자 템플릿을 바꾸거나, 다른 확장을 켜서 확장 조각이 다시 등록될 때도 같은 `keep` 병합을 쓴다 — 편집기로 고친 화면이 원본으로 돌아가지 않는다. 원본으로 되돌리려면 편집기 파일 목록의 「레이아웃 갱신」(덮어쓰기)을 쓴다. 꺼 둔 템플릿을 업데이트하면 레이아웃 행은 그대로 두고 새 버전 원본만 기준으로 저장해 두었다가 켤 때 병합한다.

### 결과 확인 위치

| 표면 | 내용 |
|---|---|
| 업데이트 응답 `message` (업데이트 창 토스트) | 기존 성공 문구 + `레이아웃: 새 버전 변경 N곳 자동 반영, 운영자 수정과 겹친 M곳은 운영자 것 유지.` (+ 기준 없음·건너뜀 수) — 보고할 행이 있을 때만 |
| 업데이트 응답 `data.layout_sync` | `{strategy, applied_count, conflict_count, kept_no_base_count, kept_removed_count, kept_deleted_by_operator_count, kept_name_collision_count, kept_invalid_count, modified_count, entries[]}` · `entries[] = {kind: layout\|extension, template, name, verdict, applied[], conflicts[{unit, reason}]}` |
| CLI `{type}:update --layout-strategy=keep` | 「레이아웃 처리 결과 (수정 유지)」 표(화면·종류·결과·자동 반영·겹침) + 요약 한 줄. `core:update` 일괄 업데이트는 확장마다 요약 한 줄 |
| 활동 로그 (`module.update`·`plugin.update`·`template.version_update`) | `properties.layout_strategy`·`properties.layout_source`(적용된 설치 소스)·`properties.layout_sync`(카운트) · 행을 펼치면 변경 내역 표에 운영자 관련 화면마다 「운영자 수정본 → 결과」 한 줄 · 겹친 단위는 `properties.layout_sync_conflicts`(최대 50) |

### 수정 감지 원리

- 확장 설치/업데이트 시 `original_content`(컴파일 원본, 조각 표식 포함) 와 `original_content_hash` / `original_content_size` 를 저장한다. `original_content` 는 모델 `$hidden` 이라 API 응답에 실리지 않는다.
- 「수정됨」 판정(`LayoutRowSynchronizer::isOperatorModified()`)은 원본이 있으면 **정규화 비교**(키 순서·빈 map·편집기 왕복 차이 무시), 없으면 해시 비교
- 사전 확인 API(`check-modified-layouts`)의 목록에는 그 확장의 **확장 조각 수정본**(`kind: "extension"`, 이름 `확장 조각 {대상} ({조각 키})`)과 템플릿 오버라이드 행도 포함된다
- 공용 Trait `App\Extension\Traits\ComputesLayoutContentHash` (normalize → JSON encode → SHA-256)

---

## 11. Artisan 커맨드

| 커맨드 | 설명 |
|--------|------|
| `module:install [identifier] [--vendor-mode=auto] [--force] [--layout-source=auto\|json] [--with-dependencies] [--with-language-packs=none\|all\|식별자,…] [--rebuild-search-index]` | 모듈 설치 (`--force` 시 활성 디렉토리를 원본으로 덮어쓰고 재설치, `--with-dependencies`·`--with-language-packs` 는 7.1.4) |
| `module:check-updates [identifier?]` | 모듈 업데이트 확인 (전체 또는 단일) |
| `module:update [identifier] [--force] [--yes] [--source=auto\|bundled\|github] [--zip=] [--signature=] [--allow-unsigned] [--layout-strategy=overwrite\|keep] [--vendor-mode=auto] [--layout-source=auto\|json] [--dry-run [--json]] [--decisions=<파일>] [--rebuild-search-index]` | 모듈 업데이트 실행 |
| `plugin:install [identifier] [--vendor-mode=auto] [--force] [--layout-source=auto\|json] [--with-dependencies] [--with-language-packs=none\|all\|식별자,…] [--rebuild-search-index]` | 플러그인 설치 (옵션 동작은 모듈과 동일) |
| `plugin:check-updates [identifier?]` | 플러그인 업데이트 확인 (전체 또는 단일) |
| `plugin:update [identifier] [--force] [--yes] [--source=auto\|bundled\|github] [--zip=] [--signature=] [--allow-unsigned] [--layout-strategy=overwrite\|keep] [--vendor-mode=auto] [--layout-source=auto\|json] [--dry-run [--json]] [--decisions=<파일>] [--rebuild-search-index]` | 플러그인 업데이트 실행 |
| `template:install [identifier] [--force] [--layout-source=auto\|json] [--with-dependencies] [--with-language-packs=none\|all\|식별자,…]` | 템플릿 설치 (옵션 동작은 모듈과 동일) |
| `template:check-updates [identifier?]` | 템플릿 업데이트 확인 (전체 또는 단일) |
| `template:update [identifier] [--force] [--yes] [--source=auto\|bundled\|github] [--zip=] [--signature=] [--allow-unsigned] [--layout-strategy=overwrite\|keep] [--layout-source=auto\|json] [--dry-run [--json]] [--decisions=<파일>]` | 템플릿 업데이트 실행 |
| `extension:list [--type=all\|module\|plugin\|template\|language-pack] [--json]` | 설치·번들 확장 상태 조회 (쓰기 없음, [형식](#설치-상태를-스크립트로-읽을-때--extensionlist-720)) |

> 단일 `check-updates`는 `checkXxxUpdate()` 호출 후 커맨드에서 DB 갱신 (`updateByIdentifier()`). GitHub 조회에 실패한 확장이 있으면 실패 표 + 종료 코드 1 ([GitHub 조회 실패](#github-조회-실패-check_error-720))
> `--layout-strategy`: 3종 공통. `overwrite` (기본) 또는 `keep` (운영자 수정본에 새 버전 3자 병합 + 결과 표 출력). 섹션 10 참조. 기본값은 `*:update` 기준이다 — `*:refresh-layout`(관리자 [레이아웃 갱신] 포함)은 7.2.0 부터 `keep` 이 기본이고 덮으려면 `--layout-strategy=overwrite`(API `layout_strategy=overwrite`)를 준다. 두 명령 모두 `--dry-run`(`--json`)으로 화면별 판정을 미리 보고 `--decisions=<파일>` 로 화면별 결정을 넘길 수 있다
> `--layout-source`: 설치·업데이트·`refresh-layout` 9개 커맨드 공통. `auto`(`.g7.html` 우선) 또는 `json`(짝 `.json` 이 있으면 원본 JSON 으로 등록 — 문제 해결용). **생략하면 설정 `LAYOUT_INSTALL_SOURCE`(`template.layout_markup.install_source`, 기본 `auto`)를 따른다**(7.1.1~ — 그 전에는 생략 시 항상 `auto` 여서 `.env` 의 `json` 이 덮였다)
> 관리자 화면: 확장(템플릿·모듈·플러그인) 설치·업데이트·레이아웃 갱신 창의 접힌 「고급 설정」에서 같은 값을 고른다(자동(권장) / 원본 JSON 우선(문제 해결용)). 창을 열 때마다 자동으로 돌아가며, 고른 값은 요청 본문 `layout_source` 로 가서 **그 요청 동안만** 적용된다
> `--vendor-mode`: 모듈/플러그인 전용. `auto|composer|bundled` — Vendor 설치 방식 선택 (템플릿 미지원)
> `--zip`·`--signature`·`--allow-unsigned`(서명 옵션 7.2.0)·`--source`·`--yes`·`--dry-run`·`--decisions`·`--rebuild-search-index` 의 뜻과 제약은 [module-commands.md 「모듈 업데이트」](module-commands.md#모듈-업데이트)에 있다 — 플러그인·템플릿도 같다(`--vendor-mode`·`--rebuild-search-index` 는 템플릿에 없다)
> `--force` (update): 버전 비교를 건너뛰고 강제 재설치 (파일 손상, 수동 수정 복원 시 사용)
> `--allow-unsigned`·`--signature=` (update, 7.2.0): 미서명 패키지 확인과 `--zip` 의 서명 파일 지정 — §2 「미서명 패키지 확인」, [패키지 서명](package-signing.md#artisan-명령). install 은 `_bundled`·`_pending` 원본만 설치하므로 이 옵션이 없다
> `--force` (install): 이미 설치된 확장이라도 `_bundled`/`_pending` 원본으로 활성 디렉토리를 덮어쓰고 재설치 — 불완전 활성 디렉토리(manifest 누락 등) 복구 시 사용
> 코어 업데이트 (`core:update`) 완료 후에는 `_bundled` 에 새 버전이 있는 확장을 감지하여 일괄 업데이트 인터랙티브 프롬프트가 자동으로 표시됨
> 7.1.1+ 코어 업데이트는 새 배포본의 `_bundled` 를 통째로 배치하지 않는다 — 설치된 확장·그 의존 번들·이미 디스크에 있는 번들만 갱신하고, 나머지는 운영자가 고른 것만 배치한다(`--bundled-sources`). 일괄 업데이트 대상은 원래 DB 에 설치된 확장뿐이라 이 판정과 겹치지 않는다. 배치하지 않은 번들은 나중에 `php artisan core:bundled-sources place <id>` 로 `_bundled` 에 놓은 뒤 `{type}:install` 로 설치한다([코어 업데이트 시스템 — 공식 번들 배치 판정](../backend/core-update-system.md#공식-번들-배치-판정-711))
> 활성 디렉토리 로드 시 manifest(`module.json`·`plugin.json`·`template.json`) 가 없으면 경고 로그 + 복구 힌트(`install {id} --force`) 가 출력됨
> **CLI·어드민 UI 동일 훅**: 설치·활성화·업데이트·제거 커맨드는 어드민 UI 와 같은 완료 훅(`after_install`·`after_activate`·`after_update`/`after_version_update`·`after_uninstall`)을 한 번 발화한다 — 발화 주체가 Service 가 아니라 Manager 라서, 커맨드가 Manager 를 직접 불러도 큐 워커 재시작·활동 로그·언어팩 동기화가 똑같이 돈다(§12 훅 표)

---

## 12. API 엔드포인트

### 모듈

| 메서드 | 경로 | 권한 | 설명 |
|--------|------|------|------|
| POST | `/api/admin/modules/check-updates` | `core.modules.install` | 모듈 업데이트 일괄 확인 |
| GET | `/api/admin/modules/{moduleName}/check-modified-layouts` | `core.modules.read` | 수정된 레이아웃 확인 |
| POST | `/api/admin/modules/{moduleName}/update` | `core.modules.install` | 모듈 업데이트 실행 (`layout_strategy`, `vendor_mode`, `allow_unsigned` body — 미서명이면 409 `package_unsigned`) |

### 플러그인

| 메서드 | 경로 | 권한 | 설명 |
|--------|------|------|------|
| POST | `/api/admin/plugins/check-updates` | `core.plugins.install` | 플러그인 업데이트 일괄 확인 |
| GET | `/api/admin/plugins/{pluginName}/check-modified-layouts` | `core.plugins.read` | 수정된 레이아웃 확인 |
| POST | `/api/admin/plugins/{pluginName}/update` | `core.plugins.install` | 플러그인 업데이트 실행 (`layout_strategy`, `vendor_mode`, `allow_unsigned` body — 미서명이면 409 `package_unsigned`) |

### 템플릿

| 메서드 | 경로 | 권한 | 설명 |
|--------|------|------|------|
| POST | `/api/admin/templates/check-updates` | `core.templates.install` | 템플릿 업데이트 일괄 확인 |
| GET | `/api/admin/templates/{templateName}/check-modified-layouts` | `core.templates.read` | 수정된 레이아웃 확인 |
| POST | `/api/admin/templates/{templateName}/update` | `core.templates.install` | 템플릿 업데이트 실행 (`layout_strategy`, `allow_unsigned` body — 미서명이면 409 `package_unsigned`) |

> 세 업데이트 API 모두 서명 불일치·신뢰하지 않는 키는 422(`package_signature_invalid`·`package_signer_untrusted`)다. 응답 `errors.integrity` 형식: [패키지 서명 — 오류 응답](package-signing.md#오류-응답)

### 훅 (Hook)

| 훅 이름 | 시점 | 진입점 |
|---------|------|--------|
| `core.modules.before_check_updates` | 모듈 업데이트 확인 전 | 어드민 UI |
| `core.modules.after_check_updates` | 모듈 업데이트 확인 후 | 어드민 UI |
| `core.modules.before_update` | 모듈 업데이트 실행 전 | 어드민 UI |
| `core.modules.after_update` | 모듈 업데이트 실행 후 (업데이트할 것이 없을 때도 `result.success=false` 로 발화) | CLI·어드민 UI |
| `core.plugins.before_check_updates` | 플러그인 업데이트 확인 전 | 어드민 UI |
| `core.plugins.after_check_updates` | 플러그인 업데이트 확인 후 | 어드민 UI |
| `core.plugins.before_update` | 플러그인 업데이트 실행 전 | 어드민 UI |
| `core.plugins.after_update` | 플러그인 업데이트 실행 후 (업데이트할 것이 없을 때도 발화) | CLI·어드민 UI |
| `core.templates.before_check_updates` | 템플릿 업데이트 확인 전 | 어드민 UI |
| `core.templates.after_check_updates` | 템플릿 업데이트 확인 후 | 어드민 UI |
| `core.templates.before_version_update` | 템플릿 업데이트 실행 전 | 어드민 UI |
| `core.templates.after_version_update` | 템플릿 업데이트 실행 후 (업데이트할 것이 없을 때도 발화) | CLI·어드민 UI |

> 완료 훅(`after_update`·`after_version_update`)은 Manager 가 발화하므로 `module:update`·`plugin:update`·`template:update`
> 커맨드와 코어 업그레이드의 번들 일괄 업데이트에서도 발화한다. 구훅 `core.{modules,plugins,templates}.updated`
> (식별자 1개)도 성공 시 계속 발화하지만 deprecated 다 — 새 구독은 완료 훅을 쓴다([hooks.md](hooks.md)).

---

## 13. 역할/권한/메뉴 동기화

> 파일: `app/Extension/Helpers/ExtensionRoleSyncHelper.php`, `app/Extension/Helpers/ExtensionMenuSyncHelper.php`

업데이트 실행 흐름 6단계에서 Roles, Permissions, Menus를 동기화할 때, 사용자 커스터마이징을 보존하면서 안전하게 갱신합니다.

### user_overrides 패턴

각 모델(Role, Menu)에 `user_overrides` JSON 컬럼이 존재합니다. 유저가 수정한 필드명 또는 개별 식별자를 기록하고, 확장 재설치/업데이트 시 **기록된 항목만 보호**합니다.

```text
유저 수정 시: Listener가 user_overrides에 변경 내용 자동 기록
  - 필드 변경 (name, icon 등) → 필드명 기록: ["name", "icon"]
  - 권한 변경 → 개별 권한 식별자 기록: ["sirsoft-board.boards.delete"]
  - 역할 변경 → 개별 역할 식별자 기록: ["editor"]
  - 순서 변경 → "order" 기록: ["order"]

확장 업데이트 시: user_overrides에 기록된 항목만 보호, 나머지 정상 갱신
```

### 역할/권한 동기화 (ExtensionRoleSyncHelper)

- **syncRole()**: `user_overrides`에 기록된 필드(name, description)만 건너뛰고 나머지 갱신
- **syncPermission()**: 항상 확장 정의값으로 덮어쓰기 (Permission은 user_overrides 없음)
- **syncRolePermissions()**: `user_overrides`에 기록된 **개별 권한 식별자**만 보호, 나머지 DB 기반 diff로 attach/detach
- **cleanupStalePermissions()**: 확장에서 제거된 권한 삭제 + 역할 연결 해제 (**자동 호출 폐기** — UpgradeStep에서 명시적 호출 전용)

### 역할-권한 할당 동기화 (syncAllRoleAssignments)

```text
주의: DB 기반 diff + 개별 권한 식별자 보호

유저가 admin에서 boards.delete 해제 → user_overrides = ["sirsoft-board.boards.delete"]
확장 v1.1 업데이트:

→ DB에서 현재 확장 권한 조회
→ user_overrides에서 권한 식별자만 필터 (필드명 "name" 등 제외)
→ 보호된 권한(boards.delete)은 attach/detach 계산에서 제외
→ 나머지 권한은 정의 기준으로 정상 동기화
```

| 시나리오 | 동작 |
| -------- | ---- |
| 최초 설치 (user_overrides=[]) | 정의된 모든 권한 attach |
| 업데이트 (보호 권한 있음) | 보호 권한 제외, 나머지 diff 동기화 |
| 확장이 새 권한 추가 | 비보호 → attach, 보호 → 건너뜀 |
| 확장에서 권한 제거 | 비보호 → detach, 보호 → 건너뜀 |
| 유저 수동 추가 할당 (비확장 권한) | 영향 없음 (확장 권한만 대상) |

### 메뉴 동기화 (ExtensionMenuSyncHelper)

- **비교 필드**: `user_overrides`에 기록된 필드만 건너뜀 (name, icon, order, url 중)
- **항상 확장 정의값**: parent_id, is_active (사용자 보존 대상 아님)
- **syncMenuRecursive()**: 재귀 구조 처리 + 다국어 name 역호환
- **cleanupStaleMenus()**: 자식 포함 cascade 삭제 (**자동 호출 폐기** — UpgradeStep에서 명시적 호출 전용)
- **메뉴-역할 할당**: 확장 동기화는 **기존 메뉴의 역할을 건드리지 않는다** — 역할은 메뉴를 새로 만들 때만 붙인다(관리자 역할 + 설치자 역할). 활성화·업데이트 때 기본 역할을 다시 붙이는 확장 코드는 메뉴 `user_overrides` 에 그 역할 식별자가 있으면(운영자가 그 역할을 바꾼 이력) 건너뛰어야 한다 — 번들 `sirsoft-gdpr` 의 개인정보 역할 부여가 이 규칙을 따른다

```text
예시: 유저가 name과 editor 역할을 변경
→ user_overrides = ["name", "editor"]

모듈 v1.1 업데이트:
  → name: user_overrides에 있음 → 보존
  → order: user_overrides에 없음 → 새 값 반영
  → icon: user_overrides에 없음 → 새 값 반영
  → 역할: 기존 메뉴의 역할은 동기화 대상이 아님 → 유저가 바꾼 editor 포함 그대로 유지
```

### user_overrides 기록 리스너

| 리스너 | 구독 훅 | 기록 내용 |
| ------ | ------- | --------- |
| `RoleUserOverridesListener` | `core.role.before_update` | 변경된 필드명 (name, description) |
| `RoleUserOverridesListener` | `core.role.after_sync_permissions` | 변경된 개별 권한 식별자 |
| `MenuUserOverridesListener` | `core.menu.before_update` | 변경된 필드명 (name, icon, order, url, is_active, parent_id) |
| `MenuUserOverridesListener` | `core.menu.after_sync_roles` | 변경된 개별 역할 식별자 |

> 메뉴 순서 변경(드래그 저장 — 계층·평탄 두 경로)은 리스너가 아니라 `UserOverridesAwareBuilder` 가 기록한다. 두 경로 모두 `Menu::where()->update()` 라 **실제로 순서가 바뀐 메뉴에만** `order` 가 표식된다(종전 `core.menu.after_update_order` 구독은 payload 의 모든 메뉴를 표식해 새 버전의 순서 변경이 영영 안 들어왔다).

### HasUserOverrides Trait — 표준 추상 (7.0.0-beta.2 신규)

신규 모델에 user_overrides 패턴을 적용할 때는 `app/Models/Concerns/HasUserOverrides.php` trait 을 사용합니다. 위 ExtensionRoleSyncHelper / ExtensionMenuSyncHelper 는 권한 식별자 보호 등 복잡 로직을 그대로 유지합니다 (legacy 호환).

**적용**:

```php
use App\Models\Concerns\HasUserOverrides;

class NotificationTemplate extends Model
{
    use HasUserOverrides;

    protected array $trackableFields = ['subject', 'body', 'click_url', 'recipients', 'is_active'];
}
```

**동작**:

- 사용자가 trackable 필드를 수정하면 trait 의 `static::updating` 이벤트가 자동 감지 → `user_overrides` 에 자동 기록
- 시더/업그레이드 스텝에서 `Model::syncOrCreateFromUpgrade($finder, $attributes)` 호출 → 기록된 필드는 보존, 나머지는 갱신
- 시더 컨텍스트 플래그: `app('user_overrides.seeding')` 가 true 일 때 자동 기록 비활성

**제공 메서드**:

- `getTrackableFields(): array` — 추적 대상 필드 반환 (`$trackableFields` 속성으로 오버라이드)
- `syncFromUpgrade(array $newAttributes): void` — 사용자 수정 보존 갱신
- `createFromUpgrade(array $attributes): self` — 시더 컨텍스트 신규 생성
- `syncOrCreateFromUpgrade(array $finder, array $attributes): self` — 통합 헬퍼

**신규 모델 적용 4단계**:

1. **컬럼 추가** — 마이그레이션에 `text user_overrides nullable` 추가, comment 에 보존 대상 필드명 예시 기록
2. **모델 적용** — `use HasUserOverrides;` + `protected array $trackableFields = [...];` + `$fillable`/`$casts` 에 `'user_overrides'` (`array`) 추가
3. **시더 호출** — 기존 `Model::updateOrCreate(...)` 를 `Model::syncOrCreateFromUpgrade($finder, $attributes)` 로 변경
4. **회귀 테스트** — `tests/Feature/UserOverrides/{Model}UserOverridesTest.php` 작성

**helper / listener / 훅 신규 작성: 불필요** (trait 가 모두 처리)

**현재 적용 모델 (7.0.0-beta.2)**:

| 모델 | trackable 필드 | 적용 위치 |
| ---- | -------------- | --------- |
| `App\Models\NotificationTemplate` | `subject`, `body`, `click_url`, `recipients`, `is_active` | 코어 |
| `App\Models\NotificationDefinition` | `name`, `is_active` | 코어 |
| `App\Models\Schedule` | `expression`, `frequency`, `timeout`, `is_active`, `without_overlapping`, `on_one_server`, `dispatch_mode`, `queue_connection`, `queue_name`, `history_mode`, `notify_on_failure`, `run_in_maintenance` + 다국어 `label`·`description`(로케일 단위) | 코어 (7.2.0 — `CoreScheduleSeeder`·확장 `getSchedules()` 동기화) |
| `Modules\Sirsoft\Board\Models\BoardType` | `name` | 게시판 모듈 |
| `Modules\Sirsoft\Ecommerce\Models\ClaimReason` | `name`, `sort_order`, `is_active` | 이커머스 모듈 |

**모듈 차원 적용 가이드**:

- 모듈은 코어 trait 차용: `use App\Models\Concerns\HasUserOverrides;`
- 시더 호출: `Model::syncOrCreateFromUpgrade()` 사용
- listener / 훅 / `Module::registerHooks` 등록: 불필요 — trait 의 Eloquent updating 이벤트가 모듈 모델에도 동등 동작
- trackable 필드는 사용자가 수정 가능한 필드만 (system 식별자 `type`/`code`/`slug` 등 절대 포함 금지)

---

## 14. SettingsMigrator

> 파일: `app/Extension/Helpers/SettingsMigrator.php`

UpgradeStep 내에서 환경설정 파일을 안전하게 마이그레이션하는 유틸리티 클래스.

> **새 기본 항목을 들이는 데는 쓰지 않는다 (코어 7.2.2~).** 새 버전이 기본값에 더한 목록 항목·구조체 키는 업데이트가 저장 파일에 3자 병합으로 넣는다([모듈 환경설정 §10.1](module-settings.md#101-업데이트-때-코어가-저장-파일에-병합한다-코어-722)). `transformField` 로 저장 파일에 항목을 손으로 끼우면 운영자가 지운 항목까지 되살린다. `SettingsMigrator` 는 **키 이름 바꾸기·구조 변환·값 이전**처럼 병합이 스스로 판단할 수 없는 변경에 쓴다. 설정 병합은 업그레이드 스텝이 끝난 뒤, 백업을 지우기 전에 돈다.

### 사용법

```php
class Upgrade_1_3_0 implements UpgradeStepInterface
{
    public function run(UpgradeContext $context): void
    {
        $result = SettingsMigrator::forModule('sirsoft-ecommerce')
            ->addField('shipping.tracking_enabled', false)
            ->renameField('order_settings.auto_cancel_days', 'order_settings.pending_cancel_days')
            ->removeField('seo.deprecated_field')
            ->addCategory('notifications', ['email_enabled' => true])
            ->apply();

        $context->logger->info('Settings migrated', $result);
    }
}
```

### 오퍼레이션

| 메서드 | 동작 |
|--------|------|
| `addField(path, default)` | 새 필드 추가 (이미 존재하면 **스킵** — 사용자 값 보존) |
| `renameField(old, new)` | 필드 이름 변경 (이전 키 값을 새 키로 이동) |
| `removeField(path)` | 필드 제거 (존재하지 않으면 no-op) |
| `transformField(path, callable)` | 값 변환 (존재하지 않으면 스킵) |
| `addCategory(category, defaults)` | 새 카테고리 파일 생성 (모듈 전용) |
| `apply()` | 모든 변환 실행, `['applied' => int, 'skipped' => int, 'errors' => []]` 반환 |

### 경로 규칙 (dot notation)

- 모듈: `'category.field'` → `storage/app/modules/{id}/settings/{category}.json` 내 `field` 키
- 플러그인: `'field'` → `storage/app/plugins/{id}/settings/setting.json` 내 `field` 키

---

## 15. 큐 워커 재시작 + 스케줄 등록

### 큐 워커 재시작

> 파일: `app/Listeners/ExtensionUpdateQueueListener.php`

세 확장 종류(모듈·플러그인·템플릿)의 설치·활성화·업데이트·제거가 성공하면 `Artisan::call('queue:restart')` 를 자동 실행합니다(제거와 템플릿은 7.2.0~). 상주 큐 워커가 이전 코드(클래스·바인딩·리스너)나 지운 확장의 코드로 계속 실행되는 문제를 방지합니다.

- 구독 훅: `core.modules.after_install`·`after_activate`·`after_update`·`after_uninstall`, `core.plugins.after_install`·`after_activate`·`after_update`·`after_uninstall`, `core.templates.after_install`·`after_activate`·`after_version_update`·`after_uninstall` (priority 100). 템플릿 활성화 완료 훅은 식별자 없이 정보 배열 하나를 넘긴다
- 플러그인 제거 완료 훅은 실패에도 발화하므로(인자 `$result`) 결과가 true 일 때만 재시작한다. 모듈·템플릿 제거 완료 훅은 성공일 때만 발화한다
- **동기 실행(`'sync' => true`)**: 큐로 보내면 "큐 워커를 재시작하는 작업을 그 큐 워커가 실행" 하게 되고, CLI 커맨드는 실행 후 곧바로 종료되어 쌓인 작업을 처리할 주체가 없다
- 진입점: 완료 훅을 Manager 가 발화하므로 어드민 UI 와 `module:update` 등 CLI 커맨드 양쪽에서 동작한다
- 대상 밖: 비활성화. 켜진 확장의 제거는 비활성화를 먼저 거치지만 재시작 신호는 제거 완료 때 한 번이다
- `after_update`·`after_version_update` 는 "업데이트할 것 없음" 에서도 발화하므로 `result.success` 가 true 일 때만 재시작한다
- 실패 시: warning 로그만 기록 (예외 전파 안 함)
- 자동 등록: `CoreServiceProvider::registerCoreHookListeners()` 스캔. **배포 시 `php artisan hooks:cache` 로 훅 캐시를 다시 굽는다** — 캐시(`bootstrap/cache/hooks.php`)는 파일 부재·손상에만 폴백하므로, 굽지 않으면 이전 구독(`sync` 없음)이 그대로 쓰인다

### 확장 스케줄 동기화 (7.2.0~)

> 파일: `app/Extension/Helpers/ExtensionScheduleSyncHelper.php` · 상세: [module-schedules.md](module-schedules.md)

7.2.0 부터 `routes/console.php` 는 확장 선언을 직접 읽지 않습니다. 모듈/플러그인의 `getSchedules()` 선언은 선언형 산출물 동기화(`syncDeclarativeArtifacts()`)의 마지막 단계에서 `schedules` 표의 행으로 동기화되고, 코어 스케줄러는 그 행을 읽어 실행합니다([scheduling.md](../backend/scheduling.md)).

```php
// module.php에서 정의 — 항목 키는 코어 카탈로그(config/core.php schedules)와 같고 name 을 더한다
public function getSchedules(): array
{
    return [
        [
            'name' => 'sync-stock',
            'type' => 'artisan',
            'label' => ['ko' => '재고 동기화', 'en' => 'Sync stock'],
            'command' => 'sirsoft-ecommerce:sync-stock',
            'expression' => '0 * * * *',
            'enabled_condition' => [
                ['source' => 'module_setting', 'key' => 'stock.auto_sync', 'operator' => 'truthy', 'default' => true],
            ],
        ],
    ];
}
```

- 행 식별: (`module`|`plugin`, 확장 식별자, `name`). 업데이트 때 새 항목은 생성, 기존 항목은 운영자 수정(`user_overrides`)을 보존하며 갱신, 선언에서 빠진 항목은 이력과 함께 삭제
- 명령·유형·이름·실행 조건·시간대는 선언이 소유한다(관리자 화면에서 잠김). 주기·실행 방식·명칭은 운영자가 바꾸고 보존된다
- 빈 선언인데 기존 행이 있으면 정리를 막고 경고만 남긴다(데이터 손실 방어)
- 비활성 확장의 행은 남지만 실행되지 않는다. 「데이터도 함께 삭제」로 제거하면 행·이력을 지운다
- 업데이트는 선언 동기화를 업그레이드 스텝보다 먼저 한다 — 업그레이드 스텝이 옛 설정값을 행으로 옮길 수 있다
- 7.1.x 형식(`schedule`·`enabled_config`·`description` 문자열)은 `normalizeLegacySchedules()` 가 새 형식으로 바꾼다. 이때 `name` 은 명령 문자열에서 만들어진다(`sirsoft-ecommerce:sync-stock` → `sirsoft-ecommerce-sync-stock`)
- 7.1.x 형식 선언은 중복 실행 방지가 기본으로 걸린다(7.1.5 와 같은 기본값). `without_overlapping` 을 적지 않으면 잠금 유지 1440분으로, `on_one_server` 를 적지 않으면 한 서버에서만 실행으로 행이 만들어진다. 이전 회차가 끝나지 않았으면 다음 회차를 건너뛴다
  - `'without_overlapping' => false` 로 끈다. 정수(분)를 주면 그 시간 뒤 잠금이 만료된다
  - 잠금은 실행이 끝나면 바로 풀린다. 끝나지 않은 실행의 잠금은 유지 시간이 지나면 만료되고, 큐 워커가 실행 도중 죽으면 작업의 실패 처리가 `ScheduleExecutor::markAbandoned()` 로 그 실행을 실패로 마감하면서 잠금을 강제로 푼다
  - `'on_one_server' => false` 로 끈다. 서버 사이 배제는 공유 캐시 스토어에서만 효력이 있다
  - 새 형식(`name` 이 있는 선언)은 `without_overlapping` 을 적지 않으면 0(끔)이다 — [module-schedules.md](module-schedules.md)

---

## 참고 파일 위치

| 파일 | 경로 |
|------|------|
| ExtensionStatusGuard | `app/Extension/Helpers/ExtensionStatusGuard.php` |
| ExtensionBackupHelper | `app/Extension/Helpers/ExtensionBackupHelper.php` |
| ExtensionPendingHelper | `app/Extension/Helpers/ExtensionPendingHelper.php` |
| ExtensionRoleSyncHelper | `app/Extension/Helpers/ExtensionRoleSyncHelper.php` |
| ExtensionMenuSyncHelper | `app/Extension/Helpers/ExtensionMenuSyncHelper.php` |
| ExtensionScheduleSyncHelper | `app/Extension/Helpers/ExtensionScheduleSyncHelper.php` |
| SettingsMigrator | `app/Extension/Helpers/SettingsMigrator.php` |
| ExtensionUpdateQueueListener | `app/Listeners/ExtensionUpdateQueueListener.php` |
| UpgradeStepInterface | `app/Contracts/Extension/UpgradeStepInterface.php` |
| UpgradeContext | `app/Extension/UpgradeContext.php` |
| ExtensionStatus | `app/Enums/ExtensionStatus.php` |
| ModuleManager | `app/Extension/ModuleManager.php` |
| PluginManager | `app/Extension/PluginManager.php` |
| TemplateManager | `app/Extension/TemplateManager.php` |
| logging.php (upgrade 채널) | `config/logging.php` |
