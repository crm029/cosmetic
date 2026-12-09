<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Services\BaleBotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BaleSupportController extends Controller
{
    public function index()
    {
        $tickets = DB::table('bale_support_tickets')->latest()->paginate(25);

        return view('admin.bale.support', compact('tickets'));
    }

    public function reply(Request $request, int $ticket, BaleBotService $bot)
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:3000']]);
        $row = DB::table('bale_support_tickets')->where('id', $ticket)->first();
        abort_unless($row, 404);

        $bot->sendMessage($row->bale_user_id, "پاسخ پشتیبانی فروشگاه:\n".$data['reply']);

        DB::table('bale_support_tickets')->where('id', $ticket)->update([
            'status' => 'answered',
            'reply' => $data['reply'],
            'replied_by' => $request->user()->id,
            'replied_at' => now(),
            'updated_at' => now(),
        ]);

        AdminAuditLog::create([
            'user_id' => $request->user()->id,
            'source' => 'web',
            'action' => 'bale.support.replied',
            'subject_type' => 'bale_support_ticket',
            'subject_id' => $ticket,
            'metadata' => [],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'پاسخ از طریق بله ارسال شد.');
    }
}
