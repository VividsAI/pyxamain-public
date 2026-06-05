<?php

namespace App\Extensions\AiVideoPro\System\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserFall extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'user_fall';

    protected $fillable = [
        'user_id',
        'is_demo',
        'prompt',
        'prompt_image_url',
        'status',
        'fail_msg',
        'request_id',
        'response_url',
        'model',
        'model_credit_cost',
        'video_credits_restored_at',
        'generation_options',
        'video_url',
    ];

    protected $casts = [
        'model_credit_cost' => 'integer',
        'video_credits_restored_at' => 'datetime',
        'generation_options' => 'array',
    ];

    // required for listing videos in documents page
    public function isFavoriteDoc(): false
    {
        return false;
    }

    /**
     * Sum of video credits recorded on `user_fall` rows that were never refunded (`video_credits_restored_at`
     * is only set when a failed generation restores credits to the user).
     */
    public static function getTotalCreditUsedByUserId(int $userId): int
    {
        return (int) self::query()
            ->where('user_id', $userId)
            ->whereNull('video_credits_restored_at')
            ->where('status', 'complete')
            ->sum('model_credit_cost');
    }

}
