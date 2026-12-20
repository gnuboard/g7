<?php

namespace Modules\Sirsoft\Ecommerce\Database\Seeders;

use App\Concerns\Seeder\HasTranslatableSeeder;
use App\Contracts\Seeder\TranslatableSeederInterface;
use Illuminate\Database\Seeder;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 기본 회원등급 「일반」 1개를 넣는 설치 시더.
 *
 * 등급 표가 비어 있을 때만 넣는다 — 등급이 이 하나뿐이고 혜택·조건이 없으면 계산 결과가 등급 기능이 없던 때와 같다.
 * 이미 등급이 있으면 아무것도 하지 않는다(운영자 설정 보존).
 */
class MemberGradeSeeder extends Seeder implements TranslatableSeederInterface
{
    use HasTranslatableSeeder;

    /**
     * 언어팩 시드 필터 키의 확장 식별자를 반환합니다.
     *
     * @return string 확장 식별자
     */
    public function getExtensionIdentifier(): string
    {
        return 'sirsoft-ecommerce';
    }

    /**
     * 언어팩 시드 파일명(seed/member_grades.json)의 entity 이름을 반환합니다.
     *
     * @return string entity 이름
     */
    public function getTranslatableEntity(): string
    {
        return 'member_grades';
    }

    /**
     * 언어팩 seed 항목을 기본값에 맞춰 붙일 때 쓰는 키를 반환합니다.
     *
     * @return string 매칭 키
     */
    public function getMatchKey(): string
    {
        return 'code';
    }

    /**
     * 언어팩 머지 전 기본 등급을 반환합니다 (`code` 는 번역을 짝짓는 데만 쓰고 저장하지 않는다).
     *
     * @return array<int, array<string, mixed>> 기본 등급
     */
    public function getDefaults(): array
    {
        return [[
            'code' => 'basic',
            'name' => ['ko' => '일반', 'en' => 'Basic'],
        ]];
    }

    /**
     * 등급 표가 비어 있으면 기본 등급 「일반」을 가입 등급으로 넣습니다.
     *
     * @return void 반환값 없음
     */
    public function run(): void
    {
        if (MemberGrade::query()->exists()) {
            $this->command?->info(__('sirsoft-ecommerce::messages.seeders.member_grade.skipped'));

            return;
        }

        $grade = $this->resolveTranslatedDefaults()[0] ?? $this->getDefaults()[0];

        MemberGrade::create([
            'name' => $grade['name'],
            'rank' => 1,
            'badge_color' => '#6B7280',
            'is_signup_default' => true,
            'is_invite_only' => false,
            'transition_mode' => 'auto',
            'condition_logic' => 'and',
            'conditions' => null,
            'earn_bonus_type' => 'none',
            'earn_bonus_value' => 0,
            'shipping_benefit_type' => 'none',
            'shipping_benefit_overseas' => false,
        ]);

        $this->command?->info(__('sirsoft-ecommerce::messages.seeders.member_grade.created', [
            'name' => $grade['name'][app()->getLocale()] ?? $grade['name']['ko'] ?? '',
        ]));
    }
}
