<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('design_owner', 150)->nullable();
            $table->timestamp('design_activity_at')->nullable();
            $table->string('production_vendor', 50)->nullable();
            $table->json('design_review')->nullable();
            $table->string('approved_design_path')->nullable();
            $table->json('cost_lines')->nullable();
        });

        foreach ($this->stages() as $old => $new) {
            DB::table('orders')->where('type', 'undangan_produksi')->where('current_stage', $old)
                ->update(['current_stage' => $new, 'version' => DB::raw('version + 1')]);
        }
    }

    public function down(): void
    {
        foreach (['ACC Design' => 'ACC', 'Produksi' => 'Produksi dan Finishing', 'Pelunasan' => 'Pelunasan dan Pengiriman'] as $old => $new) {
            DB::table('orders')->where('type', 'undangan_produksi')->where('current_stage', $new)
                ->update(['current_stage' => $old, 'version' => DB::raw('version + 1')]);
        }
        foreach (['QC' => 'ACC Design', 'QC Kedua' => 'Finishing'] as $stage => $old) {
            DB::table('orders')->where('type', 'undangan_produksi')->where('current_stage', $stage)
                ->update(['current_stage' => $old, 'version' => DB::raw('version + 1')]);
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['design_owner', 'design_activity_at', 'production_vendor', 'design_review', 'approved_design_path', 'cost_lines']);
        });
    }

    private function stages(): array
    {
        return ['DP Diterima' => 'Order Masuk', 'ACC Design' => 'ACC', 'Produksi' => 'Produksi dan Finishing', 'Finishing' => 'Produksi dan Finishing', 'Pelunasan' => 'Pelunasan dan Pengiriman'];
    }
};
