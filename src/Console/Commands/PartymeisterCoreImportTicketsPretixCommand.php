<?php

namespace Partymeister\Core\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Motor\Backend\Models\Category;
use Partymeister\Competitions\Models\AccessKey;
use Partymeister\Core\Models\Guest;
use Partymeister\Core\Services\PretixClient;
use Throwable;

/**
 * Tickets become guests (door) and access keys (registration of visitors).
 * Remote tickets only become access keys.
 */
class PartymeisterCoreImportTicketsPretixCommand extends Command
{
    protected $signature = 'partymeister:core:import:tickets:pretix';

    protected $description = 'Import tickets from the pretix shop';

    /** @var array<string, int|null> */
    private array $categories = [];

    public function handle(PretixClient $pretix): int
    {
        try {
            // Everything is read before anything is changed
            $items = $pretix->items();
            $orders = $pretix->orders();
        } catch (Throwable $e) {
            // The message may quote the answer, which contains names and addresses
            $reason = $e instanceof RequestException ? 'HTTP '.$e->response->status() : get_class($e);
            Log::warning('pretix import failed, nothing was changed: '.$reason);
            $this->error('pretix import failed, nothing was changed: '.$reason);

            return self::FAILURE;
        }

        $valid = 0;
        $revoked = 0;
        DB::transaction(function () use ($items, $orders, &$valid, &$revoked) {
            foreach ($orders as $order) {
                foreach ($order['positions'] as $position) {
                    $item = $items[$position['item']] ?? null;
                    $type = $this->text($item['name'] ?? '');
                    $isRemote = stripos($type, 'remote') !== false;

                    if (! $isRemote && ! ($item['admission'] ?? false)) {
                        continue;
                    }

                    if ($this->isValid($order, $position)) {
                        $this->saveAccessKey($position, $isRemote);
                        if (! $isRemote) {
                            $this->saveGuest($order, $position, $type);
                        }
                        $valid++;
                    } else {
                        $revoked += $this->revoke($position);
                    }
                }
            }
        });

        $this->info($valid.' valid tickets, '.$revoked.' revoked');

        return self::SUCCESS;
    }

    private function isValid(array $order, array $position): bool
    {
        $isPaid = $order['status'] === 'p' || ($order['status'] === 'n' && ($order['valid_if_pending'] ?? false));

        return $isPaid && ! $position['canceled'] && is_null($position['blocked'] ?? null);
    }

    private function saveAccessKey(array $position, bool $isRemote): void
    {
        $key = AccessKey::where('pretix_position_id', $position['id'])->first()
            ?? AccessKey::where('access_key', $position['secret'])->first()
            ?? (new AccessKey())->forceFill(['ip_address' => '']);

        $key->forceFill([
            'pretix_position_id' => $position['id'],
            'access_key'         => $position['secret'],
            'is_remote'          => $isRemote,
            'is_prepaid'         => true,
        ])->save();
    }

    private function saveGuest(array $order, array $position, string $type): void
    {
        $guest = Guest::where('pretix_position_id', $position['id'])->first()
            ?? Guest::where('ticket_code', $position['secret'])->first()
            ?? (new Guest())->forceFill([
                'handle' => '', 'comment' => '', 'has_badge' => false, 'has_arrived' => false, 'ticket_code_scanned' => false,
            ]);
        $invoice = $order['invoice_address'] ?? [];

        $guest->forceFill([
            'pretix_position_id'  => $position['id'],
            'ticket_revoked_at'   => null,
            'ticket_code'         => $position['secret'],
            'ticket_order_number' => $order['code'],
            'ticket_type'         => $type,
            'category_id'         => $this->categoryId($type),
            'name'                => $position['attendee_name'] ?? $invoice['name'] ?? '',
            'company'             => $position['company'] ?? $invoice['company'] ?? '',
            'country'             => $position['country'] ?? $invoice['country'] ?? '',
            'email'               => $position['attendee_email'] ?? $order['email'] ?? '',
        ])->save();
    }

    private function revoke(array $position): int
    {
        // Someone who has already registered keeps the account
        AccessKey::where('pretix_position_id', $position['id'])->whereNull('visitor_id')->delete();

        return Guest::where('pretix_position_id', $position['id'])
                    ->whereNull('ticket_revoked_at')
                    ->update(['ticket_revoked_at' => now()]);
    }

    private function categoryId(string $name): ?int
    {
        if (! array_key_exists($name, $this->categories)) {
            $category = Category::where('scope', 'guest')->where('name', $name)->first();
            $root = Category::where('scope', 'guest')->where('_lft', 1)->first();
            if (is_null($category) && ! is_null($root)) {
                $category = new Category();
                $category->name = $name;
                $category->scope = 'guest';
                $category->appendToNode($root)->save();
            }
            $this->categories[$name] = $category?->id;
        }

        return $this->categories[$name];
    }

    /**
     * pretix sends product names per language.
     */
    private function text(array|string $value): string
    {
        return is_array($value) ? (string) ($value['en'] ?? reset($value)) : $value;
    }
}
