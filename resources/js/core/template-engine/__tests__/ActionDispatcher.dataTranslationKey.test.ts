// e2e:allow 액션 인자 번역의 단위 잠금 — 화면은 후기 사진 창·검색 입력칸 브라우저 실측으로 확인한다.
/**
 * 액션 인자의 값이 `$t:키` 모양이어도, 그 키가 화면 정의의 식에 적힌 것이 아니면 번역하지 않는다 (engine-v1.103.0)
 *
 * 액션 디스패처는 식의 결과가 `$t:` 로 시작하면 번역했다. 회원 이름이나 검색어 전체가 번역 키 모양이면 상태·요청 본문에
 * 문구로 바뀐 값이 담겨, 표시 자리에 `raw:` 를 붙여도 원문이 돌아오지 않았다.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ActionDispatcher } from '../ActionDispatcher';
import { TranslationEngine, type TranslationContext } from '../TranslationEngine';

const ko: TranslationContext = { templateId: 'tpl', locale: 'ko' };

describe('[case:components-misc-action-param-user-key-translated] 액션 인자 — 데이터에서 온 번역 키', () => {
  let resolve: (expr: string, data: Record<string, any>) => unknown;

  beforeEach(() => {
    const translationEngine = new TranslationEngine();
    // 따옴표 안의 `$t:키` 는 바인딩 엔진이 `$t()` 로 바꿔 공용 엔진의 사전을 쓴다
    for (const engine of [translationEngine, TranslationEngine.getInstance()]) {
      (engine as any).translations.set('tpl:ko', { common: { confirm: '확인', unknown: '알 수 없음', hello: '{{name}}님' } });
    }
    const dispatcher = new ActionDispatcher({ navigate: vi.fn() }, translationEngine, ko);
    resolve = (expr, data) => (dispatcher as any).evaluateExpression(expr, { $templateId: 'tpl', $locale: 'ko', ...data });
  });

  // @scenario value_source=data, expression_shape=path
  // @effects data_translation_key_kept_literal
  it.each([
    ['이벤트 값', '{{$event.target.value}}', { $event: { target: { value: '$t:common.confirm' } } }],
    ['주소의 검색어', "{{query.search || ''}}", { query: { search: '$t:common.confirm' } }],
    ['행의 회원 이름', '{{row.user_name}}', { row: { user_name: '$t:common.confirm' } }],
  ])('%s 는 글자 그대로 둔다', (_label, expr, data) => {
    expect(resolve(expr, data)).toBe('$t:common.confirm');
  });

  // @scenario value_source=data, expression_shape=fallback_literal
  // @effects data_translation_key_kept_literal
  it('폴백 문구가 적힌 식도 값이 데이터에서 왔으면 번역하지 않는다', () => {
    expect(resolve("{{row.name ?? '$t:common.unknown'}}", { row: { name: '$t:common.confirm' } })).toBe('$t:common.confirm');
  });

  // @scenario value_source=definition, expression_shape=fallback_literal
  // @effects definition_translation_key_translated
  it('식에 적힌 키는 종전처럼 번역한다', () => {
    expect(resolve("{{row.name ?? '$t:common.unknown'}}", { row: {} })).toBe('알 수 없음');
  });

  // @scenario value_source=definition, expression_shape=concatenated_literal
  // @effects definition_translation_key_translated
  it('이어 붙여 만든 키와 인자도 종전처럼 번역한다', () => {
    expect(resolve("{{'$t:' + row.key}}", { row: { key: 'common.confirm' } })).toBe('확인');
    expect(resolve("{{'$t:common.hello|name=' + row.name}}", { row: { name: '홍길동' } })).toBe('홍길동님');
  });
});
