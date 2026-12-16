<?php

namespace Tests\Unit\Support\TemplateCompat;

use App\Support\TemplateCompat\CompatCatalog;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 자동으로 판별할 수 없는 변경의 공개 목록(`resources/template-compat/catalog.json`).
 *
 * 항목마다 세 언어 문구와 실제로 있는 문서 절이 있어야 한다 — 없으면 운영자에게 번역 키나 열리지 않는 링크가 보인다.
 */
class CompatCatalogTest extends TestCase
{
    /**
     * 문구 파일을 읽습니다.
     *
     * @return array<string, array<string, mixed>> 언어 → 문구
     */
    private static function texts(): array
    {
        return [
            'ko' => require base_path('lang/ko/template_compat.php'),
            'en' => require base_path('lang/en/template_compat.php'),
            'ja' => require base_path('lang-packs/_bundled/g7-core-ja/backend/ja/template_compat.php'),
        ];
    }

    /**
     * 형식이 맞고, 항목이 하나도 걸러지지 않으며, slug 가 겹치지 않는다.
     *
     * @scenario case=catalog
     *
     * @effects catalog_items_are_well_formed
     *
     * @return void 반환값 없음
     */
    public function test_catalog_shape(): void
    {
        $raw = json_decode((string) file_get_contents(base_path(CompatCatalog::PATH)), true);
        $items = CompatCatalog::items();

        $this->assertSame(CompatCatalog::SCHEMA, $raw['schema']);
        $this->assertNotEmpty($items);
        $this->assertCount(count($raw['items']), $items, '형식이 틀린 항목이 조용히 걸러졌다');
        $this->assertSame(array_unique(array_column($items, 'slug')), array_column($items, 'slug'));

        foreach ($items as $item) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $item['since'], $item['slug']);
            $this->assertTrue(version_compare($item['since'], (string) config('app.version'), '<='), $item['slug'].' 은 아직 나오지 않은 판이다');
            $this->assertContains($item['applies_to'], ['user', 'admin', 'both']);
            $this->assertNotEmpty($item['ledger_keys']);
        }
    }

    /**
     * 항목마다 제목·증상·고칠 곳 문구가 세 언어에 있고, 쓰지 않는 문구가 남지 않는다.
     *
     * @scenario case=catalog
     *
     * @effects catalog_items_have_texts_in_every_locale
     *
     * @return void 반환값 없음
     */
    public function test_every_item_has_texts(): void
    {
        $slugs = array_column(CompatCatalog::items(), 'slug');
        sort($slugs);

        foreach (self::texts() as $locale => $texts) {
            $defined = array_keys($texts['catalog']);
            sort($defined);
            $this->assertSame($slugs, $defined, $locale);
            foreach ($texts['catalog'] as $slug => $text) {
                $this->assertSame(['title', 'symptom', 'fix'], array_keys($text), "{$locale} {$slug}");
                $this->assertStringContainsString(':since', $text['title'], "{$locale} {$slug}");
            }
        }
    }

    /**
     * 항목이 가리키는 문서와 절이 있고, 문서 이름 문구가 있다.
     *
     * @scenario case=catalog
     *
     * @effects catalog_documents_exist
     *
     * @return void 반환값 없음
     */
    public function test_documents_exist(): void
    {
        foreach (CompatCatalog::items() as $item) {
            [$path, $anchor] = array_pad(explode('#', $item['doc'], 2), 2, null);
            $this->assertFileExists(base_path($path), $item['slug']);
            if ($anchor !== null) {
                preg_match_all('/^#{1,6}\s+(.+?)\s*$/m', (string) file_get_contents(base_path($path)), $matches);
                $slugs = array_map(static fn (string $heading): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', Str::lower($heading))), $matches[1]);
                $this->assertContains($anchor, $slugs, "{$item['slug']} → {$item['doc']}");
            }
            $label = str_replace('.', '_', basename($path, '.md'));
            foreach (self::texts() as $locale => $texts) {
                $this->assertArrayHasKey($label, $texts['docs'], "{$locale} 문서 이름 {$label}");
            }
        }
    }

    /**
     * 파일이 없거나 깨졌으면 빈 목록이고, 형식이 틀린 항목만 빠진다 — 점검 자체는 계속된다.
     *
     * @scenario case=catalog
     *
     * @effects broken_catalog_does_not_stop_the_check
     *
     * @return void 반환값 없음
     */
    public function test_broken_file_is_ignored(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'g7cat');
        try {
            $this->assertSame([], CompatCatalog::items($path.'-none'));
            file_put_contents($path, '{broken');
            $this->assertSame([], CompatCatalog::items($path));
            file_put_contents($path, (string) json_encode(['schema' => 99, 'items' => []]));
            $this->assertSame([], CompatCatalog::items($path));
            $good = ['slug' => 'a', 'since' => '7.2.0', 'applies_to' => 'user', 'ledger_keys' => ['manual:a'], 'where' => 'x', 'doc' => 'docs/a.md'];
            file_put_contents($path, (string) json_encode(['schema' => 1, 'items' => [$good, ['slug' => 'b'], 'x']]));
            $this->assertSame([$good], CompatCatalog::items($path));
        } finally {
            @unlink($path);
        }
    }
}
