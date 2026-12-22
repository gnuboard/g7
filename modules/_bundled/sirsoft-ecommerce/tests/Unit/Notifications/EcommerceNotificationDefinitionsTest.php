<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Notifications;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\ModuleManager;
use App\Models\NotificationDefinition;
use App\Models\NotificationTemplate;
use Modules\Sirsoft\Ecommerce\Listeners\ClaimStatusNotificationListener;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\SellerOrderNotifier;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 이커머스 알림 정의 — declarative getter 패턴 테스트.
 *
 * module.php 의 `getNotificationDefinitions()` 가 SSoT 임을 검증하고,
 * 모든 알림 타입에 mail + database 채널 템플릿이 시딩되는지 확인합니다.
 */
class EcommerceNotificationDefinitionsTest extends ModuleTestCase
{
    /**
     * module.php 가 정의하는 알림 타입 목록
     *
     * @var array<int, string>
     */
    private array $expectedTypes = [
        'order_pending_deposit',
        'mileage_expiring_soon',
        // 회원 알림 (1.4.1) — 쿠폰 만료 임박·마일리지 적립/차감·부분 취소·리뷰 답글
        'coupon_expiring_soon',
        'mileage_earned',
        'mileage_deducted',
        // 마일리지 복원·소멸 (1.4.2)
        'mileage_restored',
        'mileage_expired',
        'order_partially_cancelled',
        'review_replied',
        // 리뷰 승인·반려 (1.4.3)
        'review_approved',
        'review_rejected',
        'order_confirmed',
        'order_shipped',
        'order_delivered',
        'order_completed',
        'order_cancelled',
        'new_order_admin',
        // 상품·분류에 적힌 판매자 주소 (1.4.3)
        'new_order_seller',
        'order_confirmed_admin',
        'order_completed_admin',
        'deposit_after_cancel_admin',
        'inquiry_received',
        'inquiry_replied',
        'order_custom_email',
        'identity.purpose.checkout_verification',
        'export_completed',
        'export_failed',
        // 개인결제 (1.4.3) — 고객 5종 + 운영진 2종
        'personal_payment_requested',
        'personal_payment_awaiting_deposit',
        'personal_payment_paid',
        'personal_payment_paid_admin',
        'personal_payment_refunded',
        'personal_payment_expired',
        'personal_payment_expired_admin',
        // 자동 구매확정·회원등급·타임세일 (1.5.0)
        'order_auto_confirm_notice',
        'order_auto_confirmed',
        'member_grade_promoted',
        'member_grade_demoted',
        'member_grade_demotion_notice',
        'time_sale_started',
    ];

    /**
     * 메일로만 보내는 정의 — mail + database 두 채널 규칙의 명시적 예외.
     *
     * - new_order_seller: 판매자는 회원이 아니라 이메일 주소 하나라 사이트 내 알림을 받을 수 없다.
     * - order_custom_email: 주문 상세 「고객에게 메일 보내기」. 관리자가 쓴 글을 메일로 보내는 기능이라 사이트 내 알림 짝이 없다.
     * - identity.purpose.checkout_verification: 결제 전 본인확인 인증번호 메일. 인증 메일은 메일 채널만 쓴다(본인인증 분류).
     *
     * @var array<int, string>
     */
    private const MAIL_ONLY_TYPES = [
        'new_order_seller',
        'order_custom_email',
        'identity.purpose.checkout_verification',
    ];

    /**
     * 사이트 내 알림으로만 보내는 정의 — mail + database 두 채널 규칙의 명시적 예외.
     *
     * - export_completed·export_failed: 운영자가 목록 화면에서 방금 요청한 내보내기의 결과다. 관리 화면 알림으로 충분하고,
     *   개인정보가 담길 수 있는 파일의 안내를 메일로 내보내지 않는다(파일은 관리 화면의 일회용 주소로만 받는다).
     *
     * @var array<int, string>
     */
    private const DATABASE_ONLY_TYPES = [
        'export_completed',
        'export_failed',
    ];

    /**
     * module.php::getNotificationDefinitions() 가 모든 알림 정의를 반환하는지 확인.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects module_getter_returns_every_declared_definition
     */
    public function test_module_getter_returns_all_definitions(): void
    {
        $definitions = $this->getModuleDefinitions();

        // 클레임 알림(§4-8)은 유형 × 고객 가시 상태의 곱이라 여기에 다시 열거하지 않는다 —
        // 두 벌이 되면 한쪽만 늘어난 채로 통과한다. 그 집합의 전수 검증은
        // ClaimNotificationDefinitionsTest 가 담당하고, 여기서는 개수만 합산한다.
        // 운영자 사본(접수·추가결제 완료처럼 운영자도 알아야 하는 사건)은 모듈 상수가 정하므로 같은
        // 목록을 읽어 센다 — 숫자를 적어 두면 상수가 늘 때 이 합산만 낡는다.
        $staffKeys = (new \ReflectionClassConstant(Module::class, 'STAFF_NOTIFIED_CLAIM_KEYS'))->getValue();
        $claimCount = 3; // claim_withdrawn (관리자 수신) · claim_withdrawn_on_behalf (고객 수신) · claim_partially_processed
        foreach (ClaimStatusNotificationListener::notifiableStatuses() as $keys) {
            $claimCount += count($keys) + count(array_intersect($keys, $staffKeys));
        }
        // 상태가 아닌 사건 알림(송장 등록 3종 · 선교환 회수 지연) — 목록은 리스너가 소유한다.
        $claimCount += count(ClaimStatusNotificationListener::eventNotifyHooks());

        $this->assertCount(count($this->expectedTypes) + $claimCount, $definitions);

        $types = array_column($definitions, 'type');
        foreach ($this->expectedTypes as $expected) {
            $this->assertContains($expected, $types, "알림 타입 '{$expected}' 누락");
        }
    }

    /**
     * 모든 정의의 channels 배열에 mail 과 database 모두 포함되는지 확인.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects every_definition_declares_mail_and_database_channels
     */
    public function test_all_definitions_have_both_channels(): void
    {
        foreach ($this->getModuleDefinitions() as $def) {
            if (in_array($def['type'], self::MAIL_ONLY_TYPES, true)) {
                // 예외 목록은 「메일만」 을 정확히 선언해야 한다 — 다른 채널이 붙으면 목록에서 빼고 일반 규칙을 따른다.
                $this->assertSame(['mail'], $def['channels'], "{$def['type']}: 메일 전용 정의가 다른 채널을 선언했다");

                continue;
            }
            if (in_array($def['type'], self::DATABASE_ONLY_TYPES, true)) {
                $this->assertSame(['database'], $def['channels'], "{$def['type']}: 사이트 내 알림 전용 정의가 다른 채널을 선언했다");

                continue;
            }
            $this->assertContains('mail', $def['channels'], "{$def['type']}: mail 채널 누락");
            $this->assertContains('database', $def['channels'], "{$def['type']}: database 채널 누락");
        }
    }

    /**
     * 모든 정의의 templates 배열에 mail + database 두 채널 템플릿이 존재하는지 확인.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects every_definition_has_mail_and_database_templates
     */
    public function test_all_definitions_have_both_channel_templates(): void
    {
        foreach ($this->getModuleDefinitions() as $def) {
            $channels = array_column($def['templates'], 'channel');
            if (in_array($def['type'], self::DATABASE_ONLY_TYPES, true)) {
                $this->assertSame(['database'], $channels, "{$def['type']}: 사이트 내 알림 전용 정의가 다른 채널 템플릿을 가졌다");

                continue;
            }
            $this->assertContains('mail', $channels, "{$def['type']}: mail 템플릿 누락");
            if (in_array($def['type'], self::MAIL_ONLY_TYPES, true)) {
                continue;
            }
            $this->assertContains('database', $channels, "{$def['type']}: database 템플릿 누락");
        }
    }

    /**
     * 판매자 주문 알림은 받는 곳이 이메일 주소뿐이라 메일 전용(`mail_only`)을 선언한다 — 문자 채널 확장이 문자·알림톡 템플릿을 붙이지 않는다.
     * 회원에게 가는 알림은 선언하지 않는다(문자·알림톡을 받을 수 있다).
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects seller_definition_declares_mail_only
     */
    public function test_seller_definition_declares_mail_only(): void
    {
        $definitions = array_column($this->getModuleDefinitions(), null, 'type');
        $this->assertTrue($definitions['new_order_seller']['mail_only'] ?? false);
        $this->assertArrayNotHasKey('mail_only', $definitions['order_confirmed']);
    }

    /**
     * 판매자 알림의 발송 훅은 알림을 내는 서비스의 상수와 같은 글자다 — module.php 는 업데이트 미리보기가 옛 판 클래스 위에서
     * 읽으므로 새 클래스의 상수 대신 글자로 적는다. 둘이 갈리면 알림이 발송되지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects seller_definition_hook_matches_notifier
     */
    public function test_seller_definition_hook_matches_notifier_constant(): void
    {
        $definitions = array_column($this->getModuleDefinitions(), null, 'type');
        $this->assertSame([SellerOrderNotifier::HOOK], $definitions['new_order_seller']['hooks']);
    }

    /**
     * 관계 이름은 그 관계를 쓰는 알림 모두에 맞는다 — 「작성자」 관계는 문의 답변과 후기 답변·승인·반려가 함께 쓰므로
     * 「문의 작성자」로 적으면 후기 알림의 수신자 칸에 틀린 이름이 보인다.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects relation_label_fits_every_definition
     */
    public function test_author_relation_label_fits_review_and_inquiry(): void
    {
        $users = [];
        foreach ($this->getModuleDefinitions() as $def) {
            foreach ($def['templates'] as $template) {
                foreach ($template['recipients'] ?? [] as $rule) {
                    if (($rule['relation'] ?? null) === 'author') {
                        $users[] = strtok($def['type'], '_');
                    }
                }
            }
        }
        $this->assertEqualsCanonicalizing(['inquiry', 'review'], array_values(array_unique($users)));

        foreach (['ko' => ['문의', '후기'], 'en' => ['inquiry', 'review']] as $locale => $words) {
            $label = __('sirsoft-ecommerce::messages.notification_relations.author', [], $locale);
            foreach ($words as $word) {
                $this->assertStringContainsStringIgnoringCase($word, $label, $locale);
            }
        }
    }

    /**
     * database 채널 템플릿에 ko/en subject/body 가 모두 존재하는지 확인.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=declaration
     *
     * @effects database_templates_carry_ko_and_en_subject_and_body
     */
    public function test_database_templates_have_bilingual_content(): void
    {
        foreach ($this->getModuleDefinitions() as $def) {
            if (in_array($def['type'], self::MAIL_ONLY_TYPES, true)) {
                continue;
            }
            $dbTemplate = collect($def['templates'])->firstWhere('channel', 'database');
            $this->assertNotNull($dbTemplate, "{$def['type']}: database 템플릿 없음");

            $this->assertArrayHasKey('ko', $dbTemplate['subject'], "{$def['type']}: database subject에 ko 누락");
            $this->assertArrayHasKey('en', $dbTemplate['subject'], "{$def['type']}: database subject에 en 누락");
            $this->assertArrayHasKey('ko', $dbTemplate['body'], "{$def['type']}: database body에 ko 누락");
            $this->assertArrayHasKey('en', $dbTemplate['body'], "{$def['type']}: database body에 en 누락");

            $this->assertNotEmpty($dbTemplate['subject']['ko'], "{$def['type']}: database subject(ko) 빈 값");
            $this->assertNotEmpty($dbTemplate['body']['ko'], "{$def['type']}: database body(ko) 빈 값");
        }
    }

    /**
     * NotificationSyncHelper 동기화 시 DB 에 NotificationTemplate 이 실제 생성되는지 확인.
     *
     * @return void 반환값 없음
     *
     * @scenario stage=database_sync
     *
     * @effects sync_creates_active_database_templates_in_db
     */
    public function test_sync_creates_database_templates_in_db(): void
    {
        // 기존 데이터 정리
        foreach ($this->expectedTypes as $type) {
            $definition = NotificationDefinition::where('type', $type)->first();
            if ($definition) {
                NotificationTemplate::where('definition_id', $definition->id)->delete();
                $definition->delete();
            }
        }

        // module.php SSoT 기반 동기화 (Manager activate/update 가 수행하는 것과 동일 흐름)
        $module = app(ModuleManager::class)->getModule('sirsoft-ecommerce');
        $this->assertNotNull($module, '이커머스 모듈 로드 실패');

        $helper = app(NotificationSyncHelper::class);
        foreach ($module->getNotificationDefinitions() as $data) {
            $data['extension_type'] = 'module';
            $data['extension_identifier'] = 'sirsoft-ecommerce';

            $definition = $helper->syncDefinition($data);
            foreach ($data['templates'] ?? [] as $template) {
                $helper->syncTemplate($definition->id, $template);
            }
        }

        // 검증: 각 타입에 database 채널 템플릿 존재 (메일 전용 정의는 정의 행만 확인)
        foreach ($this->expectedTypes as $type) {
            $definition = NotificationDefinition::where('type', $type)->first();
            $this->assertNotNull($definition, "정의 '{$type}' DB 미생성");
            if (in_array($type, self::MAIL_ONLY_TYPES, true)) {
                continue;
            }

            $dbTemplate = NotificationTemplate::where('definition_id', $definition->id)
                ->where('channel', 'database')
                ->first();
            $this->assertNotNull($dbTemplate, "'{$type}' database 템플릿 DB 미생성");
            // 운영진 개인결제 만료 알림은 기본 꺼짐으로 선언한다(운영자가 켜서 쓴다)
            $this->assertSame($type !== 'personal_payment_expired_admin', (bool) $dbTemplate->is_active, "'{$type}' database 템플릿 활성 상태가 선언과 다르다");
        }
    }

    /**
     * module.php::getNotificationDefinitions() 결과를 가져옵니다.
     *
     * @return array<int, array<string, mixed>> 이커머스 모듈이 선언한 알림 정의 목록
     */
    private function getModuleDefinitions(): array
    {
        $module = app(ModuleManager::class)->getModule('sirsoft-ecommerce');
        $this->assertNotNull($module, '이커머스 모듈 로드 실패');

        return $module->getNotificationDefinitions();
    }

    /**
     * 1.4.3 에 생긴 알림 셋의 채널·변수·받는 사람과, 후기 알림 메일이 꺼진 채 설치되는 것을 잠근다.
     *
     * @scenario stage=declaration
     *
     * @effects new_definitions_have_channels_variables_recipients
     *
     * @return void 반환값 없음
     */
    public function test_new_definitions_channels_variables_and_recipients(): void
    {
        $definitions = array_column($this->getModuleDefinitions(), null, 'type');
        $review = ['name', 'app_name', 'product_name', 'reviews_url', 'reviews_path', 'site_url'];
        $expected = [
            'new_order_seller' => [['mail'], 'seller', ['app_name', 'order_number', 'ordered_at', 'items_summary', 'items_total_amount', 'orderer_name', 'orderer_phone', 'recipient_name', 'recipient_phone', 'shipping_address', 'shipping_memo', 'desired_delivery_date', 'site_url'], ['mail' => true]],
            'review_approved' => [['mail', 'database'], 'author', $review, ['mail' => false, 'database' => true]],
            'review_rejected' => [['mail', 'database'], 'author', [...$review, 'reject_reason'], ['mail' => false, 'database' => true]],
        ];

        foreach ($expected as $type => [$channels, $relation, $variables, $active]) {
            $definition = $definitions[$type];
            $this->assertSame($channels, $definition['channels'], $type);
            $this->assertEqualsCanonicalizing($variables, array_column($definition['variables'], 'key'), $type);
            foreach ($definition['templates'] as $template) {
                $this->assertSame([['type' => 'related_user', 'relation' => $relation]], $template['recipients'], $type);
                $this->assertSame($active[$template['channel']], $template['is_active'] ?? true, "{$type} {$template['channel']}");
            }
        }
    }

    /**
     * 이미 쓰던 몰을 업그레이드하면 운영자가 고친 메일 본문은 그대로 두고, 손대지 않은 본문과 쓸 수 있는 변수 목록만 새 선언(판매가 할인 안내)으로 바뀐다.
     *
     * @effects sale_discount_note_sync_keeps_customized_templates
     *
     * @return void 반환값 없음
     */
    public function test_sale_discount_note_reaches_existing_site_without_touching_customized_template(): void
    {
        $helper = app(NotificationSyncHelper::class);
        $declared = collect($this->getModuleDefinitions())->keyBy('type')->only(['order_confirmed', 'order_completed']);
        $templates = [];
        foreach ($declared as $type => $data) {
            $data += ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce'];
            $old = $data;
            $old['variables'] = array_values(array_filter($data['variables'], fn ($v) => ! str_starts_with($v['key'], 'sale_discount')));
            $definition = $helper->syncDefinition($old);
            $mail = collect($data['templates'])->firstWhere('channel', 'mail');
            $mail['body'] = array_map(fn ($body) => str_replace('{sale_discount_note}', '', $body), $mail['body']);
            $templates[$type] = $helper->syncTemplate($definition->id, $mail);
        }
        $mine = ['ko' => '<p>우리 가게 문구 {total_amount}</p>', 'en' => '<p>Our wording {total_amount}</p>'];
        $templates['order_confirmed']->fresh()->update(['body' => $mine]);

        foreach ($declared as $data) {
            $definition = $helper->syncDefinition($data + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce']);
            $helper->syncTemplate($definition->id, collect($data['templates'])->firstWhere('channel', 'mail'));
            $this->assertContains('sale_discount_note', array_column($definition->fresh()->variables, 'key'));
        }

        $this->assertSame($mine, $templates['order_confirmed']->fresh()->body, '운영자가 고친 본문은 그대로');
        $this->assertStringContainsString('{total_amount}{sale_discount_note}', $templates['order_completed']->fresh()->body['ko'], '손대지 않은 본문은 새 문구');
    }
}
