<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RecentSearchKey extends Model
{
    use HasFactory;

    public const MAX_KEYWORD_LENGTH = 500;

    protected $fillable = ['user_id', 'keyword'];

    protected static function booted(): void
    {
        static::saving(static function (self $entry): void {
            if (is_string($entry->keyword)) {
                $entry->keyword = Str::limit(trim($entry->keyword), self::MAX_KEYWORD_LENGTH, '');
            }
        });
    }

    // user for key
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
