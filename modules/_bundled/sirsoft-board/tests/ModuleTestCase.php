<?php

namespace Modules\Sirsoft\Board\Tests;

use App\Contracts\Extension\HookListenerInterface;
use App\Enums\ExtensionStatus;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Extension\ModuleManager;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Providers\BoardServiceProvider;
use Modules\Sirsoft\Board\Tests\Concerns\RestoresBoardSettingsStorage;
use Tests\Concerns\RebuildsRouteNameLookups;
use Tests\TestCase;

// 이 파일은 PHPUnit 밖의 개발 환경 PHP 프로세스가 Composer 오토로더만 둔 채 읽기도 한다. 그때는 `tests/bootstrap.php` 가
// 등록하는 `Modules\Sirsoft\Board\Tests\` 네임스페이스가 없어, 아래 `use RestoresBoardSettingsStorage` 가 잡을 수 없는
// 「Trait not found」 Fatal 로 개발 로그에 쌓였다. 같은 디렉터리의 트레이트를 직접 읽어 둔다(이미 있으면 건너뛴다).
if (! trait_exists(RestoresBoardSettingsStorage::class, false)) {
    require_once __DIR__.'/Concerns/RestoresBoardSettingsStorage.php';
}

/**
 * Board 모듈 테스트 베이스 클래스
 *
 * 모든 Board 모듈 테스트는 이 클래스를 상속받아야 합니다.
 * 모듈 오토로드, ServiceProvider 등록, 마이그레이션, 라우트 등록을 자동으로 처리합니다.
 *
 * 성능 최적화:
 * - 각 테스트 메서드는 DatabaseTransactions로 트랜잭션 롤백만 수행 (빠름)
 * - board_posts/board_comments/board_attachments 단일 테이블 사용 (DDL 불필요)
 */
abstract class ModuleTestCase extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as protected beginTransactionAfterSchema;
    }
    use RebuildsRouteNameLookups;
    use RestoresBoardSettingsStorage;

    /**
     * 모듈 루트 경로를 반환합니다.
     *
     * __DIR__을 기반으로 동적 해석하여 _bundled/활성 디렉토리 모두에서 동작합니다.
     *
     * @return string 모듈 루트 절대 경로
     */
    protected function getModuleBasePath(): string
    {
        // __DIR__ = {module_root}/tests/ → dirname = {module_root}
        return dirname(__DIR__);
    }

    /**
     * 마이그레이션 완료 플래그 (클래스당 한 번만 실행)
     */
    protected static bool $migrated = false;

    /**
     * 테스트용 공유 게시판 slug (클래스 내 모든 테스트가 공유)
     */
    protected static string $sharedBoardSlug = '';

    /**
     * HookManager static state 스냅샷 — tearDown 에서 복원하여 테스트 간 훅 격리 보장.
     *
     * @var array{hooks: array, filters: array, dispatching: array}|null
     */
    private ?array $hookSnapshot = null;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 설정 저장소(파일)는 트랜잭션 롤백이 닿지 않는다 — 시험 전 상태를 떠 두고 tearDown 에서 되돌린다
        $this->snapshotBoardSettingsStorage();

        // 모듈 오토로드 등록 (테스트 환경)
        $this->registerModuleAutoload();

        // 모듈 ServiceProvider 등록 (Repository 바인딩)
        $this->app->register(BoardServiceProvider::class);

        // 모듈 마이그레이션 실행 (boards 테이블 등)
        // 보통은 beginDatabaseTransaction() 이 트랜잭션 전에 이미 끝냈다 — 트랜잭션을 쓰지 않는 하위 클래스용 안전망
        $this->runModuleMigrationIfNeeded();

        // 모듈을 활성화 상태로 등록 (테스트 환경)
        $this->registerModuleAsActive();

        // ModuleManager 메모리 맵에 sirsoft-board 로드 (테스트 환경)
        // CoreServiceProvider::boot()에서 loadModules()가 호출되지만,
        // 테스트 컨테이너에서 ModuleManager 싱글톤이 비어있는 경우를 대비해 명시적으로 재로드
        $this->app->make(ModuleManager::class)->loadModules();

        // _bundled 디렉토리 모듈은 loadModules() 가 스캔하지 않아
        // 모듈 인스턴스 등록 + 훅 리스너 자동 등록이 누락된다.
        // 테스트 환경에서 module.php 가 선언한 getHookListeners() 의 리스너들을 수동 등록.
        $this->registerBundledModuleInstance();

        // 번역 네임스페이스를 시험 대상 원본(_bundled)의 lang 으로 맞춘다 (쇼핑몰 시험 기반 클래스와 같은 처리)
        $this->isolateModuleTranslations();

        // 설정 미러(`g7_module_settings()` 가 읽는 config)를 이 테스트 시점의 모듈 설정으로 다시 채운다.
        // 미러는 앱 부팅 때 「활성 모듈」만 싣는데, 같은 프로세스에서 코어 시험이 먼저 스키마를 새로 만들어
        // 이 모듈의 등록 행이 없던 DB 로 부팅하면 미러가 비어 게시판 기본 권한(basic_defaults)이 빈다.
        // 그러면 새 게시판 권한에 관리자 역할이 붙지 않아 게시판 생성이 권한 상승 상한 검사(403)에 걸린다
        // (단독 실행은 통과하는 프로세스 순서 의존 실패 — 쇼핑몰 시험 기반 클래스와 같은 처리).
        g7_refresh_module_settings_config('sirsoft-board');

        // 모듈 라우트를 수동으로 등록
        $this->registerModuleRoutes();

        // 기본 역할 생성
        $this->createDefaultRoles();

        // HookManager 상태 스냅샷 (tearDown 에서 복원하여 테스트 내 추가 훅만 제거)
        $this->snapshotHookManager();

        // PermissionMiddleware::$guestRoleCache 초기화 — 이전 테스트에서 로드된 guest role/permissions 캐시가
        // DatabaseTransactions 롤백 후에도 남아있어 다음 테스트의 새 permission 설정이 반영되지 않는 문제 회피.
        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 모듈 다국어 네임스페이스를 시험 대상 원본(_bundled)의 lang 디렉터리로 다시 등록합니다.
     *
     * 앱 부팅 때 등록되는 `sirsoft-board::` 경로는 활성 사본(`modules/sirsoft-board/src/lang`)이라, 원본에 새로 더한 키가
     * 설치본 반영 전에는 원문 키로 나온다. 또 선행 시험이 활성 사본에서 읽은 그룹이 번역기에 남아 있으면 경로를 바꿔도
     * 다시 읽지 않으므로, 읽어 둔 그룹도 비운다.
     *
     * @return void 반환값 없음
     */
    private function isolateModuleTranslations(): void
    {
        $langPath = $this->getModuleBasePath().'/src/lang';

        if (is_dir($langPath)) {
            $translator = $this->app['translator'];
            $translator->addNamespace('sirsoft-board', $langPath);

            // 이 모듈 네임스페이스로 이미 읽어 둔 그룹만 비운다 (다른 네임스페이스·런타임 추가 문구는 그대로)
            $loaded = (fn () => $this->loaded)->call($translator);
            unset($loaded['sirsoft-board']);
            $translator->setLoaded($loaded);
        }
    }

    /**
     * tearDown 에 HookManager 상태·설정 저장소 복원.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->restoreHookManager();
        $this->restoreBoardSettingsStorage();

        parent::tearDown();
    }

    /**
     * HookManager static $hooks / $filters / $dispatching 를 스냅샷.
     *
     * @return void 반환값 없음
     */
    private function snapshotHookManager(): void
    {
        $ref = new \ReflectionClass(HookManager::class);
        $this->hookSnapshot = [
            'hooks' => $ref->getProperty('hooks')->getValue(),
            'filters' => $ref->getProperty('filters')->getValue(),
            'dispatching' => $ref->getProperty('dispatching')->getValue(),
        ];
    }

    /**
     * 스냅샷 시점으로 HookManager 복원.
     *
     * @return void 반환값 없음
     */
    private function restoreHookManager(): void
    {
        if ($this->hookSnapshot === null) {
            return;
        }

        $ref = new \ReflectionClass(HookManager::class);
        $ref->getProperty('hooks')->setValue(null, $this->hookSnapshot['hooks']);
        $ref->getProperty('filters')->setValue(null, $this->hookSnapshot['filters']);
        $ref->getProperty('dispatching')->setValue(null, $this->hookSnapshot['dispatching']);

        $this->hookSnapshot = null;
    }

    /**
     * 첫 사용 때는 시드 없는 테스트 스키마(잔여 행만 정리한 상태)를 요구하고, 그 뒤에는 현재 상태를 받아들인다.
     *
     * 예전에는 프로세스 첫 테스트가 `migrate:fresh` 로 시드까지 지운 DB 에서 시작했다 — 같은 전제를 재사용 스키마에서 재현한다.
     *
     * @return string 요구 프로필(none-exact · any)
     */
    protected function requiredTestingSchema(): string
    {
        return static::$migrated ? 'any' : 'none-exact';
    }

    /**
     * 스키마를 먼저 끝낸 뒤 시험 트랜잭션을 엽니다.
     *
     * Laravel 은 `parent::setUp()` 안(트레이트 초기화)에서 이 트랜잭션을 연다. 그 뒤 setUp 에서 프로세스 첫
     * 시험의 `migrate:fresh` 를 돌리면 MySQL 이 DDL 마다 열린 트랜잭션을 암묵 커밋해, 첫 시험이 만든 행
     * (기본 역할, 시더가 넣은 행 등)이 롤백되지 않고 테스트 DB 에 남았다. 마이그레이션 경로는 코어
     * TestCase::setUpTraits() 가 이미 등록한 뒤라 스키마 구성은 종전과 같다.
     *
     * @return void 반환값 없음
     */
    public function beginDatabaseTransaction()
    {
        $this->runModuleMigrationIfNeeded();

        $this->beginTransactionAfterSchema();
    }

    /**
     * 첫 사용 표시 (프로세스당 한 번)
     *
     * 테스트 스키마는 코어 TestCase 가 트레이트 초기화 전에 맞춘다. 첫 사용 여부는 요구 프로필(requiredTestingSchema)이 읽는다.
     *
     * 코어 테이블이 없으면 먼저 코어 마이그레이션을 실행하고,
     * 그 후 모듈 마이그레이션을 실행합니다.
     * static $migrated 플래그로 프로세스당 한 번만 실행합니다.
     *
     * @return void 반환값 없음
     */
    protected function runModuleMigrationIfNeeded(): void
    {
        if (static::$migrated) {
            return;
        }

        // 스키마는 코어 TestCase 의 테스트 스키마 판정(TestingSchemaCache)이 트레이트 초기화 전에 이미 맞췄다 —
        // 첫 사용이면 시드 없는 상태(none-exact)로 정리돼 있다. 여기서는 첫 사용이 끝났다는 표시만 남긴다.
        static::$migrated = true;
    }

    /**
     * _bundled 디렉토리 모듈 인스턴스 + 훅 리스너 수동 등록.
     *
     * ModuleManager::loadModules() 는 modules/ (활성) 디렉토리만 스캔하고
     * _bundled 는 메타데이터만 로드 (loadBundledModules) — 인스턴스/훅 미등록.
     * 테스트 환경에서는 _bundled 에서 직접 실행하므로 module.php 의
     * getHookListeners() 가 선언한 리스너들을 수동으로 등록해야 실제 부트 시점과 동일한 훅 흐름이 복원된다.
     *
     * @return void 반환값 없음
     */
    protected function registerBundledModuleInstance(): void
    {
        $moduleClass = \Modules\Sirsoft\Board\Module::class;

        if (! class_exists($moduleClass)) {
            require_once $this->getModuleBasePath().'/module.php';
        }

        $module = new $moduleClass;

        /** @var ModuleManager $manager */
        $manager = $this->app->make(ModuleManager::class);

        // ModuleManager.modules 에 인스턴스 주입
        $reflection = new \ReflectionClass($manager);
        $modulesProp = $reflection->getProperty('modules');
        $modulesProp->setAccessible(true);
        $current = $modulesProp->getValue($manager);
        if (! isset($current['sirsoft-board'])) {
            $current['sirsoft-board'] = $module;
            $modulesProp->setValue($manager, $current);
        }

        // 훅 리스너 등록 — module.php 의 getHookListeners() 반환 클래스들을 HookListenerRegistrar 로 등록
        if (method_exists($module, 'getHookListeners')) {
            foreach ($module->getHookListeners() as $listenerClass) {
                if (! class_exists($listenerClass)) {
                    continue;
                }
                if (! in_array(HookListenerInterface::class, class_implements($listenerClass), true)) {
                    continue;
                }
                try {
                    HookListenerRegistrar::register($listenerClass, 'sirsoft-board');
                } catch (\Throwable $e) {
                    // 중복 등록 등 무해한 예외는 무시 (snapshot/restore 패턴이 정리)
                }
            }
        }
    }

    /**
     * 모듈을 활성화 상태로 등록합니다.
     *
     * @return void 반환값 없음
     */
    protected function registerModuleAsActive(): void
    {
        // 이미 등록되어 있으면 스킵
        if (Module::where('identifier', 'sirsoft-board')->exists()) {
            return;
        }

        Module::create([
            'identifier' => 'sirsoft-board',
            'vendor' => 'sirsoft',
            'name' => ['ko' => '게시판', 'en' => 'Board'],
            'status' => ExtensionStatus::Active->value,
            'version' => '1.0.0',
            'config' => [],
        ]);
    }

    /**
     * 모듈 오토로드를 등록합니다.
     *
     * @return void 반환값 없음
     */
    protected function registerModuleAutoload(): void
    {
        $moduleBasePath = $this->getModuleBasePath().'/src/';

        spl_autoload_register(function ($class) use ($moduleBasePath) {
            $prefix = 'Modules\\Sirsoft\\Board\\';
            $len = strlen($prefix);

            if (strncmp($prefix, $class, $len) !== 0) {
                return;
            }

            $relativeClass = substr($class, $len);
            $file = $moduleBasePath.str_replace('\\', '/', $relativeClass).'.php';

            if (file_exists($file)
                && ! class_exists($class, false) && ! interface_exists($class, false)
                && ! trait_exists($class, false) && ! enum_exists($class, false)) {
                // 활성 디렉토리 사본이 이미 로드된 심볼을 다시 선언하면 fatal 이 된다 —
                // 선언 여부를 자체 확인하고 require_once 로 이중 방어한다
                require_once $file;
            }
        });
    }

    /**
     * 모듈 라우트를 등록합니다.
     *
     * @return void 반환값 없음
     */
    protected function registerModuleRoutes(): void
    {
        $apiRoutesFile = $this->getModuleBasePath().'/src/routes/api.php';

        if (file_exists($apiRoutesFile)) {
            Route::prefix('api/modules/sirsoft-board')
                ->name('api.modules.sirsoft-board.')
                ->middleware('api')
                ->group($apiRoutesFile);

            // 라우트 이름은 등록 뒤 `->name()` 으로 붙으므로 부팅 이후 추가한 라우트는 이름 색인에 없다.
            // 색인을 다시 만들지 않으면 route()·서명 URL 발급(첨부 미리보기 서명 주소)이 RouteNotFound 로 실패한다.
            Route::getRoutes()->refreshNameLookups();
        }

        // web 라우트(RSS 피드)도 코어 등록기(`ModuleRouteServiceProvider`)와 **같은 접두사·이름**으로
        // 등록한다. 빠뜨리면 그 라우트를 재는 시험이 전부 404 로 떨어져, 라우트가 없는 것인지 응답이
        // 틀린 것인지 가릴 수 없다.
        $webRoutesFile = $this->getModuleBasePath().'/src/routes/web.php';

        if (file_exists($webRoutesFile)) {
            Route::prefix('modules/sirsoft-board')
                ->name('web.modules.sirsoft-board.')
                ->middleware('web')
                ->group($webRoutesFile);

            Route::getRoutes()->refreshNameLookups();
        }

        // 라우트 캐시가 있는 머신에서 fluent `->name()` 등록분의 이름 조회를 살린다 (공유 trait).
        // 없으면 `route()`/`temporarySignedRoute()` 를 쓰는 테스트가 그 머신에서만 실패한다.
        $this->rebuildRouteNameLookups();
    }

    /**
     * 기본 역할들을 생성합니다.
     *
     * @return void 반환값 없음
     */
    protected function createDefaultRoles(): void
    {
        Role::firstOrCreate(
            ['identifier' => 'admin'],
            ['name' => ['ko' => '관리자', 'en' => 'Administrator']]
        );

        Role::firstOrCreate(
            ['identifier' => 'user'],
            ['name' => ['ko' => '일반 사용자', 'en' => 'User']]
        );

        Role::firstOrCreate(
            ['identifier' => 'guest'],
            ['name' => ['ko' => '비회원', 'en' => 'Guest']]
        );

    }

    /**
     * 관리자 역할을 가진 사용자를 생성합니다.
     *
     * @param  array  $permissions  추가 권한 목록
     * @return User 요청한 권한을 가진 관리자
     */
    protected function createAdminUser(array $permissions = []): User
    {
        $adminRole = Role::where('identifier', 'admin')->first();
        $user = User::factory()->create();
        $user->roles()->attach($adminRole->id);

        // 추가 권한이 있으면 생성 및 할당
        if (! empty($permissions)) {
            foreach ($permissions as $permissionIdentifier) {
                $permission = Permission::firstOrCreate(
                    ['identifier' => $permissionIdentifier],
                    [
                        'name' => ['ko' => $permissionIdentifier, 'en' => $permissionIdentifier],
                        'type' => 'admin',
                    ]
                );
                $adminRole->permissions()->syncWithoutDetaching([$permission->id]);
            }
        }

        return $user;
    }

    /**
     * 일반 사용자를 생성합니다.
     *
     * @return User 일반 사용자
     */
    protected function createUser(): User
    {
        $userRole = Role::where('identifier', 'user')->first();
        $user = User::factory()->create();
        $user->roles()->attach($userRole->id);

        return $user;
    }

    /**
     * user 역할에 한 게시판의 권한을 줍니다.
     *
     * 게시글 신고·반응 라우트는 그 게시판의 게시글 열람 권한(`permission:user,sirsoft-board.{slug}.posts.read`)을
     * 요구한다. 게시판을 서비스가 아니라 모델로 바로 만드는 테스트에는 권한 행이 없으므로 여기서 만든다.
     *
     * @param  Board  $board  대상 게시판
     * @param  array  $permissionKeys  권한 키 (예: ['posts.read'])
     * @return void 반환값 없음
     */
    protected function grantUserRoleBoardPermissions(Board $board, array $permissionKeys = ['posts.read']): void
    {
        $userRole = Role::where('identifier', 'user')->first();

        foreach (static::withListPermission($permissionKeys) as $key) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $userRole->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    /**
     * 1.3.3 에서 「게시글 조회」가 목록 보기(posts.list)와 글 읽기(posts.read)로 나뉘었다 — 1.3.2 까지의 시험이 `posts.read` 를
     * 주며 기대한 것은 목록과 상세 둘 다이므로, 도우미는 `posts.read` 를 받으면 `posts.list` 를 함께 준다(업그레이드 스텝이
     * 기존 게시판에 하는 일과 같다). 분리 자체를 시험하는 클래스는 `$mirrorListWithRead = false` 로 끈다.
     *
     * @param  array<int, string>  $permissionKeys  권한 키
     * @return array<int, string> posts.list 를 보탠 키 목록
     */
    protected static function withListPermission(array $permissionKeys): array
    {
        if (static::$mirrorListWithRead && in_array('posts.read', $permissionKeys, true) && ! in_array('posts.list', $permissionKeys, true)) {
            $permissionKeys[] = 'posts.list';
        }

        return $permissionKeys;
    }

    /**
     * `posts.read` 를 줄 때 `posts.list` 도 함께 줄지 ({@see withListPermission})
     */
    protected static bool $mirrorListWithRead = true;

    /**
     * 한 시험 안에서 비추기를 멈춥니다 — 「목록 보기만 있고 글 읽기는 없는」 상태를 만든 뒤 켭니다(비추기는 읽기에 맞춰 목록을 되돌린다).
     */
    protected bool $splitMirrorPaused = false;

    /**
     * 1.3.3 업그레이드가 기존 권한을 옮기는 규칙 — 새 키 => 원본 키 ({@see mirrorSplitBoardPermissions})
     */
    private const SPLIT_MIRROR = [
        'posts.list' => 'posts.read',
        'posts.write-reply' => 'posts.write',
        'posts.use-html' => 'posts.write',
    ];

    /**
     * 1.3.2 방식으로 권한을 준 시험이 1.3.3 에서도 같은 뜻으로 돌게, 업그레이드(04_SeedSplitBoardPermissions)와 같은 규칙으로
     * 새 키의 역할·범위를 원본 키와 맞춥니다 — 목록 보기 ← 게시글 조회, 답변글 작성·HTML 사용 ← 글 작성.
     *
     * 시험이 권한을 주는 방법(도우미·직접 pivot)이 제각각이라, HTTP 요청과 actingAs 직전에 한 번씩 맞춘다. 원본 키가 없는 게시판은
     * 건드리지 않는다. 분리 자체를 시험하는 클래스는 `$mirrorListWithRead = false` 로 끈다.
     *
     * @return void 반환값 없음
     */
    protected function mirrorSplitBoardPermissions(): void
    {
        if (! static::$mirrorListWithRead || $this->splitMirrorPaused || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $changed = false;
        foreach (self::SPLIT_MIRROR as $targetKey => $sourceKey) {
            $sources = DB::table('permissions')
                ->where('identifier', 'like', 'sirsoft-board.%.'.$sourceKey)
                ->where('identifier', 'not like', 'sirsoft-board.%.admin.%')
                ->get(['id', 'identifier', 'resource_route_key', 'owner_key']);

            foreach ($sources as $source) {
                $targetIdentifier = substr((string) $source->identifier, 0, -strlen($sourceKey)).$targetKey;
                $target = Permission::firstOrCreate(
                    ['identifier' => $targetIdentifier],
                    ['name' => ['ko' => $targetKey, 'en' => $targetKey], 'type' => 'user']
                );
                // 범위 메타(무엇이 본인 것인가)도 원본을 따른다 — 시험이 원본에 메타를 나중에 붙여도 맞춘다
                if ($source->resource_route_key !== null
                    && ($target->resource_route_key !== $source->resource_route_key || $target->owner_key !== $source->owner_key)) {
                    $target->forceFill(['resource_route_key' => $source->resource_route_key, 'owner_key' => $source->owner_key])->save();
                    $changed = true;
                }

                $want = DB::table('role_permissions')->where('permission_id', $source->id)
                    ->get(['role_id', 'scope_type'])->keyBy('role_id');
                $have = DB::table('role_permissions')->where('permission_id', $target->id)
                    ->get(['role_id', 'scope_type'])->keyBy('role_id');

                foreach ($want as $roleId => $row) {
                    $current = $have->get($roleId);
                    if ($current === null) {
                        DB::table('role_permissions')->insert([
                            'role_id' => $roleId, 'permission_id' => $target->id, 'scope_type' => $row->scope_type,
                            'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $changed = true;
                    } elseif ($current->scope_type !== $row->scope_type) {
                        DB::table('role_permissions')->where('permission_id', $target->id)->where('role_id', $roleId)
                            ->update(['scope_type' => $row->scope_type]);
                        $changed = true;
                    }
                }
                foreach ($have as $roleId => $row) {
                    if (! $want->has($roleId)) {
                        DB::table('role_permissions')->where('permission_id', $target->id)->where('role_id', $roleId)->delete();
                        $changed = true;
                    }
                }
            }
        }

        if ($changed) {
            PermissionMiddleware::clearGuestRoleCache();
            $actor = auth()->user();
            if ($actor instanceof User) {
                $actor->flushPermissionCaches();
                $actor->unsetRelation('roles');
            }
        }
    }

    /**
     * HTTP 요청 직전에 1.3.3 분리 권한을 맞춥니다 ({@see mirrorSplitBoardPermissions}).
     *
     * @param  string  $method  HTTP 메서드
     * @param  string  $uri  요청 주소
     * @param  array  $parameters  요청 매개변수
     * @param  array  $cookies  쿠키
     * @param  array  $files  업로드 파일
     * @param  array  $server  서버 변수
     * @param  string|null  $content  요청 본문
     * @return TestResponse 응답
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->mirrorSplitBoardPermissions();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * 로그인 직전에도 맞춘다 — 서비스를 바로 부르는 시험은 HTTP 요청을 거치지 않는다.
     *
     * @param  Authenticatable  $user  로그인할 사용자
     * @param  string|null  $guard  가드
     * @return $this 현재 시험 인스턴스
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->mirrorSplitBoardPermissions();

        return parent::actingAs($user, $guard);
    }

    /**
     * `admin` 역할에 한 게시판의 **관리 축** 권한을 줍니다.
     *
     * 관리자 대시보드 최신글처럼 게시판별 관리 읽기 권한(`admin.posts.read`)을 쿼리에 밀어넣는
     * 경로는, 게시판을 서비스가 아니라 모델로 바로 만든 시험에서 권한 행이 없어 빈 목록이 된다
     * (게시판 생성 서비스는 설정 기본 ACL 로 이 권한에 `admin` 역할을 붙인다 — 모델 직접 생성은
     * 그 연쇄를 타지 않는다). 그 간극을 메우는 helper 다.
     *
     * @param  Board  $board  대상 게시판
     * @param  array<int, string>  $permissionKeys  권한 키 (예: ['admin.posts.read'])
     * @return void 반환값 없음
     */
    protected function grantAdminRoleBoardScopePermissions(Board $board, array $permissionKeys = ['admin.posts.read']): void
    {
        $adminRole = Role::where('identifier', 'admin')->first();

        foreach (static::withListPermission($permissionKeys) as $key) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'admin']
            );
            $adminRole->permissions()->syncWithoutDetaching([$permission->id]);
        }

        PermissionMiddleware::clearGuestRoleCache();
    }
}
