<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('admin.health', function (User $user) {
    return $user->isSuperAdmin();
});

Broadcast::channel('users.{userId}.notifications', function (User $user, int $userId) {
    return $user->id === $userId;
});

Broadcast::channel('users.{userId}.mailbox', function (User $user, int $userId) {
    return $user->id === $userId;
});
