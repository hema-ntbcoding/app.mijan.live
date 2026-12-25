<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\UserDataResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HardResetController extends Controller
{
    public function __invoke(Request $request, UserDataResetService $service): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null, 401);

        return response()->json([
            'reset' => true,
            'deleted' => $service->reset($user),
        ]);
    }
}
