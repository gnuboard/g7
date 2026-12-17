/**
 * 사용자 템플릿 ConfirmDialog — 폼 안에서 띄운 확인 창(첨부 삭제 확인)이 그 폼을 제출하지 않는지 잠근다.
 *
 * 글 수정 화면의 업로더는 폼 안에 확인 창을 그린다. 단추에 type 이 없으면 브라우저 기본값이 submit 이라,
 * 파일 삭제를 확인하는 순간 폼이 제출돼 화면이 새로 열리고 저장하지 않은 글이 사라진다.
 */
import { describe, it, expect, vi } from 'vitest';
import { render } from '@testing-library/react';
import { ConfirmDialog } from '../ConfirmDialog';

describe('ConfirmDialog (sirsoft-basic)', () => {
  const mockProps = {
    isOpen: true,
    onClose: vi.fn(),
    title: '삭제 확인',
    message: '정말 이 항목을 삭제하시겠습니까?',
    onConfirm: vi.fn(),
  };

  // @scenario component=confirm_dialog
  // @effects confirm_dialog_buttons_do_not_submit_enclosing_form
  it('폼 안에서 열려도 취소·확인·닫기 단추가 그 폼을 제출하지 않음', () => {
    const onSubmit = vi.fn((e: { preventDefault: () => void }) => e.preventDefault());
    const { container } = render(
      <form onSubmit={onSubmit}>
        <ConfirmDialog {...mockProps} />
      </form>
    );

    const buttons = Array.from(container.ownerDocument.querySelectorAll('button'));
    expect(buttons).toHaveLength(3);
    buttons.forEach((button) => button.click());
    expect(onSubmit).not.toHaveBeenCalled();
  });
});
