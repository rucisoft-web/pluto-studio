<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('npsn', 20)->nullable()->unique();
            $t->string('jenjang', 20)->default('SD');
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->string('join_code', 16)->unique();
            $t->string('status', 20)->default('aktif');
            $t->unsignedInteger('ai_daily_quota')->default(50);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('school_memberships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20)->default('guru'); // admin_sekolah | guru | penelaah
            $t->string('status', 20)->default('aktif'); // aktif | menunggu | nonaktif
            $t->timestamps();
            $t->unique(['school_id', 'user_id']);
        });

        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->uuid('media_id')->unique();
            $t->foreignId('owner_id')->constrained('users');
            $t->foreignId('school_id')->constrained();
            $t->string('title');
            $t->string('jenjang', 20)->default('SD');
            $t->unsignedTinyInteger('grade');
            $t->string('phase', 10)->nullable();
            $t->string('subject', 80);
            $t->string('topic')->nullable();
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('duration_minutes')->default(35);
            $t->text('prerequisites')->nullable();
            $t->string('status', 30)->default('draf');
            $t->string('rights_mode', 20)->default('school'); // school | marketplace | private
            $t->json('settings')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['school_id', 'status']);
        });

        Schema::create('project_collaborators', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->boolean('can_publish')->default(false);
            $t->timestamps();
            $t->unique(['project_id', 'user_id']);
        });

        Schema::create('project_objectives', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20)->nullable();
            $t->text('text');
            $t->text('indicator')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('project_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20)->default('buku'); // buku | berkas | situs | lainnya
            $t->string('title');
            $t->string('author')->nullable();
            $t->string('publisher')->nullable();
            $t->string('edition', 50)->nullable();
            $t->string('pages', 50)->nullable();
            $t->string('url', 500)->nullable();
            $t->string('rights', 30)->default('belum_jelas'); // milik_sendiri | izin_tertulis | lisensi_terbuka | domain_publik | kutipan_wajar | belum_jelas
            $t->string('license', 100)->nullable();
            $t->text('attribution')->nullable();
            $t->foreignId('asset_id')->nullable();
            $t->timestamps();
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->uuid('uid');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->string('title')->default('Layar baru');
            $t->string('kind', 20)->default('materi'); // materi | aktivitas | penutup
            $t->unsignedSmallInteger('duration_minutes')->default(3);
            $t->json('background')->nullable();
            $t->json('components');
            $t->json('objective_ids')->nullable();
            $t->text('teacher_notes')->nullable();
            $t->string('transition', 20)->default('none');
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('updated_by')->nullable();
            $t->timestamps();
            $t->index(['project_id', 'sort']);
        });

        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('uploaded_by')->constrained('users');
            $t->string('kind', 20); // image | audio | video | document
            $t->string('original_name');
            $t->string('mime', 100);
            $t->string('ext', 10);
            $t->unsignedBigInteger('size');
            $t->char('sha256', 64);
            $t->string('storage_key');
            $t->string('thumb_key')->nullable();
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->decimal('duration_seconds', 10, 2)->nullable();
            $t->string('alt_text', 500)->nullable();
            $t->string('rights', 30)->default('belum_jelas');
            $t->text('attribution')->nullable();
            $t->string('status', 20)->default('siap');
            $t->longText('extracted_text')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('project_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('label', 20); // 1.0.0
            $t->string('status', 30)->default('terkunci');
            $t->longText('snapshot');
            $t->char('snapshot_hash', 64);
            $t->text('note')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'number']);
        });

        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_version_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20)->default('sekolah'); // sekolah | marketplace
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('reviewer_id')->nullable()->constrained('users');
            $t->string('status', 20)->default('menunggu'); // menunggu | disetujui | perlu_revisi | ditolak
            $t->text('note')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->string('page_uid', 40)->nullable();
            $t->string('component_id', 40)->nullable();
            $t->text('body');
            $t->boolean('resolved')->default(false);
            $t->timestamps();
        });

        Schema::create('ai_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('school_id')->constrained();
            $t->string('task', 40);
            $t->string('provider', 30);
            $t->string('model', 60)->nullable();
            $t->string('status', 20)->default('menunggu'); // menunggu | diproses | berhasil | gagal | dibatalkan
            $t->json('input');
            $t->longText('result')->nullable();
            $t->longText('final_result')->nullable();
            $t->text('error')->nullable();
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->decimal('cost_usd', 10, 5)->default(0);
            $t->string('decision', 20)->nullable(); // diterima | ditolak | disunting
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('export_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->string('status', 20)->default('menunggu');
            $t->string('schema_version', 10);
            $t->char('package_hash', 64)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('storage_key')->nullable();
            $t->json('log')->nullable();
            $t->timestamps();
        });

        Schema::create('publish_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->constrained('users');
            $t->string('status', 20)->default('diajukan'); // diajukan | terbit | ditolak | ditarik
            $t->decimal('price', 12, 2)->default(0);
            $t->text('listing_note')->nullable();
            $t->foreignId('curator_id')->nullable()->constrained('users');
            $t->text('curator_note')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable();
            $t->foreignId('school_id')->nullable();
            $t->string('action', 60);
            $t->string('object_type', 40)->nullable();
            $t->unsignedBigInteger('object_id')->nullable();
            $t->json('metadata')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['object_type', 'object_id']);
            $t->index('action');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['settings','audit_events','publish_requests','export_jobs','ai_jobs','comments','reviews','project_versions','assets','pages','project_sources','project_objectives','project_collaborators','projects','school_memberships','schools'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
