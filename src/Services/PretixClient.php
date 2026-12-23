<?php

namespace Partymeister\Core\Services;

use Illuminate\Support\Facades\Http;

/**
 * Reads orders and products from the pretix ticket shop.
 */
class PretixClient
{
    /**
     * @return array<int, array> products by id
     */
    public function items(): array
    {
        return array_column($this->all('items/'), null, 'id');
    }

    /**
     * Includes cancelled orders and positions, so tickets can be revoked.
     *
     * @return array<int, array>
     */
    public function orders(): array
    {
        $query = ['include_canceled_positions' => 'true'];
        if (! config('partymeister-core-pretix.include_testmode')) {
            $query['testmode'] = 'false';
        }

        return $this->all('orders/', $query);
    }

    private function all(string $path, array $query = []): array
    {
        $config = config('partymeister-core-pretix');
        $url = sprintf('%s/api/v1/organizers/%s/events/%s/%s', rtrim($config['base_url'], '/'), $config['organizer'], $config['event'], $path);
        $results = [];
        $page = 1;

        do {
            $answer = Http::withToken($config['token'], 'Token')
                          ->acceptJson()
                          ->timeout(30)
                          ->get($url, $query + ['page' => $page++])
                          ->throw()
                          ->json();
            array_push($results, ...$answer['results']);
        } while (! is_null($answer['next']));

        return $results;
    }
}
