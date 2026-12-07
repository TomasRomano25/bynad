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
    | El endpoint POST /mcp no se configura aca: cada persona tiene su propio
    | token guardado (hasheado) en la tabla mcp_tokens, y el token es el que
    | define como quien actua. Sin tokens emitidos el endpoint esta apagado.
    |
    |   php artisan mcp:token list
    |   php artisan mcp:token issue karen@ejemplo.com --label="celular"
    |   php artisan mcp:token revoke 2
    |
    */

];
