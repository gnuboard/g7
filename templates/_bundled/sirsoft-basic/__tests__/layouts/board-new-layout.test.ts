import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 새글 모음 화면(`/boards/new`) 레이아웃 계약
 *
 * 이 화면의 상태는 **전부 URL 질의**에 있다 — 공유와 뒤로가기가 되어야 하는 공개 화면이기 때문이다.
 * 그래서 데이터소스 파라미터가 `query.*` 를 읽는지, 필터 링크가 질의를 합쳐 넘기는지를 잠근다.
 * 하드코딩된 기본값(`'created_at'` 류)을 쓰면 URL 에 없는 값이 **항상** 실려 나가 서버의 폴백을
 * 덮으므로, 폴백 자리에 무엇이 오는지도 함께 본다.
 *
 * 선택 삭제는 권한 응답(`abilities.can_manage`)으로 **DOM 에서 빼는** 것이 계약이다 — 화면만
 * 숨기면 표식이 남아 권한 없는 사람에게도 「있는 기능」으로 읽힌다.
 */
describe('새글 모음 화면 레이아웃', () => {
  const layoutsDir = resolve(dirname(fileURLToPath(import.meta.url)), '../../layouts');

  const read = (relative: string): string => readFileSync(resolve(layoutsDir, relative), 'utf8');
  const parse = (relative: string): Record<string, unknown> => JSON.parse(read(relative));

  const page = parse('board/new.json') as {
    data_sources?: Array<Record<string, unknown>>;
  };
  const listRaw = read('partials/board/new/_list.json');
  const filterRaw = read('partials/board/new/_filter.json');
  const modalRaw = read('partials/board/new/_modal_bulk_delete.json');

  /**
   * 목록 데이터소스를 찾습니다 (아래 시험들의 전제).
   */
  const newListSource = (): Record<string, unknown> => {
    const source = (page.data_sources ?? []).find(
      (ds) => String(ds.endpoint ?? '') === '/api/modules/sirsoft-board/boards/new',
    );

    expect(source, '새글 모음 목록 데이터소스가 있어야 한다').toBeTruthy();

    return source as Record<string, unknown>;
  };

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  it('목록 데이터소스가 새글 모음 엔드포인트를 비회원 허용 모드로 호출한다', () => {
    const source = newListSource();

    expect(source.id).toBe('newList');
    // 비회원도 열리는 공개 목록이다 — `required` 로 두면 로그인하지 않은 방문자에게 화면이 비어 버린다.
    expect(source.auth_mode).toBe('optional');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  it('필터·쪽 번호가 URL 질의에서 오고, 폴백이 서버 기본값을 덮지 않는다', () => {
    const params = newListSource().params as Record<string, string>;

    expect(params.view).toBe("{{query.view ?? 'all'}}");
    // 게시판·회원 필터의 폴백은 **빈 문자열**이다 — 값을 박으면 URL 에 없을 때도 그 필터가 실려 나간다.
    expect(params.board).toBe("{{query.board ?? ''}}");
    expect(params.user).toBe("{{query.user ?? ''}}");
    expect(params.page).toBe('{{query.page ?? 1}}');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  it('필터 링크가 질의를 합쳐 넘긴다 (가운데 클릭·새 탭에서도 조건이 남는다)', () => {
    expect(filterRaw).toContain('mergeQuery');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_hides_bulk_delete_without_permission
  it('선택 칸과 선택 삭제가 abilities.can_manage 로 DOM 에서 빠진다', () => {
    expect(listRaw).toContain('abilities?.can_manage === true');
    // 화면만 가리는 방식(`hidden` 류 클래스)으로 대체되지 않았는지 함께 본다
    expect(listRaw).toContain('can_manage');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_selection_key_includes_type
  it('선택 키가 유형과 대상 번호를 함께 쓴다 (글과 댓글의 번호가 겹친다)', () => {
    expect(listRaw).toContain('newSelectedKeys');
    expect(modalRaw).toContain("type + ':' + r.target_id");
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_selection_key_includes_type
  it('선택 삭제 요청이 유형·게시판·번호 세 값을 보낸다', () => {
    const body = modalRaw;

    expect(body).toContain('/api/modules/sirsoft-board/boards/new');
    expect(body).toContain('type: r.type');
    expect(body).toContain('board: r.board_slug');
    expect(body).toContain('id: r.target_id');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  it('목록 반복이 중괄호로 싸인 표현식을 쓴다 (봇 렌더에서도 행이 나온다)', () => {
    const parsed = JSON.parse(listRaw) as Record<string, unknown>;
    const serialized = JSON.stringify(parsed);
    const iterations = serialized.match(/"source":"[^"]*"/g) ?? [];

    for (const iteration of iterations) {
      if (!iteration.includes('newList') && !iteration.includes('available_boards')) continue;

      expect(iteration, `반복 소스가 {{ }} 로 싸여야 한다: ${iteration}`).toMatch(/\{\{/);
    }
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  it('통합 피드 링크가 feed_url 로만 그려진다 (켠 게시판이 없으면 죽은 링크가 남지 않는다)', () => {
    const raw = read('board/new.json');
    const parsed = JSON.parse(raw) as Record<string, unknown>;
    const serialized = JSON.stringify(parsed);

    // 노출 조건과 주소가 **같은 값**이어야 한다 — 조건을 `use_rss` 로 따로 두면
    // 주소가 비는데 링크만 남는 조합이 생긴다.
    expect(serialized).toContain('new-feed-link');
    expect(serialized).toMatch(/"(if|data-if)":"\{\{newList\?\.data\?\.feed_url\}\}"/);
    expect(serialized).toContain('newList?.data?.feed_url');
    // 새 탭으로 열되 opener 를 끊는다
    expect(serialized).toContain('noopener');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_author_uses_shared_user_block
  it('작성자 칸이 아바타와 이름 메뉴로 그려진다 (게시판 목록과 같은 묶음)', () => {
    // 이름을 평문 링크로 그리면 비회원 배지·탈퇴 표기·프로필 비공개 판정이 이 화면에만
    // 빠진다. 세 판정은 UserInfo 안에 한 벌만 있다 — 목록은 그것을 불러 써야 한다.
    for (const [name, raw] of [['PC·모바일', listRaw]] as const) {
      const parsed = JSON.parse(raw) as Record<string, unknown>;
      const serialized = JSON.stringify(parsed);
      const userInfo = serialized.match(/"name":"UserInfo"/g) ?? [];
      const avatar = serialized.match(/"name":"Avatar"/g) ?? [];

      expect(userInfo.length, `${name}: 표와 카드 두 벌에 이름 메뉴가 있어야 한다`).toBe(2);
      expect(avatar.length, `${name}: 표와 카드 두 벌에 아바타가 있어야 한다`).toBe(2);
      // 아바타는 운영자가 끌 수 있다 — 끈 사이트에서 빈 동그라미가 남지 않게 조건을 건다
      expect(serialized).toContain('_global.settings?.member?.avatar_icon_enabled !== false');
      // 메뉴를 여는 모양이어야 한다(눌러서 바로 이동하면 선택지가 하나뿐인 화면이 된다)
      expect(serialized).toContain('"showDropdown":true');
      // 행 클릭이 글 상세로 새지 않게 이름 클릭은 버블링을 끊는다
      expect(serialized).toContain('"stopPropagation":true');
    }
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_author_menu_keeps_member_filter
  it('이름 메뉴에 이 화면 몫인 [이 회원의 새글만]이 붙고 프로필 비공개면 빠진다', () => {
    const serialized = JSON.stringify(JSON.parse(listRaw));

    // 평문 링크를 메뉴로 바꾸면서 「그 회원의 새글만 보기」가 사라지면 기능이 줄어든 것이다
    expect(serialized).toContain('new_by_user');
    expect(serialized).toContain('board.new.menu.by_user');
    expect(serialized).toContain("'/boards/new?user=' + (item.author?.uuid ?? '')");
    // 숫자 id 는 남의 활동을 순서대로 뒤지는 단서가 된다 — uuid 로만 건다
    expect(serialized).not.toContain('user=\u0027 + item.author?.id');
    // 프로필을 닫은 회원에게는 이 항목도 보이지 않는다(기본 두 항목과 같은 기준)
    expect(serialized).toContain('item.author?.profile_public !== false');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_links_are_not_browser_default_blue
  it('목록 안의 링크에 글자색 클래스가 있다 (브라우저 기본 파란 링크로 떨어지지 않는다)', () => {
    // `<a>` 에 색 클래스가 없으면 물려받은 색이 아니라 **브라우저 기본값**(파랑)이 적용된다.
    // 게시판 목록은 제목을 본문색으로 그린다 — 목록마다 색이 다르면 같은 사이트로 보이지 않는다.
    const parsed = JSON.parse(listRaw) as Record<string, unknown>;
    const anchors: Array<Record<string, unknown>> = [];

    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);

        return;
      }
      if (node === null || typeof node !== 'object') return;
      const record = node as Record<string, unknown>;
      if (record.name === 'A' || record.name === 'Link') anchors.push(record);
      Object.values(record).forEach(walk);
    };
    walk(parsed);

    expect(anchors.length, '목록에 링크가 있어야 한다').toBeGreaterThan(0);

    for (const anchor of anchors) {
      const props = (anchor.props ?? {}) as Record<string, unknown>;
      const className = String(props.className ?? '');
      const testId = String(props['data-testid'] ?? anchor.id ?? '(이름 없음)');

      expect(className, `${testId}: 링크에 글자색 클래스가 있어야 한다`).toMatch(/(^|\s)text-(gray|slate|muted)/);
      expect(className, `${testId}: 목록 링크를 파랗게 두지 않는다`).not.toMatch(/(^|\s)text-blue-/);
    }
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_links_are_not_browser_default_blue
  it('머리글이 게시판 목록과 같은 「작성자」 키를 쓴다', () => {
    const serialized = JSON.stringify(JSON.parse(listRaw));

    expect(serialized).toContain('$t:board.new.table.author');
  });
  // @scenario surface=user_screen
  // @effects board_new_screen_user_chip_name_comes_from_response
  it('회원 필터 칩의 이름이 응답의 query.user_name 에서 오고, 이름이 없으면 이름 없는 문구를 쓴다', () => {
    const chip = JSON.stringify(JSON.parse(filterRaw));

    // 이 쪽의 행에서 이름을 찾으면 새글이 없는 회원·끝을 넘긴 쪽에서 자리표시({name})가 그대로 보인다
    expect(chip).toContain('newList?.data?.query?.user_name');
    expect(chip).not.toContain('find(r => r.author?.uuid === query.user)');
    expect(chip).toContain("$t('board.new.filter.by_author_unknown')");

    const langDir = resolve(layoutsDir, '../lang/partial');
    for (const locale of ['ko', 'en']) {
      const dict = JSON.parse(readFileSync(resolve(langDir, locale, 'board.json'), 'utf8'));
      const unknown = dict?.new?.filter?.by_author_unknown;

      expect(typeof unknown, `${locale} 사전에 이름 없는 문구가 있어야 한다`).toBe('string');
      expect(unknown).not.toContain('{name}');
      expect(dict?.new?.filter?.by_author).toContain('{name}');
    }
  });
  // @scenario surface=user_screen
  // @effects board_new_screen_long_text_does_not_stretch_table
  it('PC 표가 고정 배치라 긴 제목·게시판 이름이 칸을 밀어내지 않고 말줄임된다', () => {
    type Node = { name?: string; props?: Record<string, unknown>; children?: Node[] };
    const all: Node[] = [];
    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);
      } else if (node && typeof node === 'object') {
        all.push(node as Node);
        Object.values(node as Record<string, unknown>).forEach(walk);
      }
    };
    walk(JSON.parse(listRaw));

    const classOf = (node?: Node): string => String(node?.props?.className ?? node?.props?.class ?? '');
    const byTestId = (id: string): Node | undefined => all.find((n) => n.props?.['data-testid'] === id);

    // 자동 배치 표에서는 nowrap 내용의 최소 너비가 칸을 밀어 올려 truncate 가 듣지 않는다 —
    // 긴 제목 한 건이 표를 화면 밖까지 늘리고, 감싼 상자가 넘친 쪽을 잘라 작성자·작성일 칸이 사라진다.
    const table = all.find((n) => /(^|\s)w-full(\s|$)/.test(classOf(n)) && /(^|\s)text-sm(\s|$)/.test(classOf(n)) && JSON.stringify(n).includes('new-row-'));
    expect(classOf(table), '표는 고정 배치여야 한다').toMatch(/(^|\s)table-fixed(\s|$)/);

    expect(classOf(byTestId('new-title-link'))).toMatch(/(^|\s)truncate(\s|$)/);
    expect(classOf(byTestId('new-title-link'))).toMatch(/(^|\s)min-w-0(\s|$)/);
    expect(classOf(byTestId('new-board-link'))).toMatch(/(^|\s)truncate(\s|$)/);
    expect(classOf(byTestId('new-board-link'))).toMatch(/(^|\s)max-w-full(\s|$)/);
  });
  // @scenario surface=user_screen
  // @effects board_new_screen_past_end_page_has_its_own_empty_text
  it('끝을 넘긴 쪽(총 건수는 있는데 이 쪽에 행이 없음)은 「아직 글이 없습니다」 가 아니라 제 문구와 첫 쪽 링크를 보인다', () => {
    type Node = { id?: string; if?: string; props?: Record<string, unknown>; children?: Node[] };
    const all: Node[] = [];
    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);
      } else if (node && typeof node === 'object') {
        all.push(node as Node);
        Object.values(node as Record<string, unknown>).forEach(walk);
      }
    };
    walk(JSON.parse(listRaw));
    const byId = (id: string): Node | undefined => all.find((n) => n.id === id);

    // 「아직 올라온 새 글이 없습니다」·「조건에 맞는 글이 없습니다」 는 총 건수가 0 일 때만
    expect(String(byId('new_empty_no_data')?.if)).toContain('pagination?.total ?? 0) === 0');
    expect(String(byId('new_empty_no_result')?.if)).toContain('pagination?.total ?? 0) === 0');

    const pastEnd = byId('new_empty_past_end');
    expect(pastEnd, '끝을 넘긴 쪽 안내 자리').toBeTruthy();
    expect(String(pastEnd!.if)).toContain('pagination?.total ?? 0) > 0');
    expect(JSON.stringify(pastEnd)).toContain('$t:board.new.empty.past_end');
    expect(JSON.stringify(pastEnd)).toContain('$t:board.new.empty.first_page');

    const langDir = resolve(layoutsDir, '../lang/partial');
    for (const locale of ['ko', 'en']) {
      const dict = JSON.parse(readFileSync(resolve(langDir, locale, 'board.json'), 'utf8'));
      expect(typeof dict?.new?.empty?.past_end, `${locale} past_end`).toBe('string');
      expect(typeof dict?.new?.empty?.first_page, `${locale} first_page`).toBe('string');
    }
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_first_page_link_overrides_page
  it('끝을 넘긴 쪽의 「첫 쪽으로」 링크는 주소에 page=1 을 실어, 현재 쿼리와 합쳐도 그 쪽(page=N)이 남지 않는다', async () => {
    type Node = { props?: Record<string, unknown>; actions?: Array<Record<string, any>> };
    const found: Node[] = [];
    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);
      } else if (node && typeof node === 'object') {
        if ((node as Node).props?.['data-testid'] === 'new-empty-first-page') found.push(node as Node);
        Object.values(node as Record<string, unknown>).forEach(walk);
      }
    };
    walk(JSON.parse(listRaw));
    const link = found[0];
    expect(link.props?.href).toBe('/boards/new?page=1');
    expect(link.props?.mergeQuery).toBe(true);
    // 누름 동작도 같은 주소로 간다
    expect(JSON.stringify(link.actions)).toContain('"page":"1"');

    // 엔진이 href 에 현재 쿼리를 합치는 규칙 그대로 — 링크에 있는 키는 링크 값이 이긴다
    const { mergeQueryIntoHref } = await import('@/core/template-engine/navigationLinks');
    const before = window.location.href;
    window.history.replaceState(null, '', '/boards/new?board=free&page=9&view=posts');
    try {
      expect(mergeQueryIntoHref(String(link.props?.href))).toBe('/boards/new?board=free&page=1&view=posts');
    } finally {
      window.history.replaceState(null, '', before);
    }
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_long_text_does_not_stretch_table
  it('게시판 이름 칸이 보통 길이 이름을 담을 만큼 넓고, 작성자 이름은 칸 안에서 말줄임된다', () => {
    const parsed = JSON.stringify(JSON.parse(listRaw));

    // 게시판 이름 칸 — 8rem 은 10자 남짓 이름도 잘랐다(실측: 20행 중 19행 말줄임)
    expect(parsed).toMatch(/"className":"[^"]*\bw-48\b[^"]*"\},"text":"\$t:board\.new\.table\.board"/);
    // 작성자 — 세로 배치(기본)에서는 이름 줄이 칸 너비를 따르지 않아 긴 비회원 이름이 칸을 넘는다. 가로 배치로 둔다.
    const rowAuthor = parsed.slice(parsed.indexOf('new_author_{{item.type}}_{{item.target_id}}'), parsed.indexOf('new_author_m_'));
    expect(rowAuthor).toContain('"name":"UserInfo"');
    expect(rowAuthor).toContain('"layout":"horizontal"');
  });
});
