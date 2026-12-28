<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $t) {
            $t->text('bio')->nullable();
            $t->string('photo')->nullable();
        });
        Schema::create('relationships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_tree_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source')->constrained('people')->cascadeOnDelete();
            $t->foreignId('target')->constrained('people')->cascadeOnDelete();
            $t->string('kind', 10);
            $t->unique(['source', 'target', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('relationships');
        Schema::table('people', fn (Blueprint $t) => $t->dropColumn(['bio', 'photo']));
    }
};
