<?php

namespace App\Http\View\Composers\Traits;

use App\Extension\HookManager;
use App\Support\RequestPath;
use App\Support\ShellHeadTags;
use Illuminate\Support\Facades\Log;

/**
 * 셸 `<head>` 확장 태그 수집 Trait
 *
 * TemplateComposer(관리자)와 UserTemplateComposer(사람)가 필터 훅 `core.shell.filter_head_tags` 를 발화하고
 * 결과를 `ShellHeadTags` 허용 규칙으로 걸러 뷰에 넘긴다(공개 #173). 발화를 블레이드가 아니라 app/ 코드에 두는 것은
 * 훅 카탈로그 스캐너가 발화 지점을 잡게 하기 위해서다.
 *
 * 점검·DB 오류·오류 화면·이메일·개발 대시보드 블레이드에는 이 슬롯이 없다 — 앱이 정상 부팅되지 않은 상태에서 그려지는
 * 화면이라 확장 코드를 돌리지 않는다.
 */
trait CollectsShellHeadTags
{
    /**
     * 확장 필터를 거친 셸 head 태그를 모읍니다.
     *
     * 필터 값: 구조화 태그 목록 `[{tag: 'meta'|'link', attrs: {...}}]`(처음엔 빈 배열).
     * 필터 문맥: `shell`(user|admin), `path`(정규화한 요청 경로), `locale`, `templateIdentifier`.
     * 필터가 예외를 던지거나 배열이 아닌 값을 돌려주면 빈 목록이다(셸은 확장 오류로 깨지지 않는다).
     *
     * @param  string  $shell  셸 종류 (user|admin)
     * @param  string|null  $templateIdentifier  활성 템플릿 식별자
     * @return array<int, array{tag: string, attrs: array<string, string>}> 정규화된 태그 목록
     */
    protected function collectShellHeadTags(string $shell, ?string $templateIdentifier): array
    {
        $request = request();
        $path = RequestPath::normalize($request !== null ? $request->getPathInfo() : '/');

        try {
            $tags = HookManager::applyFilters('core.shell.filter_head_tags', [], [
                'shell' => $shell,
                'path' => $path,
                'locale' => app()->getLocale(),
                'templateIdentifier' => $templateIdentifier,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Shell head tags filter failed.', ['shell' => $shell, 'error' => $e->getMessage()]);

            return [];
        }

        return is_array($tags) ? ShellHeadTags::normalize($tags) : [];
    }
}
