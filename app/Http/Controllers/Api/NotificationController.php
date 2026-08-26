<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\NotificationApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Notifications d'information de l'utilisateur connecte (section 3.1). */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()
            ->notificationsApp()
            ->latest()
            ->paginate(30);

        return response()->json($notifications);
    }

    public function nonLues(Request $request): JsonResponse
    {
        return response()->json([
            'total' => $request->user()->notificationsApp()->whereNull('lue_le')->count(),
        ]);
    }

    public function marquerLue(Request $request, NotificationApp $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->update(['lue_le' => now()]);

        return response()->json([
            'notification' => new NotificationResource($notification->refresh()),
        ]);
    }

    public function toutMarquerLu(Request $request): JsonResponse
    {
        $request->user()->notificationsApp()->whereNull('lue_le')->update(['lue_le' => now()]);

        return response()->json(['message' => 'Toutes les notifications sont marquées comme lues.']);
    }
}
