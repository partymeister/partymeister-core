<?php

namespace Partymeister\Core\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Partymeister\Core\Models\Guest;

/**
 * Ticket details for the app. Whoever has the code has the ticket, so no login is needed.
 */
class TicketLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => 'required|string|max:255'])['code'];
        $guest = Guest::where('ticket_code', $code)->whereNull('ticket_revoked_at')->first();

        if (is_null($guest)) {
            return response()->json(['message' => 'Ticket not found'], 404);
        }

        return response()->json(['data' => [
            'order_number' => $guest->ticket_order_number,
            'type'         => $guest->ticket_type,
            'code'         => $guest->ticket_code,
            'first_name'   => str_contains($guest->name, ' ') ? Str::beforeLast($guest->name, ' ') : '',
            'last_name'    => Str::afterLast($guest->name, ' '),
        ]]);
    }
}
