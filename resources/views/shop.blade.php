@php
    $locale     = app()->getLocale();
    $langConfig = config('i18n.supported.' . $locale, config('i18n.supported.vi'));
@endphp
<!DOCTYPE html>
<html lang="{{ $langConfig['html_lang'] }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('shop.page_title') }}</title>
    <meta name="description" content="{{ __('shop.meta_description') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">

    <link href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family={{ $langConfig['font'] }}&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <style> body { font-family: {!! $langConfig['font_family'] !!}; } </style>
    {{-- Thêm SweetAlert2 để thông báo đẹp --}}
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <style>
        /* CSS cho nút tim */
        .btn-wishlist {
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.9);
            border: none;
            transition: all 0.2s;
        }

        .btn-wishlist:hover {
            transform: scale(1.1);
            background: white;
        }
    </style>
</head>

<body class="bg-light text-dark holomia-home">

    @include('partials.navbar')

    {{-- Mini Hero Banner --}}
    <div class="container-fluid p-0 mb-5">
        <div class="position-relative d-flex align-items-center justify-content-center"
            style="height: 300px; margin-bottom: 60px;
                    background: url('https://images.unsplash.com/photo-1593508512255-86ab42a8e620?q=80&w=2000&auto=format&fit=crop') center/bottom no-repeat fixed; background-size: cover;">

            <div class="position-absolute top-0 start-0 w-100 h-100 bg-black opacity-50"></div>

            <div class="container position-relative text-center text-white" style="z-index: 1;">
                <h1 class="display-4 fw-bold text-uppercase mb-2 text-shadow" style="letter-spacing: 2px;" data-aos="fade-down" data-aos-duration="1000">
                    <i class="bi bi-shop text-info"></i> {{ __('shop.shop_title') }}
                </h1>
                <p class="lead text-light opacity-75" data-aos="fade-up" data-aos-delay="200">{{ __('shop.total_games', ['count' => $tickets->total()]) }}</p>
            </div>
        </div>
    </div>

    <!-- THANH TÌM KIẾM NỔI -->
    @include('partials.search_bar')

    <div class="container pb-5" id="list-games">
        <section class="featured-picker">
            <form action="{{ route('ticket.shop') }}#list-games" method="GET">
                @if(request('keyword'))
                    <input type="hidden" name="keyword" value="{{ request('keyword') }}">
                @endif
                {{-- Đứng trước các nút lọc để nút được bấm ghi đè giá trị này --}}
                <input type="hidden" name="category" value="{{ request('category') }}">

                <div class="featured-picker-heading">
                    <span class="booking-step-number">1</span>
                    <div>
                        <h2 class="text-white fw-bold mb-1">{{ __('shop.picker_title') }}</h2>
                        <p class="text-secondary mb-0">{{ __('shop.picker_hint') }}</p>
                    </div>
                    <div class="featured-filters" aria-label="{{ __('shop.filter_category') }}">
                        <button type="submit" name="category" value="" class="{{ request('category') ? '' : 'active' }}">{{ __('shop.all_categories') }}</button>
                        @foreach($categories as $category)
                            <button type="submit" name="category" value="{{ $category->id }}" class="{{ request('category') == $category->id ? 'active' : '' }}">{{ $category->name }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="featured-location-picker">
                    <label for="featured-location"><i class="bi bi-geo-alt-fill me-1"></i> {{ __('shop.filter_location') }}</label>
                    <select id="featured-location" name="location_id" class="form-select" onchange="this.form.submit()">
                        <option value="">{{ __('shop.all_locations') }}</option>
                        @foreach($globalLocations as $location)
                            <option value="{{ $location->id }}" @selected(request('location_id') == $location->id)>
                                {{ $location->name }}{{ $location->address ? ' · ' . $location->address : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </form>

            <div class="row g-4 featured-game-grid">
                @foreach($tickets as $index => $ticket)
                    <div class="col-12 col-sm-6 col-lg-4 col-xxl-3" data-aos="fade-up" data-aos-delay="{{ ($index % 4) * 100 }}">
                        <div class="card h-100 card-game featured-game-card overflow-hidden rounded-4 border-0 {{ $ticket->status == 'maintenance' ? 'card-maintenance' : '' }}"
                            data-ticket-url="{{ route('booking.form', array_filter(['id' => $ticket->id, 'location_id' => request('location_id')])) }}"
                            @if($ticket->status != 'maintenance') role="link" tabindex="0" @endif>

                            <div class="position-relative">
                                <img src="{{ $ticket->image_url ?? 'https://via.placeholder.com/640x480' }}"
                                    class="card-img-top" alt="{{ $ticket->name }}" style="height: 180px; object-fit: cover;">

                                @if($ticket->status == 'maintenance')
                                    <div class="maintenance-overlay">{{ __('shop.maintenance') }}</div>
                                @endif

                                <a href="{{ route('ticket.reviews', $ticket->id) }}"
                                    class="position-absolute top-0 end-0 m-3 badge bg-warning text-dark shadow rounded-pill px-3 py-2 text-decoration-none">
                                    <i class="bi bi-star-fill text-dark"></i> {{ $ticket->avg_rating }}
                                </a>

                                {{-- NÚT THẢ TIM góc trên trái --}}
                                <button type="button"
                                    class="btn btn-light rounded-circle position-absolute top-0 start-0 m-3 shadow-sm btn-wishlist btn-toggle-wishlist-global"
                                    data-id="{{ $ticket->id }}" title="Thêm vào yêu thích">
                                    @if(Auth::check() && Auth::user()->favorites->contains($ticket->id))
                                        <i class="bi bi-heart-fill text-danger fs-5"></i>
                                    @else
                                        <i class="bi bi-heart text-danger fs-5"></i>
                                    @endif
                                </button>
                            </div>

                            <div class="card-body d-flex flex-column p-3">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill">{{ $ticket->category->name }}</span>
                                    <small class="text-muted fw-bold" style="font-size: 0.8rem;">
                                        <i class="bi bi-person-check-fill text-secondary"></i>
                                        {{ number_format($ticket->play_count) }} {{ __('shop.plays') }}
                                    </small>
                                </div>

                                <h5 class="card-title fw-bold mb-2 text-truncate" title="{{ $ticket->name }}">{{ $ticket->name }}</h5>

                                <p class="small text-secondary mb-3">{{ Str::limit(strip_tags($ticket->description ?? __('shop.default_desc')), 110) }}</p>

                                <div class="mt-auto pt-3 border-top border-light">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="small text-muted fw-medium">{{ __('shop.price_from') }}</span>
                                        <span class="fw-bold text-primary fs-5">{{ number_format($ticket->price) }}đ</span>
                                    </div>
                                </div>

                                @if($ticket->status == 'maintenance')
                                    <button class="btn btn-secondary w-100" disabled>{{ __('shop.maintenance') }}</button>
                                @else
                                    <div class="d-flex gap-2">
                                        <a href="{{ route('ticket.show', $ticket->id) }}" class="btn btn-outline-primary btn-sm flex-grow-1">
                                            <i class="bi bi-eye me-1"></i> {{ __('shop.view_info') }}
                                        </a>
                                        <a href="{{ route('cart.add', $ticket->id) }}" class="btn btn-outline-primary btn-sm px-3" title="{{ __('shop.add_to_cart') }}" aria-label="{{ __('shop.add_to_cart') }}">
                                            <i class="bi bi-cart-plus"></i>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($tickets->isEmpty())
                <p class="text-secondary text-center py-4 mb-0">{{ __('shop.no_results') }}</p>
            @endif
        </section>

        <div class="d-flex justify-content-center mt-5">
            {{ $tickets->links('pagination::bootstrap-5') }}
        </div>

    </div>

    @include('partials.footer')

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({ once: true, duration: 800, offset: 50 });

        // Bấm vào thẻ để đặt vé (giống trang chủ); các nút bên trong thẻ giữ chức năng riêng
        document.querySelectorAll('.featured-game-card[role="link"]').forEach(card => {
            const open = event => {
                if (!event.target.closest('a, button')) window.location.href = card.dataset.ticketUrl;
            };
            card.addEventListener('click', open);
            card.addEventListener('keydown', event => { if (event.key === 'Enter') open(event); });
        });

        // Script tọa độ ánh sáng Card Glow
        document.querySelectorAll('.card-game').forEach(card => {
            card.addEventListener('mousemove', e => {
                const rect = card.getBoundingClientRect();
                const x = e.clientX - rect.left;
                const y = e.clientY - rect.top;
                card.style.setProperty('--mouse-x', `${x}px`);
                card.style.setProperty('--mouse-y', `${y}px`);
            });
        });
    </script>

    {{-- [SCRIPT XỬ LÝ AJAX THẢ TIM] --}}
    <script>
        $(document).ready(function () {
            $('.btn-toggle-wishlist-global').click(function (e) {
                e.preventDefault();

                // Kiểm tra xem đã đăng nhập chưa (Nếu chưa thì báo lỗi)
                @if(!Auth::check())
                    Swal.fire({
                        icon: 'warning',
                        title: '{{ __("shop.not_logged_in") ?? "Chưa đăng nhập" }}',
                        text: '{{ __("shop.login_to_save_favorite") ?? "Vui lòng đăng nhập để lưu danh sách yêu thích!" }}',
                        confirmButtonText: '{{ __("shop.login_now") ?? "Đăng nhập ngay" }}',
                        confirmButtonColor: '#0dcaf0',
                        background: '#212529',
                        color: '#fff'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = "{{ route('login') }}";
                        }
                    });
                    return;
                @endif

                let btn = $(this);
                let icon = btn.find('i');
                let id = btn.data('id');

                $.ajax({
                    url: '/wishlist/toggle/' + id,
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}'
                    },

                    beforeSend: function () {
                        btn.prop('disabled', true).css('opacity', '0.6');
                    },
                    complete: function () {
                        btn.prop('disabled', false).css('opacity', '1');
                    },

                    success: function (response) {
                        if (response.is_favorited) {
                            // Đổi thành tim đỏ
                            icon.removeClass('bi-heart').addClass('bi-heart-fill');

                            // Hiệu ứng Toast thông báo
                            const Toast = Swal.mixin({
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 2000,
                                background: '#212529',
                                color: '#fff'
                            });
                            Toast.fire({ icon: 'success', title: '{{ __("shop.added_to_favorite") ?? "Đã thêm vào yêu thích" }}' });
                        } else {
                            // Đổi về tim rỗng
                            icon.removeClass('bi-heart-fill').addClass('bi-heart');

                            const Toast = Swal.mixin({
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 2000,
                                background: '#212529',
                                color: '#fff'
                            });
                            Toast.fire({ icon: 'info', title: '{{ __("shop.removed_from_favorite") ?? "Đã xóa khỏi yêu thích" }}' });
                        }
                    },
                    error: function (xhr) {
                        if (xhr.status === 401 || xhr.status === 419) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Phiên đăng nhập hết hạn',
                                text: 'Vui lòng đăng nhập lại.',
                                confirmButtonText: 'Đăng nhập',
                                confirmButtonColor: '#0dcaf0',
                                background: '#212529',
                                color: '#fff'
                            }).then((r) => { if (r.isConfirmed) window.location.href = "{{ route('login') }}"; });
                        } else {
                            alert('Có lỗi xảy ra, vui lòng thử lại!');
                        }
                    }
                });
            });
        });
    </script>
</body>

</html>