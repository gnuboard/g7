// e2e:allow Vitest 레이아웃 정적 계약 — 시험만 더함(제품 화면 무변경). 복사 확인 창→진행 배지→완료 흐름은 Playwright admin/board-copy-with-posts.spec.ts 가 덮는다.
import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 게시판 복사 — 「설정만」/「설정과 글 데이터」
 *
 * 복사 확인 창은 두 장의 라디오 카드로 방식을 고르고, 글 데이터를 고르면 요약 API 로 양을 보여 준다. 원본 글 관리 권한이
 * 없으면(목록 행 `abilities.can_copy_with_posts` false) 카드가 잠기고 이유 줄이 보인다. 목록 화면은 진행 중 작업이 있는 동안
 * 5초마다 작업 목록을 다시 부르고, 카드는 진행 중이면 수정·복사·삭제·사용 전환을 잠근다. 실패 작업은 목록 위 띠로 보인다.
 *
 * @scenario-manifest tests/scenarios/board-copy-with-posts.yaml
 */
const layouts = resolve(dirname(fileURLToPath(import.meta.url)), '../../../layouts/admin');
const load = (file: string): any => JSON.parse(readFileSync(resolve(layouts, file), 'utf8'));

const findById = (root: unknown, id: string): any => {
  let found: any;
  const walk = (node: unknown): void => {
    if (found) return;
    if (Array.isArray(node)) node.forEach(walk);
    else if (node && typeof node === 'object') {
      if ((node as any).id === id) {
        found = node;
        return;
      }
      Object.values(node as Record<string, unknown>).forEach(walk);
    }
  };
  walk(root);
  return found;
};

describe('관리자 게시판 목록 — 복사 확인 창', () => {
  const index = load('admin_board_index.json');

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_modal_offers_two_modes
  it('두 방식 카드가 라디오 묶음 안에 있다', () => {
    const group = findById(index, 'copy_scope');
    expect(group).toBeTruthy();
    expect(group.props.role).toBe('radiogroup');
    expect(findById(group, 'copy_scope_settings')).toBeTruthy();
    expect(findById(group, 'copy_scope_with_posts')).toBeTruthy();
  });

  // @scenario mode=with_posts, ability=locked, outcome=failed
  // @effects copy_with_posts_locked_without_ability
  it('글 데이터 카드는 can_copy_with_posts 가 아니면 고를 수 없고, 고르면 요약 API 를 부른다', () => {
    const card = findById(index, 'copy_scope_with_posts');
    const click = card.actions.find((a: any) => a.type === 'click');
    expect(click.if).toContain('can_copy_with_posts !== true');
    expect(JSON.stringify(click)).toContain('/admin/boards/{{_global.modal_data?.id}}/copy-summary');
    expect(JSON.stringify(index)).toContain('board-copy-with-posts-locked');
    // 이유 줄은 잠겼을 때만 보이고 이유 문장을 싣는다(D23)
    let reason: any;
    const walk = (n: any): void => {
      if (reason || !n || typeof n !== 'object') return;
      if (n.props?.['data-testid'] === 'board-copy-with-posts-locked') reason = n;
      else Object.values(n).forEach(walk);
    };
    walk(card);
    expect(reason, '이유 줄이 카드 안에 없습니다').toBeTruthy();
    const shown = (can: boolean | undefined): unknown =>
      new Function('_global', `return (${reason.if.replace(/^\{\{|\}\}$/g, '')});`)({ modal_data: { abilities: { can_copy_with_posts: can } } });
    expect(shown(false)).toBe(true);
    expect(shown(undefined)).toBe(true);
    expect(shown(true)).toBe(false);
    expect(JSON.stringify(reason)).toContain('"$t:sirsoft-board.admin.modals.copy.with_posts_locked"');
  });

  // @scenario mode=with_posts, ability=locked, outcome=failed
  // @effects copy_with_posts_locked_without_ability
  it('can_copy_with_posts 가 아니면 「설정과 글 데이터」 라디오 자체가 disabled 다 — 라디오 change 는 능력을 보지 않으므로 이것이 잠금이다', () => {
    const card = findById(index, 'copy_scope_with_posts');
    let radio: any;
    const walk = (n: any): void => {
      if (radio || !n || typeof n !== 'object') return;
      if (n.props?.id === 'board_copy_mode_with_posts') radio = n;
      else Object.values(n).forEach(walk);
    };
    walk(card);
    expect(radio, '글 데이터 라디오(board_copy_mode_with_posts)가 없습니다').toBeTruthy();
    const evalExpr = (expr: string, ctx: Record<string, unknown>): unknown =>
      // eslint-disable-next-line no-new-func
      new Function(...Object.keys(ctx), `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(...Object.values(ctx));
    const state = (can: boolean | undefined) => ({ _global: { modal_data: { id: 1, abilities: { can_copy_with_posts: can } }, boardCopy: { mode: 'settings' } } });
    expect(typeof radio.props.disabled, 'disabled 는 능력 값에 묶인 식이어야 합니다').toBe('string');
    expect(Boolean(evalExpr(radio.props.disabled, state(false))), '능력 false 면 라디오가 잠긴다').toBe(true);
    expect(Boolean(evalExpr(radio.props.disabled, state(undefined))), '능력 값이 없어도 잠긴다').toBe(true);
    expect(Boolean(evalExpr(radio.props.disabled, state(true))), '능력 true 면 고를 수 있다').toBe(false);
    expect(evalExpr(radio.props['aria-describedby'], state(false)), '잠기면 이유 줄로 잇는다').toBe('board_copy_with_posts_locked');
    // 「설정만」 라디오는 능력과 무관하게 늘 고를 수 있다
    let settings: any;
    const walkS = (n: any): void => {
      if (settings || !n || typeof n !== 'object') return;
      if (n.props?.type === 'radio' && n.props?.value === 'settings') settings = n;
      else Object.values(n).forEach(walkS);
    };
    walkS(findById(index, 'copy_scope_settings'));
    expect(settings, '「설정만」 라디오가 없습니다').toBeTruthy();
    expect(settings.props.disabled ?? false).toBeFalsy();
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_modal_offers_two_modes
  it('라디오를 직접 누르면 요약 API 는 한 번만 — 라디오 change 가 부르고 거품으로 올라온 카드 click 은 건너뛴다', () => {
    const card = findById(index, 'copy_scope_with_posts');
    const cardClick = card.actions.find((a: any) => a.type === 'click');
    // 라디오 id 는 props 에 있다(findById 는 props 객체를 잡는다) — 노드를 찾는다
    const radio = (() => {
      let r: any;
      const walk = (n: any): void => {
        if (r || !n || typeof n !== 'object') return;
        if (n.props?.id === 'board_copy_mode_with_posts') r = n;
        else Object.values(n).forEach(walk);
      };
      walk(card);
      return r;
    })();
    const radioChange = radio.actions.find((a: any) => a.type === 'change');
    const evalIf = (expr: string, ctx: Record<string, unknown>): boolean =>
      // eslint-disable-next-line no-new-func
      Boolean(new Function(...Object.keys(ctx), `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(...Object.values(ctx)));
    const condOf = (action: any): string => action.if ?? action.params?.if ?? JSON.stringify(action).match(/"if":"(\{\{[^"]*\}\})"/)![1];
    // 상태가 바뀌기 전(둘 다 같은 상태를 읽는다)
    const before = { _global: { modal_data: { id: 1, abilities: { can_copy_with_posts: true } }, boardCopy: { mode: 'settings' } } };
    const fromRadio = { ...before, $event: { target: { name: '_boardCopyMode' } } };
    const fromCardText = { ...before, $event: { target: { name: undefined } } };
    const calls = [evalIf(condOf(radioChange), fromRadio), evalIf(condOf(cardClick), fromRadio)].filter(Boolean).length;
    expect(calls, '라디오 클릭 한 번 = 요약 호출 한 번').toBe(1);
    expect(evalIf(condOf(cardClick), fromCardText), '장의 글자·여백을 누르면 카드 click 이 고른다').toBe(true);
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_modal_sync_notice
  it('요약이 오기 전에는 [복사]가 잠기고, sync 큐면 안내를 보이며, 이동 query 에 copy_mode 를 싣는다', () => {
    const confirm = findById(index, 'copy_confirm_button');
    expect(confirm.props.disabled).toContain("_global.boardCopy?.mode === 'with_posts'");
    const disabled = (boardCopy: unknown): unknown =>
      new Function('_global', `return (${confirm.props.disabled.replace(/^\{\{|\}\}$/g, '')});`)({ boardCopy });
    expect(disabled({ mode: 'with_posts', summary: null })).toBe(true);
    expect(disabled({ mode: 'with_posts', summary: { posts: 1 } })).toBe(false);
    expect(disabled({ mode: 'settings', summary: null })).toBe(false);
    const nav = confirm.actions.find((a: any) => a.handler === 'navigate');
    expect(nav.params.path).toBe('/admin/boards/create');
    expect(nav.params.query.copy_mode).toContain('with_posts');
    expect(JSON.stringify(index)).toContain('summary?.queue_sync === true');
    expect(JSON.stringify(index)).toContain('sirsoft-board.admin.modals.copy.sync_notice');
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_modal_offers_two_modes
  it('글 데이터를 고르면 요약 줄이 받은 양(글·댓글·첨부 수·용량)을 보인다 — 요약이 온 뒤에만', () => {
    const box = findById(index, 'copy_summary');
    expect(box, '요약 상자(copy_summary)가 없습니다').toBeTruthy();
    expect(box.if).toContain("_global.boardCopy?.mode === 'with_posts'");
    const line = (box.children ?? []).find(
      (n: any) => typeof n?.text === 'string' && n.text.startsWith('$t:sirsoft-board.admin.modals.copy.summary|'),
    );
    expect(line, '요약 줄(copy.summary)이 없습니다').toBeTruthy();
    expect(line.if).toContain('_global.boardCopy?.summary != null');
    for (const slot of ['posts=', 'comments=', 'attachments=', 'size=']) {
      expect(line.text, `요약 줄에 ${slot} 자리가 없습니다`).toContain(slot);
    }
    expect(line.text).toContain('_global.boardCopy?.summary?.attachments_size_formatted');
  });
});

describe('관리자 게시판 목록 — 복사 진행·실패', () => {
  const index = load('admin_board_index.json');
  const card = load('partials/admin_board_index/_board_card_body.json');

  const source = (id: string) => index.data_sources.find((d: any) => d.id === id);

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_progress_polls_every_5s
  it('첫 조회에 진행 중 작업이 있을 때만 5초 주기 조회를 켜고, 끝나면 끈다', () => {
    const first = source('board_copy_jobs');
    const poll = source('board_copy_jobs_poll');
    for (const ds of [first, poll]) {
      expect(ds.endpoint).toBe('/api/modules/sirsoft-board/admin/board-copy-jobs');
      expect(ds.onSuccess.find((a: any) => a.handler === 'stopInterval').if).toContain('has_active !== true');
    }
    const start = first.onSuccess.find((a: any) => a.handler === 'startInterval');
    expect(start.params.intervalMs).toBe(5000);
    expect(start.if).toContain('has_active === true');
    expect(start.params.actions.map((a: any) => a.params.dataSourceId)).toEqual(['board_copy_jobs_poll']);
    expect(poll.auto_fetch).toBe(false);
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_finished_refreshes_board_list
  it('주기 조회 응답마다 게시판 목록을 다시 불러, 복사가 하나라도 끝나면 카드가 새 값이 된다', () => {
    // 성공 핸들러 식에는 `_global` 이 없다 — 조건에 `_global` 을 쓰면 늘 거짓이라 다시 부르지 않는다(브라우저 실측으로 찾은 결함)
    const refetch = source('board_copy_jobs_poll').onSuccess.find((a: any) => a.handler === 'refetchDataSource');
    expect(refetch.params.dataSourceId).toBe('boards');
    expect(refetch.if).toBeUndefined();
    for (const id of ['board_copy_jobs', 'board_copy_jobs_poll']) {
      expect(source(id).onSuccess.filter((a: any) => String(a.if ?? '').includes('_global'))).toHaveLength(0);
    }
    // 첫 조회는 목록을 두 번 부르지 않는다
    expect(source('board_copy_jobs').onSuccess.some((a: any) => a.handler === 'refetchDataSource')).toBe(false);
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_progress_polls_every_5s
  it('조회가 한 번 끊기거나 서버 오류가 나도 주기 조회를 이어 가고, 로그인·권한이 없을 때만 멈춘다', () => {
    // 오류에서 멈추면 복사가 끝나도 배지와 잠금이 새로고침 전까지 남는다
    const { errorHandling } = source('board_copy_jobs_poll');
    expect(errorHandling.default.handler).toBe('suppress');
    const stops = Object.keys(errorHandling).filter((code) => JSON.stringify(errorHandling[code]).includes('stopInterval'));
    expect(stops.sort()).toEqual(['401', '403']);
    for (const code of stops) expect(errorHandling[code].params.id).toBe('board_copy_poll');
    expect(source('board_copy_jobs').errorHandling.default.handler).toBe('suppress');
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_progress_polls_every_5s
  it('성공 핸들러 식이 엔진이 넘기는 response 모양({ data: 응답 봉투, sourceId })에서 작업 목록·진행 여부를 읽는다', () => {
    // DataSourceManager 는 onSuccess 에 `response = { data: <API 응답 JSON>, sourceId }` 를 넘긴다 — 본문은 response.data.data.
    // 한 겹을 빠뜨리면 작업 목록이 늘 빈 배열이 되어 배지·5초 조회·실패 띠가 모두 사라진다(브라우저 실측으로 찾은 결함)
    const envelope = { success: true, data: { jobs: [{ id: 4, status: 'failed', error_code: 'source_deleted' }], has_active: true } };
    for (const id of ['board_copy_jobs', 'board_copy_jobs_poll']) {
      const ds = source(id);
      const response = { data: envelope, sourceId: id };
      const evalExpr = (expr: string) => new Function('response', `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(response);
      const set = ds.onSuccess.find((a: any) => a.handler === 'setState');
      expect(evalExpr(set.params.boardCopyJobs)).toEqual(envelope.data.jobs);
      expect(evalExpr(ds.onSuccess.find((a: any) => a.handler === 'stopInterval').if)).toBe(false);
    }
    expect(evalStart()).toBe(true);
    function evalStart() {
      const start = source('board_copy_jobs').onSuccess.find((a: any) => a.handler === 'startInterval');
      return new Function('response', `return (${start.if.replace(/^\{\{|\}\}$/g, '')});`)({ data: envelope });
    }
  });

  // @scenario mode=with_posts, ability=allowed, outcome=failed
  // @effects copy_failed_band_dismiss
  it('실패 작업마다 띠를 그리고 닫기 단추가 dismiss API 를 부른다', () => {
    const band = findById(index, 'copy_failed_band_{{failedJob.id}}');
    expect(band.iteration.source).toContain("status === 'failed'");
    expect(JSON.stringify(band)).toContain('/board-copy-jobs/{{failedJob.id}}/dismiss');
    // 띠 문장 「{게시판 이름}」 복사에 실패했습니다 의 이름은 원본 게시판이다(와이어프레임 5-2 — 카드는 「… (복사본)」, 띠는 원본 이름)
    expect(JSON.stringify(band)).toContain('name: failedJob.source_board_name');
    // 복사본을 지우지 못한 실패는 「지웠습니다」 대신 남아 있다고 알린다
    expect(JSON.stringify(band)).toContain("failedJob.target_left_behind === true ? 'sirsoft-board.admin.board.index.copy_failed_band_left_behind' : 'sirsoft-board.admin.board.index.copy_failed_band'");
    // [닫기]는 닫기 API 와 같은 만들기 권한(목록 abilities.can_create)이 있을 때만 그린다 — 조회 권한만 있는 관리자는 띠를 보지만
    // 닫기 API 는 403 이라, 단추를 그리면 누를 때마다 오류 토스트만 난다
    const dismiss = band.children.find((c: any) => String(c.props?.['data-testid'] ?? '').startsWith('board-copy-failed-dismiss-'));
    expect(dismiss.if).toBe('{{boards?.data?.abilities?.can_create === true}}');
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects copy_running_locks_card_actions
  it('카드에 진행 배지가 있고, 진행 중이면 카드 동작이 잠긴다', () => {
    const text = JSON.stringify(card);
    expect(findById(card, 'board_copy_progress_{{copyJob.id}}')).toBeTruthy();
    expect(text).toContain('progressbar');
    // 잠금 네 곳(사용 전환·수정·복사·삭제)을 하나씩 평가한다 — 글자 수만 세면 두 곳이 빠져도 통과했다
    const locks: Record<string, string> = {};
    const walk = (n: any): void => {
      if (!n || typeof n !== 'object') return;
      if (n.id === 'active_toggle') locks.toggle = n.props.disabled;
      if (['edit', 'copy', 'delete'].includes(n.id) && n.label) locks[n.id] = n.disabled;
      Object.values(n).forEach(walk);
    };
    walk(card);
    expect(Object.keys(locks).sort()).toEqual(['copy', 'delete', 'edit', 'toggle']);
    const row = { id: 7, abilities: { can_update: true, can_create: true, can_delete: true } };
    const locked = (expr: string, jobs: unknown[]): unknown =>
      new Function('row', '_global', `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(row, { boardCopyJobs: jobs });
    for (const [name, expr] of Object.entries(locks)) {
      expect(locked(expr, [{ is_active: true, target_board_id: 7 }]), `${name} — 복사 중이면 잠긴다`).toBe(true);
      expect(locked(expr, [{ is_active: false, target_board_id: 7 }]), `${name} — 끝난 작업은 잠그지 않는다`).toBe(false);
      expect(locked(expr, [{ is_active: true, target_board_id: 8 }]), `${name} — 다른 게시판의 작업은 잠그지 않는다`).toBe(false);
    }
    // 「복사 중 n/N」의 숫자는 직접 바인딩으로 그린다 — 카드 격자 안 반복 변수는 번역 인자로 넘어가지 않아
    // `$t:…|processed={{copyJob…}}` 로 쓰면 「복사 중 /」로 비어 보였다(브라우저 실측)
    expect(text).toContain('{{copyJob.processed_roots ?? 0 | number}}/{{copyJob.total_roots ?? 0 | number}}');
    expect(text).not.toMatch(/\$t:[^"]*\|[a-z_]+=\{\{copyJob\./);
  });
});

describe('게시판 추가 화면 — 복사 방식 띠', () => {
  const form = load('admin_board_form.json');

  // @scenario mode=with_posts, ability=locked, outcome=completed
  // @effects board_form_copy_band
  it('복사로 열렸을 때만 띠가 보이고, 글 데이터는 copy_source.can_copy_with_posts 로 잠긴다', () => {
    const band = findById(form, 'copy_scope_band');
    expect(band).toBeTruthy();
    expect(band.if).toContain('copy_source');
    expect(JSON.stringify(band)).toContain('copy_source?.can_copy_with_posts !== true');
    expect(JSON.stringify(band)).toContain('copy_mode');
  });
});

describe('게시판 수정 화면 — 복사 중 잠금 (S17)', () => {
  const form = load('admin_board_form.json');

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects target_locked_while_copying
  it('복사 중인 복사본이면 읽기 전용(저장 잠김)이 되고 띠가 복사 잠금 문구를 보인다', () => {
    expect(form.computed.isReadOnly).toContain('copy_in_progress === true');
    const banner = findById(form, 'read_only_banner');
    expect(banner.if).toBe('{{_computed.isReadOnly}}');
    expect(JSON.stringify(banner)).toContain('copy_in_progress === true ? \'$t:sirsoft-board.admin.board.index.copy_locked_menu\'');
    const save = findById(form, 'footer_save_button');
    expect(save.props.disabled).toContain('_computed.isReadOnly');
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects target_locked_while_copying
  it('복사 중이면 5초마다 끝났는지 보고, 끝나면 폼을 다시 받아 잠금을 푼다', () => {
    const source = (id: string): any => form.data_sources.find((d: any) => d.id === id);
    const actionsOf = (node: any): any[] => [node].flat().flatMap((a: any) => (a?.handler === 'sequence' ? a.actions : [a]));
    const run = (action: any, copying: boolean | undefined): unknown =>
      new Function('response', `return (${action.if.replace(/^\{\{|\}\}$/g, '')});`)({ data: { success: true, data: { copy_in_progress: copying } } });
    const byHandler = (id: string, handler: string, target?: string): any =>
      actionsOf(source(id).onSuccess).find((a: any) => a.handler === handler && (!target || a.params.dataSourceId === target));

    const start = byHandler('boards', 'startInterval');
    expect(start.params.intervalMs).toBe(5000);
    expect(start.params.actions[0].params.dataSourceId).toBe('board_form_copy_poll');
    expect([run(start, true), run(start, false), run(start, undefined)]).toEqual([true, false, false]);
    // 다른 게시판 폼·만들기 폼으로 넘어가면 주기를 멈춘다 — 멈추지 않으면 쓰던 폼을 다시 받아 덮는다
    const stop = byHandler('boards', 'stopInterval');
    expect([run(stop, true), run(stop, false), run(stop, undefined)]).toEqual([false, true, true]);
    // 목록 화면과 다른 주기 이름 — 화면을 옮길 때 앞 화면의 정리가 뒤 화면의 주기를 멈추지 않는다
    expect([start.params.id, stop.params.id]).toEqual(['board_form_copy_timer', 'board_form_copy_timer']);
    expect(JSON.stringify(form)).toMatch(/"onUnmount":\[\{[^}]*"handler":"stopInterval"/);

    const poll = source('board_form_copy_poll');
    expect(poll.auto_fetch).toBe(false);
    const reload = byHandler('board_form_copy_poll', 'refetchDataSource', 'boards');
    const pollStop = byHandler('board_form_copy_poll', 'stopInterval');
    expect([run(reload, true), run(reload, false)]).toEqual([false, true]);
    expect([run(pollStop, true), run(pollStop, false)]).toEqual([false, true]);
    // 실패로 복사본이 지워지면(404) 멈추고 폼 소스를 다시 받아 없는 게시판 화면을 세운다
    expect(actionsOf(poll.errorHandling['404']).map((a: any) => a.handler)).toEqual(['stopInterval', 'refetchDataSource']);
    expect(poll.errorHandling.default.handler).toBe('suppress');
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects target_locked_while_copying
  it('추가 항목 탭도 복사 중에는 읽기 전용이다', () => {
    const run = (copying: boolean): unknown =>
      new Function('post_field_defs', 'boards', `return (${form.computed.postFieldsReadOnly.replace(/^\{\{|\}\}$/g, '')});`)(
        { data: { abilities: { can_update: true } } },
        { data: { copy_in_progress: copying } },
      );
    expect(run(true)).toBe(true);
    expect(run(false)).toBe(false);
  });

  // @scenario mode=with_posts, ability=allowed, outcome=completed
  // @effects board_form_copy_band
  it('권한 탭은 복사로 만들 때 원본 권한이 복사된다고 알리고, 비밀글을 끈 글 포함 복사는 빠지는 글을 알린다', () => {
    const notice = JSON.stringify(findById(load('partials/admin_board_form/_tab_permissions.json'), 'permissions_create_mode_notice'));
    expect(notice).toContain("_local.form?.copy_source ? '$t:sirsoft-board.admin.form.permissions.copy_mode_permissions_notice' : '$t:sirsoft-board.admin.form.permissions.create_mode_permissions_notice'");
    const skipped = findById(form, 'copy_secret_skipped');
    expect(JSON.stringify(skipped)).toContain('$t:sirsoft-board.admin.modals.copy.secret_skipped');
    const shown = (copy_mode: string, secret_mode: string): unknown =>
      new Function('_local', `return (${skipped.if.replace(/^\{\{|\}\}$/g, '')});`)({ form: { copy_mode, secret_mode } });
    expect(shown('with_posts', 'disabled')).toBe(true);
    expect(shown('with_posts', 'enabled')).toBe(false);
    expect(shown('settings', 'disabled')).toBe(false);
  });
});

describe('관리자 게시판 목록 — 복사 확인 창 안내 줄', () => {
  const index = load('admin_board_index.json');
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../../..');
  const modals = (locale: string): any =>
    JSON.parse(readFileSync(resolve(root, `resources/lang/partial/${locale}/admin/modals.json`), 'utf8'));

  /** id 노드까지의 조상 목록 */
  const ancestorsOf = (rootNode: unknown, id: string): any[] | null => {
    let found: any[] | null = null;
    const walk = (node: unknown, anc: any[]): void => {
      if (found) return;
      if (Array.isArray(node)) node.forEach((c) => walk(c, anc));
      else if (node && typeof node === 'object') {
        if ((node as any).id === id) {
          found = anc;
          return;
        }
        Object.values(node as Record<string, unknown>).forEach((v) => {
          if (v && typeof v === 'object') walk(v, [...anc, node]);
        });
      }
    };
    walk(rootNode, []);
    return found;
  };

  // @scenario mode=settings, ability=allowed, outcome=completed
  // @effects copy_modal_states_not_copied_items
  it('「반응·스크랩·신고·조회수는 복사하지 않습니다」 줄이 두 방식 모두에 보인다', () => {
    const line = findById(index, 'copy_info_not_copied');
    expect(line).toBeTruthy();
    expect(line.text).toBe('$t:sirsoft-board.admin.modals.copy.info_not_copied');
    expect(line.if).toBeUndefined();
    // 방식(설정만·설정과 글 데이터)에 따라 숨기는 조상이 없다 — 라디오 묶음 밖에 있다
    const anc = ancestorsOf(index, 'copy_info_not_copied');
    expect(anc).not.toBeNull();
    for (const a of anc!) expect(String(a.if ?? '')).not.toContain('mode');
    expect(anc!.some((a) => a.id === 'copy_scope')).toBe(false);
    expect(modals('ko').copy.info_not_copied).toBe('반응·스크랩·신고·조회수는 복사하지 않습니다.');
    expect(typeof modals('en').copy.info_not_copied).toBe('string');
  });

  // @scenario mode=settings, ability=allowed, outcome=completed
  // @effects copy_modal_states_not_copied_items
  it('복사 항목 줄이 「설정·권한·관리자 명단·분류·글쓰기 양식·추가 항목 정의」를 말한다', () => {
    const copied = findById(index, 'copy_info_copied');
    expect(JSON.stringify(copied)).toContain('$t:sirsoft-board.admin.modals.copy.info_copied');
    expect(modals('ko').copy.info_copied).toBe('설정·권한·관리자 명단·분류·글쓰기 양식·추가 항목 정의가 함께 복사됩니다.');
  });
});
