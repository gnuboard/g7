import { default as React } from 'react';
import { EditorAttrs } from '../../types';
export interface SaleCountdownProps {
    /** 끝나는 시각 (ISO 8601) — 세는 대상 */
    endsAt?: string | null;
    /** 서버 시각 (ISO 8601, 응답의 server_time) — 브라우저 시계와의 차이를 보정한다 */
    serverTime?: string | null;
    /** 앞에 붙는 글 (예: 「종료까지」) */
    label?: string;
    /** 0 이 된 뒤 보이는 글 (비우면 00:00:00) */
    expiredText?: string;
    /** 시계 아이콘 표시 (기본 true) */
    showIcon?: boolean;
    /** 0 이 되는 순간 한 번 불린다 */
    onExpire?: () => void;
    /** 추가 CSS 클래스 */
    className?: string;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 */
    editorAttrs?: EditorAttrs;
}
/**
 * 시각 문자열을 밀리초로 바꿉니다. 읽을 수 없으면 null.
 *
 * @param value ISO 시각
 * @returns 밀리초 또는 null
 */
export declare const parseTime: (value?: string | null) => number | null;
/**
 * 남은 밀리초를 보이는 글로 바꿉니다.
 *
 * @param remainingMs 남은 밀리초 (0 이하면 00:00:00)
 * @returns 「N일 HH:MM:SS」 또는 「HH:MM:SS」
 */
export declare const formatRemaining: (remainingMs: number) => string;
export declare const SaleCountdown: React.FC<SaleCountdownProps>;
export default SaleCountdown;
