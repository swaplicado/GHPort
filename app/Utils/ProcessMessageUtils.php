<?php

namespace App\Utils;

use Carbon\Carbon;

/**
 * PGH - Registro de mensajes del proceso de aprobacion/rechazo.
 * Guarda el ultimo mensaje en la solicitud (applications / hours_leave)
 * y cada evento en la tabla requests_process_log.
 *
 * IMPORTANTE: llamar SIEMPRE fuera de la transaccion (despues del rollBack o del commit),
 * si no, el rollBack tambien borra el mensaje.
 */
class ProcessMessageUtils
{
    //Tipo de solicitud
    const REQUEST_APPLICATION = 'application'; // vacaciones e incidencias
    const REQUEST_PERMISSION = 'permission';   // permisos por horas

    //Accion
    const ACTION_APROBAR = 'aprobar';
    const ACTION_RECHAZAR = 'rechazar';
    const ACTION_ENVIAR_AUTORIZAR = 'enviar_autorizar';
    const ACTION_DESCARTAR = 'descartar';

    //Tipo de mensaje
    const TYPE_SISTEMA_EXTERNO = 'sistema_externo';
    const TYPE_VOBO_CERRADO = 'vobo_cerrado';
    const TYPE_ERROR_INESPERADO = 'error_inesperado';
    const TYPE_FUERA_FECHA_LIMITE = 'fuera_fecha_limite';
    const TYPE_ERROR_PROCESO = 'error_proceso'; // el controlador respondio success = false

    /**
     * Registra un mensaje en el historial y lo deja como ultimo mensaje de la solicitud.
     * Nunca lanza excepcion para no romper el flujo principal.
     */
    public static function register($requestType, $requestId, $action, $messageType, $message, $isError = true)
    {
        if(is_null($requestId)){
            return;
        }

        try {
            $userId = delegationUtils::getIdUser();
            $now = Carbon::now();

            \DB::table('requests_process_log')->insert([
                'application_id_n' => $requestType == processMessageUtils::REQUEST_APPLICATION ? $requestId : null,
                'hours_leave_id_n' => $requestType == processMessageUtils::REQUEST_PERMISSION ? $requestId : null,
                'action' => $action,
                'message_type' => $messageType,
                'message' => $message,
                'is_error' => $isError,
                'created_by' => $userId,
                'updated_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            processMessageUtils::setLastMessage($requestType, $requestId, $message, $now);
        } catch (\Throwable $th) {
            \Log::error('processMessageUtils::register: ' . $th->getMessage());
        }
    }

    /**
     * Despues de aprobar/rechazar con exito:
     * si fue fuera de la fecha limite lo registra como aviso, si no limpia el ultimo mensaje
     * (el historial conserva los errores anteriores).
     */
    public static function registerSuccess($requestType, $oRequest, $action)
    {
        try {
            $requestId = processMessageUtils::getRequestId($requestType, $oRequest);

            $isLate = processMessageUtils::checkDeadline($requestType, $oRequest, $action);
            if(!$isLate){
                processMessageUtils::clear($requestType, $requestId);
            }
        } catch (\Throwable $th) {
            \Log::error('processMessageUtils::registerSuccess: ' . $th->getMessage());
        }
    }

    /**
     * Si hoy es despues de la fecha limite de aprobacion registra el aviso y regresa true.
     */
    public static function checkDeadline($requestType, $oRequest, $action)
    {
        if(is_null($oRequest->approval_deadline_date_n)){
            return false;
        }

        $oDeadline = Carbon::parse($oRequest->approval_deadline_date_n);
        if(!Carbon::today()->gt($oDeadline)){
            return false;
        }

        $actionText = $action == processMessageUtils::ACTION_RECHAZAR ? 'rechazó' : 'aprobó';
        $message = 'Se ' . $actionText . ' fuera de la fecha límite de aprobación (' . $oDeadline->format('d-m-Y') . ')';

        processMessageUtils::register(
            $requestType,
            processMessageUtils::getRequestId($requestType, $oRequest),
            $action,
            processMessageUtils::TYPE_FUERA_FECHA_LIMITE,
            $message,
            false
        );

        return true;
    }

    /**
     * Limpia el ultimo mensaje de la solicitud (el historial no se toca).
     */
    public static function clear($requestType, $requestId)
    {
        try {
            processMessageUtils::setLastMessage($requestType, $requestId, null, null);
        } catch (\Throwable $th) {
            \Log::error('processMessageUtils::clear: ' . $th->getMessage());
        }
    }

    /**
     * Registra el resultado de una accion (aprobar, rechazar, descartar) a partir del json
     * que regresan los controladores: {"success": bool, "message": "..."}.
     * Se usa desde ExportUtils, cuando el controlador ya termino (commit o rollBack).
     */
    public static function registerResult($requestType, $requestId, $action, $oResult, $isException = false)
    {
        try {
            if(is_null($requestId)){
                return;
            }

            $success = isset($oResult->success) && $oResult->success;

            if($success){
                if($requestType == processMessageUtils::REQUEST_APPLICATION){
                    $oRequest = \App\Models\Vacations\Application::find($requestId);
                }else{
                    $oRequest = \App\Models\Permissions\Permission::find($requestId);
                }

                if(!is_null($oRequest)){
                    processMessageUtils::registerSuccess($requestType, $oRequest, $action);
                }
                return;
            }

            $message = isset($oResult->message) && $oResult->message != ''
                        ? $oResult->message
                        : 'Ocurrió un error inesperado';

            processMessageUtils::register(
                $requestType,
                $requestId,
                $action,
                $isException ? processMessageUtils::TYPE_ERROR_INESPERADO : processMessageUtils::TYPE_ERROR_PROCESO,
                $message
            );
        } catch (\Throwable $th) {
            \Log::error('processMessageUtils::registerResult: ' . $th->getMessage());
        }
    }

    private static function setLastMessage($requestType, $requestId, $message, $date)
    {
        if($requestType == processMessageUtils::REQUEST_APPLICATION){
            \DB::table('applications')
                ->where('id_application', $requestId)
                ->update([
                    'process_message_n' => $message,
                    'process_message_date_n' => $date,
                ]);
        }else{
            \DB::table('hours_leave')
                ->where('id_hours_leave', $requestId)
                ->update([
                    'process_message_n' => $message,
                    'process_message_date_n' => $date,
                ]);
        }
    }

    private static function getRequestId($requestType, $oRequest)
    {
        if($requestType == processMessageUtils::REQUEST_APPLICATION){
            return $oRequest->id_application;
        }

        return $oRequest->id_hours_leave;
    }
}