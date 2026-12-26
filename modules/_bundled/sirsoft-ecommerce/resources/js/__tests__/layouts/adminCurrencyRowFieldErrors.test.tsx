/**
 * @file adminCurrencyRowFieldErrors.test.tsx
 * @description 통화별 마일리지 규칙·통화 환율 줄과 일수 칸 — 서버가 거절한 사유가 그 칸 아래에 나온다
 *
 * 사유 줄이 통화 코드·1점 단위(마일리지)와 환율·기준 단위(환율)에만 있어, 다른 칸이 거절되면 화면 맨 위
 * 상자에만 나왔다. 표는 화면 아래쪽이라 어느 칸이 틀렸는지 알 수 없었다(X2-D6). 넓은 화면용 표와 좁은
 * 화면용 카드를 함께 잰다.
 */

import { describe, it, expect, afterEach } from 'vitest';
import { screen } from '@testing-library/react';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import {
  buildSettingsLayout,
  loadSettingsPartial,
  setupRegistry,
  settle,
  translations,
} from './support/checkoutFieldsHarness';

let active: ReturnType<typeof createLayoutTest> | null = null;

afterEach(() => {
  active?.cleanup();
  active = null;
});

const FORM = {
  language_currency: {
    default_currency: 'KRW',
    currencies: [{ code: 'KRW', name: { ko: '원' }, symbol: '₩', is_default: true, locales: ['ko'] }],
  },
  promotion: { coupon_expiry_notification_enabled: true },
  mileage: { enabled: true, expiry_notification_enabled: true, currency_rules: [{ currency_code: 'KRW', max_use_type: 'percent' }] },
};

const CASES: Array<[string, string, string[]]> = [
  ['_tab_mileage_basic_card.json', 'mileage.', ['earn_delay_days']],
  ['_tab_mileage_notification_card.json', 'mileage.', ['expiry_notification_days_before']],
  ['_tab_promotion.json', 'promotion.', ['coupon_expiry_notification_days_before']],
  ...['_tab_mileage_currency_table.json', '_tab_mileage_currency_cards.json'].map(
    (file): [string, string, string[]] => [
      file,
      'mileage.currency_rules.0.',
      ['point_value', 'min_use_amount', 'use_unit', 'max_use_percent', 'max_use_value', 'earn_rounding_unit', 'earn_rounding_method'],
    ],
  ),
  ...['_currency_exchange_table.json', '_currency_exchange_cards.json'].map(
    (file): [string, string, string[]] => [
      file,
      'language_currency.currencies.0.',
      ['symbol', 'rounding_unit', 'rounding_method', 'decimal_places'],
    ],
  ),
];

describe('통화 줄과 일수 칸의 거절 사유', () => {
  /**
   * @scenario surface=currency_row, viewport=both
   * @effects rejected_field_shows_reason_under_input
   */
  it.each(CASES)('%s: 거절된 칸마다 사유가 한 번씩 나온다', async (file, prefix, fields) => {
    const errors = Object.fromEntries(fields.map((field) => [prefix + field, [`사유:${field}`]]));

    active = createLayoutTest(buildSettingsLayout([loadSettingsPartial(file)]) as any, {
      componentRegistry: setupRegistry(),
      translations: translations('ko'),
      locale: 'ko',
      initialState: {
        _local: { form: JSON.parse(JSON.stringify(FORM)), errors },
        _global: { activeEcommerceSettingsTab: prefix.split('.')[0] },
      },
      initialData: { settings: { data: { abilities: { can_update: true } } } },
    } as any);
    await active.render();
    await settle();

    for (const field of fields) {
      expect(screen.getAllByText(`사유:${field}`), field).toHaveLength(1);
    }
  });
});
