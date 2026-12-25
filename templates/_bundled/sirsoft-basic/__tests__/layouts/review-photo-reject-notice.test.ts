/**
 * @file review-photo-reject-notice.test.ts
 * @description 후기 사진 — 장수·용량을 넘거나 빈 파일이면 업로더가 거절한 사유를 알린다 (7.2.3 출시 실측 W6-D2)
 *
 * 업로더는 거절 사유를 onUploadError 로만 알린다. 받는 자리가 없으면 고른 사진이 말없이 사라진다. 사용자 템플릿의 업로더를
 * 전부 훑어 새 화면이 빠뜨려도 걸린다. 업로더를 바꿔 끼우는 확장 자리(callbacks)도 같은 사유를 받는다.
 *
 * @scenario-manifest tests/scenarios/review-photo-reject-notice.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

type Node = Record<string, any>;
const ROOT = path.resolve(__dirname, '../../layouts');

function files(dir: string): string[] {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = path.join(dir, e.name);
    return e.isDirectory() ? files(p) : p.endsWith('.json') ? [p] : [];
  });
}

function collect(node: any, match: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (Array.isArray(node)) node.forEach((n) => collect(n, match, out));
  else if (node && typeof node === 'object') {
    if (match(node)) out.push(node);
    Object.values(node).forEach((v) => collect(v, match, out));
  }
  return out;
}

describe('첨부 업로더 — 거절 사유 안내', () => {
  // @scenario surface=all_user_uploaders
  // @effects rejected_file_reason_is_shown
  it('사용자 템플릿의 업로더는 모두 onUploadError 를 받아 사유를 알린다', () => {
    const uploaders = files(ROOT).flatMap((f) =>
      collect(JSON.parse(fs.readFileSync(f, 'utf8')), (n) => n.name === 'FileUploader').map((n) => [path.relative(ROOT, f), n] as const),
    );
    expect(uploaders.length).toBeGreaterThanOrEqual(4);
    const silent = uploaders.filter(([, n]) => !(n.actions ?? []).some((a: Node) => a.event === 'onUploadError' && JSON.stringify(a).includes('"toast"'))).map(([f]) => f);
    expect(silent).toEqual([]);
  });

  // @scenario surface=review_extension_point
  // @effects rejected_file_reason_is_shown
  it('후기 창의 업로더 확장 자리도 거절 사유를 받는다', () => {
    const layout = JSON.parse(fs.readFileSync(path.join(ROOT, 'partials/mypage/orders/_modal_write_review.json'), 'utf8'));
    const point = collect(layout, (n) => !!n.callbacks?.onFilesChange)[0];
    expect(JSON.stringify(point.callbacks.onUploadError ?? null)).toContain('"toast"');
  });
});
