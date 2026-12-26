<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\User;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AuthBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Http\Requests\User\UserMemberGradeHistoryRequest;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeUserService;

/**
 * 마이페이지 내 등급 API
 */
class UserMemberGradeController extends AuthBaseController
{
    /**
     * @param  MemberGradeUserService  $service  고객용 등급 서비스
     */
    public function __construct(private readonly MemberGradeUserService $service)
    {
        parent::__construct();
    }

    /**
     * 내 등급 요약.
     *
     * @return JsonResponse 응답
     */
    public function show(): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->summary((int) Auth::id()));
    }

    /**
     * 내 등급 이력.
     *
     * @param  UserMemberGradeHistoryRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function history(UserMemberGradeHistoryRequest $request): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->history((int) Auth::id(), (int) ($request->validated('per_page') ?? 20)));
    }
}
