import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 게시판 권한 세분화의 관리자 화면
 *
 * - 관리자 글쓰기: HTML 사용 권한이 없으면 HTML 편집기 대신 글자 편집기를 그리고, 강등된 글에는 경고 띠를 보인다.
 * - 게시판 권한 탭·환경설정 기본 권한 탭: 권한 설명은 역할 입력칸(TagInput) **아래**에 둔다. 게시판 권한 탭 머리에는
 *   목록 보기·글 읽기 분리 안내 줄이 있다.
 *
 * @scenario-manifest tests/scenarios/board-reply-html-permission.yaml
 */
const layouts = resolve(dirname(fileURLToPath(import.meta.url)), '../../../layouts/admin');
const load = (file: string): any => JSON.parse(readFileSync(resolve(layouts, file), 'utf8'));

const collect = (root: unknown, pred: (n: any) => boolean): any[] => {
  const out: any[] = [];
  const walk = (node: unknown): void => {
    if (Array.isArray(node)) node.forEach(walk);
    else if (node && typeof node === 'object') {
      if (pred(node)) out.push(node);
      Object.values(node as Record<string, unknown>).forEach(walk);
    }
  };
  walk(root);
  return out;
};

describe('관리자 글쓰기 — HTML 사용 권한', () => {
  const fields = load('partials/admin_board_post_form/_form_fields.json');

  // @scenario surface=admin_post_form, access=denied
  // @effects admin_post_form_text_editor_without_html_permission
  it('HTML 편집기와 글자 편집기가 can_use_html 로 갈린다', () => {
    const html = collect(fields, (n) => n.name === 'html_editor' && String(n.if ?? '').includes('can_use_html !== false'));
    const text = collect(fields, (n) => n.name === 'HtmlEditor' && String(n.if ?? '').includes('can_use_html === false'));
    expect(html).toHaveLength(1);
    expect(text).toHaveLength(1);
    expect(text[0].props.isHtml).toBe(false);
  });

  // @scenario surface=admin_post_form, access=denied
  // @effects admin_post_form_html_downgraded_alert
  it('강등된 글에는 경고 띠가 보인다', () => {
    const alert = collect(fields, (n) => n.id === 'admin_post_form_html_downgraded');
    expect(alert).toHaveLength(1);
    expect(alert[0].if).toContain('html_downgraded === true');
    expect(alert[0].props.role).toBe('alert');
    // 띠는 수정 화면 위 — 제목 입력보다 먼저 나온다(D6·5-4)
    const order = collect(fields, (n) => n.id === 'admin_post_form_html_downgraded' || n.props?.name === 'title');
    expect(order[0].id).toBe('admin_post_form_html_downgraded');
    expect(order.some((n) => n.props?.name === 'title')).toBe(true);
  });
});

describe('권한 탭 — 설명은 입력칸 아래 (D17)', () => {
  // @scenario surface=board_form_permissions
  // @effects permission_desc_below_taginput
  it('게시판 권한 탭: 관리자용·사용자용 행 모두 설명이 TagInput 뒤에 온다', () => {
    const tab = load('partials/admin_board_form/_tab_permissions.json');
    const rows = collect(tab, (n) => /^(admin|user)_perm_row_/.test(String(n.id ?? '')));
    expect(rows).toHaveLength(2);
    for (const row of rows) {
      const kids: any[] = row.children ?? [];
      const tag = kids.findIndex((c) => c.name === 'TagInput');
      const desc = kids.findIndex((c) => String(c.text ?? '').endsWith('_desc'));
      expect(tag).toBeGreaterThanOrEqual(0);
      expect(desc).toBeGreaterThan(tag);
    }
  });

  // @scenario surface=board_settings_permissions
  // @effects permission_desc_below_taginput
  it('환경설정 기본 권한 탭: 설명이 TagInput 과 같은 칸에서 TagInput 뒤에 온다', () => {
    const tab = load('partials/admin_board_settings/_tab_board_settings_permissions.json');
    const tagHolders = collect(tab, (n) => Array.isArray(n.children) && n.children.some((c: any) => c.name === 'TagInput'));
    expect(tagHolders.length).toBe(2);
    for (const holder of tagHolders) {
      const kids: any[] = holder.children;
      const tag = kids.findIndex((c) => c.name === 'TagInput');
      const desc = kids.findIndex((c) => String(c.text ?? '').endsWith('_desc'));
      expect(desc).toBeGreaterThan(tag);
    }
    // 라벨 옆에는 설명을 두지 않는다
    const labelDescs = collect(tab, (n) => n.name === 'Span' && String(n.text ?? '').endsWith('_desc'));
    expect(labelDescs).toHaveLength(0);
  });

  // @scenario surface=board_form_permissions
  // @effects permission_tab_list_read_notice
  it('게시판 권한 탭 머리에 목록 보기·글 읽기 안내 줄이 있다', () => {
    const tab = load('partials/admin_board_form/_tab_permissions.json');
    const notice = collect(tab, (n) => n.id === 'permissions_list_read_notice');
    expect(notice).toHaveLength(1);
    expect(JSON.stringify(notice[0])).toContain('sirsoft-board.admin.form.permissions.list_read_notice');
  });
});

describe('권한 탭 — 새 권한 키 라벨', () => {
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../../..');
  const lang = (locale: string): any =>
    JSON.parse(readFileSync(resolve(root, `resources/lang/partial/${locale}/board.json`), 'utf8'));
  const NEW_KEYS = ['posts.list', 'posts.write-reply', 'posts.use-html'];
  /** `$t:sirsoft-board.board.permissions.<키>` 를 언어 파일의 permissions 트리에서 찾는다 */
  const lookup = (tree: any, key: string): unknown => {
    const [group, ...rest] = key.split('.');
    return tree?.[group]?.[rest.join('.')];
  };

  // @scenario surface=board_form_permissions
  // @effects permission_tab_new_key_labels
  it('권한 행 라벨·설명은 `$t:sirsoft-board.board.permissions.{키}`·`{키}_desc` 로 그린다', () => {
    const tab = JSON.stringify(load('partials/admin_board_form/_tab_permissions.json'));
    expect(tab).toContain('"$t:sirsoft-board.board.permissions.{{perm?.name}}"');
    expect(tab).toContain('"$t:sirsoft-board.board.permissions.{{perm?.name}}_desc"');
    const settings = JSON.stringify(load('partials/admin_board_settings/_tab_board_settings_permissions.json'));
    expect(settings).toContain('"$t:sirsoft-board.board.permissions.{{perm?.[0]}}"');
    expect(settings).toContain('"$t:sirsoft-board.board.permissions.{{perm?.[0]}}_desc"');
  });

  // @scenario surface=board_form_permissions
  // @effects permission_tab_new_key_labels
  it.each(['ko', 'en'])('%s 언어 파일에 새 키 3개의 라벨·설명이 있다', (locale) => {
    const tree = lang(locale).permissions;
    for (const key of NEW_KEYS) {
      expect(typeof lookup(tree, key), `${locale} permissions.${key}`).toBe('string');
      expect(String(lookup(tree, key)).length).toBeGreaterThan(0);
      expect(typeof lookup(tree, `${key}_desc`), `${locale} permissions.${key}_desc`).toBe('string');
    }
  });

  // @scenario surface=board_form_permissions
  // @effects permission_tab_new_key_labels
  it('ko 설명 문구가 문구 대장 (a) 원문과 같다', () => {
    const tree = lang('ko').permissions;
    expect(lookup(tree, 'posts.list')).toBe('목록 보기');
    expect(lookup(tree, 'posts.list_desc')).toBe('게시글 목록에서 제목·작성자·날짜를 봅니다. 본문은 「글 읽기」가 있어야 열립니다');
    expect(lookup(tree, 'posts.read_desc')).toBe('게시글 상세(본문·첨부·댓글)를 봅니다');
    expect(lookup(tree, 'posts.write-reply_desc')).toBe(
      '답변글을 씁니다. 회원인 원글 작성자는 이 권한이 없어도 자기 글 묶음에 답변할 수 있습니다',
    );
    expect(lookup(tree, 'posts.use-html_desc')).toBe(
      '글·답변 본문을 HTML 편집기로 씁니다. 없으면 글자 편집기만 보이고 HTML 저장이 거부됩니다',
    );
  });

  // @scenario surface=board_form_permissions
  // @effects permission_tab_new_key_labels
  it('권한 탭은 정렬 없이 정의 순서대로 행을 그리고, 정의·기본값 순서는 목록 보기 → 글 읽기 → 글쓰기 → 답변 … HTML 이다', () => {
    const tab = load('partials/admin_board_form/_tab_permissions.json');
    const sources = collect(tab, (n) => n.iteration && String(n.iteration.source ?? '').includes('_local.form?.permissions'));
    expect(sources).toHaveLength(2);
    for (const s of sources) {
      expect(s.iteration.source).toContain('Object.entries(_local.form?.permissions ?? {})');
      expect(s.iteration.source).not.toContain('.sort(');
    }
    const userOrder = [
      'posts.list',
      'posts.read',
      'posts.write',
      'posts.write-reply',
      'posts.read-secret',
      'posts.write-notice',
      'posts.write-link',
      'posts.use-html',
    ];
    const defaults = JSON.parse(readFileSync(resolve(root, 'config/settings/defaults.json'), 'utf8'));
    const defaultKeys = Object.keys(defaults.defaults.basic_defaults.default_board_permissions).filter((k) =>
      k.startsWith('posts.'),
    );
    expect(defaultKeys).toEqual(userOrder);
    const config = readFileSync(resolve(root, 'config/board.php'), 'utf8');
    const configKeys = [...config.matchAll(/^\s{8}'(posts\.[a-z-]+)' => \[/gm)].map((m) => m[1]);
    expect(configKeys).toEqual(userOrder);
  });
});

describe('게시판 권한 탭 — 그룹 관리자 역할', () => {
  // @scenario surface=board_form_permissions
  // @effects group_admin_role_tags_stay_hidden
  it('걸러 낸 역할 값이 폼 원값으로 덮이지 않게 자동 바인딩을 끈다', () => {
    const inputs = collect(load('partials/admin_board_form/_tab_permissions.json'), (n) => String(n.props?.name ?? '').startsWith('permissions.'));

    expect(inputs).toHaveLength(2);
    for (const input of inputs) {
      expect(input.props.value).toContain("startsWith('sirsoft-board.groups.')");
      expect(input.props.autoBinding).toBe(false);
    }
  });
});

describe('관리자 글 목록 — 좁은 화면의 검색 줄', () => {
  // @scenario surface=admin_post_list
  // @effects narrow_search_input_stays_readable
  it('줄을 바꿀 수 있고 검색칸에 최소 폭이 있다', () => {
    const list = load('admin_board_posts_index.json');
    const [row] = collect(list, (n) => n.id === 'search_row');
    const [input] = collect(row, (n) => n.id === 'search_input');

    expect(row.props.className).toContain('board:flex-wrap');
    expect(input.props.className).toContain('board:min-w-[120px]');
    expect(input.props.className).not.toContain('board:min-w-0');
  });
});
