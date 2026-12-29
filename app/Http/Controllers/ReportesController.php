<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\CargosAdministrativo;
use App\Models\Oficiale;
use App\Models\OficialesUrra;
use App\Models\OficialesVacacione;
use App\Models\Entidad;
use App\Models\OficialesRadiograma;
use App\Models\OficialesNombramiento;
use App\Support\UrraEstatusSync;
use App\Support\VacacionesPeriodos;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class ReportesController extends Controller
{
    protected function entidad(): Entidad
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

    // Esta función sirve para obtener el reporte individual de la boleta de vacaciones de un oficial
    public function vacation($id)
    {
        $vacacion = OficialesVacacione::with([
            'oficiale.oficiales_cargos' => function ($q) {
                $q->where('is_actual', 1)->with('cargo');
            },
            'oficiale.cargos_administrativo',
            'oficiale.estacion_servicio',
        ])->findOrFail($id);

        $funcionario = $vacacion->oficiale;
        $periodo = VacacionesPeriodos::anioDe($vacacion)
            ?? (int) Carbon::parse($vacacion->fecha_emision)->format('Y');

        $diasCorrespondientes = VacacionesPeriodos::diasCorrespondientes($funcionario, $periodo);
        $diasHabiles = 0;
        $fechaInicio = Carbon::parse($vacacion->fecha_emision);
        $fechaFinRaw = $vacacion->fecha_hasta ?? $vacacion->fecha_reintegro;
        $fechaFin = $fechaFinRaw ? Carbon::parse($fechaFinRaw) : Carbon::now();
        while ($fechaInicio->lte($fechaFin)) {
            if ($fechaInicio->isWeekday()) {
                $diasHabiles++;
            }
            $fechaInicio->addDay();
        }

        $diasTxt = $diasCorrespondientes !== null
            ? $diasCorrespondientes.' DÍAS CORRESPONDIENTES'
            : $diasHabiles.' DÍAS HÁBILES';

        $periodos = $this->periodosVacacionesPlanilla($funcionario);

        $jerarquia = optional(optional($funcionario?->oficiales_cargos->first())->cargo)->nombre_cargo;
        $cargoAdmin = optional($funcionario?->cargos_administrativo)->nombre_cargo;
        $rangoFirma = trim(implode(' ', array_filter([
            $jerarquia ?: $cargoAdmin,
            $jerarquia || $cargoAdmin ? '(CPET)' : null,
            $funcionario?->nombre_completo,
        ])));

        $estacion = optional($funcionario?->estacion_servicio)->estacion ?: '—';

        return view('admin.reports.vacation', [
            'oficial' => $vacacion,
            'funcionario' => $funcionario,
            'title' => 'BOLETA DE VACACIONES',
            'tipo' => 'VACACIONES DEL PERIODO '.$periodo.' CON '.$diasTxt,
            'periodo' => $periodo,
            'estacion' => $estacion,
            'entidad' => $this->entidad(),
            'aniosDisfrutados' => $periodos['disfrutados'],
            'aniosNoDisfrutados' => $periodos['no_disfrutados'],
            'fechaIngresoFmt' => $periodos['fecha_ingreso_fmt'],
            'fechaPlanilla' => Carbon::now()->format('d/m/Y'),
            'rangoFirma' => $rangoFirma !== '' ? $rangoFirma : ($funcionario?->nombre_completo ?? '—'),
        ]);
    }

    /**
     * Años de vacaciones disfrutadas / no disfrutadas desde el ingreso hasta el año actual.
     *
     * @return array{disfrutados: list<int>, no_disfrutados: list<int>, fecha_ingreso_fmt: string}
     */
    private function periodosVacacionesPlanilla(?Oficiale $funcionario): array
    {
        if (! $funcionario || ! $funcionario->fecha_ingreso) {
            return [
                'disfrutados' => [],
                'no_disfrutados' => [],
                'fecha_ingreso_fmt' => '—',
            ];
        }

        VacacionesPeriodos::dedupeOficial((int) $funcionario->id);
        $resumen = VacacionesPeriodos::resumen($funcionario);

        return [
            'disfrutados' => $resumen['anios_disfrutados'],
            'no_disfrutados' => $resumen['anios_no_disfrutados'],
            'fecha_ingreso_fmt' => Carbon::parse($funcionario->fecha_ingreso)->format('d/m/Y'),
        ];
    }

    public function nombramiento($id)
    {
        $nombramiento = OficialesNombramiento::with([
            'estacione',
            'tipo_nombramiento',
            'oficiale.oficiales_cargos' => function ($q) {
                $q->where('is_actual', 1)->with('cargo');
            },
            'oficiale.cargos_administrativo',
        ])->findOrFail($id);

        $funcionario = $nombramiento->oficiale;
        $entidad = $this->entidad();
        $director = trim((string) ($entidad->director_general ?? '')) ?: '________________________';

        $jerarquia = optional(optional($funcionario?->oficiales_cargos->first())->cargo)->nombre_cargo;
        $cargoAdmin = optional($funcionario?->cargos_administrativo)->nombre_cargo;
        $rango = $jerarquia ?: $cargoAdmin;
        $destinatario = trim(implode(' ', array_filter([
            $rango ? mb_strtoupper($rango).' (CPET)' : null,
            $funcionario?->nombre_completo ? mb_strtoupper($funcionario->nombre_completo) : null,
        ])));

        $fecha = $nombramiento->fecha_inicio
            ? Carbon::parse($nombramiento->fecha_inicio)->locale('es')->isoFormat('D [de] MMMM [de] YYYY')
            : Carbon::now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY');

        $designacion = optional($nombramiento->tipo_nombramiento)->nombre_cargo
            ?: optional($nombramiento->tipo_nombramiento)->nombre
            ?: optional($nombramiento->estacione)->estacion
            ?: '________________';

        return view('admin.reports.nombramiento', [
            'nombramiento' => $nombramiento,
            'funcionario' => $funcionario,
            'entidad' => $entidad,
            'textoGaceta' => $entidad->textoGacetaReporte(),
            'director' => $director,
            'destinatario' => $destinatario !== '' ? $destinatario : '________________________',
            'cedula' => $funcionario?->documento_identidad ?? '—',
            'designacion' => mb_strtoupper($designacion),
            'fecha' => $fecha,
            'iniciales' => $this->inicialesDocumento($director),
        ]);
    }

    private function inicialesDocumento(string $nombre): string
    {
        $partes = preg_split('/\s+/', trim($nombre)) ?: [];
        $letras = [];
        foreach ($partes as $parte) {
            $parte = preg_replace('/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ.]/u', '', $parte);
            if ($parte === '' || $parte === '.') {
                continue;
            }
            // Omite abreviaturas muy cortas tipo (RA).
            if (mb_strlen($parte) <= 2 && str_contains($parte, '.')) {
                continue;
            }
            $letras[] = mb_strtoupper(mb_substr($parte, 0, 1));
        }

        $sigla = implode('', $letras);

        return $sigla !== '' ? $sigla.'/' : '';
    }

    public function radiogram($id)
    {
        $radiograma = OficialesRadiograma::with([
            'estacione',
            'oficiale.oficiales_cargos' => function ($q) {
                $q->where('is_actual', 1)->with('cargo');
            },
            'oficiale.cargos_administrativo',
        ])->findOrFail($id);

        $funcionario = $radiograma->oficiale;
        $entidad = $this->entidad();
        $rrhh = trim((string) ($entidad->rrhh ?? '')) ?: '________________________';

        $jerarquia = optional(optional($funcionario?->oficiales_cargos->first())->cargo)->nombre_cargo;
        $cargoAdmin = optional($funcionario?->cargos_administrativo)->nombre_cargo;
        $rango = $jerarquia ?: $cargoAdmin;

        $destinatario = trim(implode(' ', array_filter([
            $rango ? mb_strtoupper($rango).' (CPET)' : null,
            $funcionario?->nombre_completo ? mb_strtoupper($funcionario->nombre_completo) : null,
        ])));

        $fecha = $radiograma->fecha_inicio
            ? Carbon::parse($radiograma->fecha_inicio)->locale('es')->isoFormat('D [de] MMMM [de] YYYY')
            : Carbon::now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY');

        $nro = 'C-G-P '.str_pad((string) $radiograma->id, 3, '0', STR_PAD_LEFT);
        $estacion = optional($radiograma->estacione)->estacion ?: '________________';
        $especifico = trim((string) ($radiograma->descripcion ?? ''));

        return view('admin.reports.radiogram', [
            'radiograma' => $radiograma,
            'funcionario' => $funcionario,
            'entidad' => $entidad,
            'rrhh' => $rrhh,
            'destinatario' => $destinatario !== '' ? $destinatario : '________________________',
            'cedula' => $funcionario?->documento_identidad ?? '—',
            'fecha' => $fecha,
            'nro' => $nro,
            'estacion' => mb_strtoupper($estacion),
            'especifico' => $especifico !== '' ? mb_strtoupper($especifico) : null,
            'iniciales' => $this->inicialesDocumento($rrhh),
        ]);
    }

    public function card(Request $request)
    {
        $oficial = Oficiale::with('cargos_administrativo')->where('documento_identidad', $request->documento_identidad)->orderBy('documento_identidad')->first();
        return view('admin.reports.card', ['officer' => $oficial]);
    }  

    public function officers()
    {
        $oficial = Oficiale::with('cargos_administrativo')->orderBy('documento_identidad')->get();
        return view('admin.reports.officers', ['oficiales' => $oficial]);
    }  

    public function officers_born_date(Request $request)
    {   
        $oficial = Oficiale::with('cargos_administrativo')->whereBetween('fecha_nacimiento', [$request->fechaInicio, $request->fechaFin])->orderBy('documento_identidad')->get();

        if($request->fechaInicio == $request->fechaFin){
            $oficial = Oficiale::with('cargos_administrativo')->where('fecha_nacimiento', $request->fechaInicio)->orderBy('documento_identidad')->get();
        }

        return view('admin.reports.officers', ['oficiales' => $oficial]);
    }

    public function ingress_date(Request $request)
    {   
        $oficial = Oficiale::with('cargos_administrativo')->whereBetween('fecha_ingreso', [$request->fechaInicio, $request->fechaFin])->orderBy('documento_identidad')->get();

        if($request->fechaInicio == $request->fechaFin){
            $oficial = Oficiale::with('cargos_administrativo')->where('fecha_ingreso', $request->fechaInicio)->orderBy('documento_identidad')->get();
        }

        return view('admin.reports.officers', ['oficiales' => $oficial]);
    }

    public function officers_cargo(Request $request)
    {
        // Inicializar la consulta
        $query = Oficiale::query()->with('oficiales_cargos.cargo', 'cargos_administrativo');

        // Filtrar por ID de cargo (si está presente)
        if ($request->has('id_cargo') && !empty($request->id_cargo) && $request->id_cargo != "") {
            $query->whereHas('oficiales_cargos', function ($q) use ($request) {
                $q->where('id_cargo', $request->id_cargo);
            });
        }

        // Filtrar por Fecha Inicio (si está presente)
        if ($request->has('fechaInicio') && !empty($request->fechaInicio)) {
            $query->whereHas('oficiales_cargos', function ($q) use ($request) {
                $q->where('fecha_inicio', '>=', $request->fechaInicio);
            });
        }

        // Filtrar por Fecha Fin (si está presente)
        if ($request->has('fechaFin') && !empty($request->fechaFin)) {
            $query->whereHas('oficiales_cargos', function ($q) use ($request) {
                $q->where('fecha_fin', '<=', $request->fechaFin)
                  ->orWhere(function ($q2) use ($request) {
                      $q2->where('fecha_fin', null)
                          ->where('is_actual', 1)
                          ->where('fecha_inicio', '<=', $request->fechaFin);
                  });
            });
        }

        // Obtener los resultados
        $oficiales = $query->get();

        // Pasar los datos a la vista
        return view('admin.reports.officers', compact('oficiales'));
    }

    public function family_members(Request $request)
    {
        $query = Oficiale::query()
            ->with([
                'oficiales_familiares' => fn ($q) => $this->applyFamiliaresReportFilters($q, $request),
                'oficiales_familiares.discapacidade',
            ])
            ->withCount([
                'oficiales_familiares as hijos_count' => fn ($q) => $q->where('parentesco', 'Hijo(a)'),
            ])
            ->whereHas('oficiales_familiares', fn ($q) => $this->applyFamiliaresReportFilters($q, $request))
            ->orderBy('nombre_completo');

        $oficiales = $query->get();

        $totalesPorParentesco = [];
        foreach ($oficiales as $oficial) {
            foreach ($oficial->oficiales_familiares as $familiar) {
                $key = trim((string) ($familiar->parentesco ?: 'Sin parentesco'));
                $totalesPorParentesco[$key] = ($totalesPorParentesco[$key] ?? 0) + 1;
            }
        }
        ksort($totalesPorParentesco, SORT_NATURAL | SORT_FLAG_CASE);

        $etiquetas = [
            'Hijo(a)' => 'Total hijos',
            'Padre' => 'Total padres',
            'Madre' => 'Total madres',
            'Esposo(a)' => 'Total esposos(as)',
        ];

        $totalesEtiquetados = [];
        foreach ($totalesPorParentesco as $parentesco => $total) {
            $totalesEtiquetados[] = [
                'label' => $etiquetas[$parentesco] ?? ('Total '.$parentesco),
                'total' => $total,
                'parentesco' => $parentesco,
            ];
        }

        return view('admin.reports.familly', [
            'oficiales' => $oficiales,
            'filtros' => $this->describeFamiliaresFilters($request),
            'totalesPorParentesco' => $totalesEtiquetados,
            'totalFamiliares' => array_sum($totalesPorParentesco),
            'entidad' => $this->entidad(),
        ]);
    }

    private function applyFamiliaresReportFilters($query, Request $request): void
    {
        if ($request->filled('parentesco')) {
            $query->where('parentesco', $request->parentesco);
        }

        if ($request->filled('fecha_nacimiento_inicio') || $request->filled('fecha_nacimiento_fin')) {
            $startDate = $request->filled('fecha_nacimiento_inicio')
                ? $request->fecha_nacimiento_inicio
                : '1900-01-01';

            $endDate = $request->filled('fecha_nacimiento_fin')
                ? $request->fecha_nacimiento_fin
                : now()->format('Y-m-d');

            if (strtotime($startDate) > strtotime($endDate)) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            $query->whereNotNull('fecha_nacimiento')
                ->whereDate('fecha_nacimiento', '>=', $startDate)
                ->whereDate('fecha_nacimiento', '<=', $endDate);
        }

        if ($request->filled('edad_min') || $request->filled('edad_max')) {
            $edadMin = $request->filled('edad_min') ? max(0, (int) $request->edad_min) : null;
            $edadMax = $request->filled('edad_max') ? max(0, (int) $request->edad_max) : null;

            if ($edadMin !== null && $edadMax !== null && $edadMin > $edadMax) {
                [$edadMin, $edadMax] = [$edadMax, $edadMin];
            }

            $query->where(function ($q) use ($edadMin, $edadMax) {
                $q->where(function ($sub) use ($edadMin, $edadMax) {
                    $sub->whereNotNull('fecha_nacimiento');

                    if ($edadMin !== null) {
                        $sub->whereRaw('TIMESTAMPDIFF(YEAR, fecha_nacimiento, CURDATE()) >= ?', [$edadMin]);
                    }
                    if ($edadMax !== null) {
                        $sub->whereRaw('TIMESTAMPDIFF(YEAR, fecha_nacimiento, CURDATE()) <= ?', [$edadMax]);
                    }
                })->orWhere(function ($sub) use ($edadMin, $edadMax) {
                    $sub->whereNull('fecha_nacimiento')->whereNotNull('edad');

                    if ($edadMin !== null) {
                        $sub->where('edad', '>=', $edadMin);
                    }
                    if ($edadMax !== null) {
                        $sub->where('edad', '<=', $edadMax);
                    }
                });
            });
        }
    }

    private function describeFamiliaresFilters(Request $request): array
    {
        $labels = [];

        if ($request->filled('parentesco')) {
            $labels[] = 'Parentesco: '.$request->parentesco;
        }
        if ($request->filled('fecha_nacimiento_inicio')) {
            $labels[] = 'Nacimiento desde: '.Carbon::parse($request->fecha_nacimiento_inicio)->format('d/m/Y');
        }
        if ($request->filled('fecha_nacimiento_fin')) {
            $labels[] = 'Nacimiento hasta: '.Carbon::parse($request->fecha_nacimiento_fin)->format('d/m/Y');
        }
        if ($request->filled('edad_min') && $request->filled('edad_max') && (int) $request->edad_min === (int) $request->edad_max) {
            $labels[] = 'Edad: '.(int) $request->edad_min.' años';
        } else {
            if ($request->filled('edad_min')) {
                $labels[] = 'Edad desde: '.(int) $request->edad_min.' años';
            }
            if ($request->filled('edad_max')) {
                $labels[] = 'Edad hasta: '.(int) $request->edad_max.' años';
            }
        }

        return $labels;
    }

    public function sizes(Request $request)
    {
        $query = Oficiale::query()->with('cargos_administrativo');

        // Campos simples
        $campos = [
            'tipo_sangre',
            'estado_civil',
            'talla_camisa',
            'talla_pantalon',
            'talla_zapatos',
            'talla_saco',
            'talla_kepin_toka',
            'talla_tacon',
            'talla_falda',
            'talla_gorra',
        ];

        foreach ($campos as $campo) {
            if ($request->filled($campo)) {
                $query->where($campo, $request->$campo);
            }
        }

        $oficiales = $query->get();

        return view('admin.reports.officers', compact('oficiales'));
    }

    /**
     * Reporte con filtros avanzados (sexo, sangre, hijos, vivienda, conducción, etc.).
     */
    public function officersFiltered(Request $request)
    {
        $query = $this->buildOfficersFilterQuery($request);

        $query->withCount(['oficiales_familiares as hijos_count' => fn ($q) => $q->where('parentesco', 'Hijo(a)')]);

        if ($request->filled('cantidad_hijos')) {
            $cant = $request->cantidad_hijos;
            if ($cant === '4+') {
                $query->having('hijos_count', '>=', 4);
            } else {
                $query->having('hijos_count', '=', (int) $cant);
            }
        }

        $oficiales = $query
            ->with([
                'cargos_administrativo',
                'oficiales_cargos' => fn ($q) => $q->where('is_actual', 1)->with('cargo'),
                'oficiales_academicos' => fn ($q) => $q->orderByDesc('fecha_fin')->orderByDesc('id'),
            ])
            ->withCount(['oficiales_familiares as hijos_count' => fn ($q) => $q->where('parentesco', 'Hijo(a)')])
            ->orderBy('nombre_completo')
            ->get();

        return view('admin.reports.officers-filtered', [
            'oficiales' => $oficiales,
            'filtros' => $this->describeAppliedFilters($request),
        ]);
    }

    private function buildOfficersFilterQuery(Request $request)
    {
        $query = Oficiale::query();

        if ($request->filled('sexo')) {
            $query->where('sexo', $request->sexo);
        }

        if ($request->filled('tipo_sangre')) {
            $query->where('tipo_sangre', $request->tipo_sangre);
        }

        if ($request->filled('estado_civil')) {
            $query->where('estado_civil', $request->estado_civil);
        }

        if ($request->filled('estatus')) {
            $query->where('estatus', $request->estatus);
        }

        if ($request->filled('tipo_funcionario')) {
            $query->where('tipo_funcionario', $request->tipo_funcionario);
        }

        if ($request->filled('cargo_administrativo_id')) {
            $query->where('cargo_administrativo_id', $request->cargo_administrativo_id);
        }

        if ($request->filled('tipo_vivienda')) {
            $query->where('tipo_vivienda', $request->tipo_vivienda);
        }

        if ($request->filled('posee_vivienda')) {
            if ($request->posee_vivienda === 'si') {
                $query->whereNotNull('tipo_vivienda')->where('tipo_vivienda', '!=', 'No posee');
            } elseif ($request->posee_vivienda === 'no') {
                $query->where(function ($q) {
                    $q->whereNull('tipo_vivienda')->orWhere('tipo_vivienda', 'No posee');
                });
            }
        }

        if ($request->filled('sabe_conducir')) {
            $query->where('sabe_conducir', $request->sabe_conducir === '1');
        }

        if ($request->filled('tipo_conduccion')) {
            $tipo = $request->tipo_conduccion;
            $query->where('sabe_conducir', true)
                ->where(function ($q) use ($tipo) {
                    $q->whereJsonContains('tipos_conduccion', $tipo)
                        ->orWhere('tipos_conduccion', 'like', '%"'.$tipo.'"%');
                });
        }

        if ($request->filled('id_cargo')) {
            $query->whereHas('oficiales_cargos', function ($q) use ($request) {
                $q->where('id_cargo', $request->id_cargo);
                if ($request->boolean('jerarquia_actual')) {
                    $q->where('is_actual', 1);
                }
            });
        }

        if ($request->filled('tipo_formacion')) {
            $query->whereHas('oficiales_academicos', fn ($q) => $q->where('tipo_formacion', $request->tipo_formacion));
        }

        return $query;
    }

    private function describeAppliedFilters(Request $request): array
    {
        $labels = [];

        if ($request->filled('sexo')) {
            $labels[] = 'Sexo: '.$request->sexo;
        }
        if ($request->filled('tipo_sangre')) {
            $labels[] = 'Tipo de sangre: '.$request->tipo_sangre;
        }
        if ($request->filled('estado_civil')) {
            $labels[] = 'Estado civil: '.$request->estado_civil;
        }
        if ($request->filled('cantidad_hijos')) {
            $labels[] = 'Cantidad de hijos: '.$request->cantidad_hijos;
        }
        if ($request->filled('tipo_funcionario')) {
            $labels[] = 'Tipo de funcionario: '.$request->tipo_funcionario;
        }
        if ($request->filled('cargo_administrativo_id')) {
            $cargo = CargosAdministrativo::find($request->cargo_administrativo_id);
            $labels[] = 'Cargo: '.($cargo->nombre_cargo ?? $request->cargo_administrativo_id);
        }
        if ($request->filled('estatus')) {
            $labels[] = 'Estatus: '.$request->estatus;
        }
        if ($request->filled('id_cargo')) {
            $jer = Cargo::find($request->id_cargo);
            $labels[] = 'Jerarquía: '.($jer->nombre_cargo ?? $request->id_cargo)
                .($request->boolean('jerarquia_actual') ? ' (actual)' : '');
        }
        if ($request->filled('tipo_formacion')) {
            $labels[] = 'Formación académica: '.$request->tipo_formacion;
        }
        if ($request->filled('posee_vivienda')) {
            $labels[] = 'Posee vivienda: '.($request->posee_vivienda === 'si' ? 'Sí' : 'No');
        }
        if ($request->filled('tipo_vivienda')) {
            $labels[] = 'Tipo de vivienda: '.$request->tipo_vivienda;
        }
        if ($request->filled('sabe_conducir')) {
            $labels[] = 'Sabe conducir: '.($request->sabe_conducir === '1' ? 'Sí' : 'No');
        }
        if ($request->filled('tipo_conduccion')) {
            $labels[] = 'Tipo de vehículo: '.$request->tipo_conduccion;
        }

        return $labels;
    }

    /**
     * Ficha individual de un registro URRA.
     */
    public function urraFicha($id)
    {
        UrraEstatusSync::sincronizarVencidos();

        $urra = OficialesUrra::with([
            'oficiale.cargos_administrativo',
            'oficiale.oficiales_cargos' => function ($q) {
                $q->where('is_actual', 1)->with('cargo');
            },
            'oficiale.armamentos',
        ])->findOrFail($id);
        $logos = $this->urraLogos();

        return view('admin.reports.urra-ficha', [
            'urra' => $urra,
            'officer' => $urra->oficiale,
            'logos' => $logos,
        ]);
    }

    /**
     * Funcionarios que alguna vez han tenido URRA.
     */
    public function urraHistorial()
    {
        UrraEstatusSync::sincronizarVencidos();

        $registros = OficialesUrra::with(['oficiale.cargos_administrativo'])
            ->orderByDesc('fecha_inicio')
            ->get();

        return view('admin.reports.urra-list', [
            'title' => 'Funcionarios que han asistido a URRA',
            'subtitle' => 'Historial completo de asignaciones URRA',
            'modo' => 'historial',
            'registros' => $registros,
        ]);
    }

    /**
     * Funcionarios actualmente en URRA.
     */
    public function urraActuales()
    {
        UrraEstatusSync::sincronizarVencidos();

        $registros = OficialesUrra::with(['oficiale.cargos_administrativo'])
            ->where('en_servicio', true)
            ->orderByDesc('fecha_inicio')
            ->get();

        return view('admin.reports.urra-list', [
            'title' => 'Funcionarios actualmente en URRA',
            'subtitle' => 'Asignaciones con servicio activo',
            'modo' => 'actuales',
            'registros' => $registros,
        ]);
    }

    /**
     * Logos del cintillo en public/img/urra ordenados numéricamente (1, 2, 3…).
     */
    private function urraLogos(): array
    {
        $dir = public_path('img/urra');
        if (! File::isDirectory($dir)) {
            return [];
        }

        $files = collect(File::files($dir))
            ->filter(function ($file) {
                $ext = strtolower($file->getExtension());

                return in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'], true);
            })
            ->sortBy(function ($file) {
                preg_match('/^(\d+)/', $file->getFilename(), $m);

                return isset($m[1]) ? (int) $m[1] : PHP_INT_MAX;
            })
            ->values();

        return $files->map(fn ($file) => asset('img/urra/'.$file->getFilename()))->all();
    }
}
