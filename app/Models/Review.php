<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['decided_at' => 'datetime']; }
    public function project() { return $this->belongsTo(Project::class); }
    public function version() { return $this->belongsTo(ProjectVersion::class, 'project_version_id'); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewer_id'); }
}
