<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => $this->of($request)->unread()->count(),
            'items' => $this->of($request)->latest('id')->take(15)->get()->map(fn (UserNotification $notification) => $notification->toLive()),
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->of($request)->unread()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }

    public function open(Request $request, UserNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return redirect($notification->url ?: route('home'));
    }

    /** @return Builder<UserNotification> */
    private function of(Request $request): Builder
    {
        return UserNotification::query()->where('user_id', $request->user()->id);
    }
}
