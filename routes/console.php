<?php

use Illuminate\Support\Facades\Schedule;

// Untuk cPanel: cron menjalankan "php artisan schedule:run" tiap menit.
// Bila QUEUE_CONNECTION=database, antrean AI/ekspor diproses di sini.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=1')->everyMinute()->withoutOverlapping();

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

// php artisan pluto:admin admin@sekolah.id "Nama Admin"
// Membuat atau memperbarui admin platform. Kata sandi ditanyakan secara tersembunyi.
Artisan::command('pluto:admin {email} {name?} {--curator : Jadikan juga kurator}', function (string $email, ?string $name = null) {
    $password = $this->secret('Kata sandi baru (min. 8 karakter)');
    if (! $password || strlen($password) < 8) {
        $this->error('Kata sandi minimal 8 karakter.');
        return 1;
    }
    if ($password !== $this->secret('Ulangi kata sandi')) {
        $this->error('Kata sandi tidak sama.');
        return 1;
    }
    $user = User::firstOrNew(['email' => strtolower($email)]);
    $user->name = $name ?: ($user->name ?: 'Admin Pluto');
    $user->password = Hash::make($password);
    $user->status = 'aktif';
    $user->is_platform_admin = true;
    if ($this->option('curator')) {
        $user->is_curator = true;
    }
    $user->save();
    $this->info(($user->wasRecentlyCreated ? 'Admin dibuat: ' : 'Admin diperbarui: ').$user->email);
    return 0;
})->purpose('Buat atau perbarui akun admin platform Pluto Studio');
