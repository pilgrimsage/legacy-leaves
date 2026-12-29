<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tree_invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_tree_id')->constrained()->cascadeOnDelete();
            $t->string('email', 254)->index();
            $t->json('people');
            $t->boolean('years');
            $t->dateTime('expires_at');
            $t->dateTime('accepted_at')->nullable();
            $t->dateTime('created_at');
            $t->unique(['family_tree_id', 'email']);
        });
        Schema::create('tree_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_tree_id')->constrained()->cascadeOnDelete();
            $t->string('operation');
            $t->json('added');
            $t->string('after', 64);
            $t->dateTime('created_at');
            $t->dateTime('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tree_changes');
        Schema::dropIfExists('tree_invitations');
    }
};
