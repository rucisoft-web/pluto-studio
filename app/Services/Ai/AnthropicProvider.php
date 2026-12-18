<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use RuntimeException;

/**
 * Penyedia Claude (Anthropic) melalui SDK PHP resmi. Kunci API hanya ada di server (.env).
 */
class AnthropicProvider implements AiProvider
{
    public function name(): string
    {
        return 'anthropic';
    }

    public function model(): string
    {
        return (string) config('pluto.ai.model', 'claude-opus-5-5');
    }

    public function available(): bool
    {
        return ! empty(config('pluto.ai.anthropic_key'));
    }

    public function generateJson(string $system, string $prompt, array $schema, int $maxTokens = 16000): array
    {
        $client = new Client(apiKey: config('pluto.ai.anthropic_key'), requestOptions: ['timeout' => 170, 'maxRetries' => 2]);

        try {
            $msg = $client->beta->messages->create(
                model: $this->model(),
                maxTokens: $maxTokens,
                system: $system,
                messages: [['role' => 'user', 'content' => $prompt]],
                outputConfig: [
                    'effort' => 'medium',
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException $e) {
            throw new RuntimeException('Kunci API AI tidak valid. Periksa ANTHROPIC_API_KEY di .env.');
        } catch (RateLimitException $e) {
            throw new RuntimeException('Batas pemakaian AI sedang tercapai. Coba lagi beberapa saat lagi.');
        } catch (APIStatusException $e) {
            throw new RuntimeException('Layanan AI menolak permintaan: '.$e->getMessage());
        } catch (APIConnectionException $e) {
            throw new RuntimeException('Tidak dapat terhubung ke layanan AI. Periksa koneksi internet server.');
        }

        if ($msg->stopReason === 'refusal') {
            throw new RuntimeException('AI menolak membuat konten untuk permintaan ini. Ubah permintaan lalu coba lagi.');
        }
        if ($msg->stopReason === 'max_tokens') {
            throw new RuntimeException('Hasil AI terpotong karena terlalu panjang. Kurangi jumlah layar atau panjang sumber.');
        }

        $text = '';
        foreach ($msg->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new RuntimeException('Hasil AI tidak dapat dibaca sebagai JSON.');
        }

        return [
            'data' => $data,
            'input_tokens' => (int) ($msg->usage->inputTokens ?? 0),
            'output_tokens' => (int) ($msg->usage->outputTokens ?? 0),
            'model' => $msg->model ?? $this->model(),
        ];
    }
}
