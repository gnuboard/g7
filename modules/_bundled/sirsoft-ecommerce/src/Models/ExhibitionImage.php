<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Support\AssetUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Sirsoft\Ecommerce\Models\Concerns\HasDirectAssetUrl;

/**
 * 기획전 이미지 모델
 *
 * 칸 구성은 분류 이미지와 같다. 자리(collection)는 thumbnail(목록 카드)·banner_pc·banner_mobile(상세 배너)·
 * section_pc·section_mobile(이미지 구역)이고 자리마다 1장이다.
 */
class ExhibitionImage extends Model
{
    use HasDirectAssetUrl;
    use SoftDeletes;

    /** 기획전 자체 이미지 자리 */
    public const EXHIBITION_COLLECTIONS = ['thumbnail', 'banner_pc', 'banner_mobile'];

    /** 이미지 구역 자리 */
    public const SECTION_COLLECTIONS = ['section_pc', 'section_mobile'];

    protected $table = 'ecommerce_exhibition_images';

    protected $fillable = [
        'exhibition_id',
        'exhibition_section_id',
        'section_key',
        'temp_key',
        'hash',
        'original_filename',
        'stored_filename',
        'disk',
        'path',
        'mime_type',
        'file_size',
        'width',
        'height',
        'alt_text',
        'collection',
        'sort_order',
        'created_by',
    ];

    protected $casts = [
        'exhibition_id' => 'integer',
        'exhibition_section_id' => 'integer',
        'alt_text' => 'array',
        'sort_order' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'file_size' => 'integer',
    ];

    /**
     * 모델 부팅 — 생성 때 URL 용 해시를 만든다.
     *
     * @return void 반환값 없음
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->hash)) {
                do {
                    $hash = substr(bin2hex(random_bytes(6)), 0, 12);
                } while (self::withTrashed()->where('hash', $hash)->exists());
                $model->hash = $hash;
            }
        });
    }

    /**
     * 소속 기획전 관계
     *
     * @return BelongsTo 기획전
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class, 'exhibition_id');
    }

    /**
     * hash 기반 기획전 이미지 서빙 API URL (직접 URL 불가 시 폴백).
     *
     * @return string `/api/modules/sirsoft-ecommerce/exhibition-image/{hash}` 형식 URL
     */
    protected function apiDownloadUrl(): string
    {
        return AssetUrl::basePrefix().'/api/modules/sirsoft-ecommerce/exhibition-image/'.$this->hash;
    }
}
