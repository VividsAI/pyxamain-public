<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\TicketAction;
use App\Http\Controllers\Controller;
use App\Models\UserSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class SupportController extends Controller
{
    public function list(Request $request)
    {
        $user = auth()->user();

        $query = UserSupport::query();

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        // Username search
        if ($request->filled('username')) {
            $search = $request->username;
            $query->whereHas('user', function ($q) use ($search) {
                $q->whereRaw("CONCAT(name, ' ', surname) LIKE ?", ["%{$search}%"]);
            });
        }

        $perPage = (int) $request->input('per_page', 15);
        $perPage = min(max($perPage, 10), 50);

        $items = $query->with('user')
            ->orderBy('updated_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        return view('panel.support.list', compact('items'));
    }

    public function newTicket()
    {
        return view('panel.support.new');
    }

    public function newTicketSend(Request $request): void
    {
        if (! $user = Auth::user()) {
            return;
        }

        $support = $user->supportRequests()->create([
            'ticket_id' => Str::upper(Str::random(10)),
            'priority'  => $request->priority,
            'category'  => $request->category,
            'subject'   => $request->subject,
            'username'  => $request->username,
            'password'  => $request->password,
        ]);

        TicketAction::ticket($support)
            ->fromUser()
            ->new($request->message)
            ->send();
    }

    public function viewTicket(Request $request, $ticket_id)
    {
        $ticket = UserSupport::with('user')->where('ticket_id', $ticket_id)->firstOrFail();

        if ($ticket->user_id != Auth::id() && ! Auth::user()->isAdmin()) {
            return back()->with(['message' => __('Unauthorized'), 'type' => 'error']);
        }

        $perPage = (int) $request->input('messages_per_page', 10);
        $perPage = min(max($perPage, 10), 50);


        $messages = $ticket->messages()
            ->reorder()
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage, ['*'], 'messages_page')
            ->withQueryString();

        if ($messages->total() > 0 && $messages->currentPage() > $messages->lastPage()) {
            $query = $request->except(['messages_page', 'page']);
            $query['messages_page'] = 1;
            return redirect()->route('dashboard.support.view', ['ticket_id' => $ticket_id] + $query);
        }

        return view('panel.support.view', compact('ticket', 'messages'));
    }

    public function viewTicketSendMessage(Request $request): void
    {
        if (! $user = Auth::user()) {
            return;
        }

        TicketAction::ticket($request->input('ticket_id'))
            ->fromAdminIfTrue($user->isAdmin())
            ->answer($request->input('message'))
            ->send();
    }
}
