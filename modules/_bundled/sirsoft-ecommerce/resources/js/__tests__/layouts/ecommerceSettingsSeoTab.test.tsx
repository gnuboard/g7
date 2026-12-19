/**
 * 이커머스 SEO 설정 탭 레이아웃 구조 검증 테스트
 *
 * @description
 * - _tab_seo.json 구조 검증 (Phase 1 변경사항 반영)
 * - 메인화면 SEO / UA 섹션 제거 확인 (코어로 이관됨)
 * - 메타 설정 카드 — 카테고리/검색/상품 아코디언 존재
 * - SEO Friendly 카드 — 페이지 제공 체크박스, 캐시 관리 섹션
 * - 폼 바인딩 (seo.* name 속성) 검증
 * - 다국어 키 검증
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/ecommerce-settings-seo-tab.yaml
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';

// 레이아웃 JSON 임포트
import tabSeo from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_seo.json';
import settingsKo from '../../../lang/partial/ko/admin/settings.json';
import settingsEn from '../../../lang/partial/en/admin/settings.json';

/**
 * 재귀적으로 컴포넌트 트리에서 id로 검색
 */
function findById(node: any, id: string): any | null {
  if (!node) return null;
  if (node.id === id) return node;
  if (Array.isArray(node.children)) {
    for (const child of node.children) {
      const found = findById(child, id);
      if (found) return found;
    }
  }
  return null;
}

/**
 * 재귀적으로 컴포넌트 트리에서 name(컴포넌트명)으로 모든 항목 검색
 */
function findAllByComponentName(node: any, name: string): any[] {
  const results: any[] = [];
  if (!node) return results;
  if (node.name === name) results.push(node);
  if (Array.isArray(node.children)) {
    for (const child of node.children) {
      results.push(...findAllByComponentName(child, name));
    }
  }
  return results;
}

/**
 * 재귀적으로 props.name 속성으로 Input/Textarea/Select 검색
 */
function findByPropName(node: any, propName: string): any | null {
  if (!node) return null;
  if (node.props?.name === propName) return node;
  if (Array.isArray(node.children)) {
    for (const child of node.children) {
      const found = findByPropName(child, propName);
      if (found) return found;
    }
  }
  return null;
}

/**
 * 재귀적으로 $t: 다국어 키 수집
 */
function collectI18nKeys(node: any): string[] {
  const keys: string[] = [];
  if (!node) return keys;

  if (typeof node.text === 'string' && node.text.includes('$t:')) {
    // "$t:key" 또는 "$t:key: suffix" 형태에서 키 추출
    const match = node.text.match(/\$t:([^\s:]+)/);
    if (match) keys.push(match[1]);
  }
  if (node.props) {
    for (const val of Object.values(node.props)) {
      if (typeof val === 'string' && val.includes('$t:')) {
        const match = (val as string).match(/\$t:([^\s:]+)/);
        if (match) keys.push(match[1]);
      }
    }
  }
  if (Array.isArray(node.children)) {
    for (const child of node.children) {
      keys.push(...collectI18nKeys(child));
    }
  }
  return keys;
}

describe('이커머스 SEO 설정 탭 (_tab_seo.json)', () => {
  // ==============================
  // 1. Partial 메타 검증
  // ==============================
  describe('Partial 메타 정보', () => {
    // @scenario case=seo_tab_01
    // @effects seo_tab_layout_contract_holds
    it('is_partial이 true이다', () => {
      expect(tabSeo.meta.is_partial).toBe(true);
    });

    // @scenario case=seo_tab_02
    // @effects seo_tab_layout_contract_holds
    it('루트 ID는 tab_content_seo이다', () => {
      expect(tabSeo.id).toBe('tab_content_seo');
    });

    // @scenario case=seo_tab_03
    // @effects seo_tab_layout_contract_holds
    it('탭 활성화 조건(if)이 seo 탭을 체크한다', () => {
      expect(tabSeo.if).toContain("'seo'");
      expect(tabSeo.if).toContain('activeEcommerceSettingsTab');
    });
  });

  // ==============================
  // 2. Phase 1 변경사항 — 제거된 섹션 확인
  // ==============================
  describe('Phase 1 변경사항 — 코어 이관 섹션 제거', () => {
    // @scenario case=seo_tab_04
    // @effects seo_tab_layout_contract_holds
    it('메인화면 SEO 설정 섹션(main_seo_card)이 없다', () => {
      const mainSeoCard = findById(tabSeo, 'main_seo_card');
      expect(mainSeoCard).toBeNull();
    });

    // @scenario case=seo_tab_05
    // @effects seo_tab_layout_contract_holds
    it('User-Agent 관리 섹션(ua_card 또는 bot_ua)이 없다', () => {
      const uaCard = findById(tabSeo, 'ua_card');
      const botUa = findById(tabSeo, 'bot_ua_card');
      expect(uaCard).toBeNull();
      expect(botUa).toBeNull();
    });

    // @scenario case=seo_tab_06
    // @effects seo_tab_layout_contract_holds
    it('seo_user_agents 바인딩이 없다 (코어로 이관됨)', () => {
      const uaInput = findByPropName(tabSeo, 'seo.seo_user_agents');
      expect(uaInput).toBeNull();
    });

    // @scenario case=seo_tab_07
    // @effects seo_tab_layout_contract_holds
    it('seo_meta_title 바인딩이 없다 (코어로 이관됨)', () => {
      const metaTitleInput = findByPropName(tabSeo, 'seo.seo_meta_title');
      expect(metaTitleInput).toBeNull();
    });

    // @scenario case=seo_tab_08
    // @effects seo_tab_layout_contract_holds
    it('seo_meta_description 바인딩이 없다 (코어로 이관됨)', () => {
      const metaDescInput = findByPropName(tabSeo, 'seo.seo_meta_description');
      expect(metaDescInput).toBeNull();
    });
  });

  // ==============================
  // 3. 메타 설정 섹션 헤더 + 페이지별 admin-card 구조
  // ==============================
  // 시맨틱 자산 치환 조합 요약(마커 아님, 평문): layout_file 은 이 탭의 _tab_seo.g7.html 이고, 효과는 그것을 재는 시험의 표식에 있다
  describe('메타 설정 섹션 (section-header + admin-card × 4)', () => {
    // @scenario case=seo_tab_09
    // @scenario layout_file=modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials/admin_ecommerce_settings/_tab_seo.g7.html
    // @effects seo_tab_layout_contract_holds, ecommerce_seo_tab_meta_settings_header_uses_section_header_asset
    it('meta_settings_header가 section-header 자산을 사용한다', () => {
      const header = findById(tabSeo, 'meta_settings_header');
      expect(header).not.toBeNull();
      expect(header.props.className).toBe('ecommerce-section-header');
    });

    // @scenario case=seo_tab_10
    // @effects seo_tab_layout_contract_holds
    it('섹션 헤더의 H3 제목이 다국어 키를 사용한다', () => {
      const header = findById(tabSeo, 'meta_settings_header');
      const h3 = findAllByComponentName(header, 'H3')[0];
      expect(h3).toBeDefined();
      expect(h3.text).toContain('$t:sirsoft-ecommerce.admin.settings.seo.meta_settings.title');
    });

    // @scenario case=seo_tab_11
    // @effects seo_tab_layout_contract_holds
    it('섹션 헤더의 P 설명이 다국어 키를 사용한다', () => {
      const header = findById(tabSeo, 'meta_settings_header');
      const p = findAllByComponentName(header, 'P')[0];
      expect(p).toBeDefined();
      expect(p.text).toContain('$t:sirsoft-ecommerce.admin.settings.seo.meta_settings.description');
    });

    // @scenario case=seo_tab_12
    // @scenario layout_file=modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials/admin_ecommerce_settings/_tab_seo.g7.html
    // @effects seo_tab_layout_contract_holds, ecommerce_seo_tab_replaces_card_accordion_with_admin_card_for_four_page_types
    it('페이지별 admin-card 4개가 존재한다 (category/search/product/shop_index)', () => {
      const cardIds = [
        'category_page_card',
        'search_page_card',
        'product_page_card',
        'shop_index_page_card',
      ];
      for (const id of cardIds) {
        const card = findById(tabSeo, id);
        expect(card, `${id} 카드가 없다`).not.toBeNull();
        expect(card.props.className).toBe('ecommerce-admin-card');
        expect(card.name).toBe('SectionLayout');
      }
    });

    describe('카테고리 페이지 카드', () => {
      // @scenario case=seo_tab_13
      // @effects seo_tab_layout_contract_holds
      it('meta_category_title Input이 존재한다', () => {
        const input = findByPropName(tabSeo, 'seo.meta_category_title');
        expect(input).not.toBeNull();
        expect(input.name).toBe('Input');
        expect(input.props.type).toBe('text');
      });

      // @scenario case=seo_tab_14
      // @effects seo_tab_layout_contract_holds
      it('meta_category_description Textarea가 존재한다', () => {
        const textarea = findByPropName(tabSeo, 'seo.meta_category_description');
        expect(textarea).not.toBeNull();
        expect(textarea.name).toBe('Textarea');
      });

      // @scenario case=seo_tab_15
      // @effects seo_tab_layout_contract_holds
      it('카테고리 title 에러 표시 조건이 올바르다', () => {
        const titleField = findById(tabSeo, 'field_category_title');
        expect(titleField).not.toBeNull();

        const errorSpans = findAllByComponentName(titleField, 'Span')
          .filter((s: any) => s.if && s.if.includes('errors'));
        expect(errorSpans.length).toBeGreaterThan(0);
        expect(errorSpans[0].if).toContain("_local.errors?.['seo.meta_category_title']");
      });

      // @scenario case=seo_tab_16
      // @effects seo_title_placeholder_without_shop_name
      it('카테고리 title placeholder에 변수 패턴이 있다', () => {
        const input = findByPropName(tabSeo, 'seo.meta_category_title');
        // 1.3.4 — 사이트 이름은 코어 「타이틀 접미사」가 붙이므로 기본 틀에 쇼핑몰명을 넣지 않는다
        expect(input.props.placeholder).not.toContain('{commerce_name}');
        expect(input.props.placeholder).toContain('{category_name}');
      });
    });

    describe('검색 페이지 카드', () => {
      // @scenario case=seo_tab_17
      // @effects seo_tab_layout_contract_holds
      it('meta_search_title Input이 존재한다', () => {
        const input = findByPropName(tabSeo, 'seo.meta_search_title');
        expect(input).not.toBeNull();
        expect(input.name).toBe('Input');
      });

      // @scenario case=seo_tab_18
      // @effects seo_tab_layout_contract_holds
      it('meta_search_description Textarea가 존재한다', () => {
        const textarea = findByPropName(tabSeo, 'seo.meta_search_description');
        expect(textarea).not.toBeNull();
        expect(textarea.name).toBe('Textarea');
      });

      // @scenario case=seo_tab_19
      // @effects seo_title_placeholder_without_shop_name
      it('검색 title placeholder에 변수 패턴이 있다', () => {
        const input = findByPropName(tabSeo, 'seo.meta_search_title');
        // 1.3.4 — 사이트 이름은 코어 「타이틀 접미사」가 붙이므로 기본 틀에 쇼핑몰명을 넣지 않는다
        expect(input.props.placeholder).not.toContain('{commerce_name}');
        expect(input.props.placeholder).toContain('{keyword_name}');
      });
    });

    describe('상품 페이지 카드', () => {
      // @scenario case=seo_tab_20
      // @effects seo_tab_layout_contract_holds
      it('meta_product_title Input이 존재한다', () => {
        const input = findByPropName(tabSeo, 'seo.meta_product_title');
        expect(input).not.toBeNull();
        expect(input.name).toBe('Input');
      });

      // @scenario case=seo_tab_21
      // @effects seo_tab_layout_contract_holds
      it('meta_product_description Textarea가 존재한다', () => {
        const textarea = findByPropName(tabSeo, 'seo.meta_product_description');
        expect(textarea).not.toBeNull();
        expect(textarea.name).toBe('Textarea');
      });

      // @scenario case=seo_tab_22
      // @effects seo_title_placeholder_without_shop_name
      it('상품 title placeholder에 변수 패턴이 있다', () => {
        const input = findByPropName(tabSeo, 'seo.meta_product_title');
        // 1.3.4 — 사이트 이름은 코어 「타이틀 접미사」가 붙이므로 기본 틀에 쇼핑몰명을 넣지 않는다
        expect(input.props.placeholder).not.toContain('{commerce_name}');
        expect(input.props.placeholder).toContain('{product_name}');
      });
    });
  });

  // ==============================
  // 4. SEO Friendly 카드 구조
  // ==============================
  describe('SEO Friendly 카드 (seo_friendly_card)', () => {
    // @scenario case=seo_tab_23
    // @effects seo_tab_layout_contract_holds
    it('seo_friendly_card가 존재한다', () => {
      const card = findById(tabSeo, 'seo_friendly_card');
      expect(card).not.toBeNull();
    });

    // @scenario case=seo_tab_24
    // @effects seo_tab_layout_contract_holds
    it('카드 제목이 다국어 키를 사용한다', () => {
      const title = findById(tabSeo, 'seo_friendly_title');
      expect(title).not.toBeNull();
      expect(title.text).toContain('$t:sirsoft-ecommerce.admin.settings.seo.seo_friendly.title');
    });

    describe('페이지 제공 체크박스', () => {
      // @scenario case=seo_tab_25
      // @effects seo_tab_layout_contract_holds
      it('seo_category 체크박스가 존재한다', () => {
        const checkbox = findByPropName(tabSeo, 'seo.seo_category');
        expect(checkbox).not.toBeNull();
        expect(checkbox.props.type).toBe('checkbox');
        expect(checkbox.props.className).toBe('ecommerce-checkbox');
      });

      // @scenario case=seo_tab_26
      // @effects seo_tab_layout_contract_holds
      it('seo_search_result 체크박스가 존재한다', () => {
        const checkbox = findByPropName(tabSeo, 'seo.seo_search_result');
        expect(checkbox).not.toBeNull();
        expect(checkbox.props.type).toBe('checkbox');
      });

      // @scenario case=seo_tab_27
      // @effects seo_tab_layout_contract_holds
      it('seo_product_detail 체크박스가 존재한다', () => {
        const checkbox = findByPropName(tabSeo, 'seo.seo_product_detail');
        expect(checkbox).not.toBeNull();
        expect(checkbox.props.type).toBe('checkbox');
      });

      // @scenario case=seo_tab_28
      // @effects seo_tab_layout_contract_holds
      it('모든 체크박스의 기본값이 true이다', () => {
        const category = findByPropName(tabSeo, 'seo.seo_category');
        const search = findByPropName(tabSeo, 'seo.seo_search_result');
        const product = findByPropName(tabSeo, 'seo.seo_product_detail');

        expect(category.props.checked).toBe(true);
        expect(search.props.checked).toBe(true);
        expect(product.props.checked).toBe(true);
      });

      // @scenario case=seo_tab_46
      // @effects seo_tab_layout_contract_holds
      it('기획전 상세 메타 카드(제목·설명·변수 안내)와 기획전 검색엔진 페이지 체크박스(기본 켬)가 있다', () => {
        const card = findById(tabSeo, 'exhibition_page_card');
        expect(card).not.toBeNull();
        expect(card.name).toBe('SectionLayout');
        const title = findByPropName(card, 'seo.meta_exhibition_title');
        expect(title.name).toBe('Input');
        expect(title.props.placeholder).toBe('{exhibition_title}');
        const desc = findByPropName(card, 'seo.meta_exhibition_description');
        expect(desc.name).toBe('Textarea');
        expect(JSON.stringify(card)).toContain('{exhibition_subtitle}');
        const errorSpans = findAllByComponentName(findById(tabSeo, 'field_exhibition_title'), 'Span').filter((s: any) => s.if && s.if.includes('errors'));
        expect(errorSpans[0].if).toContain("_local.errors?.['seo.meta_exhibition_title']");
        const toggle = findByPropName(tabSeo, 'seo.seo_exhibition');
        expect(toggle.props.type).toBe('checkbox');
        expect(toggle.props.checked).toBe(true);
      });

      // @scenario case=seo_tab_46
      // @effects seo_tab_layout_contract_holds
      it('라벨 상품 목록 메타 카드(제목·설명·변수 안내)와 검색엔진 페이지 체크박스(기본 켬)가 있다', () => {
        const card = findById(tabSeo, 'label_page_card');
        expect(card.name).toBe('SectionLayout');
        expect(findByPropName(card, 'seo.meta_label_title').props.placeholder).toBe('{label_name}');
        expect(findByPropName(card, 'seo.meta_label_description').name).toBe('Textarea');
        expect(JSON.stringify(card)).not.toContain('exhibition');
        const toggle = findByPropName(tabSeo, 'seo.seo_label');
        expect(toggle.props.type).toBe('checkbox');
        expect(toggle.props.checked).toBe(true);
      });
    });

    describe('캐시 관리 섹션', () => {
      // @scenario case=seo_tab_29
      // @effects seo_tab_layout_contract_holds
      it('cache_section이 존재한다', () => {
        const section = findById(tabSeo, 'cache_section');
        expect(section).not.toBeNull();
      });

      // @scenario case=seo_tab_30
      // @effects seo_tab_layout_contract_holds
      it('캐시 관련 다국어 키가 사용된다', () => {
        const section = findById(tabSeo, 'cache_section');
        const keys = collectI18nKeys(section);
        expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.seo_friendly.cache_management');
        expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.seo_friendly.cache_description');
      });

      // @scenario case=seo_tab_31
      // @effects seo_tab_layout_contract_holds
      it('캐시 삭제 버튼이 존재한다', () => {
        const section = findById(tabSeo, 'cache_section');
        const buttons = findAllByComponentName(section, 'Button');
        expect(buttons.length).toBeGreaterThan(0);

        const clearBtn = buttons.find((b: any) =>
          b.text?.includes('$t:sirsoft-ecommerce.admin.settings.seo.seo_friendly.clear_cache')
        );
        expect(clearBtn).toBeDefined();
        expect(clearBtn.props.type).toBe('button');
        expect(clearBtn.props.className).toContain('btn-danger');
      });

      // @scenario case=seo_tab_32
      // @effects seo_tab_layout_contract_holds
      it('캐시 정보 행(cache_info_row)이 존재한다', () => {
        const row = findById(tabSeo, 'cache_info_row');
        expect(row).not.toBeNull();
      });
    });
  });

  // ==============================
  // 5. 전체 구조 검증
  // ==============================
  describe('전체 구조', () => {
    // @scenario case=seo_tab_33
    // @effects seo_tab_layout_contract_holds
    it('루트 children이 section-header + admin-card × 6(기획전·라벨 상품 목록 포함) + seo_friendly_card 순서다', () => {
      const ids = tabSeo.children.map((c: any) => c.id);
      expect(ids).toEqual([
        'meta_settings_header',
        'category_page_card',
        'search_page_card',
        'product_page_card',
        'shop_index_page_card',
        'exhibition_page_card',
        'label_page_card',
        'seo_friendly_card',
      ]);
    });

    // @scenario case=seo_tab_34
    // @scenario layout_file=modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials/admin_ecommerce_settings/_tab_seo.g7.html
    // @effects seo_tab_layout_contract_holds, ecommerce_seo_tab_form_field_names_preserve_seo_meta_category_search_product_shop_index
    it('모든 Input/Textarea의 name이 seo. 접두사를 사용한다', () => {
      const inputs = findAllByComponentName(tabSeo, 'Input')
        .filter((i: any) => i.props?.name && i.props.type !== 'checkbox');
      const textareas = findAllByComponentName(tabSeo, 'Textarea');

      for (const input of inputs) {
        expect(input.props.name).toMatch(/^seo\./);
      }
      for (const textarea of textareas) {
        expect(textarea.props.name).toMatch(/^seo\./);
      }
    });

    // @scenario case=seo_tab_35
    // @effects seo_tab_layout_contract_holds
    it('체크박스의 name도 seo. 접두사를 사용한다 (6개: category/search/product/shop_index/exhibition/label)', () => {
      const checkboxes = findAllByComponentName(tabSeo, 'Input')
        .filter((i: any) => i.props?.type === 'checkbox');

      expect(checkboxes.length).toBe(6);
      for (const cb of checkboxes) {
        expect(cb.props.name).toMatch(/^seo\./);
      }
    });
  });

  // ==============================
  // 6. 다국어 키 검증
  // ==============================
  describe('다국어 키', () => {
    // @scenario case=seo_tab_36
    // @effects seo_tab_layout_contract_holds
    it('모든 다국어 키가 sirsoft-ecommerce 네임스페이스를 사용한다', () => {
      const keys = collectI18nKeys(tabSeo);
      expect(keys.length).toBeGreaterThan(0);

      for (const key of keys) {
        expect(key).toMatch(/^sirsoft-ecommerce\./);
      }
    });

    // @scenario case=seo_tab_37
    // @effects seo_tab_layout_contract_holds
    it('meta_settings 관련 키가 포함된다', () => {
      const keys = collectI18nKeys(tabSeo);
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.title');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.description');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.meta_title');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.meta_description');
    });

    // @scenario case=seo_tab_38
    // @effects seo_tab_layout_contract_holds
    it('seo_friendly 관련 키가 포함된다', () => {
      const keys = collectI18nKeys(tabSeo);
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.seo_friendly.title');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.seo_friendly.description');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.seo_friendly.provide_pages');
    });

    // @scenario case=seo_tab_39
    // @effects seo_tab_layout_contract_holds
    it('페이지 아코디언 타이틀 키가 포함된다', () => {
      const keys = collectI18nKeys(tabSeo);
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.category_page');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.search_page');
      expect(keys).toContain('sirsoft-ecommerce.admin.settings.seo.meta_settings.product_page');
    });
  });

  // ==============================
  // 7. 폼 필드 완전성
  // ==============================
  describe('폼 필드 완전성', () => {
    const pageCardIds = [
      'category_page_card',
      'search_page_card',
      'product_page_card',
      'shop_index_page_card',
      'exhibition_page_card',
      'label_page_card',
    ];

    // @scenario case=seo_tab_40
    // @effects seo_tab_layout_contract_holds
    it('페이지별 카드 6개에 걸쳐 Input 6 + Textarea 6이 존재한다', () => {
      const inputs = pageCardIds.flatMap((id) => {
        const card = findById(tabSeo, id);
        return findAllByComponentName(card, 'Input');
      });
      const textareas = pageCardIds.flatMap((id) => {
        const card = findById(tabSeo, id);
        return findAllByComponentName(card, 'Textarea');
      });

      expect(inputs).toHaveLength(6);
      expect(textareas).toHaveLength(6);
    });

    // @scenario case=seo_tab_41
    // @effects seo_tab_layout_contract_holds
    it('SEO Friendly 체크박스 6개가 존재한다(기획전·라벨 상품 목록 포함)', () => {
      const friendlyCard = findById(tabSeo, 'seo_friendly_card');
      const checkboxes = findAllByComponentName(friendlyCard, 'Input')
        .filter((i: any) => i.props?.type === 'checkbox');

      expect(checkboxes).toHaveLength(6);
    });

    // @scenario case=seo_tab_42
    // @effects seo_tab_layout_contract_holds
    it('에러 표시 Span이 12개 존재한다 (각 Input/Textarea 마다)', () => {
      const errorSpans = pageCardIds.flatMap((id) => {
        const card = findById(tabSeo, id);
        return findAllByComponentName(card, 'Span')
          .filter((s: any) => s.if && s.if.includes('_local.errors'));
      });

      expect(errorSpans).toHaveLength(12);
    });

    // @scenario case=seo_tab_43
    // @effects seo_tab_layout_contract_holds
    it('힌트(form-hint) P 태그가 카테고리/검색/상품/쇼핑몰메인 카드에 분포한다', () => {
      const hints = pageCardIds.flatMap((id) => {
        const card = findById(tabSeo, id);
        return findAllByComponentName(card, 'P')
          .filter((p: any) => p.props?.className === 'ecommerce-form-hint');
      });

      expect(hints.length).toBeGreaterThanOrEqual(4);
    });
  });

  describe('라벨 끝 콜론', () => {
    /**
     * 번역 키를 점 경로로 읽는다.
     *
     * @param dict 번역 사전
     * @param path 점 경로
     * @returns 번역 값 또는 undefined
     */
    const translate = (dict: any, path: string): unknown => path.split('.').reduce((node, key) => node?.[key], dict);

    // @scenario case=seo_tab_44
    // @effects seo_tab_label_colon_printed_once
    it('번역 값이 콜론으로 끝나는 라벨 뒤에 레이아웃이 콜론을 또 붙이지 않는다', () => {
      const used = [...JSON.stringify(tabSeo).matchAll(/\$t:sirsoft-ecommerce\.admin\.settings\.([\w.-]+?)\s*[:：](?=[\s"<{]|\\)/g)].map((m) => m[1]);
      const doubled = used.filter((key) => [settingsKo, settingsEn].some((dict) => /[:：]\s*$/.test(String(translate(dict, key) ?? ''))));

      expect(doubled).toEqual([]);
    });

    // @scenario case=seo_tab_45
    // @effects seo_tab_label_colon_printed_once
    it('「현재 캐시 용량」 라벨은 번역 값의 콜론 하나만 쓴다', () => {
      const text = JSON.stringify(findById(tabSeo, 'cache_info_row'));

      expect(text).toContain('$t:sirsoft-ecommerce.admin.settings.seo.seo_friendly.current_cache_size"');
      expect(String(translate(settingsKo, 'seo.seo_friendly.current_cache_size'))).toMatch(/[^:：][:：]$/);
      expect(String(translate(settingsEn, 'seo.seo_friendly.current_cache_size'))).toMatch(/[^:：][:：]$/);
    });
  });
});
