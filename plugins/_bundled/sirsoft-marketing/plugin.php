<?php

namespace Plugins\Sirsoft\Marketing;

use App\Extension\AbstractPlugin;
use Plugins\Sirsoft\Marketing\Fields\MarketingConsentFields;
use Plugins\Sirsoft\Marketing\Listeners\ConsentQueryListener;
use Plugins\Sirsoft\Marketing\Listeners\MarketingConsentListener;
use Plugins\Sirsoft\Marketing\Listeners\UnsubscribeUrlListener;

class Plugin extends AbstractPlugin
{
    /**
     * 플러그인이 제공하는 훅 정보 반환
     *
     * @return array 훅 정의 배열
     */
    public function getHooks(): array
    {
        return [
            [
                'name' => 'sirsoft-marketing.user.consent_changed',
                'type' => 'action',
                'description' => [
                    'ko' => '사용자 마케팅 동의 변경 시 실행되는 액션 훅',
                    'en' => 'Action hook executed when user marketing consent changes',
                    'ja' => 'ユーザーのマーケティング同意が変更されたときに実行されるアクションフック',
                ],
                'parameters' => [
                    'consent' => 'Model - 마케팅 동의 모델 (MarketingConsent)',
                    'context' => "array - 변경 컨텍스트 ['source' => string, 'data' => array]",
                ],
            ],
            [
                'name' => 'sirsoft-marketing.user.subscribed',
                'type' => 'action',
                'description' => [
                    'ko' => '사용자 마케팅 동의 필드가 동의(granted)로 변경될 때 실행되는 액션 훅',
                    'en' => 'Action hook executed when a marketing consent field is granted',
                    'ja' => 'ユーザーのマーケティング同意項目が同意(granted)に変わったときに実行されるアクションフック',
                ],
                'parameters' => [
                    'consent' => 'Model - 마케팅 동의 모델 (MarketingConsent)',
                    'field' => 'string - 변경된 동의 필드 (email_subscription, marketing_consent 등)',
                ],
            ],
            [
                'name' => 'sirsoft-marketing.user.unsubscribed',
                'type' => 'action',
                'description' => [
                    'ko' => '사용자 마케팅 동의 필드가 철회(revoked)로 변경될 때 실행되는 액션 훅',
                    'en' => 'Action hook executed when a marketing consent field is revoked',
                    'ja' => 'ユーザーのマーケティング同意項目が撤回(revoked)に変わったときに実行されるアクションフック',
                ],
                'parameters' => [
                    'consent' => 'Model - 마케팅 동의 모델 (MarketingConsent)',
                    'field' => 'string - 변경된 동의 필드 (email_subscription, marketing_consent 등)',
                ],
            ],
            [
                'name' => 'sirsoft-marketing.filter_consent_data',
                'type' => 'filter',
                'description' => [
                    'ko' => '동의 항목을 일괄 저장하기 전에 동의 데이터를 가공하는 필터 훅',
                    'en' => 'Filter hook to modify marketing consent data before saving consents in bulk',
                    'ja' => '同意項目を一括保存する前に同意データを加工するフィルターフック',
                ],
                'parameters' => [
                    'data' => 'array - 동의 데이터 [동의 키 => bool]',
                    'user_id' => 'int - 회원 ID',
                    'source' => 'string - 변경 경로 (register, admin, profile 등)',
                ],
                'return' => 'array - 필터링된 동의 데이터',
            ],
            [
                'name' => 'sirsoft-marketing.consent.is_consented',
                'type' => 'filter',
                'description' => [
                    'ko' => '회원이 동의 항목에 동의했는지 묻는 필터 훅 — 다른 확장이 이 플러그인을 직접 참조하지 않고 동의 여부를 확인할 때 쓴다',
                    'en' => 'Filter hook that answers whether a member consented to a consent item — lets other extensions check consent without referencing this plugin',
                    'ja' => '会員が同意項目に同意したかを問い合わせるフィルターフック — 他の拡張がこのプラグインを直接参照せずに同意状況を確認するときに使う',
                ],
                'parameters' => [
                    'default' => 'bool|null - 기본 답 (플러그인이 없으면 이 값이 그대로 돌아온다, 보통 null)',
                    'user_id' => 'int - 회원 ID',
                    'consent_key' => 'string - 동의 키 (marketing_consent, email_subscription 등)',
                ],
                'return' => 'bool|null - 동의 여부',
            ],
        ];
    }

    /**
     * 플러그인 설정 값 반환
     *
     * @return array 설정 값 배열
     */
    public function getConfigValues(): array
    {
        return [
            // 마케팅 전체 동의 사용 여부 및 약관 slug
            'marketing_consent_enabled' => true,
            'marketing_consent_terms_slug' => 'marketing-terms',
            // 법적 동의 항목 사용 여부 및 약관 slug
            'third_party_consent_enabled' => true,
            'third_party_consent_terms_slug' => '',
            'info_disclosure_enabled' => true,
            'info_disclosure_terms_slug' => '',
            // 채널 목록 (JSON 배열 문자열)
            'channels' => json_encode([
                [
                    'key' => 'email_subscription',
                    'label' => ['ko' => '광고성 이메일 수신', 'en' => 'Email Marketing'],
                    'page_slug' => '',
                    'enabled' => true,
                    'is_system' => true,
                ],
            ]),
        ];
    }

    /**
     * 플러그인 설정 스키마 반환
     *
     * @return array 설정 스키마
     */
    public function getSettingsSchema(): array
    {
        return [
            'marketing_consent_enabled' => [
                'type' => 'boolean',
                'default' => true,
                'label' => ['ko' => '마케팅 동의 사용', 'en' => 'Enable Marketing Consent'],
                'hint' => ['ko' => '비활성화 시 모든 화면에서 마케팅 동의 항목이 숨겨집니다.', 'en' => 'When disabled, the marketing consent item is hidden from all screens.'],
                'required' => false,
            ],
            'marketing_consent_terms_slug' => [
                'type' => 'string',
                'default' => 'marketing-terms',
                'label' => ['ko' => '마케팅 동의 약관 페이지 Slug', 'en' => 'Marketing Consent Terms Page Slug'],
                'hint' => ['ko' => '페이지 모듈에서 관리하는 약관 페이지의 SLUG를 입력하세요. 비워두면 약관 보기 버튼이 숨겨집니다.', 'en' => 'Enter the SLUG of the terms page managed by the Page module. Leave empty to hide the view terms button.'],
                'required' => false,
            ],
            'channels' => [
                'type' => 'json',
                'default' => '[]',
                'label' => ['ko' => '채널 목록', 'en' => 'Channel List'],
                'hint' => ['ko' => '마케팅 동의 채널 목록 (JSON). 관리자 UI에서 편집합니다.', 'en' => 'Marketing consent channel list (JSON). Edit via admin UI.'],
                'required' => false,
            ],
            'third_party_consent_enabled' => [
                'type' => 'boolean',
                'default' => true,
                'label' => ['ko' => '제3자 제공 동의 사용', 'en' => 'Enable Third Party Consent'],
                'required' => false,
            ],
            'third_party_consent_terms_slug' => [
                'type' => 'string',
                'default' => '',
                'label' => ['ko' => '제3자 제공 동의 약관 페이지 Slug', 'en' => 'Third Party Consent Terms Page Slug'],
                'required' => false,
            ],
            'info_disclosure_enabled' => [
                'type' => 'boolean',
                'default' => true,
                'label' => ['ko' => '정보 공개 동의 사용', 'en' => 'Enable Info Disclosure Consent'],
                'required' => false,
            ],
            'info_disclosure_terms_slug' => [
                'type' => 'string',
                'default' => '',
                'label' => ['ko' => '정보 공개 동의 약관 페이지 Slug', 'en' => 'Info Disclosure Terms Page Slug'],
                'required' => false,
            ],
        ];
    }

    /**
     * 플러그인 메타데이터 반환
     *
     * @return array 메타데이터 배열
     */
    public function getMetadata(): array
    {
        return [
            'author' => 'Sirsoft',
            'license' => 'MIT',
            'homepage' => 'https://sir.kr',
            'keywords' => ['marketing', 'consent', 'subscription', 'gdpr'],
        ];
    }

    /**
     * 플러그인이 동적으로 생성한 테이블 목록 반환
     *
     * 언인스톨 시 Manager가 자동으로 삭제합니다.
     * FK 순서에 맞게 histories 먼저, consents 나중에 반환합니다.
     *
     * @return array 테이블명 배열
     */
    public function getDynamicTables(): array
    {
        return [
            'user_marketing_consent_histories',
            'user_marketing_consents',
        ];
    }

    /**
     * 코어 회원 항목 집합(`core.user`)에 선언하는 동의 항목을 반환합니다.
     *
     * 전체 동의, 수신 채널(설정 `channels` 의 항목마다 하나), 법적 동의 둘을 예/아니오 항목으로 선언한다.
     * 값은 이 플러그인의 동의 테이블에 두고 저장소 어댑터(`Fields\MarketingConsentFieldHandler`)로 잇는다.
     * 채널은 설정이라 호출 시점의 목록으로 만들며, 설정을 저장하면 리스너가 다시 동기화한다.
     *
     * 선언을 만드는 클래스를 아직 쓸 수 없는 시점(클래스 경로나 저장소 바인딩 등록 전)에는 빈 배열을 돌려준다 —
     * 빈 선언은 기존 행을 지우지 않고, 그동안은 리스너가 요청 시점에 항목을 채운다.
     *
     * @return array<int, array<string, mixed>> 항목 선언 목록
     */
    public function getFields(): array
    {
        if (! class_exists(MarketingConsentFields::class)) {
            return [];
        }

        try {
            return app(MarketingConsentFields::class)->declarations();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * 훅 리스너 목록 반환
     *
     * @return array 훅 리스너 클래스 배열
     */
    public function getHookListeners(): array
    {
        return [
            MarketingConsentListener::class,
            ConsentQueryListener::class,
            // 코어 필터 `core.mail.filter_unsubscribe_url` — 광고 메일의 수신거부 주소(헤더, 본문 링크) 발급 (1.1.6)
            UnsubscribeUrlListener::class,
        ];
    }
}
