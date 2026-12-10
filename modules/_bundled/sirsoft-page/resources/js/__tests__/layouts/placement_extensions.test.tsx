/**
 * @file placement_extensions.test.tsx
 * @description 홈 본문 자리 조각(`home_content_top`, `home_content_bottom`) — 조각의 계약(확장점, 데이터 소스, 노드 id 규칙)과
 * 레이아웃 엔진으로 그린 결과를 본다. 올린 항목이 0건이거나 받기에 실패하면 아무 노드도 없고, N건이면 N개가 서버가 준 순서로
 * 그려지며, 본문은 본문 표시 확장점(`html_content`)을 거친다. 서버가 자리 키와 데이터 소스 id 만 바꿔 만드는 다른 자리의 조각도
 * 같은 트리를 그린다. 실제 `PageSection` 컴포넌트로 그린다. (매니페스트 page-placement-fragments.yaml)
 *
 * @vitest-environment jsdom
 */
import React from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { PageSection } from '../../components/composite/PageSection';
import top from '../../../extensions/home_content_top.json';
import bottom from '../../../extensions/home_content_bottom.json';
import ko from '../../../lang/ko.json';
import en from '../../../lang/en.json';

type Node = Record<string, any>;

/** 트리에서 조건에 맞는 노드를 모두 모은다 */
function collect(node: unknown, test: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collect(child, test, out));
    return out;
  }
  if (node && typeof node === 'object') {
    if (test(node as Node)) out.push(node as Node);
    Object.values(node as Node).forEach((child) => collect(child, test, out));
  }
  return out;
}

/** 트리의 문자열 값 전부(키는 빼고 값만) */
function strings(node: unknown, out: string[] = []): string[] {
  if (typeof node === 'string') out.push(node);
  else if (Array.isArray(node)) node.forEach((child) => strings(child, out));
  else if (node && typeof node === 'object') Object.values(node as Node).forEach((child) => strings(child, out));
  return out;
}

/** 편집기용 주석(`comment`)을 뺀 사본 — 두 조각은 주석 말고는 같아야 한다 */
function withoutComments<T>(node: T): T {
  if (Array.isArray(node)) return node.map((child) => withoutComments(child)) as unknown as T;
  if (node && typeof node === 'object') {
    return Object.fromEntries(Object.entries(node as Node).filter(([key]) => key !== 'comment').map(([key, value]) => [key, withoutComments(value)])) as T;
  }
  return node;
}

/**
 * 서버(`PlacementFragment`)가 다른 자리의 조각을 만드는 방식 그대로 — 원본 조각의 문자열 값에서 데이터 소스 id 와 자리 키를 통째로 바꾼다.
 *
 * @param key 새 자리 키
 * @returns 그 자리의 조각
 */
function fragmentFor(key: string): Node {
  const swap = (node: unknown): unknown => {
    if (typeof node === 'string') return node.split('pagePlacementsTop').join(`pagePlacements_${key}`).split('home_content_top').join(key);
    if (Array.isArray(node)) return node.map(swap);
    if (node && typeof node === 'object') return Object.fromEntries(Object.entries(node as Node).map(([k, v]) => [k, swap(v)]));
    return node;
  };
  const source = top as Node;

  return { extension_point: key, mode: source.mode, priority: source.priority, components: swap(source.components), data_sources: swap(source.data_sources) } as Node;
}

/**
 * 서버의 확장점 처리(`LayoutExtensionService`)를 흉내 낸다 — 확장점 노드의 기본 내용(`default`)을 자식으로 옮기고, 그 확장점을
 * 맡은 조각이 있으면(mode=replace) 기본 내용 대신 그 조각을 넣으며 확장점의 props 를 `extensionPointProps` 로 넘긴다.
 *
 * @param node 조각 노드
 * @param replacements 확장점 이름 => 대신 넣을 노드 목록
 * @returns 서버가 내려 주는 모양의 노드
 */
function resolveExtensionPoints(node: unknown, replacements: Record<string, Node[]> = {}): any {
  if (Array.isArray(node)) return node.map((child) => resolveExtensionPoints(child, replacements));
  if (!node || typeof node !== 'object') return node;
  const copy: Node = { ...(node as Node) };
  if (copy.type === 'extension_point') {
    const injected = replacements[copy.name];
    copy.children = injected ? injected.map((child) => ({ ...child, extensionPointProps: copy.props ?? {} })) : (Array.isArray(copy.default) ? copy.default : []);
  }
  if (Array.isArray(copy.children)) copy.children = copy.children.map((child: unknown) => resolveExtensionPoints(child, replacements));

  return copy;
}

/**
 * 조각을 호스트 화면의 그 자리(같은 이름의 확장점)에 병합한 레이아웃을 만든다 — 호스트는 조각을 모른다. 조각의 데이터 소스가
 * 호스트 데이터 소스에 합쳐지고, 조각 노드는 그 확장점의 자식이 된다. 호스트에는 앞뒤 이웃 칸을 두어 빈 자리가 남기는 것을 본다.
 *
 * @param fragment 조각
 * @param replacements 본문 확장점을 맡은 조각(있을 때)
 * @returns 병합된 레이아웃
 */
function hostLayout(fragment: Node, replacements: Record<string, Node[]> = {}): Node {
  return {
    version: '1.0.0',
    layout_name: 'home',
    data_sources: [...fragment.data_sources],
    components: [
      {
        id: 'home_content',
        type: 'basic',
        name: 'Div',
        children: [
          { id: 'before_slot', type: 'basic', name: 'Div', text: '앞 칸' },
          { id: `${fragment.extension_point}_slot`, type: 'extension_point', name: fragment.extension_point, children: resolveExtensionPoints(fragment.components, replacements) },
          { id: 'after_slot', type: 'basic', name: 'Div', text: '뒤 칸' },
        ],
      },
    ],
  };
}

/** 공개 API 가 내주는 항목 한 건 */
const placed = (id: number, slug: string, extra: Node = {}): Node => ({
  id,
  slug,
  title: `${slug} 제목`,
  content: `<p>${slug} 본문</p>`,
  content_mode: 'html',
  show_title: false,
  show_more_link: false,
  max_height: null,
  url: `/page/${slug}`,
  ...extra,
});

let cleanups: Array<() => void> = [];

/**
 * 조각을 호스트에 병합해 실제 PageSection 으로 그린다.
 *
 * @param fragment 조각
 * @param respond 데이터 소스 응답을 정하는 함수(목 등록)
 * @param replacements 본문 확장점을 맡은 조각
 * @returns 그려진 컨테이너
 */
async function renderFragment(fragment: Node, respond: (test: any, sourceId: string) => void, replacements: Record<string, Node[]> = {}): Promise<HTMLElement> {
  const registry = createMockComponentRegistryWithBasics();
  registry.register('composite', 'sirsoft-page.PageSection', PageSection as any);
  // 본문 확장점을 맡은 편집기 플러그인 대역 — 넘겨받은 본문과 형식을 그대로 드러낸다
  registry.register('composite', 'test-editor.Content', (({ content, isHtml }: { content?: string; isHtml?: boolean }) => (
    <div className="test-editor-content" data-is-html={String(isHtml)} dangerouslySetInnerHTML={{ __html: content ?? '' }} />
  )) as any);
  const test = createLayoutTest(hostLayout(fragment, replacements) as any, { componentRegistry: registry as any });
  respond(test, fragment.data_sources[0].id);
  const result = await test.render();
  cleanups.push(test.cleanup);

  return result.container as HTMLElement;
}

/** 자리 호스트(확장점 래퍼) 요소 */
const slotOf = (container: HTMLElement, key: string) => container.querySelector(`#${key}_slot`) as HTMLElement;

beforeEach(() => {
  (window as any).G7Core = { t: (key: string) => key };
});

afterEach(() => {
  cleanups.forEach((cleanup) => cleanup());
  cleanups = [];
  delete (window as any).G7Core;
});

describe('조각 계약 — 서버가 이 파일을 원본으로 다른 자리 조각을 만든다', () => {
  const fragments = [
    { doc: top as Node, key: 'home_content_top', source: 'pagePlacementsTop' },
    { doc: bottom as Node, key: 'home_content_bottom', source: 'pagePlacementsBottom' },
  ];

  // @scenario case=contract_target
  // @effects placement_fragment_targets_its_position
  it('각 조각은 자기 자리(확장점)에 덧붙고, 그 자리의 항목을 공개 API 로 받는다(비회원 가능, 실패하면 빈 값)', () => {
    for (const { doc, key, source } of fragments) {
      expect(doc.extension_point).toBe(key);
      expect(doc.mode).toBe('append');
      expect(doc.priority).toBe(50);
      expect(doc.data_sources).toHaveLength(1);
      const ds = doc.data_sources[0];
      expect(ds.id).toBe(source);
      expect(ds.type).toBe('api');
      expect(ds.endpoint).toBe('/api/modules/sirsoft-page/placements');
      expect(ds.method).toBe('GET');
      expect(ds.auto_fetch).toBe(true);
      expect(ds.auth_mode).toBe('optional');
      expect(ds.auth_required).not.toBe(true);
      expect(ds.loading_strategy).toBe('progressive');
      expect(ds.params).toEqual({ position: key });
      expect(ds.fallback).toEqual({ data: null });
      // 받기 실패를 오류 화면이나 알림으로 바꾸지 않는다
      expect(JSON.stringify(ds)).not.toContain('showErrorPage');
      expect(JSON.stringify(ds)).not.toContain('toast');
    }
  });

  // @scenario case=contract_failure_suppressed
  // @effects placement_fragment_failure_is_silent
  it('받기 실패(5xx·429 등)는 모두 삼킨다 — 처리를 비워 두면 엔진 기본값이 비회원 홈에 오류 토스트를 띄운다', () => {
    for (const { doc } of fragments) {
      expect(doc.data_sources[0].errorHandling?.default).toEqual({ handler: 'suppress' });
    }
  });

  // @scenario case=contract_node_ids
  // @effects placement_fragment_ids_start_with_source_id
  it('조각 안의 모든 노드 id 는 데이터 소스 id 로 시작하고, 자리 키와 데이터 소스 id 는 그 뜻으로만 쓰인다', () => {
    for (const { doc, key, source } of fragments) {
      const nodes = collect(doc.components, (n) => typeof n.name === 'string' && typeof n.type === 'string');
      expect(nodes.length).toBeGreaterThanOrEqual(4);
      for (const node of nodes) {
        expect(node.id, `${node.name} 노드에 id 가 없다`).toBeTruthy();
        expect(String(node.id).startsWith(`${source}_`), `id ${node.id}`).toBe(true);
      }
      // 자리 키는 데이터 소스의 position 한 곳에만 값으로 나온다(확장점 이름은 봉투가 따로 가진다)
      const body = withoutComments({ components: doc.components, data_sources: doc.data_sources });
      expect(strings(body).filter((text) => text.includes(key))).toEqual([key]);
      // 데이터 소스 id 는 id 접두, 바인딩 식, 문구 키에만 나온다 — 통째 치환해도 다른 뜻의 글자가 바뀌지 않는다
      for (const text of strings(body).filter((value) => value.includes(source))) {
        expect(/^pagePlacements(Top|Bottom)(_[a-z]+(_\{\{item\.id\}\})?)?$/.test(text) || text.includes('{{') || text.startsWith('$t:sirsoft-page.editor.data_source.'), text).toBe(true);
      }
    }
  });

  // @scenario case=contract_twin_files
  // @effects placement_fragments_identical_except_key
  it('두 조각은 자리 키, 데이터 소스 id, 주석 말고는 완전히 같다', () => {
    const normalize = (doc: Node, key: string, source: string) =>
      JSON.parse(JSON.stringify(withoutComments(doc)).split(source).join('SOURCE').split(key).join('KEY'));

    expect(normalize(bottom as Node, 'home_content_bottom', 'pagePlacementsBottom')).toEqual(normalize(top as Node, 'home_content_top', 'pagePlacementsTop'));
  });

  // @scenario case=contract_structure
  // @effects placement_fragment_uses_page_section_and_html_content
  it('목록 래퍼는 1건 이상일 때만 그리고, 항목마다 PageSection 에 표시 설정을 넘기며 본문은 html_content 확장점(기본값은 틀 없는 PageSection)이다', () => {
    for (const { doc, source } of fragments) {
      expect(doc.components).toHaveLength(1);
      const list = doc.components[0];
      expect(list.id).toBe(`${source}_list`);
      expect(list.if).toBe(`{{(${source}?.data?.items ?? []).length > 0}}`);
      expect(list.children).toHaveLength(1);

      const section = list.children[0];
      // 서버가 「이 자리에 이미 조각이 있다」를 이 이름으로 판정한다
      expect(section.name).toBe('sirsoft-page.PageSection');
      expect(section.type).toBe('composite');
      expect(section.id).toBe(`${source}_item_{{item.id}}`);
      expect(section.iteration).toEqual({ source: `{{${source}?.data?.items ?? []}}`, item_var: 'item', index_var: 'index' });
      // 제목과 본문은 운영자가 쓴 글자라 번역 단계를 건너뛰게 묶는다(`raw:`) — 적힌 `$t:키` 가 번역 문구로 바뀌지 않는다
      expect(section.props).toEqual({
        title: "{{raw:item.title ?? ''}}",
        showTitle: '{{item.show_title === true}}',
        showMore: '{{item.show_more_link === true}}',
        moreUrl: "{{item.url ?? ''}}",
        maxHeight: '{{item.max_height ?? null}}',
        content: "{{raw:item.content ?? ''}}",
        contentMode: "{{item.content_mode ?? 'html'}}",
      });

      expect(section.children).toHaveLength(1);
      const point = section.children[0];
      expect(point.type).toBe('extension_point');
      expect(point.name).toBe('html_content');
      expect(point.id).toBe(`${source}_html_{{item.id}}`);
      expect(point.props.content).toBe("{{raw:item.content ?? ''}}");
      expect(point.props.isHtml).toBe("{{(item.content_mode ?? 'html') === 'html'}}");
      expect(point.default).toHaveLength(1);
      expect(point.default[0].name).toBe('sirsoft-page.PageSection');
      expect(point.default[0].props).toEqual({ bodyOnly: true, content: "{{raw:item.content ?? ''}}", contentMode: "{{item.content_mode ?? 'html'}}" });
    }
  });

  // @scenario case=contract_no_foreign_state
  // @effects placement_fragment_uses_no_global_state
  it('남의 화면에 끼우는 조각이라 전역 상태를 읽거나 쓰지 않고, 클래스는 모듈 자기 앞글자만 쓴다', () => {
    for (const { doc } of fragments) {
      const body = JSON.stringify(withoutComments(doc));
      expect(body).not.toContain('_global');
      expect(body).not.toContain('_local');
      const classes = collect(doc.components, (n) => typeof n.props?.className === 'string').flatMap((n) => String(n.props.className).split(/\s+/));
      expect(classes.length).toBeGreaterThan(0);
      for (const name of classes) expect(name.startsWith('page-') || name.startsWith('page:'), name).toBe(true);
    }
  });

  // @scenario case=contract_labels
  // @effects placement_fragment_data_source_labels_exist
  it('데이터 소스 이름 문구가 두 언어에 있다 — 서버가 다른 자리 조각에 붙이는 공용 이름(pagePlacements)도', () => {
    for (const lang of [ko, en] as Node[]) {
      for (const key of ['pagePlacementsTop', 'pagePlacementsBottom', 'pagePlacements']) {
        expect(lang.editor.data_source[key], key).toBeTruthy();
      }
    }
    expect((top as Node).data_sources[0].label_key).toBe('$t:sirsoft-page.editor.data_source.pagePlacementsTop');
    expect((bottom as Node).data_sources[0].label_key).toBe('$t:sirsoft-page.editor.data_source.pagePlacementsBottom');
  });
});

describe('그린 결과 — 홈 자리에 병합된 뒤의 트리', () => {
  // @scenario case=items_zero
  // @effects placement_slot_empty_renders_no_node
  it('올린 항목이 0건이면 자리 안에 아무 노드도 없다(빈 상자와 여백 없음). 이웃 칸은 그대로다', async () => {
    const container = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items: [] } } }));

    const slot = slotOf(container, 'home_content_top');
    expect(slot).not.toBeNull();
    expect(slot.children).toHaveLength(0);
    expect(slot.textContent).toBe('');
    expect(container.querySelector('.page-section-list')).toBeNull();
    expect(container.querySelector('.page-section')).toBeNull();
    expect(container.textContent).toContain('앞 칸');
    expect(container.textContent).toContain('뒤 칸');
  });

  // @scenario case=items_fetch_failed
  // @effects placement_slot_failure_renders_no_node
  it('받기에 실패하면(500) 아무 노드도 그리지 않는다', async () => {
    const container = await renderFragment(top as Node, (test, id) => test.mockApiError(id, 500, 'server error'));

    expect(slotOf(container, 'home_content_top').children).toHaveLength(0);
    expect(container.querySelector('.page-section')).toBeNull();
    expect(container.textContent).toContain('뒤 칸');
  });

  // @scenario case=items_many
  // @effects placement_slot_renders_items_in_order
  it('N건이면 N개의 섹션을 서버가 준 순서 그대로 그린다', async () => {
    const items = [placed(7, 'guide'), placed(3, 'about'), placed(9, 'notice')];
    const container = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }));

    const list = container.querySelector('.page-section-list') as HTMLElement;
    expect(list.parentElement).toBe(slotOf(container, 'home_content_top'));
    const sections = Array.from(list.querySelectorAll(':scope > section.page-section'));
    expect(sections).toHaveLength(3);
    expect(sections.map((section) => section.textContent)).toEqual(['guide 본문', 'about 본문', 'notice 본문']);
    // 반복 항목의 id 는 항목 id 로 보간된다
    expect(sections.map((section) => section.id)).toEqual(['pagePlacementsTop_item_7', 'pagePlacementsTop_item_3', 'pagePlacementsTop_item_9']);
  });

  // @scenario case=items_options
  // @effects placement_item_options_reach_section
  it('항목의 표시 설정(제목, 더 보기, 접는 높이, 본문 형식)이 그 항목의 섹션에만 반영된다', async () => {
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => 900 });
    const items = [
      placed(1, 'about', { show_title: true, show_more_link: true, max_height: 320 }),
      placed(2, 'plain', { content: '첫 줄\n<b>둘째 줄</b>', content_mode: 'text' }),
    ];
    const container = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }));
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => 0 });

    const [first, second] = Array.from(container.querySelectorAll('section.page-section')) as HTMLElement[];
    expect(first.querySelector('.page-section__title')?.textContent).toBe('about 제목');
    expect(first.querySelector('a.page-section__more')?.getAttribute('href')).toBe('/page/about');
    expect((first.querySelector('.page-section__body') as HTMLElement).style.maxHeight).toBe('320px');
    expect(first.querySelector('button.page-section__toggle')).not.toBeNull();

    expect(second.querySelector('.page-section__title')).toBeNull();
    expect(second.querySelector('.page-section__more')).toBeNull();
    expect(second.querySelector('.page-section__toggle')).toBeNull();
    expect((second.querySelector('.page-section__body') as HTMLElement).style.maxHeight).toBe('');
    expect(second.querySelector('.page-section__content--text')?.textContent).toBe('첫 줄\n<b>둘째 줄</b>');
  });

  // @scenario case=items_empty_content
  // @effects placement_item_with_empty_content_is_skipped
  it('본문이 빈 항목은 그 항목만 그리지 않는다', async () => {
    const items = [placed(1, 'about'), placed(2, 'blank', { content: '', show_title: true }), placed(3, 'notice')];
    const container = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }));

    const sections = Array.from(container.querySelectorAll('section.page-section'));
    expect(sections.map((section) => section.id)).toEqual(['pagePlacementsTop_item_1', 'pagePlacementsTop_item_3']);
    expect(container.textContent).not.toContain('blank 제목');
  });

  // @scenario case=body_default
  // @effects placement_body_goes_through_html_content_default
  it('본문은 html_content 확장점 호스트 안에 그려진다 — 맡은 확장이 없으면 기본값(틀 없이 걸러 낸 본문)이고 스크립트는 지워진다', async () => {
    const items = [placed(5, 'about', { content: '<p>소개</p><script>window.__x = 1</script>' })];
    const container = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }));

    const host = container.querySelector('#pagePlacementsTop_html_5') as HTMLElement;
    expect(host).not.toBeNull();
    expect(host.classList.contains('page-section__host')).toBe(true);
    // 호스트는 섹션의 본문 자리 안에 있다
    expect(host.closest('.page-section__body')).not.toBeNull();
    expect(host.closest('section.page-section')?.id).toBe('pagePlacementsTop_item_5');
    const body = host.querySelector('.page-section__content--html') as HTMLElement;
    expect(body.innerHTML).toBe('<p>소개</p>');
    // 기본값은 틀이 없다 — 섹션 안에 섹션이 또 생기지 않는다
    expect(host.querySelector('section')).toBeNull();
    // 본문 페이로드가 호스트 속성으로 새지 않는다
    expect(host.hasAttribute('content')).toBe(false);
    expect(host.hasAttribute('ishtml')).toBe(false);
  });

  // @scenario case=body_replaced
  // @effects placement_body_goes_through_html_content_extension
  it('편집기 플러그인이 html_content 를 맡으면 틀의 기본 본문 대신 그 조각이 본문과 형식을 넘겨받아 그린다', async () => {
    const items = [placed(5, 'about', { content: '<p>소개</p>' }), placed(6, 'plain', { content: '글자', content_mode: 'text' })];
    const replacement = { html_content: [{ id: 'editor_content', type: 'composite', name: 'test-editor.Content', props: { content: '{{extensionPointProps?.content}}', isHtml: '{{extensionPointProps?.isHtml}}' } }] };
    const container = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }), replacement);

    const bodies = Array.from(container.querySelectorAll('.test-editor-content')) as HTMLElement[];
    expect(bodies).toHaveLength(2);
    expect(bodies[0].innerHTML).toBe('<p>소개</p>');
    expect(bodies[0].getAttribute('data-is-html')).toBe('true');
    expect(bodies[1].textContent).toBe('글자');
    expect(bodies[1].getAttribute('data-is-html')).toBe('false');
    expect(bodies[0].closest('section.page-section')?.id).toBe('pagePlacementsTop_item_5');
    // 틀의 기본 본문은 그리지 않는다
    expect(container.querySelector('.page-section__content')).toBeNull();
  });

  // @scenario case=position_bottom
  // @effects placement_bottom_fragment_renders_same_tree
  it('맨 아래 자리 조각도 같은 트리를 그린다(자리 키와 id 접두만 다르다)', async () => {
    const items = [placed(1, 'about', { show_title: true }), placed(2, 'guide')];
    const topTree = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }));
    const bottomTree = await renderFragment(bottom as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_bottom', items } } }));

    const normalize = (html: string, key: string, source: string) => html.split(source).join('SOURCE').split(key).join('KEY');
    expect(slotOf(bottomTree, 'home_content_bottom').children).toHaveLength(1);
    expect(normalize(slotOf(bottomTree, 'home_content_bottom').innerHTML, 'home_content_bottom', 'pagePlacementsBottom')).toBe(
      normalize(slotOf(topTree, 'home_content_top').innerHTML, 'home_content_top', 'pagePlacementsTop'),
    );
  });

  // @scenario case=position_third_party
  // @effects placement_swapped_fragment_renders_same_tree
  it('다른 확장이 더한 자리 — 자리 키와 데이터 소스 id 를 바꿔 끼운 조각도 내장 자리와 같은 트리를 그린다', async () => {
    const swapped = fragmentFor('acme_event_content');
    // 바꿔 끼운 조각은 새 자리 키와 `pagePlacements_{자리 키}` 만 쓴다 — 원본 이름이 남지 않는다
    expect(JSON.stringify(swapped)).not.toContain('pagePlacementsTop');
    expect(JSON.stringify(swapped)).not.toContain('home_content_top');
    expect(swapped.data_sources[0].id).toBe('pagePlacements_acme_event_content');
    expect(swapped.data_sources[0].params).toEqual({ position: 'acme_event_content' });
    expect(collect(swapped.components, (n) => typeof n.id === 'string').every((n) => String(n.id).startsWith('pagePlacements_acme_event_content_'))).toBe(true);

    const items = [placed(1, 'about', { show_title: true, show_more_link: true }), placed(2, 'guide')];
    const builtin = await renderFragment(top as Node, (test, id) => test.mockApi(id, { response: { data: { position: 'home_content_top', items } } }));
    const external = await renderFragment(swapped, (test, id) => test.mockApi(id, { response: { data: { position: 'acme_event_content', items } } }));

    const externalSlot = slotOf(external, 'acme_event_content');
    expect(externalSlot.querySelectorAll('section.page-section')).toHaveLength(2);
    expect(externalSlot.querySelector('#pagePlacements_acme_event_content_item_1 .page-section__title')?.textContent).toBe('about 제목');
    const normalize = (html: string, key: string, source: string) => html.split(source).join('SOURCE').split(key).join('KEY');
    expect(normalize(externalSlot.innerHTML, 'acme_event_content', 'pagePlacements_acme_event_content')).toBe(
      normalize(slotOf(builtin, 'home_content_top').innerHTML, 'home_content_top', 'pagePlacementsTop'),
    );
  });

  // @scenario case=position_third_party__placement_slot_empty_renders_no_node
  // @effects placement_slot_empty_renders_no_node
  it('바꿔 끼운 조각도 0건이면 그 자리에 아무 노드가 없다', async () => {
    const empty = await renderFragment(fragmentFor('acme_event_content'), (test, id) => test.mockApi(id, { response: { data: { position: 'acme_event_content', items: [] } } }));

    expect(slotOf(empty, 'acme_event_content')).not.toBeNull();
    expect(slotOf(empty, 'acme_event_content').children).toHaveLength(0);
    expect(empty.querySelector('.page-section')).toBeNull();
  });
});
