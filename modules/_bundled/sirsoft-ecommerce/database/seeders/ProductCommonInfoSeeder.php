<?php

namespace Modules\Sirsoft\Ecommerce\Database\Seeders;

use App\Concerns\Seeder\HasTranslatableSeeder;
use App\Contracts\Seeder\TranslatableSeederInterface;
use Illuminate\Database\Seeder;
use Modules\Sirsoft\Ecommerce\Database\Seeders\Concerns\FillsMissingLocales;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductCommonInfo;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;

/**
 * 기본 공통정보 1개를 넣는 설치 시더.
 *
 * 공통정보가 하나도 없으면 새 상품의 「배송·교환·반품 안내」가 비어 있게 된다. 표가 비어 있을 때만 넣고,
 * 하나라도 있으면 행을 더하지 않고 손대지 않은 기본 글에 없는 언어만 채운다.
 */
class ProductCommonInfoSeeder extends Seeder implements TranslatableSeederInterface
{
    use FillsMissingLocales;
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
     * 언어팩 시드 파일명(seed/product_common_infos.json)의 entity 이름을 반환합니다.
     *
     * @return string entity 이름
     */
    public function getTranslatableEntity(): string
    {
        return 'product_common_infos';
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
     * 언어팩 머지 전 기본 공통정보를 반환합니다 (`code` 는 번역을 짝짓는 데만 쓰고 저장하지 않는다).
     *
     * @return array<int, array<string, mixed>> 기본 공통정보
     */
    public function getDefaults(): array
    {
        return [[
            'code' => 'shipping_exchange_return',
            'name' => ['ko' => '배송·교환·반품 안내', 'en' => 'Shipping, exchange and return information'],
            'content' => [
                'ko' => '배송·교환·반품 안내 입력 전입니다. 관리자 화면 > 공통정보에서 입력해 주세요.',
                'en' => 'Shipping, exchange and return information has not been entered yet. Please enter it in Admin > Common Information.',
            ],
        ]];
    }

    /**
     * 공통정보가 없으면 기본 1개를 넣고, 있으면 손대지 않은 기본 글에 없는 언어만 채웁니다.
     *
     * 설치 시더는 언어팩을 켜거나 끌 때도 다시 돈다. 상품이 있는 상점에서 비어 있으면 운영자가 지운 것이므로 되살리지 않는다.
     *
     * @return void 반환값 없음
     */
    public function run(): void
    {
        if (ProductCommonInfo::query()->exists()) {
            $this->fillTranslations();

            return;
        }

        // 비어 있어도 운영자가 지운 것일 수 있다 — 상품이 있거나 설정 파일이 이미 있는(설치를 마친) 상점이면 되살리지 않는다
        if (Product::query()->exists() || app(EcommerceSettingsService::class)->hasStoredSettings()) {
            return;
        }

        foreach ($this->resolveTranslatedDefaults() as $info) {
            ProductCommonInfo::create([
                'name' => $info['name'],
                'content' => $info['content'],
                'content_mode' => 'text',
                'is_default' => true,
                'is_active' => true,
                'sort_order' => 0,
            ]);
        }
    }

    /**
     * 이름과 내용이 모두 기본값 그대로인 공통정보에 켜진 언어팩의 번역을 더합니다.
     *
     * 공통정보 표에는 기본 항목을 가리키는 코드가 없어 글자로 견준다.
     *
     * @return void 반환값 없음
     */
    private function fillTranslations(): void
    {
        $default = $this->getDefaults()[0];
        $translated = $this->resolveTranslatedDefaults()[0] ?? $default;

        foreach (ProductCommonInfo::query()->where('is_default', true)->get() as $info) {
            $name = $this->fillMissingLocales($info->name, $default['name'], $translated['name']);
            $content = $this->fillMissingLocales($info->content, $default['content'], $translated['content']);
            if ($name !== null && $content !== null) {
                $info->fill(compact('name', 'content'))->save();
            }
        }
    }
}
