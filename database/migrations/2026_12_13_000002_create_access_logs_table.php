<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Append-only audit trail: one row per granted or revoked role/permission.
         *
         * subject = who gained or lost access (a user or a role)
         * target  = what was granted or revoked (a role or a permission)
         *
         * Both are polymorphic on purpose: there is no foreign key, so a log row
         * outlives the records it describes. Rows are never updated, hence no
         * updated_at column.
         */
        Schema::create('access_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 16);
            $table->morphs('subject');
            $table->morphs('target');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_logs');
    }
};
