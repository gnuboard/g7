<?php

namespace Modules\Sirsoft\Ecommerce\Privacy;

use App\Privacy\Contracts\PrivacyRetentionHandlerInterface;
use App\Privacy\DTO\PrivacyRetentionTarget;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Throwable;

/**
 * 개인결제 개인정보 보유기간 핸들러
 *
 * 종결(결제 완료·부분 환불·환불 완료·기한 만료·취소 + 처리 중 환불 없음) 시각에서 주문과 같은 보유기간(설정
 * `privacy_retention.retention_years`, 최소 5년)이 지나면 받는 사람 이름·휴대폰·이메일·현금영수증 식별번호·환불 계좌·
 * 입금자명을 가린다. 결제 금액·번호·상태(매출 기록)는 남긴다 — 「삭제」 방식이어도 개인결제는 가림만 한다(결제 장부 보존).
 * 켜고 끄는 설정은 주문 보유기간과 같다(`privacy_retention.enabled`).
 */
class PersonalPaymentRetentionHandler implements PrivacyRetentionHandlerInterface
{
    /** 한 번에 처리할 건수 */
    private const CHUNK_SIZE = 100;

    /**
     * @param  PersonalPaymentRepositoryInterface  $repository  개인결제 저장소
     */
    public function __construct(private PersonalPaymentRepositoryInterface $repository) {}

    /**
     * {@inheritDoc}
     */
    public function id(): string
    {
        return 'sirsoft-ecommerce.personal_payment';
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return __('sirsoft-ecommerce::messages.privacy_retention.personal_payment_handler_label');
    }

    /**
     * {@inheritDoc}
     */
    public function isEnabled(): bool
    {
        return (bool) module_setting('sirsoft-ecommerce', 'privacy_retention.enabled', false);
    }

    /**
     * 보유기간(년) — 주문 핸들러와 같은 값
     *
     * @return int 년
     */
    public function retentionYears(): int
    {
        return max(OrderRetentionHandler::MIN_RETENTION_YEARS, (int) module_setting('sirsoft-ecommerce', 'privacy_retention.retention_years', OrderRetentionHandler::MIN_RETENTION_YEARS));
    }

    /**
     * 종결 시각 기준선
     *
     * @return Carbon 기준 시각
     */
    public function cutoff(): Carbon
    {
        return now()->subYears($this->retentionYears());
    }

    /**
     * {@inheritDoc}
     */
    public function preview(): int
    {
        return $this->repository->countRetentionDue($this->cutoff());
    }

    /**
     * {@inheritDoc}
     */
    public function targets(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->repository->paginateRetentionDue($this->cutoff(), $page, $perPage)
            ->through(fn (PersonalPayment $payment) => new PrivacyRetentionTarget(
                id: $payment->id,
                title: (string) $payment->payment_number,
                subtitle: $payment->recipient_name,
                context: $payment->status->label(),
                date: $payment->refunded_at ?? $payment->paid_at ?? $payment->cancelled_at ?? $payment->expired_at_marked ?? $payment->updated_at,
                url: $payment->trashed() ? null : '/admin/ecommerce/personal-payment/'.$payment->payment_number,
            ));
    }

    /**
     * {@inheritDoc}
     */
    public function targetColumns(): array
    {
        return [
            'title' => __('sirsoft-ecommerce::messages.privacy_retention.target_columns.personal_payment_number'),
            'subtitle' => __('sirsoft-ecommerce::messages.privacy_retention.target_columns.recipient'),
            'context' => __('sirsoft-ecommerce::messages.privacy_retention.target_columns.status'),
            'date' => __('sirsoft-ecommerce::messages.privacy_retention.target_columns.closed_at'),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function targetPermissions(): array
    {
        return ['sirsoft-ecommerce.settings.read', 'sirsoft-ecommerce.personal-payments.read'];
    }

    /**
     * {@inheritDoc}
     */
    public function runPermissions(): array
    {
        return ['sirsoft-ecommerce.settings.update', 'sirsoft-ecommerce.personal-payments.update'];
    }

    /**
     * {@inheritDoc}
     */
    public function process(bool $dryRun, bool $force = false): array
    {
        if (! $force && ! $this->isEnabled()) {
            return ['count' => 0, 'mode' => 'disabled'];
        }

        if ($dryRun) {
            return ['count' => $this->preview(), 'mode' => 'anonymize'];
        }

        $processed = 0;
        $cutoff = $this->cutoff();

        // 가린 건은 다음 조회에서 빠지므로 같은 첫 묶음을 다시 읽는다(커서가 필요 없다).
        for ($guard = 0; $guard < 1000; $guard++) {
            $batch = $this->repository->listRetentionDue($cutoff, self::CHUNK_SIZE);
            if ($batch->isEmpty()) {
                break;
            }

            foreach ($batch as $payment) {
                try {
                    $this->repository->anonymize($payment);
                    $processed++;
                } catch (Throwable $e) {
                    Log::warning('[personal_payment] 보유기간 가림 실패', ['id' => $payment->id, 'error' => $e->getMessage()]);

                    return ['count' => $processed, 'mode' => 'anonymize', 'failed' => true];
                }
            }
        }

        return ['count' => $processed, 'mode' => 'anonymize'];
    }
}
