<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['components' => 'array', 'background' => 'array', 'objective_ids' => 'array'];
    }

    public function project() { return $this->belongsTo(Project::class); }

    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'sort' => $this->sort,
            'title' => $this->title,
            'kind' => $this->kind,
            'duration_minutes' => $this->duration_minutes,
            'background' => $this->background ?: ['color' => '#FFFFFF', 'image' => null, 'fit' => 'cover'],
            'components' => $this->components ?: [],
            'objective_ids' => $this->objective_ids ?: [],
            'teacher_notes' => $this->teacher_notes,
            'transition' => $this->transition,
            'revision' => $this->revision,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
