import { default as React } from 'react';
export interface SelectOption {
    value: string | number;
    label: string;
    /** 드롭다운 목록에서 라벨 아래 작은 글자로 보이는 설명 (트리거 버튼에는 보이지 않는다) */
    description?: string;
    /** 라벨 앞에 그릴 장식 그림의 클래스(국기 등) — 목록과 고른 값 양쪽에 보인다. 이모지 국기는 Windows 에서 글자로 보여 쓰지 않는다 */
    iconClass?: string;
    disabled?: boolean;
}
export interface SelectProps extends Omit<React.SelectHTMLAttributes<HTMLSelectElement>, 'onChange'> {
    label?: string;
    error?: string;
    options?: SelectOption[] | string[];
    onChange?: (e: React.ChangeEvent<HTMLSelectElement> | {
        target: {
            value: string | number;
        };
    }) => void;
    /** 드롭다운 내 검색 input 활성화 (engine-v1.40.0+) */
    searchable?: boolean;
    /** 검색 input placeholder */
    searchPlaceholder?: string;
    /** 값이 비었을 때 버튼에 흐리게 보이는 안내 글자 — 버튼의 읽기 이름도 된다 */
    placeholder?: string;
    /**
     * 레이아웃 편집기 주입 속성 (편집 모드 전용). Select 는 커스텀 드롭다운 루트에
     * 개별 data-editor-* 키를 spread 해야 선택/편집이 닿는다(커스텀 루트
     * passthrough). basic 컴포넌트라 `{...props}` 로 DOM 표준 속성(id 등)도 함께 흐른다.
     */
    editorAttrs?: Record<string, unknown>;
}
/**
 * 커스텀 Select 컴포넌트
 *
 * options prop을 사용하여 드롭다운 메뉴를 생성합니다.
 * 둥근 모서리, 그림자, 체크마크가 있는 커스텀 스타일을 지원합니다.
 */
export declare const Select: React.FC<SelectProps>;
