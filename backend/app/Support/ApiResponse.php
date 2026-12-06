<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiResponse
{
    public static function success(
        mixed $data = null,
        string $message = 'Operation successful.',
        int $status = 200
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        return response()->json($payload, $status);
    }

    /**
     * Format a paginator while transforming its items with a JsonResource
     * and preserving standard Laravel paginator keys under `data`.
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        string $resourceClass,
        string $message = 'Records retrieved successfully.'
    ): JsonResponse {
        $paginator->setCollection(
            $paginator->getCollection()->map(
                /** @var class-string<JsonResource> $resourceClass */
                fn ($item) => (new $resourceClass($item))->resolve()
            )
        );

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $paginator,
        ]);
    }

    public static function error(
        string $message,
        int $status = 400,
        array $errors = []
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }
}

