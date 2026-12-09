<?php

namespace Modules\Sirsoft\Page\Services;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Repositories\LayoutExtensionRepositoryInterface;
use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Exceptions\TemplateNotFoundException;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Services\TemplateService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Page\Enums\PlacementEmptyLocale;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Repositories\Contracts\PagePlacementRepositoryInterface;
use Modules\Sirsoft\Page\Repositories\Contracts\PageRepositoryInterface;
use Modules\Sirsoft\Page\Support\PageScreenUrl;
use Modules\Sirsoft\Page\Support\Placements\PlacementPositionDefinition;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * 페이지 화면 노출 서비스 — 자리별 배치의 조회, 저장, 순서 변경과 사이트에 내보낼 공개 응답 조립을 맡는다.
 *
 * 공개 응답은 자리와 언어마다 60초 캐시한다. 배치나 페이지가 바뀌면 그 자리의 버전 표지를 새로 만들어 모든 언어 캐시를
 * 한 번에 무효로 한다(언어 목록을 몰라도 된다). 등록되지 않은 자리의 배치는 지우지 않고 공개 응답에서만 뺀다.
 */
class PagePlacementService
{
    /**
     * 공개 응답 캐시 수명(초)
     */
    public const CACHE_TTL = 60;

    /**
     * 자리 캐시 버전 표지의 수명(초) — 공개 응답 캐시보다 길게 둔다. 먼저 사라지면 새 표지를 만든다.
     */
    private const VERSION_TTL = 86400;

    /**
     * 고른 항목 일괄 변경 동작
     */
    public const BULK_ACTIONS = ['activate', 'deactivate', 'detach'];

    /**
     * PagePlacementService 생성자
     *
     * @param  PagePlacementRepositoryInterface  $placements  배치 Repository
     * @param  PageRepositoryInterface  $pages  페이지 Repository(발행 여부 조회)
     * @param  PageContentMediaService  $contentMedia  본문 미디어 서비스(본문 주소 표현)
     * @param  CacheInterface  $cache  모듈 캐시 드라이버
     * @param  TemplateService  $templates  템플릿 서비스(활성 사용자 템플릿 조회)
     * @param  LayoutRepositoryInterface  $layouts  레이아웃 Repository(확장점이 있는 레이아웃 조회)
     * @param  LayoutExtensionRepositoryInterface  $layoutExtensions  레이아웃 확장 Repository(켜진 조각 조회)
     */
    public function __construct(
        private PagePlacementRepositoryInterface $placements,
        private PageRepositoryInterface $pages,
        private PageContentMediaService $contentMedia,
        private CacheInterface $cache,
        private TemplateService $templates,
        private LayoutRepositoryInterface $layouts,
        private LayoutExtensionRepositoryInterface $layoutExtensions,
    ) {}

    /**
     * 관리 화면이 쓰는 자리 목록을 반환합니다.
     *
     * 등록된 자리를 탭 순서로 내고, 배치가 남은 등록되지 않은 자리(자리를 더한 확장을 껐을 때)를 `registered: false` 로 뒤에 붙인다.
     * 이름은 문구 키(`label_key`, 화면이 번역) 또는 확장이 언어별로 준 이름(`label`, 현재 언어로 고른 값) 중 하나다.
     *
     * @return array<int, array<string, mixed>> 자리 목록
     */
    public function positions(): array
    {
        $counts = $this->placements->countsByPosition();
        $registry = $this->registry();
        // 활성 템플릿과 그 켜진 조각은 자리마다 다시 읽지 않고 한 번만 (흘려) 읽는다
        $template = $this->activeTemplateContext($registry->keys());

        $positions = array_values(array_map(fn (PlacementPositionDefinition $definition) => [
            'key' => $definition->key,
            'label_key' => $definition->labelKey(),
            'label' => $definition->label(),
            'registered' => true,
            'limit' => $definition->limit,
            'count' => $counts[$definition->key]['total'] ?? 0,
            'active_count' => $counts[$definition->key]['active'] ?? 0,
            'in_template' => $this->inActiveTemplate($definition->key, $template),
        ], $registry->all()));

        foreach (array_diff(array_keys($counts), $registry->keys()) as $key) {
            $positions[] = [
                'key' => $key,
                'label_key' => null,
                'label' => $key,
                'registered' => false,
                'limit' => 0,
                'count' => $counts[$key]['total'],
                'active_count' => 0,
                'in_template' => false,
            ];
        }

        return $positions;
    }

    /**
     * 탭 순서로 첫 번째 등록 자리의 키를 반환합니다 — 관리 목록이 자리를 받지 못했을 때 고르는 기본 자리.
     *
     * 자리 목록 전체(템플릿 판정 포함)를 만들지 않고 레지스트리 순서만 본다.
     *
     * @return string 자리 키, 등록된 자리가 없으면 빈 문자열
     */
    public function firstPositionKey(): string
    {
        return $this->registry()->keys()[0] ?? '';
    }

    /**
     * 자리에 올린 배치를 순서대로 반환합니다(관리 화면용).
     *
     * @param  string  $position  자리 키
     * @return Collection<int, PagePlacement> 배치 목록
     */
    public function listFor(string $position): Collection
    {
        return $this->placements->forPosition($position);
    }

    /**
     * 페이지가 올라가 있는 배치를 반환합니다(페이지 수정 화면용).
     *
     * @param  int  $pageId  페이지 ID
     * @return Collection<int, PagePlacement> 배치 목록
     */
    public function listForPage(int $pageId): Collection
    {
        return $this->placements->forPage($pageId);
    }

    /**
     * ID 로 배치를 조회합니다.
     *
     * @param  int  $id  배치 ID
     * @return PagePlacement 배치
     *
     * @throws ModelNotFoundException 없을 때
     */
    public function find(int $id): PagePlacement
    {
        return $this->placements->findOrFail($id);
    }

    /**
     * 페이지를 자리의 맨 뒤에 올립니다.
     *
     * @param  Page  $page  올릴 페이지
     * @param  array<string, mixed>  $data  검증을 통과한 값(position 과 표시 설정)
     * @return PagePlacement 만든 배치
     *
     * @throws AccessDeniedHttpException 수정 권한 범위 밖의 페이지일 때
     */
    public function create(Page $page, array $data): PagePlacement
    {
        $this->assertPageScope($page);

        HookManager::doAction('sirsoft-page.placement.before_create', $page, $data);
        $data = HookManager::applyFilters('sirsoft-page.placement.filter_create_data', $data, $page);

        $placement = DB::transaction(function () use ($page, $data) {
            $userId = Auth::id();

            return $this->placements->create([
                // 기본값을 여기서 채운다 — 컬럼 기본값에 맡기면 방금 만든 모델에는 그 값이 실리지 않아 응답이 꺼짐으로 나간다
                'is_active' => true,
                'show_title' => false,
                'show_more_link' => false,
                'max_height' => null,
                'empty_locale' => PlacementEmptyLocale::Hide->value,
                ...$this->optionValues($data),
                'position' => (string) $data['position'],
                'page_id' => $page->id,
                'sort_order' => $this->placements->maxSortOrder((string) $data['position']) + 1,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
        });

        HookManager::doAction('sirsoft-page.placement.after_create', $placement, $data);

        return $placement;
    }

    /**
     * 배치의 표시 설정을 고칩니다.
     *
     * @param  PagePlacement  $placement  배치
     * @param  array<string, mixed>  $data  검증을 통과한 값
     * @return PagePlacement 고친 배치
     *
     * @throws AccessDeniedHttpException 수정 권한 범위 밖의 페이지일 때
     */
    public function update(PagePlacement $placement, array $data): PagePlacement
    {
        $this->assertPlacementScope($placement);

        HookManager::doAction('sirsoft-page.placement.before_update', $placement, $data);
        $data = HookManager::applyFilters('sirsoft-page.placement.filter_update_data', $data, $placement);

        $snapshot = $placement->toArray();
        $placement = $this->placements->update($placement, [...$this->optionValues($data), 'updated_by' => Auth::id()]);

        HookManager::doAction('sirsoft-page.placement.after_update', $placement, $data, $snapshot);

        return $placement;
    }

    /**
     * 배치를 자리에서 뺍니다.
     *
     * @param  PagePlacement  $placement  배치
     * @return bool 뺐으면 true
     *
     * @throws AccessDeniedHttpException 수정 권한 범위 밖의 페이지일 때
     */
    public function delete(PagePlacement $placement): bool
    {
        $this->assertPlacementScope($placement);

        HookManager::doAction('sirsoft-page.placement.before_delete', $placement);

        $snapshot = $placement->toArray();
        $result = $this->placements->delete($placement);

        HookManager::doAction('sirsoft-page.placement.after_delete', $placement, $snapshot);

        return $result;
    }

    /**
     * 자리 안 순서를 바꿉니다.
     *
     * 순서는 그 자리 전체의 배열이지 페이지 한 건의 내용이 아니므로, 페이지별 소유 범위는 보지 않고 라우트의 수정 권한만 본다.
     *
     * @param  string  $position  자리 키
     * @param  array<int, int>  $ids  새 순서의 배치 ID
     * @return Collection<int, PagePlacement> 바뀐 순서의 배치 목록
     */
    public function reorder(string $position, array $ids): Collection
    {
        HookManager::doAction('sirsoft-page.placement.before_reorder', $position, $ids);

        DB::transaction(fn () => $this->placements->reorder($position, $ids));

        HookManager::doAction('sirsoft-page.placement.after_reorder', $position, $ids);

        return $this->placements->forPosition($position);
    }

    /**
     * 고른 배치를 한 번에 켜거나 끄거나 뺍니다 — 한 건이라도 권한 범위 밖이면 전체를 되돌린다.
     *
     * @param  array<int, int>  $ids  배치 ID 목록
     * @param  string  $action  동작(activate, deactivate, detach)
     * @return int 바꾼 건수
     *
     * @throws AccessDeniedHttpException 수정 권한 범위 밖의 페이지가 섞여 있을 때
     */
    public function bulk(array $ids, string $action): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids, $action) {
            $count = 0;
            foreach ($this->placements->findMany($ids) as $placement) {
                if ($action === 'detach') {
                    $this->delete($placement);
                } else {
                    $this->update($placement, ['is_active' => $action === 'activate']);
                }
                $count++;
            }

            return $count;
        });
    }

    /**
     * 페이지 수정 화면이 보낸 자리 지정을 한 번에 맞춥니다.
     *
     * 받은 자리는 올리거나(없으면 그 자리 맨 뒤) 설정을 고치고, 받지 않은 **등록된** 자리에서는 뺀다.
     * 등록되지 않은 자리의 배치는 이 화면에 나오지 않으므로 건드리지 않는다.
     *
     * @param  Page  $page  페이지
     * @param  array<int, array<string, mixed>>  $items  자리별 값(position 과 표시 설정)
     * @return Collection<int, PagePlacement> 맞춘 뒤 그 페이지의 배치 목록
     *
     * @throws AccessDeniedHttpException 수정 권한 범위 밖의 페이지일 때
     */
    public function syncForPage(Page $page, array $items): Collection
    {
        $this->assertPageScope($page);

        DB::transaction(function () use ($page, $items) {
            $existing = $this->placements->forPage($page->id)->keyBy('position');
            $wanted = [];
            foreach ($items as $item) {
                $position = (string) $item['position'];
                $wanted[$position] = true;
                if ($existing->has($position)) {
                    $this->update($existing->get($position), $item);
                } else {
                    $this->create($page, $item);
                }
            }

            $registered = $this->registry()->keys();
            foreach ($existing as $position => $placement) {
                if (! isset($wanted[$position]) && in_array($position, $registered, true)) {
                    $this->delete($placement);
                }
            }
        });

        return $this->placements->forPage($page->id);
    }

    /**
     * 자리의 공개 응답 항목을 반환합니다 — 등록된 자리의 켜진 항목 가운데 발행된 페이지만, 빈 번역 처리를 거친 뒤.
     *
     * @param  string  $position  자리 키
     * @param  string  $locale  요청 언어
     * @return array<int, array<string, mixed>> 항목 목록 (등록되지 않은 자리면 빈 목록)
     */
    public function publicItems(string $position, string $locale): array
    {
        if (! $this->registry()->isRegistered($position)) {
            return [];
        }

        $key = 'placements:'.$position.':v'.$this->marker($this->versionKey($position)).':'.$locale;
        $items = $this->cache->get($key);
        if (! is_array($items)) {
            $items = $this->buildPublicItems($position, $locale);
            $this->cache->put($key, $items, self::CACHE_TTL);
        }

        $filtered = HookManager::applyFilters('sirsoft-page.placement.filter_public_items', $items, $position, $locale);

        return is_array($filtered) ? array_values($filtered) : $items;
    }

    /**
     * 공개 응답 캐시를 비웁니다 — 자리를 주면 그 자리만, 아니면 아는 모든 자리(등록된 자리와 배치가 남은 자리).
     *
     * @param  string|null  $position  자리 키
     * @return void 반환값 없음
     */
    public function invalidate(?string $position = null): void
    {
        $positions = $position !== null
            ? [$position]
            : array_values(array_unique([...$this->registry()->keys(), ...$this->placements->positionKeys()]));

        foreach ($positions as $key) {
            $this->cache->put($this->versionKey($key), bin2hex(random_bytes(6)), self::VERSION_TTL);
        }
    }

    /**
     * 페이지가 올라가 있는 자리의 공개 응답 캐시를 비웁니다.
     *
     * @param  int  $pageId  페이지 ID
     * @return void 반환값 없음
     */
    public function invalidateForPage(int $pageId): void
    {
        foreach ($this->placements->forPage($pageId)->pluck('position')->unique() as $position) {
            $this->invalidate((string) $position);
        }
    }

    /**
     * 주소 목록이 지금 열람 가능한지 반환합니다.
     *
     * 사이트 안 페이지 주소(`/page/{slug}`)만 판정하고, 그 밖의 주소(외부 주소, 다른 화면)는 늘 true 다.
     *
     * @param  array<int, string>  $paths  주소 목록
     * @return array<string, bool> 주소 => 열람 가능 여부
     */
    public function availability(array $paths): array
    {
        $slugs = [];
        foreach ($paths as $path) {
            $slug = self::slugFromPath($path);
            if ($slug !== null) {
                $slugs[$path] = $slug;
            }
        }

        $published = array_flip($this->pages->publishedSlugs(array_values(array_unique($slugs))));
        $result = [];
        foreach ($paths as $path) {
            $result[$path] = ! isset($slugs[$path]) || isset($published[$slugs[$path]]);
        }

        return $result;
    }

    /**
     * 사이트 안 페이지 주소에서 슬러그를 떼어 냅니다.
     *
     * @param  string  $path  주소
     * @return string|null 슬러그 (페이지 주소가 아니면 null)
     */
    public static function slugFromPath(string $path): ?string
    {
        $path = (string) strtok($path, '?#');

        return preg_match('#^/page/([a-z0-9\-]+)/?$#', $path, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * 요청 값에서 표시 설정만 골라 저장 값으로 바꿉니다.
     *
     * @param  array<string, mixed>  $data  검증을 통과한 값
     * @return array<string, mixed> 저장 값
     */
    private function optionValues(array $data): array
    {
        $values = [];
        foreach (['is_active', 'show_title', 'show_more_link'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $values[$flag] = (bool) $data[$flag];
            }
        }
        if (array_key_exists('max_height', $data)) {
            $values['max_height'] = $data['max_height'] === null || $data['max_height'] === '' ? null : (int) $data['max_height'];
        }
        if (array_key_exists('empty_locale', $data) && $data['empty_locale'] !== null) {
            $values['empty_locale'] = $data['empty_locale'] instanceof PlacementEmptyLocale
                ? $data['empty_locale']->value
                : (string) $data['empty_locale'];
        }

        return $values;
    }

    /**
     * DB 에서 공개 응답 항목을 만듭니다.
     *
     * @param  string  $position  자리 키
     * @param  string  $locale  요청 언어
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function buildPublicItems(string $position, string $locale): array
    {
        $items = [];
        foreach ($this->placements->exposedForPosition($position) as $placement) {
            $page = $placement->page;
            if ($page === null) {
                continue;
            }

            $content = $this->contentFor($page, $locale, $placement->empty_locale ?? PlacementEmptyLocale::Hide);
            if ($content === null) {
                continue;
            }

            $items[] = [
                'id' => $placement->id,
                'slug' => $page->slug,
                'title' => $page->getLocalizedTitle($locale),
                // 발행된 페이지만 여기 오므로 본문 미디어는 정식 주소다 — 정적 캐시와 충돌하지 않는다
                'content' => $this->contentMedia->presentContent($content, true, (int) $page->id),
                'content_mode' => $page->content_mode ?? 'html',
                'show_title' => (bool) $placement->show_title,
                'show_more_link' => (bool) $placement->show_more_link,
                'max_height' => $placement->max_height,
                'url' => PageScreenUrl::show((string) $page->slug),
            ];
        }

        return $items;
    }

    /**
     * 그 언어로 내보낼 본문을 고릅니다 — 비어 있으면 항목 설정대로 숨기거나 사이트 기본 언어 본문으로 대신한다.
     *
     * @param  Page  $page  페이지
     * @param  string  $locale  요청 언어
     * @param  PlacementEmptyLocale  $emptyLocale  빈 번역 처리
     * @return string|null 본문 (내보내지 않으면 null)
     */
    private function contentFor(Page $page, string $locale, PlacementEmptyLocale $emptyLocale): ?string
    {
        $content = $page->content;
        if (! is_array($content)) {
            // 다국어로 나뉘지 않은 옛 본문은 모든 언어의 본문이다
            return self::isBlank((string) ($content ?? '')) ? null : (string) $content;
        }

        $current = is_string($content[$locale] ?? null) ? $content[$locale] : '';
        if (! self::isBlank($current)) {
            return $current;
        }
        if ($emptyLocale !== PlacementEmptyLocale::Fallback) {
            return null;
        }

        $siteLocale = (string) config('app.site_locale', config('app.locale'));
        $fallback = is_string($content[$siteLocale] ?? null) ? $content[$siteLocale] : '';

        return self::isBlank($fallback) ? null : $fallback;
    }

    /**
     * 본문이 비었는지 반환합니다 — 글자가 없어도 그림, 동영상 같은 매체가 있으면 빈 본문이 아니다.
     *
     * @param  string  $html  본문
     * @return bool 비었으면 true
     */
    private static function isBlank(string $html): bool
    {
        if (preg_match('/<(img|video|audio|iframe|svg|picture|table|hr)\b/i', $html) === 1) {
            return false;
        }

        return trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5))) === '';
    }

    /**
     * 활성 사용자 템플릿 화면에 그 이름의 확장점이 있는지 반환합니다 — 판정하지 못하면 없는 것으로 본다.
     *
     * 레이아웃 본문뿐 아니라 그 템플릿에 붙은 **켜진 레이아웃 확장 조각**도 본다. 자리를 더한 확장이 템플릿 레이아웃이 아니라
     * 자기 조각(예: 푸터 뒤에 붙는 조각) 안에 확장점을 열어도 사이트에는 항목이 보이므로, 그 자리를 「없는 자리」로 안내하면
     * 운영자가 멀쩡한 자리를 고장으로 안다.
     *
     * @param  string  $position  자리 키
     * @param  array{id: int, fragment_positions: array<string, true>}|null  $template  활성 템플릿 문맥(`activeTemplateContext()`), 없으면 null
     * @return bool 있으면 true
     */
    private function inActiveTemplate(string $position, ?array $template): bool
    {
        if ($template === null) {
            return false;
        }

        try {
            if ($this->layouts->findLayoutNamesWithExtensionPoint($template['id'], $position) !== []) {
                return true;
            }

            return isset($template['fragment_positions'][$position]);
        } catch (Throwable $e) {
            Log::warning('페이지 노출 자리가 사이트 템플릿에 있는지 확인하지 못했습니다', ['position' => $position, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * 활성 사용자 템플릿과, 그 템플릿에 붙은 켜진 레이아웃 확장 조각이 여는 자리를 한 번에 읽습니다.
     *
     * 조각 본문은 청크로 흘려 읽고 자리 판정만 남긴다 — 조각을 전량 적재하면 조각이 많은 사이트에서 메모리 한도가 작은
     * 호스팅의 관리 화면이 죽는다(저장소의 흘려 읽기판이 있는 조회는 전량판을 쓰지 않는다).
     *
     * @param  array<int, string>  $positions  판정할 자리 키 목록
     * @return array{id: int, fragment_positions: array<string, true>}|null 템플릿 ID 와 조각이 연 자리 집합, 판정할 수 없으면 null
     */
    private function activeTemplateContext(array $positions): ?array
    {
        try {
            $template = $this->templates->findByIdentifier($this->templates->getActiveTemplateIdentifier('user'));
            if ($template === null) {
                return null;
            }

            $opened = [];
            foreach ($this->layoutExtensions->streamByTemplateId((int) $template->id) as $extension) {
                foreach ($positions as $position) {
                    // 확장점 조각은 `components` 에, overlay 조각은 `injections[].components` 에 노드를 둔다
                    if (! isset($opened[$position])
                        && (self::opensExtensionPoint($extension->content['components'] ?? [], $position)
                            || self::opensExtensionPoint($extension->content['injections'] ?? [], $position))) {
                        $opened[$position] = true;
                    }
                }
                if (count($opened) === count($positions)) {
                    break;
                }
            }

            return ['id' => (int) $template->id, 'fragment_positions' => $opened];
        } catch (TemplateNotFoundException) {
            return null;
        } catch (Throwable $e) {
            Log::warning('페이지 노출 자리가 사이트 템플릿에 있는지 확인하지 못했습니다', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 조각의 노드 트리 안에 그 이름의 확장점 노드가 있는지 반환합니다.
     *
     * 조각이 **겨냥하는** 확장점(최상위 `extension_point` 키)은 세지 않는다 — 그것은 남이 연 자리에 붙는다는 뜻이지 자리를
     * 여는 것이 아니다. 그래서 `components`(확장점 조각)와 `injections`(overlay 조각) 아래 노드만 본다. 코어의 같은 탐색
     * (`LayoutRepository::containsExtensionPoint`)은 비공개라 조각 본문에 쓸 수 없어 같은 규칙을 여기 둔다.
     *
     * @param  mixed  $node  노드 또는 노드 목록
     * @param  string  $name  확장점 이름
     * @return bool 있으면 true
     */
    private static function opensExtensionPoint(mixed $node, string $name): bool
    {
        if (! is_array($node)) {
            return false;
        }
        if (($node['type'] ?? null) === 'extension_point' && ($node['name'] ?? null) === $name) {
            return true;
        }
        foreach ($node as $child) {
            if (is_array($child) && self::opensExtensionPoint($child, $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 페이지가 수정 권한 범위 안인지 확인합니다.
     *
     * 배치 라우트에는 `{page}` 파라미터가 없어 권한 미들웨어의 범위 검사가 통째로 건너뛰어진다 — 페이지 수정 경로와 같은 판정을 여기서 다시 한다.
     *
     * @param  Page  $page  페이지
     * @return void 반환값 없음
     *
     * @throws AccessDeniedHttpException 범위 밖일 때
     */
    private function assertPageScope(Page $page): void
    {
        if (! PermissionHelper::checkScopeAccess($page, 'sirsoft-page.pages.update')) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }
    }

    /**
     * 배치의 페이지가 수정 권한 범위 안인지 확인합니다 — 페이지가 이미 없는 배치는 누구나(수정 권한자) 정리할 수 있다.
     *
     * @param  PagePlacement  $placement  배치
     * @return void 반환값 없음
     *
     * @throws AccessDeniedHttpException 범위 밖일 때
     */
    private function assertPlacementScope(PagePlacement $placement): void
    {
        $placement->loadMissing('page');
        if ($placement->page !== null) {
            $this->assertPageScope($placement->page);
        }
    }

    /**
     * 버전 표지 하나를 꺼내거나(없으면) 새로 만들어 둡니다.
     *
     * 표지는 다시 쓰지 않는 임의 값이다 — 순번이면 표지가 먼저 만료될 때 처음 순번으로 돌아가, 아직 살아 있는 고치기 전 캐시와
     * 같은 키를 만들어 옛 화면을 다시 낸다.
     *
     * @param  string  $key  버전 키
     * @return string 버전 표지
     */
    private function marker(string $key): string
    {
        $version = $this->cache->get($key);
        if (is_string($version) && $version !== '') {
            return $version;
        }

        $version = bin2hex(random_bytes(6));
        $this->cache->put($key, $version, self::VERSION_TTL);

        return $version;
    }

    /**
     * 자리의 캐시 버전 키를 반환합니다.
     *
     * @param  string  $position  자리 키
     * @return string 버전 키
     */
    private function versionKey(string $position): string
    {
        return 'placements:version:'.$position;
    }

    /**
     * 자리 레지스트리를 꺼냅니다 — 생성자에서 쥐지 않는다. 레지스트리는 요청 단위로 공유되므로, 오래 사는 객체가 옛 자리 목록을
     * 붙들지 않게 쓸 때마다 컨테이너에서 받는다.
     *
     * @return PlacementPositionRegistry 자리 레지스트리
     */
    private function registry(): PlacementPositionRegistry
    {
        return app(PlacementPositionRegistry::class);
    }
}
