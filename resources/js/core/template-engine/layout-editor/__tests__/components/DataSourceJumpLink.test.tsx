// e2e:allow 단위 시험 파일 자체다 — 대상 컴포넌트(DataSourceJumpLink.tsx)가 같은 사유의
// `e2e:allow` 를 갖고(편집기 속성 패널 UI 정책), 진입 동작은 palette-default-datasource.spec.ts 가 잰다.
/**
 * DataSourceJumpLink.test.tsx — 속성 패널의 데이터소스 진입 행 (engine-v1.100.0)
 *
 * 속성 패널에서 데이터소스로 가는 길이 없어 게시판·개수 같은 조회 조건을 어디서 고치는지 알 수
 * 없던 문제의 잠금. 특정 위젯의 장치가 아니라 `dataProps` 를 가진 **모든 컴포넌트**에 붙는다.
 *
 * 비활성(상속 소스)은 속성만이 아니라 흐림·커서까지 활성 형제와 구분되는지 함께 잠근다 —
 * 속성만 거는 비활성은 화면에서 눌러도 되는 것처럼 보인다.
 */

import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, cleanup } from '@testing-library/react';
import {
  DataSourceJumpLink,
  resolveBoundDataSources,
} from '../../components/property-controls/DataSourceJumpLink';
import type { DataPropSpec } from '../../spec/specTypes';
import { DataBindingSection } from '../../components/property-controls/DataBindingSection';

const DATA_PROPS: DataPropSpec[] = [
  { propKey: 'posts', shape: 'array', label: '$t:editor.props.posts' },
  { propKey: 'title', shape: 'scalar', label: '$t:editor.props.title' },
];

/** 번역은 키를 그대로 돌려준다 — 문구 자체가 아니라 분기를 잰다 */
const t = (key: string): string => key;

function rawWith(own: string[], inherited: string[] = []): Record<string, unknown> {
  return {
    data_sources: [...inherited, ...own].map((id) => ({ id })),
    __editor: { original: { data_sources: own.map((id) => ({ id })) } },
  };
}

describe('resolveBoundDataSources', () => {
  // @scenario aspect=data_source_jump
  // @effects jump_resolves_bound_data_source_id
  it('데이터소스를 가리키는 바인딩에서 id 를 뽑는다', () => {
    const node = { props: { posts: '{{latest_posts?.data ?? []}}', title: 'static' } };

    const bound = resolveBoundDataSources(node, DATA_PROPS, rawWith(['latest_posts']));

    expect(bound).toHaveLength(1);
    expect(bound[0].sourceId).toBe('latest_posts');
    expect(bound[0].propKeys).toEqual(['posts']);
    expect(bound[0].exists).toBe(true);
    expect(bound[0].inherited).toBe(false);
  });

  // @scenario aspect=data_source_jump
  // @effects jump_ignores_state_scope_bindings
  it('상태 스코프(_global·query)를 가리키는 prop 은 데이터소스가 아니다', () => {
    const node = {
      props: { posts: '{{_global.items ?? []}}', title: '{{query.keyword ?? ""}}' },
    };

    expect(resolveBoundDataSources(node, DATA_PROPS, rawWith(['latest_posts']))).toEqual([]);
  });

  // @scenario aspect=data_source_jump
  // @effects jump_groups_props_sharing_one_source
  it('여러 prop 이 같은 소스를 가리키면 한 행으로 묶는다', () => {
    const node = {
      props: { posts: '{{ds?.data ?? []}}', title: '{{ds?.title ?? ""}}' },
    };

    const bound = resolveBoundDataSources(node, DATA_PROPS, rawWith(['ds']));

    expect(bound).toHaveLength(1);
    expect(bound[0].propKeys).toEqual(['posts', 'title']);
  });

  // @scenario aspect=data_source_jump
  // @effects jump_marks_inherited_source
  it('상속받은 소스는 inherited 로 표시한다', () => {
    const node = { props: { posts: '{{parent_ds?.data ?? []}}' } };

    const bound = resolveBoundDataSources(node, DATA_PROPS, rawWith([], ['parent_ds']));

    expect(bound[0].inherited).toBe(true);
    expect(bound[0].exists).toBe(true);
  });

  // @scenario aspect=data_source_jump
  // @effects jump_detects_missing_source
  it('레이아웃에 없는 id 를 가리키면 exists=false 다 — 소스를 지운 뒤 props 만 남은 상태', () => {
    const node = { props: { posts: '{{gone?.data ?? []}}' } };

    const bound = resolveBoundDataSources(node, DATA_PROPS, rawWith(['other']));

    expect(bound[0].exists).toBe(false);
  });
});

describe('DataSourceJumpLink', () => {
  beforeEach(() => cleanup());

  // @scenario aspect=data_source_jump
  // @effects jump_opens_own_source
  it('연결된 자체 소스는 id 와 활성 「설정 열기」를 보인다', () => {
    const onOpen = vi.fn();
    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{ props: { posts: '{{latest_posts?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        raw={rawWith(['latest_posts'])}
        t={t}
        onOpenDataSource={onOpen}
      />
    );

    expect(getByTestId('g7le-ds-jump-row-latest_posts').textContent).toContain('latest_posts');

    const button = getByTestId('g7le-ds-jump-open-latest_posts') as HTMLButtonElement;
    expect(button.disabled).toBe(false);

    button.click();
    expect(onOpen).toHaveBeenCalledWith('latest_posts');
  });

  // @scenario aspect=data_source_jump
  // @effects jump_shows_which_prop_is_bound
  it('어느 항목의 연결인지 이름 칸으로 보인다 — 데이터 항목이 둘 이상이면 id 만으로는 모른다', () => {
    const labels: Record<string, string> = {
      '$t:editor.props.posts': '목록',
      '$t:editor.props.groups': '게시판 묶음',
    };
    const translate = (key: string): string => labels[key] ?? key;

    const twoDataProps: DataPropSpec[] = [
      { propKey: 'posts', shape: 'array', label: '$t:editor.props.posts' },
      { propKey: 'groups', shape: 'array', label: '$t:editor.props.groups' },
    ];

    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{
          props: {
            posts: '{{latest_posts?.data ?? []}}',
            groups: '{{latest_posts_2?.data ?? []}}',
          },
        }}
        dataProps={twoDataProps}
        raw={rawWith(['latest_posts', 'latest_posts_2'])}
        t={translate}
        onOpenDataSource={vi.fn()}
      />
    );

    expect(getByTestId('g7le-ds-jump-prop-latest_posts').textContent).toBe('목록');
    expect(getByTestId('g7le-ds-jump-prop-latest_posts_2').textContent).toBe('게시판 묶음');
  });

  // 위 케이스는 **서로 다른** 소스를 가리키는 두 항목이라 이음 구분자를 지나가지 않는다.
  // 운영자가 한 데이터소스를 두 항목에 함께 연결하면(계획 §11 — 같은 조건이면 한 번만 받게
  // 하는 운영) 행은 하나이고 이름 칸에 두 이름이 들어간다. 그 이음을 재지 않으면 이름이
  // 붙어 버려(「목록게시판 묶음」) 읽을 수 없게 되는 변화가 초록으로 지나간다.
  // @scenario aspect=data_source_jump
  // @effects jump_joins_prop_names_sharing_one_source
  it('한 소스를 두 항목이 함께 가리키면 이름 칸에 두 이름이 구분자로 이어진다', () => {
    const labels: Record<string, string> = {
      '$t:editor.props.posts': '목록',
      '$t:editor.props.groups': '게시판 묶음',
    };
    const translate = (key: string): string => labels[key] ?? key;

    const twoDataProps: DataPropSpec[] = [
      { propKey: 'posts', shape: 'array', label: '$t:editor.props.posts' },
      { propKey: 'groups', shape: 'array', label: '$t:editor.props.groups' },
    ];

    const { getByTestId, getAllByTestId } = render(
      <DataSourceJumpLink
        node={{
          props: {
            posts: '{{latest_posts?.data ?? []}}',
            groups: '{{latest_posts?.groups ?? []}}',
          },
        }}
        dataProps={twoDataProps}
        raw={rawWith(['latest_posts'])}
        t={translate}
        onOpenDataSource={vi.fn()}
      />
    );

    // 행은 하나다 — 같은 소스를 가리키는 항목은 묶인다.
    expect(getAllByTestId(/^g7le-ds-jump-row-/)).toHaveLength(1);
    expect(getByTestId('g7le-ds-jump-prop-latest_posts').textContent).toBe('목록 · 게시판 묶음');
  });

  // 이름 칸이 id 뒤로 가면 운영자는 「latest_posts 목록」으로 읽는다 — 무엇을 고치러 가는지
  // 알려 주려고 더한 칸이 id 의 꼬리표처럼 보인다. 문자열 포함 단언은 순서가 뒤집혀도 통과하므로
  // 행 안의 자리를 직접 잠근다.
  // @scenario aspect=data_source_jump
  // @effects jump_shows_prop_name_before_source_id
  it('행 안에서 이름 칸이 id 보다 앞이고 「설정 열기」가 끝에 온다', () => {
    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{ props: { posts: '{{latest_posts?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        raw={rawWith(['latest_posts'])}
        t={t}
        onOpenDataSource={vi.fn()}
      />
    );

    const row = getByTestId('g7le-ds-jump-row-latest_posts');
    const name = getByTestId('g7le-ds-jump-prop-latest_posts');
    const open = getByTestId('g7le-ds-jump-open-latest_posts');
    const id = row.querySelector('code');

    expect(id, '행에 데이터소스 id 칸이 없다').toBeTruthy();

    const order = [...row.children];
    expect(order.indexOf(name)).toBeGreaterThanOrEqual(0);
    expect(
      order.indexOf(name),
      '이름 칸이 id 뒤로 가면 id 의 꼬리표처럼 읽힌다',
    ).toBeLessThan(order.indexOf(id as Element));
    expect(
      order.indexOf(open),
      '「설정 열기」는 행의 마지막이다 — 읽는 값과 누르는 것이 섞이면 안 된다',
    ).toBe(order.length - 1);
  });

  // @scenario aspect=data_source_jump
  // @effects jump_shows_which_prop_is_bound
  it('이름 칸은 번역이 없으면 항목 키로 떨어진다 — 확장 사전 키가 chrome 사전에 없을 수 있다', () => {
    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{ props: { posts: '{{latest_posts?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        raw={rawWith(['latest_posts'])}
        t={t}
        onOpenDataSource={vi.fn()}
      />
    );

    expect(getByTestId('g7le-ds-jump-prop-latest_posts').textContent).toBe('posts');
  });

  // @scenario aspect=data_source_jump
  // @effects jump_disables_inherited_source
  it('상속 소스는 안내를 보이고 「설정 열기」가 비활성이다 — 흐림·커서까지 구분된다', () => {
    const onOpen = vi.fn();
    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{ props: { posts: '{{parent_ds?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        raw={rawWith([], ['parent_ds'])}
        t={t}
        onOpenDataSource={onOpen}
      />
    );

    expect(getByTestId('g7le-ds-jump-inherited').textContent).toBe(
      'layout_editor.binding.data_source_inherited'
    );

    const button = getByTestId('g7le-ds-jump-open-parent_ds') as HTMLButtonElement;
    expect(button.disabled).toBe(true);
    expect(button.getAttribute('aria-disabled')).toBe('true');
    // 비활성 시각 — 속성만 거는 비활성은 눌러도 되는 것처럼 보인다
    expect(button.style.opacity).toBe('0.5');
    expect(button.style.cursor).toBe('not-allowed');
    expect(button.style.color).not.toBe('');

    button.click();
    expect(onOpen).not.toHaveBeenCalled();
  });

  // @scenario aspect=data_source_jump
  // @effects jump_offers_create_when_unbound
  it('바인딩이 없으면 안내와 「데이터소스 만들기」를 보인다', () => {
    const onOpen = vi.fn();
    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{ props: { posts: 'static' } }}
        dataProps={DATA_PROPS}
        raw={rawWith(['latest_posts'])}
        t={t}
        onOpenDataSource={onOpen}
      />
    );

    expect(getByTestId('g7le-ds-jump-empty').textContent).toBe(
      'layout_editor.binding.data_source_missing'
    );

    (getByTestId('g7le-ds-jump-create') as HTMLButtonElement).click();
    expect(onOpen).toHaveBeenCalledWith(null);
  });

  // @scenario aspect=data_source_jump
  // @effects jump_detects_missing_source
  it('가리키는 소스를 지운 뒤에도 미연결로 안내한다', () => {
    const { getByTestId } = render(
      <DataSourceJumpLink
        node={{ props: { posts: '{{gone?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        raw={rawWith(['other'])}
        t={t}
        onOpenDataSource={vi.fn()}
      />
    );

    expect(getByTestId('g7le-ds-jump-empty')).toBeTruthy();
  });

  // @scenario aspect=data_source_jump
  // @effects jump_row_absent_without_data_props
  it('dataProps 가 없으면 아무것도 그리지 않는다', () => {
    const { container } = render(
      <DataSourceJumpLink node={{ props: {} }} dataProps={[]} raw={{}} t={t} />
    );

    expect(container.querySelector('[data-testid="g7le-ds-jump"]')).toBeNull();
  });
});

describe('DataBindingSection — 데이터소스 진입 행 결선', () => {
  beforeEach(() => cleanup());

  // @scenario aspect=data_source_jump
  // @effects jump_wired_into_data_binding_section
  it('onOpenDataSource 를 받으면 「데이터 연결」 영역에 진입 행이 함께 뜬다', () => {
    const { getByTestId } = render(
      <DataBindingSection
        node={{ props: { posts: '{{latest_posts?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        candidates={[]}
        t={t}
        onPatchNode={vi.fn()}
        documentRaw={rawWith(['latest_posts'])}
        onOpenDataSource={vi.fn()}
      />
    );

    expect(getByTestId('g7le-data-binding-section')).toBeTruthy();
    expect(getByTestId('g7le-ds-jump-open-latest_posts')).toBeTruthy();
  });

  // @scenario aspect=data_source_jump
  // @effects jump_wired_into_data_binding_section
  it('onOpenDataSource 가 없으면 종전 화면과 같다(진입 행 없음)', () => {
    const { container, getByTestId } = render(
      <DataBindingSection
        node={{ props: { posts: '{{latest_posts?.data ?? []}}' } }}
        dataProps={DATA_PROPS}
        candidates={[]}
        t={t}
        onPatchNode={vi.fn()}
      />
    );

    expect(getByTestId('g7le-data-binding-section')).toBeTruthy();
    expect(container.querySelector('[data-testid="g7le-ds-jump"]')).toBeNull();
  });
});
