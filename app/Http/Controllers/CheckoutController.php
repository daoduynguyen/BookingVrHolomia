<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Coupon;
use App\Models\PosDevice;
use App\Models\Ticket;
use App\Models\TimeSlot;
use App\Services\QrTicketService;
use App\Mail\OrderStatusMail;
use App\Mail\BookingConfirmedMail;
use App\Jobs\SendTelegramNotification;
use App\Services\LoyaltyService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class CheckoutController extends Controller
{
    // 1. Hiển thị Form nhập thông tin
    public function bookingForm($id)
    {
        $ticket = Ticket::findOrFail($id);

        // Không cho đặt vé đã bị ẩn/ngừng hoạt động
        if ($ticket->status !== 'active') {
            return redirect()->route('ticket.shop')
                ->with('error', __('messages.ticket_unavailable'));
        }

        $surchargeStr = \App\Models\Setting::where('key', 'weekend_surcharge_percentage')->value('value') ?? '0';
        $surchargeRate = (int) $surchargeStr / 100;

        $totalWeek = $ticket->price;
        $customerInfo = session('customer_info', []);
        $lastBookingDate = session('last_booking_date');
        $lastSlotId = session('last_slot_id');

        return view('checkout.index', [
            'totalWeek' => $totalWeek,
            'surchargeRate' => $surchargeRate,
            'ticket_id' => $id,
            'ticket' => $ticket,
            'customerInfo' => $customerInfo,
            'lastBookingDate' => $lastBookingDate,
            'lastSlotId' => $lastSlotId,
        ] + $this->bankSettings());
    }

    // Tài khoản nhận chuyển khoản, dùng chung cho form đặt vé và trang QR
    private function bankSettings(): array
    {
        $settings = \App\Models\Setting::whereIn('key', ['bank_bin', 'bank_account', 'bank_name', 'bank_owner'])->pluck('value', 'key');

        return [
            'bankBin' => !empty($settings['bank_bin']) ? $settings['bank_bin'] : '970418',
            'bankAccount' => !empty($settings['bank_account']) ? $settings['bank_account'] : '8860075445',
            'bankName' => !empty($settings['bank_name']) ? $settings['bank_name'] : 'BIDV',
            'bankOwner' => !empty($settings['bank_owner']) && $settings['bank_owner'] !== 'HOLOMIA VR' ? $settings['bank_owner'] : 'NGUYEN',
        ];
    }

    // 2. Lưu thông tin vào Giỏ hàng -> Chuyển sang trang Giỏ hàng để check mã giảm giá
    public function confirmToCart(Request $request)
    {
        $request->validate([
            'booking_date' => 'required|date|after_or_equal:today',
            'customer_name' => 'required',
            'customer_phone' => 'required',
            'ticket_id' => 'required|exists:tickets,id',
            'location_id' => 'required|exists:locations,id',
            'slot_id' => 'nullable|exists:time_slots,id',
        ]);

        $ticket = Ticket::findOrFail($request->ticket_id);

        // Không cho đặt vé đã bị ẩn/ngừng hoạt động
        if ($ticket->status !== 'active') {
            return back()->with('error', __('messages.ticket_unavailable'))->withInput();
        }

        if (!$ticket->locations()->whereKey($request->location_id)->exists()) {
            return back()->with('error', 'Địa điểm đã chọn không áp dụng cho trò chơi này.')->withInput();
        }

        $date = Carbon::parse($request->booking_date);

        // Kiểm tra khung giờ còn chỗ không
        if ($request->slot_id) {
            $slot = TimeSlot::findOrFail($request->slot_id);
            if (!$slot->isBookable()) {
                return back()->with('error', __('messages.slot_full'))->withInput();
            }
        }

        // Lấy % phụ thu cuối tuần
        $surchargeStr = \App\Models\Setting::where('key', 'weekend_surcharge_percentage')->value('value') ?? '0';
        $surchargeRate = (int) $surchargeStr / 100;

        $cart = session()->get('cart', []);
        $couponCode = $request->input('applied_coupon');

        $calculateDiscount = function ($subTotal, $code) {
            if (!$code)
                return 0;
            $dbCoupon = Coupon::where('code', $code)->first();
            if (!$dbCoupon)
                return 0;
            $discount = $dbCoupon->type == 'percent' ? ($subTotal * $dbCoupon->value) / 100 : $dbCoupon->value;
            return $discount > $subTotal ? $subTotal : $discount; // Không giảm lố tiền
        };

        // Lấy mảng ticket_types khách gửi lên, luôn mặc định là mảng rỗng để tránh biến chưa khởi tạo.
        $submittedTypes = $request->input('ticket_types', []); // e.g. ['Vé Thường' => 2, 'VIP' => 1]

        if ($request->has('replace_cart_id') && isset($cart[$request->replace_cart_id])) {
            // Delete the old ticket (if the key changes, it's replaced. If it's the same, we simply overwrite anyway later)
            unset($cart[$request->replace_cart_id]);
        }
        $totalQuantitySubmitted = 0;
        // Chỉ chốt đơn ngay khi giỏ đang trống, tránh thanh toán nhầm vé khách chưa xem lại.
        $checkoutNow = $request->boolean('checkout_now') && empty($cart) && !$request->has('replace_cart_id');

        // Now process type and base price
        if ($ticket->ticket_types && is_array($ticket->ticket_types) && count($ticket->ticket_types) > 0 && is_array($submittedTypes)) {
            foreach ($submittedTypes as $typeName => $qty) {
                $qty = (int) $qty;
                if ($qty > 0) {
                    $totalQuantitySubmitted += $qty;
                    // Tìm giá của loại vé này
                    $basePrice = $ticket->price; // fallback
                    foreach ($ticket->ticket_types as $type) {
                        if ($type['name'] === $typeName) {
                            $basePrice = (int) $type['price'];
                            break;
                        }
                    }

                    // Tính phụ thu nếu là T7, CN
                    $finalPrice = $basePrice;
                    if ($date->isWeekend()) {
                        $finalPrice += $basePrice * $surchargeRate;
                    }

                    $cartKey = $ticket->id . '_' . $request->location_id . '_' . $date->format('Ymd') . '_' . ($request->slot_id ?? 'none') . '_' . $typeName;

                    if (isset($cart[$cartKey])) {
                        $cart[$cartKey]['quantity'] += $qty;
                        $cart[$cartKey]['price'] = $finalPrice; // Cập nhật lại giá lỡ đổi cuối tuần
                        $currentCoupon = $couponCode ?: ($cart[$cartKey]['coupon_code'] ?? null);
                        $newSubTotal = $finalPrice * $cart[$cartKey]['quantity'];
                        $cart[$cartKey]['coupon_code'] = $currentCoupon;
                        $cart[$cartKey]['discount'] = $calculateDiscount($newSubTotal, $currentCoupon);
                    } else {
                        $cart[$cartKey] = [
                            "id" => $ticket->id,
                            "name" => $ticket->name . ' - ' . $typeName,
                            "ticket_type" => $typeName,
                            "quantity" => $qty,
                            "price" => $finalPrice,
                            "image" => $ticket->image ?? $ticket->image_url,
                        "booking_date" => $request->booking_date,
                        "location_id" => $request->location_id,
                            "slot_id" => $request->slot_id,
                            "coupon_code" => $couponCode,
                            "discount" => $calculateDiscount($finalPrice * $qty, $couponCode),
                            "customer_info" => $request->only(['customer_name', 'customer_phone', 'customer_email', 'payment_method', 'shipping_address', 'note']),
                        ];
                    }
                }
            }
        } else {
            // VÉ BÌNH THƯỜNG (KHÔNG CÓ TICKET_TYPES)
            $qty = $request->input('quantity') ? (int) $request->input('quantity') : 1;
            $totalQuantitySubmitted = $qty;

            $basePrice = $ticket->price;
            $finalPrice = $basePrice;
            if ($date->isWeekend()) {
                $finalPrice += $basePrice * $surchargeRate;
            }

            $cartKey = $ticket->id . '_' . $request->location_id . '_' . $date->format('Ymd') . '_' . ($request->slot_id ?? 'none') . '_base';

            if (isset($cart[$cartKey])) {
                $cart[$cartKey]['quantity'] += $qty;
                $cart[$cartKey]['price'] = $finalPrice;
                $currentCoupon = $couponCode ?: ($cart[$cartKey]['coupon_code'] ?? null);
                $newSubTotal = $finalPrice * $cart[$cartKey]['quantity'];
                $cart[$cartKey]['coupon_code'] = $currentCoupon;
                $cart[$cartKey]['discount'] = $calculateDiscount($newSubTotal, $currentCoupon);
            } else {
                $cart[$cartKey] = [
                    "id" => $ticket->id,
                    "name" => $ticket->name,
                    "ticket_type" => null,
                    "quantity" => $qty,
                    "price" => $finalPrice,
                    "image" => $ticket->image ?? $ticket->image_url,
            "booking_date" => $request->booking_date,
            "location_id" => $request->location_id,
                    "slot_id" => $request->slot_id,
                    "coupon_code" => $couponCode,
                    "discount" => $calculateDiscount($finalPrice * $qty, $couponCode),
                    "customer_info" => $request->only(['customer_name', 'customer_phone', 'customer_email', 'payment_method', 'shipping_address', 'note']),
                ];
            }
        }

        if ($totalQuantitySubmitted <= 0) {
            return back()->with('error', __('messages.select_at_least_one'))->withInput();
        }

        session(['customer_info' => $request->only(['customer_name', 'customer_phone', 'customer_email', 'payment_method', 'shipping_address', 'note', 'location_id']), 'last_booking_date' => $request->booking_date, 'last_slot_id' => $request->slot_id]);
        session()->put('cart', $cart);

        if (!session()->has('cart_created_at')) {
            session(['cart_created_at' => time()]);
        }

        if ($checkoutNow) {
            $response = $this->finalPayment();

            // Giỏ còn lại nghĩa là chốt đơn thất bại: dọn đi để bấm lại không bị cộng dồn số lượng.
            if (session()->has('cart')) {
                session()->forget(['cart', 'cart_created_at']);
                return $response->withInput();
            }

            return $response;
        }

        return redirect()->route('cart.index')->with('success', __('messages.saved_to_cart'));
    }

    // 3. Thanh toán cuối cùng (Gọi từ trang Giỏ hàng) -> Tạo đơn + QR + Mail
    public function finalPayment()
    {
        $cart = session('cart');

        if (!$cart)
            return redirect()->route('ticket.shop')->with('error', __('messages.cart_empty'));

        DB::beginTransaction();
        try {
            $totalAmount = 0;
            $discountAmount = 0;
            $appliedCoupons = []; // Mảng chứa các mã giảm giá đã xài

            // 1. QUÉT QUA GIỎ HÀNG ĐỂ TÍNH TỔNG TIỀN GỐC & TỔNG TIỀN GIẢM
            foreach ($cart as $item) {
                $subtotal = $item['price'] * $item['quantity'];
                $totalAmount += $subtotal;

                // Cộng dồn tiền giảm của từng vé
                $itemDiscount = $item['discount'] ?? 0;
                $discountAmount += $itemDiscount;

                // Nếu vé này có xài mã giảm giá, lưu tên mã lại
                if (!empty($item['coupon_code'])) {
                    $appliedCoupons[] = $item['coupon_code'];
                }
            }

            // Tính tiền thanh toán cuối cùng
            $finalTotal = $totalAmount - $discountAmount;

            // Xử lý tên các mã giảm giá để lưu vào CSDL (VD: "HOLOMIA10, ZOMBIE20")
            // Dùng array_unique để loại bỏ mã trùng nếu 2 vé xài chung 1 mã
            $couponCodeString = !empty($appliedCoupons) ? implode(', ', array_unique($appliedCoupons)) : null;

            // Khóa mã giảm giá để ngăn chặn việc dùng chung 1 mã quá lượt (Race Condition)
            if (!empty($appliedCoupons)) {
                $uniqueCoupons = array_unique($appliedCoupons);
                $lockedCoupons = Coupon::whereIn('code', $uniqueCoupons)->lockForUpdate()->get()->keyBy('code');
                foreach ($uniqueCoupons as $code) {
                    if (!isset($lockedCoupons[$code]) || $lockedCoupons[$code]->quantity <= 0) {
                        DB::rollBack();
                        return back()->with('error', __('messages.coupon_used_up') . " ($code)");
                    }
                }
            }

            // Thông tin khách (Lấy từ item đầu tiên trong giỏ)
            $firstItem = reset($cart);
            $info = $firstItem['customer_info'] ?? [];
            /** @var \App\Models\User|null $user */
            $user = Auth::user();

            $slotId = $firstItem['slot_id'] ?? null;
            $slot = $slotId ? TimeSlot::find($slotId) : null;

            // Tính tổng số lượng vé trong đơn
            $totalQty = array_sum(array_column($cart, 'quantity'));

            if ($slotId) {
                $slot = TimeSlot::lockForUpdate()->find($slotId);
                if (!$slot || !$slot->isBookable($totalQty)) {
                    DB::rollBack();
                    return back()->with('error', __('messages.slot_full'));
                }
            }

            $ticketId = $firstItem['id'] ?? $firstItem['ticket_id'] ?? null;
            $locationId = $firstItem['location_id'] ?? null;

            // Xác định Location cho Trang chính
            $mainLocation = \App\Models\Location::where('slug', 'trang-chinh')
                ->orWhere('name', 'like', '%Trang chính%')
                ->first();

            if (!$locationId && $mainLocation) {
                $locationId = $mainLocation->id;
            } elseif (!$locationId && !empty($cart)) {
                $firstItem = reset($cart); // Lấy món đầu tiên trong giỏ

                // Quét tìm ID vé (có thể là 'id', 'ticket_id', hoặc chính là cái key của mảng $cart)
                $ticketId = $firstItem['id'] ?? $firstItem['ticket_id'] ?? key($cart);

                if ($ticketId) {
                    $ticketForLocation = Ticket::find($ticketId);
                    if ($ticketForLocation && $ticketForLocation->locations->count() > 0) {
                        $locationId = $ticketForLocation->locations->first()->id;
                    }
                }
            }

            // 2. TẠO ĐƠN HÀNG MỚI VÀO DATABASE
            $paymentMethod = $info['payment_method'] ?? 'cod';

            // Nếu thanh toán bằng ví: kiểm tra số dư trước
            if ($paymentMethod === 'wallet') {
                $freshUser = \App\Models\User::lockForUpdate()->find(Auth::id());
                if (!$freshUser || $freshUser->balance < $finalTotal) {
                    DB::rollBack();
                    return back()->with('error', __('messages.insufficient_balance'));
                }
            }

            $order = Order::create([
                'user_id' => Auth::id(),
                'customer_name' => $info['customer_name'] ?? ($user->name ?? __('messages.guest')),
                'customer_phone' => $info['customer_phone'] ?? ($user->phone ?? ''),
                'customer_email' => $info['customer_email'] ?? ($user->email ?? ''),
                'shipping_address' => $info['shipping_address'] ?? ($user->address ?? __('messages.at_counter')),
                'total_amount' => $finalTotal,
                'discount_amount' => $discountAmount,
                'coupon_code' => $couponCodeString,
                'payment_method' => $paymentMethod,
                'status' => 'pending',
                'note' => $info['note'] ?? '',
                'booking_date' => $firstItem['booking_date'] ?? Carbon::tomorrow()->format('Y-m-d'),
                'slot_id' => $slotId,
                'quantity' => $totalQty,
                'location_id' => $locationId,
            ]);


            // 🚀 BẮT ĐẦU ĐOẠN CODE GỬI TELEGRAM 🚀
            try {
                // Định dạng nội dung tin nhắn (Dùng dấu * để in đậm)
                $message = "🚨 *CÓ ĐƠN ĐẶT VÉ MỚI!* 🚨\n\n"
                    . "👤 *Khách hàng:* " . $order->customer_name . "\n"
                    . "📞 *SĐT:* " . $order->customer_phone . "\n"
                    . "🕹️ *Số lượng vé:* " . $order->quantity . " vé\n"
                    . "💰 *Tổng tiền:* " . number_format($order->total_amount) . " VNĐ\n"
                    . "💳 *Trạng thái:* " . ($order->status == 'paid' ? '✅ Đã thanh toán' : '⏳ Chờ thanh toán');

                // Bắn Request lên API của Telegram thông qua Background Job
                SendTelegramNotification::dispatchSync($message);
            } catch (\Exception $e) {
                // Ghi log
                Log::error("Lỗi gửi Telegram: " . $e->getMessage());
            }
            // 🚀 KẾT THÚC ĐOẠN CODE GỬI TELEGRAM 🚀

            // XỬ LÝ THANH TOÁN THEO PHƯƠNG THỨC
            if ($paymentMethod === 'wallet') {
                // Trừ ví ngay lập tức
                $freshUser = \App\Models\User::lockForUpdate()->find(Auth::id());
                $balanceBefore = (float) $freshUser->balance;
                $freshUser->decrement('balance', $finalTotal);
                $order->update(['status' => 'paid']);

                // Ghi lịch sử ví
                \App\Models\WalletTransaction::create([
                    'user_id' => $freshUser->id,
                    'type' => 'payment',
                    'amount' => $finalTotal,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceBefore - $finalTotal,
                    'description' => 'Thanh toán đơn #' . $order->id,
                    'reference_code' => 'DH' . $order->id,
                    'order_id' => $order->id,
                    'status' => 'completed',
                ]);
            } elseif ($paymentMethod === 'banking') {
                // Lưu mã tham chiếu để Sepay đối chiếu
                $order->update(['notes' => 'DH' . $order->id]);
            }
            // COD: giữ nguyên status = pending, Admin duyệt tại quầy

            // 3. TẠO CHI TIẾT ĐƠN HÀNG
            foreach ($cart as $details) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'ticket_id' => $details['id'],
                    'ticket_name' => $details['name'],
                    'quantity' => $details['quantity'],
                    'price' => $details['price'],
                ]);
            }

            // 4. TRỪ SỐ LƯỢNG CHỖ TRỐNG CỦA KHUNG GIỜ (slot đã được lockForUpdate bên trên)
            if ($order->slot_id) {
                $slot = TimeSlot::lockForUpdate()->find($order->slot_id);
                if ($slot) {
                    $slot->incrementBooked($order->quantity);
                }
            }

            // Tạo QR Code
            $qr = app(QrTicketService::class)->generate($order);

            // LOGIC CỘNG ĐIỂM, PLAY_COUNT VÀ GỬI MAIL
            // CHỈ áp dụng ngay cho COD và Wallet.
            // Banking: Sepay Webhook sẽ xử lý sau khi xác nhận tiền vào — tránh cộng 2 lần.
            if ($paymentMethod !== 'banking') {
                // Cộng play_count cho từng vé trong đơn
                foreach ($cart as $details) {
                    Ticket::where('id', $details['id'])
                        ->increment('play_count', $details['quantity']);
                }

                // Cộng điểm và xét thăng hạng qua LoyaltyService
                if ($user) {
                    LoyaltyService::addPoints($user, $order);
                }

                // Gửi email vé điện tử
                $validEmail = $order->customer_email ?? ($user->email ?? null);
                if ($validEmail) {
                    try {
                        Mail::to($validEmail)->send(new BookingConfirmedMail($order));
                    } catch (\Exception $mailErr) {
                        Log::warning('Lỗi gửi mail: ' . $mailErr->getMessage());
                    }
                }
            }

            // Trừ số lượng coupon đã dùng (trừ từng mã riêng lẻ, không dùng chuỗi ghép)
            if (!empty($appliedCoupons)) {
                foreach (array_unique($appliedCoupons) as $usedCode) {
                    Coupon::where('code', $usedCode)
                        ->where('quantity', '>', 0)
                        ->decrement('quantity');
                }
            }

            // Dọn dẹp Giỏ hàng
            session()->forget(['cart', 'coupon', 'coupon_code', 'cart_created_at']);
            DB::commit();

            // =============================================
            // REDIRECT THEO TỪNG PHƯƠNG THỨC THANH TOÁN
            // =============================================

            // Đánh dấu quyền truy cập xem thông tin banking order ngay trên session cho Guest
            if (!Auth::check()) {
                session(['guest_order_' . $order->id => true]);
            }

            // 1. THANH TOÁN TẠI QUẦY (COD)
            if ($paymentMethod === 'cod') {
                if (!Auth::check()) {
                        $order->loadMissing(['orderItems.ticket', 'slot', 'location']);
                        $orderSummary = [
                            'items' => $order->orderItems->map(function($it){
                                return [
                                    'ticket_name' => $it->ticket_name ?? ($it->ticket->name ?? ''),
                                    'quantity' => $it->quantity,
                                    'price' => $it->price,
                                ];
                            })->toArray(),
                            'booking_date' => $order->booking_date ? \Carbon\Carbon::parse($order->booking_date)->format('d/m/Y') : '',
                            'slot' => isset($order->slot) && $order->slot ? substr($order->slot->start_time,0,5) . ' - ' . substr($order->slot->end_time,0,5) : '',
                            'location' => $order->location->name ?? '',
                        ];

                        return redirect()->route('home')->with([
                            'cod_success' => true,
                            'order_id' => $order->id,
                            'total_amount' => $order->total_amount,
                            'order_summary' => $orderSummary,
                        ]);
                    }
                    $order->loadMissing(['orderItems.ticket', 'slot', 'location']);
                    $orderSummary = [
                        'items' => $order->orderItems->map(function($it){
                            return [
                                'ticket_name' => $it->ticket_name ?? ($it->ticket->name ?? ''),
                                'quantity' => $it->quantity,
                                'price' => $it->price,
                            ];
                        })->toArray(),
                        'booking_date' => $order->booking_date ? \Carbon\Carbon::parse($order->booking_date)->format('d/m/Y') : '',
                        'slot' => isset($order->slot) && $order->slot ? substr($order->slot->start_time,0,5) . ' - ' . substr($order->slot->end_time,0,5) : '',
                        'location' => $order->location->name ?? '',
                    ];

                    return redirect()->route('profile.index')->with([
                        'cod_success' => true,
                        'order_id' => $order->id,
                        'total_amount' => $order->total_amount,
                        'order_summary' => $orderSummary,
                    ]);
            }

            // 2. CHUYỂN KHOẢN / QR → Nhảy sang trang thanh toán QR
            if ($paymentMethod === 'banking') {
                return redirect()->route('payment.banking', $order->id);
            }

            // 3. VÍ HOLOMIA → Thông báo thành công
            $order->loadMissing(['orderItems.ticket', 'slot', 'location']);
            $orderSummary = [
                'items' => $order->orderItems->map(function($it){
                    return [
                        'ticket_name' => $it->ticket_name ?? ($it->ticket->name ?? ''),
                        'quantity' => $it->quantity,
                        'price' => $it->price,
                    ];
                })->toArray(),
                'booking_date' => $order->booking_date ? \Carbon\Carbon::parse($order->booking_date)->format('d/m/Y') : '',
                'slot' => isset($order->slot) && $order->slot ? substr($order->slot->start_time,0,5) . ' - ' . substr($order->slot->end_time,0,5) : '',
                'location' => $order->location->name ?? '',
            ];

            return redirect()->route('profile.index')->with([
                'payment_success' => true,
                'order_id' => $order->id,
                'total_amount' => $order->total_amount,
                'method' => 'wallet',
                'qr_code' => $qr->qr_code ?? '',
                'order_summary' => $orderSummary,
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('finalPayment error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return back()->with('error', __('messages.payment_error') ?? 'Đã có lỗi xảy ra trong quá trình thanh toán, vui lòng thử lại!');
        }
    }

    // Các hàm phụ trợ
    // Trang QR thanh toán chuyển khoản
    public function bankingPaymentPage($id)
    {
        $order = Order::with(['orderItems.ticket', 'location', 'slot'])->findOrFail($id);

        // Bảo mật: chỉ khách của đơn mới xem được
        if ($order->user_id) {
            if ($order->user_id !== Auth::id())
                abort(403);
        } else {
            if (!session('guest_order_' . $order->id))
                abort(403);
        }

        ['bankBin' => $bankBin, 'bankAccount' => $bankAccount, 'bankName' => $bankName, 'bankOwner' => $bankOwner] = $this->bankSettings();

        $refCode = 'DH' . $order->id;
        $amount = $order->total_amount;

        $qrUrl = "https://img.vietqr.io/image/{$bankBin}-{$bankAccount}-compact2.png"
            . "?amount={$amount}&addInfo=" . urlencode($refCode)
            . "&accountName=" . urlencode($bankOwner);

        return view('checkout.banking_payment', compact(
            'order',
            'bankName',
            'bankAccount',
            'bankOwner',
            'refCode',
            'amount',
            'qrUrl'
        ));
    }

    public function checkCoupon(Request $request)
    {
        $code = $request->code;
        $totalAmount = $request->total_amount;
        $coupon = Coupon::where('code', $code)->first();

        if (!$coupon)
            return response()->json(['status' => 'error', 'message' => __('messages.coupon_not_found')]);
        if ($coupon->expiry_date && Carbon::now()->gt($coupon->expiry_date))
            return response()->json(['status' => 'error', 'message' => __('messages.coupon_expired')]);
        if ($coupon->quantity <= 0)
            return response()->json(['status' => 'error', 'message' => __('messages.coupon_used_up')]);

        $discount = $coupon->type == 'percent' ? ($totalAmount * $coupon->value) / 100 : $coupon->value;
        if ($discount > $totalAmount)
            $discount = $totalAmount;

        session()->put('coupon', ['code' => $coupon->code, 'discount' => $discount, 'type' => $coupon->type, 'value' => $coupon->value]);
        return response()->json(['status' => 'success', 'message' => __('messages.coupon_applied'), 'discount' => $discount, 'new_total' => $totalAmount - $discount]);
    }

    public function removeCoupon()
    {
        session()->forget('coupon');
        return back()->with('success', __('messages.coupon_removed'));
    }

    public function getSlots(Request $request)
    {
        // Validate dữ liệu đầu vào
        if (!$request->ticket_id || !$request->date) {
            return response()->json([]);
        }

        $query = TimeSlot::where('ticket_id', $request->ticket_id)
            ->where('date', $request->date)
            ->where('status', 'open'); // Chỉ lấy slot đang mở

        if ($request->location_id) {
            $query->where('location_id', $request->location_id);
        }

        // NGUYÊN TẮC QUAN TRỌNG: Nếu là mốc xem trong hôm nay, 
        // chỉ hiển thị những khung giờ bắt đầu sau thời điểm hiện tại.
        $targetDate = Carbon::parse($request->date);
        if ($targetDate->isToday()) {
            $query->where('start_time', '>', Carbon::now()->format('H:i:s'));
        }

        $slotsResult = $query->orderBy('start_time', 'asc')->get();
        if ($request->location_id && $slotsResult->count() > 0) {
            $availabilities = TimeSlot::getTrueAvailabilitiesForDate($request->location_id, $request->date);
        }

        $slots = $slotsResult->map(function ($slot) use ($request, &$availabilities) {
            $avail = $slot->capacity - $slot->booked_count; // fallback
            if ($request->location_id && isset($availabilities)) {
                $avail = $availabilities[$slot->id] ?? 0;
            }
            return [
                'id' => $slot->id,
                'label' => Carbon::parse($slot->start_time)->format('H:i') . ' - ' . Carbon::parse($slot->end_time)->format('H:i'),
                'available' => $avail
            ];
        })->filter(function($slot) {
            return $slot['available'] > 0;
        })->values();

        return response()->json($slots);
    }
    public function refundOrder($id)
    {
        /** @var \App\Models\Order $order */
        $order = Order::with('slot')->findOrFail($id);
        /** @var \App\Models\User $user */
        $user = auth()->user();

        if (!$user) {
            return redirect()->route('login')
                ->with('error', 'Vui lòng đăng nhập để thực hiện hoàn tiền.');
        }

        if ($order->user_id !== $user->id) {
            abort(403, 'Bạn không có quyền hoàn tiền đơn hàng này.');
        }

        // 1. Kiểm tra thời gian
        $now = Carbon::now();
        $createdAt = $order->created_at;

        // SỬA LỖI: Dùng booking_date thay vì play_date. Xử lý trường hợp không có slot.
        $startTime = $order->slot ? $order->slot->start_time : '00:00:00';
        $playTime = Carbon::parse($order->booking_date . ' ' . $startTime);

        $diffCreation = $now->diffInHours($createdAt);
        $diffPlay = $now->diffInHours($playTime, false); // false để lấy số âm nếu đã qua giờ chơi

        // KIỂM TRA ĐIỀU KIỆN
        // Nếu quá 24h từ lúc đặt -> Lỗi
        if ($diffCreation > 24) {
            return back()->with('error', __('messages.refund_time_limit'));
        }

        // Nếu khoảng cách đến giờ chơi < 48h (hoặc đã quá giờ chơi) -> Lỗi
        if ($diffPlay < 48) {
            return back()->with('error', __('messages.refund_play_limit'));
        }

        // 2. Thực hiện hoàn tiền và Nhả slot
        DB::transaction(function () use ($order, $user) {
            if ($order->device_id) {
                $device = PosDevice::find($order->device_id);
                if ($device) {
                    $device->update(['status' => 'available']);
                }
            }

            // Chỉ cộng tiền vào ví nếu thanh toán không phải bằng tiền mặt
            if ($order->payment_method !== 'cod') {
                $balanceBefore = (float) $user->fresh()->balance;
                $user->increment('balance', $order->total_amount);

                // Ghi lịch sử ví cho khoản hoàn tiền
                \App\Models\WalletTransaction::create([
                    'user_id' => $user->id,
                    'type' => 'refund',
                    'amount' => $order->total_amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceBefore + $order->total_amount,
                    'description' => 'Hoàn tiền đơn #' . $order->id,
                    'reference_code' => 'HD' . $order->id,
                    'order_id' => $order->id,
                    'status' => 'completed',
                ]);
            }

            //  LOGIC TRỪ ĐIỂM KHI HOÀN VÉ
            $shouldDeductPoints = in_array($order->payment_method, ['cod', 'wallet']) || $order->status === 'paid';
            if ($shouldDeductPoints) {
                $pointsToDeduct = floor($order->total_amount / LoyaltyService::POINTS_PER_VND);

                // Trừ điểm nhưng không để bị âm điểm
                $user->points = max(0, $user->points - $pointsToDeduct);
                $user->tier = LoyaltyService::calculateTier($user->points);
                $user->save();
            }
            // Đổi trạng thái đơn hàng
            $order->status = 'refunded';
            $order->save();

            // 🚀 ĐOẠN CODE TELEGRAM BÁO HỦY VÉ (Ở HÀM refundOrder) 🚀
            try {
                $message = "⚠️ *CÓ KHÁCH HÀNG HOÀN/HỦY VÉ!* ⚠️\n\n"
                    . "👤 *Khách hàng:* " . $order->customer_name . "\n"
                    . "📞 *SĐT:* " . $order->customer_phone . "\n"
                    . "🕹️ *Số vé trả lại:* " . $order->quantity . " vé\n"
                    . "💰 *Tiền đã hoàn:* " . number_format($order->total_amount) . " VNĐ\n"
                    . "🔄 *Trạng thái:* Đã nhả lại Slot trống";

                \App\Jobs\SendTelegramNotification::dispatchSync($message);
            } catch (\Exception $e) {
                Log::error("Lỗi gửi Telegram: " . $e->getMessage());
            }

            if ($order->user && $order->user->email) {
                try {
                    $statusName = 'Đã Hoàn Trả';
                    $messageBody = 'Yêu cầu hoàn vé của bạn đã được xử lý thành công. Số tiền ' . number_format($order->total_amount) . 'đ đã được cộng lại vào Ví của bạn. Các khung giờ chơi đã được hủy bỏ.';
                    Mail::to($order->user->email)
                        ->send(new OrderStatusMail($order, $statusName, $messageBody));
                } catch (\Exception $mailErr) {
                    Log::warning('Lỗi gửi mail hoàn vé: ' . $mailErr->getMessage());
                }
            }

            // 3. LOGIC NHẢ SLOT TRỐNG CHO KHÁCH KHÁC ĐẶT LẠI
            if ($order->slot_id) {
                $slot = TimeSlot::find($order->slot_id);
                if ($slot) {
                    $slot->decrementBooked($order->quantity);
                }
            }
        });

        return redirect()->route('profile.index')->with('success', __('messages.refund_success'));
    }


    // Các hàm cho Route API & Thành công
    public function checkOrderStatus($id)
    {
        $order = Order::find($id);
        if (!$order || $order->user_id !== auth()->id()) {
            return response()->json(['status' => 'not_found']);
        }
        return response()->json(['status' => $order->status]);
    }

    public function orderStatus($id)
    {
        $order = Order::find($id);
        if (!$order) {
            return response()->json(['status' => 'not_found']);
        }
        $isOwner = auth()->check() && $order->user_id === auth()->id();
        $isGuest = !$order->user_id && session('guest_order_' . $id);
        if (!$isOwner && !$isGuest) {
            return response()->json(['status' => 'not_found']);
        }
        return response()->json(['status' => $order->status]);
    }

    public function bookingSuccess()
    {
        return view('checkout.success');
    }
}
