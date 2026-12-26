<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Validation;

use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 「다른 칸을 이렇게 골랐으면 필수」 규칙의 안내 — 내부 값(member·limited·custom …)이 아니라 무엇을 할지 화면 말로 알린다.
 */
class ConditionalRequiredMessageTest extends ModuleTestCase
{
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/';

    /**
     * 관리자 저장 네 곳의 조건부 필수 안내가 화면 말로 나온다.
     *
     * @scenario form=all_admin_forms
     *
     * @effects conditional_required_message_uses_screen_words
     *
     * @return void 반환값 없음
     */
    public function test_conditional_required_messages_use_screen_words(): void
    {
        $period = ['period_mode' => 'custom'];
        $cases = [
            ['personal-payments', ['recipient_type' => 'member'], ['user_uuid' => '회원을 선택해 주세요.']],
            ['time-sales', [
                'quota_mode' => 'limited',
                'products' => [['product_id' => 1]],
                'grade_rates' => [['grade_id' => 1, 'discount_type' => 'fixed'], ['grade_id' => 1, 'discount_type' => 'rate']],
            ], [
                'products.0.quota' => '한정 수량을 입력해 주세요.',
                'grade_rates.0.amount' => '할인액을 입력해 주세요.',
                'grade_rates.1.rate' => '할인율을 입력해 주세요.',
            ]],
            ['exhibitions', ['discount' => $period, 'sections' => [['discount' => $period]]], [
                'discount.starts_at' => '할인 시작 일시를 입력해 주세요.',
                'discount.ends_at' => '할인 종료 일시를 입력해 주세요.',
                'sections.0.discount.starts_at' => '할인 시작 일시를 입력해 주세요.',
                'sections.0.discount.ends_at' => '할인 종료 일시를 입력해 주세요.',
            ]],
            ['member-grades', ['shipping_benefit_type' => 'threshold'], ['shipping_benefit_threshold' => '배송비 무료 기준 금액을 입력해 주세요.']],
        ];
        $admin = $this->createAdminUser([
            'sirsoft-ecommerce.personal-payments.update', 'sirsoft-ecommerce.time-sales.create',
            'sirsoft-ecommerce.exhibitions.create', 'sirsoft-ecommerce.member-grades.update',
        ]);

        foreach ($cases as [$path, $payload, $expected]) {
            $errors = $this->actingAs($admin)->withHeader('Accept-Language', 'ko')->postJson(self::BASE.$path, $payload)
                ->assertStatus(422)->json('errors');
            foreach ($expected as $field => $message) {
                $this->assertSame([$message], $errors[$field] ?? null, $path.' '.$field);
            }
        }
    }
}
