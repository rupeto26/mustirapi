<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_destinations', function (Blueprint $t) {
            $t->id();
            $t->string('account')->nullable();
            $t->string('folder_id')->nullable();
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('connected_at')->nullable();
            $t->timestamps();
        });
        DB::table('backup_destinations')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('backup_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('backup_destination_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 20)->default('queued');
            // Nullable unique key is held until the run reaches a terminal state.
            $t->unsignedBigInteger('active_destination')->nullable()->unique();
            $t->string('stage', 40)->default('queued');
            $t->json('snapshot');
            $t->text('manifest')->nullable();
            $t->string('manifest_id')->nullable();
            $t->string('folder_id');
            $t->string('error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('heartbeat_at')->nullable();
            $t->timestamps();
        });
        Schema::create('backup_run_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('backup_run_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('archive_file_id');
            $t->string('original_name');
            $t->string('path');
            $t->string('checksum', 64);
            $t->unsignedBigInteger('size');
            $t->string('mime');
            $t->string('drive_id')->nullable();
            $t->string('status', 20)->default('pending');
            $t->string('error')->nullable();
            $t->timestamps();
            $t->unique(['backup_run_id', 'archive_file_id']);
            $t->index(['checksum', 'status']);
        });
        if (! DB::table('menu_items')->where('page', 'backups')->exists()) {
            $parent = DB::table('menu_items')->where('kind', 'group')->where('label', 'Administrasi')->value('id');
            DB::table('menu_items')->insert([
                'parent_id' => $parent, 'kind' => 'page', 'page' => 'backups', 'label' => 'Cadangan Arsip',
                'icon' => 'upload', 'description' => 'Cadangan berkas dan data arsip ke Google Drive',
                'roles' => json_encode(['Admin']), 'active' => true,
                'sort_order' => (int) DB::table('menu_items')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('menu_items')->where('page', 'backups')->delete();
        Schema::dropIfExists('backup_run_files');
        Schema::dropIfExists('backup_runs');
        Schema::dropIfExists('backup_destinations');
    }
};
