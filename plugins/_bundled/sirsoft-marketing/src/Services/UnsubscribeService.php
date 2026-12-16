<?php

namespace Plugins\Sirsoft\Marketing\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\ScreenUrl;
use App\Support\SiteUrl;
use App\Support\TemplateCompat\ActiveTemplateRoutes;
use Plugins\Sirsoft\Marketing\Support\UnsubscribeSignature;

/**
 * 메일 수신거부 서비스.
 *
 * 광고 메일에 싣는 수신거부 주소 두 개를 만들고, 그 주소로 들어온 철회를 처리한다.
 *
 * - 헤더 주소(`List-Unsubscribe`): 이 플러그인의 공개 API. 메일 앱의 「구독 취소」 버튼이 POST 로 부른다(RFC 8058).
 * - 본문 링크: 사용자 화면 `/unsubscribe` 의 확인 화면. 활성 템플릿에 그 화면이 없으면(7.2.2 이전 기본 템플릿을 복사한 템플릿)
 *   이 플러그인의 단독 화면으로 보낸다 — 404 로 끝나는 수신거부 링크를 보내지 않기 위해서다. 링크를 여는 것만으로는 철회되지 않는다 — 메일 보안 스캐너가
 *   링크를 미리 열어도 상태가 바뀌지 않게 하려는 것이다.
 *
 * 철회하는 것은 이메일 수신 채널(`email_subscription`) 하나다. 마케팅 수신 동의(전체)와 다른 채널은 그대로 둔다.
 * 이력의 출처는 `unsubscribe_link` 다.
 *
 * @since 1.1.6
 */
class UnsubscribeService
{
    /** 수신거부 대상 채널 */
    public const CHANNEL = 'email_subscription';

    /** 이력 출처 값 */
    public const SOURCE = 'unsubscribe_link';

    /** 확인 화면 주소 키 (`core.screen_url.filter_path` 로 바꿀 수 있다) */
    public const SCREEN_KEY = 'marketing.unsubscribe';

    /** 확인 화면 G7 기본 경로 */
    public const SCREEN_PATH = '/unsubscribe?u={u}&c={c}&sig={sig}';

    /** 활성 템플릿에 확인 화면이 없을 때 쓰는 단독 화면 경로 */
    public const STANDALONE_PATH = '/plugins/sirsoft-marketing/unsubscribe';

    /** 원클릭 수신거부 API 경로 */
    public const API_PATH = '/api/plugins/sirsoft-marketing/unsubscribe';

    /**
     * @param  MarketingConsentService  $consents  마케팅 동의 서비스
     * @param  UserRepositoryInterface  $users  회원 저장소
     * @param  ActiveTemplateRoutes  $templateRoutes  활성 템플릿 화면 판정
     */
    public function __construct(
        private MarketingConsentService $consents,
        private UserRepositoryInterface $users,
        private ActiveTemplateRoutes $templateRoutes,
    ) {}

    /**
     * 수신거부 대상 채널을 지금 받고 있는지 반환합니다.
     *
     * @return bool 운영자 설정 `channels` 에서 켜져 있으면 true
     */
    public function isChannelActive(): bool
    {
        return in_array(self::CHANNEL, $this->consents->getActiveChannelKeys(), true);
    }

    /**
     * 회원에게 보낼 광고 메일의 수신거부 주소 두 개를 만듭니다.
     *
     * @param  User  $user  수신 회원
     * @return array{header: string, page: string}|null 채널이 꺼졌거나 uuid 가 없으면 null
     */
    public function urlsFor(User $user): ?array
    {
        $uuid = (string) ($user->uuid ?? '');

        if ($uuid === '' || ! $this->isChannelActive()) {
            return null;
        }

        $params = [
            'u' => $uuid,
            'c' => self::CHANNEL,
            'sig' => UnsubscribeSignature::sign($uuid, self::CHANNEL),
        ];

        return [
            'header' => $this->headerUrl($params),
            'page' => $this->usesStandalonePage($params)
                ? $this->standaloneUrl($params, SiteUrl::forOutboundLinks())
                : ScreenUrl::absoluteForLinks(self::SCREEN_KEY, self::SCREEN_PATH, $params),
        ];
    }

    /**
     * 확인 화면을 단독 화면으로 대신해야 하는지 봅니다.
     *
     * 주소 필터나 「사용자 화면 URL」 설정으로 다른 화면을 쓰는 사이트는 그 화면이 있는지 이 서버가 알 수 없으므로 손대지 않는다.
     *
     * @param  array{u: string, c: string, sig: string}  $params  쿼리 값
     * @return bool 기본 주소를 쓰는데 활성 사용자 템플릿에 그 화면이 없으면 true
     */
    private function usesStandalonePage(array $params): bool
    {
        $path = ScreenUrl::path(self::SCREEN_KEY, self::SCREEN_PATH, $params);
        $default = (string) strtok(self::SCREEN_PATH, '?');

        return strtok($path, '?') === $default
            && ScreenUrl::userBase() === SiteUrl::base()
            && ! $this->templateRoutes->has($default);
    }

    /**
     * 단독 화면 절대 주소를 만듭니다.
     *
     * @param  array{u: string, c: string, sig: string}  $params  쿼리 값
     * @param  string  $base  사이트 베이스 URL
     * @return string 절대 주소
     */
    private function standaloneUrl(array $params, string $base): string
    {
        return SiteUrl::join($base, self::STANDALONE_PATH).'?'.http_build_query($params);
    }

    /**
     * 원클릭 수신거부 API 의 절대 주소를 만듭니다 (메일 헤더용).
     *
     * @param  array{u: string, c: string, sig: string}  $params  쿼리 값
     * @return string 절대 주소 (사이트 주소가 비면 상대 경로)
     */
    public function headerUrl(array $params): string
    {
        return SiteUrl::join(SiteUrl::forOutboundLinks(), self::API_PATH).'?'.http_build_query($params);
    }

    /**
     * 헤더 주소를 GET 으로 연 방문자를 보낼 확인 화면 주소를 만듭니다.
     *
     * 이 서버가 받은 요청에서 브라우저를 보내는 주소라 메일 링크용 베이스가 아니라 화면 베이스를 쓴다.
     *
     * @param  array<string, mixed>  $query  받은 쿼리
     * @return string 확인 화면 주소
     */
    public function pageUrlForRedirect(array $query): string
    {
        $params = [];
        foreach (['u', 'c', 'sig'] as $key) {
            $value = $query[$key] ?? '';
            $params[$key] = is_string($value) ? $value : '';
        }

        return $this->usesStandalonePage($params)
            ? $this->standaloneUrl($params, SiteUrl::base())
            : ScreenUrl::absolute(self::SCREEN_KEY, self::SCREEN_PATH, $params);
    }

    /**
     * 수신거부를 처리합니다.
     *
     * 서명 불일치, 없는 uuid, 탈퇴 회원은 모두 같은 결과(null)다 — 응답 차이로 회원 존재를 캐내지 못하게 한다.
     *
     * @param  string  $uuid  회원 uuid
     * @param  string  $channel  채널 키
     * @param  string  $sig  서명
     * @return bool|null null = 유효하지 않은 링크, true = 이미 거부한 상태, false = 이번에 철회함
     */
    public function unsubscribe(string $uuid, string $channel, string $sig): ?bool
    {
        $user = $this->verifiedUser($uuid, $channel, $sig);

        if ($user === null) {
            return null;
        }

        $userId = (int) $user->getKey();

        if (! $this->consents->isConsented($userId, $channel)) {
            return true;
        }

        $this->consents->updateConsent($userId, $channel, false, self::SOURCE);

        return false;
    }

    /**
     * 링크가 가리키는 수신자의 지금 상태를 봅니다 (상태 변화 없음 — 단독 확인 화면용).
     *
     * @param  string  $uuid  회원 uuid
     * @param  string  $channel  채널 키
     * @param  string  $sig  서명
     * @return array{address: string, subscribed: bool}|null 앞부분을 가린 받는 주소와 수신 여부, 유효하지 않은 링크면 null
     */
    public function recipient(string $uuid, string $channel, string $sig): ?array
    {
        $user = $this->verifiedUser($uuid, $channel, $sig);

        return $user === null ? null : [
            'address' => self::maskAddress((string) $user->email),
            'subscribed' => $this->consents->isConsented((int) $user->getKey(), $channel),
        ];
    }

    /**
     * 이메일 주소의 앞부분을 가립니다 (`m•••@example.com`).
     *
     * 링크를 전달받은 다른 사람에게 주소가 그대로 보이지 않게 한다.
     *
     * @param  string  $address  이메일 주소
     * @return string 가린 주소
     */
    public static function maskAddress(string $address): string
    {
        $at = strrpos($address, '@');

        return $at === false || $at === 0 ? '•••' : mb_substr($address, 0, 1).'•••'.substr($address, $at);
    }

    /**
     * 서명을 확인하고 그 링크의 회원을 돌려줍니다.
     *
     * @param  string  $uuid  회원 uuid
     * @param  string  $channel  채널 키
     * @param  string  $sig  서명
     * @return User|null 서명 불일치·다른 채널·없는 회원·탈퇴 회원이면 null
     */
    private function verifiedUser(string $uuid, string $channel, string $sig): ?User
    {
        if ($channel !== self::CHANNEL || ! UnsubscribeSignature::verify($uuid, $channel, $sig)) {
            return null;
        }

        $user = $this->users->findByUuid($uuid);

        return $user === null || $user->withdrawn_at !== null || $user->status === UserStatus::Withdrawn->value ? null : $user;
    }
}
