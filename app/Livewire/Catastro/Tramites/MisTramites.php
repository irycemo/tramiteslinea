<?php

namespace App\Livewire\Catastro\Tramites;

use Livewire\Component;
use Illuminate\Support\Arr;
use App\Services\SGCService;
use App\Constantes\Constantes;
use Illuminate\Support\Facades\Log;
use App\Exceptions\GeneralException;
use App\Http\Controllers\TramiteReciboController;
use App\Traits\SapTrait;

class MisTramites extends Component
{

    use SapTrait;

    public $estados;
    public $estado;
    public $años;
    public $folio;
    public $usuario = 11;
    public $tipo_servicio;
    public $servicio;
    public $año;
    public $localidad;
    public $oficina;
    public $t_predio;
    public $registro;
    public $paginaActual = 1;
    public $paginaAnterior;
    public $paginaSiguiente;
    public $pagination = 10;
    public $servicios;

    public $modal = false;

    public $tramiteSeleccionado;

    public $token;
    public $link_pago_linea;

    public function updated($field, $value){

        if($value == '') $this->{$field} = null;

    }

    public function nextPage(){ (int)$this->paginaActual++; $this->dispatch('gotoTop'); }

    public function previousPage(){ (int)$this->paginaActual--; $this->dispatch('gotoTop'); }

    public function abrirModalVer($tramite){

        $this->modal = true;

        $this->tramiteSeleccionado =  $tramite;

        if($this->tramiteSeleccionado['estado'] === 'nuevo'){

            $this->token = $this->encrypt_decrypt("encrypt", $this->tramiteSeleccionado['linea_de_captura'] . $this->tramiteSeleccionado['monto'] . config('services.sap.concepto') . $this->tramiteSeleccionado['fecha_vencimiento']);

        }

    }

    public function genererOrdenPago($tramite){

        try {

            $pdf = (new TramiteReciboController())->imprimir($tramite);

            return response()->streamDownload(
                fn () => print($pdf->output()),
                'orden_' . $tramite['año'] . '-' . $tramite['folio'] . '-' . $tramite['usuario'] . '.pdf'
            );

        } catch (\Throwable $th) {

            Log::error(
                "Error al generar orden de pago de servicio catastral.",
                [
                    'usuario' => auth()->user()->name,
                    'entidad' => auth()->user()->entidad->nombre(),
                    'linea de captura' => $tramite['linea_de_captura'],
                    'message' => $th->getMessage(),
                    'trace' => $th
                ]
            );
            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);

        }

    }

    public function validarPago($tramite){

        try {

            (new SGCService())->acreditarPago($tramite['linea_de_captura']);

        } catch (GeneralException $ex) {

            Log::warning(
                "Error validar pago de servicio catastral.",
                [
                    'message' => $ex->getMessage(),
                    'usuario' => auth()->user()->name,
                    'entidad' => auth()->user()->entidad->nombre(),
                    'linea de captura' => $tramite['linea_de_captura']
                ]
            );

            $this->dispatch('mostrarMensaje', ['warning', $ex->getMessage()]);

        } catch (\Throwable $th) {

            Log::error(
                "Error validar pago de servicio catastral.",
                [
                    'usuario' => auth()->user()->name,
                    'entidad' => auth()->user()->entidad->nombre(),
                    'linea de captura' => $tramite['linea_de_captura'],
                    'message' => $th->getMessage(),
                    'trace' => $th
                ]
            );

            $this->dispatch('mostrarMensaje', ['error', "Ha ocurrido un error."]);

        }

    }

    public function mount(){

        if(auth()->user()->hasRole('Administrador')){

            abort(403, 'Esta área no esta disponible para usuarios con rol Administrador para ver los tramites dirigase al Sistema de Gestión Catastral.');

        }

        $this->años = Constantes::AÑOS;

        $this->año = now()->format('Y');

        $this->estado = request()->query('estado');

        $this->link_pago_linea = config('services.sap.link_pago_linea');

        try {

            $servicios = (new SGCService())->consultarServicios(['DM34', 'D728', 'D729', 'D730']);

            $this->servicios = collect($servicios['data']);

        } catch (GeneralException $ex) {

            Log::error("Error al consultar consultar servicios es SGC.",
                [
                    'usuario' => auth()->user()->name,
                    'entidad' => auth()->user()->entidad->nombre(),
                    'message' => $ex->getMessage(),
                    'trace' => $ex
                ]
            );

            abort(403, message:$ex->getMessage());

        } catch (\Throwable $th) {

            Log::error("Error al consultar consultar servicios es SGC.",
                [
                    'usuario' => auth()->user()->name,
                    'entidad' => auth()->user()->entidad->nombre(),
                    'message' => $th->getMessage(),
                    'trace' => $th
                ]
            );

            abort(403, message:"Error al consultar servicios");

        }

    }

    public function render()
    {

        $tramites = [];

        try {

            $data = (new SGCService())->consultarTramites(
                                                            auth()->user()->entidad_id,
                                                            $this->estado,
                                                            $this->año,
                                                            $this->folio,
                                                            $this->usuario,
                                                            $this->tipo_servicio,
                                                            $this->servicio,
                                                            $this->localidad,
                                                            $this->oficina,
                                                            $this->t_predio,
                                                            $this->registro,
                                                            $this->paginaActual,
                                                            $this->pagination
                                                        );

            $this->paginaActual = Arr::get($data, 'meta.current_page');
            $this->paginaAnterior = Arr::get($data, 'links.prev');
            $this->paginaSiguiente = Arr::get($data, 'links.next');

            $tramites = collect($data['data']);

        } catch (GeneralException $ex) {

            abort(403, message:$ex->getMessage());

        } catch (\Throwable $th) {

            Log::error("Error al consultar consultar tramites es SGC. " . $th);

            abort(403, message:"Error al consultar tramites");

        }

        return view('livewire.catastro.tramites.mis-tramites', compact('tramites'))->extends('layouts.admin');
    }

}
