<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AiOverviewController extends Controller
{
    public function generateOverview(Request $request)
    {
        $contextData = $request->input('data'); 

        $apiKey = env('GEMINI_API_KEY');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key={$apiKey}";

        // Tembak ke server Google Gemini
        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($url, [
            'contents' => [
                [
                    'parts' => [
                        ['text' => "Buatkan AI Overview singkat (maksimal 3 kalimat) bergaya santai untuk data komunitas kucing berikut: " . $contextData]
                    ]
                ]
            ]
        ]);

        if ($response->successful()) {
            $result = $response->json();
            $aiText = $result['candidates'][0]['content']['parts'][0]['text'] ?? 'Gagal memproses data.';
            
            return response()->json([
                'status' => 'success',
                'data' => [
                    'ai_overview' => $aiText
                ]
            ]);
        }

        return response()->json(['status' => 'error', 'message' => 'Gagal terhubung ke Gemini API'], 500);
    }
}