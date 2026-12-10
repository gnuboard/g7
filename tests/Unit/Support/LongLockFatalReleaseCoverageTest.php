<?php

namespace Tests\Unit\Support;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * 긴 잠금 치명 종료 해제 배선의 모집단 잠금 (규약 `long-lock-tracked-for-fatal-release`)
 *
 * 메모리 고갈·실행 시간 초과는 소멸자도 `finally` 도 돌리지 않는다. 유지 시간이 긴 잠금은 `FatalSafeLockRegistry` 에
 * 등록해 종료 함수가 소유자 일치 시 풀게 해야 한다(docs/extension/extension-update-system.md 「유지 시간이 긴 잠금의
 * 공용 규약」). 이 시험은 `app/` 의 잠금 호출 파일을 **저장소에서 직접 모아**, 파일마다 「등록·해제가 모두 있다」 또는
 * 「짧은 잠금·의도적 유지 관문이라 대상이 아니다(사유)」 중 하나임을 요구한다 — 새 긴 잠금이 등록 없이 들어오거나
 * 기존 배선이 지워지면 red 다.
 */
class LongLockFatalReleaseCoverageTest extends TestCase
{
    /**
     * 대상이 아닌 잠금 파일과 그 사유 — 유지 시간이 60초 이하이거나, 일부러 유지 시간 내내 쥐는 관문(풀지 않는다).
     *
     * @var array<string, string> app/ 기준 상대 경로 => 사유
     */
    private const EXEMPT = [
        'Analytics/VisitorStoreLock.php' => '5초 — 방문자 저장 직렬화',
        'Extension/Cache/AbstractCacheDriver.php' => '5초 — 캐시 색인 갱신',
        'Seo/SeoCacheBounds.php' => '5초·60초 — IP 예산·생성 슬롯',
        'Seo/SeoCacheManager.php' => '10초 — SEO 캐시 색인',
        'Support/FatalSafeLockRegistry.php' => '레지스트리 자신 — 잠금을 쥐지 않고, 소유 토큰 없이 등록된 잠금을 종료 시 푸는 쪽',
        'Services/Analytics/ArchiveOnViewService.php' => '60초 관문 — 일부러 풀지 않고 간격 동안 쥔다(실행 잠금 아님)',
        'Services/AuthService.php' => '10초 — 비밀번호 변경 챌린지',
        'Services/Auth/LoginHandoffService.php' => '5초 — 로그인 인계 코드',
        'Services/ExtensionBundleService.php' => '30초 — 번들 병합',
        'Services/UnknownEmailLockService.php' => '5초 — 모르는 이메일 조회 직렬화',
        'Support/Queue/ThrottledQueueWarning.php' => '중복 경고 억제 관문 — 일부러 풀지 않고 TTL 동안 쥔다',
        'Thumbnails/ThumbnailGenerator.php' => '30초 — 썸네일 생성',
        'Scheduling/WebCronPolicy.php' => '10초 — 웹 크론 호출 직렬화',
    ];

    /**
     * 잠금을 잡는 app/ 파일을 저장소에서 모읍니다.
     *
     * @return array<string, string> 상대 경로 => 파일 내용
     */
    private function lockingFiles(): array
    {
        $files = [];
        foreach (Finder::create()->files()->in(base_path('app'))->name('*.php') as $file) {
            $code = $file->getContents();
            if (preg_match('/Cache::lock\(|->lock\(/', $code) === 1) {
                $files[str_replace('\\', '/', $file->getRelativePathname())] = $code;
            }
        }
        ksort($files);

        return $files;
    }

    /**
     * 잠금 파일마다 치명 종료 해제가 배선됐거나, 대상이 아닌 사유가 있다.
     *
     * @scenario case=long_lock_population_tracked
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_locking_file_is_tracked_for_fatal_release_or_exempt_with_a_reason(): void
    {
        $files = $this->lockingFiles();
        $this->assertGreaterThanOrEqual(20, count($files), '잠금 파일 모집단이 비정상적으로 작다 — 탐색식이 깨졌다.');

        $missing = [];
        foreach ($files as $path => $code) {
            $tracked = preg_match('/FatalSafeLockRegistry::(trackLock|track)\(/', $code) === 1
                && str_contains($code, 'FatalSafeLockRegistry::untrack(');

            if (! $tracked && ! isset(self::EXEMPT[$path])) {
                $missing[] = $path;
            }
        }

        $this->assertSame([], $missing, "긴 잠금을 잡으면서 FatalSafeLockRegistry 등록·해제가 없다(대상이 아니면 EXEMPT 에 사유를 적는다):\n".implode("\n", $missing));
    }

    /**
     * 대상 아님 목록은 실제로 잠금을 잡는 파일만 담는다 — 낡은 항목이 새 파일을 가리는 자리가 되지 않게.
     *
     * @scenario case=long_lock_population_tracked
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function exempt_list_has_no_stale_entries(): void
    {
        $stale = array_values(array_diff(array_keys(self::EXEMPT), array_keys($this->lockingFiles())));

        $this->assertSame([], $stale, '대상 아님 목록에 더는 잠금을 잡지 않는 파일이 남았다: '.implode(', ', $stale));
    }
}
