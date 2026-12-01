<?php

namespace Pterodactyl\Http\Controllers\Api\Mobile;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\StoreOrder;
use Pterodactyl\Services\Nodexa\AdminDashboardService;

/**
 * Phone notifications for the Android app. The app polls this in the background
 * with the cursor from its last call and shows one phone notification per item.
 *
 * Sources: the user's website notifications (the bell, incl. support replies and,
 * for staff, new tickets/customer replies) and, for admins with store access,
 * newly paid orders. Without a cursor it only returns the current cursor, so a
 * fresh install does not replay old notifications.
 */
class NotificationFeedController extends Controller
{
    public const LIMIT = 20;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'notification' => 'nullable|integer|min:0',
            'order_paid_at' => 'nullable|integer|min:0',
        ]);
        $initial = !array_key_exists('notification', $data) || $data['notification'] === null;
        $items = [];

        $hasNotifications = Schema::hasTable('nodexa_notifications');
        $lastNotification = $hasNotifications
            ? (int) DB::table('nodexa_notifications')->where('user_id', $user->id)->max('id')
            : 0;
        $cursorNotification = $initial ? $lastNotification : (int) $data['notification'];

        if (!$initial && $hasNotifications) {
            $rows = DB::table('nodexa_notifications')
                ->where('user_id', $user->id)
                ->where('id', '>', $cursorNotification)
                ->whereNull('read_at')
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get();
            foreach ($rows as $n) {
                $items[] = $this->fromNotification($n);
            }
            // Advance past everything checked, read or not, so nothing is shown twice.
            $cursorNotification = max($cursorNotification, (int) DB::table('nodexa_notifications')
                ->where('user_id', $user->id)->where('id', '>', $cursorNotification)
                ->orderBy('id')->limit(self::LIMIT)->pluck('id')->max());
        }

        $canOrders = $user->hasAdminAccess() && $user->hasPermission('store.view');
        $cursorOrder = (int) ($data['order_paid_at'] ?? 0);
        if ($canOrders) {
            if ($initial || $cursorOrder === 0) {
                $cursorOrder = Carbon::now()->getTimestamp();
            } else {
                $orders = StoreOrder::query()->with(['user', 'product'])
                    ->whereNotNull('paid_at')
                    ->where('paid_at', '>', Carbon::createFromTimestamp($cursorOrder))
                    ->whereNotIn('status', AdminDashboardService::VOID_ORDER_STATUSES)
                    ->orderBy('paid_at')->limit(self::LIMIT)->get();
                foreach ($orders as $order) {
                    $items[] = [
                        'id' => 'order-' . $order->id,
                        'category' => 'admin',
                        'title' => 'Ny ordre · ' . number_format((float) $order->amount, 2, ',', '.') . ' ' . ($order->currency === 'DKK' ? 'kr' : $order->currency),
                        'message' => trim(($order->product?->name ?? 'Ordre #' . $order->id) . ' · ' . ($order->user?->username ?? '')),
                        'route' => 'admin',
                        'created_at' => $order->paid_at?->toIso8601String(),
                    ];
                    $cursorOrder = max($cursorOrder, $order->paid_at->getTimestamp());
                }
            }
        }

        return response()->json([
            'data' => $items,
            'cursor' => ['notification' => $cursorNotification, 'order_paid_at' => $canOrders ? $cursorOrder : 0],
        ]);
    }

    private function fromNotification(object $n): array
    {
        $url = (string) $n->url;
        $category = 'general';
        $route = 'client/notifications';
        if (preg_match('~^/admin/tickets/(\d+)~', $url, $m)) {
            [$category, $route] = ['admin', 'admin/ticket/' . $m[1]];
        } elseif (preg_match('~^/client/tickets/(\d+)~', $url, $m)) {
            [$category, $route] = ['support', 'client/ticket/' . $m[1]];
        } elseif ($n->type === 'ticket') {
            $category = 'support';
        }

        return [
            'id' => 'n-' . $n->id,
            'category' => $category,
            'title' => $n->title,
            'message' => $n->message,
            'route' => $route,
            'created_at' => $n->created_at ? Carbon::parse($n->created_at)->toIso8601String() : null,
        ];
    }
}
