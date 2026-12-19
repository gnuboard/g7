<?php

namespace App\Exceptions;

use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\PhpBinaryResolver;

/**
 * 설치·업데이트에 필요한 공간이 모자랄 때의 예외 (F23~F26, 7.2.3).
 *
 * 공유 호스팅은 사이트 용량 한도(쿼터)에 걸려 쓰기가 실패하는데, 종전에는 그 실패가 「압축 파일을 열 수 없음」·「파일 복사 실패」 같은
 * 엉뚱한 문장으로 나왔다. 이 예외는 필요량·여유량·정리할 수 있는 임시 파일 용량과 먼저 확인할 명령을 한 문장으로 알린다.
 * 웹(실패 화면 `error.message`)과 콘솔(`update_failed`) 모두 이 문장이 그대로 보인다.
 */
class InsufficientDiskSpaceException extends \RuntimeException
{
    /**
     * @param  int|null  $requiredBytes  필요 바이트 (모르면 null)
     * @param  int|null  $freeBytes  여유 바이트 (모르면 null)
     * @param  string  $path  쓰려던 경로
     * @param  int|null  $reclaimableBytes  정리할 수 있는 임시 파일 용량 (모르면 null)
     * @param  \Throwable|null  $previous  원래 쓰기 실패 (있으면)
     */
    public function __construct(
        public readonly ?int $requiredBytes,
        public readonly ?int $freeBytes,
        public readonly string $path,
        public readonly ?int $reclaimableBytes = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct((string) __(self::MESSAGE_KEY, $this->messageParams()), 0, $previous);
    }

    /** 문구 키 */
    public const MESSAGE_KEY = 'common.errors.disk_space_insufficient';

    /**
     * 문구 자리값을 돌려줍니다 — API 오류 응답이 같은 문장을 요청 로캘로 다시 만들 때 쓴다.
     *
     * @return array{required: string, free: string, reclaimable: string, command: string} 자리값
     */
    public function messageParams(): array
    {
        return [
            'required' => $this->requiredBytes !== null ? DiskSpaceGuard::humanBytes($this->requiredBytes) : (string) __('common.unknown'),
            'free' => $this->freeBytes !== null ? DiskSpaceGuard::humanBytes($this->freeBytes) : (string) __('common.unknown'),
            'reclaimable' => $this->reclaimableBytes !== null ? DiskSpaceGuard::humanBytes($this->reclaimableBytes) : (string) __('common.unknown'),
            'command' => PhpBinaryResolver::artisanCommand('storage:prune-leftovers --dry-run --days=0'),
        ];
    }
}
