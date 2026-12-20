<?php

namespace Modules\Sirsoft\Ecommerce\Exports\Types;

use App\Extension\HookManager;
use App\Models\User;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Sirsoft\Ecommerce\Enums\ExportTypeEnum;
use Modules\Sirsoft\Ecommerce\Exports\ExportFieldType;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\MemberGradeExportListRequest;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;

/**
 * 회원 등급 현황 내보내기 — 회원 1명 = 1행.
 *
 * 등급 행이 없는 회원은 가입 등급으로 낸다. 집계 금액·횟수·마지막 확정일은 마지막 산정 때 저장한 값이다.
 */
class MemberGradeExportType extends AbstractExportType
{
    public const UNIT_MEMBER = 'member';

    /**
     * 한 번에 읽는 회원 수
     */
    private const CHUNK = 1000;

    /**
     * 등급 ID → 등급 (한 번 읽어 둔다)
     *
     * @var array<int, \Modules\Sirsoft\Ecommerce\Models\MemberGrade>|null
     */
    private ?array $gradeMap = null;

    /**
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소 — 내보내기 원천 질의
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소 — 가입 등급·등급 이름
     */
    public function __construct(
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly MemberGradeRepositoryInterface $grades,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return ExportTypeEnum::MEMBER_GRADES->value;
    }

    /**
     * {@inheritDoc}
     */
    public function labelKey(): string
    {
        return 'sirsoft-ecommerce::enums.export_type.member_grades';
    }

    /**
     * {@inheritDoc}
     */
    public function readPermission(): string
    {
        return 'sirsoft-ecommerce.member-grade-assignments.read';
    }

    /**
     * {@inheritDoc}
     */
    public function rowUnits(): array
    {
        return [self::UNIT_MEMBER => 'sirsoft-ecommerce::export.row_units.member'];
    }

    /**
     * {@inheritDoc}
     */
    public function dateTypes(): array
    {
        return [];
    }

    /**
     * {@inheritDoc}
     */
    public function periodRequired(): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function listRequestClass(): string
    {
        return MemberGradeExportListRequest::class;
    }

    /**
     * {@inheritDoc}
     */
    public function screenColumns(): array
    {
        $label = static fn (string $k) => 'sirsoft-ecommerce::export.screen.member_grades.'.$k;

        return [
            'member' => ['label_key' => $label('member'), 'fields' => ['member_grade.member_uuid', 'member_grade.member_name', 'member_grade.member_email']],
            'grade' => ['label_key' => $label('grade'), 'fields' => ['member_grade.grade_name']],
            'lock' => ['label_key' => $label('lock'), 'fields' => ['member_grade.locked', 'member_grade.locked_until']],
            'metrics' => ['label_key' => $label('metrics'), 'fields' => ['member_grade.purchase_amount', 'member_grade.order_count', 'member_grade.last_confirmed_at']],
            'changed' => ['label_key' => $label('changed'), 'fields' => ['member_grade.assigned_at']],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function excludedScreenColumns(): array
    {
        return [];
    }

    /**
     * {@inheritDoc}
     */
    protected function extendFields(array $fields, string $unit): mixed
    {
        return HookManager::applyFilters('sirsoft-ecommerce.export.member_grades.fields', $fields, $unit);
    }

    /**
     * {@inheritDoc}
     */
    protected function buildFields(string $unit): array
    {
        $groups = [];
        foreach ($this->screenColumns() as $screenKey => $def) {
            foreach ($def['fields'] as $fieldKey) {
                $groups[substr($fieldKey, strlen('member_grade.'))] = $screenKey;
            }
        }

        $fields = $this->declaredFields(UserGrade::class, 'member_grade', static fn (User $u) => self::gradeRowOf($u), $groups);

        $metric = static fn (User $u, string $key) => self::gradeRowOf($u)->metrics[$key] ?? null;
        $fields[] = $this->computed('member_grade.member_uuid', ExportFieldType::STRING, false, static fn (User $u) => $u->uuid, 'member');
        // 파일의 회원 이름은 실명이다(대조용 자료)
        $fields[] = $this->computed('member_grade.member_name', ExportFieldType::STRING, true, static fn (User $u) => (string) ($u->getAttribute('name') ?? ''), 'member');
        $fields[] = $this->computed('member_grade.member_email', ExportFieldType::STRING, true, static fn (User $u) => (string) ($u->getAttribute('email') ?? ''), 'member');
        $fields[] = $this->computed('member_grade.grade_name', ExportFieldType::STRING, false,
            fn (User $u) => $this->gradeName((int) $u->getAttribute('ug_grade_id')), 'grade');
        $fields[] = $this->computed('member_grade.purchase_amount', ExportFieldType::DECIMAL, false,
            static fn (User $u) => $metric($u, 'purchase_amount'), 'metrics');
        $fields[] = $this->computed('member_grade.order_count', ExportFieldType::INTEGER, false,
            static fn (User $u) => $metric($u, 'order_count'), 'metrics');
        $fields[] = $this->computed('member_grade.last_confirmed_at', ExportFieldType::STRING, false,
            static fn (User $u) => $metric($u, 'last_confirmed_at'), 'metrics');

        return $fields;
    }

    /**
     * 조인해 온 `ug_` 값으로 등급 행 모델을 만든다(행이 없는 회원은 빈 행).
     *
     * @param  User  $user  회원 행
     * @return UserGrade 등급 행
     */
    private static function gradeRowOf(User $user): UserGrade
    {
        $raw = [];
        foreach (['grade_id', 'locked', 'locked_until', 'assigned_at', 'last_promoted_at', 'evaluated_at', 'metrics'] as $column) {
            $raw[$column] = $user->getAttribute('ug_'.$column);
        }

        return (new UserGrade)->setRawAttributes($raw);
    }

    /**
     * 등급 이름 (현재 로케일).
     *
     * @param  int  $gradeId  등급 ID
     * @return string 이름 (없으면 빈 값)
     */
    private function gradeName(int $gradeId): string
    {
        $this->gradeMap ??= $this->grades->all()->keyBy('id')->all();

        return isset($this->gradeMap[$gradeId]) ? $this->gradeMap[$gradeId]->getLocalizedName() : '';
    }

    /**
     * {@inheritDoc}
     */
    public function query(array $filters, ?array $ids, User $requester, ?CarbonInterface $cutoff): Builder
    {
        return $this->userGrades->newExportQuery($filters, $ids, $this->grades->signupDefault()?->id);
    }

    /**
     * {@inheritDoc}
     */
    public function countRows(Builder $query, string $unit, ?CarbonInterface $cutoff = null): int
    {
        return (clone $query)->count();
    }

    /**
     * {@inheritDoc}
     */
    public function rows(Builder $query, string $unit, ?CarbonInterface $cutoff = null): Generator
    {
        $table = (new User)->getTable();
        foreach ((clone $query)->lazyByIdDesc(self::CHUNK, $table.'.id', 'id') as $user) {
            yield [$user, true, null];
        }
    }
}
