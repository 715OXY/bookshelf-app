<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()
            ->reorder()->orderByDesc('created_at')->orderByDesc('id')->get();

        return view('notifications.index', compact('notifications'));
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id): void {
            $notification = DatabaseNotification::query()->lockForUpdate()->findOrFail($id);
            $user = $request->user();
            abort_unless(
                $notification->notifiable_type === $user->getMorphClass()
                && (string) $notification->notifiable_id === (string) $user->getKey(),
                403
            );

            // ロック後の値で判定し、再要求でも最初のread_atを維持する。
            $notification->markAsRead();
        });

        return redirect()->route('notifications.index')->with('success', '通知を既読にしました。');
    }
}
