// e2e:allow 선택지 앞 그림은 표시 전용이라 이 렌더 시험이 DOM·클래스를 직접 단언한다. 실제 그림이 보이는지는 브라우저 실측으로 확인했다.
/**
 * @file Select.icon.test.tsx
 * @description Select 선택지 그림(`iconClass`) — 목록과 닫힌 상자 양쪽에서 라벨 앞에 국기 등을 그린다 (관리자 템플릿)
 *
 * 국가 선택 상자에 국기가 나오지 않던 문제(선택지가 글자만 그림)의 회귀 시험이다.
 */
import { describe, it, expect } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { Select } from '../Select';

const OPTIONS = [
  { value: '', label: '전체' },
  { value: 'KR', label: '대한민국', iconClass: 'fi fi-kr' },
  { value: 'US', label: '미국', description: '북아메리카', iconClass: 'fi fi-us' },
];

describe('Select 선택지 그림 (iconClass)', () => {
  // @scenario option=with_icon
  // @effects icon_drawn_before_label_in_list_and_trigger, icon_hidden_from_readers
  it('고른 값과 펼친 목록의 라벨 앞에 그림을 그리고, 읽기 프로그램에는 읽히지 않는다', () => {
    render(<Select options={OPTIONS} value="KR" onChange={() => {}} />);

    const trigger = screen.getByRole('button');
    const flag = trigger.querySelector('.fi.fi-kr');
    expect(flag).not.toBeNull();
    expect(flag?.getAttribute('aria-hidden')).toBe('true');
    expect(trigger.textContent).toBe('대한민국');

    fireEvent.click(trigger);
    const options = screen.getAllByRole('option');
    expect(options[1].querySelector('.fi.fi-kr')).not.toBeNull();
    // 설명이 있는 선택지도 라벨 앞에 그린다
    expect(options[2].querySelector('.fi.fi-us')).not.toBeNull();
    expect(document.querySelectorAll('.fi-kr')).toHaveLength(2);
  });

  // @scenario option=without_icon
  // @effects option_without_icon_unchanged
  it('그림이 없는 선택지는 종전처럼 글자만 그린다', () => {
    render(<Select options={OPTIONS} value="" onChange={() => {}} />);

    const trigger = screen.getByRole('button');
    expect(trigger.querySelector('.fi')).toBeNull();
    fireEvent.click(trigger);
    expect(screen.getAllByRole('option')[0].querySelector('.fi')).toBeNull();
    expect(screen.getAllByRole('option')[0].textContent).toBe('전체');
  });
});
