/**
 * @file board-post-fields-form.test.ts
 * @description 글쓰기·수정 폼이 게시판의 글 추가 항목을 본문 위에 그리고 그 값을 저장 요청에 싣는지
 *
 * 항목은 글쓰기 메타(form_meta)의 `board.post_fields` 가 준다. 회원과 비회원, 새 글과 수정, 답글이 같은 칸을 쓴다.
 * 항목이 없는 게시판에서는 화면과 저장 본문이 종전과 같아야 하므로 그 경우를 함께 잠근다.
 *
 * @scenario-manifest tests/scenarios/board-post-fields-user.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import postForm from '../../layouts/partials/board/form/_post_form.json';
import fieldsPartial from '../../layouts/partials/board/_post_fields.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }})을 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2).replace(/^raw:/, ''), context);
}

/** 객체 나무 전체(자식, 액션 포함)에서 조건에 맞는 노드를 모두 모은다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && predicate(node)) out.push(node);
  for (const value of Object.values(node)) findAll(value, predicate, out);
  return out;
}

/** id 로 노드 하나를 찾는다 */
const byId = (root: any, id: string): Node => findAll(root, (n) => n.id === id)[0];

const dateField = { key: 'event_date', name: 'post_fields.event_date', type: 'date', label: '행사일', required: true, options: [], constraints: {} };
const regionField = { key: 'region', name: 'post_fields.region', type: 'choice', label: '지역', required: false, options: [{ value: 'seoul', label: '서울' }], constraints: {}, default: 'seoul' };
const guest = { currentUser: [] };
const member = { currentUser: { uuid: 'u-1' } };

/** 글쓰기 메타와 폼 값을 받은 화면의 문맥 */
function screen(postFields: unknown, _local: Record<string, unknown> = {}, _global: Record<string, unknown> = member, route: Record<string, unknown> = { slug: 'free' }) {
  return { form_meta: { data: { board: { name: '행사', ...(postFields === undefined ? {} : { post_fields: postFields }) } } }, form_data: { data: {} }, route, query: {}, _global, _local };
}

const host = findAll(postForm, (n) => n.iteration?.item_var === 'boardPostFieldGroup')[0];
const saveCall = findAll(postForm, (n) => n.handler === 'apiCall' && typeof n.target === 'string' && n.target.includes("'/posts'"))[0];
const body = (ctx: Record<string, unknown>) => JSON.parse(JSON.stringify(evaluate(saveCall.params.body, ctx)));
const row = (fieldsPartial as Node).children[0] as Node;
const input = findAll(fieldsPartial, (n) => n.name === 'MemberFieldInput')[0];

describe('글쓰기 폼 — 글 추가 항목', () => {
  // @scenario case=form_fields
  // @effects no_fields_form_unchanged
  it('항목이 없는 게시판(과 항목을 모르는 옛 응답)에서는 묶음을 그리지 않고 저장 본문에도 싣지 않는다', () => {
    for (const fields of [undefined, []]) {
      const ctx = screen(fields, { form: { title: '제목', post_fields: {} }, tempKey: 'tk' });
      expect(evaluate(host.iteration.source, ctx)).toEqual([]);
      expect(Object.keys(body(ctx))).not.toContain('post_fields');
    }
  });

  // @scenario case=form_fields
  // @effects form_fields_shown_to_member_and_guest, form_fields_between_title_and_editor
  it('회원, 비회원, 새 글, 수정 모두 같은 항목을 제목과 본문 편집기 사이에 그린다', () => {
    for (const global of [member, guest]) {
      for (const route of [{ slug: 'free' }, { slug: 'free', id: '7' }]) {
        const [group] = evaluate(host.iteration.source, screen([dateField, regionField], {}, global, route));
        expect(group.fields.map((f: Node) => f.key)).toEqual(['event_date', 'region']);
      }
    }
    expect(JSON.stringify(host)).toContain('partials/board/_post_fields');
    const order = JSON.stringify((postForm as Node).children);
    const at = (needle: string) => order.indexOf(needle);
    expect(at('"name":"title"')).toBeGreaterThan(-1);
    expect(at('boardPostFieldGroup')).toBeGreaterThan(at('"name":"title"'));
    expect(at('html_editor')).toBeGreaterThan(at('boardPostFieldGroup'));
  });

  // @scenario case=form_fields
  // @effects form_values_bind_under_post_fields, form_required_mark_and_errors
  it('값은 폼 자동 바인딩으로 post_fields.{키} 에 담기고, 필수 별표와 칸 아래 오류가 항목 계약을 따른다', () => {
    expect(row.iteration.item_var).toBe('field');
    expect(input.props.name).toBe('{{field.name}}');
    expect(input.props.value).toBeUndefined();
    const star = byId(fieldsPartial, 'board_post_field_required_{{field.key}}');
    expect([evaluate(star.if, { field: dateField }), evaluate(star.if, { field: regionField })]).toEqual([true, false]);

    const errors = { 'post_fields.event_date': ['행사일 필드는 필수입니다.'], title: ['제목'] };
    expect(evaluate(host.iteration.source, screen([dateField], { errors }))[0].errors).toEqual(errors);
    const line = byId(fieldsPartial, 'board_post_field_error_{{field.key}}');
    const failed = { field: dateField, boardPostFieldGroup: { errors } };
    expect([evaluate(line.if, failed), evaluate(line.text, failed), evaluate(input.props.error, failed)]).toEqual([true, '행사일 필드는 필수입니다.', '행사일 필드는 필수입니다.']);
    expect(evaluate(line.if, { field: regionField, boardPostFieldGroup: { errors } })).toBe(false);
    expect(input.props.errorId).toBe('board_post_field_error_{{field.key}}');
    // 기간처럼 묶음인 유형은 하위 경로의 오류도 모으고, 앞부분만 같은 항목의 오류는 섞지 않는다
    const period = { field: { name: 'post_fields.period' }, boardPostFieldGroup: { errors: { 'post_fields.period.end': ['끝'], 'post_fields.period_note': ['길다'] } } };
    expect(evaluate(line.text, period)).toBe('끝');
  });

  // @scenario case=form_body
  // @effects new_post_body_uses_defaults, edit_body_sends_null_for_empty, only_drawn_fields_sent
  it('새 글은 손대지 않은 칸에 기본값을, 수정은 null 을 싣는다 (그려진 항목만)', () => {
    const fresh = body(screen([dateField, regionField], { form: { title: '제목', post_fields: { event_date: '2026-12-25', removed: 'x' } } }));
    expect(fresh.post_fields).toEqual({ event_date: '2026-12-25', region: 'seoul' });
    const route = { slug: 'free', id: '7' };
    const edited = body(screen([dateField, regionField], { form: { title: '제목', post_fields: { event_date: '2026-12-25' }, post_field_values: { event_date: '2026-01-01' } } }, member, route));
    expect(edited.post_fields).toEqual({ event_date: '2026-12-25', region: null });
    expect(Object.keys(edited)).not.toContain('post_field_values');
    // 수정 화면의 칸에도 기본값이 골라져 보이지 않는다
    expect(evaluate(host.iteration.source, screen([regionField], {}, member, route))[0].fields[0].default).toBeNull();
    expect(evaluate(host.iteration.source, screen([regionField]))[0].fields[0].default).toBe('seoul');
  });

  // @scenario case=form_body
  // @effects file_field_draws_uploader_and_is_not_in_body
  it('파일 항목은 입력칸 대신 업로더를 그리고, 어느 항목인지 알려 올리며, 저장 본문에는 싣지 않는다', () => {
    const photo = { key: 'photo', name: 'post_fields.photo', type: 'image', renderer: 'file', label: '사진', required: true, options: [], constraints: {}, file_rules: { extensions: ['jpg', 'png'], max_count: 2, max_size_mb: 3 } };
    // 표시 조건은 확장점에 있다 — 업로더 플러그인이 기본 업로더를 바꿔 끼워도 남는다
    const slot = findAll(fieldsPartial, (n) => n.type === 'extension_point' && n.name === 'attachment_uploader')[0];
    const uploader = findAll(slot, (n) => n.name === 'FileUploader')[0];
    const input = findAll(fieldsPartial, (n) => n.name === 'MemberFieldInput')[0];
    const ctx = (field: Node) => ({ field, _local: { tempKey: 'tk' }, route: { slug: 'event' }, form_data: { data: { post_field_values: { photo: [{ id: 3 }] } } } });
    expect([evaluate(slot.if, ctx(photo)), evaluate(input.if, ctx(photo))]).toEqual([true, false]);
    expect([evaluate(slot.if, ctx(dateField)), evaluate(input.if, ctx(dateField))]).toEqual([false, true]);
    expect([evaluate(uploader.props.accept, ctx(photo)), evaluate(uploader.props.maxFiles, ctx(photo)), evaluate(uploader.props.maxSize, ctx(photo))]).toEqual(['.jpg,.png', 2, 3]);
    expect(evaluate(uploader.props.initialFiles, ctx(photo))).toEqual([{ id: 3 }]);
    expect([evaluate(uploader.props.uploadParams.temp_key, ctx(photo)), evaluate(uploader.props.uploadParams.field_key, ctx(photo))]).toEqual(['tk', 'photo']);
    // 비회원은 비밀번호를 확인하고 받은 토큰으로 저장된 파일을 지운다 (회원은 토큰이 없다)
    const token = uploader.props.deleteHeaders['X-Board-Post-Verify-Token'];
    expect(evaluate(token, { _local: { verificationToken: 'tk1' } })).toBe('tk1');
    expect(evaluate(token, { _local: {} })).toBe('');
    // 바꿔 끼운 업로더도 같은 항목 표시와 확인 토큰을 받는다
    const contract = slot.props.uploader;
    expect(evaluate(contract.fields.field_key, ctx(photo))).toBe('photo');
    expect(contract.endpoints.deleteHeaders['X-Board-Post-Verify-Token']).toBe(token);
    expect(contract.triggerEvent).toBe(uploader.props.uploadTriggerEvent);
    // 저장 단추가 쏘는 신호 하나로 첨부와 함께 올라간다
    expect([uploader.props.autoUpload, uploader.props.uploadTriggerEvent]).toEqual([false, 'upload:board_attachments']);

    const sent = body(screen([dateField, photo], { form: { title: '제목', post_fields: { event_date: '2026-12-25', photo: [{ id: 3 }] } } }));
    expect(sent.post_fields).toEqual({ event_date: '2026-12-25' });
  });

  // @scenario case=form_layout
  // @effects short_fields_two_columns_on_wide
  it('넓은 화면에서는 숫자, 날짜 같은 짧은 칸을 두 칸씩, 좁은 화면에서는 한 칸씩 놓는다', () => {
    expect((fieldsPartial as Node).props.className).toContain('grid-cols-1');
    expect((fieldsPartial as Node).responsive['640-'].props.className).toContain('grid-cols-2');
    expect(evaluate(row.props.className, { field: dateField })).not.toContain('col-span-full');
    expect(evaluate(row.props.className, { field: regionField })).toContain('col-span-full');
  });
});
