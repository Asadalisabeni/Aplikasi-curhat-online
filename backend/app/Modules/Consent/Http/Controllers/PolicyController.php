<?php

declare(strict_types=1);

namespace App\Modules\Consent\Http\Controllers;

use App\Modules\Consent\Contracts\ConsentRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PolicyController
{
    public function __invoke(Request $request, ConsentRegistry $registry): JsonResponse
    {
        $data = $request->validate(['country' => ['required', 'string', 'size:2']]);

        return new JsonResponse([
            'data' => $registry->currentDocuments($data['country'], app()->getLocale()),
        ]);
    }
}
