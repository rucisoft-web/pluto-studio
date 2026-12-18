<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiJob extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['input' => 'array', 'decided_at' => 'datetime']; }
    public function project() { return $this->belongsTo(Project::class); }
    public function user() { return $this->belongsTo(User::class); }

    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'task' => $this->task,
            'provider' => $this->provider,
            'model' => $this->model,
            'status' => $this->status,
            'input' => $this->input,
            'result' => $this->result ? json_decode($this->result, true) : null,
            'error' => $this->error,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'cost_usd' => (float) $this->cost_usd,
            'decision' => $this->decision,
            'decided_by' => $this->decided_by ? User::find($this->decided_by)?->name : null,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'user' => $this->user?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
