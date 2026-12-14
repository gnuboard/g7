// e2e:allow 편집기 봇 미리보기 경고 줄 — 실 화면은 Chrome MCP 매트릭스(공개 #168 C축), 응답 매핑·문구·갱신은 단위로 검증
/**
 * SeoBotPreviewPanel.warnings.test.tsx — 계산하지 못한 식 경고 줄 (공개 #168, 코어 7.2.3)
 *
 * 봇 미리보기 응답 `data.warnings` 가 있으면 미리보기 아래에 경고 목록을 그린다 — 머리 줄(개수)과 줄마다 자리 이름표
 * (앞 조각은 편집기 문구)·식(`<code>`). 없거나 빈 배열이면 그리지 않고, 요청이 실패하면 기존 빨간 문구만 남긴다.
 * 새로고침으로 경고가 사라진 응답을 받으면 목록을 지운다.
 *
 * @scenario-manifest tests/scenarios/seo-bot-preview-warnings.yaml
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, fireEvent, cleanup, waitFor } from '@testing-library/react';
import { SeoBotPreviewPanel, formatWarningSource } from '../../../components/page-settings/SeoBotPreviewPanel';

const LABELS: Record<string, string> = {
  'layout_editor.page_settings.seo.bot_preview_warning_source.structured_data': '구조화 데이터',
  'layout_editor.page_settings.seo.bot_preview_warning_source.vars': '변수',
};
const t = (k: string, params?: Record<string, string | number>) =>
  LABELS[k] ?? (params?.count !== undefined ? `${k}:${params.count}` : k);

const baseProps = {
  templateIdentifier: 'sirsoft-basic',
  layout: { meta: { seo: { enabled: true } }, components: [] },
  url: '/boards',
  locale: 'ko',
  t,
};

/** 응답을 차례로 돌려주는 fetch 모의 */
function sequenceFetch(...responses: Array<{ ok: boolean; status: number; body: unknown }>): typeof fetch {
  const queue = [...responses];
  return vi.fn(async () => {
    const next = queue.length > 1 ? queue.shift()! : queue[0];
    return { ok: next.ok, status: next.status, json: async () => next.body };
  }) as unknown as typeof fetch;
}

const okBody = (warnings?: unknown) => ({
  success: true,
  data: { identifier: 'sirsoft-basic', enabled: true, html: '<title>X</title>', ...(warnings !== undefined ? { warnings } : {}) },
});

const twoWarnings = [
  { source: 'structured_data.probe1', expression: "{{'a'.repeat(-1)}}", message: '계산하지 못함 1' },
  { source: 'vars.probe2', expression: "{{'b'.repeat(-2)}}", message: '계산하지 못함 2' },
];

afterEach(() => {
  cleanup();
});

describe('SeoBotPreviewPanel — 계산하지 못한 식 경고 줄', () => {
  // @scenario case=warnings_present
  // @effects preview_warning_list_renders_rows
  it('경고 2건 → 머리 줄 개수와 줄 2개, 자리 이름표 앞 조각은 편집기 문구, 식은 code', async () => {
    render(<SeoBotPreviewPanel {...baseProps} settingsSignature="s1" debounceMs={0} fetchImpl={sequenceFetch({ ok: true, status: 200, body: okBody(twoWarnings) })} />);

    await waitFor(() => expect(screen.getByTestId('g7le-seo-bot-preview-warnings')).toBeInTheDocument());
    expect(screen.getByTestId('g7le-seo-bot-preview-warnings-title').textContent).toContain('bot_preview_warnings_title:2');
    const first = screen.getByTestId('g7le-seo-bot-preview-warning-0');
    expect(first.textContent).toContain('구조화 데이터 probe1');
    expect(first.querySelector('code')?.textContent).toBe("{{'a'.repeat(-1)}}");
    expect(first.getAttribute('title')).toBe('계산하지 못함 1');
    expect(screen.getByTestId('g7le-seo-bot-preview-warning-1').textContent).toContain('변수 probe2');
    // 미리보기 본문은 그대로 나간다
    expect(screen.getByTestId('g7le-seo-bot-preview-code')).toBeInTheDocument();
  });

  // @scenario case=warnings_absent
  // @effects preview_warning_list_hidden_without_warnings
  it.each([['키 없음(옛 서버)', undefined], ['빈 배열', []]])('%s → 경고 목록을 그리지 않는다', async (_name, warnings) => {
    render(<SeoBotPreviewPanel {...baseProps} settingsSignature="s1" debounceMs={0} fetchImpl={sequenceFetch({ ok: true, status: 200, body: okBody(warnings) })} />);

    await waitFor(() => expect(screen.getByTestId('g7le-seo-bot-preview-code')).toBeInTheDocument());
    expect(screen.queryByTestId('g7le-seo-bot-preview-warnings')).not.toBeInTheDocument();
  });

  // @scenario case=request_failed
  // @effects preview_warning_list_hidden_on_request_failure
  it('요청 실패 → 기존 빨간 오류 문구만, 경고 목록 없음', async () => {
    const fetchImpl = sequenceFetch(
      { ok: true, status: 200, body: okBody(twoWarnings) },
      { ok: false, status: 500, body: { message: 'Server Error' } },
    );
    render(<SeoBotPreviewPanel {...baseProps} settingsSignature="s1" debounceMs={0} fetchImpl={fetchImpl} />);
    await waitFor(() => expect(screen.getByTestId('g7le-seo-bot-preview-warnings')).toBeInTheDocument());

    fireEvent.click(screen.getByTestId('g7le-seo-bot-preview-refresh'));

    await waitFor(() => expect(screen.getByTestId('g7le-seo-bot-preview-error').textContent).toBe('Server Error'));
    expect(screen.queryByTestId('g7le-seo-bot-preview-warnings')).not.toBeInTheDocument();
  });

  // @scenario case=warnings_cleared
  // @effects preview_warning_list_follows_latest_response
  it('새로고침으로 경고가 사라진 응답을 받으면 목록을 지운다', async () => {
    const fetchImpl = sequenceFetch(
      { ok: true, status: 200, body: okBody(twoWarnings) },
      { ok: true, status: 200, body: okBody([]) },
    );
    render(<SeoBotPreviewPanel {...baseProps} settingsSignature="s1" debounceMs={0} fetchImpl={fetchImpl} />);
    await waitFor(() => expect(screen.getByTestId('g7le-seo-bot-preview-warnings')).toBeInTheDocument());

    fireEvent.click(screen.getByTestId('g7le-seo-bot-preview-refresh'));

    await waitFor(() => expect(screen.queryByTestId('g7le-seo-bot-preview-warnings')).not.toBeInTheDocument());
  });

  // @scenario case=warnings_present
  // @effects preview_warning_list_renders_rows
  it('source 가 없는 줄은 식만 그리고, 모르는 앞 조각은 원문 그대로 둔다', async () => {
    render(<SeoBotPreviewPanel {...baseProps} settingsSignature="s1" debounceMs={0} fetchImpl={sequenceFetch({ ok: true, status: 200, body: okBody([{ source: null, expression: '{{x()}}', message: 'm' }]) })} />);

    await waitFor(() => expect(screen.getByTestId('g7le-seo-bot-preview-warning-0')).toBeInTheDocument());
    expect(screen.getByTestId('g7le-seo-bot-preview-warning-0').textContent).toBe('{{x()}}');
    expect(formatWarningSource('computed.total', t)).toBe('computed.total');
    expect(formatWarningSource('structured_data', t)).toBe('구조화 데이터');
  });
});
