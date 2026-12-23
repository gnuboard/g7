import { describe, it, expect } from 'vitest';
import {
  wrapRaw,
  unwrapRaw,
  isRawWrapped,
  containsRawMarker,
  wrapRawDeep,
  stripRawDeep,
} from '../rawMarkers';

describe('rawMarkers 유틸리티 (engine-v1.27.0)', () => {
  describe('wrapRaw / unwrapRaw', () => {
    // @scenario area=wrap_unwrap
    // @effects raw_marker_round_trips
    it('문자열을 마커로 래핑/언래핑', () => {
      const wrapped = wrapRaw('hello');
      expect(wrapped).toBe('\uFDD0hello\uFDD1');
      expect(unwrapRaw(wrapped)).toBe('hello');
    });

    // @scenario area=wrap_unwrap
    // @effects raw_marker_round_trips
    it('빈 문자열 래핑', () => {
      const wrapped = wrapRaw('');
      expect(wrapped).toBe('\uFDD0\uFDD1');
      expect(unwrapRaw(wrapped)).toBe('');
    });

    // @scenario area=wrap_unwrap
    // @effects raw_marker_round_trips
    it('$t: 토큰 포함 문자열 래핑', () => {
      const wrapped = wrapRaw('$t:admin.dashboard');
      expect(wrapped).toBe('\uFDD0$t:admin.dashboard\uFDD1');
      expect(unwrapRaw(wrapped)).toBe('$t:admin.dashboard');
    });

    // @scenario area=wrap_unwrap
    // @effects raw_marker_round_trips
    it('이미 표식이 있는 값은 겹쳐 두르지 않는다 — 확장 자리가 raw: 로 넘긴 값을 받는 쪽이 다시 raw: 로 읽는 경우', () => {
      const twice = wrapRaw(wrapRaw('$t:admin.dashboard'));
      expect(twice).toBe('\uFDD0$t:admin.dashboard\uFDD1');
      expect(unwrapRaw(twice)).toBe('$t:admin.dashboard');
      expect(wrapRawDeep({ content: wrapRaw('본문') })).toEqual({ content: '\uFDD0본문\uFDD1' });
      expect(wrapRaw(`앞 ${wrapRaw('이름')} 뒤`)).toBe('\uFDD0앞 이름 뒤\uFDD1');
    });
  });

  describe('isRawWrapped', () => {
    // @scenario area=detect
    // @effects raw_marker_wrapping_detected
    it('raw 구간 둘이 처음과 끝에 있는 글자는 한 덩어리가 아니다', () => {
      const adjacent = `${wrapRaw('이름')}${wrapRaw(' (a@b.c)')}`;
      expect(isRawWrapped(adjacent)).toBe(false);
      expect(containsRawMarker(adjacent)).toBe(true);
      expect(stripRawDeep(adjacent)).toBe('이름 (a@b.c)');
      expect(stripRawDeep(`${wrapRaw('가')} | ${wrapRaw('나')}`)).toBe('가 | 나');
    });

    // @scenario area=detect
    // @effects raw_marker_wrapping_detected
    it('래핑된 문자열 감지', () => {
      expect(isRawWrapped('\uFDD0hello\uFDD1')).toBe(true);
    });

    // @scenario area=detect
    // @effects raw_marker_wrapping_detected
    it('래핑되지 않은 문자열', () => {
      expect(isRawWrapped('hello')).toBe(false);
      expect(isRawWrapped('')).toBe(false);
      expect(isRawWrapped('$t:key')).toBe(false);
    });

    // @scenario area=detect
    // @effects raw_marker_wrapping_detected
    it('1글자 문자열', () => {
      expect(isRawWrapped('\uFDD0')).toBe(false);
    });
  });

  describe('containsRawMarker', () => {
    // @scenario area=contains
    // @effects raw_marker_presence_detected
    it('마커 포함 문자열', () => {
      expect(containsRawMarker('제목: \uFDD0test\uFDD1 끝')).toBe(true);
    });

    // @scenario area=contains
    // @effects raw_marker_presence_detected
    it('마커 미포함 문자열', () => {
      expect(containsRawMarker('일반 텍스트')).toBe(false);
    });
  });

  describe('wrapRawDeep', () => {
    // @scenario area=wrap_deep
    // @effects raw_marker_wraps_nested_strings
    it('문자열 → 래핑', () => {
      expect(wrapRawDeep('hello')).toBe('\uFDD0hello\uFDD1');
    });

    // @scenario area=wrap_deep
    // @effects raw_marker_wraps_nested_strings
    it('숫자/boolean → 그대로', () => {
      expect(wrapRawDeep(42)).toBe(42);
      expect(wrapRawDeep(true)).toBe(true);
    });

    // @scenario area=wrap_deep
    // @effects raw_marker_wraps_nested_strings
    it('null/undefined → 그대로', () => {
      expect(wrapRawDeep(null)).toBe(null);
      expect(wrapRawDeep(undefined)).toBe(undefined);
    });

    // @scenario area=wrap_deep
    // @effects raw_marker_wraps_nested_strings
    it('배열 내 문자열 재귀 래핑', () => {
      const result = wrapRawDeep(['$t:foo', '$t:bar']);
      expect(result).toEqual(['\uFDD0$t:foo\uFDD1', '\uFDD0$t:bar\uFDD1']);
    });

    // @scenario area=wrap_deep
    // @effects raw_marker_wraps_nested_strings
    it('객체 내 문자열 재귀 래핑', () => {
      const result = wrapRawDeep({ label: '$t:foo', count: 5 });
      expect(result).toEqual({ label: '\uFDD0$t:foo\uFDD1', count: 5 });
    });

    // @scenario area=wrap_deep
    // @effects raw_marker_wraps_nested_strings
    it('중첩 객체/배열 재귀 래핑', () => {
      const input = {
        items: [
          { label: '$t:foo', nested: { text: '$t:bar' } },
        ],
        count: 3,
      };
      const result = wrapRawDeep(input);
      expect(result.items[0].label).toBe('\uFDD0$t:foo\uFDD1');
      expect(result.items[0].nested.text).toBe('\uFDD0$t:bar\uFDD1');
      expect(result.count).toBe(3);
    });
  });
});
