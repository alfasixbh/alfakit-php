<?php

declare(strict_types=1);

use AlfaSix\Alfakit\Forms\Components\DatePicker;
use AlfaSix\Alfakit\Forms\Components\DateTimePicker;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/*
 * `format()` is the format the state is stored and edited in. A day-first format must be
 * read with that format, never guessed (`05/12/2026` is 5 December, not 12 May).
 */

it('keeps a day-first date as it is when filled and saved', function (string $value): void {
    $picker = DatePicker::make('due_on')->format('d/m/Y');
    $schema = schema([$picker])->fill(['due_on' => $value]);

    expect($picker->getState())->toBe($value)
        ->and($schema->getState())->toBe(['due_on' => $value]);
})->with(['day up to 12' => '05/12/2026', 'day above 12' => '25/12/2026']);

it('formats a stored ISO date or a date object in the day-first format', function (): void {
    $picker = DatePicker::make('due_on')->format('d/m/Y');
    schema([$picker])->fill(['due_on' => '2026-12-05']);

    $object = DatePicker::make('due_on')->format('d/m/Y');
    schema([$object])->fill(['due_on' => Carbon::create(2026, 12, 5)]);

    expect($picker->getState())->toBe('05/12/2026')
        ->and($object->getState())->toBe('05/12/2026');
});

it('saves the day-first value the browser sends without swapping day and month', function (): void {
    $picker = DatePicker::make('due_on')->format('d/m/Y');
    $schema = schema([$picker])->fill(['due_on' => null]);
    $schema->applyClientState(['due_on' => '05/12/2026']);

    expect($schema->getState())->toBe(['due_on' => '05/12/2026']);
});

it('shifts a day-first date-time between the display and the storage timezone', function (): void {
    config(['app.timezone' => 'UTC']);
    $picker = DateTimePicker::make('starts_at')->format('d/m/Y H:i')->timezone('Asia/Bahrain');
    $schema = schema([$picker])->fill(['starts_at' => '05/12/2026 10:00']);

    expect($picker->getState())->toBe('05/12/2026 13:00')
        ->and($schema->getState())->toBe(['starts_at' => '05/12/2026 10:00']);
});

it('validates disabled dates and bounds of a day-first date by its own format', function (): void {
    $validate = function (string $value): array {
        $picker = DatePicker::make('due_on')->format('d/m/Y')->minDate('2026-12-01')->maxDate('2026-12-31')->disabledDates(['2026-12-05']);
        $schema = schema([$picker])->fill(['due_on' => null]);
        $schema->applyClientState(['due_on' => $value]);

        try {
            $schema->validate();

            return [];
        } catch (ValidationException $exception) {
            return array_keys($exception->errors());
        }
    };

    expect($validate('06/12/2026'))->toBe([])
        ->and($validate('12/12/2026'))->toBe([])
        ->and($validate('05/12/2026'))->not->toBe([])
        ->and($validate('25/11/2026'))->not->toBe([])
        ->and($validate('02/01/2027'))->not->toBe([]);
});

it('serialises day-first bounds, disabled dates and the focused date in the field format', function (): void {
    $schema = DatePicker::make('due_on')->format('d/m/Y')
        ->minDate('2026-12-01')->disabledDates(['2026-12-05'])->defaultFocusedDate('2026-12-10')
        ->toSchema();

    expect($schema['minDate'])->toBe('01/12/2026')
        ->and($schema['disabledDates'])->toBe(['05/12/2026'])
        ->and($schema['defaultFocusedDate'])->toBe('10/12/2026');
});

it('names the bound in the field format in the min and max date messages', function (): void {
    $picker = DatePicker::make('due_on')->format('d/m/Y')->minDate('2026-12-01');
    $schema = schema([$picker])->fill(['due_on' => null]);
    $schema->applyClientState(['due_on' => '25/11/2026']);

    try {
        $schema->validate();
        $message = null;
    } catch (ValidationException $exception) {
        $message = $exception->errors()['due_on'][0] ?? null;
    }

    expect($message)->toContain('01/12/2026')->not->toContain(':date');
});
