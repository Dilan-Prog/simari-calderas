<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;

/** Clientes v2 · Ficha (esqueleto de la fase 0; la fase 2 la llena). */
class FichaController extends Controller
{
    public function show(Customer $customer)
    {
        return response($customer->company, 200);
    }
}
