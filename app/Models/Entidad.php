<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Class Entidad
 * 
 * @property int $id
 * @property string|null $director_general
 * @property string|null $rrhh
 * @property string|null $numero_gaceta
 * @property string|null $fecha_gaceta
 *
 * @package App\Models
 */
class Entidad extends Model
{
	protected $table = 'entidad';
	public $timestamps = false;

	protected $fillable = [
		'director_general',
		'rrhh',
		'numero_gaceta',
		'fecha_gaceta'
    ];

	public function fechaGacetaFormateada(): ?string
	{
		if (filled($this->fecha_gaceta)) {
			return \Carbon\Carbon::parse($this->fecha_gaceta)->format('d/m/Y');
		}

		return null;
	}

	public function sufijoFechaGaceta(): string
	{
		$fecha = $this->fechaGacetaFormateada();
		$numero = trim((string) ($this->numero_gaceta ?? ''));

		// Conserva la fecha original mientras se imprima la gaceta original.
		if ($fecha === null && ($numero === '' || $numero === '3839')) {
			$fecha = '11/08/2022';
		}

		return $fecha !== null ? ' DE FECHA '.$fecha : '';
	}
}
