/**
 * @file GradeEmblem.tsx
 * @description 회원등급 엠블럼 — 운영자가 아이콘·색·이름을 어떻게 정하든 같은 크기의 원 하나다. 바탕은 등급 색, 안에는 아이콘(없으면 이름 첫 글자)을 그린다.
 *
 * 주의: 이 파일은 sirsoft-admin_basic 과 sirsoft-basic 에 같은 규칙으로 있다(아이콘 그리기만 각 템플릿의 부품을 쓴다)
 * — 한쪽의 크기·색·대체 규칙을 고치면 다른 쪽도 고친다.
 */
import React, { useEffect, useMemo, useState } from 'react';
import { Icon } from '../basic/Icon';
import { Img } from '../basic/Img';
import { Span } from '../basic/Span';
import { discColors } from '../../support/accessibleColor';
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
  /** 등급 배지 아이콘 (`badge_icon_spec`) — 없거나 그릴 수 없으면 이름 첫 글자를 그린다 */
  iconSpec?: GradeIconSpec | null;
  /** 원 지름 — xs 20 · sm 28 · md 40 · lg 56 · xl 80px */
  size?: GradeEmblemSize;
  /** 등급 이름을 둘 자리. `none` 이면 부르는 쪽이 배지 옆에 이름을 글자로 둔다 — 원 안 그림은 장식이라 화면 낭독기가 읽지 않는다 */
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
  /** 원 */
  disc: string;
  /** 원 안 글리프 */
  glyph: string;
  /** 원 안 이미지·SVG */
  media: string;
  /** 원 안 첫 글자 */
  letter: string;
  name: string;
}

const SIZES: Record<GradeEmblemSize, SizeStyle> = {
  xs: { disc: 'w-5 h-5', glyph: 'text-[10px]', media: 'w-3.5 h-3.5', letter: 'text-[10px]', name: 'text-xs' },
  sm: { disc: 'w-7 h-7', glyph: 'text-sm', media: 'w-5 h-5', letter: 'text-sm', name: 'text-sm' },
  md: { disc: 'w-10 h-10', glyph: 'text-xl', media: 'w-7 h-7', letter: 'text-lg', name: 'text-sm' },
  lg: { disc: 'w-14 h-14', glyph: 'text-3xl', media: 'w-10 h-10', letter: 'text-2xl', name: 'text-base' },
  xl: { disc: 'w-20 h-20', glyph: 'text-4xl', media: 'w-14 h-14', letter: 'text-4xl', name: 'text-2xl' },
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

/** 원 안에 넣을 첫 글자 — 글자·숫자 가운데 첫 자(「[1008] 골드」 의 괄호처럼 뜻 없는 기호는 건너뛴다) */
const initialOf = (label: string): string => {
  const letters = splitGraphemes(label);
  return (letters.find((ch) => /[\p{L}\p{N}]/u.test(ch)) ?? letters[0] ?? '').toLocaleUpperCase();
};

/**
 * 회원등급 엠블럼.
 *
 * - 틀: 같은 `size` 면 등급마다 지름·모양·바탕 규칙이 같다. 이름 길이로 커지거나 늘어나지 않는다.
 * - 바탕: 운영자가 정한 등급 색 그대로. 글리프·글자색은 검정·흰색 중 대비가 큰 쪽.
 * - 안: 아이콘(글리프·이미지·SVG), 없거나 이미지가 깨졌으면 이름 첫 글자.
 * - 이름: 원 안에 넣지 않고 옆(아래)에 글자로 둔다.
 *
 * @example
 * <GradeEmblem name="골드" color="#D4A017" iconSpec={grade.badge_icon_spec} size="xl" namePlacement="right" />
 */
export const GradeEmblem: React.FC<GradeEmblemProps> = ({
  name,
  color,
  iconSpec,
  size = 'md',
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

  const solid = (discColors(color) ?? discColors(FALLBACK_COLOR))!;
  const showName = namePlacement !== 'none' && label !== '';

  let kind: 'media' | 'icon' | 'text';
  let mark: React.ReactElement;
  if (svg !== '') {
    kind = 'media';
    mark = <Span className={`inline-flex items-center justify-center [&>svg]:block [&>svg]:h-full [&>svg]:w-full ${s.media}`} dangerouslySetInnerHTML={{ __html: svg }} />;
  } else if (isMedia) {
    kind = 'media';
    mark = <Img src={imageUrl} alt="" loading="lazy" decoding="async" onError={() => setBroken(true)} className={`object-contain ${s.media}`} />;
  } else if (hasIcon) {
    kind = 'icon';
    mark = <Icon name={iconClass} className={s.glyph} />;
  } else {
    kind = 'text';
    mark = <Span className={`font-bold leading-none ${s.letter}`}>{initialOf(label)}</Span>;
  }

  return (
    <Span
      id={id}
      className={`inline-flex max-w-full min-w-0 items-center ${namePlacement === 'below' ? 'flex-col gap-1.5 text-center' : 'gap-2'} ${className}`.trim()}
      {...editorAttrs}
    >
      <Span
        data-grade-emblem={kind}
        aria-hidden="true"
        className={`inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full ring-1 ring-black/5 dark:ring-white/20 ${s.disc}`}
        style={{ backgroundColor: solid.background, color: solid.color }}
      >
        {mark}
      </Span>
      {showName && (
        <Span className={`min-w-0 max-w-full break-keep wrap-anywhere font-semibold text-gray-900 dark:text-white ${nameClassName || s.name}`}>{label}</Span>
      )}
    </Span>
  );
};

export default GradeEmblem;
