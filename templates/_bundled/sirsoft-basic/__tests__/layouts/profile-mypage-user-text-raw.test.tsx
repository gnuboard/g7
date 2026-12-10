/**
 * @file profile-mypage-user-text-raw.test.tsx
 * @description 공개 프로필의 회원 항목과 마이페이지 「내가 쓴 댓글」 — 사용자가 쓴 글자에 든 `$t:키` 가 번역 문구로 바뀌지 않는다
 *
 * 렌더러는 바인딩을 값으로 바꾼 뒤 그 문자열의 `$t:` 를 번역한다. `raw:` 없이 묶으면 첨부 파일 이름·항목 값·게시판 이름·글 제목·
 * 댓글 본문에 `$t:common.reset` 이 든 줄이 「초기화」 로 보이고, 보는 사람 언어마다 다른 글자가 된다.
 *
 * 구운 레이아웃에서 노드를 떼어 레이아웃 엔진으로 실제로 그려 원문 그대로이고 빈 값이 아닌지 잰다.
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/profile-mypage-user-text-raw.yaml
 */
import { afterEach, describe, expect, it } from 'vitest';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import profile from '../../layouts/users/show.json';
import myComments from '../../layouts/partials/mypage/board/_my_comments.json';

type Node = Record<string, any>;

/** 사용자가 쓴 글자 — 번역 키 모양과 식 모양을 함께 둔다 */
const TEXT = '$t:common.reset 글자 {{1+1}}';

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

/** 글자 바인딩에 그 식이 든 첫 노드 */
function byText(layout: unknown, part: string): Node {
  const found = collect(layout, (n) => typeof n.text === 'string' && n.text.includes(part))[0];
  if (!found) throw new Error(`글자 바인딩을 찾지 못함: ${part}`);
  return found;
}

let cleanup: (() => void) | null = null;

/**
 * 한 줄의 문맥(반복 변수)에서 노드를 그린다.
 *
 * @param itemVar 반복 변수 이름
 * @param row 그 줄의 값
 * @param nodes 그릴 노드
 * @returns 그려진 글자 목록(`data-role` 순)
 */
async function renderRow(itemVar: string, row: Node, nodes: Node[]): Promise<Array<string | null>> {
  const children = nodes.map((node, i) => ({ ...node, id: `cell_${i}`, if: undefined, props: { ...node.props, 'data-role': `cell-${i}` } }));
  const layout = { version: '1.0.0', layout_name: 'mini', components: [{ id: 'host', type: 'basic', name: 'Div', iteration: { source: '{{_local.rows}}', item_var: itemVar }, children }] };
  const test = createLayoutTest(layout as any, { componentRegistry: createMockComponentRegistryWithBasics() as any, translations: { common: { reset: '초기화' } }, locale: 'ko', initialState: { _local: { rows: [row] } } });
  const { container } = await test.render();
  cleanup = test.cleanup;

  return nodes.map((_n, i) => container.querySelector(`[data-role="cell-${i}"]`)?.textContent ?? null);
}

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

describe('공개 프로필 — 회원 항목', () => {
  // @scenario case=profile_file_name
  // @effects public_profile_fields_show_user_text_verbatim
  it('첨부 파일 이름이 원문 그대로 보인다', async () => {
    expect(await renderRow('profileFile', { url: '/f/1', name: TEXT, is_image: false }, [byText(profile, 'profileFile.name')])).toEqual([TEXT]);
  });

  // @scenario case=profile_value
  // @effects public_profile_fields_show_user_text_verbatim
  it('항목 값(회원이 적은 글자)이 원문 그대로 보인다', async () => {
    expect(await renderRow('profileField', { key: 'intro', label: '소개', type: 'text', value_display: TEXT }, [byText(profile, 'profileField.value_display')])).toEqual([TEXT]);
  });
});

describe('마이페이지 — 내가 쓴 댓글', () => {
  // @scenario case=my_comment_row
  // @effects my_comment_rows_show_user_text_verbatim
  it('게시판 이름·원글 제목·댓글 본문이 원문 그대로 보인다', async () => {
    const row = { id: 1, board_name: `${TEXT} 판`, post_title: `${TEXT} 제목`, content: `${TEXT} 본문`, is_blinded: false };
    const shown = await renderRow('comment', row, [byText(myComments, 'comment.board_name'), byText(myComments, 'comment.post_title'), byText(myComments, 'comment.content}}')]);

    expect(shown).toEqual([`${TEXT} 판`, `${TEXT} 제목`, `${TEXT} 본문`]);
  });
});
