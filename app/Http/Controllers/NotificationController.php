<?php

namespace App\Http\Controllers;

use App\Services\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, ReminderService $service): JsonResponse
    {
        return response()->json($service->feed($request->user()))->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, string $notification, ReminderService $service): JsonResponse|RedirectResponse
    {
        $request->user()->notifications()->where('type', ReminderService::TYPE)->findOrFail($notification)->markAsRead();

        return $request->expectsJson() ? $this->index($request, $service) : back();
    }

    public function readAll(Request $request, ReminderService $service): JsonResponse|RedirectResponse
    {
        $service->feed($request->user());
        $request->user()->unreadNotifications()->where('type', ReminderService::TYPE)->update(['read_at' => now()]);

        return $request->expectsJson() ? $this->index($request, $service) : back();
    }
}
