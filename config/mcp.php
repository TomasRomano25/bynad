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

];
