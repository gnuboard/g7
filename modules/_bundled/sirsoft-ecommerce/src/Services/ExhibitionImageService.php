<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Extension\StorageInterface;
use App\Extension\HookManager;
use App\Helpers\InlineMediaPolicy;
use App\Support\Files\StoredFileExtension;
use App\Support\ImageResizer;
use App\Support\UploadedFileName;
use App\Thumbnails\DTO\ThumbnailSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionImageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Concerns\BuildsRowThumbnailSource;
use Modules\Sirsoft\Ecommerce\Services\Concerns\ResolvesRowStorage;
use Modules\Sirsoft\Ecommerce\Services\Concerns\ServesImageWithRowValidators;

/**
 * 기획전 이미지 서비스
 *
 * 대표 이미지·PC/모바일 배너·이미지 구역의 PC/모바일 이미지를 다룬다. 자리마다 1장이라 같은 자리에 새로 올리면
 * 앞 이미지를 지운다. 분류 이미지와 같은 저장·서빙 방식(행 디스크 기준, 공개 원본)이다.
 */
class ExhibitionImageService
{
    use BuildsRowThumbnailSource;
    use ResolvesRowStorage;
    use ServesImageWithRowValidators;

    /**
     * ExhibitionImageService 생성자
     *
     * @param  ExhibitionImageRepositoryInterface  $repository  기획전 이미지 저장소
     * @param  StorageInterface  $storage  모듈 스토리지 드라이버
     */
    public function __construct(
        private ExhibitionImageRepositoryInterface $repository,
        private StorageInterface $storage
    ) {}

    /**
     * 이미지를 올립니다 — 기획전이 없으면 임시 키로, 이미지 구역이면 구역 열쇠로 둔다.
     *
     * @param  UploadedFile  $file  파일
     * @param  string  $collection  자리 (thumbnail·banner_pc·banner_mobile·section_pc·section_mobile)
     * @param  int|null  $exhibitionId  기획전 ID (새 기획전이면 null)
     * @param  string|null  $tempKey  임시 키 (새 기획전일 때)
     * @param  string|null  $sectionKey  구역 열쇠 (이미지 구역일 때 — 기존 구역은 그 ID, 새 구역은 폼의 임시 열쇠)
     * @return ExhibitionImage 올린 이미지
     */
    public function upload(UploadedFile $file, string $collection, ?int $exhibitionId, ?string $tempKey, ?string $sectionKey = null): ExhibitionImage
    {
        if ($exhibitionId === null && ($tempKey === null || $tempKey === '')) {
            $tempKey = Str::uuid()->toString();
        }

        HookManager::doAction('sirsoft-ecommerce.exhibition-image.before_upload', $file, $exhibitionId);
        $file = HookManager::applyFilters('sirsoft-ecommerce.exhibition-image.filter_upload_file', $file);

        // 자리마다 1장 — 같은 자리에 있던 이미지는 파일과 함께 지운다
        foreach ($this->repository->findInSlot($exhibitionId, $exhibitionId === null ? $tempKey : null, $sectionKey, $collection) as $previous) {
            $this->deleteRowAndFile($previous);
        }

        $extension = StoredFileExtension::resolve($file, 'jpg');
        $storedFilename = Str::uuid().'.'.$extension;
        // audit:allow datetime-display-user-timezone reason: 저장 경로(디렉터리 날짜) — 기계값
        $path = 'exhibition/'.date('Y/m/d').'/'.$storedFilename;

        app(ImageResizer::class)->resizeInPlace($file->getRealPath(), $file->getMimeType());
        clearstatcache(true, $file->getRealPath());

        $storage = $this->storageForUpload($extension);
        $storage->put('images', $path, file_get_contents($file->getRealPath()));

        $width = null;
        $height = null;
        if (str_starts_with((string) $file->getMimeType(), 'image/')) {
            $size = @getimagesize($file->getRealPath());
            if ($size) {
                [$width, $height] = [$size[0], $size[1]];
            }
        }

        $image = $this->repository->create([
            'exhibition_id' => $exhibitionId,
            'exhibition_section_id' => $sectionKey !== null && ctype_digit($sectionKey) && $exhibitionId !== null ? (int) $sectionKey : null,
            'section_key' => $sectionKey,
            'temp_key' => $exhibitionId === null ? $tempKey : null,
            'original_filename' => UploadedFileName::original($file),
            'stored_filename' => $storedFilename,
            'disk' => $storage->getDisk(),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'width' => $width,
            'height' => $height,
            'collection' => $collection,
            'sort_order' => 0,
            'created_by' => Auth::id(),
        ]);

        HookManager::doAction('sirsoft-ecommerce.exhibition-image.after_upload', $image);

        return $image;
    }

    /**
     * 이미지 하나를 파일과 함께 지웁니다.
     *
     * @param  int  $id  이미지 ID
     * @return bool 지웠으면 true
     */
    public function delete(int $id): bool
    {
        $image = $this->repository->findById($id);
        if (! $image) {
            return false;
        }

        HookManager::doAction('sirsoft-ecommerce.exhibition-image.before_delete', $image);
        $this->deleteRowAndFile($image);
        HookManager::doAction('sirsoft-ecommerce.exhibition-image.after_delete', $image);

        return true;
    }

    /**
     * 임시 키로 올린 이미지를 기획전에 잇습니다.
     *
     * @param  string  $tempKey  임시 키
     * @param  int  $exhibitionId  기획전 ID
     * @return int 이은 수
     */
    public function linkTempImages(string $tempKey, int $exhibitionId): int
    {
        return $this->repository->linkTempImages($tempKey, $exhibitionId);
    }

    /**
     * 새 구역의 임시 열쇠로 올린 이미지를 저장된 구역에 잇습니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  string  $sectionKey  구역 열쇠
     * @param  int  $sectionId  구역 ID
     * @return int 이은 수
     */
    public function linkSectionImages(int $exhibitionId, string $sectionKey, int $sectionId): int
    {
        return $this->repository->linkSectionImages($exhibitionId, $sectionKey, $sectionId);
    }

    /**
     * 구역들의 이미지를 파일과 함께 지웁니다.
     *
     * @param  array<int, int>  $sectionIds  구역 ID
     * @return int 지운 수
     */
    public function deleteForSections(array $sectionIds): int
    {
        $count = 0;
        foreach ($this->repository->getForSections($sectionIds) as $image) {
            $this->deleteRowAndFile($image);
            $count++;
        }

        return $count;
    }

    /**
     * 기획전의 이미지 전부(구역 이미지 포함)를 파일과 함께 지웁니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return int 지운 수
     */
    public function deleteForExhibition(int $exhibitionId): int
    {
        $count = 0;
        foreach ($this->repository->getForExhibition($exhibitionId) as $image) {
            $this->deleteRowAndFile($image);
            $count++;
        }

        return $count;
    }

    /**
     * 이미지 서빙 정보 (스트림 + 검증자 메타 + 썸네일 원본)
     *
     * @param  string  $hash  이미지 해시
     * @return array<string, mixed>|null 서빙 정보 (없으면 null)
     */
    public function getFileInfo(string $hash): ?array
    {
        $image = $this->repository->findByHash($hash);
        if (! $image) {
            return null;
        }

        $info = $this->imageServeInfo($image);
        if (! $info) {
            Log::error('기획전 이미지 스토리지에 없음', ['exhibition_image_id' => $image->id, 'path' => $image->path]);

            return null;
        }

        InlineMediaPolicy::harden($info['response'], $image->mime_type, $image->original_filename);
        $info['thumbnail_source'] = $this->thumbnailSourceFor($image);

        return $info;
    }

    /**
     * 기획전 이미지 행의 썸네일 원본 (공개)
     *
     * @param  ExhibitionImage  $image  이미지 행
     * @return ThumbnailSource|null 원본 (래스터가 아니면 null)
     */
    public function thumbnailSourceFor(ExhibitionImage $image): ?ThumbnailSource
    {
        return $this->rowThumbnailSource($image, gated: false);
    }

    /**
     * 행과 저장 파일을 함께 지웁니다.
     *
     * @param  ExhibitionImage  $image  이미지 행
     * @return void 반환값 없음
     */
    private function deleteRowAndFile(ExhibitionImage $image): void
    {
        $rowStorage = $this->storageForRow($image->disk);
        if ($rowStorage->exists('images', $image->path)) {
            $rowStorage->delete('images', $image->path);
        }

        $this->repository->forceDelete($image);
    }
}
