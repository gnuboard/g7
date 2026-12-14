<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Public;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Thumbnails\ThumbnailResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionImageService;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * 기획전 이미지 서빙 컨트롤러 — 분류 이미지와 같은 방식(해시 주소, 공개 원본, `?size=`·`?w=` 썸네일)
 */
class ExhibitionImageController extends PublicBaseController
{
    /**
     * 서비스를 주입받습니다.
     *
     * @param  ExhibitionImageService  $imageService  기획전 이미지 서비스
     * @param  ThumbnailResponder  $thumbnails  썸네일 헬퍼
     */
    public function __construct(
        private ExhibitionImageService $imageService,
        private ThumbnailResponder $thumbnails
    ) {}

    /**
     * 기획전 이미지 다운로드
     *
     * @param  Request  $request  요청 (`size`·`w`)
     * @param  string  $hash  이미지 해시
     * @return SymfonyResponse|JsonResponse 이미지·썸네일 응답 또는 404
     */
    // audit:allow controller-base-request-injection reason: 썸네일 파라미터(size·w)를 원문 쿼리로 판정한다(중복 키·배열 키 거부). 검증할 body 없음(hash 는 라우트 파라미터)
    public function download(Request $request, string $hash): SymfonyResponse|JsonResponse
    {
        try {
            $info = $this->imageService->getFileInfo($hash);
            if (! $info) {
                return ResponseHelper::notFound('messages.exhibitions.image_not_found', [], 'sirsoft-ecommerce');
            }

            if ($thumbnail = $this->thumbnails->respond($request, $info['thumbnail_source'] ?? null)) {
                return $thumbnail;
            }

            $response = $this->streamedFileResponseFromMeta($info, null, immutable: false, skipCompression: true, logContext: ['hash' => $hash]);

            return $response instanceof JsonResponse ? $response : ThumbnailResponder::markBypass($response, $request);
        } catch (\Exception $e) {
            Log::error('exhibition_image.download failed', ['exception' => $e::class, 'message' => $e->getMessage(), 'hash' => $hash]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.exhibitions.image_not_found', 500);
        }
    }
}
