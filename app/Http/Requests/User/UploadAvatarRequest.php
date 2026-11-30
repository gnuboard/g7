<?php

namespace App\Http\Requests\User;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 아바타 업로드 요청 클래스
 *
 * 프로필 이미지 업로드 시 사용되는 validation 규칙을 정의합니다.
 */
class UploadAvatarRequest extends FormRequest
{
    /**
     * 최대 파일 크기 기본값 (KB) — 환경설정 > 회원 > 프로필 이미지의 「최대 용량」이 없을 때 (7.2.2 부터 설정값)
     */
    public const DEFAULT_MAX_FILE_SIZE = 2048;

    /** 최대 용량 설정 범위 (KB) */
    public const MIN_SIZE_SETTING = 64;

    public const MAX_SIZE_SETTING = 10240;

    /**
     * 허용되는 MIME 타입 목록
     */
    public const ALLOWED_MIMES = ['jpeg', 'png', 'gif', 'webp'];

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'avatar' => [
                'required',
                'image',
                'mimes:'.implode(',', self::ALLOWED_MIMES),
                'max:'.self::maxFileSizeKb(),
            ],
        ];

        return HookManager::applyFiltersWithLegacyName(
            'core.user.upload_avatar_validation_rules',
            'core.user.upload_avatar_rules',
            $rules);
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => __('user.validation.avatar_required'),
            'avatar.image' => __('user.validation.avatar_image'),
            'avatar.mimes' => __('user.validation.avatar_mimes'),
            'avatar.max' => __('user.validation.avatar_max', ['size' => self::humanSize(self::maxFileSizeKb())]),
        ];
    }

    /**
     * 프로필 이미지 최대 용량(KB)을 반환합니다 — 환경설정 > 회원 > 프로필 이미지 > 최대 용량.
     *
     * @return int 최대 용량 (KB, 64~10240)
     */
    public static function maxFileSizeKb(): int
    {
        $value = g7_core_settings('member.avatar_max_size_kb', self::DEFAULT_MAX_FILE_SIZE);
        $value = is_numeric($value) ? (int) $value : self::DEFAULT_MAX_FILE_SIZE;

        return max(self::MIN_SIZE_SETTING, min(self::MAX_SIZE_SETTING, $value));
    }

    /**
     * 프로필 이미지 전용 가로·세로 상한을 반환합니다 (0 인 축은 업로드 설정의 전역 상한을 따른다).
     *
     * @return array{width: int, height: int}|null 상한 (둘 다 0 이면 null — 전역 상한)
     */
    public static function resizeBounds(): ?array
    {
        $width = max(0, (int) g7_core_settings('member.avatar_max_width', 0));
        $height = max(0, (int) g7_core_settings('member.avatar_max_height', 0));

        return ($width > 0 || $height > 0) ? ['width' => $width, 'height' => $height] : null;
    }

    /**
     * KB 값을 사람이 읽는 단위로 바꿉니다 (1024KB 이상이면 MB).
     *
     * @param  int  $kb  용량 (KB)
     * @return string 표시 문자열 (예: 512KB, 2MB, 1.5MB)
     */
    public static function humanSize(int $kb): string
    {
        if ($kb < 1024) {
            return $kb.'KB';
        }

        $mb = round($kb / 1024, 1);

        return (fmod($mb, 1.0) === 0.0 ? (string) (int) $mb : (string) $mb).'MB';
    }
}
