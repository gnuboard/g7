import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 관리자 게시판 화면 — 사용자가 쓴 글자는 번역 면제(raw:)로 묶는다
 *
 * 렌더러는 값을 끼운 뒤 문자열의 `$t:` 를 번역한다. 제목만 raw 로 묶고 같은 행의 작성자 이름·분류, 글 본문을 그리는
 * 표시 확장점은 그대로 두면 같은 결함이 옆 칸에 남는다. 편집기 확장점에는 붙이지 않는다 — 편집기 플러그인이 값을
 * 액션 인자로 받으면 표식이 섞인다.
 *
 * @scenario-manifest tests/scenarios/board-new-screen.yaml
 */
describe('관리자 게시판 화면 — 사용자 입력 바인딩의 raw', () => {
  const base = resolve(dirname(fileURLToPath(import.meta.url)), '../../../layouts/admin');
  const read = (file: string): string => readFileSync(resolve(base, file), 'utf8');

  // @scenario surface=admin_screen
  // @effects board_admin_user_text_bindings_are_raw
  it('게시글 관리 목록의 작성자 이름·실명·분류가 raw 다', () => {
    const raw = read('admin_board_posts_index.json');

    expect(raw).toContain('"text": "{{raw:row.author.name}}"');
    // 대체 문구는 `$t()` 호출로 — 리터럴 `'$t:…'` 는 raw 안에서 번역되지 않는다
    expect(raw).toContain("{{raw:row.author.name ?? $t('sirsoft-board.admin.posts.unknown_author')}}");
    expect(raw).toContain('"text": "{{raw:row.author.real_name}}"');
    expect(raw).toContain('"text": "{{raw:row.category}}"');
    expect(raw).not.toContain("'$t:sirsoft-board.admin.posts.unknown_author'");
  });

  // @scenario surface=admin_screen
  // @effects board_admin_user_text_bindings_are_raw
  it('글쓰기 폼의 링크 주소·제목 입력 값이 raw 다', () => {
    const raw = read('partials/admin_board_post_form/_form_fields.json');

    expect(raw).toContain("\"value\": \"{{raw:(_local.form?.links ?? [])[slot]?.url ?? ''}}\"");
    expect(raw).toContain("\"value\": \"{{raw:(_local.form?.links ?? [])[slot]?.title ?? ''}}\"");
  });

  // @scenario surface=admin_screen
  // @effects board_admin_user_text_bindings_are_raw
  it.each([
    ['partials/admin_board_post_detail/_post_card_content.json', ["{{raw:post?.data?.parent?.content ?? ''}}", '{{raw:post?.data?.content}}']],
    ['partials/admin_board_post_detail/_reply_card_content.json', ['{{raw:item?.content}}']],
    ['partials/admin_board_post_form/_parent_post.json', ['{{raw:form_meta?.data?.parent_post?.content}}']],
  ])('%s 의 본문 표시 확장점(html_content)과 기본 표시 컴포넌트의 content 가 raw 다', (file, bindings) => {
    const raw = read(file as string);

    for (const binding of bindings as string[]) {
      expect(raw, binding).toContain(`"content": "${binding}"`);
    }
    // 표시 자리에 raw 없는 본문 바인딩이 남아 있지 않다
    expect(raw).not.toMatch(/"content": "\{\{(?!raw:)[^"]*content[^"]*\}\}"/);
  });

  // @scenario surface=admin_screen
  // @effects board_admin_user_text_bindings_are_raw
  it.each([
    ['partials/admin_board_post_detail/_post_card_content.json', "slice(-1)[0]?.reason ?? '-'}}"],
    ['partials/admin_board_post_detail/_comment.json', "slice(-1)[0]?.reason ?? '-'}}"],
    ['partials/admin_board_reports_detail/_card_history.json', '{{raw:row.reason}}'],
  ])('%s 의 처리 사유가 raw 다', (file, tail) => {
    const raw = read(file as string);
    const bindings = (raw.match(/\{\{[^{}]*\.reason\b[^{}]*\}\}/g) ?? []).filter((b) => b.endsWith((tail as string).slice(-12)));

    expect(bindings.length).toBeGreaterThan(0);
    expect(bindings.filter((b) => !b.startsWith('{{raw:'))).toEqual([]);
  });
});
