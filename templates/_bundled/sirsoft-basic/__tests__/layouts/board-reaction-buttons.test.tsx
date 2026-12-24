/**
 * @file board-reaction-buttons.test.tsx
 * @description 게시글 상세 반응(추천/비추천) 버튼 레이아웃 회귀
 *
 * 검증 방식: 레이아웃 JSON 트리 직접 분석 (board 파티션 테스트 관례 — show.json 은 partial).
 * 고정 대상:
 *  - 반응 영역은 use_reaction && reaction_type_options.length > 0 일 때만 노출 (확정 11)
 *  - reaction_type_options 를 iteration 으로 순회 (확정 02·유형 동적 렌더)
 *  - 유형별 개수는 reaction_counts[유형 ID] 를 바인딩, 없으면 0 (확정 09)
 *  - 본인 글이면 버튼 disabled (확정 08)
 *  - 클릭 시 비로그인은 안내+로그인 유도, 로그인 사용자는 react API 호출 후 post 재조회 (확정 03·07)
 */

import { describe, it, expect } from 'vitest';

import basicShow from '../../layouts/partials/board/types/basic/show.json';
import navigation from '../../layouts/partials/board/show/_navigation.json';

type Node = Record<string, unknown> & { children?: unknown };

function collectNodes(node: unknown, predicate: (n: Node) => boolean): Node[] {
    const result: Node[] = [];
    const walk = (cur: unknown): void => {
        if (Array.isArray(cur)) {
            cur.forEach(walk);
            return;
        }
        if (cur && typeof cur === 'object') {
            const obj = cur as Node;
            if (predicate(obj)) {
                result.push(obj);
            }
            Object.values(obj).forEach(walk);
        }
    };
    walk(node);
    return result;
}

/**
 * `{{…}}` 표현식을 주어진 변수로 계산한다 (계약 확인용 — 엔진 평가기와 같은 JS 식).
 *
 * @param expr 표현식 문자열
 * @param scope 변수
 * @returns 결과
 */
function evaluate(expr: string, scope: Record<string, unknown>): unknown {
    const body = expr.replace(/^\{\{/, '').replace(/\}\}$/, '');
    // eslint-disable-next-line no-new-func
    return new Function(...Object.keys(scope), `return (${body});`)(...Object.values(scope));
}

function findByComment(root: unknown, commentText: string): Node[] {
    return collectNodes(root, (n) => typeof n.comment === 'string' && (n.comment as string).includes(commentText));
}

describe('게시글 상세 반응 버튼 (basic/show.json)', () => {
    // @scenario case=detail_hidden_when_no_active_types
    // @effects reaction_area_hidden_when_no_active_types
    it('반응 영역은 use_reaction + reaction_type_options 존재 시에만 노출된다 (확정 11)', () => {
        // 이 if 는 use_reaction 과 reaction_type_options 둘 다에 의존하므로
        // reaction off / 유형 0개 두 케이스 모두 이 조건으로 미노출된다.
        // @scenario case=detail_hidden_when_use_reaction_off
        // @effects reaction_area_hidden_when_use_reaction_off
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        expect(areas.length).toBe(1);

        const area = areas[0];
        expect(typeof area.if).toBe('string');
        expect(area.if as string).toContain('use_reaction');
        expect(area.if as string).toContain('reaction_type_options');
        expect(area.if as string).toContain('length > 0');
    });

    // @scenario case=reaction_area_hidden_on_inaccessible_secret_post
    // @effects reaction_area_hidden_when_secret_content_inaccessible
    it('비밀글이면서 본문 열람 권한이 없으면(content=null) 반응 영역이 미노출된다 (신고와 동일 가드)', () => {
        // 비밀글 본문을 못 보는 사용자가 반응만 남기는 우회를 막는다.
        // 신고 버튼과 동일한 (!is_secret || content !== null) 가드를 반응 영역 if 에도 둔다.
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        expect(areas.length).toBe(1);

        const cond = areas[0].if as string;
        expect(cond).toContain('is_secret');
        expect(cond).toContain('content !== null');
    });

    // @scenario case=detail_shows_active_types_even_zero
    // @effects active_types_always_shown_even_zero_count
    it('반응 유형을 reaction_type_options 로 iteration 한다', () => {
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        const iterations = collectNodes(areas[0], (n) => n.iteration !== undefined);
        expect(iterations.length).toBeGreaterThan(0);

        const iter = iterations[0].iteration as Record<string, unknown>;
        expect(iter.source as string).toContain('reaction_type_options');
        expect(iter.item_var).toBe('reactionType');
    });

    // @scenario case=author_buttons_disabled
    // @effects author_sees_buttons_disabled, active_types_always_shown_even_zero_count, my_reaction_type_highlighted
    it('유형별 버튼은 처리 중이면 disabled, 본인 글이면 시각적 비활성 톤 + 클릭 시 안내(disabled 미부여)로 개수를 바인딩한다 (확정 08·09)', () => {
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        const buttons = collectNodes(areas[0], (n) => n.name === 'Button');
        expect(buttons.length).toBeGreaterThan(0);

        const btn = buttons[0];
        const props = btn.props as Record<string, unknown>;
        expect(props.type).toBe('button');
        // disabled 는 처리 중(reactingTypeId)에만 건다 — disabled 버튼은 클릭 이벤트가
        // 발생하지 않아 본인 글 안내 토스트를 띄울 수 없으므로, 본인 글은 disabled 대신
        // className 의 시각적 톤 + switch 핸들러의 self_post 분기로 처리한다.
        expect(String(props.disabled)).toContain('reactingTypeId');
        expect(String(props.disabled)).not.toContain('is_author');
        expect(String(props.className)).toContain('is_author');
        expect(String(props['aria-pressed'])).toBeTruthy();
        expect(String(props['aria-disabled'])).toContain('reactingTypeId');

        // 개수 바인딩 (reaction_counts[유형 ID] ?? 0)
        const counts = collectNodes(btn, (n) =>
            typeof n.text === 'string' && (n.text as string).includes('reaction_counts')
        );
        expect(counts.length).toBe(1);
        expect(counts[0].text as string).toContain('reactionType.id');
        expect(counts[0].text as string).toContain('?? 0');
    });

    // @scenario case=guest_react_blocked
    // @effects guest_react_returns_401
    it('클릭 액션은 비로그인/로그인 분기 — 로그인은 낙관 하이라이트+react API, 비로그인은 안내+로그인 (확정 03·07)', () => {
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        const buttons = collectNodes(areas[0], (n) => n.name === 'Button');
        const actions = (buttons[0].actions as Node[]) ?? [];
        expect(actions.length).toBeGreaterThan(0);

        const action = actions[0];
        expect(action.handler).toBe('switch');

        const cases = action.cases as Record<string, Node>;
        expect(cases.logged_in).toBeDefined();
        expect(cases.not_logged_in).toBeDefined();

        // 로그인 사용자: sequence(낙관 하이라이트 setState → react apiCall)
        const loggedIn = cases.logged_in;
        expect(loggedIn.handler).toBe('sequence');
        const seq = loggedIn.actions as Node[];
        // 첫 액션: 클릭 즉시 하이라이트 낙관 이동 + 처리 중 표시
        const firstSetState = seq[0];
        expect(firstSetState.handler).toBe('setState');
        const firstParams = firstSetState.params as Record<string, unknown>;
        expect(firstParams.reactingTypeId).toBeDefined();
        expect(firstParams.myReactionTypeId).toBeDefined();
        // 개수는 낙관적으로 건드리지 않는다 (reactionCounts 는 응답에서만)
        expect(firstParams.reactionCounts).toBeUndefined();

        // apiCall: react + 응답값으로 확정(refetch 없음)
        const apiCall = seq.find((a) => a.handler === 'apiCall')!;
        expect(apiCall).toBeDefined();
        expect(apiCall.target as string).toContain('/react');
        // onSuccess 는 단일 액션이면 객체, 복수면 배열이다 — `<success>` 컴파일 규약
        // (ActionCompiler::compileCallbackActions)이고 엔진도 ActionDispatcher 에서
        // `Array.isArray(...) ? ... : [...]` 로 정규화한다. 코퍼스에도 객체형이 117건 있다.
        // 배열만 가정하면 액션이 하나로 줄어드는 순간 이 단언이 깨진다.
        const onSuccessRaw = apiCall.onSuccess as Node | Node[];
        const onSuccess = Array.isArray(onSuccessRaw) ? onSuccessRaw : [onSuccessRaw];
        // 성공: refetch 대신 응답값(reaction_counts/my_reaction_type_id)으로 setState
        expect(onSuccess.some((a) => a.handler === 'refetchDataSource')).toBe(false);
        const successSet = onSuccess.find((a) => a.handler === 'setState')!;
        const successParams = successSet.params as Record<string, unknown>;
        expect(String(successParams.reactionCounts)).toContain('response.data.reaction_counts');
        expect(String(successParams.myReactionTypeId)).toContain('response.data.my_reaction_type_id');

        // 비로그인: 안내 후 로그인 유도 (redirect 파라미터 전달)
        const guest = cases.not_logged_in;
        const guestActions = guest.actions as Node[];
        expect(guestActions.some((a) => a.handler === 'toast')).toBe(true);
        const navAction = guestActions.find((a) => a.handler === 'navigate');
        expect(navAction).toBeDefined();
        const navParams = navAction!.params as Record<string, unknown>;
        expect(navParams.path).toBe('/login');
        expect((navParams.query as Record<string, unknown>).redirect).toContain('/board/');
    });

    // @scenario case=reaction_failure_shows_server_message
    // @scenario case=react_failure_rolls_back
    // @effects reaction_failure_rolls_back_optimistic_state, reaction_failure_shows_server_message
    it('실패 시 낙관 상태를 롤백하고 안내 토스트를 발화한다 (onError)', () => {
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        const buttons = collectNodes(areas[0], (n) => n.name === 'Button');
        const action = (buttons[0].actions as Node[])[0];
        const apiCall = ((action.cases as Record<string, Node>).logged_in.actions as Node[])
            .find((a) => a.handler === 'apiCall')!;

        const onError = apiCall.onError as Node[];
        expect(onError.length).toBeGreaterThan(0);

        // 롤백: override 를 초기값으로 되돌리는 setState (reactionApplied=false, override 클리어)
        const rollback = onError.find((a) => a.handler === 'setState')!;
        expect(rollback).toBeDefined();
        const rp = rollback.params as Record<string, unknown>;
        expect(rp.reactionApplied).toBe(false);
        expect(rp.myReactionTypeId).toBe(null);
        expect(rp.reactionCounts).toBe(null);
        expect(rp.reactingTypeId).toBe(null);

        // 안내 토스트 — 서버가 준 이유(비활성 게시판 등)를 보이고, 이유가 없을 때만 기본 문구(다국어 키)를 쓴다
        const toast = onError.find((a) => a.handler === 'toast')!;
        expect(toast).toBeDefined();
        const tp = toast.params as Record<string, unknown>;
        expect(tp.type).toBe('error');
        const message = (error: Record<string, unknown>): unknown => evaluate(String(tp.message), { error, $t: (key: string) => key });
        expect(message({ message: '게시판을 찾을 수 없습니다.' })).toBe('게시판을 찾을 수 없습니다.');
        expect(message({})).toBe('board.reaction.failed');
    });

    // @scenario case=react_pending_disables_button
    // @effects reaction_pending_disables_button
    it('처리 중(reactingTypeId)에는 버튼이 비활성이고 스피너가 표시된다 (중복 클릭 차단)', () => {
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        const buttons = collectNodes(areas[0], (n) => n.name === 'Button');
        const btn = buttons[0];
        const props = btn.props as Record<string, unknown>;
        // disabled 가 reactingTypeId 에 의존 (처리 중 비활성)
        expect(String(props.disabled)).toContain('reactingTypeId');

        // 스피너: 처리 중인 유형이면 fa-spinner + spin
        const icon = collectNodes(btn, (n) => n.name === 'Icon')[0];
        const iconProps = icon.props as Record<string, unknown>;
        expect(String(iconProps.name)).toContain('fa-spinner');
        expect(String(iconProps.spin)).toContain('reactingTypeId');
    });

    // @scenario case=reaction_active_button_color_only_highlight
    // @effects reaction_active_button_color_highlight, reaction_click_moment_tactile_pulse
    it('활성 상태는 배경·테두리 색상으로만 표시하고, 클릭 순간에는 두 분기 모두 active:scale-95 로 살짝 눌린다 (상시 확대 제거)', () => {
        const areas = findByComment(basicShow, '반응(추천/비추천) 영역 — 반응 사용 on');
        const buttons = collectNodes(areas[0], (n) => n.name === 'Button');
        const btn = buttons[0];
        const props = btn.props as Record<string, unknown>;
        const className = String(props.className);

        // 표현식 전체를 감싸는 최상위 삼항 " ? '...' : '...' " 만 분리 —
        // 조건절 내 옵셔널 체이닝(?.)과 혼동하지 않도록 "? '" 패턴으로 삼항 시작점을 찾는다
        const ternaryStart = className.indexOf("? '") + 1;
        const ternaryBody = className.slice(ternaryStart + 1);
        const [activeBranch, inactiveBranch] = ternaryBody.split(" : '");

        // 활성(참) 분기: 색상만으로 하이라이트, 상시 확대(scale-105)·그림자(shadow-md) 없음
        expect(activeBranch).toContain('bg-blue-50');
        expect(activeBranch).toContain('border-blue-500');
        expect(activeBranch).not.toContain('scale-105');
        expect(activeBranch).not.toContain('shadow-md');

        // 비활성(거짓) 분기도 상시 축소(scale-95 상태 유지)·불투명도 저하 없음
        expect(inactiveBranch).not.toContain('opacity-90');

        // 두 분기 모두 클릭 순간(:active 의사클래스)에만 살짝 눌리는 순수 CSS 펄스
        expect(activeBranch).toContain('active:scale-95');
        expect(inactiveBranch).toContain('active:scale-95');

        // transform 전환은 부드럽게 (transition-transform + duration-150)
        expect(activeBranch).toContain('transition-transform');
        expect(activeBranch).toContain('duration-150');
        expect(inactiveBranch).toContain('transition-transform');
        expect(inactiveBranch).toContain('duration-150');
    });
});

describe('반응 유형 아이콘 이미지', () => {
    const showJson = JSON.stringify(basicShow);

    // @scenario case=icon_image_priority_post_detail
    // @effects post_detail_renders_image_icon_before_font_icon
    it('올려 둔 아이콘 이미지가 있으면 이미지로, 없으면 글꼴 아이콘으로 그린다', () => {
        // 두 노드가 배타 조건을 쓰지 않으면 같은 버튼에 아이콘이 둘 뜬다.
        expect(/!!reactionType\.icon_url/.test(showJson)).toBe(true);
        expect(/!reactionType\.icon_url/.test(showJson)).toBe(true);
        expect(/post-react-icon-/.test(showJson)).toBe(true);
    });

    // @scenario case=icon_image_priority_post_detail
    // @effects post_detail_renders_image_icon_before_font_icon
    it('처리 중에는 이미지 대신 스피너가 돈다 — 첫 Icon 노드 계약을 지킨다', () => {
        // 이미지가 처리 중에도 남으면 스피너 자리가 밀려 기존 계약이 깨진다.
        expect(/\(_local\?\.reactingTypeId \?\? null\) !== reactionType\.id/.test(showJson)).toBe(true);
        expect(/'fa-spinner'/.test(showJson)).toBe(true);
    });

    // @scenario case=icon_image_priority_post_detail
    // @effects reaction_type_exposes_icon_url
    it('버튼마다 유형 번호가 붙은 testid 를 단다', () => {
        expect(/post-react-\{\{reactionType\.id\}\}/.test(showJson)).toBe(true);
    });
});

describe('형제 글 이동 시 반응 상태 초기화 (F14)', () => {
    const navJson = JSON.stringify(navigation);

    // @scenario case=navigation_resets_reaction_overrides
    // @effects sibling_navigation_clears_reaction_overrides
    it('이전글·다음글 이동이 반응 override 여덟 칸을 모두 비운다', () => {
        // 비우지 않으면 새 글의 실제 값보다 이전 글에서 세팅된 override 가 우선해,
        // 옆 글의 반응이 눌린 것처럼 보인다(스크랩과 같은 선재 결함).
        const keys = [
            'reactingTypeId',
            'reactionApplied',
            'myReactionTypeId',
            'reactionCounts',
            'commentReacting',
            'commentReactionApplied',
            'commentMyReaction',
            'commentReactionCounts',
        ];

        for (const key of keys) {
            // 이전글·다음글 두 곳 모두에 있어야 한다 — 한쪽만 고치면 반대 방향에 남는다.
            // String.raw 로 쓴다 — 보통 템플릿 리터럴에서는 `\s` 가 이스케이프 붕괴로
            // 리터럴 `s*` 가 되어 "공백"이 아니라 "문자 s 0개 이상"을 뜻하게 된다.
            const hits = navJson.match(new RegExp(String.raw`"${key}":\s*null`, 'g')) ?? [];

            expect(hits.length, key).toBe(2);
        }
    });

    // @scenario case=navigation_resets_reaction_overrides
    // @effects sibling_navigation_clears_reaction_overrides
    it('스크랩 override 도 함께 비운다 — 같은 이유의 기존 처리를 유지한다', () => {
        for (const key of ['isScraped', 'scrapCount', 'scrapLoading']) {
            // 위와 같은 이유로 String.raw — `\s` 가 리터럴 `s` 로 붕괴하면 안 된다.
            const hits = navJson.match(new RegExp(String.raw`"${key}":\s*null`, 'g')) ?? [];

            expect(hits.length, key).toBe(2);
        }
    });
});
