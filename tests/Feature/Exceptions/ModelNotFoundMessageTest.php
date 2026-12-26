<?php

namespace Tests\Feature\Exceptions;

use Tests\TestCase;

/**
 * 없는 대상의 API 404 응답 — 내부 모델 이름과 조회 문구를 내보내지 않는다.
 */
class ModelNotFoundMessageTest extends TestCase
{
    /**
     * 라우트 모델 바인딩이 대상을 찾지 못하면 번역된 안내만 답한다.
     *
     * @effects missing_model_message_hides_internal_class
     *
     * @return void 반환값 없음
     */
    public function test_missing_model_response_hides_internal_class_name(): void
    {
        $response = $this->postJson(
            '/api/identity/challenges/00000000-0000-4000-8000-000000000000/verify',
            ['token' => 'x'],
            ['Accept-Language' => 'ko'],
        );

        $response->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('common.not_found', [], 'ko'));
        $this->assertStringNotContainsString('IdentityVerificationLog', $response->getContent());
    }
}
