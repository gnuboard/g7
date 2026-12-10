<?php

namespace Tests\Feature\Upload;

use App\Support\ImageResizer;
use App\Thumbnails\Contracts\ImageProcessorInterface;
use App\Thumbnails\DTO\ThumbnailSpec;
use App\Thumbnails\ImageProcessorResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 업로드 축소의 픽셀 상한 회귀 테스트
 *
 * 썸네일 생성기는 원본 픽셀 수를 남은 메모리 안에서만 여는 가드를 갖고 있었지만, 같은 엔진을 부르는
 * 업로드 축소(`ImageResizer`)는 그 가드를 공유하지 않았다. GD 는 원본 전 픽셀을 픽셀당 4~5바이트로
 * 올리므로 1만×1만 PNG 는 약 400MB 다 — 그 파일은 단색이면 수백 KB 에 불과하다. 메모리 고갈은
 * PHP 치명 오류라 `catch (\Throwable)` 폴백이 받아 주지 못하고, 업로드 요청이 500 으로 죽는다.
 *
 * 엔진을 기록용 대역으로 바꿔 **디코드가 시작됐는지**를 관찰한다 — 실제로 디코드시키면 테스트
 * 프로세스가 죽는다. 픽스처는 저장소에 두지 않고 PNG 헤더(IHDR)만 조작해 치수를 선언한다.
 */
class ImageResizePixelGuardTest extends TestCase
{
    /** @var array<int, string> 테스트가 만든 임시 파일 */
    private array $temporaryFiles = [];

    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록·임시 파일)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * 엔진 식별자별 — GD·Imagick 두 엔진이 같은 관문을 지난다.
     *
     * @return array<string, array{0: string}> 엔진 이름 => 엔진 식별자
     */
    public static function engines(): array
    {
        return ['GD' => ['gd'], 'Imagick' => ['imagick']];
    }

    /**
     * 픽셀 상한을 넘는 작은 바이트 이미지는 엔진 디코드로 넘기지 않는다.
     *
     * @scenario case=pixel_guard_blocks_oversized_decode
     *
     * @effects upload_resize_never_decodes_beyond_memory_budget
     *
     * @param  string  $engineId  흉내 낼 엔진 식별자
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('engines')]
    public function oversized_pixel_image_is_never_handed_to_the_decoding_engine(string $engineId): void
    {
        config(['attachment.image_max_width' => 1600, 'attachment.image_max_height' => 1600]);

        $engine = $this->bindRecordingEngine($engineId);
        $path = $this->declaredPng(20000, 20000);

        $this->assertLessThan(64 * 1024, filesize($path), '픽스처는 작은 바이트여야 한다 — 바이트가 아니라 픽셀이 비례 계수다.');

        $resized = app(ImageResizer::class)->resizeInPlace($path, 'image/png');

        $this->assertFalse($resized, '픽셀 상한을 넘는 이미지는 축소하지 않고 원본을 그대로 저장해야 한다.');
        $this->assertSame([], $engine->calls, "4억 픽셀 이미지가 {$engineId} 엔진의 디코드 단계로 넘어갔다 — 공유호스팅에서는 이 호출이 프로세스를 치명 종료시킨다.");
    }

    /**
     * 디코드 예산은 설정 상한이 아니라 남은 메모리를 따른다.
     *
     * @scenario case=pixel_guard_follows_remaining_memory
     *
     * @effects upload_resize_never_decodes_beyond_memory_budget
     *
     * @param  string  $engineId  흉내 낼 엔진 식별자
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('engines')]
    public function pixel_budget_follows_the_remaining_memory_not_only_the_configured_cap(string $engineId): void
    {
        config([
            'attachment.image_max_width' => 100,
            'attachment.image_max_height' => 100,
            // 설정 상한은 넉넉하다 — 남은 메모리가 상한을 정해야 한다
            'core.thumbnail.max_source_pixels' => PHP_INT_MAX,
        ]);

        $engine = $this->bindRecordingEngine($engineId);

        // 현재 사용량 + 약 20MB 로 한도를 낮춘다 → 디코드 예산 ≈ 20MB / 10 = 약 2백만 픽셀
        $previous = ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 20 * 1024 * 1024));

        try {
            $path = $this->declaredPng(3000, 3000); // 9백만 픽셀 > 예산

            $this->assertFalse(app(ImageResizer::class)->resizeInPlace($path, 'image/png'));
        } finally {
            ini_set('memory_limit', (string) $previous);
        }

        $this->assertSame([], $engine->calls, '남은 메모리로 디코드할 수 없는 이미지가 엔진에 넘어갔다.');
    }

    /**
     * 예산 안의 정상 이미지는 그대로 엔진에 넘어간다(과잉 차단 방지).
     *
     * @scenario case=pixel_guard_keeps_ordinary_images
     *
     * @effects upload_resize_never_decodes_beyond_memory_budget
     *
     * @param  string  $engineId  흉내 낼 엔진 식별자
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('engines')]
    public function ordinary_image_within_the_budget_still_reaches_the_engine(string $engineId): void
    {
        config(['attachment.image_max_width' => 800, 'attachment.image_max_height' => 800]);

        $engine = $this->bindRecordingEngine($engineId);
        $path = $this->declaredPng(1600, 1200);

        app(ImageResizer::class)->resizeInPlace($path, 'image/png');

        $this->assertCount(1, $engine->calls, '가드가 정상 크기 이미지까지 잘라냈다 — 축소 기능이 사라진다.');
        $this->assertSame([$path, 'image/png', 800, 800], array_slice($engine->calls[0], 0, 4));
    }

    /**
     * 썸네일 설정 상한은 업로드 축소를 막지 않는다 — 업로드 쪽은 남은 메모리만 본다.
     *
     * 썸네일 원본 상한(`core.thumbnail.max_source_pixels`, 기본 16MP)은 썸네일 기능의 운영 정책이다.
     * 업로드 축소가 그 값을 따라가면 메모리가 넉넉한 서버에서도 2400만 화소 사진이 줄지 않고 원본으로 남는다.
     *
     * @scenario case=pixel_guard_ignores_thumbnail_policy_cap
     *
     * @effects upload_resize_never_decodes_beyond_memory_budget
     *
     * @param  string  $engineId  흉내 낼 엔진 식별자
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('engines')]
    public function thumbnail_policy_cap_does_not_stop_upload_resizing_when_memory_is_ample(string $engineId): void
    {
        config([
            'attachment.image_max_width' => 800,
            'attachment.image_max_height' => 800,
            // 썸네일 정책 상한을 아주 작게 둔다 — 업로드 축소는 이 값과 무관해야 한다
            'core.thumbnail.max_source_pixels' => 1000,
        ]);

        $engine = $this->bindRecordingEngine($engineId);
        $previous = ini_get('memory_limit');
        ini_set('memory_limit', '-1');

        try {
            $path = $this->declaredPng(1600, 1200);
            app(ImageResizer::class)->resizeInPlace($path, 'image/png');
        } finally {
            ini_set('memory_limit', (string) $previous);
        }

        $this->assertCount(1, $engine->calls, '썸네일 정책 상한 때문에 메모리가 넉넉한데도 업로드 이미지가 축소되지 않았다.');
    }

    /**
     * 실제 엔진으로 정상 PNG 가 여전히 줄어든다.
     *
     * @scenario case=pixel_guard_real_gd_shrink
     *
     * @effects upload_resize_never_decodes_beyond_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function real_gd_engine_still_shrinks_an_ordinary_png(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD 확장 없음');
        }

        config(['attachment.image_max_width' => 400, 'attachment.image_max_height' => 400]);

        $path = $this->temporaryPath();
        $image = imagecreatetruecolor(1200, 900);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 60, 90));
        imagepng($image, $path);
        imagedestroy($image);

        $this->assertTrue(app(ImageResizer::class)->resizeInPlace($path, 'image/png'));
        $this->assertSame([400, 300], array_slice(getimagesize($path), 0, 2));
    }

    /**
     * 기록용 엔진을 해석기에 묶는다.
     *
     * @param  string  $engineId  흉내 낼 엔진 식별자
     * @return object{calls: array} 호출 기록을 가진 엔진
     */
    private function bindRecordingEngine(string $engineId): object
    {
        $engine = new class($engineId) implements ImageProcessorInterface
        {
            /** @var array<int, array<int, mixed>> */
            public array $calls = [];

            /**
             * 흉내 낼 엔진 식별자를 받습니다.
             *
             * @param  string  $engineId  엔진 식별자
             */
            public function __construct(private readonly string $engineId) {}

            /**
             * 엔진 식별자를 돌려줍니다.
             *
             * @return string 엔진 식별자
             */
            public function id(): string
            {
                return $this->engineId;
            }

            /**
             * 항상 사용 가능합니다.
             *
             * @return bool 사용 가능 여부
             */
            public function isAvailable(): bool
            {
                return true;
            }

            /**
             * 모든 입력 형식을 받습니다.
             *
             * @param  string  $mime  입력 형식(MIME)
             * @return bool 지원 여부
             */
            public function supportsInput(string $mime): bool
            {
                return true;
            }

            /**
             * 모든 출력 형식을 받습니다.
             *
             * @param  string  $format  출력 형식
             * @return bool 지원 여부
             */
            public function supportsOutput(string $format): bool
            {
                return true;
            }

            /**
             * 움직이는 이미지는 다루지 않습니다.
             *
             * @return bool 지원 여부
             */
            public function supportsAnimation(): bool
            {
                return false;
            }

            /**
             * 썸네일은 만들지 않습니다.
             *
             * @param  string  $sourcePath  원본 경로
             * @param  string  $sourceMime  원본 형식(MIME)
             * @param  ThumbnailSpec  $spec  규격
             * @param  string  $targetPath  출력 경로
             * @return string|null 출력 형식(MIME) (만들지 않으면 null)
             */
            public function thumbnail(string $sourcePath, string $sourceMime, ThumbnailSpec $spec, string $targetPath): ?string
            {
                return null;
            }

            /**
             * 호출을 기록만 하고 디코드하지 않습니다.
             *
             * @param  string  $path  파일 경로
             * @param  string|null  $mime  파일 형식(MIME)
             * @param  int|null  $maxW  가로 상한
             * @param  int|null  $maxH  세로 상한
             * @param  int  $quality  품질
             * @return bool 축소 여부 (항상 false)
             */
            public function resizeInPlace(string $path, ?string $mime, ?int $maxW, ?int $maxH, int $quality): bool
            {
                $this->calls[] = [$path, $mime, $maxW, $maxH, $quality];

                return false;
            }
        };

        $resolver = $this->createMock(ImageProcessorResolver::class);
        $resolver->method('resolve')->willReturn($engine);
        $this->app->instance(ImageProcessorResolver::class, $resolver);
        $this->app->forgetInstance(ImageResizer::class);

        return $engine;
    }

    /**
     * IHDR 로 치수만 선언한 작은 PNG — 디코드하지 않고 헤더 판독만 성립하면 된다.
     *
     * @param  int  $width  선언 가로
     * @param  int  $height  선언 세로
     * @return string 파일 경로
     */
    private function declaredPng(int $width, int $height): string
    {
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        };

        // 8비트 트루컬러(RGB). IDAT 은 빈 압축 스트림 — 헤더 판독(getimagesize)만 성립한다.
        $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IDAT', (string) gzcompress('')).$chunk('IEND', '');

        $path = $this->temporaryPath();
        file_put_contents($path, $png);

        return $path;
    }

    /**
     * 정리 대상으로 등록된 임시 PNG 경로.
     *
     * @return string 파일 경로
     */
    private function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'g7px').'.png';
        $this->temporaryFiles[] = $path;
        $this->temporaryFiles[] = substr($path, 0, -4);

        return $path;
    }
}
