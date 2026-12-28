<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Http\Traits\ApiResponse;
use App\Services\ProfileService;

class ProfileController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ProfileService $profileService) {}

      public function show()
    {
        $user = $this->profileService->getProfile();

        return $this->success(
            new ProfileResource($user),
            'Profile retrieved successfully'
        );
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $this->profileService->update(
            $request->user(),
            $request->validated()
        );

        return $this->success(
            (new ProfileResource($user))->resolve($request),
            'Profile updated successfully.'
        );
    }
}
