<?php

namespace App\Console\Commands\Analytics;

use App\Analytics\AnalyticsConfig;
use App\Console\Commands\Traits\LocalizesDescription;
use App\Extension\HookManager;
use App\Services\Analytics\RealtimeService;
use Illuminate\Console\Command;

/**
 * 현재 접속자 현황 브로드캐스트 커맨드
 *
 * 실시간 화면이 30초마다 서버에 묻는 대신, 서버가 밀어 주는 길입니다. 브로드캐스트가
 * 설정되지 않은 사이트에서는 스케줄이 등록되지 않고 화면이 폴링으로 돕니다.
 *
 * 주소는 담지 않습니다 — 브로드캐스트는 채널을 듣는 모든 연결에 같은 내용이 가므로,
 * 개인정보 권한에 따라 다르게 보낼 수 없습니다.
 *
 * @example php artisan analytics:broadcast-realtime
 */
class BroadcastRealtimeCommand extends Command
{
    use LocalizesDescription;

    /** 방송 요청에서 값 밖(채널·이벤트 이름 등)이 차지하는 몫으로 남겨 두는 바이트 */
    private const ENVELOPE_BYTES = 1_000;

    /**
     * 커맨드 이름 및 시그니처
     *
     * @var string
     */
    protected $signature = 'analytics:broadcast-realtime';

    /**
     * 커맨드 실행
     *
     * @param  RealtimeService  $service  현재 접속자 서비스
     * @return int 종료 코드
     */
    public function handle(RealtimeService $service): int
    {
        $snapshot = $service->snapshot(AnalyticsConfig::fromSettings(), ['include_ip' => false]);

        HookManager::broadcast('core.admin.analytics', 'analytics.realtime.updated', $this->fitRequestLimit([
            'type' => 'realtime',
            'data' => $snapshot,
        ]));

        $this->info(__('analytics.console.broadcast_realtime.done', ['count' => $snapshot['count']]));

        return self::SUCCESS;
    }

    /**
     * 방송 값이 실시간 서버의 요청 크기 한도에 들도록 접속자 목록의 뒤쪽(오래된 쪽)을 덜어 냅니다.
     *
     * 한도(기본 10,000바이트)를 넘으면 서버가 「Payload too large」로 거절해, 접속자가 많은 동안 30초마다 실패 작업이 쌓이고
     * 화면이 방송을 받지 못한다. 값은 요청 본문에 JSON 문자열로 한 번 더 싸이므로 그 크기로 잰다. 접속자 수(`count`)는 그대로다.
     *
     * @param  array{type: string, data: array<string, mixed>}  $payload  방송 값
     * @return array{type: string, data: array<string, mixed>} 한도에 드는 방송 값
     */
    private function fitRequestLimit(array $payload): array
    {
        $limit = (int) min(
            (int) config('reverb.servers.reverb.max_request_size', 10_000),
            (int) config('reverb.apps.apps.0.max_message_size', 10_000),
        ) - self::ENVELOPE_BYTES;

        while ($payload['data']['visitors'] !== [] && strlen((string) json_encode((string) json_encode($payload))) > $limit) {
            array_pop($payload['data']['visitors']);
        }

        return $payload;
    }
}
