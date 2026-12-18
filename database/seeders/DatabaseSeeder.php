<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Data contoh Pluto Edukasi (3 sekolah, 21 guru, 3 Pluto Media).
     * Untuk instalasi tanpa data contoh, lewati --seed dan buat admin dengan: php artisan pluto:admin
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
