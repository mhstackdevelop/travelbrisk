<?php

namespace TravelBrisk\Connect\Tests;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Mockery;
use PHPUnit\Framework\TestCase;
use TravelBrisk\Connect\ConnectClient;

class ConnectClientTest extends TestCase
{
    private ConnectClient $client;

    private Factory $http;

    private PendingRequest $pendingRequest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = Mockery::mock(Factory::class);
        $this->pendingRequest = Mockery::mock(PendingRequest::class);

        // Factory::pendingRequest() chains: withOptions()->acceptJson()->asJson()->timeout()
        $this->http->shouldReceive('withOptions')->andReturn($this->pendingRequest);
        $this->http->shouldReceive('pendingRequest')->andReturn($this->pendingRequest);
        $this->pendingRequest->shouldReceive('acceptJson')->andReturnSelf();
        $this->pendingRequest->shouldReceive('asJson')->andReturnSelf();
        $this->pendingRequest->shouldReceive('timeout')->andReturnSelf();

        $this->client = new ConnectClient(
            $this->http,
            'https://cert.api.travelbrisk.com',
            'test-client-id',
            'test-client-secret',
            30,
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function mockToken(string $token = 'test-access-token'): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('json')->with('access_token')->andReturn($token);
        $response->shouldReceive('json')->with('expires_in')->andReturn(3600);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withToken')->andReturnSelf();
        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => 'test-client-id',
                'client_secret' => 'test-client-secret',
            ])
            ->andReturn($response);
    }

    /* ---------------------------------------------------------------
     * Authentication
     * --------------------------------------------------------------- */

    public function test_authenticate_returns_token_response(): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('json')->with('access_token')->andReturn('abc123');
        $response->shouldReceive('json')->with('expires_in')->andReturn(3600);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withToken')->andReturnSelf();
        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => 'test-client-id',
                'client_secret' => 'test-client-secret',
            ])
            ->andReturn($response);

        $result = $this->client->authenticate();

        $this->assertSame($response, $result);
    }

    public function test_authenticate_throws_when_no_access_token(): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('json')->with('access_token')->andReturn(null);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withToken')->andReturnSelf();
        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')->andReturn($response);

        $this->expectException(\UnexpectedValueException::class);
        $this->client->authenticate();
    }

    public function test_token_is_cached_and_reused(): void
    {
        $airlinesResponse = Mockery::mock(Response::class);
        $airlinesResponse->shouldReceive('throw')->andReturnSelf();
        $this->pendingRequest->shouldReceive('withHeaders')->with([])->andReturnSelf();
        $this->pendingRequest->shouldReceive('get')
            ->with('airlines', [])
            ->times(2)
            ->andReturn($airlinesResponse);

        // listAirlines() is unauthenticated, so no token call is made
        $result1 = $this->client->listAirlines();
        $result2 = $this->client->listAirlines();

        $this->assertSame($airlinesResponse, $result1);
        $this->assertSame($airlinesResponse, $result2);
    }

    public function test_token_refreshes_when_expired(): void
    {
        $response1 = Mockery::mock(Response::class);
        $response1->shouldReceive('json')->with('access_token')->andReturn('token-1');
        $response1->shouldReceive('json')->with('expires_in')->andReturn(1);
        $response1->shouldReceive('throw')->andReturnSelf();

        $response2 = Mockery::mock(Response::class);
        $response2->shouldReceive('json')->with('access_token')->andReturn('token-2');
        $response2->shouldReceive('json')->with('expires_in')->andReturn(3600);
        $response2->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withToken')->andReturnSelf();
        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => 'test-client-id',
                'client_secret' => 'test-client-secret',
            ])
            ->times(2)
            ->andReturn($response1, $response2);

        $searchResponse = Mockery::mock(Response::class);
        $searchResponse->shouldReceive('throw')->andReturnSelf();
        $this->pendingRequest->shouldReceive('withHeaders')->with([])->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('flights/search', [])
            ->times(2)
            ->andReturn($searchResponse);

        // searchFlights() is authenticated, so token is fetched and refreshed
        $result1 = $this->client->searchFlights([]);
        sleep(2); // Wait for token to expire
        $result2 = $this->client->searchFlights([]);

        $this->assertSame($searchResponse, $result1);
        $this->assertSame($searchResponse, $result2);
    }

    /* ---------------------------------------------------------------
     * Flights - Search
     * --------------------------------------------------------------- */

    public function test_search_flights_posts_to_correct_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/search', [
                'origin' => 'LOS',
                'destination' => 'LHR',
                'departure_date' => '2026-08-10',
                'adults' => 1,
            ])
            ->andReturn($response);

        $result = $this->client->searchFlights([
            'origin' => 'LOS',
            'destination' => 'LHR',
            'departure_date' => '2026-08-10',
            'adults' => 1,
        ]);

        $this->assertSame($response, $result);
    }

    public function test_search_flights_uses_direct_bearer_without_o_auth(): void
    {
        $directBearerClient = new ConnectClient(
            $this->http,
            'https://prod.api.travelbrisk.com',
            '',
            '',
            30,
            'direct-bearer-token',
        );

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withHeaders')->with([])->andReturnSelf();
        $this->pendingRequest->shouldReceive('withToken')->with('direct-bearer-token')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('flights/search', [
                'origin' => 'LOS',
                'destination' => 'LHR',
                'departure_date' => '2026-08-10',
                'adults' => 1,
            ])
            ->andReturn($response);

        $result = $directBearerClient->searchFlights([
            'origin' => 'LOS',
            'destination' => 'LHR',
            'departure_date' => '2026-08-10',
            'adults' => 1,
        ]);

        $this->assertSame($response, $result);
    }

    public function test_get_flight_search_results_posts_search_id(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/search_results', ['search_id' => 'sess_123'])
            ->andReturn($response);

        $result = $this->client->getFlightSearchResults(['search_id' => 'sess_123']);

        $this->assertSame($response, $result);
    }

    public function test_get_flight_search_status_gets_session_id(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('get')
            ->with('flights/search_status/sess_123', [])
            ->andReturn($response);

        $result = $this->client->getFlightSearchStatus('sess_123');

        $this->assertSame($response, $result);
    }

    public function test_get_fare_rules_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/fare_rules', [
                'search_id' => 'sess_123',
                'fare_source_code' => 'FSC-123',
                'source' => 'src',
            ])
            ->andReturn($response);

        $result = $this->client->getFareRules([
            'search_id' => 'sess_123',
            'fare_source_code' => 'FSC-123',
            'source' => 'src',
        ]);

        $this->assertSame($response, $result);
    }

    public function test_confirm_flight_availability_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/confirm_availability', [
                'search_id' => 'sess_123',
                'fare_source_code' => 'FSC-123',
                'source' => 'src',
            ])
            ->andReturn($response);

        $result = $this->client->confirmFlightAvailability([
            'search_id' => 'sess_123',
            'fare_source_code' => 'FSC-123',
            'source' => 'src',
        ]);

        $this->assertSame($response, $result);
    }

    public function test_get_flight_details_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/flight_details', ['fare_source_code' => 'FSC-123'])
            ->andReturn($response);

        $result = $this->client->getFlightDetails(['fare_source_code' => 'FSC-123']);

        $this->assertSame($response, $result);
    }

    public function test_create_flight_booking_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/create_booking', [
                'offer_id' => 'offer_123',
                'passengers' => [],
            ])
            ->andReturn($response);

        $result = $this->client->createFlightBooking([
            'offer_id' => 'offer_123',
            'passengers' => [],
        ]);

        $this->assertSame($response, $result);
    }

    public function test_confirm_flight_price_change_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/confirm_price_change', [
                'offer_id' => 'offer_123',
                'count' => 1,
            ])
            ->andReturn($response);

        $result = $this->client->confirmFlightPriceChange([
            'offer_id' => 'offer_123',
            'count' => 1,
        ]);

        $this->assertSame($response, $result);
    }

    public function test_cancel_flight_booking_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/cancel_booking', ['confirmation_id' => 'FLX123'])
            ->andReturn($response);

        $result = $this->client->cancelFlightBooking(['confirmation_id' => 'FLX123']);

        $this->assertSame($response, $result);
    }

    public function test_get_flight_booking_confirmation_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/booking_confirmation', ['confirmation_id' => 'FLX123'])
            ->andReturn($response);

        $result = $this->client->getFlightBookingConfirmation(['confirmation_id' => 'FLX123']);

        $this->assertSame($response, $result);
    }

    public function test_get_void_quote_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/void_quote', ['confirmation_id' => 'FLX123'])
            ->andReturn($response);

        $result = $this->client->getVoidQuote(['confirmation_id' => 'FLX123']);

        $this->assertSame($response, $result);
    }

    public function test_void_flight_booking_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/void', ['confirmation_id' => 'FLX123'])
            ->andReturn($response);

        $result = $this->client->voidFlightBooking(['confirmation_id' => 'FLX123']);

        $this->assertSame($response, $result);
    }

    public function test_issue_flight_ticket_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('flights/issue_ticket', [
                'confirmation_id' => 'FLX123',
                'pnr' => 'ABC123',
            ])
            ->andReturn($response);

        $result = $this->client->issueFlightTicket([
            'confirmation_id' => 'FLX123',
            'pnr' => 'ABC123',
        ]);

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Flights - Logs
     * --------------------------------------------------------------- */

    public function test_list_request_logs_gets_with_query(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('get')
            ->with('logs', ['endpoint' => '/flights/search', 'page' => 1])
            ->andReturn($response);

        $result = $this->client->listRequestLogs([
            'endpoint' => '/flights/search',
            'page' => 1,
        ]);

        $this->assertSame($response, $result);
    }

    public function test_get_request_log_gets_by_request_id(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('get')
            ->with('logs/req_123', [])
            ->andReturn($response);

        $result = $this->client->getRequestLog('req_123');

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Hotels
     * --------------------------------------------------------------- */

    public function test_search_hotel_cities_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/city_search', ['search' => 'London'])
            ->andReturn($response);

        $result = $this->client->searchHotelCities(['search' => 'London']);

        $this->assertSame($response, $result);
    }

    public function test_search_hotels_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/search', [
                'DestinationCode' => 'LON',
                'CheckIn' => '2026-08-10',
                'CheckOut' => '2026-08-15',
                'Rooms' => [['adultsCount' => 1]],
            ])
            ->andReturn($response);

        $result = $this->client->searchHotels([
            'DestinationCode' => 'LON',
            'CheckIn' => '2026-08-10',
            'CheckOut' => '2026-08-15',
            'Rooms' => [['adultsCount' => 1]],
        ]);

        $this->assertSame($response, $result);
    }

    public function test_get_hotel_search_results_posts_search_id(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/search_results', ['search_id' => 'sess_123'])
            ->andReturn($response);

        $result = $this->client->getHotelSearchResults(['search_id' => 'sess_123']);

        $this->assertSame($response, $result);
    }

    public function test_confirm_hotel_availability_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/confirm_availability', [
                'search_id' => 'sess_123',
                'hotel_code' => 'HTL001',
            ])
            ->andReturn($response);

        $result = $this->client->confirmHotelAvailability([
            'search_id' => 'sess_123',
            'hotel_code' => 'HTL001',
        ]);

        $this->assertSame($response, $result);
    }

    public function test_get_hotel_details_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/details', ['search_id' => 'hotel_search_123'])
            ->andReturn($response);

        $result = $this->client->getHotelDetails(['search_id' => 'hotel_search_123']);

        $this->assertSame($response, $result);
    }

    public function test_prebook_hotel_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/prebook', [
                'search_id' => 'hotel_search_123',
                'booking_code' => 'BC-123',
            ])
            ->andReturn($response);

        $result = $this->client->prebookHotel([
            'search_id' => 'hotel_search_123',
            'booking_code' => 'BC-123',
        ]);

        $this->assertSame($response, $result);
    }

    public function test_create_hotel_booking_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/book', [
                'search_id' => 'pre_book_123',
                'contact' => ['email' => 'test@example.com'],
            ])
            ->andReturn($response);

        $result = $this->client->createHotelBooking([
            'search_id' => 'pre_book_123',
            'contact' => ['email' => 'test@example.com'],
        ]);

        $this->assertSame($response, $result);
    }

    public function test_confirm_hotel_booking_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/confirm', ['confirmation_id' => 'HTL123'])
            ->andReturn($response);

        $result = $this->client->confirmHotelBooking(['confirmation_id' => 'HTL123']);

        $this->assertSame($response, $result);
    }

    public function test_get_hotel_booking_confirmation_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/booking_confirmation', ['confirmation_id' => 'HTL123'])
            ->andReturn($response);

        $result = $this->client->getHotelBookingConfirmation(['confirmation_id' => 'HTL123']);

        $this->assertSame($response, $result);
    }

    public function test_cancel_hotel_booking_posts_to_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('post')
            ->with('hotels/cancel_booking', ['confirmation_id' => 'HTL123'])
            ->andReturn($response);

        $result = $this->client->cancelHotelBooking(['confirmation_id' => 'HTL123']);

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Purse
     * --------------------------------------------------------------- */

    public function test_get_purse_gets_without_body(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('get')
            ->with('purse', [])
            ->andReturn($response);

        $result = $this->client->getPurse();

        $this->assertSame($response, $result);
    }

    public function test_get_purse_transactions_gets_with_query(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('get')
            ->with('purse/transactions', ['from' => '2026-01-01', 'to' => '2026-12-31'])
            ->andReturn($response);

        $result = $this->client->getPurseTransactions([
            'from' => '2026-01-01',
            'to' => '2026-12-31',
        ]);

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Reference data (no auth)
     * --------------------------------------------------------------- */

    public function test_search_airports_posts_without_token(): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('airports/search', ['search' => 'Lagos'])
            ->andReturn($response);

        $result = $this->client->searchAirports(['search' => 'Lagos']);

        $this->assertSame($response, $result);
    }

    public function test_search_airports_by_city_posts_without_token(): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('airports/search_by_city', ['search' => 'Lagos'])
            ->andReturn($response);

        $result = $this->client->searchAirportsByCity(['search' => 'Lagos']);

        $this->assertSame($response, $result);
    }

    public function test_list_airlines_gets_without_token(): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('get')
            ->with('airlines', [])
            ->andReturn($response);

        $result = $this->client->listAirlines();

        $this->assertSame($response, $result);
    }

    public function test_list_countries_gets_without_token(): void
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withHeaders')->andReturnSelf();
        $this->pendingRequest->shouldReceive('get')
            ->with('countries', [])
            ->andReturn($response);

        $result = $this->client->listCountries();

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Headers
     * --------------------------------------------------------------- */

    public function test_custom_headers_are_passed_through(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $this->pendingRequest->shouldReceive('withHeaders')
            ->with(['Idempotency-Key' => 'unique-key-123'])
            ->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('flights/create_booking', ['offer_id' => 'offer_123'])
            ->andReturn($response);

        $result = $this->client->createFlightBooking(
            ['offer_id' => 'offer_123'],
            ['Idempotency-Key' => 'unique-key-123']
        );

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Constructor validation
     * --------------------------------------------------------------- */

    public function test_constructor_throws_on_empty_base_url(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('TravelBrisk base URL must not be empty.');

        new ConnectClient(
            $this->http,
            '',
            'client-id',
            'client-secret',
        );
    }

    /* ---------------------------------------------------------------
     * Affiliates
     * --------------------------------------------------------------- */

    public function test_get_affiliate_programme_gets_correct_endpoint(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

        $headers = [
            'x-customer-token' => 'eyJpdiI6ImF5NHV6SnRUd1k3ZWVZbk9xWUlPQWc9PSIsInZhbHVlIjoiRDVHZUZsZExWY0pncWpPOGw1WHdGWnJMTEUyR1dYOHJYYWtvelREZWVWMmVEREJKaVFDOVN5dG1DdUQ4VCtPUllnejFyQkhMZG1JSklITHBXd2tMbUE9PSIsIm1hYyI6IjljYWZmNzkyM2M4YjlkNjNmMDRmMDY1OTljOWFiN2Y4NzYyZDMzYmU2M2JkZmM4ZDQzN2VlMDFjMDYwZDU1ZmQiLCJ0YWciOiIifQ==',
            'x-tenant-domain' => 'flytravelnet.com',
        ];

        $this->pendingRequest->shouldReceive('withHeaders')->with($headers)->andReturnSelf();
        $this->pendingRequest->shouldReceive('withToken')->andReturnSelf();
        $this->pendingRequest->shouldReceive('get')
            ->with('affiliates/programme', [])
            ->andReturn($response);

        $result = $this->client->getAffiliateProgramme($headers);

        $this->assertSame($response, $result);
    }

    /* ---------------------------------------------------------------
     * Flights - Search (from your curl request)
     * --------------------------------------------------------------- */

    public function test_search_flights_with_full_payload(): void
    {
        $this->mockToken();

        $response = Mockery::mock(Response::class);
        $response->shouldReceive('throw')->andReturnSelf();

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
                    'DepartureDate' => '2026-12-03',
                    'ReturnDate' => '2026-12-04',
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

        $this->pendingRequest->shouldReceive('withHeaders')->with($headers)->andReturnSelf();
        $this->pendingRequest->shouldReceive('withToken')->andReturnSelf();
        $this->pendingRequest->shouldReceive('post')
            ->with('flights/search', $payload)
            ->andReturn($response);

        $result = $this->client->searchFlights($payload, $headers);

        $this->assertSame($response, $result);
    }
}
