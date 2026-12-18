<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password', 'status'];
    protected $hidden = ['password', 'remember_token', 'marketplace_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'marketplace_token' => 'encrypted',
            'marketplace_connected_at' => 'datetime',
            'is_platform_admin' => 'boolean',
            'is_curator' => 'boolean',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(School::class, 'school_memberships')->withPivot('role', 'status')->withTimestamps();
    }

    public function activeMembership(int $schoolId): ?SchoolMembership
    {
        return $this->memberships()->where('school_id', $schoolId)->where('status', 'aktif')->first();
    }

    public function roleIn(int $schoolId): ?string
    {
        return $this->activeMembership($schoolId)?->role;
    }

    public function activeSchoolIds(): array
    {
        return $this->memberships()->where('status', 'aktif')->pluck('school_id')->all();
    }

    public function isSchoolAdmin(int $schoolId): bool
    {
        return $this->is_platform_admin || $this->roleIn($schoolId) === 'admin_sekolah';
    }

    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_platform_admin' => $this->is_platform_admin,
            'is_curator' => $this->is_curator,
            'marketplace' => [
                'url' => config('pluto.marketplace_url') ?: null,
                'connected' => (bool) $this->marketplace_token,
                'creator' => $this->marketplace_creator,
                'connected_at' => $this->marketplace_connected_at?->toIso8601String(),
            ],
            'memberships' => $this->memberships()->with('school:id,name,jenjang,city')->get()->map(fn ($m) => [
                'school_id' => $m->school_id,
                'school' => $m->school?->name,
                'role' => $m->role,
                'status' => $m->status,
            ])->values(),
        ];
    }
}
