<?php
/**
 * Copiá este archivo como config/config.php y completá los datos.
 * config/config.php NO se sube a git (contiene credenciales).
 */
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'rentapart',
        'user'    => 'rentapart',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        // Si el sitio vive en una subcarpeta (ej. XAMPP: http://localhost/rentapart) poné '/rentapart'. En la raíz, dejá ''.
        'base_url'      => '',
        'timezone'      => 'America/Argentina/Buenos_Aires',
        'max_upload_mb' => 5,
        'debug'         => false,
        // Poné true cuando el sitio use HTTPS (cookies de sesión solo por HTTPS).
        'https'         => false,
        // Dirección pública del sitio, para los enlaces de los correos (ej. 'https://rentapart.com.ar'). Opcional.
        'url'           => '',
    ],
    // Avisos de reservas por correo (al huésped y al agente). Usan mail() de PHP.
    // Activalos cuando el hosting tenga correo configurado y 'from' sea una casilla del mismo dominio.
    'mail' => [
        'enabled'    => false,
        'from'       => '',          // ej. 'reservas@rentapart.com.ar'
        'from_name'  => 'rentapart',
        'admin_copy' => '',          // opcional: recibe una copia de cada solicitud nueva
    ],
];
