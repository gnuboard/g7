<?php

namespace Modules\Sirsoft\Page\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

/**
 * 화면 노출 공개 응답 리소스 — 한 자리에 내보낼 항목 묶음.
 *
 * 홈은 비회원이 보는 화면이라 미리보기 표시, 능력, 첨부는 싣지 않는다. 항목은 서비스가 발행 여부와 빈 번역 처리를 끝낸 배열이다.
 */
class PublicPagePlacementResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<string, mixed> 공개 항목 응답 배열
     */
    public function toArray(Request $request): array
    {
        return [
            'position' => (string) ($this->resource['position'] ?? ''),
            'items' => array_map(fn (array $item) => [
                'id' => $item['id'] ?? null,
                'slug' => (string) ($item['slug'] ?? ''),
                'title' => (string) ($item['title'] ?? ''),
                'content' => (string) ($item['content'] ?? ''),
                'content_mode' => (string) ($item['content_mode'] ?? 'html'),
                'show_title' => (bool) ($item['show_title'] ?? false),
                'show_more_link' => (bool) ($item['show_more_link'] ?? false),
                'max_height' => isset($item['max_height']) ? (int) $item['max_height'] : null,
                'url' => (string) ($item['url'] ?? ''),
            ], array_values(array_filter($this->resource['items'] ?? [], 'is_array'))),
        ];
    }
}
