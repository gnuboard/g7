/**
 * @file detail-source-default-error.test.ts
 * @description 사용자 상세·폼 화면의 주 데이터 소스는 403·404 밖의 받기 실패(500·네트워크 끊김)에도 본문 오류 화면을 띄운다 (2차 브라우저 실측 D29)
 *
 * 결함: 상품 상세는 500 이면 「이 상품은 출시예정 상품입니다」 처럼 엉뚱한 상태를, 게시글 상세는 「목록 다음글 ? 비회원」 빈 글을,
 * 기획전·회원 프로필은 빈 화면을, 회원 글 목록은 이름 빠진 머리말을, 글쓰기는 빈 폼을 보였다 — 403·404 만 처리하고 나머지는 흘렸다.
 * 회원 주문 상세(mypage/orders/show)의 `default` 처리(다시 받기 실패는 토스트, 처음 받기 실패는 본문 오류 화면)와 맞춘다.
 *
 * @scenario-manifest tests/scenarios/detail-source-default-error.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const CASES: Array<[string, string]> = [
  ['shop/show.json', 'product'],
  ['shop/exhibition.json', 'exhibition'],
  ['board/show.json', 'post'],
  ['board/form.json', 'form_meta'],
  ['users/show.json', 'profile'],
  ['users/posts.json', 'userProfile'],
  ['page/show.json', 'page'],
];

describe('상세·폼 주 데이터 소스 — 예상 밖 실패 처리', () => {
  for (const [file, id] of CASES) {
    // @scenario check=default_branch
    // @effects detail_source_unexpected_failure_shows_error_page
    it(`${file} ${id} — default 가 처음 받기 실패에 본문 오류 화면, 다시 받기 실패에 토스트`, () => {
      const layout = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../layouts', file), 'utf8'));
      const ds = (layout.data_sources ?? []).find((x: any) => x.id === id);
      expect(ds, `${id} 데이터 소스`).toBeTruthy();
      const def = JSON.stringify(ds.errorHandling?.default ?? null);
      expect(def).toContain('"handler":"showErrorPage"');
      expect(def).toContain('error.refetch');
      expect(def).toContain('core.errors.refresh_failed');
    });
  }
});
