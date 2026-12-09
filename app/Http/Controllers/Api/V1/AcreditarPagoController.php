<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;
use App\Http\Requests\AcreditarPagoRequest;

class AcreditarPagoController extends Controller
{

    public function __invoke(AcreditarPagoRequest $request)
    {

        $validated = $request->validated();

        Log::info(
            'Request received',
            [
                'ipAddresses' => $request->getClientIpAddresses(),
                'parameters' =>  $validated
            ]
        );

        $linea_de_captura = app()->isProduction() ? $validated['c_referencia'] : $validated['referencia'];

        try {

            $response = Http::withToken(config('services.sgc.token'))
                            ->accept('application/json')
                            ->asForm()
                            ->post(
                                config('services.sgc.acreditar_pago'),
                                [
                                    'linea_captura' => $linea_de_captura
                                ]
                            );

            if($response->status() !== 200){

                $response = Http::withToken(config('services.sistema_tramites.token'))
                            ->accept('application/json')
                            ->asForm()
                            ->post(
                                config('services.sistema_tramites.acreditar_pago'),
                                [
                                    'linea_captura' => $linea_de_captura
                                ]
                            );

                if($response->status() !== 200){

                    Log::warning(
                        "Error al acreditar pago desde servicio de pago en línea.",
                        [
                            'linea de captura' => $linea_de_captura,
                        ]
                    );

                    return redirect()->route('dashboard', ['error' => 'No fue posible acreditar el trámite.']);

                }else{

                    return redirect()->route('dashboard', ['success' => 'El trámite fue acreditado con éxito.']);

                }

            }else{

                return redirect()->route('dashboard', ['success' => 'El trámite fue acreditado con éxito.']);

            }

        } catch (\Throwable $th) {

            Log::error(
                "Error al acreditar pago desde servicio de pago en línea.",
                [
                    'message' => $th->getMessage(),
                    'linea de captura' => $linea_de_captura,
                    'trace' => $th
                ]
            );

            return response()->json([
                'result' => 'error',
            ], 500);

        }

    }

}
