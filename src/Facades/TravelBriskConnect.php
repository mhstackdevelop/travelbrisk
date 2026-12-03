<?php

namespace TravelBrisk\Connect\Facades;

use Illuminate\Support\Facades\Facade;
use TravelBrisk\Connect\ConnectClient;

/**
 * @mixin ConnectClient
 *
 * @method static \Illuminate\Http\Client\Response authenticate()
 * @method static \Illuminate\Http\Client\Response searchFlights(array $payload, array $headers = [])
 * @method static \Illuminate\Http\Client\Response searchHotels(array $payload, array $headers = [])
 */
class TravelBriskConnect extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ConnectClient::class;
    }
}
