/**
 * 라우트 requires — 모듈 화면은 그 모듈이 켜져 있을 때만 공개 라우트에 실린다
 *
 * @description
 * routes.json 의 `requires: {"modules": [...]}` 는 코어 7.1.4+ 가 읽어, 나열한 모듈이 **모두** 활성일 때만 그 라우트를
 * 공개 라우트 목록·사이트맵·검색봇 렌더·정적 사본에 싣는다(옛 코어는 키를 무시하고 지금처럼 전부 싣는다).
 * 게시판·쇼핑몰·페이지 화면과 그 모듈 데이터를 쓰는 마이페이지 화면이 대상이고, 회원 프로필(`/users/:userId`)처럼
 * 코어 화면 안에 게시판 블록이 일부 있는 화면은 대상이 아니다(블록만 레이아웃 가드로 가린다).
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

type Route = { path: string; layout?: string; requires?: { modules?: string[]; plugins?: string[] } };

const routes: Route[] = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../routes.json'), 'utf8')).routes;

const SHOP_PREFIX = "/{{_global.modules?.['sirsoft-ecommerce']?.basic_info?.no_route ? '' : (_global.modules?.['sirsoft-ecommerce']?.basic_info?.route_path ?? 'shop')}}/";

const BOARD_PATHS = [
    '/boards',
    '/boards/popular',
    // 새글 모음 — 전체 게시판의 새 글·댓글을 모아 보는 화면이라 게시판이 꺼지면 열릴 자리가 없다
    '/boards/new',
    // 그룹 메인(게시판 모듈 1.3.4) — 게시판 그룹 하나의 게시판·최근 글을 모아 보는 화면
    '/boards/group/:slug',
    '/board/:slug',
    '/board/:slug/write',
    '/board/:slug/:id',
    '/board/:slug/:id/edit',
    '/mypage/board',
    '/mypage/scrap',
    '/users/:userId/posts',
];
const SHOP_MYPAGE_PATHS = [
    '/mypage/orders',
    '/mypage/orders/:order_number',
    '/mypage/orders/:order_number/claims/apply/:type',
    '/mypage/claims',
    '/mypage/claims/:claim_number',
    '/mypage/claims/:claim_number/edit',
    // 개인결제 목록 — 쇼핑몰이 꺼지면 열리지 않는다
    '/mypage/personal-payments',
    '/mypage/mileage',
    '/mypage/wishlist',
    '/mypage/addresses',
    // 쿠폰함·내 리뷰 — 쇼핑몰이 꺼지면 열리지 않는다(활동 기록은 코어 기능이라 requires 없음)
    '/mypage/coupons',
    '/mypage/reviews',
    // 내 등급·거래명세서 — 회원 등급과 주문은 쇼핑몰 소유
    '/mypage/grade',
    '/mypage/orders/:order_number/statement',
];

/** 경로로 라우트를 찾는다. */
function route(p: string): Route {
    const found = routes.filter((r) => r.path === p);
    expect(found, p).toHaveLength(1);
    return found[0];
}

describe('routes.json requires', () => {
    // @scenario surface=routes
    // @effects routes_require_their_module
    it.each(BOARD_PATHS)('게시판 화면 %s 는 sirsoft-board 를 요구한다', (p) => {
        expect(route(p).requires).toEqual({ modules: ['sirsoft-board'] });
    });

    // @scenario surface=routes
    // @effects routes_require_their_module
    it('쇼핑 경로 20개와 쇼핑 마이페이지 14개는 sirsoft-ecommerce 를 요구한다', () => {
        const shop = routes.filter((r) => r.path.startsWith(SHOP_PREFIX));
        // 쿠폰존(/shop/coupons) 추가로 14개, 기획전 목록·상세(/shop/exhibitions·/shop/exhibition/:slug) 추가로 16개, 라벨별 상품 목록(/shop/label/:slug) 추가로 17개,
        // 개인결제 결제 링크(/shop/personal-payment/:token) 추가로 18개, 타임세일(/shop/time-sales)·비회원 거래명세서(/shop/guest/orders/:order_number/statement) 추가로 20개
        expect(shop).toHaveLength(20);
        expect(shop.find((r) => r.path.endsWith('/time-sales'))?.layout).toBe('shop/time_sales');
        expect(shop.find((r) => r.path.endsWith('/guest/orders/:order_number/statement'))?.layout).toBe('mypage/orders/statement');
        expect(shop.find((r) => r.path.endsWith('/label/:slug'))?.layout).toBe('shop/label');
        [...shop, ...SHOP_MYPAGE_PATHS.map(route)].forEach((r) =>
            expect(r.requires, r.path).toEqual({ modules: ['sirsoft-ecommerce'] }),
        );
    });

    // @scenario surface=routes
    // @effects routes_require_their_module
    it('상품 문의 내역(/mypage/inquiries)은 쇼핑몰과 게시판을 모두 요구한다(문의는 게시판 글로 저장)', () => {
        expect(route('/mypage/inquiries').requires).toEqual({ modules: ['sirsoft-ecommerce', 'sirsoft-board'] });
    });

    // @scenario surface=routes
    // @effects routes_require_their_module
    it('페이지 문서(/page/:slug)는 sirsoft-page 를 요구한다', () => {
        expect(route('/page/:slug').requires).toEqual({ modules: ['sirsoft-page'] });
    });

    // @scenario surface=routes
    // @effects core_routes_have_no_requires
    it('나머지(홈·인증·회원 프로필·코어 마이페이지·검색·오류)는 requires 가 없다 — 모듈이 모두 꺼져도 사이트가 선다', () => {
        const guarded = new Set([
            '/unsubscribe',
            ...BOARD_PATHS,
            ...SHOP_MYPAGE_PATHS,
            '/mypage/inquiries',
            '/page/:slug',
        ]);
        const rest = routes.filter((r) => !guarded.has(r.path) && !r.path.startsWith(SHOP_PREFIX));
        expect(rest.map((r) => r.path)).toEqual(expect.arrayContaining(['/', '/login', '/register', '/users/:userId', '/search', '/mypage/profile', '/mypage/notifications', '/mypage/activity']));
        rest.forEach((r) => expect(r.requires, r.path).toBeUndefined());
        // 표의 행 수 합계 = 11 + 20 + 14 + 1 + 1 = 47 (게시판 경로에 새글 모음·그룹 메인 추가, 쇼핑 경로에 리뷰 모아보기, 쿠폰존·쿠폰함·내 리뷰·기획전 목록·상세·라벨별 상품 목록
        // 개인결제 결제 링크·개인결제 목록, 타임세일·비회원 거래명세서·내 등급·회원 거래명세서) + 플러그인 화면 1(수신거부)
        expect(routes.filter((r) => r.requires).length).toBe(48);
    });

    // @scenario surface=routes
    // @effects routes_require_their_module
    it('광고 메일 수신거부 확인 화면(/unsubscribe)은 마케팅 플러그인을 요구한다 — 플러그인이 꺼지면 수신거부 API 도 없다', () => {
        expect(route('/unsubscribe').requires).toEqual({ plugins: ['sirsoft-marketing'] });
    });

    // @scenario surface=routes
    // @effects routes_require_their_module
    it('requires 는 modules 또는 plugins 키 하나의 식별자 배열이고, 식별자는 template.json integrations 에 선언된 확장이다', () => {
        const manifest = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../template.json'), 'utf8'));
        const declared = {
            modules: Object.keys(manifest.integrations?.modules ?? {}),
            plugins: Object.keys(manifest.integrations?.plugins ?? {}),
        };
        routes.filter((r) => r.requires).forEach((r) => {
            const keys = Object.keys(r.requires!);
            expect(keys, r.path).toHaveLength(1);
            const type = keys[0] as 'modules' | 'plugins';
            expect(['modules', 'plugins'], r.path).toContain(type);
            r.requires![type]!.forEach((id) => expect(declared[type], `${r.path} → ${id}`).toContain(id));
        });
    });
});
