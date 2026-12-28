<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Soporte;
use App\Pedido;
use App\Garantia;
use App\Producto;
use App\Models\Cliente;
use App\Models\Configuracion;
use Carbon\Carbon;

class ConsultarController extends Controller {
    public function soporte() {
        $whatsapp = Configuracion::where('nombre', 'contacto_whatsapp')->first();
        return view('consultar.soporte', compact('whatsapp'));
    }

    public function soporte_buscar(Request $request) {
        $dato = strtoupper($request->search);

        $barras = substr($dato, 0, 7);
        $id = substr($dato, -1, 4);

        $soporte = Soporte::where('id', $id)->where('codigo_barras', $barras)->with(['getCliente', 'getDetalles'])->first();

        if ($soporte) {
            return [
                'state' => 'success',
                'soporte' => $soporte,
            ];
        } else {
            return [
                'state' => 'error',
            ];
        }
    }

    public function pedido() {
        $whatsapp = Configuracion::where('nombre', 'contacto_whatsapp')->first();
        return view('consultar.pedido', compact('whatsapp'));
    }

    public function pedido_buscar(Request $request) {

        $dato = strtoupper($request->search);

        $barras = substr($dato, 0, 7);
        $id = substr($dato, -1, 4);

        $pedido = pedido::where('id', $id)->where('codigo_barras', $barras)->with(['getCliente', 'getDetalles'])->first();

        if ($pedido) {
            return [
                'state' => 'success',
                'pedido' => $pedido,
            ];
        } else {
            return [
                'state' => 'error',
            ];
        }
    }
    public function garantia() {
        $whatsapp = Configuracion::where('nombre', 'contacto_whatsapp')->first();
        $garantia = Garantia::with('getManuales')->first();
        $resta = Garantia::select('garantia.garantia')->get();

        $fventa = Garantia::select('garantia.fecha_venta');
        $prod = Garantia::with('getManuales.getManual')->first();
        //$date =Garantia::select('garantia.fecha_venta')->get();
        return view('consultar.garantia', compact('whatsapp', 'garantia', 'prod'));
        //return ($garantia);
    }

    public function garantia_buscar(Request $request) {
        try {
            \Log::info('=== INICIO garantia_buscar ===');
            \Log::info('Búsqueda por serie: ' . $request->search);

            $garantia = Garantia::where('serie', 'LIKE', "%{$request->search}%")
                ->with(['getManuales.getManual', 'getDriversprod.getDrivers'])
                ->first();

            if ($garantia) {
                \Log::info('Garantía encontrada ID: ' . $garantia->id);

                $productos = $garantia->getProductos;
                \Log::info('Productos encontrados: ' . count($productos));

                if ($productos && $productos->count() > 0) {
                    $garantia->setRelation('getProductos', $this->procesarProductosGarantia($productos));
                }

                return [
                    'state' => 'success',
                    'garantia' => $garantia,
                ];
            } else {
                \Log::warning('No se encontró garantía con serie: ' . $request->search);
                return [
                    'state' => 'error',
                ];
            }
        } catch (\Exception $e) {
            \Log::error('Error en garantia_buscar: ' . $e->getMessage() . ' - Línea: ' . $e->getLine());
            return [
                'state' => 'error',
            ];
        }
    }

    public function buscar_serie($serie) {
        try {
            $whatsapp = Configuracion::where('nombre', 'contacto_whatsapp')->first();
            $prod = Garantia::with('getManuales.getManual')->first();

            $garantia = Garantia::where('serie', 'LIKE', "%{$serie}%")
                ->with(['getManuales.getManual', 'getDriversprod.getDrivers'])
                ->first();

            if (!$garantia) {
                return redirect()->route('consultar.garantia', ['serie' => $serie]);
            }

            $productos = $garantia->getProductos;
            \Log::info('QR - Productos encontrados: ' . count($productos));

            if ($productos && $productos->count() > 0) {
                $garantia->setRelation('getProductos', $this->procesarProductosGarantia($productos, 'QR - '));
            }

            return view('consultar.garantiaQR', compact('whatsapp', 'garantia', 'prod'));
        } catch (\Exception $e) {
            \Log::error('Error en buscar_serie: ' . $e->getMessage() . ' - Línea: ' . $e->getLine());
            abort(500, 'Error al procesar la garantía');
        }
    }

    private function procesarProductosGarantia($productos, string $logPrefix = '') {
        $campoMapping = [
            'procesador' => 'procesador',
            'ram' => 'ram',
            'memoria ram' => 'ram',
            'almacenamiento' => 'almacenamiento',
            'unidad óptica' => 'unidad_optica',
            'unidad optica' => 'unidad_optica',
            'conectividad lan' => 'conectividad_lan',
            'conectividad wlan' => 'conectividad_wlan',
            'conectividad usb' => 'conectividad_usb',
            'conectividad vga' => 'conectividad_vga',
            'conectividad hdmi' => 'conectividad_hdmi',
            'sistema operativo' => 'sistema_operativo',
            'ofimatica' => 'suite_ofimatica',
            'ofimática' => 'suite_ofimatica',
            'suite ofimatica' => 'suite_ofimatica',
            'suite ofimática' => 'suite_ofimatica',
            'periféricos' => 'perifericos',
            'perifericos' => 'perifericos',
        ];

        $valoresDefault = [
            'suite_ofimatica' => 'NO INCLUYE',
            'perifericos' => 'NO ESPECIFICADO',
        ];

        $productosProcessados = [];

        foreach ($productos as $producto) {
            \Log::info($logPrefix . 'Procesando producto ID: ' . $producto->id . ', Nombre: ' . $producto->nombre);

            $productoArray = $producto->toArray();

            foreach ($valoresDefault as $campo => $valor) {
                if (empty(trim((string) ($productoArray[$campo] ?? '')))) {
                    $productoArray[$campo] = $valor;
                }
            }

            if ($producto->modelo) {
                $modeloArr = $producto->modelo->toArray();
                $modeloArr['img_url'] = $producto->modelo->img_url;
                $productoArray['modelo'] = $modeloArr;
            }

            $specs = \DB::table('especificaciones')
                ->where('producto_id', $producto->id)
                ->get();

            \Log::info($logPrefix . 'Especificaciones encontradas para producto ' . $producto->id . ': ' . count($specs));

            if ($specs && count($specs) > 0) {
                foreach ($specs as $esp) {
                    $campoKey = mb_strtolower(trim((string) $esp->campo), 'UTF-8');
                    $nombreCampo = $campoMapping[$campoKey] ?? str_replace(' ', '_', $campoKey);

                    \Log::info($logPrefix . 'Especificación original: "' . $esp->campo . '" → Mapeado a: "' . $nombreCampo . '" = ' . $esp->descripcion);
                    if ($nombreCampo === 'mouse' && preg_match('/(?:cable\s+de\s+poder|manuales|drivers|t[eé]rminos)/iu', $esp->descripcion)) {
                        $productoArray['accesorios'] = $esp->descripcion;
                        $productoArray['mouse'] = 'SI';
                    } else {
                        $productoArray[$nombreCampo] = $esp->descripcion;
                    }
                }
            } else {
                \Log::warning($logPrefix . 'NO hay especificaciones para producto_id: ' . $producto->id);
            }

            // Defensa en profundidad para fichas ya guardadas con texto de filas posteriores en suite_ofimatica
            if (!empty($productoArray['suite_ofimatica'])) {
                $sof = (string) $productoArray['suite_ofimatica'];
                $sof = preg_replace('/\s*(?:Unidad\s+de\s+Proceso\s+Neuronal|\(NPU\)|\bNPU\b|Soluci[oó]n\s+t[eé]rmica|Interfaces\s*\(I\/O\)|Conectores\s+de\s+V[ií]deo|Conectores\s+de|Slot\s+de\s+Expansi[oó]n|Ranuras\s+de\s+Expansi[oó]n|Fuente\s+de\s+Poder|Seguridad|Gabinete|Alimentaci[oó]n|Teclado|Mouse|Accesorios|Garant[ií]a|Empaque|Certificaciones|Sistema\s+de\s+Manejo).*$/isu', '', $sof);
                $sof = trim($sof, " \t\n\r\0\x0B:;,-.");
                $productoArray['suite_ofimatica'] = $sof !== '' ? $sof : 'NO INCLUYE';
            }

            $ficha = trim((string) ($productoArray['ficha_tecnica'] ?? ''));
            if ($ficha !== '') {
                $productoArray['ficha_tecnica_url'] = preg_match('#^https?://#i', $ficha)
                    ? $ficha
                    : asset('storage/' . ltrim(preg_replace('#^/?storage/#', '', $ficha), '/'));
            } else {
                $productoArray['ficha_tecnica_url'] = null;
            }

            $productosProcessados[] = $productoArray;
        }

        return collect($productosProcessados);
    }

}
