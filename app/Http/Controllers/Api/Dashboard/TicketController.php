<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TicketController extends Controller
{
    /**
     * لیست تیکت‌های کاربر
     * GET /api/dashboard/tickets
     */
    public function index(Request $request): JsonResponse
    {
        $tickets = Ticket::where('user_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(function ($ticket) {
                return [
                    'id'         => $ticket->id,
                    'subject'    => $ticket->subject,
                    'status'     => $ticket->status,
                    'created_at' => $ticket->created_at->format('Y-m-d H:i'),
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $tickets,
        ], 200);
    }

    /**
     * ثبت تیکت جدید
     * POST /api/dashboard/tickets
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'subject'    => 'required|string|max:190',
            'message'    => 'required|string',
            'department' => 'nullable|string|in:technical,sales,hardware',
        ]);

        return DB::transaction(function () use ($request) {
            $ticket = Ticket::create([
                'user_id'    => $request->user()->id,
                'subject'    => $request->input('subject'),
                'department' => $request->input('department', 'technical'),
                'message'    => $request->input('message'),
                'status'     => 'pending',
            ]);

            // ذخیره به عنوان پیام اول چت
            $ticket->messages()->create([
                'sender'  => 'user',
                'message' => $request->input('message'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تیکت با موفقیت ثبت شد.',
                'data'    => [
                    'id'         => $ticket->id,
                    'subject'    => $ticket->subject,
                    'status'     => $ticket->status,
                    'created_at' => $ticket->created_at->format('Y-m-d H:i'),
                ],
            ], 201);
        });
    }

    /**
     * تاریخچه چت تیکت برای کاربر
     * GET /api/dashboard/tickets/{id}
     */
    public function show(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::with('messages')
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'تیکت یافت نشد.'], 404);
        }

        // پشتیبانی از تیکت‌های قدیمی که شاید در جدول messages پیامی ندارند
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
                'created_at' => $ticket->created_at->format('Y-m-d H:i'),
                'messages'   => $messages,
            ],
        ], 200);
    }

    /**
     * ارسال پاسخ کاربر
     * POST /api/dashboard/tickets/{id}/reply
     */
    public function reply(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::where('user_id', $request->user()->id)->find($id);

        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'تیکت یافت نشد.'], 404);
        }

        if ($ticket->status === 'closed') {
            return response()->json(['success' => false, 'message' => 'این تیکت بسته شده است.'], 422);
        }

        $request->validate(['message' => 'required|string']);

        $msg = $ticket->messages()->create([
            'sender'  => 'user',
            'message' => $request->input('message'),
        ]);

        $ticket->update(['status' => 'pending']);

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
}