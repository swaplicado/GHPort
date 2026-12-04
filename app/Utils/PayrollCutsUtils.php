<?php

namespace App\Utils;

use App\Models\Adm\PayrollCut;

class PayrollCutsUtils
{
    /**
     * Regresa 'week' o 'biweek' segun la forma de pago del usuario.
     */
    public static function getUserPayType($userId)
    {
        $oUser = \DB::table('users')
                    ->where('id', $userId)
                    ->first();

        if(is_null($oUser)){
            return null;
        }

        if($oUser->payment_frec_id == 1){
            return 'week';
        }else if($oUser->payment_frec_id == 2){
            return 'biweek';
        }

        return null;
    }

    /**
     * Regresa la fecha fin del corte en el que cae la fecha, segun el tipo (week / biweek).
     * Si no hay corte sincronizado que cubra la fecha regresa null.
     */
    public static function getCutEndDate($type, $date)
    {
        $oCut = PayrollCut::where('type', $type)
                    ->where('end_date', '>=', $date)
                    ->orderBy('end_date')
                    ->first();

        if(is_null($oCut)){
            return null;
        }

        return $oCut->end_date;
    }

    /**
     * Calcula la fecha limite de aprobacion de una solicitud.
     */
    public static function getApprovalDeadline($userId, $startDate)
    {
        $type = PayrollCutsUtils::getUserPayType($userId);
        if(is_null($type)){
            \Log::error('getApprovalDeadline: no se pudo determinar la forma de pago del usuario ' . $userId);
            return null;
        }

        $deadline = PayrollCutsUtils::getCutEndDate($type, $startDate);
        if(is_null($deadline)){
            \Log::error('getApprovalDeadline: no hay corte ' . $type . ' sincronizado para la fecha ' . $startDate);
        }

        return $deadline;
    }

    /**
     * Asigna la fecha limite a la solicitud (no hace save).
     */
    public static function setApprovalDeadline($oRequest)
    {
        $oRequest->approval_deadline_date_n = PayrollCutsUtils::getApprovalDeadline(
            $oRequest->user_id,
            $oRequest->start_date
        );

        return $oRequest;
    }
}