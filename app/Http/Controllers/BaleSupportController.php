<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\SupportTicket;
use App\Services\BaleBotService;
use Illuminate\Http\Request;

class BaleSupportController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasRole('admin') && !auth()->user()->is_super_admin, 403);
        $tickets = SupportTicket::with('responder')->latest()->paginate(25);

        return view('admin.bale.support', compact('tickets'));
    }

    public function reply(Request $request, int $ticket, BaleBotService $bot)
    {
        abort_unless($request->user()->hasRole('admin') && !$request->user()->is_super_admin, 403);
        $data = $request->validate(['reply' => ['required', 'string', 'max:3000']]);
        $row = SupportTicket::findOrFail($ticket);

        if ($row->source === 'bale' && filled($row->bale_user_id)) {
            $bot->sendMessage($row->bale_user_id, "پاسخ پشتیبانی فروشگاه به تیکت #{$row->id}:\n".$data['reply']);
        }

        $row->update([
            'status' => 'answered',
            'reply' => $data['reply'],
            'replied_by' => $request->user()->id,
            'replied_at' => now(),
        ]);

        AdminAuditLog::create([
            'user_id' => $request->user()->id,
            'source' => 'web',
            'action' => 'support.ticket.replied',
            'subject_type' => SupportTicket::class,
            'subject_id' => $row->id,
            'metadata' => ['source' => $row->source],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'پاسخ تیکت ثبت شد.'.($row->source === 'bale' ? ' پیام از طریق بله ارسال شد.' : ''));
    }
}
