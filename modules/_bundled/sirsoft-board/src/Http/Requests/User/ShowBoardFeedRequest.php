<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * RSS 피드 요청
 *
 * 피드는 **입력을 받지 않는다** — 질의로 항목 수나 범위를 바꿀 수 있게 하면 같은 피드의 변종이
 * 무한히 생겨 리더·프록시 캐시가 쪼개지고, 그 중 하나가 운영자가 의도하지 않은 범위를 열 수 있다.
 * 게시판 슬러그는 라우트 제약(`[A-Za-z0-9_-]{1,50}`)이 이미 거르고, 존재·공개 여부는 서비스가
 * 판정해 404 로 끝낸다.
 *
 * 그래서 규칙이 비어 있다. 전용 요청 클래스를 두는 이유는 컨트롤러가 기본 `Illuminate\Http\Request`
 * 를 주입받지 않게 하는 것(검증 지점이 FormRequest 라는 계약)과, 뒤에 조건부 요청 헤더 판정 같은
 * 공통 처리를 둘 자리를 미리 만들어 두는 것이다.
 */
class ShowBoardFeedRequest extends FormRequest
{
    /**
     * 피드는 인증 없이 열린다 — 공개·활성·설정 판정은 서비스가 한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙 (피드는 입력을 받지 않는다).
     *
     * @return array<string, mixed> 빈 규칙
     */
    public function rules(): array
    {
        return [];
    }
}
