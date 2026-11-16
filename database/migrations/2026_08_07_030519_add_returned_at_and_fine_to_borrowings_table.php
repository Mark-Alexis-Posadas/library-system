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
        if (!Schema::hasColumn('borrowings', 'returned_at')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->date('returned_at')->nullable()->after('due_at');
            });
        }

        if (!Schema::hasColumn('borrowings', 'fine')) {
            Schema::table('borrowings', function (Blueprint $table) {
                $table->decimal('fine', 10, 2)->default(0)->after('returned_at');
            });
        }
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $columns = array_filter(
            ['returned_at', 'fine'],
            fn (string $column): bool => Schema::hasColumn('borrowings', $column)
        );

        if ($columns !== []) {
            Schema::table('borrowings', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
