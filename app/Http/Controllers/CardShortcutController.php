<?php

namespace App\Http\Controllers;

use App\Models\Card;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The Card ID shortcut, /{card-id} (ADR-27). Sends the user to the card's page when they may see its board.
 * A card they may not see answers 404, the same as a number that doesn't exist, so the address doesn't
 * confirm that a card exists in another client. The card page checks access again (ADR-18).
 */
class CardShortcutController extends Controller
{
    public function __invoke(Card $card): RedirectResponse
    {
        $board = $card->board;

        abort_unless(Gate::allows('view', $board), 404);

        return redirect()->route('client.boards.cards.show', [$board->client, $board, $card]);
    }
}
