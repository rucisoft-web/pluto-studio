<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];
    protected $hidden = ['extracted_text'];

    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'sha256' => $this->sha256,
            'width' => $this->width,
            'height' => $this->height,
            'duration_seconds' => $this->duration_seconds ? (float) $this->duration_seconds : null,
            'alt_text' => $this->alt_text,
            'rights' => $this->rights,
            'attribution' => $this->attribution,
            'status' => $this->status,
            'project_id' => $this->project_id,
            'has_text' => ! empty($this->extracted_text),
            'url' => url('/api/assets/'.$this->id.'/file'),
            'thumb_url' => $this->thumb_key ? url('/api/assets/'.$this->id.'/thumb') : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
