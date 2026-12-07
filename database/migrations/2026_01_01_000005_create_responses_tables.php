<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->onDelete('cascade');
            $table->foreignId('short_link_id')->nullable()->constrained('short_links')->onDelete('set null');
            $table->char('short_link_code', 7)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('short_link_name', 64)->nullable();
            $table->string('ip_address', 45);
            $table->string('user_agent', 512)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('submitted_at');
            $table->unsignedInteger('duration_seconds');
            $table->boolean('is_suspicious')->default(false);
            $table->boolean('is_excluded')->default(false);
            $table->timestamps();

            $table->index(['poll_id', 'is_excluded', 'submitted_at']);
            $table->index(['poll_id', 'short_link_id', 'submitted_at']);
            $table->index(['poll_id', 'is_suspicious', 'submitted_at']);
            $table->index('short_link_id');
        });

        Schema::create('response_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('response_id')->constrained('responses')->onDelete('cascade');
            $table->foreignId('question_id')->constrained('questions')->onDelete('cascade');
            $table->foreignId('question_option_id')->nullable()->constrained('question_options')->onDelete('set null');
            $table->string('question_text_snapshot', 500);
            $table->string('option_text_snapshot', 128)->nullable();
            $table->unsignedTinyInteger('scale_value')->nullable();
            $table->string('text_value', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['response_id', 'question_id']);
            $table->index(['question_id', 'question_option_id', 'response_id'], 'ra_q_opt_resp_idx');
            $table->index(['question_id', 'scale_value', 'response_id'], 'ra_q_scale_resp_idx');
            $table->index(['question_id', 'response_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_answers');
        Schema::dropIfExists('responses');
    }
};
