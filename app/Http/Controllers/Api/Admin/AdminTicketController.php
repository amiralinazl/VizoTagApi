<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTicketController extends Controller
{
    /**
     * لیست تمام تیکت‌های سامانه برای ادمین
     * GET /api/admin/tickets
     */
    public function index(): JsonResponse
    {
        $tickets = Ticket::with(['user.business'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'answered' THEN 1 ELSE 2 END")
            ->latest()
            ->get()
            ->map(function ($ticket) {
                $biz = $ticket->user?->business;
                return [
                    'id'         => $ticket->id,
                    'subject'    => $ticket->subject,
                    'status'     => $ticket->status,
                    'business'   => $biz ? [
                        'id'   => $biz->id,
                        'name' => $biz->name ?? $biz->display_name,
                        'slug' => $biz->slug,
                    ] : null,
                    'created_at' => $ticket->created_at->format('Y-m-d H:i'),
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $tickets,
        ], 200);
    }

    /**
     * مشاهده تیکت توسط ادمین
     * GET /api/admin/tickets/{id}
     */
    public function show($id): JsonResponse
    {
        $ticket = Ticket::with(['messages', 'user.business'])->find($id);

        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'تیکت یافت نشد.'], 404);
        }

        $biz = $ticket->user?->business;
        $messages = $ticket->messages;

        if ($messages->isEmpty() && !empty($ticket->message)) {
            $messages = collect([[
                'id'         => 1,
                'sender'     => 'user',
                'message'    => $ticket->message,
                'created_at' => $ticket->created_at->format('Y-m-d H:i'),
            ]]);
        } else {
            $messages = $messages->map(fn($m) => [
                'id'         => $m->id,
                'sender'     => $m->sender,
                'message'    => $m->message,
                'created_at' => $m->created_at->format('Y-m-d H:i'),
            ]);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'         => $ticket->id,
                'subject'    => $ticket->subject,
                'status'     => $ticket->status,
                'business'   => $biz ? [
                    'id'   => $biz->id,
                    'name' => $biz->name ?? $biz->display_name,
                    'slug' => $biz->slug,
                ] : null,
                'created_at' => $ticket->created_at->format('Y-m-d H:i'),
                'messages'   => $messages,
            ],
        ], 200);
    }

    /**
     * پاسخ ادمین به تیکت
     * POST /api/admin/tickets/{id}/reply
     */
    public function reply(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::find($id);

        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'تیکت یافت نشد.'], 404);
        }

        $request->validate(['message' => 'required|string']);

        $msg = $ticket->messages()->create([
            'sender'  => 'admin',
            'message' => $request->input('message'),
        ]);

        $ticket->update(['status' => 'answered']);

        return response()->json([
            'success' => true,
            'message' => 'پاسخ با موفقیت ارسال شد.',
            'data'    => [
                'id'         => $msg->id,
                'sender'     => $msg->sender,
                'message'    => $msg->message,
                'created_at' => $msg->created_at->format('Y-m-d H:i'),
            ],
        ], 200);
    }

    /**
     * تغییر وضعیت تیکت (مانند بستن)
     * PUT /api/admin/tickets/{id}/status
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::find($id);

        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'تیکت یافت نشد.'], 404);
        }

        $request->validate([
            'status' => 'required|in:pending,answered,closed',
        ]);

        $ticket->update(['status' => $request->input('status')]);

        return response()->json([
            'success' => true,
            'message' => 'وضعیت تیکت تغییر یافت.',
            'data'    => [
                'id'     => $ticket->id,
                'status' => $ticket->status,
            ],
        ], 200);
    }
}