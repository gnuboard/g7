<?php

namespace Modules\Sirsoft\Board\Exceptions;

use RuntimeException;

/**
 * 요청 안에서 끝까지 돈 글 포함 복사(sync 큐 드라이버)가 실패했을 때의 예외
 *
 * 큐 작업자가 있는 사이트는 저장 응답 뒤에 복사가 돌아 실패가 목록 머리 띠로만 알려진다. sync 드라이버는 저장 요청
 * 안에서 복사가 끝나고 실패하면 복사본 게시판을 이미 지웠으므로, 저장 응답을 「생성됨」으로 내면 화면이 없는 게시판
 * 편집 화면으로 간다. 이 예외로 저장 응답을 실패로 바꾸고 실패 사유(문구 대장 (b))를 그 자리에서 보인다.
 */
class BoardCopyFailedException extends RuntimeException
{
    /** 응답 메시지 키 (확장 접두 포함 완전 키) */
    private const MESSAGE_KEY = 'sirsoft-board::messages.boards.copy_failed';

    /** 복사본을 지우지 못했을 때의 응답 메시지 키 */
    private const MESSAGE_KEY_LEFT_BEHIND = 'sirsoft-board::messages.boards.copy_failed_left_behind';

    /**
     * @param  string  $sourceName  원본 게시판 이름 (현재 로케일)
     * @param  string  $errorCode  실패 사유 코드 (source_deleted·stalled·copy_error·queue_error)
     * @param  bool  $targetLeftBehind  복사본 게시판을 지우지 못해 남아 있으면 true
     */
    public function __construct(
        public readonly string $sourceName,
        public readonly string $errorCode,
        public readonly bool $targetLeftBehind = false,
    ) {
        parent::__construct(__($this->getMessageKey(), $this->getMessageParams()));
    }

    /**
     * 응답에 넘길 다국어 키를 돌려준다.
     *
     * @return string 확장 접두를 포함한 완전한 메시지 키
     */
    public function getMessageKey(): string
    {
        return $this->targetLeftBehind ? self::MESSAGE_KEY_LEFT_BEHIND : self::MESSAGE_KEY;
    }

    /**
     * 메시지 치환 파라미터를 돌려준다 — 원본 이름과 사유 문장(문구 대장 (b)).
     *
     * @return array{name: string, reason: string} 치환 파라미터
     */
    public function getMessageParams(): array
    {
        return [
            'name' => $this->sourceName,
            'reason' => __('sirsoft-board::messages.boards.copy_failed_reasons.'.$this->errorCode),
        ];
    }
}
