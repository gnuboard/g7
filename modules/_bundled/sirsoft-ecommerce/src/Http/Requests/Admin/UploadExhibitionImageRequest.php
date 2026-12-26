<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;

/**
 * 기획전 이미지 업로드 요청
 *
 * 자리(collection) 마다 1장이다. 새 기획전은 `temp_key`(UUID), 이미지 구역은 `section_key`(기존 구역은 ID, 새 구역은 폼의 임시 열쇠).
 */
class UploadExhibitionImageRequest extends FormRequest
{
    /**
     * 권한은 라우트의 permission 미들웨어가 확인합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $collections = [...ExhibitionImage::EXHIBITION_COLLECTIONS, ...ExhibitionImage::SECTION_COLLECTIONS];
        $rules = [
            'file' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:10240'],
            'collection' => ['required', 'string', Rule::in($collections)],
            'exhibition_id' => ['nullable', 'integer', Rule::exists(Exhibition::class, 'id')],
            'temp_key' => ['nullable', 'required_without:exhibition_id', 'string', 'uuid'],
            'section_key' => ['nullable', 'required_if:collection,section_pc,section_mobile', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition-image.upload_validation_rules', $rules, $this);
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.exhibition.attributes.'.$key);

        return [
            'file' => $a('image_file'),
            'collection' => $a('image_slot'),
            'exhibition_id' => $a('exhibition'),
            'temp_key' => $a('image_temp_key'),
            'section_key' => $a('section_key'),
        ];
    }
}
