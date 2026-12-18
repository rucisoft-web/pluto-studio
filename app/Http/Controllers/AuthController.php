<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['demo' => $this->demoAccounts()]);
    }

    /** Daftar akun data contoh untuk panel "Akun demo" (hanya bila PLUTO_DEMO_LOGIN=true). */
    private function demoAccounts(): ?array
    {
        if (! config('pluto.demo_login')) {
            return null;
        }
        $labels = ['admin_platform' => 'Admin platform', 'kurator' => 'Kurator', 'admin_sekolah' => 'Admin sekolah', 'penelaah' => 'Penelaah', 'guru' => 'Guru'];
        $rows = [];
        $users = \App\Models\User::with(['memberships.school'])->where('status', 'aktif')
            ->where(function ($q) {
                foreach (config('pluto.demo_domains') as $d) {
                    $q->orWhere('email', 'like', '%@'.$d);
                }
            })->orderBy('name')->get();
        foreach ($users as $u) {
            if ($u->is_platform_admin) {
                $rows[] = ['role' => 'admin_platform', 'name' => $u->name, 'email' => $u->email, 'school' => 'Semua sekolah'];
            } elseif ($u->is_curator) {
                $rows[] = ['role' => 'kurator', 'name' => $u->name, 'email' => $u->email, 'school' => 'Kurasi Marketplace'];
            }
            foreach ($u->memberships as $m) {
                if ($m->status === 'aktif' && isset($labels[$m->role])) {
                    $rows[] = ['role' => $m->role, 'name' => $u->name, 'email' => $u->email, 'school' => $m->school?->name ?? ''];
                }
            }
        }
        if (! $rows) {
            return null;
        }
        $roles = [];
        foreach ($labels as $k => $l) {
            $n = count(array_filter($rows, fn ($r) => $r['role'] === $k));
            if ($n) {
                $roles[] = ['key' => $k, 'label' => $l, 'count' => $n];
            }
        }

        return ['roles' => $roles, 'accounts' => $rows, 'password' => config('pluto.demo_password')];
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password'], 'status' => 'aktif'], $r->boolean('remember'))) {
            AuditEvent::log('masuk_gagal', null, ['email' => $data['email']]);
            return back()->withErrors(['email' => 'Email atau kata sandi salah, atau akun belum aktif.'])->onlyInput('email');
        }
        $r->session()->regenerate();
        $u = Auth::user();
        $u->forceFill(['last_login_at' => now()])->save();
        AuditEvent::log('masuk', $u);
        return redirect()->intended('/studio');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $r)
    {
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)],
            'join_code' => 'required|string|max:16',
        ], [
            'email.unique' => 'Email ini sudah terdaftar.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);
        $school = School::where('join_code', strtoupper(trim($data['join_code'])))->where('status', 'aktif')->first();
        if (! $school) {
            return back()->withErrors(['join_code' => 'Kode sekolah tidak ditemukan. Minta kode kepada admin sekolah Anda.'])->withInput();
        }
        DB::transaction(function () use ($data, $school) {
            $u = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'status' => 'aktif']);
            SchoolMembership::create(['school_id' => $school->id, 'user_id' => $u->id, 'role' => 'guru', 'status' => 'menunggu']);
            AuditEvent::log('daftar', $u, ['school_id' => $school->id], $school->id);
        });
        return redirect('/masuk')->with('status', 'Pendaftaran berhasil. Akun Anda menunggu persetujuan admin '.$school->name.'. Anda sudah bisa masuk, dan dapat membuat materi setelah disetujui.');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/');
    }
}
