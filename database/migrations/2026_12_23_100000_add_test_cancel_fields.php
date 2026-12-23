<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pathology_report', 'radiology_report', 'ipd_prescription_test'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'is_cancelled')) {
                    $table->boolean('is_cancelled')->default(false);
                }
                if (! Schema::hasColumn($tableName, 'cancelled_at')) {
                    $table->dateTime('cancelled_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cancelled_by')) {
                    $table->unsignedBigInteger('cancelled_by')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'cancel_reason')) {
                    $table->string('cancel_reason', 255)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['pathology_report', 'radiology_report', 'ipd_prescription_test'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                foreach (['is_cancelled', 'cancelled_at', 'cancelled_by', 'cancel_reason'] as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
