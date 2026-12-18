<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Studio v1.1: kirim Pluto Media langsung ke Pluto Marketplace. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('marketplace_token')->nullable();          // terenkripsi (cast encrypted)
            $t->string('marketplace_creator')->nullable();      // nama kreator di Marketplace (hasil uji koneksi)
            $t->timestamp('marketplace_connected_at')->nullable();
        });
        Schema::table('publish_requests', function (Blueprint $t) {
            $t->string('channel', 20)->default('internal');     // internal | marketplace
            $t->unsignedBigInteger('marketplace_product_id')->nullable();
            $t->string('marketplace_version', 20)->nullable();
            $t->string('marketplace_status', 40)->nullable();
            $t->string('marketplace_url')->nullable();
            $t->text('marketplace_message')->nullable();
            $t->timestamp('marketplace_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('publish_requests', fn (Blueprint $t) => $t->dropColumn(['channel', 'marketplace_product_id', 'marketplace_version', 'marketplace_status', 'marketplace_url', 'marketplace_message', 'marketplace_synced_at']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['marketplace_token', 'marketplace_creator', 'marketplace_connected_at']));
    }
};
