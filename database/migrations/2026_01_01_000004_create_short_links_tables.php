<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_link_codes', function (Blueprint $table) {
            $table->char('code', 7)->charset('ascii')->collation('ascii_bin')->primary();
            $table->foreignId('poll_id')->constrained('polls')->onDelete('cascade');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('poll_id');
        });

        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->onDelete('cascade');
            $table->char('code', 7)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('name', 64);
            $table->unsignedInteger('response_limit')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('visits_count')->default(0);
            $table->unsignedInteger('responses_count')->default(0);
            $table->timestamps();

            $table->foreign('code')
                ->references('code')
                ->on('short_link_codes')
                ->onDelete('restrict');

            $table->index('poll_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('short_links');
        Schema::dropIfExists('short_link_codes');
    }
};
