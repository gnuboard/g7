/**
 * E2E: 렌더러 화면 문맥 `_local` 공유와 자동바인딩 루트 다시 그리기 (배포 번들 기준, engine-v1.99.4)
 *
 * engine-v1.99.4 는 깊이 2 이상 렌더러가 부모 `_local` 을 복사하지 않고 함께 쓰게 했다(값은 같고 복사만 줄인다).
 * 단위 테스트는 React 커밋·브라우저 스케줄링을 모사하지 못하므로, 배포 번들로 실제 화면에서
 *  - 깊은 자동바인딩 칸에 친 값이 같은 루트의 여러 깊이·반복 행·형제 최상위 노드(다른 루트 렌더러)에 곧바로 같게 보이고
 *  - setState 로 같은 칸을 바꾸면 모든 자리가 새 값이 되며
 *  - 콘솔 error 가 없음을
 * 잠근다. 형제 최상위 노드의 표시는 자동바인딩 B 쓰기의 루트 다시 그리기(render:true 승격)에 기댄다 — 그 승격을 빼면 이 시험이 깨진다.
 *
 * 합성 레이아웃은 제품의 레이아웃 미리보기 API 로 등록한다(상속 없는 독립 레이아웃 — 기본 컴포넌트만).
 * 미리보기 레코드는 서비스가 자동 만료시킨다.
 *
 * 시나리오 축·효과는 매니페스트 tests/scenarios/engine-render-local-share.yaml 참조.
 */
import { test, expect, issueToken, authenticatePage } from './../fixtures/auth';

const span = (id: string, text: string) => ({ id, type: 'basic', name: 'Span', text });
const div = (id: string, children: unknown[]) => ({ id, type: 'basic', name: 'Div', children });
const title = "{{_local.form?.title ?? ''}}";

const layout = {
  version: '1.0.0',
  layout_name: '__e2e_engine_render_local_share',
  meta: { title: 'engine render local share e2e' },
  data_sources: [],
  init_actions: [{ handler: 'setState', params: { target: 'local', form: { title: 'init', note: 'n' }, hasChanges: false } }],
  components: [
    div('s_root', [
      {
        id: 's_form', type: 'basic', name: 'Div', dataKey: 'form', trackChanges: true,
        children: [div('s_d1', [div('s_d2', [div('s_d3', [
          { id: 's_input', type: 'basic', name: 'Input', props: { name: 'title', type: 'text' } },
          span('s_v_form_deep', title),
        ])])])],
      },
      span('s_v1', title),
      div('s_a', [div('s_b', [div('s_c', [span('s_v_deep', title)])])]),
      {
        id: 's_iter', type: 'basic', name: 'Div',
        iteration: { source: "{{[{k: 'r1'}, {k: 'r2'}]}}", item_var: 'row' },
        children: [span('s_row', "{{row.k + ':' + (_local.form?.title ?? '')}}")],
      },
      {
        id: 's_reset', type: 'basic', name: 'Button', props: { type: 'button', name: 's_reset' }, text: 'reset',
        actions: [{ type: 'click', handler: 'setState', params: { target: 'local', 'form.title': 'reset' } }],
      },
    ]),
    // 형제 최상위 노드 — 다른 루트 렌더러. 자동바인딩 B 쓰기의 루트 다시 그리기로만 새 값을 받는다
    div('s_side', [span('s_side_v', "{{(_local.form?.title ?? '') + '|' + (_local.hasChanges ? 1 : 0)}}")]),
  ],
};

test.describe('렌더러 _local 공유와 자동바인딩 루트 다시 그리기 (배포 번들)', () => {
  // @scenario layer=browser
  // @effects browser_typed_value_same_at_every_depth_and_sibling_root
  test('깊은 자동바인딩 칸에 친 값과 setState 값이 모든 깊이·반복 행·다른 루트에 같게 보이고 콘솔 error 가 없다', async ({ page, request }) => {
    const token = issueToken('core.templates.read');
    const res = await request.post(`/api/admin/templates/sirsoft-admin_basic/layouts/${layout.layout_name}/preview`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
      data: { content: layout },
    });
    expect(res.status()).toBe(200);
    const previewUrl: string = (await res.json()).data.preview_url;

    const errors: string[] = [];
    page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
    page.on('pageerror', (e) => errors.push(String(e)));

    await authenticatePage(page, token);
    await page.goto(previewUrl);
    await expect(page.locator('#s_v1')).toHaveText('init', { timeout: 30_000 });
    await expect(page.locator('#s_side_v')).toHaveText('init|0');

    const input = page.locator('input[name=title]');
    await input.click();
    await input.press('End');
    await input.pressSequentially('abc');
    const typed = 'initabc';
    await expect(input).toHaveValue(typed);
    for (const id of ['#s_v1', '#s_v_deep', '#s_v_form_deep']) {
      await expect(page.locator(id)).toHaveText(typed);
    }
    await expect(page.locator('#s_row')).toHaveText([`r1:${typed}`, `r2:${typed}`]);
    await expect(page.locator('#s_side_v')).toHaveText(`${typed}|1`);

    await page.locator('button[name=s_reset]').click();
    await expect(input).toHaveValue('reset');
    for (const id of ['#s_v1', '#s_v_deep', '#s_v_form_deep']) {
      await expect(page.locator(id)).toHaveText('reset');
    }
    await expect(page.locator('#s_row')).toHaveText(['r1:reset', 'r2:reset']);

    // 같은 칸을 다시 친다 — setState 뒤에도 자동바인딩이 새 값을 모든 자리에 싣는다
    await input.press('End');
    await input.pressSequentially('X');
    await expect(input).toHaveValue('resetX');
    await expect(page.locator('#s_v_deep')).toHaveText('resetX');
    await expect(page.locator('#s_side_v')).toHaveText('resetX|1');

    expect(errors).toEqual([]);
  });
});
