<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnDelegationIdAgribusinesseTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('agribusinesses', function (Blueprint $table) {
            
            $table->uuid('delegation_id')->nullable();
            $table->foreign('delegation_id')
                ->references('id')
                ->on('delegations')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('agribusinesses', function (Blueprint $table) {
            //
        });
    }
}
