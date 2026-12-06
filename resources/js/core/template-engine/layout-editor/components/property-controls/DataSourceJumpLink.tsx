// e2e:allow 레이아웃 편집기 속성 패널 UI — 캔버스 dnd/합성 이벤트 비의존이나, 편집기 UI 일관 정책으로 Chrome MCP 매트릭스 + 단위 테스트로 검증 (DataBindingSection.tsx L1 과 동일 정책)
/**
 * DataSourceJumpLink.tsx — 속성 패널 「데이터 연결」의 데이터소스 진입 행
 *
 * 그 노드가 실제로 바인딩한 데이터소스 id 를 보여 주고, 「설정 열기」로 페이지 설정 >
 * 데이터소스 탭의 그 소스를 펼친 상태로 이동한다. 종전에는 속성 패널에서 데이터소스로 가는
 * 길이 없어, 게시판·개수 같은 조회 조건을 어디서 고치는지 알 수 없었다.
 *
 * **모든 컴포넌트 공통**이다 — 특정 위젯의 장치가 아니라 `dataProps` 를 가진 노드 전부에 붙는다.
 *
 * 세 가지 상태:
 *  - 연결됨(자체 소스): id + 「설정 열기」 활성.
 *  - 연결됨(상속 소스): id + 「상위 레이아웃의 데이터소스」 + 「설정 열기」 **비활성**. 부모
 *    레이아웃의 소스는 이 레이아웃에서 고칠 수 없다. 비활성은 속성(`disabled`·`aria-disabled`)
 *    만이 아니라 흐림(opacity)·커서(not-allowed)·색까지 활성 형제와 구분한다.
 *  - 미연결(바인딩 없음 또는 가리키는 id 가 레이아웃에 없음): 안내 문구 + 「데이터소스 만들기」.
 *
 * 소스 id 판정은 기존 바인딩 파서(`parseBindingExpression`)의 `source === 'data_source'` 를
 * 재사용한다 — `_global`·`query` 처럼 다른 소스를 가리키는 prop 에는 이 행이 생기지 않는다.
 *
 * 편집기 코어 컴포넌트 — `g7le-*` + 인라인 스타일만(라이브러리 중립).
 *
 * @since engine-v1.100.0
 */

import React, { useMemo } from 'react';
import type { DataPropSpec } from '../../spec/specTypes';
import type { EditorNode } from '../../utils/layoutTreeUtils';
import { parseBindingExpression } from '../../spec/bindingCandidates';
import { splitDataSources } from '../../spec/paletteDefaultDataSources';

export interface DataSourceJumpLinkProps {
  /** 편집 대상 노드 */
  node: EditorNode;
  /** capability.dataProps 선언 — 이 prop 들의 바인딩에서 소스 id 를 뽑는다 */
  dataProps: DataPropSpec[];
  /** 현재 레이아웃 문서 raw (병합 + `__editor.original` 포함) */
  raw: Record<string, unknown> | null | undefined;
  /** 다국어 해석(편집기 chrome 사전) */
  t: (key: string, params?: Record<string, string | number>) => string;
  /**
   * 데이터소스 설정 열기 — 그 소스를 펼친 상태로 이동한다.
   * 미지정이면 행은 보이되 버튼이 비활성이다(호스트가 아직 결선하지 않은 경우).
   */
  onOpenDataSource?: (sourceId: string | null) => void;
}

/** 한 노드가 가리키는 데이터소스 — id 와 그 출처 */
interface ResolvedBinding {
  /** 데이터소스 id */
  sourceId: string;
  /** 그 소스를 가리키는 prop 키 목록(여러 prop 이 같은 소스를 가리킬 수 있다) */
  propKeys: string[];
  /** 레이아웃에 그 id 의 소스가 있는지 */
  exists: boolean;
  /** 부모 레이아웃에서 물려받은 소스인지 */
  inherited: boolean;
}

/**
 * 노드의 dataProps 바인딩에서 가리키는 데이터소스를 해석합니다.
 *
 * `_global`·`query` 같은 상태 스코프는 데이터소스가 아니므로 제외한다. 같은 소스를 여러 prop 이
 * 가리키면 한 행으로 묶는다.
 *
 * @param node 편집 대상 노드
 * @param dataProps capability.dataProps 선언
 * @param raw 레이아웃 문서 raw
 * @return 해석된 데이터소스 목록 (선언 순서)
 */
export function resolveBoundDataSources(
  node: EditorNode,
  dataProps: DataPropSpec[],
  raw: Record<string, unknown> | null | undefined
): ResolvedBinding[] {
  const props = (node?.props ?? {}) as Record<string, unknown>;
  const { own, inherited } = splitDataSources(raw);
  const ownIds = new Set(own.map((d) => (typeof d.id === 'string' ? d.id : '')).filter(Boolean));
  const inheritedIds = new Set(
    inherited.map((d) => (typeof d.id === 'string' ? d.id : '')).filter(Boolean)
  );

  const byId = new Map<string, ResolvedBinding>();

  for (const spec of dataProps) {
    const parsed = parseBindingExpression(props[spec.propKey]);
    if (!parsed || parsed.source !== 'data_source') continue;

    const sourceId = parsed.sourceId;
    const existing = byId.get(sourceId);

    if (existing) {
      existing.propKeys.push(spec.propKey);
      continue;
    }

    byId.set(sourceId, {
      sourceId,
      propKeys: [spec.propKey],
      exists: ownIds.has(sourceId) || inheritedIds.has(sourceId),
      inherited: inheritedIds.has(sourceId) && !ownIds.has(sourceId),
    });
  }

  return [...byId.values()];
}

/**
 * `$t:` 키 또는 평문 라벨을 해석합니다. 미해석(키 원문 반환) 시 fallback 으로.
 *
 * 확장이 올린 `dataProps[].label` 은 그 확장 사전의 키라, 편집기 chrome 사전으로 풀리지 않을
 * 수 있다 — 그때는 prop 키를 그대로 보인다. 편집기 안 다른 라벨 자리와 같은 폴백 규약이다.
 *
 * @param t 다국어 해석
 * @param key `$t:` 키 또는 평문
 * @param fallback 미해석 시 쓸 값
 * @return 표시 라벨
 */
function resolvePropLabel(
  t: DataSourceJumpLinkProps['t'],
  key: string | undefined,
  fallback: string
): string {
  if (!key) return fallback;
  const resolved = t(key);
  if (!resolved || resolved === key || resolved.startsWith('$t:')) return fallback;
  return resolved;
}

/**
 * 속성 패널의 데이터소스 진입 행.
 *
 * @param props 컴포넌트 속성
 * @return 렌더 결과 (dataProps 가 없으면 null)
 */
export function DataSourceJumpLink({
  node,
  dataProps,
  raw,
  t,
  onOpenDataSource,
}: DataSourceJumpLinkProps): React.ReactElement | null {
  const bound = useMemo(
    () => resolveBoundDataSources(node, dataProps, raw),
    [node, dataProps, raw]
  );

  // 어느 항목의 연결인지 — 데이터 prop 이 둘 이상인 컴포넌트(최신글의 목록·게시판 묶음)에서
  // id 만 보이면 무엇을 고치러 가는지 알 수 없다.
  const propLabels = useMemo(
    () =>
      new Map(
        (Array.isArray(dataProps) ? dataProps : []).map((spec) => [
          spec.propKey,
          resolvePropLabel(t, spec.label, spec.propKey),
        ])
      ),
    [dataProps, t]
  );

  if (!Array.isArray(dataProps) || dataProps.length === 0) return null;

  // 바인딩이 없거나, 가리키는 id 가 레이아웃에 없으면 미연결로 안내한다 —
  // 데이터소스를 지운 뒤 props 만 남은 상태도 같은 자리로 모인다.
  const connected = bound.filter((b) => b.exists);

  if (connected.length === 0) {
    return (
      <div data-testid="g7le-ds-jump" style={wrapStyle}>
        <span data-testid="g7le-ds-jump-empty" style={emptyText}>
          {t('layout_editor.binding.data_source_missing')}
        </span>
        <button
          type="button"
          data-testid="g7le-ds-jump-create"
          style={linkBtn}
          disabled={!onOpenDataSource}
          aria-disabled={!onOpenDataSource}
          onClick={() => onOpenDataSource?.(null)}
        >
          {t('layout_editor.binding.data_source_create')}
        </button>
      </div>
    );
  }

  return (
    <div data-testid="g7le-ds-jump" style={wrapStyle}>
      {connected.map((b) => {
        const disabled = b.inherited || !onOpenDataSource;

        return (
          <div key={b.sourceId} style={rowStyle} data-testid={`g7le-ds-jump-row-${b.sourceId}`}>
            <span data-testid={`g7le-ds-jump-prop-${b.sourceId}`} style={propLabelText}>
              {b.propKeys.map((key) => propLabels.get(key) ?? key).join(' · ')}
            </span>
            <code style={idCode}>{b.sourceId}</code>
            {b.inherited && (
              <span data-testid="g7le-ds-jump-inherited" style={inheritedText}>
                {t('layout_editor.binding.data_source_inherited')}
              </span>
            )}
            <button
              type="button"
              data-testid={`g7le-ds-jump-open-${b.sourceId}`}
              style={disabled ? { ...linkBtn, ...linkBtnDisabled } : linkBtn}
              disabled={disabled}
              aria-disabled={disabled}
              title={b.inherited ? t('layout_editor.binding.data_source_inherited') : undefined}
              onClick={() => {
                if (disabled) return;
                onOpenDataSource?.(b.sourceId);
              }}
            >
              {t('layout_editor.binding.data_source_open')}
            </button>
          </div>
        );
      })}
    </div>
  );
}

const wrapStyle: React.CSSProperties = {
  display: 'flex',
  flexDirection: 'column',
  gap: 4,
  marginBottom: 6,
};
const rowStyle: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 6 };
const idCode: React.CSSProperties = {
  fontSize: 11,
  fontFamily: 'monospace',
  background: '#f1f5f9',
  padding: '2px 6px',
  borderRadius: 4,
  color: '#0f172a',
  wordBreak: 'break-all',
};
const emptyText: React.CSSProperties = { fontSize: 11, color: '#94a3b8' };
const inheritedText: React.CSSProperties = { fontSize: 10, color: '#64748b' };
/** 항목 이름 칸 — 행에서 먼저 읽히되 id·단추보다 눌리지 않게 줄이지 않는다. */
const propLabelText: React.CSSProperties = { fontSize: 11, color: '#475569', flexShrink: 0 };
const linkBtn: React.CSSProperties = {
  fontSize: 11,
  border: '1px solid #cbd5e1',
  borderRadius: 4,
  background: '#fff',
  color: '#334155',
  padding: '2px 8px',
  cursor: 'pointer',
};
// 비활성은 속성만이 아니라 흐림·커서·색까지 활성 형제와 구분한다.
const linkBtnDisabled: React.CSSProperties = {
  opacity: 0.5,
  cursor: 'not-allowed',
  color: '#94a3b8',
};
