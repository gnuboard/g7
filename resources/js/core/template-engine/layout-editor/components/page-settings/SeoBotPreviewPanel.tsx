/**
 * SeoBotPreviewPanel.tsx — 봇 HTML 실시간 미리보기 패널
 *
 * [검색엔진] 탭 맨 하단 접이식 섹션(**기본 펼침**). 검색 봇이 보는 완성 HTML 을
 * 코드/렌더 토글로 표시한다. ①~④ 설정을 바꾸면 **디바운스 후 미리보기 재호출**(실시간 갱신).
 * dirty(저장 전) 설정 + 샘플 데이터 기준이며 SEO 캐시를 우회한다(엔드포인트).
 *
 *  - POST `/api/admin/templates/{id}/editor/seo-bot-preview` (Bearer)
 *    body { layout, url, locale, seed_context, route_params, layout_name? } → { data:{ identifier, enabled, html, warnings } }
 *  - `warnings` 는 계산하지 못한 식 목록 `[{source, expression, message}]`(코어 7.2.3). 있으면 미리보기 아래 경고 줄로 그린다 —
 *    미리보기는 그대로 나가고 그 값만 봇 화면에서 비어 나간다는 안내다. 요청이 실패하면 그리지 않는다.
 *  - `layout_name` 은 편집 중인 라우트의 레이아웃 전체 이름(`{확장식별자}.{레이아웃}`). 서버가 이 이름으로
 *    모듈·플러그인 식별자를 채워 운영 봇 응답과 같은 기준으로 렌더한다(engine-v1.84.0, 공개#154).
 *  - enabled=false 또는 toggle off → html=null → "이 화면은 검색엔진에 노출 안 됨" 안내.
 *  - `settingsSignature` 가 바뀌면 디바운스(기본 400ms) 후 재호출(과다 호출 방지). 수동 새로고침 즉시.
 *
 * 편집기 코어 컴포넌트 — `g7le-*` + 인라인 스타일만(라이브러리 중립).
 *
 * @since engine-v1.50.0
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { withBasePrefix } from '../../../../support/assetUrl';
import { buildAuthHeaders } from '../../utils/authToken';

/**
 * 계산하지 못한 식 경고 한 줄(서버 data.warnings[]) — 미리보기는 그대로 나가고 그 값만 비었다(코어 7.2.3).
 *
 * `source` 는 자리 이름표(`structured_data.name`·`vars.site_name`·`og.title` …), 없으면 null.
 *
 * @since engine-v1.100.2
 */
export interface SeoBotPreviewWarning {
  source: string | null;
  expression: string;
  message: string;
}

/** 봇 미리보기 응답(서버 data) */
export interface SeoBotPreviewResponse {
  identifier?: string;
  enabled: boolean;
  html: string | null;
  /** 계산하지 못한 식 — 옛 서버는 이 키를 보내지 않는다(없으면 경고 없음) */
  warnings?: SeoBotPreviewWarning[];
}

/** 이름표 앞 조각 중 편집기 문구로 바꿔 보여 주는 것 — 그 밖은 원문 그대로 */
const WARNING_SOURCE_LABELS = ['title', 'description', 'keywords', 'og', 'twitter', 'structured_data', 'vars'] as const;

/**
 * 경고 줄의 자리 이름표를 사람이 읽는 꼴로 바꾼다 — 앞 조각(`structured_data`)은 편집기 문구, 뒤 조각(키 이름)은 그대로.
 *
 * @param source 자리 이름표 (예: `structured_data.offers.price`)
 * @param t 다국어 해석 함수
 * @return 표시 글자 (예: `구조화 데이터 offers.price`)
 * @since engine-v1.100.2
 */
export function formatWarningSource(source: string, t: (key: string) => string): string {
  const dot = source.indexOf('.');
  const head = dot === -1 ? source : source.slice(0, dot);
  const rest = dot === -1 ? '' : source.slice(dot + 1);
  if (!(WARNING_SOURCE_LABELS as readonly string[]).includes(head)) return source;
  const label = t(`layout_editor.page_settings.seo.bot_preview_warning_source.${head}`);

  return rest ? `${label} ${rest}` : label;
}

export interface SeoBotPreviewPanelProps {
  /** 편집 대상 템플릿 식별자 */
  templateIdentifier: string;
  /** 현재 편집 중 레이아웃(저장 전 dirty 포함) — body.layout */
  layout: Record<string, unknown>;
  /** 미리보기 URL(샘플 라우트) */
  url: string;
  /** 로케일 */
  locale: string;
  /** 편집기 샘플 데이터 컨텍스트(seedContext — 실 API fetch 없이) */
  seedContext?: Record<string, unknown>;
  /** 샘플 route params */
  routeParams?: Record<string, unknown>;
  /** 편집 중인 라우트의 레이아웃 전체 이름 — 있으면 body.layout_name(서버가 소속 확장 해석) */
  layoutName?: string | null;
  /**
   * 설정 시그니처 — ①~④ 입력(enabled/page_type/extensions/og/structured/vars/toggle)을
   * 직렬화한 문자열. 바뀌면 디바운스 후 재호출(과다 호출 방지).
   */
  settingsSignature: string;
  /** 다국어 해석 t */
  t: (key: string, params?: Record<string, string | number>) => string;
  /** 디바운스 ms(기본 400). 테스트에서 0 주입 가능 */
  debounceMs?: number;
  /**
   * fetch 주입(테스트). 미전달 시 전역 fetch. 가드 엔드포인트라 Bearer 헤더는 내부에서 첨부.
   */
  fetchImpl?: typeof fetch;
  /** data-testid 접두 */
  testidPrefix?: string;
}

/**
 * 봇 HTML 실시간 미리보기 패널.
 *
 * @param props SeoBotPreviewPanelProps
 * @return 봇 미리보기 엘리먼트
 */
export function SeoBotPreviewPanel({
  templateIdentifier,
  layout,
  url,
  locale,
  seedContext,
  routeParams,
  layoutName,
  settingsSignature,
  t,
  debounceMs = 400,
  fetchImpl,
  testidPrefix = 'g7le-seo-bot-preview',
}: SeoBotPreviewPanelProps): React.ReactElement {
  // 기본 펼침.
  const [expanded, setExpanded] = useState(true);
  const [result, setResult] = useState<SeoBotPreviewResponse | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  // 항상 최신 입력을 디바운스 콜백이 읽도록 ref 로 보관(stale closure 회피).
  const inputRef = useRef({ templateIdentifier, layout, url, locale, seedContext, routeParams, layoutName });
  inputRef.current = { templateIdentifier, layout, url, locale, seedContext, routeParams, layoutName };

  const runFetch = useCallback(async (): Promise<void> => {
    const f = fetchImpl ?? (typeof fetch !== 'undefined' ? fetch : undefined);
    if (!f) return;
    const { templateIdentifier: id, layout: lo, url: u, locale: lc, seedContext: sc, routeParams: rp, layoutName: ln } = inputRef.current;
    setLoading(true);
    setError(null);
    try {
      // 하위 폴더 마운트에서도 사이트 안으로 가야 한다 — 형제(`SeoForm`)와 같은 규칙이고
      // 접두사 부착은 **호출 자리에서** 한다. 중간 변수에 담으면 소스 계약 검사가 그 값이
      // 접두사를 거쳤는지 볼 수 없다. 거치지 않으면 이 POST 가 사이트 밖
      // (`https://host/api/…`)으로 나가고, 실패는 아래 `catch` 가 삼켜 봇 미리보기 패널만
      // 조용히 비어 있게 된다.
      const res = await f(
        withBasePrefix(`/api/admin/templates/${encodeURIComponent(id)}/editor/seo-bot-preview`),
        {
          method: 'POST',
          credentials: 'same-origin',
          headers: buildAuthHeaders({ 'Content-Type': 'application/json' }),
          // 레이아웃 이름이 없으면(베이스·모달 편집 등) 키를 생략한다 — 서버는 종전처럼 식별자 없이 렌더.
          body: JSON.stringify({
            layout: lo,
            url: u,
            locale: lc,
            seed_context: sc ?? {},
            route_params: rp ?? {},
            ...(ln ? { layout_name: ln } : {}),
          }),
        }
      );
      const body = await res.json().catch(() => null);
      if (!res.ok) {
        setError((body as { message?: string })?.message ?? `HTTP ${res.status}`);
        return;
      }
      const data = (body as { data?: SeoBotPreviewResponse })?.data ?? null;
      setResult(data);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setLoading(false);
    }
  }, [fetchImpl]);

  // settingsSignature 변경 → 디바운스 재호출. 펼침 상태에서만(접힘 시 호출 안 함).
  useEffect(() => {
    if (!expanded) return;
    if (timerRef.current) clearTimeout(timerRef.current);
    timerRef.current = setTimeout(() => {
      void runFetch();
    }, debounceMs);
    return () => {
      if (timerRef.current) clearTimeout(timerRef.current);
    };
  }, [settingsSignature, expanded, debounceMs, runFetch]);

  const refresh = useCallback((): void => {
    if (timerRef.current) clearTimeout(timerRef.current);
    void runFetch();
  }, [runFetch]);

  const html = result?.html ?? null;
  const enabled = result?.enabled ?? true;
  // 요청이 실패하면 경고 목록은 그리지 않는다 — 앞 응답의 경고가 실패 문구와 함께 남지 않게(기존 빨간 문구만)
  const warnings = !error && Array.isArray(result?.warnings) ? (result?.warnings as SeoBotPreviewWarning[]) : [];

  return (
    <div data-testid={testidPrefix} style={wrap}>
      <div style={header}>
        <button
          type="button"
          data-testid={`${testidPrefix}-toggle`}
          onClick={() => setExpanded((v) => !v)}
          aria-expanded={expanded}
          style={titleBtn}
        >
          {expanded ? '▾' : '▸'} {t('layout_editor.page_settings.seo.bot_preview_title')}
        </button>
        {expanded ? (
          <button type="button" data-testid={`${testidPrefix}-refresh`} onClick={refresh} disabled={loading} style={refreshBtn}>
            ⟳ {t('layout_editor.page_settings.seo.bot_preview_refresh')}
          </button>
        ) : null}
      </div>

      {expanded && (
        <div style={{ marginTop: 8 }}>
          {/* 노출 안 됨 — render null 과 일치 */}
          {result && !enabled ? (
            <p data-testid={`${testidPrefix}-disabled`} style={disabledNote}>
              ⓘ {t('layout_editor.page_settings.seo.bot_preview_disabled')}
            </p>
          ) : (
            // HTML 코드 미리보기만 — 렌더(iframe) 토글은 제거(HTML 미리보기가 요구의 전부).
            <div data-testid={`${testidPrefix}-body`} style={bodyBox}>
              {loading && !html ? (
                <p style={mutedNote}>{t('layout_editor.translation.loading')}</p>
              ) : error ? (
                <p data-testid={`${testidPrefix}-error`} style={{ ...mutedNote, color: '#dc2626' }}>{error}</p>
              ) : html == null ? (
                <p style={mutedNote}>{t('layout_editor.page_settings.seo.bot_preview_empty')}</p>
              ) : (
                <pre data-testid={`${testidPrefix}-code`} style={codePre}>{html}</pre>
              )}
            </div>
          )}

          {/* 계산하지 못한 식 — 미리보기 아래 경고 줄(코어 7.2.3). 자리 이름표 앞 조각은 편집기 문구, 식은 <code> */}
          {warnings.length > 0 ? (
            <div data-testid={`${testidPrefix}-warnings`} role="status" style={warnBox}>
              <p data-testid={`${testidPrefix}-warnings-title`} style={warnTitle}>
                ⚠ {t('layout_editor.page_settings.seo.bot_preview_warnings_title', { count: warnings.length })}
              </p>
              <ul style={warnList}>
                {warnings.map((w, i) => (
                  <li key={`${w.source ?? ''}|${w.expression}|${i}`} data-testid={`${testidPrefix}-warning-${i}`} title={w.message} style={warnItem}>
                    {w.source ? <span style={warnSource}>{formatWarningSource(w.source, t)}</span> : null}
                    <code style={warnCode}>{w.expression}</code>
                  </li>
                ))}
              </ul>
            </div>
          ) : null}

          <p data-testid={`${testidPrefix}-sample-note`} style={sampleNote}>
            ⓘ {t('layout_editor.page_settings.seo.bot_preview_sample_note')}
          </p>
        </div>
      )}
    </div>
  );
}

const wrap: React.CSSProperties = { borderTop: '1px solid #e2e8f0', paddingTop: 10, marginTop: 12 };
const header: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 8 };
const titleBtn: React.CSSProperties = { background: 'none', border: 'none', cursor: 'pointer', fontSize: 13, fontWeight: 600, color: '#0f172a', padding: 0 };
const refreshBtn: React.CSSProperties = { marginLeft: 'auto', padding: '4px 10px', fontSize: 12, border: '1px solid #cbd5e1', borderRadius: 6, background: '#fff', color: '#475569', cursor: 'pointer' };
const disabledNote: React.CSSProperties = { margin: 0, fontSize: 12, color: '#64748b', background: '#f8fafc', border: '1px solid #e2e8f0', borderRadius: 6, padding: '8px 10px' };
const bodyBox: React.CSSProperties = { border: '1px solid #e2e8f0', borderRadius: 8, background: '#0b1020', padding: 0, minHeight: 80, overflow: 'hidden' };
// 코드 미리보기 — 산출물 그대로 표시. 긴 줄은 단어 경계에서 줄바꿈(break-word)하되 글자(멀티바이트)
// 중간은 자르지 않는다. break-all 은 한글 글자 중간을 갈라(티셔츠→티/츠) 깨뜨리므로 쓰지 않는다.
const codePre: React.CSSProperties = { margin: 0, padding: 12, fontSize: 11, lineHeight: 1.5, color: '#d1fae5', fontFamily: 'monospace', whiteSpace: 'pre-wrap', wordBreak: 'break-word', maxHeight: 360, overflow: 'auto' };
const mutedNote: React.CSSProperties = { margin: 0, padding: 12, fontSize: 12, color: '#94a3b8' };
const sampleNote: React.CSSProperties = { margin: '8px 0 0', fontSize: 11, color: '#94a3b8' };
// 경고 톤 — 편집기의 amber 계열(AccessErrorPanel·ComponentPalette 와 같은 값). 오류 문구(빨강)와 구분한다.
// 줄이 많으면 상자 안에서 스크롤하고, 긴 식은 줄을 바꾼다(가로 넘침 0).
const warnBox: React.CSSProperties = { marginTop: 8, border: '1px solid #fde68a', borderRadius: 8, background: '#fffbeb', padding: '8px 10px', maxHeight: 220, overflowY: 'auto', overflowX: 'hidden' };
const warnTitle: React.CSSProperties = { margin: 0, fontSize: 12, fontWeight: 600, color: '#92400e' };
const warnList: React.CSSProperties = { margin: '6px 0 0', padding: 0, listStyle: 'none', display: 'flex', flexDirection: 'column', gap: 4 };
const warnItem: React.CSSProperties = { display: 'flex', flexWrap: 'wrap', alignItems: 'baseline', gap: 6, fontSize: 12, color: '#78350f', minWidth: 0 };
const warnSource: React.CSSProperties = { fontWeight: 600, whiteSpace: 'nowrap' };
const warnCode: React.CSSProperties = { fontFamily: 'monospace', fontSize: 11, background: '#fef3c7', borderRadius: 4, padding: '1px 4px', whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', wordBreak: 'break-word', minWidth: 0, maxWidth: '100%' };
