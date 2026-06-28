<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_gemini_omni_audio')) {
            return;
        }

        Schema::create('user_gemini_omni_audio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kie_audio_id')->index();
            $table->string('preset_voice', 64);
            $table->string('name', 210);
            $table->text('voice_description')->nullable();
            $table->string('example_dialogue', 120)->nullable();
            $table->string('status', 32)->default('complete');
            $table->text('fail_msg')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_gemini_omni_audio');
    }
};
