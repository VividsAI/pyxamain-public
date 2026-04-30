<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('chatbot_data_vectors', function (Blueprint $table) {
            // Add index on chatbot_data_id to optimize delete queries
            $table->index('chatbot_data_id', 'chatbot_data_vectors_chatbot_data_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chatbot_data_vectors', function (Blueprint $table) {
            $table->dropIndex('chatbot_data_vectors_chatbot_data_id_index');
        });
    }
};
