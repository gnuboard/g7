// e2e:allow 반복·표 칸 번역 경로 단위 잠금 — 화면은 관리자 주문·클레임 상세와 쿠폰 목록에서 구·신 번들로 실측했다.
/**
 * 반복·표 칸에서 글자와 섞인 `raw:` 값은 번역하지 않는다 (engine-v1.103.0)
 *
 * 단발 렌더(DynamicRenderer)는 섞인 `raw:` 도 그 구간만 번역에서 빼는데, 반복 렌더(renderItemChildren)는 끼워 넣은 글자
 * 전체를 번역했다. 관리자 주문·클레임 표에서 구매자가 쓴 추가 입력이 다른 문구로 바뀌었다.
 */
import React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { renderItemChildren } from '../RenderHelpers';
import { ComponentRegistry } from '../../ComponentRegistry';
import { DataBindingEngine } from '../../DataBindingEngine';
import { TranslationEngine } from '../../TranslationEngine';

const Probe: React.FC<{ value?: any; children?: React.ReactNode }> = ({ value, children }) => (
  <span data-testid="probe" data-json={JSON.stringify(value ?? null)}>
    {children}
  </span>
);

describe('renderItemChildren — 글자와 섞인 raw: 값', () => {
  let bindingEngine: DataBindingEngine;
  let translationEngine: TranslationEngine;

  beforeEach(() => {
    (ComponentRegistry.getInstance() as any).registry = {
      Probe: { component: Probe, metadata: { name: 'Probe', type: 'basic' } },
    };
    bindingEngine = new DataBindingEngine();
    translationEngine = new TranslationEngine();
    (translationEngine as any).translations.set('test-template:ko', {
      shop: { unit: '개', draft: '비공개' },
      admin: { count_suffix: '건', vendor: '제공: {vendor}' },
    });
  });

  /**
   * 항목 하나를 반복 렌더 경로로 그린다.
   *
   * @param children 항목 정의
   * @param item 항목 데이터
   * @returns 렌더 결과
   */
  const renderItems = (children: any[], item: Record<string, any>) =>
    render(
      <>
        {renderItemChildren(children, item, { Probe }, 'test', {
          translationContext: { templateId: 'test-template', locale: 'ko' },
          bindingEngine,
          translationEngine,
          actionDispatcher: { createHandler: () => vi.fn() } as any,
        })}
      </>,
    );

  // @scenario place=repeat_mixed_text
  // @effects mixed_raw_text_kept_in_repeat
  it.each([
    ['앞뒤 글자와 섞인 값', '({{raw:row.typed}})', '($t:shop.unit)'],
    ['문구와 섞인 값 — 바깥 문구만 번역한다', '{{raw:row.typed}} 3$t:admin.count_suffix', '$t:shop.unit 3건'],
    ['raw 와 일반 바인딩이 섞인 값 — 일반 바인딩만 번역한다', '{{row.label}}{{raw:row.typed}}', '비공개$t:shop.unit'],
    ['문구 인자에 든 값', '합계 $t:admin.vendor|vendor={{raw:row.typed}}', '합계 제공: $t:shop.unit'],
    ['데이터에 든 식은 계산하지 않는다', '({{raw:row.formula}}) {{row.formula}}', '($t:admin.vendor|vendor={{row.secret}}) 제공: {{row.secret}}'],
  ])('글자와 섞인 raw: 구간은 번역하지 않는다 — %s', (_name, text, expected) => {
    const view = renderItems(
      [{ id: 'p', type: 'basic', name: 'Probe', text, props: { value: text } }],
      { row: { typed: '$t:shop.unit', label: '$t:shop.draft', formula: '$t:admin.vendor|vendor={{row.secret}}', secret: '비밀' } },
    );
    const probe = screen.getByTestId('probe');
    expect(probe.textContent).toBe(expected);
    expect(JSON.parse(probe.getAttribute('data-json')!)).toBe(expected);
    view.unmount();
  });
});
