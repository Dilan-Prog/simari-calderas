<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Base path para archivos subidos
    |--------------------------------------------------------------------------
    |
    | Fuera de public_html en producción (una carpeta hermana), para que el
    | auto-deploy de Hostinger no los borre en cada push — resetea todo lo
    | que no esté trackeado en git dentro del árbol deployado. Si no se
    | define, App\Support\UploadPath cae en public_path() para dev local.
    |
    | IMPORTANTE: se lee vía config() y no env() directo en el código de la
    | app (ver App\Support\UploadPath::base()) porque env() fuera de un
    | archivo de config deja de funcionar en cuanto el servidor corre
    | `php artisan config:cache` — devuelve null aunque el .env tenga el
    | valor correcto, sin ningún aviso.
    |
    */
    'base_path' => env('UPLOADS_BASE_PATH'),

    /*
    | Archivos privados (comprobantes de cobro, XML/PDF de CFDI): NUNCA bajo base_path, porque la ruta
    | /media/ sirve todo lo que hay ahí. Sin valor, App\Support\PrivateUploadPath usa una carpeta hermana
    | de base_path («…-private», sobrevive al deploy) o, en dev local, storage/app/private.
    */
    'private_path' => env('UPLOADS_PRIVATE_PATH'),

];
