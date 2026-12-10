<?php

namespace App\Services;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Fields\FieldSet;
use App\Fields\Types\PhoneType;
use App\Models\FieldDefinition;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 휴대폰 중복 금지 (환경설정 > 회원 > 회원 항목 > 휴대폰 > 중복 금지).
 *
 * 휴대폰은 회원 행(`users.mobile`)에 저장하는 코어 항목이라 항목 엔진의 값 테이블 중복 판정이 닿지 않는다. 이 서비스가
 * 그 자리를 맡는다 — 비교는 숫자만(`010-1234-5678` = `01012345678`, {@see PhoneType::uniqueKey()} 와 같은 식).
 *
 * 켜져 있을 때만 `users.mobile_unique_key` 를 채운다. unique 인덱스가 판정과 저장 사이의 동시 가입 경합까지 막는다.
 * 켤 때 기존 중복이 있으면 켜지 않는다(운영자가 먼저 정리한다). 끄면 키를 전부 비운다.
 *
 * @since 7.2.2
 */
class MobilePolicyService
{
    /** 휴대폰 중복 키의 unique 인덱스 이름 */
    public const UNIQUE_INDEX = 'uq_users_mobile_unique_key';

    /** 키 채우기·세기의 청크 크기 */
    private const CHUNK = 1000;

    /**
     * @param  UserRepositoryInterface  $users  회원 저장소
     * @param  FieldDefinitionRepositoryInterface  $definitions  항목 정의 저장소 (휴대폰 항목 켬·끔 조회)
     */
    public function __construct(
        private UserRepositoryInterface $users,
        private FieldDefinitionRepositoryInterface $definitions,
    ) {}

    /**
     * 항목 정의가 회원 휴대폰 항목인지 판정합니다.
     *
     * @param  FieldDefinition|null  $definition  항목 정의
     * @return bool 회원 휴대폰 항목이면 true
     */
    public static function isMobileDefinition(?FieldDefinition $definition): bool
    {
        return $definition !== null
            && $definition->field_set === FieldSet::CORE_USER
            && $definition->key === 'mobile'
            && $definition->storage === FieldDefinition::STORAGE_COLUMN;
    }

    /**
     * 중복 금지가 켜져 있는지 반환합니다.
     *
     * 회원을 저장할 때마다 불리는 자리라 항목 레지스트리를 거치지 않고 저장된 휴대폰 항목 행을 바로 읽는다. 레지스트리는
     * 집합 전체를 저장소의 요청·작업 단위 기억에 남기므로, 거치면 같은 요청·작업 안에서 뒤에 생긴 항목이 목록에 보이지 않고
     * 그 사이 다른 곳에서 바뀐 켬·끔도 놓친다. 켬·끔은 저장된 행에만 있다(선언만 있는 항목은 언제나 꺼짐).
     *
     * @return bool 켜져 있으면 true
     */
    public function uniqueEnabled(): bool
    {
        if (! $this->definitions->tableExists()) {
            return false;
        }

        $definition = $this->definitions->findByKey(FieldSet::CORE_USER, 'mobile');

        return self::isMobileDefinition($definition) && (bool) $definition->constraint('unique', false);
    }

    /**
     * 휴대폰 번호의 중복 키(숫자만)를 반환합니다.
     *
     * @param  mixed  $mobile  휴대폰 번호
     * @return string|null 키 (빈 값·숫자 없음이면 null)
     */
    public static function key(mixed $mobile): ?string
    {
        if (! is_scalar($mobile)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $mobile);

        return $digits === null || $digits === '' ? null : mb_substr($digits, 0, 32);
    }

    /**
     * 저장할 중복 키를 반환합니다 (꺼져 있으면 null).
     *
     * @param  mixed  $mobile  휴대폰 번호
     * @return string|null 저장할 키
     */
    public function storedKey(mixed $mobile): ?string
    {
        // 휴대폰이 비어 있으면 켬·끔과 관계없이 키가 없다 — 대부분의 회원 저장은 설정을 읽지 않고 끝난다
        $key = self::key($mobile);

        return $key !== null && $this->uniqueEnabled() ? $key : null;
    }

    /**
     * 다른 회원이 같은 번호를 쓰는지 판정합니다.
     *
     * @param  string  $mobile  휴대폰 번호
     * @param  User|null  $except  제외할 회원 (본인)
     * @return bool 다른 회원이 쓰면 true
     */
    public function taken(string $mobile, ?User $except = null): bool
    {
        $key = self::key($mobile);

        if ($key === null) {
            return false;
        }

        return $this->users->mobileUniqueKeyTaken($key, $except !== null && $except->exists ? (int) $except->getKey() : null);
    }

    /**
     * 같은 번호를 쓰는 회원 묶음 수(겹치는 키 수)를 셉니다.
     *
     * 저장된 표기가 제각각이라(하이픈·공백) DB 함수에 기대지 않고 청크로 읽어 PHP 에서 키를 계산한다.
     *
     * @return int 겹치는 키 수
     */
    public function duplicateCount(): int
    {
        $counts = [];

        $this->eachMobileRow(function (User $user) use (&$counts) {
            $key = self::key($user->mobile);
            if ($key !== null) {
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        });

        return count(array_filter($counts, fn (int $count) => $count > 1));
    }

    /**
     * 휴대폰이 있는 모든 회원의 중복 키를 채웁니다 (켤 때).
     *
     * @return int 채운 회원 수
     */
    public function fillKeys(): int
    {
        $filled = 0;

        $this->eachMobileRow(function (User $user) use (&$filled) {
            $key = self::key($user->mobile);
            if ($key !== null) {
                $this->users->updateMobileUniqueKey((int) $user->id, $key);
                $filled++;
            }
        });

        return $filled;
    }

    /**
     * 모든 회원의 중복 키를 비웁니다 (끌 때).
     *
     * @return int 비운 회원 수
     */
    public function clearKeys(): int
    {
        return $this->users->clearMobileUniqueKeys();
    }

    /**
     * 휴대폰이 있는 회원을 청크로 돌며 콜백을 부릅니다.
     *
     * @param  callable(User): void  $callback  회원마다 부를 함수
     * @return void 반환값 없음
     */
    private function eachMobileRow(callable $callback): void
    {
        $afterId = 0;

        do {
            $rows = $this->users->mobileRowsAfter($afterId, self::CHUNK);
            foreach ($rows as $row) {
                $callback($row);
                $afterId = (int) $row->id;
            }
        } while ($rows->count() === self::CHUNK);
    }

    /**
     * 휴대폰 중복 검증 예외를 만듭니다.
     *
     * @param  string  $attribute  오류를 붙일 칸
     * @return ValidationException 검증 예외
     */
    public function exception(string $attribute = 'mobile'): ValidationException
    {
        return ValidationException::withMessages([$attribute => [__('validation.auth.mobile.taken')]]);
    }

    /**
     * 저장 중에 난 예외가 휴대폰 중복 키 충돌이면 검증 예외로 바꿉니다.
     *
     * @param  Throwable  $e  저장 중 예외
     * @return ValidationException|null 휴대폰 중복이면 검증 예외, 아니면 null
     */
    public function duplicateFrom(Throwable $e): ?ValidationException
    {
        if ($e instanceof UniqueConstraintViolationException && str_contains($e->getMessage(), self::UNIQUE_INDEX)) {
            return $this->exception();
        }

        return null;
    }
}
