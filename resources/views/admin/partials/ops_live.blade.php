@php
    $money = fn ($value) => number_format($value, 0, ',', '.') . 'đ';
@endphp

<div class="ops-card ops-handover mb-3">
    <div class="ops-handover-icon"><i class="bi bi-clipboard-check"></i></div>
    <div class="flex-grow-1">
        <div class="ops-title">Báo cáo &amp; Bàn giao ca</div>
        <div class="ops-sub">
            {{ $ops['location']->name }} •
            {{ $ops['shift'] ? 'Ca của ' . ($ops['shift']->user->name ?? 'không rõ') . ' từ ' . $ops['shift']->created_at->format('H:i d/m') : 'Chưa có ca POS đang mở' }}
        </div>
    </div>
    <button type="button" class="ops-btn ops-btn-amber ops-handover-btn" data-bs-toggle="modal" data-bs-target="#handoverModal">
        <i class="bi bi-clipboard-check me-1"></i> Chốt ca &amp; Báo cáo Telegram
    </button>
</div>

<div class="ops-card ops-map">
    @php
        $allSegments = $opsMap->flatMap(fn ($site) => $site['segments']);
    @endphp
    <div class="ops-map-head">
        <h6><i class="bi bi-bar-chart-steps ops-cyan me-2"></i>SƠ ĐỒ PHÂN BỔ KHÔNG GIAN &amp; THIẾT BỊ THỜI GIAN THỰC</h6>
        <span class="ops-range">
            @if($allSegments->isNotEmpty())Khung giờ: {{ $allSegments->min('start') }} - {{ $allSegments->max('end') }} • @endif
            Cập nhật {{ $ops['updatedAt']->format('H:i:s') }}
        </span>
    </div>

    @foreach($opsMap as $site)
        @php
            $broken = $site['devices']->where('status', 'error')->count();
        @endphp
        <div class="ops-row">
            <div class="ops-row-name {{ $loop->odd ? 'ops-cyan' : 'ops-amber' }}">
                <strong title="{{ $site['location']->name }}">{{ $site['location']->name }}</strong>
                <small>
                    {{ $site['current']['people'] ?? 0 }}/{{ $site['capacity'] }} máy đang dùng
                    @if($broken) • <span class="text-danger">{{ $broken }} thiết bị lỗi</span> @endif
                </small>
            </div>
            <div class="ops-track">
                @forelse($site['segments'] as $segment)
                    @php
                        $state = $segment['items']->isEmpty() ? 'free' : ($segment['running'] ? 'playing' : 'booked');
                        $time = $segment['start'] . ' - ' . $segment['end'];
                        $minutes = max(1, (strtotime($segment['end']) - strtotime($segment['start'])) / 60);
                        $detail = $segment['items']->map(fn ($item) => $item['name'] . ' (' . $item['people'] . 'p) ' . $item['customers'])->implode("\n");
                    @endphp
                    <div class="ops-segment is-{{ $state }} {{ $segment['past'] ? 'is-past' : '' }} {{ $segment['running'] ? 'is-now' : '' }}"
                        style="flex-grow: {{ $minutes }}" title="{{ $time }}{{ $detail ? "\n" . $detail : ' Trống' }}">
                        @if($state === 'free')
                            <span>{{ $time }} Trống</span>
                        @else
                            <span>{{ $time }}</span>
                            @foreach($segment['items'] as $item)
                                <span>• {{ $item['name'] }} ({{ $item['people'] }}p)</span>
                            @endforeach
                        @endif
                    </div>
                @empty
                    <div class="ops-segment is-free" style="flex-grow: 1"><span>Hôm nay chưa có khung giờ nào</span></div>
                @endforelse
            </div>
        </div>
    @endforeach

    <div class="ops-legend">
        <span><i class="is-playing"></i>Đang chạy</span>
        <span><i class="is-booked"></i>Đã đặt</span>
        <span><i class="is-free"></i>Trống</span>
    </div>
</div>

{{-- Số liệu cho cửa sổ chốt ca, được chép vào mỗi lần làm mới --}}
<template id="ops-summary">
    <div><span>Địa điểm vận hành:</span><b>{{ $ops['location']->name }}</b></div>
    <div><span>Số đơn đã thu:</span><b class="ops-cyan">{{ $ops['paidOrders'] }} đơn ({{ $ops['servedTickets'] }} vé)</b></div>
    <div><span>Thu chuyển khoản VietQR:</span><b class="ops-green">{{ $money($ops['revenue']['banking']) }}</b></div>
    <div><span>Thu tiền mặt / thẻ tại quầy:</span><b class="ops-amber">{{ $money($ops['revenue']['counter']) }}</b></div>
    <div><span>Thu qua Ví Holomia:</span><b>{{ $money($ops['revenue']['wallet']) }}</b></div>
    <div class="ops-total"><span>Tổng doanh thu ca:</span><b>{{ $money($ops['revenue']['total']) }}</b></div>
</template>
