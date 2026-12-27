<?php

namespace App\Http\Controllers;

use App\Models\Entidad;
use Illuminate\Http\Request;

class EntidadController extends Controller
{
    /**
     * Obtener (o crear) el registro único de entidad.
     */
    public function show()
    {
        return response()->json($this->current(), 200);
    }

    /**
     * Guardar comandante general y director de RRHH.
     */
    public function update(Request $request)
    {
        $data = $request->validate([
            'director_general' => ['nullable', 'string', 'max:255'],
            'rrhh' => ['nullable', 'string', 'max:255'],
            'numero_gaceta' => ['required', 'string', 'max:100'],
            'fecha_gaceta' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
        ], [
            'numero_gaceta.required' => 'Debe indicar el número de gaceta que respalda este cambio.',
            'numero_gaceta.max' => 'El número de gaceta no debe superar los 100 caracteres.',
            'fecha_gaceta.required' => 'Debe indicar la fecha de la gaceta.',
            'fecha_gaceta.date_format' => 'La fecha de la gaceta no es válida.',
            'fecha_gaceta.after_or_equal' => 'La fecha de la gaceta no es válida.',
            'fecha_gaceta.before_or_equal' => 'La fecha de la gaceta no es válida.',
        ]);

        $entidad = $this->current();
        $entidad->fill([
            'director_general' => filled($data['director_general'] ?? null)
                ? trim((string) $data['director_general'])
                : null,
            'rrhh' => filled($data['rrhh'] ?? null)
                ? trim((string) $data['rrhh'])
                : null,
            'numero_gaceta' => trim((string) $data['numero_gaceta']),
            'fecha_gaceta' => $data['fecha_gaceta'],
        ]);
        $entidad->save();

        return response()->json([
            'msj' => 'Datos de la entidad guardados con éxito.',
            'entidad' => $entidad,
        ], 200);
    }

    private function current(): Entidad
    {
        $entidad = Entidad::query()->first();
        if (! $entidad) {
            $entidad = Entidad::create([
                'director_general' => null,
                'rrhh' => null,
            ]);
        }

        return $entidad;
    }
}
