<?php

namespace App\Extensions\AiVideoPro\System\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserGeminiOmniAudio extends Model
{
    use SoftDeletes;

    protected $table = 'user_gemini_omni_audio';

    protected $fillable = [
        'user_id',
        'kie_audio_id',
        'preset_voice',
        'name',
        'voice_description',
        'example_dialogue',
        'status',
        'fail_msg',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
