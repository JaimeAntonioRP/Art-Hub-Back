<?php

namespace App\Support;

/**
 * Catálogo de permisos del panel único (/panel). Los permisos se definen aquí, en el
 * código, porque cada uno corresponde a pantallas y reglas concretas; lo que se edita
 * desde el panel (Roles) es qué permisos tiene cada rol.
 *
 * Se consultan como cualquier habilidad de Laravel: $user->can('obras.revisar').
 */
final class Permisos
{
    public const OBRAS_TODAS = 'obras.todas';
    public const OBRAS_REVISAR = 'obras.revisar';
    public const OBRAS_PROPIAS = 'obras.propias';
    public const CERTIFICADOS = 'certificados.gestionar';
    public const VENTAS = 'ventas.gestionar';
    public const ARTISTAS = 'artistas.gestionar';
    public const PERFIL_ARTISTA = 'perfil_artista';
    public const SOLICITUDES_TODAS = 'solicitudes.todas';
    public const SOLICITUDES_PROPIAS = 'solicitudes.propias';
    public const USUARIOS = 'usuarios.gestionar';
    public const ROLES = 'roles.gestionar';
    public const CONTENIDO = 'contenido.gestionar';
    public const PEDIDOS = 'pedidos.gestionar';
    public const PEDIDOS_PROPIOS = 'pedidos.propios';
    public const COMPRAS_CONFIG = 'compras.configurar';
    public const VENTAS_PROPIAS = 'ventas.propias';
    public const CITAS = 'citas.gestionar';
    public const CITAS_PROPIAS = 'citas.propias';

    /**
     * Grupo → permiso → [etiqueta, explicación]. El orden es el de la pantalla de Roles.
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    public const GRUPOS = [
        'Obras' => [
            self::OBRAS_TODAS   => ['Ver y editar todas las obras', 'Incluye elegir el artista, las obras de muestra y el modelo 3D.'],
            self::OBRAS_REVISAR => ['Revisar obras', 'Aprobar, observar, rechazar, publicar y despublicar; comprobar la integridad del expediente.'],
            self::OBRAS_PROPIAS => ['Registrar y gestionar sus propias obras', 'Solo para usuarios con perfil de artista. Incluye aprobar las imágenes de sus obras.'],
            self::CERTIFICADOS  => ['Emitir y anular certificados', ''],
            self::VENTAS        => ['Registrar ventas y ver propietarios', 'Incluye datos personales de compradores.'],
        ],
        'Artistas' => [
            self::ARTISTAS       => ['Gestionar artistas', 'Revisar y aprobar perfiles de artista.'],
            self::PERFIL_ARTISTA => ['Editar su propio perfil de artista', 'Solo para usuarios con perfil de artista. Incluye qué usos de imagen autoriza.'],
            self::VENTAS_PROPIAS => ['Ver sus ventas y confirmar disponibilidad', 'Precio, comisión y pago de sus obras. No ve los datos del comprador.'],
            self::CITAS_PROPIAS  => ['Pedir citas de digitalización', 'Solo ve las suyas.'],
            self::CITAS          => ['Gestionar todas las citas', 'Confirmar, mover y cerrar las citas de los artistas.'],
        ],
        'Compras' => [
            self::PEDIDOS         => ['Atender pedidos', 'Confirmar pagos y envíos. Recibe el aviso por correo de cada pedido nuevo.'],
            self::PEDIDOS_PROPIOS => ['Ver sus propios pedidos', 'Los que hizo con su cuenta o con su correo verificado.'],
            self::COMPRAS_CONFIG  => ['Configurar opciones de compra', 'Presentaciones, marcos, precios adicionales, países de envío e instrucciones de pago.'],
        ],
        'Solicitudes' => [
            self::SOLICITUDES_TODAS   => ['Atender todas las solicitudes', 'Recibe el aviso por correo de cada solicitud nueva.'],
            self::SOLICITUDES_PROPIAS => ['Ver sus propias solicitudes', 'Las que envió con su cuenta o con su correo verificado.'],
        ],
        'Administración' => [
            self::USUARIOS  => ['Gestionar usuarios', 'Crear cuentas, cambiar su rol y desactivarlas.'],
            self::ROLES     => ['Gestionar roles y permisos', ''],
            self::CONTENIDO => ['Editar páginas y ajustes del sitio', ''],
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(array_merge(...array_values(self::GRUPOS)));
    }

    public static function exists(string $permiso): bool
    {
        return in_array($permiso, self::all(), true);
    }

    public static function label(string $permiso): string
    {
        foreach (self::GRUPOS as $permisos) {
            if (isset($permisos[$permiso])) {
                return $permisos[$permiso][0];
            }
        }

        return $permiso;
    }
}
