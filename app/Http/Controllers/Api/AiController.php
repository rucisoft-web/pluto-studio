<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RunAiJob;
use App\Models\AiJob;
use App\Models\AuditEvent;
use App\Models\Page;
use App\Services\Ai\AiService;
use App\Services\Ai\AiTasks;
use App\Services\Ai\DraftConverter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiController extends Controller
{
    public function index($id)
    {
        $p = $this->viewable($id);
        return [
            'jobs' => AiJob::where('project_id', $p->id)->orderByDesc('id')->limit(50)->get()->map->toClient(),
            'tasks' => AiTasks::TASKS,
            'available' => AiService::provider()->available(),
            'model' => AiService::provider()->model(),
            'quota' => $this->quota($p->school_id),
        ];
    }

    private function quota(int $schoolId): array
    {
        $u = $this->user();
        $today = now()->startOfDay();
        $mine = AiJob::where('user_id', $u->id)->where('created_at', '>=', $today)->count();
        $school = AiJob::where('school_id', $schoolId)->where('created_at', '>=', $today)->count();
        $schoolMax = (int) (\App\Models\School::find($schoolId)?->ai_daily_quota ?? 50);
        return [
            'user_used' => $mine, 'user_max' => config('pluto.ai.user_daily_quota'),
            'school_used' => $school, 'school_max' => $schoolMax,
        ];
    }

    public function store(Request $r, $id)
    {
        $p = $this->editable($id);
        $data = $r->validate([
            'task' => 'required|in:'.implode(',', array_keys(AiTasks::TASKS)),
            'input' => 'nullable|array',
            'input.instruction' => 'nullable|string|max:2000',
            'input.extra_text' => 'nullable|string|max:20000',
            'input.source_asset_ids' => 'nullable|array',
        ]);
        $q = $this->quota($p->school_id);
        if ($q['user_used'] >= $q['user_max'] || $q['school_used'] >= $q['school_max']) {
            abort(429, 'Kuota AI harian sudah habis. Coba lagi besok atau minta admin menambah kuota.');
        }
        if (! AiService::provider()->available()) {
            abort(422, 'AI belum diaktifkan di server. Admin perlu mengisi ANTHROPIC_API_KEY di berkas .env.');
        }
        $job = AiJob::create([
            'project_id' => $p->id,
            'user_id' => $this->user()->id,
            'school_id' => $p->school_id,
            'task' => $data['task'],
            'provider' => AiService::provider()->name(),
            'model' => AiService::provider()->model(),
            'status' => 'menunggu',
            'input' => $data['input'] ?? [],
        ]);
        AuditEvent::log('ai_diminta', $job, ['project_id' => $p->id, 'task' => $job->task]);

        if (config('queue.default') === 'sync') {
            $job = AiService::run($job);
        } else {
            RunAiJob::dispatch($job->id);
        }
        return ['job' => $job->fresh()->toClient()];
    }

    public function show($jobId)
    {
        $job = AiJob::findOrFail($jobId);
        $this->viewable($job->project_id);
        return ['job' => $job->toClient()];
    }

    public function cancel($jobId)
    {
        $job = AiJob::findOrFail($jobId);
        $this->editable($job->project_id);
        if (in_array($job->status, ['menunggu'], true)) {
            $job->update(['status' => 'dibatalkan']);
        }
        return ['job' => $job->toClient()];
    }

    /**
     * Keputusan guru atas draf AI: diterima / disunting / ditolak (tercatat sebagai audit, AC-04).
     * Untuk susun_draf & kerangka, server membuat layar baru dari hasil yang (mungkin) telah disunting.
     */
    public function decide(Request $r, $jobId)
    {
        $job = AiJob::findOrFail($jobId);
        $p = $this->editable($job->project_id);
        $data = $r->validate([
            'decision' => 'required|in:diterima,disunting,ditolak',
            'result' => 'nullable|array',
            'create_pages' => 'boolean',
        ]);
        if ($job->status !== 'berhasil') {
            abort(422, 'Hanya hasil AI yang berhasil yang dapat diputuskan.');
        }
        $final = $data['result'] ?? json_decode((string) $job->result, true);
        $created = [];
        DB::transaction(function () use ($job, $data, $final, $p, &$created) {
            $job->update([
                'decision' => $data['decision'],
                'final_result' => $data['decision'] === 'ditolak' ? null : json_encode($final, JSON_UNESCAPED_UNICODE),
                'decided_by' => $this->user()->id,
                'decided_at' => now(),
            ]);
            if ($data['decision'] !== 'ditolak' && ($data['create_pages'] ?? false) && in_array($job->task, ['susun_draf', 'kerangka'], true)) {
                $pages = $job->task === 'susun_draf' ? DraftConverter::screens($final) : DraftConverter::outline($final);
                $sort = (int) $p->pages()->max('sort') + 1;
                foreach ($pages as $pg) {
                    $created[] = Page::create([
                        'project_id' => $p->id,
                        'uid' => (string) Str::uuid(),
                        'sort' => $sort++,
                        'updated_by' => $this->user()->id,
                    ] + $pg)->toClient();
                }
                $this->touchDraft($p);
            }
        });
        AuditEvent::log('ai_'.$data['decision'], $job, ['project_id' => $p->id, 'task' => $job->task, 'layar_dibuat' => count($created), 'disunting' => isset($data['result'])]);
        return ['job' => $job->fresh()->toClient(), 'pages' => $created];
    }
}
