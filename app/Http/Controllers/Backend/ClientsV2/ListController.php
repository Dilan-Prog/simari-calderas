<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;

/** Clientes v2 · Vista general (esqueleto de la fase 0; la fase 1 la llena). */
class ListController extends Controller
{
    public function index()
    {
        return response('Clientes v2', 200);
    }
}
