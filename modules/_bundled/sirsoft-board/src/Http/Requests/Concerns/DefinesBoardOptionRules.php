<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\ReplyOrder;

/**
 * 게시판 설정 소항목의 검증 규칙을 한 자리에 모읍니다.
 *
 * 같은 설정이 네 요청에서 검증됩니다 — 게시판 등록·수정, 모듈 환경설정의 게시판 기본값,
 * 기존 게시판 일괄 적용. 규칙을 네 번 베껴 쓰면 한 자리만 고쳐 다른 세 자리가 느슨해지는
 * 드리프트가 생깁니다(선례: `ReadsBoardLimits` 가 같은 이유로 만들어졌다).
 *
 * 요청마다 필드 접두가 달라(게시판 폼은 없음, 기본값은 `basic_defaults.`,
 * 일괄 적용은 `override_values.`) 접두를 인자로 받습니다.
 */
trait DefinesBoardOptionRules
{
    use ReadsBoardLimits;

    /**
     * 게시판 설정 소항목의 검증 규칙을 반환합니다.
     *
     * @param  string  $prefix  필드 접두 (예: '', 'basic_defaults.', 'override_values.')
     * @param  bool  $sometimes  true 면 `sometimes`(게시판 폼), false 면 `nullable`(환경설정)
     * @return array<string, array<int, mixed>> 규칙 맵
     */
    protected function boardOptionRules(string $prefix = '', bool $sometimes = true): array
    {
        $limits = $this->boardLimits();
        $presence = $sometimes ? 'sometimes' : 'nullable';

        return [
            // 댓글 수 잠금 — 0 은 「제한 없음」이라 하한을 0 으로 둔다.
            $prefix.'comment_lock_modify_count' => [
                $presence, 'integer',
                "min:{$limits['comment_lock_count_min']}",
                "max:{$limits['comment_lock_count_max']}",
            ],
            $prefix.'comment_lock_delete_count' => [
                $presence, 'integer',
                "min:{$limits['comment_lock_count_min']}",
                "max:{$limits['comment_lock_count_max']}",
            ],

            // 답변 순서 — Enum 화이트리스트
            $prefix.'reply_order' => [$presence, 'string', Rule::in(ReplyOrder::values())],

            // 글 보기 아래 목록·서명 출력
            $prefix.'use_list_view' => [$presence, 'boolean'],
            $prefix.'use_signature' => [$presence, 'boolean'],

            // 글쓴이 IP 표시 — 가릴 자리 수 상한 3 은 코어 IpAddress::mask() 의 상한이다.
            $prefix.'use_ip_view' => [$presence, 'boolean'],
            $prefix.'ip_view_mask_octets' => [$presence, 'integer', 'min:1', 'max:3'],
            // `nullable` 을 함께 둔다 — 게시판 복제는 `$board->toArray()` 로 **키와 함께** NULL 을
            // 실어 보내고, `sometimes|array` 만으로는 그 명시적 null 이 거부되어 복제 저장이 422 가 된다
            // (active_reaction_types 가 같은 함정을 겪은 선례). 컬럼도 nullable 이고 NULL 은
            // Board::ipViewTargets() 가 「셋 다 켬」으로 읽는다.
            $prefix.'ip_view_targets' => [$presence, 'nullable', 'array'],
            $prefix.'ip_view_targets.*' => ['string', 'in:post,reply,comment', 'distinct'],

            // 통합검색 포함 여부
            $prefix.'use_search' => [$presence, 'boolean'],

            // 이동·복사 기록을 방문자에게도 표시할지 여부
            $prefix.'show_relocation_history' => [$presence, 'boolean'],

            // 회원 글쓰기에서 양식 고르기 허용 여부
            $prefix.'allow_post_template_choice' => [$presence, 'boolean'],
        ];
    }

    /**
     * 게시판 설정 소항목의 표시명 매핑을 반환합니다.
     *
     * 공용 설정 라벨 묶음(`boardSettingAttributes()`)은 동적 조회라 정적 검사가 따라가지
     * 못합니다. 새글·RSS 설정의 선례와 같이 같은 라벨을 여기서 명시로 참조합니다.
     *
     * @param  string  $prefix  필드 접두
     * @return array<string, string> 필드명 → 표시명
     */
    protected function boardOptionAttributes(string $prefix = ''): array
    {
        return [
            $prefix.'comment_lock_modify_count' => __('sirsoft-board::validation.board_option_attributes.comment_lock_modify_count'),
            $prefix.'comment_lock_delete_count' => __('sirsoft-board::validation.board_option_attributes.comment_lock_delete_count'),
            $prefix.'reply_order' => __('sirsoft-board::validation.board_option_attributes.reply_order'),
            $prefix.'use_list_view' => __('sirsoft-board::validation.board_option_attributes.use_list_view'),
            $prefix.'use_signature' => __('sirsoft-board::validation.board_option_attributes.use_signature'),
            $prefix.'content_tail' => __('sirsoft-board::validation.board_option_attributes.content_tail'),
            $prefix.'use_ip_view' => __('sirsoft-board::validation.board_option_attributes.use_ip_view'),
            $prefix.'ip_view_mask_octets' => __('sirsoft-board::validation.board_option_attributes.ip_view_mask_octets'),
            $prefix.'ip_view_targets' => __('sirsoft-board::validation.board_option_attributes.ip_view_targets'),
            $prefix.'use_search' => __('sirsoft-board::validation.board_option_attributes.use_search'),
            $prefix.'show_relocation_history' => __('sirsoft-board::validation.board_option_attributes.show_relocation_history'),
            $prefix.'allow_post_template_choice' => __('sirsoft-board::validation.board_option_attributes.allow_post_template_choice'),
            $prefix.'copy_from_board_id' => __('sirsoft-board::validation.board_option_attributes.copy_from_board_id'),
        ];
    }

    /**
     * 게시판 설정 소항목 중 불리언 필드 목록을 반환합니다.
     *
     * Toggle 컴포넌트가 "on"/"off" 문자열을 보낼 수 있어 검증 전에 캐스팅합니다.
     *
     * @return array<int, string> 불리언 필드명
     */
    protected function boardOptionBooleanFields(): array
    {
        return ['use_list_view', 'use_signature', 'use_ip_view', 'use_search', 'show_relocation_history', 'allow_post_template_choice'];
    }
}
