<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

class DateRange
{
    // Đọc ?from=&to=. Chỉ nhập một đầu nghĩa là xem đúng ngày đó; không nhập là toàn bộ thời gian (null).
    public static function fromRequest(Request $request): ?array
    {
        $parse = function (string $key) use ($request) {
            $value = $request->query($key);

            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value)
                ? Carbon::parse($value)
                : null;
        };

        $from = $parse('from');
        $to = $parse('to');

        if (!$from && !$to) {
            return null;
        }

        [$from, $to] = [$from ?? $to->copy(), $to ?? $from->copy()];

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }
}
