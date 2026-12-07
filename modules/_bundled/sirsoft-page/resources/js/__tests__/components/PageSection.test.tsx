/**
 * @file PageSection.test.tsx
 * @description 페이지 섹션 틀(`sirsoft-page.PageSection`) — 본문을 받는 세 길(children, content, slug 단독 조회)과 표시 설정
 * (제목, 더 보기 링크, 접는 높이), 본문 정화, 빈 본문 숨김, 편집기 속성 전달을 본다. (매니페스트 page-section-component.yaml)
 *
 * @vitest-environment jsdom
 */
import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { PageSection, sanitizePageHtml } from '../../components/composite/PageSection';

/** 문구 사전 — 키가 사전에 없으면 키를 그대로 돌려준다(엔진과 같다) */
const DICT: Record<string, string> = {
  'sirsoft-page.section.more': '더 보기',
  'sirsoft-page.section.expand': '펼쳐 보기',
  'sirsoft-page.section.collapse': '접기',
  'sirsoft-page.section.placeholder': '보여 줄 페이지를 고르세요',
  'sirsoft-page.section.placeholder_missing': '이 페이지는 지금 보일 내용이 없습니다',
  'sirsoft-page.section.loading': '페이지를 받는 중입니다',
};

/** 본문 높이(scrollHeight)를 고정해 「길다, 짧다」를 만든다 — jsdom 은 배치를 계산하지 않는다 */
const setScrollHeight = (value: number) => {
  Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => value });
};

beforeEach(() => {
  (window as any).G7Core = { t: (key: string) => DICT[key] ?? key };
  setScrollHeight(0);
});

afterEach(() => {
  cleanup();
  delete (window as any).G7Core;
  vi.restoreAllMocks();
});

describe('본문을 받는 길', () => {
  // @scenario case=body_source_children
  // @effects page_section_children_take_precedence
  it('children 이 있으면 그것을 본문으로 쓰고 content 는 그리지 않는다', () => {
    const { container } = render(
      <PageSection content="<p>content 로 넘긴 본문</p>">
        <div data-testid="host">확장점이 그린 본문</div>
      </PageSection>,
    );

    expect(screen.getByTestId('host').textContent).toBe('확장점이 그린 본문');
    expect(container.textContent).not.toContain('content 로 넘긴 본문');
    // 틀이 스스로 그리는 본문 요소는 없다
    expect(container.querySelector('.page-section__content')).toBeNull();
  });

  // @scenario case=body_source_content_html
  // @effects page_section_sanitizes_html
  it('children 이 없으면 content 를 걸러 그린다 — 스크립트와 이벤트 속성을 지우고 바깥 링크에 rel 을 붙인다', () => {
    const { container } = render(
      <PageSection content={'<h2>제목</h2><p onclick="steal()">글</p><script>window.__hacked = true</script><img src="x" onerror="steal()"><a href="https://example.com/a">바깥</a><a href="/page/faq">안</a>'} />,
    );

    const body = container.querySelector('.page-section__content--html')!;
    expect(body).not.toBeNull();
    expect(body.querySelector('h2')?.textContent).toBe('제목');
    expect(body.querySelector('script')).toBeNull();
    expect(body.innerHTML).not.toContain('onclick');
    expect(body.innerHTML).not.toContain('onerror');
    expect(body.innerHTML).not.toContain('__hacked');
    expect(body.querySelector('a[href="https://example.com/a"]')?.getAttribute('rel')).toBe('noopener noreferrer');
    expect(body.querySelector('a[href="/page/faq"]')?.hasAttribute('rel')).toBe(false);
  });

  // @scenario case=body_source_content_html__page_section_uses_core_content_policy
  // @effects page_section_uses_core_content_policy
  it('코어 본문 규칙이 있으면 그 규칙으로 거른 결과를 쓴다', () => {
    const sanitize = vi.fn().mockReturnValue('<p>규칙이 거른 본문</p>');
    (window as any).G7Core.contentPolicy = { sanitize };

    const html = sanitizePageHtml('<p>원문</p><iframe src="https://example.com"></iframe>');

    expect(sanitize).toHaveBeenCalledTimes(1);
    // 첫 인자는 DOMPurify, 둘째는 원문, 셋째는 기본 금지 목록을 담은 설정이다
    expect(typeof sanitize.mock.calls[0][0]).toBe('function');
    expect(sanitize.mock.calls[0][1]).toContain('원문');
    expect(sanitize.mock.calls[0][2].FORBID_TAGS).toContain('script');
    expect(html).toBe('<p>규칙이 거른 본문</p>');
  });

  // @scenario case=body_source_content_text
  // @effects page_section_text_mode_is_escaped
  it('text 형식이면 태그를 글자 그대로 보이고 줄바꿈을 지킨다', () => {
    const { container } = render(<PageSection contentMode="text" content={'첫 줄\n<b>둘째 줄</b>'} />);

    const body = container.querySelector('.page-section__content--text')!;
    expect(body).not.toBeNull();
    expect(body.textContent).toBe('첫 줄\n<b>둘째 줄</b>');
    expect(body.querySelector('b')).toBeNull();
    expect(container.querySelector('.page-section__content--html')).toBeNull();
  });

  // @scenario case=body_source_slug_only
  // @effects page_section_fetches_by_slug
  it('slug 만 주면 공개 조회 API 로 그 페이지를 받아 제목과 본문, 더 보기 링크를 그린다', async () => {
    const get = vi.fn().mockResolvedValue({ success: true, data: { slug: 'about', title: '회사 소개', content: '<p>받아 온 본문</p>', content_mode: 'html' } });
    (window as any).G7Core.api = { get };

    const { container } = render(<PageSection slug="about" showTitle showMore />);

    await waitFor(() => expect(container.querySelector('.page-section')).not.toBeNull());
    expect(get).toHaveBeenCalledWith('/api/modules/sirsoft-page/pages/about');
    expect(container.querySelector('.page-section__title')?.textContent).toBe('회사 소개');
    expect(container.querySelector('.page-section__content--html')?.textContent).toBe('받아 온 본문');
    expect(container.querySelector('a.page-section__more')?.getAttribute('href')).toBe('/page/about');
    expect(container.querySelector('.page-section')?.getAttribute('data-page-slug')).toBe('about');
  });

  // @scenario case=body_source_slug_only__page_section_hides_when_fetch_fails
  // @effects page_section_hides_when_fetch_fails
  it('없는 페이지(404)나 받기 실패면 아무것도 그리지 않는다', async () => {
    const get = vi.fn().mockRejectedValue(Object.assign(new Error('Not Found'), { status: 404 }));
    (window as any).G7Core.api = { get };

    const { container } = render(<PageSection slug="missing" showTitle showMore />);

    await waitFor(() => expect(get).toHaveBeenCalledTimes(1));
    await act(async () => {});
    expect(container.innerHTML).toBe('');
  });

  // @scenario case=body_source_slug_only__page_section_does_not_fetch_when_content_given
  // @effects page_section_does_not_fetch_when_content_given
  it('content 나 children 을 받았으면 slug 가 있어도 스스로 받지 않는다', async () => {
    const get = vi.fn();
    (window as any).G7Core.api = { get };

    render(<PageSection slug="about" content="<p>넘겨받은 본문</p>" />);
    render(<PageSection slug="about"><span>자식 본문</span></PageSection>);
    await act(async () => {});

    expect(get).not.toHaveBeenCalled();
  });
});

describe('빈 본문', () => {
  // @scenario case=body_state_empty
  // @effects page_section_renders_nothing_when_empty
  it('본문이 비면 제목과 더 보기를 켜 두어도 아무것도 그리지 않는다', () => {
    const { container } = render(<PageSection content="   " title="회사 소개" showTitle showMore moreUrl="/page/about" />);

    expect(container.innerHTML).toBe('');
  });

  // @scenario case=body_state_markup_only
  // @effects page_section_blank_markup_is_empty
  it('글자 없이 태그와 빈칸(&nbsp;)만 든 본문은 빈 본문으로 본다 — 슬러그로 받은 본문도 같다(서버 빈 본문 판정과 같은 규칙)', async () => {
    const direct = render(<PageSection content="<p>&nbsp;</p><p><br></p>" title="회사 소개" showTitle showMore moreUrl="/page/about" />);
    expect(direct.container.innerHTML).toBe('');
    direct.unmount();

    const text = render(<PageSection content={'  \n'} contentMode="text" title="회사 소개" showTitle />);
    expect(text.container.innerHTML).toBe('');
    text.unmount();

    const get = vi.fn().mockResolvedValue({ success: true, data: { slug: 'blank', title: '빈 문서', content: '<p>&nbsp;</p>', content_mode: 'html' } });
    (window as any).G7Core.api = { get };
    const fetched = render(<PageSection slug="blank" showTitle showMore />);
    await waitFor(() => expect(get).toHaveBeenCalledTimes(1));
    await act(async () => {});
    expect(fetched.container.innerHTML).toBe('');
  });

  // @scenario case=body_state_media_only
  // @effects page_section_blank_markup_is_empty
  it('글자가 없어도 그림·동영상·표처럼 보이는 매체가 있으면 그린다', () => {
    const { container } = render(<PageSection content={'<p><img src="/a.png" alt=""></p>'} title="그림" showTitle />);

    expect(container.querySelector('section.page-section')).not.toBeNull();
    expect(container.querySelector('.page-section__content--html img')).not.toBeNull();
  });

  // @scenario case=body_state_empty__page_section_renders_nothing_when_empty
  // @effects page_section_renders_nothing_when_empty
  it('children 을 받았어도 함께 온 content 가 비었으면 그리지 않는다(조각은 둘 다 넘긴다)', () => {
    const { container } = render(
      <PageSection content="">
        <div>빈 확장점 호스트</div>
      </PageSection>,
    );

    expect(container.innerHTML).toBe('');
  });

  // @scenario case=body_state_empty_in_editor
  // @effects page_section_shows_placeholder_in_editor
  it('편집기 캔버스에서는 슬러그가 없으면 고르라는 자리 표시를 그린다(선택할 수 있게)', () => {
    const { container } = render(<PageSection slug="" editorAttrs={{ 'data-editor-path': 'slots.content.0' }} />);

    const root = container.querySelector('section.page-section--placeholder')!;
    expect(root).not.toBeNull();
    expect(root.getAttribute('data-editor-path')).toBe('slots.content.0');
    expect(root.textContent).toBe('보여 줄 페이지를 고르세요');
  });
});

describe('표시 설정', () => {
  // @scenario case=option_title
  // @effects page_section_title_follows_option
  it('제목은 showTitle 이 켜져 있고 title 이 있을 때만 보인다', () => {
    const on = render(<PageSection content="<p>본문</p>" title="회사 소개" showTitle />);
    expect(on.container.querySelector('h2.page-section__title')?.textContent).toBe('회사 소개');
    on.unmount();

    const off = render(<PageSection content="<p>본문</p>" title="회사 소개" />);
    expect(off.container.querySelector('.page-section__title')).toBeNull();
    off.unmount();

    const noTitle = render(<PageSection content="<p>본문</p>" showTitle />);
    expect(noTitle.container.querySelector('.page-section__title')).toBeNull();
  });

  // @scenario case=option_more_link
  // @effects page_section_more_link_follows_option
  it('더 보기 링크는 showMore 가 켜져 있고 주소가 있을 때만 보인다', () => {
    const on = render(<PageSection content="<p>본문</p>" showMore moreUrl="/page/about" />);
    const link = on.container.querySelector('a.page-section__more')!;
    expect(link.getAttribute('href')).toBe('/page/about');
    expect(link.textContent).toContain('더 보기');
    on.unmount();

    const off = render(<PageSection content="<p>본문</p>" moreUrl="/page/about" />);
    expect(off.container.querySelector('.page-section__more')).toBeNull();
    off.unmount();

    const noUrl = render(<PageSection content="<p>본문</p>" showMore />);
    expect(noUrl.container.querySelector('.page-section__more')).toBeNull();
    // 단추 줄도 그리지 않는다(빈 줄 여백 없음)
    expect(noUrl.container.querySelector('.page-section__actions')).toBeNull();
  });

  // @scenario case=option_max_height_overflow
  // @effects page_section_clamps_long_body
  it('본문이 접는 높이보다 길면 그 높이에서 접고 아래를 흐리게 하며 「펼쳐 보기」를 보인다. 누르면 펼쳐지고 다시 누르면 접힌다', () => {
    setScrollHeight(900);
    const { container } = render(<PageSection id="sec" content="<p>긴 본문</p>" maxHeight={320} />);

    const body = container.querySelector('.page-section__body') as HTMLElement;
    expect(body.classList.contains('page-section__body--clamped')).toBe(true);
    expect(body.style.maxHeight).toBe('320px');
    expect(container.querySelector('.page-section__fade')).not.toBeNull();

    const toggle = container.querySelector('button.page-section__toggle') as HTMLButtonElement;
    expect(toggle.textContent).toBe('펼쳐 보기');
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(toggle.getAttribute('aria-controls')).toBe(body.id);

    fireEvent.click(toggle);
    expect(body.classList.contains('page-section__body--clamped')).toBe(false);
    expect(body.style.maxHeight).toBe('');
    expect(container.querySelector('.page-section__fade')).toBeNull();
    expect(toggle.textContent).toBe('접기');
    expect(toggle.getAttribute('aria-expanded')).toBe('true');

    fireEvent.click(toggle);
    expect(body.classList.contains('page-section__body--clamped')).toBe(true);
  });

  // @scenario case=option_max_height_short
  // @effects page_section_does_not_clamp_short_body
  it('본문이 접는 높이보다 짧으면 접지 않고 단추도 보이지 않는다', () => {
    setScrollHeight(120);
    const { container } = render(<PageSection content="<p>짧은 본문</p>" maxHeight={320} />);

    expect(container.querySelector('.page-section__body--clamped')).toBeNull();
    expect(container.querySelector('.page-section__fade')).toBeNull();
    expect(container.querySelector('.page-section__toggle')).toBeNull();
  });

  // @scenario case=option_max_height_none
  // @effects page_section_no_limit_when_null
  it('maxHeight 가 null 이면 아무리 길어도 접지 않는다', () => {
    setScrollHeight(5000);
    const { container } = render(<PageSection content="<p>아주 긴 본문</p>" maxHeight={null} />);

    const body = container.querySelector('.page-section__body') as HTMLElement;
    expect(body.classList.contains('page-section__body--clamped')).toBe(false);
    expect(body.style.maxHeight).toBe('');
    expect(container.querySelector('.page-section__toggle')).toBeNull();
  });

  // @scenario case=option_max_height_overflow__page_section_clamps_children_body
  // @effects page_section_clamps_children_body
  it('본문을 children 으로 받았을 때도 같은 높이에서 접는다', () => {
    setScrollHeight(900);
    const { container } = render(
      <PageSection content="<p>긴 본문</p>" maxHeight={200}>
        <div>확장점이 그린 긴 본문</div>
      </PageSection>,
    );

    expect((container.querySelector('.page-section__body') as HTMLElement).style.maxHeight).toBe('200px');
    expect(container.querySelector('.page-section__toggle')).not.toBeNull();
  });
});

describe('루트와 편집기 속성', () => {
  // @scenario case=root_frame
  // @effects page_section_spreads_editor_attrs_on_root
  it('editorAttrs 와 id, className 을 눈에 보이는 루트에 싣는다', () => {
    const { container } = render(
      <PageSection id="home_about" className="extra" content="<p>본문</p>" editorAttrs={{ 'data-editor-path': 'slots.content.3', 'data-editor-id': 'n1' }} />,
    );

    const root = container.firstElementChild as HTMLElement;
    expect(root.tagName).toBe('SECTION');
    expect(root.id).toBe('home_about');
    expect(root.classList.contains('page-section')).toBe(true);
    expect(root.classList.contains('extra')).toBe(true);
    expect(root.getAttribute('data-editor-path')).toBe('slots.content.3');
    expect(root.getAttribute('data-editor-id')).toBe('n1');
  });

  // @scenario case=root_body_only
  // @effects page_section_body_only_has_no_frame
  it('bodyOnly 면 틀 없이 걸러 낸 본문만 그린다', () => {
    const { container } = render(<PageSection bodyOnly title="회사 소개" showTitle showMore moreUrl="/page/about" maxHeight={100} content={'<p>본문</p><script>x()</script>'} />);

    expect(container.querySelector('section')).toBeNull();
    expect(container.querySelector('.page-section__title')).toBeNull();
    expect(container.querySelector('.page-section__more')).toBeNull();
    const body = container.firstElementChild as HTMLElement;
    expect(body.classList.contains('page-section__content--html')).toBe(true);
    expect(body.innerHTML).toBe('<p>본문</p>');
  });

  // @scenario case=root_body_only__page_section_body_only_has_no_frame
  // @effects page_section_body_only_has_no_frame
  it('bodyOnly 의 text 형식은 글자 그대로, 빈 본문이면 아무것도 그리지 않는다', () => {
    const text = render(<PageSection bodyOnly contentMode="text" content={'<i>글자</i>'} />);
    expect(text.container.querySelector('.page-section__content--text')?.textContent).toBe('<i>글자</i>');
    text.unmount();

    const empty = render(<PageSection bodyOnly content="" />);
    expect(empty.container.innerHTML).toBe('');
  });

  // @scenario case=root_compact
  // @effects page_section_compact_follows_engine_width
  it('좁은 화면 모양은 엔진 반응형 폭을 따른다(768 미만이면 page-section--compact)', () => {
    (window as any).G7Core.useResponsive = () => ({ width: 390 });
    const narrow = render(<PageSection content="<p>본문</p>" />);
    expect(narrow.container.querySelector('.page-section--compact')).not.toBeNull();
    narrow.unmount();

    (window as any).G7Core.useResponsive = () => ({ width: 1280 });
    const wide = render(<PageSection content="<p>본문</p>" />);
    expect(wide.container.querySelector('.page-section--compact')).toBeNull();
  });
});
