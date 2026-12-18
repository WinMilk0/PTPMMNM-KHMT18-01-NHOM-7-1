<?php

namespace App\Policies;

use App\Models\Stream;
use App\Models\User;

class StreamPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('streamer');
    }

    public function update(User $user, Stream $stream): bool
    {
        return $user->hasRole('streamer') && $stream->owner_id === $user->id;
    }
}
