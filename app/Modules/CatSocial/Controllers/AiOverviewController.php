<?php

namespace App\Modules\CatSocial\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class AiOverviewController extends Controller
{
    /**
     * POST /api/v1/ai-overview
     */
    public function generateOverview(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'data' => ['required', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Data konteks AI Overview tidak valid.',
                422,
                'VALIDATION_ERROR',
                $validator->errors()
            );
        }

        $apiKey = (string) config('services.gemini.api_key', '');
        if ($apiKey === '') {
            return ApiResponse::error(
                'Konfigurasi Gemini API belum tersedia.',
                503,
                'AI_SERVICE_UNAVAILABLE'
            );
        }

        $model = (string) config('services.gemini.model', 'gemini-1.5-flash');
        $contextData = (string) $validator->validated()['data'];
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                ])
                ->post($url, [
                    'contents' => [
                        [
                            'parts' => [
                                [
                                    'text' => 'Buatkan AI Overview singkat (maksimal 3 kalimat) bergaya santai untuk data komunitas kucing berikut: ' . $contextData,
                                ],
                            ],
                        ],
                    ],
                ]);
        } catch (ConnectionException) {
            return ApiResponse::error(
                'Gagal terhubung ke Gemini API.',
                502,
                'AI_UPSTREAM_ERROR'
            );
        }

        if ($response->successful()) {
            $result = $response->json();
            $aiText = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;

            if (!is_string($aiText) || trim($aiText) === '') {
                return ApiResponse::error(
                    'Respons dari Gemini API tidak valid.',
                    502,
                    'AI_INVALID_RESPONSE'
                );
            }

            return ApiResponse::success([
                'ai_overview' => trim($aiText),
            ], 'AI Overview berhasil dibuat.');
        }

        return ApiResponse::error(
            'Gagal terhubung ke Gemini API.',
            502,
            'AI_UPSTREAM_ERROR'
        );
    }
}
