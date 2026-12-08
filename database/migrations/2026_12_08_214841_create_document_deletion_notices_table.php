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
        Schema::create('document_deletion_notices', function (Blueprint $table) {
            $table->id();
            // The document row is removed in the same transaction, so this is not a foreign key.
            $table->unsignedBigInteger('document_id');
            $table->json('payload');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index('published_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_deletion_notices');
    }
};
