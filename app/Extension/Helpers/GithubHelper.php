<?php

namespace App\Extension\Helpers;

use App\Exceptions\OutboundRedirectBlockedException;
use App\Extension\Integrity\PackageSignatureFormat;
use App\Support\OutboundRedirectGuard;
use App\Support\OutboundUrlValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GitHub API 연동 공통 유틸리티.
 *
 * 코어 업데이트(CoreUpdateService)와 확장 수동 설치(ModuleService, PluginService, TemplateService)
 * 모두에서 사용할 수 있는 GitHub API 관련 공통 메서드를 제공합니다.
 *
 * 모든 원격 HTTP 호출은 Laravel Http 파사드를 사용합니다.
 * `allow_url_fopen=Off` 환경(공유 호스팅)에서도 정상 동작합니다.
 */
class GithubHelper
{
    /**
     * GitHub URL에서 owner/repo를 추출합니다.
     *
     * @param  string  $githubUrl  GitHub 저장소 URL
     * @return array{0: string, 1: string} [owner, repo]
     *
     * @throws \RuntimeException URL 파싱 실패 시
     */
    public static function parseUrl(string $githubUrl): array
    {
        if (empty($githubUrl)) {
            throw new \RuntimeException(__('common.errors.github_url_empty'));
        }

        // 앵커(`^`)가 없으면 `github.com` 이 주소 어디에 있어도 통과했다 —
        // `https://evil.example/?x=github.com/o/r` 가 owner=`o`·repo=`r` 로 읽혔다.
        // owner 라벨에서 `.` 을 배제해 `..` 경로 상위 이동도 함께 막는다.
        if (! preg_match('#^(?:https?://)?(?:www\.)?github\.com/([^/.]+)/([^/.]+)(?:\.git)?/?$#i', $githubUrl, $matches)
            && ! preg_match('#^git@github\.com:([^/.]+)/([^/.]+)(?:\.git)?/?$#i', $githubUrl, $matches)) {
            throw new \RuntimeException(__('common.errors.github_url_invalid'));
        }

        return [$matches[1], $matches[2]];
    }

    /**
     * 주소가 GitHub 저장소 주소인지 판정합니다 (호스트 완전 일치).
     *
     * DB `github_url` 은 등록 폼의 정규식을 거치지 않고 들어올 수 있어, 호출부마다 쓰던
     * 앵커 없는 정규식(`#github\.com[/:]…#`)은 `https://evil.example/?x=github.com/o/r` 를
     * 통과시켰다. 호스트 대조는 코어 검증기의 완전 일치 판정 하나로 통일한다.
     *
     * @param  string  $githubUrl  검사할 주소 (DB·관리자 입력)
     * @return bool GitHub 저장소 주소이면 true
     *
     * @since 7.2.2
     */
    public static function isGithubRepoUrl(string $githubUrl): bool
    {
        $githubUrl = trim($githubUrl);

        if ($githubUrl === '') {
            return false;
        }

        // SSH 표기는 scheme 이 없어 URL 파서를 거치지 못한다 — 호스트를 리터럴로 못박아 본다.
        if (str_starts_with(strtolower($githubUrl), 'git@github.com:')) {
            return preg_match('#^git@github\.com:[^/.]+/[^/.]+(?:\.git)?/?$#i', $githubUrl) === 1;
        }

        return OutboundUrlValidator::isHostAllowed($githubUrl, ['github.com', 'www.github.com']);
    }

    /**
     * 서버가 대신 내려받을 주소가 공개 인터넷 주소인지 확인합니다 (리다이렉트 포함).
     *
     * GitHub API 응답의 `zipball_url`·자산 `url` 은 **원격이 준 값**이고, 아카이브 내려받기는
     * 호출자가 주소 전체를 넘긴다 — 둘 다 입력 시점 검증을 거치지 않는다. 호스트 허용목록으로는
     * 막을 수 없다: 릴리스 자산은 S3·codeload 로 리다이렉트되므로 허용목록이 정상 설치를 깬다.
     * 그래서 「공개 주소인가」 로만 판정하고, 그 판정을 매 홉 다시 받는다.
     *
     * @param  string  $url  내려받을 주소
     * @return bool 공개 http·https 주소이면 true
     *
     * @since 7.2.2
     */
    public static function isDownloadableUrl(string $url): bool
    {
        return OutboundUrlValidator::isPublicHttpUrl($url, ['schemes' => ['http', 'https']]);
    }

    /**
     * GitHub 저장소 존재 여부를 확인합니다.
     *
     * @param  string  $owner  저장소 소유자
     * @param  string  $repo  저장소 이름
     * @param  string  $token  GitHub Personal Access Token (빈 문자열이면 인증 없음)
     * @return bool 저장소가 존재하면 true
     */
    public static function checkRepoExists(string $owner, string $repo, string $token = ''): bool
    {
        try {
            $response = static::request($token, 5)
                ->get("https://api.github.com/repos/{$owner}/{$repo}");
        } catch (ConnectionException $e) {
            Log::warning('GitHub 저장소 확인 연결 실패', [
                'owner' => $owner,
                'repo' => $repo,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return $response->successful();
    }

    /**
     * 최신 릴리스 정보를 조회합니다.
     *
     * `assets` 는 릴리스에 올린 파일 목록이다(서명 자산 짝 찾기 — `findSignedAssetPair()`).
     * `status` 는 응답을 받았을 때의 HTTP 상태 코드다(연결 실패면 null). 404 는 「릴리스가 아직 없음」이고, 그 밖의 실패
     * 상태(403 요청 한도 초과·5xx 등)는 조회 실패다 — 호출자가 둘을 가를 수 있게 싣는다(7.2.0 부터).
     *
     * @param  string  $owner  저장소 소유자
     * @param  string  $repo  저장소 이름
     * @param  string  $token  GitHub Personal Access Token
     * @return array{version: string|null, tag: string|null, zipball_url: string|null, assets: array<int, array{name: string, size: int, url: string|null, browser_download_url: string|null}>, error: string|null, status: int|null} 릴리스 정보 (조회 실패면 version null, API 연결 실패면 error 문장, 응답을 받았으면 HTTP 상태)
     */
    public static function fetchLatestRelease(string $owner, string $repo, string $token = ''): array
    {
        return static::fetchRelease("https://api.github.com/repos/{$owner}/{$repo}/releases/latest", $token);
    }

    /**
     * 태그로 릴리스 정보를 조회합니다 (`v` 접두 유/무 모두 시도).
     *
     * 태그는 있는데 릴리스가 없으면(태그만 푸시) version 이 null 이다 — 그 경우 호출부는 태그 zipball 로 내려받고
     * 미서명으로 다룬다.
     *
     * @param  string  $owner  저장소 소유자
     * @param  string  $repo  저장소 이름
     * @param  string  $version  버전 (v 접두 유/무 무관)
     * @param  string  $token  GitHub Personal Access Token
     * @return array{version: string|null, tag: string|null, zipball_url: string|null, assets: array<int, array{name: string, size: int, url: string|null, browser_download_url: string|null}>, error: string|null, status: int|null} 릴리스 정보 (릴리스가 없으면 version null, API 연결 실패면 error 문장, 응답을 받았으면 HTTP 상태)
     */
    public static function fetchReleaseByTag(string $owner, string $repo, string $version, string $token = ''): array
    {
        $plain = ltrim($version, 'vV');
        $last = ['version' => null, 'tag' => null, 'zipball_url' => null, 'assets' => [], 'error' => null, 'status' => null];

        foreach (["v{$plain}", $plain] as $tag) {
            $result = static::fetchRelease("https://api.github.com/repos/{$owner}/{$repo}/releases/tags/".rawurlencode($tag), $token);
            if ($result['version'] !== null) {
                return $result;
            }
            $last = $result;
        }

        return $last;
    }

    /**
     * 릴리스 자산 목록에서 서명된 ZIP 과 서명 파일 짝을 찾습니다.
     *
     * `{base}.zip` 과 서명 파일 `{base}.sig.json`(7.2.1+ 이름, 없으면 옛 이름 `{base}.zip.sig.json`)이 함께 있어야 짝이다. `$preferredBase`(예 `sirsoft-board-1.3.0`)가 있으면 그
     * 이름을 먼저 찾고, 없으면(GitHub 주소로 처음 설치 — 식별자를 모름) 짝이 맞는 첫 ZIP 을 쓴다.
     *
     * @param  array<int, array<string, mixed>>  $assets  릴리스 자산 목록
     * @param  string|null  $preferredBase  우선 찾을 자산 이름 (`.zip` 앞부분)
     * @return array{zip: array<string, mixed>, signature: array<string, mixed>}|null 짝 (없으면 null)
     */
    public static function findSignedAssetPair(array $assets, ?string $preferredBase = null): ?array
    {
        $byName = [];
        foreach ($assets as $asset) {
            if (is_array($asset) && is_string($asset['name'] ?? null)) {
                $byName[$asset['name']] = $asset;
            }
        }

        // 서명 파일 이름 — `{base}.sig.json`(7.2.1 이후 올리는 이름, 7.2.0 이 짝으로 보지 않음)을 먼저, 옛 이름
        // `{base}.zip.sig.json` 을 그다음으로 본다.
        $signatureFor = static function (string $zipName) use ($byName): ?array {
            $base = substr($zipName, 0, -4);

            return $byName[$base.PackageSignatureFormat::RELEASE_ASSET_SUFFIX]
                ?? $byName[$zipName.PackageSignatureFormat::FILE_SUFFIX]
                ?? null;
        };

        if ($preferredBase !== null && $preferredBase !== '') {
            $zipName = $preferredBase.'.zip';
            if (isset($byName[$zipName]) && ($signature = $signatureFor($zipName)) !== null) {
                return ['zip' => $byName[$zipName], 'signature' => $signature];
            }
        }

        foreach ($byName as $name => $asset) {
            if (str_ends_with(strtolower($name), '.zip') && ($signature = $signatureFor($name)) !== null) {
                return ['zip' => $asset, 'signature' => $signature];
            }
        }

        return null;
    }

    /**
     * 릴리스 자산 하나를 파일로 내려받습니다.
     *
     * 비공개 저장소 자산은 브라우저 주소로 받을 수 없어 API 주소(`url`)에 `Accept: application/octet-stream` 과 토큰을
     * 실어 받는다. API 주소가 없으면 브라우저 주소를 쓴다.
     *
     * @param  array<string, mixed>  $asset  자산 (fetchLatestRelease 의 assets 항목)
     * @param  string  $savePath  저장할 경로
     * @param  string  $token  GitHub Personal Access Token
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 다운로드 실패 시
     */
    public static function downloadAsset(array $asset, string $savePath, string $token = ''): void
    {
        $url = is_string($asset['url'] ?? null) && $asset['url'] !== ''
            ? $asset['url']
            : (string) ($asset['browser_download_url'] ?? '');

        if ($url === '') {
            throw new \RuntimeException(__('common.errors.github_archive_download_failed', ['url' => (string) ($asset['name'] ?? '')]));
        }

        // 주소는 **원격 GitHub API 응답**에서 온다 — 입력 시점 검증을 거치지 않으므로 여기서 본다.
        if (! static::isDownloadableUrl($url)) {
            throw new \RuntimeException(__('validation.outbound_url.internal_not_allowed'));
        }

        try {
            $response = static::request($token, 120)
                // withHeaders 는 request() 의 Accept(vnd.github.v3+json) 에 값을 덧붙여(array_merge_recursive) 두 값이
                // 되고, 그러면 GitHub 은 자산 바이트 대신 메타데이터 JSON 을 준다(7.2.0 결함) — 덮어쓴다.
                ->replaceHeaders(['Accept' => 'application/octet-stream'])
                ->sink($savePath)
                ->get($url);
        } catch (ConnectionException $e) {
            if (File::exists($savePath)) {
                File::delete($savePath);
            }

            Log::warning('GitHub 릴리스 자산 다운로드 연결 실패', ['url' => $url, 'error' => $e->getMessage()]);

            throw new \RuntimeException(__('common.errors.github_archive_download_failed', ['url' => $url]));
        } catch (OutboundRedirectBlockedException $e) {
            if (File::exists($savePath)) {
                File::delete($savePath);
            }

            Log::warning('GitHub 릴리스 자산 다운로드가 허용되지 않는 리다이렉트로 중단됐습니다', ['blocked_url' => $e->url]);

            throw new \RuntimeException(__('validation.outbound_url.redirect_not_allowed'));
        }

        if (! $response->successful()) {
            if (File::exists($savePath)) {
                File::delete($savePath);
            }

            throw new \RuntimeException(__('common.errors.github_archive_download_failed', ['url' => $url]));
        }
    }

    /**
     * GitHub에서 최신 릴리스 ZIP(zipball)을 다운로드합니다.
     *
     * 태그 릴리스만 받는다 — 릴리스가 없으면 `main`·`master` 브랜치를 받지 않고 `github_release_not_found` 로 실패한다
     * (7.2.0 전에는 브랜치 머리를 그대로 받아 검토되지 않은 코드가 설치됐다). 서명 자산을 쓰는 경로는
     * `PackageAcquirer::fromGithubRelease()` 다.
     *
     * @param  string  $owner  저장소 소유자
     * @param  string  $repo  저장소 이름
     * @param  string  $tempPath  ZIP을 저장할 임시 디렉토리
     * @param  string  $token  GitHub Personal Access Token
     * @return string 다운로드된 ZIP 파일 경로
     *
     * @throws \RuntimeException 릴리스가 없거나 다운로드 실패 시
     */
    public static function downloadZip(string $owner, string $repo, string $tempPath, string $token = ''): string
    {
        $zipPath = $tempPath.'/'.uniqid('github_').'.zip';

        $release = static::fetchLatestRelease($owner, $repo, $token);
        if ($release['error'] !== null) {
            throw new \RuntimeException($release['error']);
        }

        if (! $release['zipball_url']) {
            throw new \RuntimeException(__('common.errors.github_release_not_found', ['repository' => $owner.'/'.$repo]));
        }

        try {
            static::downloadArchive($release['zipball_url'], $zipPath, $token);
        } catch (\RuntimeException $e) {
            throw new \RuntimeException(__('common.errors.github_download_failed'), 0, $e);
        }

        return $zipPath;
    }

    /**
     * 릴리스 API 응답을 공통 모양으로 바꿉니다.
     *
     * @param  string  $apiUrl  릴리스 API 주소
     * @param  string  $token  GitHub Personal Access Token
     * @return array{version: string|null, tag: string|null, zipball_url: string|null, assets: array<int, array{name: string, size: int, url: string|null, browser_download_url: string|null}>, error: string|null, status: int|null} 릴리스 정보 (릴리스가 없으면 version null, API 연결 실패면 error 문장, 응답을 받았으면 HTTP 상태)
     */
    protected static function fetchRelease(string $apiUrl, string $token = ''): array
    {
        $empty = ['version' => null, 'tag' => null, 'zipball_url' => null, 'assets' => [], 'error' => null, 'status' => null];

        try {
            $response = static::request($token, 10)->get($apiUrl);
        } catch (ConnectionException $e) {
            Log::warning('GitHub API 연결 실패', ['url' => $apiUrl, 'error' => $e->getMessage()]);

            return ['error' => __('common.errors.github_api_failed')] + $empty;
        }

        if (! $response->successful()) {
            return ['status' => $response->status()] + $empty;
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['tag_name'])) {
            return ['status' => $response->status()] + $empty;
        }

        $assets = [];
        foreach ((array) ($data['assets'] ?? []) as $asset) {
            if (! is_array($asset) || ! is_string($asset['name'] ?? null)) {
                continue;
            }
            $assets[] = [
                'name' => $asset['name'],
                'size' => (int) ($asset['size'] ?? 0),
                'url' => is_string($asset['url'] ?? null) ? $asset['url'] : null,
                'browser_download_url' => is_string($asset['browser_download_url'] ?? null) ? $asset['browser_download_url'] : null,
            ];
        }

        return [
            'version' => ltrim((string) $data['tag_name'], 'v'),
            'tag' => (string) $data['tag_name'],
            'zipball_url' => $data['zipball_url'] ?? null,
            'assets' => $assets,
            'error' => null,
            'status' => $response->status(),
        ];
    }

    /**
     * 특정 URL에서 아카이브를 다운로드하여 파일로 저장합니다.
     *
     * Http 파사드의 `sink()`를 사용하여 메모리 사용을 최소화합니다.
     *
     * @param  string  $url  다운로드 URL
     * @param  string  $savePath  저장할 파일 경로
     * @param  string  $token  GitHub Personal Access Token
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 다운로드 실패 시
     */
    public static function downloadArchive(string $url, string $savePath, string $token = ''): void
    {
        // 호출자가 주소 전체를 넘긴다(릴리스 응답의 `zipball_url` 등) — 함수 안에 가드가 없었다.
        if (! static::isDownloadableUrl($url)) {
            throw new \RuntimeException(__('validation.outbound_url.internal_not_allowed'));
        }

        try {
            $response = static::request($token, 120)
                ->sink($savePath)
                ->get($url);
        } catch (ConnectionException $e) {
            // 연결 실패 시에도 sink가 생성했을 수 있는 빈/부분 파일 정리
            if (File::exists($savePath)) {
                File::delete($savePath);
            }

            Log::warning('GitHub 아카이브 다운로드 연결 실패', ['url' => $url, 'error' => $e->getMessage()]);

            throw new \RuntimeException(__('common.errors.github_archive_download_failed', ['url' => $url]));
        } catch (OutboundRedirectBlockedException $e) {
            if (File::exists($savePath)) {
                File::delete($savePath);
            }

            Log::warning('GitHub 아카이브 다운로드가 허용되지 않는 리다이렉트로 중단됐습니다', ['blocked_url' => $e->url]);

            throw new \RuntimeException(__('validation.outbound_url.redirect_not_allowed'));
        }

        if (! $response->successful()) {
            // sink로 저장된 미완성 파일 정리
            if (File::exists($savePath)) {
                File::delete($savePath);
            }

            throw new \RuntimeException(__('common.errors.github_archive_download_failed', ['url' => $url]));
        }
    }

    /**
     * 특정 URL에서 아카이브를 다운로드하여 바이너리 내용을 반환합니다.
     *
     * `downloadArchive()`와 달리 파일로 저장하지 않고 메모리로 내용을 반환합니다.
     * 호출부가 바이너리 내용을 직접 처리해야 하는 경우에만 사용하세요.
     *
     * @param  string  $url  다운로드 URL
     * @param  string  $token  GitHub Personal Access Token
     * @return string 다운로드된 바이너리 내용
     *
     * @throws \RuntimeException 다운로드 실패 시
     */
    public static function downloadArchiveContent(string $url, string $token = ''): string
    {
        // 응답 본문을 문자열로 그대로 돌려주므로, 막지 못하면 내부 자원의 내용이 호출부로 흘러간다.
        if (! static::isDownloadableUrl($url)) {
            throw new \RuntimeException(__('validation.outbound_url.internal_not_allowed'));
        }

        try {
            $response = static::request($token, 120)->get($url);
        } catch (ConnectionException $e) {
            Log::warning('GitHub 아카이브 다운로드 연결 실패', ['url' => $url, 'error' => $e->getMessage()]);

            throw new \RuntimeException(__('settings.core_update.download_failed', ['version' => basename($url)]));
        } catch (OutboundRedirectBlockedException $e) {
            Log::warning('GitHub 아카이브 내용 받기가 허용되지 않는 리다이렉트로 중단됐습니다', ['blocked_url' => $e->url]);

            throw new \RuntimeException(__('validation.outbound_url.redirect_not_allowed'));
        }

        if (! $response->successful()) {
            throw new \RuntimeException(__('settings.core_update.download_failed', ['version' => basename($url)]));
        }

        return $response->body();
    }

    /**
     * GitHub 아카이브 URL을 해석합니다 (v 접두사 유/무 모두 시도).
     *
     * HEAD 요청으로 200/302 응답이 오는 첫 번째 URL을 반환합니다.
     *
     * @param  string  $owner  저장소 소유자
     * @param  string  $repo  저장소 이름
     * @param  string  $version  버전 태그 (v 접두사 유/무 무관)
     * @param  string  $archiveType  아카이브 타입 (zipball/tarball)
     * @param  string  $token  GitHub Personal Access Token
     * @return string|null 유효한 아카이브 URL 또는 null
     */
    public static function resolveArchiveUrl(string $owner, string $repo, string $version, string $archiveType = 'zipball', string $token = ''): ?string
    {
        $tagVariants = ["v{$version}", $version];

        foreach ($tagVariants as $tag) {
            // GitHub API 의 `zipball/{tag}` 엔드포인트는 태그가 존재하지 않아도 무조건 302 로
            // codeload 에 리다이렉트하며, 실제 다운로드 시점에 codeload 에서 404 가 반환되어
            // 다운로드 파일이 "404: Not Found" 14 byte 텍스트로 저장되는 불가시 실패가 발생한다.
            // 따라서 아카이브 URL 반환 전에 `git/refs/tags/{tag}` 로 태그 자체의 존재 여부를
            // 먼저 검증한다 (GitHub API: 존재=200, 부재=404).
            $tagCheckUrl = "https://api.github.com/repos/{$owner}/{$repo}/git/refs/tags/{$tag}";

            try {
                $tagResponse = static::request($token, 10)->get($tagCheckUrl);
            } catch (ConnectionException $e) {
                Log::info('GitHub 태그 존재 검증 실패', ['url' => $tagCheckUrl, 'error' => $e->getMessage()]);

                continue;
            }

            if ($tagResponse->status() !== 200) {
                continue;
            }

            return "https://api.github.com/repos/{$owner}/{$repo}/{$archiveType}/{$tag}";
        }

        return null;
    }

    /**
     * GitHub 저장소에서 특정 태그/브랜치의 파일 내용을 가져옵니다.
     *
     * @param  string  $owner  저장소 소유자
     * @param  string  $repo  저장소 이름
     * @param  string  $ref  태그 또는 브랜치 (예: 'v7.0.0-alpha.5', 'main')
     * @param  string  $filePath  파일 경로 (예: 'CHANGELOG.md')
     * @param  string  $token  GitHub Personal Access Token
     * @return string|null 파일 내용 (실패 시 null)
     */
    public static function fetchRawFile(string $owner, string $repo, string $ref, string $filePath, string $token = ''): ?string
    {
        // v 접두사 있는/없는 태그 모두 시도
        $refs = [$ref];
        if (! str_starts_with($ref, 'v')) {
            $refs[] = 'v'.$ref;
        }

        foreach ($refs as $tryRef) {
            $url = "https://raw.githubusercontent.com/{$owner}/{$repo}/{$tryRef}/{$filePath}";

            try {
                $response = static::request($token, 10)->get($url);
            } catch (ConnectionException $e) {
                continue;
            }

            if ($response->successful()) {
                return $response->body();
            }
        }

        return null;
    }

    /**
     * GitHub API 요청용 HTTP 헤더를 생성합니다 (file_get_contents 스트림 컨텍스트 호환).
     *
     * 레거시 호출부 호환을 위해 배열 형태의 헤더를 반환합니다.
     * 신규 코드는 `request()`를 사용하세요.
     *
     * @param  string  $token  GitHub Personal Access Token (빈 문자열이면 인증 없음)
     * @return array HTTP 헤더 배열
     */
    public static function buildHeaders(string $token = ''): array
    {
        $headers = [
            'User-Agent: G7',
            'Accept: application/vnd.github.v3+json',
        ];

        if (! empty($token)) {
            $headers[] = 'Authorization: Bearer '.$token;
        }

        return $headers;
    }

    /**
     * GitHub API 호출을 위한 표준화된 Http 파사드 PendingRequest를 생성합니다.
     *
     * 모든 원격 HTTP 호출의 단일 진입점입니다. User-Agent, Accept, 토큰 인증,
     * 타임아웃을 일괄 설정합니다.
     *
     * @param  string  $token  GitHub Personal Access Token (빈 문자열이면 인증 없음)
     * @param  int  $timeout  읽기 타임아웃(초)
     * @return PendingRequest 헤더·토큰·타임아웃을 갖춘 요청
     */
    protected static function request(string $token = '', int $timeout = 10): PendingRequest
    {
        $request = Http::withHeaders([
            'User-Agent' => 'G7',
            'Accept' => 'application/vnd.github.v3+json',
        ])
            ->timeout($timeout)
            ->connectTimeout(5)
            // 모든 GitHub 호출이 한 곳을 지나므로 매 홉 재검증도 여기서 건다 — 싱크마다 손으로 붙이면
            // 새 호출이 추가될 때 빠진다(선행 신고가 그렇게 재발했다). 릴리스 자산의 S3·codeload
            // 리다이렉트는 공개 주소라 그대로 통과한다.
            ->withOptions(OutboundRedirectGuard::options(
                static fn (string $hop): bool => static::isDownloadableUrl($hop),
            ));

        if ($token !== '') {
            $request = $request->withToken($token);
        }

        return $request;
    }
}
