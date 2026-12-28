<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false);
            $t->boolean('suspended')->default(false);
            $t->string('plan', 24)->default('starter');
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor')->nullable()->index();
            $t->string('action');
            $t->unsignedBigInteger('subject')->nullable();
            $t->timestamp('created_at');
        });
        foreach (['people' => 'photo', 'keepsakes' => 'path'] as $table => $field) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('file_bytes')->default(0));
            foreach (DB::table($table)->whereNotNull($field)->lazyById() as $row) {
                $disk = Storage::disk('local');
                if ($disk->exists($row->$field)) {
                    DB::table($table)->where('id', $row->id)->update(['file_bytes' => $disk->size($row->$field)]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['people', 'keepsakes'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('file_bytes'));
        }
        Schema::dropIfExists('audit_events');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'suspended', 'plan']));
    }
};
