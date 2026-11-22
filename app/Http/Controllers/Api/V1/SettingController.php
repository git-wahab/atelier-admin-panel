<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\PublicSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => PublicSettings::payload()]);
    }
}
