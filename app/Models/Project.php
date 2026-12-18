<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'archived_at' => 'datetime'];
    }

    public const STATUSES = [
        'draf' => 'Draf',
        'menunggu_tinjauan' => 'Menunggu tinjauan',
        'perlu_revisi' => 'Perlu revisi',
        'disetujui_internal' => 'Disetujui internal',
        'siap_ekspor' => 'Siap ekspor',
        'diajukan_marketplace' => 'Diajukan ke Marketplace',
        'terbit' => 'Terbit',
        'ditolak' => 'Ditolak',
        'ditarik' => 'Ditarik',
    ];

    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    public function school() { return $this->belongsTo(School::class); }
    public function pages() { return $this->hasMany(Page::class)->orderBy('sort'); }
    public function objectives() { return $this->hasMany(ProjectObjective::class)->orderBy('sort'); }
    public function sources() { return $this->hasMany(ProjectSource::class); }
    public function collaborators() { return $this->hasMany(ProjectCollaborator::class); }
    public function versions() { return $this->hasMany(ProjectVersion::class)->orderByDesc('number'); }
    public function assets() { return $this->hasMany(Asset::class); }
    public function comments() { return $this->hasMany(Comment::class); }
    public function reviews() { return $this->hasMany(Review::class); }

    public function summary(): array
    {
        return [
            'id' => $this->id,
            'media_id' => $this->media_id,
            'title' => $this->title,
            'jenjang' => $this->jenjang,
            'grade' => $this->grade,
            'phase' => $this->phase,
            'subject' => $this->subject,
            'topic' => $this->topic,
            'status' => $this->status,
            'status_label' => self::STATUSES[$this->status] ?? $this->status,
            'school_id' => $this->school_id,
            'school' => $this->school?->name,
            'owner_id' => $this->owner_id,
            'owner' => $this->owner?->name,
            'archived' => (bool) $this->archived_at,
            'page_count' => $this->pages_count ?? $this->pages()->count(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
