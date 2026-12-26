<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionImageRepositoryInterface;

/**
 * 기획전 이미지 Repository 구현체
 */
class ExhibitionImageRepository implements ExhibitionImageRepositoryInterface
{
    /**
     * ExhibitionImageRepository 생성자
     *
     * @param  ExhibitionImage  $model  기획전 이미지 모델
     */
    public function __construct(
        protected ExhibitionImage $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function create(array $data): ExhibitionImage
    {
        return $this->model->newQuery()->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?ExhibitionImage
    {
        return $this->model->newQuery()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByHash(string $hash): ?ExhibitionImage
    {
        return $this->model->newQuery()->where('hash', $hash)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findInSlot(?int $exhibitionId, ?string $tempKey, ?string $sectionKey, string $collection): Collection
    {
        return $this->model->newQuery()
            ->where('collection', $collection)
            ->where(function ($q) use ($exhibitionId, $tempKey) {
                if ($exhibitionId !== null) {
                    $q->where('exhibition_id', $exhibitionId);
                } else {
                    $q->whereNull('exhibition_id')->where('temp_key', $tempKey);
                }
            })
            ->when($sectionKey === null, fn ($q) => $q->whereNull('section_key')->whereNull('exhibition_section_id'))
            ->when($sectionKey !== null, fn ($q) => $q->where(function ($w) use ($sectionKey) {
                $w->where('section_key', $sectionKey);
                if (ctype_digit($sectionKey)) {
                    $w->orWhere('exhibition_section_id', (int) $sectionKey);
                }
            }))
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function hasSectionPcImage(?int $exhibitionId, ?string $tempKey, string $sectionKey): bool
    {
        if ($sectionKey === '' || ($exhibitionId === null && ($tempKey === null || $tempKey === ''))) {
            return false;
        }

        return $this->model->newQuery()
            ->where('collection', 'section_pc')
            ->where(function ($q) use ($sectionKey) {
                $q->where('section_key', $sectionKey);
                if (ctype_digit($sectionKey)) {
                    $q->orWhere('exhibition_section_id', (int) $sectionKey);
                }
            })
            ->where(function ($q) use ($exhibitionId, $tempKey) {
                if ($exhibitionId !== null) {
                    $q->where('exhibition_id', $exhibitionId);
                }
                if ($tempKey !== null && $tempKey !== '') {
                    $exhibitionId !== null
                        ? $q->orWhere(fn ($w) => $w->whereNull('exhibition_id')->where('temp_key', $tempKey))
                        : $q->whereNull('exhibition_id')->where('temp_key', $tempKey);
                }
            })
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function linkTempImages(string $tempKey, int $exhibitionId): int
    {
        return $this->model->newQuery()->whereNull('exhibition_id')->where('temp_key', $tempKey)
            ->update(['exhibition_id' => $exhibitionId, 'temp_key' => null]);
    }

    /**
     * {@inheritDoc}
     */
    public function linkSectionImages(int $exhibitionId, string $sectionKey, int $sectionId): int
    {
        return $this->model->newQuery()->where('exhibition_id', $exhibitionId)->where('section_key', $sectionKey)
            ->update(['exhibition_section_id' => $sectionId, 'section_key' => (string) $sectionId]);
    }

    /**
     * {@inheritDoc}
     */
    public function getForExhibition(int $exhibitionId): Collection
    {
        return $this->model->newQuery()->where('exhibition_id', $exhibitionId)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getForSections(array $sectionIds): Collection
    {
        return $sectionIds === [] ? $this->model->newCollection() : $this->model->newQuery()->whereIn('exhibition_section_id', $sectionIds)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(ExhibitionImage $image): bool
    {
        return (bool) $image->forceDelete();
    }

    /**
     * {@inheritDoc}
     */
    public function countByMimeTypes(array $mimeTypes): int
    {
        return $this->model->newQuery()
            ->whereNotNull('exhibition_id')
            ->whereIn('mime_type', $mimeTypes)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function chunkByMimeTypes(array $mimeTypes, int $afterId, int $limit): Collection
    {
        return $this->model->newQuery()
            ->whereNotNull('exhibition_id')
            ->whereIn('mime_type', $mimeTypes)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'disk', 'path', 'mime_type', 'width', 'height']);
    }
}
