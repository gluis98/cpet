<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Entidad
 *
 * @property int $id
 * @property string|null $director_general
 * @property string|null $rrhh
 * @property string|null $numero_gaceta
 * @property string|null $fecha_gaceta
 * @property string|null $texto_gaceta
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
		'fecha_gaceta',
		'texto_gaceta',
	];

	public function fechaGacetaFormateada(): ?string
	{
		if (filled($this->fecha_gaceta)) {
			return Carbon::parse($this->fecha_gaceta)->format('d/m/Y');
		}

		return null;
	}

	public function textoGacetaReporte(): string
	{
		$texto = trim((string) ($this->texto_gaceta ?? ''));
		if ($texto !== '') {
			return $texto;
		}

		$numero = trim((string) ($this->numero_gaceta ?? ''));
		if ($numero !== '' && preg_match('/\p{L}/u', $numero)) {
			return $numero;
		}

		$numero = $numero !== '' ? $numero : '3839';
		$fecha = $this->fechaGacetaFormateada();
		if ($fecha === null && $numero === '3839') {
			$fecha = '11/08/2022';
		}

		$texto = 'SEGÚN CONSTA EN DECRETO N° 3755 DE FECHA 11/08/2022 Y PUBLICADA EN GACETA OFICIAL DEL ESTADO TRUJILLO N° '.$numero;
		if ($fecha !== null) {
			$texto .= ' DE FECHA '.$fecha;
		}

		return $texto;
	}
}
