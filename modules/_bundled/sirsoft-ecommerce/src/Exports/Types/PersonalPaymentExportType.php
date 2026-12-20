<?php

namespace Modules\Sirsoft\Ecommerce\Exports\Types;

use App\Extension\HookManager;
use App\Models\User;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Sirsoft\Ecommerce\Enums\ExportTypeEnum;
use Modules\Sirsoft\Ecommerce\Exports\ExportFieldType;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment\PersonalPaymentListRequest;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;

/**
 * 개인결제 내역 내보내기 — 개인결제 1건 = 1행
 *
 * 대상 행은 관리자 목록과 **같은 필터 메서드**(`PersonalPaymentRepository::newExportQuery()`)로 만든다.
 * 실행 권한은 내보내기 권한 + 개인결제 조회 권한(`personal-payments.read`)이다.
 */
class PersonalPaymentExportType extends AbstractExportType
{
    public const UNIT_PAYMENT = 'personal_payment';

    /** 한 번에 읽는 건수 */
    private const CHUNK = 500;

    /**
     * @param  PersonalPaymentRepositoryInterface  $payments  개인결제 저장소
     */
    public function __construct(
        private readonly PersonalPaymentRepositoryInterface $payments,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return ExportTypeEnum::PERSONAL_PAYMENTS->value;
    }

    /**
     * {@inheritDoc}
     */
    public function labelKey(): string
    {
        return 'sirsoft-ecommerce::enums.export_type.personal_payments';
    }

    /**
     * {@inheritDoc}
     */
    public function readPermission(): string
    {
        return 'sirsoft-ecommerce.personal-payments.read';
    }

    /**
     * {@inheritDoc}
     */
    public function rowUnits(): array
    {
        return [self::UNIT_PAYMENT => 'sirsoft-ecommerce::export.row_units.personal_payment'];
    }

    /**
     * {@inheritDoc}
     */
    public function dateTypes(): array
    {
        return [
            'created_at' => 'sirsoft-ecommerce::export.date_types.personal_payments.created_at',
            'paid_at' => 'sirsoft-ecommerce::export.date_types.personal_payments.paid_at',
            'expires_at' => 'sirsoft-ecommerce::export.date_types.personal_payments.expires_at',
        ];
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
        return PersonalPaymentListRequest::class;
    }

    /**
     * {@inheritDoc}
     */
    public function screenColumns(): array
    {
        $label = static fn (string $k) => 'sirsoft-ecommerce::export.screen.personal_payments.'.$k;

        return [
            'payment_number' => ['label_key' => $label('payment_number'), 'fields' => ['pp.payment_number']],
            'status' => ['label_key' => $label('status'), 'fields' => ['pp.status']],
            'recipient' => ['label_key' => $label('recipient'), 'fields' => ['pp.recipient_name', 'pp.recipient_phone', 'pp.recipient_email', 'pp.member_uuid']],
            'title' => ['label_key' => $label('title'), 'fields' => ['pp.title', 'pp.content']],
            'amount' => ['label_key' => $label('amount'), 'fields' => ['pp.currency', 'pp.amount', 'pp.tax_type']],
            'order' => ['label_key' => $label('order'), 'fields' => ['pp.order_number']],
            'created_at' => ['label_key' => $label('created_at'), 'fields' => ['pp.created_at', 'pp.created_by_name']],
            'expires_at' => ['label_key' => $label('expires_at'), 'fields' => ['pp.expires_at']],
            'payment_method' => ['label_key' => $label('payment_method'), 'fields' => ['pp.payment_method', 'pp.pg_provider', 'pp.transaction_id']],
            'paid_at' => ['label_key' => $label('paid_at'), 'fields' => ['pp.paid_at', 'pp.paid_amount']],
            'refunded_amount' => ['label_key' => $label('refunded_amount'), 'fields' => ['pp.refunded_amount', 'pp.refunded_at', 'pp.cancelled_at']],
            'mileage' => ['label_key' => $label('mileage'), 'fields' => ['pp.mileage_used_amount', 'pp.mileage_use_restored_amount', 'pp.mileage_earn_amount', 'pp.mileage_earned_amount', 'pp.mileage_earn_reclaimed_amount']],
            'admin_memo' => ['label_key' => $label('admin_memo'), 'fields' => ['pp.admin_memo']],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function excludedScreenColumns(): array
    {
        return [
            'select' => '행 선택 칸 — 파일에는 의미 없음',
            'actions' => '작업 메뉴 — 파일에는 의미 없음',
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function extendFields(array $fields, string $unit): mixed
    {
        return HookManager::applyFilters('sirsoft-ecommerce.export.personal_payments.fields', $fields, $unit);
    }

    /**
     * {@inheritDoc}
     */
    protected function buildFields(string $unit): array
    {
        $groups = [];
        foreach ($this->screenColumns() as $screenKey => $def) {
            foreach ($def['fields'] as $fieldKey) {
                $groups[substr($fieldKey, strlen('pp.'))] = $screenKey;
            }
        }

        $fields = $this->declaredFields(PersonalPayment::class, 'pp', static fn (object $row) => $row, $groups);
        $resolver = app(PaymentMethodResolver::class);
        $settled = static fn (PersonalPayment $p): ?PersonalPaymentTransaction => $p->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid());

        $fields[] = $this->computed('pp.member_uuid', ExportFieldType::STRING, false, static fn (PersonalPayment $p) => $p->user?->uuid, 'recipient');
        $fields[] = $this->computed('pp.order_number', ExportFieldType::STRING, false, static fn (PersonalPayment $p) => $p->order?->order_number, 'order');
        $fields[] = $this->computed('pp.created_by_name', ExportFieldType::STRING, false, static fn (PersonalPayment $p) => (string) ($p->creator?->getAttribute('name') ?? ''), 'created_at');
        $fields[] = $this->computed('pp.payment_method', ExportFieldType::STRING, false, static fn (PersonalPayment $p) => ($t = $settled($p)) !== null ? $resolver->label((string) $t->payment_method) : '', 'payment_method');
        $fields[] = $this->computed('pp.pg_provider', ExportFieldType::STRING, false, static fn (PersonalPayment $p) => $settled($p)?->pg_provider, 'payment_method');
        $fields[] = $this->computed('pp.transaction_id', ExportFieldType::STRING, false, static fn (PersonalPayment $p) => $settled($p)?->transaction_id, 'payment_method');

        return $fields;
    }

    /**
     * {@inheritDoc}
     */
    public function query(array $filters, ?array $ids, User $requester, ?CarbonInterface $cutoff): Builder
    {
        $query = $this->payments->newExportQuery($filters, $ids);

        if ($cutoff !== null) {
            $query->where('created_at', '<', $cutoff);
        }

        return $query;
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
        $relations = ['user:'.User::displayColumns(), 'creator:'.User::displayColumns(), 'order:id,order_number', 'transactions'];

        foreach ((clone $query)->with($relations)->lazyByIdDesc(self::CHUNK) as $payment) {
            yield [$payment, true, $payment->currency];
        }
    }
}
