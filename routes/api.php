<?php

Route::group([
    'middleware' => ['auth:api', 'bindings', 'permission'],
    'namespace'  => 'Partymeister\Core\Http\Controllers\Api',
    'prefix'     => 'api',
    'as'         => 'api.',
], function () {
    Route::apiResource('callbacks', 'CallbacksController');
    Route::apiResource('schedules', 'SchedulesController');
    Route::get('schedules/{schedule}/playlist-data', 'ScheduleSlidesController@show')
         ->name('schedules.slides.show');
    Route::post('schedules/{schedule}/playlist', 'ScheduleSlidesController@store')
         ->name('schedules.slides.store');
    Route::apiResource('events', 'EventsController');
    Route::get('events/{event}/playlist-data', 'EventPlaylistController@show')
         ->name('events.playlist-data');
    Route::post('events/{event}/playlist', 'EventPlaylistController@store')
         ->name('events.playlist.store');
    Route::apiResource('event_types', 'EventTypesController');
    Route::apiResource('guests', 'GuestsController');
    Route::apiResource('visitors', 'VisitorsController');
    Route::apiResource('message_groups', 'MessageGroupsController');
});

Route::group([
    'middleware' => ['bindings'],
    'namespace'  => 'Partymeister\Core\Http\Controllers\Api\Public',
    'prefix'     => 'api/public',
    'as'         => 'api.public.',
], function () {
    Route::apiResource('visitors', 'VisitorsController')->only(['index']);
});

Route::group([
    'middleware' => ['bindings'],
    'namespace'  => 'Partymeister\Core\Http\Controllers\ApiRPC',
    'prefix'     => 'api-rpc',
    'as'         => 'api-rpc.',
], function () {
    Route::post('callback/single', 'Callbacks\SendController@single')
         ->name('callback.single');
    Route::get('callback/{hash}', 'Callbacks\SendController@callback')
         ->name('callback.callback');
});

Route::group([
    'middleware' => ['web', 'web_auth', 'bindings'],
    'namespace'  => 'Partymeister\Core\Http\Controllers\Api',
    'prefix'     => 'ajax',
    'as'         => 'ajax.',
], function () {
    Route::get('schedules/{schedule}', 'SchedulesController@show')
         ->name('schedules.show');
});

Route::group([
    'middleware' => ['web', 'web_auth', 'bindings'],
    'namespace'  => 'Partymeister\Core\Http\Controllers\ApiRPC',
    'prefix'     => 'ajax',
    'as'         => 'ajax.',
], function () {
    Route::post('guests/scan_tickets', 'Guests\ScanTicketsController@index')
         ->name('guests.scan_tickets.index');
});

// The app asks here instead of the ticket shop, so it needs no shop credentials
Route::post('api/v2/tickets/lookup', \Partymeister\Core\Http\Controllers\Api\V2\TicketLookupController::class)
     ->middleware('throttle:60,1')
     ->name('api.v2.tickets.lookup');
