// e2e:allow 엔진 번역 경로 단위 잠금 — 화면은 브라우저 매트릭스(M19·M20·M26·M37·M39)로 실측한다.
/**
 * 데이터에서 온 번역 인자 식은 계산하지 않는다 (engine-v1.103.0)
 *
 * 렌더러는 바인딩을 값으로 바꾼 뒤 `$t:` 를 번역한다. 사용자가 입력한 값이 `$t:키|이름={{식}}` 모양이면 번역 엔진이 그 식까지
 * 계산해 결과를 보여 줬다. 이제 레이아웃·액션 원문에 적힌 식만 계산한다. 정상 문구의 인자는 어느 경로에서나 그대로 채워진다.
 */
import React from 'react';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import DynamicRenderer, { type ComponentDefinition } from '../DynamicRenderer';
import { ComponentRegistry } from '../ComponentRegistry';
import { DataBindingEngine } from '../DataBindingEngine';
import { TranslationEngine, type TranslationContext } from '../TranslationEngine';
import { ActionDispatcher } from '../ActionDispatcher';
import { renderItemChildren } from '../helpers/RenderHelpers';
import { collectParamSources } from '../helpers/translationParamSources';

const ko: TranslationContext = { templateId: 'tpl', locale: 'ko' };
/** 사용자가 입력한 값 — 계산되면 42·비밀 이 보인다 */
const TYPED = '$t:common.hello|name={{6 * 7}}';
const TYPED_PATH = '$t:common.hello|name={{secret}}';
const Box: React.FC<any> = ({ children, title }) => <div data-testid="box" title={title}>{children}</div>;

/**
 * 시험 사전을 넣은 번역 엔진을 준비한다.
 *
 * @param engine 사전을 넣을 엔진
 * @returns 번역 엔진
 */
function makeEngine(engine = new TranslationEngine()): TranslationEngine {
  (engine as any).translations.set('tpl:ko', { common: { hello: '{{name}}님', label: '이름 {{name}}' } });
  return engine;
}

describe('TranslationEngine — 인자 식의 출처', () => {
  // @scenario param_source=layout, surface=engine_direct
  // @effects layout_param_expression_evaluated
  it('출처에 글자 그대로 있는 식은 계산한다', () => {
    const text = '$t:common.hello|name={{user.name}}';
    expect(makeEngine().resolveTranslations(text, ko, { user: { name: '홍길동' } }, { paramSources: collectParamSources(text) })).toBe('홍길동님');
  });

  // @scenario param_source=data, surface=engine_direct
  // @effects data_param_expression_kept_literal
  it('출처에 없는 식과 출처를 넘기지 않은 호출의 식은 글자 그대로 둔다', () => {
    const sources = collectParamSources('$t:common.hello|name={{user.name}}');
    const data = { secret: '비밀' };
    expect(makeEngine().resolveTranslations(TYPED_PATH, ko, data, { paramSources: sources })).toBe('{{secret}}님');
    expect(makeEngine().resolveTranslations(TYPED_PATH, ko, data)).toBe('{{secret}}님');
    expect(makeEngine().translate('common.hello', ko, '|name={{secret}}', data)).toBe('{{secret}}님');
  });
});

describe('[case:components-misc-user-value-expression-evaluated] 렌더 경로 — 데이터에서 온 식은 계산하지 않고 정상 문구는 채운다', () => {
  let shared: any;

  beforeEach(() => {
    makeEngine(TranslationEngine.getInstance()); // 식 안의 `$t()` 는 공용 엔진의 사전을 쓴다
    const registry = ComponentRegistry.getInstance();
    (registry as any).registry = { Box: { component: Box, metadata: { name: 'Box', type: 'basic' } } };
    shared = {
      registry,
      bindingEngine: new DataBindingEngine(),
      translationEngine: makeEngine(),
      translationContext: ko,
      actionDispatcher: new ActionDispatcher({ navigate: vi.fn() }),
    };
  });
  afterEach(cleanup);

  const both = (def: Partial<ComponentDefinition>, data: Record<string, any>): Array<[string | null, string | null]> => {
    const full = { id: 'b', type: 'basic', name: 'Box', props: {}, ...def } as ComponentDefinition;
    const out: Array<[string | null, string | null]> = [];
    const read = () => {
      const el = screen.getByTestId('box');
      out.push([el.textContent, el.getAttribute('title')]);
      cleanup();
    };
    render(<DynamicRenderer componentDef={full} dataContext={data} {...shared} />);
    read();
    render(<>{renderItemChildren([full], data, { Box }, 'k', shared)}</>);
    read();
    return out;
  };

  const cases: Array<[string, string, Record<string, any>, string]> = [
    ['단일 바인딩', '{{user.name}}', { user: { name: TYPED } }, '{{6 * 7}}님'],
    ['문자열 보간', '회원 {{user.name}}', { user: { name: TYPED_PATH }, secret: '비밀' }, '회원 {{secret}}님'],
    ['식의 결과', "{{user.name || '-'}}", { user: { name: TYPED_PATH }, secret: '비밀' }, '{{secret}}님'],
    ['번역 면제', '{{raw:user.name}}', { user: { name: TYPED } }, TYPED],
    ['면제 + 함수 폴백', "{{raw:user.name ?? $t('common.label', { name: '없음' })}}", { user: {}, $templateId: 'tpl', $locale: 'ko' }, '이름 없음'],
    ['정상 인자', '$t:common.hello|name={{user.name}}', { user: { name: '홍길동' } }, '홍길동님'],
    ['정상 인자에 든 식 모양 값', '$t:common.hello|name={{user.name}}', { user: { name: '{{6 * 7}}' } }, '{{6 * 7}}님'],
    ['정상 조건식 안 인자', "{{user.name ? '$t:common.hello|name={{user.name}}' : ''}}", { user: { name: '홍길동' } }, '홍길동님'],
  ];

  // @scenario param_source=data, surface=dynamic_text
  // @scenario param_source=data, surface=dynamic_prop
  // @scenario param_source=data, surface=repeat_text
  // @scenario param_source=data, surface=repeat_prop
  // @scenario param_source=layout, surface=dynamic_text
  // @scenario param_source=layout, surface=dynamic_prop
  // @scenario param_source=layout, surface=repeat_text
  // @scenario param_source=layout, surface=repeat_prop
  // @effects data_param_expression_kept_literal, layout_param_expression_evaluated
  it.each(cases)('%s — 일반·반복 렌더의 text·prop 이 같다', (_name, source, data, expected) => {
    expect(both({ text: source, props: { title: source } }, data)).toEqual([[expected, expected], [expected, expected]]);
  });

  // @scenario param_source=data, surface=repeat_text
  // @effects data_param_expression_kept_literal
  it('반복 렌더 — 행 값은 막고 `$t:defer:` 인자와 목록 안 글자는 종전처럼 다룬다', () => {
    const rows = [{ name: TYPED }, { name: '홍길동' }];
    const node = (text: string) => ({ id: 'r', type: 'basic', name: 'Box', props: {}, text, iteration: { source: '{{rows}}', item_var: 'row' } }) as any;
    render(<>{renderItemChildren([node('{{row.name}}')], { rows }, { Box }, 'a', shared)}</>);
    expect(screen.getAllByTestId('box').map((el) => el.textContent)).toEqual(['{{6 * 7}}님', '홍길동']);
    cleanup();
    render(<>{renderItemChildren([node('$t:defer:common.hello|name={{row.name}}')], { rows: [{ name: '{{6 * 7}}' }, rows[1]] }, { Box }, 'b', shared)}</>);
    expect(screen.getAllByTestId('box').map((el) => el.textContent)).toEqual(['{{6 * 7}}님', '홍길동님']);
  });
});

describe('액션 문구 — toast·setError·showAlert·confirm', () => {
  let dispatcher: ActionDispatcher;
  let states: Array<Record<string, any>>;

  beforeEach(() => {
    states = [];
    dispatcher = new ActionDispatcher({ navigate: vi.fn() }, makeEngine(), ko);
    dispatcher.setGlobalStateUpdater((update: any) => { states.push(update); });
    vi.spyOn(window, 'alert').mockImplementation(() => undefined);
    vi.spyOn(window, 'confirm').mockReturnValue(true);
  });
  afterEach(() => vi.restoreAllMocks());

  const data = { user: { name: '홍길동', typed: TYPED_PATH }, secret: '비밀' };
  const run = async (action: any): Promise<string | undefined> => {
    await dispatcher.dispatchAction(action, { data } as any);
    if (action.handler === 'toast') return states.at(-1)?.toasts?.at(-1)?.message;
    if (action.confirm) return vi.mocked(window.confirm).mock.calls.at(-1)?.[0];
    if (action.handler === 'showAlert') return vi.mocked(window.alert).mock.calls.at(-1)?.[0];
    return states.at(-1)?.apiError;
  };
  const shapes: Array<[string, (text: string) => any]> = [
    ['toast', (message) => ({ handler: 'toast', params: { type: 'info', message } })],
    ['setError', (target) => ({ handler: 'setError', target, params: { stateTarget: 'global' } })],
    ['showAlert', (target) => ({ handler: 'showAlert', target })],
    ['confirm', (confirm) => ({ handler: 'showAlert', target: '-', confirm })],
  ];

  // @scenario param_source=layout, surface=action_toast
  // @scenario param_source=layout, surface=action_set_error
  // @scenario param_source=layout, surface=action_show_alert
  // @scenario param_source=layout, surface=action_confirm
  // @effects action_param_expression_evaluated
  it.each(shapes)('%s — 원문에 적힌 인자는 채운다', async (_name, make) => {
    expect(await run(make('$t:common.hello|name={{user.name}}'))).toBe('홍길동님');
    expect(await run(make("{{user.name ? '$t:common.hello|name={{user.name}}' : ''}}"))).toBe('홍길동님');
  });

  // @scenario param_source=data, surface=action_toast
  // @scenario param_source=data, surface=action_set_error
  // @scenario param_source=data, surface=action_show_alert
  // @scenario param_source=data, surface=action_confirm
  // @effects data_param_expression_kept_literal
  it.each(shapes)('%s — 데이터에서 온 식은 계산하지 않는다', async (_name, make) => {
    expect(await run(make('{{user.typed}}'))).toBe('{{secret}}님');
  });
});

describe('번들 레이아웃 전수 — 번역 인자 식이 모두 출처 목록에 있다', () => {
  const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../../..');

  /**
   * 디렉터리의 레이아웃 JSON 을 모은다.
   *
   * @param dir 디렉터리
   * @returns 파일 경로 목록
   */
  const jsonFiles = (dir: string): string[] =>
    fs.existsSync(dir)
      ? fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
          const full = path.join(dir, entry.name);
          if (entry.isDirectory()) return jsonFiles(full);
          return entry.name.endsWith('.json') ? [full] : [];
        })
      : [];

  // @scenario param_source=layout, surface=bundled_layouts
  // @effects every_bundled_param_expression_is_a_source
  // 전체 레이아웃을 읽는 전수 시험 — 단독 1초 안쪽, 전체 병렬 실행에서 기본 5초를 넘긴다
  it('엔진이 나누는 인자 식과 출처 목록이 어긋나는 자리가 없다', { timeout: 30_000 }, () => {
    const files = ['templates', 'modules', 'plugins'].flatMap((kind) => {
      const base = path.join(root, kind, '_bundled');
      return fs.readdirSync(base).flatMap((id) => [
        ...jsonFiles(path.join(base, id, 'layouts')),
        ...jsonFiles(path.join(base, id, 'resources', 'layouts')),
        ...jsonFiles(path.join(base, id, 'resources', 'extensions')),
      ]);
    });
    const missing: string[] = [];
    let checked = 0;
    // 실제 엔진의 인자 분리(parseParams)를 그대로 태우고, 식을 만나면 출처 목록에 있는지만 본다
    const engine = makeEngine();
    let current = { file: '', text: '' };
    (engine as any).resolveParamValue = (value: string, _data: unknown, sources?: ReadonlySet<string>) => {
      // 엔진은 값 전체가 `{{…}}` 일 때만 식으로 읽는다
      if (value.startsWith('{{') && value.endsWith('}}')) {
        checked++;
        if (!sources?.has(value)) missing.push(`${path.relative(root, current.file)}: ${value} ← ${current.text.slice(0, 160)}`);
      }
      return '';
    };
    const visit = (value: unknown, file: string): void => {
      if (typeof value === 'string') {
        if (!value.includes('$t:') || !value.includes('{{')) return;
        current = { file, text: value };
        engine.resolveTranslations(value, ko, {}, { paramSources: collectParamSources(value) });
      } else if (value && typeof value === 'object') {
        Object.values(value).forEach((child) => visit(child, file));
      }
    };
    files.forEach((file) => visit(JSON.parse(fs.readFileSync(file, 'utf8')), file));

    expect(missing).toEqual([]);
    expect(checked).toBeGreaterThan(1500);
  });
});
