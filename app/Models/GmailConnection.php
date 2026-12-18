<?php

namespace App\Models;

use App\Attributes\Casts;
use App\Concerns\HasCastsAttribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'gmail_email',
    'access_token',
    'refresh_token',
    'access_token_expires_at',
    'history_id',
    'watch_expires_at',
    'sync_status',
    'sync_error',
    'last_synced_at',
])]
#[Casts([
    'access_token' => 'encrypted',
    'refresh_token' => 'encrypted',
    'access_token_expires_at' => 'datetime',
    'watch_expires_at' => 'datetime',
    'last_synced_at' => 'datetime',
])]
class GmailConnection extends Model
{
    use HasCastsAttribute;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<GmailMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(GmailMessage::class);
    }
}
