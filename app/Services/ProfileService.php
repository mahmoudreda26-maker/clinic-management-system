<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProfileService
{


    public function getProfile(): User
    {
        $user = Auth::user();

        return $user->load('clinic');
    }
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            foreach (['name', 'email', 'national_id'] as $field) {
                if (array_key_exists($field, $data)) {
                    $user->{$field} = $data[$field];
                }
            }

            if (isset($data['password'])) {
                $user->password = Hash::make($data['password']);
            }

            $user->save();

            return $user->refresh();
        });
    }
}
