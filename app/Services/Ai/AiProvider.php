<?php

namespace App\Services\Ai;

/**
 * Adaptor penyedia AI. Penyedia dapat diganti tanpa mengubah model proyek atau paket .pluto.
 */
interface AiProvider
{
    public function name(): string;

    public function model(): string;

    public function available(): bool;

    /**
     * @return array{data: array, input_tokens: int, output_tokens: int}
     */
    public function generateJson(string $system, string $prompt, array $schema, int $maxTokens = 16000): array;
}
