<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REVERTIBLE_FIELDS = ['guest_unit_value', 'event_guests', 'addendum_value'];

    public function up(): void
    {
        Schema::table('event_addendums', function (Blueprint $table) {
            $table->json('value_changes')->nullable()->after('new_total');
        });

        Schema::table('event_histories', function (Blueprint $table) {
            $table->string('addendum_code')->nullable()->after('event_addendum_id');
        });

        DB::statement("ALTER TABLE event_histories MODIFY action ENUM('created', 'updated', 'deleted') NOT NULL DEFAULT 'updated'");

        $histories = DB::table('event_histories')
            ->join('event_addendums', 'event_addendums.id', '=', 'event_histories.event_addendum_id')
            ->select('event_histories.id', 'event_histories.changes', 'event_addendums.id as addendum_id', 'event_addendums.event_id', 'event_addendums.number')
            ->get();

        foreach ($histories as $history) {
            DB::table('event_histories')->where('id', $history->id)->update(['addendum_code' => "{$history->event_id}-{$history->number}"]);

            DB::table('event_addendums')->where('id', $history->addendum_id)->update([
                'value_changes' => json_encode($this->valueChanges(json_decode($history->changes ?? '[]', true) ?: [])),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('event_histories')->where('action', 'deleted')->update(['action' => 'updated']);
        DB::statement("ALTER TABLE event_histories MODIFY action ENUM('created', 'updated') NOT NULL DEFAULT 'updated'");

        Schema::table('event_histories', function (Blueprint $table) {
            $table->dropColumn('addendum_code');
        });

        Schema::table('event_addendums', function (Blueprint $table) {
            $table->dropColumn('value_changes');
        });
    }

    /** O histórico guarda os valores já formatados ("R$ 1.234,56", "120"). */
    private function valueChanges(array $changes): array
    {
        $values = [];

        foreach ($changes as $change) {
            if (in_array($change['field'] ?? null, self::REVERTIBLE_FIELDS, true)) {
                $values[$change['field']] = ['old' => $this->number($change['old']), 'new' => $this->number($change['new'])];
            }
        }

        return $values;
    }

    private function number(string $display): float
    {
        return (float) str_replace(',', '.', preg_replace('/[^\d,-]/', '', $display));
    }
};
