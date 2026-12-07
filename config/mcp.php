<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Usuario del servidor MCP
    |--------------------------------------------------------------------------
    |
    | El servidor MCP corre sobre stdio, sin sesion web, asi que necesita saber
    | como quien actua. Se resuelve por email; si no se encuentra (o no se
    | configura), se usa el primer usuario aprobado de la base.
    |
    */

    'user_email' => env('MCP_USER_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Endpoint MCP remoto
    |--------------------------------------------------------------------------
    |
    | Token que habilita POST /mcp, el endpoint que usa el connector de Claude
    | (y por lo tanto la app del celular). Sin token el endpoint queda apagado.
    | Para rotarlo: php artisan mcp:token --rotate
    |
    */

    'http_token' => env('MCP_HTTP_TOKEN', ''),

];
