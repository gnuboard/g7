/**
 * @file GradeEmblem.tsx
 * @description 회원등급 엠블럼 — 등급 배지 아이콘을 등급 색 원판에 크게 그리고, 아이콘이 없으면 등급 문구를 같은 원판에 그린다.
 *
 * 주의: 이 파일은 sirsoft-admin_basic 과 sirsoft-basic 에 같은 규칙으로 있다(아이콘 그리기만 각 템플릿의 부품을 쓴다)
 * — 한쪽의 크기·색·대체 규칙을 고치면 다른 쪽도 고친다.
 */
import React, { useEffect, useMemo, useState } from 'react';
import { Icon } from '../basic/Icon';
import { Img } from '../basic/Img';
import { Span } from '../basic/Span';
import { solidChipColors } from '../../support/accessibleColor';
import { sanitizeSvgMarkup } from '../../support/svgSanitize';
import type { EditorAttrs } from '../../types';

/** 등급 배지 아이콘 구조형 값 (`badge_icon_spec` — 코어 메뉴 아이콘과 같은 모양) */
export interface GradeIconSpec {
  type: 'class' | 'image' | 'svg';
  /** class 는 FA 클래스, svg 는 마크업 */
  value?: string | null;
  /** image 주소 */
  url?: string | null;
}


export type GradeEmblemSize = 'xs' | 'sm' | 'md' | 'lg' | 'xl';

export interface GradeEmblemProps {
  /** 등급 이름 (현재 언어) */
  name?: string | null;
  /** 등급 색 (`badge_color`, #RRGGBB) — 읽을 수 없으면 회색 */
  color?: string | null;
  /** 등급 배지 아이콘 (`badge_icon_spec`) — 없거나 그릴 수 없으면 등급 문구를 그린다 */
  iconSpec?: GradeIconSpec | null;
  /** 원판 크기 — xs 20 · sm 28 · md 40 · lg 56 · xl 80px */
  size?: GradeEmblemSize;
  /**
   * 아이콘이 없을 때 원판에 넣을 글자. `full` 은 등급 이름 전체(이름이 길면 원판이 옆으로 늘어난다),
   * `initial` 은 첫 글자 — 등급 이름이 이미 옆 문장에 있는 자리(배지·할인 줄)에서 같은 말을 되풀이하지 않게 쓴다.
   */
  textMode?: 'full' | 'initial';
  /** 아이콘을 그렸을 때 등급 이름을 둘 자리. 원판에 이름 전체가 들어가면(아이콘 없음 + full) 되풀이하지 않는다 */
  namePlacement?: 'none' | 'right' | 'below';
  /** 이름 글자 클래스 */
  nameClassName?: string;
  className?: string;
  /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
  id?: string;
  /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
  editorAttrs?: EditorAttrs;
}

const FALLBACK_COLOR = '#6B7280';

interface SizeStyle {
  /** 아이콘 원판 */
  disc: string;
  /** 원판 안 글리프 */
  glyph: string;
  /** 원판 안 이미지·SVG */
  media: string;
  /** 문구 원판 — 높이는 원판과 같고 너비만 늘어난다 */
  text: string;
  /** 문구 글자 크기 [두 글자까지, 네 글자까지, 그보다 길 때] */
  font: [string, string, string];
  name: string;
}

const SIZES: Record<GradeEmblemSize, SizeStyle> = {
  xs: { disc: 'w-5 h-5', glyph: 'text-[10px]', media: 'w-3.5 h-3.5', text: 'h-5 min-w-5 px-1', font: ['text-[10px]', 'text-[10px]', 'text-[10px]'], name: 'text-xs' },
  sm: { disc: 'w-7 h-7', glyph: 'text-sm', media: 'w-5 h-5', text: 'h-7 min-w-7 px-1.5', font: ['text-xs', 'text-xs', 'text-xs'], name: 'text-sm' },
  md: { disc: 'w-10 h-10', glyph: 'text-xl', media: 'w-7 h-7', text: 'h-10 min-w-10 px-2', font: ['text-sm', 'text-sm', 'text-xs'], name: 'text-sm' },
  lg: { disc: 'w-14 h-14', glyph: 'text-3xl', media: 'w-10 h-10', text: 'h-14 min-w-14 px-2.5', font: ['text-lg', 'text-base', 'text-sm'], name: 'text-base' },
  xl: { disc: 'w-20 h-20', glyph: 'text-4xl', media: 'w-14 h-14', text: 'h-20 min-w-20 px-3', font: ['text-2xl', 'text-xl', 'text-lg'], name: 'text-2xl' },
};

/** 사용자가 보는 글자 단위로 나눈다(이모지·결합 문자가 반으로 잘리지 않게) */
const splitGraphemes = (text: string): string[] => {
  const Segmenter = (Intl as any).Segmenter;
  return typeof Segmenter === 'function'
    ? Array.from(new Segmenter(undefined, { granularity: 'grapheme' }).segment(text), (s: any) => s.segment as string)
    : Array.from(text);
};

/** FA 클래스 패턴 — 서버 `MenuIconSpec::CLASS_PATTERN` 과 같다 */
const ICON_CLASS_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*(?:\s+[a-z0-9]+(?:-[a-z0-9]+)*)*$/i;

/**
 * 회원등급 엠블럼.
 *
 * - 아이콘(글리프): 등급 색 원판에 대비가 맞는 글자색으로 그린다.
 * - 아이콘(이미지·SVG): 자기 색이 있으므로 카드 바탕 원판 + 등급 색 테두리 위에 그린다.
 * - 아이콘이 없거나 이미지가 깨졌을 때: 등급 문구를 같은 높이의 원판에 굵게 그린다.
 *
 * @example
 * <GradeEmblem name="골드" color="#D4A017" iconSpec={grade.badge_icon_spec} size="xl" namePlacement="right" />
 */
export const GradeEmblem: React.FC<GradeEmblemProps> = ({
  name,
  color,
  iconSpec,
  size = 'md',
  textMode = 'full',
  namePlacement = 'none',
  nameClassName = '',
  className = '',
  id,
  editorAttrs,
}) => {
  const label = typeof name === 'string' ? name.trim() : '';
  const s = SIZES[size] ?? SIZES.md;
  const iconClass = iconSpec?.type === 'class' ? (iconSpec.value ?? '').trim() : '';
  const imageUrl = iconSpec?.type === 'image' ? iconSpec.url ?? '' : '';
  const [broken, setBroken] = useState(false);
  // 이미지 주소가 바뀌면 깨짐 상태를 다시 본다
  useEffect(() => {
    setBroken(false);
  }, [imageUrl]);
  const svg = useMemo(() => {
    const clean = iconSpec?.type === 'svg' ? sanitizeSvgMarkup(iconSpec.value) : '';
    return /^<svg[\s>]/i.test(clean) ? clean : '';
  }, [iconSpec?.type, iconSpec?.value]);

  const isMedia = svg !== '' || (imageUrl !== '' && !broken);
  const hasIcon = isMedia || (iconClass !== '' && ICON_CLASS_PATTERN.test(iconClass));

  if (!hasIcon && label === '') {
    return null;
  }

  const solid = (solidChipColors(color) ?? solidChipColors(FALLBACK_COLOR))!;
  const showsFullName = !hasIcon && textMode === 'full';
  const showName = namePlacement !== 'none' && !showsFullName && label !== '';
  // 이름이 글자로 나오지 않는 자리에서만 그림에 이름을 붙인다 — `initial` 은 옆 문장에 이름이 있는 자리라 장식이다
  const discA11y = showsFullName
    ? {}
    : showName || textMode === 'initial' || label === ''
      ? { 'aria-hidden': true as const }
      : { role: 'img', 'aria-label': label };

  let disc: React.ReactElement;
  if (hasIcon && isMedia) {
    disc = (
      <Span
        data-grade-emblem="media"
        className={`inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-white dark:bg-gray-800 text-gray-900 dark:text-white ${s.disc}`}
        style={{ boxShadow: `inset 0 0 0 ${size === 'xs' || size === 'sm' ? 1 : 2}px ${solid.background}` }}
        {...discA11y}
      >
        {svg !== '' ? (
          <Span className={`inline-flex items-center justify-center [&>svg]:block [&>svg]:h-full [&>svg]:w-full ${s.media}`} dangerouslySetInnerHTML={{ __html: svg }} />
        ) : (
          <Img src={imageUrl} alt="" loading="lazy" decoding="async" onError={() => setBroken(true)} className={`object-contain ${s.media}`} />
        )}
      </Span>
    );
  } else if (hasIcon) {
    disc = (
      <Span
        data-grade-emblem="icon"
        className={`inline-flex shrink-0 items-center justify-center rounded-full ring-1 ring-black/5 dark:ring-white/20 ${s.disc}`}
        style={{ backgroundColor: solid.background, color: solid.color }}
        {...discA11y}
      >
        <Icon name={iconClass} className={s.glyph} />
      </Span>
    );
  } else {
    const letters = splitGraphemes(label);
    const font = s.font[letters.length <= 2 ? 0 : letters.length <= 4 ? 1 : 2];
    disc = (
      <Span
        data-grade-emblem="text"
        title={showsFullName ? label : undefined}
        className={`inline-flex items-center justify-center rounded-full font-bold leading-none whitespace-nowrap ring-1 ring-black/5 dark:ring-white/20 ${showsFullName ? `max-w-full ${s.text}` : `shrink-0 ${s.disc}`} ${font}`}
        style={{ backgroundColor: solid.background, color: solid.color }}
        {...discA11y}
      >
        <Span className="min-w-0 truncate leading-normal">{showsFullName ? label : (letters.find((ch) => /[\p{L}\p{N}]/u.test(ch)) ?? letters[0])}</Span>
      </Span>
    );
  }

  return (
    <Span
      id={id}
      className={`inline-flex max-w-full min-w-0 items-center ${namePlacement === 'below' ? 'flex-col gap-1.5 text-center' : 'gap-2'} ${className}`.trim()}
      {...editorAttrs}
    >
      {disc}
      {showName && (
        <Span className={`min-w-0 max-w-full wrap-anywhere font-semibold text-gray-900 dark:text-white ${nameClassName || s.name}`}>{label}</Span>
      )}
    </Span>
  );
};

export default GradeEmblem;
