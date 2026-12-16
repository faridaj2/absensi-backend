<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instansi_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instansi_id')->constrained('instansis')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['instansi_id', 'user_id']);
        });

        // Backfill dari users.instansi_id yang sudah ada
        $rows = DB::table('users')
            ->whereNotNull('instansi_id')
            ->get(['id', 'instansi_id']);

        $now = now();
        foreach ($rows as $r) {
            DB::table('instansi_user')->updateOrInsert(
                ['instansi_id' => $r->instansi_id, 'user_id' => $r->id],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instansi_user');
    }
};
