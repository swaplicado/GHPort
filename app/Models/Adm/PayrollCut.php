<?php

namespace App\Models\Adm;

use Illuminate\Database\Eloquent\Model;

/**
 * PGH - Corte de prenómina (semanal o quincenal) sincronizado desde CAP.
 */
class PayrollCut extends Model
{
    protected $table = 'payroll_cuts';

    protected $fillable = ['type', 'year', 'num', 'start_date', 'end_date'];
}