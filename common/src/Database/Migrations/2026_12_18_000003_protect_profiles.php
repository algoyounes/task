<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['username']);
            $table->unique('username');
            $table->unsignedBigInteger('revision')->default(0)->after('likes');
            $table->timestamp('last_attempt_at')->nullable()->after('payload');
            $table->timestamp('last_failure_at')->nullable()->after('last_refreshed_at');
            $table->string('last_failure_outcome')->nullable()->after('last_failure_at');
            $table->unsignedSmallInteger('last_failure_status')->nullable()->after('last_failure_outcome');
            $table->timestamp('next_refresh_at')->nullable()->index()->after('last_failure_status');
        });

        Schema::create('refresh_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained();
            $table->foreignId('account_id')->constrained();
            $table->string('job_id')->nullable()->index();
            $table->unsignedInteger('attempt')->default(1);
            $table->string('outcome');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error')->nullable();
            $table->unsignedBigInteger('revision')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->text('response_sample')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['profile_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_attempts');

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['next_refresh_at']);
            $table->dropColumn(['revision', 'last_attempt_at', 'last_failure_at', 'last_failure_outcome', 'last_failure_status', 'next_refresh_at']);
            $table->dropUnique(['username']);
            $table->index('username');
        });
    }
};
