<?php

namespace App\Extensions\AiVideoPro\System\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserGeminiOmniCharacter extends Model
{
    use SoftDeletes;

    protected $table = 'user_gemini_omni_character';

    protected $fillable = [
        'user_id',
        'kie_character_id',
        'character_name',
        'descriptions',
        'image_url',
        'audio_ids',
        'status',
        'fail_msg',
    ];

    protected $casts = [
        'audio_ids' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
