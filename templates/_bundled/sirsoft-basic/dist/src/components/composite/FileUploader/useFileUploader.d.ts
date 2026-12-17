import { Attachment, PendingFile, FileUploaderProps, ApiEndpoints } from './types';
/**
 * 썸네일로 그리는 기존 첨부를 확대 보기에서 blob 없이 열 수 있는 원본 주소.
 *
 * 미리보기 주소(`preview_url`)는 서버가 열람 규칙(비밀글 서명·공개 여부)을 담아 낸 주소라 그대로 연다. 다운로드
 * 주소만 있는 첨부는 권한이 걸려 있을 수 있어(인증 헤더가 있어야 열린다) 주소로 열지 않는다 — 업로더가 인증 요청으로
 * 받아 둔 blob 을 쓴다. 종전에는 이 경우에도 인증 없는 원본 주소를 열어 권한 첨부의 확대 보기가 깨졌다.
 *
 * @param file 기존 첨부
 * @returns 바로 열 주소 (없으면 undefined)
 */
export declare function directZoomSource(file: Attachment): string | undefined;
/**
 * 첨부 설명 입력값을 내보낼 값으로 고칩니다 — 앞뒤 공백을 지우고, 비었으면 null.
 *
 * @param value 입력값
 * @returns 내보낼 설명 (없으면 null)
 */
export declare function normalizeDescription(value: unknown): string | null;
/**
 * 목록의 각 항목에 내보낼 설명(`description`)을 싣습니다 — 설명 칸이 켜진 업로더만 부른다.
 *
 * @param items 대기 파일 또는 첨부 목록
 * @returns 각 항목에 정리한 `description` 을 실은 새 목록
 */
export declare function withNormalizedDescriptions<T extends {
    description?: string | null;
}>(items: T[]): T[];
export interface UseFileUploaderOptions {
    attachmentableType?: string;
    attachmentableId?: number;
    collection: string;
    maxFiles: number;
    maxSize?: number;
    maxConcurrentUploads: number;
    accept?: string;
    imageCompression?: FileUploaderProps['imageCompression'];
    roleIds: number[];
    autoUpload: boolean;
    initialFiles: Attachment[];
    endpoints: ApiEndpoints;
    onFilesChange?: (files: PendingFile[]) => void;
    onUploadComplete?: (attachments: Attachment[]) => void;
    onUploadError?: (error: string, file: File) => void;
    onRemove?: (id: number | string) => void;
    onReorder?: (files: Attachment[]) => void;
    uploadTriggerEvent?: string;
    confirmBeforeRemove: boolean;
    uploadParams?: Record<string, string>;
    /** 기존 첨부를 지우는 요청에 함께 보낼 헤더 (값이 빈 헤더는 보내지 않는다) */
    deleteHeaders?: Record<string, string>;
    /** 항목마다 설명을 받는지 (꺼져 있으면 콜백·결과 모양이 종전 그대로) */
    enableDescription?: boolean;
    /** 설명 글자 수 상한 */
    descriptionMaxLength?: number;
}
export interface UseFileUploaderReturn {
    existingFiles: Attachment[];
    pendingFiles: PendingFile[];
    isDragOver: boolean;
    setIsDragOver: (value: boolean) => void;
    isDeleting: boolean;
    totalCount: number;
    hasFiles: boolean;
    canAddMore: boolean;
    allItems: (Attachment | PendingFile)[];
    imageFiles: (Attachment | PendingFile)[];
    handleFiles: (files: FileList) => Promise<void>;
    handleRemove: (item: PendingFile | Attachment) => Promise<void>;
    handleRetry: (pendingFile: PendingFile) => void;
    handleUploadAll: () => Promise<Attachment[]>;
    handleOpenGallery: (item: PendingFile | Attachment) => void;
    handleDownload: (item: Attachment) => Promise<void>;
    handleDragEnd: (event: import('@dnd-kit/core').DragEndEvent) => Promise<void>;
    inputRef: React.RefObject<HTMLInputElement | null>;
    galleryOpen: boolean;
    setGalleryOpen: (value: boolean) => void;
    galleryStartIndex: number;
    galleryKeyRef: React.MutableRefObject<number>;
    confirmDialogOpen: boolean;
    setConfirmDialogOpen: (value: boolean) => void;
    itemToDelete: Attachment | null;
    executeRemoveAttachment: (item: Attachment) => Promise<void>;
    authenticatedImageUrls: Map<number, string>;
    /** 썸네일로 그리는 첨부도 원본 blob 을 받아 두게 한다 (썸네일 실패·확대 보기) */
    requestAuthenticatedImage: (ids: number[]) => void;
    clear: () => void;
    getPendingFiles: () => PendingFile[];
    /** 항목 설명을 바꾼다 (대기 파일은 PendingFile.description, 기존 첨부는 Attachment.description) */
    setItemDescription: (item: PendingFile | Attachment, value: string) => void;
}
export declare function useFileUploader(options: UseFileUploaderOptions): UseFileUploaderReturn;
export default useFileUploader;
