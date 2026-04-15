<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Mail\Support\SupportReply as SupportReplyMail;
use App\Models\Support\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;

class SupportTicketController extends Controller
{
    public function index()
    {
        $tickets = SupportMessage::with(['user', 'file'])
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Support/Tickets', [
            'tickets' => $tickets,
        ]);
    }

    public function reply(Request $request, SupportMessage $ticket)
    {
        $data = $request->validate([
            'reply' => 'required|string|max:5000',
        ]);

        $ticket->reply = $data['reply'];
        $ticket->replied_at = now();
        $ticket->status = 'replied';
        $ticket->save();

        if ($ticket->user && $ticket->user->email) {
            Mail::to($ticket->user->email)->queue(new SupportReplyMail($ticket->user, $ticket));
        }

        return Redirect::back();
    }
}
