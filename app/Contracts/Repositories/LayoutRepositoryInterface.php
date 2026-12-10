<?php

namespace App\Contracts\Repositories;

use App\Enums\LayoutSourceType;
use App\Models\TemplateLayout;
use App\Models\TemplateLayoutVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\LazyCollection;

interface LayoutRepositoryInterface
{
    /**
     * 특정 템플릿의 모든 레이아웃 조회
     *
     * @param  int  $templateId  템플릿 ID
     * @return Collection 레이아웃 컬렉션
     */
    public function getByTemplateId(int $templateId): Collection;

    /**
     * 목록 표시용 경량 레이아웃 행 조회
     *
     * 본문(`content`)을 반환에 포함하지 않는다 — 설명·크기 등 본문 파생값만 계산해 담는다.
     * 편집 대상 본문은 상세 조회가 제공한다.
     *
     * @param  int  $templateId  템플릿 ID
     * @return Collection<int, array> 목록 행 배열 컬렉션
     */
    public function getListByTemplateId(int $templateId): SupportCollection;

    /**
     * 본문을 포함해 레이아웃을 청크 단위로 흘려 읽습니다 (내용 검색·참조 스캔용).
     *
     * {@see getByTemplateId()} 는 `content` 를 select 하지 않으므로 본문이 필요한 경로는
     * 반드시 이 메서드를 쓴다. 콜백이 `false` 를 돌려주면 순회를 멈춘다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  callable(TemplateLayout): (bool|null)  $callback  행마다 호출
     * @return void 반환값 없음
     */
    public function eachWithContent(int $templateId, callable $callback): void;

    /**
     * 지워진(soft delete) 행까지 포함해 이름으로 레이아웃 1건을 찾습니다.
     *
     * 유니크 키 `(template_id, name, source_type)` 는 지워진 행도 차지하므로, 생성·이름변경 전에
     * 이 메서드로 자리를 확인해야 중복 키로 터지지 않는다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $name  레이아웃 이름
     * @return TemplateLayout|null 없으면 null (지워진 행이면 `trashed()` 가 true)
     */
    public function findWithTrashedByName(int $templateId, string $name): ?TemplateLayout;

    /**
     * 지워진 레이아웃 행을 되살립니다.
     *
     * @param  TemplateLayout  $layout  지워진 행
     * @return TemplateLayout 되살린 행
     */
    public function restoreTrashed(TemplateLayout $layout): TemplateLayout;

    /**
     * 레이아웃을 soft delete 합니다 (행은 남고 조회에서 빠진다 — {@see deleteByName()} 은 영구 삭제).
     *
     * @param  TemplateLayout  $layout  지울 행
     * @return void 반환값 없음
     */
    public function softDelete(TemplateLayout $layout): void;

    /**
     * 레이아웃 행을 영구 삭제합니다 (이미 읽어 둔 행 — 지워진 행이어도 된다).
     *
     * 버전 이력(`template_layout_versions`)은 지우지 않는다 — 호출하는 Service 가 먼저
     * `LayoutVersionRepositoryInterface::deleteByLayoutIds()` 로 지운다(DB CASCADE 는 안전망).
     *
     * @param  TemplateLayout  $layout  지울 행
     * @return void 반환값 없음
     */
    public function forceDelete(TemplateLayout $layout): void;

    /**
     * 템플릿 안에서 이름으로 레이아웃 1건을 찾습니다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $name  레이아웃 이름 (확장자 없는 경로 모양 문자열)
     * @return TemplateLayout|null 없으면 null
     */
    public function findByName(int $templateId, string $name): ?TemplateLayout;

    /**
     * 특정 레이아웃을 영구 삭제 (템플릿 ID와 이름으로)
     *
     * soft delete 가 아닌 `forceDelete` 다. 이름으로 재등록될 수 있는 레이아웃
     * (파일 → DB 동기화 대상) 은 soft delete 잔여 행이 남으면 재등록이 충돌하므로
     * 파일 기준 동기화 경로와 동일하게 영구 삭제한다.
     *
     * 버전 이력(`template_layout_versions`)은 지우지 않는다 — 호출하는 Service 가 먼저
     * `LayoutVersionRepositoryInterface::deleteByLayoutIds()` 로 지운다(DB CASCADE 는 안전망).
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $name  레이아웃 이름
     * @return bool 삭제 여부 (대상 부재 시 false)
     */
    public function deleteByName(int $templateId, string $name): bool;

    /**
     * ID로 레이아웃 조회
     *
     * @param  int  $id  레이아웃 ID
     * @return TemplateLayout|null 찾은 레이아웃 모델 또는 null
     */
    public function findById(int $id): ?TemplateLayout;

    /**
     * 레이아웃이 존재하는지 확인
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $name  레이아웃 이름
     * @return bool 존재 여부
     */
    public function exists(int $templateId, string $name): bool;

    /**
     * overlay 대상(`target_layout`)이 이 템플릿에 실재하는지 확인 — 모듈 레이아웃의 논리 이름(`{모듈}.{name}`) 포함
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $name  overlay 대상 레이아웃 이름 (논리 이름)
     * @return bool 존재 여부
     */
    public function existsForOverlay(int $templateId, string $name): bool;

    /**
     * 특정 템플릿의 레이아웃 중 지정한 확장점(extension_point)을 정의한 것이 있는지 확인
     *
     * 레이아웃 content JSON 트리를 재귀 순회하여 `type: extension_point` 노드의
     * `name` 이 일치하는지 검사합니다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $extensionPointName  확장점 이름
     * @return bool 정의 존재 여부
     */
    public function hasExtensionPoint(int $templateId, string $extensionPointName): bool;

    /**
     * 지정 extension_point 를 포함하는 레이아웃 이름 목록을 반환합니다.
     *
     * 확장 편집 모드에서 extension_point 확장의 대표 호스트 레이아웃 선택(picker)용. 여러
     * 레이아웃에 같은 확장점이 있으면 모두 반환한다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $extensionPointName  확장점 이름
     * @return array<int, string> 호스트 레이아웃 이름 목록
     */
    public function findLayoutNamesWithExtensionPoint(int $templateId, string $extensionPointName): array;

    /**
     * 레이아웃 content 트리에 지정 노드 id 가 존재하는지 확인합니다.
     *
     * overlay 확장의 호스트 유효성 판정용 — overlay 는 `injections[].target_id` 위치에 주입되므로,
     * 호스트 레이아웃에 그 id 노드가 없으면 실제로 주입되지 않는다(`applyExtensions` no-op).
     * 노드 식별자는 `id` 또는 `props.id` 두 형태를 모두 검사한다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $layoutName  레이아웃 이름
     * @param  string  $nodeId  찾을 노드 id
     * @return bool 노드 id 존재 여부
     */
    public function layoutContainsNodeId(int $templateId, string $layoutName, string $nodeId): bool;

    /**
     * extends를 가진 자식 레이아웃 조회
     *
     * `extends` 칸 또는 본문 최상위 `extends` 가 부모 이름과 정확히 같은 행을 돌려준다
     * (템플릿 자기 레이아웃은 칸을 비우고 본문으로만 상속을 선언한다).
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $extendsName  extends 이름
     * @return Collection 자식 레이아웃 컬렉션
     */
    public function getChildrenByExtends(int $templateId, string $extendsName): Collection;

    /**
     * extends를 가진 자식 레이아웃의 **이름만** 조회합니다 — 본문을 결과에 들고 있지 않습니다.
     *
     * 판정은 {@see getChildrenByExtends()} 와 같다. 캐시 무효화·참조 검사처럼 이름만 필요한 호출처가 쓴다.
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $extendsName  extends 이름
     * @return array<int, string> 자식 레이아웃 이름 목록 (기본키 순)
     */
    public function getChildNamesByExtends(int $templateId, string $extendsName): array;

    /**
     * 레이아웃 업데이트
     *
     * @param  int  $id  레이아웃 ID
     * @param  array  $data  업데이트할 데이터
     * @return TemplateLayout 업데이트된 레이아웃 모델
     */
    public function update(int $id, array $data): TemplateLayout;

    /**
     * 레이아웃 content + lock_version 동시 갱신 (낙관적 잠금)
     *
     * Service 가 호출 직전에 expected_lock_version 검증을 마친 상태로,
     * 본 메서드는 content 교체와 lock_version 증가를 한 번의 UPDATE 로 수행한다.
     *
     * @param  int  $id  레이아웃 ID
     * @param  array  $content  전체 레이아웃 JSON content
     * @param  int  $newLockVersion  새 lock_version 값 (currentVersion + 1)
     * @return TemplateLayout 업데이트된 레이아웃 모델
     */
    public function updateContent(int $id, array $content, int $newLockVersion): TemplateLayout;

    /**
     * 특정 레이아웃의 최근 버전 목록 조회 (최신순)
     *
     * 버전 행은 저장할 때마다 쌓이고 정리되지 않으므로 조회 건수에 상한이 있습니다.
     * 목록이 쓰지 않는 `content`(버전마다 레이아웃 본문 사본)는 조회하지 않습니다.
     *
     * @param  int  $layoutId  레이아웃 ID
     * @param  int  $limit  조회할 최대 버전 수
     * @return Collection 버전 컬렉션
     */
    public function getVersionsByLayoutId(int $layoutId, int $limit = 100): Collection;

    /**
     * 특정 버전 조회
     *
     * @param  int  $layoutId  레이아웃 ID
     * @param  int  $version  버전 번호
     * @return TemplateLayoutVersion|null 찾은 버전 모델 또는 null
     */
    public function findVersionByNumber(int $layoutId, int $version): ?TemplateLayoutVersion;

    /**
     * 템플릿 오버라이드 레이아웃 찾기
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $layoutName  레이아웃 이름
     * @return TemplateLayout|null 찾은 레이아웃 모델 또는 null
     */
    public function findTemplateOverride(int $templateId, string $layoutName): ?TemplateLayout;

    /**
     * 모듈 기본 레이아웃 찾기
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $layoutName  레이아웃 이름
     * @return TemplateLayout|null 찾은 레이아웃 모델 또는 null
     */
    public function findModuleLayout(int $templateId, string $layoutName): ?TemplateLayout;

    /**
     * 특정 템플릿의 모든 레이아웃 이름 조회
     *
     * @param  int  $templateId  템플릿 ID
     * @return SupportCollection<int, string> 레이아웃 이름 컬렉션
     */
    public function getLayoutNamesByTemplateId(int $templateId): SupportCollection;

    /**
     * 특정 모듈의 모든 레이아웃 조회
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return Collection 레이아웃 컬렉션
     */
    public function getLayoutsByModule(string $moduleIdentifier): Collection;

    /**
     * 특정 템플릿에서 오버라이드된 모든 레이아웃 조회
     *
     * @param  int  $templateId  템플릿 ID
     * @return Collection 오버라이드 레이아웃 컬렉션
     */
    public function getOverriddenLayouts(int $templateId): Collection;

    /**
     * 특정 모듈의 레이아웃 중 템플릿에서 오버라이드된 것들 조회
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @param  int  $templateId  템플릿 ID
     * @return Collection 오버라이드 레이아웃 컬렉션
     */
    public function getModuleLayoutOverrides(string $moduleIdentifier, int $templateId): Collection;

    /**
     * 우선순위에 따라 레이아웃 조회 (오버라이드 우선)
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string  $name  레이아웃 이름
     * @return TemplateLayout|null 찾은 레이아웃 모델 또는 null
     */
    public function findByNameWithOverride(int $templateId, string $name): ?TemplateLayout;

    /**
     * 특정 템플릿의 모든 모듈 레이아웃 조회
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string|null  $moduleIdentifier  특정 모듈만 조회 (선택)
     * @return Collection 모듈 레이아웃 컬렉션
     */
    public function findModuleLayouts(int $templateId, ?string $moduleIdentifier = null): Collection;

    /**
     * 특정 템플릿의 모든 레이아웃 조회 (source_type 필터 옵션 포함)
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string|null  $sourceType  소스 타입 필터
     * @param  string|null  $sourceIdentifier  소스 식별자 필터
     * @return Collection 레이아웃 컬렉션
     */
    public function getByTemplateIdWithFilter(
        int $templateId,
        ?string $sourceType = null,
        ?string $sourceIdentifier = null
    ): Collection;

    /**
     * 특정 플러그인의 모든 레이아웃 조회
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return Collection 레이아웃 컬렉션
     */
    public function getLayoutsByPlugin(string $pluginIdentifier): Collection;

    /**
     * 특정 템플릿의 모든 플러그인 레이아웃 조회
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string|null  $pluginIdentifier  특정 플러그인만 조회 (선택)
     * @return Collection 플러그인 레이아웃 컬렉션
     */
    public function findPluginLayouts(int $templateId, ?string $pluginIdentifier = null): Collection;

    /**
     * 레이아웃 1건의 속성을 그대로 적어 넣습니다.
     *
     * `update()` 는 인자를 **본문(content)** 으로 취급하므로 `name`·`lock_version` 같은 열을
     * 바꿀 수 없다. 이름변경·휴지통 복구처럼 본문 밖 열을 함께 옮기는 연산이 모델을 직접
     * 저장하지 않도록 이 자리를 둔다.
     *
     * @param  int  $id  레이아웃 ID
     * @param  array<string, mixed>  $attributes  적용할 속성 (열 이름 => 값)
     * @return TemplateLayout 저장 후 다시 읽은 모델
     */
    public function saveAttributes(int $id, array $attributes): TemplateLayout;

    /**
     * 레이아웃을 생성하거나 업데이트합니다.
     *
     * @param  array  $attributes  조회 조건
     * @param  array  $values  생성/업데이트할 데이터
     * @return TemplateLayout 생성 또는 업데이트된 레이아웃 모델
     */
    public function updateOrCreate(array $attributes, array $values): TemplateLayout;

    /**
     * 특정 모듈의 soft delete된 레이아웃을 조회합니다.
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return Collection soft delete된 레이아웃 컬렉션
     */
    public function getTrashedByModule(string $moduleIdentifier): Collection;

    /**
     * 특정 모듈의 레이아웃을 soft delete합니다.
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return int soft delete된 레코드 수
     */
    public function softDeleteByModule(string $moduleIdentifier): int;

    /**
     * 특정 모듈의 레이아웃을 영구 삭제합니다 (soft delete 포함).
     *
     * 버전 이력(`template_layout_versions`)은 지우지 않는다 — 호출하는 Service 가 먼저
     * `LayoutVersionRepositoryInterface::deleteByLayoutIds()` 로 지운다(DB CASCADE 는 안전망).
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return int 삭제된 레코드 수
     */
    public function forceDeleteByModule(string $moduleIdentifier): int;

    /**
     * 특정 모듈의 레이아웃 개수를 반환합니다 (soft delete 포함).
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return int 레이아웃 개수
     */
    public function countByModule(string $moduleIdentifier): int;

    /**
     * 특정 모듈의 soft delete된 레이아웃을 복원합니다.
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return int 복원된 레코드 수
     */
    public function restoreByModule(string $moduleIdentifier): int;

    /**
     * 특정 모듈의 레이아웃들을 조회합니다 (soft delete 제외).
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return Collection 레이아웃 컬렉션
     */
    public function getByModuleIdentifier(string $moduleIdentifier): Collection;

    /**
     * 특정 확장(모듈 또는 플러그인)의 레이아웃들을 소스 타입과 함께 조회합니다.
     *
     * @param  string  $sourceIdentifier  확장 식별자
     * @param  LayoutSourceType  $sourceType  소스 타입 (Module 또는 Plugin)
     * @return Collection 레이아웃 컬렉션
     */
    public function getBySourceIdentifier(string $sourceIdentifier, LayoutSourceType $sourceType): Collection;

    /**
     * 출처(모듈·플러그인)의 soft delete 된 레이아웃을 조회합니다.
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입 — 같은 식별자의 다른 출처 행을 건드리지 않도록 반드시 가른다
     * @return Collection soft delete 된 레이아웃 컬렉션
     */
    public function getTrashedBySource(string $identifier, LayoutSourceType $sourceType): Collection;

    /**
     * 출처의 레이아웃을 soft delete 합니다 (확장 비활성화).
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return int soft delete 된 레코드 수
     */
    public function softDeleteBySource(string $identifier, LayoutSourceType $sourceType): int;

    /**
     * 출처의 soft delete 된 레이아웃을 복원합니다 (확장 재활성화).
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return int 복원된 레코드 수
     */
    public function restoreBySource(string $identifier, LayoutSourceType $sourceType): int;

    /**
     * 출처의 레이아웃을 영구 삭제합니다 (soft delete 포함, 확장 삭제).
     *
     * 버전 이력(`template_layout_versions`)은 지우지 않는다 — 호출하는 Service 가 먼저
     * `LayoutVersionRepositoryInterface::deleteByLayoutIds()` 로 지운다(DB CASCADE 는 안전망).
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return int 삭제된 레코드 수
     */
    public function forceDeleteBySource(string $identifier, LayoutSourceType $sourceType): int;

    /**
     * 출처의 레이아웃 개수를 반환합니다 (soft delete 포함).
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return int 레이아웃 개수
     */
    public function countBySource(string $identifier, LayoutSourceType $sourceType): int;

    /**
     * 특정 템플릿의 모든 레이아웃을 삭제합니다.
     *
     * 버전 이력(`template_layout_versions`)은 지우지 않는다 — 호출하는 Service 가 먼저
     * `LayoutVersionRepositoryInterface::deleteByLayoutIds()` 로 지운다(DB CASCADE 는 안전망).
     *
     * @param  int  $templateId  템플릿 ID
     * @return int 삭제된 레코드 수
     */
    public function deleteByTemplateId(int $templateId): int;

    /**
     * 특정 템플릿의 레이아웃 개수를 조회합니다.
     *
     * @param  int  $templateId  템플릿 ID
     * @return int 레이아웃 개수
     */
    public function countByTemplateId(int $templateId): int;

    /**
     * 특정 템플릿의 오버라이드 레이아웃들을 조회합니다.
     *
     * @param  int  $templateId  템플릿 ID
     * @return Collection 오버라이드 레이아웃 컬렉션
     */
    public function getOverridesByTemplateId(int $templateId): Collection;

    /**
     * 템플릿 설정 화면 행을 조회합니다 — 활성 관리자 템플릿마다 하나씩 교차 등록된 `{소유}.template_settings`.
     *
     * 오버라이드 행도 `source_type=template`·`source_identifier` 가 차 있으므로 이름까지 맞는 행만 고른다.
     *
     * @param  string  $ownerIdentifier  설정 화면을 가진 템플릿 식별자
     * @param  int|null  $hostTemplateId  등록된 관리자 템플릿 ID (null 이면 전체)
     * @return Collection 레이아웃 컬렉션
     */
    public function getTemplateSettingsLayouts(string $ownerIdentifier, ?int $hostTemplateId = null): Collection;

    /**
     * 특정 소스 식별자의 레이아웃을 모두 삭제합니다.
     *
     * 버전 이력(`template_layout_versions`)은 지우지 않는다 — 호출하는 Service 가 먼저
     * `LayoutVersionRepositoryInterface::deleteByLayoutIds()` 로 지운다(DB CASCADE 는 안전망).
     *
     * @param  string  $sourceIdentifier  소스 식별자 (모듈/템플릿 식별자)
     * @return int 삭제된 레코드 수
     */
    public function deleteBySourceIdentifier(string $sourceIdentifier): int;

    /**
     * 출처의 레이아웃 행을 지운 행까지 모두 조회합니다 (영구 삭제 직전 기록용).
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return Collection<int, TemplateLayout> 행 목록
     */
    public function getWithTrashedBySource(string $identifier, LayoutSourceType $sourceType): Collection;

    /**
     * 템플릿의 레이아웃 행을 지운 행까지 모두 조회합니다 (영구 삭제 직전 기록용).
     *
     * @param  int  $templateId  템플릿 ID
     * @return Collection<int, TemplateLayout> 행 목록
     */
    public function getWithTrashedByTemplateId(int $templateId): Collection;

    /**
     * 확장(모듈·플러그인)의 레이아웃 행을 **캐시 키 조립용 식별 컬럼만** 조회합니다.
     *
     * 본문(`content`)을 읽지 않고, 키에 쓰는 템플릿 식별자(`template` 관계)를 함께 싣는다.
     * 캐시 무효화처럼 본문이 필요 없는 경로는 {@see getBySourceIdentifier()} 대신 이것을 쓴다.
     *
     * @param  string  $sourceIdentifier  확장 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입 (Module 또는 Plugin)
     * @return Collection<int, TemplateLayout> 식별 컬럼만 채운 행 목록
     */
    public function getCacheKeyRowsBySource(string $sourceIdentifier, LayoutSourceType $sourceType): Collection;

    /**
     * 템플릿의 오버라이드 레이아웃을 **캐시 키 조립용 식별 컬럼만** 조회합니다.
     *
     * @param  int  $templateId  템플릿 ID
     * @return Collection<int, TemplateLayout> 식별 컬럼만 채운 행 목록
     */
    public function getOverrideCacheKeyRowsByTemplateId(int $templateId): Collection;

    /**
     * {@see getByTemplateIdWithFilter()} 와 같은 행을 이름순으로 **청크 단위로 흘려** 읽습니다 (본문 포함).
     *
     * @param  int  $templateId  템플릿 ID
     * @param  string|null  $sourceType  소스 타입 필터
     * @param  string|null  $sourceIdentifier  소스 식별자 필터
     * @param  bool  $nullIdentifierOnly  source_identifier 가 null 인 행만 (sourceIdentifier 가 null 일 때)
     * @return LazyCollection<int, TemplateLayout> 행 스트림
     */
    public function streamByTemplateIdWithFilter(int $templateId, ?string $sourceType = null, ?string $sourceIdentifier = null, bool $nullIdentifierOnly = true): LazyCollection;

    /**
     * {@see getBySourceIdentifier()} 와 같은 행을 **청크 단위로 흘려** 읽습니다 (본문 포함).
     *
     * @param  string  $sourceIdentifier  확장 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return LazyCollection<int, TemplateLayout> 행 스트림
     */
    public function streamBySourceIdentifier(string $sourceIdentifier, LayoutSourceType $sourceType): LazyCollection;

    /**
     * {@see getOverridesByTemplateId()} 와 같은 행을 **청크 단위로 흘려** 읽습니다 (본문 포함).
     *
     * @param  int  $templateId  템플릿 ID
     * @return LazyCollection<int, TemplateLayout> 행 스트림
     */
    public function streamOverridesByTemplateId(int $templateId): LazyCollection;

    /**
     * {@see getWithTrashedBySource()} 와 같은 행을 **청크 단위로 흘려** 읽습니다 (본문 포함).
     *
     * @param  string  $identifier  출처 식별자
     * @param  LayoutSourceType  $sourceType  출처 타입
     * @return LazyCollection<int, TemplateLayout> 행 스트림
     */
    public function streamWithTrashedBySource(string $identifier, LayoutSourceType $sourceType): LazyCollection;

    /**
     * {@see getWithTrashedByTemplateId()} 와 같은 행을 **청크 단위로 흘려** 읽습니다 (본문 포함).
     *
     * @param  int  $templateId  템플릿 ID
     * @return LazyCollection<int, TemplateLayout> 행 스트림
     */
    public function streamWithTrashedByTemplateId(int $templateId): LazyCollection;
}
