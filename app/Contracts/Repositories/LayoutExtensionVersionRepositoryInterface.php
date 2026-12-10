<?php

namespace App\Contracts\Repositories;

use App\Models\TemplateLayoutExtensionVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

interface LayoutExtensionVersionRepositoryInterface
{
    /**
     * 버전 저장 (자동 증가)
     *
     * @param  int  $extensionId  레이아웃 확장 ID
     * @param  array  $oldContent  이전 콘텐츠
     * @param  array|null  $newContent  새 콘텐츠 (null이면 현재 확장 content 사용)
     * @param  int|null  $createdBy  저장자 ID (null 이면 현재 인증 사용자)
     * @param  array<string, mixed>  $summaryExtra  계산된 변경 요약에 덧붙일 키
     * @return TemplateLayoutExtensionVersion 생성된 버전 모델
     */
    public function saveVersion(int $extensionId, array $oldContent, ?array $newContent = null, ?int $createdBy = null, array $summaryExtra = []): TemplateLayoutExtensionVersion;

    /**
     * 특정 확장의 모든 버전 조회 (최신순)
     *
     * @param  int  $extensionId  레이아웃 확장 ID
     * @param  int  $limit  조회할 최대 버전 수
     * @return Collection 버전 컬렉션
     */
    public function getVersions(int $extensionId, int $limit = 100): Collection;

    /**
     * 특정 확장의 최근 버전을 본문까지 조회 (최신순) — 영구 삭제 직전 스냅샷용.
     *
     * 목록(getVersions)은 경량 조회라 `content` 를 담지 않는다. 스냅샷은 버전 본문을 남겨야 하므로 이 전용 조회를 쓴다.
     *
     * @param  int  $extensionId  레이아웃 확장 ID
     * @param  int  $limit  조회할 최대 버전 수
     * @return Collection 버전 컬렉션 (본문 포함)
     */
    public function getRecentVersionsWithContent(int $extensionId, int $limit): Collection;

    /**
     * 확장의 특정 버전 번호 조회 (본문 포함)
     *
     * 목록(getVersions)은 경량 조회라 `content` 를 담지 않고 건수 상한이 있다. 단건은 그
     * 대체 경로이므로 반드시 전용 조회를 쓴다 — 목록 조회를 재사용하면 본문이 사라지고
     * 상한 밖의 오래된 버전을 찾지 못한다.
     *
     * @param  int  $extensionId  레이아웃 확장 ID
     * @param  int  $version  버전 번호
     * @return TemplateLayoutExtensionVersion|null 찾은 버전 모델 또는 null
     */
    public function findVersionByNumber(int $extensionId, int $version): ?TemplateLayoutExtensionVersion;

    /**
     * 확장 ID 목록의 현재(최신) 버전 번호 맵 조회
     *
     * 레이아웃 편집기 라우트 트리의 확장 노드 버전 배지 데이터
     * 소스로, 버전 이력이 1건 이상인 확장만 포함된다(미저장 확장 = 원본 → 맵 제외).
     *
     * @param  array<int>  $extensionIds  확장 ID 목록
     * @return array<int, int> 확장 ID → 최신 버전 번호
     */
    public function getCurrentVersionsByExtensionIds(array $extensionIds): array;

    /**
     * 특정 버전 조회
     *
     * @param  int  $versionId  버전 ID
     * @return TemplateLayoutExtensionVersion|null 찾은 버전 모델 또는 null
     */
    public function getVersion(int $versionId): ?TemplateLayoutExtensionVersion;

    /**
     * 다음 버전 번호 계산
     *
     * @param  int  $extensionId  레이아웃 확장 ID
     * @return int 다음 버전 번호
     */
    public function getNextVersion(int $extensionId): int;

    /**
     * JSON content 변경사항 카운트 계산 (라인 단위)
     *
     * @param  array  $oldContent  이전 콘텐츠
     * @param  array  $newContent  새 콘텐츠
     * @return array{added: int, removed: int, char_diff: int} 추가/삭제 라인 수 + 문자 수 변화
     */
    public function calculateChanges(array $oldContent, array $newContent): array;

    /**
     * 버전 복원
     *
     * @param  int  $extensionId  레이아웃 확장 ID
     * @param  int  $versionId  복원할 버전 ID
     * @return TemplateLayoutExtensionVersion 복원 후 생성된 새 버전 모델
     *
     * @throws ModelNotFoundException 버전을 찾을 수 없는 경우
     *
     * @deprecated 7.2.2 — LayoutExtensionService::restoreExtensionVersion() 을 쓴다. 7.3.0 에서 제거
     */
    public function restoreVersion(int $extensionId, int $versionId): TemplateLayoutExtensionVersion;

    /**
     * 확장 조각 행들의 버전 이력을 지웁니다.
     *
     * 조각 행을 영구 삭제하는 Service 가 본 행을 지우기 전에 부른다 — DB CASCADE 는 안전망일 뿐
     * 삭제 경로가 기대지 않는다. 500개씩 나눠 지운다.
     *
     * @param  array<int, int>  $extensionIds  조각 ID 목록 (빈 값·0 은 건너뛴다)
     * @return int 지운 버전 행 수
     */
    public function deleteByExtensionIds(array $extensionIds): int;
}
