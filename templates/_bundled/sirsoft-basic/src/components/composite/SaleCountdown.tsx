// e2e:allow 새 카운트다운 컴포넌트 — 이 작업자는 브라우저 실행이 금지돼 Vitest(SaleCountdown.test.tsx)로 대체하고, 총괄의 9절 Chrome 실측 매트릭스가 화면을 잰다.
/**
 * SaleCountdown 컴포넌트
 *
 * 타임세일 남은 시간(또는 시작까지 남은 시간)을 1초마다 줄여 보입니다.
 *
 * - 기준 시각은 **서버 시각**이다. 공개 타임세일 API 가 주는 `server_time` 을 `serverTime` 으로 넘기면
 *   그 값과 브라우저 시계의 차이를 한 번 재어 두고 그만큼 보정한다 — 고객 PC 시계가 몇 분 틀려도
 *   세일이 끝나는 순간이 서버와 같다. 넘기지 않으면 브라우저 시계 그대로다.
 * - 0 이 되면 `expiredText` 를 보이고 `onExpire` 를 **한 번** 부른다(레이아웃이 목록·가격을 다시 받는다).
 * - 하루 이상 남으면 「N일 HH:MM:SS」, 그 아래는 「HH:MM:SS」.
 *
 * @example
 * ```html
 * <sale-countdown data-type="composite" endsAt="{{sale.ends_at}}" serverTime="{{timeSales?.data?.server_time}}" label="$t:shop.sale.ends_in">
 *   <on type="change" event="onExpire"><refetch-data-source dataSourceId="timeSales"/></on>
 * </sale-countdown>
 * ```
 */

import React, { useEffect, useMemo, useRef, useState } from 'react';

import { Span } from '../basic/Span';
import { Icon } from '../basic/Icon';
import type { EditorAttrs } from '../../types';

/** 서버 시각마다 처음 본 순간에 잰 시차(ms) — 화면 폭이 바뀌어 다시 그려져도 받은 지 오래된 서버 시각으로 다시 재지 않는다 */
const clockOffsets = new Map<string, number>();

/**
 * 서버 시각 − 브라우저 시각을 돌려줍니다.
 *
 * @param serverTime 응답의 server_time
 * @returns 시차(ms). 서버 시각이 없으면 0
 */
const clockOffset = (serverTime?: string | null): number => {
  const server = parseTime(serverTime);
  if (server === null || !serverTime) return 0;
  const known = clockOffsets.get(serverTime);
  if (known !== undefined) return known;
  const offset = server - Date.now();
  clockOffsets.set(serverTime, offset);
  return offset;
};

const t = (key: string, params?: Record<string, string | number>): string =>
  (window as any).G7Core?.t?.(key, params) ?? key;

export interface SaleCountdownProps {
  /** 끝나는 시각 (ISO 8601) — 세는 대상 */
  endsAt?: string | null;
  /** 서버 시각 (ISO 8601, 응답의 server_time) — 브라우저 시계와의 차이를 보정한다 */
  serverTime?: string | null;
  /** 앞에 붙는 글 (예: 「종료까지」) */
  label?: string;
  /** 0 이 된 뒤 보이는 글 (비우면 00:00:00) */
  expiredText?: string;
  /** 시계 아이콘 표시 (기본 true) */
  showIcon?: boolean;
  /** 0 이 되는 순간 한 번 불린다 */
  onExpire?: () => void;
  /** 추가 CSS 클래스 */
  className?: string;
  /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
  id?: string;
  /** 레이아웃 편집기 주입 속성 */
  editorAttrs?: EditorAttrs;
}

/**
 * 시각 문자열을 밀리초로 바꿉니다. 읽을 수 없으면 null.
 *
 * @param value ISO 시각
 * @returns 밀리초 또는 null
 */
export const parseTime = (value?: string | null): number | null => {
  if (!value) return null;
  const ms = Date.parse(value);
  return Number.isNaN(ms) ? null : ms;
};

/**
 * 남은 밀리초를 보이는 글로 바꿉니다.
 *
 * @param remainingMs 남은 밀리초 (0 이하면 00:00:00)
 * @returns 「N일 HH:MM:SS」 또는 「HH:MM:SS」
 */
export const formatRemaining = (remainingMs: number): string => {
  const total = Math.max(0, Math.floor(remainingMs / 1000));
  const days = Math.floor(total / 86400);
  const hours = Math.floor((total % 86400) / 3600);
  const minutes = Math.floor((total % 3600) / 60);
  const seconds = total % 60;
  const pad = (n: number) => String(n).padStart(2, '0');
  const clock = `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
  return days > 0 ? `${t('shop.sale.countdown_days', { days })} ${clock}` : clock;
};

export const SaleCountdown: React.FC<SaleCountdownProps> = ({
  endsAt,
  serverTime,
  label,
  expiredText,
  showIcon = true,
  onExpire,
  className = '',
  id,
  editorAttrs,
}) => {
  const target = parseTime(endsAt);

  // 서버 시각 − 브라우저 시각. serverTime 이 바뀔 때(목록을 다시 받을 때)만 다시 잰다
  const offset = useMemo(() => clockOffset(serverTime), [serverTime]);

  const [now, setNow] = useState(() => Date.now() + offset);
  const firedRef = useRef<string | null>(null);
  const onExpireRef = useRef(onExpire);
  onExpireRef.current = onExpire;

  useEffect(() => {
    setNow(Date.now() + offset);
    if (target === null) return undefined;
    const timer = window.setInterval(() => setNow(Date.now() + offset), 1000);
    return () => window.clearInterval(timer);
  }, [offset, target]);

  const remaining = target === null ? 0 : target - now;
  const expired = target !== null && remaining <= 0;

  // 0 이 되는 순간 한 번만 알린다 — 같은 끝 시각으로 다시 그려져도 반복하지 않는다
  useEffect(() => {
    if (!expired || endsAt == null) return;
    if (firedRef.current === endsAt) return;
    firedRef.current = endsAt;
    onExpireRef.current?.();
  }, [expired, endsAt]);

  if (target === null) return null;

  return (
    <Span
      id={id}
      data-sale-countdown=""
      data-expired={expired ? 'true' : 'false'}
      role="timer"
      aria-live="off"
      className={`inline-flex items-center gap-1 tabular-nums ${className}`}
      {...(editorAttrs as Record<string, unknown>)}
    >
      {showIcon && <Icon name="clock" />}
      {expired ? (
        <Span>{expiredText || formatRemaining(0)}</Span>
      ) : (
        <>
          {label && <Span>{label}</Span>}
          <Span data-countdown-value="">{formatRemaining(remaining)}</Span>
        </>
      )}
    </Span>
  );
};

export default SaleCountdown;
