<?php

use Illuminate\Support\Carbon;

// Regression: on a server whose default time zone was not UTC, appointment times were stored shifted
// and overlapping bookings were not detected. The connection must pin the session to UTC.
it('pins PostgreSQL sessions to UTC so timestamptz values round-trip exactly', function () {
    expect(DB::selectOne('SELECT current_setting(\'TimeZone\') AS tz')->tz)->toBe('UTC');

    $at = Carbon::parse('2027-03-02T02:00:00Z');
    $stored = DB::selectOne('SELECT (?::timestamptz AT TIME ZONE \'UTC\')::text AS t', [$at])->t;

    expect($stored)->toBe('2027-03-02 02:00:00');
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'PostgreSQL only.');
