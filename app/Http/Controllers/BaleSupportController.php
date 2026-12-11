<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Http\Request;

class BaleSupportController extends Controller
{
    public function index()
    {
        $this->authorizeSupportAccess(auth()->user());
        $tickets = SupportTicket::with('responder')->latest()->paginate(25);

        return view('admin.bale.support', compact('tickets'));
    }

    public function reply(Request $request, int $ticket, NotificationDispatcher $notifications)
    {
        $this->authorizeSupportAccess($request->user());
        $data = $request->validate(['reply' => ['required', 'string', 'max:3000']]);
        $row = SupportTicket::findOrFail($ticket);

        $row->update([
            'status' => 'answered',
            'reply' => $data['reply'],
            'replied_by' => $request->user()->id,
            'replied_at' => now(),
        ]);

        $delivery = $notifications->dispatch(
            $row->user,
            $row->user?->mobile ?: $row->mobile,
            'support-ticket:'.$row->id.':reply:'.optional($row->replied_at)->timestamp.':'.hash('sha256', $data['reply']),
            "پاسخ پشتیبانی فروشگاه به تیکت #{$row->id}:\n".$data['reply'],
            false,
            'bale',
            $row->mobile,
            $row->bale_user_id
        );

        AdminAuditLog::create([
            'user_id' => $request->user()->id,
            'source' => 'web',
            'action' => 'support.ticket.replied',
            'subject_type' => SupportTicket::class,
            'subject_id' => $row->id,
            'metadata' => ['source' => $row->source],
            'ip_address' => $request->ip(),
        ]);

        return back()->with($delivery['sent'] ? 'success' : 'warning', $delivery['sent']
            ? 'پاسخ تیکت ثبت شد و اعلان آن از طریق '.($delivery['channel'] === 'queued' ? 'صف ارسال ساعت ۸ صبح' : $delivery['channel']).' ارسال/زمان‌بندی شد.'
            : 'پاسخ تیکت ثبت شد، اما ارسال اعلان انجام نشد؛ گزارش آن ذخیره شده است.');
    }

    private function authorizeSupportAccess(User $user): void
    {
        abort_unless($user->is_active && $user->hasPermission('support.manage'), 403);
    }
}
