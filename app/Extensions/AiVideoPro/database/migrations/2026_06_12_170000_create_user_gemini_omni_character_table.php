<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_gemini_omni_character')) {
            return;
        }

        Schema::create('user_gemini_omni_character', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kie_character_id')->index();
            $table->string('character_name')->nullable();
            $table->text('descriptions');
            $table->string('image_url')->nullable();
            $table->json('audio_ids')->nullable();
            $table->string('status', 32)->default('complete');
            $table->text('fail_msg')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_gemini_omni_character');
    }
};
