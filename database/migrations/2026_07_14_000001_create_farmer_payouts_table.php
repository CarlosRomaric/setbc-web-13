<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFarmerPayoutsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('farmer_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('partner_reference', 40)->unique();
            $table->char('farmer_id', 36)->nullable()->index();
            $table->string('matricule')->index();
            $table->char('delegue_id', 36)->nullable()->index();
            $table->string('sender_number', 20);
            $table->integer('pos_id');
            $table->unsignedBigInteger('deposit_amount');
            $table->unsignedBigInteger('payout_amount');
            $table->string('receiver_prefix', 5)->default('225');
            $table->string('receiver_reference', 20);
            $table->string('gateway', 30)->default('MOBILE MONEY');
            $table->string('transaction_reason')->nullable();
            $table->string('deposit_reference')->nullable();
            $table->string('payout_reference')->nullable()->index();
            $table->enum('state', [
                'DRAFT',
                'SENT',
                'COMPLETED_PENDING_SETTLEMENT',
                'PARTIAL',
                'DEPOSIT_FAILED',
                'PAID',
                'PAYOUT_FAILED',
                'STALE',
            ])->default('DRAFT');
            $table->string('panelys_code', 10)->nullable();
            $table->text('panelys_message')->nullable();
            $table->json('raw_response')->nullable();
            $table->boolean('payout_retryable')->default(false);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index('state', 'farmer_payouts_state_idx');
            $table->index(['state', 'last_checked_at'], 'farmer_payouts_state_checked_idx');
            $table->index(['delegue_id', 'created_at'], 'farmer_payouts_delegue_created_idx');

            $table->foreign('farmer_id', 'farmer_payouts_farmer_fk')
                ->references('id')
                ->on('farmers')
                ->onDelete('set null');

            $table->foreign('delegue_id', 'farmer_payouts_delegue_fk')
                ->references('id')
                ->on('users')
                ->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('farmer_payouts');
    }
}
