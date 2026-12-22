<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'goqris_ref_id')) {
                $table->uuid('goqris_ref_id')->nullable()->unique()->after('ipaymu_trx_id');
            }
            if (!Schema::hasColumn('orders', 'goqris_trx_id')) {
                $table->string('goqris_trx_id')->nullable()->after('goqris_ref_id');
            }
            if (!Schema::hasColumn('orders', 'goqris_project')) {
                $table->string('goqris_project')->nullable()->after('goqris_trx_id');
            }
            if (!Schema::hasColumn('orders', 'qris_total')) {
                $table->unsignedInteger('qris_total')->nullable()->after('goqris_project');
            }
            if (!Schema::hasColumn('orders', 'qris_string')) {
                $table->text('qris_string')->nullable()->after('qris_total');
            }
            if (!Schema::hasColumn('orders', 'qris_expires_at')) {
                $table->timestamp('qris_expires_at')->nullable()->after('qris_string');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('orders', 'goqris_ref_id') ? 'goqris_ref_id' : null,
                Schema::hasColumn('orders', 'goqris_trx_id') ? 'goqris_trx_id' : null,
                Schema::hasColumn('orders', 'goqris_project') ? 'goqris_project' : null,
                Schema::hasColumn('orders', 'qris_total') ? 'qris_total' : null,
                Schema::hasColumn('orders', 'qris_string') ? 'qris_string' : null,
                Schema::hasColumn('orders', 'qris_expires_at') ? 'qris_expires_at' : null,
            ]);
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
