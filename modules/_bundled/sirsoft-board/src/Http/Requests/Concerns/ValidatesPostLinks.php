<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\PostLinkRepositoryInterface;
use Modules\Sirsoft\Board\Rules\SafeBoardLinkUrl;

/**
 * 글 저장·수정 요청의 링크(`links`)와 첨부 설명(`attachment_descriptions`) 검증 조각.
 *
 * 사용자·관리자 글 저장·수정 요청 네 곳이 같은 규칙을 쓴다.
 * - 링크: 게시판 링크 사용이 켜졌을 때만 검증한다(꺼졌으면 컨트롤러가 값을 버린다). 개수 상한은 게시판 link_count,
 *   수정이면 max(link_count, 그 글의 저장된 링크 수) — 개수를 줄인 게시판의 기존 글이 조용히 링크를 잃지 않게 한다.
 * - 주소: http·https 절대 주소만, 2048자. 스킴이 없으면 검증 전에 https:// 를 붙인다. 주소가 빈 칸은 검증 전에 걸러 낸다.
 * - 표시 이름: 선택, 100자.
 * - 첨부 설명: 첨부 ID → 설명(255자). 게시판 설명 사용이 꺼졌으면 컨트롤러가 버린다.
 */
trait ValidatesPostLinks
{
    /**
     * 링크 입력값을 정규화합니다 (prepareForValidation 에서 호출).
     *
     * 주소가 빈 칸을 걸러 내고, 앞뒤 공백을 지우고, 스킴이 없는 주소에 https:// 를 붙인다. 남은 칸은 원래 칸 번호를
     * 키로 유지해 오류가 그 칸에 붙게 한다. links 가 배열이 아니면 그대로 둔다(규칙이 422 로 판정).
     *
     * @return void 반환값 없음
     */
    protected function normalizePostLinksInput(): void
    {
        if (! $this->has('links')) {
            return;
        }

        $links = $this->input('links');
        if ($links === null) {
            $this->merge(['links' => []]);

            return;
        }

        if (! is_array($links)) {
            return;
        }

        // 칸 번호(키)를 그대로 둔다 — 빈 칸을 걸러 낸 뒤 번호를 다시 매기면 오류(`links.{n}.url`)가 화면의 다른 칸 아래에 뜬다.
        // 저장 순서는 서비스가 array_values 로 다시 매긴다.
        $normalized = [];
        foreach ($links as $slot => $link) {
            if (! is_array($link)) {
                $normalized[$slot] = $link;

                continue;
            }

            $url = is_string($link['url'] ?? null) ? trim($link['url']) : ($link['url'] ?? null);
            if ($url === null || $url === '') {
                continue;
            }

            if (is_string($url)) {
                $url = SafeBoardLinkUrl::normalize($url);
            }

            $title = $link['title'] ?? null;
            if (is_string($title)) {
                $title = trim($title);
                $title = $title === '' ? null : $title;
            }

            $normalized[$slot] = [
                'id' => $link['id'] ?? null,
                'url' => $url,
                'title' => $title,
            ];
        }

        $this->merge(['links' => $normalized]);
    }

    /**
     * 링크·첨부 설명 검증 규칙을 만듭니다.
     *
     * @param  Board|null  $board  대상 게시판
     * @param  int|null  $postId  수정 대상 글 ID (작성이면 null)
     * @param  bool  $canWriteLink  요청자의 링크 입력 권한 (관리자 경로는 늘 true)
     * @return array<string, mixed> 검증 규칙
     */
    protected function postLinkRules(?Board $board, ?int $postId = null, bool $canWriteLink = true): array
    {
        $rules = [
            'attachment_descriptions' => ['nullable', 'array'],
            'attachment_descriptions.*' => ['nullable', 'string', 'max:255'],
        ];

        if (! $board || ! $board->use_link || ! $canWriteLink) {
            // 링크를 쓰지 않는 게시판이거나 링크 입력 권한이 없는 요청 — 값은 컨트롤러가 버린다(권한 없음은 422 가 아니라
            // 무시, 계획 S3). 모양만 막는다(배열이 아닌 값으로 500 이 나지 않게)
            $rules['links'] = ['nullable', 'array'];

            return $rules;
        }

        $max = $this->postLinkMaxCount($board, $postId);

        return $rules + [
            'links' => ['nullable', 'array', "max:{$max}"],
            'links.*' => ['array'],
            'links.*.id' => ['nullable', 'integer', 'min:1'],
            'links.*.url' => ['required', 'string', new SafeBoardLinkUrl],
            'links.*.title' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * 이 글에 넣을 수 있는 링크 개수 상한 — 게시판 개수, 수정이면 저장된 링크 수와 큰 쪽.
     *
     * @param  Board  $board  대상 게시판
     * @param  int|null  $postId  수정 대상 글 ID
     * @return int 상한
     */
    protected function postLinkMaxCount(Board $board, ?int $postId): int
    {
        $max = (int) ($board->link_count ?? 2);

        if ($postId !== null) {
            $max = max($max, app(PostLinkRepositoryInterface::class)->countByPost($postId));
        }

        return max(1, $max);
    }

    /**
     * 링크·첨부 설명 검증 문구.
     *
     * @return array<string, string> 규칙 키 → 문구
     */
    protected function postLinkMessages(): array
    {
        return [
            'links.array' => __('sirsoft-board::validation.links.array'),
            'links.max' => __('sirsoft-board::validation.links.max'),
            'links.*.array' => __('sirsoft-board::validation.links.array'),
            'links.*.url.required' => __('sirsoft-board::validation.links.url_required'),
            'links.*.url.string' => __('sirsoft-board::validation.links.url_invalid'),
            'links.*.title.max' => __('sirsoft-board::validation.links.title_max'),
            'links.*.title.string' => __('sirsoft-board::validation.links.title_invalid'),
            'attachment_descriptions.array' => __('sirsoft-board::validation.attachment_descriptions.array'),
            'attachment_descriptions.*.max' => __('sirsoft-board::validation.attachment_descriptions.max'),
            'attachment_descriptions.*.string' => __('sirsoft-board::validation.attachment_descriptions.invalid'),
        ];
    }

    /**
     * 링크·첨부 설명 칸 이름.
     *
     * @return array<string, string> 칸 → 이름
     */
    protected function postLinkAttributes(): array
    {
        return [
            'links' => __('sirsoft-board::validation.attributes.post.links'),
            'links.*' => __('sirsoft-board::validation.attributes.post.links'),
            'links.*.id' => __('sirsoft-board::validation.attributes.post.links'),
            'links.*.url' => __('sirsoft-board::validation.attributes.post.link_url'),
            'links.*.title' => __('sirsoft-board::validation.attributes.post.link_title'),
            'attachment_descriptions' => __('sirsoft-board::validation.attributes.post.attachment_descriptions'),
            'attachment_descriptions.*' => __('sirsoft-board::validation.attributes.post.attachment_descriptions'),
        ];
    }
}
