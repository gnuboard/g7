/**
 * @file BundledUserValueRawBinding.test.ts
 * @description 번들 레이아웃에서 주소로 들어온 검색어를 채우는 입력칸, 주소에서 옮겨 적은 식별자, 대기열 예외 문구, 실패 문구,
 *   통째로 적은 JSON 글자, 활동 기록의 변경값, 토스트 목록, 결제·환불 계좌가 번역 면제(`{{raw:…}}`)로 묶였는지 잠근다
 *
 * 감사 규칙 `layout-user-input-raw` 는 새로 들어오는 값만 본다. 여기서는 지금 있는 자리를 전부 센다.
 *
 * [case:components-misc-user-value-expression-evaluated]
 */
import { afterEach, describe, it, expect, vi } from 'vitest';
import { createElement } from 'react';
import { cleanup, render, screen } from '@testing-library/react';
import { readFileSync, readdirSync } from 'node:fs';
import path from 'node:path';
import DynamicRenderer from '../DynamicRenderer';
import { ComponentRegistry } from '../ComponentRegistry';
import { DataBindingEngine } from '../DataBindingEngine';
import { TranslationEngine } from '../TranslationEngine';
import { ActionDispatcher } from '../ActionDispatcher';

type Node = Record<string, any>;
interface Found { at: string; value: string }

const ROOT = path.resolve(__dirname, '../../../../..');
const FILES = ['modules', 'plugins', 'templates'].flatMap((type) =>
  readdirSync(path.join(ROOT, type, '_bundled'), { recursive: true, encoding: 'utf8' })
    .filter((f) => /(?:^|\/)(?:layouts|extensions)\/.+\.json$/.test(f) && !/__tests__|node_modules|tests\//.test(f))
    .map((f) => `${type}/_bundled/${f}`));

const SEARCH_INPUT = /^(?:Input|SearchBar|RecentSearchCombobox)$/;
/** 주소의 값이나 이름이 검색을 뜻하는 상태를 읽는 식 */
const SEARCH_VALUE = /\bquery\??\.|(?:[sS]earch\w*|[kK]eyword|Query)\b(?!\??\.(?:from|to)\b)|\??\.(?:q|sourceIdentifier)\b/;
/** 검색어가 아닌 입력칸 — 재고 범위 숫자, 회원 폼의 「검색 허용」 같은 이름만 비슷한 칸 */
const NOT_SEARCH = /[mM](?:in|ax)[A-Z_]|_(?:min|max)\b|search_history|[dD]ate/;
const SKIP = new Set(['actions', 'if', 'params', 'state', 'data_sources', 'computed', 'comment', 'iteration']);

const inputs: Found[] = [];
/** 이름·설명을 언어별로 고치는 칸의 값 */
const languageInputs: Found[] = [];
const texts: Found[] = [];

function walk(node: any, at: string, key = ''): void {
  if (Array.isArray(node)) { node.forEach((n) => walk(n, at, key)); return; }
  if (typeof node === 'string') { if (key === 'text' || key === 'data') texts.push({ at, value: node }); return; }
  if (!node || typeof node !== 'object') return;
  const value = (node as Node).props?.value;
  if (SEARCH_INPUT.test(node.name ?? '') && typeof value === 'string' && node.props?.type !== 'date'
    && SEARCH_VALUE.test(value) && !NOT_SEARCH.test(value)) inputs.push({ at, value });
  if (node.name === 'MultilingualInput' && typeof value === 'string') languageInputs.push({ at, value });
  for (const [k, v] of Object.entries(node)) if (!SKIP.has(k)) walk(v, at, k);
}
for (const file of FILES) walk(JSON.parse(readFileSync(path.join(ROOT, file), 'utf8')), file);

/** 운영자가 상점·게시판 관리에서 치는 이름 — 번역 키 모양으로 써도 글자 그대로 보여야 한다 */
const TYPED_NAME = /\b(?:(?:product|option|brand|category|coupon|board|policy|grade)_name|name_localized|option_name_localized)\b(?! *[=!]==)|\b(?:product|brand|category|coupon|exhibition|board|crumb)\??\.(?:data\??\.)?(?:name|title|localized_name)\b(?! *[=!]==)|\$localized\((?:cat\d?|opt|label|addVal|coupon|brand|product|item)\??\.(?:product_name|option_name|name)\)/;
const DISPLAY = new Set(['text', 'title', 'alt', 'aria-label', 'ariaLabel', 'options']);
/** `$t:키|이름={{값}}` 의 인자 — 엔진이 값을 보호한다 */
const TRANSLATION_ARGUMENT = /\|[\w-]+=\{\{(?:[^}]|\}(?!\}))*\}\}/g;
const displays: Found[] = [];
(function collect(node: any, at: string, key: string): void {
  if (Array.isArray(node)) { node.forEach((n) => collect(n, at, key)); return; }
  if (typeof node === 'string') { if (DISPLAY.has(key) && node.includes('{{')) displays.push({ at, value: node }); return; }
  if (node && typeof node === 'object') for (const [k, v] of Object.entries(node)) if (!SKIP.has(k)) collect(v, at || k, k);
})(FILES.filter((f) => /\/sirsoft-(?:ecommerce|board|page|basic)\//.test(f)).map((f) => ({ [f]: JSON.parse(readFileSync(path.join(ROOT, f), 'utf8')) })), '', '');

const unprotected = (list: Found[]) => list.filter(({ value }) => /\{\{(?!\s*raw:)/.test(value)).map(({ at, value }) => `${at} ${value}`);
const matching = (pattern: RegExp) => texts.filter(({ value }) => pattern.test(value));

describe('번들 레이아웃의 바깥에서 온 값은 번역 면제로 묶인다', () => {
  // @scenario place=search_input
  // @effects every_bundled_place_is_raw_bound
  it('검색 입력칸은 주소·상태의 검색어를 글자 그대로 채운다', () => {
    expect(inputs.length).toBeGreaterThanOrEqual(75);
    expect(unprotected(inputs)).toEqual([]);
  });

  // @scenario place=address_identifier
  // @effects every_bundled_place_is_raw_bound
  it('주소에서 옮겨 적은 식별자는 글자 그대로 보인다', () => {
    const found = matching(/\{\{(?:raw:)?\s*(?:query\??\.copy_id|route\??\.key)\s*\?\?/);
    expect(found).toHaveLength(2);
    expect(unprotected(found)).toEqual([]);
  });

  // @scenario place=operator_typed_name
  // @effects operator_typed_names_are_shown_as_written
  it('상품·옵션·브랜드·분류·쿠폰·라벨·기획전·게시판·등급 이름은 글자 그대로 보인다', () => {
    const bindings = displays.flatMap(({ at, value }) =>
      [...value.replace(TRANSLATION_ARGUMENT, '').matchAll(/\{\{(?:[^}]|\}(?!\}))*\}\}/g)].map(([binding]) => ({ at, value: binding })));
    const found = bindings.filter(({ value }) => TYPED_NAME.test(value.replace(/'(?:\\.|[^'\\])*'/g, "''")));
    expect(found.length).toBeGreaterThanOrEqual(220);
    expect(unprotected(found)).toEqual([]);
  });

  // @scenario place=operator_typed_input
  // @effects editing_input_keeps_stored_text
  it('이름·설명을 언어별로 고치는 칸은 저장된 글자를 그대로 채운다 — 번역된 글자로 채우면 저장할 때 원래 이름이 바뀐다', () => {
    expect(languageInputs.length).toBeGreaterThanOrEqual(70);
    expect(unprotected(languageInputs)).toEqual([]);
  });

  // @scenario place=queue_exception
  // @effects every_bundled_place_is_raw_bound
  it('대기열 예외 문구는 글자 그대로 보인다', () => {
    const found = matching(/\{\{[^}]*exception_(?:message|summary)/);
    expect(found.length).toBeGreaterThanOrEqual(3);
    expect(unprotected(found)).toEqual([]);
  });

  // @scenario place=whole_json
  // @effects every_bundled_place_is_raw_bound
  it('객체를 통째로 적은 글자와 활동 기록의 변경값은 글자 그대로 보인다', () => {
    const found = matching(/^\{\{(?:raw:)?(?:JSON\.stringify\(|change\.(?:old|new))/);
    expect(found.length).toBeGreaterThanOrEqual(24);
    expect(unprotected(found)).toEqual([]);
  });

  // 7.2.3 전에 만든 주문에는 운영자 계좌와 대조하지 않은 무통장 계좌가 남아 있고, 환불 은행은 목록에 없는 코드가 그대로 이름이 된다
  // @scenario place=payment_account
  // @effects every_bundled_place_is_raw_bound
  it('결제·환불 계좌의 은행·계좌번호·예금주는 글자 그대로 보인다', () => {
    const found = matching(/\{\{[^}]*(?:\bdbank_(?:name|account|holder)|\baccount_info|\bdeposit\??\.account_holder|\brefund_bank_name|\brefundBankName|\bvbank_holder)\b/);
    expect(found.length).toBeGreaterThanOrEqual(17);
    expect(unprotected(found.map(({ at, value }) => ({ at, value: value.replace(/\{\{\$t\([^}]*\}\}/g, '') })))).toEqual([]);
  });

  // 로그인하지 않은 방문자가 비콘에 적은 목표 이름과, 메일 서버가 거절하며 되돌려 준 받는 주소가 서버 문구 뒤에 이어 붙는다
  // @scenario place=failure_message
  // @effects every_bundled_place_is_raw_bound
  it('방문 수집 실패와 알림 발송 실패의 문구는 글자 그대로 보인다', () => {
    const found = matching(/\{\{[^}]*\b(?:row|selectedLog)\??\.(?:error_)?message\b/)
      .filter(({ at }) => /admin_analytics_diagnostics|admin_notification_log_list/.test(at));
    expect(found).toHaveLength(3);
    expect(unprotected(found)).toEqual([]);
  });

  // 예외 원문·외부 주소의 응답 본문, 로그인 제공자·결제사가 돌려준 설명이 그대로 담긴다
  // @scenario place=external_error
  // @effects every_bundled_place_is_raw_bound
  it('예약 작업의 출력, 외부 로그인·환불·현금영수증의 실패 문구는 글자 그대로 보인다', () => {
    const found = matching(/\{\{[^}]*(?:\berror_output|\b(?:runResult|item)\??\.output|\bpg_error_message|\b(?:cash_)?receipts?\b[^}]*\.error_message|\brow\.error_code\b[^}]*\brow\.error_message)\b/);
    expect(found).toHaveLength(9);
    expect(unprotected(found)).toEqual([]);
  });

  // 결제창을 닫고 돌아온 브라우저 요청의 오류 코드, 결제사 응답·입금 통보, 로그인 제공자 응답과 연결 점검의 예외 원문이 담긴다
  // @scenario place=external_error
  // @effects every_bundled_place_is_raw_bound
  it('결제사·로그인 제공자가 돌려준 코드와 문구는 글자 그대로 보인다', () => {
    const found = matching(/\{\{[^}]*(?:\btx\.pg_error_code|_cbt_reconciliation\.data\?\.(?:reason|refund_error)|\bnotify\.(?:tid|currency)|\b[rR]esultMsg|\bpcItem\.msg|\bnoti\.result_(?:code|msg)|\bres_cd \?\?|\bprovider\.last_error_code|\brow\.last_error_at \+ ' \(' \+ \(row\.last_error_code|\bprovider_code|\bcheck\.message \|\| check\.key)/);
    expect(found).toHaveLength(15);
    expect(unprotected(found)).toEqual([]);
  });

  // 쇼핑몰의 검색 제목 틀은 기본값이 검색어 그대로다. 글 보기의 제목 틀에는 글 제목이 들어간다
  // @scenario place=editor_block
  // @effects every_bundled_place_is_raw_bound
  it('편집기에서 놓는 블록과 자동값 연결 칩은 검색어·글 제목을 번역 면제로 넣는다', () => {
    const json = (file: string) => JSON.parse(readFileSync(path.join(ROOT, file), 'utf8'));
    const props = (entry: Node) => entry.defaultNode.props as Record<string, string>;
    const terms = props(json('templates/_bundled/sirsoft-basic/editor-spec/componentPalette.json').entries.PopularSearches).terms;
    const latest = props(json('modules/_bundled/sirsoft-board/editor-spec.json').componentPalette.entries['sirsoft-board.LatestPosts']);
    const chips = readFileSync(path.join(ROOT, 'modules/_bundled/sirsoft-board/module.php'), 'utf8').match(/'\{\{[^']*post\.data\.subject\}\}'/g) ?? [];
    expect(chips).toHaveLength(2);
    for (const value of [terms, latest.posts, latest.groups, ...chips]) expect(value).toMatch(/\{\{raw:/);
  });

  // @scenario place=bot_title
  // @effects every_bundled_place_is_raw_bound
  it('검색봇에게 주는 통합검색·글 보기의 제목은 글자 그대로 나간다', () => {
    const found: Found[] = [];
    const collect = (node: any, at: string): void => {
      if (typeof node === 'string') { if (/\b_seo\??\.(?:search|post)\b/.test(node)) found.push({ at, value: node }); return; }
      if (node && typeof node === 'object') Object.values(node).forEach((v) => collect(v, at));
    };
    for (const file of FILES) collect(JSON.parse(readFileSync(path.join(ROOT, file), 'utf8')).meta?.seo, file);
    expect(found.filter(({ at }) => at.endsWith('/search/index.json'))).toHaveLength(2);
    expect(found.filter(({ at }) => at.endsWith('/board/show.json')).length).toBeGreaterThan(0);
    expect(unprotected(found)).toEqual([]);
  });
});

describe('첨부 업로더를 바꿔 끼우는 자리도 첨부 이름을 글자 그대로 넘긴다', () => {
  const slots: Array<{ at: string; slot: Node }> = [];
  const uploaderIn = (node: any): Node | undefined => {
    if (!node || typeof node !== 'object') return undefined;
    if (node.name === 'FileUploader') return node;
    return Object.values(node).map(uploaderIn).find(Boolean);
  };
  const collect = (node: any, at: string): void => {
    if (!node || typeof node !== 'object') return;
    if (node.type === 'extension_point' && node.name === 'attachment_uploader') slots.push({ at, slot: node });
    Object.values(node).forEach((v) => collect(v, at));
  };
  for (const file of FILES) collect(JSON.parse(readFileSync(path.join(ROOT, file), 'utf8')), file);
  const isRaw = (value: unknown) => /^\{\{raw:/.test(String(value));
  const userFileSlots = slots.filter(({ slot }) => isRaw(uploaderIn(slot.default)?.props?.initialFiles));

  // @scenario place=attachment_slot
  // @effects every_bundled_place_is_raw_bound
  it('기본 업로더가 번역 면제로 받는 자리는 계약 값도 번역 면제다', () => {
    expect(userFileSlots).toHaveLength(5);
    expect(userFileSlots.filter(({ slot }) => !isRaw(slot.props.uploader.initialFiles)).map(({ at }) => at)).toEqual([]);
  });

  // @scenario place=attachment_slot
  // @effects replaced_uploader_gets_file_names_as_written
  it('대체 업로더는 회원이 쓴 파일 이름을 표식 없이 글자 그대로 받는다', () => {
    const ko = { templateId: 'tpl', locale: 'ko' };
    const translationEngine = TranslationEngine.getInstance();
    (translationEngine as any).translations.set('tpl:ko', { common: { cancel: '취소' } });
    const received: any[] = [];
    const Uploader = ({ uploader }: any) => { received.push(uploader); return null; };
    const registry = ComponentRegistry.getInstance();
    (registry as any).registry = { Uploader: { component: Uploader, metadata: { name: 'Uploader', type: 'composite' } } };
    const slot = userFileSlots.find(({ at }) => at.endsWith('/form/_post_form.json'))!.slot;
    render(createElement(DynamicRenderer as any, {
      componentDef: { id: 'alt', type: 'composite', name: 'Uploader', extensionPointProps: slot.props, props: { uploader: '{{extensionPointProps.uploader}}' } },
      dataContext: { form_meta: { data: { attachments: [{ id: 1, original_filename: '$t:common.cancel' }] } }, _global: {}, _local: {}, route: {} },
      registry, bindingEngine: new DataBindingEngine(), translationEngine, translationContext: ko,
      actionDispatcher: new ActionDispatcher({ navigate: vi.fn() }, translationEngine, ko),
    }));
    expect(received.at(-1)?.initialFiles).toEqual([{ id: 1, original_filename: '$t:common.cancel' }]);
    cleanup();
  });
});

describe('토스트 목록은 쌓인 문구를 다시 번역하지 않는다', () => {
  const toastNodes: Array<{ at: string; node: Node }> = [];
  const noticeToasts: Array<{ at: string; action: Node }> = [];
  const collect = (node: any, at: string): void => {
    if (Array.isArray(node)) { node.forEach((n) => collect(n, at)); return; }
    if (!node || typeof node !== 'object') return;
    if (node.name === 'Toast' && node.props?.toasts) toastNodes.push({ at, node });
    if (node.handler === 'toast' && /\$args\[0\]\??\.subject/.test(String(node.params?.message))) noticeToasts.push({ at, action: node });
    Object.values(node).forEach((v) => collect(v, at));
  };
  for (const file of FILES.filter((f) => f.startsWith('templates/'))) collect(JSON.parse(readFileSync(path.join(ROOT, file), 'utf8')), file);

  const ko = { templateId: 'tpl', locale: 'ko' };
  const dictionary = {
    common: { cancel: '취소' },
    admin: { new_notification_received: '새 알림' },
    mypage: { notifications: { new_notification_received: '새 알림' } },
  };
  const Toast = ({ toasts }: any) => createElement('div', { 'data-testid': 'toast' }, (toasts ?? []).map((t: any) => t.message).join('|'));

  /** 알림 수신 액션을 실제로 보내고, 같은 화면의 토스트 노드가 그린 글자를 돌려준다 */
  const shown = async (at: string, payload: Record<string, unknown>): Promise<string | null> => {
    const translationEngine = TranslationEngine.getInstance(); // 식 안의 `$t:` 도 공용 엔진의 사전을 쓴다
    (translationEngine as any).translations.set('tpl:ko', dictionary);
    const registry = ComponentRegistry.getInstance();
    (registry as any).registry = { Toast: { component: Toast, metadata: { name: 'Toast', type: 'composite' } } };
    vi.stubGlobal('__templateApp', { getConfig: () => ko }); // 수신 액션의 식은 앱 설정에서 템플릿·언어를 찾는다
    let toasts: any[] = [];
    const actionDispatcher = new ActionDispatcher({ navigate: vi.fn() }, translationEngine, ko);
    actionDispatcher.setGlobalStateUpdater((update: any) => { toasts = update.toasts ?? toasts; });
    await actionDispatcher.dispatchAction(noticeToasts.find((n) => n.at === at)!.action as any, { data: { $args: [payload] } } as any);
    render(createElement(DynamicRenderer as any, {
      componentDef: toastNodes.find((n) => n.at === at)!.node, dataContext: { _global: { toasts } },
      registry, bindingEngine: new DataBindingEngine(), translationEngine, translationContext: ko, actionDispatcher,
    }));
    return screen.getByTestId('toast').textContent;
  };
  afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

  // @scenario place=toast_list
  // @effects every_bundled_place_is_raw_bound
  it('토스트를 그리는 화면은 모두 번역 면제로 넘긴다', () => {
    expect(toastNodes.length).toBeGreaterThanOrEqual(4);
    expect(unprotected(toastNodes.map(({ at, node }) => ({ at, value: node.props.toasts })))).toEqual([]);
  });

  // @scenario place=toast_list
  // @effects received_title_is_shown_as_written
  it('실시간 알림 토스트는 회원이 쓴 글 제목을 글자 그대로, 제목이 없으면 안내 문구를 보인다', async () => {
    expect(noticeToasts).toHaveLength(2);
    for (const { at } of noticeToasts) {
      expect(await shown(at, { subject: '[자유] "$t:common.cancel" 새 댓글' }), at).toBe('[자유] "$t:common.cancel" 새 댓글');
      cleanup();
      expect(await shown(at, {}), at).toBe('새 알림');
      cleanup();
    }
  });
});
