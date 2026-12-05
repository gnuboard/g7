/**
 * paletteDefaultDataSources.ts — 팔레트 항목이 선언한 기본 데이터소스의 삽입 계획
 *
 * 팔레트는 종전까지 **노드만** 넣었다. 그래서 데이터형 컴포넌트(최신글·인기검색어처럼 조회
 * 결과를 그리는 블록)를 떨궈 놓으면 바인딩할 데이터소스가 없어 빈 목록으로 뜨고, 운영자는
 * 「페이지 설정 > 데이터소스」에서 소스를 손으로 만들어 props 를 다시 연결해야 했다.
 *
 * 이 모듈은 팔레트 항목의 `defaultDataSources` 선언을 받아 **무엇을 만들고 노드 props 를 어떻게
 * 다시 묶을지** 계산한다. DOM·React·문서 상태에 손대지 않는 순수 함수라 실물 렌더 없이 전 분기를
 * 시험으로 밟을 수 있고, 적용(문서 패치·이력 push)은 호출측(`EditorCanvasOverlay.handleInsert`)이
 * 한 트랜잭션으로 한다.
 *
 * id 충돌 규칙:
 *  - 데이터소스 id 는 **상속(부모 레이아웃) 소스와 자체 소스를 합친 공간에서 유일**해야 한다
 *    (`ValidDataSourceMerge` 가 부모 id 중복을 거부한다). 그래서 이미 쓰이는 id 는 덮어쓰지 않고
 *    `{id}_2`·`{id}_3` … 으로 비어 있는 다음 id 를 할당한다.
 *  - 같은 위젯을 두 번 놓으면 두 데이터소스가 따로 생긴다 — 각 위젯이 서로 다른 게시판·개수를
 *    가질 수 있어야 하기 때문이다. 운영자가 한 소스를 두 위젯에 연결하고 싶으면 속성 패널에서
 *    같은 id 를 고르면 된다.
 *  - 할당한 id 가 선언 id 와 다르면 노드의 props·text 안의 바인딩 식에서 **그 소스를 가리키는
 *    부분만** 새 id 로 바꾼다(`{{latest_posts.data}}` → `{{latest_posts_2.data}}`). 같은 이름의
 *    다른 토큰(`latest_posts_title` 같은 식별자)은 건드리지 않는다.
 *
 * @since engine-v1.100.0
 */

import type { EditorNode } from '../utils/layoutTreeUtils';

/** 데이터소스 한 건(편집기 표시용 — 임의 추가 필드 보존) */
export type DataSourceRecord = Record<string, unknown> & { id?: unknown };

/** 레이아웃 문서가 들고 있는 데이터소스 — 자체(영속 대상)와 상속(읽기전용)으로 나눈 모양 */
export interface SplitDataSources {
  /** 이 레이아웃이 소유해 저장 대상인 소스 */
  own: DataSourceRecord[];
  /** 부모 레이아웃에서 물려받아 읽기만 하는 소스 */
  inherited: DataSourceRecord[];
}

/** 삽입 계획 — 적용은 호출측이 한 트랜잭션으로 한다 */
export interface DefaultDataSourcePlan {
  /** 최상위 `raw.data_sources` 로 쓸 값(상속 ∪ 자체) */
  merged: DataSourceRecord[];
  /** `__editor.original.data_sources` 로 쓸 값(자체만) */
  own: DataSourceRecord[];
  /** props·text 바인딩을 할당된 id 로 다시 묶은 노드 */
  node: EditorNode;
  /** 새로 만든 소스 id 목록 (선언 id → 할당 id) */
  created: Array<{ declaredId: string; assignedId: string }>;
}

/**
 * 레이아웃 문서 raw 에서 자체·상속 데이터소스를 분리합니다.
 *
 * 자체 소스는 `raw.__editor.original.data_sources` 다 — 저장 마스킹
 * (`stripInheritedFromLayoutContent`)이 `__editor.original` 을 골격으로 쓰므로 영속 대상이
 * 그쪽이다. `__editor` 가 없는 레거시 문서는 최상위 `raw.data_sources` 로 폴백한다.
 * 상속 소스는 최상위 병합 목록 중 자체 id 에 없는 항목이다.
 *
 * @param raw 레이아웃 문서 raw (병합 + `__editor.original` 포함)
 * @return 자체·상속으로 나눈 데이터소스
 */
export function splitDataSources(raw: Record<string, unknown> | null | undefined): SplitDataSources {
  if (!raw || typeof raw !== 'object') return { own: [], inherited: [] };

  const editorMeta = raw.__editor;
  const original =
    editorMeta && typeof editorMeta === 'object' && !Array.isArray(editorMeta)
      ? (editorMeta as Record<string, unknown>).original
      : undefined;
  const ownRaw =
    original && typeof original === 'object' && !Array.isArray(original)
      ? (original as Record<string, unknown>).data_sources
      : raw.data_sources;

  const own: DataSourceRecord[] = Array.isArray(ownRaw)
    ? (ownRaw as DataSourceRecord[]).filter((d) => d && typeof d === 'object')
    : [];
  const ownIds = new Set(own.map((d) => (typeof d.id === 'string' ? d.id : '')).filter(Boolean));

  const mergedRaw = raw.data_sources;
  const merged: DataSourceRecord[] = Array.isArray(mergedRaw)
    ? (mergedRaw as DataSourceRecord[]).filter((d) => d && typeof d === 'object')
    : [];
  const inherited = merged.filter((d) => typeof d.id === 'string' && !ownIds.has(d.id));

  return { own, inherited };
}

/**
 * 레이아웃 문서의 지금 데이터소스를 이력에 담을 스냅샷으로 만듭니다.
 *
 * 최상위(병합)와 자체(저장 골격) 두 자리를 함께 담는다 — 복원도 두 자리를 같이 되돌려야 한다.
 * 참조를 그대로 담지 않고 얕은 복사를 만들어, 뒤이은 편집이 이력에 담긴 값을 바꾸지 못하게 한다.
 *
 * @param raw 레이아웃 문서 raw
 * @return 데이터소스 스냅샷
 */
export function snapshotDataSources(raw: Record<string, unknown> | null | undefined): {
  merged: DataSourceRecord[];
  own: DataSourceRecord[];
} {
  const { own, inherited } = splitDataSources(raw);

  return { merged: [...inherited, ...own], own: [...own] };
}

/**
 * 이미 쓰이는 id 를 피해 비어 있는 다음 id 를 고릅니다.
 *
 * @param declaredId 팔레트가 선언한 id
 * @param taken 이미 쓰이는 id 집합(상속 ∪ 자체 ∪ 이번 삽입에서 방금 할당한 것)
 * @return 할당할 id
 */
function allocateId(declaredId: string, taken: Set<string>): string {
  if (!taken.has(declaredId)) return declaredId;

  // `_2` 부터 센다 — 첫 소스가 접미사 없는 id 를 쓰므로 두 번째가 `_2` 다.
  for (let suffix = 2; suffix < 1000; suffix++) {
    const candidate = `${declaredId}_${suffix}`;
    if (!taken.has(candidate)) return candidate;
  }

  // 1000개까지 찬 경우(현실에서 오지 않는다) — 충돌하지 않는 값을 만들어 삽입을 막지 않는다.
  return `${declaredId}_${Date.now()}`;
}

/**
 * 바인딩 식 안에서 한 데이터소스 id 를 가리키는 부분만 새 id 로 바꿉니다.
 *
 * `{{...}}` 안에서 **경로의 머리**로 쓰인 자리만 바꾼다 — 같은 이름으로 시작하는 다른 식별자
 * (`latest_posts_title`)나 문자열 리터럴 속 같은 글자는 건드리지 않는다.
 *
 * @param value 바꿀 값 (문자열이 아니면 그대로 돌려준다)
 * @param fromId 선언 id
 * @param toId 할당 id
 * @return 바꾼 값
 */
function rebindExpression(value: unknown, fromId: string, toId: string): unknown {
  if (typeof value !== 'string' || !value.includes(fromId)) return value;

  const escaped = fromId.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

  return value.replace(/\{\{([^{}]*)\}\}/g, (whole, inner: string) => {
    // 경로 머리 = 식 시작, 또는 식별자에 쓰이지 않는 문자 뒤. 뒤는 `.`·`?.`·`[`·공백·끝.
    const next = inner.replace(
      new RegExp(`(^|[^\\w$.])${escaped}(?=$|[^\\w$])`, 'g'),
      (_m, lead: string) => `${lead}${toId}`
    );

    return next === inner ? whole : `{{${next}}}`;
  });
}

/**
 * 노드(와 그 자식)의 props·text 안의 바인딩을 할당된 id 로 다시 묶습니다.
 *
 * @param node 대상 노드
 * @param renames 선언 id → 할당 id 맵
 * @return 다시 묶은 새 노드 (입력은 바꾸지 않는다)
 */
function rebindNode(node: EditorNode, renames: Map<string, string>): EditorNode {
  if (renames.size === 0) return node;

  const rewriteValue = (value: unknown): unknown => {
    if (Array.isArray(value)) return value.map(rewriteValue);

    if (value && typeof value === 'object') {
      const out: Record<string, unknown> = {};
      for (const [key, nested] of Object.entries(value as Record<string, unknown>)) {
        out[key] = rewriteValue(nested);
      }

      return out;
    }

    let next = value;
    renames.forEach((toId, fromId) => {
      next = rebindExpression(next, fromId, toId);
    });

    return next;
  };

  return rewriteValue(node) as EditorNode;
}

/**
 * 팔레트 항목이 선언한 기본 데이터소스의 삽입 계획을 만듭니다.
 *
 * 선언이 없으면 `null` 을 돌려준다 — 호출측은 종전처럼 노드만 넣는다.
 *
 * @param declared 팔레트 항목의 `defaultDataSources` 선언
 * @param raw 레이아웃 문서 raw (병합 + `__editor.original` 포함)
 * @param node 삽입할 노드
 * @return 삽입 계획 (선언이 없거나 쓸 만한 항목이 없으면 null)
 */
export function planDefaultDataSources(
  declared: unknown,
  raw: Record<string, unknown> | null | undefined,
  node: EditorNode
): DefaultDataSourcePlan | null {
  if (!Array.isArray(declared) || declared.length === 0) return null;

  const usable = declared.filter(
    (entry): entry is DataSourceRecord =>
      !!entry && typeof entry === 'object' && !Array.isArray(entry) && typeof (entry as DataSourceRecord).id === 'string'
  );

  if (usable.length === 0) return null;

  const { own, inherited } = splitDataSources(raw);
  const taken = new Set<string>(
    [...own, ...inherited].map((d) => (typeof d.id === 'string' ? d.id : '')).filter(Boolean)
  );

  const renames = new Map<string, string>();
  const created: Array<{ declaredId: string; assignedId: string }> = [];
  const added: DataSourceRecord[] = [];

  for (const entry of usable) {
    const declaredId = String(entry.id);
    const assignedId = allocateId(declaredId, taken);

    taken.add(assignedId);
    added.push({ ...JSON.parse(JSON.stringify(entry)), id: assignedId });
    created.push({ declaredId, assignedId });

    if (assignedId !== declaredId) renames.set(declaredId, assignedId);
  }

  const nextOwn = [...own, ...added];

  return {
    merged: [...inherited, ...nextOwn],
    own: nextOwn,
    node: rebindNode(node, renames),
    created,
  };
}
