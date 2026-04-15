<?php

namespace App\Http\Controllers\Web\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Support\SupportFormRequest;
use App\Mail\Support\AdminSupportReceived;
use App\Models\Support\SupportMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Setting;

class SupportController extends Controller
{
    public function index()
    {
        return Inertia::render('Support/SupportForm', [
            'success' => session('success')
        ]);
    }

    public function store(SupportFormRequest $request)
    {
        $user = auth()->user();

        if(!$user) {
            return Redirect::route('support')->with('error', 'User not found');
        }

        $data = $request->only(['title', 'body', 'file_id']);
        $data['user_id'] = auth()->id();
        $data['status'] = 'new';

        $ticket = SupportMessage::create($data);

        // Admin Email Notification on new support ticket
        $adminEmail = Setting::get('notification.admin_email', false);
        if ($adminEmail) {
            $ticket->load(['file', 'user']);
            $userEmail = $ticket->user ? ($ticket->user->email ?? '') : '';
            $attachmentUrl = $ticket->file ? $ticket->file->url : null;
            $url = route('admin.support.tickets');

            Mail::to($adminEmail)->queue(new AdminSupportReceived(
                $userEmail,
                $ticket->title,
                $ticket->body,
                $attachmentUrl,
                $url
            ));
        }
        // END Admin Email Notification

        return Redirect::route('support')->with('success', 'It was sent and it will be processed by queue over your email');
    }
}
