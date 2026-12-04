<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use DB;

/**
 * CAP - API de fechas de corte de prenómina.
 * GET /api/payrollcuts?date=YYYY-MM-DD  (si no se manda date, se usa hoy)
 */
class PayrollCutsController extends Controller
{
    public function getCuts(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        if($validator->fails()){
            return response()->json([
                'status' => 'error',
                'message' => 'La fecha debe tener formato Y-m-d',
                'data' => null
            ], 422);
        }

        try {
            $date = $request->date;
            if(is_null($date)){
                $date = Carbon::today()->toDateString();
            }

            $lWeek = PayrollCutsController::getWeekCuts($date);
            $lBiWeek = PayrollCutsController::getBiWeekCuts($date);

            return response()->json([
                'status' => 'success',
                'message' => 'Fechas de corte obtenidas correctamente',
                'data' => [
                    'date' => $date,
                    'week' => $lWeek,
                    'biweek' => $lBiWeek,
                ]
            ], 200);
        } catch (\Throwable $th) {
            \Log::error($th);
            return response()->json([
                'status' => 'error',
                'message' => 'Error al obtener las fechas de corte',
                'data' => null
            ], 500);
        }
    }

    /**
     * Semanas: periodo que contiene la fecha + semanas ya terminadas del mismo año.
     * La tabla week_cut ya tiene ini y fin.
     */
    public static function getWeekCuts($date)
    {
        $oCurrent = \DB::table('week_cut')
                        ->where('ini', '<=', $date)
                        ->where('fin', '>=', $date)
                        ->first();

        $year = !is_null($oCurrent) ? $oCurrent->year : Carbon::parse($date)->year;

        $lClosed = \DB::table('week_cut')
                        ->where('year', $year)
                        ->where('fin', '<', $date)
                        ->orderBy('num')
                        ->get();

        $lCuts = [];
        foreach($lClosed as $cut){
            $lCuts[] = PayrollCutsController::formatCut($cut->num, $cut->year, $cut->ini, $cut->fin);
        }

        $current = null;
        if(!is_null($oCurrent)){
            $current = PayrollCutsController::formatCut($oCurrent->num, $oCurrent->year, $oCurrent->ini, $oCurrent->fin);
        }

        return [
            'current' => $current,
            'cuts' => $lCuts,
        ];
    }

    /**
     * Quincenas: la tabla hrs_prepay_cut solo tiene dt_cut (fecha fin),
     * el inicio es el corte anterior + 1 día.
     */
    public static function getBiWeekCuts($date)
    {
        $oCurrent = \DB::table('hrs_prepay_cut')
                        ->where('is_delete', 0)
                        ->where('dt_cut', '>=', $date)
                        ->orderBy('dt_cut')
                        ->first();

        $year = !is_null($oCurrent) ? $oCurrent->year : Carbon::parse($date)->year;

        $lClosed = \DB::table('hrs_prepay_cut')
                        ->where('is_delete', 0)
                        ->where('year', $year)
                        ->where('dt_cut', '<', $date)
                        ->orderBy('dt_cut')
                        ->get();

        //fecha del primer corte del año (o el actual si aun no hay cortes cerrados)
        $firstDtCut = null;
        if(count($lClosed) > 0){
            $firstDtCut = $lClosed[0]->dt_cut;
        }else if(!is_null($oCurrent)){
            $firstDtCut = $oCurrent->dt_cut;
        }

        //corte anterior al primero (normalmente el ultimo del año pasado)
        $prevDtCut = null;
        if(!is_null($firstDtCut)){
            $prevDtCut = \DB::table('hrs_prepay_cut')
                            ->where('is_delete', 0)
                            ->where('dt_cut', '<', $firstDtCut)
                            ->max('dt_cut');
        }

        $lCuts = [];
        foreach($lClosed as $cut){
            $lCuts[] = PayrollCutsController::formatCut($cut->num, $cut->year, PayrollCutsController::nextDay($prevDtCut), $cut->dt_cut);
            $prevDtCut = $cut->dt_cut;
        }

        $current = null;
        if(!is_null($oCurrent)){
            $current = PayrollCutsController::formatCut($oCurrent->num, $oCurrent->year, PayrollCutsController::nextDay($prevDtCut), $oCurrent->dt_cut);
        }

        return [
            'current' => $current,
            'cuts' => $lCuts,
        ];
    }

    public static function formatCut($num, $year, $startDate, $endDate)
    {
        return [
            'num' => (int) $num,
            'year' => (int) $year,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    public static function nextDay($date)
    {
        if(is_null($date)){
            return null;
        }

        return Carbon::parse($date)->addDay()->toDateString();
    }
}