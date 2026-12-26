<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Admin;

use App\Helpers\PermissionHelper;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Http\Requests\Menu\UploadMenuIconRequest;
use App\Services\MenuIconService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Exceptions\MemberGradeException;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\AssignMemberGradeRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\DeleteMemberGradeRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\MemberGradeListRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\MemberGradePendingDecisionRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\ReorderMemberGradesRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreMemberGradeRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UpdateMemberGradePolicyRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\UpdateMemberGradeRequest;
use Modules\Sirsoft\Ecommerce\Http\Resources\MemberGradePolicyResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\MemberGradeResource;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeUserService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\ZeroPriceDiscountChecker;

/**
 * 관리자 회원등급 API
 *
 * 등급 CRUD·순서, 등급별 회원 표, 수동 지정, 변경 대기 승인·반려, 정책, 「지금 산정」, 회원 상세 등급 탭.
 */
class MemberGradeController extends AdminBaseController
{
    /**
     * @param  MemberGradeAdminService  $service  회원등급 관리 서비스
     * @param  ZeroPriceDiscountChecker  $zeroPriceChecker  0원 할인 판정
     */
    public function __construct(
        private readonly MemberGradeAdminService $service,
        private readonly ZeroPriceDiscountChecker $zeroPriceChecker,
    ) {
        parent::__construct();
    }

    /**
     * 등급 목록 (회원 수 포함).
     *
     * @return JsonResponse 응답
     */
    public function index(): JsonResponse
    {
        $user = $this->getCurrentUser();

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', [
            'data' => MemberGradeResource::collection($this->service->listWithCounts())->resolve(),
            'max' => (int) config('sirsoft-ecommerce.limits.member_grades_max', 10),
            'pending_count' => $this->service->pending(['per_page' => 1])->total(),
            'abilities' => [
                'can_update' => PermissionHelper::check('sirsoft-ecommerce.member-grades.update', $user),
                'can_assign' => PermissionHelper::check('sirsoft-ecommerce.member-grade-assignments.update', $user),
                // [내보내기] — 내보내기 요청 권한 + 회원 등급 현황 읽기 권한(내보내기 유형의 readPermission)
                'can_export' => PermissionHelper::check('sirsoft-ecommerce.exports.create', $user)
                    && PermissionHelper::check('sirsoft-ecommerce.member-grade-assignments.read', $user),
            ],
        ]);
    }

    /**
     * 대시보드 「등급 산정 예정·변경 대기」 카드 — 다음 산정일·승급·강등 예정·승인 대기 회원 수.
     *
     * @return JsonResponse 응답
     */
    public function schedule(): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->scheduleSummary());
    }

    /**
     * 현황 탭 — 등급별 회원 수·최근 12개월 등급별 확정 매출·판매가 할인액.
     *
     * @return JsonResponse 응답
     */
    public function stats(): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->stats()));
    }

    /**
     * 등급 하나.
     *
     * @param  int  $id  등급 ID
     * @return JsonResponse 응답
     */
    public function show(int $id): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', new MemberGradeResource($this->service->find($id))));
    }

    /**
     * 등급 생성.
     *
     * @param  StoreMemberGradeRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function store(StoreMemberGradeRequest $request): JsonResponse
    {
        return $this->zeroPriceWarning($request)
            ?? $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.created', new MemberGradeResource($this->service->create(Arr::except($request->validated(), 'zero_price_check'))), 201));
    }

    /**
     * 배지 아이콘 업로드 (계획 V14, 부록 C-8).
     *
     * 코어 메뉴 아이콘과 같은 검증(`UploadMenuIconRequest`: PNG·JPG·WEBP·SVG, 1MB)과 처리(`MenuIconService::upload()` —
     * SVG 는 정화한 인라인 값, 그 밖은 첨부)를 쓴다. 이 서비스는 메뉴와 묶이지 않는다(첨부 묶기는 메뉴 저장의 별도 단계).
     * 응답의 `icon_spec` 을 폼이 `badge_icon_spec` 으로 그대로 저장한다.
     *
     * @param  UploadMenuIconRequest  $request  요청(파일 `file`)
     * @param  MenuIconService  $icons  코어 아이콘 서비스
     * @return JsonResponse 응답 (`icon_spec`)
     */
    public function uploadIcon(UploadMenuIconRequest $request, MenuIconService $icons): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.icon_uploaded', ['icon_spec' => $icons->upload($request->file('file'))], 201));
    }

    /**
     * 등급 수정.
     *
     * @param  UpdateMemberGradeRequest  $request  요청
     * @param  int  $id  등급 ID
     * @return JsonResponse 응답
     */
    public function update(UpdateMemberGradeRequest $request, int $id): JsonResponse
    {
        return $this->zeroPriceWarning($request)
            ?? $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.updated', new MemberGradeResource($this->service->update($this->service->find($id), Arr::except($request->validated(), 'zero_price_check')))));
    }

    /**
     * 등급 삭제 (소속 회원 이동).
     *
     * @param  DeleteMemberGradeRequest  $request  요청
     * @param  int  $id  등급 ID
     * @return JsonResponse 응답
     */
    public function destroy(DeleteMemberGradeRequest $request, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $id) {
            $moveTo = $request->validated('move_to_grade_id');
            $this->service->delete($this->service->find($id), $moveTo !== null ? (int) $moveTo : null, Auth::id());

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.deleted');
        });
    }

    /**
     * 등급 순서 변경.
     *
     * @param  ReorderMemberGradesRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function reorder(ReorderMemberGradesRequest $request): JsonResponse
    {
        $this->service->reorder(array_map('intval', $request->validated('ids')));

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.reordered', ['data' => MemberGradeResource::collection($this->service->listWithCounts())->resolve()]);
    }

    /**
     * 등급별 회원 표.
     *
     * @param  MemberGradeListRequest  $request  요청
     * @param  int  $id  등급 ID
     * @return JsonResponse 응답
     */
    public function members(MemberGradeListRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->members($this->service->find($id), $request->validated())));
    }

    /**
     * 수동 지정.
     *
     * @param  AssignMemberGradeRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function assign(AssignMemberGradeRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            $data = $request->validated();
            $count = $this->service->assign(
                array_map('intval', $data['user_ids']),
                $this->service->find((int) $data['grade_id']),
                (bool) ($data['lock'] ?? false),
                $data['locked_until'] ?? null,
                (string) $data['reason'],
                Auth::id()
            );

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.assigned', ['count' => $count], 200, ['count' => $count]);
        });
    }

    /**
     * 변경 대기 목록.
     *
     * @param  MemberGradeListRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function pending(MemberGradeListRequest $request): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->pending($request->validated()));
    }

    /**
     * 대기 승인.
     *
     * @param  MemberGradePendingDecisionRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function approve(MemberGradePendingDecisionRequest $request): JsonResponse
    {
        $count = $this->service->approve(array_map('intval', $request->validated('ids')), $request->validated('reason'), Auth::id());

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.approved', ['count' => $count], 200, ['count' => $count]);
    }

    /**
     * 대기 반려.
     *
     * @param  MemberGradePendingDecisionRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function reject(MemberGradePendingDecisionRequest $request): JsonResponse
    {
        $count = $this->service->reject(array_map('intval', $request->validated('ids')), $request->validated('reason'), Auth::id());

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.rejected', ['count' => $count], 200, ['count' => $count]);
    }

    /**
     * 등급 정책 조회.
     *
     * @param  MemberGradePolicy  $policy  정책
     * @return JsonResponse 응답
     */
    public function policy(MemberGradePolicy $policy): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', [
            'policy' => (new MemberGradePolicyResource($policy->all()))->resolve(),
            // audit:allow datetime-display-user-timezone reason: 다음 산정일은 사이트 시간대 달력 날짜(policy->nextEvaluationDate) — 시각 없는 날짜라 보는 사람 시간대로 옮기지 않는다
            'next_evaluation_date' => $policy->nextEvaluationDate()->toDateString(),
            'abilities' => ['can_update' => PermissionHelper::check('sirsoft-ecommerce.member-grades.update', $this->getCurrentUser())],
        ]);
    }

    /**
     * 등급 정책 저장.
     *
     * @param  UpdateMemberGradePolicyRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function updatePolicy(UpdateMemberGradePolicyRequest $request): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.policy_saved', ['policy' => (new MemberGradePolicyResource($this->service->savePolicy($request->validated())))->resolve()]);
    }

    /**
     * 「지금 산정」 미리보기.
     *
     * @return JsonResponse 응답
     */
    public function evaluatePreview(): JsonResponse
    {
        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $this->service->previewEvaluation());
    }

    /**
     * 「지금 산정」 실행.
     *
     * @return JsonResponse 응답
     */
    public function evaluateRun(): JsonResponse
    {
        return $this->guard(fn () => ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.evaluated', $this->service->runEvaluation()));
    }

    /**
     * 「지금 산정」 진행 상태.
     *
     * @param  string  $runId  실행 ID
     * @return JsonResponse 응답
     */
    public function evaluateRunState(string $runId): JsonResponse
    {
        $state = $this->service->observedRunState($runId);
        if ($state === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'exceptions.member_grade_run_not_found', 404);
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', $state);
    }

    /**
     * 회원 상세 등급 탭 — 지금 등급·실적·대기·이력.
     *
     * 관리자 회원 상세 주소는 uuid 라 숫자 id·uuid 둘 다 받는다. 응답의 `user_id` 는 등급 변경 창이 보낼 숫자 회원 id 다.
     *
     * @param  string  $userId  회원 ID 또는 uuid
     * @param  MemberGradeUserService  $userService  고객용 등급 서비스
     * @param  MemberGradeService  $gradeService  등급 조회
     * @return JsonResponse 응답
     */
    public function userGrade(string $userId, MemberGradeUserService $userService, MemberGradeService $gradeService): JsonResponse
    {
        $resolved = $userService->resolveUserId($userId);
        if ($resolved === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'exceptions.member_grade_user_not_found', 404);
        }
        $userId = $resolved;

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.member_grade.fetched', [
            'user_id' => $userId,
            'summary' => $userService->summary($userId),
            'history' => $userService->history($userId, 20),
            'abilities' => ['can_assign' => PermissionHelper::check('sirsoft-ecommerce.member-grade-assignments.update', $this->getCurrentUser())],
        ]);
    }

    /**
     * 회원등급 예외를 응답으로 바꿉니다.
     *
     * @param  callable(): JsonResponse  $action  처리
     * @return JsonResponse 응답
     */
    private function guard(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (MemberGradeException $e) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'exceptions.'.$e->getReason(), $e->getStatus(), null, $e->getParams());
        }
    }

    /**
     * 할인으로 0원이 되는 상품이 있으면 저장하지 않고 알리는 응답을 만듭니다.
     *
     * 요청이 `zero_price_check` 를 켰을 때만 본다 — 켜지 않은 요청(기존 API 호출, 확인 창에서 다시 보낸 저장)은 그대로 저장한다.
     *
     * @param  StoreMemberGradeRequest  $request  저장 요청
     * @return JsonResponse|null 409 응답 (`errors.zero_price`), 저장해도 되면 null
     */
    private function zeroPriceWarning(StoreMemberGradeRequest $request): ?JsonResponse
    {
        if (! $request->boolean('zero_price_check')) {
            return null;
        }
        $result = $this->zeroPriceChecker->forGradeRules((array) $request->validated('discount_rules', []));

        return $result['count'] > 0
            ? ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.zero_price_discount_found', 409, ['zero_price' => $result])
            : null;
    }
}
