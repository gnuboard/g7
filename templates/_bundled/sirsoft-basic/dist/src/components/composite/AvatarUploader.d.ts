import { EditorAttrs } from '../../types';
export interface AvatarUploaderProps {
    /** 현재 아바타 URL */
    src?: string;
    /** 이미지 없을 때 표시할 텍스트 (이니셜) */
    fallbackText?: string;
    /** 아바타 크기 */
    size?: 'sm' | 'md' | 'lg' | 'xl' | '2xl';
    /** 업로드 API 엔드포인트 (기본: /api/me/avatar). G7Core.api 로 요청 — 토큰은 코어가 동일 출처 대상에만 싣는다 */
    uploadEndpoint?: string;
    /** 삭제 API 엔드포인트 (기본: /api/me/avatar). G7Core.api 로 요청 — 토큰은 코어가 동일 출처 대상에만 싣는다 */
    deleteEndpoint?: string;
    /** 업로드 성공 콜백 */
    onUploadSuccess?: (data: {
        avatar: string;
        attachment_id: number;
    }) => void;
    /** 업로드 에러 콜백 */
    onUploadError?: (error: Error) => void;
    /** 삭제 성공 콜백 */
    onDeleteSuccess?: () => void;
    /** 삭제 에러 콜백 */
    onDeleteError?: (error: Error) => void;
    /** 삭제 버튼 표시 여부 */
    showDeleteButton?: boolean;
    /** 허용 파일 타입 (기본: image/*) */
    accept?: string;
    /**
     * 최대 파일 크기 (KB, 기본: 2048). 사이트 설정 `member.avatar_max_size_kb` 를 넘긴다 — 서버가 같은 값으로 거절하므로
     * 화면이 먼저 막아 헛된 업로드를 줄인다. 숫자 문자열도 받는다(바인딩 결과)
     */
    maxSizeKb?: number | string;
    /**
     * @deprecated `maxSizeKb` 를 쓴다. 옛 레이아웃 호환용 MB 단위 상한 — `maxSizeKb` 가 없을 때만 쓴다
     */
    maxSize?: number;
    /**
     * 업로드 권한 여부 (기본: true). 본인 응답 `can_upload_avatar` 를 넘긴다 — false 면 올리기·바꾸기 단추를 숨기고
     * 지우기만 보인다(지우기는 권한 없이 된다)
     */
    canUpload?: boolean;
    /** 추가 CSS 클래스 */
    className?: string;
    /** 업로드 버튼 텍스트 */
    uploadButtonText?: string;
    /** 삭제 버튼 텍스트 */
    deleteButtonText?: string;
    /** 읽기 전용 모드 */
    readOnly?: boolean;
    /** 삭제 확인 다이얼로그 표시 여부 (기본: true) */
    confirmDelete?: boolean;
    /** 삭제 확인 메시지 */
    deleteConfirmMessage?: string;
    /** 업로드 확인 다이얼로그 표시 여부 (기본: true) */
    confirmUpload?: boolean;
    /** 업로드 확인 메시지 */
    uploadConfirmMessage?: string;
    /** 업로드 성공 시 실행할 액션 배열 (G7Core.dispatch) */
    uploadSuccessActions?: Array<Record<string, any>>;
    /** 업로드 실패 시 실행할 액션 배열 */
    uploadErrorActions?: Array<Record<string, any>>;
    /** 삭제 성공 시 실행할 액션 배열 */
    deleteSuccessActions?: Array<Record<string, any>>;
    /** 삭제 실패 시 실행할 액션 배열 */
    deleteErrorActions?: Array<Record<string, any>>;
    /**
     * DOM id 속성 (레이아웃 편집기 코어 일괄 ID)
     */
    id?: string;
    /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
    editorAttrs?: EditorAttrs;
}
/** 기본 용량 상한(KB) — 서버 기본값(`member.avatar_max_size_kb` 2048)과 같다 */
export declare const DEFAULT_AVATAR_MAX_SIZE_KB = 2048;
/**
 * KB 값을 사람이 읽는 단위로 바꿉니다. 1024KB 이상이면 MB(소수 첫째 자리까지, 끝 0 은 뗀다), 아니면 KB.
 *
 * @param kb KB 단위 용량
 * @returns 예: 512 → "512KB", 2048 → "2MB", 1536 → "1.5MB"
 */
export declare function formatAvatarSizeLimit(kb: number): string;
/**
 * 넘겨받은 상한 props 를 KB 숫자 하나로 정합니다.
 *
 * @param maxSizeKb KB 상한(숫자 또는 숫자 문자열)
 * @param legacyMaxSizeMb 옛 MB 상한
 * @returns 0 보다 큰 KB 상한. 쓸 수 있는 값이 없으면 기본 2048
 */
export declare function resolveAvatarMaxSizeKb(maxSizeKb?: number | string | null, legacyMaxSizeMb?: number | null): number;
export declare function AvatarUploader({ src, fallbackText, size, uploadEndpoint, deleteEndpoint, onUploadSuccess, onUploadError, onDeleteSuccess, onDeleteError, showDeleteButton, accept, maxSizeKb, maxSize, canUpload, className, uploadButtonText, deleteButtonText, readOnly, confirmDelete, deleteConfirmMessage, confirmUpload, uploadConfirmMessage, uploadSuccessActions, uploadErrorActions, deleteSuccessActions, deleteErrorActions, id, editorAttrs, }: AvatarUploaderProps): import("react/jsx-runtime").JSX.Element;
export default AvatarUploader;
