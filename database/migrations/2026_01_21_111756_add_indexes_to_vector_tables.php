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
        // Add index on chat_id for pdf_data table
        Schema::table('pdf_data', function (Blueprint $table) {
            $table->index('chat_id', 'pdf_data_chat_id_index');
        });

        // Add index on chatbot_id for chatbot_data_vectors table
        Schema::table('chatbot_data_vectors', function (Blueprint $table) {
            $table->index('chatbot_id', 'chatbot_data_vectors_chatbot_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pdf_data', function (Blueprint $table) {
            $table->dropIndex('pdf_data_chat_id_index');
        });

        Schema::table('chatbot_data_vectors', function (Blueprint $table) {
            $table->dropIndex('chatbot_data_vectors_chatbot_id_index');
        });
    }
};
