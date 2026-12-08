<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\User;
use App\Services\ShiftOperationsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ShiftOperationsController extends Controller
{
    public function __construct(private ShiftOperationsService $operations)
    {
    }

    // Dashboard gọi định kỳ để làm mới số liệu và sơ đồ
    public function live(Request $request)
    {
        $locations = $this->operations->locationsFor($request->user());
        $location = $locations->firstWhere('id', (int) $request->query('location_id'));
        abort_unless($location, 404);

        return view('admin.partials.ops_live', [
            'ops' => $this->operations->snapshot($location),
            'opsMap' => $this->operations->occupancy($locations),
        ]);
    }

    public function handover(Request $request)
    {
        $data = $request->validate([
            'location_id' => 'required|integer',
            'receiver_id' => 'nullable|integer',
            'note' => 'nullable|string|max:500',
        ]);

        $location = $this->operations->locationsFor($request->user())->firstWhere('id', (int) $data['location_id']);
        abort_unless($location, 403);

        $receiver = empty($data['receiver_id']) ? null : User::whereIn('role', ['staff', 'branch_admin'])
            ->where('location_id', $location->id)
            ->findOrFail($data['receiver_id']);

        // Số liệu luôn tính lại ở máy chủ, không nhận từ trình duyệt
        $ops = $this->operations->snapshot($location);
        $text = $this->operations->reportText($ops, $request->user()->name, $receiver?->name, $data['note'] ?? null);

        $sent = $this->sendTelegram($text);

        AdminLog::record('shift_handover', $location, [
            'receiver' => $receiver?->name,
            'note' => $data['note'] ?? null,
            'total' => $ops['revenue']['total'],
            'telegram_sent' => $sent,
        ]);

        $back = redirect()->route('admin.dashboard', ['location_id' => $location->id]);

        return $sent
            ? $back->with('success', 'Đã gửi báo cáo bàn giao ca qua Telegram.')
            : $back->with('error', 'Đã lưu bàn giao ca nhưng KHÔNG gửi được Telegram. Hãy kiểm tra cấu hình bot.');
    }

    private function sendTelegram(string $text): bool
    {
        $token = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (!$token || !$chatId) {
            return false;
        }

        try {
            // Gửi dạng văn bản thường để tên/ghi chú có ký tự đặc biệt không làm hỏng tin nhắn
            return (bool) Http::timeout(10)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $chatId, 'text' => $text])
                ->json('ok');
        } catch (\Exception $e) {
            // Không ghi nguyên thông báo lỗi vì URL trong đó chứa token của bot
            Log::error('Lỗi gửi Telegram bàn giao ca: ' . get_class($e));
            return false;
        }
    }
}
