<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Documentation;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * API 문서 재생성 안정성 테스트
 *
 * API 문서를 코드에 맞춰 고친 교정(인증 줄·오류 표 행 삭제·본문 파라미터 행 삭제 등)은 대부분
 * `@generated` 블록 안에 있다. 생성 원본(라우트·FormRequest·생성기 병합 규칙)이 그 사실을 모르면 `api:docgen`
 * 기본 재생성이 교정을 되돌린다.
 *
 * 생성기를 실측 없이(토큰을 만들 수 없는 사용자) 돌리되 파일 쓰기만 가로채 메모리에 모으고 지금 문서와 비교한다 —
 * 실제 문서·개발 데이터는 건드리지 않는다. 진단: `G7_APIDOC_REGEN_DUMP=<디렉터리>` 를 주면 재생성 결과를 거기에 적는다.
 */
class ApiDocRegenerationStabilityTest extends ModuleTestCase
{
    /**
     * 코드에 맞춰 교정한 문서.
     */
    private const CORRECTED_DOCS = [
        'cart.md', 'categories.md', 'checkout.md', 'coupons.md', 'exports.md', 'guest.md',
        'orders.md', 'products.md', 'promotion-coupons.md', 'settings.md', 'wishlist.md',
    ];

    /**
     * 교정한 생성 블록 중 재생성 결과가 바이트까지 같은 블록 (라우트명에서 `api.modules.sirsoft-ecommerce.` 생략).
     *
     * 교정한 블록 중 여기에 없는 12개는 교정과 무관한 기존 누락(FormRequest 에 있는데 문서에 없는 파라미터 행,
     * 확장 규칙 안내 줄 등)을 재생성이 채워 넣는 블록이다 — 그 블록도 인증 줄·오류 표는 아래 시험이 고정한다.
     */
    private const STABLE_BLOCKS = [
        'admin.categories.destroy',
        'admin.categories.images.delete',
        'admin.categories.images.reorder',
        'admin.categories.images.upload',
        'admin.categories.images.upload-temp',
        'admin.categories.index',
        'admin.categories.product-order.update',
        'admin.categories.reorder',
        'admin.categories.show',
        'admin.categories.toggle-status',
        'admin.categories.tree',
        'admin.exports.catalog',
        'admin.exports.estimate',
        'admin.exports.index',
        'admin.exports.retry',
        'admin.exports.show',
        'admin.exports.store',
        'admin.orders.cancel',
        'admin.orders.confirm-deposit',
        'admin.orders.destroy',
        'admin.orders.estimate-refund',
        'admin.orders.index',
        'admin.orders.logs',
        'admin.orders.options.bulk-status',
        'admin.orders.options.bulk-status.manual-paid-preview',
        'admin.orders.reset-guest-lookup-password',
        'admin.orders.send-email',
        'admin.orders.show',
        'admin.products.can-delete',
        'admin.products.destroy',
        'admin.products.images.delete',
        'admin.products.images.reorder',
        'admin.products.images.set-thumbnail',
        'admin.products.images.upload',
        'admin.products.images.upload-temp',
        'admin.products.index',
        'admin.products.logs',
        'admin.products.options',
        'admin.products.show',
        'admin.products.show-by-code',
        'admin.products.show-for-copy',
        'admin.products.show-for-form',
        'admin.products.store',
        'admin.products.update',
        'admin.products.update-by-code',
        'admin.promotion-coupons.bulk-status',
        'admin.promotion-coupons.destroy',
        'admin.promotion-coupons.index',
        'admin.promotion-coupons.issue-direct',
        'admin.promotion-coupons.issues',
        'admin.promotion-coupons.issues.cancel',
        'admin.promotion-coupons.show',
        'admin.settings.clear-cache',
        'admin.settings.index',
        'admin.settings.seo-cache-info',
        'admin.settings.show',
        'admin.settings.store-banks',
        'cart.change-option',
        'cart.count',
        'cart.destroy-multiple',
        'cart.index',
        'cart.merge',
        'cart.query',
        'cart.store',
        'cart.update-quantity',
        'categories.show',
        'checkout.show',
        'checkout.store',
        'exports.file',
        'guest.orders.cancel',
        'guest.orders.cash-receipt.issue',
        'guest.orders.confirm-option',
        'guest.orders.estimate-refund',
        'orders.cancel-payment',
        'products.inquiries.index',
        'products.inquiries.store',
        'products.new',
        'products.popular',
        'products.recent',
        'products.reviews.index',
        'products.show',
        'settings.checkout',
        'settings.payment',
        'settings.review',
        'settings.shipping',
        'user.coupons.download',
        'user.coupons.downloadable',
        'user.coupons.index',
        'user.orders.cancel',
        'user.orders.confirm-option',
        'user.orders.estimate-refund',
        'user.orders.index',
        'user.orders.reorder',
        'user.orders.store',
        'user.orders.update-shipping-address',
        'wishlist.destroy',
        'wishlist.index',
        'wishlist.toggle',
    ];

    /**
     * 오류 응답을 표가 아니라 한 줄 서술로 적은 블록 — 생성기가 표 병합 대상으로 읽지 못한다.
     */
    private const INLINE_ERROR_PROSE = [
        'admin.categories.product-order.show',
    ];

    /**
     * 교정한 블록은 실측 없는 기본 재생성에도 그대로다
     *
     * @scenario case=module_api_docs_regeneration
     *
     * @effects regeneration_keeps_human_corrections
     *
     * @return void 반환값 없음
     */
    public function test_corrected_blocks_survive_default_regeneration(): void
    {
        [$current, $generated] = $this->currentAndGeneratedBlocks();

        $drift = [];
        foreach (self::STABLE_BLOCKS as $short) {
            $key = 'api.modules.sirsoft-ecommerce.'.$short;

            $this->assertArrayHasKey($key, $current, "문서에 블록이 없습니다: {$short}");

            if (($generated[$key] ?? null) !== $current[$key]) {
                $drift[] = $short."\n".$this->firstDifferences($current[$key], $generated[$key] ?? '(재생성 결과에 블록 없음)');
            }
        }

        $this->assertSame([], $drift, "재생성이 교정 블록을 바꿉니다:\n\n".implode("\n\n", $drift));
    }

    /**
     * 교정한 문서의 모든 생성 블록은 재생성 뒤에도 인증 줄과 오류 표가 같다
     *
     * @scenario case=module_api_docs_regeneration
     *
     * @effects regeneration_keeps_human_corrections
     *
     * @return void 반환값 없음
     */
    public function test_auth_lines_and_error_tables_survive_default_regeneration(): void
    {
        [$current, $generated] = $this->currentAndGeneratedBlocks();

        $drift = [];
        foreach ($current as $key => $block) {
            $short = str_replace('api.modules.sirsoft-ecommerce.', '', $key);
            $regenerated = $generated[$key] ?? '';

            if ($this->authLine($block) !== $this->authLine($regenerated)) {
                $drift[] = "{$short} 인증 줄\n  - ".$this->authLine($block)."\n  + ".$this->authLine($regenerated);
            }

            if (! in_array($short, self::INLINE_ERROR_PROSE, true) && $this->errorSection($block) !== $this->errorSection($regenerated)) {
                $drift[] = "{$short} 오류 표\n".$this->firstDifferences((string) $this->errorSection($block), (string) $this->errorSection($regenerated));
            }
        }

        // 교정 문서 11개의 생성 블록은 169개다 — 크게 모자라면 블록 스캔이 깨진 것이다.
        $this->assertGreaterThanOrEqual(150, count($current), '교정 문서의 생성 블록을 거의 찾지 못했습니다 — 스캔이 깨졌습니다.');
        $this->assertSame([], $drift, "재생성이 인증 줄·오류 표 교정을 되돌립니다:\n\n".implode("\n\n", $drift));
    }

    /**
     * 모듈 API 문서는 검증·오류 상세 키를 응답 봉투 그대로(최상위 `errors`) 적는다
     *
     * `ResponseHelper` 는 필드별 메시지·상세를 최상위 `errors` 에 싣는다. 예전 생성 문구의 `error.errors` 가 남으면
     * 화면·연동 개발자가 없는 키를 읽는다.
     *
     * @scenario case=module_api_docs_envelope_key
     *
     * @effects module_api_docs_use_top_level_errors_key
     *
     * @return void 반환값 없음
     */
    public function test_module_api_docs_use_top_level_errors_key(): void
    {
        $found = [];
        foreach (glob(__DIR__.'/../../../docs/api/*.md') ?: [] as $file) {
            foreach (explode("\n", (string) file_get_contents($file)) as $n => $line) {
                if (str_contains($line, 'error.errors')) {
                    $found[] = basename($file).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $found, "응답 봉투에 없는 키 `error.errors` 를 적은 줄:\n".implode("\n", $found));
    }

    /**
     * 모듈의 모든 API 라우트는 생성기가 쓰는 도메인 문서 파일이 있다 (`api:docgen --check` 의 「문서 파일 없음」 0)
     *
     * @scenario case=module_api_docs_regeneration
     *
     * @effects every_route_domain_has_doc_file
     *
     * @return void 반환값 없음
     */
    public function test_every_route_domain_has_a_doc_file(): void
    {
        // `--check` 도 목차(README)는 다시 쓴다 — 파일 쓰기는 가로챈다.
        File::swap($this->recorder());

        try {
            $this->artisan('api:docgen', ['--scope' => 'module:sirsoft-ecommerce', '--check' => true, '--user' => PHP_INT_MAX])
                ->doesntExpectOutputToContain('문서 파일 없음')
                ->assertExitCode(0);
        } finally {
            File::swap(new Filesystem);
        }
    }

    /**
     * 교정 문서의 지금 블록과 재생성 블록을 함께 모읍니다.
     *
     * @return array{0: array<string, string>, 1: array<string, string>} [지금 블록, 재생성 블록]
     */
    private function currentAndGeneratedBlocks(): array
    {
        $docDir = realpath(__DIR__.'/../../../docs/api');
        $this->assertNotFalse($docDir, 'docs/api 디렉터리를 찾지 못했습니다.');

        $writes = [];
        foreach ($this->regenerateInMemory() as $path => $content) {
            $writes[basename($path)] = $content;
        }

        $dumpDir = getenv('G7_APIDOC_REGEN_DUMP');
        if (is_string($dumpDir) && $dumpDir !== '' && is_dir($dumpDir)) {
            foreach ($writes as $name => $content) {
                file_put_contents($dumpDir.'/'.$name, $content);
            }
        }

        $current = [];
        $generated = [];
        foreach (self::CORRECTED_DOCS as $doc) {
            $this->assertArrayHasKey($doc, $writes, "재생성이 {$doc} 를 만들지 않았습니다 — 라우트 묶음이 바뀌었습니다.");
            $current += $this->blocks((string) file_get_contents($docDir.'/'.$doc));
            $generated += $this->blocks($writes[$doc]);
        }

        return [$current, $generated];
    }

    /**
     * 문서에서 생성 블록을 키별로 뽑습니다.
     *
     * @param  string  $document  문서 내용
     * @return array<string, string> 블록 키 => 본문
     */
    private function blocks(string $document): array
    {
        preg_match_all('/<!-- @generated:start:(\S+) -->\n(.*?)<!-- @generated:end -->/s', str_replace("\r\n", "\n", $document), $m, PREG_SET_ORDER);

        $blocks = [];
        foreach ($m as $match) {
            $blocks[$match[1]] = $match[2];
        }

        return $blocks;
    }

    /**
     * 블록의 인증 줄을 찾습니다.
     *
     * @param  string  $block  블록 본문
     * @return string|null 인증 줄
     */
    private function authLine(string $block): ?string
    {
        return preg_match('/^- \*\*인증\/권한\*\*: .*$/mu', $block, $m) === 1 ? $m[0] : null;
    }

    /**
     * 블록의 오류 응답 절을 찾습니다.
     *
     * @param  string  $block  블록 본문
     * @return string|null 오류 응답 절
     */
    private function errorSection(string $block): ?string
    {
        $pos = strpos($block, '**에러 응답**');

        return $pos === false ? null : substr($block, $pos);
    }

    /**
     * 파일 쓰기만 가로챈 채 생성기를 돌려 쓰였을 내용을 모읍니다.
     *
     * @return array<string, string> 경로 => 생성 내용
     */
    private function regenerateInMemory(): array
    {
        $recorder = $this->recorder();

        File::swap($recorder);

        try {
            $this->artisan('api:docgen', ['--scope' => 'module:sirsoft-ecommerce', '--user' => PHP_INT_MAX])
                ->assertExitCode(0);
        } finally {
            File::swap(new Filesystem);
        }

        return $recorder->writes;
    }

    /**
     * 파일에 쓰지 않고 쓰인 내용을 모으는 파일 시스템을 만듭니다.
     *
     * @return Filesystem 쓰기를 가로채는 파일 시스템 (`writes` 에 경로 => 내용)
     */
    private function recorder(): Filesystem
    {
        return new class extends Filesystem
        {
            /** @var array<string, string> */
            public array $writes = [];

            /**
             * 파일에 쓰지 않고 내용을 기록합니다.
             *
             * @param  string  $path  경로
             * @param  string  $contents  내용
             * @param  bool  $lock  잠금 여부(무시)
             * @return int 기록한 바이트 수
             */
            public function put($path, $contents, $lock = false)
            {
                $this->writes[(string) $path] = (string) $contents;

                return strlen((string) $contents);
            }

            /**
             * 기록한 내용이 있으면 그것을, 없으면 디스크 내용을 읽습니다.
             *
             * @param  string  $path  경로
             * @param  bool  $lock  잠금 여부
             * @return string 내용
             */
            public function get($path, $lock = false)
            {
                return $this->writes[(string) $path] ?? parent::get($path, $lock);
            }

            /**
             * 기록했거나 디스크에 있으면 있다고 답합니다.
             *
             * @param  string  $path  경로
             * @return bool 존재 여부
             */
            public function exists($path)
            {
                return isset($this->writes[(string) $path]) || parent::exists($path);
            }

            /**
             * 디렉터리를 만들지 않습니다.
             *
             * @param  string  $path  경로
             * @param  int  $mode  권한(무시)
             * @param  bool  $recursive  재귀 여부(무시)
             * @return void 반환값 없음
             */
            public function ensureDirectoryExists($path, $mode = 0755, $recursive = true)
            {
                // 쓰지 않는다
            }
        };
    }

    /**
     * 두 본문의 첫 차이 몇 줄을 보여 줍니다.
     *
     * @param  string  $current  지금 본문
     * @param  string  $generated  재생성 본문
     * @return string 차이 요약
     */
    private function firstDifferences(string $current, string $generated): string
    {
        $a = explode("\n", $current);
        $b = explode("\n", $generated);
        $out = [];
        $max = max(count($a), count($b));

        for ($i = 0, $shown = 0; $i < $max && $shown < 6; $i++) {
            if (($a[$i] ?? null) !== ($b[$i] ?? null)) {
                $out[] = sprintf("  %d- %s\n  %d+ %s", $i + 1, mb_substr($a[$i] ?? '(없음)', 0, 200), $i + 1, mb_substr($b[$i] ?? '(없음)', 0, 200));
                $shown++;
            }
        }

        return implode("\n", $out);
    }
}
