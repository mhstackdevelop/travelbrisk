# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-03

### Added
- Initial release of TravelBrisk Connect Laravel client
- Full coverage of all 33 API endpoints from OpenAPI spec:
  - **Authentication**: `authenticate()` - OAuth2 client credentials flow
  - **Flights (13 endpoints)**: search, search_results, search_status, fare_rules, confirm_availability, flight_details, create_booking, confirm_price_change, cancel_booking, booking_confirmation, void_quote, void, issue_ticket
  - **Hotels (10 endpoints)**: city_search, search, search_results, confirm_availability, details, prebook, book, confirm, booking_confirmation, cancel_booking
  - **Purse (2 endpoints)**: getPurse, getPurseTransactions
  - **Reference Data (4 endpoints)**: searchAirports, searchAirportsByCity, listAirlines, listCountries
  - **Tracing (2 endpoints)**: listRequestLogs, getRequestLog
  - **Affiliates (1 endpoint)**: getAffiliateProgramme
- Token caching with automatic refresh (30s before expiry)
- Direct bearer token mode (skip OAuth flow)
- Custom headers support (Idempotency-Key, x-customer-token, x-tenant-domain, etc.)
- Laravel service provider with auto-discovery
- Facade `TravelBriskConnect` for static access
- Config publishing via `php artisan vendor:publish --tag=travelbrisk-config`
- Comprehensive unit tests (40 tests, 43 assertions)
- Integration test suite for live API testing
- PHPStan static analysis (level 5)
- Laravel Pint code formatting

### Security
- Never commits API credentials
- Sandbox credentials use certification URL
- Production URL only with live credentials
- Sensitive fields masked in request logs

### Documentation
- Complete README with installation and usage examples
- OpenAPI 3.0 spec included
- Inline PHPDoc with @method annotations for IDE support