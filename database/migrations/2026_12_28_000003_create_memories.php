<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_tree_id')->constrained()->cascadeOnDelete();
            $t->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained('people')->nullOnDelete();
            $t->string('kind', 20);
            $t->string('occurred', 10)->nullable();
            $t->string('title', 160);
            $t->string('place')->nullable();
            $t->text('body')->nullable();
            $t->boolean('in_book')->default(false);
            $t->timestamps();
            $t->index(['family_tree_id', 'occurred']);
        });
        Schema::create('keepsakes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('memory_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->boolean('is_image');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keepsakes');
        Schema::dropIfExists('memories');
    }
};
