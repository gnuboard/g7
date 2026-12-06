<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Enums\PostTemplateContentMode;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 게시판 글쓰기 양식 리소스
 *
 * 관리자 응답(`toArray`)은 **다국어 이름 원본**을 싣습니다 — 관리자 양식 창이 언어 탭으로
 * 고치기 때문입니다. 사용자 응답(`toUserArray`)은 현재 언어 글자만 싣습니다 — 글쓰기
 * 드롭다운이 고르기만 하고, 다른 언어의 이름이 사용자 응답으로 새지 않게 합니다.
 */
class PostTemplateResource extends BaseApiResource
{
    use FormatsBoardDate;

    /**
     * 관리자용 배열 (다국어 이름 원본 포함)
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'board_id' => $this->board_id,
            // 다국어 원본 — 관리자 양식 창의 언어 탭이 그대로 읽는다
            'name' => $this->name,
            'localized_name' => $this->getLocalizedName(),
            'content' => $this->content,
            'content_mode' => $this->contentModeValue(),
            'is_default' => (bool) $this->is_default,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            // 표시용 시각은 보는 사람의 표준시로 — 다른 게시판 응답과 같은 변환을 쓴다
            'created_at' => $this->created_at ? $this->formatCreatedAt($this->created_at) : null,
            'updated_at' => $this->updated_at ? $this->formatCreatedAt($this->updated_at) : null,
        ];
    }

    /**
     * 사용자 글쓰기용 배열 (현재 언어 이름만)
     *
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toUserArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->getLocalizedName(),
            'content' => $this->content,
            'content_mode' => $this->contentModeValue(),
        ];
    }

    /**
     * 본문 형태 값을 반환합니다.
     *
     * Enum 캐스트가 걸려 있어도 직접 세팅한 문자열이 올 수 있어 둘 다 받습니다.
     *
     * @return string text 또는 html
     */
    private function contentModeValue(): string
    {
        $mode = $this->content_mode;

        if ($mode instanceof PostTemplateContentMode) {
            return $mode->value;
        }

        return PostTemplateContentMode::isValid((string) $mode)
            ? (string) $mode
            : PostTemplateContentMode::Text->value;
    }
}
