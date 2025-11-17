<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCreatedAtIndexToPurchasesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('purchases', function (Blueprint $table) {
            // Add index on created_at for date-based queries
            // This significantly improves performance for queries filtering by date ranges
            // Optimized for SQL Server with included columns for covering index
            $table->index('created_at', 'purchases_created_at_index');
        });

        // For SQL Server: Add additional optimization
        // This creates a covering index to avoid key lookups
        if (config('database.default') === 'sqlsrv') {
            \DB::statement('
                CREATE NONCLUSTERED INDEX [purchases_created_user_covering_idx]
                ON [purchases] ([created_at] ASC, [user_id] ASC)
                INCLUDE ([id])
                WITH (ONLINE = OFF, FILLFACTOR = 90)
            ');
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Drop SQL Server covering index if it exists
        if (config('database.default') === 'sqlsrv') {
            \DB::statement('
                IF EXISTS (SELECT * FROM sys.indexes WHERE name = \'purchases_created_user_covering_idx\')
                    DROP INDEX [purchases_created_user_covering_idx] ON [purchases]
            ');
        }

        Schema::table('purchases', function (Blueprint $table) {
            // Drop the index
            $table->dropIndex('purchases_created_at_index');
        });
    }
}
