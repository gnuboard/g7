/**
 * 항목 추가·수정 창을 한 원본에서 만듭니다.
 *
 * 회원 항목, 게시판 글 추가 항목, 비회원 작성자 항목, 주문서 항목의 창은 같은 창이다. 화면이 서로 다른 확장에 있어 조각 하나를
 * 함께 불러 쓸 수 없고(조각은 자기 확장 안에서만 찾는다), 관리자 템플릿을 복사해 쓰는 사이트가 있어 확장이 템플릿의 새 부품에
 * 기댈 수도 없다. 그래서 회원 항목 창을 원본으로 두고 나머지 셋을 이 스크립트로 만든다.
 *
 * - 공통(유형 고르기, 유형별 옵션, 선택지, 닫기 확인, 저장 흐름)을 고칠 때: 원본(`SOURCE`)을 고치고 `--write` 를 돌린다.
 * - 한 창에만 있는 부분(공통 옵션 칸, 머리 설명): `targets/{이름}/` 을 고치고 `--write` 를 돌린다.
 *
 * 사용:
 *   node scripts/field-modal/sync-field-modals.mjs --write   # 세 창을 다시 쓴다 (뒤이어 클래스 변환과 .json 굽기를 돌린다)
 *   node scripts/field-modal/sync-field-modals.mjs --check   # 지금 파일이 원본과 맞는지 본다 (어긋나면 종료 코드 1)
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
export const ROOT = path.resolve(HERE, '../..');

export const SOURCE = 'templates/_bundled/sirsoft-admin_basic/layouts/partials/admin_settings/_modal_member_field_form.g7.html';

const BOARD = 'modules/_bundled/sirsoft-board/resources/layouts/admin/partials/admin_board_form/';
const CHECKOUT = 'modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials/admin_ecommerce_settings/';

/**
 * 만들 창 목록.
 *
 * - state: 창 상태가 담기는 전역 키. id: 창 id. ref: data-ref 앞부분. testid: data-testid 앞부분
 * - defs: 유형 목록과 정의 버전을 주는 데이터소스. lang: 문구 키 앞부분
 * - file_type, address: 파일·이미지 옵션과 주소 안내 블록을 둘지
 * - primary: [다음]·[저장] 단추의 클래스 (없으면 원본 그대로) — 그 화면의 기본 단추 색을 따른다
 */
export const TARGETS = {
  post: {
    file: BOARD + '_post_field_form_modal.g7.html',
    prefix: 'board',
    state: 'postFieldForm', id: 'post_field_form_modal', ref: 'post_field', testid: 'post-field',
    defs: 'post_field_defs', lang: 'sirsoft-board.admin.form.post_fields.',
    keyExample: 'event_date', file_type: true, primary: 'btn btn-primary flex-center gap-2',
    nouns: { writer: '글쓴이', value: '글에 저장된 값', owner: '글', screen: '글쓰기 화면' },
  },
  guest: {
    file: BOARD + '_guest_author_field_form_modal.g7.html',
    prefix: 'board',
    state: 'guestAuthorFieldForm', id: 'guest_author_field_form_modal', ref: 'guest_author_field', testid: 'guest-author-field',
    defs: 'guest_author_field_defs', lang: 'sirsoft-board.admin.form.post_fields.',
    keyExample: 'guest_phone', file_type: false, primary: 'btn btn-primary flex-center gap-2',
    nouns: { writer: '비회원', value: '비회원이 낸 값', owner: '글과 댓글', screen: '글쓰기 화면' },
  },
  checkout: {
    file: CHECKOUT + '_modal_checkout_field_form.g7.html',
    prefix: 'ecommerce',
    state: 'checkout_field_form_modal', id: 'checkout_field_form_modal', ref: 'checkout_field', testid: 'checkout-field',
    defs: 'checkoutFieldDefs', lang: 'sirsoft-ecommerce.admin.settings.checkout_fields.',
    keyExample: 'door_code', file_type: false, address: true,
    nouns: { writer: '주문하는 손님', value: '주문에 저장된 값', owner: '주문', screen: '주문서' },
  },
};

const read = (rel) => fs.readFileSync(path.join(ROOT, rel), 'utf8').replace(/\r\n/g, '\n');
const part = (name, file) => fs.readFileSync(path.join(HERE, 'targets', name, file), 'utf8').replace(/\r\n/g, '\n').replace(/\n+$/, '');

/** 한 줄이 맞는 자리부터 같은 들여쓰기의 닫는 태그까지의 줄 범위를 찾는다. */
function blockRange(lines, test) {
  const start = lines.findIndex(test);
  if (start < 0) throw new Error(`원본에서 블록을 찾지 못했습니다: ${test}`);
  const indent = lines[start].match(/^ */)[0];
  if (/<\/\w[\w-]*>\s*$/.test(lines[start]) || /\/>\s*$/.test(lines[start])) return [start, start];
  const end = lines.findIndex((line, i) => i > start && line.startsWith(`${indent}</`));
  if (end < 0) throw new Error(`블록의 끝을 찾지 못했습니다: ${lines[start].trim().slice(0, 80)}`);
  return [start, end];
}

/** 블록을 다른 줄로 바꾼다(빈 글이면 지운다). */
function replaceBlock(lines, test, text) {
  const [start, end] = blockRange(lines, test);
  const indent = lines[start].match(/^ */)[0];
  const next = text === '' ? [] : text.split('\n').map((line) => (line === '' ? line : indent + line));
  lines.splice(start, end - start + 1, ...next);
}

const has = (text) => (line) => line.includes(text);

/** 한 창의 글을 만든다 (클래스는 원본처럼 접두 없이). */
export function render(name, source = read(SOURCE)) {
  const t = TARGETS[name];
  let text = source;

  // 머리 설명과 창을 여는 줄
  const bodyStart = text.indexOf('    <div data-ref="member_field_form_root"');
  if (bodyStart < 0) throw new Error('원본의 창 본문을 찾지 못했습니다.');
  text = part(name, 'head.html') + '\n' + text.slice(bodyStart);

  const lines = text.split('\n');
  replaceBlock(lines, has('data-ref="member_field_form_declared_notice"'), '');
  replaceBlock(lines, (line) => line.includes("t.owner_type !== 'core'"), '');
  if (!t.file_type) replaceBlock(lines, has('data-ref="member_field_type_file"'), '');
  else {
    // 가입 화면 안내는 회원 항목에만 있다
    const note = lines.findIndex(has('form.c.file_signup_note'));
    lines.splice(note - 1, 3);
  }
  if (!t.address) replaceBlock(lines, has('data-ref="member_field_type_address"'), '');
  replaceBlock(lines, has('data-ref="member_field_type_extension"'), '');
  replaceBlock(lines, has('data-ref="member_field_common_options"'), part(name, 'options.html'));

  // 저장 요청 — 주소, 본문, 성공 뒤 처리
  const call = lines.findIndex(has('<api-call :auth_required="true"'));
  const indent = lines[call].match(/^ */)[0];
  lines.splice(call, 1, ...part(name, 'request.html').split('\n').map((line) => indent + line));
  const success = path.join(HERE, 'targets', name, 'success.html');
  if (fs.existsSync(success)) {
    const from = lines.findIndex((line, i) => i > call && line.trim() === '<success>');
    const [s, e] = blockRange(lines, (line) => line === lines[from] && lines.indexOf(line) >= 0 && line.trim() === '<success>');
    const ind = lines[s].match(/^ */)[0];
    lines.splice(s, e - s + 1, ...part(name, 'success.html').split('\n').map((line) => ind + line));
  }
  text = lines.join('\n');

  // 회원 항목에만 있는 구분(선언 항목)이 없다
  text = text.split("(_global.member_field_form_modal?.isNew === true || _global.member_field_form_modal?.form?.is_custom === true) &amp;&amp; ").join('');
  text = text.split('placeholder="job"').join(`placeholder="${t.keyExample}"`);

  if (t.primary) {
    const buttons = /(data-testid="member-field-form-(?:next|save)"[^\n]*? class=")[^"]*"/g;
    if ((text.match(buttons) ?? []).length !== 2) throw new Error('원본에서 [다음]·[저장] 단추를 찾지 못했습니다.');
    text = text.replace(buttons, `$1${t.primary}"`);
  }

  // 이름
  const swap = [
    ['close-modal target="member_field_form_modal"', `close-modal target="${t.id}"`],
    ['close-modal if="', 'close-modal if="'],
    ['member_field_form_modal', t.state],
    ['member_field_', `${t.ref}_`],
    ['member-field-', `${t.testid}-`],
    ['memberFieldDefs', t.defs],
    ['admin.settings.member.fields.', t.lang],
  ];
  text = text.replace(/(<close-modal if="[^"]*" target=")member_field_form_modal"/g, `$1${t.id}"`);
  for (const [a, b] of swap) text = text.split(a).join(b);

  // 자식 단추를 가리키는 선택자 클래스 — 클래스 변환기는 선택자 안의 이름을 바꾸지 않으므로 여기서 그 확장의 이름으로 적는다
  text = text.split('[&amp;_.btn]:').join(`${t.prefix}:[&amp;_.${t.prefix}-btn]:`);

  // 설명 글의 낱말 — 주석에만 쓰인다
  text = text.replace(/<!--[\s\S]*?-->/g, (comment) => comment
    .replace(/\((?:U\d+)\)/g, '')
    .replace(/회원 값과 요청 키/g, `${t.nouns.value}과 요청 키`)
    .replace(/회원 (\S+?)명/g, `${t.nouns.owner} $1건`)
    .replace(/회원 값/g, t.nouns.value)
    .replace(/회원 화면/g, t.nouns.screen)
    .replace(/가입 화면/g, t.nouns.screen)
    .replace(/(?<!비)회원에게/g, `${t.nouns.writer}에게`)
    .replace(/(?<!비)회원이/g, `${t.nouns.writer}${t.nouns.writer.endsWith('이') ? '가' : '이'}`)
    .replace(/ \./g, '.'));

  return text.endsWith('\n') ? text : `${text}\n`;
}

/** 클래스 변환기가 붙인 확장 접두를 떼고 겹친 토큰을 지운다 — 원본과 견주기 위해. */
export function stripPrefix(text, prefix) {
  return text
    .replace(/class="([^"]*)"/g, (_, value) => {
      const plain = value.split(`${prefix}:`).join('').split(`${prefix}-`).join('');
      // 식 안의 글자 조각은 따로 본다 — 조건이 다른 두 묶음이 같은 클래스를 쓸 수 있다
      return `class="${plain.split("'").map((piece) => [...new Set(piece.trim().split(/\s+/))].join(' ')).join("'")}"`;
    });
}

/** 지금 파일이 원본에서 만든 글과 같은지 본다. 어긋난 첫 줄을 돌려준다(같으면 null). */
export function drift(name) {
  const t = TARGETS[name];
  const expected = stripPrefix(render(name), t.prefix).split('\n');
  const actual = stripPrefix(read(t.file), t.prefix).split('\n');
  for (let i = 0; i < Math.max(expected.length, actual.length); i++) {
    if (expected[i] !== actual[i]) return { line: i + 1, expected: expected[i] ?? '(없음)', actual: actual[i] ?? '(없음)' };
  }
  return null;
}

function main() {
  const write = process.argv.includes('--write');
  let failed = 0;
  for (const [name, t] of Object.entries(TARGETS)) {
    if (write) {
      fs.writeFileSync(path.join(ROOT, t.file), render(name));
      console.log(`[field-modal] 다시 씀: ${t.file}`);
      continue;
    }
    const diff = drift(name);
    if (diff) {
      failed++;
      console.error(`[field-modal] 원본과 다릅니다: ${t.file}:${diff.line}\n  원본: ${diff.expected.trim().slice(0, 200)}\n  파일: ${diff.actual.trim().slice(0, 200)}`);
    }
  }
  if (write) {
    console.log('이어서: node scripts/extension-css/convert-layout-classes.mjs <모듈> · php artisan layout:decompile <파일> --sync');
  } else if (failed === 0) {
    console.log(`[field-modal] 창 ${Object.keys(TARGETS).length}개가 원본과 같습니다.`);
  }
  process.exitCode = failed === 0 ? 0 : 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) main();
