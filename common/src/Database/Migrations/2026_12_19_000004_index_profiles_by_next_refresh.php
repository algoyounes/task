<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('profiles')->whereNull('next_refresh_at')->update(['next_refresh_at' => DB::raw('CURRENT_TIMESTAMP')]);

        Schema::table('profiles', function (Blueprint $table) {
            $table->index(['next_refresh_at', 'id']);
            $table->timestamp('next_refresh_at')->useCurrent()->change();
            $table->dropIndex(['next_refresh_at']);
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->index('next_refresh_at');
            $table->timestamp('next_refresh_at')->nullable()->change();
            $table->dropIndex(['next_refresh_at', 'id']);
        });
    }
};
