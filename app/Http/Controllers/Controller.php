<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function idempotencyKey(\Illuminate\Http\Request $request): string
    {
        $key = (string) ($request->input('idempotency_key') ?: $request->header('Idempotency-Key') ?: '');

        return $key !== '' ? substr($key, 0, 90) : (string) \Illuminate\Support\Str::uuid();
    }
}
