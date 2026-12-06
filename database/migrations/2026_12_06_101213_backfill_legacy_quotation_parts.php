<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('repair_quotations', 'quoted_parts')) {
            return;
        }

        DB::table('repair_quotations')->select(['id', 'quoted_parts'])
            ->whereNotNull('quoted_parts')->whereNull('estimated_parts')
            ->chunkById(100, function ($quotations): void {
                DB::transaction(function () use ($quotations): void {
                    foreach ($quotations as $quotation) {
                        $legacyParts = json_decode($quotation->quoted_parts, true, flags: JSON_THROW_ON_ERROR);
                        if (! is_array($legacyParts) || ! array_is_list($legacyParts)) {
                            throw new UnexpectedValueException("Invalid parts list for quotation {$quotation->id}.");
                        }

                        $estimatedParts = [];
                        foreach ($legacyParts as $part) {
                            if (! is_int($part['part_id'] ?? null) || $part['part_id'] < 1
                                || ! is_int($part['quantity'] ?? null) || $part['quantity'] < 1
                                || ! is_string($part['code'] ?? null) || ! is_string($part['name'] ?? null)
                                || ! is_int($part['unit_price_cents'] ?? null) || $part['unit_price_cents'] < 0
                                || ! is_int($part['line_total_cents'] ?? null) || $part['line_total_cents'] < 0) {
                                throw new UnexpectedValueException("Invalid part data for quotation {$quotation->id}.");
                            }

                            $estimatedParts[] = [
                                'part_id' => $part['part_id'],
                                'code' => $part['code'],
                                'name' => $part['name'],
                                'quantity' => $part['quantity'],
                                'unit_price' => $part['unit_price_cents'] / 100,
                                'subtotal' => $part['line_total_cents'] / 100,
                            ];
                        }

                        DB::table('repair_quotations')->where('id', $quotation->id)->whereNull('estimated_parts')
                            ->update(['estimated_parts' => json_encode($estimatedParts, JSON_THROW_ON_ERROR)]);
                    }
                });
            });
    }

    public function down(): void
    {
        // Keep historical estimates available after rollback. The original quoted_parts data is retained.
    }
};
