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
        Schema::create('plan_pause_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_pause_id')->constrained()->cascadeOnDelete();
            $table->string('event', 16);
            $table->string('recipient_type', 16);
            $table->string('recipient_key', 64);
            $table->string('chat_id', 64);
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(
                ['plan_pause_id', 'event', 'recipient_type', 'recipient_key'],
                'plan_pause_deliveries_recipient_unique',
            );
            $table->index(['plan_pause_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_pause_deliveries');
    }
};
