/**
 * 쇼핑몰 설정 몇 칸을 시험 동안만 바꾸는 도구 — 바꾸기 전 값을 돌려주어 시험이 제자리로 되돌리게 한다.
 */
import { expect, type APIRequestContext } from '@playwright/test';

const SETTINGS_API = '/api/modules/sirsoft-ecommerce/admin/settings';

/**
 * 설정 탭 하나에서 지정한 칸만 바꾸고, 그 탭의 종전 값을 돌려준다.
 *
 * 설정 저장은 탭 전체를 바꾸므로(보내지 않은 칸은 기본값으로 돌아간다) 화면과 같이 읽은 값 전체에 바꿀 칸을 얹어 보낸다.
 * 일부만 보내면 입금 계좌·결제수단 같은 다른 칸이 사이트에서 사라진다.
 *
 * @param request Playwright 요청 컨텍스트
 * @param token 설정 수정 권한 토큰
 * @param tab 설정 탭 (예: `order_settings`)
 * @param values 바꿀 칸과 값
 * @returns 바꾼 칸들의 종전 값 — 그대로 다시 넘기면 그 칸만 제자리로 돌아간다. 탭 전체를 돌려주면 되돌릴 때 읽은 값
 *          전체(서버가 덧붙인 파생값, 저장 규칙에 걸리는 옛 줄 — 계좌번호가 빈 입금 계좌 줄 등)를 다시 보내게 되어
 *          되돌리기가 422 로 실패하고 사이트가 시험 값에 남았다.
 */
export async function changeSettings(
  request: APIRequestContext,
  token: string,
  tab: string,
  values: Record<string, unknown>,
): Promise<Record<string, unknown>> {
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const read = await request.get(SETTINGS_API, { headers });
  expect(read.status()).toBe(200);
  const before = (await read.json())?.data?.[tab] ?? {};

  const saved = await request.put(SETTINGS_API, { headers, data: { _tab: tab, [tab]: { ...before, ...values } } });
  expect(saved.status(), await saved.text()).toBe(200);

  return Object.fromEntries(Object.keys(values).map((key) => [key, before[key] ?? null]));
}
