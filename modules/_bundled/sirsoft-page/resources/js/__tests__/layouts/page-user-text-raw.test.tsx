/**
 * @file page-user-text-raw.test.tsx
 * @description 운영자가 페이지 제목·본문에 적은 `$t:키` 가 번역 문구로 바뀌지 않는다 — 화면 노출 관리 탭, 올리기 창, 홈 본문 자리 조각,
 * 페이지 목록·상세·폼의 제목 자리.
 *
 * 렌더러는 `{{…}}` 를 값으로 바꾼 뒤 그 문자열의 `$t:` 를 번역한다(글자 노드와 컴포넌트 props 모두). 그래서 운영자가 쓴 글자를 묶는
 * 바인딩에 `raw:` 접두사가 없으면 제목에 `$t:common.reset` 이라고 적은 페이지가 「초기화」 로 보이고, 보는 사람 언어마다 다른 글자가 된다.
 * 폼의 제목 입력에 넘기는 값(prop)도 같은 단계를 거치므로 같이 묶는다.
 *
 * 구운 레이아웃 JSON 을 레이아웃 엔진으로 실제로 그려서 잰다 — 원문 그대로이고 빈 값이 아닌지. 홈 조각은 실제 `PageSection` 으로 그린다.
 * (매니페스트 page-user-text-raw.yaml)
 *
 * @vitest-environment jsdom
 */
import React from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { PageSection } from '../../components/composite/PageSection';
import top from '../../../extensions/home_content_top.json';
import bottom from '../../../extensions/home_content_bottom.json';
import placements from '../../../layouts/admin/admin_page_placements.json';
import pageList from '../../../layouts/admin/admin_page_list.json';
import pageDetail from '../../../layouts/admin/admin_page_detail.json';
import pageForm from '../../../layouts/admin/admin_page_form.json';
import { adminRegistry, collect, koTranslations, type AnyNode } from './placementTestHelpers';

/** 운영자가 제목에 적은 글자 — 번역 키 모양과 식 모양을 함께 둔다 */
const TITLE = '$t:common.reset 소개 {{1+1}}';
/** 운영자가 본문에 적은 글자 */
const BODY = '<p>본문 $t:common.reset {{1+1}}</p>';
/** 본문이 화면에 보이는 글자 */
const BODY_TEXT = '본문 $t:common.reset {{1+1}}';
/** 번역되면 나오는 글자 — 화면에 있으면 안 된다 */
const TRANSLATED = '초기화';

const translations = { ...koTranslations, common: { ...koTranslations.common, reset: TRANSLATED, no_data: '데이터가 없습니다' } };

let cleanups: Array<() => void> = [];

/**
 * 레이아웃을 그린다.
 *
 * @param layout 레이아웃 JSON
 * @param options 레지스트리, 응답, 초기 상태
 * @returns 컨테이너와 테스트 도구
 */
async function renderLayout(layout: AnyNode, options: { registry?: any; responses?: Record<string, unknown>; state?: AnyNode; modals?: boolean; route?: Record<string, string> } = {}) {
  const test = createLayoutTest(layout as any, {
    componentRegistry: (options.registry ?? adminRegistry()) as any,
    translations,
    locale: 'ko',
    includeModals: options.modals === true,
    initialState: options.state,
    routeParams: options.route,
  });
  for (const [id, response] of Object.entries(options.responses ?? {})) test.mockApi(id, { response });
  const result = await test.render();
  cleanups.push(test.cleanup);

  return { container: result.container as HTMLElement, test };
}

/**
 * 구운 레이아웃에서 떼어 낸 노드만 담은 작은 레이아웃 — 그 노드가 읽는 데이터 소스 정의를 같이 옮긴다.
 *
 * @param source 원본 레이아웃
 * @param nodes 그릴 노드
 * @param sourceIds 같이 옮길 데이터 소스 id
 * @returns 레이아웃
 */
function miniLayout(source: AnyNode, nodes: AnyNode[], sourceIds: string[] = []): AnyNode {
  return {
    version: '1.0.0',
    layout_name: 'mini',
    data_sources: (source.data_sources ?? []).filter((ds: AnyNode) => sourceIds.includes(ds.id)).map((ds: AnyNode) => ({ id: ds.id, type: 'api', endpoint: ds.endpoint, method: 'GET', auto_fetch: true })),
    components: nodes,
  };
}

/** 글자 바인딩에 그 식이 든 첫 노드 */
const byText = (layout: unknown, part: string): AnyNode => {
  const found = collect(layout, (n) => typeof n.text === 'string' && n.text.includes(part))[0];
  if (!found) throw new Error(`글자 바인딩을 찾지 못함: ${part}`);
  return found;
};

beforeEach(() => {
  (window as any).G7Core = { t: (key: string) => key };
});

afterEach(() => {
  cleanups.forEach((cleanup) => cleanup());
  cleanups = [];
  delete (window as any).G7Core;
});

describe('홈 본문 자리 조각 — 제목과 본문', () => {
  /** 서버의 확장점 처리를 흉내 낸다 — 기본 내용을 자식으로 옮기거나, 맡은 조각으로 바꾸고 확장점 props 를 넘긴다 */
  const resolvePoints = (node: unknown, replacement?: AnyNode): any => {
    if (Array.isArray(node)) return node.map((child) => resolvePoints(child, replacement));
    if (!node || typeof node !== 'object') return node;
    const copy: AnyNode = { ...(node as AnyNode) };
    if (copy.type === 'extension_point') copy.children = replacement ? [{ ...replacement, extensionPointProps: copy.props ?? {} }] : (Array.isArray(copy.default) ? copy.default : []);
    if (Array.isArray(copy.children)) copy.children = copy.children.map((child: unknown) => resolvePoints(child, replacement));

    return copy;
  };

  /** 조각을 호스트 화면의 그 자리에 병합해 실제 PageSection 으로 그린다 */
  const renderFragment = async (fragment: AnyNode, replacement?: AnyNode) => {
    const registry = createMockComponentRegistryWithBasics();
    registry.register('composite', 'sirsoft-page.PageSection', PageSection as any);
    // 본문 확장점을 맡은 편집기 플러그인 대역 — 넘겨받은 본문을 그대로 드러낸다
    registry.register('composite', 'test-editor.Content', (({ content }: { content?: string }) => <div className="test-editor-content" dangerouslySetInnerHTML={{ __html: content ?? '' }} />) as any);
    const layout = {
      version: '1.0.0',
      layout_name: 'home',
      data_sources: [...fragment.data_sources],
      components: [{ id: 'slot', type: 'extension_point', name: fragment.extension_point, children: resolvePoints(fragment.components, replacement) }],
    };
    const item = { id: 1, slug: 'about', title: TITLE, content: BODY, content_mode: 'html', show_title: true, show_more_link: false, max_height: null, url: '/page/about' };

    return (await renderLayout(layout, { registry, responses: { [fragment.data_sources[0].id]: { data: { position: fragment.extension_point, items: [item] } } } })).container;
  };

  // @scenario case=fragment_default_body
  // @effects placement_fragment_keeps_operator_text
  it.each([
    ['home_content_top', top as AnyNode],
    ['home_content_bottom', bottom as AnyNode],
  ])('%s — 제목과 본문에 적힌 `$t:키` 가 원문 그대로 보인다(빈 값 아님)', async (_key, fragment) => {
    const container = await renderFragment(fragment);

    expect(container.querySelector('.page-section__title')?.textContent).toBe(TITLE);
    expect(container.querySelector('.page-section__host')?.textContent).toBe(BODY_TEXT);
    expect(container.textContent).not.toContain(TRANSLATED);
  });

  // @scenario case=fragment_plugin_body
  // @effects placement_fragment_keeps_operator_text
  it('본문 표시 확장점을 편집기 플러그인이 맡아도 넘겨받는 본문이 원문 그대로다', async () => {
    const container = await renderFragment(top as AnyNode, { id: 'plugin_body', type: 'composite', name: 'test-editor.Content', props: { content: '{{extensionPointProps?.content}}' } });

    expect(container.querySelector('.test-editor-content')?.textContent).toBe(BODY_TEXT);
    expect(container.textContent).not.toContain(TRANSLATED);
  });
});

describe('화면 노출 관리 탭', () => {
  const positions = { data: { positions: [{ key: 'home_content_top', label_key: 'sirsoft-page.admin.placement.position.home_content_top', label: null, registered: true, limit: 5, count: 2, active_count: 2, in_template: true }], abilities: { can_update: true } } };
  const rowOf = (id: number, title: string): AnyNode => ({
    id,
    position: 'home_content_top',
    page_id: id + 100,
    page: { id: id + 100, slug: `page-${id}`, title, published: true, url: `/page/page-${id}` },
    sort_order: id,
    is_active: true,
    show_title: false,
    show_more_link: false,
    max_height: null,
    empty_locale: 'hide',
    abilities: { can_update: true },
  });
  const items = { data: { position: 'home_content_top', items: [rowOf(1, TITLE), rowOf(2, '이용 안내')] } };
  const renderScreen = () => renderLayout(placements as AnyNode, { responses: { placementPositions: positions, placements: items }, modals: true });

  // @scenario case=placements_row
  // @effects placement_admin_keeps_operator_text
  it('행 제목과 행 단추의 이름(고르기, 끌기, 노출 스위치, 위아래)에 제목이 원문 그대로 들어간다. 레이아웃 문구는 그대로 번역된다', async () => {
    const { container } = await renderScreen();
    const row = container.querySelector('[data-testid="page-placement-row-1"]') as HTMLElement;

    expect(row.querySelector('[data-testid="page-placement-title-1"]')?.textContent).toBe(TITLE);
    expect(row.querySelector('[data-testid="page-placement-check-1"]')?.getAttribute('aria-label')).toBe(`${TITLE} 고르기`);
    expect(row.querySelector('[data-drag-handle]')?.getAttribute('title')).toBe(`${TITLE} 끌어서 옮기기`);
    expect(row.querySelector('[role="switch"]')?.getAttribute('aria-label')).toBe(`${TITLE} 노출`);
    expect(row.querySelector('[data-testid="page-placement-down-1"]')?.getAttribute('aria-label')).toBe(`${TITLE} 아래로 옮기기`);
    expect(row.outerHTML).not.toContain(TRANSLATED);
    // 같은 행의 레이아웃 문구는 번역된다
    expect(row.textContent).toContain('제목 숨김 · 더 보기 끔 · 높이 제한 없음 · 번역 없으면 숨김');
    expect(container.querySelector('[data-testid="page-placement-title-2"]')?.textContent).toBe('이용 안내');
  });

  // @scenario case=placements_settings_modal
  // @effects placement_admin_keeps_operator_text
  it('행의 [설정]을 누르면 항목 설정 창의 페이지 제목이 원문 그대로다', async () => {
    const { container, test } = await renderScreen();

    fireEvent.click(container.querySelector('[data-testid="page-placement-settings-1"]') as HTMLElement);
    await waitFor(() => expect(test.getState()._global.pagePlacementEdit?.id).toBe(1));
    await test.rerender();

    expect(test.getState()._global.pagePlacementEdit.title).toBe(TITLE);
    expect(document.querySelector('#placement_settings_page_title')?.textContent).toBe(TITLE);
  });

  // @scenario case=placements_detach_modal
  // @effects placement_admin_keeps_operator_text
  it('행의 [빼기]를 누르면 확인 문구에 제목이 원문 그대로 들어간다', async () => {
    const { container, test } = await renderScreen();

    fireEvent.click(container.querySelector('[data-testid="page-placement-detach-1"]') as HTMLElement);
    await waitFor(() => expect(test.getState()._global.pagePlacementDetach?.ids).toEqual([1]));
    await test.rerender();

    const dialog = document.querySelector('#page_placement_detach_modal') as HTMLElement;
    expect(dialog.textContent).toContain(`「${TITLE}」을(를) 이 자리에서 뺄까요?`);
    expect(dialog.textContent).not.toContain(TRANSLATED);
  });

  // @scenario case=placements_candidates
  // @effects placement_admin_keeps_operator_text
  it('올리기 창의 후보 제목이 원문 그대로다', async () => {
    // 창을 여는 단추가 후보를 받아 상태에 담는 것과 같은 모양으로 담는다(들어올 때 비우는 초기화 뒤에)
    const { test } = await renderScreen();
    test.setState('pagePlacementAdd', { keyword: '', pageId: null, loading: false, failed: false, error: null, candidates: [{ id: 301, slug: 'cand', title: TITLE, published: true }] }, 'global');
    await test.rerender();

    const candidate = document.querySelector('[data-testid="page-placement-candidate-301"]') as HTMLElement;
    expect(candidate.querySelector('span')?.textContent).toBe(TITLE);
    expect(candidate.textContent).toContain('/page/cand');
    expect(candidate.textContent).not.toContain(TRANSLATED);
  });
});

describe('페이지 목록·상세·폼 — 제목 자리', () => {
  // @scenario case=list_title
  // @effects page_admin_title_keeps_operator_text
  it('목록 — 표가 받는 줄 데이터와 제목 칸 모두 제목이 원문 그대로다', async () => {
    const grid = collect(pageList, (n) => n.name === 'DataGrid')[0];
    const cell = byText(grid, 'row.title');
    const registry = adminRegistry();
    // 표 대역 — 받은 줄 데이터의 제목을 그대로 드러낸다(실제 표는 이 값으로 줄 이름과 칸을 만든다)
    registry.register('composite', 'DataGrid', (({ data }: AnyNode) => <ul data-role="grid">{((data ?? []) as AnyNode[]).map((r) => <li key={r.id}>{r.title}</li>)}</ul>) as any);
    const rows = { data: { data: [{ id: 1, slug: 'about', title: TITLE, published: true }], meta: { current_page: 1, last_page: 1, total: 1 }, abilities: {} } };
    const layout = miniLayout(pageList as AnyNode, [
      { ...grid, id: 'grid_under_test', if: undefined },
      { id: 'cell_under_test', type: 'basic', name: 'Div', iteration: { source: '{{pages?.data?.data ?? []}}', item_var: 'row' }, children: [cell] },
    ], ['pages']);
    const { container } = await renderLayout(layout, { registry, responses: { pages: rows } });

    expect(container.querySelector('[data-role="grid"] li')?.textContent).toBe(TITLE);
    expect(container.querySelector('[id^="cell_under_test"] span')?.textContent).toBe(TITLE);
    expect(container.textContent).not.toContain(TRANSLATED);
  });

  // @scenario case=detail_title
  // @effects page_admin_title_keeps_operator_text
  it('상세 — 머리 제목과 버전 미리보기 창의 제목이 원문 그대로다', async () => {
    const heading = byText(pageDetail, 'page?.data?.title?.[');
    const preview = byText(pageDetail, '_global.previewVersion?.title?.[');
    const layout = miniLayout(pageDetail as AnyNode, [{ ...heading, id: 'heading_under_test' }, { ...preview, id: 'preview_under_test' }], ['page']);
    const { container } = await renderLayout(layout, {
      responses: { page: { data: { id: 1, slug: 'about', title: { ko: TITLE, en: 'About' } } } },
      state: { _global: { previewVersion: { version: 2, title: { ko: TITLE } } } },
      route: { id: '1' },
    });

    expect(container.querySelector('#heading_under_test')?.textContent).toBe(TITLE);
    expect(container.querySelector('#preview_under_test')?.textContent).toBe(TITLE);
  });

  // @scenario case=form_title_value
  // @effects page_admin_title_keeps_operator_text
  it('폼 — 제목 입력이 받는 값(prop)이 원문 그대로다', async () => {
    const input = collect(pageForm, (n) => n.name === 'MultilingualInput' && n.props?.name === 'title')[0];
    const registry = adminRegistry();
    registry.register('composite', 'MultilingualInput', (({ value }: AnyNode) => <input data-role="title-input" readOnly value={String(value?.ko ?? '')} />) as any);
    const { container } = await renderLayout(miniLayout(pageForm as AnyNode, [{ ...input, actions: [] }]), { registry, state: { _local: { form: { title: { ko: TITLE, en: '' } } } } });

    expect((container.querySelector('[data-role="title-input"]') as HTMLInputElement).value).toBe(TITLE);
  });

  // @scenario case=form_seo_values
  // @effects page_admin_form_values_keep_operator_text
  it('폼 — SEO 제목·설명·키워드 입력에 원문이 보이고, 그 위에 한 글자를 덧붙이면 원문에 덧붙인 값이 상태에 담긴다', async () => {
    const seo = { title: `SEO ${TITLE}`, description: `설명 ${TITLE}`, keywords: `키 ${TITLE}` };
    const nodes = (['title', 'description', 'keywords'] as const).map((key) => {
      const node = collect(pageForm, (n) => typeof n.props?.value === 'string' && n.props.value.includes(`seo_meta?.${key} `))[0];
      return { ...node, id: `seo_${key}`, props: { ...node.props, disabled: false } };
    });
    const { container, test } = await renderLayout(miniLayout(pageForm as AnyNode, nodes), { state: { _local: { form: { seo_meta: seo } } } });

    for (const key of ['title', 'description', 'keywords'] as const) {
      const input = container.querySelector(`#seo_${key}`) as HTMLInputElement;
      // 보이는 값이 원문이어야 한다 — 번역된 글자가 보이면 운영자가 그 위에 고쳐 쓴 값이 그대로 저장된다
      expect(input.value).toBe(seo[key]);
      fireEvent.change(input, { target: { value: `${input.value}Z` } });
      await waitFor(() => expect(test.getState()._local.form.seo_meta[key]).toBe(`${seo[key]}Z`));
    }
  });

  // @scenario case=form_content_value
  // @effects page_admin_form_values_keep_operator_text
  it('폼 — 기본 본문 편집기가 받는 값(prop)이 원문 그대로다. 편집기 플러그인에 넘기는 확장점 값은 묶지 않는다', async () => {
    const point = collect(pageForm, (n) => n.type === 'extension_point' && n.name === 'html_editor')[0];
    const editor = collect(point.default, (n) => n.name === 'HtmlEditor')[0];
    const registry = adminRegistry();
    registry.register('composite', 'HtmlEditor', (({ value }: AnyNode) => <textarea data-role="body-editor" readOnly value={String(value?.ko ?? '')} />) as any);
    const { container } = await renderLayout(miniLayout(pageForm as AnyNode, [{ ...editor, id: 'editor_under_test', actions: [] }]), { registry, state: { _local: { form: { content: { ko: BODY }, content_mode: 'html' } } } });

    expect((container.querySelector('[data-role="body-editor"]') as HTMLTextAreaElement).value).toBe(BODY);
    expect(String(editor.props.value).startsWith('{{raw:')).toBe(true);
    // 확장점 props 는 맡은 조각에 `extensionPointProps` 로 넘어가는데, 이 길은 번역 단계가 없고(원문 그대로 간다) `raw:` 로 묶으면 번역 면제 표식이 붙은 채 넘어가 편집기 플러그인이 액션 인자로 받은 본문에 표식 글자가 섞인다
    expect(point.props.value).toBe('{{_local.form?.content}}');
  });
});
