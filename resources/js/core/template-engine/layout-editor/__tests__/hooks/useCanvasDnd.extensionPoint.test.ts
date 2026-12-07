/**
 * useCanvasDnd.extensionPoint.test.ts — 확장 자리(extension_point)를 화면 편집에서 자리째 옮기기
 *
 * 확장점의 **내용**은 확장이 소유하지만(편집은 「확장 편집」), 그 **자리**가 화면 어디에 놓이는가는 확장점을 품은
 * 레이아웃의 구조다. 종전에는 확장점 노드가 모든 모드에서 잠겨 끌기가 막혔고, 확장 영역에 손잡이가 없어 그 위를
 * 잡으면 바깥 본문 컨테이너가 통째 끌려 나왔다(홈의 「페이지」·「히어로섹션」 자리).
 *
 * 이 시험은 dnd-kit 이벤트를 직접 불러 끌기 판정·드롭 commit 을 잰다. 손잡이 합성은 DndCanvasLayer 시험이 맡는다.
 */

import { describe, it, expect, afterEach, vi } from 'vitest';
import { renderHook, act } from '@testing-library/react';
import { useCanvasDnd } from '../../hooks/useCanvasDnd';
import type { EditorNode } from '../../utils/layoutTreeUtils';
import type { NestingSpec } from '../../spec/specTypes';
import * as trackers from '../../devtools/editorTrackers';

const NESTING: NestingSpec = {
  draggable: ['Div', 'Span'],
  containers: { Div: { accepts: ['Div', 'Span'] } },
};

function rect(left: number, top: number, width: number, height: number): DOMRect {
  return { left, top, width, height, right: left + width, bottom: top + height, x: left, y: top, toJSON: () => ({}) } as DOMRect;
}

function frameWith(paths: string[]): HTMLElement {
  const frame = document.createElement('div');
  vi.spyOn(frame, 'getBoundingClientRect').mockReturnValue(rect(0, 0, 400, 600));
  paths.forEach((p, i) => {
    const el = document.createElement('div');
    el.setAttribute('data-editor-path', p);
    vi.spyOn(el, 'getBoundingClientRect').mockReturnValue(rect(0, i * 50, 400, 50));
    frame.appendChild(el);
  });
  document.body.appendChild(frame);
  return frame;
}

const startEvent = (id: string): any => ({ active: { id }, activatorEvent: { clientX: 0, clientY: 0 } });
const endEvent = (id: string, over: string | null): any => ({
  active: { id },
  over: over ? { id: over } : null,
  activatorEvent: { clientX: 0, clientY: 0 },
  delta: { x: 0, y: 0 },
});

/** 홈 본문 축소판 — 라우트 소유 본문 Div 안에 확장점 하나와 형제 둘. 확장점 안은 확장이 주입한 노드. */
function homeTree(): EditorNode[] {
  return [
    {
      name: 'Div',
      id: 'body',
      __source: { kind: 'route', layout: 'home' },
      children: [
        { name: 'Div', id: 'welcome', __source: { kind: 'route', layout: 'home' } },
        {
          type: 'extension_point',
          name: 'home_content_top',
          id: 'home_content_top_slot',
          __source: { kind: 'route', layout: 'home' },
          children: [{ name: 'Div', id: 'pages', __source: { kind: 'extension', extensionId: 7 } }],
        } as EditorNode,
        { name: 'Div', id: 'stats', __source: { kind: 'route', layout: 'home' } },
      ],
    },
  ];
}

afterEach(() => {
  vi.restoreAllMocks();
  document.body.innerHTML = '';
});

describe('useCanvasDnd — 화면 편집에서 확장 자리 옮기기', () => {
  // @scenario insertion_path=drag_drop, dragged_kind=composite, nesting_decision=allowed, selected_node_state=extension_locked_selected
  // @effects owned_extension_point_moves_as_whole_slot
  it('편집 중인 레이아웃이 가진 확장점을 끌면 자리째 옮겨지고 주입 내용은 따라간다', () => {
    let components = homeTree();
    const patchLayout = vi.fn((patcher: (c: EditorNode[]) => EditorNode[]) => {
      components = patcher(components);
    });
    const pushHistory = vi.fn();
    const frame = frameWith(['0', '0.children.0', '0.children.1.children.0', '0.children.2']);
    const track = vi.spyOn(trackers, 'trackEditorDnd');

    const { result } = renderHook(() =>
      useCanvasDnd({ frameEl: frame, nesting: NESTING, editMode: 'route', components, patchLayout, pushHistory }),
    );

    act(() => result.current.onDragStart(startEvent('0.children.1')));
    expect(track.mock.calls[0]?.[0].decision).toBe('allowed');
    expect(result.current.activeDragPath).toBe('0.children.1');

    // 본문 Div 맨 앞(welcome 앞)으로
    act(() => result.current.onDragEnd(endEvent('0.children.1', 'slot:0:0')));

    expect(patchLayout).toHaveBeenCalledTimes(1);
    const body = components[0]!.children as EditorNode[];
    expect(body.map((n) => n.id)).toEqual(['home_content_top_slot', 'welcome', 'stats']);
    expect((body[0]!.children as EditorNode[])[0]!.id).toBe('pages');
  });

  // @scenario insertion_path=drag_drop, dragged_kind=composite, nesting_decision=allowed, selected_node_state=extension_locked_selected
  // @effects owned_extension_point_moves_as_whole_slot
  it('실제 홈 모양 — 공통 레이아웃 슬롯 래퍼(base) 안의 화면 소유 확장점도 자리째 옮겨진다', () => {
    let components: EditorNode[] = [
      { name: 'Div', id: 'base_slot', __source: { kind: 'base', layout: '_user_base' }, children: homeTree() } as EditorNode,
    ];
    const patchLayout = vi.fn((patcher: (c: EditorNode[]) => EditorNode[]) => {
      components = patcher(components);
    });
    const frame = frameWith(['0', '0.children.0', '0.children.0.children.0', '0.children.0.children.1.children.0', '0.children.0.children.2']);
    const track = vi.spyOn(trackers, 'trackEditorDnd');

    const { result } = renderHook(() =>
      useCanvasDnd({ frameEl: frame, nesting: NESTING, editMode: 'route', components, patchLayout, pushHistory: vi.fn() }),
    );

    act(() => result.current.onDragStart(startEvent('0.children.0.children.1')));
    expect(track.mock.calls[0]?.[0].decision).toBe('allowed');
    act(() => result.current.onDragEnd(endEvent('0.children.0.children.1', 'slot:0.children.0:3')));

    const body = (components[0]!.children as EditorNode[])[0]!.children as EditorNode[];
    expect(body.map((n) => n.id)).toEqual(['welcome', 'stats', 'home_content_top_slot']);
  });

  // @scenario insertion_path=drag_drop, nesting_decision=denied_into_extension_locked, selected_node_state=extension_point_selected
  // @effects extension_point_of_inherited_layout_stays_unmovable
  it('공통 레이아웃(base)에서 상속된 확장점은 화면 편집에서 옮기지 못한다', () => {
    const components = homeTree();
    (components[0]!.children as EditorNode[])[1]!.__source = { kind: 'base', layout: '_user_base' };
    const patchLayout = vi.fn();
    const frame = frameWith(['0', '0.children.0', '0.children.2']);
    const track = vi.spyOn(trackers, 'trackEditorDnd');

    const { result } = renderHook(() =>
      useCanvasDnd({ frameEl: frame, nesting: NESTING, editMode: 'route', components, patchLayout, pushHistory: vi.fn() }),
    );

    act(() => result.current.onDragStart(startEvent('0.children.1')));
    expect(track.mock.calls[0]?.[0].decision).toBe('denied_extension_locked');
    act(() => result.current.onDragEnd(endEvent('0.children.1', 'slot:0:0')));
    expect(patchLayout).not.toHaveBeenCalled();
  });

  // @scenario insertion_path=drag_drop, nesting_decision=denied_into_extension_locked, selected_node_state=extension_locked_selected
  // @effects extension_content_itself_stays_unmovable
  it('확장이 주입한 노드 자체는 여전히 옮기지 못한다(옮기면 저장 때 버려진다)', () => {
    const components = homeTree();
    const patchLayout = vi.fn();
    const frame = frameWith(['0', '0.children.0', '0.children.1.children.0', '0.children.2']);

    const { result } = renderHook(() =>
      useCanvasDnd({ frameEl: frame, nesting: NESTING, editMode: 'route', components, patchLayout, pushHistory: vi.fn() }),
    );

    act(() => result.current.onDragStart(startEvent('0.children.1.children.0')));
    act(() => result.current.onDragEnd(endEvent('0.children.1.children.0', 'slot:0:0')));
    expect(patchLayout).not.toHaveBeenCalled();
  });

  // @scenario insertion_path=drag_drop, nesting_decision=denied_into_extension_locked, selected_node_state=extension_point_selected
  // @effects extension_point_cannot_be_dropped_inside_extension_content
  it('확장점을 다른 확장 내용 안으로는 놓지 못한다(놓을 곳 판정에서 잠긴 컨테이너 제외)', () => {
    const components = homeTree();
    const patchLayout = vi.fn();
    const frame = frameWith(['0', '0.children.0', '0.children.1.children.0', '0.children.2']);

    const { result } = renderHook(() =>
      useCanvasDnd({ frameEl: frame, nesting: NESTING, editMode: 'route', components, patchLayout, pushHistory: vi.fn() }),
    );

    act(() => result.current.onDragStart(startEvent('0.children.1')));
    const { acceptsContainer } = result.current.buildSlotPredicates('extension_point');
    expect(acceptsContainer('0')).toBe(true); // 라우트 소유 본문
    expect(acceptsContainer('0.children.1.children.0')).toBe(false); // 확장 주입 Div
  });
});
