<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use Illuminate\Database\Eloquent\Model;
use Modules\Sirsoft\Ecommerce\Enums\GradeChangeReason;

/**
 * 회원 등급 변경 이력 모델 (탈퇴 시 파기)
 *
 * 등급 이름은 바뀌거나 지워질 수 있어 변경 때의 이름을 함께 동결한다.
 */
class UserGradeHistory extends Model
{
    protected $table = 'ecommerce_user_grade_histories';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'from_grade_id',
        'to_grade_id',
        'from_grade_name',
        'to_grade_name',
        'reason_type',
        'reason',
        'actor_id',
        'metrics',
        'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'from_grade_id' => 'integer',
        'to_grade_id' => 'integer',
        'from_grade_name' => AsUnicodeJson::class,
        'to_grade_name' => AsUnicodeJson::class,
        'reason_type' => GradeChangeReason::class,
        'actor_id' => 'integer',
        'metrics' => 'array',
    ];
}
