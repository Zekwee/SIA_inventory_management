<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SupplyApiService
{
    public function products(array $query = []): array
    {
        $url = rtrim((string) config('services.erp.supply.url'), '/');
        $token = (string) config('services.erp.supply.token');

        if ($url === '' || $token === '') {
            throw new RuntimeException('Supply API is not configured.');
        }

        return $this->client($url, $token)
            ->get('/integration/inventory/products', $query)
            ->throw()
            ->json();
    }

    private function client(string $url, string $token): PendingRequest
    {
        return Http::baseUrl($url)
            ->acceptJson()
            ->withToken($token)
            ->connectTimeout(5)
            ->timeout(15);
    }
}
