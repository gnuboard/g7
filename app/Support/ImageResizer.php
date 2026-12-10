<?php

namespace App\Support;

use App\Thumbnails\ImageProcessorResolver;
use Illuminate\Support\Facades\Log;

/**
 * 업로드 이미지 축소 (환경설정 > 업로드)
 *
 * `upload.image_max_width` / `image_max_height` / `image_quality` 는 저장·검증만 되고
 * 실제로 이미지를 줄이는 코드가 없었습니다. 관리자는 값을 바꾸면 적용된다고 인지하지만
 * 원본이 그대로 저장돼, 설정 화면과 실제 동작이 어긋나 있었습니다.
 *
 * 단위 규약: config/attachment.image_* 는 픽셀, `image_quality` 는 1~100 입니다.
 * MB↔KB 처럼 변환이 필요한 값이 아니므로 `SettingsServiceProvider` 가 그대로 옮깁니다.
 *
 * 실제 처리는 드라이버 카테고리 `image` 의 엔진(GD·Imagick·플러그인)이 맡는다 — 썸네일 생성과 같은 엔진이다.
 *
 * 한계값이 없으면(설정 미지정) 아무 것도 하지 않습니다 — 기존 동작을 유지해,
 * 이 기능이 도입됐다는 이유만으로 기존 사이트의 이미지가 갑자기 줄어들지 않도록 합니다.
 */
class ImageResizer
{
    /**
     * 기본 품질 (설정 미지정 시)
     */
    private const DEFAULT_QUALITY = 85;

    /**
     * ImageResizer 생성자
     *
     * @param  ImageProcessorResolver  $processors  이미지 처리 엔진 해석기
     */
    public function __construct(
        private readonly ImageProcessorResolver $processors
    ) {}

    /**
     * 이미지가 설정 상한을 넘으면 비율을 유지한 채 파일을 제자리에서 축소합니다.
     *
     * 상한 이내이거나 지원하지 않는 형식이면 파일을 건드리지 않습니다 — 상한 이내인데도
     * 다시 인코딩하면 아무 이득 없이 화질만 떨어집니다.
     *
     * 상한을 따로 넘기면(프로필 이미지 전용 상한 등, 7.2.2) 그 값을 쓴다. 0 이하 값은 그 축의 전역 상한을 따른다.
     *
     * @param  string  $path  이미지 파일 절대 경로 (제자리 수정)
     * @param  string|null  $mimeType  파일 MIME 타입
     * @param  array{width?: int, height?: int}|null  $bounds  전역 상한 대신 쓸 가로·세로 상한 (null 이면 전역 상한)
     * @return bool 실제로 축소했으면 true
     */
    public function resizeInPlace(string $path, ?string $mimeType, ?array $bounds = null): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $maxWidth = $this->boundOrLimit($bounds['width'] ?? null, 'image_max_width');
        $maxHeight = $this->boundOrLimit($bounds['height'] ?? null, 'image_max_height');

        if ($maxWidth === null && $maxHeight === null) {
            return false;
        }

        $engine = $this->processors->resolve();

        if ($engine === null) {
            return false;
        }

        // 디코드 전에 픽셀 수를 본다 — 엔진에 넘기기 **전**이어야 한다. GD 는 원본 전 픽셀을 픽셀당
        // 4~5바이트로 올리고(1만×1만 = 약 400MB) 축소 캔버스까지 동시에 쥔다. 픽셀 수는 업로드 바이트와
        // 무관하다(단색 PNG 는 그 크기가 수백 KB). 썸네일 생성기와 같은 메모리 식을 쓴다.
        //
        // 아래 catch(\Throwable) 는 이 상황을 받아 주지 못한다 — 메모리 고갈은 PHP 치명 오류라
        // 예외로 올라오지 않고 프로세스가 그 자리에서 죽는다. 이 가드가 빠지면 폴백도 없다.
        if ($this->exceedsDecodableBudget($path)) {
            return false;
        }

        try {
            return $engine->resizeInPlace($path, $mimeType, $maxWidth, $maxHeight, $this->quality());
        } catch (\Throwable $e) {
            // 축소 실패가 업로드 자체를 막지는 않는다 — 원본이 그대로 저장된다
            Log::warning('업로드 이미지 축소 실패 (원본을 그대로 저장합니다)', [
                'path' => $path,
                'mime_type' => $mimeType,
                'engine' => $engine->id(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 원본 픽셀 수가 남은 메모리로 디코드할 수 있는 상한을 넘는지 — 헤더만 읽어 판정한다.
     *
     * 치수를 읽을 수 없으면 판정하지 않는다(false) — 엔진이 형식을 걸러 내고 실패를 돌려준다.
     *
     * @param  string  $path  이미지 파일 경로
     * @return bool 상한을 넘으면 true (축소를 건너뛰고 원본을 그대로 저장한다)
     */
    private function exceedsDecodableBudget(string $path): bool
    {
        $size = @getimagesize($path);

        if ($size === false) {
            return false;
        }

        $pixels = max(0, (int) $size[0]) * max(0, (int) $size[1]);

        // 썸네일과 같은 메모리 식을 쓰되 썸네일 정책 상한(`core.thumbnail.max_source_pixels`)은 섞지 않는다 —
        // 그 값을 따르면 메모리가 넉넉한 서버에서도 큰 사진이 줄지 않고 원본으로 남는다.
        if ($pixels <= MemoryLimit::maxDecodablePixels(PHP_INT_MAX)) {
            return false;
        }

        Log::warning('업로드 이미지 픽셀 상한 초과 — 축소하지 않고 원본을 저장합니다', [
            'path' => $path,
            'width' => (int) $size[0],
            'height' => (int) $size[1],
        ]);

        return true;
    }

    /**
     * 따로 넘긴 상한이 있으면 그 값을, 없으면 업로드 설정의 상한을 반환합니다.
     *
     * @param  mixed  $bound  따로 넘긴 상한 (0 이하·없음이면 전역 상한)
     * @param  string  $key  전역 상한 설정 키
     * @return int|null 상한 (없으면 null)
     */
    private function boundOrLimit(mixed $bound, string $key): ?int
    {
        return is_numeric($bound) && (int) $bound > 0 ? (int) $bound : $this->limit($key);
    }

    /**
     * 업로드 설정의 이미지 상한을 읽습니다.
     *
     * @param  string  $key  설정 키 (`image_max_width` 등)
     * @return int|null 상한 (없거나 0 이면 null)
     */
    private function limit(string $key): ?int
    {
        $value = config("attachment.{$key}");

        if ($value === null || $value === '') {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? $value : null;
    }

    /**
     * 설정된 이미지 품질을 반환합니다.
     *
     * @return int 1~100 범위의 품질
     */
    private function quality(): int
    {
        $quality = (int) config('attachment.image_quality', self::DEFAULT_QUALITY);

        return max(1, min(100, $quality > 0 ? $quality : self::DEFAULT_QUALITY));
    }
}
