// e2e:allow 단위 회귀 시험 파일 — 느린 로더 타이밍은 가짜 타이머로만 결정적으로 재현된다. 라이브는 레이아웃 편집 화면 진입 실측.
import { act, render, cleanup } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { CodeEditor } from '../CodeEditor';

/**
 * 편집기 로더 스크립트가 **느리게 와도** 실패 폴백으로 떨어지지 않아야 한다.
 *
 * 동봉본 Monaco 의 `loader.js` 는 정적 게시본이 없는 서버에서 PHP 자산 경로를 거쳐 온다.
 * 실측 2026-12-08: 한가할 때도 1.0~1.5초, 관리자 화면이 다른 요청을 함께 보내는 동안에는 3초를 넘겨
 * 「코드 편집기 불러오기에 실패했습니다」 알림과 평문 textarea 로 떨어졌다([다시 시도] 로 회복).
 * 스크립트의 load·error 이벤트가 붙어 있으므로, 이벤트가 오기 전에 짧은 제한 시간으로 끊을 이유가 없다.
 * 실제 실패(error 이벤트)는 지금처럼 바로 폴백으로 넘어가야 한다.
 */

vi.mock('@monaco-editor/react', () => ({
  default: () => <div data-testid="monaco-stub" />,
  loader: { init: () => Promise.resolve({}), config: vi.fn() },
}));

const originalUserAgent = navigator.userAgent;

describe('CodeEditor — 느린 로더 스크립트', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    Object.defineProperty(window.navigator, 'userAgent', {
      value: 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0',
      configurable: true,
    });
    (window as any).G7Core = {
      asset: { templateDir: (_id: string, path: string) => `/api/templates/assets/sirsoft-admin_basic/${path}` },
    };
    delete (window as any).__g7MonacoPriming;
    delete (window as any).monaco;
    delete (window as any).require;
  });

  afterEach(() => {
    cleanup();
    vi.useRealTimers();
    Object.defineProperty(window.navigator, 'userAgent', { value: originalUserAgent, configurable: true });
    document.querySelectorAll('script[data-g7-monaco-loader]').forEach((s) => s.remove());
    delete (window as any).G7Core;
    delete (window as any).__g7MonacoPriming;
  });

  // @scenario loader_outcome=slow_success_pending
  /** @effects code_editor_waits_for_slow_loader_script */
  it('로더 스크립트가 3초를 넘겨 와도 폴백으로 떨어지지 않는다', async () => {
    const { queryByTestId } = render(<CodeEditor value="<layout/>" />);

    expect(document.querySelector('script[data-g7-monaco-loader]')).not.toBeNull();

    await act(async () => {
      vi.advanceTimersByTime(8_000);
    });

    expect(queryByTestId('code-editor-fallback')).toBeNull();
  });

  // @scenario loader_outcome=error
  /** @effects code_editor_falls_back_on_loader_error */
  it('로더 스크립트가 실패(error)하면 바로 폴백으로 넘어간다', async () => {
    const { queryByTestId } = render(<CodeEditor value="<layout/>" />);
    const script = document.querySelector('script[data-g7-monaco-loader]');

    expect(script).not.toBeNull();

    await act(async () => {
      script!.dispatchEvent(new Event('error'));
      await Promise.resolve();
    });

    expect(queryByTestId('code-editor-fallback')).not.toBeNull();
  });
});
