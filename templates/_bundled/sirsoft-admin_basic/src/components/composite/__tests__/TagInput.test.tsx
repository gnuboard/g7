import { describe, it, expect, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { TagInput, TagOption } from '../TagInput';

const mockOptions: TagOption[] = [
  { value: 'as', label: 'A/S', count: 5 },
  { value: 'return', label: '반품', count: 0 },
  { value: 'exchange', label: '교환', count: 3 },
  { value: 'delivery', label: '배송', count: 12 },
];

const roleOptions: TagOption[] = [
  { value: '1', label: '회원' },
  { value: '2', label: '콘텐츠 관리자' },
  { value: '3', label: '마케팅 담당자' },
  { value: '4', label: '운영자' },
];

describe('TagInput 컴포넌트', () => {
  describe('기본 렌더링', () => {
    // @scenario area=render
    // @effects tag_input_renders_values_and_counts
    it('컴포넌트가 렌더링된다', () => {
      const { container } = render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={() => {}}
        />
      );
      expect(container.querySelector('.tag-input__control')).toBeTruthy();
    });

    // @scenario area=render
    // @effects tag_input_renders_values_and_counts
    it('placeholder가 표시된다', () => {
      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={() => {}}
          placeholder="분류 검색..."
        />
      );
      expect(screen.getByText('분류 검색...')).toBeTruthy();
    });

    // @scenario area=render
    // @effects tag_input_renders_values_and_counts
    it('선택된 값이 태그로 표시된다', () => {
      render(
        <TagInput
          value={['as', 'return']}
          options={mockOptions}
          onChange={() => {}}
        />
      );
      expect(screen.getByText('A/S')).toBeTruthy();
      expect(screen.getByText('반품')).toBeTruthy();
    });

    // @scenario area=render
    // @effects tag_input_renders_values_and_counts
    it('count가 있는 옵션은 count가 표시된다', () => {
      render(
        <TagInput
          value={['as']}
          options={mockOptions}
          onChange={() => {}}
        />
      );
      expect(screen.getByText('(5)')).toBeTruthy();
    });
  });

  describe('비활성화 상태', () => {
    // @scenario area=disabled
    // @effects tag_input_disabled_blocks_input
    it('disabled prop이 적용된다', () => {
      const { container } = render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={() => {}}
          disabled={true}
        />
      );
      const control = container.querySelector('.tag-input__control');
      expect(control?.className).toContain('tag-input__control--is-disabled');
    });
  });

  describe('onChange 콜백', () => {
    // @scenario area=on_change
    // @effects tag_input_selection_calls_on_change
    it('옵션 선택 시 onChange가 호출된다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
        />
      );

      // input에 포커스
      const input = screen.getByRole('combobox');
      await user.click(input);

      // 옵션 선택
      const option = await screen.findByText('A/S');
      await user.click(option);

      // TagInput은 템플릿 엔진용 가짜 이벤트 객체를 전달함
      expect(handleChange).toHaveBeenCalled();
      const callArg = handleChange.mock.calls[0][0];
      expect(callArg.target).toEqual({ value: ['as'] });
      expect(callArg.currentTarget).toEqual({ value: ['as'] });
      expect(typeof callArg.preventDefault).toBe('function');
      expect(typeof callArg.stopPropagation).toBe('function');
    });
  });

  describe('메뉴 포탈 z-index', () => {
    // 회귀(게시판 설정 일괄 적용 화면 결함): react-select 는 menuPortal 에
    // zIndex:1 을 인라인 스타일로 강제 주입하며, 이는 Tailwind classNames
    // 보다 우선 적용된다. styles.menuPortal 오버라이드가 없으면 드롭다운이
    // sticky 하단 버튼바(z-10) 등 낮은 요소에도 가려질 수 있었다.
    // @scenario area=menu_portal
    // @effects tag_input_menu_portal_above_sticky
    it('메뉴 포탈이 sticky 요소보다 높은 z-index를 인라인 스타일로 갖는다', async () => {
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={() => {}}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      await screen.findByText('A/S');

      const portal = document.body.querySelector('.tag-input__menu-portal') as HTMLElement | null;
      expect(portal).toBeTruthy();
      // react-select(emotion)는 zIndex 를 style 속성이 아닌 생성된 CSS 클래스로 적용하므로
      // getComputedStyle 로 확인해야 한다 (element.style.zIndex 는 항상 빈 값).
      expect(Number(getComputedStyle(portal!).zIndex)).toBeGreaterThanOrEqual(9999);
    });
  });

  describe('선택지별 variant', () => {
    // 결제수단 필터: 켜진 수단 blue·꺼진 수단 gray 를 선택지에 실어 메뉴 행 글자와 고른 칩이 같은 색으로 갈린다.
    const methodOptions: TagOption[] = [
      { value: 'card', label: '신용카드', variant: 'blue' },
      { value: 'vbank', label: '가상계좌 (꺼짐)', variant: 'gray' },
      { value: 'plain', label: '색 없음' },
    ];

    // @scenario area=option_variant
    // @effects tag_input_option_variant_colors_chip
    it('고른 칩은 선택지의 variant 색을 쓰고, 없으면 defaultVariant, tagVariants 가 있으면 그것이 우선한다', () => {
      const { container, rerender } = render(
        <TagInput value={['card', 'vbank', 'plain']} options={methodOptions} onChange={() => {}} isMulti defaultVariant="purple" />
      );
      const chips = Array.from(container.querySelectorAll('.tag-input__multi-value')) as HTMLElement[];
      expect(chips).toHaveLength(3);
      expect(chips[0].className).toContain('bg-blue-100');
      expect(chips[1].className).toContain('bg-gray-100');
      expect(chips[2].className).toContain('bg-purple-100');

      rerender(
        <TagInput value={['card', 'vbank']} options={methodOptions} onChange={() => {}} isMulti tagVariants={{ vbank: 'red' }} />
      );
      const after = Array.from(container.querySelectorAll('.tag-input__multi-value')) as HTMLElement[];
      expect(after[1].className).toContain('bg-red-100');
    });

    // @scenario area=option_variant
    // @effects tag_input_option_variant_colors_menu_label
    it('메뉴 행 이름 글자는 선택지의 variant 색이고, variant 가 없는 행은 종전 그대로다', async () => {
      const user = userEvent.setup();
      render(<TagInput value={[]} options={methodOptions} onChange={() => {}} isMulti />);
      await user.click(screen.getByRole('combobox'));

      expect((await screen.findByText('신용카드')).className).toContain('text-blue-700');
      expect(screen.getByText('가상계좌 (꺼짐)').className).toContain('text-gray-600');
      const plain = screen.getByText('색 없음');
      expect(plain.className).toBe('text-[13px]');
    });
  });

  describe('onBeforeRemove 콜백', () => {
    // @scenario area=before_remove
    // @effects tag_input_before_remove_guards_removal
    it('onBeforeRemove가 true를 반환하면 삭제된다', async () => {
      const handleChange = vi.fn();
      const handleBeforeRemove = vi.fn().mockReturnValue(true);
      const user = userEvent.setup();

      render(
        <TagInput
          value={['return']}
          options={mockOptions}
          onChange={handleChange}
          onBeforeRemove={handleBeforeRemove}
        />
      );

      // 삭제 버튼 클릭
      const removeButton = screen.getByRole('button', { name: /remove/i });
      await user.click(removeButton);

      expect(handleBeforeRemove).toHaveBeenCalled();
      // TagInput은 템플릿 엔진용 가짜 이벤트 객체를 전달함
      expect(handleChange).toHaveBeenCalled();
      const callArg = handleChange.mock.calls[0][0];
      expect(callArg.target).toEqual({ value: [] });
      expect(callArg.currentTarget).toEqual({ value: [] });
      expect(typeof callArg.preventDefault).toBe('function');
      expect(typeof callArg.stopPropagation).toBe('function');
    });

    // @scenario area=before_remove
    // @effects tag_input_before_remove_guards_removal
    it('onBeforeRemove가 string을 반환하면 삭제되지 않고 alert 표시', async () => {
      const handleChange = vi.fn();
      const handleBeforeRemove = vi.fn().mockReturnValue('삭제할 수 없습니다.');
      // happy-dom에서 window.alert가 undefined일 수 있으므로 직접 정의
      const originalAlert = window.alert;
      window.alert = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={['as']}
          options={mockOptions}
          onChange={handleChange}
          onBeforeRemove={handleBeforeRemove}
        />
      );

      // 삭제 버튼 클릭
      const removeButton = screen.getByRole('button', { name: /remove/i });
      await user.click(removeButton);

      expect(handleBeforeRemove).toHaveBeenCalled();
      expect(window.alert).toHaveBeenCalledWith('삭제할 수 없습니다.');
      expect(handleChange).not.toHaveBeenCalled();

      window.alert = originalAlert;
    });
  });

  describe('Creatable 모드', () => {
    // @scenario area=creatable
    // @effects tag_input_creates_new_option
    it('creatable 모드에서 새 옵션을 생성할 수 있다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
          creatable={true}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '새분류');

      // 새 옵션 생성 버튼이 표시되는지 확인
      // formatCreateLabel 기본 동작: 문장 키 common.tag_input.create_label(번역이 없으면 「Add {값}」)
      await waitFor(() => {
        expect(screen.getByText('새분류')).toBeTruthy();
        expect(screen.getByText('Add')).toBeTruthy();
      });
    });

    // @scenario area=creatable
    // @effects tag_input_creates_new_option
    it('onCreateOption 콜백이 호출된다', async () => {
      const handleChange = vi.fn();
      const handleCreate = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
          creatable={true}
          onCreateOption={handleCreate}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '새분류');

      // 새 옵션 생성 클릭 - strong 태그 안에 텍스트가 있으므로 getByText로 찾음
      const createOption = await screen.findByText('Add');
      await user.click(createOption);

      expect(handleCreate).toHaveBeenCalledWith('새분류');
      // TagInput은 템플릿 엔진용 가짜 이벤트 객체를 전달함
      expect(handleChange).toHaveBeenCalled();
      const callArg = handleChange.mock.calls[0][0];
      expect(callArg.target).toEqual({ value: ['새분류'] });
      expect(callArg.currentTarget).toEqual({ value: ['새분류'] });
      expect(typeof callArg.preventDefault).toBe('function');
      expect(typeof callArg.stopPropagation).toBe('function');
    });
  });

  describe('Select Only 모드 (역할)', () => {
    // @scenario area=select_only
    // @effects tag_input_select_only_blocks_creation
    it('creatable=false일 때 새 옵션 생성 불가', async () => {
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={roleOptions}
          onChange={() => {}}
          creatable={false}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '새역할');

      // 새 옵션 생성 버튼이 없어야 함
      await waitFor(() => {
        expect(screen.queryByText(/추가/)).toBeNull();
      });
    });
  });

  describe('maxItems 제한', () => {
    // @scenario area=max_items
    // @effects tag_input_max_items_enforced
    it('maxItems 이상 선택 불가', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={['as', 'return']}
          options={mockOptions}
          onChange={handleChange}
          maxItems={2}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      // 세 번째 옵션 선택 시도
      const option = await screen.findByText('교환');
      await user.click(option);

      // onChange가 호출되지 않아야 함 (이미 2개 선택됨)
      expect(handleChange).not.toHaveBeenCalled();
    });
  });

  describe('검색 필터링', () => {
    // @scenario area=filter
    // @effects tag_input_filters_options_by_input
    it('입력 시 옵션이 필터링된다', async () => {
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={() => {}}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);
      await user.type(input, 'A/S');

      // A/S만 표시되어야 함
      await waitFor(() => {
        expect(screen.getByText('A/S')).toBeTruthy();
        expect(screen.queryByText('반품')).toBeNull();
      });
    });
  });

  describe('접근성', () => {
    // @scenario area=a11y_role
    // @effects tag_input_has_combobox_role
    it('combobox role이 있다', () => {
      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={() => {}}
        />
      );
      expect(screen.getByRole('combobox')).toBeTruthy();
    });
  });

  describe('구분자 기반 자동 태그 분리', () => {
    // @scenario area=delimiter
    // @effects tag_input_delimiter_splits_tags
    it('쉼표 입력 시 자동으로 태그가 분리된다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={[]}
          onChange={handleChange}
          creatable={true}
          delimiters={[',']}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '블루,레드,');

      // 쉼표 입력 시 자동으로 태그가 생성되어야 함
      await waitFor(() => {
        expect(handleChange).toHaveBeenCalled();
        const lastCall = handleChange.mock.calls[handleChange.mock.calls.length - 1][0];
        expect(lastCall.target.value).toContain('블루');
      });
    });

    // @scenario area=delimiter
    // @effects tag_input_delimiter_splits_tags
    it('커스텀 구분자로 태그가 분리된다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={[]}
          onChange={handleChange}
          creatable={true}
          delimiters={[',', ';']}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '옵션1;');

      await waitFor(() => {
        expect(handleChange).toHaveBeenCalled();
        const lastCall = handleChange.mock.calls[handleChange.mock.calls.length - 1][0];
        expect(lastCall.target.value).toContain('옵션1');
      });
    });

    // @scenario area=delimiter
    // @effects tag_input_delimiter_splits_tags
    it('중복 태그는 추가되지 않는다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={['블루']}
          options={[]}
          onChange={handleChange}
          creatable={true}
          delimiters={[',']}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '블루,');

      // 약간의 지연 후에도 onChange가 호출되지 않아야 함 (중복)
      await new Promise(resolve => setTimeout(resolve, 100));

      // 중복이므로 onChange가 호출되지 않거나, 호출되어도 값이 변하지 않아야 함
      if (handleChange.mock.calls.length > 0) {
        const lastCall = handleChange.mock.calls[handleChange.mock.calls.length - 1][0];
        // 중복 추가 시 배열에 블루가 1개만 있어야 함
        expect(lastCall.target.value.filter((v: string) => v === '블루').length).toBe(1);
      }
    });

    // @scenario area=delimiter
    // @effects tag_input_delimiter_splits_tags
    it('creatable=false일 때는 구분자가 동작하지 않는다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
          creatable={false}
          delimiters={[',']}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '새항목,');

      // creatable=false이므로 구분자로 태그 생성 불가
      await new Promise(resolve => setTimeout(resolve, 100));
      expect(handleChange).not.toHaveBeenCalled();
    });

    // @scenario area=delimiter
    // @effects tag_input_delimiter_splits_tags
    it('maxItems 제한이 구분자 입력에도 적용된다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={['기존값']}
          options={[]}
          onChange={handleChange}
          creatable={true}
          delimiters={[',']}
          maxItems={2}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '새값1,새값2,새값3,');

      await waitFor(() => {
        expect(handleChange).toHaveBeenCalled();
        const lastCall = handleChange.mock.calls[handleChange.mock.calls.length - 1][0];
        // maxItems=2이고 기존값이 1개이므로 1개만 추가 가능
        expect(lastCall.target.value.length).toBeLessThanOrEqual(2);
      });
    });
  });

  describe('options prop 선택적 사용', () => {
    // @scenario area=no_options_prop
    // @effects tag_input_creatable_without_options
    it('options 없이도 creatable 모드로 동작한다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          onChange={handleChange}
          creatable={true}
        />
      );

      const input = screen.getByRole('combobox');
      await user.type(input, '자유입력');

      // 새 옵션 생성 가능해야 함
      await waitFor(() => {
        expect(screen.getByText('자유입력')).toBeTruthy();
        expect(screen.getByText('Add')).toBeTruthy();
      });
    });
  });

  describe('그룹핑 기능', () => {
    const groupedOptions: TagOption[] = [
      { value: '1', label: '전체', group: '시스템 역할', description: '모든 사용자 (비회원 포함)' },
      { value: '2', label: '회원', group: '시스템 역할', description: '로그인한 모든 회원' },
      { value: '3', label: '관리자', group: '시스템 역할', description: '관리자 권한을 가진 사용자' },
      { value: '4', label: 'VIP 회원', group: '사용자 정의 역할', description: 'VIP 등급 회원' },
      { value: '5', label: '프리미엄 회원', group: '사용자 정의 역할', description: '프리미엄 구독 회원' },
    ];

    // @scenario area=grouping
    // @effects tag_input_groups_options
    it('group 필드가 있는 옵션은 그룹별로 표시된다', async () => {
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={groupedOptions}
          onChange={() => {}}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      // 그룹 헤더가 표시되어야 함
      await waitFor(() => {
        expect(screen.getByText('시스템 역할')).toBeTruthy();
        expect(screen.getByText('사용자 정의 역할')).toBeTruthy();
      });
    });

    // @scenario area=grouping
    // @effects tag_input_groups_options
    it('description이 옵션과 함께 표시된다', async () => {
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={groupedOptions}
          onChange={() => {}}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      // description이 표시되어야 함
      await waitFor(() => {
        expect(screen.getByText('모든 사용자 (비회원 포함)')).toBeTruthy();
        expect(screen.getByText('VIP 등급 회원')).toBeTruthy();
      });
    });

    // @scenario area=grouping
    // @effects tag_input_groups_options
    it('group 필드가 없는 옵션은 평탄하게 표시된다', async () => {
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}  // group 없는 옵션
          onChange={() => {}}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      // 그룹 헤더 없이 옵션이 표시되어야 함
      await waitFor(() => {
        expect(screen.getByText('A/S')).toBeTruthy();
        expect(screen.queryByText('시스템 역할')).toBeNull();
      });
    });

    // @scenario area=grouping
    // @effects tag_input_groups_options
    it('그룹화된 옵션에서도 선택이 정상 동작한다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={groupedOptions}
          onChange={handleChange}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      // VIP 회원 선택
      const option = await screen.findByText('VIP 회원');
      await user.click(option);

      // onChange가 올바른 값으로 호출되어야 함
      expect(handleChange).toHaveBeenCalled();
      const callArg = handleChange.mock.calls[0][0];
      expect(callArg.target.value).toContain('4');
    });
  });

  describe('onInputChange 콜백', () => {
    // @scenario area=input_change
    // @effects tag_input_input_change_callback
    it('onInputChange가 없으면 기존 동작과 동일하게 작동한다', async () => {
      const handleChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);
      await user.type(input, 'A');

      // onInputChange가 없어도 에러 없이 동작
      expect(input).toBeTruthy();
    });

    // @scenario area=input_change
    // @effects tag_input_input_change_callback
    it('onInputChange가 제공되면 입력 시 호출된다', async () => {
      const handleChange = vi.fn();
      const handleInputChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
          onInputChange={handleInputChange}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);
      await user.type(input, 'A');

      // onInputChange가 호출되어야 함
      expect(handleInputChange).toHaveBeenCalled();
      // fake event 형태로 호출됨
      const callArg = handleInputChange.mock.calls[0][0];
      expect(callArg).toHaveProperty('target');
      expect(callArg).toHaveProperty('target.value');
    });

    // @scenario area=input_change
    // @effects tag_input_input_change_callback
    it('onInputChange 이벤트에 입력값이 전달된다', async () => {
      const handleChange = vi.fn();
      const handleInputChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
          onInputChange={handleInputChange}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);
      await user.type(input, 'A/S');

      // 마지막 호출에서 입력값이 포함되어야 함
      const lastCall = handleInputChange.mock.calls[handleInputChange.mock.calls.length - 1][0];
      expect(typeof lastCall.target.value).toBe('string');
      expect(lastCall.target.value.length).toBeGreaterThan(0);
    });

    // @scenario area=input_change
    // @effects tag_input_input_change_callback
    it('onInputChange가 있어도 onChange는 정상 동작한다', async () => {
      const handleChange = vi.fn();
      const handleInputChange = vi.fn();
      const user = userEvent.setup();

      render(
        <TagInput
          value={[]}
          options={mockOptions}
          onChange={handleChange}
          onInputChange={handleInputChange}
        />
      );

      const input = screen.getByRole('combobox');
      await user.click(input);

      // 옵션 선택
      const option = await screen.findByText('A/S');
      await user.click(option);

      // onChange가 정상 호출
      expect(handleChange).toHaveBeenCalled();
      const callArg = handleChange.mock.calls[0][0];
      expect(callArg.target.value).toContain('as');
    });
  });

  // 편집기 선택 결함 회귀 가드.
  // TagInput 은 react-select 를 Fragment 로 직접 렌더해 루트에 id/editorAttrs(편집 모드
  // data-editor-*)가 도달하지 못해 편집기에서 선택·편집 불가하던 결함을 정정했다.
  // 4개 렌더 분기(싱글/멀티 × creatable/plain) 모두 루트 Div 에 id+editorAttrs 를 spread.
  describe('편집기 editorAttrs/id passthrough', () => {
    const editorAttrs = {
      'data-editor-name': 'TagInput',
      'data-editor-path': '1.children.0',
    } as Record<string, unknown>;

    // @scenario area=editor_attrs
    // @effects tag_input_editor_attrs_reach_root
    it('멀티 plain 분기 루트에 id/editorAttrs 가 도달함', () => {
      const { container } = render(
        <TagInput value={[]} options={mockOptions} onChange={() => {}} id="tags-1" editorAttrs={editorAttrs} isMulti />
      );
      const root = container.querySelector('[data-editor-name="TagInput"]');
      expect(root).toBeTruthy();
      expect(root).toHaveAttribute('id', 'tags-1');
      expect(root).toHaveAttribute('data-editor-path', '1.children.0');
    });

    // @scenario area=editor_attrs
    // @effects tag_input_editor_attrs_reach_root
    it('싱글 plain 분기 루트에 id/editorAttrs 가 도달함', () => {
      const { container } = render(
        <TagInput value={null} options={mockOptions} onChange={() => {}} id="tags-2" editorAttrs={editorAttrs} isMulti={false} />
      );
      const root = container.querySelector('[data-editor-name="TagInput"]');
      expect(root).toBeTruthy();
      expect(root).toHaveAttribute('id', 'tags-2');
    });

    // @scenario area=editor_attrs
    // @effects tag_input_editor_attrs_reach_root
    it('싱글 creatable 분기 루트에 editorAttrs 가 도달함', () => {
      const { container } = render(
        <TagInput value={null} options={mockOptions} onChange={() => {}} editorAttrs={editorAttrs} isMulti={false} creatable />
      );
      expect(container.querySelector('[data-editor-name="TagInput"]')).toBeTruthy();
    });

    // @scenario area=editor_attrs
    // @effects tag_input_editor_attrs_reach_root
    it('멀티 creatable 분기 루트에 editorAttrs 가 도달함', () => {
      const { container } = render(
        <TagInput value={[]} options={mockOptions} onChange={() => {}} editorAttrs={editorAttrs} isMulti creatable />
      );
      expect(container.querySelector('[data-editor-name="TagInput"]')).toBeTruthy();
    });
  });
});
