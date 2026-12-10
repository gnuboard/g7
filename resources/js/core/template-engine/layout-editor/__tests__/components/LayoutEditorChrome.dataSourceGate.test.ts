/**
 * LayoutEditorChrome — 페이지 설정 진입 판정은 한 곳이다
 *
 * 속성 패널의 「설정 열기」는 셸의 `onOpenDataSource` 콜백을 타고 페이지 설정 모달을 연다. 확장 편집·
 * 이터레이션 항목 편집은 페이지 설정이 없어 셸이 조기 반환하는데, 그 사실을 버튼 쪽에 알리지 않으면
 * 버튼은 활성으로 보이고 누르면 **속성 창만 닫히고 아무 창도 열리지 않는다**(검증에서 발견).
 *
 * 그래서 「버튼을 내보낼지」와 「모달을 열지」가 같은 판정을 쓴다. 이 시험은 그 판정을 모드별로 잠근다 —
 * 한쪽만 고치면 red 가 된다.
 */

import { describe, it, expect } from 'vitest';
import { canOpenPageSettings } from '../../LayoutEditorChrome';

describe('페이지 설정 진입 판정', () => {
  // @scenario aspect=data_source_jump
  // @effects data_source_jump_follows_the_page_settings_gate
  it('레이아웃 편집에서는 열 수 있다', () => {
    expect(canOpenPageSettings('layout')).toBe(true);
    expect(canOpenPageSettings(undefined)).toBe(true);
    expect(canOpenPageSettings(null)).toBe(true);
  });

  // @scenario aspect=data_source_jump
  // @effects data_source_jump_follows_the_page_settings_gate
  it('확장·이터레이션 항목 편집에서는 열 수 없다 — 그 모드에는 페이지 설정이 없다', () => {
    expect(canOpenPageSettings('extension')).toBe(false);
    expect(canOpenPageSettings('iteration_item')).toBe(false);
  });
});
