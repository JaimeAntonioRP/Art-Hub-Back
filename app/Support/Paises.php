<?php

namespace App\Support;

/** Países a los que se puede ofrecer envío (los que se activan se eligen en el panel). */
final class Paises
{
    public const PERU = 'PE';

    public const TODOS = [
        'PE' => 'Perú', 'AR' => 'Argentina', 'BO' => 'Bolivia', 'BR' => 'Brasil', 'CL' => 'Chile',
        'CO' => 'Colombia', 'EC' => 'Ecuador', 'MX' => 'México', 'PA' => 'Panamá', 'PY' => 'Paraguay',
        'UY' => 'Uruguay', 'VE' => 'Venezuela', 'CR' => 'Costa Rica', 'DO' => 'República Dominicana',
        'US' => 'Estados Unidos', 'CA' => 'Canadá', 'ES' => 'España', 'FR' => 'Francia',
        'DE' => 'Alemania', 'IT' => 'Italia', 'GB' => 'Reino Unido', 'NL' => 'Países Bajos',
        'BE' => 'Bélgica', 'CH' => 'Suiza', 'PT' => 'Portugal', 'SE' => 'Suecia', 'AT' => 'Austria',
        'JP' => 'Japón', 'KR' => 'Corea del Sur', 'CN' => 'China', 'AU' => 'Australia', 'NZ' => 'Nueva Zelanda',
    ];

    public static function name(string $code): string
    {
        return self::TODOS[$code] ?? $code;
    }
}
