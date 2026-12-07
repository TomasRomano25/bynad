<?php

use App\Http\Controllers\McpHttpController;
use Illuminate\Support\Facades\Route;

/*
 * Remote MCP endpoint. Stateless and token-guarded: it is what Claude's custom
 * connector talks to, which is how the app becomes usable from the phone.
 */
Route::post('/mcp', McpHttpController::class)
    ->middleware(['mcp.token', 'throttle:mcp'])
    ->name('mcp');

// The server never initiates messages, so there is no stream to open.
Route::get('/mcp', fn () => response()->json([
    'jsonrpc' => '2.0',
    'id' => null,
    'error' => ['code' => -32000, 'message' => 'Usa POST para hablar con este endpoint MCP.'],
], 405))->middleware('mcp.token');
