<?php

namespace Modules\Sirsoft\Ecommerce\Fields;

use App\Fields\FieldContext;
use App\Fields\FieldFormSchema;
use App\Fields\FieldRegistry;
use App\Fields\FieldRuleFactory;
use App\Fields\FieldValueService;
use App\Models\FieldDefinition;
use App\Models\User;
use App\Support\LocalizedValue;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\Category;

/**
 * 분류 추가 항목 — 상점 전체에 한 벌인 항목 집합(`sirsoft-ecommerce.category`)의 규칙·저장·읽기.
 *
 * 그누보드5 분류 여분필드(`ca_1~10`)를 대신한다. 항목 표는 코어 공용 항목 API(`/api/admin/field-sets/{집합}/fields`)가 맡고,
 * 운영자는 쇼핑몰 환경설정 > 상품 진열 탭에서 항목을 만든다. 값은 분류 등록·수정 요청의 `extra_fields.{항목 키}` 로 받아
 * 공용 값 테이블(소유자 종류 `ecommerce_category`)에 저장하고, 관리자·사용자 분류 응답에 싣는다.
 *
 * @since 1.4.3
 */
class CategoryFields
{
    /** 집합 식별자 */
    public const SET = 'sirsoft-ecommerce.category';

    /** 요청 묶음 키 */
    public const BUNDLE = 'extra_fields';

    /** 표면 — 관리자 분류 폼 */
    public const SURFACE = 'category_form';

    /** 값 소유자 종류 */
    public const OWNER_TYPE = 'ecommerce_category';

    /** 응답에 미리 읽어 둔 값을 얹는 관계 이름 */
    public const PRELOADED = 'extraFieldValues';

    /**
     * 받는 유형 — 분류 폼에는 파일을 올릴 자리와 주소 검색이 없다.
     *
     * @var array<int, string>
     */
    public const ALLOWED_TYPES = [
        'text', 'textarea', 'number', 'boolean', 'date', 'datetime', 'date_range',
        'choice', 'multi_choice', 'phone', 'email', 'url',
    ];

    /**
     * @param  FieldRegistry  $registry  항목 등록소
     * @param  FieldRuleFactory  $ruleFactory  검증 규칙 생성기
     * @param  FieldValueService  $valueService  값 저장소
     * @param  FieldFormSchema  $schema  화면 계약 생성기
     */
    public function __construct(
        protected FieldRegistry $registry,
        protected FieldRuleFactory $ruleFactory,
        protected FieldValueService $valueService,
        protected FieldFormSchema $schema,
    ) {}

    /**
     * 항목 문맥을 만듭니다.
     *
     * @param  User|null  $actor  요청한 관리자
     * @param  Category|null  $owner  분류 (등록이면 null)
     * @return FieldContext 문맥
     */
    public function context(?User $actor, ?Category $owner = null): FieldContext
    {
        return new FieldContext(surface: self::SURFACE, owner: $owner, actor: $actor);
    }

    /**
     * 분류 등록·수정 요청의 추가 항목 검증 규칙을 반환합니다 (항목이 없으면 빈 배열 — 종전 요청과 같다).
     *
     * @param  User|null  $actor  요청한 관리자
     * @param  Category|null  $category  수정 중인 분류
     * @return array<string, mixed> 규칙
     */
    public function rules(?User $actor, ?Category $category = null): array
    {
        $rules = array_filter(
            $this->ruleFactory->rules(self::SET, $this->context($actor, $category)),
            fn (string $attribute) => str_starts_with($attribute, self::BUNDLE.'.'),
            ARRAY_FILTER_USE_KEY,
        );

        return $rules === [] ? [] : [self::BUNDLE => ['nullable', 'array']] + $rules;
    }

    /**
     * 검증 오류에 쓸 항목 이름을 반환합니다.
     *
     * @param  User|null  $actor  요청한 관리자
     * @return array<string, string> 속성 => 이름
     */
    public function attributes(?User $actor): array
    {
        return $this->ruleFactory->attributes(self::SET, $this->context($actor), skipColumns: true);
    }

    /**
     * 분류 폼이 그릴 항목 계약을 반환합니다.
     *
     * @param  User|null  $actor  요청한 관리자
     * @return array{fields_version: mixed, fields: array<int, array<string, mixed>>} 정의 버전과 항목 계약
     */
    public function formPayload(?User $actor): array
    {
        $fields = [];
        foreach ($this->schema->forSurface(self::SET, $this->context($actor)) as $field) {
            if (str_starts_with((string) $field['name'], self::BUNDLE.'.') && $field['renderer'] !== 'unsupported') {
                $fields[] = $field;
            }
        }

        return ['fields_version' => $this->registry->version(self::SET), 'fields' => $fields];
    }

    /**
     * 요청의 추가 항목 값을 저장합니다 (보내지 않은 항목은 그대로 둔다).
     *
     * @param  Category  $category  분류
     * @param  mixed  $input  `extra_fields` 값
     * @param  User|null  $actor  요청한 관리자
     * @return array<string, mixed> 저장한 항목 키 => 값
     */
    public function store(Category $category, mixed $input, ?User $actor): array
    {
        if (! is_array($input) || $input === []) {
            return [];
        }

        $context = $this->context($actor, $category);
        $parts = $this->valueService->partition(self::SET, [self::BUNDLE => $input], $context);

        return $this->valueService->write($category, self::SET, $parts['values'], $context);
    }

    /**
     * 분류를 지울 때 그 분류의 추가 항목 값을 지웁니다.
     *
     * @param  Category  $category  분류
     * @return int 지운 행 수
     */
    public function purge(Category $category): int
    {
        return $this->valueService->purgeOwner($category, self::SET);
    }

    /**
     * 분류 여럿(하위 분류 포함)의 값을 한 번에 읽어 각 분류에 얹습니다 — 응답이 분류마다 따로 읽지 않게.
     *
     * @param  iterable<int, Category>  $categories  분류 목록 (불러온 하위 분류까지 따라간다)
     * @return void 반환값 없음
     */
    public function preload(iterable $categories): void
    {
        $all = new Collection;
        $walk = function (iterable $items) use (&$walk, $all): void {
            foreach ($items as $category) {
                if (! $category instanceof Category || $all->contains(fn (Category $seen) => $seen->is($category))) {
                    continue;
                }
                $all->push($category);
                if ($category->relationLoaded('children')) {
                    $walk($category->children);
                }
            }
        };
        $walk($categories);

        if ($all->isEmpty()) {
            return;
        }

        $definitions = $this->definitions();
        $values = $definitions->isEmpty() ? [] : $this->valueService->preload($all, self::SET, $definitions);
        foreach ($all as $category) {
            $category->setRelation(self::PRELOADED, $values[$category->getKey()] ?? []);
        }
    }

    /**
     * 응답에 실을 분류의 추가 항목 값을 반환합니다.
     *
     * `extra_fields` 는 폼이 되받는 값(키 => 값, 빈 값은 뺀다), `extra_field_items` 는 보기용 줄(이름·보기 글)이다.
     *
     * @param  Category  $category  분류
     * @return array{extra_fields: object, extra_field_items: array<int, array{key: string, label: string, value: mixed, display: ?string}>} 응답 조각
     */
    public function present(Category $category): array
    {
        $definitions = $this->definitions();
        if ($definitions->isEmpty() || ! $category->exists) {
            return ['extra_fields' => new \stdClass, 'extra_field_items' => []];
        }

        $values = $category->relationLoaded(self::PRELOADED)
            ? (array) $category->getRelation(self::PRELOADED)
            : $this->valueService->read($category, self::SET, $definitions);

        $raw = [];
        $items = [];
        foreach ($definitions as $definition) {
            $value = $values[$definition->key] ?? null;
            if ($value === null || $this->valueService->isEmpty($definition, $value)) {
                continue;
            }
            $raw[$definition->key] = $value;
            $items[] = [
                'key' => (string) $definition->key,
                'label' => (string) (LocalizedValue::pick(is_array($definition->name) ? $definition->name : []) ?? $definition->key),
                'value' => $value,
                'display' => $this->valueService->display($definition, $value),
            ];
        }

        return ['extra_fields' => (object) $raw, 'extra_field_items' => $items];
    }

    /**
     * 지금 쓰는 항목 정의를 반환합니다 (받는 유형만).
     *
     * @return Collection<int, FieldDefinition> 항목 정의
     */
    protected function definitions(): Collection
    {
        return $this->registry->active(self::SET)
            ->filter(fn (FieldDefinition $definition) => in_array((string) $definition->type, self::ALLOWED_TYPES, true))
            ->values();
    }
}
