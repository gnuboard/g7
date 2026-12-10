// e2e:allow 단위 회귀 시험 파일 — 서버 검색 결과가 라벨에 검색어를 안 담은 경우의 표시 계약. 라이브는 게시판 수정 > 권한 설정 > 게시판 관리자 칸 실측.
import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { TagInput, TagOption } from '../TagInput';

/**
 * 서버가 검색하는 칸(`onInputChange` 로 API 를 부르는 칸)은 서버가 돌려준 후보를 그대로 보여야 한다.
 *
 * 회원 검색 API 는 이름·닉네임·이메일·휴대폰·전화·식별자로 찾지만 선택지 라벨은 「이름 (이메일)」뿐이다.
 * react-select 기본 필터가 라벨로 한 번 더 거르면, 닉네임·휴대폰으로 찾은 회원이 응답에는 있는데
 * 화면에는 「검색 결과가 없습니다」로 나온다(2026-12-08 실측 — 게시판 수정 > 권한 설정 > 게시판 관리자 칸,
 * 검색어 `u1r6member` → 200·1건, 메뉴 0건).
 *
 * 응답은 검색어를 친 **뒤에** 온다(서버 2~3초 실측). 그래서 시험도 입력한 다음 새 선택지로 다시 그린다.
 */

const member: TagOption = { value: 'uuid-1', label: 'u1-r6 회원 (u1-r6-member@example.test)' };
const admin: TagOption = { value: 'uuid-admin', label: '관리자 (admin@example.test)' };
const tester: TagOption = { value: 'uuid-tester', label: '시험 관리자 (tester@example.test)' };

describe('TagInput — 서버 검색 칸', () => {
  // @scenario area=server_search
  /** @effects tag_input_server_search_shows_all_results */
  it('onInputChange 가 있으면 라벨에 검색어가 없는 서버 결과도 선택지로 보인다', async () => {
    const user = userEvent.setup();
    const props = { value: [], onChange: vi.fn(), onInputChange: vi.fn(), isMulti: true, creatable: false };
    const { rerender } = render(<TagInput {...props} options={[]} />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, 'u1r6member');
    rerender(<TagInput {...props} options={[member]} />);

    expect(await screen.findByText(member.label)).toBeTruthy();
  });

  // @scenario area=server_search_selected
  /** @effects tag_input_server_search_filters_selected_by_label */
  it('서버 검색 칸에서도 이미 고른 항목은 라벨로 거른다 — 검색어와 무관하게 늘 뜨지 않는다', async () => {
    const user = userEvent.setup();
    const props = { value: ['uuid-admin'], onChange: vi.fn(), onInputChange: vi.fn(), isMulti: true, creatable: false };
    const { rerender } = render(<TagInput {...props} options={[admin]} />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, 'u1r6member');
    rerender(<TagInput {...props} options={[admin, member]} />);

    expect(await screen.findByText(member.label)).toBeTruthy();
    expect(screen.queryByRole('option', { name: /admin@example\.test/ })).toBeNull();
  });

  // @scenario area=server_search_pending
  /** @effects tag_input_server_search_hides_stale_results */
  it('새 검색어의 결과가 오기 전에는 이전 검색 결과를 그대로 보이지 않는다', async () => {
    const user = userEvent.setup();
    const props = { value: [], onChange: vi.fn(), onInputChange: vi.fn(), isMulti: true, creatable: false };
    const { rerender } = render(<TagInput {...props} options={[]} />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, '관리자');
    rerender(<TagInput {...props} options={[tester]} />); // 「관리자」 검색 결과 도착
    expect(await screen.findByText(tester.label)).toBeTruthy();

    await user.clear(input);
    await user.type(input, 'zzzz'); // 새 검색 — 응답 전
    expect(screen.queryByText(tester.label)).toBeNull();

    rerender(<TagInput {...props} options={[]} />); // 「zzzz」 응답: 0건
    expect(screen.queryByText(tester.label)).toBeNull();
  });

  // 실제 화면에서는 요청이 시작될 때 부모가 다시 그려지면서 선택지 배열이 **내용은 같고 참조만 새로** 온다.
  // 참조가 바뀐 것을 「새 결과 도착」으로 읽으면 그 순간 이전 결과가 다시 보인다(응답이 수 초 걸리는 서버에서 실측).
  // 그래서 레이아웃이 「지금 선택지가 어느 검색어의 결과인지」(`searchResultsFor`)를 함께 준다.
  const reader: TagOption = { value: 'uuid-reader', label: 'QA reader (reader@example.test)' };
  const termProps = { value: [], onChange: vi.fn(), onInputChange: vi.fn(), isMulti: true, creatable: false, noOptionsMessage: '검색 결과가 없습니다' };

  // @scenario area=server_search_pending_first
  /** @effects tag_input_server_search_shows_loading_until_results */
  it('첫 검색 — 응답 전에는 「없음」이 아니라 받는 중으로 보이고, 0건 응답이 온 뒤에야 「없음」이다', async () => {
    const user = userEvent.setup();
    const { rerender } = render(<TagInput {...termProps} options={[]} searchResultsFor="" />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, 'zznone');
    rerender(<TagInput {...termProps} options={[]} searchResultsFor="" />); // 요청 시작 — 참조만 새 배열

    expect(screen.queryByText('검색 결과가 없습니다')).toBeNull();
    expect(document.querySelector('.tag-input__menu-notice--loading')).not.toBeNull();

    rerender(<TagInput {...termProps} options={[]} searchResultsFor="zznone" />); // 응답: 0건
    expect(await screen.findByText('검색 결과가 없습니다')).toBeTruthy();
    expect(document.querySelector('.tag-input__menu-notice--loading')).toBeNull();
  });

  // @scenario area=server_search_pending_rerender
  /** @effects tag_input_server_search_hides_stale_results */
  it('새 검색어의 응답 전에 부모가 다시 그려져도 이전 검색 결과를 보이지 않는다', async () => {
    const user = userEvent.setup();
    const { rerender } = render(<TagInput {...termProps} options={[]} searchResultsFor="" />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, 'qard');
    rerender(<TagInput {...termProps} options={[{ ...reader }]} searchResultsFor="qard" />); // 「qard」 응답
    expect(await screen.findByText(reader.label)).toBeTruthy();

    await user.clear(input);
    expect(screen.queryByText(reader.label), '검색어를 지웠는데 앞 검색의 결과가 남았다').toBeNull();

    await user.type(input, 'zznone');
    rerender(<TagInput {...termProps} options={[{ ...reader }]} searchResultsFor="qard" />); // 요청 시작 — 내용 같은 새 배열
    expect(screen.queryByText(reader.label), '응답 전에 이전 검색 결과가 보인다 — 누르면 검색어와 무관한 사람이 골라진다').toBeNull();
    expect(screen.queryByText('검색 결과가 없습니다')).toBeNull();
    expect(document.querySelector('.tag-input__menu-notice--loading')).not.toBeNull();

    rerender(<TagInput {...termProps} options={[]} searchResultsFor="zznone" />); // 「zznone」 응답: 0건
    expect(await screen.findByText('검색 결과가 없습니다')).toBeTruthy();
  });

  // @scenario area=server_search_late_response
  /** @effects tag_input_server_search_ignores_late_older_response */
  it('앞 검색어의 응답이 늦게 와도 지금 검색어의 결과를 덮지 않는다', async () => {
    const user = userEvent.setup();
    const { rerender } = render(<TagInput {...termProps} options={[]} searchResultsFor="" />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, 'qard');
    rerender(<TagInput {...termProps} options={[{ ...reader }]} searchResultsFor="qard" />); // 지금 검색어의 응답
    rerender(<TagInput {...termProps} options={[{ ...tester }, { ...admin }]} searchResultsFor="qa" />); // 앞 검색어(「qa」)의 늦은 응답

    expect(await screen.findByText(reader.label)).toBeTruthy();
    expect(screen.queryByText(tester.label)).toBeNull();
    expect(screen.queryByText(admin.label)).toBeNull();
  });

  // @scenario area=server_search_selected
  /** @effects tag_input_server_search_filters_selected_by_label */
  it('검색어를 함께 받는 칸에서도 결과는 라벨과 무관하게 보이고 고른 항목은 라벨로 거른다', async () => {
    const user = userEvent.setup();
    const props = { ...termProps, value: ['uuid-admin'] };
    const { rerender } = render(<TagInput {...props} options={[admin]} searchResultsFor="" />);

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, 'u1r6member');
    rerender(<TagInput {...props} options={[admin, member]} searchResultsFor="u1r6member" />);

    expect(await screen.findByText(member.label)).toBeTruthy();
    expect(screen.queryByRole('option', { name: /admin@example\.test/ })).toBeNull();
  });

  // @scenario area=filter
  /** @effects tag_input_local_filter_without_server_search */
  it('onInputChange 가 없으면 지금처럼 라벨로 거른다', async () => {
    const user = userEvent.setup();

    render(
      <TagInput
        value={[]}
        options={[member, admin]}
        onChange={vi.fn()}
        isMulti
        creatable={false}
      />
    );

    const input = screen.getByRole('combobox');
    await user.click(input);
    await user.type(input, '관리자');

    expect(await screen.findByText(admin.label)).toBeTruthy();
    expect(screen.queryByText(member.label)).toBeNull();
  });
});
