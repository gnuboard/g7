<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Http\Requests\Auth\CheckAvailabilityRequest;
use App\Models\User;
use App\Services\AuthService;
use App\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;

/**
 * 가입·정보 수정 화면의 실시간 중복 확인 (7.2.2).
 *
 * 토큰이 있으면(선택 인증) 본인 값을 빼고 판정한다. 비로그인 호출은 공개 가입이 닫혀 있으면 403 이다 — 가입 화면이
 * 없는 사이트에서 회원 존재 조회 통로로 쓰이지 않게 한다. 대량 조회는 라우트 리미터(`auth-register-check`)가 막는다.
 *
 * @since 7.2.2
 */
class AvailabilityController extends PublicBaseController
{
    /**
     * @param  AvailabilityService  $availability  판정 서비스
     * @param  AuthService  $auth  인증 서비스 (공개 가입 열림 판정)
     */
    public function __construct(
        private AvailabilityService $availability,
        private AuthService $auth,
    ) {
        parent::__construct();
    }

    /**
     * 값을 쓸 수 있는지 알려 줍니다.
     *
     * @param  CheckAvailabilityRequest  $request  요청
     * @return JsonResponse `data: {field, available, reason, message}`
     */
    public function check(CheckAvailabilityRequest $request): JsonResponse
    {
        $self = $request->user();
        $self = $self instanceof User ? $self : null;

        if ($self === null && ! $this->auth->isSelfRegistrationOpen()) {
            return $this->forbidden('auth.registration_disabled');
        }

        $result = $this->availability->check(
            (string) $request->validated('field'),
            (string) $request->validated('value'),
            $self,
        );

        return $this->success('auth.availability.checked', $result);
    }
}
