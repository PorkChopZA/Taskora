<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\BoardRequest;
use App\Models\Board;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A client's boards (plan Phase 3). Swimlanes and cards arrive in Phase 4.
 */
class BoardController extends Controller
{
    public function index(Client $client): View
    {
        Gate::authorize('viewAny', [Board::class, $client]);

        $boards = $client->boards()->with('creator')->orderBy('name')->get();

        return view('client.boards.index', [
            'client' => $client,
            'activeBoards' => $boards->reject->isArchived()->values(),
            'archivedBoards' => $boards->filter->isArchived()->values(),
        ]);
    }

    public function store(BoardRequest $request, Client $client): RedirectResponse
    {
        Gate::authorize('create', [Board::class, $client]);

        $board = new Board($request->validated());
        $board->forceFill(['client_id' => $client->getKey(), 'created_by' => $request->user()->getKey()])->save();

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Created {$board->name}.");
    }

    public function show(Client $client, Board $board): View
    {
        Gate::authorize('view', $board);

        return view('client.boards.show', ['client' => $client, 'board' => $board]);
    }

    public function edit(Client $client, Board $board): View
    {
        Gate::authorize('update', $board);

        return view('client.boards.edit', ['client' => $client, 'board' => $board]);
    }

    public function update(BoardRequest $request, Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('update', $board);

        $board->update($request->validated());

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Saved {$board->name}.");
    }
}
