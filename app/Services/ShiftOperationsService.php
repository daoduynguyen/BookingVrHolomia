<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Order;
use App\Models\PosDevice;
use App\Models\PosShift;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Support\Collection;

class ShiftOperationsService
{
    private const REVENUE_STATUSES = ['paid', 'completed'];
    private const VOID_STATUSES = ['cancelled', 'refunded', 'expired'];

    // Cơ sở mà tài khoản được xem: admin tổng chọn tùy ý, còn lại khóa theo cơ sở của mình
    public function locationsFor(User $user): Collection
    {
        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return Location::orderBy('name')->get();
        }

        return Location::where('id', $user->location_id)->get();
    }

    public function snapshot(Location $location): array
    {
        $shift = PosShift::with('user')
            ->where('location_id', $location->id)
            ->where('status', 'open')
            ->latest('id')
            ->first();

        // Có ca mở: đơn POS của ca + đơn online tạo trong ca. Chưa mở ca: toàn bộ đơn tạo hôm nay.
        $orders = Order::where('location_id', $location->id)
            ->whereIn('status', self::REVENUE_STATUSES)
            ->where(function ($query) use ($shift) {
                if (!$shift) {
                    $query->where('created_at', '>=', today());
                    return;
                }
                $query->where('pos_shift_id', $shift->id)
                    ->orWhere(fn ($online) => $online->whereNull('pos_shift_id')->where('created_at', '>=', $shift->created_at));
            })
            ->get(['id', 'payment_method', 'total_amount', 'quantity']);

        $sum = fn (array $methods) => (float) $orders->whereIn('payment_method', $methods)->sum('total_amount');

        $revenue = [
            'banking' => $sum(['banking', 'transfer']),
            'counter' => $sum(['cash', 'cod', 'card']),
            'wallet' => $sum(['wallet']),
            'total' => (float) $orders->sum('total_amount'),
        ];

        $todayBookings = Order::where('location_id', $location->id)
            ->whereNotIn('status', self::VOID_STATUSES)
            ->whereDate('booking_date', today());

        $devices = PosDevice::where('location_id', $location->id)->orderBy('id')->get();

        return [
            'location' => $location,
            'shift' => $shift,
            'revenue' => $revenue,
            'paidOrders' => $orders->count(),
            'servedTickets' => (int) $orders->sum('quantity'),
            'todayCount' => (clone $todayBookings)->count(),
            'recentCount' => (clone $todayBookings)->where('created_at', '>=', now()->subHour())->count(),
            'devices' => $devices,
            'deviceCounts' => $devices->countBy('status'),
            'updatedAt' => now(),
        ];
    }

    // Sơ đồ theo cơ sở: chia ngày thành các khoảng trống và các khoảng có nội dung được đặt / đang chạy
    public function occupancy(Collection $locations): Collection
    {
        $ids = $locations->pluck('id');

        $slots = TimeSlot::with(['ticket', 'orders' => fn ($q) => $q->whereNotIn('status', self::VOID_STATUSES)])
            ->whereIn('location_id', $ids)
            ->whereDate('date', today())
            ->get()
            ->groupBy('location_id');

        $devices = PosDevice::whereIn('location_id', $ids)->orderBy('id')->get()->groupBy('location_id');

        return $locations->map(function ($location) use ($slots, $devices) {
            $segments = $this->segments($slots->get($location->id, collect()));

            return [
                'location' => $location,
                'capacity' => (int) ($location->total_devices ?: 20), // cùng mặc định với TimeSlot::isBookable
                'segments' => $segments,
                'current' => $segments->first(fn ($segment) => $segment['running'] && $segment['items']->isNotEmpty()),
                'devices' => $devices->get($location->id, collect()),
            ];
        });
    }

    private function segments(Collection $slots): Collection
    {
        if ($slots->isEmpty()) {
            return collect();
        }

        $now = now()->format('H:i');
        $open = substr($slots->min('start_time'), 0, 5);
        $close = substr($slots->max('end_time'), 0, 5);
        $booked = $slots->filter(fn ($slot) => $slot->orders->sum('quantity') > 0);

        // Mốc cắt là giờ bắt đầu / kết thúc của các suất có khách
        $points = $booked
            ->flatMap(fn ($slot) => [substr($slot->start_time, 0, 5), substr($slot->end_time, 0, 5)])
            ->merge([$open, $close])
            ->unique()
            ->sort()
            ->values();

        $segments = collect();

        for ($i = 0; $i < $points->count() - 1; $i++) {
            [$start, $end] = [$points[$i], $points[$i + 1]];
            $active = $booked->filter(fn ($slot) => substr($slot->start_time, 0, 5) < $end && substr($slot->end_time, 0, 5) > $start);

            // Bỏ khoảng nghỉ chuyển ca ngắn giữa hai suất, không phải giờ trống để nhận khách
            if ($active->isEmpty() && (strtotime($end) - strtotime($start)) < 15 * 60) {
                continue;
            }

            $items = $active->groupBy('ticket_id')->map(function ($group) {
                $orders = $group->flatMap->orders;

                return [
                    'name' => $group->first()->ticket->name ?? 'Trò chơi đã xóa',
                    'people' => (int) $orders->sum('quantity'),
                    'customers' => $orders->pluck('customer_name')->filter()->unique()->implode(', '),
                ];
            })->values();

            $segments->push([
                'start' => $start,
                'end' => $end,
                'items' => $items,
                'people' => $items->sum('people'),
                'past' => $end <= $now,
                'running' => $start <= $now && $now < $end,
            ]);
        }

        return $segments;
    }

    public function reportText(array $ops, string $sender, ?string $receiver, ?string $note): string
    {
        $money = fn ($value) => number_format($value, 0, ',', '.') . 'đ';
        $shift = $ops['shift'];

        $lines = [
            '📋 BIÊN BẢN BÀN GIAO CA',
            'Địa điểm: ' . $ops['location']->name,
            $shift
                ? 'Ca mở lúc ' . $shift->created_at->format('H:i d/m/Y') . ' - ' . ($shift->user->name ?? 'không rõ')
                : 'Chưa mở ca POS, số liệu tính trong ngày ' . now()->format('d/m/Y'),
            'Số đơn đã thu: ' . $ops['paidOrders'] . ' (' . $ops['servedTickets'] . ' vé)',
            'Chuyển khoản / VietQR: ' . $money($ops['revenue']['banking']),
            'Tiền mặt / thẻ tại quầy: ' . $money($ops['revenue']['counter']),
            'Ví Holomia: ' . $money($ops['revenue']['wallet']),
            'TỔNG DOANH THU CA: ' . $money($ops['revenue']['total']),
            'Thiết bị sẵn sàng: ' . ($ops['deviceCounts']['available'] ?? 0) . '/' . $ops['devices']->count()
                . ' (lỗi: ' . ($ops['deviceCounts']['error'] ?? 0) . ')',
            'Người gửi: ' . $sender,
            'Người nhận ca: ' . ($receiver ?: 'chưa chỉ định'),
        ];

        if ($note) {
            $lines[] = 'Ghi chú: ' . $note;
        }

        $lines[] = 'Gửi lúc ' . now()->format('H:i d/m/Y');

        return implode("\n", $lines);
    }
}
