/**
 * @file shop-additional-option-custom-text.test.tsx
 * @description 추가옵션 직접입력(custom_text) + 목록 요약 레이아웃 구조 검증
 *
 * 검증 대상:
 * - _purchase_card.json: 선택된 선택지가 allow_custom_text 일 때 조건부 Input 노출 + payload custom_text + 필수 가드
 * - _cart_item.json: custom_text 표시 병기 + 모달 시드 additionalCustomTexts
 * - _modal_cart_option_change.json: 직접입력 재선택 Input + PATCH body custom_text
 * - mypage/orders/_list.json: additional_options_summary("외 N건") 노출
 *
 * @vitest-environment jsdom
 */

import { inlineNamedActions } from '../helpers/inlineNamedActions';
import { describe, it, expect } from 'vitest';
import * as fs from 'fs';
import * as path from 'path';

const layoutsDir = path.resolve(__dirname, '../../layouts');
const read = (rel: string) => fs.readFileSync(path.join(layoutsDir, rel), 'utf-8');

// 담기·바로구매·주문하기는 화면의 이름 붙은 액션이고 옵션 영역은 조각이다 — 엔진이 조립하듯 그 자리에 펼쳐서 본다
const purchaseCard = JSON.stringify(inlineNamedActions(JSON.parse(read('partials/shop/detail/_purchase_card.json'))), null, 4);
const cartItem = read('partials/shop/_cart_item.json');
const optionChangeModal = read('partials/shop/_modal_cart_option_change.json');
const mypageList = read('partials/mypage/orders/_list.json');

describe('상품 상세 — 직접입력 조건부 Input + payload', () => {
  /**
   * 직접입력 칸은 고른 선택지가 직접입력을 허용할 때만 보입니다.
   *
   * @scenario surface=product_detail
   * @effects custom_text_input_shown_only_for_allowing_choice
   */
  it('선택된 선택지의 allow_custom_text 일 때만 Input 을 노출하는 조건부 가드가 있다', () => {
    expect(purchaseCard).toContain('allow_custom_text');
    // 조건부 Input if: find(...).allow_custom_text === true
    expect(purchaseCard).toContain('?.allow_custom_text === true');
  });

  /**
   * 직접입력 칸의 값이 추가옵션 선택 핸들러로 전달됩니다.
   *
   * @scenario surface=product_detail
   * @effects custom_text_input_passes_value_to_handler
   */
  it('직접입력 Input 변경 시 setBlockAdditionalOption 에 customText 를 전달한다', () => {
    expect(purchaseCard).toContain('"customText": "{{$event.target.value}}"');
  });

  /**
   * 장바구니 담기·바로구매 요청에 직접입력 값이 실립니다.
   *
   * @scenario surface=product_detail
   * @effects cart_payload_carries_custom_text
   */
  it('담기/바로구매 payload 에 custom_text 가 포함된다', () => {
    expect(purchaseCard).toContain('custom_text: item.additionalOptionCustomTexts');
  });

  /**
   * 직접입력을 비웠을 때 막는 가드는 필수 그룹에만 걸립니다(비필수는 빈값 허용).
   *
   * @scenario surface=product_detail
   * @effects custom_text_required_only_for_required_group
   */
  it('직접입력 미입력 차단 가드는 필수 그룹(is_required)에만 적용된다', () => {
    expect(purchaseCard).toContain('shop.additional_option_custom_text_required');
    // 가드 조건에 g.is_required && ... allow_custom_text 결합 (비필수 그룹은 빈값 허용)
    expect(purchaseCard).toContain('g.is_required && v?.allow_custom_text === true');
  });

  /**
   * 상품 상세의 직접입력 칸은 라벨과 테두리·배경으로 입력란임이 드러납니다.
   *
   * @scenario surface=product_detail
   * @effects custom_text_input_is_visibly_an_input
   */
  it('직접입력 칸은 라벨 + 입력란 테두리/배경 스타일로 명확히 구분된다', () => {
    // 입력란임을 알리는 라벨
    expect(purchaseCard).toContain('shop.additional_option_custom_text_label');
    // Input 에 테두리/배경 스타일 (placeholder 만 떠서 설명처럼 보이는 결함 회피)
    expect(purchaseCard).toContain('border border-gray-300');
    expect(purchaseCard).toContain('placeholder-gray-500'); // placeholder 글자도 대비 4.5 — gray-400 은 2.6
  });
});

describe('장바구니 — custom_text 표시 + 모달 시드', () => {
  /**
   * 장바구니의 추가옵션 표시에 직접입력 값을 함께 보여 줍니다.
   *
   * @scenario surface=cart
   * @effects cart_shows_custom_text
   */
  it('장바구니 추가옵션 표시에 custom_text 를 병기한다', () => {
    expect(cartItem).toContain('addOpt.custom_text');
  });

  /**
   * 옵션변경 모달을 열 때 직접입력 값 맵을 넘겨 기존 값이 채워집니다.
   *
   * @scenario surface=cart
   * @effects option_change_modal_seeded_with_custom_texts
   */
  it('옵션변경 모달 시드에 additionalCustomTexts 맵을 전달한다', () => {
    expect(cartItem).toContain('additionalCustomTexts');
  });
});

describe('옵션변경 모달 — 직접입력 재선택 + PATCH', () => {
  /**
   * 옵션변경 모달에도 직접입력 허용 선택지에서만 입력란이 나옵니다.
   *
   * @scenario surface=option_change_modal
   * @effects modal_custom_text_input_conditional
   */
  it('모달에 직접입력 Input(allow_custom_text 조건)이 있다', () => {
    expect(optionChangeModal).toContain('allow_custom_text === true');
    expect(optionChangeModal).toContain('additional_option_custom_text_placeholder');
  });

  /**
   * 옵션변경 모달의 직접입력 칸도 라벨과 테두리·배경으로 구분됩니다.
   *
   * @scenario surface=option_change_modal
   * @effects modal_custom_text_input_is_visibly_an_input
   */
  it('모달 직접입력 칸도 라벨 + 테두리/배경 스타일로 명확히 구분된다', () => {
    expect(optionChangeModal).toContain('shop.additional_option_custom_text_label');
    expect(optionChangeModal).toContain('border border-gray-300');
  });

  /**
   * 옵션변경 저장 요청(PATCH)에 직접입력 값이 실립니다.
   *
   * @scenario surface=option_change_modal
   * @effects option_change_patch_carries_custom_text
   */
  it('PATCH body 에 custom_text 가 포함된다', () => {
    expect(optionChangeModal).toContain('custom_text: $parent._local.additionalCustomTexts');
  });
});

describe('마이페이지 주문리스트 — 추가옵션 요약', () => {
  /**
   * 마이페이지 주문 목록이 추가옵션 대표 라벨과 「외 N건」 을 다국어 키로 보여 줍니다.
   *
   * @scenario surface=mypage_order_list
   * @effects order_list_shows_additional_option_summary
   */
  it('additional_options_summary.label + "외 N건"(extra_count) 을 노출한다 (Q-E2)', () => {
    expect(mypageList).toContain('additional_options_summary?.label');
    expect(mypageList).toContain('additional_options_summary?.extra_count');
    // 「외 N건」 문구는 하드코딩이 아니라 다국어 키로 그린다(건수는 치환 파라미터).
    expect(mypageList).toContain('$t:mypage.orders.additional_options_more|count=');
  });
});

describe('구매자가 쓴 「추가 입력」은 쓴 글자 그대로', () => {
  /**
   * 바뀐 글자로 채워지면 [적용]을 눌렀을 때 그 글자가 저장된다.
   *
   * @scenario surface=option_change_modal
   * @effects modal_custom_text_prefill_is_raw
   */
  it('옵션변경 창의 직접입력 칸은 담아 둔 글자를 번역 면제로 채운다', () => {
    expect(optionChangeModal).toContain("{{raw:$parent._local.additionalCustomTexts?.[addGroup.id] ?? ''}}");
    expect(optionChangeModal).not.toContain("{{$parent._local.additionalCustomTexts?.[addGroup.id] ?? ''}}");
  });

  /**
   * @scenario surface=mypage_order_list
   * @effects order_list_summary_label_is_raw
   */
  it('주문 목록의 추가옵션 요약은 번역 면제로 묶는다', () => {
    expect(mypageList).toContain('{{raw:item.additional_options_summary?.label}}');
    expect(mypageList).not.toContain('{{item.additional_options_summary?.label}}');
  });

  /**
   * @scenario surface=claim_exchange_apply
   * @effects exchange_additional_labels_are_raw
   */
  it('교환 신청에서 새로 고른 추가옵션 줄은 번역 면제로 묶는다', () => {
    const items = read('partials/mypage/claims/_apply_items.json');
    expect(items).toContain("{{raw:(claimItem.new_additional_labels ?? []).join(', ')}}");
    expect(items).not.toContain("{{(claimItem.new_additional_labels ?? []).join(', ')}}");
  });

  /**
   * 친 글자가 바뀌어 보이면 이어서 치는 순간 바뀐 글자가 저장된다.
   *
   * @scenario surface=product_detail
   * @effects typed_text_inputs_are_raw
   */
  it.each([
    ['상품 상세(옵션 있음)', 'partials/shop/detail/_purchase_options.json', "item.additionalOptionCustomTexts?.[addGroup.id] ?? ''"],
    ['상품 상세(옵션 없음)', 'partials/shop/detail/_purchase_options.json', "_local.noOptionAdditionalCustomTexts?.[addGroup.id] ?? ''"],
    ['빠른 담기 창', 'partials/shop/_modal_quick_option.json', "item.additionalOptionCustomTexts?.[addGroup.id] ?? ''"],
    ['교환 신청의 상품 변경 창', 'partials/mypage/claims/_modal_change_product.json', "_local.changeProductAdditionalTexts?.[claimAddGroup.id] ?? ''"],
    ['주문서 배송 메모', 'partials/shop/_checkout_shipping.json', "_local.shippingMemoCustom ?? ''"],
    ['후기 작성 창', 'partials/mypage/orders/_modal_write_review.json', "_local.reviewContent ?? ''"],
    ['개인결제 입금자명', 'shop/personal_payment.json', "_local.ppDepositorName ?? ''"],
  ])('%s 의 직접 입력 칸은 친 글자를 번역 면제로 보여 준다', (_name, file, expr) => {
    const layout = read(file);
    expect(layout).toContain(`"value": "{{raw:${expr}}}"`);
    expect(layout).not.toContain(`"value": "{{${expr}}}"`);
  });
});
