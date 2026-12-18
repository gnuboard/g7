<?php

namespace Modules\Sirsoft\Ecommerce\Database\Seeders;

use App\Concerns\Seeder\HasTranslatableSeeder;
use App\Contracts\Seeder\TranslatableSeederInterface;
use Illuminate\Database\Seeder;
use Modules\Sirsoft\Ecommerce\Database\Seeders\Concerns\FillsMissingLocales;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductNoticeTemplate;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;

/**
 * 상품정보제공고시 기본 품목군(35개) 설치 시더.
 *
 * 품목군과 항목은 `modules/_bundled/sirsoft-ecommerce/database/seeders/data/product_notice_templates.json` 한 곳에 있다.
 * 템플릿이 하나도 없을 때만 넣는다. 하나라도 있으면 행을 더하지 않고, 손대지 않은 기본 품목군에 없는 언어만 채운다. 설치 시더는 언어팩을 켜거나 갱신할 때마다 다시 돌기 때문에, 빠진 품목군을 채우면 운영자가 지운 것이
 * 되살아나고 예전 샘플 데이터로 넣은(`code` 없는) 품목군과 이름이 겹친 행이 생긴다.
 * 기존 사이트는 1.4.3 업그레이드 단계가 같은 목록(그 판에 고정한 사본)을 넣는다.
 */
class ProductNoticeTemplateSeeder extends Seeder implements TranslatableSeederInterface
{
    use FillsMissingLocales;
    use HasTranslatableSeeder;

    /** 기본 품목군 정의 파일 */
    private const DATA_FILE = __DIR__.'/data/product_notice_templates.json';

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
     * 언어팩 시드 파일명(seed/product_notice_templates.json)의 entity 이름을 반환합니다.
     *
     * @return string entity 이름
     */
    public function getTranslatableEntity(): string
    {
        return 'product_notice_templates';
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
     * 언어팩 머지 전 기본 품목군을 반환합니다.
     *
     * 언어팩 머지는 품목군 바로 아래의 다국어 값만 채운다. 그래서 항목 이름은 `field_1`, `field_2`… 로 펴서 싣고
     * 모든 항목이 같은 기본 내용은 `content` 하나로 싣는다(`run()` 이 저장 모양으로 다시 묶는다).
     *
     * @return array<int, array<string, mixed>> 품목군 목록
     */
    public function getDefaults(): array
    {
        $templates = json_decode((string) file_get_contents(self::DATA_FILE), true, 512, JSON_THROW_ON_ERROR);

        return array_map(function (array $template): array {
            $entry = [
                'code' => $template['code'],
                'sort_order' => $template['sort_order'],
                'name' => $template['name'],
                'content' => $template['fields'][0]['content'],
            ];
            foreach ($template['fields'] as $index => $field) {
                $entry['field_'.($index + 1)] = $field['name'];
            }

            return $entry;
        }, $templates);
    }

    /**
     * 템플릿이 하나도 없으면 기본 품목군을 넣고, 있으면 손대지 않은 기본 품목군에 없는 언어만 채웁니다.
     *
     * 설치 시더는 언어팩을 켜거나 끌 때도 다시 돈다. 상품이 있거나 설치를 마친(설정 파일이 있는) 상점에서 비어 있으면 운영자가 지운 것이므로 되살리지 않는다.
     *
     * @return void 반환값 없음
     */
    public function run(): void
    {
        if (ProductNoticeTemplate::query()->exists()) {
            $this->fillTranslations();

            return;
        }

        // 비어 있어도 운영자가 지운 것일 수 있다 — 상품이 있거나, 설정 파일이 이미 있는(설치를 마친) 상점이면 되살리지 않는다.
        // 새로 설치할 때는 시더가 설정 파일 생성보다 먼저 돌므로 설정 파일이 아직 없다.
        if (Product::query()->exists() || app(EcommerceSettingsService::class)->hasStoredSettings()) {
            return;
        }

        $created = 0;

        foreach ($this->resolveTranslatedDefaults() as $template) {
            ProductNoticeTemplate::create([
                'code' => $template['code'],
                'name' => $template['name'],
                'category' => $template['code'],
                'fields' => $this->fieldsOf($template),
                'is_active' => true,
                'sort_order' => $template['sort_order'],
            ]);
            $created++;
        }

        $this->command?->info(__('sirsoft-ecommerce::messages.seeders.product_notice_template.defaults_done', ['count' => $created]));
    }

    /**
     * 이름·항목·내용이 모두 기본값 그대로인 품목군에 켜진 언어팩의 번역을 더합니다.
     *
     * 하나라도 고친 품목군은 운영자의 글로 보고 그대로 둔다.
     *
     * @return void 반환값 없음
     */
    private function fillTranslations(): void
    {
        $defaults = array_column($this->getDefaults(), null, 'code');
        $rows = ProductNoticeTemplate::query()->whereIn('code', array_keys($defaults))->get()->keyBy('code');

        foreach ($this->resolveTranslatedDefaults() as $translated) {
            $default = $defaults[$translated['code'] ?? ''] ?? null;
            $row = $rows->get($translated['code'] ?? '');
            if ($default === null || $row === null) {
                continue;
            }

            $defaultFields = $this->fieldsOf($default);
            $translatedFields = $this->fieldsOf($translated);
            $stored = is_array($row->fields) ? array_values($row->fields) : [];
            $name = $this->fillMissingLocales($row->name, $default['name'], $translated['name']);
            if ($name === null || count($stored) !== count($defaultFields)) {
                continue;
            }

            foreach ($stored as $index => $field) {
                foreach (['name', 'content'] as $key) {
                    $filled = $this->fillMissingLocales($field[$key] ?? null, $defaultFields[$index][$key], $translatedFields[$index][$key]);
                    if ($filled === null) {
                        continue 3;
                    }
                    $stored[$index][$key] = $filled;
                }
            }

            $row->fill(['name' => $name, 'fields' => $stored])->save();
        }
    }

    /**
     * 펴서 실은 `field_1`, `field_2`… 을 저장 모양의 항목 목록으로 묶습니다.
     *
     * @param  array<string, mixed>  $template  기본 품목군
     * @return array<int, array{name: array<string, string>, content: array<string, string>}> 항목 목록
     */
    private function fieldsOf(array $template): array
    {
        $fields = [];
        for ($number = 1; isset($template['field_'.$number]); $number++) {
            $fields[] = ['name' => $template['field_'.$number], 'content' => $template['content']];
        }

        return $fields;
    }
}
