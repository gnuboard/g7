// e2e:allow 선택지 앞 그림은 표시 전용이라 이 렌더 시험이 DOM·클래스를 직접 단언한다. 실제 그림이 보이는지는 브라우저 실측으로 확인했다.
/**
 * @file SearchableDropdown.icon.test.tsx
 * @description 검색형 드롭다운의 선택지 그림(`iconClass`) — 회원 검색 필터 「국가」에 국기가 나오지 않던 문제의 회귀 시험
 */
import { describe, it, expect } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { SearchableDropdown } from '../SearchableDropdown';

const OPTIONS = [
  { value: 'KR', label: '대한민국', iconClass: 'fi fi-kr' },
  { value: 'US', label: '미국', iconClass: 'fi fi-us' },
];

describe('SearchableDropdown 선택지 그림 (iconClass)', () => {
  // @scenario option=dropdown_single
  // @effects dropdown_icon_in_list_and_trigger
  it('고른 값이 하나면 단추에도, 목록에서는 줄마다 그림을 그린다', async () => {
    const user = userEvent.setup();
    const { container } = render(<SearchableDropdown options={OPTIONS} value="KR" triggerLabel="국가" />);

    expect(container.querySelectorAll('.fi-kr')).toHaveLength(1);
    expect(container.querySelector('.fi-kr')?.getAttribute('aria-hidden')).toBe('true');

    await user.click(screen.getByText('대한민국'));
    expect(document.querySelectorAll('.fi-kr')).toHaveLength(2);
    expect(document.querySelectorAll('.fi-us')).toHaveLength(1);
  });

  // @scenario option=dropdown_none_or_many
  // @effects dropdown_trigger_without_icon_when_not_single
  it('고른 값이 없거나 여럿이면 단추에 그림을 그리지 않는다', () => {
    const { container, rerender } = render(<SearchableDropdown options={OPTIONS} triggerLabel="국가" />);
    expect(container.querySelector('.fi')).toBeNull();

    rerender(<SearchableDropdown options={OPTIONS} multiple value={['KR', 'US']} triggerLabel="국가" />);
    expect(container.querySelector('.fi')).toBeNull();
  });
});
