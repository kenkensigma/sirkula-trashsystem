<?php

namespace App\Services\Agent;

use App\Models\Material;
use Illuminate\Http\UploadedFile;
use Throwable;

class PhotoSuggestionService
{
    public function __construct(
        private readonly AgentLlmClient $llmClient,
    ) {}

    public function suggestFromPhoto(UploadedFile $photo): array
    {
        $materials = Material::where('active', true)->get(['id', 'name']);

        if (! $this->llmClient->isExternalProviderEnabled()) {
            return $this->fallbackSuggestion($photo->getClientOriginalName(), $materials, 'Provider Vision belum aktif; hasil berikut adalah usulan awal berdasarkan nama file dan wajib dikonfirmasi pengelola.');
        }

        try {
            $base64 = base64_encode((string) file_get_contents($photo->getRealPath()));
            $mime = $photo->getMimeType() ?: 'image/jpeg';
            $matList = $materials->pluck('name')->implode(', ');

            $raw = $this->llmClient->chatWithVision(
                "Identifikasi material daur ulang pada foto ini. Pilih material paling dekat dari daftar [{$matList}]. Kembalikan JSON ketat: material_name (string|null), quality (\"bersih\"|\"kering\"|\"kotor\"|\"campuran\"), confidence (number 0..1), notes (string singkat bahasa Indonesia).",
                $mime,
                $base64
            );

            $matName = $raw['material_name'] ?? null;
            $matched = $matName ? $materials->first(fn ($m) => mb_strtolower($m->name) === mb_strtolower((string) $matName)) : null;

            return [
                'material_id' => $matched?->id,
                'material_name' => $matched?->name ?? $matName,
                'quality' => (string) ($raw['quality'] ?? 'bersih'),
                'confidence' => isset($raw['confidence']) ? (float) $raw['confidence'] : 0.7,
                'notes' => (string) ($raw['notes'] ?? 'Usulan dari analisis foto.'),
                'requires_confirmation' => true,
                'source' => 'vision',
            ];
        } catch (Throwable $e) {
            return $this->fallbackSuggestion(
                $photo->getClientOriginalName(),
                $materials,
                'Analisis Vision gagal ('.$this->llmClient->sanitizeError($e->getMessage()).'); silakan verifikasi jenis dan kualitas material secara manual.'
            );
        }
    }

    private function fallbackSuggestion(string $filename, $materials, string $note): array
    {
        $lower = mb_strtolower($filename);
        $matched = null;
        $quality = 'bersih';

        if (str_contains($lower, 'kardus') || str_contains($lower, 'karton')) {
            $matched = $materials->first(fn ($m) => mb_strtolower($m->name) === 'kardus');
            $quality = 'kering';
        } elseif (str_contains($lower, 'pet') || str_contains($lower, 'botol')) {
            $matched = $materials->first(fn ($m) => mb_strtolower($m->name) === 'pet');
            $quality = 'bersih';
        }

        return [
            'material_id' => $matched?->id,
            'material_name' => $matched?->name,
            'quality' => $quality,
            'confidence' => $matched ? 0.5 : 0.0,
            'notes' => $note,
            'requires_confirmation' => true,
            'source' => 'fallback',
        ];
    }
}
