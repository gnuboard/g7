/**
 * 이커머스 모듈 권한 fixture (sample skeleton).
 *
 * 코어 `tests/Playwright/fixtures/auth.ts` 의 헬퍼를 재사용하되, 모듈 권한 토큰 fixture 를
 * 자체적으로 정의한다. 권한 식별자는 임의 string 이므로 코어 PlaywrightIssueToken 커맨드가
 * 그대로 동작한다 (Permission::firstOrCreate 가 자동 생성).
 *
 * 활성화 절차 (이커머스 모듈 작업 세션):
 *   1. 사이드바 메뉴 컴포넌트에 data-testid="admin-menu-ecommerce-settings" 보강
 *   2. 환경설정 폼 컴포넌트에 data-testid="ecommerce-settings-form" 보강
 *   3. specs/admin/ecommerce-settings-menu.spec.ts 의 test.skip → test 변경
 */
import { test as base } from '@playwright/test';
// 6단계 상위 = 코어 루트의 fixtures/auth.ts
import { issueToken, issueScopedToken, authenticatePage } from '../../../../../../tests/Playwright/fixtures/auth';

type EcommerceAuthFixtures = {
  /** 이커머스 환경설정 권한 보유 토큰 */
  settingsToken: string;
  /** 이커머스 대시보드 조회 권한 보유 토큰 (대시보드 이커머스 영역 검증용) */
  dashboardToken: string;
  /** 권한 없는 일반 사용자 토큰 (메뉴 미노출 검증용) */
  noPermissionToken: string;
  /** 일반 구매자 토큰 (상점 화면 — 장바구니·주문서 등. 관리자 권한 없음) */
  userToken: string;
  /** 구매자 토큰 (마이페이지 — 주문조회·취소요청 등. 관리자 권한 없음) */
  customerToken: string;
  /** 클레임 목록 조회 전용 토큰 (일괄 전이 게이팅 검증용 — 전이 권한 없음) */
  claimsReadToken: string;
  /** 클레임 목록 조회 + 상태 전이 토큰 */
  claimsManageToken: string;
  /** 클레임 조회 + 전이만 가진 토큰 (설정 권한 없음 — 기본 역할 manager 와 같은 폭) */
  claimsScopedManageToken: string;
  /** 주문 조회 전용 권한 토큰 (읽기만 — 수정 게이팅 검증용) */
  ordersReadToken: string;
  /** 회원 토큰 (마이페이지 주문상세·리뷰 등. 관리자 권한 없음) */
  memberToken: string;
  /** 주문 수정 권한 토큰 (입금확인·상태 전이 검증용) */
  ordersUpdateToken: string;
  /** 마일리지 조회 + 수동 관리 권한 보유 토큰 */
  mileageManageToken: string;
  /** 마일리지 조회 전용 토큰 (수동 지급/차감 게이팅 검증용) */
  mileageReadOnlyToken: string;
  /** 상품 조회 + 수정 권한 보유 토큰 (상품폼 등록/수정 검증용) */
  productManageToken: string;
  /** 주문 조회 + 수정 권한 보유 토큰 (입금확인·취소·현금영수증 발급 검증용) */
  orderManageToken: string;
  /** 배송정책 조회+수정 권한 보유 토큰 (배송정책 목록 표시 검증용) */
  shippingPolicyToken: string;
  /** 프로모션 쿠폰 조회+등록+수정+삭제 권한 보유 토큰 (쿠폰 폼 검증용) */
  couponManageToken: string;
  /** 배송정책 + 상품 + 카테고리 권한 토큰 (구간 경계 E2E 픽스처 구성용) */
  shippingBoundaryToken: string;
  /** 시험 상품 생성·삭제 토큰 (추가옵션 상품 시드 — additional-option-product-seed.ts) */
  productSeedToken: string;
  /** 기획전 조회+등록+수정+삭제 + 상품 조회 권한 토큰 (기획전 관리자 화면 흐름 — exhibition.spec.ts) */
  exhibitionManageToken: string;
  /** 상품 라벨 전 권한 + 상품 조회·수정 권한 토큰 (라벨 등록·일괄 라벨 흐름 — product-labels.spec.ts) */
  productLabelManageToken: string;
};

export const test = base.extend<EcommerceAuthFixtures>({
  settingsToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.settings.read', 'sirsoft-ecommerce.settings.update'));
  },
  dashboardToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.dashboard.view'));
  },
  noPermissionToken: async ({}, use) => {
    // 빈 권한 — 인증만 통과, 어떤 모듈 권한도 없음
    await use(issueToken());
  },
  userToken: async ({}, use) => {
    // 상점 이용자 — 관리자 권한 없이 인증만 통과한다 (장바구니/주문서는 회원이면 이용 가능).
    await use(issueToken());
  },
  customerToken: async ({}, use) => {
    // 마이페이지 이용자 — 자기 주문만 다루므로 관리자 권한이 필요 없다.
    await use(issueToken());
  },
  claimsReadToken: async ({}, use) => {
    // 권한 경계 자체를 검증하는 토큰이므로 `issueScopedToken` 이다 — `issueToken` 은 사이트
    // admin 역할을 함께 붙여 전 권한을 주므로(실측: `can_update_status: true`), 그 토큰으로
    // "권한이 없으면 잠긴다" 를 단언하면 게이트가 아니라 다른 사정(응답 도착 전 상태)으로
    // 잠긴 컨트롤을 보고 초록이 된다.
    await use(issueScopedToken('sirsoft-ecommerce.claims.read'));
  },
  claimsManageToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.claims.read', 'sirsoft-ecommerce.claims.update-status'));
  },
  claimsScopedManageToken: async ({}, use) => {
    // 기본 역할 `manager` 와 같은 권한 폭 — 클레임은 되고 설정은 안 되는 운영자다.
    await use(issueScopedToken('sirsoft-ecommerce.claims.read', 'sirsoft-ecommerce.claims.update-status'));
  },
  ordersReadToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.orders.read'));
  },
  memberToken: async ({}, use) => {
    // 회원 — 자기 주문/리뷰만 다루므로 관리자 권한이 필요 없다.
    await use(issueToken());
  },
  ordersUpdateToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.orders.update'));
  },
  mileageManageToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.mileage.read', 'sirsoft-ecommerce.mileage.manage'));
  },
  mileageReadOnlyToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.mileage.read'));
  },
  productManageToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.products.read', 'sirsoft-ecommerce.products.update'));
  },
  orderManageToken: async ({}, use) => {
    await use(issueToken('sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.orders.update'));
  },
  shippingPolicyToken: async ({}, use) => {
    await use(
      issueToken(
        'sirsoft-ecommerce.shipping-policies.read',
        'sirsoft-ecommerce.shipping-policies.create',
        'sirsoft-ecommerce.shipping-policies.update',
        'sirsoft-ecommerce.shipping-policies.delete',
      ),
    );
  },
  couponManageToken: async ({}, use) => {
    await use(
      issueToken(
        'sirsoft-ecommerce.promotion-coupon.read',
        'sirsoft-ecommerce.promotion-coupon.create',
        'sirsoft-ecommerce.promotion-coupon.update',
        'sirsoft-ecommerce.promotion-coupon.delete',
      ),
    );
  },
  shippingBoundaryToken: async ({}, use) => {
    // 구간 경계 검증은 정책·상품·카테고리를 한 세션에서 만들고 지우므로 권한을 함께 발급한다.
    await use(
      issueToken(
        'sirsoft-ecommerce.shipping-policies.read',
        'sirsoft-ecommerce.shipping-policies.create',
        'sirsoft-ecommerce.shipping-policies.update',
        'sirsoft-ecommerce.shipping-policies.delete',
        'sirsoft-ecommerce.products.read',
        'sirsoft-ecommerce.products.create',
        'sirsoft-ecommerce.products.update',
        'sirsoft-ecommerce.products.delete',
        'sirsoft-ecommerce.categories.read',
      ),
    );
  },
  productSeedToken: async ({}, use) => {
    await use(
      issueToken(
        'sirsoft-ecommerce.products.read',
        'sirsoft-ecommerce.products.create',
        'sirsoft-ecommerce.products.delete',
        'sirsoft-ecommerce.categories.read',
        'sirsoft-ecommerce.shipping-policies.read',
      ),
    );
  },
  productLabelManageToken: async ({}, use) => {
    await use(
      issueToken(
        'sirsoft-ecommerce.product-labels.read',
        'sirsoft-ecommerce.product-labels.create',
        'sirsoft-ecommerce.product-labels.update',
        'sirsoft-ecommerce.product-labels.delete',
        'sirsoft-ecommerce.products.read',
        'sirsoft-ecommerce.products.update',
      ),
    );
  },
  exhibitionManageToken: async ({}, use) => {
    await use(
      issueToken(
        'sirsoft-ecommerce.exhibitions.read',
        'sirsoft-ecommerce.exhibitions.create',
        'sirsoft-ecommerce.exhibitions.update',
        'sirsoft-ecommerce.exhibitions.delete',
        'sirsoft-ecommerce.products.read',
      ),
    );
  },
});

export { authenticatePage };
export { expect } from '@playwright/test';
