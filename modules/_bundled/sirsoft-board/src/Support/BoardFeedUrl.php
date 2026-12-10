<?php

namespace Modules\Sirsoft\Board\Support;

use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * 게시판 RSS 피드 주소
 *
 * 피드는 사람이 여는 **화면**이 아니라 리더가 긁는 모듈 web 라우트라, 화면 주소 헬퍼
 * ({@see BoardScreenUrl})가 아니라 라우트 이름으로 만든다 — 운영자가 화면 주소 필터로 게시판
 * 경로를 바꿔도 피드 주소는 라우트를 따라가야 한다.
 *
 * 문자열 조립은 쓰지 않는다 — 하위 폴더 설치에서 깨진다.
 *
 * 라우트 이름은 코어 모듈 라우트 등록기가 붙이는 접두사(`web.modules.{모듈}.`)를 그대로 쓴다.
 */
final class BoardFeedUrl
{
    /**
     * 전체 통합 피드 라우트 이름
     */
    public const ROUTE_ALL = 'web.modules.sirsoft-board.rss';

    /**
     * 게시판별 피드 라우트 이름
     */
    public const ROUTE_BOARD = 'web.modules.sirsoft-board.rss.board';

    /**
     * 전체 통합 피드 주소.
     *
     * @param  bool  $absolute  절대 URL 여부
     * @return string|null 주소 (라우트가 등록돼 있지 않으면 null)
     */
    public static function all(bool $absolute = true): ?string
    {
        return self::resolve(self::ROUTE_ALL, [], $absolute);
    }

    /**
     * 게시판별 피드 주소.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $absolute  절대 URL 여부
     * @return string|null 주소 (라우트가 등록돼 있지 않으면 null)
     */
    public static function board(string $slug, bool $absolute = true): ?string
    {
        return self::resolve(self::ROUTE_BOARD, ['slug' => $slug], $absolute);
    }

    /**
     * 라우트 이름으로 주소를 만듭니다.
     *
     * 라우트가 없으면 null 이다 — 모듈이 비활성이거나 라우트 캐시가 아직 옛것일 때 예외로 화면
     * 전체를 깨뜨리지 않는다(피드 안내는 부수 표시다).
     *
     * @param  string  $name  라우트 이름
     * @param  array<string, scalar>  $params  라우트 파라미터
     * @param  bool  $absolute  절대 URL 여부
     * @return string|null 주소
     */
    private static function resolve(string $name, array $params, bool $absolute): ?string
    {
        if (RouteFacade::has($name) === false) {
            return null;
        }

        return route($name, $params, $absolute);
    }
}
