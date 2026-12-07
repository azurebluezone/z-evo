<?php

namespace App\Services;

use App\Models\District;

/**
 * Derive the shipping district from the free-text delivery address.
 *
 * The storefront no longer asks the customer to pick a district: the address is
 * what the courier actually delivers to, and the shopkeeper reports by district.
 * The districts reference table already holds every district name, so the
 * address is matched against it instead of inventing geography.
 *
 * Only an address that actually names a district resolves; anything else
 * returns null, matching OrderPlacementService's rule that an unknown district
 * stays NULL rather than becoming a guessed report bucket.
 */
class ShippingDistrictResolver
{
    /**
     * Common customer spellings that differ from the districts table.
     *
     * The table uses one official transliteration per district ("Barisal",
     * "Chattogram", "Bogura"), while customers keep writing the older forms
     * ("Barishal", "Chittagong", "Bogra"). Both must resolve to the same row,
     * otherwise the district silently stays NULL for those orders.
     *
     * Keyed by the normalised districts-table name.
     *
     * @var array<string, array<int, string>>
     */
    private const ALIASES = [
        'barisal' => ['barishal', 'barisaal'],
        'bogura' => ['bogra'],
        'chattogram' => ['chittagong', 'chattagram', 'chattgram'],
        'comilla' => ['cumilla', 'cumila'],
        'jashore' => ['jessore', 'jasore'],
        'coxsbazar' => ['cox bazar', 'coxs bazar', 'cox s bazar', 'coxsbazar'],
        'chapainawabganj' => ['chapai nawabganj', 'nawabganj', 'chapai nowabganj'],
        'moulvibazar' => ['maulvibazar', 'moulvi bazar', 'maulvi bazar', 'moulavibazar', 'moulabibazar'],
        'khagrachhari' => ['khagrachari'],
        'jhalakathi' => ['jhalokathi', 'jhalokati', 'jhalakati'],
        'netrokona' => ['netrakona'],
        'narayanganj' => ['narayangonj'],
        'munshiganj' => ['munshigonj'],
        'kishoreganj' => ['kishoregonj'],
        'satkhira' => ['shatkhira'],
        'sunamganj' => ['sunamgonj'],
        'brahmanbaria' => ['brahman baria', 'brahmonbaria', 'brahmon baria'],
        'pirojpur' => ['perojpur'],
        'bandarban' => ['bandarbon'],
        'naogaon' => ['nowgaon'],
        'sherpur' => ['sherpoor'],
        'lalmonirhat' => ['lalmonirhaat'],
        'narail' => ['naraail'],
    ];

    /**
     * District names plus their aliases, longest first, so "Narayanganj" wins
     * over a shorter substring and the first hit is the most specific one.
     *
     * @var array<int, array{id:int, name:string}>|null
     */
    private ?array $lookup = null;

    public function fromAddress(?string $address): ?District
    {
        $haystack = $this->normalise($address);

        if ($haystack === '') {
            return null;
        }

        foreach ($this->lookup() as $row) {
            if (str_contains($haystack, $row['name'])) {
                return District::query()->find($row['id']);
            }
        }

        return null;
    }

    /**
     * @return array<int, array{id:int, name:string}>
     */
    private function lookup(): array
    {
        if ($this->lookup === null) {
            $rows = [];

            District::query()
                ->select('id', 'district')
                ->whereNotNull('district')
                ->orderBy('id')
                ->get()
                ->each(function (District $district) use (&$rows): void {
                    $name = $this->normalise($district->district);

                    if ($name === '') {
                        return;
                    }

                    $rows[] = ['id' => (int) $district->id, 'name' => $name];

                    foreach (self::ALIASES[$name] ?? [] as $alias) {
                        $alias = $this->normalise($alias);

                        if ($alias !== '' && $alias !== $name) {
                            $rows[] = ['id' => (int) $district->id, 'name' => $alias];
                        }
                    }
                });

            usort($rows, fn (array $a, array $b): int => mb_strlen($b['name']) <=> mb_strlen($a['name']));

            $this->lookup = $rows;
        }

        return $this->lookup;
    }

    private function normalise(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));

        // Punctuation is not geography: "Cox's Bazar" and "Coxs Bazar" must
        // normalise the same way as the table's "Coxsbazar" alias.
        $value = preg_replace("/[.,'\"()\/\\\\-]+/u", ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }
}
