<?php

namespace App\Http\Middleware;

use App\Support\ReceiptPrintSettings;
use Closure;
use Illuminate\Http\Request;

final class ProtectReceiptPrintSettings
{
    public function handle(Request $request, Closure $next)
    {
        $keys = array_keys($request->all());
        if (is_string($request->input('key'))) {
            $keys[] = $request->input('key');
        }
        foreach ($keys as $key) {
            $key = str_replace('setting_', '', mb_strtolower(trim((string) $key)));
            abort_if(str_starts_with($key, ReceiptPrintSettings::PREFIX), 422, 'Utilisez les réglages dédiés du reçu A4.');
        }
        return $next($request);
    }
}
