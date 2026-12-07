<?php

namespace Modules\Sirsoft\Page\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Sirsoft\Page\Repositories\Contracts\PagePlacementRepositoryInterface;
use Modules\Sirsoft\Page\Services\PlacementPositionRegistry;

/**
 * 자리에 페이지를 올릴 수 있는지 확인한다 — 등록된 자리인지, 같은 페이지가 이미 올라가 있지 않은지, 자리의 상한에 닿지 않았는지.
 *
 * 상한은 박지 않고 자리 레지스트리의 정의에서 읽는다(정의에 없으면 5). 페이지 수정 화면의 일괄 저장처럼 이미 올라간 자리를
 * 다시 보내는 요청은 `$allowExisting` 으로 그 자리를 통과시킨다(설정만 고치는 것이라 상한과 무관하다).
 */
class PlacementLimitRule implements DataAwareRule, ValidationRule
{
    /**
     * 검증 중인 전체 데이터
     *
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * PlacementLimitRule 생성자
     *
     * @param  int|null  $pageId  올릴 페이지 ID (null 이면 요청의 `page_id` 를 읽는다)
     * @param  bool  $allowExisting  이미 올라간 자리를 통과시킬지
     */
    public function __construct(
        private ?int $pageId = null,
        private bool $allowExisting = false,
    ) {}

    /**
     * 검증 중인 전체 데이터를 받습니다.
     *
     * @param  array<string, mixed>  $data  전체 데이터
     * @return static 자기 자신
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * 검증을 실행합니다.
     *
     * @param  string  $attribute  속성 이름
     * @param  mixed  $value  자리 키
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $registry = app(PlacementPositionRegistry::class);
        if (! is_string($value) || ! $registry->isRegistered($value)) {
            $fail(__('sirsoft-page::validation.placement.position_unregistered'));

            return;
        }

        $placements = app(PagePlacementRepositoryInterface::class);
        $pageId = $this->pageId ?? (is_numeric($this->data['page_id'] ?? null) ? (int) $this->data['page_id'] : null);

        if ($pageId !== null && $placements->existsFor($value, $pageId)) {
            if (! $this->allowExisting) {
                $fail(__('sirsoft-page::validation.placement.duplicate'));
            }

            return;
        }

        $limit = $registry->limitFor($value);
        if ($placements->countForPosition($value) >= $limit) {
            $fail(__('sirsoft-page::validation.placement.limit_exceeded', ['limit' => $limit]));
        }
    }
}
