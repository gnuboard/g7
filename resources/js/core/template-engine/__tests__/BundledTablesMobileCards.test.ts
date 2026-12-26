/**
 * @file BundledTablesMobileCards.test.ts
 * @description 번들 레이아웃의 표는 휴대폰(768px 미만)에서 카드로 보인다 — 모든 표에 휴대폰용 대체가 있는지, 카드로 접는 표의 이름표가 머리글과 같은지 잠근다
 *
 * 대체로 인정하는 것
 *  - 표를 그 자리에서 카드로 접기: `<table>` 의 mobile 구간 `class-merge` 에 `table-cards`(확장은 `{ns}-table-cards`)
 *  - 표나 그 조상이 mobile·portable 구간에서 다른 내용(카드 목록)으로 바뀌거나 숨음
 * 표 그대로 두는 화면은 사유와 함께 KEEP 에 적는다.
 */
import { describe, it, expect } from 'vitest';
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import path from 'node:path';

type Node = Record<string, any>;
interface TableAt { file: string; table: Node; covered: boolean }

const ROOT = path.resolve(__dirname, '../../../../..');

/** 표 그대로 두는 화면 — 사유 */
const KEEP: Record<string, string> = {
  'admin_ecommerce_order_statement.json': '거래명세서 — 인쇄하는 문서 양식이라 화면도 종이 모양을 지킨다',
  'mypage/orders/statement.json': '거래명세서 — 인쇄하는 문서 양식이라 화면도 종이 모양을 지킨다',
  '_post_card_content.json': '이름·값 두 칸 표라 휴대폰 폭에 들어간다',
  '_post_extra_fields.json': '이름·값 두 칸 표라 휴대폰 폭에 들어간다',
  '_bank_accounts_table.json': '넓은 화면용 조각 — 부르는 화면이 portable 에서 _bank_accounts_cards 로 바꾼다',
  '_currency_exchange_table.json': '넓은 화면용 조각 — 부르는 화면이 portable 에서 _currency_exchange_cards 로 바꾼다',
  '_tab_mileage_currency_table.json': '넓은 화면용 조각 — 부르는 화면이 portable 에서 _tab_mileage_currency_cards 로 바꾼다',
};

function jsonFiles(dir: string, out: string[] = []): string[] {
  if (!existsSync(dir)) return out;
  for (const name of readdirSync(dir)) {
    const full = path.join(dir, name);
    if (statSync(full).isDirectory()) jsonFiles(full, out);
    else if (name.endsWith('.json') && existsSync(full.replace(/\.json$/, '.g7.html'))) out.push(full);
  }
  return out;
}

const EXTENSIONS = ['sirsoft-board', 'sirsoft-ecommerce', 'sirsoft-page'].map((id) => `modules/_bundled/${id}/resources`)
  .concat(readdirSync(path.join(ROOT, 'plugins/_bundled')).map((id) => `plugins/_bundled/${id}/resources`));
const DIRS = ['templates/_bundled/sirsoft-admin_basic/layouts', 'templates/_bundled/sirsoft-basic/layouts']
  .concat(EXTENSIONS.flatMap((d) => [`${d}/layouts`, `${d}/extensions`]));

/** 이 구간에서 노드가 다른 내용으로 바뀌거나 숨는가 */
function replacedOnPhone(node: Node): boolean {
  const responsive = node.responsive ?? {};
  const phone = [responsive.mobile, responsive.portable].filter(Boolean);
  if (phone.some((r) => Array.isArray(r.children) || r.if === false || String(r.if).includes('false') || r.props?.className === 'hidden')) return true;
  return String(node.props?.className ?? '').split(/\s+/).includes('hidden') && Object.keys(responsive).length > 0;
}

function collectTables(node: any, file: string, covered: boolean, out: TableAt[]): void {
  if (node == null || typeof node !== 'object') return;
  if (Array.isArray(node)) { node.forEach((n) => collectTables(n, file, covered, out)); return; }
  const here = covered || replacedOnPhone(node);
  if (node.name === 'Table') out.push({ file, table: node, covered: here });
  for (const [key, value] of Object.entries(node)) collectTables(value, file, key === 'responsive' ? covered : here, out);
}

const isCards = (table: Node) => /(^|[\s-])table-cards(\s|$)/.test(String(table.responsive?.mobile?.classMerge ?? table.responsive?.mobile?.props?.classMerge ?? ''));

const label = (cell: Node): string => {
  if (typeof cell.text === 'string') return cell.text;
  return '';
};

/** 줄(Tr, 끌어서 순서를 바꾸는 표는 itemTemplate)마다 바로 아래 칸을 모은다 */
function rowsOf(node: any, out: Node[][] = []): Node[][] {
  if (node == null || typeof node !== 'object') return out;
  if (Array.isArray(node)) { node.forEach((n) => rowsOf(n, out)); return out; }
  if (node.name === 'Tr') { out.push((node.children ?? []).filter((c: Node) => c.name === 'Td' || c.name === 'Th')); return out; }
  const cells = (node.itemTemplate?.children ?? []).filter((c: Node) => c.name === 'Td' || c.name === 'Th');
  if (cells.length > 0) { out.push(cells); return out; }
  Object.values(node).forEach((v) => rowsOf(v, out));
  return out;
}

const tables: TableAt[] = [];
for (const dir of DIRS) {
  for (const file of jsonFiles(path.join(ROOT, dir))) {
    collectTables(JSON.parse(readFileSync(file, 'utf8')), path.relative(ROOT, file), false, tables);
  }
}
const cards = tables.filter((t) => isCards(t.table));

describe('번들 레이아웃 표의 휴대폰 보기', () => {
  // @scenario case=corpus_collected
  // @effects corpus_is_not_empty
  it('표를 실제로 모았다', () => {
    expect(tables.length).toBeGreaterThanOrEqual(60);
    expect(cards.length).toBeGreaterThanOrEqual(33);
  });

  // @scenario case=every_table_has_phone_view
  // @effects no_table_without_phone_view
  it('모든 표에 휴대폰용 카드가 있거나, 표 그대로 두는 사유가 적혀 있다', () => {
    const missing = tables.filter((t) => !t.covered && !isCards(t.table) && !Object.keys(KEEP).some((k) => t.file.endsWith(k))).map((t) => t.file);
    expect(missing).toEqual([]);
  });

  // @scenario case=kept_tables_exist
  // @effects keep_list_has_no_stale_entry
  it('KEEP 에 적은 화면은 실제로 있다', () => {
    const files = tables.map((t) => t.file);
    expect(Object.keys(KEEP).filter((k) => !files.some((f) => f.endsWith(k)))).toEqual([]);
  });

  // @scenario case=labels_match_headers
  // @effects cell_label_equals_header
  it.each(cards.map((t, i) => [`${t.file}#${i}`, t.table] as const))('%s — 칸 이름표가 그 열의 머리글과 같다', (_file, table) => {
    const parts = table.children as Node[];
    const heads = rowsOf(parts.filter((c) => c.name === 'Thead'))[0].map(label);
    const body = rowsOf(parts.filter((c) => c.name !== 'Thead'));
    expect(body.length).toBeGreaterThan(0);
    let labelled = 0;
    for (const cells of body) {
      cells.forEach((cell, index) => {
        const value = cell.props?.['data-label'];
        if (value === undefined) return;
        labelled += 1;
        expect(value).toBe(heads[index]);
      });
      const plain = cells.filter((c) => c.props?.['data-label'] === undefined && !c.props?.colSpan && (c.children ?? c.text) !== undefined);
      expect(plain.length).toBeLessThanOrEqual(1);
    }
    expect(labelled).toBeGreaterThan(0);
  });

  // @scenario case=board_groups_grid_switches
  // @effects board_groups_grid_uses_cards_on_phone
  it('게시판 그룹 목록은 휴대폰에서 카드로 바뀐다', () => {
    const source = readFileSync(path.join(ROOT, 'modules/_bundled/sirsoft-board/resources/layouts/admin/admin_board_groups_index.json'), 'utf8');
    expect(source).toContain('"responsiveBreakpoint": 768');
  });
});
