<?php

namespace App\Http\Controllers;

use App\Services\DualAIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIController extends Controller
{
    public function __construct(private readonly DualAIService $ai) {}

    public function ownerFinance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ]);

        return response()->json($this->ai->queryOwnerFinance($data['question']));
    }

    public function diagnosisAssist(Request $request): JsonResponse
    {
        $data = $request->validate([
            'brand' => ['required', 'string', 'max:80'],
            'device_model' => ['required', 'string', 'max:120'],
            'symptoms' => ['required', 'string', 'max:1000'],
            'ic_code' => ['nullable', 'string', 'max:80'],
        ]);

        return response()->json($this->ai->assistDiagnosis(
            brand: $data['brand'],
            deviceModel: $data['device_model'],
            symptoms: $data['symptoms'],
            icCode: $data['ic_code'] ?? null,
        ));
    }

    public function translateCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'technical_notes' => ['required', 'string', 'max:1000'],
            'ticket_status_label' => ['nullable', 'string', 'max:80'],
        ]);

        return response()->json($this->ai->translateForCustomer(
            technicalNotes: $data['technical_notes'],
            ticketStatusLabel: $data['ticket_status_label'] ?? null,
        ));
    }
}
