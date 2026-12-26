// e2e:allow 엔진 렌더 경로 단위 잠금 — 브라우저 동작은 엔진 회귀 실측(구·신 번들 대조, 상품 목록·게시판 설정 입력칸)으로 확인한다
/**
 * @file DynamicRenderer.userEnteredValue.test.tsx
 * @description 입력칸에 든 글자는 번역 키 모양이어도 번역하지 않는다 (engine-v1.103.2)
 *
 * 렌더러는 props 를 바인딩한 뒤 결과 글자의 `$t:키` 를 번역한다. 입력칸의 `value` 도 같은 길을 지나, 사용자가 `$t:common.save` 라고
 * 쓴 칸이 「저장」 으로 보이고 그대로 저장하면 원래 글자가 바뀌었다. 일반 렌더와 반복 행 두 길을 모두 잠근다.
 */
import React from 'react';
import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup, screen } from '@testing-library/react';
import DynamicRenderer from '../DynamicRenderer';
import { ComponentRegistry } from '../ComponentRegistry';
import { DataBindingEngine } from '../DataBindingEngine';
import { TranslationEngine, TranslationContext } from '../TranslationEngine';
import { ActionDispatcher } from '../ActionDispatcher';
import { renderItemChildren } from '../helpers/RenderHelpers';
import { isUserEnteredValue } from '../helpers/userEnteredValue';
import { RAW_MARKER_START, RAW_MARKER_END } from '../rawMarkers';

const KEY = '$t:test.save';
const seen: Record<string, any> = {};
const field = (name: string): React.FC<any> => (props) => {
  seen[props['data-ref'] ?? name] = props.value ?? props.defaultValue;
  return <i data-testid={props['data-ref'] ?? name} title={props.title}>{props.children}</i>;
};
const NAMES = ['Input', 'Textarea', 'PasswordInput', 'MultilingualInput', 'HtmlEditor', 'Select', 'StatCard', 'Div', 'Span'];
const componentMap = Object.fromEntries(NAMES.map((n) => [n, field(n)]));

function engines() {
  const registry = ComponentRegistry.getInstance();
  (registry as any).registry = Object.fromEntries(
    NAMES.map((n) => [n, { component: componentMap[n], metadata: { name: n, type: n === 'StatCard' ? 'composite' : 'basic' } }])
  );
  const translationEngine = TranslationEngine.getInstance();
  (translationEngine as any).translations.set('test-template:ko', { test: { save: '저장', on: '켜짐', off: '꺼짐' } });
  return { registry, translationEngine, bindingEngine: new DataBindingEngine(), actionDispatcher: new ActionDispatcher({ navigate: () => {} } as any) };
}
const translationContext: TranslationContext = { templateId: 'test-template', locale: 'ko' };
const data = { $templateId: 'test-template', $locale: 'ko', memo: KEY, names: { ko: KEY, en: 'Save' }, on: true, row: { memo: KEY } };

function show(name: string, props: Record<string, any>, extra: Record<string, any> = {}) {
  const e = engines();
  render(<DynamicRenderer componentDef={{ id: 'n', type: 'basic', name, props: { 'data-ref': 'n', ...props }, ...extra } as any} dataContext={data} translationContext={translationContext} {...e} />);
  return seen.n;
}

/** 반복 행 길 */
function showInRow(name: string, props: Record<string, any>) {
  const e = engines();
  render(<>{renderItemChildren([{ id: 'n', type: 'basic', name, props: { 'data-ref': 'n', ...props } } as any], data, componentMap, 'k', { bindingEngine: e.bindingEngine, translationEngine: e.translationEngine, translationContext } as any)}</>);
  return seen.n;
}

afterEach(() => {
  cleanup();
  for (const k of Object.keys(seen)) delete seen[k];
});

describe.each([['일반 렌더', show], ['반복 행', showInRow]] as const)('입력칸 값 번역 면제 — %s', (_label, run) => {
  // @scenario component=text_entry, path=single
  // @scenario component=text_entry, path=row
  // @effects text_entry_value_keeps_translation_key_text
  it.each(['Input', 'Textarea', 'PasswordInput'])('%s 의 값은 쓴 글자 그대로다', (name) => {
    expect(run(name, { value: '{{memo}}' })).toBe(KEY);
    expect(run(name, { value: "{{row.memo ?? ''}}" })).toBe(KEY);
    expect(run(name, { defaultValue: '{{memo}}' })).toBe(KEY);
  });

  // @scenario component=text_entry, path=single
  // @scenario component=text_entry, path=row
  // @effects text_entry_value_keeps_translation_key_text
  it('글자가 섞인 식과 raw 식도 표식 없이 그대로 나온다', () => {
    expect(run('Input', { value: '메모 {{memo}} 끝' })).toBe(`메모 ${KEY} 끝`);
    expect(run('Input', { value: '메모 {{raw:memo}}' })).toBe(`메모 ${KEY}`);
    const raw = run('Input', { value: '{{raw:memo}}' });
    expect(raw).toBe(KEY);
    expect(raw.includes(RAW_MARKER_START) || raw.includes(RAW_MARKER_END)).toBe(false);
  });

  // @scenario component=text_entry, path=single
  // @scenario component=text_entry, path=row
  // @effects text_entry_value_keeps_translation_key_text
  it('언어별 값 묶음도 그대로 둔다', () => {
    expect(run('MultilingualInput', { value: '{{names}}' })).toEqual({ ko: KEY, en: 'Save' });
    expect(run('HtmlEditor', { value: '{{memo}}' })).toBe(KEY);
  });

  // @scenario component=text_entry, path=single
  // @scenario component=text_entry, path=row
  // @effects literal_translation_key_in_definition_still_translates
  it('화면 정의가 직접 적은 번역 키는 번역한다', () => {
    expect(run('Input', { value: KEY })).toBe('저장');
    expect(run('Input', { value: "{{on ? '$t:test.on' : '$t:test.off'}}" })).toBe('켜짐');
  });

  // @scenario component=other, path=single
  // @scenario component=other, path=row
  // @effects literal_translation_key_in_definition_still_translates
  it('입력칸이 아닌 컴포넌트와 값이 아닌 prop 은 종전대로 번역한다', () => {
    expect(run('StatCard', { value: '{{memo}}' })).toBe('저장');
    expect(run('Select', { value: '{{memo}}' })).toBe('저장');
    run('Input', { value: '{{memo}}', title: '{{memo}}' });
    expect(screen.getAllByTestId('n').at(-1)!.getAttribute('title')).toBe('저장');
  });

  // @scenario component=text_entry, path=single
  // @scenario component=text_entry, path=row
  // @effects text_entry_value_keeps_translation_key_text
  it('글자가 아닌 값은 형이 바뀌지 않는다', () => {
    expect(run('Input', { value: '{{on}}' })).toBe(true);
    expect(run('Input', { value: '{{없는값}}' })).toBeUndefined();
  });
});

describe('isUserEnteredValue', () => {
  /**
   * @scenario component=other,path=single
   * @effects literal_translation_key_in_definition_still_translates
   */
  it('원문이 식이 아니거나 이름이 없으면 해당하지 않는다', () => {
    expect(isUserEnteredValue('Input', 'value', '글자')).toBe(false);
    expect(isUserEnteredValue('Input', 'value', { ko: '{{memo}}' })).toBe(false);
    expect(isUserEnteredValue(undefined, 'value', '{{memo}}')).toBe(false);
    expect(isUserEnteredValue('Input', 'placeholder', '{{memo}}')).toBe(false);
  });
});
