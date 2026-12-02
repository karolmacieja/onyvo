<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

abstract class Controller
{
    protected function idempotencyKey(Request $request): string
    {
        $key = (string) ($request->input('idempotency_key') ?: $request->header('Idempotency-Key') ?: '');

        return $key !== '' ? substr($key, 0, 90) : (string) Str::uuid();
    }
}
