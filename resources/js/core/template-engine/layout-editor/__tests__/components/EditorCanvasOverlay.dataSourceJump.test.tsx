/**
 * EditorCanvasOverlay.dataSourceJump.test.tsx — 「설정 열기」는 창을 쌓지 않고 옮긴다
 *
 * 속성 패널의 데이터소스 진입은 속성 모달 안의 버튼이고, 목적지(페이지 설정 모달)는 셸이
 * 소유한다. 속성 모달을 열어 둔 채 페이지 설정을 열면 **창 위의 창**이 되어 트러블슈팅에 이미
 * 적힌 결함군에 걸린다 — Esc 한 번에 둘이 함께 닫히고
 * (`components-misc-nested-modal-escape-closes-all`), 제목 id 가 겹쳐 위 창이 아래 창 제목으로
 * 읽힌다(`components-misc-stacked-modal-duplicate-title-id`).
 *
 * 그래서 오버레이는 호스트 콜백을 **속성 모달을 먼저 닫는 래퍼**로 감싸 넘긴다. 이 파일이 그
 * 계약을 잠근다.
 *
 * @since engine-v1.100.0
 */

import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, act, waitFor, cleanup } from '@testing-library/react';
import type { UseLayoutDocumentResult, LoadedLayoutDocument } from '../../hooks/useLayoutDocument';
import type { EditorNode } from '../../utils/layoutTreeUtils';

// ⓘ 게이트를 우회하는 스텁 — 잠금 여부와 무관하게 속성 편집 트리거를 그린다.
vi.mock('../../components/ElementOverlay', () => ({
  ElementOverlay: ({ onEditProps }: { onEditProps: () => void }): React.ReactElement => (
    <button data-testid="stub-edit-props" onClick={onEditProps}>
      props
    </button>
  ),
}));

// 속성 모달 스텁 — 「설정 열기」만 그린다. 모달 content 로 마운트되므로 DOM 존재로 열림을 잰다.
vi.mock('../../components/PropertyEditorModal', () => ({
  PropertyEditorModal: ({
    onOpenDataSource,
  }: {
    onOpenDataSource?: (sourceId: string | null) => void;
  }): React.ReactElement => (
    <div data-testid="stub-property-modal">
      <button data-testid="stub-open-ds" onClick={() => onOpenDataSource?.('latest_posts')}>
        open
      </button>
    </div>
  ),
}));

import { EditorCanvasOverlay } from '../../components/EditorCanvasOverlay';
import { LayoutEditorProvider, useLayoutEditor } from '../../LayoutEditorContext';
import { LayoutDocumentProvider } from '../../LayoutDocumentContext';
import { EditorModalProvider, EditorModalRoot } from '../../EditorModalContext';
import { TranslationProvider } from '../../../TranslationContext';
import { TranslationEngine } from '../../../TranslationEngine';

const NODE: EditorNode = {
  name: 'sirsoft-board.LatestPosts',
  type: 'composite',
  props: { posts: '{{latest_posts?.data ?? []}}' },
};

function buildDocCtx(): UseLayoutDocumentResult {
  let document: LoadedLayoutDocument = {
    layoutName: 'home',
    raw: {
      components: [NODE],
      data_sources: [{ id: 'latest_posts' }],
      __editor: { original: { data_sources: [{ id: 'latest_posts' }] } },
    },
    lockVersion: 1,
  };

  const ctx: UseLayoutDocumentResult = {
    document,
    isLoading: false,
    error: null,
    isDirty: false,
    saveSuccessCounter: 0,
    dirtyKeys: new Set<string>(),
    dirtyLayoutNames: new Set<string>(),
    invalidateCurrentCache: () => {},
    reloadCounter: 0,
    reload: async () => {},
    patchDocumentRaw: () => {},
    patchLayout: (patcher) => {
      const next = patcher((document.raw.components as EditorNode[]) ?? []);
      document = { ...document, raw: { ...document.raw, components: next } };
      (ctx as { document: LoadedLayoutDocument }).document = document;
    },
    setLayoutComponents: (next) => {
      document = { ...document, raw: { ...document.raw, components: next } };
      (ctx as { document: LoadedLayoutDocument }).document = document;
    },
    save: async () => ({ kind: 'success', newLockVersion: 2 }),
  };

  return ctx;
}

/** 라우트를 고른다 — 노드 선택은 캔버스 클릭 위임으로 한다(실제 편집기와 같은 경로) */
function Seeder({ children }: { children: React.ReactNode }): React.ReactElement {
  const { dispatch } = useLayoutEditor();
  React.useEffect(() => {
    dispatch({ type: 'SELECT_ROUTE', route: { path: '/', layoutName: 'home' } });
  }, [dispatch]);

  return <>{children}</>;
}

/** 캔버스 frame 을 흉내낸다 — 선택 박스 측정이 가능해야 속성 모달이 열린다 */
function makeFrame(): { frame: HTMLElement; node: HTMLElement } {
  const frame = window.document.createElement('div');
  const node = window.document.createElement('div');
  node.setAttribute('data-editor-path', '0');
  node.setAttribute('data-editor-id', 'n0');
  frame.appendChild(node);
  window.document.body.appendChild(frame);

  const rect = {
    left: 0,
    top: 0,
    width: 100,
    height: 40,
    right: 100,
    bottom: 40,
    x: 0,
    y: 0,
    toJSON: () => ({}),
  } as DOMRect;
  frame.getBoundingClientRect = () => rect;
  node.getBoundingClientRect = () => rect;

  return { frame, node };
}

describe('EditorCanvasOverlay — 데이터소스 진입은 창을 쌓지 않는다', () => {
  beforeEach(() => {
    cleanup();
    window.document.body.innerHTML = '';
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects open_data_source_closes_property_modal_first
   */
  it('「설정 열기」를 누르면 속성 모달이 닫히고 호스트 콜백이 그 소스 id 로 호출된다', async () => {
    const onOpenDataSource = vi.fn();
    const ctx = buildDocCtx();
    const engine = new TranslationEngine();
    const { frame, node } = makeFrame();

    const utils = render(
      <TranslationProvider
        translationEngine={engine}
        translationContext={{ templateId: 'test', locale: 'ko' }}
      >
        <LayoutEditorProvider templateIdentifier="test-tpl" initialLocale="ko">
          <EditorModalProvider>
            <Seeder>
              <LayoutDocumentProvider value={ctx}>
                <EditorCanvasOverlay
                  frameEl={frame}
                  manifest={{ components: {} } as never}
                  nesting={null}
                  componentPalette={null}
                  onOpenDataSource={onOpenDataSource}
                />
                <EditorModalRoot />
              </LayoutDocumentProvider>
            </Seeder>
          </EditorModalProvider>
        </LayoutEditorProvider>
      </TranslationProvider>
    );

    // 캔버스 클릭 위임으로 노드를 선택한다 — ⓘ 어포던스는 선택이 있어야 뜬다
    await act(async () => {
      node.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
    });

    // ⓘ 스텁으로 속성 모달을 연다
    const trigger = await waitFor(() => {
      const el = utils.container.querySelector('[data-testid="stub-edit-props"]');
      if (!el) throw new Error('속성 편집 트리거가 없다');

      return el as HTMLButtonElement;
    });

    await act(async () => {
      trigger.click();
    });

    const openButton = await waitFor(() => {
      const el = window.document.querySelector('[data-testid="stub-open-ds"]');
      if (!el) throw new Error('속성 모달이 열리지 않았다');

      return el as HTMLButtonElement;
    });

    expect(window.document.querySelector('[data-testid="stub-property-modal"]')).toBeTruthy();

    await act(async () => {
      openButton.click();
    });

    // 호스트 콜백은 그 소스 id 로 호출된다
    expect(onOpenDataSource).toHaveBeenCalledWith('latest_posts');
    // 그리고 속성 모달은 닫혀 있다 — 쌓이지 않는다
    await waitFor(() => {
      expect(window.document.querySelector('[data-testid="stub-property-modal"]')).toBeNull();
    });
  });
});
