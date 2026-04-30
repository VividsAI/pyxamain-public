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
        // Check if users table exists
        if (!Schema::hasTable('users')) {
            return;
        }

        // Add indexes for searchable columns to improve query performance
        // Only create indexes if they don't already exist and columns exist
        try {
            if (Schema::hasColumn('users', 'name') && !Schema::hasIndex('users', 'users_name_index')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->index('name', 'users_name_index');
                });
            }
        } catch (\Exception $e) {
            // Index might already exist or column might not exist, continue
        }

        try {
            if (Schema::hasColumn('users', 'surname') && !Schema::hasIndex('users', 'users_surname_index')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->index('surname', 'users_surname_index');
                });
            }
        } catch (\Exception $e) {
            // Index might already exist or column might not exist, continue
        }

        try {
            if (Schema::hasColumn('users', 'phone') && !Schema::hasIndex('users', 'users_phone_index')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->index('phone', 'users_phone_index');
                });
            }
        } catch (\Exception $e) {
            // Index might already exist or column might not exist, continue
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Check if users table exists
        if (!Schema::hasTable('users')) {
            return;
        }

        // Drop indexes only if they exist
        try {
            if (Schema::hasIndex('users', 'users_name_index')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropIndex('users_name_index');
                });
            }
        } catch (\Exception $e) {
            // Index might not exist or already dropped, continue
        }

        try {
            if (Schema::hasIndex('users', 'users_surname_index')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropIndex('users_surname_index');
                });
            }
        } catch (\Exception $e) {
            // Index might not exist or already dropped, continue
        }

        try {
            if (Schema::hasIndex('users', 'users_phone_index')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropIndex('users_phone_index');
                });
            }
        } catch (\Exception $e) {
            // Index might not exist or already dropped, continue
        }
    }
};
