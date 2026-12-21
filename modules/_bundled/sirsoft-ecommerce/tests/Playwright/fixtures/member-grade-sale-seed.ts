/**
 * 회원등급·판매가 할인 E2E 시드 fixture.
 *
 * `playwright:seed-member-grade-sale` 을 불러 골드 등급(초대 전용, 상시할인 5%)·진행 중/시작 예정 타임세일·
 * 골드 전용 상품·기획전 할인 상품·자동 적용 쿠폰과 골드 회원 1명을 세운다.
 *
 * - 회원 토큰은 표준 출력에 나오지 않는다. 커맨드가 `--out` 파일(권한 600)에만 쓰고, 이 fixture 는 읽은 즉시 파일을 지운다.
 * - 워커가 끝나면 `--teardown` 으로 시드 표식(`E2E-1008`)이 붙은 것만 거둔다(회원 계정은 남기고 토큰·등급 행만).
 * - 이 모듈 설정은 `workers: 1` 이라 시드 묶음은 하나다 — 재시드가 시작 때 이전 시드를 먼저 지운다.
 */
import { execSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test as authTest } from './ecommerce-auth';

const __dirname = dirname(fileURLToPath(import.meta.url));

/** 시드 결과 묶음 (커맨드 JSON 과 같은 모양). */
export type MemberGradeSaleSeed = {
  grades: { signup_id: number; gold_id: number };
  products: Record<'grade' | 'timesale' | 'upcoming' | 'gold_only' | 'exhibition' | 'timesale_hidden' | 'timesale_regular', { id: number; code: string }>;
  time_sales: { ongoing_id: number; upcoming_id: number; regular_id: number };
  exhibition: { id: number; slug: string };
  coupon_id: number;
  member: { id: number; token: string };
};

/** 시드 표식 — 커맨드의 `MARK` 와 같은 문자열 */
export const MEMBER_GRADE_SEED_MARK = 'E2E-1008';

/**
 * 시드 커맨드를 실행한다.
 *
 * @param args 커맨드 인자
 * @returns 표준 출력
 */
function runSeed(args: string): string {
  const coreRoot = process.env.G7_ROOT || resolve(__dirname, '../../../../../../');

  return execSync(`php artisan playwright:seed-member-grade-sale ${args}`, {
    cwd: coreRoot,
    encoding: 'utf-8',
    env: { ...process.env, G7_PLAYWRIGHT_BYPASS: '1' },
  });
}

type MemberGradeSaleWorkerFixtures = {
  /** 이 워커가 시드한 묶음 (회원 토큰 포함 — 로그·리포트에 찍지 않는다) */
  memberGradeSeed: MemberGradeSaleSeed;
};

export const test = authTest.extend<object, MemberGradeSaleWorkerFixtures>({
  memberGradeSeed: [
    async ({}, use) => {
      const dir = mkdtempSync(join(tmpdir(), 'g7-e2e-1008-'));
      const out = join(dir, 'seed.json');
      let seed: MemberGradeSaleSeed;
      try {
        runSeed(`--out=${out}`);
        seed = JSON.parse(readFileSync(out, 'utf-8')) as MemberGradeSaleSeed;
      } finally {
        rmSync(dir, { recursive: true, force: true });
      }
      try {
        await use(seed);
      } finally {
        runSeed('--teardown');
      }
    },
    { scope: 'worker' },
  ],
});

export { expect, authenticatePage } from './ecommerce-auth';
export { issueToken } from '../../../../../../tests/Playwright/fixtures/auth';
