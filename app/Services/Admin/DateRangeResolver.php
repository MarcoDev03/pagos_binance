<?php

namespace App\Services\Admin;

use Carbon\Carbon;
use Illuminate\Http\Request;

class DateRangeResolver
{
    /**
     * Resuelve filtros de fecha predefinidos o personalizados.
     *
     * @return array{range: string, from: Carbon, to: Carbon, from_input: string, to_input: string}
     */
    public function resolve(Request $request, string $defaultRange = '30d'): array
    {
        $range = (string) $request->input('range', $defaultRange);
        $now = now();

        switch ($range) {
            case 'today':
                $from = $now->copy()->startOfDay();
                $to = $now->copy()->endOfDay();
                break;

            case '7d':
                $from = $now->copy()->subDays(6)->startOfDay();
                $to = $now->copy()->endOfDay();
                break;

            case 'this_month':
                $from = $now->copy()->startOfMonth()->startOfDay();
                $to = $now->copy()->endOfDay();
                break;

            case 'last_month':
                $from = $now->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay();
                $to = $now->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay();
                break;

            case 'custom':
                $fromRaw = $request->input('date_from');
                $toRaw = $request->input('date_to');
                $from = $fromRaw ? Carbon::parse($fromRaw)->startOfDay() : $now->copy()->subDays(29)->startOfDay();
                $to = $toRaw ? Carbon::parse($toRaw)->endOfDay() : $now->copy()->endOfDay();
                if ($from->gt($to)) {
                    [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
                }
                break;

            case '30d':
            default:
                $range = '30d';
                $from = $now->copy()->subDays(29)->startOfDay();
                $to = $now->copy()->endOfDay();
                break;
        }

        return [
            'range' => $range,
            'from' => $from,
            'to' => $to,
            'from_input' => $from->toDateString(),
            'to_input' => $to->toDateString(),
        ];
    }
}
