<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dateTime('plan_until')->nullable()->index();
            $t->boolean('reminders')->default(true);
        });
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('reference')->unique();
            $t->string('link_id')->unique();
            $t->string('checkout_url');
            $t->unsignedInteger('amount');
            $t->string('payment_id')->nullable()->unique();
            $t->string('customer')->nullable();
            $t->dateTime('expires_at');
            $t->dateTime('paid_at')->nullable()->index();
            $t->dateTime('valid_until')->nullable();
            $t->timestamps();
        });
        Schema::create('account_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('message');
            $t->string('dedup')->nullable()->unique();
            $t->dateTime('read_at')->nullable();
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_alerts');
        Schema::dropIfExists('purchases');
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['plan_until']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['plan_until', 'reminders']));
    }
};
