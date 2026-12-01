import { default as React } from 'react';
import { Attachment, PendingFile } from './types';
export interface SortableThumbnailItemProps {
    file: PendingFile | (Attachment & {
        status?: string;
    });
    onRemove: () => void;
    onRetry?: () => void;
    /** 이미지 클릭 시 갤러리 열기 */
    onImageClick?: () => void;
    /** 비이미지 파일 클릭/다운로드 시 호출 */
    onDownload?: () => void;
    /** 대표 이미지 여부 */
    isPrimary?: boolean;
    /** 대표 이미지 설정 클릭 핸들러 */
    onPrimaryClick?: () => void;
    /** 설명 칸 (업로더의 enableDescription 이 켜졌을 때만 넘긴다 — 없으면 칸을 그리지 않는다) */
    description?: {
        value: string;
        maxLength: number;
        placeholder: string;
        onChange: (value: string) => void;
    };
    /** 비활성화 여부 */
    disabled?: boolean;
}
export declare const SortableThumbnailItem: React.FC<SortableThumbnailItemProps>;
export default SortableThumbnailItem;
