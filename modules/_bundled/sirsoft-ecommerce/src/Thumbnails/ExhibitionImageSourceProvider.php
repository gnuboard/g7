<?php

namespace Modules\Sirsoft\Ecommerce\Thumbnails;

use App\Thumbnails\DTO\ThumbnailSource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionImageService;

/**
 * 기획전 이미지(`/api/modules/sirsoft-ecommerce/exhibition-image/{hash}`) 썸네일 원본 제공자 — 공개.
 *
 * 대표 이미지·배너(PC·모바일)·이미지 구역 그림이 모두 이 표에 있다. 저장 경로는 `exhibition/{Y/m/d}/{uuid}.{ext}` 이고
 * 저장 전 임시 업로드도 같은 경로에 쓰이므로(`temp_key` 로만 구분) 경로로는 가르지 않고, 미리 만들기 대상에서만
 * 기획전에 연결된 행으로 좁힌다(리포지토리). 카테고리 이미지 제공자와 같은 꼴이다.
 */
class ExhibitionImageSourceProvider extends EcommerceImageSourceProvider
{
    /** 기획전 이미지 리포지토리 — 처음 쓸 때 해석한다 */
    private ?ExhibitionImageRepositoryInterface $repository = null;

    /** 기획전 이미지 서비스 — 처음 쓸 때 해석한다 */
    private ?ExhibitionImageService $service = null;

    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return 'sirsoft-ecommerce.exhibition_image';
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return 'sirsoft-ecommerce::messages.thumbnail_sources.exhibition_image';
    }

    /**
     * {@inheritDoc}
     */
    public function gated(): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    protected function pathPrefix(): string
    {
        return 'exhibition/';
    }

    /**
     * {@inheritDoc}
     */
    protected function countRows(array $mimeTypes): int
    {
        return $this->repository()->countByMimeTypes($mimeTypes);
    }

    /**
     * {@inheritDoc}
     */
    protected function chunkRows(array $mimeTypes, int $afterId, int $limit): Collection
    {
        return $this->repository()->chunkByMimeTypes($mimeTypes, $afterId, $limit);
    }

    /**
     * {@inheritDoc}
     */
    protected function sourceForRow(Model $row): ?ThumbnailSource
    {
        return $this->service()->thumbnailSourceFor($row);
    }

    /**
     * 기획전 이미지 리포지토리 (처음 쓸 때 해석)
     *
     * 제공자 목록은 저장소 쓰기마다 경로 분류에 불린다. 분류는 경로만 보므로, 세고 읽을 때(count·chunk)까지
     * 리포지토리·서비스를 만들지 않는다.
     *
     * @return ExhibitionImageRepositoryInterface 리포지토리
     */
    private function repository(): ExhibitionImageRepositoryInterface
    {
        return $this->repository ??= app(ExhibitionImageRepositoryInterface::class);
    }

    /**
     * 기획전 이미지 서비스 (처음 쓸 때 해석 — 행 disk 기준 원본 경로)
     *
     * @return ExhibitionImageService 서비스
     */
    private function service(): ExhibitionImageService
    {
        return $this->service ??= app(ExhibitionImageService::class);
    }
}
