/**
 * sirsoft-board 모듈 핸들러 맵
 *
 * 등록 시 `sirsoft-board.` 접두어가 붙는다(레이아웃에서는 `sirsoft-board.downloadAttachment`).
 *
 * - downloadAttachment: 관리자 게시글 상세의 게시글·답변 첨부를 로그인 토큰을 실어 내려받는다
 * - copyToClipboard: 관리자 게시판 수정 화면의 읽기 전용 「피드 주소」 를 클립보드에 넣는다
 */

import { copyToClipboardHandler } from './copyToClipboard';
import { downloadAttachmentHandler } from './downloadAttachment';

export const handlerMap = {
    copyToClipboard: copyToClipboardHandler,
    downloadAttachment: downloadAttachmentHandler,
} as const;
