<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Ajustes de compra editables en el panel («Envíos y pagos»): a qué países se envía, los
 * avisos que ve el comprador y las instrucciones de pago del correo de confirmación.
 */
final class PurchaseSettings
{
    public const DEFAULTS = [
        'compras_activas' => true,
        'compras_paises' => ['PE', 'US', 'CA', 'MX', 'CL', 'AR', 'CO', 'BR', 'ES', 'FR', 'DE', 'IT', 'GB', 'JP', 'AU'],
        'compras_aviso_peru' => 'Coordinamos contigo la entrega. En Cusco puedes recogerla en nuestra galería.',
        'compras_aviso_internacional' => 'Enviamos tu obra sin marco, en tubo, para reducir el flete y evitar daños. Llega lista para enmarcar.',
        'compras_envio' => 'El envío se cotiza según el destino y te lo confirmamos antes del pago.',
        'compras_comision' => null, // % de ArtHub por venta; vacío mientras no se acuerde
        'compras_instrucciones_pago' => "Te escribiremos en menos de 24 horas para coordinar el pago por transferencia bancaria o Yape.\nCuando confirmemos el pago, la obra queda reservada a tu nombre y preparamos el envío.",
    ];

    private const LISTS = ['compras_paises'];

    private const BOOLEANS = ['compras_activas'];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        $stored = Setting::map();
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $raw = $stored[$key] ?? null;
            $values[$key] = match (true) {
                $raw === null => $default,
                in_array($key, self::LISTS, true) => json_decode((string) $raw, true) ?: $default,
                in_array($key, self::BOOLEANS, true) => (bool) $raw,
                default => $raw,
            };
        }

        return $values;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => match (true) {
                in_array($key, self::LISTS, true) => json_encode(array_values($value ?? [])),
                in_array($key, self::BOOLEANS, true) => $value ? '1' : '0',
                default => $value,
            }]);
        }
    }

    /** @return list<array{code: string, name: string}> Perú primero, luego por nombre. */
    public static function countries(): array
    {
        $codes = array_values(array_intersect(array_keys(Paises::TODOS), self::get('compras_paises')));

        return collect($codes)
            ->map(fn (string $c) => ['code' => $c, 'name' => Paises::name($c)])
            ->sortBy(fn (array $c) => ($c['code'] === Paises::PERU ? '0' : '1').$c['name'])
            ->values()->all();
    }
}
