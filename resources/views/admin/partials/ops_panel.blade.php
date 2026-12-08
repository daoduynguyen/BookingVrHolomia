<section class="ops-panel mb-4">
    @foreach(['success' => 'success', 'error' => 'danger'] as $key => $type)
        @if(session($key))
            <div class="alert alert-{{ $type }}">{{ session($key) }}</div>
        @endif
    @endforeach
    <div id="ops-live" data-url="{{ route('admin.dashboard.live', ['location_id' => $ops['location']->id]) }}">
        @include('admin.partials.ops_live')
    </div>
    <div id="ops-stale" class="small ops-amber mt-2 d-none">Không làm mới được dữ liệu. Hãy tải lại trang.</div>
</section>

<div class="modal fade" id="handoverModal" tabindex="-1" aria-labelledby="handoverTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.dashboard.handover') }}" class="modal-content ops-modal"
            onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <input type="hidden" name="location_id" value="{{ $ops['location']->id }}">
            <div class="modal-header">
                <h5 class="modal-title" id="handoverTitle"><i class="bi bi-clipboard-check ops-amber me-2"></i>Biên Bản Chốt Ca Vận Hành</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                @if($opsLocations->count() > 1)
                    <label class="ops-label mb-1" for="ops-location">Cơ sở chốt ca</label>
                    <select id="ops-location" class="form-select form-select-sm mb-3" data-url="{{ route('admin.dashboard') }}">
                        @foreach($opsLocations as $item)
                            <option value="{{ $item->id }}" @selected($item->id === $ops['location']->id)>{{ $item->name }}</option>
                        @endforeach
                    </select>
                @endif
                <div class="ops-summary" id="ops-modal-summary"></div>

                <label class="ops-label mt-3 mb-1" for="receiver_id">Nhân sự nhận ca</label>
                <select name="receiver_id" id="receiver_id" class="form-select form-select-sm">
                    <option value="">-- Chưa chỉ định --</option>
                    @foreach($opsStaff as $staff)
                        <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                    @endforeach
                </select>

                <label class="ops-label mt-3 mb-1" for="handover_note">Nội dung bàn giao</label>
                <textarea name="note" id="handover_note" class="form-control form-control-sm" rows="2" maxlength="500" placeholder="Tiền lẻ, thiết bị lỗi, khách chờ..."></textarea>

                <button type="submit" class="ops-btn ops-btn-cyan mt-3"><i class="bi bi-send me-1"></i> Gửi báo cáo chốt ca qua Telegram Bot</button>

                @if($ops['shift'] && $ops['location']->slug)
                    <a class="d-block text-center small mt-2" href="{{ route('pos.shift.close.form', $ops['location']->slug) }}">Đếm tiền và đóng ca tại POS</a>
                @endif

                @if($opsHistory->count())
                    <div class="ops-label mt-3 mb-1">Bàn giao gần đây</div>
                    @foreach($opsHistory as $log)
                        <div class="ops-sub">
                            {{ $log->created_at->format('H:i d/m') }} • {{ $log->admin->name ?? '?' }} → {{ $log->details['receiver'] ?? 'chưa chỉ định' }}
                            @if(!empty($log->details['note'])) • {{ $log->details['note'] }} @endif
                            @if(empty($log->details['telegram_sent'])) <span class="ops-amber">(chưa gửi được)</span> @endif
                        </div>
                    @endforeach
                @endif
            </div>
        </form>
    </div>
</div>

<style>
    .ops-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 1rem 1.25rem; color: #1f2937; box-shadow: 0 .125rem .5rem rgba(15, 23, 42, .06); }
    .ops-label { display: flex; justify-content: space-between; color: #6b7280; font-size: .8rem; }
    .ops-title { color: #111827; font-weight: 700; }
    .ops-sub { color: #6b7280; font-size: .78rem; }
    .ops-cyan { color: #0e7490 !important; }
    .ops-green { color: #047857 !important; }
    .ops-amber { color: #b45309 !important; }
    .ops-handover { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
    .ops-handover-icon { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: #fef3c7; color: #b45309; font-size: 1.3rem; }
    .ops-btn { width: 100%; border: 0; border-radius: 10px; padding: .6rem 1.25rem; font-size: .8rem; font-weight: 700; color: #07111f; }
    .ops-handover-btn { width: auto; }
    .ops-btn-amber { background: #f59e0b; }
    .ops-btn-cyan { background: #0dcaf0; }
    .ops-btn:disabled { opacity: .5; }
    .ops-map { padding: 1.25rem; }
    .ops-map-head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .5rem; margin-bottom: 1rem; }
    .ops-map-head h6 { margin: 0; color: #111827; font-weight: 700; }
    .ops-range { color: #6b7280; font-family: monospace; font-size: .75rem; }
    .ops-row { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 1rem; align-items: center; margin-bottom: .75rem; }
    .ops-row-name { min-width: 0; }
    .ops-row-name strong { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .8rem; }
    .ops-row-name strong::before { content: ''; display: inline-block; width: 8px; height: 8px; margin-right: .4rem; border-radius: 50%; background: currentColor; }
    .ops-row-name small { display: block; padding-left: calc(8px + .4rem); color: #6b7280; font-size: .7rem; }
    .ops-track { position: relative; display: flex; gap: .4rem; overflow-x: auto; padding: .35rem; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px; scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
    .ops-segment { flex: 1 0 auto; flex-basis: 0; min-width: 112px; min-height: 48px; display: flex; flex-direction: column; justify-content: center; border: 1px solid transparent; border-radius: 6px; padding: .35rem .6rem; font-size: .72rem; font-weight: 600; }
    .ops-segment span { overflow-wrap: anywhere; }
    .ops-segment.is-free { align-items: center; font-weight: 400; }
    .ops-segment.is-booked, .ops-segment.is-playing { min-width: 200px; }
    .ops-segment.is-free, .ops-legend i.is-free { background: #eef2f7; border-color: #e2e8f0; color: #475569; }
    .ops-segment.is-booked, .ops-legend i.is-booked { background: #d1fae5; border-color: #34d399; color: #065f46; }
    .ops-segment.is-playing, .ops-legend i.is-playing { background: #cffafe; border-color: #06b6d4; color: #155e75; }
    .ops-segment.is-past { opacity: .5; }
    .ops-segment.is-now { box-shadow: inset 0 -3px 0 #f59e0b; }
    .ops-legend { display: flex; gap: 1rem; color: #6b7280; font-size: .72rem; }
    .ops-legend i { display: inline-block; width: 10px; height: 10px; border: 1px solid; border-radius: 3px; margin-right: .3rem; }
    .ops-modal { background: #fff !important; color: #1f2937; border: 0; border-radius: 16px; }
    .ops-modal .modal-title { color: #111827; font-size: 1.05rem; font-weight: 700; }
    .ops-modal .form-select, .ops-modal .form-control { background-color: #fff !important; color: #111827 !important; border-color: #d1d5db !important; }
    .ops-summary { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 12px; padding: .75rem; font-size: .8rem; }
    .ops-summary > div { display: flex; justify-content: space-between; gap: 1rem; padding: .2rem 0; color: #6b7280; }
    .ops-summary b { color: #111827; }
    .ops-summary .ops-total { border-top: 1px solid #e5e7eb; margin-top: .35rem; padding-top: .55rem; color: #111827; font-weight: 700; font-size: .95rem; }
    @media (max-width: 767.98px) { .ops-row { grid-template-columns: 1fr; gap: .25rem; } .ops-handover-btn { width: 100%; } }
</style>

<script>
    (function () {
        const live = document.getElementById('ops-live');
        const stale = document.getElementById('ops-stale');
        const copySummary = () => {
            document.getElementById('ops-modal-summary').innerHTML = document.getElementById('ops-summary').innerHTML;
        };
        copySummary();

        // Đổi cơ sở trong cửa sổ chốt ca: tải lại số liệu rồi mở lại cửa sổ
        document.getElementById('ops-location')?.addEventListener('change', event => {
            window.location = `${event.target.dataset.url}?location_id=${event.target.value}&handover=1`;
        });
        if (new URLSearchParams(window.location.search).has('handover')) {
            window.addEventListener('load', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('handoverModal')).show());
        }

        // Khi dải giờ dài hơn màn hình thì cuộn tới khoảng hiện tại
        live.querySelectorAll('.ops-track').forEach(track => {
            const current = track.querySelector('.ops-segment:not(.is-past)');
            if (current) track.scrollLeft = current.offsetLeft - 6;
        });

        setInterval(async () => {
            if (document.hidden) return;
            try {
                const response = await fetch(live.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                // Hết phiên đăng nhập sẽ bị chuyển hướng, không chèn trang đăng nhập vào dashboard
                if (!response.ok || response.redirected) throw new Error();
                const html = await response.text();
                // Giữ nguyên vị trí cuộn người dùng đang xem
                const positions = [...live.querySelectorAll('.ops-track')].map(track => track.scrollLeft);
                live.innerHTML = html;
                live.querySelectorAll('.ops-track').forEach((track, i) => { track.scrollLeft = positions[i] ?? 0; });
                copySummary();
                stale.classList.add('d-none');
            } catch (e) {
                stale.classList.remove('d-none');
            }
        }, 30000);
    })();
</script>
