<?php

namespace App\Services\Ai;

use App\Models\AiJob;
use Illuminate\Support\Facades\DB;

class AiService
{
    public static function provider(): AiProvider
    {
        return match (config('pluto.ai.provider')) {
            default => new AnthropicProvider(),
        };
    }

    public static function run(AiJob $job): AiJob
    {
        // Hindari pemrosesan ganda (pengiriman ulang yang aman)
        $claimed = DB::table('ai_jobs')->where('id', $job->id)->where('status', 'menunggu')->update(['status' => 'diproses', 'updated_at' => now()]);
        if (! $claimed) {
            return $job->fresh();
        }
        @set_time_limit(240);
        $job->refresh();
        $provider = self::provider();
        try {
            if (! $provider->available()) {
                throw new \RuntimeException('AI belum diaktifkan. Admin perlu mengisi ANTHROPIC_API_KEY di berkas .env server.');
            }
            $spec = AiTasks::build($job->task, $job->project, $job->input ?? []);
            $out = $provider->generateJson(AiTasks::system(), $spec['prompt'], $spec['schema'], $spec['max_tokens']);
            $cost = ($out['input_tokens'] * config('pluto.ai.price_in') + $out['output_tokens'] * config('pluto.ai.price_out')) / 1_000_000;
            $job->update([
                'status' => 'berhasil',
                'model' => $out['model'] ?? $provider->model(),
                'result' => json_encode($out['data'], JSON_UNESCAPED_UNICODE),
                'input_tokens' => $out['input_tokens'],
                'output_tokens' => $out['output_tokens'],
                'cost_usd' => round($cost, 5),
            ]);
        } catch (\Throwable $e) {
            $job->update(['status' => 'gagal', 'error' => $e->getMessage()]);
        }
        return $job->fresh();
    }
}
