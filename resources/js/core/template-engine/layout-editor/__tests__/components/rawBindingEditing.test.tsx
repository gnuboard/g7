// e2e:allow 편집기 데이터 연결 칸 단위(RTL) — 실제 편집기 화면은 구·신 번들을 바꿔 끼워 브라우저로 쟀다
/**
 * rawBindingEditing.test.tsx — 편집기가 번역 면제 바인딩(`{{raw:경로}}`)을 데이터 연결로 다루는지 잠근다
 *
 * 번들 화면의 사용자 값은 `{{raw:…}}` 로 묶여 있다. 편집기가 이 모양을 모르면 데이터를 바꿀 수 없는 「복합 바인딩」으로 잠기고,
 * 바꿀 때 `raw:` 를 떨어뜨리면 사용자가 쓴 번역 키 모양의 글자가 다시 번역된다.
 */
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('../../components/property-controls/I18nTextField', () => ({ I18nTextField: () => null }));

import { DataChipValueInput } from '../../components/page-settings/DataChipValueInput';
import { DataBindingSection } from '../../components/property-controls/DataBindingSection';
import { IterationBindingSection } from '../../components/property-controls/IterationBindingSection';
import { resolveBoundDataSources } from '../../components/property-controls/DataSourceJumpLink';
import { keepRawBinding, parseBindingExpression, type BindingCandidate } from '../../spec/bindingCandidates';
import { bindingChipLabel } from '../../spec/inlineBindingUtils';

const t = (key: string) => key;
const CANDIDATES: BindingCandidate[] = [
  { expression: '{{products.data.data}}', source: 'data_source', sourceId: 'products', path: 'data.data', shape: 'array', preview: '[2]' },
  { expression: '{{product.data.name}}', source: 'data_source', sourceId: 'product', path: 'data.name', shape: 'scalar', preview: '티셔츠' },
];

afterEach(cleanup);

describe('번역 면제 바인딩의 편집기 데이터 연결', () => {
  // @scenario place=editor_data_change
  // @effects editor_reads_raw_binding_as_connected
  it('단일 경로로 읽는다 — 폴백과 추출 함수도 같고, 복합식은 종전처럼 코드로 고친다', () => {
    expect(parseBindingExpression('{{raw:latest_posts?.data ?? []}}')).toMatchObject({
      source: 'data_source', sourceId: 'latest_posts', path: 'data', fallback: '[]', raw: true,
    });
    expect(parseBindingExpression('{{raw:$localized(product.data.name)}}')).toMatchObject({
      sourceId: 'product', path: 'data.name', localeFn: '$localized', raw: true,
    });
    expect(parseBindingExpression('{{post.data.subject}}')).not.toHaveProperty('raw');
    expect(parseBindingExpression('{{raw:a ? b : c}}')).toBeNull();
    expect(bindingChipLabel('{{raw:post.data.subject}}')).toBe('data.subject');
    expect(bindingChipLabel('{{raw:pick(post)}}')).toBe('pick(post)');
  });

  // @scenario place=editor_data_change
  // @effects editor_reads_raw_binding_as_connected
  it('데이터소스 바로가기가 연결된 소스를 찾는다', () => {
    const raw = { data_sources: [{ id: 'latest_posts', endpoint: '/api/x' }] };
    const bound = resolveBoundDataSources({ props: { posts: '{{raw:latest_posts?.data ?? []}}' } }, [{ propKey: 'posts', shape: 'array' }], raw);
    expect(bound.map((b) => b.sourceId)).toEqual(['latest_posts']);
  });

  // @scenario place=editor_data_change
  // @effects editor_keeps_raw_when_data_changes
  it('다시 쓴 식은 raw: 를 지키고, 없던 자리에는 붙이지 않는다', () => {
    expect(keepRawBinding("{{raw:post?.title ?? ''}}", "{{user?.name ?? ''}}")).toBe("{{raw:user?.name ?? ''}}");
    expect(keepRawBinding("{{raw:post?.title ?? ''}}", '{{raw:user.name}}')).toBe('{{raw:user.name}}');
    expect(keepRawBinding("{{post?.title ?? ''}}", "{{user?.name ?? ''}}")).toBe("{{user?.name ?? ''}}");
    expect(keepRawBinding(undefined, '{{user.name}}')).toBe('{{user.name}}');
  });

  // @scenario place=editor_data_change
  // @effects editor_reads_raw_binding_as_connected, editor_keeps_raw_when_data_changes
  it('속성 창의 데이터 연결은 연결됨으로 보이고, 데이터를 바꿔도 raw: 가 남는다', () => {
    const onPatchNode = vi.fn();
    render(<DataBindingSection node={{ name: 'CardGrid', props: { data: '{{raw:posts?.data ?? []}}' } }} dataProps={[{ propKey: 'data', shape: 'array' }]} candidates={CANDIDATES} t={t} onPatchNode={onPatchNode} />);
    expect(screen.queryByTestId('g7le-binding-complex-data')).toBeNull();
    fireEvent.click(screen.getByTestId('g7le-binding-search-toggle-data'));
    fireEvent.click(screen.getByTestId('g7le-binding-candidate-{{products.data.data}}'));
    expect(onPatchNode).toHaveBeenCalledWith(expect.objectContaining({ props: { data: '{{raw:products?.data?.data ?? []}}' } }));
  });

  // @scenario place=editor_data_change
  // @effects editor_keeps_raw_when_data_changes
  it('반복 데이터 연결도 데이터를 바꿀 때 raw: 를 지킨다', () => {
    const onPatchNode = vi.fn();
    render(<IterationBindingSection node={{ name: 'Div', iteration: { source: '{{raw:posts?.data ?? []}}', item_var: 'post' } }} candidates={CANDIDATES} t={t} onPatchNode={onPatchNode} />);
    expect(screen.queryByTestId('g7le-iteration-binding-complex')).toBeNull();
    fireEvent.click(screen.getByText(/layout_editor\.binding\.search$/));
    fireEvent.click(document.querySelector('[data-testid*="{{products.data.data}}"]') as Element);
    expect(onPatchNode.mock.calls[0][0].iteration).toEqual({ source: '{{raw:products?.data?.data ?? []}}', item_var: 'post' });
  });

  // @scenario place=editor_data_change
  // @effects editor_reads_raw_binding_as_connected, editor_keeps_raw_when_data_changes
  it('검색엔진 값 칸은 칩으로 보이고, 데이터를 바꿔도 raw: 가 남는다', () => {
    const onChange = vi.fn();
    render(<DataChipValueInput value="{{raw:post.data.subject}}" onChange={onChange} t={t} candidates={CANDIDATES} />);
    expect(screen.getByTestId('g7le-data-chip-value-chip').textContent).toBe('🔗 data.subject');
    fireEvent.click(screen.getByTestId('g7le-data-chip-value-change'));
    fireEvent.click(document.querySelector('[data-testid*="{{product.data.name}}"]') as Element);
    expect(onChange).toHaveBeenLastCalledWith('{{raw:product?.data?.name}}');
  });

  // @scenario place=editor_data_change
  // @effects editor_keeps_raw_when_data_changes
  it('데이터 바꾸기에서 식을 새로 쓰는 칸은 빠짐없이 이전 식의 raw: 를 이어받는다', () => {
    // 글자 칸(I18nTextField)은 편집기 전체 맥락이 있어야 그려져 소스로 잠근다
    for (const file of ['property-controls/I18nTextField.tsx', 'page-settings/DataChipValueInput.tsx']) {
      const source = readFileSync(path.join(__dirname, '../../components', file), 'utf8');
      expect(source).toContain('onChange(keepRawBinding(value, `{{${chain}}}`))');
      expect(source).not.toContain('onChange(`{{${chain}}}`)');
    }
  });
});
