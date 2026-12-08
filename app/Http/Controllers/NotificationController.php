<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    /**
     * 認証済み本人の通知を発行日時・ID降順で取得し、一覧画面へ渡す。
     */
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()
            ->reorder()->orderByDesc('created_at')->orderByDesc('id')->get();

        return view('notifications.index', compact('notifications'));
    }

    /**
     * 対象通知をロックし、Policyで本人認可後に既読化して通知一覧へ戻す。
     * 再要求では最初の既読日時を維持し、例外時は既読化をロールバックする。
     */
    public function read(Request $request, string $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $notification = DatabaseNotification::query()->lockForUpdate()->findOrFail($id);
            $this->authorize('markAsRead', $notification);

            // ロック後の値で判定し、再要求でも最初のread_atを維持する。
            $notification->markAsRead();
        });

        return redirect()->route('notifications.index')->with('success', '通知を既読にしました。');
    }
}
