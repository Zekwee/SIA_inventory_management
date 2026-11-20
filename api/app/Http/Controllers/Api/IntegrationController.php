<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SupplyApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

class IntegrationController extends Controller
{
    public function supplyProducts(Request $request, SupplyApiService $supply): JsonResponse
    {
        $query = $request->validate([
            'q' => ['sometimes', 'string', 'max:200'],
            'max' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'offset' => ['sometimes', 'integer', 'min:0'],
        ]);

        try {
            return response()->json($supply->products($query));
        } catch (RequestException $e) {
            report($e);

            return response()->json(['message' => 'Supply service request failed.'], 502);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'Supply service is not configured.'], 503);
        }
    }
}
