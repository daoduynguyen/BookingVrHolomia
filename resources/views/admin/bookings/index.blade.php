@extends('layouts.admin')
{{-- Admin quản lý đơn hàng --}}
@php
/** @var \Illuminate\Pagination\LengthAwarePaginator|\App\Models\Order[] $bookings */
@endphp

@section('title', 'Quản lý Đơn hàng')

@section('admin_content')
        <style>
            .bookings-table { font-size: .78rem; line-height: 1.35; }
            .bookings-table > :not(caption) > * > * { padding: .35rem .5rem !important; }
            .bookings-table thead th { font-size: .68rem; white-space: nowrap; }
            .bookings-table td, .bookings-table td div, .bookings-table td span { font-size: .78rem !important; }
            .bookings-table td .sub, .bookings-table td .sub span { font-size: .7rem !important; color: #6b7280; }
            .bookings-table .badge { font-size: .66rem !important; }
            .bookings-table .form-select { width: 122px; padding-top: .15rem; padding-bottom: .15rem; font-size: .72rem; min-height: 0; }
            .bookings-table .btn { padding: .1rem .4rem !important; min-height: 0 !important; min-width: 0 !important; height: auto !important; width: auto !important; font-size: .72rem !important; line-height: 1.4; }
            .bookings-table tbody td:first-child { font-size: .78rem !important; }
            /* Một font và một tông xanh cho cả trang */
            .bookings-page, .bookings-page .btn, .bookings-page .form-select, .bookings-page h2, .bookings-table * { font-family: 'Be Vietnam Pro', sans-serif !important; }
            .bookings-page .btn-primary, .bookings-page .btn-success, .bookings-page .btn-warning, .bookings-page .btn-danger, .bookings-page .btn-light { background: #0d6efd !important; border-color: #0d6efd !important; color: #fff !important; }
            .bookings-page .btn-outline-secondary:hover, .bookings-page .btn-outline-secondary:focus-visible, .bookings-page .btn-outline-secondary:active { background: #eaf2ff !important; border-color: #9ec1fb !important; color: #0a4ab0 !important; }
            .bookings-page .btn-primary:hover, .bookings-page .btn-success:hover, .bookings-page .btn-warning:hover, .bookings-page .btn-danger:hover, .bookings-page .btn-light:hover { background: #0b5ed7 !important; }
            .bookings-table thead th { background: #eaf2ff !important; color: #0a4ab0 !important; border-bottom: 1px solid #cfe0fc !important; }
            .bookings-table tbody td, .bookings-table td .text-dark, .bookings-table td .text-success { color: #1f2937 !important; }
            .bookings-table td .sub { color: #6b7280 !important; }
            /* Trạng thái giữ màu để phân biệt nhưng cùng độ nhạt */
            .bookings-table .badge, .bookings-table .form-select { border: 1px solid transparent !important; box-shadow: none !important; font-weight: 600; }
            .bookings-table .tone-ok { background-color: #e7f6ee !important; color: #146c43 !important; }
            .bookings-table .tone-wait { background-color: #fff4de !important; color: #8a5a00 !important; }
            .bookings-table .tone-bad { background-color: #fdecee !important; color: #b02a37 !important; }
            .bookings-table .tone-off { background-color: #eef1f5 !important; color: #4b5563 !important; }
        </style>
        <div class="container-fluid bookings-page">
            {{-- Tiêu đề --}}
            <div class="d-flex align-items-center mb-4">
                <div class="bg-primary me-3" style="width: 50px; height: 3px;"></div>
                <h2 class="text-primary fw-bold text-uppercase mb-0 letter-spacing-2">Quản lý Đơn hàng</h2>
            </div>

            {{-- THANH MENU LỌC ĐƠN HÀNG NGANG SIÊU XỊN --}}
            <div class="d-flex flex-wrap align-items-center gap-2 mb-4 bg-white p-3 rounded border border-light border-opacity-50 shadow-sm">
                <div class="text-primary fw-bold text-uppercase ls-1 me-3">
                    <i class="bi bi-funnel-fill fs-5 me-1"></i> Bộ lọc:
                </div>

                @php
                    $currentStatus = request('status');
                    $currentUsage = request('usage');
                    $paymentLabels = ['banking' => 'Chuyển khoản / QR', 'transfer' => 'Chuyển khoản', 'cod' => 'Tại quầy', 'cash' => 'Tiền mặt', 'card' => 'Thẻ', 'wallet' => 'Ví Holomia'];
                @endphp

                <a href="{{ route('admin.bookings.index') }}" 
                   class="btn btn-sm px-3 rounded-pill {{ empty($currentStatus) && empty($currentUsage) && !$revenueSummary ? 'btn-primary text-dark fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   <i class="bi bi-collection"></i> Tất cả
                </a>

                <a href="{{ route('admin.bookings.index', ['status' => 'paid']) }}" 
                   class="btn btn-sm px-3 rounded-pill {{ $currentStatus == 'paid' ? 'btn-success fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   ✅ Đã duyệt
                </a>

                <a href="{{ route('admin.bookings.index', ['status' => 'pending']) }}" 
                   class="btn btn-sm px-3 rounded-pill {{ $currentStatus == 'pending' ? 'btn-warning text-dark fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   ⏳ Chờ xử lý
                </a>

                <a href="{{ route('admin.bookings.index', ['status' => 'cancelled']) }}" 
                   class="btn btn-sm px-3 rounded-pill {{ $currentStatus == 'cancelled' ? 'btn-danger fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   ❌ Đã hủy
                </a>

    <a href="{{ route('admin.bookings.index', ['status' => 'completed']) }}"
        class="btn btn-sm px-3 rounded-pill {{ $currentStatus == 'completed' ? 'btn-success text-white fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
        🏆 Hoàn thành
    </a>

                <a href="{{ route('admin.bookings.index', ['status' => 'expired']) }}" 
                   class="btn btn-sm px-3 rounded-pill {{ $currentStatus == 'expired' ? 'btn-light text-dark fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   ⏱️ Hết hạn
                </a>

                <span class="vr mx-1"></span>

                <a href="{{ route('admin.bookings.index', ['usage' => 'used']) }}"
                   class="btn btn-sm px-3 rounded-pill {{ $currentUsage == 'used' ? 'btn-success fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   <i class="bi bi-check2-all"></i> Đã sử dụng
                </a>

                <a href="{{ route('admin.bookings.index', ['usage' => 'unused']) }}"
                   class="btn btn-sm px-3 rounded-pill {{ $currentUsage == 'unused' ? 'btn-warning text-dark fw-bold shadow' : 'btn-outline-secondary text-dark' }}">
                   <i class="bi bi-hourglass"></i> Chưa sử dụng
                </a>
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show shadow" role="alert">
                    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($range)
                <div class="alert alert-info py-2 small">
                    Chỉ hiện đơn đặt từ {{ $range[0]->format('d/m/Y') }} đến {{ $range[1]->format('d/m/Y') }}.
                    <a href="{{ route('admin.bookings.index', request()->except('from', 'to', 'page')) }}">Bỏ lọc ngày</a>
                </div>
            @endif

            @if($revenueSummary)
                <div class="bg-white border rounded shadow-sm p-3 mb-3">
                    <div class="fw-bold text-dark mb-1">
                        Doanh thu vé: <span class="text-primary">{{ number_format($revenueSummary['total']) }} đ</span>
                        từ {{ $revenueSummary['count'] }} đơn trạng thái "Đã duyệt"
                    </div>
                    <div class="small text-muted">
                        @foreach($revenueSummary['methods'] as $method)
                            <span class="me-3">{{ $paymentLabels[$method->payment_method] ?? $method->payment_method }}: <b>{{ number_format($method->total) }} đ</b> ({{ $method->orders }} đơn)</span>
                        @endforeach
                    </div>
                    <div class="small text-muted">Không tính đơn Chờ xử lý, Hoàn thành, Hết hạn, Đã hủy, Hoàn trả. Danh sách bên dưới là toàn bộ các đơn được cộng.</div>
                </div>
            @endif

            <div class="profile-content shadow bg-white text-dark border border-light rounded">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        {{-- Bảng --}}
                        <table class="table table-sm table-hover align-middle mb-0 bookings-table">
                            <thead class="bg-light text-dark">
                                <tr class="text-secondary border-bottom border-light text-uppercase small">
                                    <th class="text-center">STT</th>
                                    <th>Khách hàng</th>
                                    <th>Chi tiết đơn</th>
                                    <th class="text-end">Tổng tiền</th>
                                    <th class="text-center">Ngày đặt</th>
                                    <th class="text-center">Trạng thái</th>
                                    <th class="text-center">Sử dụng</th>
                                    <th class="text-center">Xóa</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($bookings as $booking)
                                    <tr class="border-bottom border-light">
                                        {{-- Đánh số liên tục qua các trang; mã đơn xem khi rê chuột --}}
                                        <td class="text-center" title="Mã đơn #{{ $booking->id }}">{{ $bookings->firstItem() + $loop->index }}</td>
                                        <td>
                                            <div class="fw-bold text-dark">
                                                {{ $booking->user->name ?? $booking->customer_name ?? 'Khách vãng lai' }}
                                            </div>
                                            <div class="sub">{{ $booking->user->email ?? $booking->customer_email ?? '---' }}</div>
                                        </td>
                                        <td>
                                            {{-- Gộp các dòng cùng một vé cho gọn --}}
                                            @if($booking->details && $booking->details->count() > 0)
                                                @foreach($booking->details->groupBy('ticket_id') as $group)
                                                    <div class="text-dark">{{ $group->first()->ticket->name ?? 'Vé không tồn tại' }} <b>x{{ $group->sum('quantity') }}</b></div>
                                                @endforeach
                                            @elseif($booking->slot?->ticket)
                                                <div class="text-dark">{{ $booking->slot->ticket->name }} <b>x{{ $booking->quantity }}</b></div>
                                            @else
                                                <div class="sub">Không có chi tiết</div>
                                            @endif
                                            @if($booking->slot)
                                                <div class="sub">
                                                    Suất {{ substr($booking->slot->start_time, 0, 5) }} {{ \Carbon\Carbon::parse($booking->slot->date)->format('d/m') }}
                                                    @if($booking->location) • {{ $booking->location->name }} @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <div class="fw-bold text-success">{{ number_format($booking->total_amount) }} đ</div>
                                            <div class="sub">{{ $paymentLabels[$booking->payment_method] ?? $booking->payment_method }}</div>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <div class="sub">{{ $booking->created_at->format('d/m H:i') }}</div>
                                        </td>
                                        <td>
                                            <form action="{{ route('admin.bookings.updateStatus', $booking->id) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <select name="status" class="form-select form-select-sm fw-bold border-0 shadow-none mx-auto
                                                    @if($booking->status == 'pending') tone-wait
                                                    @elseif($booking->status == 'paid' || $booking->status == 'completed') tone-ok
                                                    @elseif($booking->status == 'cancelled') tone-bad
                                                    @else tone-off @endif" onchange="this.form.submit()"
                                                    style="cursor: pointer;">

                                                    <option value="pending" {{ $booking->status == 'pending' ? 'selected' : '' }}>⏳ Chờ xử lý</option>
                                                    <option value="paid" {{ $booking->status == 'paid' ? 'selected' : '' }}>✅ Duyệt</option>
                                                    <option value="cancelled" {{ $booking->status == 'cancelled' ? 'selected' : '' }}>❌ Đã hủy</option>
                                                    <option value="refunded" {{ $booking->status == 'refunded' ? 'selected' : '' }}>↩️ Hoàn trả</option>
                                                    <option value="completed" {{ $booking->status == 'completed' ? 'selected' : '' }}>🏆 Hoàn thành</option>
                                                    <option value="expired" {{ $booking->status == 'expired' ? 'selected' : '' }}>⏱️ Hết hạn</option>
                                                </select>
                                            </form>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            @if($booking->checkin_at)
                                                <span class="badge tone-ok" title="Check-in {{ \Carbon\Carbon::parse($booking->checkin_at)->format('H:i d/m') }}">Đã sử dụng</span>
                                                <div class="sub">{{ \Carbon\Carbon::parse($booking->checkin_at)->format('H:i d/m') }}</div>
                                            @elseif($booking->status == 'completed')
                                                <span class="badge tone-ok">Đã sử dụng</span>
                                            @elseif(in_array($booking->status, ['paid', 'pending', 'expired']))
                                                <span class="badge tone-wait" title="{{ $booking->status == 'expired' ? 'Quá giờ, không check-in' : 'Chưa check-in' }}">Chưa sử dụng</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <form action="{{ route('admin.bookings.delete', $booking->id) }}" method="POST" 
                                                class="form-delete" data-label="Đơn {{ $booking->id }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" title="Xóa đơn hàng">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center py-5">
                                            <div class="text-muted">
                                                <i class="bi bi-inbox fs-1 d-block mb-3 opacity-50"></i>
                                                <p>Không có đơn hàng phù hợp.</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- Phân trang (Nếu có) --}}
                    <div class="d-flex justify-content-center w-100 mt-4">
                        {{ $bookings->links() }}
                    </div>
                </div>
            </div>
        </div>
@endsection