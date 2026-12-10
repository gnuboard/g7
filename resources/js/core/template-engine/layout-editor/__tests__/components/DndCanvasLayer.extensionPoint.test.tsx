/**
 * DndCanvasLayer.extensionPoint.test.tsx — 확장 자리 손잡이
 *
 * 확장점 노드는 자기 DOM 이 없고(주입 내용만 그려진다) 주입 내용은 잠겨 손잡이가 없다. 그래서 종전에는 확장 영역 위를
 * 잡으면 손잡이를 가진 가장 가까운 조상(홈 본문 컨테이너)이 끌려 홈 본문 전체가 움직였다. 편집 중인 레이아웃이 가진
 * 확장점에는 주입 내용의 외접 박스로 손잡이를 합성한다 — 끌면 자리째, 누르면 그 아래 확장 노드가 선택된다(「확장 편집」
 * 진입 그대로).
 */

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { DndCanvasLayer } from '../../components/DndCanvasLayer';
import type { EditorNode } from '../../utils/layoutTreeUtils';
import type { NestingSpec } from '../../spec/specTypes';

const NESTING: NestingSpec = {
  draggable: ['Div'],
  containers: { Div: { accepts: ['Div'] } },
};

function domRect(left: number, top: number, width: number, height: number): DOMRect {
  return { left, top, width, height, right: left + width, bottom: top + height, x: left, y: top, toJSON: () => ({}) } as DOMRect;
}

function buildFrame(entries: Array<{ path: string; rect: [number, number, number, number] }>): HTMLElement {
  const frame = document.createElement('div');
  vi.spyOn(frame, 'getBoundingClientRect').mockReturnValue(domRect(0, 0, 800, 800));
  for (const e of entries) {
    const el = document.createElement('div');
    el.setAttribute('data-editor-path', e.path);
    vi.spyOn(el, 'getBoundingClientRect').mockReturnValue(domRect(...e.rect));
    frame.appendChild(el);
  }
  document.body.appendChild(frame);
  return frame;
}

function tree(epSource: 'route' | 'base'): EditorNode[] {
  return [
    {
      name: 'Div',
      id: 'body',
      __source: { kind: 'route', layout: 'home' },
      children: [
        {
          type: 'extension_point',
          name: 'home_hero',
          __source: { kind: epSource, layout: epSource === 'route' ? 'home' : '_user_base' },
          children: [
            { name: 'Div', id: 'slide', __source: { kind: 'extension', extensionId: 3 } },
            { name: 'Div', id: 'dots', __source: { kind: 'extension', extensionId: 3 } },
          ],
        } as EditorNode,
        { name: 'Div', id: 'after', __source: { kind: 'route', layout: 'home' } },
      ],
    },
  ];
}

const FRAME_ENTRIES: Array<{ path: string; rect: [number, number, number, number] }> = [
  { path: '0', rect: [0, 0, 800, 700] },
  { path: '0.children.0.children.0', rect: [20, 10, 760, 300] },
  { path: '0.children.0.children.1', rect: [20, 310, 760, 40] },
  { path: '0.children.1', rect: [20, 400, 760, 200] },
];

afterEach(() => {
  vi.restoreAllMocks();
  document.body.innerHTML = '';
});

describe('DndCanvasLayer — 확장 자리 손잡이', () => {
  // @scenario insertion_path=drag_drop, selected_node_state=extension_locked_selected
  // @effects owned_extension_point_gets_drag_handle_over_injected_content
  it('편집 중인 레이아웃이 가진 확장점에 주입 내용 외접 박스로 손잡이를 만든다', () => {
    const frame = buildFrame(FRAME_ENTRIES);
    render(
      <DndCanvasLayer
        frameEl={frame}
        nesting={NESTING}
        editMode="route"
        components={tree('route')}
        patchLayout={vi.fn()}
        pushHistory={vi.fn()}
        onSelectPath={vi.fn()}
      />,
    );
    const handle = screen.getByTestId('g7le-dnd-handle-0.children.0');
    expect(handle.getAttribute('data-dnd-extension-point')).toBe('true');
    expect(handle.style.left).toBe('20px');
    expect(handle.style.top).toBe('10px');
    expect(handle.style.width).toBe('760px');
    expect(handle.style.height).toBe('340px');
    // 주입 노드 자체에는 손잡이가 없다(옮기면 저장 때 버려진다)
    expect(screen.queryByTestId('g7le-dnd-handle-0.children.0.children.0')).toBeNull();
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_locked_selected
  // @effects extension_point_handle_click_selects_injected_node_for_extension_edit
  it('확장 자리 손잡이를 누르면 그 아래 주입 노드가 선택된다 — 「확장 편집」 진입 그대로', () => {
    const frame = buildFrame(FRAME_ENTRIES);
    const slide = frame.querySelector('[data-editor-path="0.children.0.children.0"]')!;
    (document as any).elementsFromPoint = () => [slide, frame];
    const onSelectPath = vi.fn();
    render(
      <DndCanvasLayer
        frameEl={frame}
        nesting={NESTING}
        editMode="route"
        components={tree('route')}
        patchLayout={vi.fn()}
        pushHistory={vi.fn()}
        onSelectPath={onSelectPath}
      />,
    );
    fireEvent.click(screen.getByTestId('g7le-dnd-handle-0.children.0'), { clientX: 100, clientY: 100 });
    expect(onSelectPath).toHaveBeenCalledWith('0.children.0.children.0');
    delete (document as any).elementsFromPoint;
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects extension_point_of_inherited_layout_stays_unmovable
  it('공통 레이아웃에서 상속된 확장점에는 손잡이를 만들지 않는다', () => {
    const frame = buildFrame(FRAME_ENTRIES);
    render(
      <DndCanvasLayer
        frameEl={frame}
        nesting={NESTING}
        editMode="route"
        components={tree('base')}
        patchLayout={vi.fn()}
        pushHistory={vi.fn()}
        onSelectPath={vi.fn()}
      />,
    );
    expect(screen.queryByTestId('g7le-dnd-handle-0.children.0')).toBeNull();
  });
});
