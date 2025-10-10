<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DropAndRecreateSupportTicketsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Drop ticket_attachments first (because it has foreign key to support_tickets)
        Schema::dropIfExists('ticket_attachments');

        // Drop the existing support_tickets table that was created with wrong column types
        Schema::dropIfExists('support_tickets');

        // Recreate with correct char(36) types for SQL Server compatibility
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->string('ticket_number')->unique(); // Auto-generated ticket number

            // Call Information
            $table->enum('call_type', ['incoming', 'outgoing', 'missed'])->default('incoming');
            $table->string('phone_number');
            // Use char(36) for SQL Server compatibility with users.id UUID field
            $table->char('support_user_id', 36)->nullable();
            $table->foreign('support_user_id')->references('id')->on('users')->onDelete('set null');

            // Call Timing
            $table->dateTime('call_time');
            $table->integer('call_duration')->nullable()->comment('Duration in seconds');
            $table->dateTime('synced_at')->nullable();

            // Caller Information
            $table->string('fonction_appelant')->nullable()->comment('Function of caller');
            $table->string('cooperative')->nullable();
            $table->string('matricule')->nullable();
            $table->string('delegation_regionale')->nullable();
            $table->string('localite')->nullable();

            // Ticket Details
            $table->string('domaine_resolution')->nullable()->comment('Resolution domain');
            $table->string('canal_contact')->nullable()->comment('Contact channel');
            $table->text('motif_appel')->nullable()->comment('Call reason');
            $table->text('notes')->nullable();

            // Status
            $table->enum('status', ['pending', 'done'])->default('pending');

            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('phone_number');
            $table->index('support_user_id');
            $table->index('call_type');
            $table->index('call_time');
            $table->index('status');
            $table->index('created_at');
        });

        // Recreate ticket_attachments table with correct char(36) types
        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            // Use char(36) for SQL Server compatibility with support_tickets.id UUID field
            $table->char('ticket_id', 36);
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->onDelete('cascade');

            $table->string('file_name');
            $table->string('file_path');
            $table->string('file_type')->nullable();
            $table->integer('file_size')->nullable()->comment('File size in bytes');

            $table->timestamps();

            // Indexes
            $table->index('ticket_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('support_tickets');
    }
}
