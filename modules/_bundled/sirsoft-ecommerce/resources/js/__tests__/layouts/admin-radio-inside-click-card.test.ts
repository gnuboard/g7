// e2e:allow 레이아웃 계약(클릭 처리기 기본 동작) 정적 검증 — 마우스·키보드 동작은 브라우저 실측이 본다
/**
 * @file admin-radio-inside-click-card.test.ts
 * @description 라디오를 감싼 카드·라벨의 click 처리기는 기본 동작을 막지 않아야 한다(`preventDefault: false`)
 *
 * 엔진은 click 액션마다 기본으로 preventDefault 한다. 라디오를 감싼 카드(또는 라벨)에 click 처리기가 있으면,
 * 동그라미를 누를 때도 키보드(Space·방향키)로 고를 때도 라디오의 click 이 그 처리기까지 올라가 막히고, 브라우저가
 * 체크를 되돌려 선택이 바뀌지 않는다. 처리기의 모든 click 액션에 `preventDefault: false` 를 두면 라디오의 기본 체크가
 * 살아 마우스·키보드 모두 고를 수 있다(카드 아무 데나 눌러도 처리기가 값을 세우는 것은 그대로).
 *
 * 라디오에 pointer-events-none 을 주는 길은 마우스만 고친다 — 키보드로 생긴 click 은 막지 못한다(브라우저 실측).
 * 그래서 이 시험은 그 클래스가 아니라 처리기의 기본 동작 허용을 본다.
 */

import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;

const layouts = import.meta.glob('../../../layouts/**/*.json', { eager: true, import: 'default' }) as Record<string, unknown>;

/** 노드의 click 액션 목록 */
function clickActions(node: Node): Node[] {
  return Array.isArray(node.actions) ? node.actions.filter((a: Node) => a?.type === 'click' || a?.event === 'click') : [];
}

/** 라디오를 품은 노드 중 기본 동작을 막는 click 액션을 단 것을 모은다(가장 가까운 click 조상만 본다) */
function offenders(node: unknown, clickAncestor: Node | null, out: Set<Node>): Set<Node> {
  if (Array.isArray(node)) {
    node.forEach((v) => offenders(v, clickAncestor, out));
    return out;
  }
  if (!node || typeof node !== 'object') return out;
  const n = node as Node;
  const isRadio = n.name === 'Input' && n.props?.type === 'radio';
  if (isRadio && clickAncestor && clickActions(clickAncestor).some((a) => a.preventDefault !== false)) out.add(clickAncestor);
  const next = !isRadio && clickActions(n).length > 0 ? n : clickAncestor;
  Object.entries(n).forEach(([k, v]) => {
    if (k !== 'actions') offenders(v, next, out);
  });
  return out;
}

/** 실패 메시지용 이름 */
function label(n: Node): string {
  return n.props?.['data-ref'] ?? n.props?.['data-testid'] ?? n.id ?? n.name ?? '(이름 없음)';
}

describe('라디오를 감싼 클릭 카드', () => {
  // @scenario area=click_wrapped_radio
  /** @effects radio_inside_click_card_keeps_default */
  it('레이아웃을 읽었다(전제)', () => {
    expect(Object.keys(layouts).length).toBeGreaterThan(10);
  });

  // @scenario area=click_wrapped_radio
  /** @effects radio_inside_click_card_keeps_default */
  it('라디오를 감싼 카드·라벨의 click 액션은 모두 preventDefault: false 다', () => {
    const bad = Object.entries(layouts).flatMap(([file, json]) =>
      [...offenders(json, null, new Set())].map((n) => `${file} — ${label(n)}`),
    );
    expect(bad).toEqual([]);
  });
});
