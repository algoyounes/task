<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Profile\ShowProfileRequest;
use FansApi\Common\Services\Profile\ProfileService;
use Illuminate\Http\JsonResponse;

class ShowProfileController
{
    public function __construct(private ProfileService $profileService)
    {
    }

    public function __invoke(ShowProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->findByUsername($request->getUsername());

        if ($profile === null) {
            return response()->json(['error' => 'Profile not found'], 404);
        }

        return response()->json([
            'username' => $profile->getUsername(),
            'account_id' => $profile->getAccountId(),
            'likes' => $profile->getLikes(),
            'last_refreshed_at' => $profile->getLastRefreshedAt()?->toDateTimeString(),
            'rows' => $this->profileService->countByUsername($profile->getUsername()),
            'payload' => $profile->getPayload(),
        ]);
    }
}
