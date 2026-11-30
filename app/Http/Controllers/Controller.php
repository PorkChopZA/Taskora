<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * After a change made in the card drawer, go back to the page the user was on (sent as return_to by
     * app.js, with ?card= so the drawer opens again), or to the card's own page when there is none.
     */
    protected function backToCard(Request $request, Board $board, Card $card, string $fragment = ''): RedirectResponse
    {
        $returnTo = $this->safeReturnTo($request);

        return redirect()->to(($returnTo ?? route('client.boards.cards.show', ['board' => $board, 'card' => $card])).$fragment);
    }

    /**
     * The answer to a change saved from the card drawer: JSON with the status message when app.js saved it in
     * the background, otherwise a redirect back to the card with the message flashed.
     */
    protected function savedOnCard(Request $request, Board $board, Card $card, ?string $status, string $fragment = ''): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['status' => $status]);
        }

        $redirect = $this->backToCard($request, $board, $card, $fragment);

        return $status === null ? $redirect : $redirect->with('status', $status);
    }

    /**
     * return_to (or another field, such as the card page's ?from=), if it is a path inside the current client
     * (for example /acme/my-tasks?card=...). Anything else, such as another site, another client or a
     * protocol-relative URL, is ignored.
     */
    protected function safeReturnTo(Request $request, bool $withoutCard = false, string $field = 'return_to'): ?string
    {
        $path = strtok($request->string($field)->toString(), '#');
        $client = Client::current();

        if ($client === null || $path === false || $path === '' || ! preg_match('#^/'.preg_quote($client->slug, '#').'(/|\?|$)#', $path)
            || str_contains($path, '//') || str_contains($path, '\\')) {
            return null;
        }

        if ($withoutCard) {
            $parts = parse_url($path);
            parse_str($parts['query'] ?? '', $query);
            unset($query['card']);
            $path = $parts['path'].($query === [] ? '' : '?'.http_build_query($query));
        }

        return url($path);
    }
}
