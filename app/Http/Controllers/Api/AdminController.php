<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiJob;
use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Services\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin platform: kelola sekolah, pengguna, kurator.
 * Admin sekolah: kelola guru di sekolahnya (multi-sekolah, banyak guru per sekolah).
 */
class AdminController extends Controller
{
    private function platform(): void
    {
        Access::ensure($this->user()->is_platform_admin, 'membuka panel admin platform');
    }

    private function schoolAdmin(int $schoolId): School
    {
        $s = School::findOrFail($schoolId);
        Access::ensure($this->user()->isSchoolAdmin($s->id), 'mengelola sekolah ini', $s);
        return $s;
    }

    private function schoolClient(School $s): array
    {
        return $s->only(['id', 'name', 'npsn', 'jenjang', 'city', 'address', 'join_code', 'status', 'ai_daily_quota']) + [
            'teacher_count' => $s->memberships()->where('status', 'aktif')->count(),
            'pending_count' => $s->memberships()->where('status', 'menunggu')->count(),
            'project_count' => $s->projects()->count(),
        ];
    }

    public function schools()
    {
        $u = $this->user();
        $q = School::query()->orderBy('name');
        if (! $u->is_platform_admin) {
            $q->whereIn('id', $u->memberships()->where('role', 'admin_sekolah')->where('status', 'aktif')->pluck('school_id'));
        }
        return ['schools' => $q->get()->map(fn ($s) => $this->schoolClient($s))];
    }

    public function saveSchool(Request $r, $id = null)
    {
        if ($id) {
            $s = $this->schoolAdmin((int) $id);
        } else {
            $this->platform();
            $s = new School();
        }
        $data = $r->validate([
            'name' => 'required|string|max:190',
            'npsn' => 'nullable|string|max:20|unique:schools,npsn'.($id ? ','.$id : ''),
            'jenjang' => 'nullable|string|max:20',
            'city' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'status' => 'nullable|in:aktif,nonaktif',
            'ai_daily_quota' => 'nullable|integer|min:0|max:10000',
        ]);
        if (! $this->user()->is_platform_admin) {
            unset($data['status'], $data['ai_daily_quota']);
        }
        $s->fill(array_filter($data, fn ($v) => $v !== null))->save();
        AuditEvent::log($id ? 'sekolah_diubah' : 'sekolah_dibuat', $s, [], $s->id);
        return ['school' => $this->schoolClient($s)];
    }

    public function regenerateCode($id)
    {
        $s = $this->schoolAdmin((int) $id);
        $s->update(['join_code' => strtoupper(Str::random(8))]);
        AuditEvent::log('kode_sekolah_diganti', $s, [], $s->id);
        return ['school' => $this->schoolClient($s)];
    }

    public function members($id)
    {
        $s = $this->schoolAdmin((int) $id);
        return ['school' => $this->schoolClient($s), 'members' => SchoolMembership::with('user')->where('school_id', $s->id)->get()->map(fn ($m) => [
            'id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user?->name, 'email' => $m->user?->email, 'role' => $m->role, 'status' => $m->status,
            'last_login_at' => $m->user?->last_login_at?->toIso8601String(),
            'projects' => Project::where('school_id', $s->id)->where('owner_id', $m->user_id)->count(),
        ])->sortBy([['status', 'desc'], ['name', 'asc']])->values()];
    }

    /** Admin sekolah menambahkan guru (akun baru atau akun yang sudah ada). */
    public function addMember(Request $r, $id)
    {
        $s = $this->schoolAdmin((int) $id);
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'password' => 'nullable|string|min:8',
            'role' => 'required|in:guru,penelaah,admin_sekolah',
        ]);
        $temp = null;
        $m = DB::transaction(function () use ($data, $s, &$temp) {
            $u = User::where('email', $data['email'])->first();
            if (! $u) {
                $temp = $data['password'] ?? Str::password(10, symbols: false);
                $u = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $temp, 'status' => 'aktif']);
            }
            return SchoolMembership::updateOrCreate(['school_id' => $s->id, 'user_id' => $u->id], ['role' => $data['role'], 'status' => 'aktif']);
        });
        AuditEvent::log('anggota_ditambah', $s, ['user_id' => $m->user_id, 'role' => $data['role']], $s->id);
        return ['ok' => true, 'temporary_password' => $temp];
    }

    public function updateMember(Request $r, $id, $memberId)
    {
        $s = $this->schoolAdmin((int) $id);
        $m = SchoolMembership::where('school_id', $s->id)->findOrFail($memberId);
        $data = $r->validate(['role' => 'sometimes|in:guru,penelaah,admin_sekolah', 'status' => 'sometimes|in:aktif,nonaktif,menunggu']);
        if ($m->user_id === $this->user()->id && (($data['role'] ?? 'admin_sekolah') !== 'admin_sekolah' || ($data['status'] ?? 'aktif') !== 'aktif') && ! $this->user()->is_platform_admin) {
            abort(422, 'Anda tidak dapat menurunkan peran atau menonaktifkan diri sendiri.');
        }
        $m->update($data);
        AuditEvent::log('anggota_diubah', $s, ['user_id' => $m->user_id] + $data, $s->id);
        return ['ok' => true];
    }

    public function resetPassword($id, $memberId)
    {
        $s = $this->schoolAdmin((int) $id);
        $m = SchoolMembership::where('school_id', $s->id)->findOrFail($memberId);
        $temp = Str::password(10, symbols: false);
        $m->user->update(['password' => $temp]);
        AuditEvent::log('sandi_direset', $s, ['user_id' => $m->user_id], $s->id);
        return ['temporary_password' => $temp];
    }

    public function users(Request $r)
    {
        $this->platform();
        $q = User::with('memberships.school')->orderBy('name');
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        }
        return ['users' => $q->limit(300)->get()->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status,
            'is_platform_admin' => $u->is_platform_admin, 'is_curator' => $u->is_curator,
            'schools' => $u->memberships->map(fn ($m) => ($m->school?->name ?? '?').' ('.$m->role.($m->status !== 'aktif' ? ', '.$m->status : '').')')->values(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
        ])];
    }

    public function updateUser(Request $r, $userId)
    {
        $this->platform();
        $u = User::findOrFail($userId);
        $data = $r->validate(['status' => 'sometimes|in:aktif,nonaktif', 'is_platform_admin' => 'sometimes|boolean', 'is_curator' => 'sometimes|boolean']);
        if ($u->id === $this->user()->id && (($data['is_platform_admin'] ?? true) === false || ($data['status'] ?? 'aktif') !== 'aktif')) {
            abort(422, 'Anda tidak dapat mencabut akses admin diri sendiri.');
        }
        $u->forceFill($data)->save();
        AuditEvent::log('pengguna_diubah', $u, $data);
        return ['ok' => true];
    }

    public function stats()
    {
        $this->platform();
        return [
            'schools' => School::count(),
            'users' => User::count(),
            'projects' => Project::count(),
            'ai_jobs_today' => AiJob::where('created_at', '>=', now()->startOfDay())->count(),
            'ai_cost_month' => (float) AiJob::where('created_at', '>=', now()->startOfMonth())->sum('cost_usd'),
            'audit' => AuditEvent::orderByDesc('id')->limit(60)->get()->map(fn ($e) => [
                'action' => $e->action, 'actor' => $e->actor_id ? User::find($e->actor_id)?->name : 'Sistem', 'object' => $e->object_type.($e->object_id ? ' #'.$e->object_id : ''), 'metadata' => $e->metadata, 'at' => $e->created_at?->toIso8601String(),
            ]),
        ];
    }
}
