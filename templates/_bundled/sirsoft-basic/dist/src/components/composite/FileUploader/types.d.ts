import { EditorAttrs } from '../../../types';
export interface Attachment {
    id: number;
    hash: string;
    original_filename: string;
    mime_type: string;
    size: number;
    size_formatted: string;
    download_url: string;
    /** 미리보기 주소 (게시판·페이지 첨부 — 있으면 썸네일·확대 보기가 이 주소를 쓴다) */
    preview_url?: string | null;
    order: number;
    is_image: boolean;
    meta?: Record<string, unknown>;
    /** 첨부 설명 (`enableDescription` 일 때 항목마다 받는 한 줄 설명, 없으면 null) */
    description?: string | null;
}
export interface PendingFile {
    id: string;
    file: File;
    compressedBlob?: Blob;
    original_filename: string;
    mime_type: string;
    size: number;
    size_formatted: string;
    preview?: string;
    status: 'pending' | 'compressing' | 'uploading' | 'done' | 'error';
    progress: number;
    error?: string;
    /** 첨부 설명 (`enableDescription` 일 때 입력값 — 업로드가 끝나면 올라간 첨부의 `description` 으로 옮긴다) */
    description?: string;
}
export interface FileUploaderProps {
    /**
     * 업로드 트리거 이벤트명
     *
     * 지정 시 해당 이벤트를 구독하여 업로드를 트리거합니다.
     * emitEvent 액션 핸들러와 함께 사용합니다.
     *
     * @example
     * // 레이아웃 JSON에서 FileUploader 설정
     * {
     *   "type": "composite",
     *   "name": "FileUploader",
     *   "props": {
     *     "uploadTriggerEvent": "upload:site_logo",
     *     "autoUpload": false
     *   }
     * }
     *
     * // 저장 버튼에서 업로드 트리거
     * {
     *   "handler": "sequence",
     *   "actions": [
     *     { "handler": "emitEvent", "params": { "event": "upload:site_logo" } },
     *     { "handler": "apiCall", "target": "/api/settings", ... }
     *   ]
     * }
     */
    uploadTriggerEvent?: string;
    /** 첨부 대상 모델 타입 */
    attachmentableType?: string;
    /** 첨부 대상 ID */
    attachmentableId?: number;
    /** 컬렉션명 */
    collection?: string;
    /** 최대 첨부 개수 */
    maxFiles?: number;
    /** 파일당 최대 크기 (MB) */
    maxSize?: number;
    /**
     * 동시 업로드 수 (기본 1 — 고른 순서대로 하나씩 올린다).
     * 2 이상이면 빨리 올리지만, 서버가 도착 순서로 번호를 매기는 경우 저장 순서가 완료 순서가 된다.
     * 화면 목록·완료 콜백·저장 목록은 어느 값이든 고른 순서를 지킨다.
     */
    maxConcurrentUploads?: number;
    /** 허용 확장자 (예: ".jpg,.png,.pdf") */
    accept?: string;
    /** 이미지 압축 옵션 */
    imageCompression?: {
        maxSizeMB?: number;
        maxWidthOrHeight?: number;
    };
    /** 접근 가능 역할 ID 배열 */
    roleIds?: number[];
    /** 자동 업로드 여부 (false인 경우 uploadTriggerEvent로 업로드 트리거) */
    autoUpload?: boolean;
    /** 파일 변경 콜백 (직접 props 전달 시) */
    onFilesChange?: (files: PendingFile[]) => void;
    /** 파일 변경 콜백 (ActionDispatcher type: "change" → onChange 매핑용) */
    onChange?: (...args: any[]) => void;
    /** 업로드 완료 콜백 */
    onUploadComplete?: (attachments: Attachment[]) => void;
    /** 업로드 에러 콜백 */
    onUploadError?: (error: string, file: File) => void;
    /** 삭제 콜백 */
    onRemove?: (id: number | string) => void;
    /** 순서 변경 콜백 (reorder 완료 후 정렬된 기존 파일 목록 전달) */
    onReorder?: (files: Attachment[]) => void;
    /** 초기 첨부파일 목록 */
    initialFiles?: Attachment[];
    /** 추가 CSS 클래스 */
    className?: string;
    /**
     * 삭제 전 확인 모달 표시 여부 (기존 첨부파일만 적용)
     * true: 삭제 확인 모달 표시 후 삭제
     * false: 즉시 삭제 (기본값)
     */
    confirmBeforeRemove?: boolean;
    /** 삭제 확인 모달 제목 (다국어 키 또는 문자열) */
    confirmRemoveTitle?: string;
    /** 삭제 확인 모달 메시지 (다국어 키 또는 문자열) */
    confirmRemoveMessage?: string;
    /**
     * 업로드 시 추가로 전송할 파라미터
     */
    uploadParams?: Record<string, string>;
    /**
     * 대표 파일(이미지) 선택 기능 활성화
     */
    enablePrimarySelection?: boolean;
    /**
     * 현재 대표 파일 식별자 (ID 또는 hash)
     */
    primaryFileId?: number | string | null;
    /**
     * 대표 파일 변경 콜백
     */
    onPrimaryChange?: (id: number | string | null) => void;
    /**
     * API 엔드포인트 설정 (모듈용 커스터마이징)
     *
     * @example
     * // 모듈에서 커스텀 API 사용
     * {
     *   "type": "composite",
     *   "name": "FileUploader",
     *   "props": {
     *     "apiEndpoints": {
     *       "upload": "/api/admin/sirsoft-ecommerce/products/attachments",
     *       "delete": "/api/admin/sirsoft-ecommerce/products/attachments/:id",
     *       "reorder": "/api/admin/sirsoft-ecommerce/products/attachments/reorder"
     *     }
     *   }
     * }
     */
    apiEndpoints?: {
        /**
         * 파일 업로드 API. **기본값이 없다** — 사용자 화면에는 공용 첨부 API 가 없어서 화면이 자기 주소를 넘겨야 한다.
         * 주소 없이 업로드하면 그 파일은 실패로 남고 `onUploadError` 가 불린다.
         */
        upload?: string;
        /** 파일 삭제 API - :id를 실제 ID로 치환. 없거나 빈 문자열이면 서버 삭제 없이 화면에서만 뺀다 */
        delete?: string;
        /** 순서 변경 API. 없거나 `null`·빈 문자열이면 정렬 요청을 보내지 않는다 */
        reorder?: string | null;
    };
    /**
     * 기존 첨부를 지우는 요청에 함께 보낼 헤더. 값이 빈 헤더는 보내지 않는다.
     *
     * 비회원 글 수정처럼 본인 확인 토큰을 실어야 지울 수 있는 화면이 쓴다 — 토큰을 주소에 실으면 접근 기록에 남는다.
     */
    deleteHeaders?: Record<string, string>;
    /**
     * 항목마다 한 줄 설명 칸을 둔다 (기본 false — 꺼져 있으면 칸이 없고 콜백·업로드 결과 모양도 종전 그대로).
     *
     * 켜지면 대기 파일은 `PendingFile.description`, 기존 첨부는 `Attachment.description` 에 입력값을 둔다.
     * 처음 값은 `initialFiles[i].description` 이고, 업로드가 끝나 대기 파일이 첨부로 바뀌면 입력한 설명을 그 첨부로 옮긴다.
     * `onFilesChange` 와 업로드 신호 결과(`uploadedAttachments`·`existingFiles`·`allFiles`)의 각 항목에
     * `description`(앞뒤 공백을 지운 문자열, 비었으면 null)을 싣는다. 기존 첨부의 설명만 고쳐도 `onFilesChange` 를 부른다.
     */
    enableDescription?: boolean;
    /** 설명 한 건의 글자 수 상한 (기본 255) */
    descriptionMaxLength?: number;
    /** 설명 칸 안내 문구 (기본: 다국어 `attachment.description_placeholder`) */
    descriptionPlaceholder?: string;
    /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
export interface FileUploaderRef {
    /** 모든 대기 파일 업로드 */
    uploadAll: () => Promise<Attachment[]>;
    /** 대기 파일 초기화 */
    clear: () => void;
    /** 대기 파일 목록 조회 */
    getPendingFiles: () => PendingFile[];
}
export interface ApiEndpoints {
    upload: string;
    delete: string;
    /** null 이면 정렬 요청을 보내지 않는다 */
    reorder: string | null;
}
