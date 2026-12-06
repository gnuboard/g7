<?php

namespace Modules\Sirsoft\Board\Tests\Unit\Support;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Modules\Sirsoft\Board\Support\PostThumbnailUrl;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 썸네일 노출 판정·조립 공유 지점 테스트
 *
 * 같은 규칙을 글 상세·목록 직렬화(PostResource)와 횡단 최근글 목록(BoardService)이 함께 쓴다 —
 * 규칙을 두 곳에 복제하면 비밀글 썸네일의 첨부 해시 유출이 한쪽에서 재발한다.
 */
class PostThumbnailUrlTest extends ModuleTestCase
{
    /**
     * 보호 글은 열람 권한이 없으면 본문 이미지 폴백까지 포함해 null 이다.
     *
     * 에디터 이미지는 공개 해시 서빙이라 서빙측 차단이 없어 이 판정이 유일한 차단선이다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects thumbnail_hidden_for_protected_post_without_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function protected_post_without_permission_gets_null_even_with_content_image(): void
    {
        $this->assertNull(PostThumbnailUrl::resolve(
            'free',
            protected: true,
            viewerMayView: false,
            attachmentHash: 'abc123',
            contentThumbnailUrl: '/media/inline/xyz.png'
        ));
    }

    /**
     * 보호 글을 열람 권한자에게 보일 때는 한시 서명 URL 로 낸다.
     *
     * 브라우저 `<img src>` 는 Authorization 헤더를 실을 수 없다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects thumbnail_signed_for_protected_post_with_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function protected_post_with_permission_gets_a_signed_url(): void
    {
        $url = PostThumbnailUrl::resolve(
            'free',
            protected: true,
            viewerMayView: true,
            attachmentHash: 'abc123',
            contentThumbnailUrl: null
        );

        $this->assertNotNull($url);
        $this->assertStringContainsString('signature=', (string) $url);
        $this->assertStringContainsString('abc123', (string) $url);
    }

    /**
     * 첨부 이미지가 본문 첫 이미지 캐시보다 앞선다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects thumbnail_prefers_attachment_over_content_image
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function attachment_takes_precedence_over_the_content_image(): void
    {
        $url = PostThumbnailUrl::resolve(
            'free',
            protected: false,
            viewerMayView: true,
            attachmentHash: 'abc123',
            contentThumbnailUrl: '/media/inline/xyz.png'
        );

        $this->assertStringContainsString('/attachment/abc123/preview', (string) $url);
        $this->assertStringNotContainsString('signature=', (string) $url, '공개 글은 서명 없는 주소여야 한다.');
    }

    /**
     * 첨부 이미지가 없을 때만 본문 첫 이미지 캐시로 폴백한다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects thumbnail_falls_back_to_content_image
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function falls_back_to_the_content_image(): void
    {
        $this->assertSame('/media/inline/xyz.png', PostThumbnailUrl::resolve(
            'free',
            protected: false,
            viewerMayView: true,
            attachmentHash: null,
            contentThumbnailUrl: '/media/inline/xyz.png'
        ));
    }

    /**
     * 이미지가 하나도 없으면 null 이다. 빈 문자열도 없는 것으로 본다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects thumbnail_null_without_any_image
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function returns_null_without_any_image(): void
    {
        $this->assertNull(PostThumbnailUrl::resolve('free', false, true, null, null));
        $this->assertNull(PostThumbnailUrl::resolve('free', false, true, '', ''));
    }

    /**
     * 게시판 슬러그를 알 수 없으면 첨부 URL 을 만들지 않고 본문 폴백만 쓴다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects thumbnail_null_without_slug
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function without_slug_only_the_content_image_is_used(): void
    {
        $this->assertNull(PostThumbnailUrl::resolve(null, false, true, 'abc123', null));
        $this->assertSame('/media/inline/xyz.png', PostThumbnailUrl::resolve(null, false, true, 'abc123', '/media/inline/xyz.png'));
    }

    /**
     * 글 직렬화(PostResource)가 이 공유 지점을 거쳐 같은 판정을 쓰는지 확인합니다.
     *
     * 계획 8절이 요구한 「공유 지점이 PostResource 와 같은 판정」의 축이다. 두 곳이 같은 결과를
     * 내는지만 재면 PostResource 가 자기 판정으로 되돌아가도 그 시험은 한동안 초록으로 남는다 —
     * 그래서 「거쳐 가는가」를 직접 잠근다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects thumbnail_judgement_is_not_duplicated
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function post_resource_routes_its_thumbnail_through_this_shared_point(): void
    {
        $resource = file_get_contents(dirname(__DIR__, 3).'/src/Http/Resources/PostResource.php');

        $this->assertNotFalse($resource, 'PostResource 를 읽을 수 없다 — 경로가 바뀌었는지 본다');
        $this->assertStringContainsString(
            'PostThumbnailUrl::resolve(',
            (string) $resource,
            'PostResource 가 썸네일 판정을 공유 지점에 맡기지 않는다 — 판정이 복제되면 비밀글 썸네일 해시 유출이 재발한다',
        );
    }

    /**
     * 글 썸네일 URL 조립이 공유 지점 한 곳에서만 일어나는지 확인합니다.
     *
     * 모집단을 저장소에서 파생한다 — 손으로 적은 목록은 새 복제가 늘어도 통과한다.
     * 허용은 셋뿐이다: 조립 규칙을 가진 Attachment 모델 자신, 첨부 자체를 직렬화하는
     * AttachmentResource, 그리고 글 썸네일 판정을 맡은 이 공유 지점.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects thumbnail_judgement_is_not_duplicated
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function only_the_shared_point_assembles_a_post_thumbnail_url(): void
    {
        $src = dirname(__DIR__, 3).'/src';
        $files = new \RegexIterator(
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src)),
            '/\.php$/'
        );

        $callers = [];

        foreach ($files as $file) {
            $body = (string) file_get_contents($file->getPathname());

            if (preg_match('/previewUrlFor(Slug)?\s*\(/', $body) === 1) {
                $callers[] = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
            }
        }

        sort($callers);

        $this->assertNotEmpty($callers, '첨부 미리보기 URL 조립 지점을 하나도 찾지 못했다 — 파생이 깨졌는지 본다');
        $this->assertSame(
            [
                'Http/Resources/AttachmentResource.php',
                'Models/Attachment.php',
                'Support/PostThumbnailUrl.php',
            ],
            $callers,
            '글 썸네일 URL 조립이 공유 지점 밖으로 늘었다 — 늘어난 자리가 비밀·블라인드 게이트를 함께 가졌는지 확인하고, 그렇지 않으면 공유 지점을 쓰게 한다',
        );
    }

    /**
     * 미리보기 URL 을 도우미 없이 직접 조립하는 자리가 늘지 않는지 확인합니다.
     *
     * 위 두 시험은 `previewUrlFor*` 호출과 공유 지점 경유 문자열을 잽니다. 그래서
     * 호출을 쓰지 않고 주소를 손으로 이어 붙이거나 서명 라우트를 직접 부르는 되돌림에는
     * 눈이 멉니다 — 그쪽이 바로 비밀글 썸네일 해시가 새던 형태입니다.
     * 조립 형태 셋(주소 조각 리터럴 · 서명 라우트 호출 · 라우트 이름)의 모집단을
     * 저장소에서 파생해, 조립 규칙을 가진 첨부 모델 한 곳 밖으로 늘면 red 가 됩니다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects thumbnail_judgement_is_not_duplicated
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function the_preview_url_is_assembled_in_one_place_only(): void
    {
        $src = dirname(__DIR__, 3).'/src';
        $forms = [
            "/'\\/attachment\\/'/" => '주소 조각을 직접 이어 붙인다',
            '/temporarySignedRoute\s*\(/' => '서명 라우트를 직접 부른다',
            '/boards\.attachment\.preview/' => '미리보기 라우트 이름을 직접 쓴다',
        ];

        foreach ($forms as $pattern => $what) {
            $builders = [];
            $files = new \RegexIterator(
                new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src)),
                '/\.php$/'
            );

            foreach ($files as $file) {
                $body = (string) file_get_contents($file->getPathname());

                if (preg_match($pattern, $body) === 1) {
                    $builders[] = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
                }
            }

            sort($builders);

            $this->assertNotEmpty(
                $builders,
                "미리보기 URL 조립 지점을 하나도 찾지 못했다({$what}) — 파생이 깨졌는지 본다",
            );
            $this->assertSame(
                ['Models/Attachment.php'],
                $builders,
                "미리보기 URL 을 조립하는 자리가 첨부 모델 밖으로 늘었다({$what}) — 그 자리가 비밀·블라인드 게이트를 함께 갖지 않으면 보호 글 첨부 해시가 샌다",
            );
        }
    }

    /**
     * 「가려야 할 글인가」 판정이 생산 지점마다 같은 식인지 확인합니다.
     *
     * 게이트 자체(`protected && ! viewerMayView` → null)와 서명 결정은 공유 지점 한 곳이지만,
     * 그 입력인 `protected` 를 **만드는** 자리는 둘입니다 — 횡단 최근글의 재료를 싣는 저장소와
     * 글 직렬화입니다. 지금 두 식이 같아서 어느 화면에서도 보호 글 썸네일이 새지 않습니다.
     * 가려야 할 글 상태가 하나 늘었을 때 한 자리만 고치면 그 상태의 썸네일이 권한 없는
     * 방문자에게 보이므로, 두 식이 어긋나면 red 가 되게 잠급니다(16차 검증, 제품 결정).
     *
     * 모집단은 저장소에서 파생합니다 — 생산 지점이 셋째로 늘어도 함께 대조됩니다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects thumbnail_judgement_is_not_duplicated
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_protected_judgement_uses_the_same_expression(): void
    {
        $src = dirname(__DIR__, 3).'/src';
        $files = new \RegexIterator(
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src)),
            '/\.php$/'
        );

        $judgements = [];

        foreach ($files as $file) {
            $body = (string) file_get_contents($file->getPathname());
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));

            // `protected:` 는 이름 붙인 인자로 바로 넘기는 세 번째 형태다 — 그 형태를 세지 않으면
            // 생산 지점이 인자 안 인라인으로 하나 늘어도 `count` 가 그대로여서 비교 밖에 남는다
            //.
            $found = preg_match_all(
                '/(?:\$protected\s*=(?!=)|\'protected\'\s*=>|protected:)\s*(.+?)[;,]\s*$/m',
                $body,
                $matches
            );

            if (! $found) {
                continue;
            }

            foreach ($matches[1] as $index => $expression) {
                $judgements[$relative.'#'.$index] = $this->canonicalProtectedExpression($body, $expression);
            }
        }

        $this->assertNotEmpty(
            $judgements,
            '「가려야 할 글인가」를 만드는 자리를 하나도 찾지 못했다 — 파생이 깨졌는지 본다',
        );

        $this->assertGreaterThan(
            1,
            count($judgements),
            '생산 지점이 하나뿐으로 파생됐다 — 둘을 대조하는 이 시험이 뜻을 잃었으니 파생식을 확인한다',
        );

        $canonical = array_unique(array_values($judgements));

        $this->assertCount(
            1,
            $canonical,
            '「가려야 할 글인가」 판정이 생산 지점마다 다르다 — 어긋난 자리의 글 썸네일이 권한 없는 '
                .'방문자에게 보일 수 있다: '.json_encode($judgements, JSON_UNESCAPED_UNICODE),
        );

        $this->assertStringContainsString(
            'is_secret',
            $canonical[0],
            '보호 판정에서 비밀글 축이 빠졌다',
        );

        $this->assertStringContainsString(
            'PostStatus::Blinded',
            $canonical[0],
            '보호 판정에서 블라인드 글 축이 빠졌다',
        );

        // 극성 — 위 세 단언은 두 축이 **들어 있는지**만 본다. 정규화가 괄호를 지우므로 두 생산
        // 지점을 **함께** 부정하면 동일성·포함 단언이 모두 통과한다. 그러면 보호 글 썸네일이 권한
        // 없는 방문자에게 나가고 공개 글 썸네일이 사라지는 완전 반전이 초록으로 지나간다
        //. 극성 정본은 이 파일의 `resolve()` 단위 계약 6건이다.
        $this->assertStringStartsNotWith(
            '!',
            $canonical[0],
            '보호 판정이 부정으로 시작한다 — 가려야 할 글과 보여도 되는 글이 뒤바뀐다: '
                .$canonical[0],
        );
    }

    /**
     * 캐시에 담는 모양이 공개 메서드로 그대로 나가지 않는지 확인합니다.
     *
     * 캐시 항목에는 응답에 실어선 안 되는 표식이 들어 있습니다 — 첨부 해시와 보호 여부
     * (`_thumbnail`), 작성자 번호(`_author`·`_owner_id`), 원시 시각(`_created_at`). 그 표식을
     * 지우고 썸네일 주소를 응답 시점에 조립하는 자리는 `presentRecentPosts()` 하나뿐입니다.
     *
     * 그래서 캐시 모양을 꺼내는 자리(`rawRecentPosts()` 호출)의 모집단을 소스에서 파생해,
     * 그 호출을 가진 메서드가 전부 같은 메서드 안에서 `presentRecentPosts()` 도 거치는지 봅니다.
     * 거치지 않는 자리가 하나라도 생기면 비밀글 첨부 해시가 공개 응답에 실립니다 — 실제로
     * 호출처 없는 공개 메서드 하나가 그 모양을 그대로 돌려주고 있었습니다(앞선 검증에서
     * 제거). 호출처가 없다는 사실은 가드가 아닙니다. 되살리거나 새로 만들면 red 가 됩니다.
     *
     * @scenario aspect=cache_axis
     *
     * @effects recent_raw_shape_never_leaves_the_service
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function the_cached_recent_shape_never_leaves_the_service_unstripped(): void
    {
        $path = dirname(__DIR__, 3).'/src/Services/BoardService.php';
        $source = (string) file_get_contents($path);

        // 메서드 단위로 자른다 — 선언 줄에서 다음 선언 줄 앞까지가 그 메서드의 본문이다.
        $offsets = [];
        if (preg_match_all(
            '/^\s*(?:public|protected|private)\s+(?:static\s+)?function\s+(\w+)\s*\(/m',
            $source,
            $declarations,
            PREG_OFFSET_CAPTURE
        ) === 0) {
            $this->fail('BoardService 에서 메서드 선언을 하나도 찾지 못했다 — 파생이 깨졌는지 본다');
        }

        foreach ($declarations[1] as $i => $declaration) {
            $start = $declarations[0][$i][1];
            $end = $declarations[0][$i + 1][1] ?? strlen($source);
            $offsets[$declaration[0]] = substr($source, $start, $end - $start);
        }

        $rawReaders = [];
        $unstripped = [];

        foreach ($offsets as $name => $body) {
            // 자기 선언 줄은 호출이 아니다.
            if ($name === 'rawRecentPosts') {
                continue;
            }

            if (preg_match('/rawRecentPosts\s*\(/', $body) !== 1) {
                continue;
            }

            $rawReaders[] = $name;

            // 캐시 콜백으로 넘기는 자리(`fn () => $this->rawRecentPosts(...)`)는 꺼내는 자리가
            // 아니라 담는 자리다 — 그 메서드가 같은 본문에서 표식을 지우는지 본다.
            if (preg_match('/presentRecentPosts\s*\(/', $body) !== 1) {
                $unstripped[] = $name;
            }
        }

        sort($rawReaders);

        // 모집단을 여기에 손으로 열거하지 않는다 — 오늘 우연히 맞아도 자리가 하나 늘면 케이스
        // 없이 통과한다. 재는 것은 「몇 자리인가」가 아니라 「전량이 표식을 지우는가」다.
        $this->assertNotEmpty(
            $rawReaders,
            '캐시 모양을 꺼내는 자리를 하나도 찾지 못했다 — 메서드 이름이 바뀌었는지 본다',
        );
        $this->assertSame(
            [],
            $unstripped,
            '캐시 모양을 꺼내면서 표식을 지우지 않는 자리가 있다 — 비밀글 첨부 해시가 응답에 '
                .'실린다: '.implode(', ', $unstripped),
        );
    }

    /**
     * 보호 판정식을 대조 가능한 한 가지 표기로 바꿉니다.
     *
     * 같은 판정이 한 자리에서는 한 줄 식이고 다른 자리에서는 지역 변수로 쪼개져 있어,
     * 글자 그대로 비교하면 늘 다릅니다. 그래서 지역 별칭을 먼저 펼친 뒤 수신자 표기와
     * 형변환·공백을 떼어 냅니다.
     *
     * @param  string  $body  그 파일의 전체 내용
     * @param  string  $expression  판정식 원문
     * @return string 대조용 표기
     */
    private function canonicalProtectedExpression(string $body, string $expression): string
    {
        $resolved = $expression;

        // 지역 별칭 펼치기 — `$isBlinded = $this->status === PostStatus::Blinded;` 같은 자리.
        for ($pass = 0; $pass < 5; $pass++) {
            if (preg_match_all('/\$([a-zA-Z_][a-zA-Z0-9_]*)/', $resolved, $names) === false) {
                break;
            }

            $changed = false;

            foreach ($names[1] as $name) {
                if (in_array($name, ['this', 'post', 'item'], true)) {
                    continue;
                }

                if (preg_match('/\$'.preg_quote($name, '/').'\s*=(?!=)\s*(.+?);\s*$/m', $body, $alias) === 1) {
                    $resolved = str_replace('$'.$name, '('.$alias[1].')', $resolved);
                    $changed = true;
                }
            }

            if (! $changed) {
                break;
            }
        }

        $resolved = preg_replace('/\$(this|post|item)(->|\[\'|\[")/', '', $resolved) ?? $resolved;
        $resolved = str_replace(['(bool)', '(', ')', "'", '"', ']', ' ', "\t"], '', $resolved);

        return $resolved;
    }
}
