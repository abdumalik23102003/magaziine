<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\AdminOnlyByDefault;
use App\Support\Staff;

/** Kuryerlarni admin va moderator boshqaradi. Operator, mijoz va hamkor ko'rmaydi. */
class CourierPolicy
{
    use AdminOnlyByDefault;

    public function viewAny(User $user): bool
    {
        return Staff::isModerator($user);
    }

    public function view(User $user, mixed $record = null): bool
    {
        return Staff::isModerator($user);
    }

    public function create(User $user): bool
    {
        return Staff::isModerator($user);
    }

    public function update(User $user, mixed $record = null): bool
    {
        return Staff::isModerator($user);
    }

    public function delete(User $user, mixed $record = null): bool
    {
        return Staff::isModerator($user);
    }
}
