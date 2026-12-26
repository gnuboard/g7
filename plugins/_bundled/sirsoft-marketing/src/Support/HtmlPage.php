<?php

namespace Plugins\Sirsoft\Marketing\Support;

use App\Extension\PluginManager;
use App\Support\AssetUrl;
use Illuminate\Http\Response;

/**
 * 템플릿 엔진을 거치지 않는 단독 HTML 화면 (광고 메일 수신 거부).
 *
 * 본문은 호출자가 `e()` 로 이스케이프한 조각만 넘긴다. 인라인 script·style 이 없어 엄격한 콘텐츠 보안 정책에서도 그대로 보인다.
 * 응답은 캐시하지 않고 검색에 싣지 않는다 — 주소에 회원별 서명이 들어 있다.
 *
 * @since 1.1.7
 */
final class HtmlPage
{
    /** 플러그인 식별자 */
    private const PLUGIN_IDENTIFIER = 'sirsoft-marketing';

    /** 스타일시트 (플러그인 루트 기준) */
    public const STYLESHEET_PATH = 'assets/pages/html-page.css';

    /**
     * HTML 응답을 만듭니다.
     *
     * @param  string  $title  제목 (이스케이프 전 문자열)
     * @param  string  $bodyHtml  본문 HTML (이스케이프된 조각)
     * @param  int  $status  HTTP 상태
     * @return Response 응답
     */
    public static function render(string $title, string $bodyHtml, int $status = 200): Response
    {
        $lang = e(str_replace('_', '-', app()->getLocale()));
        $title = e($title);
        $stylesheet = e(self::stylesheetUrl());

        $html = <<<HTML
<!doctype html>
<html lang="{$lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{$title}</title>
<link rel="stylesheet" href="{$stylesheet}">
</head>
<body><main><h1>{$title}</h1>{$bodyHtml}</main></body>
</html>
HTML;

        return response($html, $status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * 스타일시트 URL 을 만듭니다 (플러그인 자산 경로 + 플러그인 버전 캐시 무효화).
     *
     * @return string 같은 출처 자산 URL
     */
    public static function stylesheetUrl(): string
    {
        $version = null;

        try {
            $version = app(PluginManager::class)->getPlugin(self::PLUGIN_IDENTIFIER)?->getVersion();
        } catch (\Throwable) {
            // 버전을 못 읽어도 자산 URL 자체는 만든다 (캐시 무효화만 빠진다)
        }

        return AssetUrl::pluginAsset(self::PLUGIN_IDENTIFIER, self::STYLESHEET_PATH, $version);
    }
}
