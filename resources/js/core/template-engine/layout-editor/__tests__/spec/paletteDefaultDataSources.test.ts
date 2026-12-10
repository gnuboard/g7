/**
 * paletteDefaultDataSources.test.ts — 팔레트 기본 데이터소스 삽입 계획 (engine-v1.100.0)
 *
 * 팔레트 항목이 선언한 기본 데이터소스를 삽입할 때 id 를 어떻게 고르고 노드 바인딩을 어떻게
 * 다시 묶는지 고정한다. 계획 계산은 순수 함수라 전 분기를 여기서 밟고, 적용(문서 패치·이력
 * push)은 `EditorCanvasOverlay.dataSourceInsert.test.tsx` 가 실물 렌더로 밟는다.
 */

import { describe, expect, it } from 'vitest';
import {
  planDefaultDataSources,
  snapshotDataSources,
  splitDataSources,
} from '../../spec/paletteDefaultDataSources';

/** 선언 한 건 — 최신글 위젯의 기본 데이터소스와 같은 모양 */
const DECLARED = [
  {
    id: 'latest_posts',
    type: 'api',
    endpoint: '/api/modules/sirsoft-board/boards/posts/recent',
    method: 'GET',
    auth_mode: 'optional',
    params: { limit: 5 },
  },
];

/** 그 소스를 가리키는 노드 */
const NODE = {
  name: 'sirsoft-board.LatestPosts',
  props: {
    posts: '{{latest_posts?.data ?? []}}',
    view: 'list',
    emptyText: '아직 글이 없습니다',
  },
};

describe('splitDataSources', () => {
  // @scenario aspect=palette_default_data_source
  // @effects split_own_and_inherited_data_sources
  it('__editor.original 을 자체 소스로, 병합분의 나머지를 상속 소스로 나눈다', () => {
    const raw = {
      data_sources: [{ id: 'parent_ds' }, { id: 'own_ds' }],
      __editor: { original: { data_sources: [{ id: 'own_ds' }] } },
    };

    const { own, inherited } = splitDataSources(raw);

    expect(own.map((d) => d.id)).toEqual(['own_ds']);
    expect(inherited.map((d) => d.id)).toEqual(['parent_ds']);
  });

  // @scenario aspect=palette_default_data_source
  // @effects split_own_and_inherited_data_sources
  it('__editor 가 없는 레거시 문서는 최상위 목록을 자체 소스로 본다', () => {
    const { own, inherited } = splitDataSources({ data_sources: [{ id: 'legacy' }] });

    expect(own.map((d) => d.id)).toEqual(['legacy']);
    expect(inherited).toEqual([]);
  });

  // @scenario aspect=palette_default_data_source
  // @effects split_own_and_inherited_data_sources
  it('문서가 없거나 data_sources 가 배열이 아니면 빈 목록이다', () => {
    expect(splitDataSources(null)).toEqual({ own: [], inherited: [] });
    expect(splitDataSources({ data_sources: 'nope' })).toEqual({ own: [], inherited: [] });
  });
});

describe('snapshotDataSources', () => {
  // @scenario aspect=palette_default_data_source
  // @effects snapshot_carries_merged_and_own
  it('병합분과 자체분을 함께 담고 원본 배열을 참조로 들지 않는다', () => {
    const raw = {
      data_sources: [{ id: 'parent_ds' }, { id: 'own_ds' }],
      __editor: { original: { data_sources: [{ id: 'own_ds' }] } },
    };

    const snapshot = snapshotDataSources(raw);

    expect(snapshot.merged.map((d) => d.id)).toEqual(['parent_ds', 'own_ds']);
    expect(snapshot.own.map((d) => d.id)).toEqual(['own_ds']);
    expect(snapshot.own).not.toBe((raw.__editor.original as { data_sources: unknown[] }).data_sources);
  });
});

describe('planDefaultDataSources', () => {
  // @scenario aspect=palette_default_data_source
  // @effects plan_returns_null_without_declaration
  it('선언이 없으면 null — 호출측은 종전처럼 노드만 넣는다', () => {
    expect(planDefaultDataSources(undefined, {}, NODE)).toBeNull();
    expect(planDefaultDataSources([], {}, NODE)).toBeNull();
    // id 가 없는 선언은 쓸 수 없다
    expect(planDefaultDataSources([{ type: 'api' }], {}, NODE)).toBeNull();
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_creates_declared_id_when_free
  it('빈 레이아웃에는 선언한 id 그대로 만들고 노드 바인딩을 그대로 둔다', () => {
    const plan = planDefaultDataSources(DECLARED, {}, NODE);

    expect(plan).not.toBeNull();
    expect(plan!.created).toEqual([{ declaredId: 'latest_posts', assignedId: 'latest_posts' }]);
    expect(plan!.own.map((d) => d.id)).toEqual(['latest_posts']);
    expect(plan!.merged.map((d) => d.id)).toEqual(['latest_posts']);
    expect((plan!.node.props as Record<string, unknown>).posts).toBe('{{latest_posts?.data ?? []}}');
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_allocates_next_free_id
  it('같은 id 가 이미 있으면 덮어쓰지 않고 _2 를 할당하고 노드 바인딩을 그 id 로 묶는다', () => {
    const raw = {
      data_sources: [{ id: 'latest_posts', endpoint: '/keep/me' }],
      __editor: { original: { data_sources: [{ id: 'latest_posts', endpoint: '/keep/me' }] } },
    };

    const plan = planDefaultDataSources(DECLARED, raw, NODE);

    expect(plan!.created).toEqual([{ declaredId: 'latest_posts', assignedId: 'latest_posts_2' }]);
    expect(plan!.own.map((d) => d.id)).toEqual(['latest_posts', 'latest_posts_2']);
    // 기존 판은 한 글자도 바뀌지 않는다
    expect(plan!.own[0]).toEqual({ id: 'latest_posts', endpoint: '/keep/me' });
    expect((plan!.node.props as Record<string, unknown>).posts).toBe('{{latest_posts_2?.data ?? []}}');
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_allocates_next_free_id
  it('_2 까지 차 있으면 _3 을 할당한다', () => {
    const raw = {
      data_sources: [{ id: 'latest_posts' }, { id: 'latest_posts_2' }],
      __editor: { original: { data_sources: [{ id: 'latest_posts' }, { id: 'latest_posts_2' }] } },
    };

    const plan = planDefaultDataSources(DECLARED, raw, NODE);

    expect(plan!.created[0].assignedId).toBe('latest_posts_3');
    expect((plan!.node.props as Record<string, unknown>).posts).toBe('{{latest_posts_3?.data ?? []}}');
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_avoids_inherited_id_collision
  it('상속받은 id 와 겹치면 그 id 를 쓰지 않는다 — 데이터소스 id 는 부모·자식 사이에서도 유일하다', () => {
    const raw = {
      data_sources: [{ id: 'latest_posts', endpoint: '/parent' }],
      // 자체 목록은 비어 있다 — 위 항목은 부모 레이아웃에서 물려받은 것
      __editor: { original: { data_sources: [] } },
    };

    const plan = planDefaultDataSources(DECLARED, raw, NODE);

    expect(plan!.created[0].assignedId).toBe('latest_posts_2');
    expect(plan!.own.map((d) => d.id)).toEqual(['latest_posts_2']);
    // 병합분은 상속 + 자체 — 상속 판은 보존된다
    expect(plan!.merged.map((d) => d.id)).toEqual(['latest_posts', 'latest_posts_2']);
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_rebinds_only_source_head_tokens
  it('같은 이름으로 시작하는 다른 식별자는 건드리지 않는다', () => {
    const raw = {
      data_sources: [{ id: 'latest_posts' }],
      __editor: { original: { data_sources: [{ id: 'latest_posts' }] } },
    };
    const node = {
      name: 'sirsoft-board.LatestPosts',
      props: {
        posts: '{{latest_posts?.data ?? []}}',
        // 소스를 가리키지 않는 식별자·문자열
        title: '{{_global.latest_posts_title ?? ""}}',
        hint: 'latest_posts 라는 평문',
      },
    };

    const plan = planDefaultDataSources(DECLARED, raw, node);
    const props = plan!.node.props as Record<string, unknown>;

    expect(props.posts).toBe('{{latest_posts_2?.data ?? []}}');
    expect(props.title).toBe('{{_global.latest_posts_title ?? ""}}');
    expect(props.hint).toBe('latest_posts 라는 평문');
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_rebinds_nested_and_child_bindings
  it('중첩 props·자식 노드의 바인딩까지 다시 묶는다', () => {
    const raw = {
      data_sources: [{ id: 'latest_posts' }],
      __editor: { original: { data_sources: [{ id: 'latest_posts' }] } },
    };
    const node = {
      name: 'Div',
      props: { nested: { deep: ['{{latest_posts?.data ?? []}}'] } },
      children: [{ name: 'Span', props: { text: '{{latest_posts?.data[0].title ?? ""}}' } }],
    };

    const plan = planDefaultDataSources(DECLARED, raw, node);
    const props = plan!.node.props as { nested: { deep: string[] } };
    const child = (plan!.node.children as Array<{ props: Record<string, unknown> }>)[0];

    expect(props.nested.deep[0]).toBe('{{latest_posts_2?.data ?? []}}');
    expect(child.props.text).toBe('{{latest_posts_2?.data[0].title ?? ""}}');
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_keeps_inputs_unchanged
  it('입력 노드와 선언을 바꾸지 않는다(호출측의 원본 보존)', () => {
    const declaredCopy = JSON.parse(JSON.stringify(DECLARED));
    const nodeCopy = JSON.parse(JSON.stringify(NODE));

    planDefaultDataSources(DECLARED, { data_sources: [{ id: 'latest_posts' }] }, NODE);

    expect(DECLARED).toEqual(declaredCopy);
    expect(NODE).toEqual(nodeCopy);
  });

  // @scenario aspect=palette_default_data_source
  // @effects plan_allocates_next_free_id
  it('선언이 여러 건이면 각각 id 를 할당한다', () => {
    const plan = planDefaultDataSources(
      [{ id: 'a_ds' }, { id: 'b_ds' }],
      { data_sources: [{ id: 'a_ds' }], __editor: { original: { data_sources: [{ id: 'a_ds' }] } } },
      { name: 'X', props: { one: '{{a_ds?.data ?? []}}', two: '{{b_ds?.data ?? []}}' } }
    );

    expect(plan!.created).toEqual([
      { declaredId: 'a_ds', assignedId: 'a_ds_2' },
      { declaredId: 'b_ds', assignedId: 'b_ds' },
    ]);
    const props = plan!.node.props as Record<string, unknown>;
    expect(props.one).toBe('{{a_ds_2?.data ?? []}}');
    expect(props.two).toBe('{{b_ds?.data ?? []}}');
  });
});
