<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserManagementService
{

    public function getAllUsers()
    {
        return User::where('clinic_id', auth()->user()->clinic_id)
            ->with('clinic')
            ->paginate(10);
    }


    public function getUserById(string $id)
    {
        return User::where('clinic_id', auth()->user()->clinic_id)
            ->with('clinic')
            ->findOrFail($id);
    }


    public function createUser(array $userData)
    {
        unset($userData['clinic_id']);

        $userData['clinic_id'] = auth()->user()->clinic_id;

        $userData['password'] = Hash::make($userData['password']);

        return User::create($userData)->load('clinic');
    }


    public function updateUser(string $userId, array $userData)
    {
        $user = User::where('clinic_id', auth()->user()->clinic_id)
            ->findOrFail($userId);

        unset($userData['clinic_id']);

        if (!empty($userData['password'])) {
            $userData['password'] = Hash::make($userData['password']);
        } else {
            unset($userData['password']);
        }

        $user->update($userData);

        return $user->load('clinic');
    }


    public function deleteUser(string $userId)
    {
        $user = User::where('clinic_id', auth()->user()->clinic_id)
            ->findOrFail($userId);

        return $user->delete();
    }

    public function getDoctor()
    {
        return User::query()
            ->where('clinic_id', auth()->user()->clinic_id)
            ->where('role', 'doctor')
            ->with('clinic')
            ->paginate(10);
    }
}
