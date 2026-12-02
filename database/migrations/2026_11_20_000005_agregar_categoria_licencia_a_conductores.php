<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function shouldRun(): bool
    {
        return !Schema::hasColumn('conductores', 'categoria_licencia');
    }

    public function up(): void
    {
        Schema::table('conductores', function (Blueprint $table): void {
            $table->string('categoria_licencia', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conductores', function (Blueprint $table): void {
            $table->dropColumn('categoria_licencia');
        });
    }
};
