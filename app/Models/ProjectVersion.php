<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectVersion extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    public function project() { return $this->belongsTo(Project::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }

    public function data(): array
    {
        return json_decode($this->snapshot, true) ?: [];
    }

    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'label' => $this->label,
            'status' => $this->status,
            'snapshot_hash' => $this->snapshot_hash,
            'note' => $this->note,
            'created_by' => $this->creator?->name,
            'approved_by' => $this->approver?->name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
