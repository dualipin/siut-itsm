<?php

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

it('registers all scheduled tasks as in-process callbacks without relying on proc_open', function () {
    $events = app(Schedule::class)->events();

    expect($events)->toHaveCount(3);

    $eventsByName = collect($events)->keyBy(fn ($event): ?string => $event->description);

    foreach (['queue-work', 'birthday-send-greetings', 'registration-purge-temp'] as $name) {
        $event = $eventsByName->get($name);

        expect($event)
            ->toBeInstanceOf(CallbackEvent::class)
            ->and($event->withoutOverlapping)->toBeTrue();
    }

    expect($eventsByName->get('queue-work')->expression)->toBe('* * * * *')
        ->and($eventsByName->get('birthday-send-greetings')->expression)->toBe('0 8 * * *')
        ->and($eventsByName->get('registration-purge-temp')->expression)->toBe('0 * * * *');
});

it('executes scheduled tasks cleanly via schedule:run without spawning subprocesses', function () {
    $exitCode = Artisan::call('schedule:run');

    expect($exitCode)->toBe(0);
});
