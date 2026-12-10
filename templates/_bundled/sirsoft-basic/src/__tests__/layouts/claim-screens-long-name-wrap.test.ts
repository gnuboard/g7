/**
 * @file claim-screens-long-name-wrap.test.ts
 * @description 신청(취소·반품·교환) 화면의 상품명·옵션명·사유 줄은 띄어쓰기 없는 긴 값도 칸 안에서 줄바꿈되거나 잘린다
 *
 * 상품명·옵션명은 255자까지 들어온다. 띄어쓰기·하이픈이 없는 영문·숫자는 브라우저가 스스로 줄을 바꾸지 않아, 줄바꿈·잘림
 * 지정이 없는 줄은 좁은 화면에서 칸 밖으로 나가 화면 전체에 가로 스크롤을 만든다(한글이나 `/`·`-` 가 든 값은 드러나지 않는다).
 * 신청 상세(회원·비회원이 같은 조각을 쓴다)·신청서 작성·신청 목록의 조각에서 이름을 찍는 줄마다 줄바꿈(`break-words`·`break-all`)
 * 또는 잘림(`truncate`·`line-clamp-*`) 지정이 있는지 본다. 굽기 산출(`.json`)을 본다 — 런타임이 읽는 계약이다.
 */

import { describe, it, expect } from 'vitest';
import detailClaimInfo from '../../../layouts/partials/mypage/claims/_detail_claim_info.json';
import applyComparison from '../../../layouts/partials/mypage/claims/_apply_comparison.json';
import detailItems from '../../../layouts/partials/mypage/claims/_detail_items.json';
import detailReason from '../../../layouts/partials/mypage/claims/_detail_reason.json';
import detailShipping from '../../../layouts/partials/mypage/claims/_detail_shipping.json';
import applyItems from '../../../layouts/partials/mypage/claims/_apply_items.json';
import applySummary from '../../../layouts/partials/mypage/claims/_apply_summary.json';
import claimList from '../../../layouts/partials/mypage/claims/_list.json';

type Node = Record<string, any>;

/** 길이를 알 수 없는 값을 찍는 바인딩 — 상품명·옵션명·교환 대상 옵션·추가옵션 이름, 직접 적은 신청 사유·반려 사유 */
const NAME_BINDING = /\b(product_name|product_option_name|option_name|new_option_label|option_label|new_additional_options|reason_detail|reject_reason)\b/;

/** 긴 값을 칸 안에 가두는 지정 */
const CONTAINED = /(^|\s)(break-words|break-all|truncate|line-clamp-\d+)(\s|$)/;

/**
 * 트리에서 이름 값을 글자로 찍는 노드를 모은다.
 *
 * @param node 탐색 시작 노드
 * @param found 누적 목록
 * @returns 이름을 찍는 노드 목록
 */
function nameNodes(node: unknown, found: Node[] = []): Node[] {
  if (Array.isArray(node)) {
    node.forEach((child) => nameNodes(child, found));
    return found;
  }
  if (node === null || typeof node !== 'object') return found;
  const current = node as Node;
  // 번역 키만 있는 라벨(`$t:…reject_reason`)은 값이 아니다 — 바인딩(`{{ }}`)이 든 글자만 본다
  if (typeof current.text === 'string' && current.text.includes('{{') && NAME_BINDING.test(current.text)) found.push(current);
  nameNodes(current.children, found);
  nameNodes(current.slots, found);
  return found;
}

/**
 * 노드의 기본·반응형 클래스 중 가두는 지정이 없는 것을 돌려준다.
 *
 * @param node 이름을 찍는 노드
 * @returns 지정이 빠진 클래스 문자열 목록(없으면 빈 배열)
 */
function uncontained(node: Node): string[] {
  const classes = [String(node.props?.className ?? '')];
  for (const variant of Object.values((node.responsive ?? {}) as Node)) {
    const className = (variant as Node)?.props?.className;
    if (typeof className === 'string') classes.push(className);
  }

  return classes.filter((className) => !CONTAINED.test(className));
}

const PARTIALS: Array<{ screen: string; name: string; layout: unknown; atLeast: number }> = [
  { screen: 'detail_items', name: '신청 상세 — 신청 상품', layout: detailItems, atLeast: 5 },
  { screen: 'detail_claim_info', name: '신청 상세 — 금액 비교', layout: detailClaimInfo, atLeast: 1 },
  { screen: 'apply_comparison', name: '신청서 작성 — 금액 비교', layout: applyComparison, atLeast: 1 },
  { screen: 'detail_reason', name: '신청 상세 — 사유', layout: detailReason, atLeast: 2 },
  { screen: 'detail_shipping', name: '신청 상세 — 배송', layout: detailShipping, atLeast: 4 },
  { screen: 'apply_items', name: '신청서 작성 — 상품 선택', layout: applyItems, atLeast: 3 },
  { screen: 'apply_summary', name: '신청서 작성 — 요약', layout: applySummary, atLeast: 1 },
  { screen: 'list', name: '신청 목록', layout: claimList, atLeast: 2 },
];

describe.each(PARTIALS)('$name', ({ layout, atLeast }) => {
  // @scenario screen=detail_items
  // @effects long_name_stays_inside_its_box
  // @scenario screen=detail_claim_info
  // @effects long_name_stays_inside_its_box
  // @scenario screen=apply_comparison
  // @effects long_name_stays_inside_its_box
  // @scenario screen=detail_reason
  // @effects long_name_stays_inside_its_box
  // @scenario screen=detail_shipping
  // @effects long_name_stays_inside_its_box
  // @scenario screen=apply_items
  // @effects long_name_stays_inside_its_box
  // @scenario screen=apply_summary
  // @effects long_name_stays_inside_its_box
  // @scenario screen=list
  // @effects long_name_stays_inside_its_box
  it('이름을 찍는 줄마다 줄바꿈 또는 잘림 지정이 있다', () => {
    const nodes = nameNodes(layout);

    // 검사가 아무것도 재지 않는 상태를 막는다 — 조각마다 이름 줄이 실제로 잡혀야 한다
    expect(nodes.length).toBeGreaterThanOrEqual(atLeast);
    expect(nodes.filter((node) => uncontained(node).length > 0).map((node) => node.text.slice(0, 60))).toEqual([]);
  });
});
