<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Enums\PermissionType;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionDiscountRepositoryInterface;

/**
 * 기획전 할인 저장·전환 처리.
 *
 * 기획전 저장 페이로드의 `discount`(기획전 기본)·`sections[].discount`(묶음 덮어쓰기)를 `ecommerce_exhibition_discounts`
 * 에 맞춘다. 권한 `exhibitions.discount` 가 없으면 할인 값은 읽기 전용으로 두고 건드리지 않는다.
 */
class ExhibitionDiscountService
{
    /**
     * @param  ExhibitionDiscountRepositoryInterface  $discounts  기획전 할인 저장소
     */
    public function __construct(
        private readonly ExhibitionDiscountRepositoryInterface $discounts,
    ) {}

    /**
     * 현재 사용자가 기획전 할인을 고칠 수 있는가.
     *
     * @return bool 가능 여부
     */
    public function canEdit(): bool
    {
        $user = Auth::user();

        return $user !== null && $user->hasPermission('sirsoft-ecommerce.exhibitions.discount', PermissionType::Admin);
    }

    /**
     * 페이로드의 할인 값을 저장합니다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array<string, mixed>  $data  기획전 페이로드 (discount 키가 있을 때만 기본 할인을 다룬다)
     * @param  array<int, array<string, mixed>|null>  $sectionDiscounts  구역 ID → 할인 값 (null = 덮어쓰기 해제)
     * @return void 반환값 없음
     */
    public function saveFromPayload(Exhibition $exhibition, array $data, array $sectionDiscounts): void
    {
        if ((! array_key_exists('discount', $data) && $sectionDiscounts === []) || ! $this->canEdit()) {
            return;
        }

        if (array_key_exists('discount', $data)) {
            $this->discounts->upsert((int) $exhibition->id, null, $this->normalize($data['discount']));
        }
        foreach ($sectionDiscounts as $sectionId => $discount) {
            $this->discounts->upsert((int) $exhibition->id, (int) $sectionId, $this->normalize($discount));
        }

        HookManager::doAction('sirsoft-ecommerce.exhibition_discount.after_save', $exhibition, $data['discount'] ?? null, $sectionDiscounts);
    }

    /**
     * 수정 폼에 실을 할인 값 (기획전 기본 + 구역별).
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return array{base: array<string, mixed>|null, sections: array<int, array<string, mixed>>, can_edit: bool} 폼 값
     */
    public function forForm(int $exhibitionId): array
    {
        $base = null;
        $sections = [];
        foreach ($this->discounts->forExhibition($exhibitionId) as $row) {
            $value = [
                'override' => $row->exhibition_section_id !== null,
                'is_active' => (bool) $row->is_active,
                'rates' => array_values((array) $row->rates),
                'period_mode' => (string) $row->period_mode,
                'starts_at' => TimezoneHelper::toSiteDateTimeLocalString($row->starts_at),
                'ends_at' => TimezoneHelper::toSiteDateTimeLocalString($row->ends_at),
                'conditions' => $row->conditions,
                'exclusive' => (bool) $row->exclusive,
                'coupon_blocked' => (bool) $row->coupon_blocked,
                'rounding' => $row->rounding,
            ];
            if ($row->exhibition_section_id === null) {
                $base = $value;
            } else {
                $sections[(int) $row->exhibition_section_id] = $value;
            }
        }

        return ['base' => $base, 'sections' => $sections, 'can_edit' => $this->canEdit()];
    }

    /**
     * 기획전 할인 시작·종료 전환 (S35) — 대상 상품 SEO 캐시 무효화 훅.
     *
     * @param  CarbonImmutable|null  $now  기준 시각
     * @param  bool  $dryRun  처리 없이 셈
     * @return array{started: int, ended: int} 처리 건수
     */
    public function processTransitions(?CarbonImmutable $now = null, bool $dryRun = false): array
    {
        $now ??= CarbonImmutable::now();
        $summary = ['started' => 0, 'ended' => 0];

        foreach (['start' => 'started', 'end' => 'ended'] as $edge => $key) {
            foreach ($this->discounts->dueTransitions($edge, $now) as $discount) {
                $summary[$key]++;
                if ($dryRun) {
                    continue;
                }
                try {
                    HookManager::doAction('sirsoft-ecommerce.exhibition_discount.after_'.$edge, $discount,
                        $this->discounts->productIds((int) $discount->exhibition_id, $discount->exhibition_section_id !== null ? (int) $discount->exhibition_section_id : null));
                } catch (\Throwable $e) {
                    Log::warning('ExhibitionDiscountService: 전환 훅 실패', ['id' => $discount->id, 'error' => $e->getMessage()]);
                }
                $this->discounts->markProcessed((int) $discount->id, $key.'_processed_at');
            }
        }

        return $summary;
    }

    /**
     * 할인 입력을 저장 값으로 맞춥니다 (null 이면 행을 지운다).
     *
     * @param  mixed  $input  할인 입력
     * @return array<string, mixed>|null 저장 값
     */
    private function normalize(mixed $input): ?array
    {
        if (! is_array($input)) {
            return null;
        }
        $rates = [];
        foreach ((array) ($input['rates'] ?? []) as $row) {
            // 줄마다 율(rate)·1개당 정액(amount) — 값이 빈 줄은 싣지 않는다(비운 등급은 기본 줄을 따른다). 최대 할인액은 주문 한 건 상한
            $parsed = ExhibitionDiscount::parseRow($row);
            if ($parsed === null) {
                continue;
            }
            $rates[] = array_filter([
                'grade_id' => $parsed['grade_id'],
                // 율 줄은 옛 모양 그대로({grade_id, rate}) — 방식은 정액 줄에만 싣는다
                'discount_type' => $parsed['discount_type'] === 'fixed' ? 'fixed' : null,
                $parsed['discount_type'] === 'fixed' ? 'amount' : 'rate' => $parsed['value'],
                'max_discount_amount' => $parsed['max_discount_amount'],
            ], fn ($v, $k) => $k === 'grade_id' || $v !== null, ARRAY_FILTER_USE_BOTH);
        }
        $custom = ($input['period_mode'] ?? 'follow') === 'custom';

        return [
            'is_active' => (bool) ($input['is_active'] ?? false),
            'rates' => $rates,
            'period_mode' => $custom ? 'custom' : 'follow',
            // 입력은 사이트 시간대 datetime-local — 기획전 기간(StoreExhibitionRequest)과 같게 UTC 로 바꿔 저장한다
            'starts_at' => $custom ? TimezoneHelper::fromSiteDateTime(isset($input['starts_at']) ? (string) $input['starts_at'] : null) : null,
            'ends_at' => $custom ? TimezoneHelper::fromSiteDateTime(isset($input['ends_at']) ? (string) $input['ends_at'] : null) : null,
            'conditions' => is_array($input['conditions'] ?? null) ? $input['conditions'] : null,
            'exclusive' => (bool) ($input['exclusive'] ?? true),
            'coupon_blocked' => (bool) ($input['coupon_blocked'] ?? false),
            'rounding' => is_array($input['rounding'] ?? null) ? $input['rounding'] : null,
            // 값이 바뀌면 전환 처리를 다시 할 수 있게 비운다
            'started_processed_at' => null,
            'ended_processed_at' => null,
        ];
    }
}
