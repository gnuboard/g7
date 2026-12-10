<?php

namespace Tests\Unit\Extension;

use App\Contracts\Extension\HookPayloadInterface;
use App\Enums\ContentMediaKind;
use App\Extension\HookArgumentSerializer;
use App\Jobs\DispatchHookListenerJob;
use App\Models\User;
use App\Support\ContentMedia\ContentMediaContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * HookArgumentSerializer 테스트
 *
 * 훅 인자의 직렬화/역직렬화를 검증합니다.
 */
class HookArgumentSerializerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 스칼라 값이 그대로 직렬화/역직렬화되는지 검증합니다.
     *
     * @scenario value=scalar
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_scalar_values_pass_through(): void
    {
        $args = ['hello', 123, 45.6, true, null];
        $serialized = HookArgumentSerializer::serialize($args);
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertEquals($args, $deserialized);
    }

    /**
     * 배열이 재귀적으로 직렬화/역직렬화되는지 검증합니다.
     *
     * @scenario value=array
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_nested_arrays_are_serialized_recursively(): void
    {
        $args = [['key' => 'value', 'nested' => ['a' => 1, 'b' => 2]]];
        $serialized = HookArgumentSerializer::serialize($args);
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertEquals($args, $deserialized);
    }

    /**
     * Eloquent Model이 클래스명 + PK로 직렬화되고 DB에서 복원되는지 검증합니다.
     *
     * @scenario value=model
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_eloquent_model_serialization(): void
    {
        $user = User::factory()->create(['name' => 'TestUser']);

        $serialized = HookArgumentSerializer::serialize([$user]);

        // 직렬화 결과에 마커와 클래스명, ID 포함
        $this->assertTrue($serialized[0]['__hook_model__']);
        $this->assertEquals(User::class, $serialized[0]['class']);
        $this->assertEquals($user->id, $serialized[0]['id']);

        // 역직렬화 시 DB에서 조회하여 복원
        $deserialized = HookArgumentSerializer::deserialize($serialized);
        $this->assertInstanceOf(User::class, $deserialized[0]);
        $this->assertEquals($user->id, $deserialized[0]->id);
    }

    /**
     * Collection이 직렬화/역직렬화되는지 검증합니다.
     *
     * @scenario value=collection
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_collection_serialization(): void
    {
        $collection = collect(['a', 'b', 'c']);
        $serialized = HookArgumentSerializer::serialize([$collection]);

        $this->assertTrue($serialized[0]['__hook_collection__']);

        $deserialized = HookArgumentSerializer::deserialize($serialized);
        $this->assertInstanceOf(Collection::class, $deserialized[0]);
        $this->assertEquals(['a', 'b', 'c'], $deserialized[0]->all());
    }

    /**
     * Closure 등 직렬화 불가 객체가 null로 대체되는지 검증합니다.
     *
     * @scenario value=closure
     *
     * @effects unserializable_argument_becomes_null_with_warning
     *
     * @return void 반환값 없음
     */
    public function test_non_serializable_objects_become_null(): void
    {
        $closure = function () {
            return 'test';
        };
        $serialized = HookArgumentSerializer::serialize([$closure]);

        $this->assertNull($serialized[0]);
    }

    /**
     * 혼합 인자 배열이 올바르게 처리되는지 검증합니다.
     *
     * @scenario value=array
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_mixed_arguments(): void
    {
        $user = User::factory()->create();

        $args = ['action_name', $user, ['extra' => 'data'], 42];
        $serialized = HookArgumentSerializer::serialize($args);
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertEquals('action_name', $deserialized[0]);
        $this->assertInstanceOf(User::class, $deserialized[1]);
        $this->assertEquals($user->id, $deserialized[1]->id);
        $this->assertEquals(['extra' => 'data'], $deserialized[2]);
        $this->assertEquals(42, $deserialized[3]);
    }

    /**
     * Backed Enum (string) 이 직렬화/역직렬화되는지 검증합니다.
     *
     * 회귀 차단:
     * 큐 디스패치된 hook listener 가 enum 인자를 받을 때 deserialize 가 null 로 떨어져
     * TypeError 발생 (예: OrderActivityLogListener::handleOrderOptionAfterStatusChange 의
     * OrderStatusEnum 인자). HookArgumentSerializer 가 BackedEnum 을 처리하지 않는 사각지대.
     *
     * @scenario value=enum
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_backed_string_enum_serialization(): void
    {
        $enum = HookSerializerStringBackedEnumFixture::ACTIVE;

        $serialized = HookArgumentSerializer::serialize([$enum]);

        $this->assertTrue($serialized[0]['__hook_enum__']);
        $this->assertSame(HookSerializerStringBackedEnumFixture::class, $serialized[0]['class']);
        $this->assertSame('active', $serialized[0]['value']);

        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertInstanceOf(HookSerializerStringBackedEnumFixture::class, $deserialized[0]);
        $this->assertSame(HookSerializerStringBackedEnumFixture::ACTIVE, $deserialized[0]);
    }

    /**
     * Backed Enum (int) 이 직렬화/역직렬화되는지 검증합니다.
     *
     * @scenario value=enum
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_backed_int_enum_serialization(): void
    {
        $enum = HookSerializerIntBackedEnumFixture::HIGH;

        $serialized = HookArgumentSerializer::serialize([$enum]);
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertSame(HookSerializerIntBackedEnumFixture::HIGH, $deserialized[0]);
    }

    /**
     * Pure (Unit) Enum 이 직렬화/역직렬화되는지 검증합니다.
     *
     * @scenario value=enum
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_unit_enum_serialization(): void
    {
        $enum = HookSerializerUnitEnumFixture::FIRST;

        $serialized = HookArgumentSerializer::serialize([$enum]);
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertSame(HookSerializerUnitEnumFixture::FIRST, $deserialized[0]);
    }

    /**
     * Hard delete 된 모델도 deserialize 시 attributes 스냅샷으로 in-memory 복원되는지 검증.
     *
     * 회귀 차단:
     * Order/Product 등 hard-delete 후 after_delete 훅이 큐 워커에서 dispatch 될 때
     * find($id) 가 null 반환 → listener TypeError. SoftDeletes 처리(40d98e2a7) 의 사각지대.
     * 직렬화 시 attributes 도 함께 저장하고, find() 가 null 이면 attributes 로 모델 재생성.
     *
     * @scenario value=model
     *
     * @effects hard_deleted_model_restored_from_attributes
     *
     * @return void 반환값 없음
     */
    public function test_hard_deleted_model_restores_via_attributes_snapshot(): void
    {
        $user = User::factory()->create(['name' => 'TestUser', 'email' => 'snap@test.local']);

        // 직렬화 시 user 가 살아있는 상태에서 attributes 캡처
        $serialized = HookArgumentSerializer::serialize([$user]);

        // attributes 가 직렬화 결과에 포함되어 있는지 확인
        $this->assertArrayHasKey('attributes', $serialized[0]);
        $this->assertSame('TestUser', $serialized[0]['attributes']['name']);

        // 모델을 hard delete 하여 DB 에서 제거
        $userId = $user->id;
        $user->forceDelete();

        $this->assertNull(User::find($userId), '실제로 삭제되어 find 결과 null');

        // 역직렬화: find 가 null 이지만 attributes snapshot 으로 복원되어야 함
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertInstanceOf(User::class, $deserialized[0], 'hard-deleted 모델도 in-memory 복원');
        $this->assertSame('TestUser', $deserialized[0]->name);
        $this->assertSame('snap@test.local', $deserialized[0]->email);
        $this->assertSame($userId, $deserialized[0]->id);
        $this->assertFalse($deserialized[0]->exists, 'in-memory 복원이므로 exists=false');
    }

    /**
     * 혼합 인자 배열에 enum 이 포함되어 정상 통과하는지 검증.
     *
     * @scenario value=enum
     *
     * @effects hook_argument_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_mixed_arguments_including_enum(): void
    {
        $user = User::factory()->create();

        $args = [$user, HookSerializerStringBackedEnumFixture::ACTIVE, 'note'];

        $serialized = HookArgumentSerializer::serialize($args);
        $deserialized = HookArgumentSerializer::deserialize($serialized);

        $this->assertInstanceOf(User::class, $deserialized[0]);
        $this->assertSame(HookSerializerStringBackedEnumFixture::ACTIVE, $deserialized[1]);
        $this->assertSame('note', $deserialized[2]);
    }

    /**
     * 날짜 값(Carbon·CarbonImmutable·DateTime)이 큐를 거쳐도 같은 시각·시간대·클래스로 돌아온다.
     *
     * 예전에는 직렬화 불가 객체로 취급돼 null 로 바뀌고 경고 로그가 남았다 — 가입 훅의 registration_time,
     * 약관 동의 시각 등이 큐 리스너에서 비어 보였다(공개 #138 후속 전수 점검 11번 ②).
     *
     * @scenario value=datetime
     *
     * @effects date_argument_round_trips_with_class_and_timezone
     *
     * @return void 반환값 없음
     */
    public function test_date_values_round_trip_through_queue(): void
    {
        $carbon = Carbon::parse('2026-09-29 13:45:10.123456', 'Asia/Seoul');
        $immutable = CarbonImmutable::parse('2026-01-02 03:04:05', 'UTC');
        $native = new \DateTimeImmutable('2025-12-31 23:59:59', new \DateTimeZone('Asia/Tokyo'));

        $restored = HookArgumentSerializer::deserialize(
            json_decode(json_encode(HookArgumentSerializer::serialize([$carbon, ['at' => $immutable], $native])), true)
        );

        $this->assertInstanceOf(Carbon::class, $restored[0]);
        $this->assertSame($carbon->format('Y-m-d H:i:s.u P'), $restored[0]->format('Y-m-d H:i:s.u P'));
        $this->assertInstanceOf(CarbonImmutable::class, $restored[1]['at']);
        $this->assertTrue($immutable->equalTo($restored[1]['at']));
        $this->assertInstanceOf(\DateTimeImmutable::class, $restored[2]);
        $this->assertSame($native->format(DATE_ATOM), $restored[2]->format(DATE_ATOM));
    }

    /**
     * HookPayloadInterface 를 구현한 공개 DTO 는 `__hook_payload__` 표식으로 JSON 왕복 뒤 같은 값의 객체로 되살아난다.
     * 배열 안 DTO 목록·DTO 안 enum·중첩 DTO 도 왕복하고, 비회원 소유 증명 해시는 싣지 않는다(공개 #174).
     *
     * @scenario value=hook_payload
     *
     * @effects hook_payload_dto_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_hook_payload_dto_round_trips(): void
    {
        $context = new ContentMediaContext('module', 'sirsoft-board', 'post', 15, 'tk_abc', 'notice', 3, 'secret-hash', ContentMediaKind::Image, ['trigger' => 'admin']);
        $nested = new HookPayloadNestedFixture('outer', new HookPayloadNestedFixture('inner', null));

        $serialized = HookArgumentSerializer::serialize([$context, ['lines' => [$nested, $nested]]]);
        $this->assertSame(ContentMediaContext::class, $serialized[0]['__hook_payload__']);
        $this->assertStringNotContainsString('secret-hash', json_encode($serialized));

        $restored = HookArgumentSerializer::deserialize(json_decode(json_encode($serialized), true));

        $this->assertInstanceOf(ContentMediaContext::class, $restored[0]);
        $this->assertSame('sirsoft-board', $restored[0]->extension);
        $this->assertSame(15, $restored[0]->documentId);
        $this->assertSame('tk_abc', $restored[0]->tempKey);
        $this->assertSame(ContentMediaKind::Image, $restored[0]->kind);
        $this->assertSame(['trigger' => 'admin'], $restored[0]->extra);
        $this->assertNull($restored[0]->guestOwnerHash, '소유 증명 해시는 큐로 싣지 않는다');
        $this->assertCount(2, $restored[1]['lines']);
        $this->assertInstanceOf(HookPayloadNestedFixture::class, $restored[1]['lines'][1]);
        $this->assertSame('inner', $restored[1]['lines'][1]->child?->name);
    }

    /**
     * 위조된 클래스 이름·계약 밖 클래스·없는 클래스의 표식은 객체를 만들지 않고 null + 경고다.
     *
     * @scenario value=hook_payload
     *
     * @effects forged_hook_payload_class_restores_null
     *
     * @return void 반환값 없음
     */
    public function test_forged_or_non_contract_payload_class_restores_null(): void
    {
        NonContractPayloadFixture::$calls = 0;

        $restored = HookArgumentSerializer::deserialize([
            ['__hook_payload__' => \ArrayObject::class, 'data' => ['x' => 1]],
            ['__hook_payload__' => 'App\\Nope\\Missing', 'data' => []],
            ['__hook_payload__' => ['not-a-string'], 'data' => []],
            // 복원 메서드는 있지만 HookPayloadInterface 를 구현하지 않은 클래스 — 계약 확인이 없으면 그대로 만들어진다
            ['__hook_payload__' => NonContractPayloadFixture::class, 'data' => ['x' => 1]],
        ]);

        $this->assertSame([null, null, null, null], $restored);
        $this->assertSame(0, NonContractPayloadFixture::$calls, '계약 밖 클래스의 복원 메서드는 부르지 않는다');
    }

    /**
     * 큐 잡(DispatchHookListenerJob)이 공개 DTO 인자를 워커에서 되살려 리스너에 넘긴다 — 잡 직렬화(serialize)까지 왕복한다.
     *
     * @scenario value=hook_payload
     *
     * @effects hook_payload_dto_round_trips_through_queue
     *
     * @return void 반환값 없음
     */
    public function test_dispatch_job_delivers_restored_hook_payload(): void
    {
        HookPayloadListenerFixture::$received = null;
        $context = ContentMediaContext::module('sirsoft-board', 'post', 7)->withKind(ContentMediaKind::Image);

        $job = new DispatchHookListenerJob(
            HookPayloadListenerFixture::class,
            'handle',
            HookArgumentSerializer::serialize([$context])
        );
        $job = unserialize(serialize($job));
        $job->handle();

        $this->assertInstanceOf(ContentMediaContext::class, HookPayloadListenerFixture::$received);
        $this->assertSame(7, HookPayloadListenerFixture::$received->documentId);
        $this->assertSame(ContentMediaKind::Image, HookPayloadListenerFixture::$received->kind);
    }
}

/**
 * 공개 DTO 인자를 받는 큐 리스너 픽스처.
 */
class HookPayloadListenerFixture
{
    public static mixed $received = null;

    /**
     * 받은 인자를 기록합니다.
     *
     * @param  mixed  $context  본문 미디어 문맥
     * @return void 반환값 없음
     */
    public function handle(mixed $context): void
    {
        self::$received = $context;
    }
}

/**
 * 계약 밖 클래스 픽스처 — fromHookPayload 를 갖지만 HookPayloadInterface 를 구현하지 않는다.
 */
final class NonContractPayloadFixture
{
    /**
     * 복원 메서드 호출 수
     */
    public static int $calls = 0;

    /**
     * 표식 값으로 객체를 만듭니다(불리면 안 된다).
     *
     * @param  array<string, mixed>  $data  표식 값
     * @return static 픽스처
     */
    public static function fromHookPayload(array $data): static
    {
        self::$calls++;

        return new self;
    }
}

/**
 * 중첩 공개 DTO 왕복 확인용 픽스처.
 */
final class HookPayloadNestedFixture implements HookPayloadInterface
{
    /**
     * 이름과 안쪽 DTO 로 픽스처를 만듭니다.
     *
     * @param  string  $name  이름
     * @param  HookPayloadNestedFixture|null  $child  안쪽 DTO
     */
    public function __construct(public readonly string $name, public readonly ?HookPayloadNestedFixture $child) {}

    /**
     * 큐로 실을 값을 돌려줍니다.
     *
     * @return array<string, mixed> 값
     */
    public function toHookPayload(): array
    {
        return ['name' => $this->name, 'child' => $this->child];
    }

    /**
     * 실린 값으로 되살립니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return static 객체
     */
    public static function fromHookPayload(array $data): static
    {
        return new self((string) $data['name'], $data['child'] ?? null);
    }
}

enum HookSerializerStringBackedEnumFixture: string
{
    case ACTIVE = 'active';
    case PENDING = 'pending';
}

enum HookSerializerIntBackedEnumFixture: int
{
    case LOW = 1;
    case HIGH = 9;
}

enum HookSerializerUnitEnumFixture
{
    case FIRST;
    case SECOND;
}
