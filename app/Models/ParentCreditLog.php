<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentCreditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'amount',
        'credits_before',
        'credits_after',
    ];

    protected $table = 'add_on_credit_logs';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
