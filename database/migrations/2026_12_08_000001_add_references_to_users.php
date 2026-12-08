<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('ref1_name', 100)->nullable();
            $table->string('ref1_phone', 15)->nullable();
            $table->string('ref2_name', 100)->nullable();
            $table->string('ref2_phone', 15)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['ref1_name', 'ref1_phone', 'ref2_name', 'ref2_phone']);
        });
    }
};
