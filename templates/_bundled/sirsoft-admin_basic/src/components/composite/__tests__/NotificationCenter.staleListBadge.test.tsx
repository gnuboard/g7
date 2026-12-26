import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup } from '@testing-library/react';
import { NotificationCenter } from '../NotificationCenter';

/**
 * 종 숫자는 서버가 알려 준 안 읽은 수를 따른다.
 *
 * 읽음 처리 뒤 숫자만 다시 받는 화면에서는 종 목록이 옛것이다. 0 을 「값 없음」으로 보고 옛 목록을 세면
 * 모두 읽었는데도 숫자가 남는다.
 */
const staleList = [
  { id: 'n1', title: '제목 1', message: '본문', time: '1분 전', read: false },
  { id: 'n2', title: '제목 2', message: '본문', time: '2분 전', read: false },
];

describe('종 숫자와 옛 목록', () => {
  afterEach(cleanup);

  /**
   * @effects bell_badge_follows_server_count_when_zero
   */
  it('안 읽은 수가 0 이면 목록에 안 읽은 줄이 남아 있어도 숫자를 그리지 않는다', () => {
    const { container, rerender } = render(<NotificationCenter notifications={staleList} unreadCount={2} />);
    expect(container.textContent).toContain('2');

    rerender(<NotificationCenter notifications={staleList} unreadCount={0} />);
    expect(container.textContent).not.toContain('2');
  });

  /**
   * @effects bell_badge_counts_list_without_server_count
   */
  it('안 읽은 수를 받지 않은 화면에서는 목록에서 센다', () => {
    const { container } = render(<NotificationCenter notifications={staleList} />);
    expect(container.textContent).toContain('2');
  });
});
