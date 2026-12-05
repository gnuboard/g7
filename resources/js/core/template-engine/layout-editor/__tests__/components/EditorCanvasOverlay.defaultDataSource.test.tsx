/**
 * EditorCanvasOverlay.defaultDataSource.test.tsx — 팔레트 삽입이 기본 데이터소스를 함께 만든다
 *
 * 계획 계산(id 충돌 회피·props 재바인딩)은 순수 함수 시험
 * (`resources/js/core/template-engine/layout-editor/__tests__/spec/paletteDefaultDataSources.test.ts`)이 전 분기를 밟는다. 이 파일은 그 계획이
 * **실물 오버레이의 삽입 경로**에서 문서에 적용되는지, 그리고 **Undo 한 번에 노드와 데이터소스가
 * 함께 되돌아가는지**를 잠근다 — 이력 스냅샷이 components 만 담던 종전 구조에서 데이터소스를
 * 빠뜨리면 Undo 뒤에 쓰이지 않는 소스가 남는다.
 *
 * 팔레트는 스텁으로 바꿔 `onInsert` 를 직접 쏜다 — 삽입 트리거(모달 안의 카드 클릭)는
 * ComponentPalette 의 책임이고, 이 파일이 재는 것은 그 뒤의 문서 변경이다.
 *
 * @since engine-v1.100.0
 */

import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, act, waitFor, cleanup } from '@testing-library/react';
import type { UseLayoutDocumentResult, LoadedLayoutDocument } from '../../hooks/useLayoutDocument';
import type { EditorNode } from '../../utils/layoutTreeUtils';

// 팔레트 스텁 — 모달 content 로 마운트되면 버튼 하나를 그리고, 누르면 선언된 노드를 삽입한다.
vi.mock('../../components/ComponentPalette', () => ({
  ComponentPalette: ({
    onInsert,
    targetParentPath,
    insertionIndex,
  }: {
    onInsert: (node: EditorNode, parentPath: number[], index: number) => void;
    targetParentPath: number[] | null;
    insertionIndex: number;
  }): React.ReactElement => (
    <button
      data-testid="stub-insert"
      onClick={() =>
        onInsert(
          {
            name: 'sirsoft-board.LatestPosts',
            type: 'composite',
            props: { posts: '{{latest_posts?.data ?? []}}', view: 'list' },
          },
          targetParentPath ?? [],
          insertionIndex
        )
      }
    >
      insert
    </button>
  ),
}));

import { EditorCanvasOverlay } from '../../components/EditorCanvasOverlay';
import { LayoutEditorProvider, useLayoutEditor } from '../../LayoutEditorContext';
import { LayoutDocumentProvider } from '../../LayoutDocumentContext';
import { EditorModalProvider, EditorModalRoot } from '../../EditorModalContext';
import { TranslationProvider } from '../../../TranslationContext';
import { TranslationEngine } from '../../../TranslationEngine';

/** 최신글 위젯의 기본 데이터소스 선언 — 모듈 editor-spec 의 팔레트 엔트리와 같은 모양 */
const PALETTE = {
  entries: {
    'sirsoft-board.LatestPosts': {
      label: '$t:layout_editor.palette.latest_posts',
      defaultNode: {
        name: 'sirsoft-board.LatestPosts',
        type: 'composite',
        props: { posts: '{{latest_posts?.data ?? []}}', view: 'list' },
      },
      defaultDataSources: [
        {
          id: 'latest_posts',
          type: 'api',
          endpoint: '/api/modules/sirsoft-board/boards/posts/recent',
          method: 'GET',
          auth_mode: 'optional',
          params: { limit: 5 },
        },
      ],
    },
  },
} as never;

/**
 * 문서 컨텍스트 스텁 — components 와 data_sources 양쪽을 실제로 보관한다.
 *
 * `patchDocumentRaw(key, value, originalValue)` 는 최상위 raw 와 `__editor.original` 을
 * 함께 갱신하는 실제 계약과 같게 구현한다.
 */
function buildDocCtx(initialRaw: Record<string, unknown>): {
  ctx: UseLayoutDocumentResult;
  getComponents: () => EditorNode[];
  getMergedDataSources: () => Array<Record<string, unknown>>;
  getOwnDataSources: () => Array<Record<string, unknown>>;
} {
  let document: LoadedLayoutDocument = {
    layoutName: 'home',
    raw: { components: [], __editor: { original: {} }, ...initialRaw },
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
    patchDocumentRaw: (key, value, originalValue) => {
      const prevEditor = (document.raw.__editor ?? {}) as Record<string, unknown>;
      const prevOriginal = (prevEditor.original ?? {}) as Record<string, unknown>;
      document = {
        ...document,
        raw: {
          ...document.raw,
          [key]: value,
          __editor: {
            ...prevEditor,
            original: { ...prevOriginal, [key]: originalValue ?? value },
          },
        },
      };
      (ctx as { document: LoadedLayoutDocument }).document = document;
    },
    patchLayout: (patcher) => {
      const current = (document.raw.components as EditorNode[]) ?? [];
      const next = patcher(current);
      document = { ...document, raw: { ...document.raw, components: next } };
      (ctx as { document: LoadedLayoutDocument }).document = document;
    },
    setLayoutComponents: (next) => {
      document = { ...document, raw: { ...document.raw, components: next } };
      (ctx as { document: LoadedLayoutDocument }).document = document;
    },
    save: async () => ({ kind: 'success', newLockVersion: 2 }),
  };

  const original = (): Record<string, unknown> =>
    ((document.raw.__editor as Record<string, unknown>)?.original ?? {}) as Record<string, unknown>;

  return {
    ctx,
    getComponents: () => (document.raw.components as EditorNode[]) ?? [],
    getMergedDataSources: () =>
      (document.raw.data_sources as Array<Record<string, unknown>>) ?? [],
    getOwnDataSources: () => (original().data_sources as Array<Record<string, unknown>>) ?? [],
  };
}

/**
 * 라우트를 고르고 팔레트를 연다 — 글로벌 팔레트는 isPaletteOpen 로 열린다.
 *
 * 삽입하면 팔레트가 닫히므로(실제 편집기와 같다) 연속 삽입 시험은 매번 다시 열어야 한다.
 * 그 재개방을 테스트가 부를 수 있게 dispatch 를 ref 로 내보낸다.
 */
function Seeder({
  children,
  openRef,
}: {
  children: React.ReactNode;
  openRef: { current: (() => void) | null };
}): React.ReactElement {
  const { dispatch } = useLayoutEditor();
  React.useEffect(() => {
    openRef.current = () => dispatch({ type: 'SET_PALETTE_OPEN', open: true });
    dispatch({ type: 'SELECT_ROUTE', route: { path: '/', layoutName: 'home' } });
    dispatch({ type: 'SET_PALETTE_OPEN', open: true });
  }, [dispatch, openRef]);

  return <>{children}</>;
}

function mountOverlay(initialRaw: Record<string, unknown> = {}) {
  const doc = buildDocCtx(initialRaw);
  const engine = new TranslationEngine();
  const openRef: { current: (() => void) | null } = { current: null };

  const utils = render(
    <TranslationProvider
      translationEngine={engine}
      translationContext={{ templateId: 'test', locale: 'ko' }}
    >
      <LayoutEditorProvider templateIdentifier="test-tpl" initialLocale="ko">
        <EditorModalProvider>
          <Seeder openRef={openRef}>
            <LayoutDocumentProvider value={doc.ctx}>
              <EditorCanvasOverlay
                frameEl={null}
                manifest={{ components: {} } as never}
                nesting={null}
                componentPalette={PALETTE}
              />
              <EditorModalRoot />
            </LayoutDocumentProvider>
          </Seeder>
        </EditorModalProvider>
      </LayoutEditorProvider>
    </TranslationProvider>
  );

  return { utils, openRef, ...doc };
}

/** 팔레트 스텁 버튼을 눌러 한 번 삽입한다 (닫혀 있으면 먼저 다시 연다) */
async function insertOnce(
  utils: ReturnType<typeof render>,
  openRef?: { current: (() => void) | null }
): Promise<void> {
  if (!utils.container.querySelector('[data-testid="stub-insert"]') && openRef?.current) {
    await act(async () => {
      openRef.current?.();
    });
  }

  const button = await waitFor(() => {
    const el = utils.container.querySelector('[data-testid="stub-insert"]');
    if (!el) throw new Error('팔레트 스텁이 마운트되지 않았다');

    return el as HTMLButtonElement;
  });

  await act(async () => {
    button.click();
  });
}

describe('EditorCanvasOverlay — 팔레트 기본 데이터소스 자동 생성', () => {
  beforeEach(() => {
    cleanup();
    delete (window as { __g7LayoutEditorHistory?: unknown }).__g7LayoutEditorHistory;
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects insert_creates_declared_data_source
   */
  it('떨궈 놓으면 노드와 선언된 데이터소스가 함께 생긴다', async () => {
    const { utils, getComponents, getMergedDataSources, getOwnDataSources } = mountOverlay();

    await insertOnce(utils);

    expect(getComponents()).toHaveLength(1);
    expect(getComponents()[0].name).toBe('sirsoft-board.LatestPosts');
    expect(getOwnDataSources().map((d) => d.id)).toEqual(['latest_posts']);
    expect(getMergedDataSources().map((d) => d.id)).toEqual(['latest_posts']);
    // 선언한 내용이 그대로 들어간다
    expect(getOwnDataSources()[0].endpoint).toBe('/api/modules/sirsoft-board/boards/posts/recent');
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects insert_allocates_next_free_id, insert_rebinds_node_props_to_assigned_id
   */
  it('세 번 연속 삽입하면 id 가 늘고 각 노드가 자기 id 를 가리킨다', async () => {
    const { utils, openRef, getComponents, getOwnDataSources } = mountOverlay();

    await insertOnce(utils, openRef);
    await insertOnce(utils, openRef);
    await insertOnce(utils, openRef);

    expect(getOwnDataSources().map((d) => d.id)).toEqual([
      'latest_posts',
      'latest_posts_2',
      'latest_posts_3',
    ]);

    const bindings = getComponents().map((n) => (n.props as Record<string, unknown>).posts);
    expect(bindings).toEqual([
      '{{latest_posts?.data ?? []}}',
      '{{latest_posts_2?.data ?? []}}',
      '{{latest_posts_3?.data ?? []}}',
    ]);
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects insert_avoids_inherited_id_collision
   */
  it('상속받은 id 와 겹치면 그 id 를 쓰지 않는다', async () => {
    const { utils, getOwnDataSources, getMergedDataSources } = mountOverlay({
      // 부모 레이아웃에서 물려받은 소스 — 최상위에만 있고 자체 목록에는 없다
      data_sources: [{ id: 'latest_posts', endpoint: '/parent' }],
      __editor: { original: { data_sources: [] } },
    });

    await insertOnce(utils);

    expect(getOwnDataSources().map((d) => d.id)).toEqual(['latest_posts_2']);
    expect(getMergedDataSources().map((d) => d.id)).toEqual(['latest_posts', 'latest_posts_2']);
    // 상속 판은 바뀌지 않는다
    expect(getMergedDataSources()[0].endpoint).toBe('/parent');
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects undo_reverts_node_and_data_source_together
   */
  it('Undo 한 번에 노드와 데이터소스가 함께 되돌아간다', async () => {
    const { utils, openRef, getComponents, getOwnDataSources, getMergedDataSources } = mountOverlay();

    await insertOnce(utils, openRef);
    await insertOnce(utils, openRef);

    expect(getComponents()).toHaveLength(2);
    expect(getOwnDataSources()).toHaveLength(2);

    const bridge = (window as { __g7LayoutEditorHistory?: { undo: () => void } })
      .__g7LayoutEditorHistory;
    expect(bridge).toBeTruthy();

    await act(async () => {
      bridge!.undo();
    });

    expect(getComponents()).toHaveLength(1);
    expect(getOwnDataSources().map((d) => d.id)).toEqual(['latest_posts']);

    await act(async () => {
      bridge!.undo();
    });

    expect(getComponents()).toHaveLength(0);
    expect(getOwnDataSources()).toEqual([]);
    expect(getMergedDataSources()).toEqual([]);
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects redo_reapplies_node_and_data_source_together
   */
  it('Redo 는 노드와 데이터소스를 함께 다시 적용한다', async () => {
    const { utils, getComponents, getOwnDataSources } = mountOverlay();

    await insertOnce(utils);

    const bridge = (window as { __g7LayoutEditorHistory?: { undo: () => void; redo: () => void } })
      .__g7LayoutEditorHistory;

    await act(async () => {
      bridge!.undo();
    });
    expect(getOwnDataSources()).toEqual([]);

    await act(async () => {
      bridge!.redo();
    });

    expect(getComponents()).toHaveLength(1);
    expect(getOwnDataSources().map((d) => d.id)).toEqual(['latest_posts']);
  });

  /**
   * @scenario aspect=palette_default_data_source
   * @effects insert_without_declaration_keeps_node_only
   */
  it('선언이 없는 팔레트 항목은 종전처럼 노드만 삽입한다', async () => {
    const doc = buildDocCtx({});
    const engine = new TranslationEngine();

    const utils = render(
      <TranslationProvider
        translationEngine={engine}
        translationContext={{ templateId: 'test', locale: 'ko' }}
      >
        <LayoutEditorProvider templateIdentifier="test-tpl" initialLocale="ko">
          <EditorModalProvider>
            <Seeder openRef={{ current: null }}>
              <LayoutDocumentProvider value={doc.ctx}>
                <EditorCanvasOverlay
                  frameEl={null}
                  manifest={{ components: {} } as never}
                  nesting={null}
                  // 같은 이름의 엔트리에 defaultDataSources 가 없다
                  componentPalette={
                    { entries: { 'sirsoft-board.LatestPosts': { label: 'x' } } } as never
                  }
                />
                <EditorModalRoot />
              </LayoutDocumentProvider>
            </Seeder>
          </EditorModalProvider>
        </LayoutEditorProvider>
      </TranslationProvider>
    );

    await insertOnce(utils);

    expect(doc.getComponents()).toHaveLength(1);
    expect(doc.getOwnDataSources()).toEqual([]);
    expect(doc.getMergedDataSources()).toEqual([]);
  });
});
