<?php

namespace Plugins\Sirsoft\SocialLogin\Repositories;

use App\Enums\PermissionType;
use App\Models\User;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Plugins\Sirsoft\SocialLogin\Models\SocialAccount;
use Plugins\Sirsoft\SocialLogin\Repositories\Contracts\SocialAccountRepositoryInterface;

/**
 * 회원-소셜 계정 연결 저장소 구현.
 *
 * @since 1.0.0
 */
class SocialAccountRepository implements SocialAccountRepositoryInterface
{
    /**
     * 제공자와 제공자 사용자 ID 로 연결을 찾습니다.
     *
     * `provider_user_id` 컬럼이 utf8mb4_bin 이라 비교가 대소문자를 구분한다.
     *
     * @param  string  $providerKey  제공자 키
     * @param  string  $providerUserId  제공자 사용자 ID
     * @return SocialAccount|null 연결, 없으면 null
     */
    public function findByProviderUid(string $providerKey, string $providerUserId): ?SocialAccount
    {
        return SocialAccount::query()
            ->where('provider_key', $providerKey)
            ->where('provider_user_id', $providerUserId)
            ->first();
    }

    /**
     * 회원의 연결 목록을 반환합니다.
     *
     * @param  int  $userId  회원 ID
     * @return Collection<int, SocialAccount> 연결 목록
     */
    public function findForUser(int $userId): Collection
    {
        return SocialAccount::query()->where('user_id', $userId)->orderBy('linked_at')->get();
    }

    /**
     * 회원의 연결 수를 반환합니다.
     *
     * @param  int  $userId  회원 ID
     * @return int 연결 수
     */
    public function countForUser(int $userId): int
    {
        return SocialAccount::query()->where('user_id', $userId)->count();
    }

    /**
     * 연결을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  컬럼 값
     * @return SocialAccount 만든 연결
     */
    public function create(array $attributes): SocialAccount
    {
        return SocialAccount::query()->create($attributes + ['linked_at' => now()]);
    }

    /**
     * 토큰을 갱신합니다.
     *
     * 네이버 등은 갱신 응답에 갱신 토큰을 다시 주지 않는다 — 그때 기존 값을 지우면 다음 갱신이 불가능해진다.
     *
     * @param  SocialAccount  $account  연결
     * @param  string|null  $accessToken  접근 토큰
     * @param  string|null  $refreshToken  갱신 토큰 (null 이면 유지)
     * @param  \DateTimeInterface|null  $expiresAt  만료 시각
     * @return void 반환값 없음
     */
    public function updateTokens(SocialAccount $account, ?string $accessToken, ?string $refreshToken, ?\DateTimeInterface $expiresAt): void
    {
        $values = ['access_token' => $accessToken, 'token_expires_at' => $expiresAt];

        if ($refreshToken !== null && $refreshToken !== '') {
            $values['refresh_token'] = $refreshToken;
        }

        $account->forceFill($values)->save();
    }

    /**
     * 회원의 연결을 모두 지웁니다.
     *
     * @param  int  $userId  회원 ID
     * @return int 지운 행 수
     */
    public function deleteForUser(int $userId): int
    {
        return SocialAccount::query()->where('user_id', $userId)->delete();
    }

    /**
     * 이 제공자 연결만 있고 비밀번호가 없는 회원 수를 반환합니다.
     *
     * @param  string  $providerKey  제공자 키
     * @return int 회원 수
     */
    public function socialOnlyUserCountForProvider(string $providerKey): int
    {
        $accounts = (new SocialAccount)->getTable();
        $users = (new User)->getTable();

        return SocialAccount::query()
            ->where('provider_key', $providerKey)
            ->whereIn('user_id', function ($query) use ($users) {
                $query->select('id')->from($users)->whereNull('password');
            })
            ->whereNotIn('user_id', function ($query) use ($accounts, $providerKey) {
                $query->select('user_id')->from($accounts)->where('provider_key', '!=', $providerKey);
            })
            ->count();
    }

    /**
     * 관리자 계정이 이 제공자에 연결돼 있는지 확인합니다 (판정은 `PrivilegedAccount` 와 같다).
     *
     * @param  string  $providerKey  제공자 키
     * @return bool 있으면 true
     */
    public function hasPrivilegedLinkedUser(string $providerKey): bool
    {
        return SocialAccount::query()
            ->where('provider_key', $providerKey)
            ->whereHas('user', function ($user): void {
                $user->where(fn ($account) => $account->where('is_super', true)
                    ->orWhereHas('roles.permissions', fn ($permission) => $permission->where('type', PermissionType::Admin->value)));
            })
            ->exists();
    }

    /**
     * 여러 회원의 연결 제공자 키 목록을 한 번의 쿼리로 반환합니다.
     *
     * @param  array<int, int>  $userIds  회원 ID 목록
     * @return array<int, array<int, string>> 회원 ID => 제공자 키 목록
     */
    public function providersForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $map = [];
        SocialAccount::query()
            ->whereIn('user_id', array_values(array_unique($userIds)))
            ->orderBy('linked_at')
            ->get(['user_id', 'provider_key'])
            ->each(function (SocialAccount $row) use (&$map) {
                $map[$row->user_id][] = $row->provider_key;
            });

        return $map;
    }

    /**
     * 회원의 특정 제공자 연결을 찾습니다.
     *
     * @param  int  $userId  회원 ID
     * @param  string  $providerKey  제공자 키
     * @return SocialAccount|null 연결, 없으면 null
     */
    public function findForUserAndProvider(int $userId, string $providerKey): ?SocialAccount
    {
        return SocialAccount::query()->where('user_id', $userId)->where('provider_key', $providerKey)->first();
    }

    /**
     * 연결 행의 값을 바꿉니다.
     *
     * @param  SocialAccount  $account  연결
     * @param  array<string, mixed>  $values  컬럼 값
     * @return void 반환값 없음
     */
    public function update(SocialAccount $account, array $values): void
    {
        $account->forceFill($values)->save();
    }

    /**
     * 연결 1건을 지웁니다.
     *
     * @param  SocialAccount  $account  연결
     * @return void 반환값 없음
     */
    public function delete(SocialAccount $account): void
    {
        $account->delete();
    }

    /**
     * 제공자에 연결된 회원 수를 반환합니다.
     *
     * @param  string  $providerKey  제공자 키
     * @return int 연결 수
     */
    public function countForProvider(string $providerKey): int
    {
        return SocialAccount::query()->where('provider_key', $providerKey)->count();
    }

    /**
     * 제공자별 연결 수를 한 번의 쿼리로 반환합니다.
     *
     * @return array<string, int> 제공자 키 => 연결 수
     */
    public function countsByProvider(): array
    {
        return SocialAccount::query()
            ->selectRaw('provider_key, COUNT(*) as aggregate')
            ->groupBy('provider_key')
            ->pluck('aggregate', 'provider_key')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * 제공자별 「이 제공자로만 로그인하는 회원」(비밀번호 없음 + 연결 1개) 수를 반환합니다.
     *
     * @return array<string, int> 제공자 키 => 회원 수
     */
    public function socialOnlyCountsByProvider(): array
    {
        $accounts = (new SocialAccount)->getTable();
        $users = (new User)->getTable();

        return SocialAccount::query()
            ->selectRaw('provider_key, COUNT(*) as aggregate')
            ->whereIn('user_id', function ($query) use ($users) {
                $query->select('id')->from($users)->whereNull('password');
            })
            ->whereIn('user_id', function ($query) use ($accounts) {
                $query->select('user_id')->from($accounts)->groupBy('user_id')->havingRaw('COUNT(*) = 1');
            })
            ->groupBy('provider_key')
            ->pluck('aggregate', 'provider_key')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * 연결이 하나 이상 있는 회원 수와 그중 비밀번호가 없는 회원 수를 반환합니다 (진단 화면).
     *
     * @return array{linked_users: int, passwordless_users: int} 회원 수
     */
    public function linkedUserCounts(): array
    {
        $users = (new User)->getTable();
        $linked = SocialAccount::query()->distinct()->count('user_id');
        $passwordless = SocialAccount::query()
            ->whereIn('user_id', function ($query) use ($users) {
                $query->select('id')->from($users)->whereNull('password');
            })
            ->distinct()
            ->count('user_id');

        return ['linked_users' => (int) $linked, 'passwordless_users' => (int) $passwordless];
    }

    /**
     * 원본 프로필 보존 기한이 지난 행의 원본을 비웁니다.
     *
     * @param  bool  $dryRun  true 면 세기만
     * @return int 대상 행 수
     */
    public function clearExpiredProfileRaw(bool $dryRun = false): int
    {
        $query = SocialAccount::query()->whereNotNull('profile_raw_expires_at')->where('profile_raw_expires_at', '<', now());

        if ($dryRun) {
            return $query->count();
        }

        return $query->update(['profile_raw' => null, 'profile_raw_expires_at' => null]);
    }

    /**
     * 그 제공자에 연결된 회원 ID 서브쿼리를 만듭니다 (관리자 회원 목록 「가입경로」 확장 필터용).
     *
     * `(provider_key, provider_user_id)` 유니크 인덱스의 앞 열을 탄다. 회원당 제공자 연결은 하나라 중복이 없다.
     *
     * @param  string  $providerKey  제공자 키
     * @return QueryBuilder user_id 한 열을 고르는 서브쿼리
     */
    public function userIdsLinkedToProviderQuery(string $providerKey): QueryBuilder
    {
        return SocialAccount::query()->select('user_id')->where('provider_key', $providerKey)->toBase();
    }
}
