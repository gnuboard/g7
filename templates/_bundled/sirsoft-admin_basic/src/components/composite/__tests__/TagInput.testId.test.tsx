/**
 * @file TagInput.testId.test.tsx
 * @description TagInput 은 레이아웃이 준 `data-testid` 를 바깥 상자에 단다 — 멀티·싱글, 만들기 가능·불가 네 갈래 모두.
 *
 * 레이아웃 6곳(게시판 그룹 폼 등)이 `data-testid` 를 줬지만 DOM 에 닿지 않아 E2E 가 그 이름으로 찾지 못했다(게시판 그룹 부채 E24).
 */
import { describe, it, expect } from 'vitest';
import { render } from '@testing-library/react';
import { TagInput } from '../TagInput';

describe('TagInput data-testid', () => {
  // @scenario area=with_test_id
  /** @effects tag_input_forwards_test_id */
  it.each([
    ['멀티', { isMulti: true, creatable: false }],
    ['멀티 + 만들기', { isMulti: true, creatable: true }],
    ['싱글', { isMulti: false, creatable: false }],
    ['싱글 + 만들기', { isMulti: false, creatable: true }],
  ])('%s — 바깥 상자에 시험 식별자가 달린다', (_label, props) => {
    const { container } = render(
      <TagInput value={[]} options={[{ value: 1, label: '하나' }]} onChange={() => {}} data-testid="tag-input-probe" {...props} />,
    );
    const root = container.querySelector('[data-testid="tag-input-probe"]');
    expect(root).not.toBeNull();
    expect(root).toBe(container.firstElementChild);
  });

  // @scenario area=without_test_id
  /** @effects tag_input_omits_absent_test_id */
  it('주지 않으면 달지 않는다', () => {
    const { container } = render(<TagInput value={[]} options={[]} onChange={() => {}} />);
    expect(container.querySelector('[data-testid]')).toBeNull();
  });
});
