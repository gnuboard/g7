<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;

/**
 * 기획전 이미지 Repository 인터페이스
 */
interface ExhibitionImageRepositoryInterface
{
    /**
     * 이미지 행을 만듭니다.
     *
     * @param  array<string, mixed>  $data  칸 값
     * @return ExhibitionImage 이미지
     */
    public function create(array $data): ExhibitionImage;

    /**
     * ID 로 조회합니다.
     *
     * @param  int  $id  이미지 ID
     * @return ExhibitionImage|null 이미지
     */
    public function findById(int $id): ?ExhibitionImage;

    /**
     * 해시로 조회합니다.
     *
     * @param  string  $hash  해시
     * @return ExhibitionImage|null 이미지
     */
    public function findByHash(string $hash): ?ExhibitionImage;

    /**
     * 같은 자리(기획전 또는 임시 키 · 구역 열쇠 · 자리)에 이미 있는 이미지를 조회합니다 — 자리마다 1장.
     *
     * @param  int|null  $exhibitionId  기획전 ID
     * @param  string|null  $tempKey  임시 키
     * @param  string|null  $sectionKey  구역 열쇠 (기획전 자체 이미지면 null)
     * @param  string  $collection  자리
     * @return Collection<int, ExhibitionImage> 이미지
     */
    public function findInSlot(?int $exhibitionId, ?string $tempKey, ?string $sectionKey, string $collection): Collection;

    /**
     * 이미지 구역에 PC 이미지가 올라가 있는지 확인합니다 (요청 검증용).
     *
     * @param  int|null  $exhibitionId  수정 중인 기획전 ID (등록이면 null)
     * @param  string|null  $tempKey  등록 화면의 임시 키
     * @param  string  $sectionKey  구역 열쇠 (기존 구역은 ID)
     * @return bool 있으면 true
     */
    public function hasSectionPcImage(?int $exhibitionId, ?string $tempKey, string $sectionKey): bool;

    /**
     * 임시 키로 올린 이미지를 기획전에 잇습니다.
     *
     * @param  string  $tempKey  임시 키
     * @param  int  $exhibitionId  기획전 ID
     * @return int 이은 수
     */
    public function linkTempImages(string $tempKey, int $exhibitionId): int;

    /**
     * 구역 열쇠로 올린 이미지를 구역에 잇습니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  string  $sectionKey  구역 열쇠
     * @param  int  $sectionId  구역 ID
     * @return int 이은 수
     */
    public function linkSectionImages(int $exhibitionId, string $sectionKey, int $sectionId): int;

    /**
     * 기획전의 이미지 전부(구역 이미지 포함)를 조회합니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return Collection<int, ExhibitionImage> 이미지
     */
    public function getForExhibition(int $exhibitionId): Collection;

    /**
     * 구역들의 이미지를 조회합니다.
     *
     * @param  array<int, int>  $sectionIds  구역 ID
     * @return Collection<int, ExhibitionImage> 이미지
     */
    public function getForSections(array $sectionIds): Collection;

    /**
     * 이미지 행을 지웁니다 (영구 삭제).
     *
     * @param  ExhibitionImage  $image  이미지
     * @return bool 지웠으면 true
     */
    public function forceDelete(ExhibitionImage $image): bool;

    /**
     * 래스터 이미지 MIME 기획전 이미지 행 수 (썸네일 미리 만들기 진행률)
     * 임시 업로드(기획전 미연결) 행은 뺀다 — 저장 전 폼의 미리보기다.
     *
     * @param  list<string>  $mimeTypes  MIME 목록
     * @return int 행 수
     */
    public function countByMimeTypes(array $mimeTypes): int;

    /**
     * 래스터 이미지 MIME 기획전 이미지 행을 id 순으로 나눠 조회합니다 (썸네일 미리 만들기 — 커서는 마지막 id).
     *
     * @param  list<string>  $mimeTypes  MIME 목록
     * @param  int  $afterId  이 id 보다 큰 행부터
     * @param  int  $limit  최대 행 수
     * @return Collection<int, ExhibitionImage> 행 (id·disk·path·mime_type·width·height)
     */
    public function chunkByMimeTypes(array $mimeTypes, int $afterId, int $limit): Collection;
}
