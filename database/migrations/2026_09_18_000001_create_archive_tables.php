<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('Pelihat');
            $t->string('unit')->nullable();
            $t->boolean('active')->default(true);
        });
        Schema::create('archive_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->text('description')->nullable();
            $t->boolean('active')->default(true);
            $t->json('allowed_roles');
            $t->timestamps();
        });
        Schema::create('archive_types', function (Blueprint $t) {
            $t->id();
            $t->foreignId('archive_category_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['archive_category_id', 'name']);
        });
        Schema::create('archive_metadata_fields', function (Blueprint $t) {
            $t->id();
            $t->foreignId('archive_type_id')->constrained()->restrictOnDelete();
            $t->string('key', 80);
            $t->string('label');
            $t->string('type', 20);
            $t->boolean('required')->default(false);
            $t->json('options')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['archive_type_id', 'key']);
        });
        Schema::create('archives', function (Blueprint $t) {
            $t->id();
            $t->foreignId('archive_type_id')->constrained()->restrictOnDelete();
            $t->string('title');
            $t->string('document_number')->nullable()->index();
            $t->date('document_date')->nullable();
            $t->unsignedSmallInteger('year')->index();
            $t->string('unit')->nullable();
            $t->text('description')->nullable();
            $t->text('keywords')->nullable();
            $t->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
            $t->softDeletes();
            $t->index(['archive_type_id', 'created_at']);
        });
        Schema::create('archive_metadata_values', function (Blueprint $t) {
            $t->id();
            $t->foreignId('archive_id')->constrained()->restrictOnDelete();
            $t->foreignId('archive_metadata_field_id')->constrained()->restrictOnDelete();
            $t->text('value')->nullable();
            $t->unique(['archive_id', 'archive_metadata_field_id'], 'archive_metadata_unique');
        });
        Schema::create('archive_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('archive_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['archive_id', 'version']);
        });
        Schema::create('archive_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('archive_version_id')->constrained()->restrictOnDelete();
            $t->foreignId('archive_metadata_field_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('original_name');
            $t->string('path')->unique();
            $t->string('mime');
            $t->string('extension', 10);
            $t->unsignedBigInteger('size');
            $t->string('checksum', 64);
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60)->index();
            $t->string('object_type', 80)->nullable();
            $t->unsignedBigInteger('object_id')->nullable();
            $t->text('description');
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['object_type', 'object_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'archive_files', 'archive_versions', 'archive_metadata_values', 'archives', 'archive_metadata_fields', 'archive_types', 'archive_categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'unit', 'active']));
    }
};
