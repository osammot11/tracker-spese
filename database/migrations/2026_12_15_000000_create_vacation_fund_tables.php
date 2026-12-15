<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vacation_fund_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('balance_cents')->default(0);
        });

        Schema::create('vacation_fund_movements', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('delta_cents');
            $table->date('date');
            $table->string('description')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('source_transaction_id')->nullable()->unique();
            $table->json('source_transaction')->nullable();
            $table->timestamps();
        });

        DB::table('vacation_fund_balances')->insert(['id' => 1, 'balance_cents' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('vacation_fund_movements');
        Schema::dropIfExists('vacation_fund_balances');
    }
};
