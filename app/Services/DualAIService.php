<?php

namespace App\Services;

use App\Enums\AIProvider;
use App\Models\AIResponseCache;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Dual-AI Hybrid Service: Ollama Lokal (Node 1) & Google Gemini Cloud tersanitasi + local cache.
 */
class DualAIService
{
    public function __construct(
        private readonly AccountingLedgerService $ledger = new AccountingLedgerService(),
    ) {}

    private function hashPrompt(AIProvider $provider, string $taskType, string $sanitizedPrompt): string
    {
        return hash('sha256', "{$provider->value}:{$taskType}:{$sanitizedPrompt}");
    }

    private function getCache(string $promptHash): ?AIResponseCache
    {
        $entry = AIResponseCache::query()->where('prompt_hash', $promptHash)->first();
        if (! $entry) {
            return null;
        }
        if ($entry->expires_at !== null && $entry->expires_at->isPast()) {
            return null;
        }
        $entry->increment('hit_count');

        return $entry->fresh();
    }

    private function saveCache(
        string $promptHash,
        AIProvider $provider,
        string $taskType,
        string $sanitizedPrompt,
        string $responseText,
        int $ttlHours = 168,
    ): AIResponseCache {
        return AIResponseCache::query()->updateOrCreate(
            ['prompt_hash' => $promptHash],
            [
                'ai_provider' => $provider,
                'task_type' => $taskType,
                'sanitized_prompt' => $sanitizedPrompt,
                'response_text' => $responseText,
                'hit_count' => 0,
                'expires_at' => now()->addHours($ttlHours),
            ]
        );
    }

    public function isOllamaOnline(): bool
    {
        try {
            $url = rtrim((string) config('synchtech.ollama_base_url'), '/').'/api/tags';

            return Http::timeout(2)->get($url)->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        return [
            'ollama_status' => $this->isOllamaOnline() ? 'ONLINE' : 'STANDBY',
            'ollama_model' => config('synchtech.ollama_model'),
            'gemini_configured' => trim((string) config('synchtech.gemini_api_key')) !== '',
            'gemini_model' => config('synchtech.gemini_model'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildFinanceSnapshot(): array
    {
        $inc = $this->ledger->getIncomeStatement();
        $cf = $this->ledger->getCashFlowReport();
        $bs = $this->ledger->getBalanceSheet();

        return [
            'total_revenue' => $inc['total_revenue'],
            'total_cogs' => $inc['total_cogs'],
            'gross_profit' => $inc['gross_profit'],
            'total_operating_expense' => $inc['total_operating_expense'],
            'net_profit' => $inc['net_profit'],
            'net_cash_flow' => $cf['net_cash_flow'],
            'total_assets' => $bs['total_assets'],
            'total_liabilities' => $bs['total_liabilities'],
            'balance_sheet_balanced' => $bs['is_balanced'] ? 'YA' : 'TIDAK',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function queryOwnerFinance(string $question): array
    {
        $metrics = $this->buildFinanceSnapshot();

        if (! $this->isOllamaOnline()) {
            $fallback = sprintf(
                'AI Lokal (Ollama) sedang STANDBY (Node 1 tidak terjangkau). Ringkasan deterministik saat ini: Pendapatan %s, HPP %s, Beban Operasional %s, Laba Bersih %s, Arus Kas Bersih %s.',
                Money::formatRp($metrics['total_revenue']),
                Money::formatRp($metrics['total_cogs']),
                Money::formatRp($metrics['total_operating_expense']),
                Money::formatRp($metrics['net_profit']),
                Money::formatRp($metrics['net_cash_flow']),
            );

            return [
                'provider' => AIProvider::OLLAMA->value,
                'status' => 'STANDBY',
                'answer' => $fallback,
                'metrics_snapshot' => $metrics,
                'cached' => false,
            ];
        }

        $contextLines = [];
        foreach ($metrics as $key => $val) {
            $contextLines[] = "- {$key}: {$val}";
        }
        $prompt = "Anda adalah analis keuangan internal SynchTech Solution. Jawab singkat dalam bahasa Indonesia HANYA berdasarkan angka resmi berikut:\n"
            .implode("\n", $contextLines)
            ."\nPertanyaan Owner: {$question}";

        try {
            $url = rtrim((string) config('synchtech.ollama_base_url'), '/').'/api/generate';
            $response = Http::timeout(30)->post($url, [
                'model' => config('synchtech.ollama_model'),
                'prompt' => $prompt,
                'stream' => false,
            ]);
            $response->throw();
            $answer = trim((string) ($response->json('response') ?? '')) ?: 'Tidak ada jawaban dari model lokal.';

            return [
                'provider' => AIProvider::OLLAMA->value,
                'status' => 'OK',
                'answer' => $answer,
                'metrics_snapshot' => $metrics,
                'cached' => false,
            ];
        } catch (Throwable $e) {
            return [
                'provider' => AIProvider::OLLAMA->value,
                'status' => 'STANDBY',
                'answer' => 'Gagal menghubungi Ollama lokal ('.$e->getMessage().'). Gunakan ringkasan metrik deterministik.',
                'metrics_snapshot' => $metrics,
                'cached' => false,
            ];
        }
    }

    /**
     * @param  list<string>  $extraRedactions
     * @return array<string, mixed>
     */
    private function callGeminiCached(
        string $taskType,
        string $rawPrompt,
        string $instructionPrefix,
        array $extraRedactions = [],
    ): array {
        $sanitized = PIISanitizer::sanitize($rawPrompt, $extraRedactions);
        $hash = $this->hashPrompt(AIProvider::GEMINI, $taskType, $sanitized);

        $cached = $this->getCache($hash);
        if ($cached) {
            return [
                'provider' => AIProvider::GEMINI->value,
                'task_type' => $taskType,
                'sanitized_prompt' => $sanitized,
                'response_text' => $cached->response_text,
                'cached' => true,
                'hit_count' => (int) $cached->hit_count,
            ];
        }

        $apiKey = trim((string) config('synchtech.gemini_api_key'));
        if ($apiKey === '') {
            return [
                'provider' => AIProvider::GEMINI->value,
                'task_type' => $taskType,
                'sanitized_prompt' => $sanitized,
                'response_text' => '[Gemini API belum dikonfigurasi] Prompt telah disanitasi aman. Tambahkan GEMINI_API_KEY di .env untuk mengaktifkan asisten cloud.',
                'cached' => false,
                'hit_count' => 0,
            ];
        }

        $model = config('synchtech.gemini_model', 'gemini-2.5-flash-lite');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $response = Http::timeout(20)->post($url, [
            'contents' => [
                [
                    'parts' => [
                        ['text' => "{$instructionPrefix}\n\nData teknis tersanitasi:\n{$sanitized}"],
                    ],
                ],
            ],
        ]);
        $response->throw();

        $text = trim((string) ($response->json('candidates.0.content.parts.0.text') ?? '')) ?: 'Tidak ada respons dari Gemini.';
        $saved = $this->saveCache($hash, AIProvider::GEMINI, $taskType, $sanitized, $text);

        return [
            'provider' => AIProvider::GEMINI->value,
            'task_type' => $taskType,
            'sanitized_prompt' => $sanitized,
            'response_text' => $saved->response_text,
            'cached' => false,
            'hit_count' => (int) $saved->hit_count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function assistDiagnosis(string $brand, string $deviceModel, string $symptoms, ?string $icCode = null): array
    {
        $raw = "Perangkat: {$brand} {$deviceModel}\nGejala: {$symptoms}\nKode IC: ".($icCode ?: '-');
        $instruction = 'Anda adalah asisten teknisi laptop board-level. Berikan daftar singkat kemungkinan penyebab, jalur tegangan/rail yang perlu diukur, dan langkah pengecekan aman dalam bahasa Indonesia.';

        return $this->callGeminiCached('DIAGNOSIS_ASSIST', $raw, $instruction);
    }

    /**
     * @return array<string, mixed>
     */
    public function translateForCustomer(string $technicalNotes, ?string $ticketStatusLabel = null): array
    {
        $raw = 'Status: '.($ticketStatusLabel ?: '-')."\nCatatan Teknis: {$technicalNotes}";
        $instruction = 'Ubah catatan teknis servis laptop berikut menjadi pesan singkat yang ramah, jujur, dan mudah dipahami pelanggan awam dalam bahasa Indonesia (tanpa menyebut harga).';

        return $this->callGeminiCached('CUSTOMER_TRANSLATE', $raw, $instruction);
    }
}
