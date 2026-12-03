<?php

namespace TravelBrisk\Connect\Tests\Integration;

use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\TestCase;
use TravelBrisk\Connect\ConnectClient;

/**
 * Integration tests against the LIVE TravelBrisk API.
 *
 * REQUIRES environment variables:
 * - TRAVELBRISK_BASE_URL (e.g., https://prod.api.travelbrisk.com)
 * - TRAVELBRISK_CLIENT_ID
 * - TRAVELBRISK_CLIENT_SECRET
 *   OR
 * - TRAVELBRISK_BEARER_TOKEN (pre-issued token)
 *
 * Run with:
 *   TRAVELBRISK_BASE_URL=https://prod.api.travelbrisk.com \
 *   TRAVELBRISK_CLIENT_ID=xxx \
 *   TRAVELBRISK_CLIENT_SECRET=yyy \
 *   vendor/bin/phpunit -c phpunit.integration.xml
 */
class ConnectClientLiveTest extends TestCase
{
    private ConnectClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $baseUrl = $_ENV['TRAVELBRISK_BASE_URL'] ?? getenv('TRAVELBRISK_BASE_URL');
        $clientId = $_ENV['TRAVELBRISK_CLIENT_ID'] ?? getenv('TRAVELBRISK_CLIENT_ID');
        $clientSecret = $_ENV['TRAVELBRISK_CLIENT_SECRET'] ?? getenv('TRAVELBRISK_CLIENT_SECRET');
        $bearerToken = $_ENV['TRAVELBRISK_BEARER_TOKEN'] ?? getenv('TRAVELBRISK_BEARER_TOKEN');

        if (! $baseUrl) {
            $this->markTestSkipped('TRAVELBRISK_BASE_URL not set');
        }

        $http = new Factory;

        $this->client = new ConnectClient(
            $http,
            $baseUrl,
            $clientId ?: '',
            $clientSecret ?: '',
            30,
            $bearerToken ?: null,
        );
    }

    /* ---------------------------------------------------------------
     * Authentication
     * --------------------------------------------------------------- */

    public function test_authenticate_returns_valid_token(): void
    {
        $response = $this->client->authenticate();

        $this->assertEquals(200, $response->status());
        $this->assertNotEmpty($response->json('access_token'));
        $this->assertIsInt($response->json('expires_in'));
        $this->assertGreaterThan(0, $response->json('expires_in'));

        echo "\n=== AUTHENTICATE RESPONSE ===\n";
        echo json_encode($response->json(), JSON_PRETTY_PRINT)."\n";
    }

    /* ---------------------------------------------------------------
     * Affiliates
     * --------------------------------------------------------------- */

    public function test_get_affiliate_programme_returns_data(): void
    {
        $headers = [
            'x-customer-token' => 'eyJpdiI6ImF5NHV6SnRUd1k3ZWVZbk9xWUlPQWc9PSIsInZhbHVlIjoiRDVHZUZsZExWY0pncWpPOGw1WHdGWnJMTEUyR1dYOHJYYWtvelREZWVWMmVEREJKaVFDOVN5dG1DdUQ4VCtPUllnejFyQkhMZG1JSklITHBXd2tMbUE9PSIsIm1hYyI6IjljYWZmNzkyM2M4YjlkNjNmMDRmMDY1OTljOWFiN2Y4NzYyZDMzYmU2M2JkZmM4ZDQzN2VlMDFjMDYwZDU1ZmQiLCJ0YWciOiIifQ==',
            'x-tenant-domain' => 'flytravelnet.com',
        ];

        $response = $this->client->getAffiliateProgramme($headers);

        $this->assertEquals(200, $response->status());
        $data = $response->json();

        echo "\n=== AFFILIATE PROGRAMME RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        // Basic structure validation
        $this->assertIsArray($data);
    }

    /* ---------------------------------------------------------------
     * Flights - Search
     * --------------------------------------------------------------- */

    public function test_search_flights_returns_session_id(): void
    {
        $payload = [
            'flight_type' => 'Return',
            'ticket_class' => 'Economy',
            'flexible_dates' => false,
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'itineraries' => [
                [
                    'Ticketclass' => 'Economy',
                    'Departure' => 'KAN',
                    'Destination' => 'JED',
                    'DepartureDate' => '2026-12-10', // Future date
                    'ReturnDate' => '2026-12-15',
                    'DepartureCity' => 'Kano',
                    'DestinationCity' => 'Jeddah',
                    'DepartureAirportName' => 'Mallam Aminu Kano International Airport',
                    'DestinationAirportName' => 'King Abdulaziz International Airport',
                ],
            ],
            'target_currency' => 'NGN',
            'language_code' => 'en',
            'platform' => 'ota',
        ];

        $headers = [
            'x-customer-token' => 'eyJpdiI6ImF5NHV6SnRUd1k3ZWVZbk9xWUlPQWc9PSIsInZhbHVlIjoiRDVHZUZsZExWY0pncWpPOGw1WHdGWnJMTEUyR1dYOHJYYWtvelREZWVWMmVEREJKaVFDOVN5dG1DdUQ4VCtPUllnejFyQkhMZG1JSklITHBXd2tMbUE9PSIsIm1hYyI6IjljYWZmNzkyM2M4YjlkNjNmMDRmMDY1OTljOWFiN2Y4NzYyZDMzYmU2M2JkZmM4ZDQzN2VlMDFjMDYwZDU1ZmQiLCJ0YWciOiIifQ==',
            'x-tenant-domain' => 'flytravelnet.com',
        ];

        $response = $this->client->searchFlights($payload, $headers);

        $this->assertEquals(200, $response->status());
        $data = $response->json();

        echo "\n=== FLIGHT SEARCH RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        // Should return a session_id for polling
        $this->assertArrayHasKey('session_id', $data);
        $this->assertIsString($data['session_id']);
        $this->assertNotEmpty($data['session_id']);
    }

    public function test_get_flight_search_results_returns_results(): void
    {
        // First, search to get a session_id
        $searchPayload = [
            'flight_type' => 'Return',
            'ticket_class' => 'Economy',
            'flexible_dates' => false,
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'itineraries' => [
                [
                    'Ticketclass' => 'Economy',
                    'Departure' => 'KAN',
                    'Destination' => 'JED',
                    'DepartureDate' => '2026-12-10',
                    'ReturnDate' => '2026-12-15',
                    'DepartureCity' => 'Kano',
                    'DestinationCity' => 'Jeddah',
                    'DepartureAirportName' => 'Mallam Aminu Kano International Airport',
                    'DestinationAirportName' => 'King Abdulaziz International Airport',
                ],
            ],
            'target_currency' => 'NGN',
            'language_code' => 'en',
            'platform' => 'ota',
        ];

        $headers = [
            'x-customer-token' => 'eyJpdiI6ImF5NHV6SnRUd1k3ZWVZbk9xWUlPQWc9PSIsInZhbHVlIjoiRDVHZUZsZExWY0pncWpPOGw1WHdGWnJMTEUyR1dYOHJYYWtvelREZWVWMmVEREJKaVFDOVN5dG1DdUQ4VCtPUllnejFyQkhMZG1JSklITHBXd2tMbUE9PSIsIm1hYyI6IjljYWZmNzkyM2M4YjlkNjNmMDRmMDY1OTljOWFiN2Y4NzYyZDMzYmU2M2JkZmM4ZDQzN2VlMDFjMDYwZDU1ZmQiLCJ0YWciOiIifQ==',
            'x-tenant-domain' => 'flytravelnet.com',
        ];

        $searchResponse = $this->client->searchFlights($searchPayload, $headers);
        $sessionId = $searchResponse->json('session_id');

        if (! $sessionId) {
            $this->markTestSkipped('No session_id returned from search');
        }

        // Poll for results (may need to wait a bit)
        sleep(3);

        $resultsResponse = $this->client->getFlightSearchResults(['search_id' => $sessionId], $headers);

        $this->assertEquals(200, $resultsResponse->status());
        $data = $resultsResponse->json();

        echo "\n=== FLIGHT SEARCH RESULTS RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        $this->assertIsArray($data);
    }

    /* ---------------------------------------------------------------
     * Reference Data (no auth required)
     * --------------------------------------------------------------- */

    public function test_list_airlines_returns_data(): void
    {
        $response = $this->client->listAirlines();

        $this->assertEquals(200, $response->status());
        $data = $response->json();

        echo "\n=== AIRLINES RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        $this->assertIsArray($data);
    }

    public function test_list_countries_returns_data(): void
    {
        $response = $this->client->listCountries();

        $this->assertEquals(200, $response->status());
        $data = $response->json();

        echo "\n=== COUNTRIES RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        $this->assertIsArray($data);
    }

    public function test_search_airports_returns_data(): void
    {
        $response = $this->client->searchAirports(['search' => 'Lagos']);

        $this->assertEquals(200, $response->status());
        $data = $response->json();

        echo "\n=== AIRPORTS SEARCH RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        $this->assertIsArray($data);
    }

    /* ---------------------------------------------------------------
     * Purse (requires auth)
     * --------------------------------------------------------------- */

    public function test_get_purse_returns_balance(): void
    {
        $response = $this->client->getPurse();

        $this->assertEquals(200, $response->status());
        $data = $response->json();

        echo "\n=== PURSE RESPONSE ===\n";
        echo json_encode($data, JSON_PRETTY_PRINT)."\n";

        $this->assertIsArray($data);
    }
}
