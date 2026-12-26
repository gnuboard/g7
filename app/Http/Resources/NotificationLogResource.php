<?php

namespace App\Http\Resources;

use App\Support\SecretLinkMasker;
use Illuminate\Http\Request;

class NotificationLogResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getValue('id'),
            'channel' => $this->getValue('channel'),
            'notification_type' => $this->getValue('notification_type'),
            'extension_type' => $this->getValue('extension_type'),
            'extension_identifier' => $this->getValue('extension_identifier'),
            'recipient_user_id' => $this->getValue('recipient_user_id'),
            'recipient_identifier' => $this->getValue('recipient_identifier'),
            'recipient_name' => $this->getValue('recipient_name'),
            'sender_user_id' => $this->getValue('sender_user_id'),
            'sender' => $this->whenLoaded('senderUser', function () use ($request) {
                $user = $this->resource->senderUser;

                return $user ? [
                    'uuid' => $user->uuid,
                    ...$this->memberNameFields($user, $request),
                    'email' => $this->canExposeMemberEmail(null, $user->id) ? $user->email : null,
                ] : null;
            }),
            'recipient' => $this->whenLoaded('recipientUser', function () use ($request) {
                $user = $this->resource->recipientUser;

                return $user ? [
                    'uuid' => $user->uuid,
                    ...$this->memberNameFields($user, $request),
                    'email' => $this->canExposeMemberEmail(null, $user->id) ? $user->email : null,
                ] : null;
            }),
            // 기록할 때 이미 가리지만, 그 전에 원문으로 저장된 이력이 있어 내보낼 때도 가린다
            'subject' => SecretLinkMasker::mask($this->getValue('subject')),
            'body' => SecretLinkMasker::mask($this->getValue('body')),
            'status' => $this->getValue('status')?->value ?? $this->getValue('status'),
            'error_message' => $this->getValue('error_message'),
            'source' => $this->getValue('source'),
            'sent_at' => $this->formatDateTimeStringForUser($this->resource->sent_at),
            ...$this->formatTimestamps(),
            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 리소스별 능력 매핑을 반환합니다.
     *
     * @return array<string, string>
     */
    protected function abilityMap(): array
    {
        return [
            'can_delete' => 'core.notification-logs.delete',
        ];
    }
}
