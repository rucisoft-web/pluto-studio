<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExportJob extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['log' => 'array']; }
    public function version() { return $this->belongsTo(ProjectVersion::class, 'project_version_id'); }
    public function project() { return $this->belongsTo(Project::class); }
}
