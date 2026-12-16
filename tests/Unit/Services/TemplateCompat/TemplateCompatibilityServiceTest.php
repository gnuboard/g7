<?php

namespace Tests\Unit\Services\TemplateCompat;

use App\Extension\HookManager;
use App\Models\FieldDefinition;
use App\Services\RequiredFieldsChecker;
use App\Services\TemplateCompat\TemplateCompatibilityService;
use App\Services\TemplateCompat\TemplateCompatSubject;
use App\Support\ScreenUrl;
use App\Support\TemplateCompat\ScreenRouteContract;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 템플릿 호환성 점검 규칙 (공개 #166).
 *
 * 깨끗한 템플릿을 하나 만들어 두고 결함을 하나씩 넣어, 결함이 있으면 그 항목만 나오고 없으면 나오지 않는지를 쌍으로 잰다.
 * 한쪽만 재면 늘 나오는(또는 늘 나오지 않는) 규칙도 통과한다.
 */
class TemplateCompatibilityServiceTest extends TestCase
{
    /** 시험 템플릿 디렉토리 */
    private string $root;

    /**
     * 컴포넌트 목록만 있는 임시 템플릿 디렉토리를 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/tpl-compat-'.uniqid());
        File::ensureDirectoryExists($this->root);
        $component = static fn (string $name): array => ['name' => $name, 'type' => 'basic', 'description' => $name, 'path' => "src/{$name}.tsx", 'props' => ['className' => ['type' => 'string']]];
        File::put($this->root.'/components.json', (string) json_encode([
            'templateId' => 'test-compat', 'version' => '1.0.0',
            'components' => ['basic' => array_map($component, ['Div', 'Form', 'Button', 'Span']), 'composite' => [], 'layout' => []],
        ]));
        $this->requireExistingMembers(false);
    }

    /**
     * 임시 디렉토리를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /**
     * 「기존 회원에게도 입력 요구」를 켠 회원 항목이 있는 사이트인지 정합니다.
     *
     * @param  bool  $required  있으면 true
     * @return void 반환값 없음
     */
    private function requireExistingMembers(bool $required): void
    {
        $definition = new FieldDefinition;
        $definition->require_existing_members = $required;
        $checker = $this->createMock(RequiredFieldsChecker::class);
        $checker->method('candidates')->willReturn(collect([$definition]));
        $this->app->instance(RequiredFieldsChecker::class, $checker);
    }

    /**
     * 깨끗한 사용자 템플릿의 재료.
     *
     * @return array<string, mixed> 재료 (manifest·layouts·fragments·overrides·routes·extensions·language·type)
     */
    private static function clean(): array
    {
        return [
            'type' => 'user',
            'manifest' => [
                'identifier' => 'test-compat', 'type' => 'user', 'version' => '1.0.0', 'g7_version' => '>='.config('app.version'),
                'features' => ['color_scheme' => ['strategy' => 'none']],
            ],
            'layouts' => [
                'auth/login' => [true, ['layout_name' => 'auth/login', 'components' => [
                    ['id' => 'login_form', 'type' => 'basic', 'name' => 'Form', 'actions' => [[
                        'type' => 'submit', 'handler' => 'login', 'target' => 'user',
                        'onSuccess' => [
                            ['handler' => 'setState', 'if' => '{{response.two_factor_required}}', 'params' => ['target' => 'local', 'step' => 2]],
                            ['handler' => 'setState', 'if' => '{{response.password_change_required}}', 'params' => ['target' => 'local', 'step' => 3]],
                        ],
                    ]]],
                    ['type' => 'extension_point', 'name' => 'auth_login_extensions'],
                ]]],
            ],
            'fragments' => [], 'overrides' => [],
            'routes' => array_map(static fn (array $screen): array => ['path' => (string) preg_replace('/\{(\w+)\}/', ':$1', $screen['path']), 'layout' => 'x'], ScreenRouteContract::SCREENS[ScreenRouteContract::OWNER_CORE]),
            'extensions' => ['vendor-ext' => '시험 확장'],
            'language' => ['auth' => ['login' => '로그인']],
        ];
    }

    /**
     * 재료로 점검 대상을 만들어 점검합니다.
     *
     * @param  array<string, mixed>  $parts  재료
     * @return array<string, mixed> 점검 결과
     */
    private function inspect(array $parts): array
    {
        return app(TemplateCompatibilityService::class)->inspect(new TemplateCompatSubject(
            identifier: 'test-compat',
            type: $parts['type'],
            manifest: $parts['manifest'],
            root: $this->root,
            eachLayout: static function (callable $visit) use ($parts): void {
                foreach ($parts['layouts'] as $name => [$owned, $content]) {
                    $visit($name, $content, $owned);
                }
            },
            fragments: $parts['fragments'],
            overrides: $parts['overrides'],
            routes: $parts['routes'],
            activeExtensions: $parts['extensions'],
            language: static fn (): array => $parts['language'],
        ));
    }

    /**
     * 화면 조각을 만듭니다.
     *
     * @param  array<string, mixed>  $data  조각 JSON
     * @return array{owner: string, name: string, key: string, data: array<string, mixed>} 조각
     */
    private static function fragment(array $data): array
    {
        return ['owner' => 'vendor-ext', 'name' => '시험 확장', 'key' => 'piece', 'data' => $data];
    }

    /**
     * 깨끗한 템플릿은 항목이 하나도 없다 — 아래 모든 사례의 대조군이다.
     *
     * @scenario case=service_clean
     *
     * @effects clean_template_has_no_items
     *
     * @return void 반환값 없음
     */
    public function test_clean_template_has_no_items(): void
    {
        $result = $this->inspect(self::clean());

        $this->assertSame([], $result['items']);
        $this->assertSame(['error' => 0, 'warning' => 0, 'notice' => 0, 'review' => 0], $result['summary']);
        $this->assertSame(['layouts' => 1, 'extensions' => 1], $result['checked']);
        $this->assertSame(config('app.version'), $result['template']['base_core']);
    }

    /**
     * 결함 하나씩과 그때 나와야 하는 항목.
     *
     * @return array<string, array{0: \Closure(array<string, mixed>): array<string, mixed>, 1: string, 2: string, 3: string}> 바꾸는 함수, 코드, 수준, 대상
     */
    public static function defectProvider(): array
    {
        $set = static fn (string $path, mixed $value): \Closure => static function (array $parts) use ($path, $value): array {
            data_set($parts, $path, $value);

            return $parts;
        };
        $layout = static fn (array $components, bool $owned = true, string $name = 'screen'): \Closure => static function (array $parts) use ($components, $owned, $name): array {
            $parts['layouts'][$name] = [$owned, ['layout_name' => $name, 'components' => $components]];

            return $parts;
        };
        $piece = static fn (array $data): \Closure => static function (array $parts) use ($data): array {
            $parts['fragments'][] = self::fragment($data);

            return $parts;
        };
        $div = static fn (array $more = []): array => ['id' => 'x', 'type' => 'basic', 'name' => 'Div', ...$more];

        return [
            '다크 선언 없음' => [$set('manifest.features', []), 'manifest.color_scheme_default', 'notice', 'manifest:features.color_scheme'],
            '코어 범위 밖' => [$set('manifest.g7_version', '>=99.0.0'), 'manifest.core_range', 'warning', 'manifest:g7_version'],
            '틀린 저장소 선언' => [$set('manifest.necessary_storage', ['nowhere' => ['a']]), 'manifest.declaration', 'warning', 'manifest:necessary_storage'],
            '필수 의존' => [$set('manifest.dependencies', ['modules' => ['sirsoft-board' => '>=1.0.0']]), 'manifest.hard_dependencies', 'notice', 'manifest:dependencies'],
            '로그인 단계 하나 누락' => [static function (array $parts): array {
                unset($parts['layouts']['auth/login'][1]['components'][0]['actions'][0]['onSuccess'][1]);

                return $parts;
            }, 'login.step_unhandled', 'error', 'login:password_change_required'],
            '없는 컴포넌트' => [$layout([$div(['name' => 'Gone'])]), 'component.missing', 'error', 'component:Gone'],
            '켜진 확장 화면의 없는 컴포넌트' => [$layout([$div(['name' => 'Gone'])], false), 'component.missing', 'error', 'component:Gone'],
            '없는 주소' => [$layout([$div(['actions' => [['type' => 'click', 'handler' => 'apiCall', 'target' => '/api/legacy/removed']]])]), 'api.missing', 'error', 'api:GET /api/legacy/removed'],
            '메서드가 없는 주소' => [$layout([$div(['actions' => [['type' => 'click', 'handler' => 'apiCall', 'target' => '/api/auth/login', 'params' => ['method' => 'DELETE']]]])]), 'api.missing', 'error', 'api:DELETE /api/auth/login'],
            '확장점이 없는 조각' => [static function (array $parts) use ($layout, $piece, $div): array {
                return $piece(['extension_point' => 'home_content_top', 'components' => [$div()]])($layout([$div()], true, 'home')($parts));
            }, 'slot.dropped', 'warning', 'slot:home_content_top'],
            '앵커가 없는 조각' => [static function (array $parts) use ($piece, $div): array {
                return $piece(['target_layout' => 'auth/login', 'injections' => [['target_id' => 'no_such_node', 'position' => 'append', 'components' => [$div()]]]])($parts);
            }, 'slot.dropped', 'warning', 'slot:auth/login#no_such_node'],
            '코어가 채우는 자리' => [static function (array $parts) use ($piece, $div): array {
                unset($parts['layouts']['auth/login'][1]['components'][1]);

                return $piece(['extension_point' => 'auth_login_extensions', 'components' => [$div()]])($parts);
            }, 'slot.dropped', 'notice', 'slot:auth_login_extensions'],
            '지금은 쓰지 않는 자리' => [$layout([['type' => 'extension_point', 'name' => 'board_post_form_top'], ['type' => 'extension_point', 'name' => 'attachment_uploader', 'props' => ['uploader' => []]], ['type' => 'extension_point', 'name' => 'html_editor', 'props' => ['mediaUpload' => null]]], true, 'board/form'), 'slot.contract_missing', 'notice', 'slot:board_post_form_bottom'],
            '속성을 넘기지 않는 자리' => [$layout([['type' => 'extension_point', 'name' => 'html_editor', 'props' => ['name' => 'content']], ['type' => 'extension_point', 'name' => 'attachment_uploader', 'props' => ['uploader' => []]], ['type' => 'extension_point', 'name' => 'board_post_form_top'], ['type' => 'extension_point', 'name' => 'board_post_form_bottom']], true, 'board/form'), 'slot.props_missing', 'warning', 'slot:html_editor.mediaUpload'],
            '없는 화면 주소' => [static function (array $parts): array {
                $parts['routes'] = array_values(array_filter($parts['routes'], static fn (array $route): bool => $route['path'] !== '/identity/verify'));

                return $parts;
            }, 'route.missing', 'warning', 'route:/identity/verify'],
            '확장이 대신하는 화면 주소' => [$set('extensions', ['sirsoft-marketing' => '마케팅']), 'route.missing', 'notice', 'route:/unsubscribe'],
            '없는 다국어 키' => [static function (array $parts) use ($div): array {
                $parts['fragments'][] = self::fragment(['target_layout' => 'auth/login', 'injections' => [['target_id' => 'login_form', 'position' => 'append', 'components' => [$div(['text' => '$t:auth.gone_label'])]]]]);

                return $parts;
            }, 'i18n.missing', 'warning', 'i18n:auth.gone_label'],
            '버전 범위 없는 대체 조각' => [$set('overrides', [['target' => 'vendor-ext', 'key' => 'piece', 'constrained' => false]]), 'override.unconstrained', 'notice', 'override:extensions/vendor-ext/piece'],
            '없는 핸들러' => [$layout([$div(['actions' => [['type' => 'click', 'handler' => 'showToast', 'params' => ['message' => 'x']]]])]), 'deprecation.handler', 'warning', 'handler:showToast'],
            '폐지 컴포넌트' => [$layout([$div(['name' => 'RichTextEditor'])]), 'deprecation.component', 'warning', 'component:RichTextEditor'],
            '폭 접두 클래스' => [$layout([$div(['props' => ['className' => 'p-2 md:p-4']])]), 'deprecation.responsive_prefix', 'notice', 'class:responsive_prefix'],
            '설치되지 않은 확장 컴포넌트' => [$layout([$div(['name' => 'vendor-gone.Widget'])]), 'component.lint', 'warning', ''],
        ];
    }

    /**
     * 결함을 넣으면 그 항목이 제 수준으로 나오고, 문구가 빠짐없이 채워진다.
     *
     * @param  \Closure(array<string, mixed>): array<string, mixed>  $break  결함을 넣는 함수
     * @param  string  $code  기대 코드
     * @param  string  $level  기대 수준
     * @param  string  $target  기대 대상 (빈 값이면 보지 않음)
     *
     * @scenario case=service_defect
     *
     * @effects each_rule_reports_its_defect
     *
     * @return void 반환값 없음
     */
    #[DataProvider('defectProvider')]
    public function test_each_defect_is_reported(\Closure $break, string $code, string $level, string $target): void
    {
        $result = $this->inspect($break(self::clean()));
        $items = array_values(array_filter($result['items'], static fn (array $item): bool => $item['code'] === $code));

        $this->assertNotSame([], $items, json_encode(array_column($result['items'], 'code')) ?: '');
        $this->assertSame($level, $items[0]['level']);
        if ($target !== '') {
            $this->assertContains($target, array_column($items, 'subject'));
        }
        $this->assertSame(array_sum($result['summary']), count($result['items']));
        foreach ($items as $item) {
            foreach (['title', 'message', 'fix'] as $field) {
                $this->assertNotSame('', trim($item[$field]), "{$code} {$field}");
                $this->assertDoesNotMatchRegularExpression('/template_compat\.|(?<![\w"\'.]):[a-z]{3,}/', $item[$field], "{$code} {$field} 에 번역 키나 채우지 않은 자리가 남았다");
            }
            $this->assertFileExists(base_path((string) strtok((string) $item['doc'], '#')), $code);
        }
    }

    /**
     * 결함이 아닌 것은 나오지 않는다 — 꺼진 확장의 주소, 다른 종류 템플릿의 자리, 스스로 처리하는 것.
     *
     * @scenario case=service_clean
     *
     * @effects harmless_shapes_are_not_reported
     *
     * @return void 반환값 없음
     */
    public function test_harmless_shapes_are_not_reported(): void
    {
        $parts = self::clean();
        $parts['layouts']['screen'] = [true, ['layout_name' => 'screen', 'comment' => 'showToast · md:p-4', 'components' => [
            ['type' => 'basic', 'name' => 'Div', 'actions' => [
                ['type' => 'click', 'handler' => 'apiCall', 'target' => '/api/modules/not-active/things'],
                ['type' => 'click', 'handler' => 'apiCall', 'target' => '/api/templates/{{_global.id}}/config.json?x={{1}}'],
                ['type' => 'click', 'handler' => 'apiCall', 'target' => '{{_global.endpoint}}'],
            ]],
        ]]];
        $parts['fragments'] = [
            self::fragment(['extension_point' => 'admin_login_extensions', 'components' => []]),
            self::fragment(['target_layout' => 'admin_dashboard', 'injections' => [['target_id' => 'x', 'position' => 'append', 'components' => []]]]),
        ];
        $parts['overrides'] = [['target' => 'vendor-ext', 'key' => 'a', 'constrained' => true], ['target' => 'not-active', 'key' => 'b', 'constrained' => false]];
        $parts['extensions'] = ['vendor-ext' => '시험 확장'];

        $this->assertSame([], array_column($this->inspect($parts)['items'], 'code'));
    }

    /**
     * 추가 정보 입력 유도 누락은 「기존 회원에게도 입력 요구」를 켠 사이트에서만 알린다.
     *
     * @scenario case=service_defect
     *
     * @effects error_handling_is_checked_only_when_required
     *
     * @return void 반환값 없음
     */
    public function test_error_handling_only_when_existing_members_are_required(): void
    {
        $this->assertNotContains('manifest.error_handling', array_column($this->inspect(self::clean())['items'], 'code'));

        $this->requireExistingMembers(true);
        $this->assertContains('manifest.error_handling', array_column($this->inspect(self::clean())['items'], 'code'));

        $parts = self::clean();
        $parts['manifest']['errorHandling'] = ['403' => ['conditions' => [['if' => "{{error.error_code === 'required_fields_pending'}}"]]]];
        $this->assertNotContains('manifest.error_handling', array_column($this->inspect($parts)['items'], 'code'));
    }

    /**
     * 화면 주소 필터로 구조를 바꾼 사이트는 바뀐 주소로 판정하고, 다른 사이트로 보내는 주소는 보지 않는다.
     *
     * @scenario case=service_defect
     *
     * @effects filtered_screen_urls_are_respected
     *
     * @return void 반환값 없음
     */
    public function test_screen_url_filter_is_respected(): void
    {
        $target = '/verify/now';
        $filter = static function (string $path, string $key) use (&$target): string {
            return $key === 'identity.verify' ? $target : $path;
        };
        HookManager::addFilter(ScreenUrl::FILTER, $filter, 10, 4);

        try {
            $this->assertContains('route.missing', array_column($this->inspect(self::clean())['items'], 'code'), '바뀐 주소의 화면이 템플릿에 없다');

            $parts = self::clean();
            $parts['routes'][] = ['path' => '/verify/now', 'layout' => 'x'];
            $this->assertSame([], $this->inspect($parts)['items']);

            $target = 'https://front.example.test/verify';
            $this->assertSame([], $this->inspect(self::clean())['items']);
        } finally {
            HookManager::removeFilter(ScreenUrl::FILTER, $filter);
        }
    }

    /**
     * 화면 주소 필터로 바꾼 사이트에는 실제로 열리는 주소를 더하라고 안내한다 — 바꾸기 전 주소를 더해도 링크는 404 다.
     *
     * @scenario case=service_defect
     *
     * @effects missing_screen_fix_names_the_filtered_path
     *
     * @return void 반환값 없음
     */
    public function test_missing_screen_fix_names_the_filtered_path(): void
    {
        $filter = static fn (string $path, string $key): string => $key === 'identity.verify' ? '/verify/now?from=mail' : $path;
        HookManager::addFilter(ScreenUrl::FILTER, $filter, 10, 4);

        try {
            $items = array_values(array_filter($this->inspect(self::clean())['items'], static fn (array $item): bool => $item['code'] === 'route.missing'));

            $this->assertCount(1, $items);
            $this->assertStringContainsString('/verify/now', $items[0]['fix']);
            $this->assertStringNotContainsString('/identity/verify', $items[0]['fix']);
            $this->assertStringNotContainsString('?', $items[0]['fix']);
        } finally {
            HookManager::removeFilter(ScreenUrl::FILTER, $filter);
        }
    }

    /**
     * 수신 거부 단독 화면이 실제로 대신하는 사이트에서만 「된다」고 알린다.
     *
     * 주소 필터나 「사용자 화면 URL」을 쓰는 사이트에서는 플러그인이 단독 화면으로 돌리지 않으므로 링크가 404 일 수 있다.
     *
     * @scenario case=service_defect
     *
     * @effects self_served_screen_is_notice_only_when_it_really_serves
     *
     * @return void 반환값 없음
     */
    public function test_self_served_screen_is_notice_only_when_it_really_serves(): void
    {
        $parts = self::clean();
        $parts['extensions'] = ['sirsoft-marketing' => '마케팅'];
        $unsubscribe = fn (): array => array_values(array_filter($this->inspect($parts)['items'], static fn (array $item): bool => $item['code'] === 'route.missing'));

        $this->assertSame(['notice'], array_column($unsubscribe(), 'level'));
        $served = $unsubscribe()[0]['message'];

        $filter = static fn (string $path, string $key): string => $key === 'marketing.unsubscribe' ? '/mail/stop' : $path;
        HookManager::addFilter(ScreenUrl::FILTER, $filter, 10, 4);
        try {
            $items = $unsubscribe();
            $this->assertSame(['warning'], array_column($items, 'level'));
            $this->assertNotSame($served, $items[0]['message']);
            $this->assertStringContainsString('/mail/stop', $items[0]['fix']);
        } finally {
            HookManager::removeFilter(ScreenUrl::FILTER, $filter);
        }

        config(['g7_settings.core.general.user_screen_url' => 'https://front.example.test']);
        $items = $unsubscribe();
        $this->assertSame(['warning'], array_column($items, 'level'));
        $this->assertNotSame($served, $items[0]['message']);
    }

    /**
     * 확인 필요 목록은 코어 하한보다 뒤에 생긴, 종류가 맞는 항목만 보인다. 하한을 모르면 전부 보인다.
     *
     * @scenario case=service_review
     *
     * @effects catalog_is_filtered_by_core_floor
     *
     * @return void 반환값 없음
     */
    public function test_catalog_is_filtered_by_core_floor(): void
    {
        $slugs = function (string $range, string $type = 'user'): array {
            $parts = self::clean();
            $parts['type'] = $type;
            $parts['manifest']['g7_version'] = $range;

            return array_column(array_filter($this->inspect($parts)['items'], static fn (array $item): bool => $item['level'] === 'review'), 'subject');
        };

        $this->assertSame([], $slugs('>='.config('app.version')));
        $this->assertSame(['editor_page_blocks'], $slugs('>=7.2.0'));
        $this->assertContains('member_fields_screen', $slugs('^7.1'));
        $this->assertNotContains('board_menu_members', $slugs('^7.1'));
        $this->assertContains('board_menu_members', $slugs('>=7.0.0'));
        $this->assertNotContains('admin_modal_props', $slugs('>=7.0.0'));
        $this->assertContains('admin_modal_props', $slugs('>=7.0.0', 'admin'));
        $this->assertSame($slugs('>=7.0.0'), $slugs('*'), '하한을 모르면 전부 보인다');
    }

    /**
     * 자동 점검이 이미 찾은 대상은 확인 필요 목록에서 다시 보이지 않는다.
     *
     * @scenario case=service_review
     *
     * @effects automatic_finding_hides_catalog_entry
     *
     * @return void 반환값 없음
     */
    public function test_automatic_finding_hides_the_same_catalog_entry(): void
    {
        $service = app(TemplateCompatibilityService::class);
        $method = new \ReflectionMethod($service, 'catalogItems');
        $parts = self::clean();
        $subject = new TemplateCompatSubject('test-compat', 'user', $parts['manifest'], $this->root, static fn () => null);

        $all = array_column($method->invoke($service, $subject, [], '7.0.0'), 'subject');
        $found = array_column($method->invoke($service, $subject, [['subject' => 'manual:pending-required-fields']], '7.0.0'), 'subject');

        $this->assertContains('pending_required_fields', $all);
        $this->assertSame(array_values(array_diff($all, ['pending_required_fields'])), $found);
    }

    /**
     * 코어 하한 해석 사례.
     *
     * @return array<string, array{0: string, 1: string|null}> 범위, 하한
     */
    public static function baseCoreProvider(): array
    {
        return ['이상' => ['>=7.1.4', '7.1.4'], '캐럿' => ['^7.2', '7.2.0'], '범위' => ['>=7.0.0 <8.0.0', '7.0.0'], '빈 값' => ['', null], '전부' => ['*', null], '상한만' => ['<8.0.0', null], '틀린 형식' => ['아무거나', null]];
    }

    /**
     * 선언한 코어 범위의 하한을 구한다.
     *
     * @param  string  $constraint  범위
     * @param  string|null  $expected  기대 하한
     *
     * @scenario case=service_review
     *
     * @effects core_floor_is_read_from_constraint
     *
     * @return void 반환값 없음
     */
    #[DataProvider('baseCoreProvider')]
    public function test_base_core(string $constraint, ?string $expected): void
    {
        $this->assertSame($expected, TemplateCompatibilityService::baseCore($constraint));
    }

    /**
     * 결과는 무거운 수준부터 나온다.
     *
     * @scenario case=service_defect
     *
     * @effects items_are_sorted_by_level
     *
     * @return void 반환값 없음
     */
    public function test_items_are_sorted_by_level(): void
    {
        $parts = self::clean();
        $parts['manifest']['features'] = [];
        $parts['manifest']['g7_version'] = '>=7.0.0';
        $parts['layouts']['screen'] = [true, ['components' => [['type' => 'basic', 'name' => 'Gone', 'actions' => [['handler' => 'showToast']]]]]];

        $levels = array_values(array_unique(array_column($this->inspect($parts)['items'], 'level')));
        $this->assertSame(['error', 'warning', 'notice', 'review'], $levels);
    }
}
