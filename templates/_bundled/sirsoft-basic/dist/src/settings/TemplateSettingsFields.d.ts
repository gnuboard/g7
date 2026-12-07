import { default as React } from 'react';
import { TemplateMenuAutoItem, TemplateMenuRoleOption } from './TemplateMenuField';
import { EditorAttrs } from '../types';
/** 페이지 고르기 후보 — 페이지 모듈 관리자 목록의 행 */
export interface TemplateSettingPageOption {
    slug: string;
    /** 현재 언어 제목 (문자열) — 언어별 객체가 오면 약어로 대신한다 */
    title?: string | Record<string, string> | null;
    /** 발행 여부 — false 면 사이트에서 그 링크가 보이지 않는다는 안내를 붙인다 */
    published?: boolean;
}
/** 선택지 서술 */
export interface TemplateSettingOption {
    value: string;
    label: string;
}
/** 칸 서술 — 조회 응답 `sections[].fields[]` */
export interface TemplateSettingField {
    key: string;
    type: string;
    label: string;
    hint?: string | null;
    placeholder?: string | null;
    required?: boolean;
    sensitive?: boolean;
    min?: number;
    max?: number;
    step?: number;
    max_length?: number;
    max_items?: number;
    options?: TemplateSettingOption[];
    collection?: string;
    max_files?: number;
    max_size_kb?: number | null;
    accept?: string;
    visible_if?: {
        field: string;
        equals?: unknown;
        in?: unknown[];
    };
    item_fields?: TemplateSettingField[];
    /** 메뉴 칸 — 허용 깊이 */
    max_depth?: number;
    /** 메뉴 칸 — 템플릿이 그리는 자동 항목 */
    auto_items?: TemplateMenuAutoItem[];
}
/** 섹션 서술 */
export interface TemplateSettingSection {
    key: string;
    label: string;
    hint?: string | null;
    fields: TemplateSettingField[];
}
export type TemplateSettingsValue = Record<string, Record<string, any>>;
export interface TemplateSettingsFieldsProps {
    /** 섹션·칸 서술 (조회 응답 `data.sections`) */
    sections?: TemplateSettingSection[];
    /** 현재 값 (섹션 중첩) */
    value?: TemplateSettingsValue | null;
    /** 서버 검증 오류 (`{경로: [문구]}`) */
    errors?: Record<string, string[] | string> | null;
    /** 읽기 전용 */
    disabled?: boolean;
    /** 첨부 칸 업로드 신호 이름 */
    uploadTriggerEvent?: string;
    /** 값이 바뀌면 폼 전체 */
    onChange?: (next: TemplateSettingsValue) => void;
    /** 파일만 고르고 아직 올리지 않은 상태 등 — 저장 버튼을 풀어 주는 표시용 */
    onDirty?: () => void;
    /** 업로드 실패 문구 */
    onUploadError?: (message: string) => void;
    /** 메뉴 칸의 「특정 역할만」 선택지 (`/api/admin/roles/active`) */
    roleOptions?: TemplateMenuRoleOption[];
    /** 「문서」 섹션 주소 칸의 페이지 고르기 후보 — 비면 주소 입력칸으로 그린다 */
    pageOptions?: TemplateSettingPageOption[];
    /** DOM id (레이아웃 편집기 코어 일괄 ID) */
    id?: string;
    /** 레이아웃 편집기 주입 속성 */
    editorAttrs?: EditorAttrs;
}
/**
 * 템플릿 설정 칸 묶음
 */
export declare const TemplateSettingsFields: React.FC<TemplateSettingsFieldsProps>;
export default TemplateSettingsFields;
