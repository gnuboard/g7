<?php

namespace Plugins\Sirsoft\Marketing\Support;

use App\Helpers\TimezoneHelper;
use App\Support\ScreenUrl;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * 광고 메일 수신 거부 단독 화면의 네 상태(확인·완료·이미 처리됨·잘못된 링크)를 그립니다.
 *
 * 사이트 템플릿에 `/unsubscribe` 화면이 없을 때만 쓴다 — 수신 거부 수단이 없는 광고 메일을 보내지 않기 위한 대체다.
 *
 * @since 1.1.7
 */
final class UnsubscribePage
{
    /**
     * 확인 화면 — 이 화면을 여는 것만으로는 아무것도 바뀌지 않는다.
     *
     * @param  string  $address  앞부분을 가린 받는 주소
     * @param  array{u: string, c: string, sig: string}  $params  폼에 실을 값
     * @param  string  $action  폼을 보낼 주소
     * @return Response 응답
     */
    public static function confirm(string $address, array $params, string $action): Response
    {
        $hidden = '<input type="hidden" name="_token" value="'.e(csrf_token()).'">';
        foreach ($params as $name => $value) {
            $hidden .= '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';
        }

        return self::page(
            '<p>'.e(self::text('confirm_body')).'</p>'
            .'<dl><dt>'.e(self::text('address')).'</dt><dd>'.e($address).'</dd>'
            .'<dt>'.e(self::text('target')).'</dt><dd>'.e(self::text('target_email')).'</dd></dl>'
            .'<form class="actions" method="post" action="'.e($action).'">'.$hidden
            .'<button type="submit" class="primary">'.e(self::text('submit')).'</button>'.self::homeLink().'</form>'
            .'<p class="note">'.e(self::text('resubscribe')).'</p>'
        );
    }

    /**
     * 방금 철회한 결과 화면.
     *
     * @return Response 응답
     */
    public static function done(): Response
    {
        $at = TimezoneHelper::toUserCarbon(Carbon::now())?->format('Y-m-d H:i') ?? '';

        return self::result('ok', 'done_title', self::text('done_body', ['time' => $at]));
    }

    /**
     * 이미 거부한 주소의 화면.
     *
     * @return Response 응답
     */
    public static function already(): Response
    {
        return self::result('ok', 'already_title', self::text('already_body'));
    }

    /**
     * 유효하지 않은 링크 화면 — 서명 불일치·없는 회원·탈퇴 회원·형식 오류가 모두 같은 화면이다.
     *
     * @return Response 403 응답
     */
    public static function invalid(): Response
    {
        return self::result('bad', 'invalid_title', self::text('invalid_body'), 403);
    }

    /**
     * 결과 화면을 그립니다.
     *
     * @param  string  $tone  모양 (`ok`|`bad`)
     * @param  string  $titleKey  결과 제목 문구 키
     * @param  string  $body  설명
     * @param  int  $status  HTTP 상태
     * @return Response 응답
     */
    private static function result(string $tone, string $titleKey, string $body, int $status = 200): Response
    {
        return self::page(
            '<p class="'.$tone.'" role="'.($tone === 'bad' ? 'alert' : 'status').'">'.e(self::text($titleKey)).'</p>'
            .'<p>'.e($body).'</p><div class="actions">'.self::homeLink().'</div>',
            $status,
        );
    }

    /**
     * 화면 하나를 만듭니다.
     *
     * @param  string  $bodyHtml  본문 HTML
     * @param  int  $status  HTTP 상태
     * @return Response 응답
     */
    private static function page(string $bodyHtml, int $status = 200): Response
    {
        return HtmlPage::render(self::text('title'), $bodyHtml, $status);
    }

    /**
     * 사이트로 돌아가는 링크를 만듭니다.
     *
     * @return string HTML
     */
    private static function homeLink(): string
    {
        return '<a class="button" href="'.e(ScreenUrl::toAbsolute('/')).'">'.e(self::text('to_site')).'</a>';
    }

    /**
     * 단독 화면 문구를 돌려줍니다.
     *
     * @param  string  $key  `unsubscribe_page` 아래 키
     * @param  array<string, string>  $replace  자리 값
     * @return string 문구
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('sirsoft-marketing::messages.unsubscribe_page.'.$key, $replace);
    }
}
