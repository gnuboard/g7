/**
 * layoutTreeUtils.extensionPoint.test.ts — 확장 자리 이동·「요소 추가」 기준점 판정 (단일 출처)
 *
 * 손잡이 합성(DndCanvasLayer)·끌기 판정(useCanvasDnd)·「+」 기준점(EditorCanvasOverlay)이 모두 이 판정을 부른다.
 * 조건을 표면마다 복사하면 한 곳만 어긋나 「손잡이는 있는데 끌기는 거부」 같은 결함이 조용히 생긴다.
 */

import { describe, it, expect } from 'vitest';
import {
  collectMovableExtensionPointPaths,
  isMovableExtensionPoint,
  isNodeLocked,
  liftInsertionAnchorOutOfExtensionPoint,
  resolveExtensionInsertionAnchor,
  type EditorNode,
} from '../../utils/layoutTreeUtils';

const route = { kind: 'route' as const, layout: 'home' };
const ext = { kind: 'extension' as const, extensionId: 7 };

function ep(name: string, source: EditorNode['__source'], children: EditorNode[] = []): EditorNode {
  return { type: 'extension_point', name, __source: source, children } as EditorNode;
}

describe('isMovableExtensionPoint — 자리째 옮길 수 있는 확장점', () => {
  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects owned_extension_point_moves_as_whole_slot
  it('화면 편집: 그 화면 레이아웃이 가진 확장점은 옮길 수 있다', () => {
    expect(isMovableExtensionPoint(ep('home_hero', route), 'route', undefined, [{ name: 'Div', __source: route }])).toBe(true);
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects extension_point_of_inherited_layout_stays_unmovable
  it('상속(base)·조각(partial)에서 온 확장점은 옮기지 못한다', () => {
    expect(isMovableExtensionPoint(ep('a', { kind: 'base', layout: '_user_base' }), 'route', undefined, [])).toBe(false);
    expect(isMovableExtensionPoint(ep('a', { kind: 'partial' } as EditorNode['__source']), 'route', undefined, [])).toBe(false);
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects owned_extension_point_moves_as_whole_slot
  it('공통 레이아웃 슬롯 래퍼(base 출처) 안에 놓인 화면 소유 확장점은 옮길 수 있다 — 실제 홈 트리의 모양', () => {
    // 화면 콘텐츠는 `_user_base` 의 slot 래퍼(kind base) 아래에 머지된다. 저장 마스킹이 래퍼를 벗기고 자식을 끌어올리므로
    // 그 아래 화면 소유 확장점의 새 위치는 그대로 저장된다. 1차 구현이 「잠긴 조상 없음」으로 걸러 실측에서 손잡이가 0개였다.
    const slotWrapper = { name: 'Div', __source: { kind: 'base', layout: '_user_base' }, __slot: 'content' } as EditorNode;
    expect(isMovableExtensionPoint(ep('home_content_top', route), 'route', undefined, [slotWrapper, { name: 'Div', __source: route }])).toBe(true);
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects extension_point_inside_extension_or_iteration_stays_unmovable
  it('확장 조각 안에 열린 확장점, 다른 확장점 아래, 반복 영역 안의 확장점은 옮기지 못한다', () => {
    expect(isMovableExtensionPoint(ep('html_content', ext), 'route', undefined, [])).toBe(false);
    expect(isMovableExtensionPoint(ep('inner', route), 'route', undefined, [ep('outer', route)])).toBe(false);
    expect(
      isMovableExtensionPoint(ep('a', route), 'route', undefined, [{ name: 'Div', __source: route, iteration: { source: '{{rows}}', item_var: 'r' } } as EditorNode]),
    ).toBe(false);
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects extension_point_of_inherited_layout_stays_unmovable
  it('확장 편집 모드에서는 호스트 확장점도, 편집 중인 조각 안 확장점도 옮기지 않는다', () => {
    expect(isMovableExtensionPoint(ep('home_hero', route), 'extension', 7, [])).toBe(false);
    // 편집 중인 확장(7)의 조각 맨 위에 둔 확장점 — 출처 잠금은 아니지만 조각 재조립 저장 경로라 이동을 열지 않는다
    expect(isMovableExtensionPoint(ep('inner_slot', ext), 'extension', 7, [{ name: 'Div', __source: route }])).toBe(false);
  });

  // @scenario selected_node_state=extension_point_selected
  // @effects extension_point_remains_locked_for_edit_duplicate_delete
  it('옮길 수 있어도 확장점 자체의 잠금(속성·복제·삭제·인라인 편집)은 그대로다', () => {
    expect(isNodeLocked(ep('home_hero', route), 'route')).toBe(true);
  });
});

describe('resolveExtensionInsertionAnchor — 확장 내용의 「요소 추가」 기준점', () => {
  const tree: EditorNode[] = [
    {
      name: 'Div',
      __source: route,
      children: [
        ep('home_content_top', route, [
          {
            name: 'Div',
            __source: ext,
            children: [
              {
                name: 'Div',
                __source: ext,
                children: [ep('html_content', ext, [{ name: 'Div', __source: ext }])],
              },
            ],
          },
        ]),
        {
          name: 'Div',
          __source: route,
          children: [{ name: 'Div', __source: ext, children: [{ name: 'Span', __source: ext }] }],
        },
      ],
    },
  ];
  const root: EditorNode = { children: tree };

  // @scenario insertion_path=context_plus_button, selected_node_state=extension_locked_selected, locked_insert_anchor=extension_point_host
  // @effects extension_content_insertion_goes_outside_owned_extension_point
  it('이 화면이 가진 확장점 안의 확장 노드 → 확장점 자신이 기준(그 형제로 들어간다)', () => {
    expect(resolveExtensionInsertionAnchor(root, [0, 0, 0], 'route')).toEqual([0, 0]);
  });

  // @scenario insertion_path=context_plus_button, selected_node_state=extension_locked_selected, locked_insert_anchor=extension_point_host
  // @effects extension_content_insertion_goes_outside_owned_extension_point
  it('조각 안에 다시 열린 확장점(본문 표시 자리) 아래 깊은 노드 → 바깥 확장점까지 올라간다', () => {
    expect(resolveExtensionInsertionAnchor(root, [0, 0, 0, 0, 0, 0], 'route')).toEqual([0, 0]);
  });

  // @scenario insertion_path=context_plus_button, selected_node_state=extension_locked_selected, locked_insert_anchor=extension_self
  // @effects insertion_inserts_outside_locked_group_as_sibling_of_anchor
  it('확장점 없이 노드 기준으로 주입된 묶음 → 가장 바깥 확장 노드가 기준', () => {
    expect(resolveExtensionInsertionAnchor(root, [0, 1, 0, 0], 'route')).toEqual([0, 1, 0]);
  });

  // @scenario insertion_path=context_plus_button, selected_node_state=basic_selected, locked_insert_anchor=none_self
  // @effects none_node_insertion_unchanged_anchor_equals_self
  it('확장 주입 노드가 아니면 null(종전 규칙 그대로)', () => {
    expect(resolveExtensionInsertionAnchor(root, [0, 1], 'route')).toBeNull();
  });
});

describe('liftInsertionAnchorOutOfExtensionPoint — 확장점 기본 내용의 「요소 추가」', () => {
  // 주입하는 확장이 없으면 확장점의 기본 내용(<default>, 레이아웃 소유)이 그려진다. 그 노드를 고르면 기준점이 자기
  // 자신이라 삽입 부모가 확장점이 되고 팔레트가 0건이었다(관리자 대시보드 실측). 부모가 이 레이아웃이 가진 확장점이면
  // 확장점 바깥으로 올린다.
  const tree: EditorNode[] = [
    {
      name: 'Div',
      __source: route,
      children: [
        ep('admin_dashboard_analytics', route, [{ name: 'Div', __source: route, children: [{ name: 'Span', __source: route }] }]),
        ep('from_partial', { kind: 'partial' } as EditorNode['__source'], [{ name: 'Div', __source: { kind: 'partial' } as EditorNode['__source'] }]),
      ],
    },
  ];
  const root: EditorNode = { children: tree };

  // @scenario insertion_path=context_plus_button, selected_node_state=basic_selected, locked_insert_anchor=extension_point_host
  // @effects extension_point_default_content_insertion_goes_outside_extension_point
  it('부모가 이 레이아웃이 가진 확장점인 기준점 → 확장점으로 올린다', () => {
    expect(liftInsertionAnchorOutOfExtensionPoint(root, [0, 0, 0], 'route')).toEqual([0, 0]);
  });

  // @scenario insertion_path=context_plus_button, selected_node_state=basic_selected, locked_insert_anchor=none_self
  // @effects none_node_insertion_unchanged_anchor_equals_self
  it('기본 내용 컨테이너 안쪽(부모가 일반 컨테이너)은 그대로, 조각에서 온 확장점 아래도 그대로', () => {
    expect(liftInsertionAnchorOutOfExtensionPoint(root, [0, 0, 0, 0], 'route')).toEqual([0, 0, 0, 0]);
    expect(liftInsertionAnchorOutOfExtensionPoint(root, [0, 1, 0], 'route')).toEqual([0, 1, 0]);
  });
});

describe('collectMovableExtensionPointPaths', () => {
  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects owned_extension_point_gets_drag_handle_over_injected_content
  it('화면 소유 확장점만 모으고 확장 조각 안의 확장점은 빼며 디바이스 분기 안도 찾는다', () => {
    const components: EditorNode[] = [
      {
        name: 'Div',
        __source: route,
        children: [ep('home_hero', route, [{ name: 'Div', __source: ext, children: [ep('html_content', ext)] }])],
        responsive: { portable: { children: [ep('home_content_top', route)] } },
      } as EditorNode,
      ep('from_base', { kind: 'base', layout: '_user_base' }),
      { name: 'Div', __source: route, props: { footer: [ep('footer_actions', route, [{ name: 'Div', __source: ext }])] } } as EditorNode,
    ];
    expect(collectMovableExtensionPointPaths(components, 'route')).toEqual([
      [0, 0],
      [0, { responsive: 'portable' }, 0],
      [2, { propSlot: 'footer' }, 0],
    ]);
  });

  // @scenario insertion_path=drag_drop, selected_node_state=extension_point_selected
  // @effects extension_point_with_slotted_content_gets_no_handle
  it('주입 자식이 slot 으로 다른 곳에 그려지는 확장점은 손잡이를 만들지 않는다(외접 박스가 슬롯 위치까지 늘어난다)', () => {
    const components: EditorNode[] = [
      {
        name: 'Div',
        __source: route,
        children: [ep('header_actions', route, [{ name: 'Div', __source: ext, slot: 'header_right' } as EditorNode])],
      },
    ];
    expect(collectMovableExtensionPointPaths(components, 'route')).toEqual([]);
  });
});
