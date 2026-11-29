<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Key/value settings and the back-office columns on `users`
 * (docs/ARCHITECTURE.md §4 "settings" / "users").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 191)->unique();
            // Plain JSON, or {"__enc": "<ciphertext>"} when is_encrypted (see App\Models\Setting).
            $table->json('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // `users` only holds back-office staff; storefront customers live in `customers`.
            // Least privilege: the default is the weakest role; admins are assigned explicitly.
            $table->string('role', 30)->default('content');
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active']);
        });

        Schema::dropIfExists('settings');
    }
};
