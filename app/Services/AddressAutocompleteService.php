<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Places (AU) address autocomplete + place details, with OSM fallback.
 * Shared by CRM edit and public office check-in so behaviour stays aligned.
 */
class AddressAutocompleteService
{
    /**
     * @return array<string, mixed>
     */
    public function search(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['predictions' => [], 'status' => 'ZERO_RESULTS'];
        }

        $apiKey = (string) env('GOOGLE_MAPS_API_KEY', '');
        if ($apiKey !== '') {
            $searchParams = $this->optimalSearchParams($query);
            $response = Http::timeout(30)
                ->connectTimeout(10)
                ->withOptions(['verify' => false])
                ->get('https://maps.googleapis.com/maps/api/place/autocomplete/json', [
                    'input' => $query,
                    'key' => $apiKey,
                    'types' => $searchParams['types'],
                    'components' => 'country:au',
                    'fields' => 'place_id,description,structured_formatting',
                ]);

            if ($response->successful()) {
                $data = $response->json();
                if (is_array($data) && ($data['status'] ?? null) !== 'REQUEST_DENIED') {
                    return $this->postProcessAddressResults($data, $query);
                }
            } else {
                Log::warning('Google Places Autocomplete HTTP error', [
                    'status' => $response->status(),
                ]);
            }
        }

        return $this->fallbackAddressSuggestions($query);
    }

    /**
     * @return array<string, mixed>
     */
    public function placeDetails(string $placeId, ?string $description = null): array
    {
        $placeId = trim($placeId);
        if ($placeId === '') {
            return [
                'status' => 'OK',
                'result' => [
                    'formatted_address' => (string) $description,
                    'address_components' => [],
                ],
            ];
        }

        if (str_starts_with($placeId, 'fallback_')) {
            return $this->fallbackPlaceDetails((string) $description);
        }

        $apiKey = (string) env('GOOGLE_MAPS_API_KEY', '');
        if ($apiKey !== '') {
            $response = Http::timeout(30)
                ->connectTimeout(10)
                ->withOptions(['verify' => false])
                ->get('https://maps.googleapis.com/maps/api/place/details/json', [
                    'place_id' => $placeId,
                    'key' => $apiKey,
                    'fields' => 'address_components,formatted_address,name',
                ]);

            if ($response->successful()) {
                $data = $response->json();
                if (is_array($data) && ($data['status'] ?? null) !== 'REQUEST_DENIED') {
                    return $data;
                }
            } else {
                Log::warning('Google Places Details HTTP error', [
                    'status' => $response->status(),
                ]);
            }
        }

        return [
            'status' => 'OK',
            'result' => [
                'formatted_address' => (string) $description,
                'address_components' => [],
            ],
        ];
    }

    /**
     * Map Google/OSM place details into CRM client_addresses columns.
     *
     * @param  array<string, mixed>  $result
     * @return array{
     *     address: string,
     *     address_line_1: ?string,
     *     address_line_2: ?string,
     *     suburb: ?string,
     *     state: ?string,
     *     zip: ?string,
     *     country: string
     * }
     */
    public function mapPlaceResultToAddressFields(array $result): array
    {
        $components = $result['address_components'] ?? [];
        if (! is_array($components)) {
            $components = [];
        }

        $unitNumber = '';
        $streetNumber = '';
        $streetName = '';
        $establishment = '';
        $suburb = '';
        $state = '';
        $postcode = '';
        $country = 'Australia';

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }
            $types = $component['types'] ?? [];
            if (! is_array($types)) {
                continue;
            }
            $long = (string) ($component['long_name'] ?? '');
            $short = (string) ($component['short_name'] ?? $long);

            if (in_array('subpremise', $types, true)) {
                $unitNumber = $long;
            }
            if (in_array('street_number', $types, true)) {
                $streetNumber = $long;
            }
            if (in_array('route', $types, true)) {
                $streetName = $long;
            }
            if (in_array('establishment', $types, true) || in_array('point_of_interest', $types, true) || in_array('airport', $types, true)) {
                $establishment = $long;
            }
            if (in_array('locality', $types, true) || in_array('sublocality', $types, true)) {
                $suburb = $long;
            }
            if (in_array('administrative_area_level_1', $types, true)) {
                $state = $short !== '' ? $short : $long;
            }
            if (in_array('postal_code', $types, true) || (in_array('postal_code_prefix', $types, true) && $postcode === '')) {
                $postcode = $long;
            }
            if (in_array('country', $types, true)) {
                $country = $long !== '' ? $long : 'Australia';
            }
        }

        $addressLine1 = '';
        if ($unitNumber !== '' && $streetNumber !== '' && $streetName !== '') {
            $addressLine1 = $unitNumber.'/'.$streetNumber.' '.$streetName;
        } elseif ($streetNumber !== '' && $streetName !== '') {
            $addressLine1 = $streetNumber.' '.$streetName;
        } elseif ($unitNumber !== '' && $streetName !== '') {
            $addressLine1 = $unitNumber.'/'.$streetName;
        } elseif ($streetName !== '') {
            $addressLine1 = $streetName;
        } elseif ($establishment !== '') {
            $addressLine1 = $establishment;
        }

        $formatted = trim((string) ($result['formatted_address'] ?? ''));
        if ($addressLine1 === '' && $formatted !== '') {
            $addressLine1 = trim(explode(',', $formatted)[0] ?? '');
        }

        $displayParts = array_values(array_filter([
            $addressLine1 !== '' ? $addressLine1 : null,
            $suburb !== '' ? $suburb : null,
            $state !== '' ? $state : null,
            $postcode !== '' ? $postcode : null,
            ($country !== '' && $country !== 'Australia') ? $country : null,
        ]));

        return [
            'address' => $displayParts !== [] ? implode(', ', $displayParts) : $formatted,
            'address_line_1' => $addressLine1 !== '' ? $addressLine1 : null,
            'address_line_2' => null,
            'suburb' => $suburb !== '' ? $suburb : null,
            'state' => $state !== '' ? $state : null,
            'zip' => $postcode !== '' ? $postcode : null,
            'country' => $country !== '' ? $country : 'Australia',
        ];
    }

    /**
     * @return array{types: string}
     */
    private function optimalSearchParams(string $query): array
    {
        if (preg_match('/^\d+[A-Za-z]?\s+/', $query) === 1) {
            return ['types' => 'geocode'];
        }
        if (preg_match('/^\d+[A-Za-z]?$/', $query) === 1) {
            return ['types' => 'establishment'];
        }

        return ['types' => 'address'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function postProcessAddressResults(array $data, string $originalQuery): array
    {
        if (! isset($data['predictions']) || ! is_array($data['predictions'])) {
            return $data;
        }

        $filteredPredictions = [];
        $queryLower = strtolower(trim($originalQuery));

        foreach ($data['predictions'] as $prediction) {
            if (! is_array($prediction)) {
                continue;
            }
            $description = (string) ($prediction['description'] ?? '');
            $descriptionLower = strtolower($description);

            if (str_contains($descriptionLower, $queryLower)) {
                $filteredPredictions[] = $this->ensureHouseNumberPrefix($prediction, $originalQuery, $description);
            }
        }

        if ($filteredPredictions === []) {
            foreach ($data['predictions'] as $prediction) {
                if (! is_array($prediction)) {
                    continue;
                }
                $description = (string) ($prediction['description'] ?? '');
                if (preg_match('/^(\d+[A-Za-z]?)\s*(.*)/', $originalQuery, $matches) !== 1) {
                    continue;
                }
                $houseNumber = $matches[1];
                $streetName = trim($matches[2] ?? '');
                if ($streetName !== '' && stripos($description, $streetName) === false) {
                    continue;
                }
                $filteredPredictions[] = $this->ensureHouseNumberPrefix($prediction, $originalQuery, $description);
            }
        }

        if ($filteredPredictions !== []) {
            $data['predictions'] = array_slice($filteredPredictions, 0, 5);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $prediction
     * @return array<string, mixed>
     */
    private function ensureHouseNumberPrefix(array $prediction, string $originalQuery, string $description): array
    {
        if (preg_match('/^(\d+[A-Za-z]?)\s*(.*)/', $originalQuery, $matches) !== 1) {
            return $prediction;
        }

        $houseNumber = $matches[1];
        if (preg_match('/^'.preg_quote($houseNumber, '/').'/i', $description) !== 1) {
            $prediction['description'] = $houseNumber.' '.$description;
        }

        return $prediction;
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackAddressSuggestions(string $query): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders(['User-Agent' => 'Migration Manager CRM'])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $query.', Australia',
                    'format' => 'json',
                    'limit' => 5,
                    'addressdetails' => 1,
                    'countrycodes' => 'au',
                ]);

            $results = $response->json();
            $predictions = [];
            if (is_array($results)) {
                foreach ($results as $index => $result) {
                    if (! is_array($result)) {
                        continue;
                    }
                    $predictions[] = [
                        'description' => $this->formatFallbackAddress($result, $query),
                        'place_id' => 'fallback_'.$index.'_'.md5((string) ($result['display_name'] ?? $index)),
                        'structured_formatting' => [
                            'main_text' => (string) ($result['display_name'] ?? ''),
                            'secondary_text' => 'Australia',
                        ],
                    ];
                }
            }

            return [
                'predictions' => $predictions,
                'status' => $predictions === [] ? 'ZERO_RESULTS' : 'OK',
            ];
        } catch (\Throwable $e) {
            Log::warning('Address fallback search failed', ['error' => $e->getMessage()]);

            return ['predictions' => [], 'status' => 'ZERO_RESULTS'];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackPlaceDetails(string $description): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $description))));
        $addressComponents = [];

        if (count($parts) >= 1) {
            $addressComponents[] = [
                'long_name' => $parts[0],
                'short_name' => $parts[0],
                'types' => ['route'],
            ];
        }

        $states = ['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'NT', 'ACT'];
        $suburb = '';
        $state = '';
        $postcode = '';

        foreach ($parts as $i => $part) {
            if ($i === 0) {
                continue;
            }
            if (in_array($part, $states, true)) {
                $state = $part;
            } elseif (preg_match('/\b(\d{4})\b/', $part, $m) === 1) {
                $postcode = $m[1];
            } elseif ($suburb === '' && ! is_numeric($part)) {
                $suburb = $part;
            }
        }

        if ($suburb !== '') {
            $addressComponents[] = [
                'long_name' => $suburb,
                'short_name' => $suburb,
                'types' => ['locality'],
            ];
        }
        if ($state !== '') {
            $addressComponents[] = [
                'long_name' => $state,
                'short_name' => $state,
                'types' => ['administrative_area_level_1'],
            ];
        }
        if ($postcode !== '') {
            $addressComponents[] = [
                'long_name' => $postcode,
                'short_name' => $postcode,
                'types' => ['postal_code'],
            ];
        }
        $addressComponents[] = [
            'long_name' => 'Australia',
            'short_name' => 'AU',
            'types' => ['country'],
        ];

        return [
            'status' => 'OK',
            'result' => [
                'formatted_address' => $description,
                'address_components' => $addressComponents,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function formatFallbackAddress(array $result, string $originalQuery): string
    {
        $address = $result['address'] ?? [];
        if (! is_array($address)) {
            $address = [];
        }
        $displayName = (string) ($result['display_name'] ?? '');

        if (preg_match('/^(\d+[A-Za-z]?)\s+(.+)/', $originalQuery, $matches) !== 1) {
            return $displayName;
        }

        $houseNumber = $matches[1];
        $streetName = trim($matches[2], ', ');
        $parts = [$houseNumber.' '.$streetName];

        if (isset($address['suburb'])) {
            $parts[] = (string) $address['suburb'];
        } elseif (isset($address['village'])) {
            $parts[] = (string) $address['village'];
        }

        if (isset($address['state'])) {
            $parts[] = $this->stateAbbreviation((string) $address['state']);
        }

        $parts[] = 'Australia';

        return implode(', ', $parts);
    }

    private function stateAbbreviation(string $state): string
    {
        $stateMap = [
            'New South Wales' => 'NSW',
            'Victoria' => 'VIC',
            'Queensland' => 'QLD',
            'South Australia' => 'SA',
            'Western Australia' => 'WA',
            'Tasmania' => 'TAS',
            'Northern Territory' => 'NT',
            'Australian Capital Territory' => 'ACT',
        ];

        return $stateMap[$state] ?? $state;
    }
}
