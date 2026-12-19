<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\ExtensionOperationLockException;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Exceptions\LanguagePackOperationException;
use App\Exceptions\LanguagePackSlotConflictException;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Helpers\ChangelogParser;
use App\Extension\Support\ExtensionUpdateReport;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Http\Requests\LanguagePack\BulkActivateRequest;
use App\Http\Requests\LanguagePack\IndexLanguagePackRequest;
use App\Http\Requests\LanguagePack\InstallFromBundledRequest;
use App\Http\Requests\LanguagePack\InstallFromFileRequest;
use App\Http\Requests\LanguagePack\InstallFromGithubRequest;
use App\Http\Requests\LanguagePack\InstallFromUrlRequest;
use App\Http\Requests\LanguagePack\ManifestPreviewRequest;
use App\Http\Requests\LanguagePack\PerformLanguagePackUpdateRequest;
use App\Http\Requests\LanguagePack\UninstallLanguagePackRequest;
use App\Http\Resources\LanguagePackCollection;
use App\Http\Resources\LanguagePackResource;
use App\Services\LanguagePackService;
use App\Support\PhpBinaryResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 관리자용 언어팩 관리 컨트롤러.
 *
 * 컨트롤러는 얇게 유지하고 모든 비즈니스 로직은 LanguagePackService 에 위임합니다.
 */
class LanguagePackController extends AdminBaseController
{
    /**
     * @param  LanguagePackService  $service  언어팩 Service
     */
    public function __construct(
        private readonly LanguagePackService $service,
    ) {
        parent::__construct();
    }

    /**
     * 언어팩 목록을 페이지네이션으로 조회합니다.
     *
     * @param  IndexLanguagePackRequest  $request  목록 조회 요청
     * @return JsonResponse 페이지네이션된 언어팩 목록
     */
    public function index(IndexLanguagePackRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $perPage = (int) ($validated['per_page'] ?? 10);

            $paginator = $this->service->list($validated, $perPage);

            $collection = new LanguagePackCollection(collect($paginator->items()));
            $payload = [
                'data' => $collection->toArray($request)['data'],
                // 쪽 이동 값은 `pagination` 에 담는다 — 관리자 목록 화면이 모두 이 자리를 읽고,
                // 여기가 비면 쪽 단추가 하나만 남아 이동이 죽는다(모듈·플러그인·템플릿과 같은 계약).
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'has_more_pages' => $paginator->hasMorePages(),
                ],
                // `meta` 의 쪽 값은 이미 쓰고 있는 화면(쪽 요약 줄)이 있어 그대로 둔다.
                'meta' => array_merge(
                    $collection->with($request)['meta'] ?? [],
                    [
                        'current_page' => $paginator->currentPage(),
                        'last_page' => $paginator->lastPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                    ]
                ),
                'abilities' => $collection->resolveCollectionAbilities($request),
            ];

            return $this->success('language_packs.fetch_success', $payload);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.fetch_failed', 500, $e);
        }
    }

    /**
     * 언어팩 상세 정보를 조회합니다.
     *
     * `{id}` 가 정수면 DB 레코드를, 문자열(번들 식별자)이면 `lang-packs/_bundled/{id}` 의
     * manifest 로부터 합성된 가상 행을 반환합니다 (미설치 번들의 모달 열람용).
     *
     * @param  Request  $request  HTTP 요청
     * @param  string  $id  언어팩 ID 또는 번들 식별자
     * @return JsonResponse 언어팩 상세 정보
     */
    // audit:allow controller-base-request-injection reason: GET 상세 조회. 입력 검증 없음 — Resource::toDetailArray($request) 의 Request 인자 전달 목적
    public function show(Request $request, string $id): JsonResponse
    {
        $pack = $this->service->findOrBundled($id);
        if (! $pack) {
            return $this->notFound('language_packs.not_found');
        }

        $resource = new LanguagePackResource($pack);

        return $this->success('language_packs.fetch_success', $resource->toDetailArray($request));
    }

    /**
     * 업로드된 ZIP 파일에서 언어팩을 설치합니다.
     *
     * @param  InstallFromFileRequest  $request  설치 요청
     * @return JsonResponse 설치 결과
     */
    public function installFromFile(InstallFromFileRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $pack = $this->service->installFromFile(
                $request->file('file'),
                (bool) ($validated['auto_activate'] ?? false),
                $this->getCurrentUser()?->id,
                $request->packageIntegrityOptions()
            );

            return $this->success(
                'language_packs.install_success',
                (new LanguagePackResource($pack))->toArray($request),
                201
            );
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            return $this->error('language_packs.manifest_invalid', 422, $e->errors());
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (InsufficientDiskSpaceException $e) {
            // 공간 부족 — 모듈·플러그인·템플릿·코어와 같은 문장(필요·여유·정리 확인 명령)을 운영 모드에서도 싣는다(계획 P6, 7.2.3)
            return $this->diskSpaceError($e);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.install_failed', 500, $e);
        }
    }

    /**
     * GitHub URL 에서 언어팩을 설치합니다.
     *
     * @param  InstallFromGithubRequest  $request  설치 요청
     * @return JsonResponse 설치 결과
     */
    public function installFromGithub(InstallFromGithubRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $pack = $this->service->installFromGithub(
                $validated['github_url'],
                (bool) ($validated['auto_activate'] ?? false),
                $this->getCurrentUser()?->id,
                false,
                $request->packageIntegrityOptions()
            );

            return $this->success(
                'language_packs.install_success',
                (new LanguagePackResource($pack))->toArray($request),
                201
            );
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            return $this->error('language_packs.manifest_invalid', 422, $e->errors());
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (InsufficientDiskSpaceException $e) {
            // 공간 부족 — 모듈·플러그인·템플릿·코어와 같은 문장(필요·여유·정리 확인 명령)을 운영 모드에서도 싣는다(계획 P6, 7.2.3)
            return $this->diskSpaceError($e);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.install_failed', 500, $e);
        }
    }

    /**
     * `lang-packs/_bundled/{identifier}` 디렉토리의 번들 소스에서 언어팩을 설치(또는 재설치)합니다.
     *
     * @param  InstallFromBundledRequest  $request  설치 요청
     * @return JsonResponse 설치 결과
     */
    public function installFromBundled(InstallFromBundledRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $pack = $this->service->installFromBundled(
                $validated['identifier'],
                (bool) ($validated['auto_activate'] ?? false),
                $this->getCurrentUser()?->id
            );

            return $this->success(
                'language_packs.install_success',
                (new LanguagePackResource($pack))->toArray($request),
                201
            );
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            return $this->error('language_packs.manifest_invalid', 422, $e->errors());
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (InsufficientDiskSpaceException $e) {
            // 번들 설치도 복사 전에 공간을 잰다 — ZIP·GitHub·URL 설치와 같은 문장을 운영 모드에서도 싣는다(계획 P6, 7.2.3 계획 대조 4회차)
            return $this->diskSpaceError($e);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.install_failed', 500, $e);
        }
    }

    /**
     * 임의 URL 에서 언어팩을 설치합니다.
     *
     * @param  InstallFromUrlRequest  $request  설치 요청
     * @return JsonResponse 설치 결과
     */
    public function installFromUrl(InstallFromUrlRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $pack = $this->service->installFromUrl(
                $validated['url'],
                $validated['checksum'] ?? null,
                (bool) ($validated['auto_activate'] ?? false),
                $this->getCurrentUser()?->id,
                false,
                $validated['signature_url'] ?? null,
                $request->packageIntegrityOptions()
            );

            return $this->success(
                'language_packs.install_success',
                (new LanguagePackResource($pack))->toArray($request),
                201
            );
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            return $this->error('language_packs.manifest_invalid', 422, $e->errors());
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (InsufficientDiskSpaceException $e) {
            // 공간 부족 — 모듈·플러그인·템플릿·코어와 같은 문장(필요·여유·정리 확인 명령)을 운영 모드에서도 싣는다(계획 P6, 7.2.3)
            return $this->diskSpaceError($e);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.install_failed', 500, $e);
        }
    }

    /**
     * 언어팩을 활성화합니다 (슬롯 스위칭).
     *
     * @param  Request  $request  HTTP 요청
     * @param  int  $id  언어팩 ID
     * @return JsonResponse 활성화 결과
     */
    // audit:allow controller-base-request-injection reason: force 플래그(boolean) 단순 토글. FormRequest 분리 시 빈 rules() 만 제공 — 검증 가치 없음
    public function activate(Request $request, int $id): JsonResponse
    {
        $pack = $this->service->find($id);
        if (! $pack) {
            return $this->notFound('language_packs.not_found');
        }

        $force = (bool) $request->boolean('force', false);

        try {
            $pack = $this->service->activate($pack, $force);

            return $this->success(
                'language_packs.activate_success',
                (new LanguagePackResource($pack))->toArray($request)
            );
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (LanguagePackSlotConflictException $e) {
            // 동일 슬롯에 다른 활성 팩 존재 — 프론트가 모달로 사용자 확인 후 force=true 로 재호출
            return $this->error('language_packs.errors.slot_conflict', 409, [
                'current' => (new LanguagePackResource($e->current))->toArray($request),
                'target' => (new LanguagePackResource($e->target))->toArray($request),
            ]);
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.activate_failed', 500, $e);
        }
    }

    /**
     * 여러 언어팩을 일괄 활성화합니다 (요구사항 7 reactivate 모달 → "활성화" 버튼).
     *
     * @param  BulkActivateRequest  $request  요청
     * @return JsonResponse 결과 (succeeded/failed 분리)
     */
    public function bulkActivate(BulkActivateRequest $request): JsonResponse
    {
        $ids = $request->validated('ids');
        $result = $this->service->bulkActivate($ids);

        return $this->success('language_packs.bulk_activate_success', $result);
    }

    /**
     * 언어팩을 비활성화합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  int  $id  언어팩 ID
     * @return JsonResponse 비활성화 결과
     */
    // audit:allow controller-base-request-injection reason: 라우트 파라미터만 사용. Request 는 Resource::toArray($request) 전달용
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $pack = $this->service->find($id);
        if (! $pack) {
            return $this->notFound('language_packs.not_found');
        }

        try {
            $pack = $this->service->deactivate($pack);

            return $this->success(
                'language_packs.deactivate_success',
                (new LanguagePackResource($pack))->toArray($request)
            );
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.deactivate_failed', 500, $e);
        }
    }

    /**
     * 언어팩을 제거합니다.
     *
     * @param  UninstallLanguagePackRequest  $request  제거 요청
     * @param  int  $id  언어팩 ID
     * @return JsonResponse 제거 결과
     */
    public function uninstall(UninstallLanguagePackRequest $request, int $id): JsonResponse
    {
        $pack = $this->service->find($id);
        if (! $pack) {
            return $this->notFound('language_packs.not_found');
        }

        try {
            $cascade = (bool) ($request->validated()['cascade'] ?? false);
            $this->service->uninstall($pack, $cascade);

            return $this->success('language_packs.uninstall_success');
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.uninstall_failed', 500, $e);
        }
    }

    /**
     * GitHub 소스 언어팩의 업데이트 가능 여부를 확인합니다.
     *
     * @return JsonResponse 검사 결과 (checked, updates, details)
     */
    public function checkUpdates(): JsonResponse
    {
        try {
            $result = $this->service->checkUpdates();

            return $this->success('language_packs.check_updates_success', $result);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.check_updates_failed', 500, $e);
        }
    }

    /**
     * 언어팩을 신버전으로 업데이트합니다 (GitHub 재다운로드 + 적용).
     *
     * @param  PerformLanguagePackUpdateRequest  $request  업데이트 요청 (미서명 계속 여부)
     * @param  int  $id  언어팩 ID
     * @return JsonResponse 업데이트된 언어팩
     */
    public function performUpdate(PerformLanguagePackUpdateRequest $request, int $id): JsonResponse
    {
        $pack = $this->service->find($id);
        if (! $pack) {
            return $this->notFound('language_packs.not_found');
        }

        $validated = $request->validated();
        $source = $validated['source'] ?? null;
        // 터미널과 같다 — source=bundled 는 번들 강제 재적용(force)과 같은 뜻이다
        $force = (bool) ($validated['force'] ?? false) || $source === 'bundled';
        $fromVersion = $pack->version;

        try {
            // 소스를 고르지 않았으면 종전과 같은 인자로 부른다
            $sourceArgs = is_string($source) && $source !== 'auto' ? [$source] : [];
            $updated = $this->service->performUpdate($pack, $force, $request->packageIntegrityOptions(), ...$sourceArgs);

            // 터미널 「from → to」와 같은 판 변화를 싣는다(7.2.1 출시 전). 언어팩은 의존 경고·멈춘 업데이트 정리가 없다.
            return $this->success(
                'language_packs.update_success',
                (new LanguagePackResource($updated))->toArray($request) + [
                    'from_version' => $fromVersion,
                    'to_version' => $updated->version,
                    'dependency_warnings' => [],
                    'recovered' => null,
                    'no_update' => false,
                ]
            );
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 언어팩에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (LanguagePackOperationException $e) {
            // 이미 최신·보호 팩·매니페스트 없음·다운그레이드 같은 안내성 실패 — 서버 오류(500)가 아니라 422 와 그 사유 문구로 답한다
            // 「이미 최신」은 실패가 아니라 안내다 — data.no_update 로 화면이 정보로 보이게 한다(7.2.1 출시 전, 상태 코드는 그대로).
            $messageKey = $e->errorKey;

            return ResponseHelper::error($messageKey, 422, null, $e->params, 'core', [
                'no_update' => $e->errorKey === 'language_packs.errors.update_already_latest',
                // 언어팩 서비스는 실패 뒤 상태를 따로 판정하지 않는다 — 모르는 값을 지어내지 않는다
                'outcome' => null,
                'warnings' => [],
                'retry_command' => null,
                'php_note' => null,
            ]);
        } catch (InsufficientDiskSpaceException $e) {
            // 공간 부족은 받은 뒤·바꾸기 전에 멈춘다 — 같은 공간 문장에 실패 뒤 상태와 재시도 명령을 함께 싣는다(계획 P6·§E, 7.2.3)
            $outcome = $this->service->lastUpdateOutcome();

            return $this->diskSpaceError($e, [
                'no_update' => false,
                'outcome' => $outcome,
                'warnings' => [],
                'retry_command' => $retryCommand = ExtensionUpdateReport::retryCommand('lang_pack', $pack->identifier, $outcome, ['source' => $source]),
                // 재시도 명령이 `php` 그대로인 웹 안내의 꼬리표(명령이 없거나 실제 경로를 알면 null, 7.2.3)
                'php_note' => $retryCommand === null ? null : PhpBinaryResolver::artisanCommandNote(),
            ]);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            // 재시도 안내는 실패 뒤 상태를 판정한 뒤에만 붙인다(7.2.3) — 바뀐 것 없음·되돌림이면 같은 명령, 되돌리기가 실패했으면
            // --force 를 붙인다. 판정하지 못했으면(null) 지어내지 않는다. 명령은 확장 업데이트와 같은 규칙으로 만든다
            $outcome = $this->service->lastUpdateOutcome();

            return ResponseHelper::error('language_packs.update_failed', 500, $e, [], 'core', [
                'no_update' => false,
                'outcome' => $outcome,
                'warnings' => [],
                'retry_command' => $retryCommand = ExtensionUpdateReport::retryCommand('lang_pack', $pack->identifier, $outcome, ['source' => $source]),
                // 재시도 명령이 `php` 그대로인 웹 안내의 꼬리표(명령이 없거나 실제 경로를 알면 null, 7.2.3)
                'php_note' => $retryCommand === null ? null : PhpBinaryResolver::artisanCommandNote(),
            ]);
        }
    }

    /**
     * 번역/레지스트리/템플릿 언어 캐시를 무효화합니다.
     *
     * @return JsonResponse 캐시 갱신 결과
     */
    public function refreshCache(): JsonResponse
    {
        try {
            $result = $this->service->refreshCache();

            return $this->success('language_packs.refresh_cache_success', $result);
        } catch (\Throwable $e) {
            // 예외 원문을 응답에 싣지 않는다 — 디버그 노출은 ResponseHelper 가
            // app.debug 에서만 Throwable 을 펼치는 기존 메커니즘에 위임한다.
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.refresh_cache_failed', 500, $e);
        }
    }

    /**
     * 설치 전 ZIP 의 manifest 와 검증 결과만 미리 조회합니다 (실제 설치 X).
     *
     * @param  ManifestPreviewRequest  $request  미리보기 요청
     * @return JsonResponse manifest + validation 결과
     */
    public function manifestPreview(ManifestPreviewRequest $request): JsonResponse
    {
        try {
            $result = $this->service->previewManifest($request->file('file'));

            return $this->success('language_packs.preview_success', $result);
        } catch (InsufficientDiskSpaceException $e) {
            // 미리보기가 ZIP 설치의 첫 관문이다 — 여기서 공간 문장이 빠지면 설치 단계의 문장에 닿지 못한다(계획 P6, 7.2.3 계획 대조 4회차)
            return $this->diskSpaceError($e);
        } catch (\Throwable $e) {
            // 업로드 ZIP 검증 실패는 의도적 422 로 존치하되, 예외 원문은 싣지 않는다
            // (다른 manifestPreview 컨트롤러 3종과 동형).
            return $this->error('language_packs.preview_failed', 422, $e);
        }
    }

    /**
     * 언어팩의 CHANGELOG.md 파일 내용을 반환합니다.
     *
     * `{id}` 가 정수면 DB 레코드를, 문자열(번들 식별자)이면 가상 행을 사용합니다.
     *
     * @param  string  $id  언어팩 ID 또는 번들 식별자
     * @return JsonResponse CHANGELOG 문자열
     */
    public function changelog(string $id): JsonResponse
    {
        $pack = $this->service->findOrBundled($id);
        if (! $pack) {
            return $this->notFound('language_packs.not_found');
        }

        try {
            $directory = $pack->resolveDirectory();
            $changelogPath = $directory.DIRECTORY_SEPARATOR.'CHANGELOG.md';
            $entries = is_file($changelogPath) ? ChangelogParser::parse($changelogPath) : [];
            $rawContent = is_file($changelogPath) ? (string) file_get_contents($changelogPath) : '';

            return $this->success('language_packs.fetch_success', [
                'identifier' => $pack->identifier,
                'entries' => $entries,
                'changelog' => $rawContent,
                'has_changelog' => $entries !== [] || $rawContent !== '',
            ]);
        } catch (\Throwable $e) {
            // 예상하지 못한 실패 — 운영 모드 응답에는 사유를 싣지 않으므로 원인을 로그에 남긴다
            report($e);

            return $this->error('language_packs.fetch_failed', 500, $e);
        }
    }

    /**
     * 공간 부족 응답을 만듭니다 — 코어 업데이트 착수(`CoreUpdateController`)와 같은 문구 키·자리값·`disk` 오류 칸(7.2.3).
     *
     * @param  InsufficientDiskSpaceException  $e  공간 부족 예외
     * @param  array<string, mixed>|null  $data  함께 실을 응답 data (업데이트 실패의 outcome·retry_command)
     * @return JsonResponse 422 응답
     */
    private function diskSpaceError(InsufficientDiskSpaceException $e, ?array $data = null): JsonResponse
    {
        return ResponseHelper::error(
            InsufficientDiskSpaceException::MESSAGE_KEY,
            422,
            ['disk' => ['required_bytes' => $e->requiredBytes, 'free_bytes' => $e->freeBytes]],
            $e->messageParams(),
            'core',
            $data,
        );
    }
}
