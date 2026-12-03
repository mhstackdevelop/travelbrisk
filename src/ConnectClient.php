<?php

namespace TravelBrisk\Connect;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use UnexpectedValueException;

class ConnectClient
{
    private ?string $accessToken = null;

    private int $tokenExpiresAt = 0;

    public function __construct(
        private readonly Factory $http,
        private readonly string $baseUrl,
        private readonly string $clientId = '',
        private readonly string $clientSecret = '',
        private readonly int $timeout = 30,
        private readonly ?string $bearerToken = null,
    ) {
        if ($this->baseUrl === '') {
            throw new InvalidArgumentException('TravelBrisk base URL must not be empty.');
        }
    }

    public function authenticate(): Response
    {
        $response = $this->pendingRequest()
            ->post('/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ])
            ->throw();

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new UnexpectedValueException('TravelBrisk token response did not contain an access_token.');
        }

        $this->accessToken = $token;
        $expiresIn = $response->json('expires_in');
        $this->tokenExpiresAt = time() + (is_numeric($expiresIn) ? (int) $expiresIn : 3600);

        return $response;
    }

    public function searchFlights(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/search', $payload, true, $headers);
    }

    public function getFlightSearchResults(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/search_results', $payload, true, $headers);
    }

    public function getFlightSearchStatus(string $sessionId, array $headers = []): Response
    {
        return $this->get('/flights/search_status/'.rawurlencode($sessionId), [], true, $headers);
    }

    public function getFareRules(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/fare_rules', $payload, true, $headers);
    }

    public function confirmFlightAvailability(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/confirm_availability', $payload, true, $headers);
    }

    public function getFlightDetails(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/flight_details', $payload, true, $headers);
    }

    public function createFlightBooking(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/create_booking', $payload, true, $headers);
    }

    public function confirmFlightPriceChange(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/confirm_price_change', $payload, true, $headers);
    }

    public function cancelFlightBooking(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/cancel_booking', $payload, true, $headers);
    }

    public function getFlightBookingConfirmation(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/booking_confirmation', $payload, true, $headers);
    }

    public function getVoidQuote(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/void_quote', $payload, true, $headers);
    }

    public function voidFlightBooking(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/void', $payload, true, $headers);
    }

    public function issueFlightTicket(array $payload, array $headers = []): Response
    {
        return $this->post('/flights/issue_ticket', $payload, true, $headers);
    }

    public function listRequestLogs(array $query = [], array $headers = []): Response
    {
        return $this->get('/logs', $query, true, $headers);
    }

    public function getRequestLog(string $requestId, array $headers = []): Response
    {
        return $this->get('/logs/'.rawurlencode($requestId), [], true, $headers);
    }

    public function searchHotelCities(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/city_search', $payload, true, $headers);
    }

    public function searchHotels(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/search', $payload, true, $headers);
    }

    public function getHotelSearchResults(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/search_results', $payload, true, $headers);
    }

    public function confirmHotelAvailability(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/confirm_availability', $payload, true, $headers);
    }

    public function getHotelDetails(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/details', $payload, true, $headers);
    }

    public function prebookHotel(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/prebook', $payload, true, $headers);
    }

    public function createHotelBooking(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/book', $payload, true, $headers);
    }

    public function confirmHotelBooking(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/confirm', $payload, true, $headers);
    }

    public function getHotelBookingConfirmation(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/booking_confirmation', $payload, true, $headers);
    }

    public function cancelHotelBooking(array $payload, array $headers = []): Response
    {
        return $this->post('/hotels/cancel_booking', $payload, true, $headers);
    }

    public function getPurse(array $headers = []): Response
    {
        return $this->get('/purse', [], true, $headers);
    }

    public function getPurseTransactions(array $query = [], array $headers = []): Response
    {
        return $this->get('/purse/transactions', $query, true, $headers);
    }

    public function searchAirports(array $payload, array $headers = []): Response
    {
        return $this->post('/airports/search', $payload, false, $headers);
    }

    public function searchAirportsByCity(array $payload, array $headers = []): Response
    {
        return $this->post('/airports/search_by_city', $payload, false, $headers);
    }

    public function listAirlines(array $headers = []): Response
    {
        return $this->get('/airlines', [], false, $headers);
    }

    public function listCountries(array $headers = []): Response
    {
        return $this->get('/countries', [], false, $headers);
    }

    private function post(string $path, array $payload, bool $authenticated, array $headers): Response
    {
        return $this->request('POST', $path, $payload, $authenticated, $headers);
    }

    private function get(string $path, array $query, bool $authenticated, array $headers): Response
    {
        return $this->request('GET', $path, $query, $authenticated, $headers);
    }

    private function request(
        string $method,
        string $path,
        array $data,
        bool $authenticated,
        array $headers,
    ): Response {
        $path = ltrim($path, '/');
        $request = $this->pendingRequest()->withHeaders($headers);

        if ($authenticated) {
            $request = $request->withToken($this->token());
        }

        return $method === 'GET'
            ? $request->get($path, $data)
            : $request->post($path, $data);
    }

    private function token(): string
    {
        if (is_string($this->bearerToken) && trim($this->bearerToken) !== '') {
            return trim($this->bearerToken);
        }

        if ($this->accessToken === null || time() >= $this->tokenExpiresAt - 30) {
            $this->authenticate();
        }

        return $this->accessToken;
    }

    public function getAffiliateProgramme(array $headers = []): Response
    {
        return $this->get('/affiliates/programme', [], true, $headers);
    }

    private function pendingRequest(): PendingRequest
    {
        return $this->http
            ->withOptions(['base_uri' => rtrim($this->baseUrl, '/').'/'])
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout);
    }
}
