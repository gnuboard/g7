/**
 * 사용자 정의 Select — 목록 폭이 트리거 폭에 갇히지 않기
 *
 * 회귀: 포털 목록 폭을 트리거 폭에 고정해, 폭을 정하지 않은 상태 고르기(마이페이지 개인결제 `w-auto` 등)가 고른 값 글자폭으로
 * 줄면 항목이 「입금 / 대기」처럼 꺾였다. 상품 목록 정렬·리뷰 별점·게시판 검색 구분도 같은 부품이라 함께 깨졌다.
 * 관리자 템플릿 Select 와 같은 규칙 — 트리거 폭이 하한, 내용 폭(max-content), 상한 max(트리거, 320px)·화면 여유 —
 * 에 더해, 오른쪽 끝에 붙은 트리거는 트리거 오른쪽 끝에 맞춰 왼쪽으로 펼친다(오른쪽 여유만 쓰면 모바일에서 다시 갇힌다).
 *
 * 축 요약(마커 아님 — 평문): trigger_position 세 가지, 시험 하나가 값 하나를 잰다
 * 효과 요약(마커 아님 — 평문, 시험별 표식에 있음): dropdown_width_not_locked_to_trigger, dropdown_stays_in_viewport
 */
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, fireEvent, cleanup } from '@testing-library/react';
import { Select } from '../Select';

const OPTIONS = [
  { value: '', label: '전체 상태' },
  { value: 'waiting_deposit', label: '입금 대기' },
  { value: 'partial_refunded', label: '부분 환불' },
];

const rectOf = (left: number, width: number) =>
  ({ top: 100, bottom: 130, left, right: left + width, width, height: 30, x: left, y: 100, toJSON: () => ({}) }) as DOMRect;

function openWithTriggerRect(rect: DOMRect) {
  const spy = vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue(rect);
  render(<Select aria-label="상태" options={OPTIONS} value="waiting_deposit" onChange={() => {}} className="w-auto px-3 py-2 bg-white" />);
  fireEvent.click(screen.getByRole('button', { name: /상태/ }));
  const listbox = screen.getByRole('listbox');
  spy.mockRestore();
  return listbox;
}

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

describe('Select — 목록 폭', () => {
  /**
   * @scenario trigger_position=left_with_room
   * @effects dropdown_width_not_locked_to_trigger
   */
  it('좁은 트리거라도 목록은 트리거 폭을 하한으로 내용 폭만큼 넓어지고 상한은 320px 이다', () => {
    const listbox = openWithTriggerRect(rectOf(40, 102));

    expect(listbox.style.width).toBe('max-content');
    expect(listbox.style.minWidth).toBe('102px');
    expect(listbox.style.maxWidth).toBe('320px');
    expect(listbox.style.left).toBe('40px');
    expect(listbox.style.right).toBe('');
  });

  /**
   * @scenario trigger_position=right_edge
   * @effects dropdown_width_not_locked_to_trigger, dropdown_stays_in_viewport
   */
  it('오른쪽 끝에 붙은 트리거는 트리거 오른쪽 끝에 맞춰 왼쪽으로 펼쳐 트리거 폭에 갇히지 않는다', () => {
    // jsdom 뷰포트 1024 — 트리거 922~1016: 오른쪽 여유 94 < 320, 왼쪽 여유 1008 → 오른쪽 맞춤, 상한 320
    const listbox = openWithTriggerRect(rectOf(922, 94));

    expect(listbox.style.right).toBe(`${window.innerWidth - 1016}px`);
    expect(listbox.style.left).toBe('');
    expect(listbox.style.minWidth).toBe('94px');
    expect(listbox.style.maxWidth).toBe('320px');
  });

  /**
   * @scenario trigger_position=wider_than_cap
   * @effects dropdown_width_not_locked_to_trigger
   */
  it('트리거가 상한보다 넓으면 목록 폭은 트리거 폭과 같다', () => {
    const listbox = openWithTriggerRect(rectOf(16, 400));

    expect(listbox.style.minWidth).toBe('400px');
    expect(listbox.style.maxWidth).toBe('400px');
    expect(listbox.style.left).toBe('16px');
  });
});
