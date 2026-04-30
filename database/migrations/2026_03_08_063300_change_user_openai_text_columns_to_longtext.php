<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * TEXT (65,535 bytes) can cause "Data too long" for long prompts e.g. YouTube transcript workbook.
     */
    public function up(): void
    {
        Schema::table('user_openai', function (Blueprint $table) {
            $table->longText('input')->nullable()->change();
            $table->longText('response')->nullable()->change();
            $table->longText('output')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_openai', function (Blueprint $table) {
            $table->text('input')->nullable()->change();
            $table->text('response')->nullable()->change();
            $table->text('output')->nullable()->change();
        });
    }
};
