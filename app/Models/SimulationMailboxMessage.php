<?php

namespace App\Models;

use App\Attributes\Casts;
use App\Concerns\HasCastsAttribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'from_name', 'from_address', 'subject', 'html_body', 'action_url', 'read_at'])]
#[Casts([
    'read_at' => 'datetime',
])]
class SimulationMailboxMessage extends Model
{
    use HasCastsAttribute;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
