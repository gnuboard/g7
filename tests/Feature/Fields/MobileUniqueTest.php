<?php

namespace Tests\Feature\Fields;

use App\Fields\FieldRegistry;
use App\Fields\FieldSet;
use App\Models\FieldDefinition;
use App\Models\User;
use App\Services\AuthService;
use App\Services\MobilePolicyService;
use Database\Seeders\CoreFieldDefinitionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\PasswordPolicyFixtures;
use Tests\TestCase;

/**
 * 휴대폰 중복 금지(회원 항목 「휴대폰」의 중복 금지, 7.2.2)를 고정합니다.
 *
 * 휴대폰은 회원 행에 저장하는 코어 항목이라 항목 엔진의 값 테이블 중복 판정이 닿지 않았다. 켜면 회원을 저장하는 모든
 * 경로가 같은 판정(숫자만 비교)을 쓰고, unique 인덱스가 판정과 저장 사이의 경합을 막는지 본다.
 */
class MobileUniqueTest extends TestCase
{
    use DatabaseTransactions;
    use PasswordPolicyFixtures;

    /** 관리자 토큰 */
    private string $token;

    /** 고유 접미어 */
    private string $suffix;

    /**
     * 회원 항목을 깔고 휴대폰을 가입 화면에 보이게 한 뒤 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CoreFieldDefinitionSeeder::class);
        FieldDefinition::query()->where('field_set', FieldSet::CORE_USER)->where('key', 'mobile')
            ->update(['enabled' => true, 'show_on_signup' => true, 'required' => false]);
        $this->suffix = Str::lower(Str::random(6));
        $this->token = $this->issueToken($this->makeAdmin(['email' => "i935-mu-admin-{$this->suffix}@example.com"]));
        $this->setSecurity(['registration_enabled' => true, 'register_rate_limit_per_minute' => 1000]);
    }

    /**
     * 휴대폰 항목 정의를 반환합니다.
     *
     * @param  string  $key  항목 키
     * @return FieldDefinition 항목
     */
    private function definition(string $key = 'mobile'): FieldDefinition
    {
        return FieldDefinition::query()->where('field_set', FieldSet::CORE_USER)->where('key', $key)->firstOrFail();
    }

    /**
     * 휴대폰 항목의 중복 금지를 화면과 같은 API 로 바꿉니다.
     *
     * @param  bool  $unique  켤지
     * @param  string  $key  항목 키
     * @return TestResponse 응답
     */
    private function toggleUnique(bool $unique, string $key = 'mobile')
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->token)->putJson('/api/admin/field-sets/core.user/fields/'.$this->definition($key)->id, [
            'constraints' => ['unique' => $unique],
        ]);
    }

    /**
     * 회원을 만듭니다 (휴대폰 지정).
     *
     * @param  string  $local  메일 앞부분
     * @param  string|null  $mobile  휴대폰
     * @return User 회원
     */
    private function member(string $local, ?string $mobile): User
    {
        return $this->makeMember(['email' => "i935-mu-{$local}-{$this->suffix}@example.com", 'mobile' => $mobile]);
    }

    /**
     * 기존 중복이 있으면 켜지 않고 쌍 수를 알려 주며, 정리하면 켜지고 키가 채워지고, 끄면 비워집니다.
     *
     * @return void 반환값 없음
     *
     * @scenario mobile_unique=off|on
     *
     * @effects mobile_unique_enable_rejects_existing_duplicates, mobile_unique_enable_fills_keys_and_disable_clears
     */
    public function test_enable_rejects_duplicates_then_fills_and_clears_keys(): void
    {
        $a = $this->member('a', '010-9350-0001');
        $b = $this->member('b', '01093500001');
        $c = $this->member('c', '010-9350-0002');

        $response = $this->toggleUnique(true);
        $response->assertStatus(422)->assertJsonValidationErrors(['constraints.unique']);
        $this->assertStringContainsString('1', $response->json('errors')['constraints.unique'][0]);
        $this->assertFalse((bool) $this->definition()->fresh()->constraint('unique', false), '거부된 요청이 중복 금지를 켰습니다.');

        $b->forceFill(['mobile' => null])->save();

        $this->toggleUnique(true)->assertOk();
        $this->assertTrue((bool) $this->definition()->fresh()->constraint('unique', false));
        $this->assertSame('01093500001', $a->fresh()->mobile_unique_key);
        $this->assertSame('01093500002', $c->fresh()->mobile_unique_key);
        $this->assertNull($b->fresh()->mobile_unique_key);

        $this->toggleUnique(false)->assertOk();
        $this->assertSame(0, DB::table('users')->whereNotNull('mobile_unique_key')->count());
    }

    /**
     * 켜져 있으면 가입·내 정보·관리자 추가·수정에서 숫자만 같은 번호를 거부하고, 본인 번호는 통과시킵니다.
     *
     * @return void 반환값 없음
     *
     * @scenario mobile_unique=on, path=public_signup|self_update|admin_create|admin_update_change
     *
     * @effects mobile_unique_blocks_duplicate_on_every_member_path, mobile_unique_compares_digits_only
     */
    public function test_every_member_path_rejects_duplicate_digits(): void
    {
        $owner = $this->member('owner', '010-9350-0001');
        $this->toggleUnique(true)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/register', [
            'name' => '가입자',
            'email' => "i935-mu-new-{$this->suffix}@example.com",
            'mobile' => '010 9350 0001',
            'password' => 'Iss935!policyAa1',
            'password_confirmation' => 'Iss935!policyAa1',
            'agree_terms' => true,
            'agree_privacy' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['mobile']);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->postJson('/api/admin/users', [
            'name' => '관리자 추가',
            'email' => "i935-mu-admin-new-{$this->suffix}@example.com",
            'mobile' => '01093500001',
            'password' => 'Str0ng!Passw0rd@2026',
            'password_confirmation' => 'Str0ng!Passw0rd@2026',
        ])->assertStatus(422)->assertJsonValidationErrors(['mobile']);

        $other = $this->member('other', '010-9350-0009');
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->putJson('/api/admin/users/'.$other->uuid, [
            'name' => $other->name,
            'email' => $other->email,
            'mobile' => '(010) 9350-0001',
            'role_ids' => $other->roles->pluck('id')->all(),
        ])->assertStatus(422)->assertJsonValidationErrors(['mobile']);

        // 본인 번호는 표기만 바꿔 저장해도 통과한다
        $this->app['auth']->forgetGuards();
        $this->withToken($this->issueToken($owner))->putJson('/api/me', [
            'name' => $owner->name,
            'email' => $owner->email,
            'mobile' => '01093500001',
        ])->assertOk();
        $this->assertSame('01093500001', $owner->fresh()->mobile_unique_key);

        // 다른 회원의 번호로 바꾸면 거부한다
        $this->app['auth']->forgetGuards();
        $this->withToken($this->issueToken($other))->putJson('/api/me', [
            'name' => $other->name,
            'email' => $other->email,
            'mobile' => '010-9350-0001',
        ])->assertStatus(422)->assertJsonValidationErrors(['mobile']);
    }

    /**
     * 요청 규칙을 거치지 않는 저장이 판정과 저장 사이에 같은 번호를 넣으면 unique 위반이 휴대폰 칸 검증 오류가 됩니다.
     *
     * @return void 반환값 없음
     *
     * @scenario mobile_unique=on, path=register_direct
     *
     * @effects mobile_unique_race_becomes_validation_error
     */
    public function test_race_on_save_becomes_validation_error(): void
    {
        $this->member('first', '010-9350-0005');
        $this->toggleUnique(true)->assertOk();

        try {
            app(AuthService::class)->register([
                'name' => '경합 가입',
                'email' => "i935-mu-race-{$this->suffix}@example.com",
                'mobile' => '01093500005',
            ], ['issue_token' => false, 'record_consents' => false]);
            $this->fail('같은 휴대폰 번호의 두 번째 가입이 저장되었습니다.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mobile', $e->errors());
        }

        $this->assertFalse(User::query()->where('email', "i935-mu-race-{$this->suffix}@example.com")->exists());
        $this->assertTrue(app(MobilePolicyService::class)->uniqueEnabled());
    }

    /**
     * 회원 저장이 항목 목록의 요청 단위 기억을 미리 채우지 않고, 저장된 중복 금지 켬·끔을 매번 새로 읽습니다.
     *
     * 회원 저장마다 중복 금지 여부를 항목 레지스트리로 읽으면 그 집합 결과가 저장소의 요청·작업 단위 기억(memo)에 남는다 —
     * 같은 요청·작업 안에서 뒤에 생긴 항목이 목록에 보이지 않고(쇼핑몰 생일 항목 후보가 비었다), 그 사이 다른 곳에서 바뀐
     * 켬·끔도 놓친다.
     *
     * @return void 반환값 없음
     *
     * @scenario mobile_unique=off|on, path=model_save
     *
     * @effects mobile_unique_check_reads_fresh_without_warming_field_memo
     */
    public function test_member_save_neither_warms_field_memo_nor_keeps_stale_unique_flag(): void
    {
        $this->member('memo-a', null);
        $this->member('memo-b', '010-9350-0011');

        $late = FieldDefinition::query()->create([
            'field_set' => FieldSet::CORE_USER,
            'key' => 'i935_late_'.$this->suffix,
            'source_type' => 'custom',
            'source_identifier' => 'custom',
            'type' => 'text',
            'storage' => FieldDefinition::STORAGE_VALUE,
            'name' => ['ko' => '늦게 만든 항목', 'en' => 'Late field'],
            'enabled' => true,
            'sort_order' => 990,
        ]);
        $keys = app(FieldRegistry::class)->forSet(FieldSet::CORE_USER)->pluck('key')->all();
        $this->assertContains($late->key, $keys, '회원 저장이 항목 목록 기억을 미리 채워 뒤에 만든 항목이 보이지 않습니다.');

        // 위 조회로 기억이 찬 뒤, 기억을 거치지 않는 저장(다른 프로세스의 변경과 같다)으로 중복 금지를 켠다
        $mobile = $this->definition();
        FieldDefinition::query()->whereKey($mobile->id)->update([
            'constraints' => json_encode(array_merge((array) $mobile->constraints, ['unique' => true])),
        ]);

        $after = $this->member('memo-c', '010-9350-0012');
        $this->assertSame('01093500012', $after->fresh()->mobile_unique_key, '중복 금지 켬을 낡은 기억으로 판정해 키를 비웠습니다.');
    }

    /**
     * 휴대폰 밖의 코어 회원 행 항목은 지금처럼 중복 금지를 켤 수 없고, 응답도 지원하지 않는다고 알립니다.
     *
     * @return void 반환값 없음
     *
     * @effects other_core_column_fields_keep_unique_locked
     */
    public function test_other_core_column_fields_keep_unique_locked(): void
    {
        $this->toggleUnique(true, 'phone')->assertOk();
        $this->assertFalse((bool) $this->definition('phone')->fresh()->constraint('unique', false));

        $this->app['auth']->forgetGuards();
        $byKey = collect($this->withToken($this->token)->getJson('/api/admin/field-sets/core.user/fields')->assertOk()->json('data.fields'))->keyBy('key');
        $this->assertTrue((bool) ($byKey['mobile']['supports']['unique'] ?? false), '휴대폰 편집 창의 중복 금지 칸이 열려야 합니다.');
        $this->assertFalse((bool) ($byKey['phone']['supports']['unique'] ?? true), '전화번호 칸은 지금처럼 잠겨 있어야 합니다.');
    }
}
