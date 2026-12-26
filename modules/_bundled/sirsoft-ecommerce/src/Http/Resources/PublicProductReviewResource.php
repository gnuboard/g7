<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\DisplayName\DisplayNameResolver;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Http\Resources\Concerns\MasksPhoneInquiryPrice;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Support\AuthorNameMasker;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;

/**
 * 공개 상품 후기 리소스
 *
 * 공개 후기 목록은 인증 없이 열린다. 관리자·본인 응답과 같은 모양을 쓰되 회원 uuid 는 빼고,
 * 작성자 이름은 환경설정(리뷰 설정 → 작성자 이름 가림)에 따라 가린다.
 *
 * 작성자 이름은 후기 영역의 표시 이름(부모 리소스가 계산한 값)이다. 가림은 실명을 가리는 장치라 표시 이름 안의
 * 회원 실명만 가린다 — 닉네임, 이미 가린 종류(가린 이름·가린 아이디), 탈퇴 문구는 그대로 두고(두 번 가리지 않는다),
 * 회원 없는 후기(이관 후기)의 저장된 이름은 7.1.6 처럼 이름 전체를 가린다. 응답의 `user.name` 도 같은 값이다.
 *
 * 표시 이름 「최대 글자 수」(코어 7.2.2)는 가린 다음에 자른다. 먼저 자르면 잘린 이름 안에서 실명을 찾지 못해
 * 가림이 풀린다. 그래서 여기서는 자르기 전 이름을 다시 계산해 가리고 마지막에 자른다.
 *
 * 옵션 스냅샷에는 주문 당시의 정가·판매가·추가금이 들어 있다. 전화 문의 상품이면 그 값을 뺀다.
 */
class PublicProductReviewResource extends ProductReviewResource
{
    use MasksPhoneInquiryPrice;

    /**
     * 리소스를 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 공개 후기 응답
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        unset($data['user_id']);
        $data['option_snapshot'] = $this->publicOptionSnapshot($request);

        $area = MemberDisplayName::areaFor($request, MemberDisplayName::AREA_REVIEW);
        $author = $this->resource->isImported() ? null : $this->resource->user;
        $data['author_name'] = $this->publicName($author, $area, $this->resource->author_name);

        if ($this->resource->relationLoaded('user')) {
            $user = $this->resource->user;

            $data['user'] = $user === null ? null : [
                'name' => $this->publicName($user, $area, null),
                'email' => $this->canExposeMemberEmail($request, $user->id)
                    ? $user->email
                    : null,
                // 회원이 프로필을 공개했는지 (코어 7.2.2)
                'profile_public' => ! $this->isWithdrawn($user) && $user->profile_public !== false,
            ];
        }

        return $data;
    }

    /**
     * 공개 후기에 실을 옵션 스냅샷을 만듭니다 — 전화 문의 상품이거나 보는 사람에게 숨긴 등급 전용 상품이면 가격 값을 뺍니다.
     *
     * 상품별 목록은 주소의 상품을, 전체 후기 모음은 함께 읽은 상품을 본다. 어느 상품인지 모르면 가격을 뺀다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed>|null 옵션 스냅샷 (없으면 null)
     */
    private function publicOptionSnapshot(Request $request): ?array
    {
        $snapshot = $this->resource->option_snapshot;
        if (! is_array($snapshot)) {
            return null;
        }

        $product = $this->resource->relationLoaded('product') ? $this->resource->product : $request->route('product');
        if ($product instanceof Product && ! $this->shouldMaskPhoneInquiryPrice($product) && ! $this->shouldMaskGradeHiddenPrice($product)) {
            return $snapshot;
        }

        return $this->withoutPriceValues($snapshot);
    }

    /**
     * 공개 후기에 보일 작성자 이름을 만듭니다 — 자르기 전 표시 이름 → 가림 → 최대 글자 수 자르기.
     *
     * @param  User|null  $user  작성 회원 (회원 없는 후기면 null)
     * @param  string  $area  표시 이름 영역 키
     * @param  string|null  $guestName  회원 없는 후기의 저장된 이름
     * @return string 공개 응답에 실을 이름
     */
    private function publicName(?User $user, string $area, ?string $guestName): string
    {
        $resolver = app(DisplayNameResolver::class);
        $context = ['truncate' => false] + ($user === null ? ['guest_name' => $guestName] : []);
        $masked = $this->maskForPublic($user, (string) ($resolver->resolve($user, $area, $context) ?? ''));

        // 탈퇴 문구는 자르지 않는다(계산기 규칙과 같다).
        if ($masked === '' || ($user !== null && $this->isWithdrawn($user))) {
            return $masked;
        }

        return (string) $resolver->truncateForArea($masked, $area);
    }

    /**
     * 탈퇴한 회원인지 반환합니다.
     *
     * @param  User  $user  회원
     * @return bool 탈퇴했으면 true
     */
    private function isWithdrawn(User $user): bool
    {
        $status = $user->getAttribute('status');
        $status = $status instanceof \BackedEnum ? $status->value : $status;

        return $status === UserStatus::Withdrawn->value;
    }

    /**
     * 공개 후기에 보일 작성자 이름에 작성자 이름 가림 설정을 적용합니다.
     *
     * @param  User|null  $user  작성 회원 (회원 없는 후기면 null)
     * @param  string  $shown  후기 영역의 표시 이름
     * @return string 공개 응답에 실을 이름
     */
    private function maskForPublic(?User $user, string $shown): string
    {
        if ($user === null) {
            return AuthorNameMasker::forPublicReview($shown);
        }

        $realName = (string) ($user->name ?? '');
        if ($shown === '' || $realName === '' || AuthorNameMasker::reviewMode() === AuthorNameMasker::MODE_NONE) {
            return $shown;
        }

        return str_contains($shown, $realName)
            ? str_replace($realName, AuthorNameMasker::mask($realName), $shown)
            : $shown;
    }
}
