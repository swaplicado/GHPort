<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePayrollCutsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('payroll_cuts', function (Blueprint $table) {
            $table->increments('id');
            $table->enum('type', ['week', 'biweek']);
            $table->integer('year');
            $table->integer('num');
            $table->date('start_date')->nullable(); // la primera quincena registrada puede venir sin inicio
            $table->date('end_date');
            $table->timestamps();

            $table->unique(['type', 'year', 'num']);
            $table->index(['type', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('payroll_cuts');
    }
}
