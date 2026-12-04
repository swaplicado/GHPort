<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddProcessMessageToApplicationsAndHoursLeave extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->text('process_message_n')->nullable();
            $table->dateTime('process_message_date_n')->nullable();
        });

        Schema::table('hours_leave', function (Blueprint $table) {
            $table->text('process_message_n')->nullable();
            $table->dateTime('process_message_date_n')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['process_message_n', 'process_message_date_n']);
        });

        Schema::table('hours_leave', function (Blueprint $table) {
            $table->dropColumn(['process_message_n', 'process_message_date_n']);
        });
    }
}
