<?php

namespace App\Models;

use App\Attributes\Casts;
use App\Concerns\HasCastsAttribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'gmail_connection_id',
    'gmail_message_id',
    'thread_id',
    'from_name',
    'from_address',
    'subject',
    'html_body',
    'received_at',
    'read_at',
])]
#[Casts([
    'from_name' => 'encrypted',
    'from_address' => 'encrypted',
    'subject' => 'encrypted',
    'html_body' => 'encrypted',
    'received_at' => 'datetime',
    'read_at' => 'datetime',
])]
class GmailMessage extends Model
{
    use HasCastsAttribute;

    /** @return BelongsTo<GmailConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(GmailConnection::class, 'gmail_connection_id');
    }
}
