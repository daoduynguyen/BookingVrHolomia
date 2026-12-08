@extends('layouts.admin')

@php
    /** @var \Illuminate\Support\Collection $revenueByLocation */
@endphp

@section('title', 'Dashboard')

@section('admin_content')
    {{-- Nền sáng: quy tắc .card h3/h5/h6 của giao diện tối làm chữ gần như trắng --}}
    <style>
        .admin-dashboard { --text-heading: #1f2937; }
        .admin-dashboard .card h3.text-primary, .admin-dashboard .card h5.text-primary { color: #0d6efd !important; }
        .admin-dashboard .card h3.text-secondary, .admin-dashboard .card h6.text-secondary { color: #6c757d !important; }
        .admin-dashboard .card h3.text-danger, .admin-dashboard .card h6.text-danger { color: #dc3545 !important; }
        .admin-dashboard .card h3[style], .admin-dashboard .card h6[style] { color: #198754 !important; }
        .admin-dashboard .card h6.text-muted { color: #6c757d !important; }
        .pending-alert { display: flex; align-items: center; gap: .9rem; padding: .75rem 1.25rem; border: 2px solid #dc3545; border-radius: 14px; background: #fff1f2; color: #b91c1c; text-decoration: none; box-shadow: 0 6px 18px rgba(220, 53, 69, .18); transition: transform .15s; }
        .pending-alert:hover, .pending-alert:focus-visible { color: #b91c1c; transform: translateY(-2px); }
        .pending-alert span span { display: block; }
        .pending-alert-icon { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 50%; background: #dc3545; color: #fff; font-size: 1.25rem; }
        .pending-alert-label { font-size: .95rem; font-weight: 800; text-transform: uppercase; }
        .pending-alert-hint { font-size: .78rem; }
        .pending-alert-count { min-width: 2ch; text-align: center; font-size: 2.25rem; font-weight: 800; line-height: 1; }
        /* Có đơn chờ: nền đỏ đặc và nhấp nháy viền để không bị bỏ sót */
        .pending-alert.has-orders { background: #dc3545; color: #fff; animation: pending-pulse 1.6s infinite; }
        .pending-alert.has-orders:hover, .pending-alert.has-orders:focus-visible { color: #fff; }
        .pending-alert.has-orders .pending-alert-icon { background: #fff; color: #dc3545; }
        @keyframes pending-pulse { 0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, .6); } 70% { box-shadow: 0 0 0 14px rgba(220, 53, 69, 0); } 100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); } }
        @media (prefers-reduced-motion: reduce) { .pending-alert.has-orders { animation: none; } }
        .period-bar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .75rem; margin-bottom: 1rem; padding: .75rem 1rem; background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; color: #1f2937; font-size: .82rem; scroll-margin-top: 1rem; }
        .period-bar label { margin: 0; color: #6b7280; }
        .period-bar input[type=date] { border: 1px solid #d1d5db; border-radius: 8px; padding: .25rem .5rem; background: #fff; color: #111827; color-scheme: light; }
        .period-chip { border: 1px solid #d1d5db; border-radius: 999px; padding: .25rem .8rem; background: #fff; color: #1f2937; text-decoration: none; font-weight: 600; }
        .period-chip:hover { background: #eaf2ff; border-color: #9ec1fb; color: #0a4ab0; }
        .period-chip.active, .period-chip.active:hover { background: #0d6efd; border-color: #0d6efd; color: #fff; }
        .period-note { width: 100%; color: #6b7280; font-size: .75rem; }
    </style>

    <div class="container-fluid admin-dashboard">
        {{-- Tiêu đề --}}
        {{-- Tiêu đề + Đơn hàng mới --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div class="d-flex align-items-center">
                <div class="bg-info me-3" style="width: 50px; height: 3px;"></div>
                <h2 class="text-info fw-bold text-uppercase mb-0 letter-spacing-2">Bảng điều khiển hệ thống</h2>
            </div>
            <a href="{{ route('admin.bookings.index', ['status' => 'pending']) }}"
                class="pending-alert {{ $pendingOrders > 0 ? 'has-orders' : '' }}">
                <span class="pending-alert-icon"><i class="bi bi-bell-fill"></i></span>
                <span>
                    <span class="pending-alert-label">Đơn hàng mới</span>
                    <span class="pending-alert-hint">{{ $pendingOrders > 0 ? 'Chờ xử lý • Bấm để duyệt' : 'Không có đơn chờ xử lý' }}</span>
                </span>
                <strong class="pending-alert-count">{{ $pendingOrders }}</strong>
            </a>
        </div>

        @if($ops)
            @include('admin.partials.ops_panel')
        @endif

        {{-- Chọn ngày / khoảng thời gian cho số liệu thống kê --}}
        @php
            $periodParams = $range ? ['from' => $range[0]->format('Y-m-d'), 'to' => $range[1]->format('Y-m-d')] : [];
            $periodLabel = !$range ? 'Toàn bộ thời gian'
                : ($range[0]->isSameDay($range[1]) ? 'Ngày ' . $range[0]->format('d/m/Y') : 'Từ ' . $range[0]->format('d/m/Y') . ' đến ' . $range[1]->format('d/m/Y'));
            $chartLabel = !$range ? '7 ngày qua' : mb_strtolower($periodLabel);
            $keep = request()->only('location_id');
            $presets = [
                'Hôm nay' => [now(), now()],
                'Hôm qua' => [now()->subDay(), now()->subDay()],
                '7 ngày' => [now()->subDays(6), now()],
                '30 ngày' => [now()->subDays(29), now()],
                'Tháng này' => [now()->startOfMonth(), now()],
            ];
        @endphp
        <div id="thong-ke" class="period-bar">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('admin.dashboard', $keep) }}#thong-ke" class="period-chip {{ !$range ? 'active' : '' }}">Tất cả</a>
                @foreach($presets as $name => [$start, $end])
                    @php $params = ['from' => $start->format('Y-m-d'), 'to' => $end->format('Y-m-d')]; @endphp
                    <a href="{{ route('admin.dashboard', $keep + $params) }}#thong-ke" class="period-chip {{ $periodParams === $params ? 'active' : '' }}">{{ $name }}</a>
                @endforeach
            </div>
            <form method="GET" action="{{ route('admin.dashboard') }}#thong-ke" class="d-flex flex-wrap align-items-center gap-2">
                @foreach($keep as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <label for="period-from">Từ ngày</label>
                <input type="date" id="period-from" name="from" value="{{ $periodParams['from'] ?? '' }}">
                <label for="period-to">đến</label>
                <input type="date" id="period-to" name="to" value="{{ $periodParams['to'] ?? '' }}">
                <button type="submit" class="period-chip active">Xem</button>
            </form>
            <div class="period-note">
                <b>{{ $periodLabel }}</b> • tính theo ngày đặt đơn. Muốn xem một ngày, chỉ cần chọn "Từ ngày". Kho vé và khách hàng là tổng hiện có.
            </div>
        </div>

        {{-- Hàng 1: Kho vé - Khách hàng - Hoàn thành --}}
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card bg-white border-light shadow-sm h-100 py-3 rounded-3">
                    <div class="card-body text-center">
                        <h6 class="text-muted text-uppercase mb-3 fw-bold small">Kho vé VR</h6>
                        <h3 class="text-dark fw-bold mb-2">{{ $totalTickets }}</h3>
                        <div class="small text-muted">Trò chơi hoạt động</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-light shadow-sm h-100 py-3 rounded-3">
                    <div class="card-body text-center">
                        <h6 class="text-muted text-uppercase mb-3 fw-bold small">Khách hàng</h6>
                        <h3 class="text-dark fw-bold mb-2">{{ $totalUsers }}</h3>
                        <div class="small text-muted">Tài khoản thành viên</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-light shadow-sm h-100 py-3 rounded-3"
                    style="border-left: 4px solid #198754 !important;">
                    <div class="card-body text-center">
                        <h6 class="text-uppercase mb-3 fw-bold small" style="color: #198754;">Hoàn thành</h6>
                        <h3 class="fw-bold mb-2" style="color: #198754;">{{ $completedOrders }}</h3>
                        <a href="{{ route('admin.bookings.index', ['status' => 'completed'] + $periodParams) }}"
                            class="small text-decoration-none" style="color: #198754;">
                            <i class="bi bi-trophy-fill"></i> Xem tất cả
                        </a>
                    </div>
                </div>
            </div>
        </div>

        {{-- Hàng 2: Doanh thu - Hoàn tiền - Hủy --}}
        <div class="row g-3 mb-5">
            <div class="col-md-4">
                <div class="card bg-white border-light shadow-sm h-100 py-3 rounded-3">
                    <div class="card-body text-center">
                        <h6 class="text-muted text-uppercase mb-3 fw-bold small">Doanh thu vé</h6>
                        <h3 class="text-primary fw-bold mb-2">{{ number_format($totalRevenue) }} đ</h3>
                        <a href="{{ route('admin.bookings.index', ['revenue' => 1] + $periodParams) }}" class="small text-success text-decoration-none stretched-link">
                            <i class="bi bi-graph-up-arrow"></i> Đã thanh toán • Xem các đơn
                        </a>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-light shadow-sm h-100 py-3 rounded-3"
                    style="border-left: 4px solid #6c757d !important;">
                    <div class="card-body text-center">
                        <h6 class="text-uppercase mb-3 fw-bold small text-secondary">Hoàn tiền</h6>
                        <h3 class="text-secondary fw-bold mb-2">{{ $refundedOrders }}</h3>
                        <a href="{{ route('admin.bookings.index', ['status' => 'refunded'] + $periodParams) }}"
                            class="small text-secondary text-decoration-none">
                            <i class="bi bi-arrow-counterclockwise"></i> Xem tất cả
                        </a>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-light shadow-sm h-100 py-3 rounded-3"
                    style="border-left: 4px solid #dc3545 !important;">
                    <div class="card-body text-center">
                        <h6 class="text-uppercase mb-3 fw-bold small text-danger">Đã hủy</h6>
                        <h3 class="text-danger fw-bold mb-2">{{ $cancelledOrders }}</h3>
                        <a href="{{ route('admin.bookings.index', ['status' => 'cancelled'] + $periodParams) }}"
                            class="small text-danger text-decoration-none">
                            <i class="bi bi-x-circle-fill"></i> Xem tất cả
                        </a>
                    </div>
                </div>
            </div>
        </div>

    {{-- 2. BIỂU ĐỒ CỘT + TRÒN --}}
    <div class="row">
        {{-- Biểu đồ cột: Doanh thu 7 ngày --}}
        <div class="col-md-8 mb-4">
            <div class="card bg-white border-light shadow-sm h-100">
                <div class="card-header bg-transparent border-0 mt-3 ms-3">
                    <h5 class="text-dark fw-bold"><i class="bi bi-bar-chart-line me-2 text-primary"></i>Doanh thu {{ $chartLabel }}</h5>
                </div>
                <div class="card-body">
                    <canvas id="revenueChart" style="max-height: 350px;"></canvas>
                </div>
            </div>
        </div>

        {{-- Biểu đồ tròn: Tỷ lệ đơn hàng --}}
        <div class="col-md-4 mb-4">
            <div class="card bg-white border-light shadow-sm h-100">
                <div class="card-header bg-transparent border-0 mt-3 text-center">
                    <h5 class="text-dark fw-bold">Tỷ lệ trạng thái đơn</h5>
                </div>
                <div class="card-body d-flex justify-content-center align-items-center">
                    <div style="width: 280px;">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
                <div class="card-footer bg-transparent border-0 text-center pb-4">
                    <small class="text-muted">Thống kê theo trạng thái xử lý</small>
                </div>
            </div>
        </div>
    </div>

    {{-- 3. BIỂU ĐỒ ĐƯỜNG: XU HƯỚNG ĐƠN HÀNG -- canvas phải nằm TRƯỚC script --}}
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-white border-light shadow-sm h-100">
                <div class="card-header bg-transparent border-0 mt-3 ms-3">
                    <h5 class="text-dark fw-bold"><i class="bi bi-graph-up text-success me-2"></i>Xu hướng lượng đơn
                        hàng {{ $chartLabel }}</h5>
                </div>
                <div class="card-body">
                    <canvas id="lineChart" style="max-height: 300px;"></canvas>
                </div>
            </div>
        </div>
    </div>

   {{-- 4. BẢNG XẾP HẠNG DOANH THU CƠ SỞ (CHỈ super_admin MỚI THẤY) --}}
@if(Auth::check() && Auth::user()->role === 'super_admin')
<div class="row mt-4 mb-5">
    <div class="col-12">
        <div class="card bg-white border-light shadow-sm">
            <div class="card-header bg-transparent border-bottom border-light mt-2 ms-2">
                <h5 class="text-primary fw-bold">
                    <i class="bi bi-trophy-fill me-2 text-warning"></i>Bảng xếp hạng doanh thu
                </h5>
            </div>
            <div class="card-body">

                {{-- Trang chính --}}
                <h6 class="fw-bold text-muted mb-2 mt-1">
                    <i class="bi bi-globe me-1"></i> Doanh thu trang chính
                </h6>
                <div class="table-responsive mb-4">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr class="text-muted">
                                <th class="text-center" width="10%">Top</th>
                                <th>Tên cơ sở</th>
                                <th class="text-end">Tổng doanh thu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-center fw-bold text-warning">1</td>
                                <td class="fw-bold text-dark">Trang chính (holomia.shop)</td>
                                <td class="text-end text-success fw-bold">
                                    {{ number_format($revenueMain) }} đ
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- Chi nhánh --}}
                <h6 class="fw-bold text-muted mb-2">
                    <i class="bi bi-building me-1"></i> Doanh thu chi nhánh
                </h6>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr class="text-muted">
                                <th class="text-center" width="10%">Top</th>
                                <th>Tên cơ sở</th>
                                <th class="text-end">Tổng doanh thu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($revenueByLocation as $index => $item)
                            <tr>
                                <td class="text-center fw-bold fs-5
                                    {{ $index === 0 ? 'text-warning' : ($index === 1 ? 'text-secondary' : ($index === 2 ? 'text-danger' : 'text-primary')) }}">
                                    {{ $index + 1 }}
                                </td>
                                <td class="fw-bold text-dark">{{ $item->name }}</td>
                                <td class="text-end text-success fw-bold">{{ number_format($item->total) }} đ</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="3" class="text-center text-muted py-4">Chưa có dữ liệu doanh thu</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </div>
</div>
@endif

    </div>{{-- end .container-fluid --}}

    {{-- SCRIPT VẼ BIỂU ĐỒ -- đặt CUỐI CÙNG sau khi tất cả canvas đã có trong DOM --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // --- 1. BIỂU ĐỒ CỘT (DOANH THU) ---
        const ctxRevenue = document.getElementById('revenueChart').getContext('2d');
        new Chart(ctxRevenue, {
            type: 'bar',
            data: {
                labels: {!! json_encode($revenueLabels) !!},
                datasets: [{
                    label: 'Doanh thu (VNĐ)',
                    data: {!! json_encode($revenueData) !!},
                    backgroundColor: '#0dcaf0',
                    hoverBackgroundColor: '#0aa2c0',
                    borderRadius: 5,
                    maxBarThickness: 35
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(context.raw);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#e5e7eb' },
                        ticks: { color: '#4b5563' }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { color: '#4b5563' }
                    }
                }
            }
        });

        // --- 2. BIỂU ĐỒ TRÒN (TRẠNG THÁI) ---
        const ctxStatus = document.getElementById('statusChart').getContext('2d');
        new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: ['Đã thanh toán', 'Chờ xử lý', 'Đã hủy', 'Hoàn thành'],
                datasets: [{
                    data: {!! json_encode($pieData) !!},
                    backgroundColor: ['#0d6efd', '#ffc107', '#dc3545', '#198754'],
                    borderWidth: 0,
                    hoverOffset: 10
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#4b5563',
                            padding: 20,
                            font: { size: 14 }
                        }
                    }
                },
                cutout: '75%'
            }
        });

        // --- 3. BIỂU ĐỒ ĐƯỜNG (SỐ LƯỢNG ĐƠN HÀNG) ---
        const ctxLine = document.getElementById('lineChart').getContext('2d');
        new Chart(ctxLine, {
            type: 'line',
            data: {
                labels: {!! json_encode($revenueLabels) !!},
                datasets: [{
                    label: 'Số lượng đơn hàng',
                    data: {!! json_encode($orderCountData) !!},
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25, 135, 84, 0.15)',
                    borderWidth: 3,
                    pointBackgroundColor: '#198754',
                    pointBorderColor: '#fff',
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderColor: '#198754',
                    pointRadius: 5,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#e5e7eb' },
                        ticks: { color: '#4b5563', stepSize: 1 }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { color: '#4b5563' }
                    }
                }
            }
        });
    </script>

@endsection