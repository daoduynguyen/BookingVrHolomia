@php
$locale = app()->getLocale();
$langConfig = config('i18n.supported.' . $locale, config('i18n.supported.vi'));
@endphp
<!DOCTYPE html>
<html lang="{{ $langConfig['html_lang'] }}">

<head>
    <meta charset="UTF-8">
    <title>{{ __('checkout.page_title') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family={{ $langConfig['font'] }}&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}" rel="stylesheet">
    @vite('resources/js/app.js')
    <style>
        body { font-family: {!! $langConfig['font_family'] !!}; }
    </style>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>

<body class="bg-light text-dark">
    @include('partials.navbar')

    <div class="container py-5">
        <h2 class="text-info fw-bold mb-4 text-uppercase"><i class="bi bi-person-lines-fill"></i> Thông tin người đặt
        </h2>

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
                </ul>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <form action="{{ route('booking.confirm') }}" method="POST">
            @csrf
            <input type="hidden" name="checkout_now" value="1">
            <input type="hidden" name="ticket_id" value="{{ $ticket_id ?? '' }}">
            <div class="booking-location-step wizard-stage" data-stage="1">
                <div class="card border-0 rounded-4 p-4 mb-4 shadow">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="booking-step-number">1</span>
                        <div>
                            <h5 class="fw-bold mb-1">Chọn địa điểm</h5>
                            <p class="small text-muted mb-0">Chọn cơ sở bạn muốn trải nghiệm trước khi chọn ngày và khung giờ.</p>
                        </div>
                    </div>
                    <label for="location_id" class="form-label fw-bold">Địa điểm trải nghiệm</label>
                    <select name="location_id" id="location_id" class="form-select form-select-lg" required>
                        <option value="">-- Chọn địa điểm --</option>
                        @foreach($ticket->locations as $ticketLocation)
                            <option value="{{ $ticketLocation->id }}" {{ old('location_id', request('location_id')) == $ticketLocation->id ? 'selected' : '' }}>
                                {{ $ticketLocation->name }}{{ $ticketLocation->address ? ' - ' . $ticketLocation->address : '' }}
                            </option>
                        @endforeach
                    </select>
                    <button type="button" class="btn btn-primary wizard-next mt-3" data-next="2">Tiếp tục: Chọn ngày & giờ <i class="bi bi-arrow-right ms-2"></i></button>
                </div>
            </div>
            @if(request()->has('replace_cart_id'))
                <input type="hidden" name="replace_cart_id" value="{{ request('replace_cart_id') }}">
            @endif
            <div id="price-data" data-base="{{ $ticket->price }}" data-surcharge="{{ $surchargeRate ?? 0 }}"
                style="display: none;"></div>

            <div class="booking-progress" aria-label="Tiến trình đặt vé">
                <span class="booking-progress-item active" data-progress="1"><b>1</b> Địa điểm</span>
                <span class="booking-progress-item" data-progress="2"><b>2</b> Ngày & giờ</span>
                <span class="booking-progress-item" data-progress="3"><b>3</b> Số lượng</span>
                <span class="booking-progress-item" data-progress="4"><b>4</b> Thông tin & thanh toán</span>
            </div>

            <div class="row g-4" id="booking-layout">
                {{-- CỘT TRÁI: ĐIỀN THÔNG TIN --}}
                <div class="col-lg-7">
                    <div class="card border-0 rounded-4 p-4 mb-4 shadow booking-input-card booking-stage-card">
                        <div id="booking-vue"
                            data-ticket-id="{{ $ticket_id }}"
                            data-location-id="{{ request('location_id', $ticket->locations->first()->id ?? '') }}"
                            data-initial-date="{{ old('booking_date', $lastBookingDate ?? '') }}"
                            data-initial-slot-id="{{ old('slot_id', $lastSlotId ?? '') }}"
                            data-base-price="{{ $ticket->price }}"
                            data-surcharge-rate="{{ $surchargeRate ?? 0 }}"
                            data-ticket-types='@json($ticket->ticket_types ?? [])'
                            data-slots-url="{{ url('/api/get-slots') }}"></div>
                        <div class="checkout-modal-header">
                            <h5 id="checkout-modal-title"><i class="bi bi-qr-code-scan"></i> Xác Nhận Đặt Suất &amp; Thanh Toán</h5>
                            <button type="button" class="btn-close btn-close-white wizard-back" aria-label="Đóng"></button>
                        </div>
                        <div class="booking-personal-fields wizard-stage" data-stage="4">
                            <div class="row g-2 g-sm-3">
                                <div class="col-6">
                                    <label class="form-label" for="customer_name">Họ và tên khách hàng *</label>
                                    <input type="text" name="customer_name" id="customer_name" class="form-control"
                                        value="{{ old('customer_name', $customerInfo['customer_name'] ?? (Auth::check() ? Auth::user()->name : '')) }}" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="customer_phone">Số điện thoại (Zalo) *</label>
                                    <input type="tel" name="customer_phone" id="customer_phone" class="form-control"
                                        value="{{ old('customer_phone', $customerInfo['customer_phone'] ?? (Auth::check() ? Auth::user()->phone : '')) }}" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="customer_email">Email nhận vé điện tử *</label>
                                    <input type="email" name="customer_email" id="customer_email" class="form-control"
                                        value="{{ old('customer_email', $customerInfo['customer_email'] ?? (Auth::check() ? Auth::user()->email : '')) }}" required placeholder="Ví dụ: nguyenvan@gmail.com">
                                </div>
                            </div>
                        </div>

                        {{-- CHỌN NGÀY VÀ GIỜ --}}
                        <div class="row wizard-stage legacy-booking-selection" data-stage="2">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold text-primary"><i class="bi bi-calendar-check me-1"></i>
                                    Ngày chơi</label>
                                <input type="date" name="booking_date" id="booking_date" class="form-control" value="{{ old('booking_date', $lastBookingDate ?? '') }}" required>
                                <div id="date-message" class="mt-2 small text-muted">Vui lòng chọn ngày...</div>
                            </div>

                            {{-- BỔ SUNG KHUNG GIỜ Ở ĐÂY --}}
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold text-warning"><i class="bi bi-clock-history me-1"></i>
                                    Khung giờ</label>
                                <select name="slot_id" id="slot_id" data-selected="{{ old('slot_id', $lastSlotId ?? '') }}"
                                    class="form-select bg-white text-dark border-light shadow-sm" required>
                                    <option value="">-- Hãy chọn ngày trước --</option>
                                </select>
                            </div>
                        </div>

                        {{-- CHỌN SỐ LƯỢNG / DUYỆT CÁC LOẠI VÉ MỚI --}}
                        @if($ticket->ticket_types && is_array($ticket->ticket_types) && count($ticket->ticket_types) > 0)
                            <div class="mb-4 wizard-stage legacy-booking-selection" data-stage="3">
                                <label class="form-label fw-bold text-primary"><i class="bi bi-ticket-detailed me-1"></i> Chọn số lượng vé</label>
                                @php
    $selectedType = request()->query('selected_ticket_type');
                                @endphp
                                @foreach($ticket->ticket_types as $index => $type)
                                    <div class="d-flex justify-content-between align-items-center p-3 border border-light rounded mb-2 bg-white shadow-sm hover-scale">
                                        <div>
                                            <div class="fw-bold text-dark">{{ $type['name'] }}</div>
                                            <div class="text-primary fw-bold small">{{ number_format($type['price']) }}đ/vé</div>
                                        </div>
                                        <div style="width: 120px;">
                                            <input type="number" name="ticket_types[{{ $type['name'] }}]" value="{{ ($selectedType === $type['name'] || (!$selectedType && $index === 0)) ? 1 : 0 }}" min="0" max="50"
                                                class="form-control bg-light text-dark border-light ticket-qty-input" data-price="{{ $type['price'] }}" data-name="{{ $type['name'] }}">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <input type="hidden" name="quantity" id="quantity" class="ticket-global-qty" value="1">
                        @else
                            {{-- LOGIC CŨ NẾU VÉ KHÔNG CÓ LOẠI --}}
                            <div class="mb-3 wizard-stage legacy-booking-selection" data-stage="3">
                                <label class="form-label fw-bold text-primary"><i class="bi bi-people-fill me-1"></i> Số lượng vé</label>
                                <input type="number" name="quantity" id="quantity" value="1" min="1" max="50"
                                    class="form-control bg-light text-dark border-light ticket-qty-input" data-price="{{ $ticket->price }}" data-name="{{ $ticket->name }}" style="width: 120px;">
                            </div>
                        @endif

                    <div class="booking-payment-card wizard-stage" data-stage="4">
                        @php $paymentChoice = old('payment_method', 'banking'); @endphp
                        <div class="form-label">Hình thức thanh toán</div>
                        <div class="pay-options">
                            <div class="pay-option">
                                <input class="btn-check" type="radio" name="payment_method" id="banking" value="banking" @checked($paymentChoice === 'banking')>
                                <label for="banking"><strong>Chuyển khoản / Mã QR</strong><small>VietQR • Duyệt tự động</small></label>
                            </div>
                            <div class="pay-option">
                                <input class="btn-check" type="radio" name="payment_method" id="cod" value="cod" @checked($paymentChoice === 'cod')>
                                <label for="cod"><strong>Thanh toán tại quầy</strong><small>Trả tiền khi đến chơi</small></label>
                            </div>
                            @auth
                            <div class="pay-option pay-option-wide">
                                <input class="btn-check" type="radio" name="payment_method" id="wallet" value="wallet" @checked($paymentChoice === 'wallet')>
                                <label for="wallet"><strong>Ví Holomia</strong><small>Số dư: <span id="user-balance-text" data-balance="{{ Auth::user()->balance }}">{{ number_format(Auth::user()->balance) }}đ</span></small></label>
                            </div>
                            @endauth
                        </div>
                        {{-- Báo lỗi nếu thiếu tiền --}}
                        <div id="wallet-error" class="text-danger small fw-bold mt-2" style="display: none;">
                            <i class="bi bi-exclamation-circle-fill me-1"></i> Số dư không đủ để thanh toán hóa đơn này!
                        </div>
                        @guest
                        <div class="small mt-2"><a href="{{ route('login') }}">Đăng nhập</a> để thanh toán bằng ví.</div>
                        @endguest

                        {{-- Thông tin chuyển khoản; mã QR thật được tạo theo mã đơn ở trang thanh toán --}}
                        <div class="vietqr-panel">
                            <div class="vietqr-icon"><i class="bi bi-qr-code"></i></div>
                            <div>
                                <div class="vietqr-brand">VIETQR • NAPAS 247</div>
                                <strong>{{ $bankOwner }}</strong>
                                <div>{{ $bankName }} - {{ $bankAccount }}</div>
                                <div>Số tiền chuyển: <b id="qr-amount">0đ</b></div>
                                <small>Mã QR và nội dung chuyển khoản hiện ở bước tiếp theo.</small>
                            </div>
                        </div>

                        <div class="mt-3 booking-note wizard-stage" data-stage="4">
                            <label class="form-label" for="note">Ghi chú (không bắt buộc)</label>
                            <textarea name="note" id="note" class="form-control" rows="1">{{ old('note') }}</textarea>
                        </div>

                        <button type="submit" class="btn w-100 booking-payment-submit">
                            {{ session('cart') && !request()->has('replace_cart_id') ? 'Thêm vào giỏ hàng' : (request()->has('replace_cart_id') ? 'Cập nhật giỏ hàng' : 'Hoàn tất đặt lịch') }}
                        </button>
                    </div>
                    </div>
                </div>
                {{-- CỘT PHẢI: TÓM TẮT TIỀN GỐC --}}
                <div class="col-lg-5">
                    <div class="card border-0 rounded-4 p-4 shadow-sm sticky-top booking-summary-card"
                        style="top: 100px; background-color: var(--bg-card);">
                        <div class="booking-summary-heading"><i class="bi bi-receipt"></i><strong>Chi tiết suất đặt</strong><span class="booking-summary-badge">{{ strtoupper($ticket->locations->first()->name ?? 'HOLOMIA') }}</span></div>
                        <h5 class="fw-bold mb-4 text-center text-primary border-bottom pb-3">TÓM TẮT VÉ
                        </h5>
                        
                        <div class="booking-summary-meta">
                            <div><small>Thời gian</small><strong id="summary-slot">Chưa chọn</strong></div>
                            <div><small>Địa điểm</small><strong id="summary-location">{{ $ticket->locations->first()->name ?? 'Chưa chọn' }}</strong></div>
                        </div>

                        <div class="d-flex align-items-center gap-3 mb-4 booking-summary-game">
                            <img src="{{ Str::startsWith($ticket->image ?? $ticket->image_url, 'http') ? ($ticket->image ?? $ticket->image_url) : asset('storage/' . ($ticket->image ?? $ticket->image_url)) }}"
                                class="rounded shadow-sm" width="70" height="70" style="object-fit: cover;">
                            <div>
                                <h5 class="mb-1 text-dark fw-bold">{{ $ticket->name }}</h5>
                                <span class="badge bg-primary bg-opacity-10 text-primary" id="display-qty">Số lượng: 0</span>
                            </div>
                        </div>

                        {{-- DANH SÁCH CHI TIẾT TỪNG LOẠI VÉ ĐƯỢC CHỌN SẼ HIỂN THỊ DƯỚI ĐÂY BẰNG JS --}}
                        <div class="booking-summary-experience">
                            <small>Trải nghiệm đã chọn</small>
                            <strong>{{ $ticket->name }}</strong>
                        </div>
                        <div id="summary-ticket-list" class="mb-3"></div>

                        {{-- Tạm tính (Tiền gốc * Số lượng) --}}
                        <div class="d-flex justify-content-between align-items-center mb-2 booking-summary-subtotal">
                            <span class="text-muted">Tạm tính (<span id="calc-qty">1</span> vé):</span>
                            {{-- CHÚ Ý: Đã thêm data-unit-price để JS lấy giá trị thực tế tính toán --}}
                            <span class="fs-5 fw-bold text-dark" id="temp-total"
                                data-unit-price="{{ $totalWeek }}">{{ number_format($totalWeek) }}đ</span>
                        </div>

                        {{-- Dòng hiển thị số tiền được giảm (Mặc định ẩn, chỉ hiện khi nhập đúng mã) --}}
                        <div class="d-flex justify-content-between align-items-center mb-3 d-none" id="discount-row">
                            <span class="text-success">Giảm giá <span id="discount-label"
                                    class="fw-bold"></span>:</span>
                            <span class="fs-5 fw-bold text-success" id="discount-amount">-0đ</span>
                        </div>

                        {{-- Tổng tiền thanh toán cuối cùng --}}
                        <div
                            class="d-flex justify-content-between align-items-center mb-3 booking-summary-grand-total">
                            <span class="fw-bold">Tổng thanh toán:</span>
                            <span class="fs-4 fw-bold"
                                id="final-total">{{ number_format($totalWeek) }}đ</span>
                        </div>

                        {{-- KHU VỰC NHẬP MÃ GIẢM GIÁ (Đã thay thế cho thẻ alert cũ) --}}
                        <div class="booking-deposit-row">
                            <span>Cọc giữ suất online (30% VietQR):</span>
                            <strong id="summary-deposit">0đ</strong>
                        </div>
                        <div class="mb-4 booking-summary-coupon">
                            <div class="input-group shadow-sm rounded-pill overflow-hidden border border-light">
                                <input type="text" id="coupon_code"
                                    class="form-control bg-white border-0"
                                    placeholder="Nhập mã giảm giá..." style="box-shadow: none;">
                                <button class="btn btn-primary fw-bold px-4" type="button" id="btn_apply_coupon">ÁP
                                    DỤNG</button>
                            </div>
                            <small id="coupon_message" class="mt-2 d-block text-center"></small>
                        </div>

                        <button type="submit"
                            class="btn btn-info w-100 py-3 fw-bold text-uppercase rounded-pill shadow booking-summary-submit">
                            Tiếp tục đến Giỏ Hàng <i class="bi bi-arrow-right-circle-fill ms-2"></i>
                        </button>

                        {{-- Thẻ ẩn để gửi mã giảm giá đã áp dụng lên server khi Submit form --}}
                        <input type="hidden" name="applied_coupon" id="hidden_coupon_code">
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        $(document).ready(function () {
            // Booking wizard: only one input stage is visible at a time.
            const stages = {
                1: $('.booking-location-step'),
                2: $('[data-stage="2"]'),
                3: $('[data-stage="3"]'),
                4: $('.booking-personal-fields, .booking-note, .booking-payment-card')
            };
            let currentStage = 1;
            [2, 3].forEach(function (stage) {
                stages[stage].append('<div class="wizard-actions"><button type="button" class="btn btn-outline-secondary wizard-back">Quay lại</button><button type="button" class="btn btn-primary wizard-next" data-next="' + (stage + 1) + '">Tiếp tục <i class="bi bi-arrow-right ms-2"></i></button></div>');
            });
            function setStage(stage) {
                currentStage = stage;
                Object.keys(stages).forEach(function (key) {
                    const visible = Number(key) === stage;
                    stages[key].toggle(visible);
                    stages[key].find('input, select, textarea').each(function () {
                        if (this.id !== 'location_id' && this.type !== 'hidden') this.disabled = !visible;
                    });
                });
                $('#location_id').prop('disabled', false);
                $('.booking-input-card').toggle(stage > 1).toggleClass('checkout-modal', stage === 4)
                    .attr(stage === 4 ? { role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'checkout-modal-title' } : { role: null, 'aria-modal': null, 'aria-labelledby': null });
                $('body').toggleClass('checkout-modal-open', stage === 4);
                if (stage === 4) {
                    $('#qr-amount').text($('#final-total').text());
                    applyPaymentRules();
                }
                $('#booking-vue').toggle(stage === 2 || stage === 3);
                $('.booking-progress-item').removeClass('active complete').each(function () {
                    const itemStage = Number($(this).data('progress'));
                    $(this).toggleClass('active', itemStage === stage).toggleClass('complete', itemStage < stage);
                });
                window.scrollTo({ top: $('.booking-progress').offset().top - 24, behavior: 'smooth' });
            }
            function selectedQuantity() {
                const synced = $('[data-vue-sync="quantity"]');
                if (synced.length) return parseInt(synced.val(), 10) || 0;
                let quantity = 0;
                $('.ticket-qty-input').each(function () { quantity += parseInt($(this).val(), 10) || 0; });
                return quantity;
            }
            function applyPaymentRules() {
                const isGroup = selectedQuantity() >= 4;
                $('#cod').prop('disabled', isGroup);
                $('#cod-warning').remove();
                if (isGroup) {
                    if ($('#cod').is(':checked')) $('#banking').prop('checked', true).trigger('change');
                    $('#cod').parent().append('<div id="cod-warning" class="text-warning small mt-1">Nhóm từ 4 người vui lòng chuyển khoản!</div>');
                }
                setTimeout(checkWalletBalance, 0);
            }
            function stageValid(stage) {
                if (stage === 1) return !!$('#location_id').val();
                if (stage === 2) return !!$('#booking_date').val() && !!$('#slot_id').val();
                if (stage === 3) return selectedQuantity() > 0;
                if (stage === 4) return ['customer_name', 'customer_phone', 'customer_email'].every(function (name) { return ($('[name="' + name + '"]').val() || '').trim() !== ''; });
                return true;
            }
            $(document).on('click', '.wizard-next', function () {
                const next = Number($(this).data('next'));
                if (!stageValid(currentStage)) { window.alert(currentStage === 1 ? 'Vui lòng chọn địa điểm.' : currentStage === 2 ? 'Vui lòng chọn ngày và khung giờ.' : currentStage === 3 ? 'Vui lòng chọn ít nhất một vé.' : 'Vui lòng nhập đủ thông tin người đặt.'); return; }
                if (next === 4 && selectedQuantity() <= 0) { window.alert('Vui lòng chọn ít nhất một vé.'); return; }
                setStage(next);
            });
            $(document).on('click', '.wizard-back', function () { setStage(currentStage === 4 ? 2 : Math.max(1, currentStage - 1)); });
            $('#booking-layout').closest('form').on('submit', function () {
                $('.booking-payment-submit').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Đang xử lý...');
            });
            $(document).on('keydown', function (e) { if (e.key === 'Escape' && currentStage === 4) setStage(2); });
            // Địa điểm đã được chọn từ bước chọn game trên trang chủ.
            setStage($('#location_id').val() ? 2 : 1);
            $('#location_id').on('change', function () {
                if ($(this).val()) $('#booking_date').trigger('change');
            });
            const formatMoney = (amount) => new Intl.NumberFormat('vi-VN').format(amount) + 'đ';

            // Chặn ngày quá khứ
            var dateObj = new Date();
            var today = dateObj.getFullYear() + '-' + String(dateObj.getMonth() + 1).padStart(2, '0') + '-' + String(dateObj.getDate()).padStart(2, '0');
            $('#booking_date').attr('min', today);

            // ✅ TỰ ĐỘNG CHỌN NGÀY HÔM NAY (NẾU CHƯA CÓ)
            if (!$('#booking_date').val()) {
                $('#booking_date').val(today);
            }

            function renderDateChoices() {
                const input = $('#booking_date');
                const list = $('<div class="date-choice-list" aria-label="Chọn ngày trải nghiệm"></div>');
                const selected = input.val();
                for (let i = 0; i < 6; i++) {
                    const date = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate() + i);
                    const value = date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
                    const day = i === 0 ? 'Hôm nay' : new Intl.DateTimeFormat('vi-VN', { weekday: 'short' }).format(date);
                    const button = $('<button type="button" class="date-choice"><small>' + day + '</small><strong>' + String(date.getDate()).padStart(2, '0') + '/' + String(date.getMonth() + 1).padStart(2, '0') + '</strong></button>');
                    button.toggleClass('selected', value === selected);
                    button.on('click', function () { input.val(value).trigger('change'); list.find('.date-choice').removeClass('selected'); button.addClass('selected'); });
                    list.append(button);
                }
                input.after(list);
            }
            renderDateChoices();

            function renderSlotChoices() {
                $('.slot-choice-list').remove();
                const list = $('<div class="slot-choice-list" aria-label="Chọn khung giờ"></div>');
                slotSelect.find('option').each(function () {
                    const option = $(this);
                    if (!option.val()) return;
                    const label = option.text().replace(/\s*\(Còn.*$/, '');
                    const available = Number(option.data('available') || 0);
                    const button = $('<button type="button" class="slot-choice"><strong>' + label.split(' - ')[0] + '</strong><small>Còn ' + available + ' chỗ</small></button>');
                    button.toggleClass('nearly', available > 0 && available <= 2).toggleClass('full', available <= 0).toggleClass('selected', option.is(':selected'));
                    button.on('click', function () { slotSelect.val(option.val()).trigger('change'); list.find('.slot-choice').removeClass('selected'); button.addClass('selected'); });
                    list.append(button);
                });
                slotSelect.after(list);
            }

            $('.ticket-qty-input').each(function () {
                const input = $(this);
                if (input.parent().hasClass('quantity-control')) return;
                const control = $('<div class="quantity-control"></div>');
                const minus = $('<button type="button" aria-label="Giảm số lượng">−</button>');
                const plus = $('<button type="button" aria-label="Tăng số lượng">+</button>');
                input.wrap(control);
                input.before(minus).after(plus);
                minus.on('click', function () { input.val(Math.max(Number(input.attr('min') || 0), Number(input.val()) - 1)).trigger('input').trigger('change'); });
                plus.on('click', function () { input.val(Math.min(Number(input.attr('max') || 50), Number(input.val()) + 1)).trigger('input').trigger('change'); });
            });

// ✅ TỰ ĐỘNG LOAD SLOT GIỜ GẦN NHẤT HOẶC ĐÃ LƯU
var ticket_id = $('input[name="ticket_id"]').val();
var slotSelect = $('#slot_id');
var selectedDate = $('#booking_date').val() || today;
var preselectedSlotId = slotSelect.data('selected');

slotSelect.html('<option value="">Đang tải khung giờ...</option>');
slotSelect.prop('disabled', true);

$.ajax({
    url: '/api/get-slots',
    data: { ticket_id: ticket_id, date: selectedDate, location_id: $('#location_id').val() },
    success: function (slots) {
        slotSelect.prop('disabled', false);
        slotSelect.empty();

        if (!slots || slots.length === 0) {
            slotSelect.html('<option value="">Chưa có lịch hôm nay!</option>');
            return;
        }

        var now = new Date();
        var currentMinutes = now.getHours() * 60 + now.getMinutes();

        var bestIndex = -1;
        var bestDiff = Infinity;
        var validSlotsCount = 0;

        try {
           $.each(slots, function (i, slot) {
                if (!slot || !slot.label) return;

                var parts = slot.label.split(' - ')[0].split(':');
                var slotMinutes = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
                var diff = slotMinutes - currentMinutes;

                if (diff > 0 && diff < bestDiff) {
                    bestDiff = diff;
                    bestIndex = validSlotsCount;
                }

                slotSelect.append(
                    '<option value="' + slot.id + '" data-available="' + slot.available + '">' +
                    slot.label + ' (Còn ' + slot.available + ' thiết bị)</option>'
                );
                validSlotsCount++;
            });
       

            if (validSlotsCount === 0) {
                slotSelect.html('<option value="">Chưa có lịch ngày này!</option>');
                return;
            }

            // ✅ TỰ ĐỘNG CHỌN SLOT ĐÃ LƯU HOẶC GẦN NHẤT
            if (preselectedSlotId && slotSelect.find('option[value="' + preselectedSlotId + '"]').length > 0) {
                slotSelect.val(preselectedSlotId);
            } else if (selectedDate === today && bestIndex !== -1) {
                slotSelect.find('option').eq(bestIndex).prop('selected', true);
            } else if (validSlotsCount > 0) {
                slotSelect.find('option').eq(0).prop('selected', true);
            }
        } catch (e) {
            console.error('Lỗi phân tích thời gian:', e);
            slotSelect.html('<option value="">Lỗi tải khung giờ!</option>');
        }

        renderSlotChoices();
        updateSummary();
    },
    error: function () {
        slotSelect.html('<option value="">Lỗi tải khung giờ!</option>');
    }
});

updateSummary();
            // ==========================================
            // HÀM 1: CẬP NHẬT GIAO DIỆN & TÍNH TIỀN GỐC
            // ==========================================
            function updateSummary() {
                var dateVal = $('#booking_date').val();
                var surchargeRate = parseFloat($('#price-data').data('surcharge')) || 0;
                var isWeekend = false;
                
                if (dateVal) {
                    var dayOfWeek = new Date(dateVal).getUTCDay();
                    isWeekend = (dayOfWeek === 0 || dayOfWeek === 6);
                }

                var totalQty = 0;
                var totalPrice = 0;
                var summaryHtml = '';

                // Duyệt qua tất cả các input số lượng
                $('.ticket-qty-input').each(function() {
                    var qty = parseInt($(this).val()) || 0;
                    if (qty > 0) {
                        totalQty += qty;
                        var basePrice = parseFloat($(this).data('price'));
                        var name = $(this).data('name');
                        
                        var currentPrice = basePrice;
                        if (isWeekend) {
                            currentPrice += basePrice * surchargeRate; // surchargeRate là hệ số (0.2 = 20%)
                        }
                        
                        var subtotal = currentPrice * qty;
                        totalPrice += subtotal;

                        summaryHtml += `
                            <div class="d-flex justify-content-between align-items-center mb-2 small border-bottom border-light pb-2">
                                <span class="text-muted"><i class="bi bi-check-circle-fill text-primary me-1"></i> ${name} (x${qty}) <\n></span>
                                <span class="text-dark fw-bold">${formatMoney(subtotal)}</span>
                            </div>
                        `;
                    }
                });

                // Cập nhật input hidden cho quantity tổng (nếu Form yêu cầu submit quantity chung)
                if ($('#quantity').hasClass('ticket-global-qty')) {
                    $('#quantity').val(totalQty);
                }

                // Cập nhật text hiển thị số lượng
                $('#display-qty').text('Số lượng: ' + totalQty);
                $('#calc-qty').text(totalQty);
                $('#summary-ticket-list').html(summaryHtml);
                $('#summary-location').text($('#location_id option:selected').text().trim() || 'Chưa chọn');
                $('#summary-slot').text($('#slot_id option:selected').text().replace(/\s*\(Còn.*$/, '').trim() || 'Chưa chọn');

                if (isWeekend) {
                    $('#date-message').html('<span class="text-warning fw-bold">Giá CUỐI TUẦN (Phụ thu +' + Math.round(surchargeRate * 100) + '%)</span>');
                } else if (dateVal) {
                    $('#date-message').html('<span class="text-success fw-bold">Giá NGÀY THƯỜNG</span>');
                }

                // Tính TỔNG TẠM TÍNH (Chưa giảm giá) và lưu vào data-total để Coupon lấy
                $('#temp-total').text(formatMoney(totalPrice)).data('total', totalPrice);

                // Xử lý khóa phương thức thanh toán
                if (totalQty >= 4) {
                    $('#cod').prop('disabled', true);
                    $('#banking').prop('checked', true);
                    if ($('#cod-warning').length === 0) {
                        $('#cod').parent().append('<div id="cod-warning" class="text-warning small mt-1">Nhóm >= 4 người vui lòng chuyển khoản!</div>');
                    }
                } else {
                    $('#cod').prop('disabled', false);
                    $('#cod-warning').remove();
                }

                // KIỂM TRA MÃ GIẢM GIÁ
                let appliedCode = $('#hidden_coupon_code').val();
                if (appliedCode) {
                    // Nếu đang có mã, gọi hàm API để tính lại tiền giảm dựa trên Tổng tiền mới
                    applyCoupon(appliedCode, totalPrice);
                } else {
                    // Nếu không có mã, Tổng cuối = Tạm tính
                    $('#discount-row').addClass('d-none');
                    $('#final-total').text(formatMoney(totalPrice));
                }
            }

            // ==========================================
            // HÀM 2: GỌI API KIỂM TRA & TÍNH MÃ GIẢM GIÁ
            // ==========================================
            function applyCoupon(code, totalAmount) {
    $.ajax({
        // 1. Sử dụng hàm route của Laravel để tự động điền đúng đường dẫn
        url: '{{ route("check.coupon") }}', 
        method: 'POST',
        data: {
            // 2. Phải có token này để Laravel không chặn yêu cầu (Lỗi 419)
            _token: '{{ csrf_token() }}', 
            code: code,
            total_amount: totalAmount
        },

        beforeSend: function() {
            $('#btn_apply_coupon').prop('disabled', true)
                .html('<span class="spinner-border spinner-border-sm me-1"></span>Đang kiểm tra...');
        },
        complete: function() {
            $('#btn_apply_coupon').prop('disabled', false).html('ÁP');
        },

        success: function(response) {
            if (response.status === 'success') {
                $('#hidden_coupon_code').val(code);
                $('#coupon_message').removeClass('text-danger').addClass('text-success')
                                     .html('<i class="bi bi-check-circle-fill"></i> ' + response.message);
                
                $('#discount-row').removeClass('d-none');
                $('#discount-amount').text('-' + formatMoney(response.discount));
                $('#final-total').text(formatMoney(response.new_total));
            } else {
                $('#hidden_coupon_code').val('');
                $('#coupon_message').removeClass('text-success').addClass('text-danger')
                                     .html('<i class="bi bi-x-circle-fill"></i> ' + response.message);
                $('#discount-row').addClass('d-none');
                $('#final-total').text(formatMoney(totalAmount));
            }
        },
        error: function(xhr) {
            // 3. Log lỗi ra console để bạn dễ debug nếu vẫn lỗi
            console.error(xhr.responseText);
            alert('Lỗi kết nối máy chủ, vui lòng kiểm tra lại Route trong web.php');
        }
    });
}

            // VALIDATE SLOT CAPACITY 
            function enforceSlotCapacity() {
                var selectedSlot = $('#slot_id').find(':selected');
                if (selectedSlot.length > 0 && selectedSlot.data('available') !== undefined) {
                    var maxAvail = parseInt(selectedSlot.data('available'));
                    var totalQty = 0;
                    var $inputs = $('.ticket-qty-input');
                    
                    // Gán max attribute cho từng ô
                    $inputs.attr('max', maxAvail);

                    $inputs.each(function() {
                        totalQty += parseInt($(this).val()) || 0;
                    });
                    
                    if (totalQty > maxAvail) {
                        if (maxAvail === 0) {
                            $inputs.val(0);
                        } else {
                            // Tự động giản lược số lượng từ dưới lên
                            for (let i = $inputs.length - 1; i >= 0; i--) {
                                let $inp = $($inputs[i]);
                                let val = parseInt($inp.val()) || 0;
                                if (totalQty > maxAvail && val > 0) {
                                    let reduce = Math.min(val, totalQty - maxAvail);
                                    $inp.val(val - reduce);
                                    totalQty -= reduce;
                                }
                            }
                        }
                        
                        $('#capacity-warning').remove();
                        $('#quantity').closest('.mb-3, .mb-4').append('<div id="capacity-warning" class="text-danger small fw-bold mt-2"><i class="bi bi-exclamation-triangle-fill me-1"></i> Số lượng đã tự động điều chỉnh vì khung giờ này chỉ còn '+maxAvail+' suất!</div>');
                        setTimeout(function() { $('#capacity-warning').fadeOut(1000, function(){ $(this).remove(); }); }, 4500);
                    }
                }
            }

            // LẮNG NGHE SỰ KIỆN TĂNG/GIẢM SỐ LƯỢNG
            $('.ticket-qty-input').on('input change', function() {
                enforceSlotCapacity();
                updateSummary();
            });
            $('#slot_id').on('change', enforceSlotCapacity);

        // ==========================================
            // HÀM 4: KIỂM TRA TIỀN VÍ LIÊN TỤC
            // ==========================================
            function checkWalletBalance() {
                let userBalance = parseFloat($('#user-balance-text').data('balance')) || 0;
                
                // Lấy tổng tiền cuối cùng đang hiển thị trên màn hình (Bỏ chữ đ và dấu phẩy)
                let totalStr = $('#final-total').text().replace(/\./g, '').replace('đ', '');
                let finalTotalToPay = parseInt(totalStr) || 0;
                
                if ($('#wallet').is(':checked')) {
                    if (userBalance < finalTotalToPay) {
                        $('#wallet-error').slideDown();
                        $('button[type="submit"]').prop('disabled', true);
                    } else {
                        $('#wallet-error').slideUp();
                        $('button[type="submit"]').prop('disabled', false);
                    }
                } else {
                    $('#wallet-error').slideUp();
                    $('button[type="submit"]').prop('disabled', false); // Mở khóa nếu chọn COD/Bank
                }
            }

            // ==========================================
            // HÀM 5: HIỆU ỨNG CHẠY VIỀN XANH CHO PHƯƠNG THỨC THANH TOÁN
            // ==========================================
            function updatePaymentStyle() {
                // 1. Reset tất cả các ô về sáng trắng (mặc định)
                $('.payment-box').removeClass('border-primary bg-primary bg-opacity-10')
                                 .addClass('border-light bg-white');
                
                // 2. Tóm cái ô đang được tích chọn (checked), đổi viền và nền sang xanh
                $('input[name="payment_method"]:checked').closest('.payment-box')
                                 .removeClass('border-light bg-white')
                                 .addClass('border-primary bg-primary bg-opacity-10');
            }

            // Gọi hàm khi khách bấm đổi phương thức thanh toán
            $('input[name="payment_method"]').change(checkWalletBalance);
            
            // Tự động kiểm tra lại khi khách đổi số lượng vé hoặc nhập mã giảm giá
            // Dùng setTimeout để đợi hệ thống tính xong Tổng tiền rồi mới kiểm tra Ví
            $('.ticket-qty-input, #booking_date, #btn_apply_coupon').on('change input click', function() {
                setTimeout(checkWalletBalance, 500); 
            });

            // BẮT SỰ KIỆN CLICK NÚT "ÁP DỤNG"
            $('#btn_apply_coupon').click(function() {
                let code = $('#coupon_code').val().trim();
                if(code === '') {
                    $('#hidden_coupon_code').val('');
                    $('#coupon_message').text('');
                    updateSummary(); // Xóa mã thì tính lại tiền gốc
                    return;
                }

                // Lấy giá trị Tạm tính hiện tại để gửi lên server
                var subTotal = parseFloat($('#temp-total').data('total')) || 0;
                applyCoupon(code, subTotal);
            });

            // ==========================================
            // HÀM 3: AJAX CHỌN NGÀY -> LOAD KHUNG GIỜ
            // ==========================================
            $('#booking_date').on('change', function () {
                updateSummary(); // Gọi hàm tính tiền lại (vì giá có thể đổi do khác ngày cuối tuần)
                var date = $(this).val();
                var ticket_id = $('input[name="ticket_id"]').val();
                var slotSelect = $('#slot_id');

                slotSelect.html('<option value="">Đang tải khung giờ...</option>');

                slotSelect.prop('disabled', true);
                $.ajax({
                    url: '/api/get-slots',
                    data: { ticket_id: ticket_id, date: date, location_id: $('#location_id').val() },
                    success: function (slots) {
                        slotSelect.prop('disabled', false);
                        slotSelect.empty();
                        if (slots.length === 0) {
                            slotSelect.html('<option value="">Chưa có lịch giờ này!</option>');
                        } else {
                            $.each(slots, function (i, slot) {
                                  slotSelect.append('<option value="' + slot.id + '" data-available="' + slot.available + '">' + slot.label + ' (Còn ' + slot.available + ' thiết bị)</option>');
                            });
                        }
                        renderSlotChoices();
                        enforceSlotCapacity();
                    },
                    error: function () {
                        slotSelect.prop('disabled', false);
                        slotSelect.html('<option value="">Lỗi tải khung giờ</option>');
                    }
                });
            });

            // Khởi chạy tính toán ngay khi vừa load trang
            updateSummary();
        });

        // SCRIPT HIỆU ỨNG VIỀN XANH CHO PHƯƠNG THỨC THANH TOÁN 
        $(document).ready(function() {
            // Hàm xử lý đổi màu
            function updatePaymentStyle() {
                // 1. Reset tất cả các ô .form-check về mặc định
                $('input[name="payment_method"]').closest('.form-check')
                    .removeClass('border-primary bg-primary bg-opacity-10')
                    .addClass('border-light bg-white');
                    
                // 2. Tìm ô đang được tích chọn (checked) và cho nó phát sáng màu xanh
                $('input[name="payment_method"]:checked').closest('.form-check')
                    .removeClass('border-light bg-white')
                    .addClass('border-primary bg-primary bg-opacity-10');
            }

            // Lắng nghe mọi hành động click vào nút thanh toán
            $(document).on('change', 'input[name="payment_method"]', function() {
                updatePaymentStyle(); // Chạy hiệu ứng đổi màu
                
                // Chạy luôn hàm kiểm tra số dư ví (nếu bạn đã cài ở bước trước)
                if (typeof checkWalletBalance === 'function') {
                    checkWalletBalance();
                }
            });

            // Delay 0.1s khi vừa vào trang để đảm bảo code chạy mượt mà bôi xanh ô mặc định
            setTimeout(updatePaymentStyle, 100);
        });
    </script>
    @include('partials.footer')
</body>

</html>
