<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $renamed = $this->renameDuplicateReferences();

        if ($renamed > 0) {
            Log::warning('cash.movement_duplicate_references_renamed', ['count' => $renamed]);
        }

        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'type', 'reference'], 'cash_movements_tenant_type_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->dropUnique('cash_movements_tenant_type_reference_unique');
        });
    }

    private function renameDuplicateReferences(): int
    {
        $renamed = 0;

        $groups = DB::table('cash_movements')
            ->select('tenant_id', 'type', 'reference')
            ->whereNotNull('reference')
            ->groupBy('tenant_id', 'type', 'reference')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $ids = DB::table('cash_movements')
                ->where('tenant_id', $group->tenant_id)
                ->where('type', $group->type)
                ->where('reference', $group->reference)
                ->orderBy('id')
                ->pluck('id')
                ->all();

            foreach (array_slice($ids, 1) as $id) {
                DB::table('cash_movements')
                    ->where('id', $id)
                    ->update(['reference' => substr((string) $group->reference, 0, 50).'#dup'.$id]);

                $renamed++;
            }
        }

        return $renamed;
    }
};
